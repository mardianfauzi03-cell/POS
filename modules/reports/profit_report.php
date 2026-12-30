<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/price_calculator.php';
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
ensureCancelTransactionSchema($conn);

// Enforce menu access - izinkan user jika memiliki akses ke menu 'profit_report'
enforceMenuAccess($conn, 'profit_report');

// Ambil setting printer laporan KEUNTUNGAN dari helper terpusat (scoped to tenant & store).
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'profit');
$ukuran_kertas = $report_printer['paper_size'];
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Keuntungan - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/profit-report.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Laporan Keuntungan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <?php
        $levels_list = [];
        $lvl_q = $conn->query("SELECT * FROM level_pelanggan WHERE tenant_id = $repTid AND store_id = $repSid ORDER BY urutan ASC");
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
                            ?>
                                <option value="<?php echo $lvl['id']; ?>" <?php echo ($selected_level_id === intval($lvl['id'])) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lvlNama); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="filter-btn-group w-100">
                            <button type="submit" class="btn btn-primary flex-fill">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="profit_report.php" class="btn btn-secondary flex-fill">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <?php
        $start_date = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : date('Y-m-d');
        $end_date = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : date('Y-m-d');
        $show_report = true;
        
        // Fetch piutang data early for display below address
        $start_date_esc = $conn->real_escape_string($start_date);
        $end_date_esc = $conn->real_escape_string($end_date);
        
        $total_piutang_belum_lunas = 0;
        $total_pembayaran_piutang = 0;
        
        $sql_piutang = "SELECT COALESCE(SUM(sisa_jumlah), 0) AS total_piutang FROM piutang WHERE tenant_id = $repTid AND store_id = $repSid AND status != 'paid'";
        $result_piutang = $conn->query($sql_piutang);
        if ($result_piutang && $result_piutang->num_rows > 0) {
            $row_piutang = $result_piutang->fetch_assoc();
            $total_piutang_belum_lunas = (float)($row_piutang['total_piutang'] ?? 0);
        }
        
        $sql_pembayaran_piutang = "SELECT COALESCE(SUM(jumlah_pembayaran), 0) AS total_pembayaran FROM pembayaran_piutang WHERE tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_pembayaran) BETWEEN '$start_date_esc' AND '$end_date_esc'";
        $result_pembayaran_piutang = $conn->query($sql_pembayaran_piutang);
        if ($result_pembayaran_piutang && $result_pembayaran_piutang->num_rows > 0) {
            $row_pembayaran_piutang = $result_pembayaran_piutang->fetch_assoc();
            $total_pembayaran_piutang = (float)($row_pembayaran_piutang['total_pembayaran'] ?? 0);
        }
        ?>
        
        <?php if ($show_report): ?>
        <div class="no-print d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <h2 class="mb-0">Laporan Keuntungan</h2>
            <button id="btn-print-profit-report" class="btn btn-primary" type="button"><i class="fas fa-print me-2"></i>Cetak Laporan</button>
        </div>
        <div class="print-container">
            <?php if (!empty($settings['logo_toko'])): ?>
                <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
            <?php endif; ?>
            <h2 style="text-align: center; margin-bottom: 20px;">Laporan Keuntungan</h2>
            <div style="text-align: center; margin-bottom: 12px;">
                <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                <?php if ($alamat_toko_report !== ''): ?>
                    <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                <?php endif; ?>
            </div>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
            
            <!-- Piutang Information Section -->
            <div class="mb-3 p-2 bg-light border rounded">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div class="flex-fill text-end">
                        <div class="fw-bold">Piutang Belum Lunas</div>
                        <div class="text-danger fw-semibold">Rp <?php echo number_format($total_piutang_belum_lunas, 0, ',', '.'); ?></div>
                    </div>
                    <div class="flex-fill text-end">
                        <div class="fw-bold">Pembayaran Piutang</div>
                        <div class="text-success fw-semibold">Rp <?php echo number_format($total_pembayaran_piutang, 0, ',', '.'); ?></div>
                    </div>
                </div>
            </div>
            <?php
            $where_profit = "tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_transaksi) BETWEEN '$start_date' AND '$end_date' AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = transaksi_detail.nomor_struk AND pj_c.tenant_id = transaksi_detail.tenant_id AND pj_c.store_id = transaksi_detail.store_id AND pj_c.status = 'cancelled')";
            if ($selected_level_id !== null) {
                $where_profit .= " AND level_pelanggan_id = $selected_level_id";
            }

            $sql = "SELECT produk_id, nama_produk, 
                SUM(jumlah * CASE 
                    WHEN berat_kg_satuan IS NULL OR berat_kg_satuan <= 0 THEN 1 
                    ELSE berat_kg_satuan 
                END) as total_qty, 
                SUM(subtotal) as omset, 
                SUM(subtotal - keuntungan) as modal, 
                SUM(keuntungan) as total_keuntungan 
                FROM transaksi_detail 
                WHERE $where_profit
                GROUP BY produk_id, nama_produk 
                ORDER BY total_keuntungan DESC";
            $result = $conn->query($sql);
            $profit_rows = [];
            $mobile_profit_items = [];
            $count_profit_pos = 0;
            $count_profit_neg = 0;
            $grand_total_keuntungan = 0;
            $grand_total_qty = 0;
            $grand_total_omset = 0;
            $grand_total_modal = 0;

            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $keuntungan = (float)($row["total_keuntungan"] ?? 0);
                    $omset = (float)($row["omset"] ?? 0);
                    $modal = (float)($row["modal"] ?? 0);
                    $qty = (float)($row["total_qty"] ?? 0);
                    $total_qty = (fmod($qty, 1.0) == 0.0)
                        ? number_format($qty, 0, ',', '.')
                        : number_format($qty, 3, ',', '.');
                    $price_per_kg = format_price_per_kg($modal, $row["nama_produk"]);

                    $row['_keuntungan'] = $keuntungan;
                    $row['_omset'] = $omset;
                    $row['_modal'] = $modal;
                    $row['_total_qty'] = $total_qty;
                    $row['_price_per_kg'] = $price_per_kg;
                    $profit_rows[] = $row;

                    $grand_total_keuntungan += $keuntungan;
                    $grand_total_qty += $qty;
                    $grand_total_omset += $omset;
                    $grand_total_modal += $modal;

                    $is_pos = ($keuntungan >= 0);
                    if ($is_pos) $count_profit_pos++;
                    else $count_profit_neg++;

                    $margin_pct = $omset > 0 ? round(($keuntungan / $omset) * 100, 1) : 0;
                    $mobile_profit_items[] = [
                        'avatar' => getReportInitials($row['nama_produk'], 'LB'),
                        'avatarTone' => $is_pos ? 'success' : 'danger',
                        'title' => (string)$row['nama_produk'],
                        'badge' => 'Omset Rp ' . number_format($omset, 0, ',', '.') . ' • Modal Rp ' . number_format($modal, 0, ',', '.'),
                        'rightTop' => $total_qty . ' terjual',
                        'rightBottom' => 'Rp ' . number_format($keuntungan, 0, ',', '.'),
                        'rightBottomClass' => $is_pos ? 'text-success' : 'text-danger',
                        'search' => $row['nama_produk'] . ' ' . ($price_per_kg ?? ''),
                        'filter' => $is_pos ? 'untung' : 'rugi',
                        'detail' => [
                            'avatar' => getReportInitials($row['nama_produk'], 'LB'),
                            'avatarTone' => $is_pos ? 'success' : 'danger',
                            'title' => (string)$row['nama_produk'],
                            'statusLabel' => $is_pos ? 'Untung' : 'Rugi',
                            'statusClass' => $is_pos ? 'status-success' : 'status-danger',
                            'subtitle' => !empty($price_per_kg) ? $price_per_kg : 'Margin ' . $margin_pct . '%',
                            'highlights' => [
                                ['label' => 'Keuntungan', 'value' => 'Rp ' . number_format($keuntungan, 0, ',', '.'), 'bgClass' => $is_pos ? 'bg-stock' : 'bg-danger-soft', 'valClass' => $is_pos ? 'text-success' : 'text-danger'],
                                ['label' => 'Qty Terjual', 'value' => $total_qty, 'bgClass' => 'bg-price', 'valClass' => 'text-primary'],
                                ['label' => 'Omset', 'value' => 'Rp ' . number_format($omset, 0, ',', '.'), 'bgClass' => 'bg-margin', 'valClass' => 'text-indigo'],
                                ['label' => 'Modal', 'value' => 'Rp ' . number_format($modal, 0, ',', '.'), 'bgClass' => 'bg-cost', 'valClass' => 'text-secondary']
                            ]
                        ]
                    ];
                }
            }

            $potongan_retur_approved = 0;
            $sql_retur_approved = "SELECT COALESCE(SUM(
                    CASE
                        WHEN td.total_qty > 0 THEN r.jumlah_retur * (td.total_keuntungan / td.total_qty)
                        ELSE 0
                    END
                ), 0) AS total_potongan_profit
                FROM retur_penjualan r
                LEFT JOIN (
                    SELECT nomor_struk, produk_id,
                           SUM(COALESCE(jumlah, 0)) AS total_qty,
                           SUM(COALESCE(keuntungan, 0)) AS total_keuntungan
                    FROM transaksi_detail
                    WHERE tenant_id = $repTid AND store_id = $repSid
                    GROUP BY nomor_struk, produk_id
                ) td ON td.nomor_struk = r.nomor_struk AND td.produk_id = r.produk_id
                WHERE r.tenant_id = $repTid AND r.store_id = $repSid
                  AND DATE(r.tanggal_retur) BETWEEN '$start_date_esc' AND '$end_date_esc'
                  AND r.status = 'approved'";
            $result_retur_approved = $conn->query($sql_retur_approved);
            if ($result_retur_approved && $result_retur_approved->num_rows > 0) {
                $row_retur_approved = $result_retur_approved->fetch_assoc();
                $potongan_retur_approved = (float)($row_retur_approved['total_potongan_profit'] ?? 0);
            }

            $retur_profit_details = [];
            $sql_retur_detail = "SELECT
                    r.produk_id,
                    COALESCE(MAX(r.nama_produk), CONCAT('Produk #', r.produk_id)) AS nama_produk,
                    SUM(COALESCE(r.jumlah_retur, 0)) AS qty_retur,
                    SUM(
                        CASE
                            WHEN td.total_qty > 0 THEN r.jumlah_retur * (td.total_keuntungan / td.total_qty)
                            ELSE 0
                        END
                    ) AS total_potongan_profit
                FROM retur_penjualan r
                LEFT JOIN (
                    SELECT nomor_struk, produk_id,
                           SUM(COALESCE(jumlah, 0)) AS total_qty,
                           SUM(COALESCE(keuntungan, 0)) AS total_keuntungan
                    FROM transaksi_detail
                    WHERE tenant_id = $repTid AND store_id = $repSid
                    GROUP BY nomor_struk, produk_id
                ) td ON td.nomor_struk = r.nomor_struk AND td.produk_id = r.produk_id
                WHERE r.tenant_id = $repTid AND r.store_id = $repSid
                  AND DATE(r.tanggal_retur) BETWEEN '$start_date_esc' AND '$end_date_esc'
                  AND r.status = 'approved'
                GROUP BY r.produk_id
                ORDER BY total_potongan_profit DESC, nama_produk ASC";
            $result_retur_detail = $conn->query($sql_retur_detail);
            if ($result_retur_detail && $result_retur_detail->num_rows > 0) {
                while ($row_retur_detail = $result_retur_detail->fetch_assoc()) {
                    $retur_profit_details[] = $row_retur_detail;
                }
            }

            $gross_profit = $grand_total_keuntungan;
            $net_profit_final = $gross_profit - $potongan_retur_approved;

            $profit_pills = [['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_profit_items)]];
            if ($count_profit_neg > 0) {
                $profit_pills[] = ['value' => 'untung', 'label' => 'Untung', 'count' => $count_profit_pos];
                $profit_pills[] = ['value' => 'rugi', 'label' => 'Rugi', 'count' => $count_profit_neg];
            }

            echo '<div class="no-print">';
            renderMobileReportList([
                'id' => 'profitReport',
                'searchPlaceholder' => 'Cari nama produk...',
                'pills' => $profit_pills,
                'items' => $mobile_profit_items,
                'emptyTitle' => 'Tidak ada data keuntungan',
                'emptyText' => 'Tidak ada transaksi pada periode atau level yang dipilih.',
                'footerSummary' => [
                    ['label' => 'Total Omset', 'value' => 'Rp ' . number_format($grand_total_omset, 0, ',', '.')],
                    ['label' => 'Total Modal', 'value' => 'Rp ' . number_format($grand_total_modal, 0, ',', '.')],
                    ['label' => 'Potongan Retur (Disetujui)', 'value' => '-Rp ' . number_format($potongan_retur_approved, 0, ',', '.')],
                    ['label' => 'Keuntungan Bersih (Final)', 'value' => 'Rp ' . number_format($net_profit_final, 0, ',', '.'), 'highlight' => true]
                ]
            ]);

            if (!empty($retur_profit_details)) {
                $mobile_retur_items = [];
                foreach ($retur_profit_details as $detail) {
                    $qty_r = (float)($detail['qty_retur'] ?? 0);
                    $tot_pot = (float)($detail['total_potongan_profit'] ?? 0);
                    $pot_unit = $qty_r > 0 ? ($tot_pot / $qty_r) : 0;
                    $qty_r_disp = (fmod($qty_r, 1.0) == 0.0) ? number_format($qty_r, 0, ',', '.') : number_format($qty_r, 3, ',', '.');
                    $mobile_retur_items[] = [
                        'avatar' => getReportInitials($detail['nama_produk'] ?? 'RT', 'RT'),
                        'avatarTone' => 'danger',
                        'title' => (string)($detail['nama_produk'] ?? '-'),
                        'badge' => 'Potongan/Unit: Rp ' . number_format($pot_unit, 0, ',', '.'),
                        'rightTop' => $qty_r_disp . ' retur',
                        'rightBottom' => '-Rp ' . number_format($tot_pot, 0, ',', '.'),
                        'rightBottomClass' => 'text-danger',
                        'search' => (string)($detail['nama_produk'] ?? ''),
                        'filter' => 'all',
                        'detail' => [
                            'avatar' => getReportInitials($detail['nama_produk'] ?? 'RT', 'RT'),
                            'avatarTone' => 'danger',
                            'title' => (string)($detail['nama_produk'] ?? '-'),
                            'statusLabel' => 'Retur Disetujui',
                            'statusClass' => 'status-danger',
                            'highlights' => [
                                ['label' => 'Qty Retur', 'value' => $qty_r_disp, 'bgClass' => 'bg-cost', 'valClass' => 'text-dark'],
                                ['label' => 'Total Potongan', 'value' => 'Rp ' . number_format($tot_pot, 0, ',', '.'), 'bgClass' => 'bg-danger-soft', 'valClass' => 'text-danger']
                            ],
                            'sections' => [[
                                'title' => 'Rincian Potongan Profit',
                                'icon' => 'fas fa-undo text-danger',
                                'fields' => [
                                    ['label' => 'Potongan Profit / Unit', 'value' => 'Rp ' . number_format($pot_unit, 0, ',', '.'), 'fullWidth' => true]
                                ]
                            ]]
                        ]
                    ];
                }
                echo '<h6 class="fw-bold mb-2 hide-in-desktop">Potongan Profit Retur (Disetujui)</h6>';
                renderMobileReportList([
                    'id' => 'profitReturReport',
                    'searchPlaceholder' => 'Cari produk retur...',
                    'items' => $mobile_retur_items
                ]);
            }
            echo '</div>';
            ?>

            <div class="desktop-report-table hide-in-mobile">
            <div class="table-scroll-container">
                <table class="table table-hover mb-0" style="border-collapse: collapse; border: 2px solid #333;">
                <thead style="background: #f0f0f0; border: 2px solid #333;">
                    <tr>
                        <th style="border: 2px solid #333; padding: 7px;">Produk</th>
                        <th style="border: 2px solid #333; padding: 7px; text-align: center;">Qty Terjual</th>
                        <th style="border: 2px solid #333; padding: 7px; text-align: right;">Omset</th>
                        <th style="border: 2px solid #333; padding: 7px; text-align: right;">Modal</th>
                        <th style="border: 2px solid #333; padding: 7px; text-align: right;">Keuntungan</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                if (!empty($profit_rows)) {
                    foreach ($profit_rows as $row) {
                        echo "<tr style='border: 2px solid #333;'>";
                        echo "<td data-label='Produk' style='border: 2px solid #333; padding: 7px;'><strong>" . htmlspecialchars($row["nama_produk"]) . "</strong>";
                        if (!empty($row['_price_per_kg'])) {
                            echo "<br><small style='font-style: italic; color: #666;'>(" . $row['_price_per_kg'] . ")</small>";
                        }
                        echo "</td>";
                        echo "<td data-label='Qty Terjual' style='border: 2px solid #333; padding: 7px; text-align: center;'>" . $row['_total_qty'] . "</td>";
                        echo "<td data-label='Omset' style='border: 2px solid #333; padding: 7px; text-align: right;'>Rp " . number_format($row['_omset'], 0, ',', '.') . "</td>";
                        echo "<td data-label='Modal' style='border: 2px solid #333; padding: 7px; text-align: right;'>Rp " . number_format($row['_modal'], 0, ',', '.') . "</td>";
                        echo "<td data-label='Keuntungan' style='border: 2px solid #333; padding: 7px; text-align: right; font-weight: 700; color: #16a34a;'>Rp " . number_format($row['_keuntungan'], 0, ',', '.') . "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='5'>Tidak ada data</td></tr>";
                }
                ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th style="text-align: left;">TOTAL</th>
                        <th style="text-align: center;"><?php echo number_format($grand_total_qty, 0, ',', '.'); ?></th>
                        <th style="text-align: right;">Rp <?php echo number_format($grand_total_omset, 0, ',', '.'); ?></th>
                        <th style="text-align: right;">Rp <?php echo number_format($grand_total_modal, 0, ',', '.'); ?></th>
                        <th style="text-align: right;">Rp <?php echo number_format($grand_total_keuntungan, 0, ',', '.'); ?></th>
                    </tr>
                    <tr>
                        <th colspan="4" style="text-align: right;">Potongan Profit dari Retur (Disetujui)</th>
                        <th style="text-align: right;">Rp <?php echo number_format($potongan_retur_approved, 0, ',', '.'); ?></th>
                    </tr>
                    <tr>
                        <th colspan="4" style="text-align: right;">Keuntungan Bersih (Final)</th>
                        <th style="text-align: right;">Rp <?php echo number_format($net_profit_final, 0, ',', '.'); ?></th>
                    </tr>
                </tfoot>
            </table>
            </div>

            <div class="mt-3">
                <h4 style="margin: 0 0 10px 0; font-size: 16px;">Detail Potongan Profit Retur (Disetujui)</h4>
                <div class="table-responsive">
                <table class="table table-hover mb-0" style="border-collapse: collapse; border: 2px solid #333;">
                    <thead style="background: #f8f9fa; border: 2px solid #333;">
                        <tr>
                            <th style="border: 2px solid #333; padding: 7px;">Produk</th>
                            <th style="border: 2px solid #333; padding: 7px; text-align: center;">Qty Retur Approved</th>
                            <th style="border: 2px solid #333; padding: 7px; text-align: right;">Potongan Profit / Unit</th>
                            <th style="border: 2px solid #333; padding: 7px; text-align: right;">Total Potongan Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($retur_profit_details)): ?>
                            <?php foreach ($retur_profit_details as $detail): ?>
                                <?php
                                $qty_retur = (float)($detail['qty_retur'] ?? 0);
                                $total_potongan = (float)($detail['total_potongan_profit'] ?? 0);
                                $potongan_per_unit = $qty_retur > 0 ? ($total_potongan / $qty_retur) : 0;
                                $qty_retur_display = (fmod($qty_retur, 1.0) == 0.0)
                                    ? number_format($qty_retur, 0, ',', '.')
                                    : number_format($qty_retur, 3, ',', '.');
                                ?>
                                <tr style="border: 2px solid #333;">
                                    <td style="border: 2px solid #333; padding: 7px;" data-label="Produk"><?php echo htmlspecialchars($detail['nama_produk'] ?? '-'); ?></td>
                                    <td style="border: 2px solid #333; padding: 7px; text-align: center;" data-label="Qty Retur"><?php echo $qty_retur_display; ?></td>
                                    <td style="border: 2px solid #333; padding: 7px; text-align: right;" data-label="Potongan / Unit">Rp <?php echo number_format($potongan_per_unit, 0, ',', '.'); ?></td>
                                    <td style="border: 2px solid #333; padding: 7px; text-align: right; color: #dc3545; font-weight: 600;" data-label="Total Potongan">Rp <?php echo number_format($total_potongan, 0, ',', '.'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr style="border: 2px solid #333;">
                                <td colspan="4" style="border: 2px solid #333; padding: 7px; text-align: center; color: #666;">Tidak ada retur penjualan berstatus disetujui pada periode ini.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                </div>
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
    <script id="profit-report-print-config" type="application/json"><?php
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
    <script src="../../assets/js/modules/reports/profit-report.js"></script>
</body>
</html>