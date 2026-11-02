<?php
// Migration for store logo and discounts table
require_once dirname(__DIR__, 2) . '/config/db.php';

function runDiscountsAndLogoMigration($conn) {
    if (!$conn || $conn->connect_error) {
        return false;
    }

    // 1. Ensure logo_toko column in pengaturan table
    try {
        $checkCol = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'logo_toko'");
        if ($checkCol && $checkCol->num_rows === 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN logo_toko VARCHAR(255) NULL DEFAULT NULL AFTER nama_toko");
        }
    } catch (Exception $e) {
        error_log("Error adding logo_toko column: " . $e->getMessage());
    }

    // 2. Ensure logo upload folder exists
    $logoDir = dirname(__DIR__, 2) . '/assets/uploads/logo';
    if (!is_dir($logoDir)) {
        @mkdir($logoDir, 0777, true);
    }

    // 3. Ensure discounts table exists
    try {
        $createTableSql = "CREATE TABLE IF NOT EXISTS discounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nama_promo VARCHAR(255) NOT NULL,
            jenis_metode ENUM('persen', 'nominal') NOT NULL DEFAULT 'persen',
            nilai_diskon DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            cakupan ENUM('semua', 'kategori', 'produk') NOT NULL DEFAULT 'semua',
            kategori_id INT NULL DEFAULT NULL,
            produk_id INT NULL DEFAULT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            keterangan TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_discounts_active_dates (is_active, start_date, end_date),
            INDEX idx_discounts_cakupan (cakupan, kategori_id, produk_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $conn->query($createTableSql);

        // Check if start_date and end_date columns exist (if table already existed)
        $checkStart = $conn->query("SHOW COLUMNS FROM discounts LIKE 'start_date'");
        if ($checkStart && $checkStart->num_rows === 0) {
            $conn->query("ALTER TABLE discounts ADD COLUMN start_date DATE NOT NULL DEFAULT (CURRENT_DATE) AFTER produk_id");
        }
        $checkEnd = $conn->query("SHOW COLUMNS FROM discounts LIKE 'end_date'");
        if ($checkEnd && $checkEnd->num_rows === 0) {
            $conn->query("ALTER TABLE discounts ADD COLUMN end_date DATE NOT NULL DEFAULT (CURRENT_DATE) AFTER start_date");
        }
        $checkActive = $conn->query("SHOW COLUMNS FROM discounts LIKE 'is_active'");
        if ($checkActive && $checkActive->num_rows === 0) {
            $conn->query("ALTER TABLE discounts ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER end_date");
        }
        $checkCakupan = $conn->query("SHOW COLUMNS FROM discounts LIKE 'cakupan'");
        if ($checkCakupan && $checkCakupan->num_rows === 0) {
            $conn->query("ALTER TABLE discounts ADD COLUMN cakupan ENUM('semua', 'kategori', 'produk') NOT NULL DEFAULT 'semua' AFTER nilai_diskon");
            $conn->query("ALTER TABLE discounts ADD COLUMN kategori_id INT NULL DEFAULT NULL AFTER cakupan");
            $conn->query("ALTER TABLE discounts ADD COLUMN produk_id INT NULL DEFAULT NULL AFTER kategori_id");
        }

        // Check if satuan_id column exists for multisatuan discounts
        $checkSatuan = $conn->query("SHOW COLUMNS FROM discounts LIKE 'satuan_id'");
        if ($checkSatuan && $checkSatuan->num_rows === 0) {
            $conn->query("ALTER TABLE discounts ADD COLUMN satuan_id INT NULL DEFAULT NULL AFTER produk_id");
        }
    } catch (Exception $e) {
        error_log("Error creating/updating discounts table: " . $e->getMessage());
    }

    return true;
}

// Automatically execute migration when included
if (isset($conn)) {
    runDiscountsAndLogoMigration($conn);
}
