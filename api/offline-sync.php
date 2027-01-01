<?php
/**
 * Offline Policy, Monitoring & Conflict Resolution API
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'session_expired' => true, 'message' => 'Sesi login tidak aktif.']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/offline_policy_helper.php';
require_once __DIR__ . '/../helpers/log_helper.php';

$tenantId = (int)requireValidTenantContext(true);
$activeStoreId = (int)getCurrentStoreId();
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
$userName = (string)($_SESSION['username'] ?? '');
$isPusat = isAdminPusat($conn);

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? 'get_policy'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tok = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($tok)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF token tidak valid.']);
        exit;
    }
}

if ($action === 'get_policy') {
    echo json_encode([
        'success' => true,
        'can_edit' => $isPusat,
        'policy' => offline_get_policy($conn, $tenantId),
        'server_time' => time()
    ]);
    exit;
}

if ($action === 'save_policy') {
    if (!$isPusat) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Hanya Admin Pusat yang dapat mengubah pengaturan batas transaksi offline.']);
        exit;
    }
    $res = offline_save_policy($conn, $tenantId, $_POST, $userId, $userName);
    if (!empty($res['success']) && $userId) {
        logActivity($conn, $userId, 'Perbarui pengaturan batas transaksi offline', 'offline_policies', $tenantId);
    }
    echo json_encode($res);
    exit;
}

if ($action === 'monitoring') {
    $data = offline_get_monitoring_data($conn, $tenantId, $activeStoreId, $isPusat, [
        'store_id' => $_GET['store_id'] ?? 0,
        'date_start' => $_GET['date_start'] ?? '',
        'date_end' => $_GET['date_end'] ?? '',
        'kasir' => $_GET['kasir'] ?? '',
        'device' => $_GET['device'] ?? '',
        'status' => $_GET['status'] ?? ''
    ]);
    $stores = $isPusat ? getTenantStores($conn, $tenantId) : [];
    echo json_encode([
        'success' => true,
        'is_admin_pusat' => $isPusat,
        'active_store_id' => $activeStoreId,
        'stores' => $stores,
        'summary' => $data['summary'],
        'rows' => $data['rows']
    ]);
    exit;
}

if ($action === 'resolve_conflict') {
    if (!$isPusat) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Hanya Admin Pusat yang dapat menyelesaikan konflik stok offline.']);
        exit;
    }
    $syncId = (int)($_POST['sync_id'] ?? 0);
    $notes = trim((string)($_POST['conflict_notes'] ?? 'Ditinjau dan diselesaikan oleh Admin Pusat'));
    if ($syncId <= 0 || !offline_has_column($conn, 'penjualan_offline_sync', 'conflict_resolved')) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Data konflik tidak valid atau migrasi belum dijalankan.']);
        exit;
    }
    $stmt = $conn->prepare("UPDATE penjualan_offline_sync SET sync_status = 'synced', conflict_resolved = 1, conflict_notes = ?, resolved_by = ?, resolved_by_name = ?, resolved_at = NOW() WHERE id = ? AND tenant_id = ?");
    $stmt->bind_param('sisii', $notes, $userId, $userName, $syncId, $tenantId);
    $stmt->execute();
    $aff = $stmt->affected_rows;
    $stmt->close();
    if ($aff <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Data transaksi offline tidak ditemukan.']);
        exit;
    }
    if ($userId) {
        logActivity($conn, $userId, "Selesaikan konflik stok transaksi offline #{$syncId}", 'penjualan_offline_sync', $syncId);
    }
    echo json_encode(['success' => true, 'message' => 'Konflik stok transaksi offline ditandai selesai.']);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali.']);
