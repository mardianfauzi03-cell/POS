<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../config/db.php';
require_once '../../helpers/tenant_helper.php';

header('Content-Type: application/json');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$id = $_GET['id'] ?? null;

if (empty($id)) {
    echo json_encode(['error' => 'ID tidak valid']);
    exit;
}

// Get retur details with purchase information
$stmt = $conn->prepare("
    SELECT r.*, 
           p.jumlah as jumlah_asli,
           pd.kode_produk
    FROM retur_pembelian r 
    LEFT JOIN pembelian p ON r.pembelian_id = p.id
    LEFT JOIN produk pd ON r.produk_id = pd.id
    WHERE r.id = ? AND r.tenant_id = ? AND r.store_id = ? LIMIT 1
");
$stmt->bind_param('iii', $id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    echo json_encode($data);
} else {
    echo json_encode(['error' => 'Data tidak ditemukan']);
}

$stmt->close();
?>
