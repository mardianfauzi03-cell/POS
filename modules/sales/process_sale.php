<?php
session_start();
require_once dirname(__DIR__, 2) . '/db.php';

// Ensure penjualan table has satuan_id column
try {
    $colSatuan = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'satuan_id'");
    if (!$colSatuan || $colSatuan->num_rows === 0) {
        $conn->query("ALTER TABLE penjualan ADD COLUMN satuan_id INT NULL AFTER produk_id");
    }
} catch (Exception $e) {
    // silently ignore
}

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
            $product_id = (int)$item['id'];
            $quantity = (int)$item['quantity'];
            $satuan_id = isset($item['satuan_id']) ? (int)$item['satuan_id'] : 0;
            $harga_jual = isset($item['harga']) ? (float)$item['harga'] : 0;

            if (empty($product_id) || empty($quantity)) {
                echo "<script>alert('Invalid product or quantity!'); window.location='sales.php';</script>";
                exit;
            }

            // Get product price and stock
            $sql = "SELECT harga_jual, stok, nama FROM produk WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows == 0) {
                echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
                exit;
            }
            
            $row = $result->fetch_assoc();
            $price = $harga_jual > 0 ? $harga_jual : $row['harga_jual'];
            $stock = (int)$row['stok'];
            $product_name = $row['nama'];
            $stmt->close();

            // Ambil konversi satuan jika ada
            $konversi = 1;
            $satuanName = 'pcs';
            if ($satuan_id > 0) {
                $satuanStmt = $conn->prepare("SELECT nama_satuan, konversi FROM satuan WHERE id = ?");
                $satuanStmt->bind_param("i", $satuan_id);
                $satuanStmt->execute();
                $satuanRes = $satuanStmt->get_result();
                if ($satuanRes->num_rows > 0) {
                    $satuanRow = $satuanRes->fetch_assoc();
                    $satuanName = $satuanRow['nama_satuan'];
                    $konversi = (float)($satuanRow['konversi'] ?? 1);
                }
                $satuanStmt->close();
            }

            // Hitung stok yang berkurang dengan konversi
            $qty_berkurang = $quantity * $konversi;
            if ($qty_berkurang > $stock) {
                echo "<script>alert('Stok tidak cukup untuk produk " . $product_name . "! Stok: " . $stock . " (dalam satuan terkecil)'); window.location='sales.php';</script>";
                exit;
            }

            $total = $price * $quantity;
            $total_transaction += $total;

            // Insert sale dengan satuan_id
            $insertSql = "INSERT INTO penjualan (produk_id, satuan_id, jumlah, total, nomor_struk, nama_pelanggan) VALUES (?, ?, ?, ?, ?, ?)";
            $insertStmt = $conn->prepare($insertSql);
            $insertStmt->bind_param("iiidss", $product_id, $satuan_id, $quantity, $total, $receipt_number, $customer_name);
            
            if ($insertStmt->execute()) {
                $sale_id = $insertStmt->insert_id;
                $insertStmt->close();
                $sale_ids[] = $sale_id;
                $items[] = [
                    'id' => $product_id,
                    'quantity' => $quantity,
                    'name' => $product_name,
                    'satuan_id' => $satuan_id,
                    'satuan_nama' => $satuanName,
                    'price' => $price,
                    'subtotal' => $total,
                    'konversi' => $konversi
                ];

                // Update stock dengan konversi
                $new_stock = $stock - $qty_berkurang;
                $updateStmt = $conn->prepare("UPDATE produk SET stok = ? WHERE id = ?");
                $updateStmt->bind_param("ii", $new_stock, $product_id);
                $updateStmt->execute();
                $updateStmt->close();
            } else {
                echo "<script>alert('Error: " . $insertStmt->error . "'); window.location='sales.php';</script>";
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
        $product_id = (int)$_POST['product_id'];
        $quantity = (int)$_POST['quantity'];
        $satuan_id = isset($_POST['satuan_id']) ? (int)$_POST['satuan_id'] : 0;

        if (empty($product_id) || empty($quantity)) {
            echo "<script>alert('Invalid product or quantity!'); window.location='sales.php';</script>";
            exit;
        }

        // Get product price
        $sql = "SELECT harga_jual, stok, nama FROM produk WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 0) {
            echo "<script>alert('Product not found!'); window.location='sales.php';</script>";
            exit;
        }
        
        $row = $result->fetch_assoc();
        $price = $row['harga_jual'];
        $stock = (int)$row['stok'];
        $product_name = $row['nama'];
        $stmt->close();

        // Ambil konversi satuan jika ada
        $konversi = 1;
        $satuanName = 'pcs';
        if ($satuan_id > 0) {
            $satuanStmt = $conn->prepare("SELECT nama_satuan, konversi FROM satuan WHERE id = ?");
            $satuanStmt->bind_param("i", $satuan_id);
            $satuanStmt->execute();
            $satuanRes = $satuanStmt->get_result();
            if ($satuanRes->num_rows > 0) {
                $satuanRow = $satuanRes->fetch_assoc();
                $satuanName = $satuanRow['nama_satuan'];
                $konversi = (float)($satuanRow['konversi'] ?? 1);
            }
            $satuanStmt->close();
        }

        // Hitung stok yang berkurang dengan konversi
        $qty_berkurang = $quantity * $konversi;
        if ($qty_berkurang > $stock) {
            echo "<script>alert('Stok tidak cukup! Stok: " . $stock . " (dalam satuan terkecil)'); window.location='sales.php';</script>";
            exit;
        }

        $total = $price * $quantity;

        // Generate receipt number
        $receipt_number = 'STR' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM penjualan WHERE DATE(tanggal_penjualan) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);

        // Insert sale dengan satuan_id
        $customer_name = $_POST['customer_name'] ?? '';
        $insertSql = "INSERT INTO penjualan (produk_id, satuan_id, jumlah, total, nomor_struk, nama_pelanggan) VALUES (?, ?, ?, ?, ?, ?)";
        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param("iiidss", $product_id, $satuan_id, $quantity, $total, $receipt_number, $customer_name);
        
        if ($insertStmt->execute()) {
            $sale_id = $insertStmt->insert_id;
            $insertStmt->close();
            
            // Update stock dengan konversi
            $new_stock = $stock - $qty_berkurang;
            $updateStmt = $conn->prepare("UPDATE produk SET stok = ? WHERE id = ?");
            $updateStmt->bind_param("ii", $new_stock, $product_id);
            $updateStmt->execute();
            $updateStmt->close();

            if ($action == 'save_print') {
                $_SESSION['last_sale'] = [
                    'id' => $sale_id,
                    'product' => $product_name,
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
            echo "Error: " . $insertStmt->error;
        }
    }
}

header("Location: ../sales/sales.php");
?>
