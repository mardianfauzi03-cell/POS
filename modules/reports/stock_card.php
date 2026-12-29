<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/schema_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';

ensureMasterPosSchema($conn);
enforceMenuAccess($conn, 'stock_card');

// Ambil info toko (scoped to tenant & store)
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? 'POS Toko'));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'stock');
$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

// Filter parameter
$start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
$produk_id = isset($_GET['produk_id']) && $_GET['produk_id'] !== '' ? intval($_GET['produk_id']) : 0;
$jenis_filter = trim($_GET['jenis_transaksi'] ?? '');

// Ambil daftar produk untuk pilihan dropdown
$products_list = [];
$prod_res = $conn->query("SELECT id, kode, nama, kode_bar, COALESCE(satuan_default, 'pcs') as satuan, stok FROM produk WHERE tenant_id = $repTid AND store_id = $repSid ORDER BY nama ASC");
if ($prod_res) {
    while ($pr = $prod_res->fetch_assoc()) {
        $products_list[] = $pr;
    }
}

// Biarkan default kosong (blank) sampai pengguna memilih produk dari pencarian
// Detail produk terpilih
$selected_product = null;
foreach ($products_list as $p) {
    if (intval($p['id']) === $produk_id) {
        $selected_product = $p;
        break;
    }
}

$start_date_esc = $conn->real_escape_string($start_date);
$end_date_esc = $conn->real_escape_string($end_date);

$mutasi_rows = [];
$saldo_awal_periode = 0;
$total_masuk_periode = 0;
$total_keluar_periode = 0;
$saldo_akhir_periode = 0;

if ($selected_product) {
    $current_stock = (float)$selected_product['stok'];

    // 1. Hitung total semua mutasi tercatat untuk produk ini (scoped to tenant & store)
    $res_all = $conn->query("SELECT SUM(qty_masuk) as all_in, SUM(qty_keluar) as all_out FROM riwayat_mutasi_stok WHERE tenant_id = $repTid AND store_id = $repSid AND produk_id = $produk_id");
    $row_all = $res_all ? $res_all->fetch_assoc() : null;
    $net_all = (float)($row_all['all_in'] ?? 0) - (float)($row_all['all_out'] ?? 0);
    $baseline_stock = max(0, $current_stock - $net_all);

    // 2. Hitung mutasi sebelum periode ($start_date 00:00:00)
    $res_prev = $conn->query("SELECT SUM(qty_masuk) as prev_in, SUM(qty_keluar) as prev_out FROM riwayat_mutasi_stok WHERE tenant_id = $repTid AND store_id = $repSid AND produk_id = $produk_id AND tanggal < '{$start_date_esc} 00:00:00'");
    $row_prev = $res_prev ? $res_prev->fetch_assoc() : null;
    $net_prev = (float)($row_prev['prev_in'] ?? 0) - (float)($row_prev['prev_out'] ?? 0);
    $saldo_awal_periode = $baseline_stock + $net_prev;

    // 3. Ambil mutasi dalam periode
    $where_mut = ["tenant_id = $repTid", "store_id = $repSid", "produk_id = $produk_id", "tanggal BETWEEN '{$start_date_esc} 00:00:00' AND '{$end_date_esc} 23:59:59'"];
    if ($jenis_filter !== '') {
        $jf_esc = $conn->real_escape_string($jenis_filter);
        $where_mut[] = "jenis_transaksi = '$jf_esc'";
    }
    $where_sql = implode(" AND ", $where_mut);

    $mut_sql = "SELECT * FROM riwayat_mutasi_stok WHERE $where_sql ORDER BY tanggal ASC, id ASC";
    $mut_res = $conn->query($mut_sql);

    $running_balance = $saldo_awal_periode;
    if ($mut_res) {
        while ($mr = $mut_res->fetch_assoc()) {
            $in = (float)$mr['qty_masuk'];
            $out = (float)$mr['qty_keluar'];
            $running_balance = $running_balance + $in - $out;
            $mr['running_balance'] = $running_balance;

            $total_masuk_periode += $in;
            $total_keluar_periode += $out;
            $mutasi_rows[] = $mr;
        }
    }
    $saldo_akhir_periode = $running_balance;
}

