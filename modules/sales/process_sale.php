<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';

function respond_json($success, $message, $extra = []) {
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

// Check if satuan_digunakan column exists before adding it
$check_column = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'satuan_digunakan'");
if ($check_column->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
}

// Ensure metode_pembayaran enum supports piutang
$metode_col = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_pembayaran'");
if ($metode_col && $metode_col->num_rows > 0) {
    $type = $metode_col->fetch_assoc()['Type'] ?? '';
    if (strpos($type, "'piutang'") === false) {
        $conn->query("ALTER TABLE penjualan MODIFY COLUMN metode_pembayaran ENUM('cash','transfer','debit','credit','piutang') DEFAULT 'cash'");
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    $expects_json = !empty($action);

    if (isset($_POST['cart'])) {
        // Handle cart submission
        $cart = $_POST['cart'];
        $customer_name = $_POST['customer_name'] ?? '';
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $total_transaction = 0;
        $sale_ids = [];
        $items = [];

        // Untuk metode piutang, insert customer baru jika belum ada
        if ($payment_method === 'piutang' && !empty($customer_name)) {
            $check_query = "SELECT id FROM pelanggan WHERE LOWER(nama) = LOWER(?) AND aktif = 1";
            $stmt = $conn->prepare($check_query);
            $stmt->bind_param('s', $customer_name);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows == 0) {
                // Customer tidak ada, insert sebagai customer baru
                $insert_query = "INSERT INTO pelanggan (nama, aktif) VALUES (?, 1)";
                $stmt = $conn->prepare($insert_query);
                $stmt->bind_param('s', $customer_name);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt->close();
            }
        }

        // Generate receipt number for the transaction
        $receipt_number = 'STR' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM penjualan WHERE DATE(tanggal_penjualan) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);

        foreach ($cart as $cart_item_json) {
            $item = json_decode($cart_item_json, true);
            if (!is_array($item) || !isset($item['id']) || !isset($item['quantity'])) {
                respond_json(false, 'Data keranjang tidak valid, silakan ulangi.');
            }
            $product_id = $item['id'];
            $quantity = $item['quantity'];
            $satuan_digunakan = $item['satuan'] ?? '';
            $price_from_cart = isset($item['price']) ? floatval($item['price']) : null;
            $konversi_satuan = isset($item['konversi']) ? floatval($item['konversi']) : 1;
            $harga_beli_dari_cart = isset($item['harga_beli']) ? floatval($item['harga_beli']) : 0;

            if (empty($product_id) || empty($quantity)) {
                respond_json(false, 'Produk atau jumlah tidak valid.');
            }

            // Get product price and stock
            $sql = "SELECT kode, harga_jual, harga_beli, stok FROM produk WHERE id = $product_id";
            $result = $conn->query($sql);
            if (!$result || $result->num_rows == 0) {
                respond_json(false, 'Produk tidak ditemukan.');
            }
            $row = $result->fetch_assoc();
            $product_code = $row['kode'];
            $product_name = $item['name'];
            
            // Gunakan harga dari cart (satuan) jika ada, jika tidak pakai harga_jual default
            $price = $price_from_cart ? $price_from_cart : $row['harga_jual'];
            
            // Gunakan harga_beli dari cart jika ada, jika tidak pakai dari database
            $cost_per_unit = $harga_beli_dari_cart > 0 ? $harga_beli_dari_cart : $row['harga_beli'];
            
            // Hitung total harga modal berdasarkan konversi satuan
            // Jika konversi = 40 (1 dus = 40 pcs), maka cost_per_unit * 40
            $total_cost_per_satuan = $cost_per_unit * $konversi_satuan;
            $stock = $row['stok'];

            // Validasi harga jual >= harga modal untuk satuan
            if ($price < $total_cost_per_satuan) {
                respond_json(false, 'Transaksi dibatalkan: harga jual (Rp ' . number_format($price, 0, ',', '.') . ') lebih kecil dari harga modal untuk produk ' . htmlspecialchars($product_name) . ' (Rp ' . number_format($total_cost_per_satuan, 0, ',', '.') . ')', ['error' => 'invalid_price']);
            }

            // Hitung qty yang sebenarnya akan berkurang dari stok (dengan konversi)
            // Contoh: qty=1 dus, konversi=40, maka qty_berkurang=40 pcs
            $qty_berkurang = $quantity * $konversi_satuan;
            
            if ($qty_berkurang > $stock) {
                $message = 'Stok tidak cukup untuk produk ' . htmlspecialchars($product_name) . '! Stok tersedia: ' . $stock . ' (dalam satuan pcs), dibutuhkan: ' . $qty_berkurang . ' (dalam satuan pcs)';
                respond_json(false, $message, ['error' => 'stock_not_enough']);
            }

            $total = $price * $quantity;
            $total_transaction += $total;

            // Insert sale with kasir_id dan satuan_digunakan
            $kasir_id = $_SESSION['user_id'] ?? null;
            $satuan_digunakan_esc = $conn->real_escape_string($satuan_digunakan);
            $payment_method = $_POST['payment_method'] ?? 'cash';
            $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, kasir_id, metode_pembayaran, satuan_digunakan) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name', " . ($kasir_id ? $kasir_id : "NULL") . ", '$payment_method', '$satuan_digunakan_esc')";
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
                    'subtotal' => $total,
                    'satuan' => $satuan_digunakan
                ];

                // Insert ke transaksi_detail untuk laporan
                // Keuntungan = Total Harga Jual - Total Harga Beli
                // total_cost_per_satuan sudah termasuk konversi, kalikan dengan quantity
                $total_harga_beli = $cost_per_unit * $quantity * $konversi_satuan;
                $keuntungan = $total - $total_harga_beli;
                $kasir_name = $_SESSION['username'] ?? 'N/A';
                
                // Check and add satuan_digunakan column to transaksi_detail if not exists
                $check_td_column = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE 'satuan_digunakan'");
                if ($check_td_column->num_rows == 0) {
                    $conn->query("ALTER TABLE transaksi_detail ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
                }
                
                // Check and add berat_kg_satuan column for qty calculation
                $check_berat_column = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE 'berat_kg_satuan'");
                if ($check_berat_column->num_rows == 0) {
                    $conn->query("ALTER TABLE transaksi_detail ADD COLUMN berat_kg_satuan DECIMAL(10,3) DEFAULT 0");
                }
                
                $satuan_digunakan_esc = $conn->real_escape_string($satuan_digunakan);
                // Untuk transaksi_detail, simpan qty dalam satuan asli (bukan konversi ke satuan dasar)
                // Contoh: 1 dus (bukan 40 pcs)
                // Konversi satuan disimpan terpisah di kolom berat_kg_satuan untuk keperluan kalkulasi stok
                
                $detail_sql = "INSERT INTO transaksi_detail 
                (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, keuntungan, kasir_id, nama_kasir, nama_pelanggan, satuan_digunakan, berat_kg_satuan)
                    VALUES ('$receipt_number', NOW(), $product_id, '$product_name', '$product_code', $cost_per_unit, $price, $quantity, $total, $keuntungan, " . ($kasir_id ? $kasir_id : "NULL") . ", '$kasir_name', '$customer_name', '$satuan_digunakan_esc', $konversi_satuan)";
                
                $conn->query($detail_sql); // Tidak perlu check error, transaksi tetap tercatat di penjualan

                // Update stock - kurangi dengan qty * konversi (dalam satuan dasar/pcs)
                $new_stock = $stock - $qty_berkurang;
                $conn->query("UPDATE produk SET stok = $new_stock WHERE id = $product_id");
            } else {
                respond_json(false, 'Gagal menyimpan penjualan: ' . $conn->error);
            }
        }

        // Handle piutang if payment method is piutang
        $payment_method = $_POST['payment_method'] ?? 'cash';
        if ($payment_method === 'piutang' && !empty($customer_name)) {
            // Get or create customer
            $customer_name_esc = $conn->real_escape_string($customer_name);
            $pelanggan_check = $conn->query("SELECT id FROM pelanggan WHERE nama = '$customer_name_esc'");
            
            if ($pelanggan_check->num_rows > 0) {
                $pelanggan_id = $pelanggan_check->fetch_assoc()['id'];
            } else {
                // Create new customer
                $conn->query("INSERT INTO pelanggan (nama) VALUES ('$customer_name_esc')");
                $pelanggan_id = $conn->insert_id;
            }
            
            // Create piutang record
            $nomor_faktur = 'INV' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM piutang WHERE DATE(dibuat_pada) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);
            $term_of_payment = intval($_POST['term_of_payment'] ?? 7);
            $jatuh_tempo = date('Y-m-d', strtotime("+" . $term_of_payment . " days"));
            $piutang_notes = $conn->real_escape_string($_POST['piutang_notes'] ?? '');
            $dibuat_oleh = $_SESSION['user_id'] ?? null;
            
            $piutang_sql = "INSERT INTO piutang (nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh) 
            VALUES ('$nomor_faktur', $pelanggan_id, '$receipt_number', $total_transaction, $total_transaction, '$jatuh_tempo', 'unpaid', '$piutang_notes', " . ($dibuat_oleh ? $dibuat_oleh : 'NULL') . ")";
            
            $conn->query($piutang_sql);
        }

        // Apply rounding (ceil to nearest pembagi) based on settings
        $total_raw = isset($total_transaction) && is_numeric($total_transaction) ? (float)$total_transaction : 0;
        $settings_result = $conn->query("SELECT mode_pembulatan FROM pengaturan WHERE id = 1");
        $mode_pembulatan = 'none';
        if ($settings_result && $settings_result->num_rows > 0) {
            $row_settings = $settings_result->fetch_assoc();
            $mode_pembulatan = $row_settings['mode_pembulatan'] ?? 'none';
        }
        $pembagi = is_numeric($mode_pembulatan) ? (int)$mode_pembulatan : 0;
        $total_rounded = $pembagi > 0 ? ceil($total_raw / $pembagi) * $pembagi : $total_raw;
        $rounding_amount = $total_rounded - $total_raw;

        $total_transaction = $total_rounded;

        // Log aktivitas penjualan
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        if ($user_id) {
            logSale($conn, $user_id, $receipt_number, $total_rounded);
        }

        if ($action == 'save_print') {
            $_SESSION['last_sale'] = [
                'ids' => $sale_ids,
                'items' => $items,
                'total_raw' => $total_raw,
                'total' => $total_rounded,
                'rounding_amount' => $rounding_amount,
                'rounding_divisor' => $pembagi,
                'receipt_number' => $receipt_number,
                'customer_name' => $customer_name,
                'payment_method' => $payment_method,
                'payment' => ($payment_method === 'cash') ? $_POST['payment'] : 0,
                'change' => ($payment_method === 'cash') ? $_POST['change'] : 0,
                'date' => date('Y-m-d H:i:s')
            ];
        }

        // Return JSON success response for AJAX
        respond_json(true, ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.', [
            'receipt_number' => $receipt_number,
            'total' => $total_rounded,
            'payment' => ($payment_method === 'cash') ? $_POST['payment'] : 0,
            'change' => ($payment_method === 'cash') ? $_POST['change'] : 0,
            'payment_method' => $payment_method
        ]);
    }

    if ($expects_json) {
        respond_json(false, 'Keranjang kosong atau data tidak dikirim.');
    }
}

header("Location: ../sales/sales.php");
?>
