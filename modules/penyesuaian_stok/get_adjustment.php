<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    $sql = "SELECT ps.id, ps.produk_id, ps.jumlah, ps.tipe_penyesuaian, ps.keterangan,
                   p.nama as produk_nama, p.kode
            FROM penyesuaian_stok ps
            LEFT JOIN produk p ON ps.produk_id = p.id AND p.tenant_id = ps.tenant_id AND p.store_id = ps.store_id
            WHERE ps.id = ? AND ps.tenant_id = ? AND ps.store_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => intval($row['id']),
                'produk_id' => intval($row['produk_id']),
                'produk_nama' => htmlspecialchars($row['produk_nama'] ?? 'Produk Dihapus'),
                'jumlah' => intval($row['jumlah']),
                'tipe_penyesuaian' => $row['tipe_penyesuaian'],
                'keterangan' => htmlspecialchars($row['keterangan'] ?? '')
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    }
    
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']);
}

$conn->close();
?>
