<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Check apakah produk masih digunakan di produk_satuan
    $checkStmt = $conn->prepare("SELECT COUNT(*) as total FROM produk_satuan WHERE produk_id = ?");
    $checkStmt->bind_param("i", $id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $checkRow = $checkResult->fetch_assoc();
    $checkStmt->close();
    
    if ($checkRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkRow['total'] . " data satuan.\\nHapus semua data satuan produk ini terlebih dahulu di menu Multi Satuan.'); window.location='products.php';</script>";
        exit;
    }
    
    // Check apakah produk masih digunakan di penjualan
    $checkSalesStmt = $conn->prepare("SELECT COUNT(*) as total FROM penjualan WHERE produk_id = ?");
    $checkSalesStmt->bind_param("i", $id);
    $checkSalesStmt->execute();
    $checkSalesResult = $checkSalesStmt->get_result();
    $checkSalesRow = $checkSalesResult->fetch_assoc();
    $checkSalesStmt->close();
    
    if ($checkSalesRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkSalesRow['total'] . " transaksi penjualan.\\nProduk yang sudah pernah dijual tidak dapat dihapus.'); window.location='products.php';</script>";
        exit;
    }
    
    // Check apakah produk masih digunakan di pembelian
    $checkPurchasesStmt = $conn->prepare("SELECT COUNT(*) as total FROM pembelian WHERE produk_id = ?");
    $checkPurchasesStmt->bind_param("i", $id);
    $checkPurchasesStmt->execute();
    $checkPurchasesResult = $checkPurchasesStmt->get_result();
    $checkPurchasesRow = $checkPurchasesResult->fetch_assoc();
    $checkPurchasesStmt->close();
    
    if ($checkPurchasesRow['total'] > 0) {
        echo "<script>alert('Gagal menghapus produk!\\n\\nProduk ini masih memiliki " . $checkPurchasesRow['total'] . " transaksi pembelian.\\nProduk yang sudah pernah dibeli tidak dapat dihapus.'); window.location='products.php';</script>";
        exit;
    }
    
    // Hapus produk (aman sekarang)
    $stmt = $conn->prepare("DELETE FROM produk WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        // Check if any rows were actually deleted
        if ($stmt->affected_rows > 0) {
            echo "<script>alert('Produk berhasil dihapus'); window.location='products.php';</script>";
        } else {
            echo "<script>alert('Produk dengan ID tersebut tidak ditemukan'); window.location='products.php';</script>";
        }
    } else {
        echo "<script>alert('Gagal menghapus produk: " . $stmt->error . "'); window.location='products.php';</script>";
    }
    $stmt->close();
} else {
    header("Location: products.php");
}
?>
?>
