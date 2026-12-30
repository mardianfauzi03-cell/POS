<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Sesi login tidak valid. Silakan login kembali.'
    ]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access untuk menu 'products'
enforceMenuAccess($conn, 'products');

try {
    $conn->set_charset("utf8mb4");

    $whereConditions = [];
    $exportAll = isset($_GET['all']) && $_GET['all'] == '1';

    if (!$exportAll) {
        // Filter pencarian teks
        if (isset($_GET['q']) && trim($_GET['q']) !== '') {
            $q = $conn->real_escape_string(trim($_GET['q']));
            $whereConditions[] = "(p.kode LIKE '%$q%' OR p.kode_bar LIKE '%$q%' OR p.nama LIKE '%$q%' OR k.nama LIKE '%$q%')";
        }

        // Filter kategori
        if (isset($_GET['kategori_filter']) && trim($_GET['kategori_filter']) !== '') {
            $kategori_id = (int)$_GET['kategori_filter'];
            if ($kategori_id > 0) {
                $whereConditions[] = "p.kategori_id = $kategori_id";
            }
        }
    }

    $expTid = (int)getCurrentTenantId();
    $expSid = (int)getCurrentStoreId();
    $whereConditions[] = "p.tenant_id = $expTid";
    $whereConditions[] = "p.store_id = $expSid";
    $where = "WHERE " . implode(" AND ", $whereConditions);

    // Tentukan sorting
    $orderBy = "p.id DESC";
    $sort = isset($_GET['sort']) ? $_GET['sort'] : 'terbaru';
    if ($sort === 'nama') {
        $orderBy = "p.nama ASC";
    } elseif ($sort === 'kategori') {
        $orderBy = "k.nama ASC, p.nama ASC";
    }

    $sql = "SELECT 
                p.id,
                p.kode,
                COALESCE(p.kode_bar, '') AS kode_bar,
                p.nama,
                COALESCE(k.nama, 'Tanpa Kategori') AS kategori_nama,
                COALESCE(p.satuan_default, 'pcs') AS satuan,
                p.harga_beli,
                p.harga_jual,
                p.stok,
                COALESCE(p.is_active, 1) AS is_active
            FROM produk p
            LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
            $where
            ORDER BY $orderBy";

    $result = $conn->query($sql);

    if (!$result) {
        throw new RuntimeException("Gagal mengambil data produk: " . $conn->error);
    }

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = [
            'id' => (int)$row['id'],
            'kode' => $row['kode'],
            'kode_bar' => $row['kode_bar'],
            'nama' => $row['nama'],
            'kategori' => $row['kategori_nama'],
            'satuan' => $row['satuan'],
            'harga_beli' => (float)$row['harga_beli'],
            'harga_jual' => (float)$row['harga_jual'],
            'stok' => (float)$row['stok'],
            'status' => ((int)$row['is_active'] === 1) ? 'Aktif' : 'Nonaktif'
        ];
    }

    echo json_encode([
        'success' => true,
        'total' => count($products),
        'data' => $products
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
