<?php
/**
 * Creator Identity Helper
 * - Resolves the authenticated creator user ID from the active session ONLY.
 * - Never falls back to user ID 1 or the first row in `pengguna`.
 * - Resolves missing/deleted creator names safely to "Pengguna tidak diketahui".
 */

if (!function_exists('getAuthenticatedCreatorUserId')) {
    function getAuthenticatedCreatorUserId($conn) {
        $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($uid > 0) {
            return $uid;
        }
        $uname = trim((string)($_SESSION['username'] ?? ''));
        if ($uname !== '' && $conn instanceof mysqli) {
            try {
                $stmt = $conn->prepare('SELECT id FROM pengguna WHERE nama_pengguna = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('s', $uname);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
                    $stmt->close();
                    if ($row && (int)$row['id'] > 0) {
                        return (int)$row['id'];
                    }
                }
            } catch (Throwable $e) {
                error_log('getAuthenticatedCreatorUserId lookup error: ' . $e->getMessage());
            }
        }
        return null;
    }
}

if (!function_exists('resolveCreatorDisplayName')) {
    function resolveCreatorDisplayName($rawName) {
        $name = trim((string)($rawName ?? ''));
        return $name !== '' ? $name : 'Pengguna tidak diketahui';
    }
}

if (!function_exists('ensurePurchaseCreatorColumn')) {
    function ensurePurchaseCreatorColumn($conn) {
        static $checked = null;
        if ($checked !== null) {
            return $checked;
        }
        try {
            $res = $conn->query("SHOW COLUMNS FROM pembelian LIKE 'dibuat_oleh'");
            if ($res && $res->num_rows > 0) {
                $checked = true;
                return true;
            }
            $checked = (bool)$conn->query("ALTER TABLE pembelian ADD COLUMN dibuat_oleh INT NULL DEFAULT NULL AFTER status_pembayaran");
            return $checked;
        } catch (Throwable $e) {
            error_log('ensurePurchaseCreatorColumn error: ' . $e->getMessage());
            $checked = false;
            return false;
        }
    }
}
