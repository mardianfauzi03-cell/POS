-- Migration 002: Produk Bundling (Paket Promo) + Retur & Mutasi Bundling
-- Idempotent & non-destructive migration for MySQL 8.0+

DELIMITER $$

DROP PROCEDURE IF EXISTS `pos_migrate_002_bundle` $$
CREATE PROCEDURE `pos_migrate_002_bundle`()
BEGIN
    DECLARE v_db VARCHAR(64);
    SET v_db = DATABASE();

    -- 1. produk: bundle flags & promo metadata
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='is_bundle') THEN
        ALTER TABLE `produk` ADD COLUMN `is_bundle` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_harga_normal') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_harga_normal` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_diskon_nominal') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_diskon_nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_diskon_persen') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_diskon_persen` DECIMAL(6,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_tgl_mulai') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_tgl_mulai` DATE NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_tgl_berakhir') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_tgl_berakhir` DATE NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='bundle_foto') THEN
        ALTER TABLE `produk` ADD COLUMN `bundle_foto` VARCHAR(255) NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND INDEX_NAME='idx_produk_is_bundle') THEN
        ALTER TABLE `produk` ADD INDEX `idx_produk_is_bundle` (`is_bundle`);
    END IF;

    -- 2. bundle_components table
    CREATE TABLE IF NOT EXISTS `bundle_components` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    -- 3. bundle_sales_detail table
    CREATE TABLE IF NOT EXISTS `bundle_sales_detail` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    -- 4. transaksi_detail: tag bundle parent row cleanly
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='is_bundle') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `is_bundle` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;

    -- 5. riwayat_mutasi_stok: extend enum with bundling & retur_bundling
    ALTER TABLE `riwayat_mutasi_stok`
        MODIFY COLUMN `jenis_transaksi` ENUM('pembelian','penjualan','retur_pembelian','retur_penjualan','stok_opname','penyesuaian_stok','bundling','retur_bundling','lainnya') NOT NULL;

    -- 6. retur_penjualan: support bundle & unit-aware returns cleanly
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='retur_penjualan' AND COLUMN_NAME='is_bundle') THEN
        ALTER TABLE `retur_penjualan` ADD COLUMN `is_bundle` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='retur_penjualan' AND COLUMN_NAME='retur_mode') THEN
        ALTER TABLE `retur_penjualan` ADD COLUMN `retur_mode` VARCHAR(20) NOT NULL DEFAULT 'regular';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='retur_penjualan' AND COLUMN_NAME='konversi_satuan') THEN
        ALTER TABLE `retur_penjualan` ADD COLUMN `konversi_satuan` DECIMAL(10,3) NOT NULL DEFAULT 1.000;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='retur_penjualan' AND COLUMN_NAME='komponen_produk_id') THEN
        ALTER TABLE `retur_penjualan` ADD COLUMN `komponen_produk_id` INT NULL DEFAULT NULL;
    END IF;
END $$

CALL `pos_migrate_002_bundle`() $$
DROP PROCEDURE IF EXISTS `pos_migrate_002_bundle` $$

DELIMITER ;
