<?php
// Ambil nama toko dari database untuk ditampilkan di sidebar
if (!isset($conn)) {
    require_once __DIR__ . '/../config/db.php';
}
require_once __DIR__ . '/../helpers/menu_access_helper.php';
require_once __DIR__ . '/../helpers/feature_gate_helper.php';
require_once __DIR__ . '/../helpers/permission_helper.php';
require_once __DIR__ . '/../helpers/store_helper.php';
require_once __DIR__ . '/../helpers/layout_helper.php';

$currentUserRole = strtolower((string)($_SESSION['role'] ?? ''));
$currentUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$currentUsername = (string)($_SESSION['username'] ?? 'Kasir');
$menuAccessMap = [];

if ($currentUserRole === 'admin') {
    $menuAccessMap = array_fill_keys(array_keys(getMenuAccessDefinitions()), true);
} else {
    if ($currentUserId > 0) {
        ensureUserMenuAccessTable($conn);
        $menuAccessMap = getUserAllowedMenuMap($conn, $currentUserId, $currentUserRole);
    }
}

if (!function_exists('sidebarCanAccess')) {
    function sidebarCanAccess($menuAccessMap, $key, $role) {
        global $conn;
        if (isset($conn) && $conn instanceof mysqli) {
            if (!hasTenantFeature($conn, (string)$key)) {
                return false;
            }
            if (strtolower((string)$role) === 'admin') {
                return true;
            }
            if ((string)$key === 'settings' && function_exists('canAccessAnyAppSettingsTab') && canAccessAnyAppSettingsTab($conn)) {
                return true;
            }
            if (!empty($_SESSION['role_id']) && function_exists('hasPermission')) {
                if (hasPermission($conn, (string)$key, 'view')) {
                    return true;
                }
            }
        }
        return canUserAccessMenu($menuAccessMap, $key, $role);
    }
}

