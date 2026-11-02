<?php
// Direct table creation script
include __DIR__ . '/config/db.php';

echo "<h2>🔧 Create Tables for Log Aktivitas & Penyesuaian Stok</h2>";

// Drop existing tables if they exist (optional - for testing only)
// $conn->query("DROP TABLE IF EXISTS penyesuaian_stok");
// $conn->query("DROP TABLE IF EXISTS log_aktivitas");

// Create log_aktivitas table
$sql_log = "CREATE TABLE IF NOT EXISTS log_aktivitas (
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
    echo "✅ log_aktivitas table created successfully<br>";
} else {
    echo "❌ Error creating log_aktivitas: " . $conn->error . "<br>";
}

// Create penyesuaian_stok table
$sql_stok = "CREATE TABLE IF NOT EXISTS penyesuaian_stok (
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
    echo "✅ penyesuaian_stok table created successfully<br>";
} else {
    echo "❌ Error creating penyesuaian_stok: " . $conn->error . "<br>";
}

echo "<hr>";

// Now show table structure
echo "<h3>✅ Table Structure - log_aktivitas:</h3>";
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td><strong>{$row['Field']}</strong></td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>" . ($row['Default'] ? $row['Default'] : '-') . "</td>";
        echo "<td>{$row['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<br>";
} else {
    echo "❌ ERROR: " . $conn->error;
}

echo "<h3>✅ Table Structure - penyesuaian_stok:</h3>";
$result = $conn->query("DESCRIBE penyesuaian_stok");
if ($result) {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td><strong>{$row['Field']}</strong></td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>" . ($row['Default'] ? $row['Default'] : '-') . "</td>";
        echo "<td>{$row['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<br>";
} else {
    echo "❌ ERROR: " . $conn->error;
}

echo "<hr>";
echo "<h3>📊 Test Query:</h3>";

// Test the actual query from log_aktivitas.php
$sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, 
        p.nama_lengkap as nama_pengguna, p.nama_pengguna as username
        FROM log_aktivitas la 
        LEFT JOIN pengguna p ON la.pengguna_id = p.id 
        ORDER BY la.dibuat_pada DESC
        LIMIT 0, 20";

echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 5px;'>";
echo htmlspecialchars($sql);
echo "</pre>";

$stmt = $conn->prepare($sql);
if ($stmt) {
    echo "✅ Query prepared successfully<br>";
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "✅ Query executed successfully<br>";
        echo "✅ Total rows: " . $result->num_rows . "<br>";
        echo "<br><strong>Sample data:</strong><br>";
        if ($result->num_rows > 0) {
            echo "<table border='1' cellpadding='10'>";
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                foreach ($row as $val) {
                    echo "<td>" . htmlspecialchars($val ?? '-') . "</td>";
                }
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<em>No data yet (empty table)</em>";
        }
    } else {
        echo "❌ Execute error: " . $stmt->error . "<br>";
    }
} else {
    echo "❌ Prepare error: " . $conn->error . "<br>";
}

echo "<hr>";
echo "<h3>✅ Ready to use!</h3>";
echo "Both tables are now created and ready. You can access:<br>";
echo "- <a href='/pos%20beras/modules/log_aktivitas/log_aktivitas.php' target='_blank'>Log Aktivitas Module</a><br>";
echo "- <a href='/pos%20beras/modules/penyesuaian_stok/penyesuaian_stok.php' target='_blank'>Penyesuaian Stok Module</a>";

$conn->close();
?>
