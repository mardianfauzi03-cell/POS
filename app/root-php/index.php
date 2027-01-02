<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: auth/login.php"); 
    exit; 
} 
// Load DB config directly
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/schema_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/shift_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';

ensureMasterPosSchema($conn);
ensureCancelTransactionSchema($conn);
enforceMenuAccess($conn, 'dashboard');

// Fetch pengaturan toko
$settings = getStoreSettings($conn);
$nama_toko = !empty($settings['nama_toko']) ? $settings['nama_toko'] : 'POS Toko';
$logo_url = getStoreLogoUrl($settings['logo_toko'] ?? '');
$dashTid = (int)getCurrentTenantId();
$dashSid = (int)getCurrentStoreId();

function format_rupiah_dash($val) {
    return 'Rp ' . number_format((float)$val, 0, ',', '.');
}

// 1. Omzet hari ini (transaksi_detail)
$omset_query = "SELECT COALESCE(SUM(td.subtotal), 0) as omset FROM transaksi_detail td WHERE td.tenant_id = $dashTid AND td.store_id = $dashSid AND DATE(td.tanggal_transaksi) = CURDATE() AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')";
$omset_result = $conn->query($omset_query);
$omset = ($omset_result && $omset_result->num_rows > 0) ? (float)$omset_result->fetch_assoc()['omset'] : 0;

// 2. Jumlah transaksi hari ini
$count_trx_query = "SELECT COUNT(DISTINCT td.nomor_struk) as count_trx FROM transaksi_detail td WHERE td.tenant_id = $dashTid AND td.store_id = $dashSid AND DATE(td.tanggal_transaksi) = CURDATE() AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')";
$count_trx_result = $conn->query($count_trx_query);
$count_trx = ($count_trx_result && $count_trx_result->num_rows > 0) ? (int)$count_trx_result->fetch_assoc()['count_trx'] : 0;

// 3. Laba kotor hari ini
$profit_query = "SELECT COALESCE(SUM(td.keuntungan), 0) AS keuntungan FROM transaksi_detail td WHERE td.tenant_id = $dashTid AND td.store_id = $dashSid AND DATE(td.tanggal_transaksi) = CURDATE() AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')";
$profit_result = $conn->query($profit_query);
$profit = ($profit_result && $profit_result->num_rows > 0) ? (float)$profit_result->fetch_assoc()['keuntungan'] : 0;

// 4. Pengeluaran hari ini
$expense_query = "SELECT COALESCE(SUM(jumlah), 0) as total_pengeluaran FROM pengeluaran WHERE tenant_id = $dashTid AND store_id = $dashSid AND DATE(tanggal_pengeluaran) = CURDATE()";
$expense_result = $conn->query($expense_query);
$total_expense = ($expense_result && $expense_result->num_rows > 0) ? (float)$expense_result->fetch_assoc()['total_pengeluaran'] : 0;

// 5. Total Piutang belum lunas & Piutang Jatuh Tempo
$total_piutang_query = "SELECT COALESCE(SUM(sisa_jumlah), 0) as total_piutang_belum_lunas FROM piutang WHERE tenant_id = $dashTid AND store_id = $dashSid AND status IN ('unpaid', 'partial', 'overdue')";
$total_piutang_result = $conn->query($total_piutang_query);
$total_piutang_belum_lunas = ($total_piutang_result && $total_piutang_result->num_rows > 0) ? (float)$total_piutang_result->fetch_assoc()['total_piutang_belum_lunas'] : 0;

$overdue_query = "SELECT COUNT(*) as count_overdue, COALESCE(SUM(sisa_jumlah), 0) as nominal_overdue FROM piutang WHERE tenant_id = $dashTid AND store_id = $dashSid AND status IN ('unpaid', 'partial', 'overdue') AND (tanggal_jatuh_tempo <= CURDATE() OR status = 'overdue')";
$overdue_res = $conn->query($overdue_query);
$overdue_data = $overdue_res ? $overdue_res->fetch_assoc() : [];
$count_overdue = (int)($overdue_data['count_overdue'] ?? 0);
$nominal_overdue = (float)($overdue_data['nominal_overdue'] ?? 0);

