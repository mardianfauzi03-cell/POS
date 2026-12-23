<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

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
    $tenantId = requireValidTenantContext(true);
    $storeId = getCurrentStoreId();
    $today = date('Ymd');
    $prefix = 'SJ-' . $today . '-';

    $stmt = $conn->prepare("SELECT nomor_pembelian FROM pembelian WHERE tenant_id = ? AND store_id = ? AND nomor_pembelian LIKE CONCAT(?, '%')");
    $stmt->bind_param('iis', $tenantId, $storeId, $prefix);
    $stmt->execute();
    $result = $stmt->get_result();

    $maxSeq = 0;
    while ($row = $result->fetch_assoc()) {
        $last = trim((string)($row['nomor_pembelian'] ?? ''));
        $suffix = substr($last, strlen($prefix));
        // Abaikan fallback lokal berformat HHMMSS (6 digit) agar nomor urut harian tidak meloncat
        if ($suffix !== '' && ctype_digit($suffix) && strlen($suffix) <= 4) {
            $num = (int)$suffix;
            if ($num > $maxSeq) {
                $maxSeq = $num;
            }
        }
    }
    $stmt->close();

    $next = $maxSeq + 1;
    $no_sj = $prefix . str_pad((string)$next, 3, '0', STR_PAD_LEFT);

    echo json_encode(['success' => true, 'no_sj' => $no_sj]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
