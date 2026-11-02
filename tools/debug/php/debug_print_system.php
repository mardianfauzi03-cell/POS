<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once __DIR__ . '/config/db.php';

$output = [];

// 1. Check database settings
$output[] = "=== DATABASE SETTINGS ===";
$settings_result = $conn->query("SELECT * FROM pengaturan WHERE id = 1");
$settings = $settings_result->fetch_assoc();
$output[] = "printer_struk_type: " . ($settings['printer_struk_type'] ?? 'NULL');
$output[] = "printer_pembelian_type: " . ($settings['printer_pembelian_type'] ?? 'NULL');
$output[] = "printer_laporan_type: " . ($settings['printer_laporan_type'] ?? 'NULL');
$output[] = "printer_hutang_type: " . ($settings['printer_hutang_type'] ?? 'NULL');
$output[] = "printer_stok_type: " . ($settings['printer_stok_type'] ?? 'NULL');
$output[] = "printer_pembelian_report_type: " . ($settings['printer_pembelian_report_type'] ?? 'NULL');
$output[] = "printer_slip_keuangan_type: " . ($settings['printer_slip_keuangan_type'] ?? 'NULL');
$output[] = "printer_piutang_type: " . ($settings['printer_piutang_type'] ?? 'NULL');
$output[] = "printer_pengiriman_type: " . ($settings['printer_pengiriman_type'] ?? 'NULL');
$output[] = "nama_printer_kecil: " . ($settings['nama_printer_kecil'] ?? 'NULL');
$output[] = "nama_printer_besar: " . ($settings['nama_printer_besar'] ?? 'NULL');
$output[] = "";

// 2. Check what each module would configure
$output[] = "=== MODULE PRINTER CONFIGS ===";

