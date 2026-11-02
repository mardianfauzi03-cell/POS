<?php
require_once __DIR__ . '/config/db.php';

echo "=== PENGATURAN TABLE COLUMNS ===\n\n";

$result = $conn->query("SHOW COLUMNS FROM pengaturan");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " (" . $row['Type'] . ")\n";
    }
}

echo "\n=== CURRENT PRINTER SETTINGS ===\n\n";

$settings = $conn->query("SELECT * FROM pengaturan WHERE id = 1")->fetch_assoc();
if ($settings) {
    echo "printer_struk_type: " . ($settings['printer_struk_type'] ?? 'NOT SET') . "\n";
    echo "printer_laporan_type: " . ($settings['printer_laporan_type'] ?? 'NOT SET') . "\n";
    echo "nama_printer_kecil: " . ($settings['nama_printer_kecil'] ?? 'NOT SET') . "\n";
    echo "nama_printer_besar: " . ($settings['nama_printer_besar'] ?? 'NOT SET') . "\n";
    echo "nama_printer_laporan: " . ($settings['nama_printer_laporan'] ?? 'NOT SET') . "\n";
}

$conn->close();
?>
