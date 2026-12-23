<?php
/**
 * Smart Pricing Engine
 * Layanan penentuan harga otomatis terpusat untuk POS
 * Berdasarkan level pelanggan dan jumlah pembelian bertingkat
 */

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/app/root-php/migrate_smart_pricing.php';

if (!function_exists('getDefaultCustomerLevel')) {
    /**
     * Mengambil level pelanggan default
     * @param mysqli $conn
     * @param string $type 'umum' atau 'baru'
     * @return array|null
     */
    function getDefaultCustomerLevel($conn, $type = 'umum', $tenantId = null, $storeId = null) {
        $tid = $tenantId !== null ? (int)$tenantId : (function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1);
        $sid = $storeId !== null ? (int)$storeId : (function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1);
        $col = ($type === 'baru') ? 'is_default_baru' : 'is_default_umum';
        $stmt = $conn->prepare("SELECT * FROM level_pelanggan WHERE tenant_id = ? AND store_id = ? AND $col = 1 AND is_active = 1 LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ii", $tid, $sid);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $stmt->close();
                $row['nama_level'] = $row['nama'] ?? 'Eceran';
                $row['kode_level'] = $row['kode'] ?? 'ECERAN';
                return $row;
            }
            $stmt->close();
        }

        // Fallback: ambil level aktif pertama di toko aktif berdasarkan urutan
        $fbStmt = $conn->prepare("SELECT * FROM level_pelanggan WHERE tenant_id = ? AND store_id = ? AND is_active = 1 ORDER BY urutan ASC, id ASC LIMIT 1");
        if ($fbStmt) {
            $fbStmt->bind_param("ii", $tid, $sid);
            $fbStmt->execute();
            $fallback = $fbStmt->get_result();
            if ($fallback && $fallback->num_rows > 0) {
                $row = $fallback->fetch_assoc();
                $fbStmt->close();
                $row['nama_level'] = $row['nama'] ?? 'Eceran';
                $row['kode_level'] = $row['kode'] ?? 'ECERAN';
                return $row;
            }
            $fbStmt->close();
        }

        // Fallback darurat jika toko belum punya level (id=0 agar tidak mencocokkan level toko lain)
        return [
            'id' => 0,
            'tenant_id' => $tid,
            'store_id' => $sid,
            'kode' => 'ECERAN',
            'kode_level' => 'ECERAN',
            'nama' => 'Eceran',
            'nama_level' => 'Eceran',
            'deskripsi' => 'Default',
            'urutan' => 1,
            'is_default_umum' => 1,
            'is_default_baru' => 1,
            'is_active' => 1
        ];
    }
}

if (!function_exists('resolveCustomerLevel')) {
    /**
     * Menentukan level pelanggan yang berlaku dari ID atau nama pelanggan
     * @param mysqli $conn
     * @param int|null $customerId
     * @param string|null $customerName
     * @return array
     */
    function resolveCustomerLevel($conn, $customerId = null, $customerName = null) {
        $customerId = (int)$customerId;
        $customerName = trim((string)$customerName);
        $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1;

        // Jika customer ID valid
        if ($customerId > 0) {
            $stmt = $conn->prepare("
                SELECT lp.* 
                FROM pelanggan p
                LEFT JOIN level_pelanggan lp ON p.level_id = lp.id AND lp.tenant_id = p.tenant_id AND lp.store_id = p.store_id
                WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? AND (p.aktif = 1 OR p.aktif IS NULL)
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("iii", $customerId, $tid, $sid);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $row = $res->fetch_assoc();
                    $stmt->close();
                    if (!empty($row['id']) && (int)($row['is_active'] ?? 1) === 1) {
                        $row['nama_level'] = $row['nama'] ?? 'Eceran';
                        $row['kode_level'] = $row['kode'] ?? 'ECERAN';
                        return $row;
                    }
                } else {
                    $stmt->close();
                }
            }
        }

        // Jika nama pelanggan diberikan dan bukan 'Umum'
        if ($customerName !== '' && strcasecmp($customerName, 'Umum') !== 0) {
            $stmt = $conn->prepare("
                SELECT lp.* 
                FROM pelanggan p
                LEFT JOIN level_pelanggan lp ON p.level_id = lp.id AND lp.tenant_id = p.tenant_id AND lp.store_id = p.store_id
                WHERE LOWER(TRIM(p.nama)) = LOWER(TRIM(?)) AND p.tenant_id = ? AND p.store_id = ? AND (p.aktif = 1 OR p.aktif IS NULL)
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("sii", $customerName, $tid, $sid);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $row = $res->fetch_assoc();
                    $stmt->close();
                    if (!empty($row['id']) && (int)($row['is_active'] ?? 1) === 1) {
                        $row['nama_level'] = $row['nama'] ?? 'Eceran';
                        $row['kode_level'] = $row['kode'] ?? 'ECERAN';
                        return $row;
                    }
                } else {
                    $stmt->close();
                }
            }
        }

        // Default pelanggan umum
        return getDefaultCustomerLevel($conn, 'umum', $tid, $sid);
    }
}

