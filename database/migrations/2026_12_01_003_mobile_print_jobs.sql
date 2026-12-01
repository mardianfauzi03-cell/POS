-- Migration 003: Mobile Auto-Print Settings, Print Job Queue & Security Token
-- Idempotent & non-destructive migration for MySQL 8.0+

DELIMITER $$

DROP PROCEDURE IF EXISTS `pos_migrate_003_print` $$
CREATE PROCEDURE `pos_migrate_003_print`()
BEGIN
    DECLARE v_db VARCHAR(64);
    SET v_db = DATABASE();

    -- 1. pengaturan: mobile & auto-print configuration
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='print_mode') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `print_mode` ENUM('auto','manual') NOT NULL DEFAULT 'auto';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='print_copies') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `print_copies` TINYINT UNSIGNED NOT NULL DEFAULT 1;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='print_after_sale') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `print_after_sale` TINYINT(1) NOT NULL DEFAULT 1;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='android_print_strategy') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `android_print_strategy` ENUM('server_bridge','android_bridge','browser_fallback') NOT NULL DEFAULT 'server_bridge';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='android_bridge_url') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `android_bridge_url` VARCHAR(255) NOT NULL DEFAULT '';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='lan_printer_ip') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `lan_printer_ip` VARCHAR(64) NOT NULL DEFAULT '';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='lan_printer_port') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `lan_printer_port` INT NOT NULL DEFAULT 9100;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=v_db AND TABLE_NAME='pengaturan' AND COLUMN_NAME='print_api_token') THEN
        ALTER TABLE `pengaturan` ADD COLUMN `print_api_token` VARCHAR(64) NULL DEFAULT NULL;
    END IF;

    -- 2. print_jobs table: queued / processing / success / failed + anti-duplicate job_uid
    CREATE TABLE IF NOT EXISTS `print_jobs` (
        `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
        `job_uid` VARCHAR(64) NOT NULL UNIQUE,
        `nomor_struk` VARCHAR(30) NULL DEFAULT NULL,
        `job_type` ENUM('receipt','test','reprint') NOT NULL DEFAULT 'receipt',
        `status` ENUM('queued','processing','success','failed') NOT NULL DEFAULT 'queued',
        `target_mode` VARCHAR(30) NOT NULL DEFAULT 'server_spooler',
        `printer_name` VARCHAR(255) NULL DEFAULT NULL,
        `paper_width` VARCHAR(10) NOT NULL DEFAULT '58',
        `copies` TINYINT UNSIGNED NOT NULL DEFAULT 1,
        `payload_html` MEDIUMTEXT NULL,
        `payload_escpos` MEDIUMTEXT NULL,
        `retry_count` INT NOT NULL DEFAULT 0,
        `is_reprint` TINYINT(1) NOT NULL DEFAULT 0,
        `requested_by` INT NULL DEFAULT NULL,
        `requested_username` VARCHAR(100) NULL DEFAULT NULL,
        `client_device` VARCHAR(50) NULL DEFAULT NULL,
        `error_message` TEXT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        `completed_at` DATETIME NULL DEFAULT NULL,
        KEY `idx_pj_struk_type` (`nomor_struk`, `job_type`),
        KEY `idx_pj_status_created` (`status`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
END $$

CALL `pos_migrate_003_print`() $$
DROP PROCEDURE IF EXISTS `pos_migrate_003_print` $$

DELIMITER ;
