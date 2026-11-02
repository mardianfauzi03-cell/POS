<?php
// Debug: Cek struktur tabel yang sebenarnya

include __DIR__ . '/config/db.php';

echo "<h2>🔍 Debug: Struktur Tabel Database</h2>";

// Cek tabel log_aktivitas
echo "<h3>log_aktivitas</h3>";
$result = $conn->query("DESCRIBE log_aktivitas");
if ($result) {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['Field']}</td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>{$row['Default']}</td>";
        echo "<td>{$row['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ ERROR: " . $conn->error;
}

echo "<hr>";

// Cek tabel penyesuaian_stok
echo "<h3>penyesuaian_stok</h3>";
$result = $conn->query("DESCRIBE penyesuaian_stok");
if ($result) {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['Field']}</td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>{$row['Default']}</td>";
        echo "<td>{$row['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ ERROR: " . $conn->error;
}

echo "<hr>";

// Cek apakah tabel ada
echo "<h3>Tabel yang ada di database:</h3>";
$result = $conn->query("SHOW TABLES");
$tables = [];
while ($row = $result->fetch_row()) {
    $tables[] = $row[0];
}
echo "<pre>";
print_r($tables);
echo "</pre>";

// Test query dari log_aktivitas.php
echo "<h3>Test Query:</h3>";
$filter = "";
$params = [];

$query = "SELECT la.id, la.pengguna_id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, p.nama 
          FROM log_aktivitas la 
          LEFT JOIN pengguna p ON la.pengguna_id = p.id";

if ($filter) {
    $query .= $filter;
}

$query .= " ORDER BY la.dibuat_pada DESC LIMIT 0, 20";

echo "<pre>";
echo htmlspecialchars($query);
echo "</pre>";

$stmt = $conn->prepare($query);
if ($stmt) {
    echo "✅ Query berhasil di-prepare";
    if ($stmt->execute()) {
        echo "<br>✅ Query berhasil di-execute";
        $result = $stmt->get_result();
        echo "<br>✅ Total rows: " . $result->num_rows;
    } else {
        echo "<br>❌ Execute error: " . $stmt->error;
    }
} else {
    echo "❌ Prepare error: " . $conn->error;
}

$conn->close();
?>
