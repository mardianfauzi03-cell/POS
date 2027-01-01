<?php

function getMenuAccessDefinitions() {
    return [
        'dashboard' => [
            'label' => 'Dashboard',
            'roles' => ['user', 'admin']
        ],
        'sales' => [
            'label' => 'Penjualan',
            'roles' => ['user', 'admin']
        ],
        'sales_edit_price' => [
            'label' => 'Penjualan - Ubah Harga Satuan Sementara (Di Kasir)',
            'roles' => ['admin']
        ],
        'receivables' => [
            'label' => 'Manajemen - Piutang',
            'roles' => ['user', 'admin']
        ],
        'products' => [
            'label' => 'Manajemen - Produk',
            'roles' => ['admin']
        ],
        'multisatuan' => [
            'label' => 'Manajemen - Multi Satuan',
            'roles' => ['admin']
        ],
        'barcode' => [
            'label' => 'Manajemen - Barcode & Cetak Label Harga',
            'roles' => ['admin']
        ],
        'bundles' => [
            'label' => 'Manajemen - Paket Bundling (Promo)',
            'roles' => ['admin']
        ],
        'customers' => [
            'label' => 'Manajemen - Pelanggan',
            'roles' => ['admin']
        ],
        'customer_levels' => [
            'label' => 'Manajemen - Level Pelanggan',
            'roles' => ['admin']
        ],
        'smart_pricing' => [
            'label' => 'Manajemen - Harga Bertingkat',
            'roles' => ['admin']
        ],
        'suppliers' => [
            'label' => 'Manajemen - Supplier',
            'roles' => ['admin']
        ],
        'users' => [
            'label' => 'Manajemen - Pengguna',
            'roles' => ['admin']
        ],
        'purchases' => [
            'label' => 'Pembelian',
            'roles' => ['admin']
        ],
        'discounts' => [
            'label' => 'Manajemen - Pengaturan Diskon',
            'roles' => ['admin']
        ],
        'sales_report' => [
            'label' => 'Laporan - Penjualan',
            'roles' => ['admin']
        ],
        'transaction_detail_report' => [
            'label' => 'Laporan - Detail Transaksi',
            'roles' => ['admin']
        ],
        'purchases_report' => [
            'label' => 'Laporan - Pembelian',
            'roles' => ['admin']
        ],
        'stock_report' => [
            'label' => 'Laporan - Stok',
            'roles' => ['admin']
        ],
        'receivables_report' => [
            'label' => 'Laporan - Piutang',
            'roles' => ['admin']
        ],
        'profit_report' => [
            'label' => 'Laporan - Keuntungan',
            'roles' => ['admin']
        ],
        'slip_keuangan' => [
            'label' => 'Laporan - Slip Pemasukan & Pengeluaran',
            'roles' => ['admin']
        ],
        'activity_log' => [
            'label' => 'Administrasi - Log Aktivitas',
            'roles' => ['admin']
        ],
        'stock_adjustment' => [
            'label' => 'Administrasi - Penyesuaian Stok',
            'roles' => ['admin']
        ],
        'po_barang' => [
            'label' => 'Pengiriman - PO Barang',
            'roles' => ['admin']
        ],
        'pengiriman_antar_toko' => [
            'label' => 'Pengiriman - Antar Toko',
            'roles' => ['admin']
        ],
        'laporan_pengiriman' => [
            'label' => 'Pengiriman - Laporan Pengiriman',
            'roles' => ['admin']
        ],
        'settings' => [
            'label' => 'Pengaturan (Akses Halaman Pengaturan)',
            'roles' => ['admin']
        ],
        'settings_view' => [
            'label' => 'Pengaturan - Lihat Pengaturan Umum',
            'roles' => ['admin']
        ],
        'settings_store_view' => [
            'label' => 'Pengaturan - Lihat Informasi Toko',
            'roles' => ['admin']
        ],
        'settings_store_edit' => [
            'label' => 'Pengaturan - Ubah Informasi Toko',
            'roles' => ['admin']
        ],
        'settings_printer_view' => [
            'label' => 'Printer - Lihat Pengaturan Printer',
            'roles' => ['admin']
        ],
        'settings_printer_connect' => [
            'label' => 'Printer - Hubungkan & Pilih HP Android',
            'roles' => ['admin']
        ],
        'settings_printer_config' => [
            'label' => 'Printer - Ubah Konfigurasi Printer',
            'roles' => ['admin']
        ],
        'settings_printer_test' => [
            'label' => 'Printer - Tes Koneksi & Cetak Struk Uji',
            'roles' => ['admin']
        ],
        'settings_printer_disconnect' => [
            'label' => 'Printer - Putuskan Koneksi Printer',
            'roles' => ['admin']
        ],
        'settings_printer_layout' => [
            'label' => 'Printer - Ubah Layout Printer',
            'roles' => ['admin']
        ],
        'settings_backup_view' => [
            'label' => 'Backup - Lihat Backup & Restore',
            'roles' => ['admin']
        ],
        'settings_backup_export' => [
            'label' => 'Backup - Download Backup',
            'roles' => ['admin']
        ],
        'settings_backup_restore' => [
            'label' => 'Backup - Restore Backup',
            'roles' => ['admin']
        ],
        'settings_user_management' => [
            'label' => 'Pengaturan - Atur Hak Akses Pengguna',
            'roles' => ['admin']
        ],
        'settings_price_sync' => [
            'label' => 'Pengaturan - Sinkronisasi Harga Antar Toko',
            'roles' => ['admin']
        ],
        'expenses' => [
            'label' => 'Pengeluaran',
            'roles' => ['admin']
        ],
        'retur_penjualan' => [
            'label' => 'Manajemen Retur - Retur Penjualan',
            'roles' => ['admin']
        ],
        'retur_pembelian' => [
            'label' => 'Manajemen Retur - Retur Pembelian',
            'roles' => ['admin']
        ],
        'retur_penjualan_report' => [
            'label' => 'Laporan Retur Penjualan',
            'roles' => ['admin']
        ],
        'retur_pembelian_report' => [
            'label' => 'Laporan Retur Pembelian',
            'roles' => ['admin']
        ],
        'shift' => [
            'label' => 'Shift Kasir',
            'roles' => ['user', 'admin']
        ],
        'setoran' => [
            'label' => 'Setoran Kas',
            'roles' => ['user', 'admin']
        ],
        'sales_by_product' => [
            'label' => 'Laporan - Penjualan per Produk',
            'roles' => ['admin']
        ],
        'stock_card' => [
            'label' => 'Laporan - Kartu Stok',
            'roles' => ['admin']
        ],
        'tax_report' => [
            'label' => 'Laporan - Pajak Penjualan & Modal',
            'roles' => ['admin']
        ],
        'bundle_report' => [
            'label' => 'Laporan - Penjualan Paket Bundling',
            'roles' => ['admin']
        ]
    ];
}

