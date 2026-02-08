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
    // Get list produk - query yang lebih sederhana untuk PO
    $query = "SELECT id, kode, nama, harga_jual, harga_beli, stok FROM produk ORDER BY nama ASC";
    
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
