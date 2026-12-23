<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}
require_once '../../config/db.php';
require_once '../../helpers/log_helper.php';
require_once '../../helpers/tenant_helper.php';

header('Content-Type: application/json');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'] ?? null;
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

if (empty($id)) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    exit;
}

// Get retur details for logging
$stmt = $conn->prepare("SELECT nomor_retur, total_retur FROM retur_pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
$stmt->bind_param('iii', $id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    exit;
}

$retur = $result->fetch_assoc();
$stmt->close();

// Delete retur
$stmt = $conn->prepare("DELETE FROM retur_pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
$stmt->bind_param('iii', $id, $tenantId, $storeId);

if ($stmt->execute()) {
    // Log activity
    if ($user_id) {
        logActivity($conn, $user_id, "Hapus retur pembelian - {$retur['nomor_retur']}", "retur_pembelian", $id);
    }
    echo json_encode(['success' => true, 'message' => 'Retur berhasil dihapus']);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menghapus retur']);
}

$stmt->close();
?>
