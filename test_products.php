<?php
require_once 'db.php';

echo "<h2>Test Query Produk</h2>";

$sql = "SELECT * FROM produk ORDER BY id DESC";
$result = $conn->query($sql);

if ($result === false) {
    echo "<p>Error: " . $conn->error . "</p>";
} else {
    echo "<p>Jumlah Rows: " . $result->num_rows . "</p>";
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>Kode</th><th>Barcode</th><th>Nama</th><th>Harga Beli</th><th>Harga Jual</th><th>Stok</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['kode'] . "</td>";
        echo "<td>" . ($row['kode_bar'] ?? '-') . "</td>";
        echo "<td>" . $row['nama'] . "</td>";
        echo "<td>" . $row['harga_beli'] . "</td>";
        echo "<td>" . $row['harga_jual'] . "</td>";
        echo "<td>" . $row['stok'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}
?>
