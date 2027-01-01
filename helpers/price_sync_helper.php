<?php
/**
 * Helper Sinkronisasi Harga Antar Toko (Manual & Otomatis, Dua Arah)
 * - Isolasi ketat per tenant_id & store_id
 * - Tidak membuat produk baru di toko tujuan (status: not_found)
 * - Tidak menimpa Smart Pricing (harga_bertingkat) maupun Level Pelanggan (level_pelanggan)
 * - Mendukung anti-loop ($GLOBALS['POS_PRICE_SYNC_RUNNING']) & deteksi konflik perubahan bersamaan
 */

if (!function_exists('price_sync_has_column')) {
    function price_sync_has_column(mysqli $conn, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $safeTable = $conn->real_escape_string($table);
        $safeCol = $conn->real_escape_string($column);
        $res = @$conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
        $cache[$key] = ($res && $res->num_rows > 0);
        return $cache[$key];
    }
}

if (!function_exists('price_sync_tables_ready')) {
    function price_sync_tables_ready(mysqli $conn): bool {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        $required = ['price_sync_rules', 'price_sync_rule_items', 'price_sync_batches', 'price_sync_log_items', 'price_sync_conflicts'];
        foreach ($required as $tbl) {
            $safe = $conn->real_escape_string($tbl);
            $res = @$conn->query("SHOW TABLES LIKE '{$safe}'");
            if (!$res || $res->num_rows === 0) {
                $ready = false;
                return false;
            }
        }
        $ready = true;
        return true;
    }
}

if (!function_exists('price_sync_has_table')) {
    function price_sync_has_table(mysqli $conn, string $table): bool {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $safe = $conn->real_escape_string($table);
        $res = @$conn->query("SHOW TABLES LIKE '{$safe}'");
        $cache[$table] = ($res && $res->num_rows > 0);
        return $cache[$table];
    }
}

if (!function_exists('isAdminPusat')) {
    /**
     * Validasi ketat di server: HANYA Admin Pusat (peran='admin' & default_store_id adalah toko is_pusat=1 pada tenant aktif).
     * Admin Cabang tidak boleh mengakses sinkronisasi harga lintas toko.
     */
    function isAdminPusat(mysqli $conn): bool {
        if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
            return false;
        }
        $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
        if ($role !== 'admin') {
            return false;
        }
        if (!function_exists('getCurrentTenantId')) {
            @require_once __DIR__ . '/tenant_helper.php';
        }
        $tenantId = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : (int)($_SESSION['tenant_id'] ?? 0);
        $userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
        if ($tenantId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare("
            SELECT u.id
            FROM pengguna u
            JOIN stores s ON u.default_store_id = s.id AND s.tenant_id = u.tenant_id
            WHERE u.id = ? AND u.tenant_id = ? AND LOWER(TRIM(u.peran)) = 'admin'
              AND s.is_pusat = 1 AND s.is_active = 1 AND COALESCE(s.is_archived, 0) = 0
            LIMIT 1
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $userId, $tenantId);
        $stmt->execute();
        $ok = ($stmt->get_result()->num_rows > 0);
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('price_sync_get_store_categories')) {
    function price_sync_get_store_categories(mysqli $conn, int $tenantId, int $storeId): array {
        if ($tenantId <= 0 || $storeId <= 0) return [];
        $nameCol = price_sync_has_column($conn, 'kategori', 'nama_kategori') ? 'nama_kategori' : 'nama';
        $hasActive = price_sync_has_column($conn, 'kategori', 'is_active');
        $hasProdActive = price_sync_has_column($conn, 'produk', 'is_active');
        $catWhere = $hasActive ? "k.tenant_id = ? AND k.store_id = ? AND k.is_active = 1" : "k.tenant_id = ? AND k.store_id = ?";
        $prodJoinCond = $hasProdActive
            ? "p.kategori_id = k.id AND p.tenant_id = k.tenant_id AND p.store_id = k.store_id AND p.is_active = 1"
            : "p.kategori_id = k.id AND p.tenant_id = k.tenant_id AND p.store_id = k.store_id";
        $sql = "
            SELECT k.id, k.`{$nameCol}` AS nama, COUNT(p.id) AS product_count
            FROM kategori k
            LEFT JOIN produk p ON {$prodJoinCond}
            WHERE {$catWhere}
            GROUP BY k.id, k.`{$nameCol}`
            ORDER BY k.`{$nameCol}` ASC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param('ii', $tenantId, $storeId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('price_sync_resolve_product_ids_by_scope')) {
    function price_sync_resolve_product_ids_by_scope(mysqli $conn, int $tenantId, int $sourceStoreId, string $scope, array $categoryIds = [], array $selectedProductIds = []): array {
        if ($tenantId <= 0 || $sourceStoreId <= 0) return [];
        $hasActive = price_sync_has_column($conn, 'produk', 'is_active');
        $actSql = $hasActive ? " AND is_active = 1" : "";

        if ($scope === 'all') {
            $stmt = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ?{$actSql} ORDER BY nama ASC, id ASC");
            if (!$stmt) return [];
            $stmt->bind_param('ii', $tenantId, $sourceStoreId);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return array_map(static fn($r) => (int)$r['id'], $rows);
        }

        if ($scope === 'category') {
            $cleanCats = array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn($v) => $v > 0)));
            if (empty($cleanCats)) return [];
            $ph = implode(',', array_fill(0, count($cleanCats), '?'));
            $types = 'ii' . str_repeat('i', count($cleanCats));
            $vals = array_merge([$tenantId, $sourceStoreId], $cleanCats);
            $stmt = $conn->prepare("SELECT id FROM produk WHERE tenant_id = ? AND store_id = ?{$actSql} AND kategori_id IN ({$ph}) ORDER BY nama ASC, id ASC");
            if (!$stmt) return [];
            $stmt->bind_param($types, ...$vals);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return array_map(static fn($r) => (int)$r['id'], $rows);
        }

        return array_values(array_unique(array_filter(array_map('intval', $selectedProductIds), static fn($v) => $v > 0)));
    }
}

