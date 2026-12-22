<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/csrf_helper.php';

if (!function_exists('requireSuperAdmin')) {
    function requireSuperAdmin(): int {
        if (empty($_SESSION['super_admin_loggedin']) || empty($_SESSION['super_admin_id'])) {
            header('Location: login.php');
            exit;
        }
        return (int)$_SESSION['super_admin_id'];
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
            $stmt->execute();
            $stmt->close();
        }
    }
}
