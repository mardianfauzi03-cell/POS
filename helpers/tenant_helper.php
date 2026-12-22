<?php
/**
 * Tenant & Multi-Store Context Helper
 * Menjamin isolasi data berdasarkan tenant_id & store_id dari sesi server (tidak pernah dari input browser).
 */

require_once __DIR__ . '/../config/edition.php';

if (!function_exists('getCurrentTenantId')) {
    function getCurrentTenantId(): int {
        if (isset($_SESSION['tenant_id']) && (int)$_SESSION['tenant_id'] > 0) {
            return (int)$_SESSION['tenant_id'];
        }
        return isOfflineEdition() ? 1 : 0;
    }
}

if (!function_exists('getCurrentStoreId')) {
    function getCurrentStoreId(): int {
        if (isset($_SESSION['active_store_id']) && (int)$_SESSION['active_store_id'] > 0) {
            return (int)$_SESSION['active_store_id'];
        }
        if (isset($_SESSION['default_store_id']) && (int)$_SESSION['default_store_id'] > 0) {
            return (int)$_SESSION['default_store_id'];
        }
        return isOfflineEdition() ? 1 : 0;
    }
}

if (!function_exists('requireValidTenantContext')) {
    function requireValidTenantContext(bool $isAjax = false): int {
        $tenantId = getCurrentTenantId();
        if ($tenantId <= 0) {
            http_response_code(403);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Konteks tenant tidak valid. Silakan login ulang.']);
            } else {
                echo 'Akses ditolak: Konteks tenant tidak valid. Silakan login ulang.';
            }
            exit;
        }
        return $tenantId;
    }
}

if (!function_exists('getTenantUploadRelDir')) {
    function getTenantUploadRelDir(string $subDir = 'products', ?int $tenantId = null): string {
        $tid = $tenantId !== null && $tenantId > 0 ? $tenantId : max(1, getCurrentTenantId());
        $cleanSub = trim(preg_replace('/[^a-zA-Z0-9_-]/', '', $subDir), '/');
        if ($cleanSub === '') {
            $cleanSub = 'files';
        }
        return 'uploads/tenants/' . $tid . '/' . $cleanSub;
    }
}

if (!function_exists('getTenantStores')) {
    function getTenantStores(mysqli $conn, ?int $tenantId = null): array {
        $tid = $tenantId !== null && $tenantId > 0 ? $tenantId : getCurrentTenantId();
        if ($tid <= 0) return [];
        $stores = [];
        $stmt = $conn->prepare("SELECT id, store_code, store_name, address, phone, is_pusat, is_active FROM stores WHERE tenant_id = ? AND is_active = 1 ORDER BY is_pusat DESC, id ASC");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $stores[] = $row;
            }
            $stmt->close();
        }
        return $stores;
    }
}

if (!function_exists('switchActiveStore')) {
    function switchActiveStore(mysqli $conn, int $storeId): bool {
        $tid = getCurrentTenantId();
        if ($tid <= 0 || $storeId <= 0) return false;
        $stmt = $conn->prepare("SELECT id FROM stores WHERE id = ? AND tenant_id = ? AND is_active = 1 LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $storeId, $tid);
        $stmt->execute();
        $res = $stmt->get_result();
        $valid = $res && $res->num_rows > 0;
        $stmt->close();
        if ($valid) {
            $_SESSION['active_store_id'] = $storeId;
        }
        return $valid;
    }
}