$storeSettingsSidebar = isset($conn) ? getStoreSettings($conn) : [];
$nama_toko = !empty($storeSettingsSidebar['nama_toko']) ? $storeSettingsSidebar['nama_toko'] : (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS');
$logo_toko = (string)($storeSettingsSidebar['logo_toko'] ?? '');
?>
<script>
window.POS_CURRENT_TENANT_ID = <?php echo function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : (int)($_SESSION['tenant_id'] ?? 0); ?>;
window.POS_CURRENT_STORE_ID = <?php echo function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : (int)($_SESSION['active_store_id'] ?? 0); ?>;
window.POS_CURRENT_STORE_NAME = <?php echo json_encode((string)$nama_toko); ?>;
</script>
<?php

// Dapatkan path dari URL untuk menentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
$current_path = (string)($_SERVER['REQUEST_URI'] ?? '');
$is_dashboard_active = ($current_page === 'index.php' && strpos($current_path, 'modules/') === false);

// Status untuk membuka dropdown secara server-side (lebih stabil daripada JS saja)
$is_purchases_active = (
    $current_page === 'purchases.php' ||
    (strpos($current_path, 'modules/purchases') !== false && $current_page !== 'suppliers.php')
);

$is_receivables_active = (
    $current_page === 'piutang.php' || $current_page === 'detail_piutang.php'
);

$is_management_active = (
    $current_page === 'products.php' || strpos($current_path, 'modules/products') !== false ||
    $current_page === 'kategori.php' || $current_page === 'multisatuan.php' ||
    $current_page === 'smart_pricing.php' || strpos($current_path, 'modules/smart_pricing') !== false ||
    $current_page === 'pelanggan.php' ||
    $current_page === 'customer_levels.php' || strpos($current_path, 'modules/customer_levels') !== false ||
    $current_page === 'suppliers.php' ||
    $current_page === 'users.php' || strpos($current_path, 'modules/users') !== false ||
    $is_receivables_active ||
    $current_page === 'discounts.php' || strpos($current_path, 'modules/discounts') !== false
);

// only mark the "Laporan" dropdown open when we are actually on one of the known
// report pages. the previous strpos check was too broad and could fire when
// query strings or other elements contained the substring "report".
$is_report_active = (
    in_array($current_page, [
        'sales_report.php',
        'sales_by_product.php',
        'purchases_report.php',
        'stock_report.php',
        'stock_card.php',
        'profit_report.php',
        'receivables_report.php',
        'slip_keuangan.php',
        'tax_report.php',
        'bundle_report.php'
    ], true) ||
    strpos($current_path, 'transaction_detail_report') !== false ||
    strpos($current_path, 'sales_by_product') !== false ||
    strpos($current_path, 'stock_card') !== false ||
    strpos($current_path, 'tax_report') !== false ||
    strpos($current_path, 'bundle_report') !== false ||
    $current_page === 'transactions.php'
);

$is_administration_active = (
    $current_page === 'log_aktivitas.php' || strpos($current_path, 'modules/log_aktivitas') !== false ||
    $current_page === 'penyesuaian_stok.php' || strpos($current_path, 'modules/penyesuaian_stok') !== false
);

$is_delivery_active = (
    $current_page === 'po_barang.php' || 
    $current_page === 'pengiriman_antar_toko.php' ||
    $current_page === 'laporan_pengiriman.php' ||
    strpos($current_path, 'po_barang') !== false ||
    strpos($current_path, 'pengiriman_antar_toko') !== false
);

$is_expenses_active = (
    $current_page === 'pengeluaran.php' || strpos($current_path, 'modules/expenses') !== false
);

$is_retur_active = (
    $current_page === 'retur_penjualan.php' || strpos($current_path, 'modules/retur') !== false ||
    $current_page === 'retur_pembelian.php'
);

// Dapatkan base path & URL dinamis sesuai folder aplikasi
$base_path = getAppBasePath();
$base_url = getAppBaseUrl();
$asset_ver = function_exists('getPosAssetVersion') ? getPosAssetVersion() : '2.5.0-2027010101';
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($base_url . '/assets/css/mobile-nav.css?v=' . $asset_ver); ?>">
<script>
    window.POS_BASE_PATH = <?php echo json_encode($base_path); ?>;
    window.POS_BASE_URL = <?php echo json_encode($base_url); ?>;
</script>
<div id="posGlobalOfflineBar" class="pos-global-offline-bar" role="status" aria-live="polite"></div>
<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <?php if (!empty($logo_toko) && file_exists(dirname(__DIR__) . '/' . ltrim(str_replace('\\', '/', $logo_toko), '/'))): ?>
            <div class="sidebar-brand-logo mb-2 text-center">
                <img src="<?php echo $base_url . '/' . htmlspecialchars(ltrim(str_replace('\\', '/', $logo_toko), '/')); ?>" alt="Logo Toko" style="max-height: 48px; max-width: 140px; object-fit: contain; border-radius: 4px; background: rgba(255,255,255,0.08); padding: 2px 6px;">
            </div>
        <?php endif; ?>
        <h4><?php echo htmlspecialchars($nama_toko); ?></h4>
        <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup Menu">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <ul class="sidebar-menu">
        <?php if (sidebarCanAccess($menuAccessMap, 'dashboard', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/index.php" class="<?php echo $is_dashboard_active ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
        <?php endif; ?>
        
        <?php if (sidebarCanAccess($menuAccessMap, 'sales', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/sales.php" class="<?php echo ($current_page === 'sales.php') ? 'active' : ''; ?>"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>
        <?php endif; ?>

        <?php if (sidebarCanAccess($menuAccessMap, 'shift', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/modules/shift/index.php" class="<?php echo (strpos($current_path, 'modules/shift') !== false) ? 'active' : ''; ?>"><i class="fas fa-user-clock"></i> Shift Kasir</a></li>
        <?php endif; ?>

        <?php if (sidebarCanAccess($menuAccessMap, 'setoran', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/modules/setoran/index.php" class="<?php echo (strpos($current_path, 'modules/setoran') !== false) ? 'active' : ''; ?>"><i class="fas fa-hand-holding-usd"></i> Setoran Kas</a></li>
        <?php endif; ?>
        
        <?php if (sidebarCanAccess($menuAccessMap, 'purchases', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/purchases.php" class="<?php echo $is_purchases_active ? 'active' : ''; ?>"><i class="fas fa-shopping-bag"></i> Pembelian</a></li>
        <?php endif; ?>

        <!-- Manajemen Menu - Tampilkan jika ada akses ke minimal satu submenu -->
        <?php 
        $canAccessManagement = sidebarCanAccess($menuAccessMap, 'products', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'barcode', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'multisatuan', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'bundles', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'smart_pricing', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'customers', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'customer_levels', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'suppliers', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'users', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'receivables', $currentUserRole) ||
                               sidebarCanAccess($menuAccessMap, 'discounts', $currentUserRole);
        ?>
        <?php if ($canAccessManagement): ?>
        <li class="dropdown <?php echo $is_management_active ? 'open' : ''; ?>" data-accordion-key="manajemen" data-route-active="<?php echo $is_management_active ? '1' : '0'; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_management_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_management_active ? 'true' : 'false'; ?>"><i class="fas fa-cogs"></i> <span>Manajemen</span></a>
            <ul class="dropdown-menu">
                <?php if (sidebarCanAccess($menuAccessMap, 'products', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/products.php" class="<?php echo ($current_page === 'products.php' || (strpos($current_path, 'modules/products') !== false && $current_page !== 'bundles.php' && $current_page !== 'price_labels.php' && $current_page !== 'multisatuan.php')) ? 'active' : ''; ?>">Produk</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'barcode', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/products/price_labels.php" class="<?php echo ($current_page === 'price_labels.php') ? 'active' : ''; ?>"><i class="fas fa-tags me-1"></i> Cetak Label Harga</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'multisatuan', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/products/multisatuan.php" class="<?php echo ($current_page === 'multisatuan.php') ? 'active' : ''; ?>"><i class="fas fa-balance-scale me-1"></i> Multisatuan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'bundles', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/products/bundles.php" class="<?php echo ($current_page === 'bundles.php') ? 'active' : ''; ?>"><i class="fas fa-boxes-stacked me-1"></i> Paket Bundling</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'smart_pricing', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/smart_pricing.php" class="<?php echo ($current_page === 'smart_pricing.php' || strpos($current_path, 'modules/smart_pricing') !== false) ? 'active' : ''; ?>"><i class="fas fa-layer-group me-1"></i> Harga Bertingkat</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'customers', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/receivables/pelanggan.php" class="<?php echo ($current_page === 'pelanggan.php') ? 'active' : ''; ?>">Pelanggan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'customer_levels', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/customer_levels.php" class="<?php echo ($current_page === 'customer_levels.php' || strpos($current_path, 'modules/customer_levels') !== false) ? 'active' : ''; ?>"><i class="fas fa-users-cog me-1"></i> Level Pelanggan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'suppliers', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/suppliers.php" class="<?php echo ($current_page === 'suppliers.php') ? 'active' : ''; ?>">Supplier</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'users', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/users.php" class="<?php echo ($current_page === 'users.php' || strpos($current_path, 'modules/users') !== false) ? 'active' : ''; ?>">Pengguna</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'receivables', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/receivables/piutang.php" class="<?php echo $is_receivables_active ? 'active' : ''; ?>">Piutang</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'discounts', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/discounts.php" class="<?php echo ($current_page === 'discounts.php' || strpos($current_path, 'modules/discounts') !== false) ? 'active' : ''; ?>"><i class="fas fa-tags me-1"></i> Pengaturan Diskon</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- Laporan Menu - Tampilkan jika ada akses ke minimal satu submenu -->
        <?php 
        $canAccessReports = sidebarCanAccess($menuAccessMap, 'sales_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'sales_by_product', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'transaction_detail_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'purchases_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'stock_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'stock_card', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'receivables_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'profit_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'slip_keuangan', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'tax_report', $currentUserRole) ||
                            sidebarCanAccess($menuAccessMap, 'bundle_report', $currentUserRole);
        ?>
        <?php if ($canAccessReports): ?>
        <li class="dropdown <?php echo $is_report_active ? 'open' : ''; ?>" data-accordion-key="laporan" data-route-active="<?php echo $is_report_active ? '1' : '0'; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_report_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_report_active ? 'true' : 'false'; ?>"><i class="fas fa-chart-bar"></i> <span>Laporan</span></a>
            <ul class="dropdown-menu">
                <?php if (sidebarCanAccess($menuAccessMap, 'sales_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/sales_report.php" class="<?php echo ($current_page === 'sales_report.php') ? 'active' : ''; ?>">Laporan Penjualan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'sales_by_product', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/sales_by_product.php" class="<?php echo ($current_page === 'sales_by_product.php' || strpos($current_path, 'sales_by_product') !== false) ? 'active' : ''; ?>"><i class="fas fa-boxes me-1"></i> Penjualan per Produk</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'transaction_detail_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/transaction_detail_report.php" class="<?php echo ($current_page === 'transaction_detail_report.php' || strpos($current_path, 'transaction_detail_report') !== false) ? 'active' : ''; ?>">Laporan Detail Transaksi</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'purchases_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/purchases_report.php" class="<?php echo ($current_page === 'purchases_report.php') ? 'active' : ''; ?>">Laporan Pembelian</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'stock_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/stock_report.php" class="<?php echo ($current_page === 'stock_report.php') ? 'active' : ''; ?>">Laporan Stok</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'stock_card', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/stock_card.php" class="<?php echo ($current_page === 'stock_card.php' || strpos($current_path, 'stock_card') !== false) ? 'active' : ''; ?>"><i class="fas fa-clipboard-list me-1"></i> Kartu Stok (Mutasi)</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'receivables_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/receivables_report.php" class="<?php echo ($current_page === 'receivables_report.php') ? 'active' : ''; ?>">Laporan Piutang</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'profit_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/profit_report.php" class="<?php echo ($current_page === 'profit_report.php') ? 'active' : ''; ?>">Laporan Keuntungan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'slip_keuangan', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/slip_keuangan.php" class="<?php echo ($current_page === 'slip_keuangan.php') ? 'active' : ''; ?>">Slip Pemasukan &amp; Pengeluaran</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'tax_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/tax_report.php" class="<?php echo ($current_page === 'tax_report.php') ? 'active' : ''; ?>"><i class="fas fa-percent me-1"></i> Laporan Pajak</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'bundle_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/reports/bundle_report.php" class="<?php echo ($current_page === 'bundle_report.php') ? 'active' : ''; ?>"><i class="fas fa-boxes-stacked me-1"></i> Laporan Bundling</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- Manajemen Retur Menu -->
        <?php 
        $canAccessReturAction = sidebarCanAccess($menuAccessMap, 'retur_penjualan', $currentUserRole) ||
                                sidebarCanAccess($menuAccessMap, 'retur_pembelian', $currentUserRole);
        $canAccessReturReport = sidebarCanAccess($menuAccessMap, 'retur_penjualan_report', $currentUserRole) ||
                                sidebarCanAccess($menuAccessMap, 'retur_pembelian_report', $currentUserRole);
        $canAccessRetur = $canAccessReturAction || $canAccessReturReport;
        ?>
        <?php if ($canAccessRetur): ?>
        <li class="dropdown <?php echo $is_retur_active ? 'open' : ''; ?>" data-accordion-key="retur" data-route-active="<?php echo $is_retur_active ? '1' : '0'; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_retur_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_retur_active ? 'true' : 'false'; ?>"><i class="fas fa-undo"></i> <span>Manajemen Retur</span></a>
            <ul class="dropdown-menu">
                <?php if (sidebarCanAccess($menuAccessMap, 'retur_penjualan', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/retur/retur_penjualan.php" class="<?php echo ($current_page === 'retur_penjualan.php') ? 'active' : ''; ?>">Retur Penjualan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'retur_pembelian', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/retur/retur_pembelian.php" class="<?php echo ($current_page === 'retur_pembelian.php') ? 'active' : ''; ?>">Retur Pembelian</a></li>
                <?php endif; ?>
                <?php if ($canAccessReturAction && $canAccessReturReport): ?>
                <li><hr class="dropdown-divider"></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'retur_penjualan_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/retur/retur_penjualan_report.php" class="<?php echo ($current_page === 'retur_penjualan_report.php') ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i> Laporan Retur Penjualan</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'retur_pembelian_report', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/retur/retur_pembelian_report.php" class="<?php echo ($current_page === 'retur_pembelian_report.php') ? 'active' : ''; ?>"><i class="fas fa-chart-line"></i> Laporan Retur Pembelian</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- Administrasi Menu - Tampilkan jika ada akses ke minimal satu submenu -->
        <?php 
        $canAccessAdmin = sidebarCanAccess($menuAccessMap, 'activity_log', $currentUserRole) ||
                          sidebarCanAccess($menuAccessMap, 'stock_adjustment', $currentUserRole);
        ?>
        <?php if ($canAccessAdmin): ?>
        <li class="dropdown <?php echo $is_administration_active ? 'open' : ''; ?>" data-accordion-key="administrasi" data-route-active="<?php echo $is_administration_active ? '1' : '0'; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_administration_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_administration_active ? 'true' : 'false'; ?>"><i class="fas fa-lock"></i> <span>Administrasi</span></a>
            <ul class="dropdown-menu">
                <?php if (sidebarCanAccess($menuAccessMap, 'activity_log', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/log_aktivitas/log_aktivitas.php" class="<?php echo ($current_page === 'log_aktivitas.php' || strpos($current_path, 'modules/log_aktivitas') !== false) ? 'active' : ''; ?>">Log Aktivitas</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'stock_adjustment', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/modules/penyesuaian_stok/penyesuaian_stok.php" class="<?php echo ($current_page === 'penyesuaian_stok.php' || strpos($current_path, 'modules/penyesuaian_stok') !== false) ? 'active' : ''; ?>">Penyesuaian Stok</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- Pengiriman Menu - Tampilkan jika ada akses ke minimal satu submenu -->
        <?php 
        $canAccessDelivery = sidebarCanAccess($menuAccessMap, 'po_barang', $currentUserRole) ||
                             sidebarCanAccess($menuAccessMap, 'pengiriman_antar_toko', $currentUserRole) ||
                             sidebarCanAccess($menuAccessMap, 'laporan_pengiriman', $currentUserRole);
        ?>
        <?php if ($canAccessDelivery): ?>
        <li class="dropdown <?php echo $is_delivery_active ? 'open' : ''; ?>" data-accordion-key="pengiriman" data-route-active="<?php echo $is_delivery_active ? '1' : '0'; ?>">
            <a href="#" class="dropdown-toggle <?php echo $is_delivery_active ? 'active' : ''; ?>" aria-expanded="<?php echo $is_delivery_active ? 'true' : 'false'; ?>"><i class="fas fa-boxes"></i> <span>Pengiriman</span></a>
            <ul class="dropdown-menu">
                <?php if (sidebarCanAccess($menuAccessMap, 'po_barang', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/po_barang.php" class="<?php echo ($current_page === 'po_barang.php' || strpos($current_path, 'po_barang') !== false) ? 'active' : ''; ?>">PO BARANG</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'pengiriman_antar_toko', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/pengiriman_antar_toko.php" class="<?php echo ($current_page === 'pengiriman_antar_toko.php' || strpos($current_path, 'pengiriman_antar_toko') !== false) ? 'active' : ''; ?>">Pengiriman Antar Toko</a></li>
                <?php endif; ?>
                <?php if (sidebarCanAccess($menuAccessMap, 'laporan_pengiriman', $currentUserRole)): ?>
                <li><a href="<?php echo $base_url; ?>/laporan_pengiriman.php" class="<?php echo ($current_page === 'laporan_pengiriman.php') ? 'active' : ''; ?>">Laporan Pengiriman</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>
        
        <?php if (sidebarCanAccess($menuAccessMap, 'settings', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/settings.php" class="<?php echo ($current_page === 'settings.php') ? 'active' : ''; ?>"><i class="fas fa-sliders-h"></i> Pengaturan</a></li>
        <?php endif; ?>
        
        <?php if (sidebarCanAccess($menuAccessMap, 'expenses', $currentUserRole)): ?>
        <li><a href="<?php echo $base_url; ?>/modules/expenses/pengeluaran.php" class="<?php echo $is_expenses_active ? 'active' : ''; ?>"><i class="fas fa-money-bill-wave"></i> Pengeluaran</a></li>
        <?php endif; ?>
    </ul>
    <div class="sidebar-footer">
        <div class="sidebar-user-card">
            <div class="sidebar-user-meta">
                <div class="sidebar-user-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="min-width-0">
                    <div class="sidebar-user-name"><?php echo htmlspecialchars($currentUsername); ?></div>
                    <div class="sidebar-user-role"><?php echo htmlspecialchars(ucfirst($currentUserRole ?: 'Kasir')); ?></div>
                </div>
            </div>
            <span id="sidebarNetPill" class="pos-net-pill is-online"><i class="fas fa-circle" style="font-size:7px;"></i> Online</span>
        </div>
        <a href="<?php echo $base_url; ?>/auth/logout.php" class="btn btn-danger w-100">
            <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
        </a>
    </div>
</div>

<!-- Mobile Bottom Navigation Bar (Smartphone & Tablet <= 1024px) -->
<nav class="pos-mobile-bottom-nav" id="posMobileBottomNav" aria-label="Navigasi Cepat Mobile">
    <?php if (sidebarCanAccess($menuAccessMap, 'dashboard', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/index.php" class="pos-bottom-nav-item <?php echo $is_dashboard_active ? 'active' : ''; ?>">
        <i class="fas fa-home"></i>
        <span>Dashboard</span>
    </a>
    <?php endif; ?>

    <?php if (sidebarCanAccess($menuAccessMap, 'sales', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/sales.php" class="pos-bottom-nav-item <?php echo ($current_page === 'sales.php') ? 'active' : ''; ?>">
        <i class="fas fa-cash-register"></i>
        <span>Kasir</span>
    </a>
    <?php endif; ?>

    <?php if (sidebarCanAccess($menuAccessMap, 'products', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/products.php" class="pos-bottom-nav-item <?php echo ($current_page === 'products.php' || strpos($current_path, 'modules/products') !== false) ? 'active' : ''; ?>">
        <i class="fas fa-box-open"></i>
        <span>Produk</span>
    </a>
    <?php endif; ?>

    <?php if (sidebarCanAccess($menuAccessMap, 'transaction_detail_report', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/modules/reports/transaction_detail_report.php" class="pos-bottom-nav-item <?php echo ($current_page === 'transaction_detail_report.php' || $current_page === 'transactions.php' || $current_page === 'print_transaction.php') ? 'active' : ''; ?>">
        <i class="fas fa-receipt"></i>
        <span>Transaksi</span>
    </a>
    <?php elseif (sidebarCanAccess($menuAccessMap, 'sales_report', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/transactions.php" class="pos-bottom-nav-item <?php echo ($current_page === 'transactions.php' || $current_page === 'sales_report.php' || $current_page === 'print_transaction.php') ? 'active' : ''; ?>">
        <i class="fas fa-receipt"></i>
        <span>Transaksi</span>
    </a>
    <?php elseif (sidebarCanAccess($menuAccessMap, 'shift', $currentUserRole)): ?>
    <a href="<?php echo $base_url; ?>/modules/shift/index.php" class="pos-bottom-nav-item <?php echo (strpos($current_path, 'modules/shift') !== false) ? 'active' : ''; ?>">
        <i class="fas fa-user-clock"></i>
        <span>Shift</span>
    </a>
    <?php endif; ?>

    <button type="button" class="pos-bottom-nav-item" id="mobileBottomMoreBtn" aria-label="Buka semua menu">
        <i class="fas fa-bars"></i>
        <span>Lainnya</span>
    </button>
</nav>
<script>
window.POS_CURRENT_USER_ID = <?php echo json_encode((int)$currentUserId); ?>;
window.POS_CURRENT_USERNAME = <?php echo json_encode((string)$currentUsername); ?>;
window.POS_CURRENT_ROLE = <?php echo json_encode((string)$currentUserRole); ?>;
</script>
<?php
// Tampilkan notifikasi masa aktif lisensi jika mendekati habis (<= 14 hari), masa tenggang, atau kedaluwarsa
if (isset($conn) && $conn instanceof mysqli) {
    try {
        require_once __DIR__ . '/../helpers/license_helper.php';
        $licBannerInfo = getCurrentLicenseStatus($conn);
        $licStatus = (string)($licBannerInfo['status'] ?? 'unlicensed');
        $daysLeft = $licBannerInfo['days_remaining'] ?? null;
        $showLicBanner = false;
        $bannerBg = '#fff3cd';
        $bannerBorder = '#ffecb5';
        $bannerText = '#664d03';
        $bannerMsg = '';

        if ($licStatus === 'unlicensed') {
            $showLicBanner = true;
            $bannerBg = '#cff4fc';
            $bannerBorder = '#b6effb';
            $bannerText = '#055160';
            $bannerMsg = 'Lisensi Belum Diaktivasi: Toko Anda belum memiliki lisensi aktif. Silakan unggah file lisensi (.poslic) atau hubungi Super Admin.';
        } elseif ($licStatus === 'active' && $daysLeft !== null && (int)$daysLeft <= 14) {
            $showLicBanner = true;
            $expStr = !empty($licBannerInfo['expires_at']) ? date('d/m/Y', strtotime($licBannerInfo['expires_at'])) : '-';
            $bannerMsg = 'Peringatan Lisensi: Masa aktif tersisa <strong>' . (int)$daysLeft . ' hari</strong> (berakhir ' . htmlspecialchars($expStr) . ').';
        } elseif ($licStatus === 'grace') {
            $showLicBanner = true;
            $bannerBg = '#ffe5d0';
            $bannerBorder = '#fecba1';
            $bannerText = '#653208';
            $graceLeft = (int)($licBannerInfo['grace_days_left'] ?? 0);
            $bannerMsg = 'Masa Tenggang Lisensi: Tersisa <strong>' . $graceLeft . ' hari</strong> sebelum aplikasi masuk Mode Baca Saja.';
        } elseif (isset($licBannerInfo['writable']) && $licBannerInfo['writable'] === false) {
            $showLicBanner = true;
            $bannerBg = '#f8d7da';
            $bannerBorder = '#f5c2c7';
            $bannerText = '#842029';
            $bannerMsg = htmlspecialchars((string)($licBannerInfo['message'] ?? 'Lisensi kedaluwarsa. Aplikasi dalam Mode Baca Saja.'));
        }

        if ($showLicBanner) {
            $licUrl = htmlspecialchars($base_url . '/modules/settings/license.php');
            echo '<div id="posLicenseBanner" style="background:' . $bannerBg . ';border-bottom:2px solid ' . $bannerBorder . ';color:' . $bannerText . ';padding:14px 20px;font-size:15px;line-height:1.45;font-weight:500;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;z-index:1020;position:relative;box-shadow:0 2px 6px rgba(0,0,0,0.06);">';
            echo '<span style="display:flex;align-items:center;gap:10px;"><i class="fas fa-exclamation-triangle" style="font-size:19px;flex-shrink:0;"></i> <span>' . $bannerMsg . '</span></span>';
            if (function_exists('isAdminPusat') && isAdminPusat($conn)) {
                echo '<a href="' . $licUrl . '" style="background:#0d6efd;color:#fff;padding:8px 16px;border-radius:8px;text-decoration:none;font-size:14px;font-weight:700;white-space:nowrap;box-shadow:0 2px 4px rgba(13,110,253,0.25);">Kelola Lisensi</a>';
            }
            echo '</div>';
            echo '<style>@media(min-width:992px){#posLicenseBanner{margin-left:var(--sidebar-width,250px);}}</style>';
        }
    } catch (Throwable $ignored) {}
}
?>
<script>
window.POS_BASE_URL = window.POS_BASE_URL || <?php echo json_encode($base_url); ?>;
window.POS_APP_VERSION_INFO = <?php echo json_encode(function_exists('getPosAppVersionInfo') ? getPosAppVersionInfo() : ['app_version' => '2.5.0', 'build_id' => '2027010101', 'release_date' => '2027-01-01', 'asset_version' => $asset_ver]); ?>;
</script>
<script src="<?php echo htmlspecialchars($base_url . '/assets/js/modules/sales/offline-queue.js?v=' . $asset_ver); ?>"></script>
<script src="<?php echo htmlspecialchars($base_url . '/assets/js/mobile-ux.js?v=' . $asset_ver); ?>"></script>
<script src="<?php echo htmlspecialchars($base_url . '/assets/js/session-and-updater.js?v=' . $asset_ver); ?>"></script>
