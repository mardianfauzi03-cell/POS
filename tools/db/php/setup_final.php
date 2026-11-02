<?php
/**
 * Setup Tables - Simplified Version
 */

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "pos_beras";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><style>";
echo "body { font-family: Arial; margin: 20px; background: #ecf0f1; }";
echo "h1 { color: #2c3e50; }";
echo ".success { background: #2ecc71; color: white; padding: 15px; margin: 10px 0; border-radius: 5px; }";
echo ".error { background: #e74c3c; color: white; padding: 15px; margin: 10px 0; border-radius: 5px; }";
echo ".warning { background: #f39c12; color: white; padding: 15px; margin: 10px 0; border-radius: 5px; }";
echo "</style></head><body>";

echo "<h1>⚙️ Setup Database Tables</h1>";

// Step 1: Drop existing tables
echo "<h2>Step 1: Cleaning up existing tables...</h2>";

$drop_penyesuaian = $conn->query("DROP TABLE IF EXISTS penyesuaian_stok");
if ($drop_penyesuaian) {
    echo "<div class='success'>✅ Dropped penyesuaian_stok (if existed)</div>";
} else {
    echo "<div class='error'>❌ Error dropping penyesuaian_stok: " . $conn->error . "</div>";
}

$drop_log = $conn->query("DROP TABLE IF EXISTS log_aktivitas");
if ($drop_log) {
    echo "<div class='success'>✅ Dropped log_aktivitas (if existed)</div>";
} else {
    echo "<div class='error'>❌ Error dropping log_aktivitas: " . $conn->error . "</div>";
}

// Step 2: Create log_aktivitas
echo "<h2>Step 2: Creating log_aktivitas table...</h2>";

$sql_log = "CREATE TABLE log_aktivitas (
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

if ($conn->query($sql_log)) {
    echo "<div class='success'>✅ log_aktivitas table created successfully</div>";
} else {
    echo "<div class='error'>❌ Error creating log_aktivitas: " . $conn->error . "</div>";
}

// Step 3: Create penyesuaian_stok
echo "<h2>Step 3: Creating penyesuaian_stok table...</h2>";

$sql_stok = "CREATE TABLE penyesuaian_stok (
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

if ($conn->query($sql_stok)) {
    echo "<div class='success'>✅ penyesuaian_stok table created successfully</div>";
} else {
    echo "<div class='error'>❌ Error creating penyesuaian_stok: " . $conn->error . "</div>";
}

// Step 4: Verify
echo "<h2>Step 4: Verifying tables...</h2>";

$result = $conn->query("SHOW TABLES LIKE 'log_aktivitas'");
if ($result && $result->num_rows > 0) {
    echo "<div class='success'>✅ log_aktivitas table verified</div>";
    
    // Get columns
    $cols_result = $conn->query("DESCRIBE log_aktivitas");
    echo "<div style='margin-left: 20px;'>";
    echo "Columns: ";
    $columns = [];
    while ($col = $cols_result->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
    echo implode(", ", $columns);
    echo "</div>";
} else {
    echo "<div class='error'>❌ log_aktivitas table NOT found</div>";
}

$result = $conn->query("SHOW TABLES LIKE 'penyesuaian_stok'");
if ($result && $result->num_rows > 0) {
    echo "<div class='success'>✅ penyesuaian_stok table verified</div>";
    
    // Get columns
    $cols_result = $conn->query("DESCRIBE penyesuaian_stok");
    echo "<div style='margin-left: 20px;'>";
    echo "Columns: ";
    $columns = [];
    while ($col = $cols_result->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
    echo implode(", ", $columns);
    echo "</div>";
} else {
    echo "<div class='error'>❌ penyesuaian_stok table NOT found</div>";
}

// Step 5: Test queries
echo "<h2>Step 5: Testing queries...</h2>";

$test_sql1 = "SELECT la.id, la.deskripsi FROM log_aktivitas la LIMIT 1";
$stmt = $conn->prepare($test_sql1);
if ($stmt) {
    if ($stmt->execute()) {
        echo "<div class='success'>✅ log_aktivitas query works</div>";
    } else {
        echo "<div class='error'>❌ log_aktivitas query error: " . $stmt->error . "</div>";
    }
} else {
    echo "<div class='error'>❌ log_aktivitas prepare error: " . $conn->error . "</div>";
}

$test_sql2 = "SELECT ps.id, ps.tipe_penyesuaian FROM penyesuaian_stok ps LIMIT 1";
$stmt = $conn->prepare($test_sql2);
if ($stmt) {
    if ($stmt->execute()) {
        echo "<div class='success'>✅ penyesuaian_stok query works</div>";
    } else {
        echo "<div class='error'>❌ penyesuaian_stok query error: " . $stmt->error . "</div>";
    }
} else {
    echo "<div class='error'>❌ penyesuaian_stok prepare error: " . $conn->error . "</div>";
}

// Final
echo "<h2>✅ Setup Complete!</h2>";
echo "<div class='success'>";
echo "<strong>Next steps:</strong><br>";
echo "<a href='/pos%20beras/modules/log_aktivitas/log_aktivitas.php' style='color: white; text-decoration: none;'>→ Open Log Aktivitas Module</a><br>";
echo "<a href='/pos%20beras/modules/penyesuaian_stok/penyesuaian_stok.php' style='color: white; text-decoration: none;'>→ Open Penyesuaian Stok Module</a>";
echo "</div>";

$conn->close();

echo "</body></html>";
?>
