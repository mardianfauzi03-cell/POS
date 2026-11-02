<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

// Check menu access untuk products
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
enforceMenuAccess($conn, 'products');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';

    if ($action === '') {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Aksi tidak valid'];
        header("Location: kategori.php");
        exit;
    }

    if ($action == 'add') {
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (empty($nama_kategori)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama kategori tidak boleh kosong'];
            header("Location: kategori.php");
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)");
        $stmt->bind_param("ss", $nama_kategori, $deskripsi);
        
        if ($stmt->execute()) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                $kategori_id = $conn->insert_id;
                logActivity($conn, $user_id, "Tambah kategori produk - $nama_kategori", "kategori", $kategori_id);
            }
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Kategori berhasil ditambahkan'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
        }
        $stmt->close();
        header("Location: kategori.php");
        exit;

    } elseif ($action == 'edit') {
        $id = $_POST['id'];
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (empty($nama_kategori)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama kategori tidak boleh kosong'];
            header("Location: kategori.php");
            exit;
        }

        $stmt = $conn->prepare("UPDATE kategori SET nama_kategori=?, deskripsi=? WHERE id=?");
        $stmt->bind_param("ssi", $nama_kategori, $deskripsi, $id);
        
        if ($stmt->execute()) {
            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                logActivity($conn, $user_id, "Edit kategori produk - $nama_kategori", "kategori", $id);
            }
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Kategori berhasil diupdate'];
        } else {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
        }
        $stmt->close();
        header("Location: kategori.php");
        exit;
    }
} elseif (isset($_GET['action']) && $_GET['action'] == 'delete') {
    $id = $_GET['id'];

    // Get kategori name for logging BEFORE deleting
    $getStmt = $conn->prepare("SELECT nama_kategori FROM kategori WHERE id=?");
    $getStmt->bind_param("i", $id);
    $getStmt->execute();
    $getResult = $getStmt->get_result();
    $kategori = $getResult->fetch_assoc();
    $getStmt->close();

    $stmt = $conn->prepare("DELETE FROM kategori WHERE id=?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        // Log aktivitas
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id && $kategori) {
            logActivity($conn, $user_id, "Hapus kategori produk - " . $kategori['nama_kategori'], "kategori", $id);
        }
        $_SESSION['alert'] = ['type' => 'success', 'message' => 'Kategori berhasil dihapus'];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error: ' . $stmt->error];
    }
    header("Location: kategori.php");
    exit;
}

$conn->close();
?>