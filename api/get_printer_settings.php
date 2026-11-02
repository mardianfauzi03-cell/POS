<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized']));
}

header('Content-Type: application/json');

require_once __DIR__ . '/../config/db.php';

try {
    // Get printer settings from pengaturan table
    $query = "SELECT nama_printer_laporan, printer_laporan, auto_cut_thermal FROM pengaturan WHERE id = 1 LIMIT 1";
    $result = $conn->query($query);
    
    if (!$result || $result->num_rows === 0) {
        throw new Exception("Pengaturan printer tidak ditemukan");
    }
    
    $settings = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'printer_name' => $settings['nama_printer_laporan'] ?? '',
        'paper_size' => $settings['printer_laporan'] ?? 'A4',
        'auto_cut_thermal' => ((int)($settings['auto_cut_thermal'] ?? 0) === 1)
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
