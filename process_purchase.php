<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $supplier_id = $_POST['supplier_id'];
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'];
    $cost = $_POST['cost'];

    // Insert purchase
    $sql = "INSERT INTO purchases (supplier_id, product_id, quantity, cost) VALUES ($supplier_id, $product_id, $quantity, $cost)";
    if ($conn->query($sql) === TRUE) {
        // Update stock
        $conn->query("UPDATE products SET stock = stock + $quantity WHERE id = $product_id");
        // Update cost_price
        $conn->query("UPDATE products SET cost_price = $cost WHERE id = $product_id");
        
        if ($action == 'save_print') {
            // Get details
            $supplier_sql = "SELECT name FROM suppliers WHERE id = $supplier_id";
            $supplier_result = $conn->query($supplier_sql);
            $supplier_row = $supplier_result->fetch_assoc();
            
            $product_sql = "SELECT name FROM products WHERE id = $product_id";
            $product_result = $conn->query($product_sql);
            $product_row = $product_result->fetch_assoc();
            
            session_start();
            $_SESSION['last_purchase'] = [
                'id' => $conn->insert_id,
                'supplier' => $supplier_row['name'],
                'product' => $product_row['name'],
                'quantity' => $quantity,
                'cost' => $cost,
                'total' => $quantity * $cost,
                'date' => date('Y-m-d H:i:s')
            ];
        }
        
        $message = ($action == 'save_print') ? 'Pembelian berhasil! Struk siap dicetak.' : 'Pembelian berhasil disimpan.';
        echo "<script>alert('$message'); window.location='purchases.php';</script>";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>