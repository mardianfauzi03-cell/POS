<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'];
    $name = trim($_POST['nama']);
    $kategori_id = $_POST['kategori_id'];
    $cost_price = floatval($_POST['harga_beli']);
    $price = floatval($_POST['harga_jual']);
    $stock = intval($_POST['stok']);

    // Validation
    if (empty($name) || empty($kategori_id) || $cost_price <= 0 || $price <= 0 || $stock < 0) {
        echo "<script>alert('Data tidak valid. Pastikan semua field diisi dengan benar.'); window.location='products.php';</script>";
        exit;
    }

    // Guard: jual tidak boleh lebih kecil dari modal
    if ($price < $cost_price) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => '❌ Harga jual tidak boleh lebih kecil dari harga modal. Harga jual (Rp ' . number_format($price, 0, ',', '.') . ') harus lebih besar atau sama dengan harga modal (Rp ' . number_format($cost_price, 0, ',', '.') . ')'
        ];
        echo "<script>window.location='products.php';</script>";
        exit;
    }

    // Use prepared statement for security
    $stmt = $conn->prepare("UPDATE produk SET nama=?, kategori_id=?, harga_beli=?, harga_jual=?, stok=? WHERE id=?");
    $stmt->bind_param("siddii", $name, $kategori_id, $cost_price, $price, $stock, $id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Produk berhasil diupdate'); window.location='products.php';</script>";
    } else {
        echo "Error: " . $stmt->error;
    }
    $stmt->close();
}
?>