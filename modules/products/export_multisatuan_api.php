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
    // Master Satuan
    $satuanList = [];
    $resSat = $conn->query("
        SELECT s.*,
               (SELECT COUNT(*) FROM produk_satuan ps WHERE ps.satuan_id = s.id) AS used_in_products
        FROM satuan s
        ORDER BY s.nama_satuan ASC
    ");
    if ($resSat) {
        while ($row = $resSat->fetch_assoc()) {
            $konv = isset($row['konversi']) ? (float)$row['konversi'] : (float)($row['berat_kg'] ?? 1);
            if ($konv <= 0) $konv = 1.0;

            $nama = (string)$row['nama_satuan'];
            $txCount = 0;
            $checks = [
                "SELECT COUNT(*) AS c FROM transaksi_detail WHERE LOWER(satuan_digunakan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM pembelian WHERE LOWER(satuan_digunakan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM po_barang_detail WHERE LOWER(satuan) = LOWER(?)",
                "SELECT COUNT(*) AS c FROM pengiriman_antar_toko_detail WHERE LOWER(satuan) = LOWER(?)"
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

    // Harga Multisatuan Produk
    $productUnits = [];
    $resPu = $conn->query("
        SELECT p.kode AS kode_produk,
               p.nama AS nama_produk,
               s.nama_satuan,
               COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif,
               ps.konversi_override,
               ps.harga_jual,
               ps.is_default
        FROM produk_satuan ps
        JOIN produk p ON ps.produk_id = p.id
        JOIN satuan s ON ps.satuan_id = s.id
        ORDER BY p.nama ASC, ps.is_default DESC, s.nama_satuan ASC
    ");
    if ($resPu) {
        while ($pu = $resPu->fetch_assoc()) {
            $productUnits[] = [
                'kode_produk' => (string)$pu['kode_produk'],
                'nama_produk' => (string)$pu['nama_produk'],
                'nama_satuan' => (string)$pu['nama_satuan'],
                'konversi_override' => $pu['konversi_override'] !== null ? (float)$pu['konversi_override'] : '',
                'harga_jual' => (float)($pu['harga_jual'] ?? 0),
                'is_default' => ((int)($pu['is_default'] ?? 0) === 1) ? 'Ya' : 'Tidak'
            ];
        }
    }

    echo json_encode([
        'success' => true,
        'satuan' => $satuanList,
        'product_units' => $productUnits
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal mengekspor data multisatuan: ' . $e->getMessage()]);
}