if (!function_exists('getProductBasePrice')) {
    /**
     * Mengambil harga standar & modal produk
     * @param mysqli $conn
     * @param int $productId
     * @param int|null $satuanId
     * @param string|null $satuanName
     * @return array|null
     */
    function getProductBasePrice($conn, $productId, $satuanId = null, $satuanName = null) {
        $productId = (int)$productId;
        $satuanId = $satuanId !== null ? (int)$satuanId : null;
        $satuanName = trim((string)$satuanName);
        $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1;

        $prodStmt = $conn->prepare("SELECT id, kode, kode_bar, nama, harga_jual, harga_beli, stok, satuan_default, is_active FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        if (!$prodStmt) return null;
        $prodStmt->bind_param("iii", $productId, $tid, $sid);
        $prodStmt->execute();
        $prodRes = $prodStmt->get_result();
        $product = $prodRes ? $prodRes->fetch_assoc() : null;
        $prodStmt->close();

        if (!$product) return null;

        $hargaJual = (float)$product['harga_jual'];
        $hargaBeli = (float)$product['harga_beli'];
        $konversi = 1.0;
        $namaSatuan = $product['satuan_default'] ?? 'pcs';
        $psId = null;
        $matchedSatuanId = null;

        // Cek apakah ada informasi multi-satuan
        if ($satuanId > 0 || $satuanName !== '') {
            $satQuery = "
                SELECT ps.id as ps_id, s.id as satuan_id, s.nama_satuan, 
                       COALESCE(ps.konversi_override, s.konversi) as konversi, 
                       ps.harga_jual as satuan_harga
                FROM produk_satuan ps
                JOIN satuan s ON ps.satuan_id = s.id
                WHERE ps.produk_id = " . (int)$productId . "
                  AND ps.tenant_id = " . (int)$tid . "
                  AND ps.store_id = " . (int)$sid . "
            ";
            if ($satuanId > 0) {
                $satQuery .= " AND (ps.id = " . (int)$satuanId . " OR ps.satuan_id = " . (int)$satuanId . ")";
            } elseif ($satuanName !== '') {
                $satNameEsc = $conn->real_escape_string($satuanName);
                $satQuery .= " AND LOWER(s.nama_satuan) = LOWER('$satNameEsc')";
            }
            $satQuery .= " LIMIT 1";

            $satRes = $conn->query($satQuery);
            if ($satRes && $satRes->num_rows > 0) {
                $sRow = $satRes->fetch_assoc();
                $hargaJual = (float)$sRow['satuan_harga'];
                $konversi = (float)$sRow['konversi'];
                $namaSatuan = $sRow['nama_satuan'];
                $psId = (int)$sRow['ps_id'];
                $matchedSatuanId = (int)$sRow['satuan_id'];
            }
        }

        $modalPerSatuan = $hargaBeli * $konversi;

        return [
            'product_id' => $productId,
            'kode' => $product['kode'],
            'kode_bar' => $product['kode_bar'],
            'nama' => $product['nama'],
            'harga_jual_standar' => $hargaJual,
            'harga_beli_dasar' => $hargaBeli,
            'konversi' => $konversi,
            'modal_per_satuan' => $modalPerSatuan,
            'nama_satuan' => $namaSatuan,
            'satuan_id' => $matchedSatuanId,
            'ps_id' => $psId,
            'stok' => (int)$product['stok'],
            'is_active' => (int)$product['is_active']
        ];
    }
}

if (!function_exists('getMatchingTierRule')) {
    /**
     * Mencari aturan harga bertingkat yang cocok berdasarkan produk, level, dan kuantitas
     * @param mysqli $conn
     * @param int $productId
     * @param int $levelId
     * @param float|int $quantity
     * @param int|null $satuanId
     * @return array|null
     */
    function getMatchingTierRule($conn, $productId, $levelId, $quantity, $satuanId = null, $konversi = 1.0) {
        $productId = (int)$productId;
        $levelId = (int)$levelId;
        $quantity = (float)$quantity;
        $satuanId = $satuanId !== null && (int)$satuanId > 0 ? (int)$satuanId : null;
        $konversi = (float)$konversi;
        $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1;

        // Jika satuanId ada tapi konversi masih default 1.0, cek apakah ini satuan turunan di produk_satuan
        if ($satuanId !== null && $konversi <= 1.0) {
            $chk = $conn->query("SELECT COALESCE(ps.konversi_override, s.konversi) as konversi 
                                 FROM produk_satuan ps 
                                 JOIN satuan s ON ps.satuan_id = s.id 
                                 WHERE ps.produk_id = $productId AND ps.tenant_id = $tid AND ps.store_id = $sid AND (ps.id = $satuanId OR ps.satuan_id = $satuanId) LIMIT 1");
            if ($chk && $chk->num_rows > 0) {
                $cRow = $chk->fetch_assoc();
                $konversi = (float)$cRow['konversi'];
            }
        }

        // Query aturan yang mencakup kuantitas: min_qty <= quantity AND (max_qty IS NULL OR max_qty >= quantity)
        $baseSql = "
            SELECT hb.*, lp.nama as nama_level, lp.kode as kode_level
            FROM harga_bertingkat hb
            JOIN level_pelanggan lp ON hb.level_id = lp.id AND lp.tenant_id = hb.tenant_id AND lp.store_id = hb.store_id
            WHERE hb.produk_id = ?
              AND hb.level_id = ?
              AND hb.tenant_id = ?
              AND hb.store_id = ?
              AND hb.is_active = 1
              AND lp.is_active = 1
              AND hb.min_qty <= ?
              AND (hb.max_qty IS NULL OR hb.max_qty >= ?)
        ";

        if ($satuanId !== null && $konversi > 1.0) {
            // Untuk satuan turunan (kg, dus, pack dengan konversi > 1):
            // HANYA cocokkan aturan yang secara eksplisit mencantumkan satuan_id tersebut!
            // Jangan fallback ke aturan satuan_id IS NULL karena itu adalah aturan satuan dasar (misal gram/pcs).
            $sql = $baseSql . " AND hb.satuan_id = ? ORDER BY hb.min_qty DESC LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("iiiiddi", $productId, $levelId, $tid, $sid, $quantity, $quantity, $satuanId);
                $stmt->execute();
                $res = $stmt->get_result();
                $rule = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
                $stmt->close();
                return $rule;
            }
        } else if ($satuanId !== null) {
            // Satuan dasar dengan satuanId tertentu (konversi <= 1.0):
            // Prioritaskan aturan spesifik satuan_id jika ada, fallback ke satuan_id IS NULL
            $sql = $baseSql . " AND (hb.satuan_id = ? OR hb.satuan_id IS NULL) ORDER BY (hb.satuan_id = ?) DESC, hb.min_qty DESC LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("iiiiddii", $productId, $levelId, $tid, $sid, $quantity, $quantity, $satuanId, $satuanId);
                $stmt->execute();
                $res = $stmt->get_result();
                $rule = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
                $stmt->close();
                return $rule;
            }
        } else {
            // Tanpa satuan khusus (satuan dasar bawaan produk)
            $sql = $baseSql . " AND hb.satuan_id IS NULL ORDER BY hb.min_qty DESC LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("iiiidd", $productId, $levelId, $tid, $sid, $quantity, $quantity);
                $stmt->execute();
                $res = $stmt->get_result();
                $rule = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
                $stmt->close();
                return $rule;
            }
        }

        return null;
    }
}

