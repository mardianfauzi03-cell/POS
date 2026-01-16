<?php
include 'db.php';

echo "<h2>Test Database Connection dan Query</h2>";

// Test connection
if ($conn) {
    echo "<p style='color: green;'>✓ Database connected successfully</p>";
} else {
    echo "<p style='color: red;'>✗ Database connection failed</p>";
    exit;
}

// Check table structure
echo "<h3>Struktur Tabel Produk:</h3>";
$structure = $conn->query("DESCRIBE produk");
if ($structure) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
    while ($field = $structure->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $field['Field'] . "</td>";
        echo "<td>" . $field['Type'] . "</td>";
        echo "<td>" . $field['Null'] . "</td>";
        echo "<td>" . $field['Key'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Test simple query first (without JOIN)
echo "<h3>Test Query Sederhana (tanpa JOIN):</h3>";
$sql = "SELECT * FROM produk ORDER BY id DESC";
echo "<p><strong>Query:</strong> $sql</p>";

$result = $conn->query($sql);

if ($result === false) {
    echo "<p style='color: red;'>✗ Query Error: " . $conn->error . "</p>";
} else {
    echo "<p style='color: green;'>✓ Query executed successfully</p>";
    echo "<p><strong>Total rows:</strong> " . $result->num_rows . "</p>";
    
    if ($result->num_rows > 0) {
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>ID</th><th>Kode</th><th>Barcode</th><th>Nama</th><th>Harga Beli</th><th>Harga Jual</th><th>Stok</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . ($row['kode'] ?? '-') . "</td>";
            echo "<td>" . ($row['barcode'] ?? '-') . "</td>";
            echo "<td>" . $row['nama'] . "</td>";
            echo "<td>" . number_format($row['harga_beli'], 0, ',', '.') . "</td>";
            echo "<td>" . number_format($row['harga_jual'], 0, ',', '.') . "</td>";
            echo "<td>" . $row['stok'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p style='color: orange;'>⚠ No data found in table produk</p>";
    }
}
?>
