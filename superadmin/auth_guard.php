<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/csrf_helper.php';

// Super Admin hanya boleh diakses pada server pusat Online Edition
if (function_exists('isOfflineEdition') && isOfflineEdition()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Akses ditolak: Portal Super Admin tidak tersedia pada Offline Edition.');
}

if (!function_exists('requireSuperAdmin')) {
    function requireSuperAdmin(bool $isApi = false): int {
        if (empty($_SESSION['super_admin_loggedin']) || empty($_SESSION['super_admin_id'])) {
            if ($isApi) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['success' => false, 'message' => 'Unauthorized: Sesi Super Admin tidak valid.']));
            }
            header('Location: login.php');
            exit;
        }
        global $conn;
        $saId = (int)$_SESSION['super_admin_id'];
        $chk = @$conn->prepare("SELECT is_active FROM super_admins WHERE id = ? LIMIT 1");
        if (!$chk) {
            if ($isApi) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['success' => false, 'message' => 'Gagal memverifikasi akun Super Admin.']));
            }
            header('Location: login.php');
            exit;
        }
        $chk->bind_param("i", $saId);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$row || (int)$row['is_active'] !== 1) {
            unset($_SESSION['super_admin_loggedin'], $_SESSION['super_admin_id'], $_SESSION['super_admin_username'], $_SESSION['super_admin_name'], $_SESSION['is_super_admin']);
            if ($isApi) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['success' => false, 'message' => 'Unauthorized: Akun Super Admin nonaktif.']));
            }
            header('Location: login.php');
            exit;
        }
        return $saId;
    }
}

if (!function_exists('logPlatformAudit')) {
    function logPlatformAudit(mysqli $conn, string $action, ?int $tenantId = null, ?string $targetType = null, ?string $targetId = null, array $details = []): void {
        $actorId = isset($_SESSION['super_admin_id']) ? (int)$_SESSION['super_admin_id'] : null;
        $actorType = $actorId ? 'super_admin' : 'system';
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
        $json = !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;
        $stmt = @$conn->prepare("INSERT INTO platform_audit_logs (actor_type, actor_id, tenant_id, action, target_type, target_id, details_json, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("siisssss", $actorType, $actorId, $tenantId, $action, $targetType, $targetId, $json, $ip);
            if (!$stmt->execute()) {
                error_log('logPlatformAudit execute failed: ' . $stmt->error);
            }
            $stmt->close();
        } else {
            error_log('logPlatformAudit prepare failed: ' . $conn->error);
        }
    }
}
