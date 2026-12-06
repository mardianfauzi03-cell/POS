<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
}
require_once __DIR__ . '/../../config/db.php'; 
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
// Enforce menu access - izinkan user jika memiliki akses ke menu 'transaction_detail_report'
enforceMenuAccess($conn, 'transaction_detail_report');
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/config/printers/sales.php';
// Include printer layout helper & migration untuk sinkronisasi setting margin
require_once dirname(__DIR__, 2) . '/config/printers/transaction_layout.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_add_printer_layout.php';
require_once dirname(__DIR__, 2) . '/helpers/layout_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';

function column_exists($conn, $table_name, $column_name) {
    $table = $conn->real_escape_string($table_name);
    $column = $conn->real_escape_string($column_name);
    $result = $conn->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
    return $result && $result->num_rows > 0;
}

function ensure_transaksi_detail_diskon_column($conn) {
    if (column_exists($conn, 'transaksi_detail', 'diskon')) {
        return true;
    }

    $alter = "ALTER TABLE transaksi_detail ADD COLUMN diskon DECIMAL(15,2) DEFAULT 0 AFTER subtotal";
    if ($conn->query($alter)) {
        return true;
    }

    return false;
}

$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [];
// Ambil setting printer untuk halaman detail transaksi.
$report_printer = getReportPrinterSettings($settings, 'transaction_detail');
// Cetak ulang struk (ikon aksi) harus mengikuti printer penjualan.
$sales_printer = getSalesPrinterSettings($settings);

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
$receipt_print_css_url = $base_url . '/assets/css/print-transaction.css';

$has_diskon_column = ensure_transaksi_detail_diskon_column($conn);

