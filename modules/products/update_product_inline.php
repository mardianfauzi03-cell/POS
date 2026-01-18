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
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Data tidak valid. Pastikan semua field diisi dengan benar.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($harga_jual < $harga_beli) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal. Harga jual (Rp ' . number_format($harga_jual, 0, ',', '.') . ') harus lebih besar atau sama dengan harga modal (Rp ' . number_format($harga_beli, 0, ',', '.') . ')'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode uniqueness (ignore current record)
    $pk = $conn->prepare("SELECT id FROM produk WHERE kode = ? AND id <> ? LIMIT 1");
    $pk->bind_param("si", $kode, $id);
    $pk->execute();
    $pk->store_result();
    if ($pk->num_rows > 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Kode produk sudah digunakan.'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Check kode_bar uniqueness if provided
    if (!empty($kode_bar)) {
        $pb = $conn->prepare("SELECT id FROM produk WHERE kode_bar = ? AND id <> ? LIMIT 1");
        $pb->bind_param("si", $kode_bar, $id);
        $pb->execute();
        $pb->store_result();
        if ($pb->num_rows > 0) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => '❌ Barcode/kode_bar sudah digunakan.'
            ];
            echo "<script>window.location='products.php';</script>";
            exit;
        }
    }

    $stmt = $conn->prepare("UPDATE produk SET kode = ?, kode_bar = ?, nama = ?, harga_beli = ?, harga_jual = ?, stok = ? WHERE id = ?");
    $stmt->bind_param("sssddii", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok, $id);

    if ($stmt->execute()) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => '✓ Produk berhasil diupdate'
        ];
        echo "<script>window.location='products.php';</script>";
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Gagal update: ' . $stmt->error
        ];
        echo "<script>window.location='products.php';</script>";
    }
    $stmt->close();
    
} else {
    header("Location: products.php");
}
?>
