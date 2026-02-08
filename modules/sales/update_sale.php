<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'];
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'];
    $old_quantity = $_POST['old_quantity'];

    // Get current sale data
    $sql = "SELECT * FROM penjualan WHERE id=$id";
    $result = $conn->query($sql);
    $sale = $result->fetch_assoc();
    $old_product_id = $sale['produk_id'];

    // Get new product price
    $sql = "SELECT harga_jual FROM produk WHERE id=$product_id";
    $result = $conn->query($sql);
    $product = $result->fetch_assoc();
    $price = $product['harga_jual'];
    $total = $quantity * $price;

    // Update sale
    $sql = "UPDATE penjualan SET produk_id=$product_id, jumlah=$quantity, total=$total WHERE id=$id";
    if ($conn->query($sql) === TRUE) {
        // Adjust stock
        if ($old_product_id == $product_id) {
            // Same product, adjust quantity difference
            $quantity_diff = $quantity - $old_quantity;
            $conn->query("UPDATE produk SET stok = stok - $quantity_diff WHERE id=$product_id");
        } else {
            // Different product, restore old stock, deduct new stock
            $conn->query("UPDATE produk SET stok = stok + $old_quantity WHERE id=$old_product_id");
            $conn->query("UPDATE produk SET stok = stok - $quantity WHERE id=$product_id");
        }
        echo "<script>alert('Penjualan berhasil diupdate'); window.location='sales.php';</script>";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>