<?php
/**
 * COMPREHENSIVE PRINT AUDIT
 * Audit semua menu cetak di aplikasi untuk memastikan menggunakan printer settings yg benar
 */

require_once __DIR__ . '/config/db.php';

echo "=== KOMPAREH PRINT AUDIT ===\n\n";

// Get all printer settings
$result = $conn->query("SELECT 
    printer_struk_type, nama_printer_kecil, nama_printer_besar,
    printer_pembelian_type, printer_laporan_type, printer_retur_type,
    printer_hutang_type, printer_pulang_type
    FROM pengaturan WHERE id = 1");
$settings = $result->fetch_assoc() ?? [];

echo "=== KONFIGURASI PRINTER SAAT INI ===\n";
echo "Struk Penjualan: " . ($settings['printer_struk_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";
echo "Struk Pembelian: " . ($settings['printer_pembelian_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";
echo "Laporan: " . ($settings['printer_laporan_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";
echo "Retur: " . ($settings['printer_retur_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";
echo "Hutang: " . ($settings['printer_hutang_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";
echo "Pengiriman Pulang: " . ($settings['printer_pulang_type'] === 'small' ? 'POS58 (Kecil)' : 'Canon G3010 (Besar)') . "\n";

echo "\n=== PRINT FUNCTIONS YANG ADA ===\n\n";

// Daftar print functions & lokasi mereka
$printFunctions = [
    [
        'nama' => 'Struk Penjualan (Sales)',
        'file' => 'modules/sales/sales.php',
        'function' => 'printReceiptFromModal()',
        'printer_setting' => 'printer_struk_type / nama_printer_kecil atau nama_printer_besar',
        'menggunakan_PrintServiceClient' => false, // MASALAH!
        'catatan' => '❌ HANYA PAKAI BROWSER PRINT - TIDAK MENGGUNAKAN PrintServiceClient'
    ],
    [
        'nama' => 'Struk Pembelian (Purchases)',
        'file' => 'modules/purchases/purchases.php',
        'function' => 'printPurchaseReceipt() & printExisting()',
        'printer_setting' => 'printer_pembelian_type / nama_printer_besar',
        'menggunakan_PrintServiceClient' => true,
        'catatan' => '✓ MENGGUNAKAN PrintServiceClient (BENAR)'
    ],
    [
        'nama' => 'Laporan Penjualan',
        'file' => 'modules/reports/sales_report.php',
        'function' => 'printReport()',
        'printer_setting' => 'printer_laporan_type',
        'menggunakan_PrintServiceClient' => false,
        'catatan' => '❌ BROWSER PRINT SAJA'
    ],
    [
        'nama' => 'Slip Keuangan',
        'file' => 'modules/reports/slip_keuangan.php',
        'function' => 'printPage()',
        'printer_setting' => 'printer_laporan_type',
        'menggunakan_PrintServiceClient' => false,
        'catatan' => '❌ BROWSER PRINT SAJA'
    ],
    [
        'nama' => 'Transaction Detail Report',
        'file' => 'modules/reports/transaction_detail_report.php',
        'function' => 'printReceipt()',
        'printer_setting' => 'printer_laporan_type',
        'menggunakan_PrintServiceClient' => false,
        'catatan' => '❌ BROWSER PRINT SAJA'
    ]
];

foreach ($printFunctions as $i => $func) {
    echo ($i+1) . ". " . $func['nama'] . "\n";
    echo "   File: " . $func['file'] . "\n";
    echo "   Function: " . $func['function'] . "\n";
    echo "   Setting: " . $func['printer_setting'] . "\n";
    echo "   PrintServiceClient: " . ($func['menggunakan_PrintServiceClient'] ? 'YA' : 'TIDAK') . "\n";
    echo "   Status: " . $func['catatan'] . "\n\n";
}

echo "=== REKOMENDASI ===\n";
echo "1. UPDATE sales.php untuk menggunakan PrintServiceClient (sama seperti purchases.php)\n";
echo "2. PASTIKAN semua report juga menggunakan PrintServiceClient, bukan browser print\n";
echo "3. VERIFIKASI semua mengambil printer setting dari database, bukan hardcoded\n";
echo "4. TEST semua menu cetak untuk memastikan mengarah ke printer yang benar\n";
?>
