<?php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit(json_encode(['success' => false, 'error' => 'Unauthorized - Admin only']));
}

header('Content-Type: application/json');
require_once __DIR__ . '/config/db.php';

try {
    $fixes_applied = [];
    
    // Check if tabel pengaturan exists
    $table_check = $conn->query("SHOW TABLES LIKE 'pengaturan'");
    if ($table_check->num_rows === 0) {
        throw new Exception("Tabel pengaturan tidak ditemukan. Jalankan setup database terlebih dahulu.");
    }
    
    // Get existing columns
    $columns_query = $conn->query("SHOW COLUMNS FROM pengaturan");
    $existing_columns = [];
    while ($row = $columns_query->fetch_assoc()) {
        $existing_columns[] = $row['Field'];
    }
    
    // Define required columns
    $required_columns = [
        'nama_printer_kecil' => "VARCHAR(255) DEFAULT ''",
        'nama_printer_besar' => "VARCHAR(255) DEFAULT ''",
        'printer_struk_type' => "VARCHAR(10) DEFAULT 'small'",
        'printer_pembelian_type' => "VARCHAR(10) DEFAULT 'small'",
        'printer_laporan_type' => "VARCHAR(10) DEFAULT 'large'",
        'printer_retur_type' => "VARCHAR(10) DEFAULT 'small'",
        'printer_hutang_type' => "VARCHAR(10) DEFAULT 'large'",
        'printer_pulang_type' => "VARCHAR(10) DEFAULT 'large'"
    ];
    
    // Add missing columns
    foreach ($required_columns as $column => $definition) {
        if (!in_array($column, $existing_columns)) {
            $sql = "ALTER TABLE pengaturan ADD COLUMN $column $definition";
            if ($conn->query($sql)) {
                $fixes_applied[] = "✅ Added column: $column";
            } else {
                throw new Exception("Failed to add column $column: " . $conn->error);
            }
        } else {
            $fixes_applied[] = "ℹ️ Column already exists: $column";
        }
    }
    
    // Check if settings record exists
    $settings_check = $conn->query("SELECT id FROM pengaturan WHERE id = 1");
    if ($settings_check->num_rows === 0) {
        // Insert default settings
        $insert_sql = "INSERT INTO pengaturan (id, nama_toko, nama_printer_kecil, nama_printer_besar, printer_struk_type, printer_pembelian_type, printer_laporan_type, printer_retur_type, printer_hutang_type, printer_pulang_type) 
                      VALUES (1, 'POS Toko Beras', '', '', 'small', 'small', 'large', 'small', 'large', 'large')";
        if ($conn->query($insert_sql)) {
            $fixes_applied[] = "✅ Created default settings record";
        } else {
            throw new Exception("Failed to create settings record: " . $conn->error);
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Database fixed successfully!',
        'fixes' => $fixes_applied
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