// BAGIAN: Generate dynamic CSS untuk printer layout & font
// FUNGSI: CSS yang di-generate dari setting margin, ukuran kertas, & font akan diterapkan ke print output
// SINKRONISASI: Setting dari menu pengaturan printer akan otomatis terpakai di reprint ini
$printer_layout = getTransactionPrinterLayout($settings);
$dynamic_printer_css = generatePrinterLayoutCSS($printer_layout);
$dynamic_font_css = generatePrinterFontCSS($printer_layout);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Detail Transaksi - <?php echo htmlspecialchars($settings['nama_toko'] ?? 'POS Toko Beras'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/transaction-detail-report.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    
    <!-- PRINTER LAYOUT SETTINGS - Dynamic CSS -->
    <!-- FUNGSI: CSS yang di-generate otomatis dari setting margin, ukuran kertas, & font
         SINKRONISASI: Automatic sync dengan menu "Pengaturan > Pengaturan Aplikasi > Pengaturan Printer > Layout Printer Transaksi" -->
    <style>
        <?php echo $dynamic_printer_css; ?>
        <?php echo $dynamic_font_css; ?>
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2 class="h4 mb-0">Laporan Detail Transaksi</h2>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="../../logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <div class="container-fluid">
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
                            <label class="form-label">Nomor Struk</label>
                            <input type="text" class="form-control" name="nomor_struk" placeholder="Cari nomor struk..." value="<?php echo isset($_GET['nomor_struk']) ? htmlspecialchars($_GET['nomor_struk']) : ''; ?>">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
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
            // Build query - always show today's data by default
            $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
            $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
            $nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';
            $show_report = true;
            $diskon_total_expr = $has_diskon_column ? 'SUM(COALESCE(diskon, 0))' : '0';
            $diskon_detail_expr = $has_diskon_column ? 'COALESCE(td.diskon, 0)' : '0';

            // Get total summary
            $total_query = "SELECT 
                            COUNT(DISTINCT nomor_struk) as total_transaksi,
                            SUM(jumlah * CASE 
                                WHEN berat_kg_satuan IS NULL OR berat_kg_satuan <= 0 THEN 1 
                                ELSE berat_kg_satuan 
                            END) as total_qty,
                            SUM(subtotal) as total_penjualan,
                            {$diskon_total_expr} as total_diskon,
                            SUM(harga_beli * jumlah * CASE 
                                WHEN berat_kg_satuan IS NULL OR berat_kg_satuan <= 0 THEN 1 
                                ELSE berat_kg_satuan 
                            END) as total_modal,
                            SUM(keuntungan) as total_keuntungan
                            FROM transaksi_detail
                            WHERE DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";
            
            if (!empty($nomor_struk)) {
                $nomor_struk = $conn->real_escape_string($nomor_struk);
                $total_query .= " AND nomor_struk LIKE '%$nomor_struk%'";
            }
            
            $total_result = $conn->query($total_query);
            $total_row = $total_result->fetch_assoc();
            ?>

            <!-- Total Summary -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Penjualan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_penjualan'] ?? 0, 0, ',', '.'); ?></div>
                        <small><?php echo ($total_row['total_transaksi'] ?? 0) . ' transaksi • ' . number_format((float)($total_row['total_qty'] ?? 0), 0, ',', '.') . ' item'; ?></small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="total-card">
                        <h5>Total Keuntungan</h5>
                        <div class="total-amount">Rp <?php echo number_format($total_row['total_keuntungan'] ?? 0, 0, ',', '.'); ?></div>
                        <small>Modal: Rp <?php echo number_format($total_row['total_modal'] ?? 0, 0, ',', '.'); ?></small>
                    </div>
                </div>
            </div>

            <?php
            $detail_query = "SELECT 
                            td.nomor_struk,
                            td.tanggal_transaksi,
                            td.nama_produk,
                            td.satuan_digunakan,
                            td.harga_jual,
                            td.harga_beli,
                            {$diskon_detail_expr} as diskon,
                            td.jumlah,
                            (td.jumlah * CASE 
                                WHEN td.berat_kg_satuan IS NULL OR td.berat_kg_satuan <= 0 THEN 1 
                                ELSE td.berat_kg_satuan 
                            END) as jumlah_konversi,
                            td.subtotal,
                            td.keuntungan,
                            td.nama_kasir AS kasir_name
                            FROM transaksi_detail td
                            WHERE DATE(td.tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";

            if (!empty($nomor_struk)) {
                $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
                $detail_query .= " AND td.nomor_struk LIKE '%$nomor_struk_esc%'";
            }

            $detail_query .= " ORDER BY td.tanggal_transaksi DESC, td.nomor_struk DESC";
            $detail_result = $conn->query($detail_query);
            $detail_rows = [];
            $mobile_td_items = [];
            $kasir_counts = [];

            if ($detail_result && $detail_result->num_rows > 0) {
                while ($row = $detail_result->fetch_assoc()) {
                    $qty_asli = (float)($row['jumlah'] ?? 0);
                    $qty_konversi = (float)($row['jumlah_konversi'] ?? $row['jumlah'] ?? 0);
                    $qty_display = (fmod($qty_asli, 1.0) == 0.0)
                        ? number_format($qty_asli, 0, ',', '.')
                        : number_format($qty_asli, 3, ',', '.');
                    $qty_konversi_display = (fmod($qty_konversi, 1.0) == 0.0)
                        ? number_format($qty_konversi, 0, ',', '.')
                        : number_format($qty_konversi, 3, ',', '.');
                    $show_konversi_info = abs($qty_konversi - $qty_asli) > 0.0001;

                    $row['_qty_display'] = $qty_display;
                    $row['_qty_konversi_display'] = $qty_konversi_display;
                    $row['_show_konversi_info'] = $show_konversi_info;
                    $detail_rows[] = $row;

                    $kasir_raw = !empty($row['kasir_name']) ? (string)$row['kasir_name'] : 'Kasir';
                    $kasir_slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($kasir_raw));
                    $kasir_counts[$kasir_slug] = [
                        'label' => $kasir_raw,
                        'count' => ($kasir_counts[$kasir_slug]['count'] ?? 0) + 1
                    ];

                    $produk_full = $row['nama_produk'] . (!empty($row['satuan_digunakan']) ? ' (' . $row['satuan_digunakan'] . ')' : '');
                    $unit_short = !empty($row['satuan_digunakan']) ? $row['satuan_digunakan'] : 'item';
                    $tgl_short = date('d/m H:i', strtotime($row['tanggal_transaksi']));
                    $profit_val = (float)($row['keuntungan'] ?? 0);

                    $mobile_td_items[] = [
                        'avatar' => getReportInitials($row['nama_produk'], 'TR'),
                        'avatarTone' => $profit_val >= 0 ? '' : 'danger',
                        'title' => $produk_full,
                        'badge' => $tgl_short . ' • #' . $row['nomor_struk'] . ' • ' . $kasir_raw,
                        'rightTop' => $qty_display . ' ' . $unit_short,
                        'rightBottom' => 'Rp ' . number_format($row['subtotal'], 0, ',', '.'),
                        'search' => $produk_full . ' ' . $row['nomor_struk'] . ' ' . $kasir_raw,
                        'filter' => $kasir_slug,
                        'detail' => [
                            'avatar' => getReportInitials($row['nama_produk'], 'TR'),
                            'avatarTone' => $profit_val >= 0 ? '' : 'danger',
                            'title' => $produk_full,
                            'statusLabel' => '#' . $row['nomor_struk'],
                            'statusClass' => 'status-info',
                            'subtitle' => 'Kasir: ' . $kasir_raw,
                            'highlights' => [
                                ['label' => 'Total', 'value' => 'Rp ' . number_format($row['subtotal'], 0, ',', '.'), 'bgClass' => 'bg-price', 'valClass' => 'text-primary'],
                                ['label' => 'Keuntungan', 'value' => 'Rp ' . number_format($profit_val, 0, ',', '.'), 'bgClass' => $profit_val >= 0 ? 'bg-stock' : 'bg-danger-soft', 'valClass' => $profit_val >= 0 ? 'text-success' : 'text-danger'],
                                ['label' => 'Harga Jual', 'value' => 'Rp ' . number_format($row['harga_jual'], 0, ',', '.'), 'bgClass' => 'bg-cost', 'valClass' => 'text-dark'],
                                ['label' => 'Harga Modal', 'value' => 'Rp ' . number_format($row['harga_beli'], 0, ',', '.'), 'bgClass' => 'bg-cost', 'valClass' => 'text-secondary']
                            ],
                            'sections' => [[
                                'title' => 'Informasi Transaksi',
                                'icon' => 'fas fa-receipt text-primary',
                                'fields' => [
                                    ['label' => 'Tanggal & Jam', 'value' => date('d/m/Y H:i', strtotime($row['tanggal_transaksi']))],
                                    ['label' => 'Qty', 'value' => $qty_display . ' ' . $unit_short . ($show_konversi_info ? ' (= ' . $qty_konversi_display . ' item)' : '')],
                                    ['label' => 'Diskon', 'value' => 'Rp ' . number_format($row['diskon'] ?? 0, 0, ',', '.')],
                                    ['label' => 'Kasir', 'value' => $kasir_raw]
                                ]
                            ]],
                            'action' => [
                                'label' => 'Cetak Ulang Struk',
                                'icon' => 'fa-print',
                                'type' => 'reprint',
                                'value' => (string)$row['nomor_struk']
                            ]
                        ]
                    ];
                }
            }

            $td_pills = [['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_td_items)]];
            if (count($kasir_counts) > 1) {
                foreach ($kasir_counts as $slug => $meta) {
                    $td_pills[] = ['value' => $slug, 'label' => $meta['label'], 'count' => $meta['count']];
                }
            }

            renderMobileReportList([
                'id' => 'transactionDetail',
                'searchPlaceholder' => 'Cari produk, no. struk, atau kasir...',
                'pills' => $td_pills,
                'items' => $mobile_td_items,
                'emptyTitle' => 'Tidak ada detail transaksi',
                'emptyText' => 'Coba ubah tanggal atau filter nomor struk.',
                'footerSummary' => [
                    ['label' => 'Total Penjualan', 'value' => 'Rp ' . number_format($total_row['total_penjualan'] ?? 0, 0, ',', '.')],
                    ['label' => 'Total Keuntungan', 'value' => 'Rp ' . number_format($total_row['total_keuntungan'] ?? 0, 0, ',', '.'), 'highlight' => true]
                ]
            ]);
            ?>

            <!-- Detail Table (Desktop & Print) -->
            <div class="table-card desktop-report-table hide-in-mobile">
                <div class="table-responsive">
                    <div class="table-scroll-container">
                        <table class="table table-hover">
                        <thead>
                            <tr>
                                <th style="width: 120px;">Nomor Struk</th>
                                <th style="width: 150px;">Tanggal</th>
                                <th style="width: 180px;">Nama Produk</th>
                                <th style="width: 80px;" class="text-center">Qty</th>
                                <th style="width: 120px;" class="text-right">Harga Jual</th>
                                <th style="width: 120px;" class="text-right">Harga Modal</th>
                                <th style="width: 110px;" class="text-right">Diskon</th>
                                <th style="width: 120px;" class="text-right">Total</th>
                                <th style="width: 120px;" class="text-right">Keuntungan</th>
                                <th style="width: 150px;">Kasir</th>
                                <th style="width: 100px;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($detail_rows)) {
                                foreach ($detail_rows as $row) {
                                    ?>
                                    <tr>
                                        <td data-label="Nomor Struk">
                                            <span class="badge badge-info"><?php echo htmlspecialchars($row['nomor_struk']); ?></span>
                                        </td>
                                        <td data-label="Tanggal"><?php echo date('d/m/Y H:i', strtotime($row['tanggal_transaksi'])); ?></td>
                                        <td data-label="Nama Produk">
                                            <?php 
                                            $nama_produk_display = htmlspecialchars($row['nama_produk']);
                                            if (!empty($row['satuan_digunakan'])) {
                                                $nama_produk_display .= ' (' . htmlspecialchars($row['satuan_digunakan']) . ')';
                                            }
                                            echo '<strong>' . $nama_produk_display . '</strong>';
                                            ?>
                                        </td>
                                        <td data-label="Qty" class="text-center">
                                            <span class="badge bg-secondary"><?php echo $row['_qty_display']; ?></span>
                                            <?php if ($row['_show_konversi_info']): ?>
                                                <br><small class="text-muted">= <?php echo $row['_qty_konversi_display']; ?> item</small>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Harga Jual" class="text-end">Rp <?php echo number_format($row['harga_jual'], 0, ',', '.'); ?></td>
                                        <td data-label="Harga Modal" class="text-end">Rp <?php echo number_format($row['harga_beli'], 0, ',', '.'); ?></td>
                                        <td data-label="Diskon" class="text-end">Rp <?php echo number_format($row['diskon'] ?? 0, 0, ',', '.'); ?></td>
                                        <td data-label="Total" class="text-end" style="color: #4f46e5; font-weight: 700;">
                                            Rp <?php echo number_format($row['subtotal'], 0, ',', '.'); ?>
                                        </td>
                                        <td data-label="Keuntungan" class="text-end">
                                            <span class="<?php echo $row['keuntungan'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <strong>Rp <?php echo number_format($row['keuntungan'], 0, ',', '.'); ?></strong>
                                            </span>
                                        </td>
                                        <td data-label="Kasir"><?php echo htmlspecialchars($row['kasir_name'] ?? '-'); ?></td>
                                        <td data-label="Aksi" class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-success btn-reprint px-2 py-1" data-nomor-struk="<?php echo htmlspecialchars($row['nomor_struk']); ?>" title="Cetak ulang struk">
                                                <i class="fas fa-print"></i> Cetak Ulang
                                            </button>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo '<tr><td colspan="11" class="text-center py-4">Tidak ada data transaksi</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>

            <!-- Print Button -->
            <div class="mt-3">
                <button class="btn btn-secondary" onclick="printReportTable()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>
            </div>
        </div>
    </div>

    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <script src="../../assets/js/modules/reports/transaction-detail-report.js"></script>
    <script>
        // Konfigurasi printer detail transaksi.
        // Sumber key pengaturannya: <?php echo htmlspecialchars($report_printer['setting_key']); ?>
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($report_printer['printer_name']); ?>,
            printerType: <?php echo json_encode($report_printer['printer_type']); ?>
        };

        // Konfigurasi CSS/ukuran cetak untuk file JS agar mudah dipelihara.
        window.REPORT_PRINT_CONFIG = {
            reportCssUrl: <?php echo json_encode($report_print_css_url); ?>,
            receiptCssUrl: <?php echo json_encode($receipt_print_css_url); ?>,
            reportPaperWidth: <?php echo json_encode($report_printer['paper_width']); ?>,
            reportPageMargin: <?php echo json_encode($report_printer['page_margin']); ?>,
            reportBodyFontSize: <?php echo json_encode($report_printer['body_font_size']); ?>,
            reportTableFontSize: <?php echo json_encode($report_printer['table_font_size']); ?>,
            receiptPaperWidth: '53mm'
        };

        window.SALES_PRINTER_CONFIG = {
            printerName: <?php echo json_encode($sales_printer['printer_name'] ?? ''); ?>,
            paperSize: <?php echo json_encode((string)($printer_layout['kertas_width'] ?? $sales_printer['paper_size'] ?? '58')); ?>,
            paperWidth: <?php echo json_encode(($printer_layout['kertas_width'] ?? '58') . 'mm'); ?>,
            salesPrintCssUrl: <?php echo json_encode($base_url . '/assets/css/print/sales-print.css'); ?>,
            dynamicPrinterCss: <?php echo json_encode($dynamic_printer_css); ?>,
            dynamicFontCss: <?php echo json_encode($dynamic_font_css); ?>
        };
    </script>
    <!-- Print Service Client for server-side printer support -->
    <script src="../../assets/js/print-service-client.js"></script>
</body>
</html>