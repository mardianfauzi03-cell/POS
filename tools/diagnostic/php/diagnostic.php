<?php
/**
 * Comprehensive Database Diagnostic
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/config/db.php';

echo "<!DOCTYPE html>";
echo "<html>";
echo "<head><meta charset='UTF-8'><style>";
echo "body { font-family: Arial; margin: 20px; }";
echo "h2 { color: #2ecc71; border-bottom: 2px solid #2ecc71; padding-bottom: 10px; }";
echo "h3 { color: #3498db; }";
echo "table { border-collapse: collapse; width: 100%; margin-top: 10px; }";
echo "table, th, td { border: 1px solid #ddd; }";
echo "th, td { padding: 8px; text-align: left; }";
echo "th { background-color: #34495e; color: white; }";
echo ".error { background-color: #e74c3c; color: white; padding: 10px; margin: 10px 0; border-radius: 5px; }";
echo ".success { background-color: #2ecc71; color: white; padding: 10px; margin: 10px 0; border-radius: 5px; }";
echo ".warning { background-color: #f39c12; color: white; padding: 10px; margin: 10px 0; border-radius: 5px; }";
echo "pre { background-color: #ecf0f1; padding: 10px; border-radius: 5px; overflow-x: auto; }";
echo "</style></head>";
echo "<body>";

echo "<h1>🔍 Database Diagnostic Report</h1>";

// Test 1: Database Connection
echo "<h2>✓ Test 1: Database Connection</h2>";
if ($conn->connect_error) {
    echo "<div class='error'>❌ Connection Failed: " . $conn->connect_error . "</div>";
    exit;
} else {
    echo "<div class='success'>✅ Connected to database: " . $conn->connect_error . "</div>";
}

// Test 2: Check if tables exist
echo "<h2>✓ Test 2: Check Tables Existence</h2>";

$tables_to_check = ['log_aktivitas', 'penyesuaian_stok', 'produk', 'pengguna'];

foreach ($tables_to_check as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result && $result->num_rows > 0) {
        echo "<div class='success'>✅ Table '$table' EXISTS</div>";
    } else {
        echo "<div class='error'>❌ Table '$table' DOES NOT EXIST</div>";
    }
}

// Test 3: Check log_aktivitas structure
echo "<h2>✓ Test 3: log_aktivitas Structure</h2>";
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result && $result->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
        echo "<tr>";
        echo "<td><strong>" . $row['Field'] . "</strong></td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . ($row['Default'] ?: '-') . "</td>";
        echo "<td>" . $row['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check required columns
    $required = ['id', 'deskripsi', 'tabel', 'tabel_id', 'dibuat_pada', 'pengguna_id'];
    echo "<h3>Required Columns Check:</h3>";
    foreach ($required as $col) {
        if (in_array($col, $columns)) {
            echo "<div class='success'>✅ Column '$col' exists</div>";
        } else {
            echo "<div class='error'>❌ Column '$col' is MISSING</div>";
        }
    }
} else {
    echo "<div class='error'>❌ Table 'log_aktivitas' not found</div>";
}

// Test 4: Check penyesuaian_stok structure
echo "<h2>✓ Test 4: penyesuaian_stok Structure</h2>";
$result = $conn->query("DESCRIBE penyesuaian_stok");
if ($result && $result->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
        echo "<tr>";
        echo "<td><strong>" . $row['Field'] . "</strong></td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . ($row['Default'] ?: '-') . "</td>";
        echo "<td>" . $row['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check required columns
    $required = ['id', 'produk_id', 'jumlah', 'tipe_penyesuaian', 'pengguna_id', 'tanggal_penyesuaian'];
    echo "<h3>Required Columns Check:</h3>";
    foreach ($required as $col) {
        if (in_array($col, $columns)) {
            echo "<div class='success'>✅ Column '$col' exists</div>";
        } else {
            echo "<div class='error'>❌ Column '$col' is MISSING</div>";
        }
    }
} else {
    echo "<div class='error'>❌ Table 'penyesuaian_stok' not found</div>";
}

// Test 5: Check produk table structure
echo "<h2>✓ Test 5: produk Table Structure</h2>";
$result = $conn->query("DESCRIBE produk");
if ($result && $result->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>Field</th><th>Type</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr><td><strong>" . $row['Field'] . "</strong></td><td>" . $row['Type'] . "</td></tr>";
    }
    echo "</table>";
} else {
    echo "<div class='warning'>⚠️ Table 'produk' not found (required for joins)</div>";
}

// Test 6: Check pengguna table structure
echo "<h2>✓ Test 6: pengguna Table Structure</h2>";
$result = $conn->query("DESCRIBE pengguna");
if ($result && $result->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>Field</th><th>Type</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr><td><strong>" . $row['Field'] . "</strong></td><td>" . $row['Type'] . "</td></tr>";
    }
    echo "</table>";
} else {
    echo "<div class='warning'>⚠️ Table 'pengguna' not found (required for joins)</div>";
}

// Test 7: Test queries
echo "<h2>✓ Test 7: Test Queries</h2>";

echo "<h3>log_aktivitas Query:</h3>";
$test_sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, 
             p.nama_lengkap as nama_pengguna, p.nama_pengguna as username
             FROM log_aktivitas la 
             LEFT JOIN pengguna p ON la.pengguna_id = p.id 
             ORDER BY la.dibuat_pada DESC
             LIMIT 0, 20";

echo "<pre>$test_sql</pre>";

$stmt = $conn->prepare($test_sql);
if ($stmt) {
    echo "<div class='success'>✅ Query prepared successfully</div>";
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "<div class='success'>✅ Query executed successfully. Rows: " . $result->num_rows . "</div>";
    } else {
        echo "<div class='error'>❌ Execute error: " . $stmt->error . "</div>";
    }
    $stmt->close();
} else {
    echo "<div class='error'>❌ Prepare error: " . $conn->error . "</div>";
}

echo "<h3>penyesuaian_stok Query:</h3>";
$test_sql = "SELECT ps.id, ps.produk_id, ps.jumlah, ps.tipe_penyesuaian, ps.keterangan, 
             ps.tanggal_penyesuaian, p.nama, p.kode, p.stok,
             pg.nama_lengkap as nama_pengguna
             FROM penyesuaian_stok ps
             LEFT JOIN produk p ON ps.produk_id = p.id
             LEFT JOIN pengguna pg ON ps.pengguna_id = pg.id
             ORDER BY ps.tanggal_penyesuaian DESC
             LIMIT 0, 20";

echo "<pre>$test_sql</pre>";

$stmt = $conn->prepare($test_sql);
if ($stmt) {
    echo "<div class='success'>✅ Query prepared successfully</div>";
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        echo "<div class='success'>✅ Query executed successfully. Rows: " . $result->num_rows . "</div>";
    } else {
        echo "<div class='error'>❌ Execute error: " . $stmt->error . "</div>";
    }
    $stmt->close();
} else {
    echo "<div class='error'>❌ Prepare error: " . $conn->error . "</div>";
}

// Test 8: Summary
echo "<h2>✓ Test 8: Summary</h2>";

// Count data in each table
$result = $conn->query("SELECT COUNT(*) as cnt FROM log_aktivitas");
$log_count = $result->fetch_assoc()['cnt'];

$result = $conn->query("SELECT COUNT(*) as cnt FROM penyesuaian_stok");
$stok_count = $result->fetch_assoc()['cnt'];

echo "<table>";
echo "<tr><th>Table</th><th>Records</th></tr>";
echo "<tr><td>log_aktivitas</td><td>" . $log_count . "</td></tr>";
echo "<tr><td>penyesuaian_stok</td><td>" . $stok_count . "</td></tr>";
echo "</table>";

echo "<div class='success'>";
echo "<strong>✅ All tests completed!</strong><br>";
echo "If all items above are green, the modules should work without errors.<br>";
echo "<a href='/pos%20beras/modules/log_aktivitas/log_aktivitas.php'>→ Open Log Aktivitas Module</a><br>";
echo "<a href='/pos%20beras/modules/penyesuaian_stok/penyesuaian_stok.php'>→ Open Penyesuaian Stok Module</a>";
echo "</div>";

$conn->close();
echo "</body></html>";
?>
