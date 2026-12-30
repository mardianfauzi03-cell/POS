<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once __DIR__ . '/../../config/db.php'; require_once __DIR__ . '/../../helpers/menu_access_helper.php'; enforceMenuAccess($conn, 'purchases_report'); require_once dirname(__DIR__, 2) . '/config/printers/reports.php'; require_once dirname(__DIR__, 2) . '/helpers/store_helper.php'; require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php'; require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php'; ensureCancelTransactionSchema($conn); 

// Ambil setting printer laporan PEMBELIAN dari helper terpusat (scoped to tenant & store).
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'purchases');
$ukuran_kertas = $report_printer['paper_size'];
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';

function format_rupiah_id($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Pembelian - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/purchases-report.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css?v=20261226" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Laporan Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>
        <!-- Filter Card -->
        <div class="filter-card">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Mulai</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Akhir</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="filter-btn-group w-100">
                            <button type="submit" class="btn btn-primary flex-fill">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="" class="btn btn-secondary flex-fill">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <?php
        $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
        $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print mb-3 d-flex flex-wrap gap-2 align-items-center">
            <button id="btn-print-purchases-report" class="btn btn-primary" type="button"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
        </div>
        <?php
        $start_date_escaped = $conn->real_escape_string($start_date);
        $end_date_escaped = $conn->real_escape_string($end_date);
        $sql = "SELECT pembelian.id, pemasok.nama AS supplier, produk.nama AS product, pembelian.jumlah, pembelian.biaya, (pembelian.jumlah * pembelian.biaya) AS total_cost, pembelian.tanggal_pembelian FROM pembelian LEFT JOIN pemasok ON pembelian.pemasok_id = pemasok.id AND pemasok.tenant_id = pembelian.tenant_id AND pemasok.store_id = pembelian.store_id JOIN produk ON pembelian.produk_id = produk.id AND produk.tenant_id = pembelian.tenant_id AND produk.store_id = pembelian.store_id WHERE pembelian.tenant_id = $repTid AND pembelian.store_id = $repSid AND COALESCE(pembelian.status, 'completed') != 'cancelled' AND DATE(pembelian.tanggal_pembelian) BETWEEN '$start_date_escaped' AND '$end_date_escaped' ORDER BY pembelian.tanggal_pembelian DESC";
        $result = $conn->query($sql);
        $purchase_rows = [];
        $mobile_purchase_items = [];
        $supplier_counts = [];
        $total_biaya = 0;

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $tanggal_formatted = !empty($row["tanggal_pembelian"]) ? date('d-m-Y H:i:s', strtotime($row["tanggal_pembelian"])) : '-';
                $tgl_short = !empty($row["tanggal_pembelian"]) ? date('d/m H:i', strtotime($row["tanggal_pembelian"])) : '-';
                $product_name = (string)($row["product"] ?? '-');
                $supplier_name = (string)($row["supplier"] ?? '-');
                $jumlah_display = is_numeric($row["jumlah"]) ? (fmod((float)$row["jumlah"], 1.0) == 0.0 ? number_format((float)$row["jumlah"], 0, ',', '.') : number_format((float)$row["jumlah"], 2, ',', '.')) : (string)($row["jumlah"] ?? '0');
                $total_cost = (float)($row["total_cost"] ?? 0);

                $row['_tanggal_formatted'] = $tanggal_formatted;
                $row['_product_name'] = $product_name;
                $row['_supplier_name'] = $supplier_name;
                $row['_jumlah_display'] = $jumlah_display;
                $row['_total_cost'] = $total_cost;
                $purchase_rows[] = $row;
                $total_biaya += $total_cost;

                $sup_label = $supplier_name !== '' && $supplier_name !== '-' ? $supplier_name : 'Tanpa Supplier';
                $sup_slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($sup_label));
                $supplier_counts[$sup_slug] = [
                    'label' => $sup_label,
                    'count' => ($supplier_counts[$sup_slug]['count'] ?? 0) + 1
                ];

                $mobile_purchase_items[] = [
                    'avatar' => getReportInitials($product_name, 'PB'),
                    'avatarTone' => 'info',
                    'title' => $product_name,
                    'badge' => $tgl_short . ' • ' . $sup_label,
                    'rightTop' => $jumlah_display . ' unit',
                    'rightBottom' => format_rupiah_id($total_cost),
                    'search' => $product_name . ' ' . $sup_label . ' ' . $tanggal_formatted,
                    'filter' => $sup_slug,
                    'detail' => [
                        'avatar' => getReportInitials($product_name, 'PB'),
                        'avatarTone' => 'info',
                        'title' => $product_name,
                        'statusLabel' => $sup_label,
                        'statusClass' => 'status-info',
                        'subtitle' => 'Pembelian Stok',
                        'highlights' => [
                            ['label' => 'Jumlah Beli', 'value' => $jumlah_display, 'bgClass' => 'bg-stock', 'valClass' => 'text-success'],
                            ['label' => 'Biaya Total', 'value' => format_rupiah_id($total_cost), 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                        ],
                        'sections' => [[
                            'title' => 'Detail Pembelian',
                            'icon' => 'fas fa-truck-loading text-primary',
                            'fields' => [
                                ['label' => 'Supplier', 'value' => $sup_label],
                                ['label' => 'Harga Satuan', 'value' => format_rupiah_id($row['biaya'] ?? 0)],
                                ['label' => 'Tanggal Pembelian', 'value' => $tanggal_formatted, 'fullWidth' => true]
                            ]
                        ]]
                    ]
                ];
            }
        }

        $purchase_pills = [['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_purchase_items)]];
        if (count($supplier_counts) > 1) {
            foreach ($supplier_counts as $slug => $meta) {
                $purchase_pills[] = ['value' => $slug, 'label' => $meta['label'], 'count' => $meta['count']];
            }
        }

        renderMobileReportList([
            'id' => 'purchasesReport',
            'searchPlaceholder' => 'Cari nama produk atau supplier...',
            'pills' => $purchase_pills,
            'items' => $mobile_purchase_items,
            'emptyTitle' => 'Tidak ada data pembelian',
            'emptyText' => 'Tidak ada pembelian pada periode tanggal yang dipilih.',
            'footerSummary' => [
                ['label' => 'Total Biaya Pembelian', 'value' => format_rupiah_id($total_biaya), 'highlight' => true]
            ]
        ]);
        ?>

        <div class="desktop-report-table hide-in-mobile">
        <div class="print-container">
            <?php if (!empty($settings['logo_toko'])): ?>
                <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
            <?php endif; ?>
            <h2>Laporan Pembelian</h2>
            <div style="text-align: center; margin-bottom: 12px;">
                <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                <?php if ($alamat_toko_report !== ''): ?>
                    <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                <?php endif; ?>
            </div>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
            <div class="table-scroll-container">
                <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Supplier</th>
                        <th style="text-align: center;">Jumlah</th>
                        <th style="text-align: right;">Biaya Total</th>
                        <th>Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (!empty($purchase_rows)) {
                        foreach ($purchase_rows as $row) {
                            echo "<tr>
                                <td data-label='Produk'><strong>" . htmlspecialchars($row['_product_name']) . "</strong></td>
                                <td data-label='Supplier'>" . htmlspecialchars($row['_supplier_name']) . "</td>
                                <td data-label='Jumlah' style='text-align: center;'>" . htmlspecialchars($row['_jumlah_display']) . "</td>
                                <td data-label='Biaya Total' style='text-align: right; font-weight: 700; color: #4f46e5;'>" . format_rupiah_id($row['_total_cost']) . "</td>
                                <td data-label='Tanggal'>" . htmlspecialchars($row['_tanggal_formatted']) . "</td>
                            </tr>";
                        }
                    } else {
                        echo "<tr><td colspan='5' class='text-center'>Tidak ada data pembelian</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
            </div>
            <div class="print-summary">
                <div class="total-line">Total Biaya Pembelian: <?php echo format_rupiah_id($total_biaya); ?></div>
            </div>
        </div>
        </div>
        <?php else: ?>
        <div class="alert alert-info mt-4">
            <i class="fas fa-info-circle"></i> Silakan pilih tanggal mulai dan tanggal akhir, lalu klik <strong>Filter</strong> untuk menampilkan laporan.
        </div>
        <?php endif; ?>
    </div>
    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
    
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
    <script id="purchases-report-print-config" type="application/json"><?php
        echo json_encode([
            'settingKey' => (string)($report_printer['setting_key'] ?? ''),
            'printerName' => (string)($report_printer['printer_name'] ?? ''),
            'printerType' => (string)($report_printer['printer_type'] ?? ''),
            'cssUrl' => (string)$report_print_css_url,
            'paperWidth' => (string)($report_printer['paper_width'] ?? '210mm'),
            'pageMargin' => (string)($report_printer['page_margin'] ?? '10mm'),
            'bodyFontSize' => (string)($report_printer['body_font_size'] ?? '12px'),
            'tableFontSize' => (string)($report_printer['table_font_size'] ?? '11px')
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?></script>
    <!-- Print Service Client for server-side printer support -->
    <script src="../../assets/js/print-service-client.js"></script>
    <script src="../../assets/js/modules/reports/purchases-report.js"></script>
    <script src="../../assets/js/pos-table-pagination.js?v=20261230"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '.table-scroll-container table tbody',
                    label: 'pembelian',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>
