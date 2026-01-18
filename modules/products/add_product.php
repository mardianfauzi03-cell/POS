<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

// Log untuk debugging
error_log("Add product form submitted: " . print_r($_POST, true));

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $kode = trim($_POST['kode']);
    $kode_bar = trim($_POST['barcode']); // Form uses 'barcode' but we save to 'kode_bar'
    $nama = trim($_POST['nama']);
    $harga_beli = floatval($_POST['harga_beli']);
    $harga_jual = floatval($_POST['harga_jual']);
    $stok = intval($_POST['stok']);
    $kategori_id = isset($_POST['kategori_id']) && !empty($_POST['kategori_id']) ? intval($_POST['kategori_id']) : 0;

    // Validation
    if (empty($kode) || empty($nama) || $harga_beli <= 0 || $harga_jual <= 0 || $stok < 0) {
        echo "<script>alert('Data tidak valid. Pastikan semua field diisi dengan benar.'); window.location='products.php';</script>";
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

    // Check if kode already exists
    $check = $conn->query("SELECT id FROM produk WHERE kode = '" . $conn->real_escape_string($kode) . "'");
    if ($check && $check->num_rows > 0) {
        echo "<script>alert('Kode produk sudah ada. Gunakan kode yang berbeda.'); window.location='products.php';</script>";
        exit;
    }

    // Ensure produk has kode_bar column
    $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$colKb || $colKb->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }

    // Check if barcode (kode_bar) already exists (if provided)
    if (!empty($kode_bar)) {
        $check = $conn->query("SELECT id FROM produk WHERE kode_bar = '" . $conn->real_escape_string($kode_bar) . "'");
        if ($check && $check->num_rows > 0) {
            echo "<script>alert('Barcode/kode_bar sudah ada. Gunakan nilai yang berbeda.'); window.location='products.php';</script>";
            exit;
        }
    }

    // Ensure produk has kategori_id column
    $col = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL");
    }

    if ($kategori_id > 0) {
        $stmt = $conn->prepare("INSERT INTO produk (kode, kode_bar, nama, harga_beli, harga_jual, stok, kategori_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssddii", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok, $kategori_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO produk (kode, kode_bar, nama, harga_beli, harga_jual, stok) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssddi", $kode, $kode_bar, $nama, $harga_beli, $harga_jual, $stok);
    }
    
    if ($stmt->execute()) {
        echo "<script>alert('Produk berhasil ditambahkan'); window.location='products.php';</script>";
    } else {
        echo "<script>alert('Error: " . $stmt->error . "'); window.location='products.php';</script>";
    }
    $stmt->close();
}
?>