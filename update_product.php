<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'];
    $name = $_POST['name'];
    $cost_price = $_POST['cost_price'];
    $price = $_POST['price'];
    $stock = $_POST['stock'];

    $sql = "UPDATE products SET name='$name', cost_price=$cost_price, price=$price, stock=$stock WHERE id=$id";
    if ($conn->query($sql) === TRUE) {
        echo "<script>alert('Produk berhasil diupdate'); window.location='products.php';</script>";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>