function ensureUserMenuAccessTable($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS user_menu_access (
        tenant_id INT NOT NULL,
        store_id INT NOT NULL,
        user_id INT NOT NULL,
        allowed_menu_keys TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id),
        KEY idx_uma_tenant_store (tenant_id, store_id),
        CONSTRAINT fk_user_menu_access_user FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    return $conn->query($sql) === true;
}

function getDefaultAllowedMenuKeysForRole($role) {
    $definitions = getMenuAccessDefinitions();
    $role = strtolower((string)$role);
    $defaults = [];

    foreach ($definitions as $key => $meta) {
        if (in_array($role, $meta['roles'], true)) {
            $defaults[] = $key;
        }
    }

    return $defaults;
}

function getUserAllowedMenuMap($conn, $userId, $role) {
    $role = strtolower((string)$role);
    $definitions = getMenuAccessDefinitions();

    // Default menu sesuai role jika tidak ada custom access
    $allowedKeys = getDefaultAllowedMenuKeysForRole($role);

    if ($role === 'admin') {
        return array_fill_keys(array_keys($definitions), true);
    }

    // Ambil custom menu access dari database (wajib scoped by tenant & store)
    if (!function_exists('getCurrentTenantId')) {
        @require_once __DIR__ . '/tenant_helper.php';
    }
    $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
    $sid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
    $stmt = null;
    if ($tid > 0 && $sid > 0) {
        $stmt = $conn->prepare("SELECT allowed_menu_keys FROM user_menu_access WHERE user_id = ? AND tenant_id = ? AND (store_id = ? OR store_id IS NULL OR store_id = 0) LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('iii', $userId, $tid, $sid);
        }
    } elseif ($tid > 0) {
        $stmt = $conn->prepare("SELECT allowed_menu_keys FROM user_menu_access WHERE user_id = ? AND tenant_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('ii', $userId, $tid);
        }
    }
    if ($stmt) {
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $csv = trim((string)($row['allowed_menu_keys'] ?? ''));
                if ($csv !== '') {
                    // Parse CSV dan gunakan sebagai allowed keys
                    $allowedKeys = array_filter(array_map('trim', explode(',', $csv)));
                }
            }
        }
        $stmt->close();
    }

    // Buat map untuk semua menu (tidak filter berdasarkan role)
    // Ini memungkinkan user melihat menu yang admin berikan, sekalipun bukan default untuk role mereka
    $allowedMap = [];
    foreach ($definitions as $key => $meta) {
        $allowedMap[$key] = in_array($key, $allowedKeys, true);
    }

    return $allowedMap;
}

