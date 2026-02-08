<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    if ($action == 'add') {
        $nama_satuan = trim($_POST['nama_satuan']);
        $berat_kg = floatval($_POST['berat_kg']);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama satuan dan berat harus diisi dengan benar'];
            $redirect = isset($_POST['source']) && $_POST['source'] == 'products' ? 'products.php' : 'multisatuan.php';
            header("Location: $redirect");
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO satuan (nama_satuan, berat_kg, deskripsi) VALUES (?, ?, ?)");
        $stmt->bind_param("sds", $nama_satuan, $berat_kg, $deskripsi);
        
        if ($stmt->execute()) {
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil ditambahkan'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
        }
        $stmt->close();
        
        // Redirect ke products.php jika dipanggil dari form quick add, multisatuan.php jika dari multisatuan page
        $redirect = isset($_POST['source']) && $_POST['source'] == 'products' ? 'products.php' : 'multisatuan.php';
        header("Location: $redirect");
        exit;

    } elseif ($action == 'edit') {
        $id = $_POST['id'];
        $nama_satuan = trim($_POST['nama_satuan']);
        $berat_kg = floatval($_POST['berat_kg']);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama satuan dan berat harus diisi dengan benar'];
            header("Location: multisatuan.php");
            exit;
        }

        $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, berat_kg=?, deskripsi=? WHERE id=?");
        $stmt->bind_param("sdsi", $nama_satuan, $berat_kg, $deskripsi, $id);
        
        if ($stmt->execute()) {
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil diupdate'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
        }
        $stmt->close();
        header("Location: multisatuan.php");
        exit;
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    // Check foreign key constraint
    $check_sql = "SELECT COUNT(*) as total FROM produk_satuan WHERE satuan_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if ($check_result['total'] > 0) {
        $_SESSION['alert'] = ['type' => 'warning', 'message' => 'Gagal menghapus satuan! Satuan ini masih digunakan oleh ' . $check_result['total'] . ' produk. Hapus relasi produk terlebih dahulu.'];
        header("Location: multisatuan.php");
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Satuan berhasil dihapus'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
    }
    $stmt->close();
    header("Location: multisatuan.php");
    exit;
}

$conn->close();
?>