<?php
session_start();

// Cek apakah user sudah login dan adalah admin
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_toko = trim($_POST['nama_toko'] ?? '');
    $alamat_toko = trim($_POST['alamat_toko'] ?? '');
    $no_tlp_toko = trim($_POST['no_tlp_toko'] ?? '');
    $footer_struk = trim($_POST['footer_struk'] ?? '');

    // Validasi
    if (empty($nama_toko)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Nama toko tidak boleh kosong!'
        ];
        header('Location: settings.php');
        exit;
    }

    // Cek apakah tabel pengaturan ada
    $table_check = $conn->query("SHOW TABLES LIKE 'pengaturan'");
    if ($table_check->num_rows == 0) {
        // Buat tabel jika tidak ada
        $create_table = "
            CREATE TABLE pengaturan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_toko VARCHAR(255) NOT NULL,
                alamat_toko TEXT,
                no_tlp_toko VARCHAR(20),
                footer_struk TEXT,
                dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table)) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error: Tidak dapat membuat tabel pengaturan. ' . $conn->error
            ];
            header('Location: settings.php');
            exit;
        }
        
        // Insert default record
        $insert_default = "INSERT INTO pengaturan (nama_toko, alamat_toko, no_tlp_toko, footer_struk) 
                          VALUES ('PJB PUSAT JAJANAN BOGOR', 'Jl. Veteran III Tapos Citapen . jembatan citapen', '08123456789', 'Terima Kasih Atas Kunjungannya')";
        $conn->query($insert_default);
    }

    // Update settings (hanya ada satu record dengan id = 1)
    $query = "UPDATE pengaturan SET nama_toko = ?, alamat_toko = ?, no_tlp_toko = ?, footer_struk = ? WHERE id = 1";
    
    if (!$stmt = $conn->prepare($query)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error prepare: ' . $conn->error
        ];
        header('Location: settings.php');
        exit;
    }
    
    if (!$stmt->bind_param('ssss', $nama_toko, $alamat_toko, $no_tlp_toko, $footer_struk)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error bind_param: ' . $stmt->error
        ];
        header('Location: settings.php');
        exit;
    }

    if ($stmt->execute()) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Pengaturan aplikasi berhasil diperbarui!'
        ];
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error: ' . $stmt->error
        ];
    }

    $stmt->close();
    header('Location: settings.php');
    exit;
}

$conn->close();
?>