function saveUserAllowedMenuKeys($conn, $userId, $selectedKeys, $role) {
    $definitions = getMenuAccessDefinitions();
    $role = strtolower((string)$role);

    if ($role === 'admin') {
        return true;
    }

    // Validasi dan kumpulkan menu keys yang dipilih
    // Hanya check apakah key ada di definitions, tidak perlu check role
    // Karena admin memiliki kontrol penuh untuk memberikan akses apapun
    $validKeys = [];
    foreach ((array)$selectedKeys as $key) {
        $k = trim((string)$key);
        if ($k !== '' && isset($definitions[$k])) {
            $validKeys[] = $k;
        }
    }

    $validKeys = array_values(array_unique($validKeys));
    $csv = implode(',', $validKeys);

    // Ambil tenant_id dan store_id dari pengguna target dalam tenant aktif (tanpa fallback ke 1)
    if (!function_exists('getCurrentTenantId')) {
        @require_once __DIR__ . '/tenant_helper.php';
    }
    $uTid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
    $uSid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
    if ($uTid <= 0 || $uSid <= 0) {
        return false;
    }
    $uStmt = @$conn->prepare("SELECT tenant_id, store_id FROM pengguna WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param('iii', $userId, $uTid, $uSid);
        $uStmt->execute();
        $uRow = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();
        if (!$uRow) {
            return false;
        }
        $uTid = (int)$uRow['tenant_id'];
        $uSid = (int)$uRow['store_id'];
    }
    if ($uTid <= 0 || $uSid <= 0) {
        return false;
    }

    $stmt = $conn->prepare("INSERT INTO user_menu_access (tenant_id, store_id, user_id, allowed_menu_keys) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE allowed_menu_keys = VALUES(allowed_menu_keys), updated_at = CURRENT_TIMESTAMP");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('iiis', $uTid, $uSid, $userId, $csv);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function canUserAccessMenu($allowedMap, $menuKey, $role) {
    if (strtolower((string)$role) === 'admin') {
        return true;
    }

    return !empty($allowedMap[$menuKey]);
}

function denyMenuAccess($menuKey = '') {
    http_response_code(403);
    $menuText = trim((string)$menuKey);
    $extra = $menuText !== '' ? (' untuk menu: ' . htmlspecialchars($menuText)) : '';

    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Akses Ditolak</title>';
    echo '<style>body{font-family:Arial,sans-serif;background:#f8f9fa;color:#222;padding:24px} .box{max-width:560px;margin:40px auto;background:#fff;border:1px solid #ddd;border-radius:8px;padding:20px} a{color:#0d6efd;text-decoration:none}</style>';
    echo '</head><body><div class="box">';
    echo '<h3>Akses Ditolak</h3>';
    echo '<p>Anda tidak memiliki izin untuk membuka halaman ini' . $extra . '.</p>';
    require_once __DIR__ . '/layout_helper.php';
    $logoutHref = htmlspecialchars(getAppBasePath() . '/logout.php');
    echo '<p><a href="javascript:history.back()">Kembali</a> | <a href="' . $logoutHref . '">Logout</a></p>';
    echo '</div></body></html>';
    exit;
}

function enforceMenuAccess($conn, $menuKey) {
    if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
        return;
    }

    // Lapisan 1: Cek Feature Gate paket tenant
    if (file_exists(__DIR__ . '/feature_gate_helper.php')) {
        require_once __DIR__ . '/feature_gate_helper.php';
        if (function_exists('enforceTenantFeature')) {
            enforceTenantFeature($conn, (string)$menuKey, false);
        }
    }

    // Lapisan 2: Cek Granular Permission jika user terikat ke role_id dengan role_permissions
    if (file_exists(__DIR__ . '/permission_helper.php')) {
        require_once __DIR__ . '/permission_helper.php';
        if (function_exists('hasPermission') && !empty($_SESSION['role_id'])) {
            if (!hasPermission($conn, (string)$menuKey, 'view')) {
                denyMenuAccess($menuKey);
            }
            return;
        }
    }

    $role = strtolower((string)($_SESSION['role'] ?? ''));
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

    if ($role === 'admin') {
        return;
    }

    if ($userId <= 0) {
        denyMenuAccess($menuKey);
    }

    ensureUserMenuAccessTable($conn);
    $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);

    if ($menuKey === 'settings') {
        $hasAnySettings = canUserAccessMenu($allowedMap, 'settings', $role);
        if (!$hasAnySettings) {
            foreach (['settings_view', 'settings_store_view', 'settings_store_edit', 'settings_printer_view', 'settings_printer_connect', 'settings_printer_config', 'settings_printer_test', 'settings_printer_disconnect', 'settings_printer_layout', 'settings_backup_view', 'settings_backup_export', 'settings_backup_restore', 'settings_user_management', 'settings_price_sync'] as $sk) {
                if (!empty($allowedMap[$sk])) {
                    $hasAnySettings = true;
                    break;
                }
            }
        }
        if (!$hasAnySettings) {
            denyMenuAccess($menuKey);
        }
        return;
    }

    if (!canUserAccessMenu($allowedMap, $menuKey, $role)) {
        denyMenuAccess($menuKey);
    }
}

