<?php
/**
 * Granular Role & Permission Helper
 * Mendukung aksi: view, create, edit, delete, export, print, approval.
 * Selalu mengecek Feature Gate paket tenant terlebih dahulu sebelum mengecek izin role.
 */

require_once __DIR__ . '/feature_gate_helper.php';
require_once __DIR__ . '/menu_access_helper.php';

if (!function_exists('getPermissionActions')) {
    function getPermissionActions(): array {
        return ['view', 'create', 'edit', 'delete', 'export', 'print', 'approval'];
    }
}

if (!function_exists('getTenantRoles')) {
    function getTenantRoles(mysqli $conn, ?int $tenantId = null): array {
        if (!function_exists('getCurrentTenantId')) {
            @require_once __DIR__ . '/tenant_helper.php';
        }
        $tid = $tenantId !== null ? $tenantId : (function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0);
        if ($tid <= 0) {
            return [];
        }
        $roles = [];
        $stmt = $conn->prepare("SELECT id, role_name, is_system_admin, created_at FROM roles WHERE tenant_id = ? ORDER BY is_system_admin DESC, role_name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $roles[] = $row;
            }
            $stmt->close();
        }
        return $roles;
    }
}

if (!function_exists('getRolePermissionsMap')) {
    function getRolePermissionsMap(mysqli $conn, int $roleId): array {
        static $cache = [];
        if ($roleId <= 0) return [];
        if (isset($cache[$roleId])) return $cache[$roleId];

        $map = [];
        $stmt = $conn->prepare("SELECT module_key, can_view, can_create, can_edit, can_delete, can_export, can_print, can_approval FROM role_permissions WHERE role_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $roleId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $map[(string)$row['module_key']] = [
                    'view'     => (int)$row['can_view'] === 1,
                    'create'   => (int)$row['can_create'] === 1,
                    'edit'     => (int)$row['can_edit'] === 1,
                    'delete'   => (int)$row['can_delete'] === 1,
                    'export'   => (int)$row['can_export'] === 1,
                    'print'    => (int)$row['can_print'] === 1,
                    'approval' => (int)$row['can_approval'] === 1,
                ];
            }
            $stmt->close();
        }
        $cache[$roleId] = $map;
        return $cache[$roleId];
    }
}

if (!function_exists('hasPermission')) {
    function hasPermission(mysqli $conn, string $moduleKey, string $action = 'view'): bool {
        // 1. Cek apakah fitur aktif di paket tenant
        if (!hasTenantFeature($conn, $moduleKey)) {
            return false;
        }

        $action = strtolower(trim($action));
        if (!in_array($action, getPermissionActions(), true)) {
            $action = 'view';
        }

        // 2. Admin Toko (legacy role='admin' atau role.is_system_admin=1) memiliki semua izin untuk fitur yang aktif
        $legacyRole = strtolower((string)($_SESSION['role'] ?? ''));
        $roleId = (int)($_SESSION['role_id'] ?? 0);

        if ($roleId > 0) {
            if (!function_exists('getCurrentTenantId')) {
                @require_once __DIR__ . '/tenant_helper.php';
            }
            $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
            $stmtAdmin = ($tid > 0)
                ? @$conn->prepare("SELECT is_system_admin FROM roles WHERE id = ? AND tenant_id = ? LIMIT 1")
                : null;
            if ($stmtAdmin) {
                $stmtAdmin->bind_param("ii", $roleId, $tid);
                $stmtAdmin->execute();
                $rowAdmin = $stmtAdmin->get_result()->fetch_assoc();
                $stmtAdmin->close();
                if ($rowAdmin && (int)$rowAdmin['is_system_admin'] === 1) {
                    return true;
                }
            }

            $permMap = getRolePermissionsMap($conn, $roleId);
            if (!empty($permMap)) {
                if (!empty($permMap[$moduleKey][$action])) {
                    return true;
                }
                // Jika Admin mencentang menu di user_menu_access untuk user ini, izinkan view/akses dasar
                if ($action === 'view') {
                    $userId = (int)($_SESSION['user_id'] ?? 0);
                    if ($userId > 0) {
                        $allowedMap = getUserAllowedMenuMap($conn, $userId, $legacyRole);
                        if (!empty($allowedMap[$moduleKey])) {
                            return true;
                        }
                    }
                }
                return false;
            }
        }

        if ($legacyRole === 'admin') {
            return true;
        }

        // 3. Fallback ke user_menu_access untuk kompatibilitas user lama
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) return false;
        $allowedMap = getUserAllowedMenuMap($conn, $userId, $legacyRole);
        return !empty($allowedMap[$moduleKey]);
    }
}

if (!function_exists('enforcePermission')) {
    function enforcePermission(mysqli $conn, string $moduleKey, string $action = 'view', bool $isAjax = false): void {
        enforceTenantFeature($conn, $moduleKey, $isAjax);
        if (!hasPermission($conn, $moduleKey, $action)) {
            http_response_code(403);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki izin (' . $action . ') untuk modul ini.']);
                exit;
            }
            denyMenuAccess($moduleKey . ' (' . $action . ')');
        }
    }
}
