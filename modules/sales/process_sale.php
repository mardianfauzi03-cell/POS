<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/point_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__, 2) . '/helpers/shift_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tax_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/bundle_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/expiry_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/license_helper.php';

enforceWritableLicense($conn, true);

ensurePointSchema($conn);
ensureMasterPosSchema($conn);
ensureTaxBundlePrintSchema($conn);
ensureExpiryBatchSchema($conn);

ob_start();

function respond_json($success, $message, $extra = [], $httpCode = 200) {
    if (ob_get_length() > 0) {
        ob_end_clean();
    }
    if ($httpCode !== 200) {
        http_response_code($httpCode);
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    $response = array_merge(['success' => $success, 'message' => $message], $extra);
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function ensureOfflineSalesSyncSchema($conn) {
    if (!empty($_SESSION['__offline_sales_schema_ok'])) {
        return;
    }
    @$conn->query("CREATE TABLE IF NOT EXISTS penjualan_offline_sync (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_tx_id VARCHAR(80) NOT NULL,
        nomor_struk VARCHAR(30) NOT NULL,
        total DECIMAL(15,2) NOT NULL DEFAULT 0,
        needs_stock_opname TINYINT(1) NOT NULL DEFAULT 0,
        negative_stock_note TEXT NULL,
        kasir_id INT NULL,
        offline_created_at DATETIME NULL,
        synced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_client_tx_id (client_tx_id),
        KEY idx_nomor_struk (nomor_struk)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $cols = [
        'client_tx_id' => 'VARCHAR(80) NULL AFTER nomor_struk',
        'offline_created_at' => 'DATETIME NULL AFTER tanggal_penjualan',
        'is_offline_sync' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER offline_created_at',
        'needs_stock_opname' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER is_offline_sync'
    ];
    foreach ($cols as $c => $def) {
        $chk = @$conn->query("SHOW COLUMNS FROM penjualan LIKE '{$c}'");
        if (!$chk || $chk->num_rows === 0) {
            @$conn->query("ALTER TABLE penjualan ADD COLUMN {$c} {$def}");
        }
    }
    $ix = @$conn->query("SHOW INDEX FROM penjualan WHERE Key_name = 'idx_penjualan_client_tx_id'");
    if (!$ix || $ix->num_rows === 0) {
        @$conn->query("ALTER TABLE penjualan ADD INDEX idx_penjualan_client_tx_id (client_tx_id)");
    }
    $_SESSION['__offline_sales_schema_ok'] = true;
}

// Keep legacy runtime schema guards intact
$check_column = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'satuan_digunakan'");
if ($check_column && $check_column->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
}
$check_shipping = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'biaya_ongkir'");
if ($check_shipping && $check_shipping->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN biaya_ongkir DECIMAL(15,2) DEFAULT 0");
}
$check_dt = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'diskon_transaksi'");
if ($check_dt && $check_dt->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN diskon_transaksi DECIMAL(15,2) DEFAULT 0");
}
$metode_col = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_pembayaran'");
if ($metode_col && $metode_col->num_rows > 0) {
    $type = $metode_col->fetch_assoc()['Type'] ?? '';
    if (strpos($type, "'piutang'") === false || strpos($type, "'split'") === false) {
        $conn->query("ALTER TABLE penjualan MODIFY COLUMN metode_pembayaran ENUM('cash','transfer','debit','credit','piutang','split') DEFAULT 'cash'");
    }
}
$check_split_tunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'uang_tunai'");
if ($check_split_tunai && $check_split_tunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN uang_tunai DECIMAL(15,2) DEFAULT 0");
}
$check_split_nontunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'uang_non_tunai'");
if ($check_split_nontunai && $check_split_nontunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN uang_non_tunai DECIMAL(15,2) DEFAULT 0");
}
$check_metode_nontunai = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_non_tunai'");
if ($check_metode_nontunai && $check_metode_nontunai->num_rows == 0) {
    $conn->query("ALTER TABLE penjualan ADD COLUMN metode_non_tunai VARCHAR(50) DEFAULT NULL");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    $expects_json = !empty($action) || !empty($_POST['cart']);

    if (empty($_SESSION['loggedin'])) {
        if ($expects_json) {
            respond_json(false, 'Sesi berakhir. Silakan login kembali lalu sinkronkan ulang.', ['error' => 'unauthenticated'], 401);
        }
        header('Location: ../../auth/login.php');
        exit;
    }

    ensureOfflineSalesSyncSchema($conn);

    // Atomic DB + file idempotency check for offline transaction sync retries
    $client_tx_id_raw = trim((string)($_POST['client_tx_id'] ?? ''));
    $client_tx_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $client_tx_id_raw);
    if ($client_tx_id !== '') {
        $dbIdemStmt = $conn->prepare("SELECT nomor_struk, total, needs_stock_opname, negative_stock_note FROM penjualan_offline_sync WHERE client_tx_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        if ($dbIdemStmt) {
            $dbIdemStmt->bind_param('sii', $client_tx_id, $tenantId, $storeId);
            $dbIdemStmt->execute();
            $exSync = $dbIdemStmt->get_result()->fetch_assoc();
            $dbIdemStmt->close();
            if ($exSync && !empty($exSync['nomor_struk'])) {
                respond_json(true, 'Transaksi offline sudah tersinkronisasi sebelumnya (duplikat dicegah).', [
                    'receipt_number' => $exSync['nomor_struk'],
                    'total' => (float)$exSync['total'],
                    'deduplicated' => true,
                    'needs_stock_opname' => ((int)($exSync['needs_stock_opname'] ?? 0) === 1),
                    'negative_stock_note' => $exSync['negative_stock_note'] ?? ''
                ]);
            }
        }
    }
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
                $cached_payload['deduplicated'] = true;
                respond_json(true, ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.', $cached_payload);
            }
        }
    }

    if (isset($_POST['cart'])) {
        $cart = $_POST['cart'];
        $customer_name = trim((string)($_POST['customer_name'] ?? 'Umum'));
        if ($customer_name === '') $customer_name = 'Umum';
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $biaya_ongkir = isset($_POST['biaya_ongkir']) ? max(0.0, floatval($_POST['biaya_ongkir'])) : 0.0;

        $diskon_transaksi = isset($_POST['diskon_transaksi']) ? max(0.0, floatval($_POST['diskon_transaksi'])) : 0.0;
        $diskon_transaksi_type = $_POST['diskon_transaksi_type'] ?? 'rp';
        $diskon_transaksi_value = isset($_POST['diskon_transaksi_value']) ? floatval($_POST['diskon_transaksi_value']) : 0.0;

        $split_cash = isset($_POST['split_cash']) ? floatval($_POST['split_cash']) : 0.0;
        $split_non_tunai = isset($_POST['split_non_tunai']) ? floatval($_POST['split_non_tunai']) : 0.0;
        $split_method = $_POST['split_method'] ?? '';
        $customer_phone = trim((string)($_POST['customer_phone'] ?? ''));

        $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
        $kasir_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
        $kasir_name = (string)($_SESSION['username'] ?? 'Kasir');
        $tenantId = requireValidTenantContext(true);
        $storeId = (int)getCurrentStoreId();
        if ($storeId <= 0) {
            respond_json(false, 'Konteks toko aktif tidak valid. Silakan pilih toko terlebih dahulu.');
        }

        $globalTax = getGlobalTaxSettings($conn, true);
        $allowNegativeStock = ((int)($globalTax['allow_negative_stock'] ?? 0) === 1);
        $isOfflineSync = ((int)($_POST['is_offline_sync'] ?? 0) === 1) ? 1 : 0;
        $offlineCreatedAtRaw = trim((string)($_POST['offline_created_at'] ?? ''));
        $offlineCreatedAt = null;
        if ($offlineCreatedAtRaw !== '') {
            $ts = strtotime($offlineCreatedAtRaw);
            if ($ts !== false) {
                $offlineCreatedAt = date('Y-m-d H:i:s', $ts);
            }
        }
        // Policy: when kasir offline syncs a sale whose server stock depleted, allow negative stock + flag opname
        $effectiveAllowNegativeStock = ($allowNegativeStock || $isOfflineSync === 1);
        $needsStockOpname = 0;
        $negativeStockItems = [];
        $offlineDeviceId = substr(trim((string)($_POST['device_id'] ?? '')), 0, 80);
        $offlineDeviceName = substr(trim((string)($_POST['device_name'] ?? '')), 0, 120);
        $offlineSnapVer = substr(trim((string)($_POST['snapshot_version'] ?? '')), 0, 60);
        $offlineAppVer = substr(trim((string)($_POST['app_version'] ?? '')), 0, 40);
        $offlineKasirUsername = (string)($_SESSION['username'] ?? '');
        $offlineSyncStatus = 'synced';
        if ($isOfflineSync === 1) {
            $opHelper = dirname(__DIR__, 2) . '/helpers/offline_policy_helper.php';
            if (file_exists($opHelper)) {
                require_once $opHelper;
                $offPol = offline_get_policy($conn, $tenantId);
                if (empty($offPol['offline_enabled'])) {
                    $offlineSyncStatus = 'pending_review';
                }
            }
        }

        $inTransaction = false;
        $receiptLockAcquired = false;

        try {
            if (empty($cart) || !is_array($cart)) {
                throw new Exception('Keranjang kosong atau tidak valid.');
            }

            // Parse cart rows first
            $parsed_cart = [];
            $product_cumulative_base_qty = [];
            foreach ($cart as $cart_item_json) {
                $item = is_array($cart_item_json) ? $cart_item_json : json_decode($cart_item_json, true);
                if (!is_array($item) || empty($item['id']) || !isset($item['quantity'])) {
                    throw new Exception('Data keranjang tidak valid, silakan ulangi.');
                }
                $p_id = intval($item['id']);
                $p_qty = (int)round(floatval($item['quantity']));
                if ($p_id <= 0 || $p_qty <= 0) {
                    throw new Exception('Produk atau kuantitas harus lebih besar dari 0.');
                }
                $item['id'] = $p_id;
                $item['quantity'] = $p_qty;
                $konvTmp = max(0.001, floatval($item['konversi'] ?? 1));
                $product_cumulative_base_qty[$p_id] = ($product_cumulative_base_qty[$p_id] ?? 0.0) + ($p_qty * $konvTmp);
                $parsed_cart[] = $item;
            }

            $conn->begin_transaction();
            $inTransaction = true;

            // Customer for piutang
            if ($payment_method === 'piutang' && $customer_name !== '') {
                $chkCust = $conn->prepare("SELECT id FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama) = LOWER(?) AND aktif = 1 LIMIT 1");
                $chkCust->bind_param('iis', $tenantId, $storeId, $customer_name);
                $chkCust->execute();
                $cRes = $chkCust->get_result();
                if ($cRes->num_rows === 0) {
                    $chkCust->close();
                    $insC = $conn->prepare("INSERT INTO pelanggan (tenant_id, store_id, nama, aktif) VALUES (?, ?, ?, 1)");
                    $insC->bind_param('iis', $tenantId, $storeId, $customer_name);
                    $insC->execute();
                    $insC->close();
                } else {
                    $chkCust->close();
                }
            }

            $lockName = 'pos_receipt_seq_lock_' . $tenantId . '_' . $storeId;
            $lockRes = @$conn->query("SELECT GET_LOCK('" . $conn->real_escape_string($lockName) . "', 5) AS locked");
            if ($lockRes && ($lr = $lockRes->fetch_assoc()) && (int)($lr['locked'] ?? 0) === 1) {
                $receiptLockAcquired = true;
            }
            $todayPrefix = 'STR' . date('Ymd');
            $seqSql = $conn->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(nomor_struk, 12, 4) AS UNSIGNED)), 0) AS max_seq FROM penjualan WHERE tenant_id = ? AND store_id = ? AND nomor_struk LIKE CONCAT(?, '%')");
            $nextSeq = 1;
            if ($seqSql) {
                $seqSql->bind_param('iis', $tenantId, $storeId, $todayPrefix);
                $seqSql->execute();
                $seqRow = $seqSql->get_result()->fetch_assoc();
                $nextSeq = ((int)($seqRow['max_seq'] ?? 0)) + 1;
                $seqSql->close();
            }
            $receipt_number = $todayPrefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
            $effective_level = resolveCustomerLevel($conn, $customer_id, $customer_name);
            $customer_level_id = (int)($effective_level['id'] ?? 1);
            $customer_level_name = (string)($effective_level['nama'] ?? $effective_level['nama_level'] ?? 'Eceran');
            $active_shift = getActiveShift($conn, $kasir_id);
            $shift_id_val = ($active_shift && !empty($active_shift['id'])) ? intval($active_shift['id']) : null;

            // Step 1-2: Resolve all products, bundles, authoritative pricing, and aggregate physical stock requirements
            $total_gross_cart = 0.0;
            $requiredPhysicalStock = []; // product_id => ['qty' => float, 'sources' => [...]]

            foreach ($parsed_cart as &$item) {
                $p_id = (int)$item['id'];
                $p_qty = (int)$item['quantity'];

                $prodStmt = $conn->prepare("
                    SELECT p.*, k.pajak_penjualan_mode AS cat_pajak_mode, k.pajak_penjualan_persen AS cat_pajak_persen
                    FROM produk p
                    LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
                    WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? LIMIT 1
                ");
                $prodStmt->bind_param('iii', $p_id, $tenantId, $storeId);
                $prodStmt->execute();
                $prodRow = $prodStmt->get_result()->fetch_assoc();
                $prodStmt->close();

                if (!$prodRow || (int)($prodRow['is_active'] ?? 1) !== 1) {
                    throw new Exception('Produk "' . ($item['name'] ?? $p_id) . '" tidak ditemukan atau sudah dinonaktifkan.');
                }

                $isBundle = ((int)($prodRow['is_bundle'] ?? 0) === 1);
                $item['_db_product'] = $prodRow;
                $item['_is_bundle'] = $isBundle;
                $item['name'] = $prodRow['nama'];
                $item['kode'] = $prodRow['kode'];

                if ($isBundle) {
                    if (!isBundlePromoActiveNow($prodRow)) {
                        throw new Exception('Promo paket bundling "' . $prodRow['nama'] . '" tidak aktif atau di luar masa promo.');
                    }
                    $bundleFull = getBundleWithComponents($conn, $p_id);
                    if (!$bundleFull || empty($bundleFull['components'])) {
                        throw new Exception('Komposisi paket "' . $prodRow['nama'] . '" kosong.');
                    }

                    $konv = 1.0;
                    $unitPrice = (float)$prodRow['harga_jual'];
                    $p_price_cart = isset($item['price']) ? floatval($item['price']) : $unitPrice;
                    if ($p_price_cart >= $unitPrice) {
                        // Use bundle promo price as authoritative server price unless cashier explicitly gave higher valid price
                        $unitPrice = ($unitPrice > 0) ? $unitPrice : $p_price_cart;
                    }

                    $bundleModalTotal = 0.0;
                    foreach ($bundleFull['components'] as $comp) {
                        if ((int)$comp['component_is_active'] !== 1) {
                            throw new Exception("Paket {$prodRow['nama']} tidak dapat dijual karena komponen \"{$comp['component_nama']}\" nonaktif.");
                        }
                        if ((int)$comp['component_is_bundle'] === 1) {
                            throw new Exception("Paket {$prodRow['nama']} memiliki komponen bundling rekursif yang tidak valid.");
                        }
                        $cId = (int)$comp['component_product_id'];
                        $needBase = (float)$comp['quantity'] * max(0.001, (float)$comp['konversi']) * $p_qty;
                        $bundleModalTotal += ((float)$comp['component_harga_beli'] * $needBase);

                        if (!isset($requiredPhysicalStock[$cId])) {
                            $requiredPhysicalStock[$cId] = ['qty' => 0.0, 'bundle_context' => null];
                        }
                        $requiredPhysicalStock[$cId]['qty'] += $needBase;
                        $requiredPhysicalStock[$cId]['bundle_context'] = [
                            'bundle_name' => $prodRow['nama'],
                            'bundle_qty' => $p_qty,
                            'need_from_bundle' => $needBase,
                        ];
                    }

                    $item['price'] = $unitPrice;
                    $item['konversi'] = 1.0;
                    $item['satuan'] = 'paket';
                    $item['_cost_total'] = $bundleModalTotal;
                    $item['_cost_per_unit'] = $p_qty > 0 ? ($bundleModalTotal / $p_qty) : 0;
                    $item['_bundle_components'] = $bundleFull['components'];
                    $item['_smart_pricing'] = ['base_price' => $unitPrice, 'rule_id' => null, 'tier_min_qty' => null, 'tier_max_qty' => null];
                } else {
                    $cum_base = $product_cumulative_base_qty[$p_id] ?? $p_qty;
                    $item_ps_id = !empty($item['ps_id']) ? intval($item['ps_id']) : null;
                    $satuan_identifier = $item_ps_id ?: (!empty($item['satuan_id']) ? intval($item['satuan_id']) : null);
                    $satuan_name = !empty($item['satuan']) ? trim($item['satuan']) : ($prodRow['satuan_default'] ?: 'pcs');

                    $pricing_eval = calculateSmartPrice($conn, $p_id, $cum_base, [
                        'customer_id' => $customer_id,
                        'level_id' => $customer_level_id,
                        'satuan_id' => $satuan_identifier,
                        'satuan_name' => $satuan_name
                    ]);
                    $auth_price = (float)($pricing_eval['final_price'] ?? 0);
                    $effective_konv = max(0.001, (float)($pricing_eval['konversi'] ?? ($item['konversi'] ?? 1.0)));

                    $p_price_cart = isset($item['price']) ? floatval($item['price']) : null;
                    $cost_base = (float)$prodRow['harga_beli'];
                    if ($cost_base <= 0 && !empty($item['harga_beli'])) {
                        $cost_base = floatval($item['harga_beli']);
                    }
                    $total_cost_satuan = $cost_base * $effective_konv;

                    if (!empty($item['is_manual_price']) && $p_price_cart !== null) {
                        if (!canEditSalesUnitPrice($conn)) {
                            throw new Exception("Anda tidak memiliki izin untuk mengubah harga jual satuan secara manual.");
                        }
                        if ($p_price_cart < $total_cost_satuan) {
                            throw new Exception('Harga jual sementara (Rp ' . number_format($p_price_cart, 0, ',', '.') . ') lebih kecil dari harga modal untuk produk ' . $prodRow['nama'] . ' (Rp ' . number_format($total_cost_satuan, 0, ',', '.') . ')');
                        }
                        $item['price'] = $p_price_cart;
                    } elseif ($auth_price < $total_cost_satuan && $p_price_cart !== null && $p_price_cart >= $total_cost_satuan) {
                        $item['price'] = $p_price_cart;
                    } elseif ($p_price_cart === null || $p_price_cart < $auth_price) {
                        $item['price'] = $auth_price;
                    } else {
                        $item['price'] = $auth_price > 0 ? $auth_price : $p_price_cart;
                    }

                    if ($item['price'] < $total_cost_satuan) {
                        throw new Exception('Transaksi dibatalkan: harga jual (Rp ' . number_format($item['price'], 0, ',', '.') . ') lebih kecil dari harga modal untuk produk ' . $prodRow['nama'] . ' (Rp ' . number_format($total_cost_satuan, 0, ',', '.') . ')');
                    }

                    $needBase = $p_qty * $effective_konv;
                    if (!isset($requiredPhysicalStock[$p_id])) {
                        $requiredPhysicalStock[$p_id] = ['qty' => 0.0, 'bundle_context' => null];
                    }
                    $requiredPhysicalStock[$p_id]['qty'] += $needBase;

                    $item['konversi'] = $effective_konv;
                    $item['satuan'] = $satuan_name;
                    $item['_cost_per_unit'] = $cost_base;
                    $item['_cost_total'] = $total_cost_satuan * $p_qty;
                    $item['_smart_pricing'] = $pricing_eval;
                }

                // Item discount
                $p_gross = $item['price'] * $p_qty;
                $p_disc_type = strtolower(trim((string)($item['diskon_type'] ?? 'rp')));
                $p_disc_val = isset($item['diskon_value']) ? floatval($item['diskon_value']) : floatval($item['diskon'] ?? 0);
                $p_item_disc = ($p_disc_type === 'percent')
                    ? ($p_gross * (max(0.0, min(100.0, $p_disc_val)) / 100.0))
                    : max(0.0, min($p_gross, $p_disc_val));
                $p_pre = max(0.0, $p_gross - $p_item_disc);
                $total_gross_cart += $p_pre;

                $item['_gross'] = $p_gross;
                $item['_item_discount'] = round($p_item_disc, 2);
                $item['_pre_tx_total'] = $p_pre;
            }
            unset($item);

            // Step 3: Lock & Validate ALL Physical Stock Rows (sorted IDs prevent deadlocks across concurrent cashiers)
            $lockIds = array_keys($requiredPhysicalStock);
            sort($lockIds, SORT_NUMERIC);
            $lockedStockMap = [];

            foreach ($lockIds as $lid) {
                $lStmt = $conn->prepare("SELECT id, nama, stok, COALESCE(satuan_default, 'pcs') AS satuan_default, is_active FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1 FOR UPDATE");
                $lStmt->bind_param('iii', $lid, $tenantId, $storeId);
                $lStmt->execute();
                $lRow = $lStmt->get_result()->fetch_assoc();
                $lStmt->close();

                if (!$lRow || (int)$lRow['is_active'] !== 1) {
                    throw new Exception("Produk komponen/barang ID {$lid} tidak tersedia atau nonaktif.");
                }

                $needed = (float)$requiredPhysicalStock[$lid]['qty'];
                $avail = (float)$lRow['stok'];
                if ($needed > $avail) {
                    if (!$effectiveAllowNegativeStock) {
                        $bCtx = $requiredPhysicalStock[$lid]['bundle_context'];
                        if ($bCtx) {
                            throw new Exception(
                                "{$bCtx['bundle_name']} tidak dapat dijual sebanyak {$bCtx['bundle_qty']} paket.\nPenyebab: Stok {$lRow['nama']} hanya tersedia {$avail} {$lRow['satuan_default']} (total dibutuhkan {$needed} {$lRow['satuan_default']})."
                            );
                        }
                        throw new Exception("Stok tidak cukup untuk produk {$lRow['nama']}! Stok tersedia: {$avail} {$lRow['satuan_default']}, dibutuhkan: {$needed} {$lRow['satuan_default']}");
                    }
                    if ($isOfflineSync === 1) {
                        $needsStockOpname = 1;
                        $negativeStockItems[] = "{$lRow['nama']} (butuh {$needed}, tersedia {$avail} {$lRow['satuan_default']})";
                    }
                }

                $lockedStockMap[$lid] = [
                    'nama' => $lRow['nama'],
                    'stok' => $avail,
                    'satuan' => $lRow['satuan_default'],
                ];
            }

            // Step 4: Server-side proportional transaction discount + DPP + Tax calculation
            $diskon_transaksi = max(0.0, min($total_gross_cart, $diskon_transaksi));
            $allocated_tx_discount = 0.0;
            $total_cart_count = count($parsed_cart);

            $total_dpp_all = 0.0;
            $total_tax_all = 0.0;
            $total_incl_all = 0.0;
            $taxRatesUsed = [];
            $taxModesUsed = [];

            $sale_ids = [];
            $items = [];

            foreach ($parsed_cart as $idx => $item) {
                $product_id = (int)$item['id'];
                $quantity = (int)$item['quantity'];
                $satuan_digunakan = (string)$item['satuan'];
                $price = (float)$item['price'];
                $konversi_satuan = (float)$item['konversi'];
                $isBundle = !empty($item['_is_bundle']);
                $prodRow = $item['_db_product'];

                $gross_total = (float)$item['_gross'];
                $diskon_amount = (float)$item['_item_discount'];
                $item_pre_tx = (float)$item['_pre_tx_total'];

                $item_tx_discount = 0.0;
                if ($diskon_transaksi > 0 && $total_gross_cart > 0) {
                    if ($idx === $total_cart_count - 1) {
                        $item_tx_discount = max(0.0, round($diskon_transaksi - $allocated_tx_discount, 2));
                    } else {
                        $item_tx_discount = round($diskon_transaksi * ($item_pre_tx / $total_gross_cart), 2);
                        $allocated_tx_discount += $item_tx_discount;
                    }
                }

                $lineAfterDiscount = max(0.0, $item_pre_tx - $item_tx_discount);

                // Resolve & compute sales tax ONCE per cart line (never double-tax bundle components!)
                $taxPolicy = resolveProductSalesTaxPolicy($conn, $prodRow, null, $globalTax);
                $taxCalc = calculateLineSalesTax($lineAfterDiscount, $taxPolicy);

                $dpp = (float)$taxCalc['dpp'];
                $pajakNominal = (float)$taxCalc['pajak_nominal'];
                $totalLineInclTax = (float)$taxCalc['total_incl_pajak'];
                $pajakPersen = (float)$taxCalc['pajak_persen'];
                $pajakInklusif = (int)$taxCalc['pajak_inklusif'];
                $pajakMode = (string)$taxCalc['pajak_mode'];

                $total_dpp_all += $dpp;
                $total_tax_all += $pajakNominal;
                $total_incl_all += $totalLineInclTax;

                if ($pajakNominal > 0 || $pajakPersen > 0) {
                    $taxRatesUsed[] = rtrim(rtrim(number_format($pajakPersen, 2, '.', ''), '0'), '.') . '%';
                }
                $taxModesUsed[] = $pajakMode;

                // Smart pricing snapshot (fixed keys matching pricing_engine.php!)
                $smart_data = $item['_smart_pricing'] ?? [];
                $harga_standar = (float)($smart_data['harga_standar'] ?? $smart_data['base_price'] ?? $prodRow['harga_jual']);
                $hb_id = !empty($smart_data['rule_id']) ? (int)$smart_data['rule_id'] : null;
                $tier_min = isset($smart_data['tier_min_qty']) && $smart_data['tier_min_qty'] !== null ? (int)$smart_data['tier_min_qty'] : null;
                $tier_max = isset($smart_data['tier_max_qty']) && $smart_data['tier_max_qty'] !== null ? (int)$smart_data['tier_max_qty'] : null;

                $pajakRateLabel = $pajakPersen > 0 ? (rtrim(rtrim(number_format($pajakPersen, 2, '.', ''), '0'), '.') . '%') : '0%';

                // Step 5: Save penjualan row (prepared statement)
                $clientTxDbVal = ($client_tx_id !== '') ? $client_tx_id : null;
                if ($payment_method === 'split') {
                    $insPj = $conn->prepare("INSERT INTO penjualan
                        (tenant_id, store_id, produk_id, jumlah, total, tax, dpp_total, pajak_persen_summary, pajak_status_inklusif,
                         nomor_struk, client_tx_id, offline_created_at, is_offline_sync, needs_stock_opname,
                         nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, kasir_id, shift_id,
                         metode_pembayaran, satuan_digunakan, biaya_ongkir, uang_tunai, uang_non_tunai, metode_non_tunai, diskon_transaksi)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $insPj->bind_param(
                        'iiiidddsssssiisisiissdddsd',
                        $tenantId, $storeId, $product_id, $quantity, $totalLineInclTax, $pajakNominal, $dpp, $pajakRateLabel, $pajakMode,
                        $receipt_number, $clientTxDbVal, $offlineCreatedAt, $isOfflineSync, $needsStockOpname,
                        $customer_name, $customer_level_id, $customer_level_name, $kasir_id, $shift_id_val,
                        $payment_method, $satuan_digunakan, $biaya_ongkir, $split_cash, $split_non_tunai, $split_method, $diskon_transaksi
                    );
                } else {
                    $insPj = $conn->prepare("INSERT INTO penjualan
                        (tenant_id, store_id, produk_id, jumlah, total, tax, dpp_total, pajak_persen_summary, pajak_status_inklusif,
                         nomor_struk, client_tx_id, offline_created_at, is_offline_sync, needs_stock_opname,
                         nama_pelanggan, level_pelanggan_id, nama_level_pelanggan, kasir_id, shift_id,
                         metode_pembayaran, satuan_digunakan, biaya_ongkir, diskon_transaksi)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $insPj->bind_param(
                        'iiiidddsssssiisisiissdd',
                        $tenantId, $storeId, $product_id, $quantity, $totalLineInclTax, $pajakNominal, $dpp, $pajakRateLabel, $pajakMode,
                        $receipt_number, $clientTxDbVal, $offlineCreatedAt, $isOfflineSync, $needsStockOpname,
                        $customer_name, $customer_level_id, $customer_level_name, $kasir_id, $shift_id_val,
                        $payment_method, $satuan_digunakan, $biaya_ongkir, $diskon_transaksi
                    );
                }
                if (!$insPj->execute()) {
                    throw new Exception('Gagal menyimpan data penjualan: ' . $insPj->error);
                }
                $sale_ids[] = (int)$conn->insert_id;
                $insPj->close();

                // Step 6: Save transaksi_detail row with DPP as subtotal (accurate COGS & profit without double counting!)
                $total_harga_beli = (float)$item['_cost_total'];
                $keuntungan = round($dpp - $total_harga_beli, 2);
                $costPerUnitDb = (float)$item['_cost_per_unit'];
                $isBundleInt = $isBundle ? 1 : 0;

                $insTd = $conn->prepare("INSERT INTO transaksi_detail
                    (tenant_id, store_id, nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah,
                     subtotal, diskon, keuntungan, kasir_id, shift_id, nama_kasir, nama_pelanggan, satuan_digunakan, berat_kg_satuan,
                     level_pelanggan_id, nama_level_pelanggan, harga_bertingkat_id, tier_min_qty, tier_max_qty, harga_standar,
                     pajak_mode, pajak_persen, pajak_inklusif, dpp, pajak_nominal, total_incl_pajak, is_bundle)
                    VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $insTd->bind_param(
                    'iisissddidddiisssdisiiidsdidddi',
                    $tenantId, $storeId, $receipt_number, $product_id, $prodRow['nama'], $prodRow['kode'], $costPerUnitDb, $price, $quantity,
                    $dpp, $diskon_amount, $keuntungan, $kasir_id, $shift_id_val, $kasir_name, $customer_name, $satuan_digunakan, $konversi_satuan,
                    $customer_level_id, $customer_level_name, $hb_id, $tier_min, $tier_max, $harga_standar,
                    $pajakMode, $pajakPersen, $pajakInklusif, $dpp, $pajakNominal, $totalLineInclTax, $isBundleInt
                );
                if (!$insTd->execute()) {
                    throw new Exception('Gagal menyimpan detail transaksi: ' . $insTd->error);
                }
                $transaksi_detail_id = (int)$conn->insert_id;
                $insTd->close();

                // Step 7-9: Stock deduction + Stock Mutation + Bundle detail snapshot
                $receiptBundleComps = [];
                if ($isBundle) {
                    $insBsd = $conn->prepare("INSERT INTO bundle_sales_detail
                        (tenant_id, store_id, nomor_struk, transaksi_detail_id, bundle_product_id, component_product_id, bundle_qty,
                         quantity_per_bundle, satuan_digunakan, konversi, quantity_sold, harga_modal_snapshot, harga_jual_snapshot)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    foreach ($item['_bundle_components'] as $comp) {
                        $compId = (int)$comp['component_product_id'];
                        $qtyPerBnd = (float)$comp['quantity'];
                        $cKonv = max(0.001, (float)$comp['konversi']);
                        $qtySoldBase = $qtyPerBnd * $cKonv * $quantity;
                        $modalSnap = (float)$comp['component_harga_beli'];
                        $jualSnap = (float)$comp['component_harga_jual'];
                        $cSat = (string)$comp['satuan_nama'];

                        $insBsd->bind_param('iisiiiidsdddd', $tenantId, $storeId, $receipt_number, $transaksi_detail_id, $product_id, $compId, $quantity, $qtyPerBnd, $cSat, $cKonv, $qtySoldBase, $modalSnap, $jualSnap);
                        if (!$insBsd->execute()) {
                            throw new Exception('Gagal mencatat detail komponen paket: ' . $insBsd->error);
                        }

                        $newCompStock = $lockedStockMap[$compId]['stok'] - $qtySoldBase;
                        $lockedStockMap[$compId]['stok'] = $newCompStock;
                        $newStockInt = (int)round($newCompStock);
                        if ($newStockInt < 0) {
                            $needsStockOpname = 1;
                        }

                        $upStk = $conn->prepare("UPDATE produk SET stok = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                        $upStk->bind_param('iiii', $newStockInt, $compId, $tenantId, $storeId);
                        $upStk->execute();
                        $upStk->close();

                        deductProductExpiryFefo($conn, $compId, $qtySoldBase);

                        $mutOk = logStockMutation(
                            $conn,
                            $compId,
                            'bundling',
                            $receipt_number,
                            0,
                            $qtySoldBase,
                            $newStockInt,
                            $lockedStockMap[$compId]['satuan'],
                            "Penjualan Paket {$prodRow['nama']} x{$quantity} ({$receipt_number})",
                            $kasir_id,
                            $kasir_name
                        );
                        if (!$mutOk) {
                            throw new Exception("Gagal mencatat riwayat mutasi stok untuk komponen paket.");
                        }

                        $receiptBundleComps[] = [
                            'nama' => $comp['component_nama'],
                            'qty_per_bundle' => $qtyPerBnd,
                            'qty_total' => $qtyPerBnd * $quantity,
                            'satuan' => $cSat,
                        ];
                    }
                    $insBsd->close();
                } else {
                    $qty_berkurang = $quantity * $konversi_satuan;
                    $new_stock = $lockedStockMap[$product_id]['stok'] - $qty_berkurang;
                    $lockedStockMap[$product_id]['stok'] = $new_stock;
                    $newStockInt = (int)round($new_stock);
                    if ($newStockInt < 0) {
                        $needsStockOpname = 1;
                    }

                    $updStockStmt = $conn->prepare("UPDATE produk SET stok = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                    $updStockStmt->bind_param("iiii", $newStockInt, $product_id, $tenantId, $storeId);
                    $updStockStmt->execute();
                    $updStockStmt->close();

                    deductProductExpiryFefo($conn, $product_id, $qty_berkurang);

                    $mutOk = logStockMutation(
                        $conn,
                        $product_id,
                        'penjualan',
                        $receipt_number,
                        0,
                        $qty_berkurang,
                        $newStockInt,
                        $satuan_digunakan,
                        "Penjualan: {$prodRow['nama']} x {$quantity} {$satuan_digunakan} ({$receipt_number})",
                        $kasir_id,
                        $kasir_name
                    );
                    if (!$mutOk) {
                        throw new Exception("Gagal mencatat riwayat mutasi stok penjualan.");
                    }
                }

                $items[] = [
                    'id' => $product_id,
                    'quantity' => $quantity,
                    'name' => $prodRow['nama'],
                    'price' => $price,
                    'gross_total' => $gross_total,
                    'discount' => $diskon_amount,
                    'subtotal' => $item_pre_tx,
                    'dpp' => $dpp,
                    'pajak_persen' => $pajakPersen,
                    'pajak_nominal' => $pajakNominal,
                    'pajak_mode' => $pajakMode,
                    'satuan' => $satuan_digunakan,
                    'is_bundle' => $isBundleInt,
                    'bundle_components' => $receiptBundleComps,
                    'level_pelanggan_id' => $customer_level_id,
                    'nama_level_pelanggan' => $customer_level_name,
                    'harga_standar' => $harga_standar,
                    'tier_min_qty' => $tier_min,
                    'tier_max_qty' => $tier_max
                ];
            }

            // Compute final grand total including tax + shipping + rounding
            $total_raw = round($total_incl_all + $biaya_ongkir, 2);
            require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
            $storeCfgSale = getStoreSettings($conn, $tenantId, $storeId);
            $mode_pembulatan = $storeCfgSale['mode_pembulatan'] ?? 'none';
            $pembagi = is_numeric($mode_pembulatan) ? (int)$mode_pembulatan : 0;
            $total_rounded = $pembagi > 0 ? ceil($total_raw / $pembagi) * $pembagi : $total_raw;
            $rounding_amount = round($total_rounded - $total_raw, 2);
            $total_transaction = $total_rounded;

            $taxRatesUnique = array_values(array_unique($taxRatesUsed));
            $pajakSummaryStr = !empty($taxRatesUnique) ? implode(', ', $taxRatesUnique) : '';
            $taxModesUnique = array_values(array_unique($taxModesUsed));
            $pajakStatusOverall = count($taxModesUnique) === 1 ? $taxModesUnique[0] : (in_array('inclusive', $taxModesUnique, true) ? 'inclusive' : 'exclusive');

            // Update shift kasir safely via prepared statements
            if ($active_shift) {
                $act_shift_id = (int)$active_shift['id'];
                if ($payment_method === 'cash') {
                    $shSt = $conn->prepare("UPDATE shift_kasir SET total_penjualan_tunai = total_penjualan_tunai + ?, kas_seharusnya = kas_seharusnya + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                    if ($shSt) { $shSt->bind_param('ddiii', $total_transaction, $total_transaction, $act_shift_id, $tenantId, $storeId); $shSt->execute(); $shSt->close(); }
                } elseif ($payment_method === 'split') {
                    $shSt = $conn->prepare("UPDATE shift_kasir SET total_penjualan_tunai = total_penjualan_tunai + ?, total_penjualan_transfer = total_penjualan_transfer + ?, kas_seharusnya = kas_seharusnya + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                    if ($shSt) { $shSt->bind_param('dddiii', $split_cash, $split_non_tunai, $split_cash, $act_shift_id, $tenantId, $storeId); $shSt->execute(); $shSt->close(); }
                } elseif ($payment_method === 'piutang') {
                    $shSt = $conn->prepare("UPDATE shift_kasir SET total_penjualan_piutang = total_penjualan_piutang + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                    if ($shSt) { $shSt->bind_param('diii', $total_transaction, $act_shift_id, $tenantId, $storeId); $shSt->execute(); $shSt->close(); }
                } else {
                    $shSt = $conn->prepare("UPDATE shift_kasir SET total_penjualan_transfer = total_penjualan_transfer + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                    if ($shSt) { $shSt->bind_param('diii', $total_transaction, $act_shift_id, $tenantId, $storeId); $shSt->execute(); $shSt->close(); }
                }
            }

            // Piutang
            if ($payment_method === 'piutang' && $customer_name !== '') {
                $pelStmt = $conn->prepare("SELECT id FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND nama = ? LIMIT 1");
                $pelStmt->bind_param("iis", $tenantId, $storeId, $customer_name);
                $pelStmt->execute();
                $pelRes = $pelStmt->get_result();
                if ($pelRes && $pelRes->num_rows > 0) {
                    $pelanggan_id = (int)$pelRes->fetch_assoc()['id'];
                } else {
                    $newCust = $conn->prepare("INSERT INTO pelanggan (tenant_id, store_id, nama) VALUES (?, ?, ?)");
                    $newCust->bind_param("iis", $tenantId, $storeId, $customer_name);
                    $newCust->execute();
                    $pelanggan_id = (int)$conn->insert_id;
                    $newCust->close();
                }
                $pelStmt->close();

                $cntPiutangStmt = $conn->prepare("SELECT COUNT(*) as count FROM piutang WHERE tenant_id = ? AND store_id = ? AND DATE(dibuat_pada) = CURDATE()");
                $cntPiutang = 0;
                if ($cntPiutangStmt) {
                    $cntPiutangStmt->bind_param("ii", $tenantId, $storeId);
                    $cntPiutangStmt->execute();
                    $cntPiutang = (int)($cntPiutangStmt->get_result()->fetch_assoc()['count'] ?? 0);
                    $cntPiutangStmt->close();
                }
                $nomor_faktur = 'INV' . date('Ymd') . str_pad($cntPiutang + 1, 4, '0', STR_PAD_LEFT);
                $term_of_payment = intval($_POST['term_of_payment'] ?? 7);
                $jatuh_tempo = date('Y-m-d', strtotime("+" . $term_of_payment . " days"));
                $piutang_notes = trim((string)($_POST['piutang_notes'] ?? ''));

                $piutang_stmt = $conn->prepare("INSERT INTO piutang (tenant_id, store_id, nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', ?, ?)");
                if ($piutang_stmt) {
                    $piutang_stmt->bind_param('iisisddssi', $tenantId, $storeId, $nomor_faktur, $pelanggan_id, $receipt_number, $total_transaction, $total_transaction, $jatuh_tempo, $piutang_notes, $kasir_id);
                    $piutang_stmt->execute();
                    $piutang_stmt->close();
                }
            }

            // Record atomic idempotency row for offline sync inside the SAME transaction
            $negNoteStr = !empty($negativeStockItems) ? implode('; ', $negativeStockItems) : '';
            if ($client_tx_id !== '') {
                if ($needsStockOpname === 1) {
                    $offlineSyncStatus = 'synced_stock_conflict';
                }
                $hasExtSyncCols = false;
                $chkExt = @$conn->query("SHOW COLUMNS FROM penjualan_offline_sync LIKE 'device_id'");
                if ($chkExt && $chkExt->num_rows > 0) $hasExtSyncCols = true;

                if ($hasExtSyncCols) {
                    $itemsSnapJson = json_encode($parsed_cart, JSON_UNESCAPED_UNICODE);
                    $idemStmt = $conn->prepare("INSERT INTO penjualan_offline_sync (tenant_id, store_id, client_tx_id, nomor_struk, total, needs_stock_opname, negative_stock_note, items_json, kasir_id, kasir_username, device_id, device_name, snapshot_version, app_version, sync_status, offline_created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($idemStmt) {
                        $idemStmt->bind_param('iissdississsssss', $tenantId, $storeId, $client_tx_id, $receipt_number, $total_rounded, $needsStockOpname, $negNoteStr, $itemsSnapJson, $kasir_id, $offlineKasirUsername, $offlineDeviceId, $offlineDeviceName, $offlineSnapVer, $offlineAppVer, $offlineSyncStatus, $offlineCreatedAt);
                    }
                } else {
                    $idemStmt = $conn->prepare("INSERT INTO penjualan_offline_sync (tenant_id, store_id, client_tx_id, nomor_struk, total, needs_stock_opname, negative_stock_note, kasir_id, offline_created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($idemStmt) {
                        $idemStmt->bind_param('iissdisis', $tenantId, $storeId, $client_tx_id, $receipt_number, $total_rounded, $needsStockOpname, $negNoteStr, $kasir_id, $offlineCreatedAt);
                    }
                }
                if ($idemStmt) {
                    if (!$idemStmt->execute()) {
                        $errNo = $idemStmt->errno ?: $conn->errno;
                        $errMsg = $idemStmt->error ?: $conn->error;
                        $idemStmt->close();
                        throw new Exception($errMsg, (int)$errNo);
                    }
                    $idemStmt->close();
                }
            }

            // Step 10: COMMIT ACID Transaction before loyalty points/logs/response
            $conn->commit();
            $inTransaction = false;
            if ($receiptLockAcquired) {
                @$conn->query("SELECT RELEASE_LOCK('" . $conn->real_escape_string($lockName) . "')");
                $receiptLockAcquired = false;
            }

            if ($kasir_id) {
                logSale($conn, $kasir_id, $receipt_number, $total_rounded);
                if ($needsStockOpname === 1 && !empty($negativeStockItems) && function_exists('logActivity')) {
                    logActivity(
                        $conn,
                        $kasir_id,
                        "PERINGATAN OPNAME (Sync Offline): Struk {$receipt_number} masuk dengan stok minus pada: " . $negNoteStr,
                        'penjualan',
                        $sale_ids[0] ?? null
                    );
                }
            }

            // Loyalty points
            $points_awarded = 0;
            $total_customer_points = 0;
            if ($customer_name !== '' && strcasecmp($customer_name, 'umum') !== 0 && strcasecmp($customer_name, 'pelanggan umum') !== 0) {
                $pointResult = awardCustomerPoints($conn, $customer_name, $total_rounded, $customer_phone, $customer_id);
                $points_awarded = $pointResult['points_earned'];
                $total_customer_points = $pointResult['total_points'];
                if ($points_awarded > 0) {
                    $updPoinStmt = $conn->prepare("UPDATE penjualan SET poin_didapat = ? WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ?");
                    if ($updPoinStmt) {
                        $updPoinStmt->bind_param("isii", $points_awarded, $receipt_number, $tenantId, $storeId);
                        $updPoinStmt->execute();
                        $updPoinStmt->close();
                    }
                }
            }

            $paymentPaid = ($payment_method === 'cash') ? floatval($_POST['payment'] ?? 0) : 0;
            $paymentChange = ($payment_method === 'cash') ? floatval($_POST['change'] ?? 0) : 0;

            if ($action == 'save_print') {
                $_SESSION['last_sale'] = [
                    'ids' => $sale_ids,
                    'items' => $items,
                    'gross_subtotal' => $total_gross_cart,
                    'diskon_transaksi' => $diskon_transaksi,
                    'diskon_transaksi_type' => $diskon_transaksi_type,
                    'diskon_transaksi_value' => $diskon_transaksi_value,
                    'dpp_total' => round($total_dpp_all, 2),
                    'pajak_total' => round($total_tax_all, 2),
                    'pajak_summary' => $pajakSummaryStr,
                    'pajak_status' => $pajakStatusOverall,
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
                    'payment' => $paymentPaid,
                    'change' => $paymentChange,
                    'biaya_ongkir' => $biaya_ongkir,
                    'date' => date('Y-m-d H:i:s'),
                    'poin_didapat' => $points_awarded,
                    'customer_total_poin' => $total_customer_points,
                    'split_cash' => ($payment_method === 'split') ? $split_cash : 0,
                    'split_non_tunai' => ($payment_method === 'split') ? $split_non_tunai : 0,
                    'split_method' => ($payment_method === 'split') ? $split_method : ''
                ];
            }

            $response_data = [
                'receipt_number' => $receipt_number,
                'customer_name' => $customer_name,
                'customer_level_id' => $customer_level_id,
                'customer_level_name' => $customer_level_name,
                'gross_subtotal' => $total_gross_cart,
                'diskon_transaksi' => $diskon_transaksi,
                'dpp_total' => round($total_dpp_all, 2),
                'pajak_total' => round($total_tax_all, 2),
                'pajak_summary' => $pajakSummaryStr,
                'pajak_status' => $pajakStatusOverall,
                'total' => $total_rounded,
                'payment' => $paymentPaid,
                'change' => $paymentChange,
                'payment_method' => $payment_method,
                'customer_phone' => $customer_phone,
                'poin_didapat' => $points_awarded,
                'customer_total_poin' => $total_customer_points,
                'deduplicated' => false,
                'is_offline_sync' => ($isOfflineSync === 1),
                'needs_stock_opname' => ($needsStockOpname === 1),
                'negative_stock_items' => $negativeStockItems
            ];
            if ($payment_method === 'split') {
                $response_data['split_cash'] = $split_cash;
                $response_data['split_non_tunai'] = $split_non_tunai;
                $response_data['split_method'] = $split_method;
            }

            if (!empty($idempotency_file)) {
                @file_put_contents($idempotency_file, json_encode($response_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
            }

            respond_json(true, ($action == 'save_print') ? 'Penjualan berhasil! Struk siap dicetak.' : 'Penjualan berhasil disimpan.', $response_data);
        } catch (Throwable $e) {
            if ($inTransaction) {
                @$conn->rollback();
            }
            if (!empty($receiptLockAcquired)) {
                @$conn->query("SELECT RELEASE_LOCK('" . $conn->real_escape_string($lockName ?? 'pos_receipt_seq_lock') . "')");
            }
            if ($client_tx_id !== '' && ((int)$e->getCode() === 1062 || stripos($e->getMessage(), 'uniq_client_tx_id') !== false || stripos($e->getMessage(), 'Duplicate entry') !== false)) {
                $dupStmt = $conn->prepare("SELECT nomor_struk, total, needs_stock_opname, negative_stock_note FROM penjualan_offline_sync WHERE client_tx_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                if ($dupStmt) {
                    $dupStmt->bind_param('sii', $client_tx_id, $tenantId, $storeId);
                    $dupStmt->execute();
                    $dupRow = $dupStmt->get_result()->fetch_assoc();
                    $dupStmt->close();
                    if ($dupRow && !empty($dupRow['nomor_struk'])) {
                        respond_json(true, 'Transaksi offline sudah tersinkronisasi sebelumnya (duplikat dicegah).', [
                            'receipt_number' => $dupRow['nomor_struk'],
                            'total' => (float)$dupRow['total'],
                            'deduplicated' => true,
                            'needs_stock_opname' => ((int)($dupRow['needs_stock_opname'] ?? 0) === 1),
                            'negative_stock_note' => $dupRow['negative_stock_note'] ?? ''
                        ]);
                    }
                }
            }
            respond_json(false, $e->getMessage(), [
                'error' => (strpos(strtolower($e->getMessage()), 'stok') !== false) ? 'stock_not_enough' : 'transaction_failed'
            ]);
        }
    }

    if ($expects_json) {
        respond_json(false, 'Keranjang kosong atau data tidak dikirim.');
    }
}

header("Location: ../sales/sales.php");
?>