if (!function_exists('hasSettingsPermission')) {
    function hasSettingsPermission($conn, string $permKey): bool {
        if (!isset($_SESSION['loggedin'])) {
            return false;
        }
        if ($permKey === 'settings_price_sync') {
            $psHelper = __DIR__ . '/price_sync_helper.php';
            if (file_exists($psHelper)) {
                require_once $psHelper;
                if (function_exists('isAdminPusat')) {
                    return isAdminPusat($conn);
                }
            }
            return false;
        }
        if (file_exists(__DIR__ . '/feature_gate_helper.php')) {
            require_once __DIR__ . '/feature_gate_helper.php';
            if (function_exists('hasTenantFeature') && !hasTenantFeature($conn, 'settings')) {
                return false;
            }
        }
        $role = strtolower((string)($_SESSION['role'] ?? ''));
        if ($role === 'admin') {
            return true;
        }
        $roleId = isset($_SESSION['role_id']) ? (int)$_SESSION['role_id'] : 0;
        if ($roleId > 0) {
            if (!function_exists('getCurrentTenantId')) {
                @require_once __DIR__ . '/tenant_helper.php';
            }
            $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
            $stmtAdmin = ($tid > 0)
                ? @$conn->prepare("SELECT is_system_admin FROM roles WHERE id = ? AND tenant_id = ? LIMIT 1")
                : null;
            if ($stmtAdmin) {
                $stmtAdmin->bind_param('ii', $roleId, $tid);
                $stmtAdmin->execute();
                $rowAdmin = $stmtAdmin->get_result()->fetch_assoc();
                $stmtAdmin->close();
                if ($rowAdmin && (int)$rowAdmin['is_system_admin'] === 1) {
                    return true;
                }
            }
        }
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($userId <= 0) {
            return false;
        }
        ensureUserMenuAccessTable($conn);
        $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
        return !empty($allowedMap[$permKey]);
    }
}

