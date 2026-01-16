<?php
include 'db.php';

$sql = "SELECT * FROM penjualan ORDER BY id DESC LIMIT 5";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "Recent Sales:\n";
    while($row = $result->fetch_assoc()) {
        echo "ID: " . $row["id"]. " - Product ID: " . $row["product_id"]. " - Quantity: " . $row["quantity"]. " - Total: " . $row["total"]. " - Receipt: " . $row["receipt_number"]. " - Customer: " . $row["customer_name"]. "\n";
    }
} else {
    echo "No sales found.\n";
}

$conn->close();
?>
