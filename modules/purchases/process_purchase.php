<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

// Check if logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Log request for debugging
    $request_id = uniqid('purchase_', true);
    error_log("[$request_id] Purchase request started for No SJ: " . ($_POST['no_sj'] ?? 'undefined'));
    
    try {
        // Get form data
        $no_sj_input = trim($_POST['no_sj'] ?? '');
        $supplier_id = (int)($_POST['supplier_id'] ?? 0);
        $purchase_date = $_POST['purchase_date'] ?? date('Y-m-d H:i:s');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchase_date)) {
            $purchase_date .= ' ' . date('H:i:s');
        }
        $purchase_date = str_replace('T', ' ', $purchase_date);
        $payment_status = $_POST['payment_status'] ?? 'paid';
        $notes = trim($_POST['notes'] ?? '');
        $cart_json = $_POST['cart'] ?? '[]';
        
        // Validate
        if (empty($no_sj_input)) {
            throw new Exception('No SJ tidak boleh kosong');
        }
        if ($supplier_id <= 0) {
            throw new Exception('Pilih supplier yang valid');
        }
        
        // Parse cart
        $cart = json_decode($cart_json, true);
        if (empty($cart) || !is_array($cart)) {
            throw new Exception('Keranjang kosong atau tidak valid');
        }
        
        error_log("[$request_id] Processing No SJ: $no_sj_input");
        
        // Set transaction isolation level to prevent race conditions
        $conn->query("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
        
        // Begin transaction FIRST before checking
        $conn->begin_transaction();
        
        error_log("[$request_id] Validating nomor pembelian...");
        
        // LANGSUNG GUNAKAN INPUT USER TANPA GENERATE
        $no_sj = $no_sj_input;
        
        // Cek apakah nomor sudah digunakan
        $check = $conn->prepare("SELECT id FROM pembelian WHERE nomor_pembelian = ? LIMIT 1");
        if (!$check) {
            throw new Exception('Database error: ' . $conn->error);
        }
        
        $check->bind_param('s', $no_sj);
        $check->execute();
        $result = $check->get_result();
        
        if ($result->num_rows > 0) {
            $check->close();
            $conn->rollback();
            error_log("[$request_id] DUPLICATE FOUND - Rolling back");
            throw new Exception('Nomor pembelian ' . $no_sj . ' sudah ada! Gunakan nomor lain.');
        }
        $check->close();
        
        error_log("[$request_id] No duplicates, proceeding with insert using: $no_sj");
        
        
        // IMPORTANT: Insert products WITHOUT nomor_pembelian in detail rows
        // Only FIRST row gets the nomor_pembelian, rest will be NULL or same group
            $stmt = $conn->prepare("
                INSERT INTO pembelian 
                (nomor_pembelian, pemasok_id, produk_id, jumlah, biaya, total_biaya, 
                 status_pembayaran, notes, tanggal_pembelian) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
        
        if (!$stmt) {
            throw new Exception('Prepare statement failed: ' . $conn->error);
        }
        
        $grand_total = 0;
        foreach ($cart as $index => $item) {
            $product_id = (int)$item['id'];
            $quantity = (int)$item['qty'];
            $cost = isset($item['price']) ? (float)$item['price'] : (float)($item['cost'] ?? 0);
            $sell = isset($item['sell_price']) ? (float)$item['sell_price'] : (float)($item['sell'] ?? 0);
                $ms_price = isset($item['ms_price']) ? (float)$item['ms_price'] : 0;
                $ps_id = isset($item['ps_id']) ? (int)$item['ps_id'] : 0;
            $total = $quantity * $cost;
            $grand_total += $total;

            // Set nomor pembelian untuk setiap baris (index unik sudah dihapus)
            $stmt->bind_param(
                    'siiiddsss',
                $no_sj,
                $supplier_id,
                $product_id,
                $quantity,
                $cost,
                $total,
                $payment_status,
                $notes,
                $purchase_date
            );
            if (!$stmt->execute()) {
                $error_msg = $stmt->error;
                $error_no = $stmt->errno;
                
                error_log("[$request_id] Insert failed for product $product_id: $error_msg");
                
                // Check if it's a duplicate entry error (MySQL error 1062)
                if ($error_no === 1062 || strpos($error_msg, 'Duplicate entry') !== false) {
                    throw new Exception('Nomor pembelian sudah digunakan. Error: ' . $error_msg);
                }
                throw new Exception('Failed to insert purchase: ' . $error_msg);
            }
            
            error_log("[$request_id] Inserted product $product_id with no_sj: $no_sj");
            
            // Update product stock and cost
            $update_stmt = $conn->prepare("
                UPDATE produk 
                SET stok = stok + ?, 
                    harga_beli = ?,
                    harga_jual = IF(? > 0, ?, harga_jual)
                WHERE id = ?
            ");
            
            if (!$update_stmt) {
                throw new Exception('Failed to prepare update: ' . $conn->error);
            }
            
            $update_stmt->bind_param('idddi', $quantity, $cost, $sell, $sell, $product_id);
            
            if (!$update_stmt->execute()) {
                throw new Exception('Failed to update stock: ' . $update_stmt->error);
            }
            $update_stmt->close();

            // Update harga jual multisatuan default jika diberikan
            if ($ms_price > 0 && $ps_id > 0) {
                $ms_stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE id = ?");
                if ($ms_stmt) {
                    $ms_stmt->bind_param('di', $ms_price, $ps_id);
                    $ms_stmt->execute();
                    $ms_stmt->close();
                } else {
                    error_log("[$request_id] Failed to prepare multisatuan update for produk_satuan id $ps_id: " . $conn->error);
                }
            }
        }
        
        $stmt->close();
        
        error_log("[$request_id] All items inserted, committing transaction...");
        
        // Commit transaction
        $conn->commit();
                // Log aktivitas pembelian
                $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
                if ($user_id) {
                    logPurchase($conn, $user_id, 'Tambah', $no_sj, $grand_total);
                }
        
        
        error_log("[$request_id] Transaction committed successfully");
        
        // Store purchase data in session for printing
        $_SESSION['last_purchase'] = [
            'no_sj' => $no_sj,
            'supplier_id' => $supplier_id,
            'date' => $purchase_date,
            'payment_status' => $payment_status,
            'notes' => $notes,
            'items' => $cart,
            'total' => $grand_total
        ];
        
        echo json_encode([
            'success' => true,
            'message' => 'Pembelian berhasil disimpan dengan No SJ: ' . htmlspecialchars($no_sj),
            'no_sj' => $no_sj,
            'total' => $grand_total,
            'request_id' => $request_id
        ]);
        
    } catch (Exception $e) {
        // Rollback on error
        if (isset($conn)) {
            $conn->rollback();
        }
        
        $error_message = $e->getMessage();
        error_log("[$request_id] ERROR: $error_message");
        
        echo json_encode([
            'success' => false,
            'message' => $error_message,
            'request_id' => $request_id
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
}
?>