if (!function_exists('calculateSmartPrice')) {
    /**
     * Mesin penentuan harga pintar terpusat
     * Mendukung pemanggilan:
     * - calculateSmartPrice($conn, $productId, $customerId, $quantity, $levelId = null, $satuanId = null)
     * - calculateSmartPrice($conn, $productId, $quantity, $options = [])
     * @param mysqli $conn
     * @param int $productId
     * @param mixed $arg3
     * @param mixed $arg4
     * @param mixed $arg5
     * @param mixed $arg6
     * @return array
     */
    function calculateSmartPrice($conn, $productId, $arg3 = null, $arg4 = null, $arg5 = null, $arg6 = null) {
        $productId = (int)$productId;
        $customerId = null;
        $customerName = null;
        $explicitLevelId = null;
        $satuanId = null;
        $satuanName = null;
        $quantity = 1;

        if (is_array($arg4)) {
            // Pemanggilan: calculateSmartPrice($conn, $productId, $quantity, $optionsArray)
            $quantity = max(1, (float)$arg3);
            $options = $arg4;
            $customerId = isset($options['customer_id']) ? (int)$options['customer_id'] : null;
            $customerName = isset($options['customer_name']) ? trim($options['customer_name']) : null;
            $explicitLevelId = isset($options['level_id']) ? (int)$options['level_id'] : (isset($options['customer_level_id']) ? (int)$options['customer_level_id'] : null);
            $satuanId = isset($options['satuan_id']) ? (int)$options['satuan_id'] : null;
            $satuanName = isset($options['satuan_name']) ? trim($options['satuan_name']) : null;
        } else {
            // Pemanggilan: calculateSmartPrice($conn, $productId, $customerId, $quantity, $explicitLevelId, $satuanId)
            $customerId = ($arg3 !== null && (int)$arg3 > 0) ? (int)$arg3 : null;
            $quantity = ($arg4 !== null && (float)$arg4 > 0) ? (float)$arg4 : 1;
            $explicitLevelId = ($arg5 !== null && (int)$arg5 > 0) ? (int)$arg5 : null;
            $satuanId = ($arg6 !== null && (int)$arg6 > 0) ? (int)$arg6 : null;
        }

        // 1. Tentukan level pelanggan yang berlaku
        $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1;
        if ($explicitLevelId) {
            $lvlStmt = $conn->prepare("SELECT * FROM level_pelanggan WHERE id = ? AND tenant_id = ? AND store_id = ? AND is_active = 1 LIMIT 1");
            $lvlStmt->bind_param("iii", $explicitLevelId, $tid, $sid);
            $lvlStmt->execute();
            $lvlRes = $lvlStmt->get_result();
            $level = ($lvlRes && $lvlRes->num_rows > 0) ? $lvlRes->fetch_assoc() : getDefaultCustomerLevel($conn, 'umum', $tid, $sid);
            $lvlStmt->close();
        } else {
            $level = resolveCustomerLevel($conn, $customerId, $customerName);
        }

        // 2. Ambil informasi harga standar & modal produk
        $product = getProductBasePrice($conn, $productId, $satuanId, $satuanName);
        if (!$product) {
            return [
                'success' => false,
                'message' => 'Produk tidak ditemukan',
                'harga_satuan' => 0,
                'final_price' => 0,
                'subtotal' => 0
            ];
        }

        $basePrice = $product['harga_jual_standar'];
        $modalPerSatuan = $product['modal_per_satuan'];
        $effectiveSatuanId = $product['satuan_id'] ?? $satuanId;
        $effectiveKonversi = (float)($product['konversi'] ?? 1.0);

        // 3. Ambil aturan harga bertingkat yang cocok untuk level dan kuantitas
        $rule = getMatchingTierRule($conn, $productId, (int)$level['id'], $quantity, $effectiveSatuanId, $effectiveKonversi);

        $isTiered = false;
        $ruleId = null;
        $tierMin = null;
        $tierMax = null;
        $unitPrice = $basePrice;
        $fallbackReason = null;
        $explanation = '';

        if ($rule) {
            $unitPrice = (float)$rule['harga_satuan'];
            $isTiered = true;
            $ruleId = (int)$rule['id'];
            $tierMin = (int)$rule['min_qty'];
            $tierMax = $rule['max_qty'] !== null ? (int)$rule['max_qty'] : null;

            $rangeStr = $tierMax !== null ? "{$tierMin}–{$tierMax}" : "≥ {$tierMin}";
            $explanation = "Level {$level['nama']} (Rentang {$rangeStr} " . ($product['nama_satuan'] ?? 'unit') . " @ Rp " . number_format($unitPrice, 0, ',', '.') . ")";
        } else {
            $unitPrice = $basePrice;
            $isTiered = false;
            $fallbackReason = "Tidak ada aturan harga bertingkat khusus level {$level['nama']} untuk kuantitas {$quantity}; menggunakan harga standar.";
            $explanation = "Harga Standar @ Rp " . number_format($unitPrice, 0, ',', '.');
        }

        // Proteksi modal: Jika aturan tier menyebabkan harga di bawah modal tetapi harga standar aman, gunakan harga standar
        if ($unitPrice < $modalPerSatuan && $basePrice >= $modalPerSatuan) {
            $unitPrice = $basePrice;
            $isTiered = false;
            $fallbackReason = "Aturan harga bertingkat dilewati karena lebih rendah dari harga modal (Rp " . number_format($modalPerSatuan, 0, ',', '.') . "). Menggunakan harga standar.";
            $explanation = "Harga Standar (Proteksi Modal) @ Rp " . number_format($unitPrice, 0, ',', '.');
        }

        $subtotal = round($unitPrice * $quantity, 2);
        $standardSubtotal = round($basePrice * $quantity, 2);
        $savings = max(0, $standardSubtotal - $subtotal);
        $isBelowCost = $unitPrice < $modalPerSatuan;

        return [
            'success' => true,
            'product_id' => $productId,
            'kode' => $product['kode'],
            'nama' => $product['nama'],
            'quantity' => $quantity,
            'satuan_id' => $effectiveSatuanId,
            'satuan_nama' => $product['nama_satuan'],
            'konversi' => $product['konversi'],
            'modal_per_satuan' => $modalPerSatuan,
            'harga_standar' => $basePrice,
            'harga_satuan' => $unitPrice,
            'final_price' => $unitPrice,
            'subtotal' => $subtotal,
            'savings' => $savings,
            'is_tiered' => $isTiered,
            'is_below_cost' => $isBelowCost,
            'applied_rule' => $isTiered ? 'smart_tier_price' : 'standard_base_price',
            'rule_id' => $ruleId,
            'tier_min_qty' => $tierMin,
            'tier_max_qty' => $tierMax,
            'customer_level_id' => (int)$level['id'],
            'customer_level_code' => $level['kode'],
            'customer_level_name' => $level['nama'],
            'level' => [
                'id' => (int)$level['id'],
                'kode' => $level['kode'],
                'nama' => $level['nama'],
                'is_default_umum' => (bool)$level['is_default_umum']
            ],
            'explanation' => $explanation,
            'fallback_reason' => $fallbackReason
        ];
    }
}

