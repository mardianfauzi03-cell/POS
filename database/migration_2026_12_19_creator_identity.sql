-- Idempotent migration: Creator identity on pembelian (and safe compatibility for legacy rows)
SET @col_dibuat := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pembelian'
      AND COLUMN_NAME = 'dibuat_oleh'
);

SET @sql_dibuat := IF(
    @col_dibuat = 0,
    'ALTER TABLE `pembelian` ADD COLUMN `dibuat_oleh` INT NULL DEFAULT NULL AFTER `status_pembayaran`',
    'SELECT 1'
);

PREPARE stmt_dibuat FROM @sql_dibuat;
EXECUTE stmt_dibuat;
DEALLOCATE PREPARE stmt_dibuat;

SET @idx_dibuat := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pembelian'
      AND INDEX_NAME = 'idx_pembelian_dibuat_oleh'
);

SET @sql_idx := IF(
    @idx_dibuat = 0,
    'ALTER TABLE `pembelian` ADD INDEX `idx_pembelian_dibuat_oleh` (`dibuat_oleh`)',
    'SELECT 1'
);

PREPARE stmt_idx FROM @sql_idx;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;

-- Best-effort backfill from riwayat_mutasi_stok where reference matches nomor_pembelian and user_id is valid
UPDATE pembelian p
JOIN (
    SELECT nomor_referensi, MAX(user_id) AS uid
    FROM riwayat_mutasi_stok
    WHERE jenis_transaksi = 'pembelian'
      AND nomor_referensi IS NOT NULL
      AND nomor_referensi <> ''
      AND user_id IS NOT NULL
      AND user_id > 0
    GROUP BY nomor_referensi
) m ON m.nomor_referensi = p.nomor_pembelian
JOIN pengguna u ON u.id = m.uid
SET p.dibuat_oleh = u.id
WHERE p.dibuat_oleh IS NULL;
