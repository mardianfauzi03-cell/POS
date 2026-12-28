<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized', 'error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');
require_once '../config/db.php';
require_once '../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

if ($storeId <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid', 'error' => 'Konteks toko aktif tidak valid']);
    exit;
}

try {
    $produk_id = intval($_GET['id'] ?? 0);
    
    if ($produk_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID produk tidak valid', 'error' => 'ID produk tidak valid']);
        exit;
    }
    
    // Get detail produk in active store
    $query = "SELECT id, nama, kode, stok, harga_jual, harga_beli, satuan_default FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $produk = $result->fetch_assoc();
    
    if (!$produk) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan', 'error' => 'Produk tidak ditemukan']);
        exit;
    }
    
    $default_name = trim($produk['satuan_default'] ?? '');

    // Get satuan dari tabel produk_satuan
    // Catatan: konversi di tabel satuan adalah faktor konversi (berat dalam satuan unit terkecil)
    // Contoh: karung=50.000 berarti 1 karung = 50kg
    // Prioritas: default satuan, jika tidak ada maka ambil konversi terbesar (mis. karung)
    $satuan_row = null;

    if ($default_name !== '') {
        $satuan_pref = "SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif
                        FROM produk_satuan ps
                        JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                        WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ? AND LOWER(s.nama_satuan) = LOWER(?)
                        LIMIT 1";
        $pref_stmt = $conn->prepare($satuan_pref);
        if ($pref_stmt) {
            $pref_stmt->bind_param("iiis", $produk_id, $tenantId, $storeId, $default_name);
            $pref_stmt->execute();
            $pref_result = $pref_stmt->get_result();
            $satuan_row = $pref_result->fetch_assoc();
            $pref_stmt->close();
        }
    }

    if (!$satuan_row) {
        $satuan_query = "SELECT s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) as konversi_aktif
                         FROM produk_satuan ps 
                         JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                         WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
                         ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) DESC, s.nama_satuan ASC
                         LIMIT 1";
        $satuan_stmt = $conn->prepare($satuan_query);
        $satuan_stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
        $satuan_stmt->execute();
        $satuan_result = $satuan_stmt->get_result();
        $satuan_row = $satuan_result->fetch_assoc();
        $satuan_stmt->close();
    }

    if (!$satuan_row && $default_name !== '') {
        $fallback_stmt = $conn->prepare("SELECT nama_satuan, konversi FROM satuan WHERE LOWER(nama_satuan) = LOWER(?) AND tenant_id = ? AND store_id = ? LIMIT 1");
        if ($fallback_stmt) {
            $fallback_stmt->bind_param("sii", $default_name, $tenantId, $storeId);
            $fallback_stmt->execute();
            $fallback_result = $fallback_stmt->get_result();
            $satuan_row = $fallback_result->fetch_assoc();
            $fallback_stmt->close();
        }
    }

    $nama_satuan = $satuan_row['nama_satuan'] ?? ($default_name !== '' ? $default_name : 'kg');
    // konversi adalah faktor konversi ke satuan dasar produk (misal pcs)
    $berat_kg = floatval($satuan_row['konversi_aktif'] ?? $satuan_row['konversi'] ?? 1);

    // Get semua satuan yang tersedia untuk produk ini (untuk dropdown seperti di penjualan)
    $satuan_list = [];
    $all_satuan_query = "SELECT ps.id as produk_satuan_id,
                                s.id as satuan_id,
                                s.nama_satuan,
                                COALESCE(ps.konversi_override, s.konversi) as konversi,
                                ps.harga_jual,
                                ps.is_default
                         FROM produk_satuan ps
                         JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                         WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
                         ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) ASC, s.nama_satuan ASC";
    $all_stmt = $conn->prepare($all_satuan_query);
    if ($all_stmt) {
        $all_stmt->bind_param("iii", $produk_id, $tenantId, $storeId);
        $all_stmt->execute();
        $all_result = $all_stmt->get_result();
        while ($unit_row = $all_result->fetch_assoc()) {
            $satuan_list[] = [
                'produk_satuan_id' => isset($unit_row['produk_satuan_id']) ? intval($unit_row['produk_satuan_id']) : null,
                'satuan_id' => isset($unit_row['satuan_id']) ? intval($unit_row['satuan_id']) : null,
                'nama_satuan' => $unit_row['nama_satuan'],
                'konversi' => floatval($unit_row['konversi'] ?? 1),
                'harga_jual' => isset($unit_row['harga_jual']) ? floatval($unit_row['harga_jual']) : 0,
                'is_default' => !empty($unit_row['is_default'])
            ];
        }
        $all_stmt->close();
    }

    if (empty($satuan_list)) {
        $satuan_list[] = [
            'produk_satuan_id' => null,
            'satuan_id' => null,
            'nama_satuan' => $nama_satuan,
            'konversi' => $berat_kg > 0 ? $berat_kg : 1,
            'harga_jual' => floatval($produk['harga_jual'] ?? 0),
            'is_default' => true
        ];
    }
    
    // Hitung harga modal per kg
    $harga_modal_per_kg = $berat_kg > 0 ? floatval($produk['harga_beli']) / $berat_kg : floatval($produk['harga_beli']);
    
    echo json_encode([
        'success' => true,
        'id' => intval($produk['id']),
        'nama' => $produk['nama'],
        'kode' => $produk['kode'],
        'satuan' => $nama_satuan,
        'berat_kg' => $berat_kg,
        'stok' => floatval($produk['stok']),
        'harga' => floatval($produk['harga_jual'] ?? 0),
        'harga_modal' => floatval($produk['harga_beli'] ?? 0),
        'harga_modal_per_kg' => $harga_modal_per_kg,
        'satuan_list' => $satuan_list
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage(), 'error' => $e->getMessage()]);
}
?>
