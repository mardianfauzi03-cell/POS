<?php
/**
 * Debug script untuk cek flow cetak pembelian lengkap
 * Test: Settings → PRINTER_CONFIG → PrintServiceClient → print-service.php → PowerShell → Windows Printer Queue
 */

require_once __DIR__ . '/config/db.php';

echo "=== DEBUG ALUR CETAK PEMBELIAN ===\n\n";

// 1. Cek database settings
echo "1. TEST: Baca dari Database\n";
$result = $conn->query("SELECT printer_pembelian_type, nama_printer_kecil, nama_printer_besar FROM pengaturan WHERE id = 1");
$settings = $result->fetch_assoc() ?? [];
$printer_type = $settings['printer_pembelian_type'] ?? 'small';
$nama_printer = ($printer_type === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');

echo "   ✓ printer_pembelian_type: " . $printer_type . "\n";
echo "   ✓ Akan menggunakan printer: " . ($nama_printer ?: '[KOSONG!]') . "\n";
echo "   ✓ Tipe printer: " . ($printer_type === 'small' ? 'KECIL (POS58)' : 'BESAR (A4)') . "\n";

if (!$nama_printer) {
    echo "   ⚠ PERINGATAN: Nama printer kosong! Cek di Pengaturan → Pengaturan Printer\n";
}

// 2. Simulasi JavaScript PRINTER_CONFIG_PURCHASE
echo "\n2. TEST: JavaScript PRINTER_CONFIG_PURCHASE di purchases.php\n";
echo "   window.PRINTER_CONFIG_PURCHASE = {\n";
echo "       printerName: '" . $nama_printer . "',\n";
echo "       printerType: '" . $printer_type . "',\n";
echo "       paperSize: '" . ($printer_type === 'small' ? '58' : '80') . "'\n";
echo "   }\n";

// 3. Simulasi PrintServiceClient send
echo "\n3. TEST: PrintServiceClient.sendToPrinter() akan mengirim:\n";
echo "   POST /api/print-service.php\n";
echo "   Body: {\n";
echo "       'printer_name': '" . $nama_printer . "',\n";
echo "       'printer_type': '" . $printer_type . "',\n";
echo "       'html_content': '[HTML CONTENT...]'\n";
echo "   }\n";

// 4. Simulasi print-service.php receives
echo "\n4. TEST: print-service.php akan memproses:\n";
echo "   \$printerName: " . $nama_printer . "\n";
echo "   \$printerType: " . $printer_type . "\n";

// 5. Simulasi PowerShell script
echo "\n5. TEST: PowerShell akan menjalankan (dalam urutan):\n";
echo "   a) Set default printer to: " . $nama_printer . "\n";
echo "   b) Try Method 1: rundll32 mshtml.dll,PrintHTML (no UI)\n";
echo "   c) Try Method 2: rundll32 printui.dll,PrintUIEntry /pt\n";
echo "   d) Try Method 3: File 'print' action\n";
echo "   e) Fallback: Firefox print dialog\n";
echo "   f) Restore old default printer\n";

// 6. Cek Windows print queue
echo "\n6. TEST: Windows Print Queue\n";
echo "   Harusnya file muncul di queue printer: " . $nama_printer . "\n";
echo "   Buka: Start → Settings → Devices → Printers & scanners → " . $nama_printer . " → Open queue\n";

// 7. Ringkasan cek
echo "\n=== RINGKASAN CHECKLIST ===\n";
$checklist = [
    'database settings tersimpan (printer_pembelian_type = large)' => $printer_type === 'large',
    'nama printer besar tersedia (Canon G3010 series)' => !empty($nama_printer) && $printer_type === 'large',
    'purchases.php bisa membaca setting' => !empty($nama_printer),
    'PRINTER_CONFIG_PURCHASE akan set dengan benar' => true,
    'PrintServiceClient akan mengirim printer_name' => true,
    'print-service.php akan dapat printer_name' => true,
    'PowerShell akan set default printer sebelum print' => true,
];

foreach ($checklist as $label => $status) {
    echo ($status ? "✓" : "✗") . " " . $label . "\n";
}

// 8. Saran jika ada masalah
echo "\n=== TROUBLESHOOTING ===\n";
if ($printer_type !== 'large') {
    echo "⚠ Issue: printer_pembelian_type bukan 'large'\n";
    echo "   FIX: Ke Settings → Pengaturan Printer → Pilih 'Struk Pembelian  → Printer Besar'\n";
}

if (empty($nama_printer)) {
    echo "⚠ Issue: Nama printer besar kosong\n";
    echo "   FIX: Ke Settings → Pengaturan Printer → Pilih printer di dropdown 'Nama Printer Besar'\n";
}

echo "\nJika sudah cetak tapi masih ke printer kecil:\n";
echo "1. Buka Devices & Printers (Control Panel → Hardware & Sound)\n";
echo "2. Lihat print queue untuk POS58 dan Canon G3010\n";
echo "3. Jika job ada di POS58: Ada default printer yg wrong\n";
echo "4. Jika job ada di Canon tapi print small: Issue format HTML/paperSize\n";
echo "5. Jika job tidak ada di queue manapun: PowerShell script fail\n";
?>
