-- Idempotent migration: Add metode_harga and ongkos_kirim to pengiriman_antar_toko
SET @col_mh := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pengiriman_antar_toko'
      AND COLUMN_NAME = 'metode_harga'
);

SET @sql_mh := IF(
    @col_mh = 0,
    'ALTER TABLE `pengiriman_antar_toko` ADD COLUMN `metode_harga` VARCHAR(20) NOT NULL DEFAULT ''harga_modal'' AFTER `total_jumlah`',
    'SELECT 1'
);

PREPARE stmt_mh FROM @sql_mh;
EXECUTE stmt_mh;
DEALLOCATE PREPARE stmt_mh;

SET @col_ok := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pengiriman_antar_toko'
      AND COLUMN_NAME = 'ongkos_kirim'
);

SET @sql_ok := IF(
    @col_ok = 0,
    'ALTER TABLE `pengiriman_antar_toko` ADD COLUMN `ongkos_kirim` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `metode_harga`',
    'SELECT 1'
);

PREPARE stmt_ok FROM @sql_ok;
EXECUTE stmt_ok;
DEALLOCATE PREPARE stmt_ok;