if (!function_exists('calculateCartSmartPrices')) {
    /**
     * Menghitung ulang harga seluruh keranjang dengan aturan kumulatif produk
     * @param mysqli $conn
     * @param array $cartItems Array of items from cart
     * @param int|null $customerId
     * @param string|null $customerName
     * @param bool $cumulativeByProduct Jika true, kuantitas produk yang sama diakumulasikan
     * @return array
     */
    function calculateCartSmartPrices($conn, $cartItems, $customerId = null, $customerName = null, $cumulativeByProduct = true) {
        $level = resolveCustomerLevel($conn, $customerId, $customerName);

        // Hitung total kuantitas kumulatif per produk jika cumulativeByProduct = true
        $productTotals = [];
        if ($cumulativeByProduct) {
            foreach ($cartItems as $item) {
                $pid = (int)($item['id'] ?? $item['product_id'] ?? 0);
                $qty = (float)($item['quantity'] ?? $item['qty'] ?? 1);
                $productTotals[$pid] = ($productTotals[$pid] ?? 0) + $qty;
            }
        }

        $calculatedItems = [];
        $grossSubtotal = 0;
        $totalSavings = 0;

        foreach ($cartItems as $idx => $item) {
            $pid = (int)($item['id'] ?? $item['product_id'] ?? 0);
            $qty = (float)($item['quantity'] ?? $item['qty'] ?? 1);
            $evalQty = $cumulativeByProduct ? ($productTotals[$pid] ?? $qty) : $qty;

            $satuanId = isset($item['satuan_id']) && (int)$item['satuan_id'] > 0 ? (int)$item['satuan_id'] : (isset($item['ps_id']) && (int)$item['ps_id'] > 0 ? (int)$item['ps_id'] : null);
            $satuanName = isset($item['satuan']) ? trim($item['satuan']) : null;

            $priceResult = calculateSmartPrice($conn, $pid, $evalQty, [
                'level_id' => (int)$level['id'],
                'satuan_id' => $satuanId,
                'satuan_name' => $satuanName
            ]);

            // Harga satuan hasil evaluasi tier
            $unitPrice = $priceResult['harga_satuan'];
            $itemSubtotal = round($unitPrice * $qty, 2);
            $grossSubtotal += $itemSubtotal;
            $totalSavings += ($priceResult['harga_standar'] - $unitPrice) * $qty;

            $itemCopy = $item;
            $itemCopy['smart_price'] = $priceResult;
            $itemCopy['pricing'] = $priceResult;
            $itemCopy['cumulative_qty'] = $evalQty;
            $itemCopy['price'] = $unitPrice;
            $itemCopy['harga'] = $unitPrice;
            $itemCopy['subtotal'] = $itemSubtotal;
            $itemCopy['is_tiered'] = $priceResult['is_tiered'];
            $itemCopy['tier_explanation'] = $priceResult['explanation'];
            $calculatedItems[] = $itemCopy;
        }

        $response = [
            'level' => $level,
            'items' => $calculatedItems,
            'gross_subtotal' => $grossSubtotal,
            'total_savings' => max(0, $totalSavings)
        ];

        // Petakan juga ke indeks numerik 0, 1, 2... untuk kemudahan akses langsung array
        foreach ($calculatedItems as $k => $cItem) {
            $response[$k] = $cItem;
        }

        return $response;
    }
}

