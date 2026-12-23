<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'products');

try {
    $expTid = (int)getCurrentTenantId();
    $expSid = (int)getCurrentStoreId();
    // Master Satuan (scoped to tenant + store)
    $satuanList = [];
    $resSat = $conn->query("
        SELECT s.*,
               (SELECT COUNT(*) FROM produk_satuan ps WHERE ps.satuan_id = s.id AND ps.tenant_id = s.tenant_id AND ps.store_id = s.store_id) AS used_in_products
        FROM satuan s
        WHERE s.tenant_id = $expTid AND s.store_id = $expSid
        ORDER BY s.nama_satuan ASC
    ");
    if ($resSat) {
        while ($row = $resSat->fetch_assoc()) {
            $konv = isset($row['konversi']) ? (float)$row['konversi'] : (float)($row['berat_kg'] ?? 1);
            if ($konv <= 0) $konv = 1.0;

            $nama = (string)$row['nama_satuan'];
            $txCount = 0;
            $checks = [
                "SELECT COUNT(*) AS c FROM transaksi_detail WHERE tenant_id = $expTid AND store_id = $expSid AND LOWER(satuan_digunakan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM pembelian WHERE tenant_id = $expTid AND store_id = $expSid AND LOWER(satuan_digunakan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM po_barang_detail d JOIN po_barang pb ON pb.id = d.po_id WHERE pb.tenant_id = $expTid AND pb.store_id = $expSid AND LOWER(d.satuan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM pengiriman_antar_toko_detail d JOIN pengiriman_antar_toko p ON p.id = d.pengiriman_id WHERE p.tenant_id = $expTid AND p.store_id = $expSid AND LOWER(d.satuan) = LOWER(?)"
            ];
            foreach ($checks as $q) {
                $st = @$conn->prepare($q);
                if ($st) {
                    $st->bind_param('s', $nama);
                    $st->execute();
                    $cr = $st->get_result()->fetch_assoc();
                    $txCount += (int)($cr['c'] ?? 0);
                    $st->close();
                }
            }

            $satuanList[] = [
                'id' => (int)$row['id'],
                'nama_satuan' => $nama,
                'konversi' => $konv,
                'deskripsi' => (string)($row['deskripsi'] ?? ''),
                'is_active' => isset($row['is_active']) ? ((int)$row['is_active'] === 1 ? 'Aktif' : 'Nonaktif') : 'Aktif',
                'used_in_products' => (int)($row['used_in_products'] ?? 0),
                'used_in_transactions' => $txCount
            ];
        }
    }

    // Harga Multisatuan Produk & Format Sheet `multisatuan`
    $productUnits = [];
    $multisatuanRows = [];
    $smallestUnitByProduct = [];
    $rawPuRows = [];

    $resPu = $conn->query("
        SELECT p.id AS produk_id,
               p.kode AS kode_produk,
               p.kode_bar,
               p.nama AS nama_produk,
               p.satuan_default,
               s.nama_satuan,
               COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif,
               ps.konversi_override,
               ps.harga_jual,
               ps.is_default
        FROM produk_satuan ps
        JOIN produk p ON ps.produk_id = p.id AND p.tenant_id = $expTid AND p.store_id = $expSid
        JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = $expTid AND s.store_id = $expSid
        WHERE ps.tenant_id = $expTid AND ps.store_id = $expSid
        ORDER BY p.nama ASC, COALESCE(ps.konversi_override, s.konversi, 1) ASC, s.nama_satuan ASC
    ");
    if ($resPu) {
        while ($pu = $resPu->fetch_assoc()) {
            $pid = (int)$pu['produk_id'];
            $konvAktif = (float)($pu['konversi_aktif'] ?? 1);
            if ($konvAktif <= 0) $konvAktif = 1.0;

            if (abs($konvAktif - 1.0) < 0.0001 && !isset($smallestUnitByProduct[$pid])) {
                $smallestUnitByProduct[$pid] = (string)$pu['nama_satuan'];
            }
            $rawPuRows[] = $pu;
        }
    }

    foreach ($rawPuRows as $pu) {
        $pid = (int)$pu['produk_id'];
        $kodeBar = trim((string)($pu['kode_bar'] ?? ''));
        $kodeProd = trim((string)($pu['kode_produk'] ?? ''));
        $kodeBarang = $kodeBar !== '' ? $kodeBar : $kodeProd;
        $konvAktif = (float)($pu['konversi_aktif'] ?? 1);
        if ($konvAktif <= 0) $konvAktif = 1.0;
        $konvClean = (abs($konvAktif - round($konvAktif)) < 0.0001) ? (int)round($konvAktif) : $konvAktif;
        $satuanTerkecil = $smallestUnitByProduct[$pid] ?? (trim((string)($pu['satuan_default'] ?? '')) ?: 'pcs');

        $multisatuanRows[] = [
            'kode_barang' => $kodeBarang,
            'nama_barang' => (string)$pu['nama_produk'],
            'tipe_satuan' => (string)$pu['nama_satuan'],
            'harga' => (float)($pu['harga_jual'] ?? 0),
            'jumlah_per_satuan' => $konvClean,
            'satuan_terkecil' => $satuanTerkecil
        ];

        $productUnits[] = [
            'kode_produk' => $kodeProd,
            'nama_produk' => (string)$pu['nama_produk'],
            'nama_satuan' => (string)$pu['nama_satuan'],
            'konversi_override' => $pu['konversi_override'] !== null ? (float)$pu['konversi_override'] : '',
            'harga_jual' => (float)($pu['harga_jual'] ?? 0),
            'is_default' => ((int)($pu['is_default'] ?? 0) === 1) ? 'Ya' : 'Tidak'
        ];
    }

    echo json_encode([
        'success' => true,
        'multisatuan_rows' => $multisatuanRows,
        'satuan' => $satuanList,
        'product_units' => $productUnits
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal mengekspor data multisatuan: ' . $e->getMessage()]);
}
