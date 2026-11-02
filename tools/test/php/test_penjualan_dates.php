<?php
session_start();
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../../config/db.php';
header('Content-Type: application/json; charset=utf-8');

// Test get_transaction_dates untuk penjualan
$type = 'penjualan';
$dates = [];

$sql = "SELECT DISTINCT DATE(tanggal_penjualan) as tanggal 
        FROM penjualan 
        WHERE tanggal_penjualan IS NOT NULL 
        ORDER BY tanggal_penjualan DESC";

$result = $conn->query($sql);

if (!$result) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $conn->error,
        'dates' => []
    ]);
    exit;
}

while ($row = $result->fetch_assoc()) {
    $dates[] = [
        'tanggal' => $row['tanggal'],
        'label' => date('d/m/Y', strtotime($row['tanggal']))
    ];
}

// This should be valid JSON
echo json_encode(['dates' => $dates]);
?>
