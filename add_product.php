<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = $_POST['name'];
    $cost_price = $_POST['cost_price'];
    $price = $_POST['price'];
    $stock = $_POST['stock'];

    $sql = "INSERT INTO products (name, cost_price, price, stock) VALUES ('$name', $cost_price, $price, $stock)";
    if ($conn->query($sql) === TRUE) {
        echo "<script>alert('Produk berhasil ditambahkan'); window.location='products.php';</script>";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>