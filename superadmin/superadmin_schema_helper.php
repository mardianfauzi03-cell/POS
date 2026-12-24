<?php
/**
 * Super Admin Management Schema & Operational Audit Helper
 * Menambahkan dukungan arsip tenant/toko/lisensi & blocklist lisensi yang dicabut/dihapus.
 */

if (!function_exists('saColumnExists')) {
    function saColumnExists(mysqli $conn, string $table, string $column): bool {
        $t = $conn->real_escape_string($table);
        $c = $conn->real_escape_string($column);
        $res = @$conn->query("SHOW COLUMNS FROM `$t` LIKE '$c'");
        return $res && $res->num_rows > 0;
    }
}

if (!function_exists('saTableExists')) {
    function saTableExists(mysqli $conn, string $table): bool {
        $t = $conn->real_escape_string($table);
        $res = @$conn->query("SHOW TABLES LIKE '$t'");
        return $res && $res->num_rows > 0;
    }
}

if (!function_exists('ensureSuperAdminManagementSchema')) {
    function ensureSuperAdminManagementSchema(mysqli $conn): void {
        if (!$conn || $conn->connect_error) return;

        if (saTableExists($conn, 'tenants')) {
            if (!saColumnExists($conn, 'tenants', 'is_archived')) {
                @$conn->query("ALTER TABLE `tenants` ADD COLUMN `is_archived` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`");
            }
            if (!saColumnExists($conn, 'tenants', 'archived_at')) {
                @$conn->query("ALTER TABLE `tenants` ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `is_archived`");
            }
            if (!saColumnExists($conn, 'tenants', 'session_version')) {
                @$conn->query("ALTER TABLE `tenants` ADD COLUMN `session_version` INT NOT NULL DEFAULT 1 AFTER `archived_at`");
            }
        }

        if (saTableExists($conn, 'stores')) {
            if (!saColumnExists($conn, 'stores', 'is_archived')) {
                @$conn->query("ALTER TABLE `stores` ADD COLUMN `is_archived` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`");
            }
            if (!saColumnExists($conn, 'stores', 'archived_at')) {
                @$conn->query("ALTER TABLE `stores` ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `is_archived`");
            }
        }

        if (saTableExists($conn, 'licenses')) {
            if (!saColumnExists($conn, 'licenses', 'is_archived')) {
                @$conn->query("ALTER TABLE `licenses` ADD COLUMN `is_archived` TINYINT(1) NOT NULL DEFAULT 0 AFTER `notes`");
            }
            if (!saColumnExists($conn, 'licenses', 'archived_at')) {
                @$conn->query("ALTER TABLE `licenses` ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `is_archived`");
            }
            if (!saColumnExists($conn, 'licenses', 'archived_by')) {
                @$conn->query("ALTER TABLE `licenses` ADD COLUMN `archived_by` INT NULL DEFAULT NULL AFTER `archived_at`");
            }
        }

        @$conn->query("CREATE TABLE IF NOT EXISTS `revoked_license_blocklist` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `license_uid` VARCHAR(64) NOT NULL,
            `license_key` VARCHAR(100) NOT NULL,
            `tenant_id` INT NULL DEFAULT NULL,
            `reason` VARCHAR(255) NULL DEFAULT NULL,
            `blocked_by` INT NULL DEFAULT NULL,
            `blocked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_revoked_uid` (`license_uid`),
            INDEX `idx_revoked_key` (`license_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

if (!function_exists('blocklistLicenseRecord')) {
    function blocklistLicenseRecord(mysqli $conn, string $uid, string $key, ?int $tenantId, string $reason, ?int $adminId): void {
        if ($uid === '' && $key === '') return;
        $stmt = @$conn->prepare("INSERT INTO revoked_license_blocklist (license_uid, license_key, tenant_id, reason, blocked_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE reason = VALUES(reason), blocked_by = VALUES(blocked_by), blocked_at = CURRENT_TIMESTAMP");
        if ($stmt) {
            $stmt->bind_param("ssisi", $uid, $key, $tenantId, $reason, $adminId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('getStoreOperationalCounts')) {
    function getStoreOperationalCounts(mysqli $conn, int $tenantId, int $storeId): array {
        $tables = [
            'produk' => 'Produk',
            'kategori' => 'Kategori',
            'satuan' => 'Satuan',
            'pelanggan' => 'Pelanggan',
            'pemasok' => 'Pemasok',
            'penjualan' => 'Penjualan',
            'pembelian' => 'Pembelian',
            'po_barang' => 'PO Barang',
            'pengiriman_antar_toko' => 'Pengiriman Antar Toko',
            'retur_penjualan' => 'Retur Penjualan',
            'retur_pembelian' => 'Retur Pembelian',
            'piutang' => 'Piutang',
            'pengeluaran' => 'Pengeluaran',
            'stok_opname' => 'Stok Opname',
            'shift_kasir' => 'Shift Kasir',
        ];
        $counts = [];
        $total = 0;
        foreach ($tables as $tbl => $label) {
            if (!saTableExists($conn, $tbl)) continue;
            $st = @$conn->prepare("SELECT COUNT(*) AS cnt FROM `$tbl` WHERE tenant_id = ? AND store_id = ?");
            $c = 0;
            if ($st) {
                $st->bind_param("ii", $tenantId, $storeId);
                $st->execute();
                $r = $st->get_result()->fetch_assoc();
                $c = (int)($r['cnt'] ?? 0);
                $st->close();
            }
            $counts[$tbl] = ['label' => $label, 'count' => $c];
            $total += $c;
        }
        return ['total' => $total, 'details' => $counts];
    }
}

if (!function_exists('getTenantOperationalSummary')) {
    function getTenantOperationalSummary(mysqli $conn, int $tenantId): array {
        $tables = [
            'produk' => 'Produk',
            'penjualan' => 'Penjualan',
            'pembelian' => 'Pembelian',
            'po_barang' => 'PO Barang',
            'pengiriman_antar_toko' => 'Pengiriman',
            'retur_penjualan' => 'Retur Jual',
            'retur_pembelian' => 'Retur Beli',
            'piutang' => 'Piutang',
            'pengeluaran' => 'Pengeluaran',
            'pelanggan' => 'Pelanggan',
            'pemasok' => 'Pemasok',
        ];
        $counts = [];
        $total = 0;
        foreach ($tables as $tbl => $label) {
            if (!saTableExists($conn, $tbl)) continue;
            $st = @$conn->prepare("SELECT COUNT(*) AS cnt FROM `$tbl` WHERE tenant_id = ?");
            $c = 0;
            if ($st) {
                $st->bind_param("i", $tenantId);
                $st->execute();
                $r = $st->get_result()->fetch_assoc();
                $c = (int)($r['cnt'] ?? 0);
                $st->close();
            }
            $counts[$tbl] = ['label' => $label, 'count' => $c];
            $total += $c;
        }
        return ['total' => $total, 'details' => $counts];
    }
}
