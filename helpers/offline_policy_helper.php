<?php
/**
 * Offline Transaction Policy, Monitoring & Stock Conflict Helper
 * - Kebijakan offline dikelola oleh Admin Pusat per tenant_id
 * - Admin Cabang hanya dapat melihat kebijakan & monitoring cabangnya sendiri
 */

if (!function_exists('offline_has_table')) {
    function offline_has_table(mysqli $conn, string $table): bool {
        static $cache = [];
        if (isset($cache[$table])) return $cache[$table];
        $safe = $conn->real_escape_string($table);
        $res = @$conn->query("SHOW TABLES LIKE '{$safe}'");
        $cache[$table] = ($res && $res->num_rows > 0);
        return $cache[$table];
    }
}

if (!function_exists('offline_has_column')) {
    function offline_has_column(mysqli $conn, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;
        if (isset($cache[$key])) return $cache[$key];
        $safeT = $conn->real_escape_string($table);
        $safeC = $conn->real_escape_string($column);
        $res = @$conn->query("SHOW COLUMNS FROM `{$safeT}` LIKE '{$safeC}'");
        $cache[$key] = ($res && $res->num_rows > 0);
        return $cache[$key];
    }
}

if (!function_exists('offline_default_policy')) {
    function offline_default_policy(): array {
        return [
            'offline_enabled' => 1,
            'max_tx_amount' => 2000000.00,
            'max_tx_count' => 50,
            'max_total_amount' => 10000000.00,
            'snapshot_ttl_hours' => 24,
            'max_offline_hours' => 24,
            'stock_conflict_policy' => 'allow_flag_opname',
            'warn_threshold_percent' => 80
        ];
    }
}

if (!function_exists('offline_get_policy')) {
    function offline_get_policy(mysqli $conn, int $tenantId): array {
        $defaults = offline_default_policy();
        if ($tenantId <= 0 || !offline_has_table($conn, 'offline_policies')) {
            return $defaults;
        }
        $stmt = $conn->prepare("SELECT * FROM offline_policies WHERE tenant_id = ? LIMIT 1");
        if (!$stmt) return $defaults;
        $stmt->bind_param('i', $tenantId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return $defaults;
        return [
            'offline_enabled' => (int)($row['offline_enabled'] ?? 1),
            'max_tx_amount' => (float)($row['max_tx_amount'] ?? 2000000),
            'max_tx_count' => (int)($row['max_tx_count'] ?? 50),
            'max_total_amount' => (float)($row['max_total_amount'] ?? 10000000),
            'snapshot_ttl_hours' => max(1, (int)($row['snapshot_ttl_hours'] ?? 24)),
            'max_offline_hours' => max(1, (int)($row['max_offline_hours'] ?? 24)),
            'stock_conflict_policy' => in_array($row['stock_conflict_policy'] ?? '', ['allow_flag_opname', 'pending_review', 'block_if_zero'], true) ? $row['stock_conflict_policy'] : 'allow_flag_opname',
            'warn_threshold_percent' => max(10, min(99, (int)($row['warn_threshold_percent'] ?? 80))),
            'updated_at' => $row['updated_at'] ?? null,
            'updated_by_name' => $row['updated_by_name'] ?? null
        ];
    }
}

if (!function_exists('offline_save_policy')) {
    function offline_save_policy(mysqli $conn, int $tenantId, array $input, ?int $userId, string $userName): array {
        if (!offline_has_table($conn, 'offline_policies')) {
            return ['success' => false, 'message' => 'Tabel offline_policies belum tersedia. Jalankan database/migration_offline_policy.sql terlebih dahulu.'];
        }
        $enabled = !empty($input['offline_enabled']) ? 1 : 0;
        $maxTxAmount = max(0, (float)($input['max_tx_amount'] ?? 2000000));
        $maxTxCount = max(1, (int)($input['max_tx_count'] ?? 50));
        $maxTotalAmount = max(0, (float)($input['max_total_amount'] ?? 10000000));
        $snapTtl = max(1, min(720, (int)($input['snapshot_ttl_hours'] ?? 24)));
        $maxOfflineHrs = max(1, min(720, (int)($input['max_offline_hours'] ?? 24)));
        $conflictPolicy = trim((string)($input['stock_conflict_policy'] ?? 'allow_flag_opname'));
        if (!in_array($conflictPolicy, ['allow_flag_opname', 'pending_review', 'block_if_zero'], true)) {
            $conflictPolicy = 'allow_flag_opname';
        }
        $warnPct = max(10, min(99, (int)($input['warn_threshold_percent'] ?? 80)));

        $stmt = $conn->prepare("
            INSERT INTO offline_policies
                (tenant_id, offline_enabled, max_tx_amount, max_tx_count, max_total_amount, snapshot_ttl_hours, max_offline_hours, stock_conflict_policy, warn_threshold_percent, updated_by, updated_by_name)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                offline_enabled = VALUES(offline_enabled),
                max_tx_amount = VALUES(max_tx_amount),
                max_tx_count = VALUES(max_tx_count),
                max_total_amount = VALUES(max_total_amount),
                snapshot_ttl_hours = VALUES(snapshot_ttl_hours),
                max_offline_hours = VALUES(max_offline_hours),
                stock_conflict_policy = VALUES(stock_conflict_policy),
                warn_threshold_percent = VALUES(warn_threshold_percent),
                updated_by = VALUES(updated_by),
                updated_by_name = VALUES(updated_by_name)
        ");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Gagal menyiapkan query kebijakan offline.'];
        }
        $stmt->bind_param('iididiisiis', $tenantId, $enabled, $maxTxAmount, $maxTxCount, $maxTotalAmount, $snapTtl, $maxOfflineHrs, $conflictPolicy, $warnPct, $userId, $userName);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return ['success' => false, 'message' => 'Gagal menyimpan kebijakan transaksi offline.'];
        }
        return ['success' => true, 'policy' => offline_get_policy($conn, $tenantId), 'message' => 'Pengaturan transaksi offline berhasil disimpan.'];
    }
}

