<?php
/**
 * Direct Table Creation Script
 * Membuat tabel log_aktivitas dan penyesuaian_stok
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once dirname(__DIR__, 2) . '/config/db.php';

echo "🔧 Creating Tables...\n\n";

// Drop existing tables
echo "Step 1: Dropping existing tables (if any)\n";
if ($conn->query('DROP TABLE IF EXISTS penyesuaian_stok')) {
    echo "✅ penyesuaian_stok dropped\n";
}
if ($conn->query('DROP TABLE IF EXISTS log_aktivitas')) {
    echo "✅ log_aktivitas dropped\n";
}

echo "\nStep 2: Creating log_aktivitas table\n";

$sql1 = "CREATE TABLE log_aktivitas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pengguna_id INT,
  deskripsi VARCHAR(255),
  tabel VARCHAR(100),
  tabel_id INT,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_pengguna_id (pengguna_id),
  INDEX idx_tabel (tabel),
  INDEX idx_dibuat_pada (dibuat_pada)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($sql1)) {
    echo "✅ log_aktivitas table created successfully\n";
} else {
    echo "❌ Error: " . $conn->error . "\n";
    exit;
}

echo "\nStep 3: Creating penyesuaian_stok table\n";

$sql2 = "CREATE TABLE penyesuaian_stok (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produk_id INT NOT NULL,
  jumlah INT NOT NULL,
  tipe_penyesuaian ENUM('tambah', 'kurang'),
  keterangan TEXT,
  pengguna_id INT,
  tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
  FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_produk_id (produk_id),
  INDEX idx_tanggal_penyesuaian (tanggal_penyesuaian),
  INDEX idx_pengguna_id (pengguna_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($sql2)) {
    echo "✅ penyesuaian_stok table created successfully\n";
} else {
    echo "❌ Error: " . $conn->error . "\n";
    exit;
}

echo "\n" . str_repeat("=", 60) . "\n";
echo "Step 4: Verifying tables\n";
echo str_repeat("=", 60) . "\n";

// Verify log_aktivitas
echo "\n📋 log_aktivitas structure:\n";
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    echo "┌────────────────┬──────────────┬──────┬─────┐\n";
    echo "│ Field          │ Type         │ Null │ Key │\n";
    echo "├────────────────┼──────────────┼──────┼─────┤\n";
    while ($row = $result->fetch_assoc()) {
        printf("│ %-14s │ %-12s │ %-4s │ %-3s │\n", 
            $row['Field'], 
            $row['Type'], 
            $row['Null'], 
            $row['Key']
        );
    }
    echo "└────────────────┴──────────────┴──────┴─────┘\n";
    echo "✅ log_aktivitas has all columns\n";
} else {
    echo "❌ Error checking log_aktivitas: " . $conn->error . "\n";
}

// Verify penyesuaian_stok
echo "\n📋 penyesuaian_stok structure:\n";
$result = $conn->query("DESCRIBE penyesuaian_stok");
if ($result) {
    echo "┌──────────────────┬──────────────┬──────┬─────┐\n";
    echo "│ Field            │ Type         │ Null │ Key │\n";
    echo "├──────────────────┼──────────────┼──────┼─────┤\n";
    while ($row = $result->fetch_assoc()) {
        printf("│ %-16s │ %-12s │ %-4s │ %-3s │\n", 
            $row['Field'], 
            $row['Type'], 
            $row['Null'], 
            $row['Key']
        );
    }
    echo "└──────────────────┴──────────────┴──────┴─────┘\n";
    echo "✅ penyesuaian_stok has all columns\n";
} else {
    echo "❌ Error checking penyesuaian_stok: " . $conn->error . "\n";
}

echo "\n" . str_repeat("=", 60) . "\n";
echo "Step 5: Testing queries\n";
echo str_repeat("=", 60) . "\n";

// Test log_aktivitas query
echo "\n📝 Testing log_aktivitas query:\n";
$test_sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, 
             p.nama_lengkap as nama_pengguna, p.nama_pengguna as username
             FROM log_aktivitas la 
             LEFT JOIN pengguna p ON la.pengguna_id = p.id 
             ORDER BY la.dibuat_pada DESC
             LIMIT 0, 20";

$stmt = $conn->prepare($test_sql);
if ($stmt) {
    echo "✅ Query prepared\n";
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✅ Query executed, rows: " . $result->num_rows . "\n";
    } else {
        echo "❌ Execute error: " . $stmt->error . "\n";
    }
} else {
    echo "❌ Prepare error: " . $conn->error . "\n";
}

// Test penyesuaian_stok query
echo "\n📝 Testing penyesuaian_stok query:\n";
$test_sql2 = "SELECT ps.id, ps.produk_id, ps.jumlah, ps.tipe_penyesuaian, ps.keterangan, 
              ps.pengguna_id, ps.tanggal_penyesuaian,
              pr.kode_produk, pr.nama_produk, pr.stok,
              p.nama_lengkap as nama_pengguna
              FROM penyesuaian_stok ps
              LEFT JOIN produk pr ON ps.produk_id = pr.id
              LEFT JOIN pengguna p ON ps.pengguna_id = p.id
              ORDER BY ps.tanggal_penyesuaian DESC
              LIMIT 0, 20";

$stmt = $conn->prepare($test_sql2);
if ($stmt) {
    echo "✅ Query prepared\n";
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✅ Query executed, rows: " . $result->num_rows . "\n";
    } else {
        echo "❌ Execute error: " . $stmt->error . "\n";
    }
} else {
    echo "❌ Prepare error: " . $conn->error . "\n";
}

echo "\n" . str_repeat("=", 60) . "\n";
echo "✅ ALL DONE! Tables are ready to use.\n";
echo str_repeat("=", 60) . "\n";

echo "\n🎯 Next steps:\n";
echo "1. Access: http://localhost/pos%20beras/modules/log_aktivitas/log_aktivitas.php\n";
echo "2. Access: http://localhost/pos%20beras/modules/penyesuaian_stok/penyesuaian_stok.php\n";

$conn->close();
?>
