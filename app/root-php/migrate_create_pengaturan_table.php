<?php
// Simple migration to ensure `pengaturan` table exists and has a default row (id=1).
require_once dirname(__DIR__, 2) . '/config/db.php';

if (!isset($conn)) {
    echo "Database connection not available.\n";
    exit(1);
}

$create = "CREATE TABLE IF NOT EXISTS pengaturan (
  id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
  nama_toko VARCHAR(255) DEFAULT 'POS Toko Beras',
  alamat_toko VARCHAR(512) DEFAULT '',
  no_tlp_toko VARCHAR(50) DEFAULT '',
  footer_struk TEXT,
  ukuran_kertas_struk VARCHAR(10) DEFAULT '58',
  mode_pembulatan VARCHAR(20) DEFAULT 'none',
  print_penjualan_size VARCHAR(10) DEFAULT '58',
  print_pembeli_size VARCHAR(10) DEFAULT '58',
  print_retur_size VARCHAR(10) DEFAULT '58',
  print_hutang_size VARCHAR(10) DEFAULT 'A4',
  print_pulang_size VARCHAR(10) DEFAULT 'A4',
  print_laporan_size VARCHAR(10) DEFAULT 'A4',
  printer_penjualan VARCHAR(50) DEFAULT '',
  printer_laporan VARCHAR(50) DEFAULT '',
  nama_printer_penjualan VARCHAR(255) DEFAULT '',
  nama_printer_laporan VARCHAR(255) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if ($conn->query($create) === TRUE) {
    echo "pengaturan table created or already exists.\n";
} else {
    echo "Error creating pengaturan table: " . $conn->error . "\n";
    exit(1);
}

// Ensure a default row with id=1 exists
$check = $conn->query("SELECT COUNT(*) as cnt FROM pengaturan WHERE id = 1");
if ($check) {
    $row = $check->fetch_assoc();
    if (isset($row['cnt']) && (int)$row['cnt'] === 0) {
        $insert = $conn->prepare("INSERT INTO pengaturan (id, nama_toko, alamat_toko, no_tlp_toko, footer_struk) VALUES (1, ?, '', '', '')");
        $defaultName = 'POS Toko Beras';
        $insert->bind_param('s', $defaultName);
        if ($insert->execute()) {
            echo "Inserted default pengaturan row (id=1).\n";
        } else {
            echo "Failed to insert default row: " . $conn->error . "\n";
            exit(1);
        }
    } else {
        echo "Default pengaturan row already present.\n";
    }
} else {
    echo "Failed to check pengaturan rows: " . $conn->error . "\n";
    exit(1);
}

echo "Migration complete.\n";