if (!function_exists('resolveUserPostLoginRedirect')) {
    function resolveUserPostLoginRedirect($conn, array $userRow): ?string {
        $pref = strtolower(trim((string)($userRow['default_landing_page'] ?? 'dashboard')));
        if (!in_array($pref, ['dashboard', 'sales'], true)) {
            $pref = 'dashboard';
        }

        $role = strtolower((string)($_SESSION['role'] ?? ($userRow['peran'] ?? 'user')));
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (int)($userRow['id'] ?? 0);

        if (file_exists(__DIR__ . '/feature_gate_helper.php')) {
            require_once __DIR__ . '/feature_gate_helper.php';
        }
        if (file_exists(__DIR__ . '/permission_helper.php')) {
            require_once __DIR__ . '/permission_helper.php';
        }

        $canAccessMenu = function (string $menuKey) use ($conn, $role, $userId): bool {
            if (function_exists('hasTenantFeature') && !hasTenantFeature($conn, $menuKey)) {
                return false;
            }
            if ($role === 'admin') {
                return true;
            }
            if (!empty($_SESSION['role_id']) && function_exists('hasPermission')) {
                return hasPermission($conn, $menuKey, 'view');
            }
            ensureUserMenuAccessTable($conn);
            $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
            return canUserAccessMenu($allowedMap, $menuKey, $role);
        };

        $routes = [
            'dashboard' => '../index.php',
            'sales'     => '../modules/sales/sales.php',
        ];

        if ($canAccessMenu($pref)) {
            return $routes[$pref];
        }

        $fallbackOrder = $pref === 'sales' ? ['dashboard'] : ['sales'];
        foreach ($fallbackOrder as $altKey) {
            if ($canAccessMenu($altKey)) {
                return $routes[$altKey];
            }
        }

        // Fallback to any other allowed primary module so user doesn't hit an access loop
        $extraRoutes = [
            'products' => '../modules/products/products.php',
            'purchases' => '../modules/purchases/purchases.php',
            'receivables' => '../piutang.php',
            'settings' => '../modules/settings/settings.php',
        ];
        foreach ($extraRoutes as $k => $path) {
            if ($canAccessMenu($k)) {
                return $path;
            }
        }
        if (function_exists('canAccessAnyAppSettingsTab') && canAccessAnyAppSettingsTab($conn)) {
            return '../modules/settings/settings.php';
        }

        return null;
    }
}

if (!function_exists('canAccessAnyAppSettingsTab')) {
    function canAccessAnyAppSettingsTab($conn): bool {
        foreach ([
            'settings_view', 'settings_store_view', 'settings_store_edit',
            'settings_printer_view', 'settings_printer_connect', 'settings_printer_config',
            'settings_printer_test', 'settings_printer_disconnect', 'settings_printer_layout',
            'settings_backup_view', 'settings_backup_export', 'settings_backup_restore',
            'settings_user_management', 'settings_price_sync'
        ] as $pk) {
            if (hasSettingsPermission($conn, $pk)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('canEditSalesUnitPrice')) {
    function canEditSalesUnitPrice($conn) {
        if (!isset($_SESSION['loggedin'])) {
            return false;
        }
        if (file_exists(__DIR__ . '/feature_gate_helper.php')) {
            require_once __DIR__ . '/feature_gate_helper.php';
            if (function_exists('hasTenantFeature') && !hasTenantFeature($conn, 'sales')) {
                return false;
            }
        }
        $role = strtolower((string)($_SESSION['role'] ?? ''));
        if ($role === 'admin') {
            return true;
        }
        $roleId = isset($_SESSION['role_id']) ? (int)$_SESSION['role_id'] : 0;
        if ($roleId > 0) {
            if (!function_exists('getCurrentTenantId')) {
                @require_once __DIR__ . '/tenant_helper.php';
            }
            $tid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
            $stmtAdmin = ($tid > 0)
                ? @$conn->prepare("SELECT is_system_admin FROM roles WHERE id = ? AND tenant_id = ? LIMIT 1")
                : null;
            if ($stmtAdmin) {
                $stmtAdmin->bind_param('ii', $roleId, $tid);
                $stmtAdmin->execute();
                $rowAdmin = $stmtAdmin->get_result()->fetch_assoc();
                $stmtAdmin->close();
                if ($rowAdmin && (int)$rowAdmin['is_system_admin'] === 1) {
                    return true;
                }
            }
        }
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($userId <= 0) {
            return false;
        }
        ensureUserMenuAccessTable($conn);
        $allowedMap = getUserAllowedMenuMap($conn, $userId, $role);
        return !empty($allowedMap['sales_edit_price']);
    }
}
