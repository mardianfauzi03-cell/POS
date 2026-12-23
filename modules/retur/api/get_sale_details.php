<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';
require_once '../../../helpers/tenant_helper.php';

header('Content-Type: application/json');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

// Check menu access untuk retur penjualan
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'retur_penjualan', $role)) {
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

$id = $_GET['id'] ?? null;

if (empty($id)) {
    echo json_encode(['error' => 'ID tidak valid']);
    exit;
}

$stmt = $conn->prepare("SELECT 
                            p.id, 
                            p.nomor_struk, 
                            p.produk_id,
                            pd.nama as nama_produk, 
                            pd.harga_jual, 
                            COALESCE(pd.is_bundle, 0) as is_bundle,
                            p.satuan_digunakan,
                            p.jumlah,
                            p.total
                        FROM penjualan p 
                        LEFT JOIN produk pd ON p.produk_id = pd.id 
                        WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? 
                        LIMIT 1");
$stmt->bind_param('iii', $id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    if ((int)($data['is_bundle'] ?? 0) === 1) {
        $cStmt = $conn->prepare("SELECT bsd.component_product_id, cp.nama, bsd.quantity_per_bundle, bsd.satuan_digunakan, bsd.konversi, bsd.quantity_sold, bsd.returned_qty
                                 FROM bundle_sales_detail bsd
                                 JOIN produk cp ON cp.id = bsd.component_product_id AND cp.tenant_id = bsd.tenant_id AND cp.store_id = bsd.store_id
                                 WHERE bsd.nomor_struk = ? AND bsd.bundle_product_id = ? AND bsd.tenant_id = ? AND bsd.store_id = ?");
        $comps = [];
        if ($cStmt) {
            $cStmt->bind_param('siii', $data['nomor_struk'], $data['produk_id'], $tenantId, $storeId);
            $cStmt->execute();
            $cRes = $cStmt->get_result();
            while ($c = $cRes->fetch_assoc()) $comps[] = $c;
            $cStmt->close();
        }
        $data['bundle_components'] = $comps;
    }
    echo json_encode($data);
} else {
    echo json_encode(['error' => 'Data tidak ditemukan']);
}

$stmt->close();
?>
