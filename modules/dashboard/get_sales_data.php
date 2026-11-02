<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json');
    echo json_encode(['labels' => [], 'values' => []]);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';

$labels = [];
$values = [];

$query = "SELECT DATE(tanggal_transaksi) AS tanggal, COALESCE(SUM(subtotal), 0) AS total
          FROM transaksi_detail
          WHERE DATE(tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          GROUP BY DATE(tanggal_transaksi)
          ORDER BY DATE(tanggal_transaksi) ASC";

$result = $conn->query($query);

$dailyMap = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $dailyMap[$row['tanggal']] = (float)$row['total'];
    }
}

for ($i = 29; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d/m', strtotime($date));
    $values[] = isset($dailyMap[$date]) ? $dailyMap[$date] : 0;
}

header('Content-Type: application/json');
echo json_encode([
    'labels' => $labels,
    'values' => $values
]);
