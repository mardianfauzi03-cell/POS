<?php
/**
 * Shared Horizontal Submenu Navigation for all Laporan pages (Desktop & Mobile)
 * Reuses $menuAccessMap, $currentUserRole, $base_url, $current_page, $current_path from templates/sidebar.php.
 */
if (!isset($base_url)) {
    require_once dirname(__DIR__) . '/helpers/layout_helper.php';
    $base_url = getAppBaseUrl();
}
if (!isset($menuAccessMap)) {
    require_once dirname(__DIR__) . '/helpers/menu_access_helper.php';
    $currentUserRole = strtolower((string)($_SESSION['role'] ?? ''));
    $currentUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $menuAccessMap = ($currentUserRole === 'admin')
        ? array_fill_keys(array_keys(getMenuAccessDefinitions()), true)
        : (($currentUserId > 0 && isset($conn)) ? getUserAllowedMenuMap($conn, $currentUserId, $currentUserRole) : []);
}
$navCurrentPage = $current_page ?? basename($_SERVER['PHP_SELF'] ?? '');
$navCurrentPath = $current_path ?? (string)($_SERVER['REQUEST_URI'] ?? '');

$reportNavItems = [
    [
        'key' => 'sales_report',
        'label' => 'Penjualan',
        'icon' => 'fa-chart-line',
        'href' => $base_url . '/sales_report.php',
        'active' => ($navCurrentPage === 'sales_report.php')
    ],
    [
        'key' => 'sales_by_product',
        'label' => 'Per Produk',
        'icon' => 'fa-boxes',
        'href' => $base_url . '/modules/reports/sales_by_product.php',
        'active' => ($navCurrentPage === 'sales_by_product.php' || strpos($navCurrentPath, 'sales_by_product') !== false)
    ],
    [
        'key' => 'transaction_detail_report',
        'label' => 'Detail Transaksi',
        'icon' => 'fa-receipt',
        'href' => $base_url . '/modules/reports/transaction_detail_report.php',
        'active' => ($navCurrentPage === 'transaction_detail_report.php' || strpos($navCurrentPath, 'transaction_detail_report') !== false || $navCurrentPage === 'transactions.php')
    ],
    [
        'key' => 'purchases_report',
        'label' => 'Pembelian',
        'icon' => 'fa-shopping-bag',
        'href' => $base_url . '/purchases_report.php',
        'active' => ($navCurrentPage === 'purchases_report.php')
    ],
    [
        'key' => 'stock_report',
        'label' => 'Laporan Stok',
        'icon' => 'fa-warehouse',
        'href' => $base_url . '/stock_report.php',
        'active' => ($navCurrentPage === 'stock_report.php')
    ],
    [
        'key' => 'stock_card',
        'label' => 'Kartu Stok',
        'icon' => 'fa-clipboard-list',
        'href' => $base_url . '/modules/reports/stock_card.php',
        'active' => ($navCurrentPage === 'stock_card.php' || strpos($navCurrentPath, 'stock_card') !== false)
    ],
    [
        'key' => 'receivables_report',
        'label' => 'Piutang',
        'icon' => 'fa-file-invoice-dollar',
        'href' => $base_url . '/modules/reports/receivables_report.php',
        'active' => ($navCurrentPage === 'receivables_report.php')
    ],
    [
        'key' => 'profit_report',
        'label' => 'Keuntungan',
        'icon' => 'fa-coins',
        'href' => $base_url . '/profit_report.php',
        'active' => ($navCurrentPage === 'profit_report.php')
    ],
    [
        'key' => 'slip_keuangan',
        'label' => 'Slip Keuangan',
        'icon' => 'fa-wallet',
        'href' => $base_url . '/modules/reports/slip_keuangan.php',
        'active' => ($navCurrentPage === 'slip_keuangan.php')
    ],
    [
        'key' => 'tax_report',
        'label' => 'Laporan Pajak',
        'icon' => 'fa-percent',
        'href' => $base_url . '/modules/reports/tax_report.php',
        'active' => ($navCurrentPage === 'tax_report.php')
    ],
    [
        'key' => 'bundle_report',
        'label' => 'Bundling',
        'icon' => 'fa-boxes-stacked',
        'href' => $base_url . '/modules/reports/bundle_report.php',
        'active' => ($navCurrentPage === 'bundle_report.php')
    ]
];
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($base_url . '/assets/css/modules/reports/common-reports.css?v=20261215a'); ?>">
<nav class="report-nav-bar no-print hide-in-print" aria-label="Navigasi Submenu Laporan">
    <div class="report-nav-scroll" id="reportNavScroll">
        <?php foreach ($reportNavItems as $item): ?>
            <?php if (!function_exists('sidebarCanAccess') || sidebarCanAccess($menuAccessMap, $item['key'], $currentUserRole ?? '')): ?>
                <a href="<?php echo htmlspecialchars($item['href']); ?>"
                   class="report-nav-pill <?php echo $item['active'] ? 'active' : ''; ?>"
                   <?php echo $item['active'] ? 'aria-current="page"' : ''; ?>>
                    <i class="fas <?php echo htmlspecialchars($item['icon']); ?>"></i>
                    <span><?php echo htmlspecialchars($item['label']); ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</nav>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var box = document.getElementById('reportNavScroll');
    var activePill = box ? box.querySelector('.report-nav-pill.active') : null;
    if (box && activePill) {
        try {
            var left = activePill.offsetLeft - (box.clientWidth / 2) + (activePill.offsetWidth / 2);
            box.scrollLeft = Math.max(0, left);
        } catch (e) {}
    }
});
</script>
