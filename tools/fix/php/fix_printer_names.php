<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    die('Unauthorized');
}

require_once __DIR__ . '/db.php';

// Check printer settings in database
$result = $conn->query("SELECT 
    nama_printer_kecil, 
    nama_printer_besar,
    printer_struk_type,
    printer_pembelian_type,
    printer_laporan_type
FROM pengaturan WHERE id = 1");

$row = $result->fetch_assoc();

echo "<h3>Status Printer di Database:</h3>";
echo "<pre>";
echo "nama_printer_kecil: " . ($row['nama_printer_kecil'] ?? 'NULL') . "\n";
echo "nama_printer_besar: " . ($row['nama_printer_besar'] ?? 'NULL') . "\n";
echo "printer_struk_type: " . ($row['printer_struk_type'] ?? 'NULL') . "\n";
echo "printer_pembelian_type: " . ($row['printer_pembelian_type'] ?? 'NULL') . "\n";
echo "printer_laporan_type: " . ($row['printer_laporan_type'] ?? 'NULL') . "\n";
echo "</pre>";

// If printer names are empty, update with defaults
if (empty($row['nama_printer_kecil']) || empty($row['nama_printer_besar'])) {
    echo "<h3>Memperbarui dengan nilai default...</h3>";
    
    $nama_kecil = $row['nama_printer_kecil'] ?: 'POS58';
    $nama_besar = $row['nama_printer_besar'] ?: 'Canon G3010 series';
    
    $update = "UPDATE pengaturan SET 
        nama_printer_kecil = ?,
        nama_printer_besar = ?
    WHERE id = 1";
    
    $stmt = $conn->prepare($update);
    $stmt->bind_param('ss', $nama_kecil, $nama_besar);
    
    if ($stmt->execute()) {
        echo "✅ Berhasil diperbarui ke default printer names<br>";
        echo "Printer Kecil: " . $nama_kecil . "<br>";
        echo "Printer Besar: " . $nama_besar . "<br>";
    } else {
        echo "❌ Gagal update: " . $stmt->error . "<br>";
    }
    
    $stmt->close();
}

$conn->close();
?>
