<?php
/**
 * Feature Migration Helper (Tax, Product Bundles, Mobile Auto-Print Jobs)
 * Safely applies non-destructive, idempotent schema checks on first request.
 */

if (!function_exists('ensureTaxBundlePrintSchema')) {
    function ensureTaxBundlePrintSchema($conn) {
        static $checked = false;
        if ($checked || !$conn) {
            return;
        }
        $checked = true;

        $addColumnIfMissing = function ($table, $column, $definition) use ($conn) {
            $res = @$conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($column) . "'");
            if ($res && $res->num_rows === 0) {
                @$conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        };

        // 1. Tax columns on pengaturan
        $addColumnIfMissing('pengaturan', 'pajak_pembelian_aktif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('pengaturan', 'pajak_pembelian_persen', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('pengaturan', 'pajak_pembelian_inklusif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('pengaturan', 'pajak_penjualan_aktif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('pengaturan', 'pajak_penjualan_persen', 'DECIMAL(5,2) NOT NULL DEFAULT 11.00');
        $addColumnIfMissing('pengaturan', 'pajak_penjualan_inklusif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('pengaturan', 'allow_negative_stock', 'TINYINT(1) NOT NULL DEFAULT 0');

        // Print mobile settings on pengaturan
        $addColumnIfMissing('pengaturan', 'print_mode', "ENUM('auto','manual') NOT NULL DEFAULT 'auto'");
        $addColumnIfMissing('pengaturan', 'print_copies', 'TINYINT UNSIGNED NOT NULL DEFAULT 1');
        $addColumnIfMissing('pengaturan', 'print_after_sale', 'TINYINT(1) NOT NULL DEFAULT 1');
        $addColumnIfMissing('pengaturan', 'android_print_strategy', "ENUM('server_bridge','android_bluetooth','android_bridge','lan_tcp','browser_fallback') NOT NULL DEFAULT 'server_bridge'");
        $stratRes = @$conn->query("SHOW COLUMNS FROM `pengaturan` LIKE 'android_print_strategy'");
        if ($stratRes && ($stratCol = $stratRes->fetch_assoc())) {
            if (strpos((string)($stratCol['Type'] ?? ''), 'android_bluetooth') === false) {
                @$conn->query("ALTER TABLE `pengaturan` MODIFY COLUMN `android_print_strategy` ENUM('server_bridge','android_bluetooth','android_bridge','lan_tcp','browser_fallback') NOT NULL DEFAULT 'server_bridge'");
            }
        }
        $addColumnIfMissing('pengaturan', 'android_bridge_url', "VARCHAR(255) NOT NULL DEFAULT ''");
        $addColumnIfMissing('pengaturan', 'lan_printer_ip', "VARCHAR(64) NOT NULL DEFAULT ''");
        $addColumnIfMissing('pengaturan', 'lan_printer_port', 'INT NOT NULL DEFAULT 9100');
        $addColumnIfMissing('pengaturan', 'print_api_token', 'VARCHAR(64) NULL DEFAULT NULL');

        // Ensure print_api_token exists on every store settings row
        $tokRes = @$conn->query("SELECT id FROM pengaturan WHERE print_api_token IS NULL OR print_api_token = ''");
        if ($tokRes) {
            $stmt = $conn->prepare("UPDATE pengaturan SET print_api_token = ? WHERE id = ?");
            if ($stmt) {
                while ($tokRow = $tokRes->fetch_assoc()) {
                    $rowId = (int)$tokRow['id'];
                    $token = bin2hex(random_bytes(16));
                    $stmt->bind_param('si', $token, $rowId);
                    $stmt->execute();
                }
                $stmt->close();
            }
        }

        // 2. kategori tax override
        $addColumnIfMissing('kategori', 'pajak_penjualan_mode', "ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit'");
        $addColumnIfMissing('kategori', 'pajak_penjualan_persen', 'DECIMAL(5,2) NULL DEFAULT NULL');

        // 3. produk tax + bundle columns
        $addColumnIfMissing('produk', 'pajak_pembelian_mode', "ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit'");
        $addColumnIfMissing('produk', 'pajak_pembelian_persen', 'DECIMAL(5,2) NULL DEFAULT NULL');
        $addColumnIfMissing('produk', 'harga_beli_inklusif_pajak', 'TINYINT(1) NULL DEFAULT NULL');
        $addColumnIfMissing('produk', 'harga_modal_sebelum_pajak', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'nominal_pajak_modal', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'harga_modal_setelah_pajak', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'pajak_penjualan_mode', "ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit'");
        $addColumnIfMissing('produk', 'pajak_penjualan_persen', 'DECIMAL(5,2) NULL DEFAULT NULL');

        $addColumnIfMissing('produk', 'is_bundle', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('produk', 'bundle_harga_normal', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'bundle_diskon_nominal', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'bundle_diskon_persen', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('produk', 'bundle_tgl_mulai', 'DATE NULL DEFAULT NULL');
        $addColumnIfMissing('produk', 'bundle_tgl_berakhir', 'DATE NULL DEFAULT NULL');
        $addColumnIfMissing('produk', 'bundle_foto', 'VARCHAR(255) NULL DEFAULT NULL');

        // 4. pembelian tax snapshot
        $addColumnIfMissing('pembelian', 'harga_sebelum_pajak', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('pembelian', 'pajak_persen', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('pembelian', 'pajak_nominal', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('pembelian', 'pajak_inklusif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('pembelian', 'harga_setelah_pajak', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');

        // 5. penjualan & transaksi_detail tax + bundle snapshot
        $addColumnIfMissing('penjualan', 'dpp_total', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('penjualan', 'pajak_persen_summary', 'VARCHAR(100) NULL DEFAULT NULL');
        $addColumnIfMissing('penjualan', 'pajak_status_inklusif', "VARCHAR(20) NOT NULL DEFAULT 'none'");

        $addColumnIfMissing('transaksi_detail', 'pajak_mode', "VARCHAR(20) NOT NULL DEFAULT 'none'");
        $addColumnIfMissing('transaksi_detail', 'pajak_persen', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('transaksi_detail', 'pajak_inklusif', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('transaksi_detail', 'dpp', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('transaksi_detail', 'pajak_nominal', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('transaksi_detail', 'total_incl_pajak', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00');
        $addColumnIfMissing('transaksi_detail', 'is_bundle', 'TINYINT(1) NOT NULL DEFAULT 0');

        // 6. retur_penjualan bundle & conversion columns
        $addColumnIfMissing('retur_penjualan', 'is_bundle', 'TINYINT(1) NOT NULL DEFAULT 0');
        $addColumnIfMissing('retur_penjualan', 'retur_mode', "VARCHAR(20) NOT NULL DEFAULT 'regular'");
        $addColumnIfMissing('retur_penjualan', 'konversi_satuan', 'DECIMAL(10,3) NOT NULL DEFAULT 1.000');
        $addColumnIfMissing('retur_penjualan', 'komponen_produk_id', 'INT NULL DEFAULT NULL');

        // 7. Tables: bundle_components, bundle_sales_detail, print_jobs
        @$conn->query("CREATE TABLE IF NOT EXISTS `bundle_components` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `bundle_product_id` INT NOT NULL,
            `component_product_id` INT NOT NULL,
            `quantity` DECIMAL(15,3) NOT NULL DEFAULT 1.000,
            `satuan_id` INT NULL DEFAULT NULL,
            `satuan_nama` VARCHAR(50) NOT NULL DEFAULT 'pcs',
            `konversi` DECIMAL(10,3) NOT NULL DEFAULT 1.000,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_bundle_component` (`bundle_product_id`, `component_product_id`),
            KEY `idx_bc_component` (`component_product_id`),
            CONSTRAINT `fk_bc_bundle` FOREIGN KEY (`bundle_product_id`) REFERENCES `produk`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_bc_component` FOREIGN KEY (`component_product_id`) REFERENCES `produk`(`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @$conn->query("CREATE TABLE IF NOT EXISTS `bundle_sales_detail` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `nomor_struk` VARCHAR(30) NOT NULL,
            `transaksi_detail_id` INT NULL DEFAULT NULL,
            `bundle_product_id` INT NOT NULL,
            `component_product_id` INT NOT NULL,
            `bundle_qty` INT NOT NULL DEFAULT 1,
            `quantity_per_bundle` DECIMAL(15,3) NOT NULL,
            `satuan_digunakan` VARCHAR(50) NOT NULL DEFAULT 'pcs',
            `konversi` DECIMAL(10,3) NOT NULL DEFAULT 1.000,
            `quantity_sold` DECIMAL(15,3) NOT NULL,
            `harga_modal_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `harga_jual_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `returned_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_bsd_struk` (`nomor_struk`),
            KEY `idx_bsd_td` (`transaksi_detail_id`),
            KEY `idx_bsd_bundle` (`bundle_product_id`),
            KEY `idx_bsd_comp` (`component_product_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @$conn->query("CREATE TABLE IF NOT EXISTS `print_jobs` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `tenant_id` INT NOT NULL,
            `store_id` INT NOT NULL,
            `job_uid` VARCHAR(64) NOT NULL UNIQUE,
            `nomor_struk` VARCHAR(64) NOT NULL DEFAULT '',
            `job_type` VARCHAR(30) NOT NULL DEFAULT 'receipt',
            `status` ENUM('queued','processing','success','failed','uncertain') NOT NULL DEFAULT 'queued',
            `target_mode` VARCHAR(30) NOT NULL DEFAULT 'server_spooler',
            `printer_name` VARCHAR(255) NULL DEFAULT NULL,
            `printer_address` VARCHAR(64) NULL DEFAULT NULL,
            `printer_protocol` VARCHAR(30) NULL DEFAULT NULL,
            `paper_width` VARCHAR(10) NOT NULL DEFAULT '58',
            `copies` TINYINT UNSIGNED NOT NULL DEFAULT 1,
            `payload_html` MEDIUMTEXT NULL,
            `payload_escpos` MEDIUMTEXT NULL,
            `retry_count` INT NOT NULL DEFAULT 0,
            `attempt_count` INT NOT NULL DEFAULT 0,
            `is_reprint` TINYINT(1) NOT NULL DEFAULT 0,
            `requested_by` INT NULL DEFAULT NULL,
            `requested_username` VARCHAR(100) NULL DEFAULT NULL,
            `client_device` VARCHAR(50) NULL DEFAULT NULL,
            `device_id` BIGINT NULL DEFAULT NULL,
            `device_uid` VARCHAR(64) NULL DEFAULT NULL,
            `lease_token` VARCHAR(64) NULL DEFAULT NULL,
            `leased_until` DATETIME NULL DEFAULT NULL,
            `error_message` TEXT NULL,
            `uncertain_reason` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `completed_at` DATETIME NULL DEFAULT NULL,
            KEY `idx_pj_tenant_store` (`tenant_id`, `store_id`),
            KEY `idx_pj_struk_type` (`nomor_struk`, `job_type`),
            KEY `idx_pj_status_created` (`status`, `created_at`),
            KEY `idx_pj_device_status` (`device_id`, `status`, `leased_until`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Upgrade existing print_jobs safely if table pre-existed
        $pjStatusRes = @$conn->query("SHOW COLUMNS FROM `print_jobs` LIKE 'status'");
        if ($pjStatusRes && ($pjStatusCol = $pjStatusRes->fetch_assoc())) {
            if (strpos((string)($pjStatusCol['Type'] ?? ''), 'uncertain') === false) {
                @$conn->query("ALTER TABLE `print_jobs` MODIFY COLUMN `status` ENUM('queued','processing','success','failed','uncertain') NOT NULL DEFAULT 'queued'");
            }
        }
        $addColumnIfMissing('print_jobs', 'device_id', 'BIGINT NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'device_uid', 'VARCHAR(64) NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'printer_address', 'VARCHAR(64) NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'printer_protocol', 'VARCHAR(30) NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'lease_token', 'VARCHAR(64) NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'leased_until', 'DATETIME NULL DEFAULT NULL');
        $addColumnIfMissing('print_jobs', 'attempt_count', 'INT NOT NULL DEFAULT 0');
        $addColumnIfMissing('print_jobs', 'uncertain_reason', 'TEXT NULL');

        $idxRes = @$conn->query("SHOW INDEX FROM `print_jobs` WHERE Key_name = 'idx_pj_device_status'");
        if ($idxRes && $idxRes->num_rows === 0) {
            @$conn->query("ALTER TABLE `print_jobs` ADD INDEX `idx_pj_device_status` (`device_id`, `status`, `leased_until`)");
        }

        // 8. Android Bluetooth devices & print audit logs
        @$conn->query("CREATE TABLE IF NOT EXISTS `android_printer_devices` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `tenant_id` INT NOT NULL,
            `store_id` INT NOT NULL,
            `device_uid` VARCHAR(64) NOT NULL,
            `device_name` VARCHAR(120) NOT NULL DEFAULT '',
            `device_model` VARCHAR(120) NOT NULL DEFAULT '',
            `user_id` INT NULL DEFAULT NULL,
            `username` VARCHAR(100) NULL DEFAULT NULL,
            `terminal_key` VARCHAR(64) NULL DEFAULT NULL,
            `token_hash` CHAR(64) NULL DEFAULT NULL,
            `token_prefix` VARCHAR(12) NULL DEFAULT NULL,
            `pairing_code_hash` CHAR(64) NULL DEFAULT NULL,
            `pairing_expires_at` DATETIME NULL DEFAULT NULL,
            `pairing_status` ENUM('pending','paired','revoked') NOT NULL DEFAULT 'pending',
            `printer_name` VARCHAR(150) NOT NULL DEFAULT '',
            `printer_address` VARCHAR(64) NOT NULL DEFAULT '',
            `printer_protocol` VARCHAR(30) NOT NULL DEFAULT 'classic_spp',
            `printer_profile` VARCHAR(64) NOT NULL DEFAULT 'generic_classic_spp',
            `paper_width` TINYINT UNSIGNED NOT NULL DEFAULT 58,
            `auto_cut` TINYINT(1) NOT NULL DEFAULT 0,
            `char_encoding` VARCHAR(32) NOT NULL DEFAULT 'cp858',
            `connection_status` ENUM('disconnected','connecting','connected','error','unpaired') NOT NULL DEFAULT 'disconnected',
            `app_version` VARCHAR(32) NOT NULL DEFAULT '',
            `last_error` VARCHAR(255) NOT NULL DEFAULT '',
            `last_seen_at` DATETIME NULL DEFAULT NULL,
            `paired_at` DATETIME NULL DEFAULT NULL,
            `revoked_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_apd_tenant_store_device` (`tenant_id`, `store_id`, `device_uid`),
            KEY `idx_apd_device_uid` (`device_uid`),
            KEY `idx_apd_tenant_store` (`tenant_id`, `store_id`),
            KEY `idx_apd_user` (`user_id`),
            KEY `idx_apd_terminal` (`terminal_key`),
            KEY `idx_apd_status` (`pairing_status`, `last_seen_at`),
            KEY `idx_apd_token_hash` (`token_hash`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @$conn->query("CREATE TABLE IF NOT EXISTS `printer_audit_logs` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `tenant_id` INT NOT NULL,
            `store_id` INT NOT NULL,
            `event_type` VARCHAR(50) NOT NULL,
            `device_id` BIGINT NULL DEFAULT NULL,
            `device_uid` VARCHAR(64) NULL DEFAULT NULL,
            `user_id` INT NULL DEFAULT NULL,
            `job_uid` VARCHAR(64) NULL DEFAULT NULL,
            `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
            `details` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_pal_tenant_store` (`tenant_id`, `store_id`),
            KEY `idx_pal_event_time` (`event_type`, `created_at`),
            KEY `idx_pal_ip_time` (`ip_address`, `created_at`),
            KEY `idx_pal_device` (`device_uid`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}
