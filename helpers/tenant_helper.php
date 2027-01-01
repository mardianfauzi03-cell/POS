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
        // Jangan fallback ke default_store_id jika konteks toko aktif di Online sudah dibatalkan/tidak valid
        if (!isOfflineEdition()) {
            return 0;
        }
        if (isset($_SESSION['default_store_id']) && (int)$_SESSION['default_store_id'] > 0) {
            return (int)$_SESSION['default_store_id'];
        }
        return 1;
    }
}

if (!function_exists('requireValidTenantContext')) {
    function requireValidTenantContext(bool $isAjax = false): int {
        $tenantId = getCurrentTenantId();
        $storeId = getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            http_response_code(403);
            $msg = $tenantId <= 0
                ? 'Konteks tenant tidak valid. Silakan login ulang.'
                : 'Konteks toko tidak valid. Silakan login ulang.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                echo 'Akses ditolak: ' . $msg;
            }
            exit;
        }
        return $tenantId;
    }
}

if (!function_exists('getTenantUploadRelDir')) {
    function getTenantUploadRelDir(string $subDir = 'products', ?int $tenantId = null): string {
        $tid = $tenantId !== null && $tenantId > 0 ? $tenantId : getCurrentTenantId();
        if ($tid <= 0) {
            $tid = isOfflineEdition() ? 1 : 0;
        }
        if ($tid <= 0) {
            throw new RuntimeException('Konteks tenant tidak valid untuk direktori upload.');
        }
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
        $stmt = $conn->prepare("SELECT id, store_code, store_name, address, phone, is_pusat, is_active FROM stores WHERE tenant_id = ? AND is_active = 1 AND COALESCE(is_archived, 0) = 0 ORDER BY is_pusat DESC, id ASC");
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

if (!function_exists('isAdminPusat')) {
    /**
     * Validasi otoritatif Admin Pusat di backend berdasarkan database (bukan role string semata).
     * Mengembalikan true HANYA jika user login, berperan 'admin', dan toko default-nya (default_store_id / store_id)
     * adalah toko pusat (is_pusat = 1, aktif, tidak diarsipkan) pada tenant aktif.
     */
    function isAdminPusat(mysqli $conn): bool {
        if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
            return false;
        }
        $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
        if ($role !== 'admin') {
            return false;
        }
        $tenantId = getCurrentTenantId();
        $userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
        if ($tenantId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare("
            SELECT u.id
            FROM pengguna u
            JOIN stores s ON COALESCE(NULLIF(u.default_store_id, 0), u.store_id) = s.id AND s.tenant_id = u.tenant_id
            WHERE u.id = ? AND u.tenant_id = ? AND LOWER(TRIM(u.peran)) = 'admin'
              AND s.is_pusat = 1 AND s.is_active = 1 AND COALESCE(s.is_archived, 0) = 0
            LIMIT 1
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $userId, $tenantId);
        $stmt->execute();
        $ok = ($stmt->get_result()->num_rows > 0);
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('switchActiveStore')) {
    function switchActiveStore(mysqli $conn, int $storeId): bool {
        if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
            return false;
        }
        $tid = getCurrentTenantId();
        if ($tid <= 0 || $storeId <= 0) return false;

        // Hanya Admin Pusat yang diizinkan berpindah konteks toko aktif
        if (!isAdminPusat($conn)) {
            return false;
        }

        $stmt = $conn->prepare("SELECT id, store_name FROM stores WHERE id = ? AND tenant_id = ? AND is_active = 1 AND COALESCE(is_archived, 0) = 0 LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $storeId, $tid);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if ($row) {
            $_SESSION['active_store_id'] = $storeId;
            $_SESSION['active_store_name'] = (string)($row['store_name'] ?? '');
            if (function_exists('clearStoreSettingsCache')) {
                clearStoreSettingsCache();
            }
            return true;
        }
        return false;
    }
}

if (!function_exists('getTenantAndStoreIds')) {
    function getTenantAndStoreIds(): array {
        return [getCurrentTenantId(), getCurrentStoreId()];
    }
}

if (!function_exists('verifyRecordOwnership')) {
    function verifyRecordOwnership(mysqli $conn, string $table, int $id, bool $checkStore = false): bool {
        $allowedTables = [
            'produk', 'kategori', 'satuan', 'pelanggan', 'pemasok', 'level_pelanggan',
            'penjualan', 'pembelian', 'piutang', 'pengeluaran', 'shift_kasir', 'setoran_kas',
            'po_barang', 'pengiriman_antar_toko', 'retur_penjualan', 'retur_pembelian',
            'stok_opname', 'penyesuaian_stok', 'harga_bertingkat', 'discounts', 'pengguna',
            'log_aktivitas', 'print_jobs', 'android_printer_devices'
        ];
        if ($id <= 0 || !in_array($table, $allowedTables, true)) {
            return false;
        }
        $tid = getCurrentTenantId();
        if ($tid <= 0) return false;
        if ($checkStore) {
            $sid = getCurrentStoreId();
            if ($sid <= 0) return false;
            $stmt = @$conn->prepare("SELECT 1 FROM `$table` WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if (!$stmt) return false;
            $stmt->bind_param("iii", $id, $tid, $sid);
        } else {
            $stmt = @$conn->prepare("SELECT 1 FROM `$table` WHERE id = ? AND tenant_id = ? LIMIT 1");
            if (!$stmt) return false;
            $stmt->bind_param("ii", $id, $tid);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = $res && $res->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('isTenantApiOrAjaxRequest')) {
    function isTenantApiOrAjaxRequest(): bool {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            return true;
        }
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $ctype = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (strpos($accept, 'application/json') !== false || strpos($ctype, 'application/json') !== false) {
            return true;
        }
        $script = str_replace('\\', '/', strtolower((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if (strpos($script, '/api/') !== false) {
            return true;
        }
        $base = basename($script);
        if (substr($base, -8) === '_api.php') {
            return true;
        }
        foreach (['get_', 'process_', 'cancel_', 'delete_', 'update_', 'approve_', 'save_', 'search_', 'check_', 'generate_', 'import_', 'export_'] as $pfx) {
            if (strpos($base, $pfx) === 0) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('destroyCustomerSessionAndExit')) {
    function destroyCustomerSessionAndExit(string $message, bool $isJson, int $httpCode = 401): void {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            @setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        @session_destroy();

        if ($isJson) {
            http_response_code($httpCode);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'force_logout' => true,
                'message' => $message
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        @session_start();
        @session_regenerate_id(true);
        $_SESSION['error'] = $message;

        require_once __DIR__ . '/layout_helper.php';
        $loginUrl = rtrim((string)getAppBaseUrl(), '/') . '/auth/login.php';
        header('Location: ' . $loginUrl);
        exit;
    }
}

if (!function_exists('enforceAuthenticatedTenantSession')) {
    function enforceAuthenticatedTenantSession(mysqli $conn, bool $forceCheck = false): void {
        if (!$forceCheck && php_sapi_name() === 'cli') {
            return;
        }
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['loggedin']) || !empty($_SESSION['super_admin_loggedin'])) {
            return;
        }

        $script = str_replace('\\', '/', strtolower((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if (!$forceCheck && (strpos($script, '/superadmin/') !== false || strpos($script, '/auth/') !== false)) {
            return;
        }

        $isJson = isTenantApiOrAjaxRequest();
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $sessTid = (int)($_SESSION['tenant_id'] ?? 0);
        $sessSid = getCurrentStoreId();
        $sessSv  = (int)($_SESSION['tenant_session_version'] ?? 0);

        if ($userId <= 0 || $sessTid <= 0) {
            destroyCustomerSessionAndExit('Sesi akun tidak valid. Silakan login kembali.', $isJson, 401);
        }

        $row = null;
        try {
            $sql = "SELECT u.id AS uid, u.is_active AS user_active, u.tenant_id AS user_tenant_id,
                           t.id AS tid, t.status AS tenant_status, COALESCE(t.is_archived, 0) AS tenant_archived,
                           COALESCE(t.session_version, 1) AS tenant_sv,
                           s.id AS sid, s.is_active AS store_active, COALESCE(s.is_archived, 0) AS store_archived
                    FROM pengguna u
                    LEFT JOIN tenants t ON t.id = u.tenant_id
                    LEFT JOIN stores s ON s.id = ? AND s.tenant_id = t.id
                    WHERE u.id = ? AND u.tenant_id = ?
                    LIMIT 1";
            $st = @$conn->prepare($sql);
            if ($st) {
                $st->bind_param('iii', $sessSid, $userId, $sessTid);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
            }
        } catch (Throwable $e) {
            // Fallback bila kolom is_archived / session_version belum dimigrasi
            $sqlFb = "SELECT u.id AS uid, u.is_active AS user_active, u.tenant_id AS user_tenant_id,
                             t.id AS tid, t.status AS tenant_status, 0 AS tenant_archived,
                             1 AS tenant_sv,
                             s.id AS sid, s.is_active AS store_active, 0 AS store_archived
                      FROM pengguna u
                      LEFT JOIN tenants t ON t.id = u.tenant_id
                      LEFT JOIN stores s ON s.id = ? AND s.tenant_id = t.id
                      WHERE u.id = ? AND u.tenant_id = ?
                      LIMIT 1";
            $st = @$conn->prepare($sqlFb);
            if ($st) {
                $st->bind_param('iii', $sessSid, $userId, $sessTid);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
            }
        }

        if (!$row || (int)($row['user_active'] ?? 0) !== 1 || empty($row['tid'])) {
            destroyCustomerSessionAndExit('Akun atau data toko tidak ditemukan/dinonaktifkan. Hubungi pengelola aplikasi.', $isJson, 401);
        }

        $tStatus = strtolower(trim((string)($row['tenant_status'] ?? '')));
        $tArch   = (int)($row['tenant_archived'] ?? 0);
        $tSv     = (int)($row['tenant_sv'] ?? 1);

        if ($tStatus !== 'active' || $tArch === 1) {
            destroyCustomerSessionAndExit('Akses toko Anda sedang dinonaktifkan atau diarsipkan oleh Super Admin. Hubungi pengelola aplikasi.', $isJson, 401);
        }

        if ($sessSv > 0 && $tSv > 0 && $sessSv !== $tSv) {
            destroyCustomerSessionAndExit('Sesi Anda telah berakhir karena perubahan status toko oleh Super Admin. Silakan login kembali.', $isJson, 401);
        }

        // Validasi cabang aktif (stores)
        $sValid = !empty($row['sid']) && (int)($row['store_active'] ?? 0) === 1 && (int)($row['store_archived'] ?? 0) === 0;
        if (!$sValid) {
            unset($_SESSION['active_store_id'], $_SESSION['active_store_name']);
            if (function_exists('clearStoreSettingsCache')) {
                clearStoreSettingsCache();
            }

            if ($isJson) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'store_disabled' => true,
                    'message' => 'Cabang toko yang sedang aktif dinonaktifkan atau diarsipkan. Silakan pilih cabang lain atau login ulang.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Cek apakah ada cabang aktif lain milik tenant
            $otherStores = getTenantStores($conn, $sessTid);
            $base = basename($script);
            if (!empty($otherStores) && $base !== 'stores.php' && $base !== 'process_stores.php') {
                $_SESSION['alert'] = [
                    'type' => 'warning',
                    'message' => 'Cabang toko sebelumnya dinonaktifkan atau diarsipkan. Silakan pilih cabang aktif lain.'
                ];
                require_once __DIR__ . '/layout_helper.php';
                header('Location: ' . rtrim((string)getAppBaseUrl(), '/') . '/modules/settings/stores.php');
                exit;
            } elseif (empty($otherStores)) {
                destroyCustomerSessionAndExit('Cabang toko Anda sedang dinonaktifkan atau diarsipkan. Hubungi pengelola aplikasi.', false, 401);
            }
        }
    }
}
