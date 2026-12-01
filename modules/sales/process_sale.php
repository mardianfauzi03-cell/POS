<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/point_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__, 2) . '/helpers/shift_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';

// Pastikan skema poin tersedia
ensurePointSchema($conn);
ensureMasterPosSchema($conn);

// Start output buffering to catch any unwanted output before JSON
ob_start();

function respond_json($success, $message, $extra = []) {
    // Clear any output buffer before sending JSON
    if (ob_get_length() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $response = array_merge(['success' => $success, 'message' => $message], $extra);
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Check if satuan_digunakan column exists before adding it
$check_column = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'satuan_digunakan'");
if ($check_column->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
}

// Check if biaya_ongkir column exists before adding it
$check_shipping = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'biaya_ongkir'");
if ($check_shipping->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN biaya_ongkir DECIMAL(15,2) DEFAULT 0");
}

// Check if diskon_transaksi column exists before adding it
$check_dt = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'diskon_transaksi'");
if ($check_dt && $check_dt->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN diskon_transaksi DECIMAL(15,2) DEFAULT 0");
}

// Ensure metode_pembayaran enum supports piutang and split payment
$metode_col = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_pembayaran'");
if ($metode_col && $metode_col->num_rows > 0) {
    $type = $metode_col->fetch_assoc()['Type'] ?? '';
    if (strpos($type, "'piutang'") === false) {
        $conn->query("ALTER TABLE penjualan MODIFY COLUMN metode_pembayaran ENUM('cash','transfer','debit','credit','piutang','split') DEFAULT 'cash'");
    }
    if (strpos($type, "'split'") === false && strpos($type, "'piutang'") !== false) {
        $conn->query("ALTER TABLE penjualan MODIFY COLUMN metode_pembayaran ENUM('cash','transfer','debit','credit','piutang','split') DEFAULT 'cash'");
    }
}

// Add split payment columns if they don't exist
$check_split_tunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'uang_tunai'");
if ($check_split_tunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN uang_tunai DECIMAL(15,2) DEFAULT 0");
}

$check_split_nontunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'uang_non_tunai'");
if ($check_split_nontunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN uang_non_tunai DECIMAL(15,2) DEFAULT 0");
}

$check_metode_nontunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_non_tunai'");
if ($check_metode_nontunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN metode_non_tunai VARCHAR(50) DEFAULT NULL");
}

$has_product_active_column = false;
$check_product_active = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
if ($check_product_active && $check_product_active->num_rows > 0) {
    $has_product_active_column = true;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    $expects_json = !empty($action);

    // Idempotency check for offline transaction sync retries
    $client_tx_id_raw = trim((string)($_POST['client_tx_id'] ?? ''));
    $client_tx_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $client_tx_id_raw);
    $idempotency_file = '';
    if ($client_tx_id !== '') {
        $idem_dir = dirname(__DIR__, 2) . '/logs/offline_idempotency';
        if (!is_dir($idem_dir)) {
            @mkdir($idem_dir, 0775, true);
        }
        $idempotency_file = $idem_dir . '/tx_' . sha1($client_tx_id) . '.json';
        if (is_file($idempotency_file)) {
            $cached_payload = @json_decode((string)@file_get_contents($idempotency_file), true);
            if (is_array($cached_payload) && !empty($cached_payload['receipt_number'])) {
                respond_json(true, ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.', $cached_payload);
            }
        }
    }

    if (isset($_POST['cart'])) {
        // Handle cart submission
        $cart = $_POST['cart'];
        $customer_name = $_POST['customer_name'] ?? '';
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $biaya_ongkir = isset($_POST['biaya_ongkir']) ? floatval($_POST['biaya_ongkir']) : 0;
        
        // Transaction discount data
        $diskon_transaksi = isset($_POST['diskon_transaksi']) ? floatval($_POST['diskon_transaksi']) : 0;
        $diskon_transaksi_type = $_POST['diskon_transaksi_type'] ?? 'rp';
        $diskon_transaksi_value = isset($_POST['diskon_transaksi_value']) ? floatval($_POST['diskon_transaksi_value']) : 0;
        $gross_subtotal_post = isset($_POST['gross_subtotal']) ? floatval($_POST['gross_subtotal']) : 0;

        // Split payment data
        $split_cash = isset($_POST['split_cash']) ? floatval($_POST['split_cash']) : 0;
        $split_non_tunai = isset($_POST['split_non_tunai']) ? floatval($_POST['split_non_tunai']) : 0;
        $split_method = $_POST['split_method'] ?? '';
        $customer_phone = trim($_POST['customer_phone'] ?? '');
        
        // DEBUG: Log POST data untuk tracking split payment
        error_log("=== SPLIT PAYMENT DEBUG ===");
        error_log("POST payment_method: " . $payment_method);
        error_log("POST split_cash: " . $split_cash);
        error_log("POST split_non_tunai: " . $split_non_tunai);
        error_log("POST split_method: " . $split_method);
        error_log("POST split_cash (raw): " . ($_POST['split_cash'] ?? 'NOT SET'));
        error_log("POST split_non_tunai (raw): " . ($_POST['split_non_tunai'] ?? 'NOT SET'));
        error_log("POST diskon_transaksi: " . $diskon_transaksi);
        error_log("==========================");
        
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

        $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
        $customer_level_id_post = !empty($_POST['customer_level_id']) ? intval($_POST['customer_level_id']) : null;
        $customer_level_name_post = trim($_POST['customer_level_name'] ?? '');

        // Resolve customer level secara aman dari backend sebagai Single Source of Truth
        $effective_level = resolveCustomerLevel($conn, $customer_id, $customer_name);
        $customer_level_id = $effective_level['id'] ?? 1;
        $customer_level_name = $effective_level['nama'] ?? $effective_level['nama_level'] ?? 'Eceran';
        $customer_level_name_esc = $conn->real_escape_string($customer_level_name);
        $customer_level_id_val = $customer_level_id ? intval($customer_level_id) : "NULL";

        // Pre-parse cart items, hitung kuantitas kumulatif per produk, dan kalkulasi total gross
        $parsed_cart = [];
        $product_cumulative_qty = [];

        foreach ($cart as $cart_item_json) {
            $item = json_decode($cart_item_json, true);
            if (!is_array($item) || !isset($item['id']) || !isset($item['quantity'])) {
                respond_json(false, 'Data keranjang tidak valid, silakan ulangi.');
            }
            $p_id = intval($item['id']);
            $p_qty = floatval($item['quantity']);
            if (!isset($product_cumulative_qty[$p_id])) {
                $product_cumulative_qty[$p_id] = 0;
            }
            $product_cumulative_qty[$p_id] += $p_qty;
            $parsed_cart[] = $item;
        }

        $total_gross_cart = 0;
        foreach ($parsed_cart as &$item) {
            $p_id = intval($item['id']);
            $p_qty = floatval($item['quantity']);
            $cum_qty = $product_cumulative_qty[$p_id] ?? $p_qty;
            $item_ps_id = !empty($item['ps_id']) ? intval($item['ps_id']) : null;
            $satuan_identifier = $item_ps_id ?: (!empty($item['satuan_id']) ? intval($item['satuan_id']) : null);
            $satuan_name = !empty($item['satuan']) ? trim($item['satuan']) : null;

            // Evaluasi harga pintar terpusat di backend
            $pricing_eval = calculateSmartPrice($conn, $p_id, $cum_qty, [
                'customer_id' => $customer_id,
                'level_id' => $customer_level_id,
                'satuan_id' => $satuan_identifier,
                'satuan_name' => $satuan_name
            ]);
            $auth_price = (float)($pricing_eval['final_price'] ?? 0);

            // Validasi harga terhadap harga modal satuan
            $p_price_cart = isset($item['price']) ? floatval($item['price']) : null;
            $konversi_satuan_item = isset($item['konversi']) ? floatval($item['konversi']) : 1.0;
            $cost_base = isset($item['harga_beli']) && floatval($item['harga_beli']) > 0 ? floatval($item['harga_beli']) : (float)($pricing_eval['modal_per_satuan'] ?? 0);
            $effective_konv = (float)($pricing_eval['konversi'] ?? $konversi_satuan_item);
            $total_cost_satuan_item = ($cost_base > 0) ? ($cost_base * $effective_konv) : (float)($pricing_eval['modal_per_satuan'] ?? 0);

            if ($auth_price < $total_cost_satuan_item && $p_price_cart !== null && $p_price_cart >= $total_cost_satuan_item) {
                // Lindungi jika auth_price keliru di bawah modal tapi cart mengirim harga valid >= modal
                $item['price'] = $p_price_cart;
            } elseif ($p_price_cart === null || $p_price_cart < $auth_price) {
                $item['price'] = $auth_price;
            } else {
                $item['price'] = $auth_price > 0 ? $auth_price : $p_price_cart;
            }

            $item['_smart_pricing'] = $pricing_eval;
            $p_gross = $item['price'] * $p_qty;
            $p_disc_type = strtolower(trim((string)($item['diskon_type'] ?? 'rp')));
            $p_disc_val = isset($item['diskon_value']) ? floatval($item['diskon_value']) : floatval($item['diskon'] ?? 0);
            $p_item_disc = 0;
            if ($p_disc_type === 'percent') {
                $p_item_disc = $p_gross * (max(0, min(100, $p_disc_val)) / 100);
            } else {
                $p_item_disc = max(0, min($p_gross, $p_disc_val));
            }
            $p_pre = max(0, $p_gross - $p_item_disc);
            $total_gross_cart += $p_pre;

            $item['_gross'] = $p_gross;
            $item['_item_discount'] = $p_item_disc;
            $item['_pre_tx_total'] = $p_pre;
        }
        unset($item);

        $diskon_transaksi = max(0, min($total_gross_cart, $diskon_transaksi));
        $allocated_tx_discount = 0;
        $total_cart_count = count($parsed_cart);

        foreach ($parsed_cart as $idx => $item) {
            $product_id = $item['id'];
            $quantity = $item['quantity'];
            $satuan_digunakan = $item['satuan'] ?? '';
            $price = floatval($item['price']);
            $konversi_satuan = isset($item['konversi']) ? floatval($item['konversi']) : 1;
            $harga_beli_dari_cart = isset($item['harga_beli']) ? floatval($item['harga_beli']) : 0;
            $diskon_type = strtolower(trim((string)($item['diskon_type'] ?? 'rp')));
            $diskon_value = isset($item['diskon_value']) ? floatval($item['diskon_value']) : floatval($item['diskon'] ?? 0);

            if (empty($product_id) || empty($quantity)) {
                respond_json(false, 'Produk atau jumlah tidak valid.');
            }

            // Get product price and stock
            $sql = "SELECT kode, harga_jual, harga_beli, stok FROM produk WHERE id = $product_id";
            if ($has_product_active_column) {
                $sql .= " AND is_active = 1";
            }
            $result = $conn->query($sql);
            if (!$result || $result->num_rows == 0) {
                respond_json(false, 'Produk tidak ditemukan atau sudah nonaktif.');
            }
            $row = $result->fetch_assoc();
            $product_code = $row['kode'];
            $product_name = $item['name'];
            
            // Gunakan harga_beli dari cart jika ada, jika tidak pakai dari database
            $cost_per_unit = $harga_beli_dari_cart > 0 ? $harga_beli_dari_cart : $row['harga_beli'];
            
            // Hitung total harga modal berdasarkan konversi satuan
            $total_cost_per_satuan = $cost_per_unit * $konversi_satuan;
            $stock = $row['stok'];

            // Validasi harga jual >= harga modal untuk satuan
            if ($price < $total_cost_per_satuan) {
                respond_json(false, 'Transaksi dibatalkan: harga jual (Rp ' . number_format($price, 0, ',', '.') . ') lebih kecil dari harga modal untuk produk ' . htmlspecialchars($product_name) . ' (Rp ' . number_format($total_cost_per_satuan, 0, ',', '.') . ')', ['error' => 'invalid_price']);
            }

            // Hitung qty yang sebenarnya akan berkurang dari stok (dengan konversi)
            $qty_berkurang = $quantity * $konversi_satuan;
            
            if ($qty_berkurang > $stock) {
                $message = 'Stok tidak cukup untuk produk ' . htmlspecialchars($product_name) . '! Stok tersedia: ' . $stock . ' (dalam satuan pcs), dibutuhkan: ' . $qty_berkurang . ' (dalam satuan pcs)';
                respond_json(false, $message, ['error' => 'stock_not_enough']);
            }

            $gross_total = $price * $quantity;
            $diskon_amount = $item['_item_discount'] ?? 0;
            $item_pre_tx = max(0, $gross_total - $diskon_amount);

            // Alokasi proporsional diskon transaksi ke item untuk integritas akuntansi / laporan laba
            $item_tx_discount = 0;
            if ($diskon_transaksi > 0 && $total_gross_cart > 0) {
                if ($idx === $total_cart_count - 1) {
                    $item_tx_discount = max(0, $diskon_transaksi - $allocated_tx_discount);
                } else {
                    $item_tx_discount = round($diskon_transaksi * ($item_pre_tx / $total_gross_cart), 2);
                    $allocated_tx_discount += $item_tx_discount;
                }
            }

            $total = max(0, $item_pre_tx - $item_tx_discount);
            $total_transaction += $total;

            // Snapshot data harga bertingkat untuk audit
            $smart_data = $item['_smart_pricing'] ?? [];
            $harga_standar = floatval($smart_data['base_price'] ?? $row['harga_jual']);
            $matched_tier = $smart_data['matched_tier'] ?? null;
            $harga_bertingkat_id_val = ($matched_tier && !empty($matched_tier['tier_id'])) ? intval($matched_tier['tier_id']) : "NULL";
            $tier_min_qty_val = ($matched_tier && isset($matched_tier['min_qty'])) ? intval($matched_tier['min_qty']) : "NULL";
            $tier_max_qty_val = ($matched_tier && isset($matched_tier['max_qty']) && $matched_tier['max_qty'] !== null) ? intval($matched_tier['max_qty']) : "NULL";

            // Insert sale with kasir_id, satuan_digunakan, biaya_ongkir, split payment data, diskon_transaksi, shift_id, dan customer level snapshot
            $kasir_id = $_SESSION['user_id'] ?? null;
            $active_shift = getActiveShift($conn, $kasir_id);
            $shift_id_val = ($active_shift && !empty($active_shift['id'])) ? intval($active_shift['id']) : "NULL";

            $satuan_digunakan_esc = $conn->real_escape_string($satuan_digunakan);
            $payment_method = $_POST['payment_method'] ?? 'cash';
            
            // Build INSERT statement dengan snapshot level pelanggan dan shift_id
            if ($payment_method === 'split') {
                $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, kasir_id, shift_id, metode_pembayaran, satuan_digunakan, biaya_ongkir, uang_tunai, uang_non_tunai, metode_non_tunai, diskon_transaksi) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name', $customer_level_id_val, '$customer_level_name_esc', " . ($kasir_id ? $kasir_id : "NULL") . ", $shift_id_val, '$payment_method', '$satuan_digunakan_esc', $biaya_ongkir, $split_cash, $split_non_tunai, '$split_method', $diskon_transaksi)";
            } else {
                $sql = "INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, kasir_id, shift_id, metode_pembayaran, satuan_digunakan, biaya_ongkir, diskon_transaksi) VALUES ($product_id, $quantity, $total, '$receipt_number', '$customer_name', $customer_level_id_val, '$customer_level_name_esc', " . ($kasir_id ? $kasir_id : "NULL") . ", $shift_id_val, '$payment_method', '$satuan_digunakan_esc', $biaya_ongkir, $diskon_transaksi)";
            }
            if ($conn->query($sql) === TRUE) {
                $sale_id = $conn->insert_id;
                $sale_ids[] = $sale_id;
                
                // Items array untuk struk transaksi: tampilkan harga normal/gross tanpa diskon item ganda
                $product_name = $item['name'];
                $items[] = [
                    'id' => $product_id,
                    'quantity' => $quantity,
                    'name' => $product_name,
                    'price' => $price,
                    'gross_total' => $gross_total,
                    'discount' => $diskon_amount,
                    'subtotal' => $item_pre_tx,
                    'satuan' => $satuan_digunakan,
                    'level_pelanggan_id' => $customer_level_id,
                    'nama_level_pelanggan' => $customer_level_name,
                    'harga_standar' => $harga_standar,
                    'tier_min_qty' => $tier_min_qty_val,
                    'tier_max_qty' => $tier_max_qty_val
                ];

                // Insert ke transaksi_detail dengan immutable snapshot audit lengkap
                $total_harga_beli = $cost_per_unit * $quantity * $konversi_satuan;
                $keuntungan = $total - $total_harga_beli;
                $kasir_name = $_SESSION['username'] ?? 'N/A';
                
                $satuan_digunakan_esc = $conn->real_escape_string($satuan_digunakan);
                $diskon_amount_insert = (float)$diskon_amount;
                
                $detail_sql = "INSERT INTO transaksi_detail 
                (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, diskon, keuntungan, kasir_id, shift_id, nama_kasir, nama_pelanggan, satuan_digunakan, berat_kg_satuan, level_pelanggan_id, nama_level_pelanggan, harga_bertingkat_id, tier_min_qty, tier_max_qty, harga_standar)
                    VALUES ('$receipt_number', NOW(), $product_id, '$product_name', '$product_code', $cost_per_unit, $price, $quantity, $total, $diskon_amount_insert, $keuntungan, " . ($kasir_id ? $kasir_id : "NULL") . ", $shift_id_val, '$kasir_name', '$customer_name', '$satuan_digunakan_esc', $konversi_satuan, $customer_level_id_val, '$customer_level_name_esc', $harga_bertingkat_id_val, $tier_min_qty_val, $tier_max_qty_val, $harga_standar)";
                
                $conn->query($detail_sql);

                // Update stock - kurangi dengan qty * konversi (dalam satuan dasar/pcs)
                $new_stock = $stock - $qty_berkurang;
                $updStockStmt = $conn->prepare("UPDATE produk SET stok = ? WHERE id = ?");
                if ($updStockStmt) {
                    $updStockStmt->bind_param("di", $new_stock, $product_id);
                    $updStockStmt->execute();
                    $updStockStmt->close();
                }

                // Catat ke kartu stok (mutasi stok)
                logStockMutation($conn, $product_id, 'penjualan', $receipt_number, 0, $qty_berkurang, $new_stock, $satuan_digunakan, "Penjualan: $product_name x $quantity $satuan_digunakan ($receipt_number)", $kasir_id, $kasir_name);
            } else {
                error_log("Gagal menyimpan transaksi_detail: " . $conn->error);
                respond_json(false, 'Gagal menyimpan rincian penjualan.');
            }
        }

        // Update akumulasi shift kasir aktif
        if ($active_shift) {
            $act_shift_id = (int)$active_shift['id'];
            if ($payment_method === 'cash') {
                $conn->query("UPDATE shift_kasir SET total_penjualan_tunai = total_penjualan_tunai + $total_transaction, kas_seharusnya = kas_seharusnya + $total_transaction WHERE id = $act_shift_id");
            } elseif ($payment_method === 'split') {
                $conn->query("UPDATE shift_kasir SET total_penjualan_tunai = total_penjualan_tunai + $split_cash, total_penjualan_transfer = total_penjualan_transfer + $split_non_tunai, kas_seharusnya = kas_seharusnya + $split_cash WHERE id = $act_shift_id");
            } elseif ($payment_method === 'piutang') {
                $conn->query("UPDATE shift_kasir SET total_penjualan_piutang = total_penjualan_piutang + $total_transaction WHERE id = $act_shift_id");
            } else {
                $conn->query("UPDATE shift_kasir SET total_penjualan_transfer = total_penjualan_transfer + $total_transaction WHERE id = $act_shift_id");
            }
        }

        // Handle piutang if payment method is piutang
        $payment_method = $_POST['payment_method'] ?? 'cash';
        if ($payment_method === 'piutang' && !empty($customer_name)) {
            // Get or create customer via prepared statement
            $pelanggan_check_stmt = $conn->prepare("SELECT id FROM pelanggan WHERE nama = ?");
            $pelanggan_check_stmt->bind_param("s", $customer_name);
            $pelanggan_check_stmt->execute();
            $pelanggan_check = $pelanggan_check_stmt->get_result();
            
            if ($pelanggan_check && $pelanggan_check->num_rows > 0) {
                $pelanggan_id = (int)$pelanggan_check->fetch_assoc()['id'];
            } else {
                // Create new customer
                $new_cust_stmt = $conn->prepare("INSERT INTO pelanggan (nama) VALUES (?)");
                $new_cust_stmt->bind_param("s", $customer_name);
                $new_cust_stmt->execute();
                $pelanggan_id = (int)$conn->insert_id;
                $new_cust_stmt->close();
            }
            $pelanggan_check_stmt->close();
            
            // Create piutang record
            $nomor_faktur = 'INV' . date('Ymd') . str_pad($conn->query("SELECT COUNT(*) as count FROM piutang WHERE DATE(dibuat_pada) = CURDATE()")->fetch_assoc()['count'] + 1, 4, '0', STR_PAD_LEFT);
            $term_of_payment = intval($_POST['term_of_payment'] ?? 7);
            $jatuh_tempo = date('Y-m-d', strtotime("+" . $term_of_payment . " days"));
            $piutang_notes = trim((string)($_POST['piutang_notes'] ?? ''));
            $dibuat_oleh = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            
            $piutang_stmt = $conn->prepare("INSERT INTO piutang (nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh) 
            VALUES (?, ?, ?, ?, ?, ?, 'unpaid', ?, ?)");
            if ($piutang_stmt) {
                $piutang_stmt->bind_param('sisddssi', $nomor_faktur, $pelanggan_id, $receipt_number, $total_transaction, $total_transaction, $jatuh_tempo, $piutang_notes, $dibuat_oleh);
                $piutang_stmt->execute();
                $piutang_stmt->close();
            }
        }

        // Add biaya ongkir to total transaction
        $total_transaction += $biaya_ongkir;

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

        // Hitung & Tambahkan Poin Loyalitas Pelanggan jika nama pelanggan diisi
        $points_awarded = 0;
        $total_customer_points = 0;
        if (!empty($customer_name) && strcasecmp(trim($customer_name), 'umum') !== 0 && strcasecmp(trim($customer_name), 'pelanggan umum') !== 0) {
            $pointResult = awardCustomerPoints($conn, $customer_name, $total_rounded, $customer_phone);
            $points_awarded = $pointResult['points_earned'];
            $total_customer_points = $pointResult['total_points'];

            if ($points_awarded > 0 && !empty($receipt_number)) {
                $updPoinStmt = $conn->prepare("UPDATE penjualan SET poin_didapat = ? WHERE nomor_struk = ?");
                if ($updPoinStmt) {
                    $updPoinStmt->bind_param("is", $points_awarded, $receipt_number);
                    $updPoinStmt->execute();
                    $updPoinStmt->close();
                }
            }
        } else if (!empty($customer_name) && !empty($customer_phone)) {
            // Update nomor telepon untuk pelanggan tanpa poin (misal pelanggan umum bernomor)
            $chkCustStmt = $conn->prepare("SELECT id, telepon FROM pelanggan WHERE nama = ? LIMIT 1");
            if ($chkCustStmt) {
                $chkCustStmt->bind_param("s", $customer_name);
                $chkCustStmt->execute();
                $check_cust = $chkCustStmt->get_result();
                if ($check_cust && $check_cust->num_rows > 0) {
                    $cust_row = $check_cust->fetch_assoc();
                    if (empty($cust_row['telepon'])) {
                        $updTelpStmt = $conn->prepare("UPDATE pelanggan SET telepon = ? WHERE id = ?");
                        if ($updTelpStmt) {
                            $updTelpStmt->bind_param("si", $customer_phone, $cust_row['id']);
                            $updTelpStmt->execute();
                            $updTelpStmt->close();
                        }
                    }
                } else if ($payment_method !== 'piutang') {
                    $insCustStmt = $conn->prepare("INSERT INTO pelanggan (nama, telepon) VALUES (?, ?)");
                    if ($insCustStmt) {
                        $insCustStmt->bind_param("ss", $customer_name, $customer_phone);
                        $insCustStmt->execute();
                        $insCustStmt->close();
                    }
                }
                $chkCustStmt->close();
            }
        }

        if ($action == 'save_print') {
            $_SESSION['last_sale'] = [
                'ids' => $sale_ids,
                'items' => $items,
                'gross_subtotal' => $total_gross_cart,
                'diskon_transaksi' => $diskon_transaksi,
                'diskon_transaksi_type' => $diskon_transaksi_type,
                'diskon_transaksi_value' => $diskon_transaksi_value,
                'total_raw' => $total_raw,
                'total' => $total_rounded,
                'rounding_amount' => $rounding_amount,
                'rounding_divisor' => $pembagi,
                'receipt_number' => $receipt_number,
                'customer_name' => $customer_name,
                'customer_level_id' => $customer_level_id,
                'customer_level_name' => $customer_level_name,
                'customer_phone' => $customer_phone,
                'payment_method' => $payment_method,
                'payment' => ($payment_method === 'cash') ? $_POST['payment'] : 0,
                'change' => ($payment_method === 'cash') ? $_POST['change'] : 0,
                'biaya_ongkir' => $biaya_ongkir,
                'date' => date('Y-m-d H:i:s'),
                // Loyalty Point data
                'poin_didapat' => $points_awarded,
                'customer_total_poin' => $total_customer_points,
                // Split payment data
                'split_cash' => ($payment_method === 'split') ? $split_cash : 0,
                'split_non_tunai' => ($payment_method === 'split') ? $split_non_tunai : 0,
                'split_method' => ($payment_method === 'split') ? $split_method : ''
            ];
        }

        // Return JSON success response for AJAX
        $response_data = [
            'receipt_number' => $receipt_number,
            'customer_name' => $customer_name,
            'customer_level_id' => $customer_level_id,
            'customer_level_name' => $customer_level_name,
            'gross_subtotal' => $total_gross_cart,
            'diskon_transaksi' => $diskon_transaksi,
            'total' => $total_rounded,
            'payment' => ($payment_method === 'cash') ? $_POST['payment'] : 0,
            'change' => ($payment_method === 'cash') ? $_POST['change'] : 0,
            'payment_method' => $payment_method,
            'customer_phone' => $customer_phone,
            'poin_didapat' => $points_awarded,
            'customer_total_poin' => $total_customer_points
        ];
        
        // Add split payment info to response if split method
        if ($payment_method === 'split') {
            $response_data['split_cash'] = $split_cash;
            $response_data['split_non_tunai'] = $split_non_tunai;
            $response_data['split_method'] = $split_method;
        }

        if (!empty($idempotency_file)) {
            @file_put_contents($idempotency_file, json_encode($response_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        
        respond_json(true, ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.', $response_data);
    }

    if ($expects_json) {
        respond_json(false, 'Keranjang kosong atau data tidak dikirim.');
    }
}

header("Location: ../sales/sales.php");
?>
