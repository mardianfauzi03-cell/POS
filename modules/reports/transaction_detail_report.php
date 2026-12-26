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
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
ensureCancelTransactionSchema($conn);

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

$settings = getStoreSettings($conn);
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="icon" type="image/svg+xml" href="../../favicon.svg">
    <title>Laporan Detail Transaksi - <?php echo htmlspecialchars($settings['nama_toko'] ?? 'Toko'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css?v=20261226" rel="stylesheet">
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
    <style>
        /* Preview Struk & Drilldown Mobile (Sesuai Preview Penjualan) */
        #tdPreviewReceiptContent {
            width: 100%;
            display: flex;
            justify-content: center;
        }
        #tdPreviewReceiptContent .receipt-paper-box {
            background: #ffffff !important;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15) !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 4px !important;
            margin: 0 auto !important;
            color: #000 !important;
            line-height: 1.25 !important;
            box-sizing: border-box !important;
        }
        #tdPreviewReceiptContent table {
            width: 100% !important;
            border-collapse: collapse !important;
            border-spacing: 0 !important;
            background: transparent !important;
            margin: 0 !important;
            border: none !important;
        }
        #tdPreviewReceiptContent table td {
            background: transparent !important;
            border: none !important;
            padding: 1px 0 !important;
            line-height: 1.25 !important;
            color: #000 !important;
        }
        #tdPreviewReceiptContent td[style*="text-align: right"] {
            white-space: nowrap !important;
            padding-left: 6px !important;
        }
        .td-drill-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            margin-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        .td-back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
            font-size: 12.5px;
            font-weight: 600;
            padding: 6px 11px;
            border-radius: 20px;
            cursor: pointer;
        }
        .td-back-btn:active {
            background: #e2e8f0;
        }
        .td-drill-date-pill {
            font-size: 13px;
            font-weight: 700;
            color: #4338ca;
            background: #eef2ff;
            padding: 5px 11px;
            border-radius: 20px;
        }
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
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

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
                                <button type="button" class="btn btn-outline-danger flex-fill" onclick="if(window.POSCancelTx) POSCancelTx.openHistoryModal('penjualan');" title="Riwayat Pembatalan Penjualan">
                                    <i class="fas fa-history"></i> Batal
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <?php
            // Build query - always show today's data by default (validated YYYY-MM-DD)
            $start_date = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : date('Y-m-d');
            $end_date = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : date('Y-m-d');
            $nomor_struk = isset($_GET['nomor_struk']) ? $_GET['nomor_struk'] : '';
            $show_report = true;
            $diskon_total_expr = $has_diskon_column ? 'SUM(COALESCE(diskon, 0))' : '0';
            $diskon_detail_expr = $has_diskon_column ? 'COALESCE(td.diskon, 0)' : '0';

            // Get total summary (exclude cancelled sales so cancelled receipts don't inflate KPIs)
            $total_query = "SELECT 
                            COUNT(DISTINCT td.nomor_struk) as total_transaksi,
                            SUM(td.jumlah * CASE 
                                WHEN td.berat_kg_satuan IS NULL OR td.berat_kg_satuan <= 0 THEN 1 
                                ELSE td.berat_kg_satuan 
                            END) as total_qty,
                            SUM(td.subtotal) as total_penjualan,
                            SUM(COALESCE(td.diskon, 0)) as total_diskon,
                            SUM(td.harga_beli * td.jumlah * CASE 
                                WHEN td.berat_kg_satuan IS NULL OR td.berat_kg_satuan <= 0 THEN 1 
                                ELSE td.berat_kg_satuan 
                            END) as total_modal,
                            SUM(td.keuntungan) as total_keuntungan
                            FROM transaksi_detail td
                            WHERE td.tenant_id = $repTid AND td.store_id = $repSid
                              AND DATE(td.tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'
                              AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')";
            
            if (!empty($nomor_struk)) {
                $nomor_struk = $conn->real_escape_string($nomor_struk);
                $total_query .= " AND td.nomor_struk LIKE '%$nomor_struk%'";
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
                            td.nama_kasir AS kasir_name,
                            COALESCE(pj_s.sale_status, 'completed') AS sale_status,
                            pj_s.cancel_reason AS cancel_reason,
                            pj_s.cancelled_by_name AS cancelled_by_name,
                            pj_s.cancelled_at AS cancelled_at
                            FROM transaksi_detail td
                            LEFT JOIN (
                                SELECT nomor_struk,
                                       MAX(COALESCE(status, 'completed')) AS sale_status,
                                       MAX(cancel_reason) AS cancel_reason,
                                       MAX(cancelled_by_name) AS cancelled_by_name,
                                       MAX(cancelled_at) AS cancelled_at
                                FROM penjualan
                                WHERE tenant_id = $repTid AND store_id = $repSid
                                GROUP BY nomor_struk
                            ) pj_s ON pj_s.nomor_struk = td.nomor_struk
                            WHERE td.tenant_id = $repTid AND td.store_id = $repSid AND DATE(td.tanggal_transaksi) BETWEEN '$start_date' AND '$end_date'";

            if (!empty($nomor_struk)) {
                $nomor_struk_esc = $conn->real_escape_string($nomor_struk);
                $detail_query .= " AND td.nomor_struk LIKE '%$nomor_struk_esc%'";
            }

            $detail_query .= " ORDER BY td.tanggal_transaksi DESC, td.nomor_struk DESC";
            $detail_result = $conn->query($detail_query);
            $detail_rows = [];
            $td_date_groups = [];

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

                    $ts = strtotime($row['tanggal_transaksi']);
                    $dateKey = date('Y-m-d', $ts);
                    $dateLabel = date('d/m/Y', $ts);
                    $timeLabel = date('H:i', $ts);
                    $noStruk = (string)$row['nomor_struk'];
                    $kasirRaw = !empty($row['kasir_name']) ? (string)$row['kasir_name'] : 'Kasir';
                    $subVal = (float)($row['subtotal'] ?? 0);
                    $profVal = (float)($row['keuntungan'] ?? 0);

                    $saleStatus = strtolower((string)($row['sale_status'] ?? 'completed'));
                    $isCancelled = ($saleStatus === 'cancelled');

                    if (!isset($td_date_groups[$dateKey])) {
                        $td_date_groups[$dateKey] = [
                            'dateKey' => $dateKey,
                            'dateLabel' => $dateLabel,
                            'dayNum' => date('d', $ts),
                            'itemCount' => 0,
                            'totalSales' => 0.0,
                            'totalProfit' => 0.0,
                            'searchTerms' => [$dateLabel],
                            'receipts' => []
                        ];
                    }

                    $td_date_groups[$dateKey]['itemCount']++;
                    if (!$isCancelled) {
                        $td_date_groups[$dateKey]['totalSales'] += $subVal;
                        $td_date_groups[$dateKey]['totalProfit'] += $profVal;
                    }
                    $td_date_groups[$dateKey]['searchTerms'][] = $noStruk;
                    $td_date_groups[$dateKey]['searchTerms'][] = $kasirRaw;
                    $td_date_groups[$dateKey]['searchTerms'][] = (string)$row['nama_produk'];

                    if (!isset($td_date_groups[$dateKey]['receipts'][$noStruk])) {
                        $td_date_groups[$dateKey]['receipts'][$noStruk] = [
                            'nomor_struk' => $noStruk,
                            'timeLabel' => $timeLabel,
                            'kasir' => $kasirRaw,
                            'status' => $saleStatus,
                            'cancel_reason' => (string)($row['cancel_reason'] ?? ''),
                            'cancelled_by_name' => (string)($row['cancelled_by_name'] ?? ''),
                            'cancelled_at' => (string)($row['cancelled_at'] ?? ''),
                            'itemCount' => 0,
                            'total' => 0.0,
                            'profit' => 0.0,
                            'searchTerms' => [$noStruk, $kasirRaw, ($isCancelled ? 'dibatalkan cancelled' : '')]
                        ];
                    }
                    $td_date_groups[$dateKey]['receipts'][$noStruk]['itemCount']++;
                    $td_date_groups[$dateKey]['receipts'][$noStruk]['total'] += $subVal;
                    $td_date_groups[$dateKey]['receipts'][$noStruk]['profit'] += $profVal;
                    $td_date_groups[$dateKey]['receipts'][$noStruk]['searchTerms'][] = (string)$row['nama_produk'];
                }
            }

            $td_mobile_payload = [];
            foreach ($td_date_groups as $dKey => $dInfo) {
                $receiptsList = [];
                foreach ($dInfo['receipts'] as $recInfo) {
                    $receiptsList[] = [
                        'nomor_struk' => $recInfo['nomor_struk'],
                        'timeLabel' => $recInfo['timeLabel'],
                        'kasir' => $recInfo['kasir'],
                        'status' => $recInfo['status'],
                        'cancel_reason' => $recInfo['cancel_reason'],
                        'cancelled_by_name' => $recInfo['cancelled_by_name'],
                        'cancelled_at' => $recInfo['cancelled_at'],
                        'itemCount' => $recInfo['itemCount'],
                        'total' => $recInfo['total'],
                        'profit' => $recInfo['profit'],
                        'search' => strtolower(implode(' ', array_unique($recInfo['searchTerms'])))
                    ];
                }
                $td_mobile_payload[$dKey] = [
                    'dateKey' => $dKey,
                    'dateLabel' => $dInfo['dateLabel'],
                    'trxCount' => count($receiptsList),
                    'itemCount' => $dInfo['itemCount'],
                    'totalSales' => $dInfo['totalSales'],
                    'totalProfit' => $dInfo['totalProfit'],
                    'receipts' => $receiptsList
                ];
            }
            ?>

            <!-- Tampilan Simpel 3-Tahap (Desktop & Mobile): Tanggal -> No Struk -> Preview Struk (Cetak / WhatsApp) -->
            <div class="td-unified-drilldown hide-in-print mb-4" id="tdMobileDrilldown">
                <!-- Tahap 1: Daftar Tanggal (tgl/bln/thn) -->
                <div id="tdViewDates">
                    <?php if (!empty($td_date_groups)): ?>
                    <div class="mobile-report-toolbar">
                        <div class="mobile-report-search-wrap">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="tdSearchDates" class="form-control" placeholder="Cari tgl/bln/thn atau no. struk..." autocomplete="off">
                            <button type="button" id="tdClearDates" class="btn-clear-search" style="display:none;" title="Hapus"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="mobile-report-list" id="tdDatesList">
                        <?php if (!empty($td_date_groups)): ?>
                            <?php foreach ($td_date_groups as $dKey => $dInfo):
                                $trxCount = count($dInfo['receipts']);
                                $searchStr = strtolower(implode(' ', array_unique($dInfo['searchTerms'])));
                            ?>
                            <div class="mobile-report-item td-date-row"
                                 data-date-key="<?php echo htmlspecialchars($dKey); ?>"
                                 data-search="<?php echo htmlspecialchars($searchStr); ?>">
                                <div class="report-avatar"><?php echo htmlspecialchars($dInfo['dayNum']); ?></div>
                                <div class="report-info">
                                    <div class="report-title"><?php echo htmlspecialchars($dInfo['dateLabel']); ?></div>
                                    <div class="report-sub-badge"><?php echo $trxCount; ?> struk &bull; <?php echo (int)$dInfo['itemCount']; ?> item</div>
                                </div>
                                <div class="report-meta-right">
                                    <div class="report-metric-top" style="color:#4f46e5;">Rp <?php echo number_format($dInfo['totalSales'], 0, ',', '.'); ?></div>
                                    <div class="report-metric-bottom" style="font-size:11.5px; color:#059669;">Laba Rp <?php echo number_format($dInfo['totalProfit'], 0, ',', '.'); ?> <i class="fas fa-chevron-right ms-1"></i></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <div class="mobile-empty-state" id="tdDatesEmpty" style="<?php echo empty($td_date_groups) ? 'display:block;' : 'display:none;'; ?>">
                            <i class="fas fa-calendar-times"></i>
                            <h6>Tidak ada transaksi</h6>
                            <p class="small text-muted mb-0">Tidak ada data transaksi pada periode ini.</p>
                        </div>
                    </div>

                    <?php if (!empty($td_date_groups)): ?>
                    <div class="mobile-report-footer-summary">
                        <div class="mobile-report-footer-row">
                            <span class="footer-label">Total Penjualan</span>
                            <span class="footer-value">Rp <?php echo number_format($total_row['total_penjualan'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mobile-report-footer-row highlight">
                            <span class="footer-label">Total Keuntungan</span>
                            <span class="footer-value">Rp <?php echo number_format($total_row['total_keuntungan'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Tahap 2: Daftar No. Struk pada Tanggal Terpilih -->
                <div id="tdViewReceipts" style="display:none;">
                    <div class="td-drill-header">
                        <button type="button" class="td-back-btn" id="tdBtnBackToDates">
                            <i class="fas fa-arrow-left"></i> Tanggal
                        </button>
                        <span class="td-drill-date-pill" id="tdSelectedDateLabel">-</span>
                    </div>
                    <div class="mobile-report-toolbar">
                        <div class="mobile-report-search-wrap">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="tdSearchReceipts" class="form-control" placeholder="Cari no. struk atau kasir..." autocomplete="off">
                            <button type="button" id="tdClearReceipts" class="btn-clear-search" style="display:none;" title="Hapus"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <div class="mobile-report-list" id="tdReceiptsList"></div>
                    <div class="mobile-empty-state" id="tdReceiptsEmpty" style="display:none;">
                        <i class="fas fa-receipt"></i>
                        <h6>No. struk tidak ditemukan</h6>
                        <p class="small text-muted mb-0">Coba ubah kata kunci pencarian.</p>
                    </div>
                </div>
            </div>

            <!-- Detail Table (Print Source) -->
            <div class="table-card td-print-only-table">
                <div class="table-responsive">
                    <div class="table-scroll-container">
                        <table class="table table-hover" id="tdReportPrintTable">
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
            <div class="mt-3 hide-in-print">
                <button class="btn btn-secondary" onclick="printReportTable()">
                    <i class="fas fa-print"></i> Cetak Laporan
                </button>
            </div>
        </div>
    </div>

    <!-- Tahap 3: Modal Preview Struk & Bagikan via WhatsApp (Persis Gaya Transaksi Penjualan) -->
    <div class="modal fade" id="tdPreviewReceiptModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.2); overflow: hidden;">
                <div class="modal-header d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px 15px 0 0; padding: 12px 16px;">
                    <h5 class="modal-title text-white mb-0" style="font-size: 15.5px; font-weight: 700;">
                        <i class="fas fa-receipt me-2"></i> Preview Struk
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-light text-primary fw-bold" id="tdBtnDownloadReceipt" style="border-radius: 8px; font-size: 12px; padding: 5px 10px;">
                            <i class="fas fa-download me-1"></i> Download
                        </button>
                        <button type="button" class="btn btn-sm btn-light text-success fw-bold" id="tdBtnShareLinkOrImage" style="border-radius: 8px; font-size: 12px; padding: 5px 10px;">
                            <i class="fas fa-share-alt me-1"></i> Bagikan
                        </button>
                        <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-3" style="max-height: 70vh; overflow-y: auto; background: #e2e8f0; display: flex; flex-direction: column; align-items: center;">
                    <div id="tdCancelStatusBanner" class="alert alert-danger w-100 small py-2 mb-2" style="display:none;"></div>
                    <div id="tdPreviewReceiptContent">
                        <div class="text-center py-4 text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat struk...</div>
                    </div>
                </div>
                <div class="modal-footer justify-content-center flex-wrap gap-2" style="border-top: 1px solid #e9ecef; padding: 10px 12px; background: #ffffff;">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 py-2" data-bs-dismiss="modal" style="border-radius: 8px;">
                        <i class="fas fa-times me-1"></i> Tutup
                    </button>
                    <button type="button" class="btn btn-success btn-sm px-3 py-2 fw-bold" id="tdBtnOpenWaModal" style="background-color: #25D366; border-color: #25D366; border-radius: 8px;">
                        <i class="fab fa-whatsapp me-1"></i> Kirim WA
                    </button>
                    <button type="button" class="btn btn-primary btn-sm px-3 py-2 fw-bold" id="tdBtnModalReprint" style="border-radius: 8px;">
                        <i class="fas fa-print me-1"></i> Cetak Ulang
                    </button>
                    <?php if (strtolower((string)($_SESSION['role'] ?? '')) === 'admin'): ?>
                    <button type="button" class="btn btn-danger btn-sm px-3 py-2 fw-bold" id="tdBtnCancelSaleModal" style="border-radius: 8px; display:none;">
                        <i class="fas fa-ban me-1"></i> Batalkan
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Bagikan via WhatsApp (Foto / Teks, Tanpa Link) -->
    <div class="modal fade" id="tdWaReceiptModal" tabindex="-1" aria-hidden="true" style="z-index: 1068;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.22); overflow: hidden;">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); padding: 12px 16px;">
                    <h6 class="modal-title mb-0 fw-bold"><i class="fab fa-whatsapp me-2"></i> Kirim / Bagikan Struk</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted mb-1">Nomor WhatsApp Pelanggan (Opsional)</label>
                        <input type="tel" class="form-control form-control-sm" id="tdWaPhoneInput" placeholder="Contoh: 081234567890">
                    </div>

                    <ul class="nav nav-pills nav-fill mb-3 small" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-1" id="td-wa-photo-tab" data-bs-toggle="pill" data-bs-target="#tdWaPhotoPane" type="button" role="tab">
                                <i class="fas fa-image me-1"></i> Foto Struk
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1" id="td-wa-text-tab" data-bs-toggle="pill" data-bs-target="#tdWaTextPane" type="button" role="tab">
                                <i class="fas fa-align-left me-1"></i> Teks Struk
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active text-center" id="tdWaPhotoPane" role="tabpanel">
                            <div id="tdWaImageLoading" class="py-4 text-muted small">
                                <i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i>
                                <div>Membuat gambar foto struk...</div>
                            </div>
                            <div id="tdWaImageWrap" style="display:none;">
                                <img id="tdWaImagePreview" src="" alt="Preview Foto Struk" style="max-width: 100%; max-height: 260px; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                            </div>
                        </div>
                        <div class="tab-pane fade" id="tdWaTextPane" role="tabpanel">
                            <textarea id="tdWaTextPreview" class="form-control form-control-sm font-monospace" rows="8" style="font-size: 11.5px;"></textarea>
                        </div>
                    </div>

                    <div id="tdWaAlert" class="alert alert-success py-1 px-2 mt-2 mb-0 small text-center" style="display:none;"></div>
                </div>
                <div class="modal-footer p-2 border-top d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" id="tdBtnWaDownload">
                        <i class="fas fa-download me-1"></i> Download Foto
                    </button>
                    <button type="button" class="btn btn-success btn-sm flex-fill fw-bold" id="tdBtnSendWa">
                        <i class="fab fa-whatsapp me-1"></i> Kirim WhatsApp
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notifikasi Cetak Ulang -->
    <div class="position-fixed bottom-0 start-50 translate-middle-x p-3" style="z-index: 1090; pointer-events: none;">
        <div id="tdReprintStatusBox" class="alert shadow-sm mb-0 py-2 px-3 small fw-semibold" style="display:none; pointer-events: auto; border-radius: 10px;"></div>
    </div>

    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="../../assets/vendor/html2canvas/html2canvas.min.js"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <!-- Print Service Client for silent printer support -->
    <script src="../../assets/js/android-bluetooth-client.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/print-service-client.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/cancel-transaction-modal.js?v=20261214"></script>
    <script>
        window.TD_MOBILE_GROUPS = <?php echo json_encode($td_mobile_payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
        window.TD_INITIAL_FILTER_NOMOR_STRUK = <?php echo json_encode((string)($_GET['nomor_struk'] ?? '')); ?>;
        window.TD_STORE_NAME = <?php echo json_encode((string)($settings['nama_toko'] ?? 'POS')); ?>;
        window.TD_STORE_ADDRESS = <?php echo json_encode((string)($settings['alamat_toko'] ?? '')); ?>;
        window.TD_PERIODE_LABEL = <?php echo json_encode(date('d/m/Y', strtotime($start_date)) . ' - ' . date('d/m/Y', strtotime($end_date))); ?>;
        window.TD_BASE_URL = <?php echo json_encode($base_url); ?>;
        window.POS_BASE_URL = <?php echo json_encode($base_url); ?>;
        window.TD_PRINT_CONFIG = <?php echo json_encode([
            'print_mode' => (string)($settings['print_mode'] ?? 'auto'),
            'android_print_strategy' => (string)($settings['android_print_strategy'] ?? 'server_bridge'),
            'paper_width' => (int)($printer_layout['kertas_width'] ?? 58),
            'printer_name' => (string)($sales_printer['printer_name'] ?? '')
        ]); ?>;
    </script>
    <script src="../../assets/js/modules/reports/transaction-detail-report.js?v=<?php echo time(); ?>"></script>
    <script>
        // Konfigurasi printer detail transaksi.
        /* Sumber key pengaturannya: <?php echo htmlspecialchars($report_printer['setting_key']); ?> */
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
    <script src="../../assets/js/pos-table-pagination.js?v=20261226"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '#tdReportPrintTable tbody',
                    label: 'transaksi',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>