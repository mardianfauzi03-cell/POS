<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../../config/db.php';

header('Content-Type: application/json');

$type = $_GET['type'] ?? ''; // 'penjualan' or 'pembelian'

if (empty($type) || !in_array($type, ['penjualan', 'pembelian'])) {
    echo json_encode(['error' => 'Tipe transaksi tidak valid']);
    exit;
}

$dates = [];

if ($type === 'penjualan') {
    $sql = "SELECT DISTINCT DATE(tanggal_penjualan) as tanggal 
            FROM penjualan 
            WHERE tanggal_penjualan IS NOT NULL 
            ORDER BY DATE(tanggal_penjualan) DESC";
} else {
    $sql = "SELECT DISTINCT DATE(tanggal_pembelian) as tanggal 
            FROM pembelian 
            WHERE tanggal_pembelian IS NOT NULL 
            ORDER BY DATE(tanggal_pembelian) DESC";
}

$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $dates[] = [
            'tanggal' => $row['tanggal'],
            'label' => date('d/m/Y', strtotime($row['tanggal']))
        ];
    }
} else {
    // Log error ke syslog atau error file
    error_log("Query error in get_transaction_dates.php: " . $conn->error);
    // Return error response
    http_response_code(500);
    echo json_encode(['dates' => [], 'error' => 'Database query failed']);
    exit;
}

echo json_encode(['dates' => $dates]);
?>
