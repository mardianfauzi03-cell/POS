<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}
include 'db.php';

// Ensure required columns exist
$conn->query("CREATE TABLE IF NOT EXISTS produk (id INT AUTO_INCREMENT PRIMARY KEY, kode VARCHAR(50) UNIQUE, nama VARCHAR(255) NOT NULL, harga_beli DECIMAL(10,2) NOT NULL, harga_jual DECIMAL(10,2) NOT NULL, stok INT NOT NULL, dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
$colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
if (!$colKb || $colKb->num_rows === 0) {
    $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
}
$colKat = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
if (!$colKat || $colKat->num_rows === 0) {
    $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL AFTER stok");
}

// If there are already products, don't add sample
$rc = $conn->query("SELECT COUNT(*) AS cnt FROM produk");
if ($rc && ($rowc = $rc->fetch_assoc()) && (int)$rowc['cnt'] > 0) {
    echo "<script>alert('Data produk sudah ada. Sample tidak ditambahkan.'); window.location='products.php';</script>";
    exit;
}

// Generate kode BR001 if not present
$kode = 'BR001';
$exists = $conn->query("SELECT id FROM produk WHERE kode='".$conn->real_escape_string($kode)."' LIMIT 1");
if ($exists && $exists->num_rows > 0) {
    $kode = 'BRTEST001';
}

$nama = 'Beras Premium';
$harga_beli = 50000;
$harga_jual = 60000;
$stok = 100;
$kode_bar = '1234567890';

$stmt = $conn->prepare("INSERT INTO produk (kode, kode_bar, nama, harga_beli, harga_jual, stok) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param('sssddi', $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok);

if ($stmt->execute()) {
    echo "<script>alert('Sample produk ditambahkan'); window.location='products.php';</script>";
} else {
    echo "<script>alert('Gagal menambahkan sample: " . addslashes($stmt->error) . "'); window.location='products.php';</script>";
}
$stmt->close();
?>
