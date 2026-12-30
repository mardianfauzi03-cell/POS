<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once __DIR__ . '/../../config/db.php'; require_once __DIR__ . '/../../helpers/menu_access_helper.php'; enforceMenuAccess($conn, 'receivables_report'); require_once dirname(__DIR__, 2) . '/config/printers/reports.php'; require_once dirname(__DIR__, 2) . '/helpers/store_helper.php'; require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();
// Ambil setting printer laporan PIUTANG dari helper terpusat.
$report_printer = getReportPrinterSettings($settings, 'receivables');

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Piutang - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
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
            <h2>Laporan Piutang</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>
    <div class="print-container mt-2">
        <?php if (!empty($settings['logo_toko'])): ?>
            <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
        <?php endif; ?>
        <h2>Laporan Piutang</h2>
        <div style="text-align: center; margin-bottom: 12px;">
            <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
            <?php if ($alamat_toko_report !== ''): ?>
                <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
            <?php endif; ?>
        </div>
        
        <!-- Filter Card -->
        <div class="filter-card no-print">
            <form method="GET" action="<?php echo basename($_SERVER['PHP_SELF']); ?>">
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
                            <button type="submit" class="btn btn-primary flex-fill" onclick="event.stopPropagation();">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary flex-fill" onclick="event.stopPropagation();">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <?php
        $start_date = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : '';
        $end_date = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : '';
        $has_date_filter = $start_date !== '' && $end_date !== '';
        $show_report = true;
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print mb-3 d-flex flex-wrap gap-2 align-items-center">
            <button id="btn-print-receivables-report" class="btn btn-primary" type="button"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
        </div>
        <?php
        if ($has_date_filter) {
            $sql = "SELECT p.id, p.nomor_faktur, pel.nama as nama_pelanggan, 
                    p.total_jumlah, p.jumlah_dibayar, p.sisa_jumlah, p.status,
                    p.tanggal_jatuh_tempo, p.dibuat_pada 
                    FROM piutang p
                    LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id AND pel.tenant_id = p.tenant_id AND pel.store_id = p.store_id
                    WHERE p.tenant_id = $repTid AND p.store_id = $repSid AND p.status != 'paid' AND DATE(p.tanggal_jatuh_tempo) BETWEEN '$start_date' AND '$end_date'
                    ORDER BY p.tanggal_jatuh_tempo DESC";
        } else {
            $sql = "SELECT p.id, p.nomor_faktur, pel.nama as nama_pelanggan, 
                    p.total_jumlah, p.jumlah_dibayar, p.sisa_jumlah, p.status,
                    p.tanggal_jatuh_tempo, p.dibuat_pada 
                    FROM piutang p
                    LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id AND pel.tenant_id = p.tenant_id AND pel.store_id = p.store_id
                    WHERE p.tenant_id = $repTid AND p.store_id = $repSid AND p.status != 'paid'
                    ORDER BY p.tanggal_jatuh_tempo DESC";
        }
        $result = $conn->query($sql);
        $receivable_rows = [];
        $mobile_rec_items = [];
        $total_piutang = 0;
        $status_class = [
            'unpaid' => 'danger',
            'partial' => 'warning',
            'overdue' => 'dark'
        ];
        $status_label = [
            'unpaid' => 'Belum Dibayar',
            'partial' => 'Sebagian',
            'overdue' => 'Lewat Tempo'
        ];
        $rec_counts = ['unpaid' => 0, 'partial' => 0, 'overdue' => 0];

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $receivable_rows[] = $row;
                $total_piutang += (float)$row["sisa_jumlah"];

                $st = (string)($row["status"] ?? 'unpaid');
                if (isset($rec_counts[$st])) {
                    $rec_counts[$st]++;
                }
                $st_label = $status_label[$st] ?? 'Belum Dibayar';
                $pel_name = $row["nama_pelanggan"] ?: 'Pelanggan Umum';
                $jt_str = !empty($row["tanggal_jatuh_tempo"]) ? date('d/m/Y', strtotime($row["tanggal_jatuh_tempo"])) : '-';
                $avatarTone = ($st === 'partial') ? 'warning' : 'danger';
                $badgeToneClass = ($st === 'partial') ? 'status-warning' : 'status-danger';

                $mobile_rec_items[] = [
                    'avatar' => getReportInitials($pel_name, 'PT'),
                    'avatarTone' => $avatarTone,
                    'title' => $pel_name,
                    'badge' => '#' . $row["nomor_faktur"] . ' • JT ' . $jt_str . ' • ' . $st_label,
                    'rightTop' => $st_label,
                    'rightTopClass' => $st === 'partial' ? 'text-warning' : 'text-danger',
                    'rightBottom' => 'Rp ' . number_format($row["sisa_jumlah"], 0, ',', '.'),
                    'rightBottomClass' => 'text-danger',
                    'search' => $pel_name . ' ' . $row["nomor_faktur"] . ' ' . $st_label,
                    'filter' => $st,
                    'detail' => [
                        'avatar' => getReportInitials($pel_name, 'PT'),
                        'avatarTone' => $avatarTone,
                        'title' => $pel_name,
                        'statusLabel' => $st_label,
                        'statusClass' => $badgeToneClass,
                        'subtitle' => 'Faktur: ' . $row["nomor_faktur"],
                        'highlights' => [
                            ['label' => 'Sisa Piutang', 'value' => 'Rp ' . number_format($row["sisa_jumlah"], 0, ',', '.'), 'bgClass' => 'bg-danger-soft', 'valClass' => 'text-danger'],
                            ['label' => 'Total Faktur', 'value' => 'Rp ' . number_format($row["total_jumlah"], 0, ',', '.'), 'bgClass' => 'bg-price', 'valClass' => 'text-primary'],
                            ['label' => 'Terbayar', 'value' => 'Rp ' . number_format($row["jumlah_dibayar"], 0, ',', '.'), 'bgClass' => 'bg-stock', 'valClass' => 'text-success'],
                            ['label' => 'Jatuh Tempo', 'value' => $jt_str, 'bgClass' => 'bg-cost', 'valClass' => 'text-dark']
                        ],
                        'sections' => [[
                            'title' => 'Informasi Faktur Piutang',
                            'icon' => 'fas fa-file-invoice-dollar text-danger',
                            'fields' => [
                                ['label' => 'No. Faktur', 'value' => $row["nomor_faktur"]],
                                ['label' => 'Pelanggan', 'value' => $pel_name]
                            ]
                        ]]
                    ]
                ];
            }
        }

        echo '<div class="no-print">';
        renderMobileReportList([
            'id' => 'receivablesReport',
            'searchPlaceholder' => 'Cari pelanggan atau no. faktur...',
            'pills' => [
                ['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_rec_items)],
                ['value' => 'unpaid', 'label' => 'Belum Dibayar', 'count' => $rec_counts['unpaid']],
                ['value' => 'partial', 'label' => 'Sebagian', 'count' => $rec_counts['partial']],
                ['value' => 'overdue', 'label' => 'Lewat Tempo', 'count' => $rec_counts['overdue']]
            ],
            'items' => $mobile_rec_items,
            'emptyTitle' => 'Tidak ada piutang',
            'emptyText' => 'Semua piutang sudah lunas atau tidak ada pada filter tanggal.',
            'footerSummary' => [
                ['label' => 'Total Sisa Piutang', 'value' => 'Rp ' . number_format($total_piutang, 0, ',', '.'), 'highlight' => true, 'valueClass' => 'text-warning']
            ]
        ]);
        echo '</div>';
        ?>
        <div class="desktop-report-table hide-in-mobile">
        <div class="table-scroll-container">
            <table class="table table-striped">
            <thead>
                <tr>
                    <th>No. Faktur</th>
                    <th>Pelanggan</th>
                    <th>No. Referensi</th>
                    <th>Total</th>
                    <th>Terbayar</th>
                    <th>Sisa Piutang</th>
                    <th>Status</th>
                    <th>Jatuh Tempo</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if (!empty($receivable_rows)) {
                    foreach ($receivable_rows as $row) {
                        echo "<tr>
                            <td data-label='No. Faktur'><strong>" . htmlspecialchars($row["nomor_faktur"]). "</strong></td>
                            <td data-label='Pelanggan'>" . htmlspecialchars($row["nama_pelanggan"] ?: '-'). "</td>
                            <td data-label='No. Referensi'>" . htmlspecialchars($row["nomor_faktur"]). "</td>
                            <td data-label='Total'>Rp " . number_format($row["total_jumlah"], 0, ',', '.') . "</td>
                            <td data-label='Terbayar'>Rp " . number_format($row["jumlah_dibayar"], 0, ',', '.') . "</td>
                            <td data-label='Sisa Piutang' style='font-weight: 700; color: #dc2626;'>Rp " . number_format($row["sisa_jumlah"], 0, ',', '.') . "</td>
                            <td data-label='Status'><span class='badge bg-" . $status_class[$row["status"]] . "'>" . $status_label[$row["status"]] . "</span></td>
                            <td data-label='Jatuh Tempo'>" . date('d/m/Y', strtotime($row["tanggal_jatuh_tempo"])). "</td>
                        </tr>";
                    }
                } else {
                    echo "<tr><td colspan='8' class='text-center'>Tidak ada piutang</td></tr>";
                }
                ?>
            </tbody>
        </table>
        </div>
        <h4 class="mt-3">Total Piutang: <span class='text-danger'>Rp <?php echo number_format($total_piutang, 0, ',', '.'); ?></span></h4>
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
    <script id="receivables-report-print-config" type="application/json"><?php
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
    <script src="../../assets/js/modules/reports/receivables-report.js"></script>
</body>
</html>
