<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/stock_mutation_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/expiry_helper.php';
require_once __DIR__ . '/../../helpers/creator_identity_helper.php';
require_once __DIR__ . '/../../helpers/license_helper.php';

enforceWritableLicense($conn, true);

ensureTaxBundlePrintSchema($conn);
ensureExpiryBatchSchema($conn);
ensurePurchaseCreatorColumn($conn);

// Check if logged in
if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check menu access untuk purchases
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'purchases', $role)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

// User sudah divalidasi di awal file, lanjutkan proses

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
        
        // Ambil biaya tambahan
        $biaya_sopir = isset($_POST['biaya_sopir']) ? (float)$_POST['biaya_sopir'] : 0;
        $biaya_kuli = isset($_POST['biaya_kuli']) ? (float)$_POST['biaya_kuli'] : 0;
        $dp = isset($_POST['dp']) ? (float)$_POST['dp'] : 0;
        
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

        $tenantId = requireValidTenantContext(true);
        $storeId = (int)getCurrentStoreId();
        if ($storeId <= 0) {
            throw new Exception('Konteks toko aktif tidak valid. Silakan pilih toko terlebih dahulu.');
        }
        
        // Set transaction isolation level to prevent race conditions
        $conn->query("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
        
        // Begin transaction FIRST before checking
        $conn->begin_transaction();
        
        error_log("[$request_id] Validating nomor pembelian...");
        
        // LANGSUNG GUNAKAN INPUT USER TANPA GENERATE
        $no_sj = $no_sj_input;

        // Validasi supplier_id milik tenant & toko aktif
        $supChk = $conn->prepare("SELECT id FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $supChk->bind_param('iii', $supplier_id, $tenantId, $storeId);
        $supChk->execute();
        $supRow = $supChk->get_result()->fetch_assoc();
        $supChk->close();
        if (!$supRow) {
            throw new Exception('Supplier tidak valid atau bukan milik toko aktif.');
        }

        // Cek apakah nomor sudah digunakan pada toko ini
        $check = $conn->prepare("SELECT id FROM pembelian WHERE tenant_id = ? AND store_id = ? AND nomor_pembelian = ? LIMIT 1");
        if (!$check) {
            throw new Exception('Database error: ' . $conn->error);
        }
        
        $check->bind_param('iis', $tenantId, $storeId, $no_sj);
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
        
        
        $creatorUserId = getAuthenticatedCreatorUserId($conn);
        $hasCreatorCol = ensurePurchaseCreatorColumn($conn);

        // IMPORTANT: Insert products WITHOUT nomor_pembelian in detail rows
        // Only FIRST row gets the nomor_pembelian, rest will be NULL or same group
        if ($hasCreatorCol) {
            $stmt = $conn->prepare("
                INSERT INTO pembelian 
                (tenant_id, store_id, nomor_pembelian, pemasok_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan_digunakan, satuan_id, konversi_satuan, biaya, tax, total_biaya,
                 harga_sebelum_pajak, pajak_persen, pajak_nominal, pajak_inklusif, harga_setelah_pajak,
                 status_pembayaran, dibuat_oleh, notes, expired_date, tanggal_pembelian, biaya_sopir, biaya_kuli, dp) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
        } else {
            $stmt = $conn->prepare("
                INSERT INTO pembelian 
                (tenant_id, store_id, nomor_pembelian, pemasok_id, produk_id, nama_produk, jumlah, jumlah_konversi, satuan_digunakan, satuan_id, konversi_satuan, biaya, tax, total_biaya,
                 harga_sebelum_pajak, pajak_persen, pajak_nominal, pajak_inklusif, harga_setelah_pajak,
                 status_pembayaran, notes, expired_date, tanggal_pembelian, biaya_sopir, biaya_kuli, dp) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
        }
        
        if (!$stmt) {
            throw new Exception('Prepare statement failed: ' . $conn->error);
        }
        
        $globalTax = getGlobalTaxSettings($conn);
        $grand_total = 0;
        foreach ($cart as $index => $item) {
            $product_id = (int)($item['id'] ?? 0);
            if ($product_id <= 0) {
                throw new Exception('Produk pada keranjang pembelian tidak valid.');
            }
            
            // Get product tax policy & name for snapshot with row lock
            $prod_query = $conn->prepare("SELECT id, nama, harga_jual, pajak_pembelian_mode, pajak_pembelian_persen, harga_beli_inklusif_pajak FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
            $prod_query->bind_param("iii", $product_id, $tenantId, $storeId);
            $prod_query->execute();
            $prod_result = $prod_query->get_result();
            $prod_data = $prod_result->fetch_assoc() ?: null;
            $prod_query->close();
            if (!$prod_data) {
                throw new Exception("Produk dengan ID {$product_id} tidak ditemukan.");
            }
            $nama_produk = $prod_data['nama'] ?? 'Produk Unknown';
            
            $quantity = (float)($item['qty'] ?? 0);
            if ($quantity <= 0) {
                throw new Exception("Jumlah pembelian untuk {$nama_produk} harus lebih dari 0.");
            }
            $satuan_digunakan = trim((string)($item['satuan'] ?? ''));
            $satuan_id = isset($item['satuan_id']) && $item['satuan_id'] !== '' ? (int)$item['satuan_id'] : 0;
            $ps_id = isset($item['ps_id']) ? (int)$item['ps_id'] : 0;
            $konversi_satuan = isset($item['konversi']) ? (float)$item['konversi'] : 1;

            // Validasi kepemilikan produk_satuan / satuan dari DB (bukan hanya dari browser)
            $unitValidatedFromDb = false;
            if ($ps_id > 0) {
                $chkPs = $conn->prepare("
                    SELECT ps.id, ps.satuan_id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) AS konversi_aktif
                    FROM produk_satuan ps
                    JOIN satuan s ON s.id = ps.satuan_id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
                    WHERE ps.id = ? AND ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
                    LIMIT 1
                ");
                if ($chkPs) {
                    $chkPs->bind_param('iiii', $ps_id, $product_id, $tenantId, $storeId);
                    $chkPs->execute();
                    $psRow = $chkPs->get_result()->fetch_assoc();
                    $chkPs->close();
                    if (!$psRow) {
                        throw new Exception("Satuan produk tidak valid untuk {$nama_produk}.");
                    }
                    $satuan_id = (int)$psRow['satuan_id'];
                    $satuan_digunakan = (string)$psRow['nama_satuan'];
                    $konversi_satuan = (float)($psRow['konversi_aktif'] ?? 1);
                    $unitValidatedFromDb = true;
                }
            }

            if (!$unitValidatedFromDb && $satuan_id > 0) {
                $chkSat = $conn->prepare("
                    SELECT s.id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) AS konversi_aktif
                    FROM satuan s
                    LEFT JOIN produk_satuan ps ON ps.satuan_id = s.id AND ps.produk_id = ? AND ps.tenant_id = s.tenant_id AND ps.store_id = s.store_id
                    WHERE s.id = ? AND s.tenant_id = ? AND s.store_id = ?
                    LIMIT 1
                ");
                if ($chkSat) {
                    $chkSat->bind_param('iiii', $product_id, $satuan_id, $tenantId, $storeId);
                    $chkSat->execute();
                    $satRow = $chkSat->get_result()->fetch_assoc();
                    $chkSat->close();
                    if (!$satRow) {
                        $satuan_id = 0;
                    } else {
                        $satuan_digunakan = (string)$satRow['nama_satuan'];
                        $konversi_satuan = (float)($satRow['konversi_aktif'] ?? 1);
                        $unitValidatedFromDb = true;
                    }
                }
            }

            if ($konversi_satuan <= 0) {
                $konversi_satuan = 1;
            }
            $jumlah_konversi = round($quantity * $konversi_satuan, 3);
            $cost = isset($item['price']) ? (float)$item['price'] : (float)($item['cost'] ?? 0);
            $sell = isset($item['sell_price']) ? (float)$item['sell_price'] : (float)($item['sell'] ?? 0);
            $origSell = isset($item['original_sell_price']) ? (float)$item['original_sell_price'] : $sell;
            $sellExplicitlyModified = !empty($item['sell_changed']) || !empty($item['apply_default_sell']) || (abs($sell - $origSell) > 0.01);
            $ms_price = isset($item['ms_price']) ? (float)$item['ms_price'] : 0;

            // Server-side authoritative purchase tax calculation
            $buyPolicy = resolveProductPurchaseTaxPolicy($conn, $prod_data, $globalTax);
            $lineInputCost = $quantity * $cost;
            $lineTaxCalc = calculatePurchaseCostWithTax($lineInputCost, $buyPolicy['active'] ? $buyPolicy['rate'] : 0.0, $buyPolicy['is_inclusive']);
            $unitTaxCalc = calculatePurchaseCostWithTax($cost, $buyPolicy['active'] ? $buyPolicy['rate'] : 0.0, $buyPolicy['is_inclusive']);

            $harga_sebelum_pajak_line = $lineTaxCalc['harga_sebelum_pajak'];
            $pajak_persen_line = $lineTaxCalc['pajak_persen'];
            $pajak_nominal_line = $lineTaxCalc['pajak_nominal'];
            $pajak_inklusif_line = $lineTaxCalc['pajak_inklusif'];
            $harga_setelah_pajak_line = $lineTaxCalc['harga_setelah_pajak'];

            // Harga per satuan dasar (pcs/unit terkecil) untuk update master produk
            $base_pre_tax = $konversi_satuan > 0 ? round($unitTaxCalc['harga_sebelum_pajak'] / $konversi_satuan, 2) : $unitTaxCalc['harga_sebelum_pajak'];
            $base_tax_amt = $konversi_satuan > 0 ? round($unitTaxCalc['pajak_nominal'] / $konversi_satuan, 2) : $unitTaxCalc['pajak_nominal'];
            $base_cost_after_tax = $konversi_satuan > 0 ? round($unitTaxCalc['harga_setelah_pajak'] / $konversi_satuan, 2) : $unitTaxCalc['harga_setelah_pajak'];
            $base_sell = ($sellExplicitlyModified && $konversi_satuan > 0) ? ($sell / $konversi_satuan) : 0;
            $total = $harga_setelah_pajak_line;
            $grand_total += $total;

            $expired_date = normalizeExpiryDate($item['expired_date'] ?? '');

            // Set nomor pembelian untuk setiap baris
            if ($hasCreatorCol) {
                $stmt->bind_param(
                    'iisiisddsidddddddidsisssddd',
                    $tenantId,
                    $storeId,
                    $no_sj,
                    $supplier_id,
                    $product_id,
                    $nama_produk,
                    $quantity,
                    $jumlah_konversi,
                    $satuan_digunakan,
                    $satuan_id,
                    $konversi_satuan,
                    $unitTaxCalc['harga_setelah_pajak'],
                    $pajak_nominal_line,
                    $total,
                    $harga_sebelum_pajak_line,
                    $pajak_persen_line,
                    $pajak_nominal_line,
                    $pajak_inklusif_line,
                    $harga_setelah_pajak_line,
                    $payment_status,
                    $creatorUserId,
                    $notes,
                    $expired_date,
                    $purchase_date,
                    $biaya_sopir,
                    $biaya_kuli,
                    $dp
                );
            } else {
                $stmt->bind_param(
                    'iisiisddsidddddddidssssddd',
                    $tenantId,
                    $storeId,
                    $no_sj,
                    $supplier_id,
                    $product_id,
                    $nama_produk,
                    $quantity,
                    $jumlah_konversi,
                    $satuan_digunakan,
                    $satuan_id,
                    $konversi_satuan,
                    $unitTaxCalc['harga_setelah_pajak'],
                    $pajak_nominal_line,
                    $total,
                    $harga_sebelum_pajak_line,
                    $pajak_persen_line,
                    $pajak_nominal_line,
                    $pajak_inklusif_line,
                    $harga_setelah_pajak_line,
                    $payment_status,
                    $notes,
                    $expired_date,
                    $purchase_date,
                    $biaya_sopir,
                    $biaya_kuli,
                    $dp
                );
            }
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
            
            // Update product stock and cost (harga_jual HANYA diubah jika user mengubah/setuju eksplisit)
            $update_stmt = $conn->prepare("
                UPDATE produk 
                SET stok = stok + ?, 
                    harga_beli = ?,
                    harga_modal_sebelum_pajak = ?,
                    nominal_pajak_modal = ?,
                    harga_modal_setelah_pajak = ?,
                    harga_jual = IF(? > 0, ?, harga_jual)
                WHERE id = ? AND tenant_id = ? AND store_id = ?
            ");
            
            if (!$update_stmt) {
                throw new Exception('Failed to prepare update: ' . $conn->error);
            }
            
            $update_stmt->bind_param('ddddddiiii', $jumlah_konversi, $base_cost_after_tax, $base_pre_tax, $base_tax_amt, $base_cost_after_tax, $base_sell, $base_sell, $product_id, $tenantId, $storeId);
            
            if (!$update_stmt->execute()) {
                throw new Exception('Failed to update stock: ' . $update_stmt->error);
            }
            $update_stmt->close();

            // Catat ke kartu stok (mutasi stok)
            $user_id_tx = $creatorUserId;
            $username_tx = resolveCreatorDisplayName($_SESSION['username'] ?? '');
            $stk_res = $conn->query("SELECT stok FROM produk WHERE id = $product_id AND tenant_id = $tenantId AND store_id = $storeId");
            $new_bal = ($stk_res && $stk_row = $stk_res->fetch_assoc()) ? (float)$stk_row['stok'] : 0;
            $mutOk = logStockMutation($conn, $product_id, 'pembelian', $no_sj, $jumlah_konversi, 0, $new_bal, $satuan_digunakan, "Pembelian SJ $no_sj: $nama_produk x $quantity $satuan_digunakan", $user_id_tx, $username_tx);
            if (!$mutOk) {
                throw new Exception("Gagal mencatat riwayat mutasi stok pembelian.");
            }

            // Catat batch expiry jika diisi (tidak menimpa batch lama)
            if ($expired_date !== null) {
                addProductExpiryBatch($conn, $product_id, $expired_date, $jumlah_konversi, 'pembelian', $no_sj, "Pembelian SJ $no_sj");
            }

            // Update harga jual multisatuan default jika diberikan
            if ($ms_price > 0 && $ps_id > 0) {
                $ms_stmt = $conn->prepare("UPDATE produk_satuan SET harga_jual = ? WHERE id = ? AND produk_id = ? AND tenant_id = ? AND store_id = ?");
                if ($ms_stmt) {
                    $ms_stmt->bind_param('diiii', $ms_price, $ps_id, $product_id, $tenantId, $storeId);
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
        // Hook sinkronisasi harga otomatis antar toko setelah pembelian commit
        try {
            $psHelper = __DIR__ . '/../../helpers/price_sync_helper.php';
            if (file_exists($psHelper) && !empty($items) && is_array($items)) {
                require_once $psHelper;
                if (function_exists('price_sync_on_source_price_changed')) {
                    $uIdSync = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
                    $seenSyncPids = [];
                    foreach ($items as $_itSync) {
                        $_pidSync = (int)($_itSync['product_id'] ?? 0);
                        if ($_pidSync > 0 && !isset($seenSyncPids[$_pidSync])) {
                            $seenSyncPids[$_pidSync] = true;
                            price_sync_on_source_price_changed($conn, $tenantId, $storeId, $_pidSync, ['modal', 'jual', 'multisatuan'], $uIdSync, (string)($_SESSION['username'] ?? ''));
                        }
                    }
                }
            }
        } catch (Throwable $eSync) {
            error_log('price_sync_on_source_price_changed (process_purchase): ' . $eSync->getMessage());
        }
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
            'dibuat_oleh' => $creatorUserId,
            'creator_name' => resolveCreatorDisplayName($_SESSION['username'] ?? ''),
            'notes' => $notes,
            'items' => $cart,
            'total' => $grand_total,
            'biaya_sopir' => $biaya_sopir,
            'biaya_kuli' => $biaya_kuli,
            'dp' => $dp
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
