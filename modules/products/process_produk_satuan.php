<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    if ($action == 'add') {
        $produk_id = $_POST['produk_id'];
        $satuan_id = $_POST['satuan_id'];
        $harga_jual = floatval($_POST['harga_jual']);

        if (empty($produk_id) || empty($satuan_id) || $harga_jual <= 0) {
            echo "<script>alert('Semua field harus diisi dengan benar'); window.location='multisatuan.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO produk_satuan (produk_id, satuan_id, harga_jual) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE harga_jual=?, updated_at=CURRENT_TIMESTAMP");
        $stmt->bind_param("iidd", $produk_id, $satuan_id, $harga_jual, $harga_jual);
        
        if ($stmt->execute()) {
            echo "<script>alert('Harga satuan berhasil ditambahkan/diupdate'); window.location='multisatuan.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
        }
        $stmt->close();
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    $stmt = $conn->prepare("DELETE FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Harga satuan berhasil dihapus'); window.location='multisatuan.php';</script>";
    } else {
        echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
    }
    $stmt->close();
} elseif (isset($_GET['action']) && $_GET['action'] == 'set_default') {
    $id = $_GET['id'];

    // First, get the produk_id for this unit
    $stmt = $conn->prepare("SELECT produk_id FROM produk_satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $produk_id = $row['produk_id'];
    $stmt->close();

    // Reset all defaults for this product
    $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=0 WHERE produk_id=?");
    $stmt->bind_param("i", $produk_id);
    $stmt->execute();
    $stmt->close();

    // Set this one as default
    $stmt = $conn->prepare("UPDATE produk_satuan SET is_default=1 WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    echo "<script>alert('Satuan default berhasil diubah'); window.location='multisatuan.php';</script>";
}

$conn->close();
?>