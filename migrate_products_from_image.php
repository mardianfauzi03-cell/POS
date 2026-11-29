<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    die('Unauthorized access');
}

require_once __DIR__ . '/config/db.php';

// Data produk dari spreadsheet
$products = [
    ['nama' => 'KETAN MURAI 25kg', 'harga_beli' => 487500, 'harga_jual' => 525000, 'stok' => 28],
    ['nama' => 'IR 42 MERCY 50KG', 'harga_beli' => 740000, 'harga_jual' => 860000, 'stok' => 50],
    ['nama' => 'BUNGA 10KG', 'harga_beli' => 127500, 'harga_jual' => 150000, 'stok' => 10],
    ['nama' => 'DS WARNA 50kg', 'harga_beli' => 607500, 'harga_jual' => 750000, 'stok' => 60],
    ['nama' => 'BELALANG 50KG', 'harga_beli' => 715000, 'harga_jual' => 765000, 'stok' => 50],
    ['nama' => 'PAKISTAN 50KG', 'harga_beli' => 595000, 'harga_jual' => 640000, 'stok' => 50],
    ['nama' => 'ROJOLELE 20KG', 'harga_beli' => 273000, 'harga_jual' => 295000, 'stok' => 20],
    ['nama' => 'MANGKOK 20KG', 'harga_beli' => 298000, 'harga_jual' => 330000, 'stok' => 20],
    ['nama' => 'IR 42 BD 50KG', 'harga_beli' => 835000, 'harga_jual' => 460000, 'stok' => 50],
    ['nama' => 'BELALANG 25kg', 'harga_beli' => 330750, 'harga_jual' => 390000, 'stok' => 25],
    ['nama' => 'DS WARNA 50KG', 'harga_beli' => 682800, 'harga_jual' => 750000, 'stok' => 50],
    ['nama' => 'MAWAR 25KG', 'harga_beli' => 341250, 'harga_jual' => 365000, 'stok' => 25],
    ['nama' => 'BELALANG 10KG', 'harga_beli' => 140000, 'harga_jual' => 160000, 'stok' => 10],
    ['nama' => 'DS WARNA 50KG (2)', 'harga_beli' => 682500, 'harga_jual' => 750000, 'stok' => 50],
    ['nama' => 'DS A 50KG', 'harga_beli' => 672500, 'harga_jual' => 725000, 'stok' => 50],
    ['nama' => 'BELALANG 25KG', 'harga_beli' => 350000, 'harga_jual' => 390000, 'stok' => 25],
    ['nama' => 'DS A 50KG (2)', 'harga_beli' => 670000, 'harga_jual' => 725000, 'stok' => 50],
    ['nama' => 'BELALANG 50KG (2)', 'harga_beli' => 715000, 'harga_jual' => 765000, 'stok' => 50],
];

$result = [
    'status' => 'error',
    'message' => '',
    'inserted' => 0,
    'failed' => 0,
    'errors' => []
];

try {
    $conn->set_charset("utf8mb4");
    
    // Get highest existing product code
    $q = $conn->query("SELECT kode FROM produk ORDER BY kode DESC LIMIT 1");
    $lastCode = $q->fetch_assoc();
    
    // Parse last code number (BR001 -> 1)
    $nextNum = 1;
    if ($lastCode && preg_match('/BR(\d+)/', $lastCode['kode'], $m)) {
        $nextNum = (int)$m[1] + 1;
    }
    
    foreach ($products as $idx => $product) {
        // Generate product code
        $kode = 'BR' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
        $nextNum++;
        
        $stmt = $conn->prepare("
            INSERT INTO produk (kode, nama, harga_beli, harga_jual, stok, is_active, satuan_default)
            VALUES (?, ?, ?, ?, ?, 1, 'kg')
        ");
        
        if (!$stmt) {
            $result['errors'][] = "Error prepare stmt: " . $conn->error;
            $result['failed']++;
            continue;
        }
        
        $stmt->bind_param(
            "ssddi",
            $kode,
            $product['nama'],
            $product['harga_beli'],
            $product['harga_jual'],
            $product['stok']
        );
        
        if ($stmt->execute()) {
            $result['inserted']++;
            $result['errors'][] = "✓ {$product['nama']} (Kode: $kode) berhasil diinput";
        } else {
            $result['failed']++;
            $result['errors'][] = "✗ {$product['nama']}: " . $stmt->error;
        }
        $stmt->close();
    }
    
    if ($result['inserted'] > 0) {
        $result['status'] = 'success';
        $result['message'] = "Total {$result['inserted']} produk berhasil diinput";
    } else {
        $result['message'] = "Gagal memasukkan produk";
    }
    
} catch (Exception $e) {
    $result['message'] = "Error: " . $e->getMessage();
}

// Return JSON response
header('Content-Type: application/json');
echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
