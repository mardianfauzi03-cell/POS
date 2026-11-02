<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Check menu access untuk purchases
$role = strtolower((string)($_SESSION['role'] ?? ''));
if ($role !== 'admin') {
    ensureUserMenuAccessTable($conn);
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
    if (!canUserAccessMenu($allowedMap, 'purchases', $role)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

try {
    $today = date('Ymd');
    $prefix = 'SJ-' . $today . '-';

    $stmt = $conn->prepare("SELECT nomor_pembelian FROM pembelian WHERE nomor_pembelian LIKE CONCAT(?, '%') ORDER BY nomor_pembelian DESC LIMIT 1");
    $stmt->bind_param('s', $prefix);
    $stmt->execute();
    $result = $stmt->get_result();

    $next = 1;
    if ($row = $result->fetch_assoc()) {
        $last = $row['nomor_pembelian'];
        $parts = explode('-', $last);
        $lastNum = (int)end($parts);
        if ($lastNum > 0) {
            $next = $lastNum + 1;
        }
    }
    $stmt->close();

    $no_sj = $prefix . str_pad((string)$next, 3, '0', STR_PAD_LEFT);

    echo json_encode(['success' => true, 'no_sj' => $no_sj]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