if (!function_exists('price_sync_get_active_stores')) {
    function price_sync_get_active_stores(mysqli $conn, int $tenantId): array {
        if ($tenantId <= 0) return [];
        if (function_exists('getTenantStores')) {
            $all = getTenantStores($conn, $tenantId);
            $active = [];
            foreach ($all as $st) {
                if ((int)($st['is_active'] ?? 1) === 1 && (int)($st['is_archived'] ?? 0) === 0) {
                    $active[] = [
                        'id' => (int)$st['id'],
                        'store_code' => (string)($st['store_code'] ?? ''),
                        'store_name' => (string)($st['store_name'] ?? ''),
                        'is_pusat' => (int)($st['is_pusat'] ?? 0)
                    ];
                }
            }
            return $active;
        }
        $stmt = $conn->prepare("SELECT id, store_code, store_name, is_pusat FROM stores WHERE tenant_id = ? AND is_active = 1 AND is_archived = 0 ORDER BY is_pusat DESC, id ASC");
        if (!$stmt) return [];
        $stmt->bind_param('i', $tenantId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('price_sync_find_target_product')) {
    /**
     * Cocokkan produk secara stabil antara toko sumber dan toko tujuan.
     * TIDAK pernah membuat produk baru di toko tujuan.
     */
    function price_sync_find_target_product(mysqli $conn, int $tenantId, int $sourceStoreId, int $targetStoreId, array $srcProd): ?array {
        $srcPid = (int)($srcProd['id'] ?? 0);
        $hasOrigin = price_sync_has_column($conn, 'produk', 'origin_product_id') && price_sync_has_column($conn, 'produk', 'origin_store_id');

        // 1. Toko tujuan memiliki produk yang berasal dari produk sumber (origin_product_id = srcPid)
        if ($hasOrigin && $srcPid > 0) {
            $q1 = $conn->prepare("SELECT * FROM produk WHERE tenant_id = ? AND store_id = ? AND origin_product_id = ? LIMIT 1");
            if ($q1) {
                $q1->bind_param('iii', $tenantId, $targetStoreId, $srcPid);
                $q1->execute();
                $row = $q1->get_result()->fetch_assoc();
                $q1->close();
                if ($row) return $row;
            }
        }

        // 2. Arah balik (CABANG -> PUSAT): produk sumber berasal dari toko tujuan
        if ($hasOrigin && !empty($srcProd['origin_product_id']) && (int)($srcProd['origin_store_id'] ?? 0) === $targetStoreId) {
            $origId = (int)$srcProd['origin_product_id'];
            $q2 = $conn->prepare("SELECT * FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if ($q2) {
                $q2->bind_param('iii', $origId, $tenantId, $targetStoreId);
                $q2->execute();
                $row = $q2->get_result()->fetch_assoc();
                $q2->close();
                if ($row) return $row;
            }
        }

        // 3. Barcode (kode_bar)
        $bar = trim((string)($srcProd['kode_bar'] ?? ''));
        if ($bar !== '') {
            $q3 = $conn->prepare("SELECT * FROM produk WHERE tenant_id = ? AND store_id = ? AND kode_bar = ? LIMIT 1");
            if ($q3) {
                $q3->bind_param('iis', $tenantId, $targetStoreId, $bar);
                $q3->execute();
                $row = $q3->get_result()->fetch_assoc();
                $q3->close();
                if ($row) return $row;
            }
        }

        // 4. Kode produk (kode)
        $kode = trim((string)($srcProd['kode'] ?? ''));
        if ($kode !== '') {
            $q4 = $conn->prepare("SELECT * FROM produk WHERE tenant_id = ? AND store_id = ? AND kode = ? LIMIT 1");
            if ($q4) {
                $q4->bind_param('iis', $tenantId, $targetStoreId, $kode);
                $q4->execute();
                $row = $q4->get_result()->fetch_assoc();
                $q4->close();
                if ($row) return $row;
            }
        }

        return null;
    }
}

if (!function_exists('price_sync_get_product_units')) {
    function price_sync_get_product_units(mysqli $conn, int $tenantId, int $storeId, int $produkId): array {
        $stmt = $conn->prepare("
            SELECT ps.id, ps.satuan_id, ps.harga_jual, ps.konversi_override, ps.is_default,
                   s.nama_satuan, s.konversi AS satuan_konversi
            FROM produk_satuan ps
            JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
            WHERE ps.produk_id = ? AND ps.tenant_id = ? AND ps.store_id = ?
            ORDER BY ps.id ASC
        ");
        if (!$stmt) return [];
        $stmt->bind_param('iii', $produkId, $tenantId, $storeId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$r) {
            $effKonv = isset($r['konversi_override']) && (float)$r['konversi_override'] > 0
                ? (float)$r['konversi_override']
                : (float)($r['satuan_konversi'] ?? 1);
            $r['effective_konversi'] = $effKonv > 0 ? round($effKonv, 4) : 1.0;
        }
        return $rows;
    }
}

if (!function_exists('price_sync_get_product_promo')) {
    function price_sync_get_product_promo(mysqli $conn, int $tenantId, int $storeId, int $produkId): ?array {
        $stmt = $conn->prepare("
            SELECT d.*, s.nama_satuan AS satuan_nama
            FROM discounts d
            LEFT JOIN satuan s ON d.satuan_id = s.id AND s.tenant_id = d.tenant_id AND s.store_id = d.store_id
            WHERE d.tenant_id = ? AND d.store_id = ? AND d.cakupan = 'produk' AND d.produk_id = ?
            ORDER BY d.is_active DESC, d.id DESC
            LIMIT 1
        ");
        if (!$stmt) return null;
        $stmt->bind_param('iii', $tenantId, $storeId, $produkId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('price_sync_normalize_types')) {
    function price_sync_normalize_types(array $types): array {
        $allowed = ['modal', 'jual', 'grosir', 'multisatuan', 'promo'];
        $clean = [];
        foreach ($types as $t) {
            $t = strtolower(trim((string)$t));
            if (in_array($t, $allowed, true) && !in_array($t, $clean, true)) {
                $clean[] = $t;
            }
        }
        return $clean;
    }
}

if (!function_exists('price_sync_preview_batch')) {
    function price_sync_preview_batch(mysqli $conn, int $tenantId, int $sourceStoreId, array $targetStoreIds, array $productIds, array $priceTypes): array {
        $priceTypes = price_sync_normalize_types($priceTypes);
        if (empty($priceTypes) || empty($productIds) || empty($targetStoreIds)) {
            return [];
        }

        $stores = price_sync_get_active_stores($conn, $tenantId);
        $storeMap = [];
        foreach ($stores as $st) {
            $storeMap[(int)$st['id']] = $st['store_name'];
        }

        $validTargets = [];
        foreach ($targetStoreIds as $tid) {
            $tid = (int)$tid;
            if ($tid > 0 && $tid !== $sourceStoreId && isset($storeMap[$tid])) {
                $validTargets[] = $tid;
            }
        }
        if (empty($validTargets)) return [];

        $hasGrosirCol = price_sync_has_column($conn, 'produk', 'harga_grosir');
        $catNameCol = price_sync_has_column($conn, 'kategori', 'nama_kategori') ? 'nama_kategori' : 'nama';
        $catByPid = [];
        $rowsOut = [];

        foreach ($productIds as $pid) {
            $pid = (int)$pid;
            if ($pid <= 0) continue;

            $sp = $conn->prepare("SELECT p.*, COALESCE(k.`{$catNameCol}`, 'Tanpa Kategori') AS kategori_nama FROM produk p LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? LIMIT 1");
            if (!$sp) continue;
            $sp->bind_param('iii', $pid, $tenantId, $sourceStoreId);
            $sp->execute();
            $srcProd = $sp->get_result()->fetch_assoc();
            $sp->close();
            if (!$srcProd) continue;
            $catByPid[$pid] = (string)($srcProd['kategori_nama'] ?? 'Tanpa Kategori');

            $srcUnits = in_array('multisatuan', $priceTypes, true) ? price_sync_get_product_units($conn, $tenantId, $sourceStoreId, $pid) : [];
            $srcPromo = in_array('promo', $priceTypes, true) ? price_sync_get_product_promo($conn, $tenantId, $sourceStoreId, $pid) : null;

            foreach ($validTargets as $tStoreId) {
                $tStoreName = $storeMap[$tStoreId];
                $tgtProd = price_sync_find_target_product($conn, $tenantId, $sourceStoreId, $tStoreId, $srcProd);
                if (!$tgtProd) {
                    $rowsOut[] = [
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $tStoreName,
                        'source_produk_id' => $pid,
                        'target_produk_id' => null,
                        'produk_nama' => $srcProd['nama'],
                        'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                        'price_type' => 'produk',
                        'price_label' => 'Produk',
                        'satuan_nama' => '-',
                        'old_value' => null,
                        'new_value' => null,
                        'status' => 'not_found',
                        'status_label' => 'Produk Tidak Ditemukan'
                    ];
                    continue;
                }

                $tPid = (int)$tgtProd['id'];

                if (in_array('modal', $priceTypes, true)) {
                    $oldVal = (float)$tgtProd['harga_beli'];
                    $newVal = (float)$srcProd['harga_beli'];
                    $same = abs($oldVal - $newVal) < 0.01;
                    $rowsOut[] = [
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $tStoreName,
                        'source_produk_id' => $pid,
                        'target_produk_id' => $tPid,
                        'produk_nama' => $srcProd['nama'],
                        'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                        'price_type' => 'modal',
                        'price_label' => 'Harga Modal',
                        'satuan_nama' => $srcProd['satuan_default'] ?: 'pcs',
                        'old_value' => $oldVal,
                        'new_value' => $newVal,
                        'status' => $same ? 'unchanged' : 'will_update',
                        'status_label' => $same ? 'Tidak Berubah' : 'Akan Diperbarui'
                    ];
                }

                if (in_array('jual', $priceTypes, true)) {
                    $oldVal = (float)$tgtProd['harga_jual'];
                    $newVal = (float)$srcProd['harga_jual'];
                    $same = abs($oldVal - $newVal) < 0.01;
                    $rowsOut[] = [
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $tStoreName,
                        'source_produk_id' => $pid,
                        'target_produk_id' => $tPid,
                        'produk_nama' => $srcProd['nama'],
                        'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                        'price_type' => 'jual',
                        'price_label' => 'Harga Jual',
                        'satuan_nama' => $srcProd['satuan_default'] ?: 'pcs',
                        'old_value' => $oldVal,
                        'new_value' => $newVal,
                        'status' => $same ? 'unchanged' : 'will_update',
                        'status_label' => $same ? 'Tidak Berubah' : 'Akan Diperbarui'
                    ];
                }

                if (in_array('grosir', $priceTypes, true)) {
                    if (!$hasGrosirCol) {
                        $rowsOut[] = [
                            'target_store_id' => $tStoreId,
                            'target_store_name' => $tStoreName,
                            'source_produk_id' => $pid,
                            'target_produk_id' => $tPid,
                            'produk_nama' => $srcProd['nama'],
                            'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                            'price_type' => 'grosir',
                            'price_label' => 'Harga Grosir',
                            'satuan_nama' => '-',
                            'old_value' => null,
                            'new_value' => null,
                            'status' => 'failed',
                            'status_label' => 'Kolom harga_grosir tidak tersedia (gunakan Smart Pricing)'
                        ];
                    } else {
                        $oldVal = (float)($tgtProd['harga_grosir'] ?? 0);
                        $newVal = (float)($srcProd['harga_grosir'] ?? 0);
                        $same = abs($oldVal - $newVal) < 0.01;
                        $rowsOut[] = [
                            'target_store_id' => $tStoreId,
                            'target_store_name' => $tStoreName,
                            'source_produk_id' => $pid,
                            'target_produk_id' => $tPid,
                            'produk_nama' => $srcProd['nama'],
                            'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                            'price_type' => 'grosir',
                            'price_label' => 'Harga Grosir',
                            'satuan_nama' => $srcProd['satuan_default'] ?: 'pcs',
                            'old_value' => $oldVal,
                            'new_value' => $newVal,
                            'status' => $same ? 'unchanged' : 'will_update',
                            'status_label' => $same ? 'Tidak Berubah' : 'Akan Diperbarui'
                        ];
                    }
                }

                if (in_array('multisatuan', $priceTypes, true) && !empty($srcUnits)) {
                    $tgtUnits = price_sync_get_product_units($conn, $tenantId, $tStoreId, $tPid);
                    $tgtByName = [];
                    foreach ($tgtUnits as $tu) {
                        $tgtByName[strtolower(trim((string)$tu['nama_satuan']))] = $tu;
                    }
                    foreach ($srcUnits as $su) {
                        $uKey = strtolower(trim((string)$su['nama_satuan']));
                        $tu = $tgtByName[$uKey] ?? null;
                        if (!$tu) {
                            $rowsOut[] = [
                                'target_store_id' => $tStoreId,
                                'target_store_name' => $tStoreName,
                                'source_produk_id' => $pid,
                                'target_produk_id' => $tPid,
                                'produk_nama' => $srcProd['nama'],
                                'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                                'price_type' => 'multisatuan',
                                'price_label' => 'Multisatuan (' . $su['nama_satuan'] . ')',
                                'satuan_nama' => $su['nama_satuan'],
                                'old_value' => null,
                                'new_value' => (float)$su['harga_jual'],
                                'status' => 'unit_mismatch',
                                'status_label' => 'Satuan Belum Ada di Tujuan'
                            ];
                            continue;
                        }
                        if (abs((float)$su['effective_konversi'] - (float)$tu['effective_konversi']) > 0.001) {
                            $rowsOut[] = [
                                'target_store_id' => $tStoreId,
                                'target_store_name' => $tStoreName,
                                'source_produk_id' => $pid,
                                'target_produk_id' => $tPid,
                                'produk_nama' => $srcProd['nama'],
                                'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                                'price_type' => 'multisatuan',
                                'price_label' => 'Multisatuan (' . $su['nama_satuan'] . ')',
                                'satuan_nama' => $su['nama_satuan'],
                                'old_value' => (float)$tu['harga_jual'],
                                'new_value' => (float)$su['harga_jual'],
                                'status' => 'unit_mismatch',
                                'status_label' => 'Konversi Tidak Cocok (' . $su['effective_konversi'] . ' vs ' . $tu['effective_konversi'] . ')'
                            ];
                            continue;
                        }
                        $oldVal = (float)$tu['harga_jual'];
                        $newVal = (float)$su['harga_jual'];
                        $same = abs($oldVal - $newVal) < 0.01;
                        $rowsOut[] = [
                            'target_store_id' => $tStoreId,
                            'target_store_name' => $tStoreName,
                            'source_produk_id' => $pid,
                            'target_produk_id' => $tPid,
                            'produk_nama' => $srcProd['nama'],
                            'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                            'price_type' => 'multisatuan',
                            'price_label' => 'Multisatuan (' . $su['nama_satuan'] . ')',
                            'satuan_nama' => $su['nama_satuan'],
                            'old_value' => $oldVal,
                            'new_value' => $newVal,
                            'status' => $same ? 'unchanged' : 'will_update',
                            'status_label' => $same ? 'Tidak Berubah' : 'Akan Diperbarui'
                        ];
                    }
                }

                if (in_array('promo', $priceTypes, true) && $srcPromo) {
                    $tgtPromo = price_sync_get_product_promo($conn, $tenantId, $tStoreId, $tPid);
                    $oldVal = $tgtPromo ? (float)$tgtPromo['nilai_diskon'] : 0.0;
                    $newVal = (float)$srcPromo['nilai_diskon'];
                    $same = $tgtPromo
                        && $tgtPromo['jenis_metode'] === $srcPromo['jenis_metode']
                        && abs($oldVal - $newVal) < 0.01
                        && $tgtPromo['start_date'] === $srcPromo['start_date']
                        && $tgtPromo['end_date'] === $srcPromo['end_date']
                        && (int)$tgtPromo['is_active'] === (int)$srcPromo['is_active'];
                    $rowsOut[] = [
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $tStoreName,
                        'source_produk_id' => $pid,
                        'target_produk_id' => $tPid,
                        'produk_nama' => $srcProd['nama'],
                        'kode' => $srcProd['kode'] ?: $srcProd['kode_bar'] ?: '-',
                        'price_type' => 'promo',
                        'price_label' => 'Promo (' . $srcPromo['jenis_metode'] . ')',
                        'satuan_nama' => $srcPromo['start_date'] . ' s/d ' . $srcPromo['end_date'],
                        'old_value' => $tgtPromo ? $oldVal : null,
                        'new_value' => $newVal,
                        'status' => $same ? 'unchanged' : 'will_update',
                        'status_label' => $same ? 'Tidak Berubah' : ($tgtPromo ? 'Akan Diperbarui' : 'Promo Baru di Tujuan')
                    ];
                }
            }
        }

        foreach ($rowsOut as &$ro) {
            $ro['kategori_nama'] = $catByPid[(int)$ro['source_produk_id']] ?? 'Tanpa Kategori';
        }
        unset($ro);
        return $rowsOut;
    }
}

if (!function_exists('price_sync_record_log_item')) {
    function price_sync_record_log_item(mysqli $conn, int $batchId, int $tenantId, int $srcStoreId, int $tgtStoreId, int $srcPid, ?int $tgtPid, string $prodName, string $priceType, ?string $satuanNama, ?float $oldVal, ?float $newVal, string $status, string $msg, ?string $oldMeta = null, ?string $newMeta = null): void {
        $stmt = $conn->prepare("INSERT INTO price_sync_log_items (batch_id, tenant_id, source_store_id, target_store_id, source_produk_id, target_produk_id, produk_nama, price_type, satuan_nama, old_value, new_value, old_meta_json, new_meta_json, status, message) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('iiiiiisssddssss', $batchId, $tenantId, $srcStoreId, $tgtStoreId, $srcPid, $tgtPid, $prodName, $priceType, $satuanNama, $oldVal, $newVal, $oldMeta, $newMeta, $status, $msg);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('price_sync_detect_concurrent_conflict')) {
    /**
     * Deteksi jika toko tujuan memiliki aturan sinkronisasi balik aktif atau baru saja diubah secara lokal
     * setelah sinkronisasi terakhir dari sumber yang sama.
     */
    function price_sync_detect_concurrent_conflict(mysqli $conn, int $tenantId, ?int $ruleId, int $srcStoreId, int $tgtStoreId, int $srcPid, int $tgtPid, string $prodName, string $priceType, ?string $satuanNama, float $newVal, float $tgtCurrentVal, string $actorName): bool {
        // Cek apakah ada sinkronisasi terakhir ke target produk ini yang nilainya berbeda dari harga target saat ini
        $lastStmt = $conn->prepare("SELECT new_value, created_at FROM price_sync_log_items WHERE tenant_id = ? AND target_store_id = ? AND target_produk_id = ? AND price_type = ? AND status = 'updated' ORDER BY id DESC LIMIT 1");
        if (!$lastStmt) return false;
        $lastStmt->bind_param('iiis', $tenantId, $tgtStoreId, $tgtPid, $priceType);
        $lastStmt->execute();
        $lastRow = $lastStmt->get_result()->fetch_assoc();
        $lastStmt->close();

        if (!$lastRow) {
            return false;
        }
        $lastSyncedVal = (float)($lastRow['new_value'] ?? 0);
        // Jika harga target saat ini sudah berubah dari hasil sinkronisasi terakhir (artinya ada edit lokal di target),
        // dan toko sumber juga mengirim harga berbeda -> catat konflik agar tidak menimpa edit lokal diam-diam.
        if (abs($tgtCurrentVal - $lastSyncedVal) >= 0.01 && abs($newVal - $tgtCurrentVal) >= 0.01) {
            $ins = $conn->prepare("INSERT INTO price_sync_conflicts (tenant_id, rule_id, source_store_id, target_store_id, source_produk_id, target_produk_id, produk_nama, price_type, satuan_nama, source_old_value, source_new_value, target_current_value, source_updated_at, target_updated_at, source_updated_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), ?, 'pending')");
            if ($ins) {
                $ins->bind_param('iiiiiisssddds', $tenantId, $ruleId, $srcStoreId, $tgtStoreId, $srcPid, $tgtPid, $prodName, $priceType, $satuanNama, $lastSyncedVal, $newVal, $tgtCurrentVal, $actorName);
                $ins->execute();
                $ins->close();
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('price_sync_execute_sync')) {
    function price_sync_execute_sync(mysqli $conn, int $tenantId, int $sourceStoreId, array $targetStoreIds, array $productIds, array $priceTypes, array $opts = []): array {
        if (!price_sync_tables_ready($conn)) {
            return ['success' => false, 'message' => 'Tabel sinkronisasi harga belum dibuat. Jalankan migration_price_sync.sql terlebih dahulu.'];
        }

        $priceTypes = price_sync_normalize_types($priceTypes);
        if (empty($priceTypes) || empty($productIds) || empty($targetStoreIds)) {
            return ['success' => false, 'message' => 'Parameter sinkronisasi tidak lengkap.'];
        }

        $method = (($opts['method'] ?? 'manual') === 'auto') ? 'auto' : 'manual';
        $ruleId = isset($opts['rule_id']) && (int)$opts['rule_id'] > 0 ? (int)$opts['rule_id'] : null;
        $categorySummary = isset($opts['category_summary']) ? trim((string)$opts['category_summary']) : null;
        if ($categorySummary === '') $categorySummary = null;
        $userId = isset($opts['user_id']) && (int)$opts['user_id'] > 0 ? (int)$opts['user_id'] : null;
        $userName = trim((string)($opts['user_name'] ?? ($_SESSION['username'] ?? 'system')));
        $detectConflicts = !empty($opts['detect_conflicts']);

        $stores = price_sync_get_active_stores($conn, $tenantId);
        $validTargetMap = [];
        foreach ($stores as $st) {
            $sid = (int)$st['id'];
            if ($sid !== $sourceStoreId) {
                $validTargetMap[$sid] = $st['store_name'];
            }
        }

        $validTargets = [];
        foreach ($targetStoreIds as $tid) {
            $tid = (int)$tid;
            if ($tid > 0 && isset($validTargetMap[$tid]) && !in_array($tid, $validTargets, true)) {
                $validTargets[] = $tid;
            }
        }
        if (empty($validTargets)) {
            return ['success' => false, 'message' => 'Tidak ada toko tujuan aktif yang valid.'];
        }

        $hasGrosirCol = price_sync_has_column($conn, 'produk', 'harga_grosir');
        $hasModalTaxCols = price_sync_has_column($conn, 'produk', 'harga_modal_sebelum_pajak')
            && price_sync_has_column($conn, 'produk', 'harga_modal_setelah_pajak');
        $hasBatchCatSummary = price_sync_has_column($conn, 'price_sync_batches', 'category_summary');

        $prevRunning = !empty($GLOBALS['POS_PRICE_SYNC_RUNNING']);
        $GLOBALS['POS_PRICE_SYNC_RUNNING'] = true;

        $batchResults = [];
        try {
            foreach ($validTargets as $tStoreId) {
                $syncNo = 'PGS-' . date('YmdHis') . '-' . $tStoreId . '-' . random_int(100, 999);
                $conn->begin_transaction();
                try {
                    if ($hasBatchCatSummary) {
                        $bStmt = $conn->prepare("INSERT INTO price_sync_batches (sync_no, tenant_id, rule_id, category_summary, method, source_store_id, target_store_id, executed_by, executed_by_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'success')");
                        if (!$bStmt) throw new Exception('Gagal membuat batch sinkronisasi.');
                        $bStmt->bind_param('siissiiis', $syncNo, $tenantId, $ruleId, $categorySummary, $method, $sourceStoreId, $tStoreId, $userId, $userName);
                    } else {
                        $bStmt = $conn->prepare("INSERT INTO price_sync_batches (sync_no, tenant_id, rule_id, method, source_store_id, target_store_id, executed_by, executed_by_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'success')");
                        if (!$bStmt) throw new Exception('Gagal membuat batch sinkronisasi.');
                        $bStmt->bind_param('siisiiis', $syncNo, $tenantId, $ruleId, $method, $sourceStoreId, $tStoreId, $userId, $userName);
                    }
                    $bStmt->execute();
                    $batchId = (int)$conn->insert_id;
                    $bStmt->close();

                    $totalItems = 0;
                    $successCnt = 0;
                    $unchangedCnt = 0;
                    $skippedCnt = 0;
                    $conflictCnt = 0;
                    $failedCnt = 0;

                    foreach ($productIds as $pid) {
                        $pid = (int)$pid;
                        if ($pid <= 0) continue;

                        $sp = $conn->prepare("SELECT * FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                        if (!$sp) continue;
                        $sp->bind_param('iii', $pid, $tenantId, $sourceStoreId);
                        $sp->execute();
                        $srcProd = $sp->get_result()->fetch_assoc();
                        $sp->close();
                        if (!$srcProd) continue;

                        $tgtProd = price_sync_find_target_product($conn, $tenantId, $sourceStoreId, $tStoreId, $srcProd);
                        if (!$tgtProd) {
                            $totalItems++;
                            $skippedCnt++;
                            price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, null, (string)$srcProd['nama'], 'jual', '-', null, null, 'not_found', 'Produk tidak ditemukan di toko tujuan');
                            continue;
                        }

                        $tPid = (int)$tgtProd['id'];
                        $prodName = (string)$srcProd['nama'];

                        // 1. Harga Modal
                        if (in_array('modal', $priceTypes, true)) {
                            $totalItems++;
                            $oldVal = (float)$tgtProd['harga_beli'];
                            $newVal = (float)$srcProd['harga_beli'];
                            if (abs($oldVal - $newVal) < 0.01) {
                                $unchangedCnt++;
                                price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'modal', $srcProd['satuan_default'], $oldVal, $newVal, 'unchanged', 'Harga modal sudah sama');
                            } elseif ($detectConflicts && price_sync_detect_concurrent_conflict($conn, $tenantId, $ruleId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'modal', $srcProd['satuan_default'], $newVal, $oldVal, $userName)) {
                                $conflictCnt++;
                                price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'modal', $srcProd['satuan_default'], $oldVal, $newVal, 'conflict', 'Konflik harga modal: toko tujuan memiliki perubahan lokal terbaru');
                            } else {
                                if ($hasModalTaxCols) {
                                    $preTax = (float)($srcProd['harga_modal_sebelum_pajak'] ?? $newVal);
                                    $nomTax = (float)($srcProd['nominal_pajak_modal'] ?? 0);
                                    $postTax = (float)($srcProd['harga_modal_setelah_pajak'] ?? $newVal);
                                    $up = $conn->prepare("UPDATE produk SET harga_beli = ?, harga_modal_sebelum_pajak = ?, nominal_pajak_modal = ?, harga_modal_setelah_pajak = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                    $up->bind_param('ddddiii', $newVal, $preTax, $nomTax, $postTax, $tPid, $tenantId, $tStoreId);
                                } else {
                                    $up = $conn->prepare("UPDATE produk SET harga_beli = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                    $up->bind_param('diii', $newVal, $tPid, $tenantId, $tStoreId);
                                }
                                if ($up && $up->execute()) {
                                    $successCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'modal', $srcProd['satuan_default'], $oldVal, $newVal, 'updated', 'Harga modal berhasil diperbarui');
                                } else {
                                    $failedCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'modal', $srcProd['satuan_default'], $oldVal, $newVal, 'failed', 'Gagal update harga modal');
                                }
                                if ($up) $up->close();
                            }
                        }

                        // 2. Harga Jual
                        if (in_array('jual', $priceTypes, true)) {
                            $totalItems++;
                            $oldVal = (float)$tgtProd['harga_jual'];
                            $newVal = (float)$srcProd['harga_jual'];
                            if (abs($oldVal - $newVal) < 0.01) {
                                $unchangedCnt++;
                                price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'jual', $srcProd['satuan_default'], $oldVal, $newVal, 'unchanged', 'Harga jual sudah sama');
                            } elseif ($detectConflicts && price_sync_detect_concurrent_conflict($conn, $tenantId, $ruleId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'jual', $srcProd['satuan_default'], $newVal, $oldVal, $userName)) {
                                $conflictCnt++;
                                price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'jual', $srcProd['satuan_default'], $oldVal, $newVal, 'conflict', 'Konflik harga jual: toko tujuan memiliki perubahan lokal terbaru');
                            } else {
                                $up = $conn->prepare("UPDATE produk SET harga_jual = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                if ($up) {
                                    $up->bind_param('diii', $newVal, $tPid, $tenantId, $tStoreId);
                                    if ($up->execute()) {
                                        $successCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'jual', $srcProd['satuan_default'], $oldVal, $newVal, 'updated', 'Harga jual berhasil diperbarui');
                                    } else {
                                        $failedCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'jual', $srcProd['satuan_default'], $oldVal, $newVal, 'failed', 'Gagal update harga jual');
                                    }
                                    $up->close();
                                }
                            }
                        }

                        // 3. Harga Grosir (jika kolom tersedia di tabel produk)
                        if (in_array('grosir', $priceTypes, true)) {
                            $totalItems++;
                            if (!$hasGrosirCol) {
                                $skippedCnt++;
                                price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'grosir', '-', null, null, 'failed', 'Kolom harga_grosir tidak tersedia di skema produk');
                            } else {
                                $oldVal = (float)($tgtProd['harga_grosir'] ?? 0);
                                $newVal = (float)($srcProd['harga_grosir'] ?? 0);
                                if (abs($oldVal - $newVal) < 0.01) {
                                    $unchangedCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'grosir', $srcProd['satuan_default'], $oldVal, $newVal, 'unchanged', 'Harga grosir sudah sama');
                                } else {
                                    $up = $conn->prepare("UPDATE produk SET harga_grosir = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                    $up->bind_param('diii', $newVal, $tPid, $tenantId, $tStoreId);
                                    if ($up->execute()) {
                                        $successCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'grosir', $srcProd['satuan_default'], $oldVal, $newVal, 'updated', 'Harga grosir berhasil diperbarui');
                                    } else {
                                        $failedCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'grosir', $srcProd['satuan_default'], $oldVal, $newVal, 'failed', 'Gagal update harga grosir');
                                    }
                                    $up->close();
                                }
                            }
                        }

                        // 4. Harga Multisatuan (validasi nama satuan & faktor konversi)
                        if (in_array('multisatuan', $priceTypes, true)) {
                            $srcUnits = price_sync_get_product_units($conn, $tenantId, $sourceStoreId, $pid);
                            $tgtUnits = price_sync_get_product_units($conn, $tenantId, $tStoreId, $tPid);
                            $tgtByName = [];
                            foreach ($tgtUnits as $tu) {
                                $tgtByName[strtolower(trim((string)$tu['nama_satuan']))] = $tu;
                            }
                            foreach ($srcUnits as $su) {
                                $totalItems++;
                                $uName = (string)$su['nama_satuan'];
                                $tu = $tgtByName[strtolower(trim($uName))] ?? null;
                                if (!$tu) {
                                    $skippedCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'multisatuan', $uName, null, (float)$su['harga_jual'], 'unit_mismatch', 'Satuan "' . $uName . '" belum terdaftar pada produk di toko tujuan');
                                    continue;
                                }
                                if (abs((float)$su['effective_konversi'] - (float)$tu['effective_konversi']) > 0.001) {
                                    $conflictCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'multisatuan', $uName, (float)$tu['harga_jual'], (float)$su['harga_jual'], 'unit_mismatch', 'Konversi satuan tidak cocok (' . $su['effective_konversi'] . ' vs ' . $tu['effective_konversi'] . ')');
                                    continue;
                                }
                                $oldVal = (float)$tu['harga_jual'];
                                $newVal = (float)$su['harga_jual'];
                                if (abs($oldVal - $newVal) < 0.01) {
                                    $unchangedCnt++;
                                    price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'multisatuan', $uName, $oldVal, $newVal, 'unchanged', 'Harga satuan sudah sama');
                                    continue;
                                }
                                $psId = (int)$tu['id'];
                                $upU = $conn->prepare("UPDATE produk_satuan SET harga_jual = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                if ($upU) {
                                    $upU->bind_param('diii', $newVal, $psId, $tenantId, $tStoreId);
                                    if ($upU->execute()) {
                                        $successCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'multisatuan', $uName, $oldVal, $newVal, 'updated', 'Harga multisatuan berhasil diperbarui');
                                    } else {
                                        $failedCnt++;
                                        price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'multisatuan', $uName, $oldVal, $newVal, 'failed', 'Gagal memperbarui harga multisatuan');
                                    }
                                    $upU->close();
                                }
                            }
                        }

                        // 5. Promo & Periode Promo (tabel discounts cakupan = 'produk')
                        if (in_array('promo', $priceTypes, true)) {
                            $srcPromo = price_sync_get_product_promo($conn, $tenantId, $sourceStoreId, $pid);
                            if ($srcPromo) {
                                $totalItems++;
                                $tgtPromo = price_sync_get_product_promo($conn, $tenantId, $tStoreId, $tPid);
                                $oldVal = $tgtPromo ? (float)$tgtPromo['nilai_diskon'] : null;
                                $newVal = (float)$srcPromo['nilai_diskon'];
                                $newMeta = json_encode([
                                    'nama_promo' => $srcPromo['nama_promo'],
                                    'jenis_metode' => $srcPromo['jenis_metode'],
                                    'start_date' => $srcPromo['start_date'],
                                    'end_date' => $srcPromo['end_date'],
                                    'is_active' => (int)$srcPromo['is_active']
                                ]);

                                // Cocokkan satuan_id promo jika ada
                                $tgtSatuanId = null;
                                if (!empty($srcPromo['satuan_nama'])) {
                                    $sSt = $conn->prepare("SELECT id FROM satuan WHERE tenant_id = ? AND store_id = ? AND LOWER(TRIM(nama_satuan)) = LOWER(?) LIMIT 1");
                                    if ($sSt) {
                                        $sn = trim((string)$srcPromo['satuan_nama']);
                                        $sSt->bind_param('iis', $tenantId, $tStoreId, $sn);
                                        $sSt->execute();
                                        $sr = $sSt->get_result()->fetch_assoc();
                                        $sSt->close();
                                        if ($sr) $tgtSatuanId = (int)$sr['id'];
                                    }
                                }

                                if ($tgtPromo) {
                                    $tgtDiscId = (int)$tgtPromo['id'];
                                    $upD = $conn->prepare("UPDATE discounts SET nama_promo = ?, jenis_metode = ?, nilai_diskon = ?, satuan_id = ?, start_date = ?, end_date = ?, is_active = ?, keterangan = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                                    if ($upD) {
                                        $upD->bind_param('ssdissisiii', $srcPromo['nama_promo'], $srcPromo['jenis_metode'], $newVal, $tgtSatuanId, $srcPromo['start_date'], $srcPromo['end_date'], $srcPromo['is_active'], $srcPromo['keterangan'], $tgtDiscId, $tenantId, $tStoreId);
                                        if ($upD->execute()) {
                                            $successCnt++;
                                            price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'promo', $srcPromo['start_date'] . ' s/d ' . $srcPromo['end_date'], $oldVal, $newVal, 'updated', 'Promo produk berhasil diperbarui', null, $newMeta);
                                        } else {
                                            $failedCnt++;
                                            price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'promo', $srcPromo['start_date'] . ' s/d ' . $srcPromo['end_date'], $oldVal, $newVal, 'failed', 'Gagal memperbarui promo');
                                        }
                                        $upD->close();
                                    }
                                } else {
                                    $insD = $conn->prepare("INSERT INTO discounts (tenant_id, store_id, nama_promo, jenis_metode, nilai_diskon, cakupan, produk_id, satuan_id, start_date, end_date, is_active, keterangan) VALUES (?, ?, ?, ?, ?, 'produk', ?, ?, ?, ?, ?, ?)");
                                    if ($insD) {
                                        $insD->bind_param('iissdiissis', $tenantId, $tStoreId, $srcPromo['nama_promo'], $srcPromo['jenis_metode'], $newVal, $tPid, $tgtSatuanId, $srcPromo['start_date'], $srcPromo['end_date'], $srcPromo['is_active'], $srcPromo['keterangan']);
                                        if ($insD->execute()) {
                                            $successCnt++;
                                            price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'promo', $srcPromo['start_date'] . ' s/d ' . $srcPromo['end_date'], null, $newVal, 'updated', 'Promo produk berhasil dibuat di tujuan', null, $newMeta);
                                        } else {
                                            $failedCnt++;
                                            price_sync_record_log_item($conn, $batchId, $tenantId, $sourceStoreId, $tStoreId, $pid, $tPid, $prodName, 'promo', $srcPromo['start_date'] . ' s/d ' . $srcPromo['end_date'], null, $newVal, 'failed', 'Gagal membuat promo di tujuan');
                                        }
                                        $insD->close();
                                    }
                                }
                            }
                        }
                    }

                    $finalStatus = ($failedCnt > 0 && $successCnt === 0) ? 'failed' : (($failedCnt > 0 || $skippedCnt > 0 || $conflictCnt > 0) ? 'partial' : 'success');
                    $upB = $conn->prepare("UPDATE price_sync_batches SET total_items = ?, success_count = ?, unchanged_count = ?, skipped_count = ?, conflict_count = ?, failed_count = ?, status = ? WHERE id = ?");
                    if ($upB) {
                        $upB->bind_param('iiiiiisi', $totalItems, $successCnt, $unchangedCnt, $skippedCnt, $conflictCnt, $failedCnt, $finalStatus, $batchId);
                        $upB->execute();
                        $upB->close();
                    }
                    $conn->commit();
                    $batchResults[] = [
                        'batch_id' => $batchId,
                        'sync_no' => $syncNo,
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $validTargetMap[$tStoreId],
                        'total' => $totalItems,
                        'updated' => $successCnt,
                        'unchanged' => $unchangedCnt,
                        'skipped' => $skippedCnt,
                        'conflict' => $conflictCnt,
                        'failed' => $failedCnt,
                        'status' => $finalStatus
                    ];
                } catch (Throwable $e) {
                    if ($conn->in_transaction) $conn->rollback();
                    $batchResults[] = [
                        'target_store_id' => $tStoreId,
                        'target_store_name' => $validTargetMap[$tStoreId] ?? '',
                        'status' => 'failed',
                        'message' => $e->getMessage()
                    ];
                }
            }
        } finally {
            $GLOBALS['POS_PRICE_SYNC_RUNNING'] = $prevRunning;
        }

        return ['success' => true, 'batches' => $batchResults];
    }
}

