<?php
include 'db.php';

$sql = "SELECT id, name, stock FROM products";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "Product Stock:\n";
    while($row = $result->fetch_assoc()) {
        echo "ID: " . $row["id"]. " - Name: " . $row["name"]. " - Stock: " . $row["stock"]. "\n";
    }
} else {
    echo "No products found.\n";
}

$conn->close();
?>
