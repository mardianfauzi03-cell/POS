<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';

    if ($action === '') {
        echo "<script>alert('Aksi tidak valid'); window.location='kategori.php';</script>";
        exit;
    }

    if ($action == 'add') {
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (empty($nama_kategori)) {
            echo "<script>alert('Nama kategori tidak boleh kosong'); window.location='kategori.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)");
        $stmt->bind_param("ss", $nama_kategori, $deskripsi);
        
        if ($stmt->execute()) {
            echo "<script>alert('Kategori berhasil ditambahkan'); window.location='kategori.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='kategori.php';</script>";
        }
        $stmt->close();

    } elseif ($action == 'edit') {
        $id = $_POST['id'];
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (empty($nama_kategori)) {
            echo "<script>alert('Nama kategori tidak boleh kosong'); window.location='kategori.php';</script>";
            exit;
        }

        $stmt = $conn->prepare("UPDATE kategori SET nama_kategori=?, deskripsi=? WHERE id=?");
        $stmt->bind_param("ssi", $nama_kategori, $deskripsi, $id);
        
        if ($stmt->execute()) {
            echo "<script>alert('Kategori berhasil diupdate'); window.location='kategori.php';</script>";
        } else {
            echo "<script>alert('Error: " . $stmt->error . "'); window.location='kategori.php';</script>";
        }
        $stmt->close();
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    $stmt = $conn->prepare("DELETE FROM kategori WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        echo "<script>alert('Kategori berhasil dihapus'); window.location='kategori.php';</script>";
    } else {
        echo "<script>alert('Error: " . $stmt->error . "'); window.location='kategori.php';</script>";
    }
    $stmt->close();
}

$conn->close();
?>