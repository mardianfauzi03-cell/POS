<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    if ($action == 'add') {
        $nama_satuan = trim($_POST['nama_satuan']);
        $berat_kg = floatval($_POST['berat_kg']);
        $konversi = floatval($_POST['konversi'] ?? 1);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0 || $konversi <= 0) {
            echo "<script>alert('Nama satuan, berat, dan konversi harus diisi dengan benar'); window.location='multisatuan.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO satuan (nama_satuan, berat_kg, konversi, deskripsi) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("sdds", $nama_satuan, $berat_kg, $konversi, $deskripsi);
        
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
        $konversi = floatval($_POST['konversi'] ?? 1);
        $deskripsi = trim($_POST['deskripsi']);

        if (empty($nama_satuan) || $berat_kg <= 0 || $konversi <= 0) {
            echo "<script>alert('Nama satuan, berat, dan konversi harus diisi dengan benar'); window.location='multisatuan.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("UPDATE satuan SET nama_satuan=?, berat_kg=?, konversi=?, deskripsi=? WHERE id=?");
        $stmt->bind_param("sddsi", $nama_satuan, $berat_kg, $konversi, $deskripsi, $id);
        
        if ($stmt->execute()) {
            echo "<script>alert('Satuan berhasil diupdate'); window.location='multisatuan.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='multisatuan.php';</script>";
        }
        $stmt->close();
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    // Hapus relasi produk_satuan dulu sebelum delete satuan
    $deleteRelasi = $conn->prepare("DELETE FROM produk_satuan WHERE satuan_id=?");
    $deleteRelasi->bind_param("i", $id);
    $deleteRelasi->execute();
    $deleteRelasi->close();

    // Sekarang hapus satuan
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