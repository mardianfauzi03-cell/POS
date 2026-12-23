<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("HTTP/1.1 401 Unauthorized");
    exit;
}

require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';
require_once '../../../helpers/log_helper.php';
require_once '../../../helpers/tenant_helper.php';

// Check menu access untuk retur pembelian
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'retur_pembelian', $role)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

header('Content-Type: application/json');
$tenantId = requireValidTenantContext(true);
$storeId = getCurrentStoreId();

$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? (int)$data['id'] : 0;
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    exit;
}

// Get retur details for logging and stok reversal
$stmt = $conn->prepare("SELECT nomor_retur, nomor_pembelian, produk_id, jumlah_retur, status FROM retur_pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
$stmt->bind_param('iii', $id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    exit;
}

$retur = $result->fetch_assoc();
$stmt->close();

$conn->begin_transaction();
try {
    $delStmt = $conn->prepare("DELETE FROM retur_pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $delStmt->bind_param('iii', $id, $tenantId, $storeId);
    if (!$delStmt->execute()) {
        throw new Exception('Gagal menghapus retur');
    }
    $delStmt->close();

    // Only reverse stock if status !== rejected
    $jumlah_retur = (int)($retur['jumlah_retur'] ?? 0);
    $produk_id = (int)($retur['produk_id'] ?? 0);
    if (strtolower((string)($retur['status'] ?? 'pending')) !== 'rejected' && $jumlah_retur > 0 && $produk_id > 0) {
        $reverse_stmt = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
        if ($reverse_stmt) {
            $reverse_stmt->bind_param('iiii', $jumlah_retur, $produk_id, $tenantId, $storeId);
            $reverse_stmt->execute();
            $reverse_stmt->close();
        }
    }
    $conn->commit();
    if ($user_id) {
        $desc = "Hapus retur pembelian - {$retur['nomor_retur']} dari nomor {$retur['nomor_pembelian']}";
        logActivity($conn, $user_id, $desc, "retur_pembelian", $id);
    }
    echo json_encode(['success' => true, 'message' => 'Retur berhasil dihapus']);
} catch (Throwable $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
