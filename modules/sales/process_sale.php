<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';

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
            $sql = "SELECT kode, harga_jual, harga_beli, stok FROM produk WHERE id = $product_id";
            $result = $conn->query($sql);
            if (!$result || $result->num_rows == 0) {
                echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
                exit;
            }
            $row = $result->fetch_assoc();
            $product_code = $row['kode'];
            $price = $row['harga_jual'];
            $cost = $row['harga_beli'];
            $stock = $row['stok'];

            if ($price < $cost) {
                // Return JSON error response for AJAX handling
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'error' => 'invalid_price',
                    'message' => 'Transaksi dibatalkan: harga jual lebih kecil dari harga modal untuk produk ' . htmlspecialchars($item['name'])
                ]);
                exit;
            }

            if ($quantity > $stock) {
                echo "<script>alert('Stok tidak cukup untuk produk " . $item['name'] . "!'); window.location='sales.php';</script>";
                exit;
            }

            $total = $price * $quantity;
            $total_transaction += $total;

            // Insert sale with kasir_id
            $kasir_id = $_SESSION['user_id'] ?? null;
            $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, kasir_id) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name', " . ($kasir_id ? $kasir_id : "NULL") . ")";
            if ($conn->query($sql) === TRUE) {
                $sale_id = $conn->insert_id;
                $sale_ids[] = $sale_id;
                
                // Get product name for items array
                $product_name = $item['name'];
                $items[] = [
                    'id' => $product_id,
                    'quantity' => $quantity,
                    'name' => $product_name,
                    'price' => $price,
                    'subtotal' => $total
                ];

                // Insert ke transaksi_detail untuk laporan
                $keuntungan = $total - ($cost * $quantity);
                $kasir_name = $_SESSION['username'] ?? 'N/A';
                $detail_sql = "INSERT INTO transaksi_detail 
                (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, keuntungan, kasir_id, nama_kasir, nama_pelanggan)
                VALUES ('$receipt_number', NOW(), $product_id, '$product_name', '$product_code', $cost, $price, $quantity, $total, $keuntungan, " . ($kasir_id ? $kasir_id : "NULL") . ", '$kasir_name', '$customer_name')";
                
                $conn->query($detail_sql); // Tidak perlu check error, transaksi tetap tercatat di penjualan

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

        // Return JSON success response for AJAX
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'message' => ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.',
            'receipt_number' => $receipt_number
        ]);
        exit;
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
        $sql = "SELECT kode, harga_jual, harga_beli, stok FROM produk WHERE id = $product_id";
        $result = $conn->query($sql);
        if (!$result || $result->num_rows == 0) {
            echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
            exit;
        }
        $row = $result->fetch_assoc();
        $product_code = $row['kode'];
        $price = $row['harga_jual'];
        $cost = $row['harga_beli'];
        $stock = $row['stok'];

        if ($price < $cost) {
            // Return JSON error response for AJAX handling
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => 'invalid_price',
                'message' => 'Transaksi dibatalkan: harga jual lebih kecil dari harga modal. Perbaiki harga produk terlebih dahulu.'
            ]);
            exit;
        }

        if ($quantity > $stock) {
            echo "<script>alert('Stok tidak cukup!'); window.location='sales.php';</script>";
            exit;
        }

        $total = $price * $quantity;

        // Generate receipt number
        $receipt_number = 'STR' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM penjualan WHERE DATE(tanggal_penjualan) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);

        // Insert sale with kasir_id
        $customer_name = $_POST['customer_name'] ?? '';
        $kasir_id = $_SESSION['user_id'] ?? null;
        $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, kasir_id) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name', " . ($kasir_id ? $kasir_id : "NULL") . ")";
        if ($conn->query($sql) === TRUE) {
            $sale_id = $conn->insert_id;
            
            // Get product name and code for transaksi_detail
            $product_sql = "SELECT nama, kode FROM produk WHERE id = $product_id";
            $product_result = $conn->query($product_sql);
            $product_row = $product_result->fetch_assoc();
            $product_name = $product_row['nama'];
            $product_code = $product_row['kode'];
            
            // Insert ke transaksi_detail untuk laporan
            $keuntungan = $total - ($cost * $quantity);
            $kasir_name = $_SESSION['username'] ?? 'N/A';
            $detail_sql = "INSERT INTO transaksi_detail 
            (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, keuntungan, kasir_id, nama_kasir, nama_pelanggan)
            VALUES ('$receipt_number', NOW(), $product_id, '$product_name', '$product_code', $cost, $price, $quantity, $total, $keuntungan, " . ($kasir_id ? $kasir_id : "NULL") . ", '$kasir_name', '$customer_name')";
            
            $conn->query($detail_sql);
            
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

            // Return JSON success response for AJAX
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.',
                'receipt_number' => $receipt_number
            ]);
            exit;
        } else {
            // Return JSON error response
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => 'database_error',
                'message' => 'Error: ' . $conn->error
            ]);
            exit;
        }
    }
}

header("Location: ../sales/sales.php");
?>
