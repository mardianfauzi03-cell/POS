-- Migration 001: Sistem Pajak Pembelian (Modal) & Pajak Penjualan
-- Idempotent & non-destructive migration for MySQL 8.0+

DELIMITER $$

DROP PROCEDURE IF EXISTS `pos_migrate_001_tax` $$
CREATE PROCEDURE `pos_migrate_001_tax`()
BEGIN
    DECLARE v_db VARCHAR(64);
    SET v_db = DATABASE();

    -- 1. pengaturan: global tax & stock rules
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_pembelian_aktif') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_pembelian_aktif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_pembelian_persen') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_pembelian_persen` DECIMAL(5,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_pembelian_inklusif') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_pembelian_inklusif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_penjualan_aktif') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_penjualan_aktif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_penjualan_persen') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_penjualan_persen` DECIMAL(5,2) NOT NULL DEFAULT 11.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='pajak_penjualan_inklusif') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `pajak_penjualan_inklusif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='allow_negative_stock') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `allow_negative_stock` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;

    -- 2. kategori: optional category-level sales tax override
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='kategori' AND COLUMN_NAME='pajak_penjualan_mode') THEN
        ALTER TABLE `kategori` ADD COLUMN `pajak_penjualan_mode` ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='kategori' AND COLUMN_NAME='pajak_penjualan_persen') THEN
        ALTER TABLE `kategori` ADD COLUMN `pajak_penjualan_persen` DECIMAL(5,2) NULL DEFAULT NULL;
    END IF;

    -- 3. produk: product-specific purchase & sales tax settings + pre/post-tax cost snapshot
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='pajak_pembelian_mode') THEN
        ALTER TABLE `produk` ADD COLUMN `pajak_pembelian_mode` ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='pajak_pembelian_persen') THEN
        ALTER TABLE `produk` ADD COLUMN `pajak_pembelian_persen` DECIMAL(5,2) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='harga_beli_inklusif_pajak') THEN
        ALTER TABLE `produk` ADD COLUMN `harga_beli_inklusif_pajak` TINYINT(1) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='harga_modal_sebelum_pajak') THEN
        ALTER TABLE `produk` ADD COLUMN `harga_modal_sebelum_pajak` DECIMAL(12,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='nominal_pajak_modal') THEN
        ALTER TABLE `produk` ADD COLUMN `nominal_pajak_modal` DECIMAL(12,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='harga_modal_setelah_pajak') THEN
        ALTER TABLE `produk` ADD COLUMN `harga_modal_setelah_pajak` DECIMAL(12,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='pajak_penjualan_mode') THEN
        ALTER TABLE `produk` ADD COLUMN `pajak_penjualan_mode` ENUM('inherit','custom','exempt') NOT NULL DEFAULT 'inherit';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='produk' AND COLUMN_NAME='pajak_penjualan_persen') THEN
        ALTER TABLE `produk` ADD COLUMN `pajak_penjualan_persen` DECIMAL(5,2) NULL DEFAULT NULL;
    END IF;

    -- Backfill pre/post-tax modal snapshot cleanly on existing rows where zero
    UPDATE `produk`
    SET `harga_modal_sebelum_pajak` = `harga_beli`,
        `harga_modal_setelah_pajak` = `harga_beli`
    WHERE `harga_modal_setelah_pajak` = 0 AND `harga_beli` > 0;

    -- 4. pembelian: purchase tax snapshot
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pembelian' AND COLUMN_NAME='harga_sebelum_pajak') THEN
        ALTER TABLE `pembelian` ADD COLUMN `harga_sebelum_pajak` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pembelian' AND COLUMN_NAME='pajak_persen') THEN
        ALTER TABLE `pembelian` ADD COLUMN `pajak_persen` DECIMAL(5,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pembelian' AND COLUMN_NAME='pajak_nominal') THEN
        ALTER TABLE `pembelian` ADD COLUMN `pajak_nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pembelian' AND COLUMN_NAME='pajak_inklusif') THEN
        ALTER TABLE `pembelian` ADD COLUMN `pajak_inklusif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pembelian' AND COLUMN_NAME='harga_setelah_pajak') THEN
        ALTER TABLE `pembelian` ADD COLUMN `harga_setelah_pajak` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;

    -- 5. penjualan: widen tax/total if needed + store receipt tax summary
    ALTER TABLE `penjualan` MODIFY COLUMN `tax` DECIMAL(15,2) DEFAULT 0.00;
    ALTER TABLE `penjualan` MODIFY COLUMN `total` DECIMAL(15,2) NOT NULL;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='penjualan' AND COLUMN_NAME='dpp_total') THEN
        ALTER TABLE `penjualan` ADD COLUMN `dpp_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='penjualan' AND COLUMN_NAME='pajak_persen_summary') THEN
        ALTER TABLE `penjualan` ADD COLUMN `pajak_persen_summary` VARCHAR(100) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='penjualan' AND COLUMN_NAME='pajak_status_inklusif') THEN
        ALTER TABLE `penjualan` ADD COLUMN `pajak_status_inklusif` VARCHAR(20) NOT NULL DEFAULT 'none';
    END IF;

    -- 6. transaksi_detail: immutable item-level tax snapshot
    ALTER TABLE `transaksi_detail` MODIFY COLUMN `subtotal` DECIMAL(15,2) NOT NULL;
    ALTER TABLE `transaksi_detail` MODIFY COLUMN `keuntungan` DECIMAL(15,2) NOT NULL;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='pajak_mode') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `pajak_mode` VARCHAR(20) NOT NULL DEFAULT 'none';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='pajak_persen') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `pajak_persen` DECIMAL(5,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='pajak_inklusif') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `pajak_inklusif` TINYINT(1) NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='dpp') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `dpp` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='pajak_nominal') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `pajak_nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='transaksi_detail' AND COLUMN_NAME='total_incl_pajak') THEN
        ALTER TABLE `transaksi_detail` ADD COLUMN `total_incl_pajak` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
    END IF;
END $$

CALL `pos_migrate_001_tax`() $$
DROP PROCEDURE IF EXISTS `pos_migrate_001_tax` $$

DELIMITER ;
