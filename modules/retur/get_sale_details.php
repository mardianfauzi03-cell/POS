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

$stmt = $conn->prepare("SELECT 
                            p.id, 
                            p.nomor_struk, 
                            pd.nama as nama_produk, 
                            pd.harga_jual, 
                            p.satuan_digunakan,
                            p.jumlah
                        FROM penjualan p 
                        LEFT JOIN produk pd ON p.produk_id = pd.id 
                        WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ?
                        LIMIT 1");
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
