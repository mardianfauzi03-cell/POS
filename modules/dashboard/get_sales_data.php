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

$tenantId = (int)getCurrentTenantId();
$storeId = (int)getCurrentStoreId();

$query = "SELECT DATE(tanggal_transaksi) AS tanggal, COALESCE(SUM(subtotal), 0) AS total
          FROM transaksi_detail
          WHERE tenant_id = ? AND store_id = ? AND DATE(tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          GROUP BY DATE(tanggal_transaksi)
          ORDER BY DATE(tanggal_transaksi) ASC";

$stmt = $conn->prepare($query);
$dailyMap = [];
if ($stmt) {
    $stmt->bind_param('ii', $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($result && $row = $result->fetch_assoc()) {
        $dailyMap[$row['tanggal']] = (float)$row['total'];
    }
    $stmt->close();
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
