<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
ob_start();

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => false, 'products' => []]);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($query)) {
    // Return products in active store if no query
    $sql = "SELECT id, nama, kode, kode_bar, stok, satuan_default FROM produk WHERE tenant_id = ? AND store_id = ? ORDER BY nama LIMIT 20";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $tenantId, $storeId);
} else {
    // Search products by name, code, or barcode in active store
    $search = "%$query%";
    $sql = "SELECT id, nama, kode, kode_bar, stok, satuan_default FROM produk 
            WHERE tenant_id = ? AND store_id = ? AND (nama LIKE ? OR kode LIKE ? OR kode_bar LIKE ?)
            ORDER BY nama LIMIT 20";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iisss", $tenantId, $storeId, $search, $search, $search);
}

$stmt->execute();
$result = $stmt->get_result();
$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = [
        'id' => intval($row['id']),
        'nama' => htmlspecialchars($row['nama']),
        'kode' => htmlspecialchars($row['kode'] ?? '-'),
        'kode_bar' => htmlspecialchars($row['kode_bar'] ?? ''),
        'stok' => intval($row['stok'] ?? 0),
        'satuan_default' => htmlspecialchars($row['satuan_default'] ?? 'pcs')
    ];
}

if (ob_get_length()) { ob_clean(); }
echo json_encode([
    'success' => true,
    'products' => $products
]);

$stmt->close();
$conn->close();
exit;
