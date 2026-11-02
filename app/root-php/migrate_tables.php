<?php
require_once dirname(__DIR__, 2) . '/config/db.php';

echo "=== CREATING LOG_AKTIVITAS TABLE IF NOT EXISTS ===\n\n";

// Check if table exists
$check_table = $conn->query("SHOW TABLES LIKE 'log_aktivitas'");
if ($check_table->num_rows > 0) {
    echo "✅ log_aktivitas table already exists\n\n";
    
    // Check columns
    echo "=== CURRENT COLUMNS ===\n";
    $result = $conn->query("DESCRIBE log_aktivitas");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "  - " . $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    }
} else {
    echo "❌ log_aktivitas table does NOT exist, creating...\n\n";
    
    $create_sql = "CREATE TABLE log_aktivitas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pengguna_id INT,
        deskripsi VARCHAR(255),
        tabel VARCHAR(100),
        tabel_id INT,
        dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
        INDEX (pengguna_id),
        INDEX (tabel),
        INDEX (dibuat_pada)
    )";
    
    if ($conn->query($create_sql)) {
        echo "✅ log_aktivitas table created successfully\n\n";
    } else {
        echo "❌ Error creating log_aktivitas table: " . $conn->error . "\n";
    }
}

echo "\n=== CREATING PENYESUAIAN_STOK TABLE IF NOT EXISTS ===\n\n";

// Check if table exists
$check_table2 = $conn->query("SHOW TABLES LIKE 'penyesuaian_stok'");
if ($check_table2->num_rows > 0) {
    echo "✅ penyesuaian_stok table already exists\n\n";
    
    // Check columns
    echo "=== CURRENT COLUMNS ===\n";
    $result = $conn->query("DESCRIBE penyesuaian_stok");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            echo "  - " . $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    }
} else {
    echo "❌ penyesuaian_stok table does NOT exist, creating...\n\n";
    
    $create_sql2 = "CREATE TABLE penyesuaian_stok (
        id INT AUTO_INCREMENT PRIMARY KEY,
        produk_id INT NOT NULL,
        jumlah INT NOT NULL,
        tipe_penyesuaian ENUM('tambah', 'kurang'),
        keterangan TEXT,
        pengguna_id INT,
        tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
        FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
        INDEX (produk_id),
        INDEX (tanggal_penyesuaian),
        INDEX (pengguna_id)
    )";
    
    if ($conn->query($create_sql2)) {
        echo "✅ penyesuaian_stok table created successfully\n\n";
    } else {
        echo "❌ Error creating penyesuaian_stok table: " . $conn->error . "\n";
    }
}

$conn->close();
echo "\n✅ Migration completed!\n";
?>