// Sales module
$printer_type_struk = $settings['printer_struk_type'] ?? 'small';
$nama_printer_struk = ($printer_type_struk === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "SALES (printer_struk_type):";
$output[] = "  Type: $printer_type_struk";
$output[] = "  Printer Name: $nama_printer_struk";
$output[] = "";

// Purchases module
$printer_type_pembelian = $settings['printer_pembelian_type'] ?? 'small';
$nama_printer_pembelian = ($printer_type_pembelian === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "PURCHASES (printer_pembelian_type):";
$output[] = "  Type: $printer_type_pembelian";
$output[] = "  Printer Name: $nama_printer_pembelian";
$output[] = "";

// Reports
$printer_type_laporan = $settings['printer_laporan_type'] ?? 'large';
$nama_printer_laporan = ($printer_type_laporan === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "REPORTS (printer_laporan_type):";
$output[] = "  Type: $printer_type_laporan";
$output[] = "  Printer Name: $nama_printer_laporan";
$output[] = "";

// Receivables
$printer_type_hutang = $settings['printer_hutang_type'] ?? 'large';
$nama_printer_hutang = ($printer_type_hutang === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "RECEIVABLES (printer_hutang_type):";
$output[] = "  Type: $printer_type_hutang";
$output[] = "  Printer Name: $nama_printer_hutang";
$output[] = "";

// Stock report
$printer_type_stok = $settings['printer_stok_type'] ?? 'large';
$nama_printer_stok = ($printer_type_stok === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "STOCK REPORT (printer_stok_type):";
$output[] = "  Type: $printer_type_stok";
$output[] = "  Printer Name: $nama_printer_stok";
$output[] = "";

// Purchases report
$printer_type_pembelian_report = $settings['printer_pembelian_report_type'] ?? 'large';
$nama_printer_pembelian_report = ($printer_type_pembelian_report === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "PURCHASES REPORT (printer_pembelian_report_type):";
$output[] = "  Type: $printer_type_pembelian_report";
$output[] = "  Printer Name: $nama_printer_pembelian_report";
$output[] = "";

// Slip keuangan
$printer_type_slip = $settings['printer_slip_keuangan_type'] ?? 'large';
$nama_printer_slip = ($printer_type_slip === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "SLIP KEUANGAN (printer_slip_keuangan_type):";
$output[] = "  Type: $printer_type_slip";
$output[] = "  Printer Name: $nama_printer_slip";
$output[] = "";

// Piutang report
$printer_type_piutang = $settings['printer_piutang_type'] ?? 'large';
$nama_printer_piutang = ($printer_type_piutang === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "PIUTANG REPORT (printer_piutang_type):";
$output[] = "  Type: $printer_type_piutang";
$output[] = "  Printer Name: $nama_printer_piutang";
$output[] = "";

// Pengiriman
$printer_type_pengiriman = $settings['printer_pengiriman_type'] ?? 'large';
$nama_printer_pengiriman = ($printer_type_pengiriman === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
$output[] = "PENGIRIMAN (printer_pengiriman_type):";
$output[] = "  Type: $printer_type_pengiriman";
$output[] = "  Printer Name: $nama_printer_pengiriman";
$output[] = "";

// 3. Check simple-print.php exists
$output[] = "=== SIMPLE-PRINT.PHP CHECK ===";
if (file_exists(__DIR__ . '/api/simple-print.php')) {
    $output[] = "✓ File exists: api/simple-print.php";
    $content = file_get_contents(__DIR__ . '/api/simple-print.php');
    if (strpos($content, 'SetDefaultPrinter') !== false) {
        $output[] = "✓ Contains SetDefaultPrinter logic";
    }
    if (strpos($content, 'msedge.exe') !== false || strpos($content, 'print-to-printer') !== false) {
        $output[] = "✓ Uses Edge headless print";
    }
    if (strpos($content, 'notepad.exe') !== false) {
        $output[] = "✓ Has Notepad fallback";
    }
} else {
    $output[] = "✗ File NOT found: api/simple-print.php";
}
$output[] = "";

// 4. Check PrintServiceClient
$output[] = "=== PRINT-SERVICE-CLIENT.JS CHECK ===";
if (file_exists(__DIR__ . '/assets/js/print-service-client.js')) {
    $output[] = "✓ File exists: assets/js/print-service-client.js";
    $content = file_get_contents(__DIR__ . '/assets/js/print-service-client.js');
    if (strpos($content, 'api/simple-print.php') !== false) {
        $output[] = "✓ Calls /api/simple-print.php";
    } else {
        $output[] = "✗ Does NOT call /api/simple-print.php";
    }
} else {
    $output[] = "✗ File NOT found: assets/js/print-service-client.js";
}
$output[] = "";

// 5. Check purchases.php configuration
$output[] = "=== PURCHASES.PHP CHECK ===";
$purchases_content = file_get_contents(__DIR__ . '/modules/purchases/purchases.php');
if (strpos($purchases_content, 'printer_pembelian_type') !== false) {
    $output[] = "✓ Reads printer_pembelian_type";
} else {
    $output[] = "✗ Does NOT read printer_pembelian_type";
}
if (strpos($purchases_content, 'PRINTER_CONFIG_PURCHASE') !== false) {
    $output[] = "✓ Sets PRINTER_CONFIG_PURCHASE";
} else {
    $output[] = "✗ Does NOT set PRINTER_CONFIG_PURCHASE";
}
if (strpos($purchases_content, 'PrintServiceClient') !== false) {
    $output[] = "✓ Loads PrintServiceClient";
} else {
    $output[] = "✗ Does NOT load PrintServiceClient";
}
$output[] = "";

// 6. Check sales.php configuration
$output[] = "=== SALES.PHP CHECK ===";
$sales_content = file_get_contents(__DIR__ . '/modules/sales/sales.php');
if (strpos($sales_content, 'printer_struk_type') !== false) {
    $output[] = "✓ Reads printer_struk_type";
} else {
    $output[] = "✗ Does NOT read printer_struk_type";
}
if (strpos($sales_content, 'PRINTER_CONFIG') !== false) {
    $output[] = "✓ Sets PRINTER_CONFIG";
} else {
    $output[] = "✗ Does NOT set PRINTER_CONFIG";
}
if (strpos($sales_content, 'PrintServiceClient') !== false) {
    $output[] = "✓ Loads PrintServiceClient";
} else {
    $output[] = "✗ Does NOT load PrintServiceClient";
}
$output[] = "";

// 7. Recommendations
$output[] = "=== RECOMMENDATIONS ===";
if (empty($settings['printer_pembelian_type']) || empty($settings['printer_struk_type'])) {
    $output[] = "⚠ WARNING: Printer types not properly configured in database";
    $output[] = "  - Go to Pengaturan (Settings) and set printer types";
}
if (empty($settings['nama_printer_kecil']) || empty($settings['nama_printer_besar'])) {
    $output[] = "⚠ WARNING: Printer names not configured in database";
    $output[] = "  - Go to Pengaturan (Settings) and enter correct printer names";
}

// Console output
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Debug Print System</title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f5f5f5; padding: 20px; }
        .debug-box { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        pre { background: #f8f9fa; padding: 15px; border-radius: 5px; border: 1px solid #dee2e6; overflow-x: auto; }
        .check { font-family: monospace; margin: 5px 0; }
        .check.ok { color: green; }
        .check.err { color: red; }
        .check.warn { color: orange; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card mt-4">
            <div class="card-header bg-primary text-white">
                <h4><i class="fas fa-stethoscope"></i> Debug Print System</h4>
            </div>
            <div class="card-body">
                <pre><?php 
foreach ($output as $line) {
    if (strpos($line, '===') !== false) {
        echo "\n" . htmlspecialchars($line) . "\n";
    } else if (strpos($line, '✓') !== false) {
        echo '<span class="check ok">' . htmlspecialchars($line) . "</span>\n";
    } else if (strpos($line, '✗') !== false) {
        echo '<span class="check err">' . htmlspecialchars($line) . "</span>\n";
    } else if (strpos($line, '⚠') !== false) {
        echo '<span class="check warn">' . htmlspecialchars($line) . "</span>\n";
    } else {
        echo htmlspecialchars($line) . "\n";
    }
}
                ?></pre>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header bg-secondary text-white">
                <h4><i class="fas fa-tools"></i> Troubleshooting Steps</h4>
            </div>
            <div class="card-body">
                <ol>
                    <li><strong>Verify Database Settings</strong>
                        <ul>
                            <li>Check the debug output above - all should have ✓ marks</li>
                            <li>If printer names are NULL, go to Pengaturan (Settings) and configure them</li>
                        </ul>
                    </li>
                    <li><strong>Check Windows Printer Queue</strong>
                        <ul>
                            <li>Open Settings → Devices → Printers & Scanners</li>
                            <li>Or run: <code>Get-PrintJob -PrinterName "Canon G3010 series"</code> in PowerShell</li>
                        </ul>
                    </li>
                    <li><strong>Test Print Service Directly</strong>
                        <ul>
                            <li>Use the browser console on any print page</li>
                            <li>Run: <code>PrintServiceClient.sendToPrinter({printer_name: 'Canon G3010 series', html_content: '<h1>TEST</h1>', printer_type: 'large'})</code></li>
                        </ul>
                    </li>
                    <li><strong>Check PowerShell Execution</strong>
                        <ul>
                            <li>Run in PowerShell: <code>$net = New-Object -ComObject WScript.Network; $net.SetDefaultPrinter("Canon G3010 series"); notepad.exe /p "C:\temp\test.html"</code></li>
                        </ul>
                    </li>
                </ol>
            </div>
        </div>
    </div>
</body>
</html>
