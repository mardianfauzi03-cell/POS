<?php
// File untuk menjalankan migrasi tabel pengaturan
session_start();

// Cek apakah sudah login
if (!isset($_SESSION['loggedin'])) {
    header('Location: login.php');
    exit;
}

include 'db.php';

$success = true;
$messages = [];

// 1. Create table
$create_table_sql = "
    CREATE TABLE IF NOT EXISTS pengaturan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_toko VARCHAR(255) NOT NULL,
        alamat_toko TEXT,
        no_tlp_toko VARCHAR(20),
        footer_struk TEXT,
        dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )
";

if ($conn->query($create_table_sql)) {
    $messages[] = "✓ Tabel 'pengaturan' berhasil dibuat atau sudah ada";
} else {
    $success = false;
    $messages[] = "✗ Error membuat table: " . $conn->error;
}

// 2. Check if record exists, if not insert default
$check_query = "SELECT COUNT(*) as count FROM pengaturan WHERE id = 1";
$check_result = $conn->query($check_query);
$check_row = $check_result->fetch_assoc();

if ($check_row['count'] == 0) {
    $insert_sql = "INSERT INTO pengaturan (nama_toko, alamat_toko, no_tlp_toko, footer_struk) 
                   VALUES ('PJB PUSAT JAJANAN BOGOR', 'Jl. Veteran III Tapos Citapen . jembatan citapen', '08123456789', 'Terima Kasih Atas Kunjungannya')";
    
    if ($conn->query($insert_sql)) {
        $messages[] = "✓ Data default berhasil dimasukkan";
    } else {
        $success = false;
        $messages[] = "✗ Error memasukkan data: " . $conn->error;
    }
} else {
    $messages[] = "✓ Data default sudah ada";
}

$conn->close();

// Display result
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migrasi Database - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; display: flex; align-items: center; }
        .migration-container { max-width: 600px; margin: auto; }
        .alert { font-family: 'Courier New', monospace; }
    </style>
</head>
<body>
    <div class="migration-container">
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <h4 class="alert-heading"><i class="fas fa-check-circle"></i> Migrasi Berhasil!</h4>
                <hr>
                <?php foreach ($messages as $msg): ?>
                    <div><?php echo $msg; ?></div>
                <?php endforeach; ?>
                <hr>
                <p class="mb-0">Tabel pengaturan sudah siap digunakan. Menu Pengaturan Aplikasi sekarang aktif dengan fitur:</p>
                <ul class="mt-2 mb-0">
                    <li>Edit nama toko</li>
                    <li>Edit alamat toko</li>
                    <li>Edit nomor telepon toko</li>
                    <li>Edit footer struk penjualan</li>
                </ul>
                <hr>
                <a href="settings.php" class="btn btn-success">
                    <i class="fas fa-arrow-right"></i> Lanjut ke Pengaturan
                </a>
            </div>
        <?php else: ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <h4 class="alert-heading"><i class="fas fa-exclamation-circle"></i> Migrasi Gagal!</h4>
                <hr>
                <?php foreach ($messages as $msg): ?>
                    <div><?php echo $msg; ?></div>
                <?php endforeach; ?>
                <hr>
                <a href="javascript:history.back()" class="btn btn-danger">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
            </div>
        <?php endif; ?>
    </div>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</body>
</html>
