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
    $gunakan_berat = isset($_POST['gunakan_berat']) ? 1 : 0;
    $mode_pembulatan = trim($_POST['mode_pembulatan'] ?? 'none');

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
                gunakan_berat TINYINT(1) DEFAULT 0,
                mode_pembulatan VARCHAR(20) DEFAULT 'none',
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
        $insert_default = "INSERT INTO pengaturan (nama_toko, alamat_toko, no_tlp_toko, footer_struk, gunakan_berat, mode_pembulatan) 
                          VALUES ('PJB PUSAT JAJANAN BOGOR', 'Jl. Veteran III Tapos Citapen . jembatan citapen', '08123456789', 'Terima Kasih Atas Kunjungannya', 0, 'none')";
        $conn->query($insert_default);
    } else {
        // Pastikan kolom gunakan_berat dan mode_pembulatan ada
        $colCheck1 = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'gunakan_berat'");
        if ($colCheck1 && $colCheck1->num_rows === 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN gunakan_berat TINYINT(1) DEFAULT 0 AFTER footer_struk");
        }
        $colCheck2 = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'mode_pembulatan'");
        if ($colCheck2 && $colCheck2->num_rows === 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN mode_pembulatan VARCHAR(20) DEFAULT 'none' AFTER gunakan_berat");
        }
    }

    // Update settings (hanya ada satu record dengan id = 1)
    $query = "UPDATE pengaturan SET nama_toko = ?, alamat_toko = ?, no_tlp_toko = ?, footer_struk = ?, gunakan_berat = ?, mode_pembulatan = ? WHERE id = 1";
    
    if (!$stmt = $conn->prepare($query)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error prepare: ' . $conn->error
        ];
        header('Location: settings.php');
        exit;
    }
    
    if (!$stmt->bind_param('ssssss', $nama_toko, $alamat_toko, $no_tlp_toko, $footer_struk, $gunakan_berat, $mode_pembulatan)) {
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
