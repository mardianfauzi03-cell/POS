<?php
session_start();
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'];

    if (isset($_POST['cart'])) {
        // Handle cart submission
        $cart = $_POST['cart'];
        $customer_name = $_POST['customer_name'] ?? '';
        $total_transaction = 0;
        $sale_ids = [];
        $items = [];

        // Generate receipt number for the transaction
        $receipt_number = 'STR' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM penjualan WHERE DATE(tanggal_penjualan) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);

        foreach ($cart as $cart_item_json) {
            $item = json_decode($cart_item_json, true);
            if (!is_array($item) || !isset($item['id']) || !isset($item['quantity'])) {
                echo "<script>alert('Invalid cart item data!'); window.location='sales.php';</script>";
                exit;
            }
            $product_id = $item['id'];
            $quantity = $item['quantity'];

            if (empty($product_id) || empty($quantity)) {
                echo "<script>alert('Invalid product or quantity!'); window.location='sales.php';</script>";
                exit;
            }

            // Get product price and stock
            $sql = "SELECT harga_jual, stok FROM produk WHERE id = $product_id";
            $result = $conn->query($sql);
            if (!$result || $result->num_rows == 0) {
                echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
                exit;
            }
            $row = $result->fetch_assoc();
            $price = $row['harga_jual'];
            $stock = $row['stok'];

            if ($quantity > $stock) {
                echo "<script>alert('Stok tidak cukup untuk produk " . $item['name'] . "!'); window.location='sales.php';</script>";
                exit;
            }

            $total = $price * $quantity;
            $total_transaction += $total;

            // Insert sale
            $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name')";
            if ($conn->query($sql) === TRUE) {
                $sale_id = $conn->insert_id;
                $sale_ids[] = $sale_id;
                $items[] = [
                    'id' => $product_id,
                    'quantity' => $quantity,
                    'name' => $item['name'],
                    'price' => $price,
                    'subtotal' => $total
                ];

                // Update stock
                $new_stock = $stock - $quantity;
                $conn->query("UPDATE produk SET stok = $new_stock WHERE id = $product_id");
            } else {
                echo "Error: " . $sql . "<br>" . $conn->error;
                exit;
            }
        }

        if ($action == 'save_print') {
            $_SESSION['last_sale'] = [
                'ids' => $sale_ids,
                'items' => $items,
                'total' => $total_transaction,
                'receipt_number' => $receipt_number,
                'customer_name' => $customer_name,
                'payment' => $_POST['payment'] ?? 0,
                'change' => $_POST['change'] ?? 0,
                'date' => date('Y-m-d H:i:s')
            ];
        }

        $message = ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.';
        echo "<script>alert('$message'); window.location='sales.php';</script>";
    } else {
        // Legacy single item handling (for backward compatibility)
        if (!isset($_POST['product_id']) || !isset($_POST['quantity'])) {
            echo "<script>alert('Invalid request data!'); window.location='sales.php';</script>";
            exit;
        }
        $product_id = $_POST['product_id'];
        $quantity = $_POST['quantity'];

        if (empty($product_id) || empty($quantity)) {
            echo "<script>alert('Invalid product or quantity!'); window.location='sales.php';</script>";
            exit;
        }

        // Get product price
        $sql = "SELECT harga_jual, stok FROM produk WHERE id = $product_id";
        $result = $conn->query($sql);
        if (!$result || $result->num_rows == 0) {
            echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
            exit;
        }
        $row = $result->fetch_assoc();
        $price = $row['harga_jual'];
        $stock = $row['stok'];

        if ($quantity > $stock) {
            echo "<script>alert('Stok tidak cukup!'); window.location='sales.php';</script>";
            exit;
        }

        $total = $price * $quantity;

        // Generate receipt number
        $receipt_number = 'STR' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM penjualan WHERE DATE(tanggal_penjualan) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);

        // Insert sale
        $customer_name = $_POST['customer_name'] ?? '';
        $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name')";
        if ($conn->query($sql) === TRUE) {
            $sale_id = $conn->insert_id;
            // Update stock
            $new_stock = $stock - $quantity;
            $conn->query("UPDATE produk SET stok = $new_stock WHERE id = $product_id");

            if ($action == 'save_print') {
                // Get product name
                $product_sql = "SELECT nama FROM produk WHERE id = $product_id";
                $product_result = $conn->query($product_sql);
                $product_row = $product_result->fetch_assoc();

                $_SESSION['last_sale'] = [
                    'id' => $sale_id,
                    'product' => $product_row['nama'],
                    'quantity' => $quantity,
                    'total' => $total,
                    'receipt_number' => $receipt_number,
                    'customer_name' => $customer_name,
                    'payment' => $_POST['payment'] ?? 0,
                    'change' => $_POST['change'] ?? 0,
                    'date' => date('Y-m-d H:i:s')
                ];
            }

            $message = ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.';
            echo "<script>alert('$message'); window.location='sales.php';</script>";
        } else {
            echo "Error: " . $sql . "<br>" . $conn->error;
        }
    }
}

header("Location: sales.php");
?>
