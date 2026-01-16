<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'];
    $supplier_id = $_POST['supplier_id'];
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'];
    $cost = $_POST['cost'];

    $sql = "UPDATE pembelian SET supplier_id=$supplier_id, product_id=$product_id, quantity=$quantity, cost=$cost WHERE id=$id";
    if ($conn->query($sql) === TRUE) {
        echo "<script>alert('Pembelian berhasil diupdate'); window.location='purchases.php';</script>";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>