// 6. Penjualan berdasarkan metode pembayaran hari ini
$metode_list = [];
$metode_sql = "SELECT COALESCE(metode_pembayaran, 'Tunai') as metode, COUNT(DISTINCT nomor_struk) as jml, SUM(total) as total_nominal 
               FROM penjualan 
               WHERE tenant_id = $dashTid AND store_id = $dashSid AND DATE(tanggal_penjualan) = CURDATE() AND COALESCE(status, 'completed') != 'cancelled'
               GROUP BY metode_pembayaran 
               ORDER BY total_nominal DESC";
$metode_res = $conn->query($metode_sql);
$total_metode_nominal = 0;
if ($metode_res) {
    while ($m_row = $metode_res->fetch_assoc()) {
        $metode_list[] = $m_row;
        $total_metode_nominal += (float)$m_row['total_nominal'];
    }
}

// 7. Ringkasan Shift Kasir Aktif
$active_shift = getActiveShift($conn);
$shift_summary = null;
$saldo_kas_aktif = 0;
if ($active_shift) {
    $shift_summary = calculateShiftSummary($conn, $active_shift['id']);
    $saldo_kas_aktif = (float)($shift_summary['kas_seharusnya'] ?? $active_shift['saldo_awal'] ?? 0);
}

// 8. Data Grafik Penjualan 7 Hari Terakhir (MySQL asli)
$chart_labels = [];
$chart_omset = [];
$chart_map = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $chart_map[$d] = 0.0;
}
$chart_sql = "SELECT DATE(td.tanggal_transaksi) as tgl, COALESCE(SUM(td.subtotal), 0) as total_omset
              FROM transaksi_detail td
              WHERE td.tenant_id = $dashTid AND td.store_id = $dashSid
                AND DATE(td.tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')
              GROUP BY DATE(td.tanggal_transaksi)
              ORDER BY tgl ASC";
$chart_res = $conn->query($chart_sql);
if ($chart_res) {
    while ($crow = $chart_res->fetch_assoc()) {
        $tglKey = $crow['tgl'];
        if (isset($chart_map[$tglKey])) {
            $chart_map[$tglKey] = (float)$crow['total_omset'];
        }
    }
}
foreach ($chart_map as $tglKey => $val) {
    $chart_labels[] = date('d/m', strtotime($tglKey));
    $chart_omset[] = $val;
}

// 9. Barang terlaris (best sellers - 30 hari)
if (!function_exists('formatDashboardSoldQty')) {
    function formatDashboardSoldQty($qty, $satuan) {
        $q = (float)$qty;
        $sat = trim((string)$satuan);
        if ($sat === '') $sat = 'pcs';
        $satLower = strtolower($sat);
        if (in_array($satLower, ['gram', 'gr', 'g'], true) && $q >= 1000) {
            $kg = (int)floor($q / 1000);
            $rem = round($q - ($kg * 1000), 2);
            $kgStr = number_format($kg, 0, ',', '.') . 'kg';
            if ($rem > 0.0001) {
                $remStr = (fmod($rem, 1.0) == 0.0) ? number_format($rem, 0, ',', '.') : number_format($rem, 2, ',', '.');
                return $kgStr . ' ' . $remStr . $sat;
            }
            return $kgStr;
        }
        $qtyStr = function_exists('formatReportQty')
            ? formatReportQty($q)
            : ((fmod($q, 1.0) == 0.0) ? number_format($q, 0, ',', '.') : number_format($q, 2, ',', '.'));
        return $qtyStr . ' ' . $sat;
    }
}

$best_sellers_query = "SELECT p.id, p.nama, p.kode, COALESCE(NULLIF(p.satuan_default, ''), 'pcs') AS satuan_dasar, SUM(td.jumlah) as total_terjual 
                       FROM transaksi_detail td 
                       JOIN produk p ON td.produk_id = p.id AND p.tenant_id = td.tenant_id
                       WHERE td.tenant_id = $dashTid AND td.store_id = $dashSid
                         AND DATE(td.tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                         AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')
                       GROUP BY p.id, p.nama, p.kode, p.satuan_default 
                       ORDER BY total_terjual DESC 
                       LIMIT 8";
$best_sellers_result = $conn->query($best_sellers_query);
$best_sellers_rows = [];
if ($best_sellers_result) {
    while ($bsRow = $best_sellers_result->fetch_assoc()) {
        $best_sellers_rows[] = $bsRow;
    }
}

// 10. Barang dengan stok paling sedikit (low stock)
$low_stock_query = "SELECT id, nama, kode, stok, COALESCE(satuan_default, 'pcs') as satuan 
                    FROM produk 
                    WHERE tenant_id = $dashTid AND store_id = $dashSid
                    ORDER BY stok ASC 
                    LIMIT 8";
$low_stock_result = $conn->query($low_stock_query);
$low_stock_rows = [];
if ($low_stock_result) {
    while ($lsRow = $low_stock_result->fetch_assoc()) {
        $low_stock_rows[] = $lsRow;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#667eea">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="POS">
    <title>Dashboard - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 192 192'><rect fill='%23667eea' width='192' height='192'/><text x='50%' y='50%' font-size='100' font-weight='bold' text-anchor='middle' dominant-baseline='middle' fill='white' font-family='Arial'>POS</text></svg>">
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <link href="assets/css/modules/dashboard/index.css?v=20261207" rel="stylesheet">
    <style>
        .kpi-stat-box {
            background: #fff;
            border-radius: 12px;
            padding: 18px 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.04);
            border-left: 5px solid #3b82f6;
            display: flex;
            justify-content: space-between;
            align-items: center;
            height: 100%;
        }
        .kpi-stat-box.success { border-left-color: #10b981; }
        .kpi-stat-box.info { border-left-color: #06b6d4; }
        .kpi-stat-box.warning { border-left-color: #f59e0b; }
        .kpi-stat-box.danger { border-left-color: #ef4444; }
        .kpi-stat-box.purple { border-left-color: #8b5cf6; }
        .kpi-stat-label { font-size: 0.82rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px; }
        .kpi-stat-value { font-size: 1.5rem; font-weight: 800; color: #1e293b; }
        .kpi-stat-sub { font-size: 0.78rem; color: #94a3b8; }
        .kpi-stat-icon { font-size: 2.2rem; opacity: 0.25; }
        
        .shift-dashboard-card {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: #fff;
            border-radius: 14px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.15);
        }
        .shift-stat-label { font-size: 0.75rem; text-transform: uppercase; color: #94a3b8; font-weight: 600; }
        .shift-stat-val { font-size: 1.15rem; font-weight: 700; color: #f8fafc; }
        
        .progress-thin { height: 8px; border-radius: 4px; }
        .cloud-badge-pill {
            background: #eef2ff;
            color: #4338ca;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-3 mb-md-4 px-3 px-md-4 sticky-top d-flex align-items-center justify-content-between flex-nowrap" style="position: relative; min-height: 56px;">
            <div class="d-flex align-items-center <?php echo empty($logo_url) ? 'd-none d-lg-flex' : ''; ?>" style="gap: 12px; flex-shrink: 0;">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar" style="position: static;">
                    <i class="fas fa-bars"></i>
                </button>
                <?php if (!empty($logo_url)): ?>
                    <img src="<?php echo htmlspecialchars($logo_url); ?>" alt="Logo Toko" style="max-height: 36px; max-width: 110px; object-fit: contain;">
                <?php endif; ?>
            </div>
            
            <!-- Posisi Tengah: Teks Berjalan -->
            <div class="dashboard-marquee-container flex-grow-1 mx-3" title="Pengumuman Toko">
                <span class="dashboard-marquee-text text-primary fs-5">
                    ✨ Selamat Datang di <?php echo htmlspecialchars($nama_toko); ?> - Point of Sale ✨
                </span>
            </div>

            <div class="user-info d-lg-flex align-items-center d-none ms-auto flex-shrink-0">
                <span class="me-3 text-dark fw-semibold"><i class="fas fa-user-circle me-1 text-primary"></i> <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(ucfirst($_SESSION['role'] ?? 'Kasir')); ?>)</span>
                <a href="auth/logout.php" class="btn btn-sm btn-outline-danger"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
            </div>
        </nav>

        <!-- Dashboard Content -->
        <div class="container-fluid px-2 px-md-4 pb-4">
            <div class="welcome-header d-flex justify-content-between align-items-center mb-3 mb-md-4 flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">Ringkasan Operasional Toko</h4>
                    <span class="text-muted small">Update otomatis transaksi dan status persediaan hari ini</span>
                </div>

                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="cloud-badge-pill"><i class="fas fa-cloud text-success"></i> Cloud Ready</span>
                    <span class="cloud-badge-pill" id="pwaStatusPill"><i class="fas fa-wifi text-primary"></i> Online POS</span>
                    <div class="pos-timedate-center pos-live-clock shadow-sm px-3 py-1 bg-white rounded border">
                        <i class="fas fa-clock text-primary me-1"></i>
                        <span class="clock-date"><?php echo date('d M Y'); ?></span>
                        <span class="clock-time font-monospace fw-bold ms-1"><?php echo date('H:i'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Overdue Receivables Alert if exists -->
            <?php if ($count_overdue > 0): ?>
                <div class="alert alert-warning border-0 shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 mb-md-4">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-exclamation-triangle fs-4 text-warning"></i>
                        <div>
                            <strong>Perhatian: Ada <?php echo $count_overdue; ?> Piutang Jatuh Tempo / Belum Lunas</strong>
                            <div class="small">Total nominal jatuh tempo: <span class="fw-bold text-danger"><?php echo format_rupiah_dash($nominal_overdue); ?></span></div>
                        </div>
                    </div>
                    <a href="modules/reports/receivables_report.php" class="btn btn-sm btn-warning fw-bold text-dark rounded-pill px-3">
                        Lihat Laporan Piutang <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Main Stats Cards (Omzet, Transaksi, Laba Kotor, Pengeluaran, Saldo Kas, Piutang) -->
            <div class="row g-2 g-md-3 mb-3 mb-md-4">
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box success">
                        <div>
                            <div class="kpi-stat-label">Penjualan Hari Ini</div>
                            <div class="kpi-stat-value text-success"><?php echo format_rupiah_dash($omset); ?></div>
                            <div class="kpi-stat-sub">Total omzet penjualan</div>
                        </div>
                        <i class="fas fa-cash-register kpi-stat-icon text-success"></i>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box info">
                        <div>
                            <div class="kpi-stat-label">Jumlah Transaksi</div>
                            <div class="kpi-stat-value text-info"><?php echo number_format($count_trx, 0, ',', '.'); ?> <span class="fs-6 fw-normal text-muted">Struk</span></div>
                            <div class="kpi-stat-sub">Transaksi hari ini</div>
                        </div>
                        <i class="fas fa-receipt kpi-stat-icon text-info"></i>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box purple">
                        <div>
                            <div class="kpi-stat-label">Laba Kotor</div>
                            <div class="kpi-stat-value text-primary"><?php echo format_rupiah_dash($profit); ?></div>
                            <div class="kpi-stat-sub">Margin omzet - HPP</div>
                        </div>
                        <i class="fas fa-chart-line kpi-stat-icon text-primary"></i>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box danger">
                        <div>
                            <div class="kpi-stat-label">Pengeluaran</div>
                            <div class="kpi-stat-value text-danger"><?php echo format_rupiah_dash($total_expense); ?></div>
                            <div class="kpi-stat-sub">Biaya kas hari ini</div>
                        </div>
                        <i class="fas fa-hand-holding-usd kpi-stat-icon text-danger"></i>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box warning">
                        <div>
                            <div class="kpi-stat-label">Saldo Kas Laci</div>
                            <div class="kpi-stat-value text-warning"><?php echo format_rupiah_dash($saldo_kas_aktif); ?></div>
                            <div class="kpi-stat-sub"><?php echo $active_shift ? 'Shift #' . (int)$active_shift['id'] . ' aktif' : 'Shift belum dibuka'; ?></div>
                        </div>
                        <i class="fas fa-wallet kpi-stat-icon text-warning"></i>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="kpi-stat-box">
                        <div>
                            <div class="kpi-stat-label">Total Piutang</div>
                            <div class="kpi-stat-value text-dark"><?php echo format_rupiah_dash($total_piutang_belum_lunas); ?></div>
                            <div class="kpi-stat-sub">Belum lunas (<?php echo $count_overdue; ?> jatuh tempo)</div>
                        </div>
                        <i class="fas fa-file-invoice-dollar kpi-stat-icon text-primary"></i>
                    </div>
                </div>
            </div>

            <!-- Grafik Penjualan 7 Hari Terakhir -->
            <div class="card border-0 shadow-sm mb-3 mb-md-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-chart-area me-2 text-primary"></i>Tren Penjualan 7 Hari Terakhir</h6>
                    <a href="sales_report.php" class="small text-primary text-decoration-none">Detail Laporan <i class="fas fa-chevron-right ms-1"></i></a>
                </div>
                <div class="card-body">
                    <div class="dashboard-chart-wrap">
                        <canvas id="dashboardSalesChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Middle Section: Shift Kasir & Payment Methods -->
            <div class="row g-3 mb-4">
                <!-- Shift Kasir Live Status Panel -->
                <div class="col-lg-7">
                    <div class="shift-dashboard-card h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-user-clock fs-4 text-warning"></i>
                                    <div>
                                        <h5 class="mb-0 fw-bold">Manajemen Shift Kasir</h5>
                                        <small class="text-white-50">Kontrol laci kas & setoran shift saat ini</small>
                                    </div>
                                </div>
                                <?php if ($active_shift): ?>
                                    <span class="badge bg-success px-3 py-2 fs-7 rounded-pill"><i class="fas fa-circle me-1 animate-pulse" style="font-size: 8px;"></i> Shift Aktif (#<?php echo $active_shift['id']; ?>)</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary px-3 py-2 fs-7 rounded-pill">Tidak Ada Shift Aktif</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($active_shift): ?>
                                <div class="row g-2 mb-3">
                                    <div class="col-sm-3 col-6">
                                        <div class="p-2 rounded bg-white bg-opacity-10">
                                            <div class="shift-stat-label">Kasir</div>
                                            <div class="shift-stat-val text-truncate"><?php echo htmlspecialchars($active_shift['nama_kasir']); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="p-2 rounded bg-white bg-opacity-10">
                                            <div class="shift-stat-label">Buka Shift</div>
                                            <div class="shift-stat-val"><?php echo date('H:i', strtotime($active_shift['waktu_buka'])); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="p-2 rounded bg-white bg-opacity-10">
                                            <div class="shift-stat-label">Modal Awal</div>
                                            <div class="shift-stat-val"><?php echo format_rupiah_dash($active_shift['saldo_awal']); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="p-2 rounded bg-white bg-opacity-10">
                                            <div class="shift-stat-label">Penjualan Tunai</div>
                                            <div class="shift-stat-val text-success"><?php echo format_rupiah_dash($shift_summary['penjualan_tunai'] ?? $active_shift['total_penjualan_tunai']); ?></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-3 rounded bg-white bg-opacity-10 d-flex justify-content-between align-items-center dashboard-shift-cash-bar">
                                    <div>
                                        <div class="shift-stat-label text-warning">Estimasi Kas di Laci Saat Ini:</div>
                                        <div class="fs-4 fw-bold text-warning"><?php echo format_rupiah_dash($shift_summary['kas_seharusnya'] ?? $active_shift['saldo_awal']); ?></div>
                                        <small class="text-white-50" style="font-size: 11px;">(Modal Awal + Penjualan Tunai - Setoran Tunai - Pengeluaran Tunai)</small>
                                    </div>
                                    <div class="d-flex gap-2 dashboard-shift-actions">
                                        <a href="modules/setoran/index.php" class="btn btn-sm btn-outline-warning">
                                            <i class="fas fa-hand-holding-usd me-1"></i> Setoran Kas
                                        </a>
                                        <a href="modules/shift/index.php" class="btn btn-sm btn-light fw-bold text-dark">
                                            <i class="fas fa-store-alt-slash me-1"></i> Tutup Shift
                                        </a>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="py-4 text-center">
                                    <i class="fas fa-door-open fa-3x text-secondary mb-2" style="opacity: 0.5;"></i>
                                    <p class="text-white-50 mb-3">Kasir belum membuka shift aktif. Buka shift terlebih dahulu sebelum melayani transaksi tunai.</p>
                                    <a href="modules/shift/index.php" class="btn btn-primary px-4 rounded-pill">
                                        <i class="fas fa-key me-1"></i> Buka Shift Sekarang
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Penjualan Berdasarkan Metode Pembayaran -->
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-wallet me-2 text-primary"></i>Metode Pembayaran (Hari Ini)</h6>
                            <span class="badge bg-light text-dark border"><?php echo count($metode_list); ?> Metode</span>
                        </div>
                        <div class="card-body">
                            <?php if (empty($metode_list)): ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-credit-card fa-2x mb-2 text-secondary" style="opacity: 0.4;"></i>
                                    <div class="small">Belum ada transaksi hari ini</div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($metode_list as $met): 
                                    $pct = $total_metode_nominal > 0 ? round(($met['total_nominal'] / $total_metode_nominal) * 100) : 0;
                                ?>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="fw-bold small text-dark">
                                                <i class="fas fa-check-circle text-primary me-1"></i> <?php echo htmlspecialchars(ucfirst($met['metode'])); ?>
                                                <span class="text-muted fw-normal">(<?php echo $met['jml']; ?> trx)</span>
                                            </span>
                                            <span class="fw-bold text-dark small"><?php echo format_rupiah_dash($met['total_nominal']); ?> (<?php echo $pct; ?>%)</span>
                                        </div>
                                        <div class="progress progress-thin bg-light">
                                            <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $pct; ?>%"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Best Sellers & Low Stock Tables -->
            <div class="row g-3">
                <!-- Barang Terlaris -->
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-fire me-2 text-danger"></i>Produk Terlaris (30 Hari Terakhir)</h6>
                            <a href="modules/reports/sales_by_product.php" class="small text-primary text-decoration-none">Lihat Semua <i class="fas fa-chevron-right ms-1"></i></a>
                        </div>
                        <div class="card-body p-0">
                            <!-- Tampilan Mobile Simpel (Ringkas) -->
                            <div class="d-md-none dash-mobile-list">
                                <?php if (!empty($best_sellers_rows)): ?>
                                    <?php foreach ($best_sellers_rows as $idx => $row): ?>
                                        <div class="dash-mobile-row">
                                            <div class="dash-mobile-badge-avatar"><?php echo $idx + 1; ?></div>
                                            <div class="dash-mobile-info">
                                                <div class="dash-mobile-name"><?php echo htmlspecialchars($row['nama']); ?></div>
                                                <div class="dash-mobile-code"><?php echo htmlspecialchars($row['kode'] ?: '-'); ?></div>
                                            </div>
                                            <span class="dash-mobile-pill pill-success"><?php echo htmlspecialchars(formatDashboardSoldQty($row['total_terjual'], $row['satuan_dasar'] ?? 'pcs')); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4 text-muted small">Belum ada data penjualan 30 hari terakhir</div>
                                <?php endif; ?>
                            </div>

                            <!-- Tampilan Desktop Tabel -->
                            <div class="table-responsive d-none d-md-block">
                                <table class="table table-hover table-striped mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Nama Produk</th>
                                            <th>Kode</th>
                                            <th class="text-end">Terjual</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($best_sellers_rows)): ?>
                                            <?php foreach ($best_sellers_rows as $row): ?>
                                                <tr>
                                                    <td class="fw-semibold text-dark" data-label="Produk"><?php echo htmlspecialchars($row['nama']); ?></td>
                                                    <td data-label="Kode"><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($row['kode'] ?: '-'); ?></span></td>
                                                    <td class="text-end" data-label="Terjual">
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold fs-7">
                                                            <?php echo htmlspecialchars(formatDashboardSoldQty($row['total_terjual'], $row['satuan_dasar'] ?? 'pcs')); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="3" class="text-center py-4 text-muted">Belum ada data penjualan 30 hari terakhir</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Barang dengan Stok Paling Sedikit -->
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Produk Stok Menipis</h6>
                            <a href="modules/reports/stock_card.php" class="small text-primary text-decoration-none">Kartu Stok <i class="fas fa-chevron-right ms-1"></i></a>
                        </div>
                        <div class="card-body p-0">
                            <!-- Tampilan Mobile Simpel (Ringkas) -->
                            <div class="d-md-none dash-mobile-list">
                                <?php if (!empty($low_stock_rows)): ?>
                                    <?php foreach ($low_stock_rows as $row):
                                        $stk = (float)$row['stok'];
                                        $tone = ($stk <= 0) ? 'danger' : (($stk <= 5) ? 'warning' : 'neutral');
                                        $unit = $row['satuan'] ?: 'pcs';
                                    ?>
                                        <a href="modules/reports/stock_card.php?produk_id=<?php echo (int)$row['id']; ?>" class="dash-mobile-row">
                                            <div class="dash-mobile-badge-avatar tone-<?php echo $tone; ?>"><?php echo htmlspecialchars(getReportInitials($row['nama'], 'PR')); ?></div>
                                            <div class="dash-mobile-info">
                                                <div class="dash-mobile-name"><?php echo htmlspecialchars($row['nama']); ?></div>
                                                <div class="dash-mobile-code"><?php echo htmlspecialchars($row['kode'] ?: '-'); ?></div>
                                            </div>
                                            <span class="dash-mobile-pill pill-<?php echo $tone; ?>"><?php echo formatReportQty($stk) . ' ' . htmlspecialchars($unit); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4 text-muted small">Tidak ada data stok produk</div>
                                <?php endif; ?>
                            </div>

                            <!-- Tampilan Desktop Tabel -->
                            <div class="table-responsive d-none d-md-block">
                                <table class="table table-hover table-striped mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Nama Produk</th>
                                            <th>Kode</th>
                                            <th class="text-end">Sisa Stok</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($low_stock_rows)): ?>
                                            <?php foreach ($low_stock_rows as $row): 
                                                $stk = (float)$row['stok'];
                                                $badge_color = ($stk <= 0) ? 'danger' : (($stk <= 5) ? 'warning text-dark' : 'secondary');
                                            ?>
                                                <tr>
                                                    <td class="fw-semibold text-dark" data-label="Produk"><?php echo htmlspecialchars($row['nama']); ?></td>
                                                    <td data-label="Kode"><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($row['kode'] ?: '-'); ?></span></td>
                                                    <td class="text-end" data-label="Sisa Stok">
                                                        <span class="badge bg-<?php echo $badge_color; ?> fw-bold">
                                                            <?php echo number_format($stk, 0, ',', '.'); ?> <?php echo htmlspecialchars($row['satuan'] ?: 'pcs'); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="3" class="text-center py-4 text-muted">Tidak ada data stok produk</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/chartjs/chart.min.js"></script>
    <script src="assets/js/common.js"></script>
    
    <!-- Dashboard Responsive Chart & Online Status -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('dashboardSalesChart');
            if (ctx && typeof Chart !== 'undefined') {
                const labels = <?php echo json_encode($chart_labels); ?>;
                const values = <?php echo json_encode($chart_omset); ?>;
                const isCompact = window.innerWidth <= 576;

                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Omzet (Rp)',
                            data: values,
                            backgroundColor: 'rgba(102, 126, 234, 0.85)',
                            borderColor: '#5a67d8',
                            borderWidth: 1,
                            borderRadius: 6,
                            maxBarThickness: 42
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const val = Number(context.raw || 0);
                                        return 'Omzet: Rp ' + val.toLocaleString('id-ID');
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: {
                                    font: { size: isCompact ? 10 : 12 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    font: { size: isCompact ? 10 : 11 },
                                    callback: function(value) {
                                        if (value >= 1000000) return (value / 1000000).toFixed(1).replace(/\.0$/, '') + ' Jt';
                                        if (value >= 1000) return Math.round(value / 1000) + ' Rb';
                                        return value;
                                    }
                                }
                            }
                        }
                    }
                });
            }

            function syncDashNetPill() {
                const pill = document.getElementById('pwaStatusPill');
                if (!pill) return;
                if (navigator.onLine) {
                    pill.innerHTML = '<i class="fas fa-wifi text-success"></i> Online POS';
                } else {
                    pill.innerHTML = '<i class="fas fa-plane-slash text-danger"></i> Offline Mode';
                }
            }
            window.addEventListener('online', syncDashNetPill);
            window.addEventListener('offline', syncDashNetPill);
            syncDashNetPill();
        });
    </script>
</body>
</html>
