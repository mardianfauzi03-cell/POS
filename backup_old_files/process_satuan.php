<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    if ($action == 'add') {
        $nama_satuan = trim($_POST['nama_satuan']);
        $berat_kg = floatval($_POST['berat_kg']);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0) {
            echo "<script>alert('Nama satuan dan berat harus diisi dengan benar'); window.location='multisatuan.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO satuan (nama_satuan, berat_kg, deskripsi) VALUES (?, ?, ?)");
        $stmt->bind_param("sds", $nama_satuan, $berat_kg, $deskripsi);
        
        if ($stmt->execute()) {
            echo "<script>alert('Satuan berhasil ditambahkan'); window.location='multisatuan.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
        }
        $stmt->close();

    } elseif ($action == 'edit') {
        $id = $_POST['id'];
        $nama_satuan = trim($_POST['nama_satuan']);
        $berat_kg = floatval($_POST['berat_kg']);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0) {
            echo "<script>alert('Nama satuan dan berat harus diisi dengan benar'); window.location='multisatuan.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, berat_kg=?, deskripsi=? WHERE id=?");
        $stmt->bind_param("sdsi", $nama_satuan, $berat_kg, $deskripsi, $id);
        
        if ($stmt->execute()) {
            echo "<script>alert('Satuan berhasil diupdate'); window.location='multisatuan.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
        }
        $stmt->close();
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    $stmt = $conn->prepare("DELETE FROM satuan WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Satuan berhasil dihapus'); window.location='multisatuan.php';</script>";
    } else {
        echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
    }
    $stmt->close();
}

$conn->close();
?>