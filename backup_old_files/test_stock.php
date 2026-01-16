<?php
include 'db.php';

$sql = "SELECT id, nama, stok FROM produk";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "Product Stock:\n";
    while($row = $result->fetch_assoc()) {
        echo "ID: " . $row["id"]. " - Name: " . $row["nama"]. " - Stock: " . $row["stok"]. "\n";
    }
} else {
    echo "No products found.\n";
}

$conn->close();
?>