if (!function_exists('validatePriceTiers')) {
    /**
     * Memvalidasi sekumpulan rentang harga bertingkat untuk satu kombinasi produk & level
     * Mendukung fleksibilitas urutan parameter: validatePriceTiers($cost, $tiers) atau validatePriceTiers($tiers, $cost)
     * @param mixed $arg1 Modal produk per unit ATAU Array tiers
     * @param mixed $arg2 Array tiers ATAU Modal produk per unit
     * @return array ['valid' => bool, 'errors' => array, 'warnings' => array]
     */
    function validatePriceTiers($arg1, $arg2 = []) {
        $costPerUnit = 0;
        $tiers = [];

        if (is_array($arg1)) {
            $tiers = $arg1;
            $costPerUnit = (float)$arg2;
        } else {
            $costPerUnit = (float)$arg1;
            $tiers = is_array($arg2) ? $arg2 : [];
        }

        $errors = [];
        $warnings = [];

        if (empty($tiers)) {
            return ['valid' => true, 'errors' => [], 'warnings' => []];
        }

        // Urutkan berdasarkan min_qty ASC
        usort($tiers, function($a, $b) {
            return (int)$a['min_qty'] <=> (int)$b['min_qty'];
        });

        $count = count($tiers);

        for ($i = 0; $i < $count; $i++) {
            $t = $tiers[$i];
            $min = (int)($t['min_qty'] ?? 0);
            $max = isset($t['max_qty']) && $t['max_qty'] !== '' && $t['max_qty'] !== null ? (int)$t['max_qty'] : null;
            $price = (float)($t['harga_satuan'] ?? $t['harga'] ?? 0);

            // 1. Min qty harus bilangan bulat positif
            if ($min <= 0) {
                $errors[] = "Baris " . ($i + 1) . ": Batas minimum kuantitas harus berupa bilangan bulat positif (>= 1). Ditemukan: $min.";
            }

            // 2. Max qty jika ada harus >= min qty
            if ($max !== null && $max < $min) {
                $errors[] = "Baris " . ($i + 1) . ": Batas maksimum ($max) tidak boleh lebih kecil dari batas minimum ($min).";
            }

            // 3. Harga tidak boleh negatif
            if ($price < 0) {
                $errors[] = "Baris " . ($i + 1) . ": Harga per unit tidak boleh bernilai negatif.";
            }

            // 4. Peringatan jika harga di bawah modal
            if ($costPerUnit > 0 && $price < $costPerUnit) {
                $warnings[] = "Baris " . ($i + 1) . ": Harga jual (Rp " . number_format($price, 0, ',', '.') . ") lebih rendah dari harga modal (Rp " . number_format($costPerUnit, 0, ',', '.') . ").";
            }

            // 5. Cek tumpang tindih (overlap)
            if ($i > 0) {
                $prevTier = $tiers[$i - 1];
                $prevMin = (int)$prevTier['min_qty'];
                $prevTierMax = isset($prevTier['max_qty']) && $prevTier['max_qty'] !== '' && $prevTier['max_qty'] !== null ? (int)$prevTier['max_qty'] : null;

                if ($prevTierMax === null) {
                    $errors[] = "Baris " . ($i + 1) . ": Rentang kuantitas tumpang tindih. Baris sebelumnya tanpa batas atas (>= $prevMin), sehingga tidak boleh ada rentang di atasnya.";
                } elseif ($min <= $prevTierMax) {
                    $errors[] = "Baris " . ($i + 1) . ": Rentang kuantitas tumpang tindih. Min qty ($min) bertabrakan dengan rentang baris sebelumnya ({$prevMin} - {$prevTierMax}).";
                } elseif ($min > $prevTierMax + 1) {
                    $warnings[] = "Terdapat celah rentang kuantitas antara " . ($prevTierMax + 1) . " sampai " . ($min - 1) . ". Pada kuantitas celah tersebut akan berlaku harga fallback.";
                }
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings
        ];
    }
}

if (!function_exists('isAuthorizedForPricing')) {
    /**
     * Memeriksa apakah user memiliki wewenang untuk mengelola atau mengubah aturan harga bertingkat
     * @param array|null $user Array user atau session user
     * @return bool
     */
    function isAuthorizedForPricing($user = null) {
        if ($user === null && isset($_SESSION)) {
            $user = [
                'id' => $_SESSION['user_id'] ?? null,
                'peran' => $_SESSION['peran'] ?? ($_SESSION['role'] ?? '')
            ];
        }
        if (!$user) return false;
        $role = strtolower(trim((string)($user['peran'] ?? ($user['role'] ?? ''))));
        return in_array($role, ['admin', 'administrator', 'owner', 'manager']);
    }
}

if (!function_exists('logPriceTierChange')) {
    /**
     * Mencatat audit log perubahan aturan harga bertingkat
     * @param mysqli $conn
     * @param array $data
     */
    function logPriceTierChange($conn, $data) {
        $tid = isset($data['tenant_id']) ? (int)$data['tenant_id'] : (function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 1);
        $sid = isset($data['store_id']) ? (int)$data['store_id'] : (function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 1);
        $stmt = $conn->prepare("
            INSERT INTO log_harga_bertingkat (
                tenant_id, store_id, harga_bertingkat_id, produk_id, level_id, satuan_id, aksi,
                harga_lama, harga_baru, min_qty_lama, max_qty_lama, min_qty_baru, max_qty_baru,
                alasan, user_id, username
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            $hbId = $data['harga_bertingkat_id'] ?? null;
            $pid = (int)$data['produk_id'];
            $lid = (int)$data['level_id'];
            $sidSatuan = $data['satuan_id'] ?? null;
            $aksi = $data['aksi'];
            $hLama = $data['harga_lama'] ?? null;
            $hBaru = $data['harga_baru'] ?? null;
            $minLama = $data['min_qty_lama'] ?? null;
            $maxLama = $data['max_qty_lama'] ?? null;
            $minBaru = $data['min_qty_baru'] ?? null;
            $maxBaru = $data['max_qty_baru'] ?? null;
            $alasan = $data['alasan'] ?? null;
            $userId = $data['user_id'] ?? ($_SESSION['user_id'] ?? null);
            $username = $data['username'] ?? ($_SESSION['username'] ?? null);

            $stmt->bind_param(
                "iiiiiisddiiiisis",
                $tid, $sid, $hbId, $pid, $lid, $sidSatuan, $aksi,
                $hLama, $hBaru, $minLama, $maxLama, $minBaru, $maxBaru,
                $alasan, $userId, $username
            );
            $stmt->execute();
            $stmt->close();
        }
    }
}
