<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');
require_once '../config/db.php';

try {
    // Get list produk - sertakan kode_bar bila tersedia untuk dukungan scan barcode
    $hasKodeBar = false;
    $colCheck = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if ($colCheck && $colCheck->num_rows > 0) {
        $hasKodeBar = true;
    }

    $selectCols = $hasKodeBar
        ? "id, kode, kode_bar, nama, harga_jual, harga_beli, stok"
        : "id, kode, nama, harga_jual, harga_beli, stok";
    $query = "SELECT {$selectCols} FROM produk ORDER BY nama ASC";
    
    $result = $conn->query($query);
    
    if (!$result) {
        throw new Exception("Error query produk: " . $conn->error);
    }
    
    $produk_list = [];
    while ($row = $result->fetch_assoc()) {
        $produk_list[] = [
            'id' => intval($row['id']),
            'nama' => $row['nama'],
            'kode' => $row['kode'],
            'kode_bar' => $hasKodeBar ? ($row['kode_bar'] ?? '') : '',
            'stok' => floatval($row['stok']),
            'harga_jual' => floatval($row['harga_jual'] ?? 0),
            'harga_modal' => floatval($row['harga_beli'] ?? 0)
        ];
    }
    
    echo json_encode($produk_list);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
