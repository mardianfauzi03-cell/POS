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
        $pajak_mode = in_array($_POST['pajak_penjualan_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_penjualan_mode'] : 'inherit';
        $pajak_persen = ($pajak_mode === 'custom' && $_POST['pajak_penjualan_persen'] !== '') ? max(0, min(100, floatval($_POST['pajak_penjualan_persen']))) : null;

        if (empty($nama_kategori)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama kategori tidak boleh kosong'];
            header("Location: kategori.php");
            exit;
        }

        $colCheck = $conn->query("SHOW COLUMNS FROM kategori LIKE 'nama_kategori'");
        $nameCol = ($colCheck && $colCheck->num_rows > 0) ? 'nama_kategori' : 'nama';
        $stmt = $conn->prepare("INSERT INTO kategori ({$nameCol}, deskripsi, pajak_penjualan_mode, pajak_penjualan_persen) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("sssd", $nama_kategori, $deskripsi, $pajak_mode, $pajak_persen);
        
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
        $id = intval($_POST['id']);
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $pajak_mode = in_array($_POST['pajak_penjualan_mode'] ?? 'inherit', ['inherit', 'custom', 'exempt'], true) ? $_POST['pajak_penjualan_mode'] : 'inherit';
        $pajak_persen = ($pajak_mode === 'custom' && $_POST['pajak_penjualan_persen'] !== '') ? max(0, min(100, floatval($_POST['pajak_penjualan_persen']))) : null;

        if (empty($nama_kategori)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Nama kategori tidak boleh kosong'];
            header("Location: kategori.php");
            exit;
        }

        $colCheck = $conn->query("SHOW COLUMNS FROM kategori LIKE 'nama_kategori'");
        $nameCol = ($colCheck && $colCheck->num_rows > 0) ? 'nama_kategori' : 'nama';
        $stmt = $conn->prepare("UPDATE kategori SET {$nameCol}=?, deskripsi=?, pajak_penjualan_mode=?, pajak_penjualan_persen=? WHERE id=?");
        $stmt->bind_param("sssdi", $nama_kategori, $deskripsi, $pajak_mode, $pajak_persen, $id);
        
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

    $colCheck = $conn->query("SHOW COLUMNS FROM kategori LIKE 'nama_kategori'");
    $nameCol = ($colCheck && $colCheck->num_rows > 0) ? 'nama_kategori' : 'nama';
    // Get kategori name for logging BEFORE deleting
    $getStmt = $conn->prepare("SELECT {$nameCol} AS nama_kategori FROM kategori WHERE id=?");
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