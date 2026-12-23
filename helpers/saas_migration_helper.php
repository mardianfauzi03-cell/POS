<?php
/**
 * SaaS & Offline Licensed POS v1 Schema Migration Helper
 * Idempotent & non-destructive: aman dijalankan berulang kali di MySQL 8.0+ maupun MariaDB.
 */

if (!function_exists('saasColumnExists')) {
    function saasColumnExists(mysqli $conn, string $table, string $column): bool {
        $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ss", $table, $column);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = $res && $res->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}

if (!function_exists('saasTableExists')) {
    function saasTableExists(mysqli $conn, string $table): bool {
        $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("s", $table);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = $res && $res->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}

if (!function_exists('saasIndexExists')) {
    function saasIndexExists(mysqli $conn, string $table, string $indexName): bool {
        $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ss", $table, $indexName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = $res && $res->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}

if (!function_exists('ensureSaasV1Schema')) {
    function ensureSaasV1Schema(mysqli $conn): array {
        $log = [];

        // 1. Platform & License Tables
        $ddl = [
            "super_admins" => "CREATE TABLE IF NOT EXISTS `super_admins` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(50) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) NOT NULL,
                `full_name` VARCHAR(100) NOT NULL,
                `email` VARCHAR(150) NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `last_login_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "tenants" => "CREATE TABLE IF NOT EXISTS `tenants` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_code` VARCHAR(50) NOT NULL UNIQUE,
                `business_name` VARCHAR(200) NOT NULL,
                `owner_name` VARCHAR(150) NULL,
                `email` VARCHAR(150) NULL,
                `phone` VARCHAR(30) NULL,
                `deployment_mode` ENUM('online','offline') NOT NULL DEFAULT 'offline',
                `status` ENUM('active','suspended','trial') NOT NULL DEFAULT 'active',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "stores" => "CREATE TABLE IF NOT EXISTS `stores` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `store_code` VARCHAR(50) NOT NULL,
                `store_name` VARCHAR(200) NOT NULL,
                `address` TEXT NULL,
                `phone` VARCHAR(30) NULL,
                `is_pusat` TINYINT(1) NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_tenant_store_code` (`tenant_id`, `store_code`),
                KEY `idx_stores_tenant` (`tenant_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "plans" => "CREATE TABLE IF NOT EXISTS `plans` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `plan_code` VARCHAR(50) NOT NULL UNIQUE,
                `name` VARCHAR(100) NOT NULL,
                `max_stores` INT NOT NULL DEFAULT 1,
                `max_devices` INT NOT NULL DEFAULT 1,
                `default_features_json` TEXT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "tenant_features" => "CREATE TABLE IF NOT EXISTS `tenant_features` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `feature_key` VARCHAR(80) NOT NULL,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `updated_by_superadmin` INT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_tenant_feature` (`tenant_id`, `feature_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "licenses" => "CREATE TABLE IF NOT EXISTS `licenses` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `license_uid` VARCHAR(64) NOT NULL UNIQUE,
                `tenant_id` INT NOT NULL,
                `license_key` VARCHAR(100) NOT NULL UNIQUE,
                `deployment_type` ENUM('online','offline') NOT NULL DEFAULT 'offline',
                `license_type` ENUM('subscription','perpetual') NOT NULL DEFAULT 'subscription',
                `plan_id` INT NULL,
                `max_devices` INT NOT NULL DEFAULT 1,
                `max_stores` INT NOT NULL DEFAULT 1,
                `starts_at` DATE NOT NULL,
                `expires_at` DATE NULL,
                `grace_days` INT NOT NULL DEFAULT 7,
                `status` ENUM('active','grace','expired','revoked','suspended') NOT NULL DEFAULT 'active',
                `signed_payload` LONGTEXT NULL,
                `signature` TEXT NULL,
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_licenses_tenant` (`tenant_id`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "license_activations" => "CREATE TABLE IF NOT EXISTS `license_activations` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `license_id` INT NOT NULL,
                `device_fingerprint` VARCHAR(128) NOT NULL,
                `device_name` VARCHAR(150) NULL,
                `ip_address` VARCHAR(45) NULL,
                `activated_at` DATETIME NOT NULL,
                `last_seen_at` DATETIME NOT NULL,
                `status` ENUM('active','deactivated','transferred') NOT NULL DEFAULT 'active',
                UNIQUE KEY `uq_license_device` (`license_id`, `device_fingerprint`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "license_history" => "CREATE TABLE IF NOT EXISTS `license_history` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `license_id` INT NOT NULL,
                `tenant_id` INT NOT NULL,
                `action` VARCHAR(80) NOT NULL,
                `old_status` VARCHAR(30) NULL,
                `new_status` VARCHAR(30) NULL,
                `notes` TEXT NULL,
                `performed_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_lh_license` (`license_id`),
                KEY `idx_lh_tenant` (`tenant_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "subscription_payments" => "CREATE TABLE IF NOT EXISTS `subscription_payments` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `license_id` INT NULL,
                `payment_type` ENUM('subscription','perpetual','hosting','renewal') NOT NULL DEFAULT 'subscription',
                `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `period_months` INT NOT NULL DEFAULT 1,
                `payment_method` VARCHAR(50) NULL,
                `payment_status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'paid',
                `paid_at` DATETIME NULL,
                `notes` TEXT NULL,
                `recorded_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_sp_tenant` (`tenant_id`, `payment_status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "roles" => "CREATE TABLE IF NOT EXISTS `roles` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `tenant_id` INT NOT NULL,
                `role_name` VARCHAR(80) NOT NULL,
                `is_system_admin` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_tenant_role_name` (`tenant_id`, `role_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "role_permissions" => "CREATE TABLE IF NOT EXISTS `role_permissions` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `role_id` INT NOT NULL,
                `module_key` VARCHAR(80) NOT NULL,
                `can_view` TINYINT(1) NOT NULL DEFAULT 0,
                `can_create` TINYINT(1) NOT NULL DEFAULT 0,
                `can_edit` TINYINT(1) NOT NULL DEFAULT 0,
                `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
                `can_export` TINYINT(1) NOT NULL DEFAULT 0,
                `can_print` TINYINT(1) NOT NULL DEFAULT 0,
                `can_approval` TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY `uq_role_module` (`role_id`, `module_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "platform_audit_logs" => "CREATE TABLE IF NOT EXISTS `platform_audit_logs` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `actor_type` ENUM('super_admin','tenant_admin','system') NOT NULL DEFAULT 'system',
                `actor_id` INT NULL,
                `tenant_id` INT NULL,
                `action` VARCHAR(120) NOT NULL,
                `target_type` VARCHAR(80) NULL,
                `target_id` VARCHAR(80) NULL,
                `details_json` TEXT NULL,
                `ip_address` VARCHAR(45) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_pal_tenant` (`tenant_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];

        foreach ($ddl as $tbl => $sql) {
            if (!$conn->query($sql)) {
                throw new RuntimeException("Gagal membuat tabel $tbl: " . $conn->error);
            }
            $log[] = "Ensured table: $tbl";
        }

        // 2. Seed Default Tenant ID = 1 & Store ID = 1
        $storeName = 'TOKO PUSAT';
        $storeAddr = '';
        $storePhone = '';
        if (saasTableExists($conn, 'pengaturan')) {
            $resSet = $conn->query("SELECT nama_toko, alamat_toko, no_tlp_toko FROM pengaturan ORDER BY id ASC LIMIT 1");
            if ($resSet && $rowSet = $resSet->fetch_assoc()) {
                if (!empty($rowSet['nama_toko'])) $storeName = $rowSet['nama_toko'];
                $storeAddr = (string)($rowSet['alamat_toko'] ?? '');
                $storePhone = (string)($rowSet['no_tlp_toko'] ?? '');
            }
        }

        $stmtTenant = $conn->prepare("INSERT IGNORE INTO `tenants` (`id`, `tenant_code`, `business_name`, `deployment_mode`, `status`) VALUES (1, 'LOCAL-DEFAULT', ?, 'offline', 'active')");
        $stmtTenant->bind_param("s", $storeName);
        $stmtTenant->execute();
        $stmtTenant->close();

        $stmtStore = $conn->prepare("INSERT IGNORE INTO `stores` (`id`, `tenant_id`, `store_code`, `store_name`, `address`, `phone`, `is_pusat`, `is_active`) VALUES (1, 1, 'PUSAT', ?, ?, ?, 1, 1)");
        $stmtStore->bind_param("sss", $storeName, $storeAddr, $storePhone);
        $stmtStore->execute();
        $stmtStore->close();

        // Seed Default Plans
        $plans = [
            ['basic', 'Basic', 1, 2, json_encode(['dashboard','sales','products','kategori','receivables','reports_sales','settings'])],
            ['standard', 'Standard', 1, 5, json_encode(['dashboard','sales','products','kategori','multisatuan','barcode','purchases','receivables','suppliers','expenses','shift','setoran','reports_sales','reports_purchases','reports_stock','settings','users'])],
            ['premium', 'Premium', 5, 20, json_encode(['*'])],
            ['custom', 'Custom', 10, 50, json_encode(['*'])]
        ];
        $stmtPlan = $conn->prepare("INSERT IGNORE INTO `plans` (`plan_code`, `name`, `max_stores`, `max_devices`, `default_features_json`) VALUES (?, ?, ?, ?, ?)");
        foreach ($plans as $p) {
            $stmtPlan->bind_param("ssiis", $p[0], $p[1], $p[2], $p[3], $p[4]);
            $stmtPlan->execute();
        }
        $stmtPlan->close();

        // Seed Default Roles for Tenant 1
        $defaultRoles = [
            ['Admin Toko', 1],
            ['Kasir', 0],
            ['Gudang', 0],
            ['Purchasing', 0],
            ['Supervisor', 0],
            ['Akuntansi', 0]
        ];
        $stmtRole = $conn->prepare("INSERT IGNORE INTO `roles` (`tenant_id`, `role_name`, `is_system_admin`) VALUES (1, ?, ?)");
        foreach ($defaultRoles as $r) {
            $stmtRole->bind_param("si", $r[0], $r[1]);
            $stmtRole->execute();
        }
        $stmtRole->close();

        // 3. Add tenant_id & store_id to all existing business tables
        $businessTables = [
            'android_printer_devices', 'bundle_components', 'bundle_sales_detail', 'discounts',
            'harga_bertingkat', 'kategori', 'kategori_pengeluaran', 'level_pelanggan',
            'log_aktivitas', 'log_harga_bertingkat', 'log_pengurangan_stok', 'pelanggan',
            'pemasok', 'pembayaran_piutang', 'pembelian', 'pengaturan', 'pengeluaran',
            'pengguna', 'pengiriman_antar_toko', 'pengiriman_antar_toko_detail',
            'penjualan', 'penjualan_offline_sync', 'penyesuaian_stok', 'piutang',
            'po_barang', 'po_barang_detail', 'print_jobs', 'print_logs', 'printer_audit_logs',
            'produk', 'produk_batch_expiry', 'produk_satuan', 'retur_pembelian',
            'retur_penjualan', 'riwayat_mutasi_stok', 'satuan', 'setoran_kas',
            'shift_kasir', 'slip_keuangan', 'stok_opname', 'stok_opname_detail',
            'stok_opname_penyesuaian', 'stok_opname_scan_log', 'transaction_cancellations',
            'transaksi_detail', 'user_menu_access'
        ];

        $alteredCols = 0;
        foreach ($businessTables as $tbl) {
            if (!saasTableExists($conn, $tbl)) continue;
            if (!saasColumnExists($conn, $tbl, 'tenant_id')) {
                if (!$conn->query("ALTER TABLE `$tbl` ADD COLUMN `tenant_id` INT NOT NULL DEFAULT 1")) {
                    throw new RuntimeException("Gagal tambah tenant_id di $tbl: " . $conn->error);
                }
                $alteredCols++;
            }
            if (!saasColumnExists($conn, $tbl, 'store_id')) {
                if (!$conn->query("ALTER TABLE `$tbl` ADD COLUMN `store_id` INT NOT NULL DEFAULT 1")) {
                    throw new RuntimeException("Gagal tambah store_id di $tbl: " . $conn->error);
                }
                $alteredCols++;
            }
        }
        $log[] = "Added tenant_id/store_id columns: $alteredCols";

        // 4. Extra columns on pengguna & pengiriman_antar_toko
        if (saasTableExists($conn, 'pengguna')) {
            if (!saasColumnExists($conn, 'pengguna', 'role_id')) {
                $conn->query("ALTER TABLE `pengguna` ADD COLUMN `role_id` INT NULL AFTER `peran`");
            }
            if (!saasColumnExists($conn, 'pengguna', 'default_store_id')) {
                $conn->query("ALTER TABLE `pengguna` ADD COLUMN `default_store_id` INT NOT NULL DEFAULT 1 AFTER `role_id`");
            }
            if (!saasColumnExists($conn, 'pengguna', 'is_active')) {
                $conn->query("ALTER TABLE `pengguna` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `default_store_id`");
            }
        }
        if (saasTableExists($conn, 'pengiriman_antar_toko')) {
            if (!saasColumnExists($conn, 'pengiriman_antar_toko', 'source_store_id')) {
                $conn->query("ALTER TABLE `pengiriman_antar_toko` ADD COLUMN `source_store_id` INT NULL AFTER `store_id`");
            }
            if (!saasColumnExists($conn, 'pengiriman_antar_toko', 'target_store_id')) {
                $conn->query("ALTER TABLE `pengiriman_antar_toko` ADD COLUMN `target_store_id` INT NULL AFTER `source_store_id`");
            }
        }

        // 5. Convert global / tenant-only UNIQUE keys to per-tenant + per-store composite UNIQUE keys
        $uniqueConversions = [
            ['pengguna', ['nama_pengguna'], 'uq_pengguna_tenant_user', '`tenant_id`, `nama_pengguna`'],
            ['produk', ['kode', 'uq_produk_tenant_kode'], 'uq_produk_tenant_store_kode', '`tenant_id`, `store_id`, `kode`'],
            ['produk', ['kode_bar', 'uq_produk_tenant_barcode'], 'uq_produk_tenant_store_barcode', '`tenant_id`, `store_id`, `kode_bar`'],
            ['pelanggan', ['kode', 'uq_pelanggan_tenant_kode'], 'uq_pelanggan_tenant_store_kode', '`tenant_id`, `store_id`, `kode`'],
            ['kategori', ['nama', 'uq_kategori_tenant_nama'], 'uq_kategori_tenant_store_nama', '`tenant_id`, `store_id`, `nama`'],
            ['kategori_pengeluaran', ['nama', 'uq_kat_pengeluaran_tenant_nama'], 'uq_kat_pengeluaran_tenant_store_nama', '`tenant_id`, `store_id`, `nama`'],
            ['level_pelanggan', ['kode', 'uq_level_pelanggan_tenant_kode'], 'uq_level_pelanggan_tenant_store_kode', '`tenant_id`, `store_id`, `kode`'],
            ['satuan', ['nama_satuan', 'uq_satuan_tenant_nama'], 'uq_satuan_tenant_store_nama', '`tenant_id`, `store_id`, `nama_satuan`'],
            ['pengiriman_antar_toko', ['nomor_pengiriman'], 'uq_pengiriman_tenant_nomor', '`tenant_id`, `nomor_pengiriman`'],
            ['penjualan_offline_sync', ['uniq_client_tx_id'], 'uq_offline_sync_tenant_tx', '`tenant_id`, `client_tx_id`'],
            ['pengeluaran', ['expense_number'], 'uq_pengeluaran_tenant_store_no', '`tenant_id`, `store_id`, `nomor_pengeluaran`'],
            ['piutang', ['nomor_faktur'], 'uq_piutang_tenant_store_no', '`tenant_id`, `store_id`, `nomor_faktur`'],
            ['po_barang', ['nomor_po'], 'uq_po_tenant_store_no', '`tenant_id`, `store_id`, `nomor_po`'],
            ['retur_pembelian', ['nomor_retur'], 'uq_ret_beli_tenant_store_no', '`tenant_id`, `store_id`, `nomor_retur`'],
            ['retur_penjualan', ['nomor_retur'], 'uq_ret_jual_tenant_store_no', '`tenant_id`, `store_id`, `nomor_retur`'],
            ['setoran_kas', ['nomor_setoran'], 'uq_setoran_tenant_store_no', '`tenant_id`, `store_id`, `nomor_setoran`'],
            ['shift_kasir', ['shift_number'], 'uq_shift_tenant_store_no', '`tenant_id`, `store_id`, `shift_number`'],
            ['slip_keuangan', ['nomor_slip'], 'uq_slip_tenant_store_no', '`tenant_id`, `store_id`, `nomor_slip`'],
            ['stok_opname', ['nomor_opname'], 'uq_opname_tenant_store_no', '`tenant_id`, `store_id`, `nomor_opname`']
        ];

        $convertedIdx = 0;
        foreach ($uniqueConversions as [$tbl, $oldIdxList, $newIdx, $cols]) {
            if (!saasTableExists($conn, $tbl)) continue;
            if (!saasIndexExists($conn, $tbl, $newIdx)) {
                if (!$conn->query("ALTER TABLE `$tbl` ADD UNIQUE KEY `$newIdx` ($cols)")) {
                    throw new RuntimeException("Gagal tambah unique index $newIdx di $tbl: " . $conn->error);
                }
                $convertedIdx++;
            }
            foreach ((array)$oldIdxList as $oldIdx) {
                if ($oldIdx !== $newIdx && saasIndexExists($conn, $tbl, $oldIdx)) {
                    if (!$conn->query("ALTER TABLE `$tbl` DROP INDEX `$oldIdx`")) {
                        throw new RuntimeException("Gagal hapus old unique index $oldIdx di $tbl: " . $conn->error);
                    }
                }
            }
        }
        $log[] = "Converted global/tenant unique indexes to store-scoped: $convertedIdx";

        // 6. Add composite (tenant_id, store_id) lookup indexes on high-traffic & master tables
        $lookupTables = [
            'penjualan', 'transaksi_detail', 'pembelian', 'po_barang',
            'pengiriman_antar_toko', 'produk', 'kategori', 'satuan', 'produk_satuan',
            'pemasok', 'pelanggan', 'level_pelanggan', 'harga_bertingkat', 'log_harga_bertingkat', 'discounts',
            'retur_penjualan', 'retur_pembelian', 'penyesuaian_stok', 'piutang',
            'pengeluaran', 'shift_kasir', 'log_aktivitas', 'print_jobs'
        ];
        $addedLookup = 0;
        foreach ($lookupTables as $tbl) {
            if (!saasTableExists($conn, $tbl)) continue;
            $idxName = 'idx_' . $tbl . '_tenant_store';
            if (!saasIndexExists($conn, $tbl, $idxName)) {
                $conn->query("ALTER TABLE `$tbl` ADD INDEX `$idxName` (`tenant_id`, `store_id`)");
                $addedLookup++;
            }
        }
        $log[] = "Added composite tenant/store lookup indexes: $addedLookup";

        return $log;
    }
}
