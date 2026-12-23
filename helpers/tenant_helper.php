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
        $stmt = $conn->prepare("SELECT id, store_name FROM stores WHERE id = ? AND tenant_id = ? AND is_active = 1 LIMIT 1");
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