if (!function_exists('price_sync_on_source_price_changed')) {
    /**
     * Hook otomatis saat harga di toko sumber berubah.
     * Mencegah loop dengan $GLOBALS['POS_PRICE_SYNC_RUNNING'].
     */
    function price_sync_on_source_price_changed(mysqli $conn, int $tenantId, int $sourceStoreId, int $produkId, array $changedTypes = ['modal', 'jual'], ?int $userId = null, string $userName = ''): void {
        if (!empty($GLOBALS['POS_PRICE_SYNC_RUNNING'])) {
            return;
        }
        if ($tenantId <= 0 || $sourceStoreId <= 0 || $produkId <= 0 || !price_sync_tables_ready($conn)) {
            return;
        }

        $changedTypes = price_sync_normalize_types($changedTypes);
        if (empty($changedTypes)) return;

        $rStmt = $conn->prepare("SELECT * FROM price_sync_rules WHERE tenant_id = ? AND source_store_id = ? AND is_active = 1");
        if (!$rStmt) return;
        $rStmt->bind_param('ii', $tenantId, $sourceStoreId);
        $rStmt->execute();
        $rules = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rStmt->close();
        if (empty($rules)) return;

        foreach ($rules as $rule) {
            $ruleId = (int)$rule['id'];
            $ruleTypes = [];
            if ((int)$rule['sync_modal'] === 1 && in_array('modal', $changedTypes, true)) $ruleTypes[] = 'modal';
            if ((int)$rule['sync_jual'] === 1 && in_array('jual', $changedTypes, true)) $ruleTypes[] = 'jual';
            if ((int)$rule['sync_grosir'] === 1 && in_array('grosir', $changedTypes, true)) $ruleTypes[] = 'grosir';
            if ((int)$rule['sync_multisatuan'] === 1 && in_array('multisatuan', $changedTypes, true)) $ruleTypes[] = 'multisatuan';
            if ((int)$rule['sync_promo'] === 1 && in_array('promo', $changedTypes, true)) $ruleTypes[] = 'promo';
            if (empty($ruleTypes)) continue;

            $ruleCatSummary = null;
            if ($rule['product_scope'] === 'selected') {
                $chkItem = $conn->prepare("SELECT id FROM price_sync_rule_items WHERE rule_id = ? AND tenant_id = ? AND source_produk_id = ? LIMIT 1");
                if (!$chkItem) continue;
                $chkItem->bind_param('iii', $ruleId, $tenantId, $produkId);
                $chkItem->execute();
                $matched = $chkItem->get_result()->num_rows > 0;
                $chkItem->close();
                if (!$matched) continue;
            } elseif ($rule['product_scope'] === 'category') {
                if (!price_sync_has_table($conn, 'price_sync_rule_categories')) continue;
                $pCatStmt = $conn->prepare("SELECT kategori_id FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
                if (!$pCatStmt) continue;
                $pCatStmt->bind_param('iii', $produkId, $tenantId, $sourceStoreId);
                $pCatStmt->execute();
                $pCatRow = $pCatStmt->get_result()->fetch_assoc();
                $pCatStmt->close();
                $prodKatId = $pCatRow && $pCatRow['kategori_id'] !== null ? (int)$pCatRow['kategori_id'] : 0;
                if ($prodKatId <= 0) continue;

                $chkCat = $conn->prepare("SELECT kategori_nama_snapshot FROM price_sync_rule_categories WHERE rule_id = ? AND tenant_id = ? AND source_kategori_id = ? LIMIT 1");
                if (!$chkCat) continue;
                $chkCat->bind_param('iii', $ruleId, $tenantId, $prodKatId);
                $chkCat->execute();
                $catMatchRow = $chkCat->get_result()->fetch_assoc();
                $chkCat->close();
                if (!$catMatchRow) continue;
                $ruleCatSummary = $catMatchRow['kategori_nama_snapshot'] ?: ('Kategori #' . $prodKatId);
            } else {
                $ruleCatSummary = 'Semua Produk';
            }

            $targets = json_decode((string)$rule['target_store_ids'], true);
            if (!is_array($targets) || empty($targets)) continue;

            price_sync_execute_sync($conn, $tenantId, $sourceStoreId, $targets, [$produkId], $ruleTypes, [
                'method' => 'auto',
                'rule_id' => $ruleId,
                'category_summary' => $ruleCatSummary,
                'user_id' => $userId,
                'user_name' => $userName !== '' ? $userName : 'auto-sync',
                'detect_conflicts' => true
            ]);
        }
    }
}
