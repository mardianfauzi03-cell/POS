<?php
/**
 * Multi-Batch Product Expiry Helper
 * - Supports multiple expiry batches per product without overwriting older stock dates.
 * - FEFO (First Expired, First Out) deduction on sales (best-effort, never blocks sales).
 * - Safe reversal on purchase/sale cancellation.
 */

require_once __DIR__ . '/tenant_helper.php';

if (!function_exists('ensureExpiryBatchSchema')) {
    function ensureExpiryBatchSchema($conn) {
        static $done = null;
        if ($done !== null) return $done;

        try {
            $conn->query("CREATE TABLE IF NOT EXISTS `produk_batch_expiry` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `store_id` INT NOT NULL,
                `produk_id` INT NOT NULL,
                `sumber_transaksi` VARCHAR(30) NOT NULL DEFAULT 'pembelian',
                `referensi_nomor` VARCHAR(100) NULL DEFAULT NULL,
                `expired_date` DATE NOT NULL,
                `qty_awal_base` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `qty_sisa_base` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `catatan` VARCHAR(255) NULL DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_pbe_scope_prod_status_ed` (`tenant_id`, `store_id`, `produk_id`, `status`, `expired_date`),
                INDEX `idx_pbe_prod_status_ed` (`produk_id`, `status`, `expired_date`),
                INDEX `idx_pbe_ref` (`referensi_nomor`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $colEd = $conn->query("SHOW COLUMNS FROM pembelian LIKE 'expired_date'");
            if ($colEd && $colEd->num_rows === 0) {
                $conn->query("ALTER TABLE pembelian ADD COLUMN expired_date DATE NULL DEFAULT NULL AFTER notes");
            }
            $done = true;
            return true;
        } catch (Throwable $e) {
            error_log('ensureExpiryBatchSchema error: ' . $e->getMessage());
            $done = false;
            return false;
        }
    }
}

if (!function_exists('normalizeExpiryDate')) {
    function normalizeExpiryDate($raw) {
        $s = trim((string)$raw);
        if ($s === '') return null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            $parts = explode('-', $s);
            if (checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                return $s;
            }
        }
        return null;
    }
}

if (!function_exists('classifyExpiryStatus')) {
    function classifyExpiryStatus($expiredDate, $nearDays = 30) {
        $norm = normalizeExpiryDate($expiredDate);
        if ($norm === null) {
            return ['slug' => 'none', 'label' => '-', 'days_left' => null];
        }
        $todayTs = strtotime(date('Y-m-d'));
        $edTs = strtotime($norm);
        $daysLeft = (int)round(($edTs - $todayTs) / 86400);

        if ($daysLeft < 0) {
            return ['slug' => 'expired', 'label' => 'Kedaluwarsa', 'days_left' => $daysLeft];
        }
        if ($daysLeft <= $nearDays) {
            return ['slug' => 'near_expiry', 'label' => 'Mendekati ED (' . $daysLeft . ' hr)', 'days_left' => $daysLeft];
        }
        return ['slug' => 'safe', 'label' => 'Aman (' . $daysLeft . ' hr)', 'days_left' => $daysLeft];
    }
}

if (!function_exists('addProductExpiryBatch')) {
    function addProductExpiryBatch($conn, $produkId, $expiredDate, $qtyBase, $source = 'pembelian', $refNo = '', $notes = '') {
        $pid = (int)$produkId;
        $normDate = normalizeExpiryDate($expiredDate);
        $qty = (float)$qtyBase;
        if ($pid <= 0 || $normDate === null || $qty <= 0) {
            return false;
        }
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            error_log("addProductExpiryBatch rejected: invalid tenant/store context (tenant_id=$tenantId, store_id=$storeId)");
            return false;
        }
        if (!ensureExpiryBatchSchema($conn)) {
            return false;
        }
        try {
            $chkProd = $conn->prepare("SELECT id FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if (!$chkProd) return false;
            $chkProd->bind_param('iii', $pid, $tenantId, $storeId);
            $chkProd->execute();
            $prodOk = $chkProd->get_result()->num_rows > 0;
            $chkProd->close();
            if (!$prodOk) {
                error_log("addProductExpiryBatch rejected: product $pid not in tenant=$tenantId store=$storeId");
                return false;
            }

            $stmt = $conn->prepare("INSERT INTO produk_batch_expiry (tenant_id, store_id, produk_id, sumber_transaksi, referensi_nomor, expired_date, qty_awal_base, qty_sisa_base, status, catatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)");
            if (!$stmt) return false;
            $src = substr(trim((string)$source), 0, 30) ?: 'manual';
            $ref = trim((string)$refNo) !== '' ? substr(trim((string)$refNo), 0, 100) : null;
            $cat = trim((string)$notes) !== '' ? substr(trim((string)$notes), 0, 255) : null;
            $stmt->bind_param('iiisssdds', $tenantId, $storeId, $pid, $src, $ref, $normDate, $qty, $qty, $cat);
            $ok = $stmt->execute();
            if (!$ok) {
                error_log('addProductExpiryBatch execute error: ' . $stmt->error);
            }
            $stmt->close();
            return $ok;
        } catch (Throwable $e) {
            error_log('addProductExpiryBatch error: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('deductProductExpiryFefo')) {
    function deductProductExpiryFefo($conn, $produkId, $qtyBase) {
        $pid = (int)$produkId;
        $rem = (float)$qtyBase;
        if ($pid <= 0 || $rem <= 0) return true;
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) return true;
        if (!ensureExpiryBatchSchema($conn)) return true;

        try {
            $stmt = $conn->prepare("SELECT id, qty_sisa_base FROM produk_batch_expiry WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND status = 'active' AND qty_sisa_base > 0 ORDER BY expired_date ASC, id ASC");
        if (!$stmt) return true;
        $stmt->bind_param('iii', $tenantId, $storeId, $pid);
        $stmt->execute();
        $res = $stmt->get_result();
        $batches = [];
        while ($row = $res->fetch_assoc()) {
            $batches[] = $row;
        }
        $stmt->close();

        if (empty($batches)) return true;

        $upd = $conn->prepare("UPDATE produk_batch_expiry SET qty_sisa_base = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
        if (!$upd) return true;
        foreach ($batches as $b) {
            if ($rem <= 0.0001) break;
            $avail = (float)$b['qty_sisa_base'];
            $take = min($avail, $rem);
            $newSisa = max(0.0, round($avail - $take, 3));
            $bid = (int)$b['id'];
            $upd->bind_param('diii', $newSisa, $bid, $tenantId, $storeId);
            $upd->execute();
            $rem = round($rem - $take, 3);
        }
            $upd->close();
            return true;
        } catch (Throwable $e) {
            error_log('deductProductExpiryFefo error: ' . $e->getMessage());
            return true;
        }
    }
}

if (!function_exists('restoreProductExpiryFefo')) {
    function restoreProductExpiryFefo($conn, $produkId, $qtyBase) {
        $pid = (int)$produkId;
        $rem = (float)$qtyBase;
        if ($pid <= 0 || $rem <= 0) return true;
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) return true;
        if (!ensureExpiryBatchSchema($conn)) return true;

        try {
            $stmt = $conn->prepare("SELECT id, qty_awal_base, qty_sisa_base FROM produk_batch_expiry WHERE tenant_id = ? AND store_id = ? AND produk_id = ? AND status = 'active' AND qty_sisa_base < qty_awal_base ORDER BY expired_date DESC, id DESC");
        if (!$stmt) return true;
        $stmt->bind_param('iii', $tenantId, $storeId, $pid);
        $stmt->execute();
        $res = $stmt->get_result();
        $batches = [];
        while ($row = $res->fetch_assoc()) {
            $batches[] = $row;
        }
        $stmt->close();

        if (empty($batches)) return true;

        $upd = $conn->prepare("UPDATE produk_batch_expiry SET qty_sisa_base = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
        if (!$upd) return true;
        foreach ($batches as $b) {
            if ($rem <= 0.0001) break;
            $awal = (float)$b['qty_awal_base'];
            $sisa = (float)$b['qty_sisa_base'];
            $room = max(0.0, $awal - $sisa);
            if ($room <= 0) continue;
            $give = min($room, $rem);
            $newSisa = round($sisa + $give, 3);
            $bid = (int)$b['id'];
            $upd->bind_param('diii', $newSisa, $bid, $tenantId, $storeId);
            $upd->execute();
            $rem = round($rem - $give, 3);
        }
            $upd->close();
            return true;
        } catch (Throwable $e) {
            error_log('restoreProductExpiryFefo error: ' . $e->getMessage());
            return true;
        }
    }
}

if (!function_exists('cancelPurchaseExpiryBatches')) {
    function cancelPurchaseExpiryBatches($conn, $nomorPembelian) {
        $ref = trim((string)$nomorPembelian);
        if ($ref === '') return true;
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) return true;
        if (!ensureExpiryBatchSchema($conn)) return true;
        try {
            $stmt = $conn->prepare("UPDATE produk_batch_expiry SET status = 'cancelled', qty_sisa_base = 0 WHERE tenant_id = ? AND store_id = ? AND sumber_transaksi = 'pembelian' AND referensi_nomor = ?");
            if ($stmt) {
                $stmt->bind_param('iis', $tenantId, $storeId, $ref);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log('cancelPurchaseExpiryBatches error: ' . $e->getMessage());
        }
        return true;
    }
}

if (!function_exists('getBatchExpirySummariesForProducts')) {
    function getBatchExpirySummariesForProducts($conn, $productIds) {
        if (empty($productIds)) return [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), fn($x) => $x > 0)));
        if (empty($ids)) return [];
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) return [];

        try {
            $chk = $conn->query("SHOW TABLES LIKE 'produk_batch_expiry'");
            if (!$chk || $chk->num_rows === 0) return [];

            $inList = implode(',', $ids);
            $sql = "SELECT id, produk_id, sumber_transaksi, referensi_nomor, expired_date, qty_awal_base, qty_sisa_base
                    FROM produk_batch_expiry
                    WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND produk_id IN ({$inList}) AND status = 'active' AND qty_sisa_base > 0
                    ORDER BY produk_id ASC, expired_date ASC, id ASC";
            $res = $conn->query($sql);
            $map = [];
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $pid = (int)$r['produk_id'];
                    if (!isset($map[$pid])) {
                        $cls = classifyExpiryStatus($r['expired_date']);
                        $map[$pid] = [
                            'nearest_expired_date' => $r['expired_date'],
                            'status_slug' => $cls['slug'],
                            'status_label' => $cls['label'],
                            'days_left' => $cls['days_left'],
                            'batch_count' => 0,
                            'batches' => []
                        ];
                    }
                    $map[$pid]['batch_count']++;
                    $bCls = classifyExpiryStatus($r['expired_date']);
                    $map[$pid]['batches'][] = [
                        'id' => (int)$r['id'],
                        'sumber_transaksi' => $r['sumber_transaksi'],
                        'referensi_nomor' => $r['referensi_nomor'] ?? '',
                        'expired_date' => $r['expired_date'],
                        'qty_awal_base' => (float)$r['qty_awal_base'],
                        'qty_sisa_base' => (float)$r['qty_sisa_base'],
                        'status_slug' => $bCls['slug'],
                        'status_label' => $bCls['label']
                    ];
                }
            }
            return $map;
        } catch (Throwable $e) {
            error_log('getBatchExpirySummariesForProducts error: ' . $e->getMessage());
            return [];
        }
    }
}
