<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ensure kode_bar column exists
    $chk = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$chk || $chk->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    $id = intval($_POST['id'] ?? 0);
    $kode = trim($_POST['kode'] ?? '');
    $kode_bar = trim($_POST['kode_bar'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $harga_beli = floatval($_POST['harga_beli'] ?? 0);
    $harga_jual = floatval($_POST['harga_jual'] ?? 0);
    $stok = intval($_POST['stok'] ?? 0);

    if ($id <= 0 || empty($kode) || empty($nama) || $harga_beli <= 0 || $harga_jual <= 0 || $stok < 0) {
        echo "<script>alert('Data tidak valid. Pastikan semua field diisi dengan benar.'); window.location='products.php';</script>";
        exit;
    }

    // Check kode uniqueness (ignore current record)
    $pk = $conn->prepare("SELECT id FROM produk WHERE kode = ? AND id <> ? LIMIT 1");
    $pk->bind_param("si", $kode, $id);
    $pk->execute();
    $pk->store_result();
    if ($pk->num_rows > 0) {
        echo "<script>alert('Kode produk sudah digunakan.'); window.location='products.php';</script>";
        exit;
    }

    // Check kode_bar uniqueness if provided
    if (!empty($kode_bar)) {
        $pb = $conn->prepare("SELECT id FROM produk WHERE kode_bar = ? AND id <> ? LIMIT 1");
        $pb->bind_param("si", $kode_bar, $id);
        $pb->execute();
        $pb->store_result();
        if ($pb->num_rows > 0) {
            echo "<script>alert('Barcode/kode_bar sudah digunakan.'); window.location='products.php';</script>";
            exit;
        }
    }

    $stmt = $conn->prepare("UPDATE produk SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ? WHERE id = ?");
    $stmt->bind_param("sssddii", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok, $id);

    if ($stmt->execute()) {
        echo "<script>alert('Produk berhasil diupdate'); window.location='products.php';</script>";
    } else {
        echo "<script>alert('Gagal update: " . addslashes($stmt->error) . "'); window.location='products.php';</script>";
    }
    $stmt->close();
    
} else {
    header("Location: products.php");
}
?>
