<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
ob_start();

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (ob_get_length()) { ob_clean(); }
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = strtolower((string)($_SESSION['role'] ?? ''));
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$allowedMap = ($role === 'admin') ? [] : getUserAllowedMenuMap($conn, $userId, $role);
if (($role !== 'admin' && $role !== 'manager') || !canUserAccessMenu($allowedMap, 'activity_log', $role)) {
    if (ob_get_length()) { ob_clean(); }
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}

if (isset($_GET['id'])) {
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();
    $id = intval($_GET['id']);
    
        $sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada,
                 p.nama_pengguna, p.peran
             FROM log_aktivitas la 
             LEFT JOIN pengguna p ON la.pengguna_id = p.id 
             WHERE la.id = ? AND la.tenant_id = ? AND la.store_id = ?";
    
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
                'deskripsi' => htmlspecialchars($row['deskripsi']),
                'tabel' => htmlspecialchars($row['tabel']),
                'tabel_id' => $row['tabel_id'] ? htmlspecialchars($row['tabel_id']) : null,
                'dibuat_pada' => $row['dibuat_pada'],
                'nama_pengguna' => htmlspecialchars($row['nama_pengguna'] ?? 'System'),
                'peran' => htmlspecialchars($row['peran'] ?? '-')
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
