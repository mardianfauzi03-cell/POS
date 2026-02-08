<?php
session_start();

// Cek apakah user sudah login dan adalah admin
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Pastikan kolom printer ada di tabel pengaturan
    $columns_to_check = [
        'printer_penjualan' => "VARCHAR(10) DEFAULT '58'",
        'printer_laporan' => "VARCHAR(10) DEFAULT 'A4'",
        'nama_printer_penjualan' => "VARCHAR(255) DEFAULT ''",
        'nama_printer_laporan' => "VARCHAR(255) DEFAULT ''"
    ];
    
    foreach ($columns_to_check as $column => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$column'");
        if ($check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN $column $definition");
        }
    }
    
    // Cek apakah ini request untuk pengaturan printer saja
    $is_printer_only = isset($_POST['printer_penjualan']) || isset($_POST['printer_laporan']) || 
                       isset($_POST['nama_printer_penjualan']) || isset($_POST['nama_printer_laporan']);
    $is_toko_settings = isset($_POST['nama_toko']);
    
    if ($is_printer_only && !$is_toko_settings) {
        // Proses pengaturan printer saja
        $printer_penjualan = trim($_POST['printer_penjualan'] ?? '58');
        $printer_laporan = trim($_POST['printer_laporan'] ?? 'A4');
        $nama_printer_penjualan = trim($_POST['nama_printer_penjualan'] ?? '');
        $nama_printer_laporan = trim($_POST['nama_printer_laporan'] ?? '');
        
        // Update hanya pengaturan printer
        $check_settings = $conn->query("SELECT id FROM pengaturan WHERE id = 1");
        if ($check_settings->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE pengaturan SET 
                printer_penjualan = ?, 
                printer_laporan = ?,
                nama_printer_penjualan = ?,
                nama_printer_laporan = ?
                WHERE id = 1");
            $stmt->bind_param("ssss", $printer_penjualan, $printer_laporan, $nama_printer_penjualan, $nama_printer_laporan);
        } else {
            $stmt = $conn->prepare("INSERT INTO pengaturan (
                nama_toko, printer_penjualan, printer_laporan, nama_printer_penjualan, nama_printer_laporan
            ) VALUES ('POS Toko Beras', ?, ?, ?, ?)");
            $stmt->bind_param("ssss", $printer_penjualan, $printer_laporan, $nama_printer_penjualan, $nama_printer_laporan);
        }
        
        if ($stmt->execute()) {
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'Pengaturan printer berhasil disimpan!'
            ];
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Gagal menyimpan pengaturan printer: ' . $conn->error
            ];
        }
        $stmt->close();
        header('Location: modules/settings/settings.php');
        exit;
    }
    
    // Proses pengaturan toko
    $nama_toko = trim($_POST['nama_toko'] ?? '');
    $alamat_toko = trim($_POST['alamat_toko'] ?? '');
    $no_tlp_toko = trim($_POST['no_tlp_toko'] ?? '');
    $footer_struk = trim($_POST['footer_struk'] ?? '');
    $ukuran_kertas_struk = trim($_POST['ukuran_kertas_struk'] ?? '58');
    $mode_pembulatan = trim($_POST['mode_pembulatan'] ?? 'none');
    
    // Pengaturan Printer
    $print_penjualan_size = trim($_POST['print_penjualan_size'] ?? '58');
    $print_pembeli_size = trim($_POST['print_pembeli_size'] ?? '58');
    $print_retur_size = trim($_POST['print_retur_size'] ?? '58');
    $print_hutang_size = trim($_POST['print_hutang_size'] ?? 'A4');
    $print_pulang_size = trim($_POST['print_pulang_size'] ?? 'A4');
    $print_laporan_size = trim($_POST['print_laporan_size'] ?? 'A4');

    // Validasi
    if (empty($nama_toko)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Nama toko tidak boleh kosong!'
        ];
        header('Location: modules/settings/settings.php');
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
                ukuran_kertas_struk VARCHAR(10) DEFAULT '58',
                /* gunakan_berat removed from settings */
                mode_pembulatan VARCHAR(10) DEFAULT 'none',
                print_penjualan_size VARCHAR(10) DEFAULT '58',
                print_pembeli_size VARCHAR(10) DEFAULT '58',
                print_retur_size VARCHAR(10) DEFAULT '58',
                print_hutang_size VARCHAR(10) DEFAULT 'A4',
                print_pulang_size VARCHAR(10) DEFAULT 'A4',
                print_laporan_size VARCHAR(10) DEFAULT 'A4',
                dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table)) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error: Tidak dapat membuat tabel pengaturan. ' . $conn->error
            ];
            header('Location: modules/settings/settings.php');
            exit;
        }
        
        // Insert default record
        $insert_default = "INSERT INTO pengaturan (nama_toko, alamat_toko, no_tlp_toko, footer_struk, ukuran_kertas_struk, mode_pembulatan, print_penjualan_size, print_pembeli_size, print_retur_size, print_hutang_size, print_pulang_size, print_laporan_size) 
                  VALUES ('PJB PUSAT JAJANAN BOGOR', 'Jl. Veteran III Tapos Citapen . jembatan citapen', '08123456789', 'Terima Kasih Atas Kunjungannya', '58', 'none', '58', '58', '58', 'A4', 'A4', 'A4')";
        $conn->query($insert_default);
    } else {
        // Cek apakah kolom printer ada, jika tidak tambahkan
        $columns_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'print_penjualan_size'");
        if ($columns_check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_penjualan_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_pembeli_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_retur_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_hutang_size VARCHAR(10) DEFAULT 'A4'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_pulang_size VARCHAR(10) DEFAULT 'A4'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_laporan_size VARCHAR(10) DEFAULT 'A4'");
        }
        
        // Cek dan tambahkan kolom baru untuk nama printer
        $printer_name_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'printer_penjualan'");
        if ($printer_name_check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_penjualan VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_laporan VARCHAR(10) DEFAULT 'A4'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_penjualan VARCHAR(255) DEFAULT ''");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_laporan VARCHAR(255) DEFAULT ''");
        }
    }

    // Update settings (hanya ada satu record dengan id = 1)
    // Pastikan kolom ukuran_kertas_struk ada di tabel (untuk menghindari error jika tabel lama)
    $size_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'ukuran_kertas_struk'");
    if ($size_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN ukuran_kertas_struk VARCHAR(10) DEFAULT '58'");
    }
    // Pastikan kolom mode_pembulatan ada
    $mode_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'mode_pembulatan'");
    if ($mode_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN mode_pembulatan VARCHAR(20) DEFAULT 'none'");
    }

    $query = "UPDATE pengaturan SET nama_toko = ?, alamat_toko = ?, no_tlp_toko = ?, footer_struk = ?, ukuran_kertas_struk = ?, mode_pembulatan = ?, print_penjualan_size = ?, print_pembeli_size = ?, print_retur_size = ?, print_hutang_size = ?, print_pulang_size = ?, print_laporan_size = ? WHERE id = 1";
    
    if (!$stmt = $conn->prepare($query)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error prepare: ' . $conn->error
        ];
        header('Location: modules/settings/settings.php');
        exit;
    }
    
    if (!$stmt->bind_param('ssssssssssss', $nama_toko, $alamat_toko, $no_tlp_toko, $footer_struk, $ukuran_kertas_struk, $mode_pembulatan, $print_penjualan_size, $print_pembeli_size, $print_retur_size, $print_hutang_size, $print_pulang_size, $print_laporan_size)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error bind_param: ' . $stmt->error
        ];
        header('Location: modules/settings/settings.php');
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
    header('Location: modules/settings/settings.php');
    exit;
}

$conn->close();
?>
