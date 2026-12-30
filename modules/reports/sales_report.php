<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once dirname(__DIR__, 2) . '/config/db.php'; require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php'; enforceMenuAccess($conn, 'sales_report'); require_once dirname(__DIR__, 2) . '/config/printers/reports.php'; require_once dirname(__DIR__, 2) . '/helpers/store_helper.php'; require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php'; require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php'; ensureCancelTransactionSchema($conn); 

// Ambil setting printer laporan PENJUALAN dari helper terpusat (scoped to tenant & store).
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'sales');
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
    <title>Laporan Penjualan - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css?v=20261226" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/sales-report.css?v=<?php echo time(); ?>" rel="stylesheet">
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
            <h2>Laporan Penjualan</h2>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>
        <?php
        $levels_list = [];
        $lvl_q = $conn->query("SELECT * FROM level_pelanggan WHERE tenant_id = $repTid ORDER BY urutan ASC");
        if ($lvl_q) {
            while ($lrow = $lvl_q->fetch_assoc()) {
                $levels_list[] = $lrow;
            }
        }
        $selected_level_id = isset($_GET['level_id']) && $_GET['level_id'] !== '' ? intval($_GET['level_id']) : null;
        ?>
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
                    <div class="col-md-3">
                        <label class="form-label">Level Pelanggan</label>
                        <select class="form-select" name="level_id">
                            <option value="">-- Semua Level --</option>
                            <?php foreach ($levels_list as $lvl): 
                                $lvlNama = $lvl['nama'] ?? $lvl['nama_level'] ?? 'Level';
                                $lvlKode = $lvl['kode'] ?? $lvl['kode_level'] ?? '';
                            ?>
                                <option value="<?php echo $lvl['id']; ?>" <?php echo ($selected_level_id === intval($lvl['id'])) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lvlNama); ?><?php echo $lvlKode !== '' ? ' (' . htmlspecialchars($lvlKode) . ')' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="filter-btn-group w-100">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-1"></i> Filter
                            </button>
                            <a href="sales_report.php" class="btn btn-secondary">
                                <i class="fas fa-redo me-1"></i> Reset
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <?php
        $start_date = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : date('Y-m-d');
        $end_date = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : date('Y-m-d');
        $search = isset($_GET['search']) ? $_GET['search'] : '';
        $show_report = true;

        // Query ringkasan omzet per level pelanggan
        $sql_level_summary = "SELECT COALESCE(nama_level_pelanggan, 'Umum/Eceran') as level_nama,
                                     COUNT(*) as total_transaksi,
                                     SUM(jumlah) as total_qty,
                                     SUM(subtotal) as total_omzet,
                                     SUM(COALESCE(diskon, 0)) as total_diskon
                              FROM transaksi_detail
                              WHERE tenant_id = $repTid AND store_id = $repSid
                                AND DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'
                                AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = transaksi_detail.nomor_struk AND pj_c.tenant_id = transaksi_detail.tenant_id AND pj_c.store_id = transaksi_detail.store_id AND pj_c.status = 'cancelled')
                              GROUP BY level_nama
                              ORDER BY total_omzet DESC";
        $res_level_summary = $conn->query($sql_level_summary);
        $level_summaries = [];
        if ($res_level_summary) {
            while ($ls = $res_level_summary->fetch_assoc()) {
                $level_summaries[] = $ls;
            }
        }
        ?>
        
        <?php if ($show_report): ?>
        <?php if (!empty($level_summaries)): ?>
        <!-- Ringkasan Penjualan Berdasarkan Level Pelanggan -->
        <div class="card mb-3 border-0 shadow-sm no-print">
            <div class="card-header bg-light py-2">
                <span class="fw-bold small text-primary"><i class="fas fa-layer-group me-1"></i> Ringkasan Penjualan per Level Pelanggan</span>
            </div>
            <div class="card-body p-2">
                <div class="row g-2">
                    <?php foreach ($level_summaries as $ls): ?>
                        <div class="col-md-3 col-sm-6">
                            <div class="p-2 border rounded bg-white">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?php echo htmlspecialchars($ls['level_nama']); ?></span>
                                    <small class="text-muted"><?php echo number_format($ls['total_qty'], 0, ',', '.'); ?> item</small>
                                </div>
                                <div class="fw-bold text-dark fs-6"><?php echo format_rupiah_id($ls['total_omzet']); ?></div>
                                <?php if ($ls['total_diskon'] > 0): ?>
                                    <small class="text-danger" style="font-size: 10.5px;">Diskon: -<?php echo format_rupiah_id($ls['total_diskon']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="no-print mb-3 d-flex gap-2 align-items-center flex-wrap">
            <button id="btn-print-sales-report" class="btn btn-primary" type="button"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
            <div class="d-flex hide-in-mobile" style="flex: 1; min-width: 240px;">
                <input type="text" class="form-control" id="searchInput" placeholder="Cari produk, kasir, level, atau satuan..." style="border-top-right-radius: 0; border-bottom-right-radius: 0; height: 38px;">
                <button class="btn btn-primary" style="border-top-left-radius: 0; border-bottom-left-radius: 0; height: 38px;">
                    <i class="fas fa-search"></i> Cari
                </button>
            </div>
        </div>
        <?php
        // Check and add satuan_digunakan column if not exists
        $check_column = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE 'satuan_digunakan'");
        if ($check_column->num_rows == 0) {
            $conn->query("ALTER TABLE transaksi_detail ADD COLUMN satuan_digunakan VARCHAR(255) DEFAULT NULL");
        }

        // Check and add berat_kg_satuan column for quantity conversion if not exists
        $check_konversi_column = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE 'berat_kg_satuan'");
        if ($check_konversi_column->num_rows == 0) {
            $conn->query("ALTER TABLE transaksi_detail ADD COLUMN berat_kg_satuan DECIMAL(10,3) DEFAULT 1");
        }

        $where_sql = "tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date' AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = transaksi_detail.nomor_struk AND pj_c.tenant_id = transaksi_detail.tenant_id AND pj_c.store_id = transaksi_detail.store_id AND pj_c.status = 'cancelled')";
        if ($selected_level_id !== null) {
            $where_sql .= " AND level_pelanggan_id = $selected_level_id";
        }

        $sql = "SELECT id, kode_produk, nama_produk, jumlah, 
                       (jumlah * CASE 
                           WHEN berat_kg_satuan IS NULL OR berat_kg_satuan <= 0 THEN 1 
                           ELSE berat_kg_satuan 
                       END) AS jumlah_konversi,
                       subtotal, nama_kasir, tanggal_transaksi, satuan_digunakan,
                       level_pelanggan_id, nama_level_pelanggan, harga_bertingkat_id,
                       tier_min_qty, tier_max_qty, harga_standar, harga_jual
                FROM transaksi_detail 
                WHERE $where_sql
                ORDER BY tanggal_transaksi DESC";
        $result = $conn->query($sql);
        $sales_rows = [];
        $total_omset = 0;
        $mobile_sales_items = [];
        $level_counts = [];

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $satuan_display = !empty($row["satuan_digunakan"]) ? $row["satuan_digunakan"] : '-';
                $qty_asli = (float)($row["jumlah"] ?? 0);
                $qty_konversi = (float)($row["jumlah_konversi"] ?? $row["jumlah"] ?? 0);
                $qty_display = (fmod($qty_asli, 1.0) == 0.0)
                    ? number_format($qty_asli, 0, ',', '.')
                    : number_format($qty_asli, 3, ',', '.');
                $qty_konversi_display = (fmod($qty_konversi, 1.0) == 0.0)
                    ? number_format($qty_konversi, 0, ',', '.')
                    : number_format($qty_konversi, 3, ',', '.');
                $show_konversi_info = abs($qty_konversi - $qty_asli) > 0.0001;
                $lvl_raw = !empty($row["nama_level_pelanggan"]) ? (string)$row["nama_level_pelanggan"] : 'Umum/Eceran';
                $lvl_slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($lvl_raw));
                $level_counts[$lvl_slug] = [
                    'label' => $lvl_raw,
                    'count' => ($level_counts[$lvl_slug]['count'] ?? 0) + 1
                ];
                $tier_label = '-';
                if (!empty($row["harga_bertingkat_id"])) {
                    $t_min = $row["tier_min_qty"] ?? 1;
                    $t_max = !empty($row["tier_max_qty"]) ? $row["tier_max_qty"] : 'ke atas';
                    $tier_label = 'Tier ' . $t_min . '-' . $t_max;
                }

                $row['_satuan_display'] = $satuan_display;
                $row['_qty_display'] = $qty_display;
                $row['_qty_konversi_display'] = $qty_konversi_display;
                $row['_show_konversi_info'] = $show_konversi_info;
                $row['_lvl_raw'] = $lvl_raw;
                $sales_rows[] = $row;
                $total_omset += (float)$row["subtotal"];

                $tgl_short = !empty($row['tanggal_transaksi']) ? date('d/m H:i', strtotime($row['tanggal_transaksi'])) : '-';
                $qty_unit_str = $qty_display . ($satuan_display !== '-' ? ' ' . $satuan_display : ' item');
                $mobile_sales_items[] = [
                    'avatar' => getReportInitials($row['nama_produk'], 'PJ'),
                    'title' => (string)$row['nama_produk'],
                    'badge' => $tgl_short . ' • ' . $lvl_raw . (!empty($row['nama_kasir']) ? ' • ' . $row['nama_kasir'] : ''),
                    'rightTop' => $qty_unit_str,
                    'rightBottom' => format_rupiah_id($row['subtotal']),
                    'search' => $row['nama_produk'] . ' ' . ($row['kode_produk'] ?? '') . ' ' . $lvl_raw . ' ' . ($row['nama_kasir'] ?? '') . ' ' . $satuan_display,
                    'filter' => $lvl_slug,
                    'detail' => [
                        'avatar' => getReportInitials($row['nama_produk'], 'PJ'),
                        'title' => (string)$row['nama_produk'],
                        'statusLabel' => $lvl_raw,
                        'statusClass' => 'status-primary',
                        'subtitle' => $tier_label !== '-' ? $tier_label : ('Satuan: ' . $satuan_display),
                        'highlights' => [
                            ['label' => 'Jumlah Terjual', 'value' => $qty_unit_str, 'bgClass' => 'bg-stock', 'valClass' => 'text-success'],
                            ['label' => 'Total Penjualan', 'value' => format_rupiah_id($row['subtotal']), 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                        ],
                        'sections' => [[
                            'title' => 'Detail Transaksi Item',
                            'icon' => 'fas fa-receipt text-primary',
                            'fields' => [
                                ['label' => 'Kode Produk', 'value' => $row['kode_produk'] ?: '-'],
                                ['label' => 'Satuan', 'value' => $satuan_display],
                                ['label' => 'Konversi', 'value' => $show_konversi_info ? $qty_konversi_display . ' item' : '-'],
                                ['label' => 'Tier Harga', 'value' => $tier_label],
                                ['label' => 'Harga Satuan', 'value' => format_rupiah_id($row['harga_jual'] ?? 0)],
                                ['label' => 'Kasir', 'value' => $row['nama_kasir'] ?: '-'],
                                ['label' => 'Tanggal', 'value' => $row['tanggal_transaksi'] ?: '-', 'fullWidth' => true]
                            ]
                        ]]
                    ]
                ];
            }
        }

        // Hitung total retur penjualan yang mempengaruhi net sales
        $total_retur_valid = 0;
        $sql_retur = "SELECT COALESCE(SUM(total_retur), 0) AS total_retur_valid
                      FROM retur_penjualan
                      WHERE tenant_id = $repTid AND store_id = $repSid
                        AND DATE(tanggal_retur) BETWEEN '$start_date' AND '$end_date'
                        AND status IN ('pending', 'approved')";
        $result_retur = $conn->query($sql_retur);
        if ($result_retur && $row_retur = $result_retur->fetch_assoc()) {
            $total_retur_valid = (float)($row_retur['total_retur_valid'] ?? 0);
        }
        $net_sales = $total_omset - $total_retur_valid;

        $mobile_sales_pills = [['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_sales_items)]];
        foreach ($level_counts as $slug => $meta) {
            $mobile_sales_pills[] = ['value' => $slug, 'label' => $meta['label'], 'count' => $meta['count']];
        }

        renderMobileReportList([
            'id' => 'salesReport',
            'searchPlaceholder' => 'Cari produk, kasir, atau level...',
            'pills' => $mobile_sales_pills,
            'items' => $mobile_sales_items,
            'emptyTitle' => 'Tidak ada data penjualan',
            'emptyText' => 'Coba ubah periode tanggal atau kata kunci pencarian.',
            'footerSummary' => [
                ['label' => 'Total Penjualan Kotor', 'value' => format_rupiah_id($total_omset)],
                ['label' => 'Total Retur Penjualan', 'value' => format_rupiah_id($total_retur_valid)],
                ['label' => 'Net Sales', 'value' => format_rupiah_id($net_sales), 'highlight' => true]
            ]
        ]);
        ?>

        <div class="desktop-report-table hide-in-mobile">
        <div class="print-container">
            <?php if (!empty($settings['logo_toko'])): ?>
                <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
            <?php endif; ?>
            <h2>Laporan Penjualan</h2>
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
                        <th>Level / Harga Bertingkat</th>
                        <th style="text-align: center;">Jumlah</th>
                        <th style="text-align: center;">Satuan</th>
                        <th style="text-align: right;">Total</th>
                        <th>Kasir</th>
                        <th>Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (!empty($sales_rows)) {
                        foreach ($sales_rows as $row) {
                            $lvl_badge = htmlspecialchars($row['_lvl_raw']);
                            $tier_info_html = '';
                            if (!empty($row["harga_bertingkat_id"])) {
                                $t_min = $row["tier_min_qty"] ?? 1;
                                $t_max = !empty($row["tier_max_qty"]) ? $row["tier_max_qty"] : 'ke atas';
                                $tier_info_html = '<br><span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:10px;"><i class="fas fa-layer-group me-1"></i>Tier ' . $t_min . '-' . $t_max . '</span>';
                            }
                            echo "<tr>
                                <td data-label='Produk'>" . htmlspecialchars($row["nama_produk"]) . "</td>
                                <td data-label='Level / Tier'><span class='badge bg-light text-primary border'>" . $lvl_badge . "</span>" . $tier_info_html . "</td>
                                <td data-label='Jumlah' style='text-align: center;'>" . $row['_qty_display'] . ($row['_show_konversi_info'] ? "<br><small style='color:#666;'>(=" . $row['_qty_konversi_display'] . " item)</small>" : "") . "</td>
                                <td data-label='Satuan' style='text-align: center;'>" . htmlspecialchars($row['_satuan_display']) . "</td>
                                <td data-label='Total' style='text-align: right; font-weight: 700; color: #4f46e5;'>" . format_rupiah_id($row["subtotal"]) . "</td>
                                <td data-label='Kasir'>" . htmlspecialchars($row["nama_kasir"]) . "</td>
                                <td data-label='Tanggal'>" . htmlspecialchars($row["tanggal_transaksi"]) . "</td>
                            </tr>";
                        }
                    } else {
                        echo "<tr><td colspan='7'>Tidak ada data penjualan</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
            </div>
            <div class="print-summary">
                <div class="total-line">Total Penjualan Kotor: <?php echo format_rupiah_id($total_omset); ?></div>
                <div class="total-line">Total Retur Penjualan: <?php echo format_rupiah_id($total_retur_valid); ?></div>
                <div class="total-line" style="font-weight: 700; color: #0d6efd;">Net Sales: <?php echo format_rupiah_id($net_sales); ?></div>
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
    <script id="sales-report-print-config" type="application/json"><?php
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
    <script src="../../assets/js/modules/reports/sales-report.js"></script>
    <script src="../../assets/js/pos-table-pagination.js?v=20261230"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '.table-scroll-container table tbody',
                    label: 'penjualan',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>