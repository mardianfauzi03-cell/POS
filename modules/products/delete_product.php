<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/db.php';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Hapus produk
    $stmt = $conn->prepare("DELETE FROM produk WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Produk berhasil dihapus'); window.location='products.php';</script>";
    } else {
        echo "<script>alert('Gagal menghapus produk'); window.location='products.php';</script>";
    }
    $stmt->close();
} else {
    header("Location: products.php");
}
?>
