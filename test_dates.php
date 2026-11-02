<?php
session_start();
$_SESSION['loggedin'] = true;

require_once 'config/db.php';

header('Content-Type: application/json; charset=utf-8');

// Test get_transaction_dates untuk pembelian
$type = 'pembelian';
$dates = [];

$sql = "SELECT DISTINCT DATE(tanggal_pembelian) as tanggal 
        FROM pembelian 
        WHERE tanggal_pembelian IS NOT NULL 
        ORDER BY tanggal_pembelian DESC";

$result = $conn->query($sql);

$debug = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $dates[] = [
            'tanggal' => $row['tanggal'],
            'label' => date('d/m/Y', strtotime($row['tanggal']))
        ];
    }
    $debug['success'] = true;
    $debug['rows'] = $result->num_rows;
} else {
    $debug['error'] = $conn->error;
    $debug['success'] = false;
}

$debug['dates'] = $dates;
$debug['total_dates'] = count($dates);

echo json_encode($debug, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
