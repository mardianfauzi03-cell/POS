<?php
require_once __DIR__ . '/config/db.php';

echo "=== Debug Printer Settings ===\n\n";

// 1. Check table structure
echo "1. Struktur tabel pengaturan:\n";
$result = $conn->query("DESCRIBE pengaturan");
while ($row = $result->fetch_assoc()) {
    if (strpos($row['Field'], 'printer') !== false) {
        echo "   - {$row['Field']}: {$row['Type']}\n";
    }
}

// 2. Check current values
echo "\n2. Nilai pengaturan printer sekarang:\n";
$result = $conn->query("SELECT * FROM pengaturan WHERE id = 1");
if ($result && $row = $result->fetch_assoc()) {
    echo "   - printer_pembelian_type: " . ($row['printer_pembelian_type'] ?? 'NULL') . "\n";
    echo "   - nama_printer_kecil: " . ($row['nama_printer_kecil'] ?? 'NULL') . "\n";
    echo "   - nama_printer_besar: " . ($row['nama_printer_besar'] ?? 'NULL') . "\n";
} else {
    echo "   - Tidak ada record pengaturan!\n";
}

// 3. Test query dari purchases.php
echo "\n3. Simulasi query di purchases.php:\n";
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [];
$printer_type = $settings['printer_pembelian_type'] ?? 'small';
$nama_printer = ($printer_type === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');

echo "   - \$printer_type: " . $printer_type . "\n";
echo "   - \$nama_printer: " . $nama_printer . "\n";
echo "   - Akan cetak ke: " . ($printer_type === 'small' ? 'PRINTER KECIL' : 'PRINTER BESAR') . "\n";
?>