function getBadgeJenis($jenis) {
    switch (strtolower($jenis)) {
        case 'pembelian':
            return '<span class="badge bg-success"><i class="fas fa-truck-loading me-1"></i>Pembelian</span>';
        case 'penjualan':
            return '<span class="badge bg-primary"><i class="fas fa-cash-register me-1"></i>Penjualan</span>';
        case 'retur_penjualan':
            return '<span class="badge bg-warning text-dark"><i class="fas fa-undo me-1"></i>Retur Jual</span>';
        case 'retur_pembelian':
            return '<span class="badge bg-danger"><i class="fas fa-reply me-1"></i>Retur Beli</span>';
        case 'stok_opname':
            return '<span class="badge bg-purple text-white" style="background:#8b5cf6;"><i class="fas fa-clipboard-check me-1"></i>Opname</span>';
        case 'penyesuaian_stok':
            return '<span class="badge bg-secondary"><i class="fas fa-sliders-h me-1"></i>Penyesuaian</span>';
        case 'bundling':
            return '<span class="badge bg-warning text-dark"><i class="fas fa-boxes-stacked me-1"></i>Keluar Bundling</span>';
        case 'retur_bundling':
            return '<span class="badge bg-info text-dark"><i class="fas fa-undo me-1"></i>Retur Bundling</span>';
        default:
            return '<span class="badge bg-info text-dark">' . htmlspecialchars(ucfirst(str_replace('_', ' ', $jenis))) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Kartu Stok / Mutasi Stok - <?php echo htmlspecialchars($nama_toko_report); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .kpi-card {
            background: #fff;
            border-radius: 8px;
            padding: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
            border-left: 4px solid #3b82f6;
        }
        .kpi-card.success { border-left-color: #10b981; }
        .kpi-card.danger { border-left-color: #ef4444; }
        .kpi-card.purple { border-left-color: #8b5cf6; }
        .kpi-title { font-size: 0.82rem; color: #64748b; font-weight: 600; text-transform: uppercase; margin-bottom: 4px; }
        .kpi-value { font-size: 1.35rem; font-weight: 700; color: #1e293b; }
        .table th { background: #f8fafc; font-size: 0.85rem; font-weight: 600; vertical-align: middle; }
        .table td { font-size: 0.85rem; vertical-align: middle; }
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            .no-print, .top-navbar, .sidebar, #menuToggle, .filter-card, .mobile-report-container, .hide-in-print, #modalReportDetail, .sc-screen-only { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; }
            body { font-size: 9pt; background: #fff !important; }
            #stockCardPrintSection { display: block !important; }
            #stockCardPrintSection h2 { text-align: center; font-size: 16pt; font-weight: 700; margin: 0 0 4px 0; color: #1e293b; }
            #stockCardPrintSection table { width: 100% !important; border-collapse: collapse !important; border: 1.5px solid #111 !important; font-size: 8.5pt !important; }
            #stockCardPrintSection th, #stockCardPrintSection td { border: 1px solid #111 !important; padding: 4px 6px !important; color: #111 !important; }
            #stockCardPrintSection thead th { background-color: #ececec !important; text-align: center !important; font-weight: 700 !important; }
            #stockCardPrintSection .print-summary { margin-top: 10px; border-top: 1.5px solid #111; padding-top: 8px; }
        }
        #stockCardPrintSection { display: none; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar no-print">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2 class="h5 mb-0"><i class="fas fa-warehouse me-2"></i>Kartu Stok / Mutasi Stok</h2>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <div class="p-3">
            <!-- Filter Card -->
            <div class="card border-0 shadow-sm mb-4 filter-card no-print">
                <div class="card-body">
                    <form method="GET" action="" id="formFilterKartuStok">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4 col-sm-12">
                                <label class="form-label small fw-bold">Pilih / Cari Produk (Ketik Nama / Kode)</label>
                                <div class="position-relative">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white"><i class="fas fa-search text-primary"></i></span>
                                        <input type="text" class="form-control form-control-sm" id="searchProductStockCard" placeholder="Ketik nama produk, kode, atau barcode..." autocomplete="off" value="<?php echo htmlspecialchars($selected_product ? '[' . ($selected_product['kode'] ?? '-') . '] ' . $selected_product['nama'] : ''); ?>" required>
                                        <button class="btn btn-outline-secondary" type="button" id="btnClearProductSearch" title="Hapus Pencarian" style="<?php echo $selected_product ? '' : 'display: none;'; ?>"><i class="fas fa-times"></i></button>
                                    </div>
                                    <input type="hidden" name="produk_id" id="selectedProdukId" value="<?php echo $produk_id; ?>">
                                    <!-- Dropdown list pencarian otomatis -->
                                    <div id="stockCardSuggestions" class="list-group position-absolute w-100 shadow-lg border" style="display: none; z-index: 1050; max-height: 280px; overflow-y: auto; top: 100%; left: 0; background: #fff; border-radius: 8px;"></div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="form-label small fw-bold">Tanggal Mulai</label>
                                <input type="date" class="form-control form-control-sm" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="form-label small fw-bold">Tanggal Akhir</label>
                                <input type="date" class="form-control form-control-sm" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="form-label small fw-bold">Jenis Transaksi</label>
                                <select class="form-select form-select-sm" name="jenis_transaksi">
                                    <option value="">-- Semua Jenis --</option>
                                    <option value="pembelian" <?php echo $jenis_filter === 'pembelian' ? 'selected' : ''; ?>>Pembelian</option>
                                    <option value="penjualan" <?php echo $jenis_filter === 'penjualan' ? 'selected' : ''; ?>>Penjualan</option>
                                    <option value="retur_pembelian" <?php echo $jenis_filter === 'retur_pembelian' ? 'selected' : ''; ?>>Retur Pembelian</option>
                                    <option value="retur_penjualan" <?php echo $jenis_filter === 'retur_penjualan' ? 'selected' : ''; ?>>Retur Penjualan</option>
                                    <option value="stok_opname" <?php echo $jenis_filter === 'stok_opname' ? 'selected' : ''; ?>>Stok Opname</option>
                                    <option value="penyesuaian_stok" <?php echo $jenis_filter === 'penyesuaian_stok' ? 'selected' : ''; ?>>Penyesuaian Stok</option>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 d-flex gap-2">
                                <button type="submit" class="btn btn-sm btn-primary w-100">
                                    <i class="fas fa-search me-1"></i> Tampilkan
                                </button>
                                <button type="button" id="btn-print-stock-card" onclick="printStockCardReport()" class="btn btn-sm btn-outline-dark" title="Cetak Kartu Stok">
                                    <i class="fas fa-print"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($selected_product): ?>
                <div class="sc-screen-only">
                <!-- Product Information Banner -->
                <div class="alert alert-light border shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div>
                        <span class="badge bg-primary me-2"><?php echo htmlspecialchars($selected_product['kode'] ?? '-'); ?></span>
                        <strong class="fs-6"><?php echo htmlspecialchars($selected_product['nama']); ?></strong>
                        <span class="text-muted ms-2">(Satuan Dasar: <strong><?php echo htmlspecialchars($selected_product['satuan']); ?></strong> | Barcode: <code><?php echo htmlspecialchars($selected_product['kode_bar'] ?? '-'); ?></code>)</span>
                    </div>
                    <div>
                        <span class="text-muted small">Stok Fisik Real-time Saat Ini:</span>
                        <span class="badge bg-dark fs-6 ms-1"><?php echo (fmod((float)$selected_product['stok'], 1.0) == 0.0) ? number_format($selected_product['stok'], 0, ',', '.') : number_format($selected_product['stok'], 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?></span>
                    </div>
                </div>

                <!-- KPI Summary Cards -->
                <div class="row g-3 mb-4">
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card">
                            <div class="kpi-title"><i class="fas fa-history me-1"></i> Saldo Awal Periode</div>
                            <div class="kpi-value text-secondary">
                                <?php echo (fmod($saldo_awal_periode, 1.0) == 0.0) ? number_format($saldo_awal_periode, 0, ',', '.') : number_format($saldo_awal_periode, 2, ',', '.'); ?>
                                <span class="fs-6 fw-normal text-muted"><?php echo htmlspecialchars($selected_product['satuan']); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card success">
                            <div class="kpi-title"><i class="fas fa-arrow-down me-1"></i> Total Barang Masuk</div>
                            <div class="kpi-value text-success">
                                +<?php echo (fmod($total_masuk_periode, 1.0) == 0.0) ? number_format($total_masuk_periode, 0, ',', '.') : number_format($total_masuk_periode, 2, ',', '.'); ?>
                                <span class="fs-6 fw-normal text-muted"><?php echo htmlspecialchars($selected_product['satuan']); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card danger">
                            <div class="kpi-title"><i class="fas fa-arrow-up me-1"></i> Total Barang Keluar</div>
                            <div class="kpi-value text-danger">
                                -<?php echo (fmod($total_keluar_periode, 1.0) == 0.0) ? number_format($total_keluar_periode, 0, ',', '.') : number_format($total_keluar_periode, 2, ',', '.'); ?>
                                <span class="fs-6 fw-normal text-muted"><?php echo htmlspecialchars($selected_product['satuan']); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card purple">
                            <div class="kpi-title"><i class="fas fa-calculator me-1"></i> Saldo Akhir Periode</div>
                            <div class="kpi-value text-primary">
                                <?php echo (fmod($saldo_akhir_periode, 1.0) == 0.0) ? number_format($saldo_akhir_periode, 0, ',', '.') : number_format($saldo_akhir_periode, 2, ',', '.'); ?>
                                <span class="fs-6 fw-normal text-muted"><?php echo htmlspecialchars($selected_product['satuan']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mobile Simple List (Stock Report Style) -->
                <?php
                $jenis_label_map = [
                    'pembelian' => 'Pembelian',
                    'penjualan' => 'Penjualan',
                    'retur_pembelian' => 'Retur Beli',
                    'retur_penjualan' => 'Retur Jual',
                    'stok_opname' => 'Stok Opname',
                    'penyesuaian_stok' => 'Penyesuaian',
                    'bundling' => 'Bundling',
                    'retur_bundling' => 'Retur Bundling'
                ];
                $satuan_prd = (string)$selected_product['satuan'];
                $saldo_awal_fmt = (fmod($saldo_awal_periode, 1.0) == 0.0) ? number_format($saldo_awal_periode, 0, ',', '.') : number_format($saldo_awal_periode, 2, ',', '.');
                $mobile_sc_items = [];
                $count_masuk = 0;
                $count_keluar = 0;

                // Saldo Awal row
                $mobile_sc_items[] = [
                    'avatar' => 'SA',
                    'avatarTone' => 'info',
                    'title' => 'Saldo Awal Periode',
                    'badge' => date('d/m/Y 00:00', strtotime($start_date)) . ' • Sistem',
                    'rightTop' => 'Awal',
                    'rightBottom' => 'Saldo: ' . $saldo_awal_fmt . ' ' . $satuan_prd,
                    'search' => 'saldo awal ' . date('d/m/Y', strtotime($start_date)),
                    'filter' => 'all',
                    'detail' => [
                        'avatar' => 'SA',
                        'avatarTone' => 'info',
                        'title' => 'Saldo Awal Periode',
                        'statusLabel' => 'Saldo Awal',
                        'statusClass' => 'status-info',
                        'subtitle' => 'Produk: ' . $selected_product['nama'],
                        'highlights' => [
                            ['label' => 'Saldo Awal', 'value' => $saldo_awal_fmt . ' ' . $satuan_prd, 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                        ],
                        'sections' => [[
                            'title' => 'Informasi Saldo',
                            'icon' => 'fas fa-history text-primary',
                            'fields' => [
                                ['label' => 'Tanggal', 'value' => date('d/m/Y 00:00', strtotime($start_date))],
                                ['label' => 'User', 'value' => 'Sistem'],
                                ['label' => 'Keterangan', 'value' => 'Saldo persediaan sebelum ' . date('d/m/Y', strtotime($start_date)), 'fullWidth' => true]
                            ]
                        ]]
                    ]
                ];

                foreach ($mutasi_rows as $row) {
                    $jenis_key = (string)($row['jenis_transaksi'] ?? '');
                    $jenis_txt = $jenis_label_map[$jenis_key] ?? ucfirst(str_replace('_', ' ', $jenis_key));
                    $q_in = (float)($row['qty_masuk'] ?? 0);
                    $q_out = (float)($row['qty_keluar'] ?? 0);
                    $bal = (float)($row['running_balance'] ?? 0);
                    $in_fmt = $q_in > 0 ? '+' . number_format($q_in, (fmod($q_in, 1.0) == 0.0 ? 0 : 2), ',', '.') : '-';
                    $out_fmt = $q_out > 0 ? '-' . number_format($q_out, (fmod($q_out, 1.0) == 0.0 ? 0 : 2), ',', '.') : '-';
                    $bal_fmt = number_format($bal, (fmod($bal, 1.0) == 0.0 ? 0 : 2), ',', '.');
                    $is_in = ($q_in > 0);
                    if ($is_in) $count_masuk++;
                    if ($q_out > 0) $count_keluar++;
                    $filter_key = $is_in ? 'masuk' : ($q_out > 0 ? 'keluar' : 'all');
                    $ref = $row['nomor_referensi'] ?: '-';
                    $tgl_short = date('d/m H:i', strtotime($row['tanggal']));
                    $user_txt = $row['nama_user'] ?? 'Petugas';

                    $baseSatuan = (string)($selected_product['satuan'] ?? 'pcs');
                    $trxSatuan = trim((string)($row['satuan'] ?? ''));
                    $satuanLabel = ($trxSatuan !== '' && strcasecmp($trxSatuan, $baseSatuan) !== 0)
                        ? ($baseSatuan . ' (Transaksi: ' . $trxSatuan . ')')
                        : $baseSatuan;

                    $mobile_sc_items[] = [
                        'avatar' => $is_in ? '+' : ($q_out > 0 ? '-' : 'MT'),
                        'avatarTone' => $is_in ? 'success' : ($q_out > 0 ? 'danger' : 'info'),
                        'title' => $jenis_txt,
                        'badge' => $tgl_short . ($ref !== '-' ? ' • ' . $ref : '') . ' • ' . $user_txt,
                        'rightTop' => $is_in ? ($in_fmt . ' ' . $baseSatuan) : ($out_fmt . ' ' . $baseSatuan),
                        'rightTopClass' => $is_in ? 'text-success' : ($q_out > 0 ? 'text-danger' : ''),
                        'rightBottom' => 'Saldo: ' . $bal_fmt . ' ' . $baseSatuan,
                        'search' => $jenis_txt . ' ' . $ref . ' ' . $user_txt . ' ' . ($row['keterangan'] ?? ''),
                        'filter' => $filter_key,
                        'detail' => [
                            'avatar' => $is_in ? '+' : ($q_out > 0 ? '-' : 'MT'),
                            'avatarTone' => $is_in ? 'success' : ($q_out > 0 ? 'danger' : 'info'),
                            'title' => $jenis_txt,
                            'statusLabel' => $is_in ? 'Barang Masuk' : ($q_out > 0 ? 'Barang Keluar' : 'Mutasi'),
                            'statusClass' => $is_in ? 'status-success' : ($q_out > 0 ? 'status-danger' : 'status-info'),
                            'subtitle' => $selected_product['nama'],
                            'highlights' => [
                                ['label' => $is_in ? 'Masuk (+)' : 'Keluar (-)', 'value' => ($is_in ? $in_fmt : $out_fmt) . ' ' . $baseSatuan, 'bgClass' => $is_in ? 'bg-stock' : 'bg-danger-soft', 'valClass' => $is_in ? 'text-success' : 'text-danger'],
                                ['label' => 'Saldo Berjalan', 'value' => $bal_fmt . ' ' . $baseSatuan, 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                            ],
                            'sections' => [[
                                'title' => 'Detail Mutasi Stok',
                                'icon' => 'fas fa-stream text-primary',
                                'fields' => [
                                    ['label' => 'No. Referensi', 'value' => $ref],
                                    ['label' => 'Tanggal & Jam', 'value' => date('d/m/Y H:i', strtotime($row['tanggal']))],
                                    ['label' => 'User / Petugas', 'value' => $user_txt],
                                    ['label' => 'Satuan', 'value' => $satuanLabel],
                                    ['label' => 'Keterangan', 'value' => $row['keterangan'] ?: '-', 'fullWidth' => true]
                                ]
                            ]]
                        ]
                    ];
                }

                $sc_pills = [
                    ['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_sc_items)],
                    ['value' => 'masuk', 'label' => 'Masuk (+)', 'count' => $count_masuk],
                    ['value' => 'keluar', 'label' => 'Keluar (-)', 'count' => $count_keluar]
                ];

                renderMobileReportList([
                    'id' => 'stockCardReport',
                    'searchPlaceholder' => 'Cari jenis, no. referensi, atau keterangan...',
                    'pills' => $sc_pills,
                    'items' => $mobile_sc_items,
                    'emptyTitle' => 'Tidak ada mutasi stok',
                    'emptyText' => 'Tidak ada aktivitas mutasi pada rentang periode ini.',
                    'footerSummary' => [
                        ['label' => 'Total Masuk', 'value' => '+' . number_format($total_masuk_periode, 0, ',', '.') . ' ' . $satuan_prd, 'valueClass' => 'text-success'],
                        ['label' => 'Total Keluar', 'value' => '-' . number_format($total_keluar_periode, 0, ',', '.') . ' ' . $satuan_prd, 'valueClass' => 'text-danger'],
                        ['label' => 'Saldo Akhir Periode', 'value' => number_format($saldo_akhir_periode, 0, ',', '.') . ' ' . $satuan_prd, 'highlight' => true]
                    ]
                ]);
                ?>

                <!-- Mutation Detail Table (Desktop & Print) -->
                <div class="card border-0 shadow-sm desktop-report-table hide-in-mobile">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-stream me-2"></i>Riwayat Pergerakan Stok (Kartu Stok)</h6>
                        <span class="badge bg-light text-dark border"><?php echo count($mutasi_rows); ?> Aktivitas</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 130px;">Tanggal & Jam</th>
                                        <th style="width: 140px;">No. Referensi</th>
                                        <th style="width: 140px;">Jenis Transaksi</th>
                                        <th class="text-end" style="width: 110px;">Masuk (+)</th>
                                        <th class="text-end" style="width: 110px;">Keluar (-)</th>
                                        <th class="text-end" style="width: 120px;">Saldo Berjalan</th>
                                        <th class="text-center" style="width: 80px;">Satuan</th>
                                        <th style="width: 120px;">User</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Baris Saldo Awal -->
                                    <tr class="table-secondary fw-bold">
                                        <td data-label="Tanggal"><?php echo date('d/m/Y 00:00', strtotime($start_date)); ?></td>
                                        <td data-label="No. Referensi">-</td>
                                        <td data-label="Jenis"><span class="badge bg-secondary">Saldo Awal</span></td>
                                        <td class="text-end" data-label="Masuk (+)">-</td>
                                        <td class="text-end" data-label="Keluar (-)">-</td>
                                        <td class="text-end text-dark" data-label="Saldo Berjalan"><?php echo (fmod($saldo_awal_periode, 1.0) == 0.0) ? number_format($saldo_awal_periode, 0, ',', '.') : number_format($saldo_awal_periode, 2, ',', '.'); ?></td>
                                        <td class="text-center" data-label="Satuan"><?php echo htmlspecialchars($selected_product['satuan']); ?></td>
                                        <td data-label="User">Sistem</td>
                                        <td data-label="Keterangan"><small class="text-muted">Saldo persediaan sebelum <?php echo date('d/m/Y', strtotime($start_date)); ?></small></td>
                                    </tr>

                                    <?php if (empty($mutasi_rows)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">
                                                <i class="fas fa-info-circle me-1"></i> Tidak ada mutasi persediaan pada rentang periode ini.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($mutasi_rows as $row): ?>
                                            <tr>
                                                <td data-label="Tanggal"><small><?php echo date('d/m/Y H:i', strtotime($row['tanggal'])); ?></small></td>
                                                <td data-label="No. Referensi"><code><?php echo htmlspecialchars($row['nomor_referensi'] ?: '-'); ?></code></td>
                                                <td data-label="Jenis"><?php echo getBadgeJenis($row['jenis_transaksi']); ?></td>
                                                <td class="text-end text-success fw-bold" data-label="Masuk (+)">
                                                    <?php echo $row['qty_masuk'] > 0 ? '+' . number_format($row['qty_masuk'], (fmod((float)$row['qty_masuk'], 1.0) == 0.0 ? 0 : 2), ',', '.') : '-'; ?>
                                                </td>
                                                <td class="text-end text-danger fw-bold" data-label="Keluar (-)">
                                                    <?php echo $row['qty_keluar'] > 0 ? '-' . number_format($row['qty_keluar'], (fmod((float)$row['qty_keluar'], 1.0) == 0.0 ? 0 : 2), ',', '.') : '-'; ?>
                                                </td>
                                                <td class="text-end fw-bold text-primary" data-label="Saldo Berjalan">
                                                    <?php echo number_format($row['running_balance'], (fmod((float)$row['running_balance'], 1.0) == 0.0 ? 0 : 2), ',', '.'); ?>
                                                </td>
                                                <td class="text-center" data-label="Satuan"><small class="text-muted"><?php echo htmlspecialchars($row['satuan']); ?></small></td>
                                                <td data-label="User"><small class="text-secondary"><?php echo htmlspecialchars($row['nama_user'] ?? 'Petugas'); ?></small></td>
                                                <td data-label="Keterangan"><small class="text-muted"><?php echo htmlspecialchars($row['keterangan'] ?: '-'); ?></small></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot class="table-light fw-bold">
                                    <tr>
                                        <td colspan="3" class="text-end">TOTAL MUTASI PERIODE</td>
                                        <td class="text-end text-success">+<?php echo number_format($total_masuk_periode, 0, ',', '.'); ?></td>
                                        <td class="text-end text-danger">-<?php echo number_format($total_keluar_periode, 0, ',', '.'); ?></td>
                                        <td class="text-end text-primary"><?php echo number_format($saldo_akhir_periode, 0, ',', '.'); ?></td>
                                        <td class="text-center"><?php echo htmlspecialchars($selected_product['satuan']); ?></td>
                                        <td colspan="2"><small class="text-muted">Saldo Akhir Periode</small></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                </div>

                <!-- Format Cetak Standar Laporan (Tanpa KPI Cards / Card Chrome) -->
                <div id="stockCardPrintSection" class="print-container">
                    <style>
                        .sc-print-table {
                            width: 100%;
                            border-collapse: collapse;
                            table-layout: auto;
                        }
                        .sc-print-table th,
                        .sc-print-table td {
                            word-break: normal !important;
                            overflow-wrap: break-word;
                            padding: 4px 5px !important;
                            font-size: 8.5px !important;
                        }
                        .sc-print-table th,
                        .sc-print-table td.nowrap-cell,
                        .sc-print-table tfoot th {
                            white-space: nowrap !important;
                        }
                    </style>
                    <?php if (!empty($settings['logo_toko'])): ?>
                        <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
                    <?php endif; ?>
                    <h2>Laporan Kartu Stok</h2>
                    <div style="text-align: center; margin-bottom: 8px;">
                        <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                        <?php if ($alamat_toko_report !== ''): ?>
                            <div style="font-size: 0.9rem; color: #555;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                        <?php endif; ?>
                        <div style="margin-top: 6px; font-weight: 700; font-size: 0.95rem;">
                            Produk: [<?php echo htmlspecialchars($selected_product['kode'] ?? '-'); ?>] <?php echo htmlspecialchars($selected_product['nama']); ?>
                            (Satuan: <?php echo htmlspecialchars($selected_product['satuan']); ?> | Stok Saat Ini: <?php echo (fmod((float)$selected_product['stok'], 1.0) == 0.0) ? number_format($selected_product['stok'], 0, ',', '.') : number_format($selected_product['stok'], 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?>)
                        </div>
                    </div>
                    <p style="text-align: right; margin-bottom: 10px; color: #555;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
                    <table class="sc-print-table">
                        <thead>
                            <tr>
                                <th>Tanggal &amp; Jam</th>
                                <th>No. Referensi</th>
                                <th>Jenis</th>
                                <th style="text-align: right;">Masuk (+)</th>
                                <th style="text-align: right;">Keluar (-)</th>
                                <th style="text-align: right;">Saldo</th>
                                <th style="text-align: center;">Satuan</th>
                                <th>User</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="nowrap-cell"><?php echo date('d/m/Y 00:00', strtotime($start_date)); ?></td>
                                <td class="nowrap-cell">-</td>
                                <td class="nowrap-cell"><strong>Saldo Awal</strong></td>
                                <td class="nowrap-cell" style="text-align: right;">-</td>
                                <td class="nowrap-cell" style="text-align: right;">-</td>
                                <td class="nowrap-cell" style="text-align: right;"><strong><?php echo (fmod($saldo_awal_periode, 1.0) == 0.0) ? number_format($saldo_awal_periode, 0, ',', '.') : number_format($saldo_awal_periode, 2, ',', '.'); ?></strong></td>
                                <td class="nowrap-cell" style="text-align: center;"><?php echo htmlspecialchars($selected_product['satuan']); ?></td>
                                <td class="nowrap-cell">Sistem</td>
                                <td>Saldo sebelum <?php echo date('d/m/Y', strtotime($start_date)); ?></td>
                            </tr>
                            <?php if (empty($mutasi_rows)): ?>
                                <tr><td colspan="9" style="text-align: center;">Tidak ada mutasi persediaan pada rentang periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($mutasi_rows as $row):
                                    $jk = (string)($row['jenis_transaksi'] ?? '');
                                    $jenis_plain = $jenis_label_map[$jk] ?? ucfirst(str_replace('_', ' ', $jk));
                                ?>
                                    <tr>
                                        <td class="nowrap-cell"><?php echo date('d/m/Y H:i', strtotime($row['tanggal'])); ?></td>
                                        <td class="nowrap-cell"><?php echo htmlspecialchars($row['nomor_referensi'] ?: '-'); ?></td>
                                        <td class="nowrap-cell"><?php echo htmlspecialchars($jenis_plain); ?></td>
                                        <td class="nowrap-cell" style="text-align: right;"><?php echo $row['qty_masuk'] > 0 ? '+' . number_format($row['qty_masuk'], (fmod((float)$row['qty_masuk'], 1.0) == 0.0 ? 0 : 2), ',', '.') : '-'; ?></td>
                                        <td class="nowrap-cell" style="text-align: right;"><?php echo $row['qty_keluar'] > 0 ? '-' . number_format($row['qty_keluar'], (fmod((float)$row['qty_keluar'], 1.0) == 0.0 ? 0 : 2), ',', '.') : '-'; ?></td>
                                        <td class="nowrap-cell" style="text-align: right;"><strong><?php echo number_format($row['running_balance'], (fmod((float)$row['running_balance'], 1.0) == 0.0 ? 0 : 2), ',', '.'); ?></strong></td>
                                        <td class="nowrap-cell" style="text-align: center;"><?php echo htmlspecialchars($row['satuan']); ?></td>
                                        <td class="nowrap-cell"><?php echo htmlspecialchars($row['nama_user'] ?? 'Petugas'); ?></td>
                                        <td><?php echo htmlspecialchars($row['keterangan'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3" style="text-align: right;">TOTAL MUTASI PERIODE</th>
                                <th style="text-align: right;">+<?php echo number_format($total_masuk_periode, 0, ',', '.'); ?></th>
                                <th style="text-align: right;">-<?php echo number_format($total_keluar_periode, 0, ',', '.'); ?></th>
                                <th style="text-align: right;"><?php echo number_format($saldo_akhir_periode, 0, ',', '.'); ?></th>
                                <th style="text-align: center;"><?php echo htmlspecialchars($selected_product['satuan']); ?></th>
                                <th colspan="2" style="text-align: left;">Saldo Akhir Periode</th>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="print-summary">
                        <div class="total-line">Saldo Awal Periode: <?php echo (fmod($saldo_awal_periode, 1.0) == 0.0) ? number_format($saldo_awal_periode, 0, ',', '.') : number_format($saldo_awal_periode, 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?></div>
                        <div class="total-line">Total Barang Masuk: +<?php echo (fmod($total_masuk_periode, 1.0) == 0.0) ? number_format($total_masuk_periode, 0, ',', '.') : number_format($total_masuk_periode, 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?></div>
                        <div class="total-line">Total Barang Keluar: -<?php echo (fmod($total_keluar_periode, 1.0) == 0.0) ? number_format($total_keluar_periode, 0, ',', '.') : number_format($total_keluar_periode, 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?></div>
                        <div class="total-line" style="font-weight: 700;">Saldo Akhir Periode: <?php echo (fmod($saldo_akhir_periode, 1.0) == 0.0) ? number_format($saldo_akhir_periode, 0, ',', '.') : number_format($saldo_akhir_periode, 2, ',', '.'); ?> <?php echo htmlspecialchars($selected_product['satuan']); ?></div>
                    </div>
                </div>
            <?php else: ?>
                <?php if (empty($products_list)): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i> Belum ada data produk di sistem. Tambahkan produk terlebih dahulu.
                    </div>
                <?php else: ?>
                    <div class="alert alert-info border-0 shadow-sm">
                        <i class="fas fa-search me-2"></i> Silakan pilih atau ketik nama produk di kolom <strong>Pilih / Cari Produk</strong> di atas untuk menampilkan Kartu Stok / Mutasi Stok.
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
    <script src="../../assets/js/print-service-client.js"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
    <script>
        (function() {
            const printConfig = <?php echo json_encode([
                'settingKey' => (string)($report_printer['setting_key'] ?? ''),
                'printerName' => (string)($report_printer['printer_name'] ?? ''),
                'printerType' => (string)($report_printer['printer_type'] ?? ''),
                'cssUrl' => (string)$report_print_css_url,
                'paperWidth' => (string)($report_printer['paper_width'] ?? '210mm'),
                'pageMargin' => (string)($report_printer['page_margin'] ?? '10mm'),
                'bodyFontSize' => (string)($report_printer['body_font_size'] ?? '11px'),
                'tableFontSize' => '9px'
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            window.PRINTER_CONFIG = {
                printerName: printConfig.printerName || '',
                printerType: printConfig.printerType || ''
            };

            window.printStockCardReport = function() {
                const printContent = document.getElementById('stockCardPrintSection');
                if (!printContent) {
                    alert('Silakan pilih produk terlebih dahulu sebelum mencetak Kartu Stok.');
                    return;
                }

                if (typeof window.buildReportPrintHtmlSimple !== 'function') {
                    window.print();
                    return;
                }

                const htmlContent = window.buildReportPrintHtmlSimple(
                    'Laporan Kartu Stok',
                    printConfig.cssUrl || '',
                    printConfig.paperWidth || '210mm',
                    printConfig.pageMargin || '10mm',
                    printConfig.bodyFontSize || '11px',
                    printConfig.tableFontSize || '9px',
                    'report-print-window',
                    printContent.innerHTML
                );

                if (typeof window.printHtmlWithKiosk === 'function') {
                    window.printHtmlWithKiosk(htmlContent, 'Laporan Kartu Stok').then(function(success) {
                        if (!success) {
                            const w = window.open('', 'PrintStockCard', 'width=1000,height=800');
                            if (w) {
                                w.document.open();
                                w.document.write(htmlContent);
                                w.document.close();
                                w.onload = function() {
                                    setTimeout(function() { w.print(); }, 300);
                                };
                                w.onafterprint = function() { w.close(); };
                            } else {
                                window.print();
                            }
                        }
                    });
                } else {
                    window.print();
                }
            };
        })();
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const allStockProducts = <?php echo json_encode(array_map(function($p) {
                return [
                    'id' => (int)$p['id'],
                    'kode' => (string)($p['kode'] ?? ''),
                    'nama' => (string)$p['nama'],
                    'kode_bar' => (string)($p['kode_bar'] ?? ''),
                    'stok' => (float)$p['stok'],
                    'satuan' => (string)($p['satuan'] ?? 'pcs')
                ];
            }, $products_list)); ?>;

            const searchInput = document.getElementById('searchProductStockCard');
            const hiddenIdInput = document.getElementById('selectedProdukId');
            const suggestionsBox = document.getElementById('stockCardSuggestions');
            const btnClear = document.getElementById('btnClearProductSearch');
            const formFilter = document.getElementById('formFilterKartuStok');

            function escapeHtml(text) {
                if (!text) return '';
                return String(text).replace(/[&<>"']/g, function(m) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
                });
            }

            function renderSuggestions(query) {
                if (!suggestionsBox) return;
                const q = (query || '').toLowerCase().trim();

                let matches = allStockProducts;
                if (q !== '') {
                    matches = allStockProducts.filter(function(p) {
                        const nama = p.nama.toLowerCase();
                        const kode = p.kode.toLowerCase();
                        const barcode = p.kode_bar.toLowerCase();
                        return nama.indexOf(q) !== -1 || kode.indexOf(q) !== -1 || barcode.indexOf(q) !== -1;
                    });
                }

                if (matches.length === 0) {
                    suggestionsBox.innerHTML = '<div class="list-group-item text-muted py-3 text-center small"><i class="fas fa-box-open me-1"></i> Tidak ada produk yang cocok</div>';
                    suggestionsBox.style.display = 'block';
                    return;
                }

                let html = '';
                matches.slice(0, 40).forEach(function(p) {
                    const badgeClass = p.stok > 5 ? 'bg-success-subtle text-success border border-success-subtle' : (p.stok > 0 ? 'bg-warning-subtle text-warning border border-warning-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle');
                    const formattedStok = (p.stok % 1 === 0) ? p.stok.toLocaleString('id-ID') : p.stok.toFixed(2);
                    html += '<a href="#" class="list-group-item list-group-item-action py-2 px-3 stock-item-link" data-id="' + p.id + '" data-kode="' + escapeHtml(p.kode) + '" data-name="' + escapeHtml(p.nama) + '">' +
                        '<div class="fw-bold text-dark" style="white-space: normal; word-break: break-word; line-height: 1.3; margin-bottom: 4px;">' + escapeHtml(p.nama) + '</div>' +
                        '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">' +
                            '<div class="small text-muted font-monospace"><span class="badge bg-light text-secondary border me-1">' + escapeHtml(p.kode || '-') + '</span>' + (p.kode_bar ? '<i class="fas fa-barcode ms-1 me-1"></i>' + escapeHtml(p.kode_bar) : '') + '</div>' +
                            '<span class="badge ' + badgeClass + ' font-monospace flex-shrink-0">Stok: ' + formattedStok + ' ' + escapeHtml(p.satuan) + '</span>' +
                        '</div>' +
                    '</a>';
                });

                suggestionsBox.innerHTML = html;
                suggestionsBox.style.display = 'block';
            }

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const val = this.value.trim();
                    if (!val && hiddenIdInput) hiddenIdInput.value = '';
                    if (btnClear) btnClear.style.display = val ? 'inline-block' : 'none';
                    renderSuggestions(val);
                });

                searchInput.addEventListener('focus', function() {
                    this.select();
                    renderSuggestions(this.value);
                });

                searchInput.addEventListener('click', function() {
                    this.select();
                    renderSuggestions(this.value);
                });

                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        suggestionsBox.style.display = 'none';
                    } else if (e.key === 'Enter') {
                        const firstItem = suggestionsBox.querySelector('.stock-item-link');
                        if (firstItem && suggestionsBox.style.display !== 'none') {
                            e.preventDefault();
                            firstItem.click();
                        }
                    }
                });
            }

            if (suggestionsBox) {
                suggestionsBox.addEventListener('click', function(e) {
                    const item = e.target.closest('.stock-item-link');
                    if (!item) return;
                    e.preventDefault();

                    const id = item.getAttribute('data-id');
                    const kode = item.getAttribute('data-kode');
                    const name = item.getAttribute('data-name');

                    if (hiddenIdInput) hiddenIdInput.value = id;
                    if (searchInput) searchInput.value = '[' + kode + '] ' + name;
                    if (btnClear) btnClear.style.display = 'inline-block';
                    suggestionsBox.style.display = 'none';

                    // Otomatis submit form untuk menampilkan kartu stok langsung
                    if (formFilter) {
                        formFilter.submit();
                    }
                });
            }

            if (btnClear && searchInput) {
                btnClear.addEventListener('click', function() {
                    searchInput.value = '';
                    if (hiddenIdInput) hiddenIdInput.value = '';
                    this.style.display = 'none';
                    searchInput.focus();
                    renderSuggestions('');
                });
            }

            // Klik di luar dropdown untuk menutup daftar
            document.addEventListener('click', function(e) {
                if (searchInput && suggestionsBox) {
                    if (!searchInput.contains(e.target) && !suggestionsBox.contains(e.target)) {
                        suggestionsBox.style.display = 'none';
                    }
                }
            });
        });
    </script>
</body>
</html>