if (!function_exists('offline_get_monitoring_data')) {
    function offline_get_monitoring_data(mysqli $conn, int $tenantId, int $activeStoreId, bool $isPusat, array $filters = []): array {
        if (!offline_has_table($conn, 'penjualan_offline_sync')) {
            return ['summary' => ['total' => 0, 'synced' => 0, 'conflict' => 0, 'pending_review' => 0, 'failed' => 0, 'total_nominal' => 0], 'rows' => []];
        }

        $hasExtCols = offline_has_column($conn, 'penjualan_offline_sync', 'sync_status');
        $where = ["pos.tenant_id = ?"];
        $types = 'i';
        $vals = [$tenantId];

        if (!$isPusat) {
            $where[] = "pos.store_id = ?";
            $types .= 'i';
            $vals[] = $activeStoreId;
        } elseif (!empty($filters['store_id']) && (int)$filters['store_id'] > 0) {
            $where[] = "pos.store_id = ?";
            $types .= 'i';
            $vals[] = (int)$filters['store_id'];
        }

        if (!empty($filters['date_start'])) {
            $where[] = "DATE(COALESCE(pos.offline_created_at, pos.synced_at)) >= ?";
            $types .= 's';
            $vals[] = (string)$filters['date_start'];
        }
        if (!empty($filters['date_end'])) {
            $where[] = "DATE(COALESCE(pos.offline_created_at, pos.synced_at)) <= ?";
            $types .= 's';
            $vals[] = (string)$filters['date_end'];
        }
        if (!empty($filters['kasir'])) {
            $likeK = '%' . trim((string)$filters['kasir']) . '%';
            if ($hasExtCols) {
                $where[] = "(COALESCE(pos.kasir_username, u.nama_pengguna, '') LIKE ?)";
            } else {
                $where[] = "(COALESCE(u.nama_pengguna, '') LIKE ?)";
            }
            $types .= 's';
            $vals[] = $likeK;
        }
        if (!empty($filters['device']) && $hasExtCols) {
            $likeD = '%' . trim((string)$filters['device']) . '%';
            $where[] = "(COALESCE(pos.device_id, '') LIKE ? OR COALESCE(pos.device_name, '') LIKE ?)";
            $types .= 'ss';
            $vals[] = $likeD;
            $vals[] = $likeD;
        }
        if (!empty($filters['status']) && $hasExtCols) {
            $where[] = "pos.sync_status = ?";
            $types .= 's';
            $vals[] = (string)$filters['status'];
        }

        $whereSql = implode(' AND ', $where);
        $sql = "
            SELECT pos.*, COALESCE(s.store_name, CONCAT('Toko #', pos.store_id)) AS store_name,
                   COALESCE(u.nama_pengguna, '-') AS user_nama
            FROM penjualan_offline_sync pos
            LEFT JOIN stores s ON pos.store_id = s.id AND s.tenant_id = pos.tenant_id
            LEFT JOIN pengguna u ON pos.kasir_id = u.id AND u.tenant_id = pos.tenant_id
            WHERE {$whereSql}
            ORDER BY pos.id DESC
            LIMIT 150
        ";
        $stmt = $conn->prepare($sql);
        $rows = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$vals);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $summary = ['total' => 0, 'synced' => 0, 'conflict' => 0, 'pending_review' => 0, 'failed' => 0, 'total_nominal' => 0.0];
        foreach ($rows as &$r) {
            $st = $hasExtCols
                ? (string)($r['sync_status'] ?? 'synced')
                : (((int)($r['needs_stock_opname'] ?? 0) === 1) ? 'synced_stock_conflict' : 'synced');
            $r['effective_status'] = $st;
            $summary['total']++;
            $summary['total_nominal'] += (float)($r['total'] ?? 0);
            if ($st === 'synced_stock_conflict') $summary['conflict']++;
            elseif ($st === 'pending_review') $summary['pending_review']++;
            elseif ($st === 'failed') $summary['failed']++;
            else $summary['synced']++;
        }
        unset($r);

        return ['summary' => $summary, 'rows' => $rows];
    }
}
