<?php
/**
 * MIGRATION: Add Transaction Printer Layout Columns
 * File: app/root-php/migrate_add_printer_layout.php
 * 
 * FUNGSI: Menambahkan kolom untuk printer layout settings ke table pengaturan
 * JALANKAN: Otomatis saat process_app_settings.php atau settings.php dimuat
 */

require_once dirname(__DIR__, 2) . '/config/db.php';

// Kolom-kolom yang perlu ditambahkan untuk printer layout
$columns_to_add = [
    'kertas_print_width' => "INT DEFAULT 58 COMMENT 'Lebar kertas dalam mm: 50, 53, 58, 65, 80'",
    'margin_print_top' => "DECIMAL(5,2) DEFAULT 1.5 COMMENT 'Margin atas dalam mm'",
    'margin_print_bottom' => "DECIMAL(5,2) DEFAULT 1.5 COMMENT 'Margin bawah dalam mm'",
    'margin_print_left' => "DECIMAL(5,2) DEFAULT 0 COMMENT 'Margin kiri dalam mm'",
    'margin_print_right' => "DECIMAL(5,2) DEFAULT 0 COMMENT 'Margin kanan dalam mm'",
    
    // Font settings untuk head struk
    'head_font_size' => "INT DEFAULT 9 COMMENT 'Font size header/judul struk dalam px'",
    'head_font_weight' => "VARCHAR(20) DEFAULT 'bold' COMMENT 'Font weight header: normal, bold, 600, 700'",
    'head_font_family' => "VARCHAR(50) DEFAULT 'monospace' COMMENT 'Font family header: monospace, sans-serif, serif, courier'",
    
    // Font settings untuk footer struk
    'footer_font_size' => "INT DEFAULT 6 COMMENT 'Font size footer struk dalam px'",
    'footer_font_weight' => "VARCHAR(20) DEFAULT 'normal' COMMENT 'Font weight footer'",
    'footer_font_family' => "VARCHAR(50) DEFAULT 'monospace' COMMENT 'Font family footer'",
    
    // Font settings untuk transaction info (No Struk, Tanggal, Kasir)
    'info_font_size' => "INT DEFAULT 6 COMMENT 'Font size info transaksi dalam px'",
    'info_font_weight' => "VARCHAR(20) DEFAULT 'normal' COMMENT 'Font weight info transaksi'",
    'info_font_family' => "VARCHAR(50) DEFAULT 'monospace' COMMENT 'Font family info transaksi'",
    
    // Font settings untuk daftar produk (nama, qty)
    'product_font_size' => "INT DEFAULT 6 COMMENT 'Font size nama produk dalam px'",
    'product_font_weight' => "VARCHAR(20) DEFAULT 'normal' COMMENT 'Font weight nama produk'",
    'product_font_family' => "VARCHAR(50) DEFAULT 'monospace' COMMENT 'Font family nama produk'",
    
    'qty_font_size' => "INT DEFAULT 6 COMMENT 'Font size qty & subtotal dalam px'",
    'qty_font_weight' => "VARCHAR(20) DEFAULT 'normal' COMMENT 'Font weight qty & subtotal'",
    'qty_font_family' => "VARCHAR(50) DEFAULT 'monospace' COMMENT 'Font family qty & subtotal'",
];

foreach ($columns_to_add as $column => $definition) {
    $check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$column'");
    
    if ($check === false) {
        // Error pada query
        continue;
    }
    
    if ($check->num_rows == 0) {
        // Kolom belum ada, tambahkan
        $alter_query = "ALTER TABLE pengaturan ADD COLUMN $column $definition";
        if (!$conn->query($alter_query)) {
            // Error, tapi jangan stop - keep going untuk kolom lainnya
            error_log("Failed to add column $column: " . $conn->error);
        }
    }
}

?>
