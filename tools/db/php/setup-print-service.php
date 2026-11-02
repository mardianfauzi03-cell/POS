<?php
/**
 * Print Service Database Setup
 * Create print_logs table untuk audit trail
 */

require_once __DIR__ . '/config/db.php';

// make sure connection variable matches db.php
if (!isset($conn) || !$conn) {
    die('Database connection not available. Please check config/db.php');
}

// Check if table exists
$result = $conn->query("SHOW TABLES LIKE 'print_logs'");

if ($result && $result->num_rows == 0) {
    // Table doesn't exist, create it
    $sql = <<<SQL
    CREATE TABLE `print_logs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(100) NOT NULL,
        `printer_name` VARCHAR(255) NOT NULL,
        `printer_type` VARCHAR(20) NOT NULL COMMENT 'small or large',
        `success` TINYINT(1) DEFAULT 1,
        `error_message` TEXT,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_username` (`username`),
        INDEX `idx_printer` (`printer_name`),
        INDEX `idx_date` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    SQL;
    
    if ($conn->query($sql)) {
        echo '✅ print_logs table created successfully';
    } else {
        echo '❌ Error creating table: ' . $conn->error;
    }
} else {
    echo '✅ print_logs table already exists';
}

$conn->close();
?>
