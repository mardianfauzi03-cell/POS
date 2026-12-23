<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

// Check if logged in
if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'exists' => false]);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$no_sj = trim($_GET['no_sj'] ?? '');

if (empty($no_sj)) {
    echo json_encode(['success' => true, 'exists' => false]);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id FROM pembelian WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    if (!$stmt) {
        throw new Exception('Database error');
    }
    
    $stmt->bind_param('sii', $no_sj, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $exists = $result->num_rows > 0;
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'exists' => $exists,
        'message' => $exists ? 'Nomor pembelian sudah ada di database' : 'Nomor pembelian tersedia'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'exists' => false,
        'message' => $e->getMessage()
    ]);
}
?>
