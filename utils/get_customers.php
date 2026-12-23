<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$term = isset($_GET['term']) ? $_GET['term'] : '';

$customers = [];

if (!empty($term)) {
    $term = '%' . $term . '%';
    $query = "SELECT id, nama, telepon FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND aktif = 1 AND (nama LIKE ? OR telepon LIKE ?) ORDER BY nama ASC LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('iiss', $tenantId, $storeId, $term, $term);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $customers[] = [
            'id' => $row['id'],
            'label' => $row['nama'] . ($row['telepon'] ? ' (' . $row['telepon'] . ')' : ''),
            'value' => $row['nama'],
            'telepon' => $row['telepon'] ?? ''
        ];
    }
    
    $stmt->close();
}

$conn->close();

header('Content-Type: application/json');
echo json_encode($customers);
?>
