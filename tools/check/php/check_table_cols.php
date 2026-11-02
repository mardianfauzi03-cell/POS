<?php
$conn = new mysqli("localhost", "root", "", "pos_beras");
if ($conn->connect_error) die("Error: " . $conn->connect_error);

echo "📋 <strong>Struktur Tabel pengguna:</strong><br>";
$result = $conn->query("DESCRIBE pengguna");
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Field</th><th>Type</th></tr>";
while ($row = $result->fetch_assoc()) {
    echo "<tr><td>" . $row['Field'] . "</td><td>" . $row['Type'] . "</td></tr>";
}
echo "</table>";

echo "<br><br>📋 <strong>Struktur Tabel produk:</strong><br>";
$result = $conn->query("DESCRIBE produk");
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Field</th><th>Type</th></tr>";
while ($row = $result->fetch_assoc()) {
    echo "<tr><td>" . $row['Field'] . "</td><td>" . $row['Type'] . "</td></tr>";
}
echo "</table>";

$conn->close();
?>
