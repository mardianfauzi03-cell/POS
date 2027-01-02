<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/schema_helper.php';
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/report_mobile_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';

ensureMasterPosSchema($conn);
ensureCancelTransactionSchema($conn);
enforceMenuAccess($conn, 'sales_by_product');

// Ambil setting toko (scoped to tenant & store)
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? 'POS Toko'));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'sales');
$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

function format_rupiah_id($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

// Filter params
$start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
$search_nama = trim($_GET['search_nama'] ?? '');
$kategori_id = isset($_GET['kategori_id']) && $_GET['kategori_id'] !== '' ? intval($_GET['kategori_id']) : null;
$kasir_id = isset($_GET['kasir_id']) && $_GET['kasir_id'] !== '' ? intval($_GET['kasir_id']) : null;
$sort_by = trim($_GET['sort_by'] ?? 'qty_desc');

// Kategori list
$categories = [];
$cat_res = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = $repTid AND store_id = $repSid ORDER BY nama ASC");
if ($cat_res) {
    while ($cr = $cat_res->fetch_assoc()) {
        $categories[] = $cr;
    }
}

// Kasir / Pengguna list
$cashiers = [];
$usr_res = $conn->query("SELECT id, nama_pengguna FROM pengguna WHERE tenant_id = $repTid ORDER BY nama_pengguna ASC");
if ($usr_res) {
    while ($ur = $usr_res->fetch_assoc()) {
        $cashiers[] = $ur;
    }
}

// Produk list untuk autocomplete pilihan nama produk
$product_options = [];
$prod_opt_res = $conn->query("SELECT id, kode, nama, kode_bar, COALESCE(satuan_default, 'pcs') AS satuan, stok FROM produk WHERE tenant_id = $repTid AND store_id = $repSid ORDER BY nama ASC");
if ($prod_opt_res) {
    while ($po = $prod_opt_res->fetch_assoc()) {
        $product_options[] = $po;
    }
}

// Build query
$start_date_esc = $conn->real_escape_string($start_date);
$end_date_esc = $conn->real_escape_string($end_date);

$where = [
    "td.tenant_id = $repTid",
    "td.store_id = $repSid",
    "DATE(td.tanggal_transaksi) BETWEEN '$start_date_esc' AND '$end_date_esc'",
    "NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')"
];

if ($search_nama !== '') {
    $search_esc = $conn->real_escape_string($search_nama);
    $where[] = "(td.nama_produk LIKE '%$search_esc%' OR p.kode LIKE '%$search_esc%' OR p.kode_bar LIKE '%$search_esc%')";
}

if ($kategori_id) {
    $where[] = "p.kategori_id = $kategori_id";
}

if ($kasir_id) {
    $where[] = "(pj.pengguna_id = $kasir_id OR td.kasir_id = $kasir_id)";
}

$where_clause = implode(" AND ", $where);

// Retur map by product_id for this period
$retur_map = [];
$retur_sql = "SELECT r.produk_id, 
                     SUM(r.jumlah_retur) as total_qty_retur, 
                     SUM(r.total_retur) as total_nominal_retur 
              FROM retur_penjualan r 
              WHERE r.tenant_id = $repTid AND r.store_id = $repSid
                AND DATE(r.tanggal_retur) BETWEEN '$start_date_esc' AND '$end_date_esc'
                AND r.status = 'approved'
              GROUP BY r.produk_id";
$retur_res = $conn->query($retur_sql);
if ($retur_res) {
    while ($rr = $retur_res->fetch_assoc()) {
        $retur_map[$rr['produk_id']] = [
            'qty' => (float)$rr['total_qty_retur'],
            'nominal' => (float)$rr['total_nominal_retur']
        ];
    }
}

// Order by
$order_sql = "total_qty DESC";
if ($sort_by === 'qty_asc') {
    $order_sql = "total_qty ASC";
} elseif ($sort_by === 'omzet_desc') {
    $order_sql = "total_omzet DESC";
} elseif ($sort_by === 'laba_desc') {
    $order_sql = "estimasi_laba DESC";
}

$query = "SELECT 
            td.produk_id,
            COALESCE(MAX(p.kode), '-') as kode_produk,
            td.nama_produk,
            COALESCE(MAX(k.nama), 'Tanpa Kategori') as kategori_nama,
            COALESCE(MAX(p.satuan_default), MAX(td.satuan_digunakan), 'pcs') as satuan_dasar,
            SUM(td.jumlah * CASE 
                WHEN td.berat_kg_satuan IS NULL OR td.berat_kg_satuan <= 0 THEN 1 
                ELSE td.berat_kg_satuan 
            END) as total_qty,
            SUM(td.subtotal) as total_omzet,
            SUM(COALESCE(td.diskon, 0)) as total_diskon,
            SUM(td.subtotal - td.keuntungan) as total_modal,
            SUM(td.keuntungan) as estimasi_laba
          FROM transaksi_detail td
          LEFT JOIN produk p ON td.produk_id = p.id AND p.tenant_id = td.tenant_id
          LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = td.tenant_id
          LEFT JOIN penjualan pj ON td.nomor_struk = pj.nomor_struk AND pj.tenant_id = td.tenant_id AND pj.store_id = td.store_id
          WHERE $where_clause
          GROUP BY td.produk_id, td.nama_produk
          ORDER BY $order_sql";

$res = $conn->query($query);
$items = [];
$total_jenis_produk = 0;
$total_kuantitas = 0;
$grand_omzet = 0;
$grand_diskon = 0;
$grand_retur = 0;
$grand_penjualan_bersih = 0;
$grand_modal = 0;
$grand_laba = 0;

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $pid = $row['produk_id'];
        $qty_retur = $retur_map[$pid]['qty'] ?? 0;
        $nom_retur = $retur_map[$pid]['nominal'] ?? 0;

        $omzet = (float)$row['total_omzet'];
        $diskon = (float)$row['total_diskon'];
        $modal = (float)$row['total_modal'];
        $bersih = $omzet - $diskon - $nom_retur;
        $laba = $bersih - $modal;

        $row['qty_retur'] = $qty_retur;
        $row['total_retur'] = $nom_retur;
        $row['penjualan_bersih'] = $bersih;
        $row['laba_bersih'] = $laba;

        $total_jenis_produk++;
        $total_kuantitas += (float)$row['total_qty'];
        $grand_omzet += $omzet;
        $grand_diskon += $diskon;
        $grand_retur += $nom_retur;
        $grand_penjualan_bersih += $bersih;
        $grand_modal += $modal;
        $grand_laba += $laba;

        $items[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Penjualan per Produk - <?php echo htmlspecialchars($nama_toko_report); ?></title>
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
        .kpi-card.warning { border-left-color: #f59e0b; }
        .kpi-card.purple { border-left-color: #8b5cf6; }
        .kpi-title { font-size: 0.82rem; color: #64748b; font-weight: 600; text-transform: uppercase; margin-bottom: 4px; }
        .kpi-value { font-size: 1.35rem; font-weight: 700; color: #1e293b; }
        .table th { background: #f8fafc; font-size: 0.85rem; font-weight: 600; vertical-align: middle; }
        .table td { font-size: 0.85rem; vertical-align: middle; }
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            .no-print, .top-navbar, .sidebar, #menuToggle, .filter-card, .mobile-report-container, .hide-in-print, #modalReportDetail, .sbp-screen-only { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; }
            body { font-size: 9pt; background: #fff !important; }
            #salesByProductPrintSection { display: block !important; }
            #salesByProductPrintSection h2 { text-align: center; font-size: 16pt; font-weight: 700; margin: 0 0 4px 0; color: #1e293b; }
            #salesByProductPrintSection table { width: 100% !important; border-collapse: collapse !important; border: 1.5px solid #111 !important; font-size: 8.5pt !important; }
            #salesByProductPrintSection th, #salesByProductPrintSection td { border: 1px solid #111 !important; padding: 4px 6px !important; color: #111 !important; }
            #salesByProductPrintSection thead th { background-color: #ececec !important; text-align: center !important; font-weight: 700 !important; }
            #salesByProductPrintSection .print-summary { margin-top: 10px; border-top: 1.5px solid #111; padding-top: 8px; }
        }
        #salesByProductPrintSection { display: none; }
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
            <h2 class="h5 mb-0"><i class="fas fa-boxes me-2"></i>Laporan Penjualan per Produk</h2>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <div class="p-3">
            <!-- Filter Card -->
            <div class="card border-0 shadow-sm mb-4 filter-card no-print">
                <div class="card-body">
                    <form method="GET" action="" id="formFilterSalesByProduct">
                        <div class="row g-2 align-items-end">
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Tanggal Mulai</label>
                                <input type="date" class="form-control form-control-sm" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Tanggal Akhir</label>
                                <input type="date" class="form-control form-control-sm" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                            </div>
                            <div class="col-12 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Cari Produk</label>
                                <div class="position-relative">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white"><i class="fas fa-search text-primary"></i></span>
                                        <input type="text" class="form-control form-control-sm" id="searchProductSalesByProduct" name="search_nama" placeholder="Ketik nama / kode produk..." autocomplete="off" value="<?php echo htmlspecialchars($search_nama); ?>">
                                        <button class="btn btn-outline-secondary" type="button" id="btnClearSalesProductSearch" title="Hapus Pencarian" style="<?php echo $search_nama !== '' ? '' : 'display: none;'; ?>"><i class="fas fa-times"></i></button>
                                    </div>
                                    <div id="salesProductSuggestions" class="list-group position-absolute w-100 shadow-lg border" style="display: none; z-index: 1050; max-height: 260px; overflow-y: auto; top: 100%; left: 0; background: #fff; border-radius: 8px;"></div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Kategori</label>
                                <select class="form-select form-select-sm" name="kategori_id">
                                    <option value="">-- Semua Kategori --</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>" <?php echo ($kategori_id === intval($cat['id'])) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Kasir</label>
                                <select class="form-select form-select-sm" name="kasir_id">
                                    <option value="">-- Semua Kasir --</option>
                                    <?php foreach ($cashiers as $csh): ?>
                                        <option value="<?php echo $csh['id']; ?>" <?php echo ($kasir_id === intval($csh['id'])) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($csh['nama_pengguna']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4 col-xl-2">
                                <label class="form-label small fw-bold">Urutkan</label>
                                <select class="form-select form-select-sm" name="sort_by">
                                    <option value="qty_desc" <?php echo $sort_by === 'qty_desc' ? 'selected' : ''; ?>>Produk Terlaris (Qty Terbanyak)</option>
                                    <option value="qty_asc" <?php echo $sort_by === 'qty_asc' ? 'selected' : ''; ?>>Paling Sedikit Terjual</option>
                                    <option value="omzet_desc" <?php echo $sort_by === 'omzet_desc' ? 'selected' : ''; ?>>Omzet Tertinggi</option>
                                    <option value="laba_desc" <?php echo $sort_by === 'laba_desc' ? 'selected' : ''; ?>>Laba Tertinggi</option>
                                </select>
                            </div>
                            <div class="col-12 d-flex flex-wrap justify-content-between gap-2 pt-2">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fas fa-filter me-1"></i> Terapkan Filter
                                    </button>
                                    <a href="sales_by_product.php" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-undo me-1"></i> Reset
                                    </a>
                                </div>
                                <div>
                                    <button type="button" id="btn-print-sales-by-product" onclick="printSalesByProductReport()" class="btn btn-sm btn-outline-dark">
                                        <i class="fas fa-print me-1"></i> Cetak Laporan
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sbp-screen-only">
            <!-- Summary KPI Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-3 col-sm-6">
                    <div class="kpi-card">
                        <div class="kpi-title"><i class="fas fa-box me-1"></i> Jenis Produk Terjual</div>
                        <div class="kpi-value"><?php echo number_format($total_jenis_produk, 0, ',', '.'); ?> <span class="fs-6 fw-normal text-muted">Item</span></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="kpi-card purple">
                        <div class="kpi-title"><i class="fas fa-cubes me-1"></i> Total Kuantitas Terjual</div>
                        <div class="kpi-value"><?php echo number_format($total_kuantitas, 0, ',', '.'); ?> <span class="fs-6 fw-normal text-muted">Pcs/Kg</span></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="kpi-card success">
                        <div class="kpi-title"><i class="fas fa-money-bill-wave me-1"></i> Total Omzet Penjualan</div>
                        <div class="kpi-value text-success"><?php echo format_rupiah_id($grand_omzet); ?></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="kpi-card warning">
                        <div class="kpi-title"><i class="fas fa-chart-line me-1"></i> Estimasi Laba Kotor</div>
                        <div class="kpi-value text-primary"><?php echo format_rupiah_id($grand_laba); ?></div>
                    </div>
                </div>
            </div>

            <!-- Mobile Simple List (Stock Report Style) -->
            <?php
            if (!function_exists('format_sbp_sold_qty')) {
                function format_sbp_sold_qty($qty, $satuan) {
                    $q = (float)$qty;
                    $sat = trim((string)$satuan);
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
                    $qtyStr = (fmod($q, 1.0) == 0.0) ? number_format($q, 0, ',', '.') : number_format($q, 2, ',', '.');
                    return $qtyStr . ' ' . $sat;
                }
            }

            $mobile_sbp_items = [];
            $kat_counts = [];
            foreach ($items as $item) {
                $qty_formatted_full = format_sbp_sold_qty($item['total_qty'], $item['satuan_dasar']);
                $kat_raw = !empty($item['kategori_nama']) ? (string)$item['kategori_nama'] : 'Tanpa Kategori';
                $kat_slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($kat_raw));
                $kat_counts[$kat_slug] = [
                    'label' => $kat_raw,
                    'count' => ($kat_counts[$kat_slug]['count'] ?? 0) + 1
                ];
                $is_profit = ((float)$item['laba_bersih'] >= 0);
                $mobile_sbp_items[] = [
                    'avatar' => getReportInitials($item['nama_produk'], 'PR'),
                    'avatarTone' => $is_profit ? '' : 'danger',
                    'title' => (string)$item['nama_produk'],
                    'badge' => 'Laba ' . format_rupiah_id($item['laba_bersih']),
                    'rightTop' => $qty_formatted_full,
                    'rightBottom' => format_rupiah_id($item['penjualan_bersih']),
                    'search' => $item['nama_produk'] . ' ' . $item['kode_produk'] . ' ' . $kat_raw . ' ' . $item['satuan_dasar'],
                    'filter' => $kat_slug,
                    'detail' => [
                        'avatar' => getReportInitials($item['nama_produk'], 'PR'),
                        'avatarTone' => $is_profit ? '' : 'danger',
                        'title' => (string)$item['nama_produk'],
                        'statusLabel' => $kat_raw,
                        'statusClass' => 'status-primary',
                        'subtitle' => 'Kode: ' . $item['kode_produk'],
                        'highlights' => [
                            ['label' => 'Terjual', 'value' => $qty_formatted_full, 'bgClass' => 'bg-stock', 'valClass' => 'text-success'],
                            ['label' => 'Penjualan Bersih', 'value' => format_rupiah_id($item['penjualan_bersih']), 'bgClass' => 'bg-price', 'valClass' => 'text-primary'],
                            ['label' => 'HPP / Modal', 'value' => format_rupiah_id($item['total_modal']), 'bgClass' => 'bg-cost', 'valClass' => 'text-secondary'],
                            ['label' => 'Estimasi Laba', 'value' => format_rupiah_id($item['laba_bersih']), 'bgClass' => $is_profit ? 'bg-margin' : 'bg-danger-soft', 'valClass' => $is_profit ? 'text-success' : 'text-danger']
                        ],
                        'summary' => [
                            ['label' => 'Omzet Kotor', 'value' => format_rupiah_id($item['total_omzet'])],
                            ['label' => 'Diskon', 'value' => $item['total_diskon'] > 0 ? '-' . format_rupiah_id($item['total_diskon']) : '-', 'valClass' => 'text-danger'],
                            ['label' => 'Retur Disetujui', 'value' => $item['total_retur'] > 0 ? '-' . format_rupiah_id($item['total_retur']) : '-', 'valClass' => 'text-warning']
                        ]
                    ]
                ];
            }
            $sbp_pills = [['value' => 'all', 'label' => 'Semua', 'count' => count($mobile_sbp_items)]];
            foreach ($kat_counts as $slug => $meta) {
                $sbp_pills[] = ['value' => $slug, 'label' => $meta['label'], 'count' => $meta['count']];
            }
            renderMobileReportList([
                'id' => 'salesByProduct',
                'searchPlaceholder' => 'Cari nama atau kode produk...',
                'pills' => $sbp_pills,
                'items' => $mobile_sbp_items,
                'emptyTitle' => 'Belum ada penjualan produk',
                'emptyText' => 'Tidak ada transaksi pada periode atau filter yang dipilih.',
                'footerSummary' => [
                    ['label' => 'Total Penjualan Bersih', 'value' => format_rupiah_id($grand_penjualan_bersih)],
                    ['label' => 'Total Modal (HPP)', 'value' => format_rupiah_id($grand_modal)],
                    ['label' => 'Total Estimasi Laba', 'value' => format_rupiah_id($grand_laba), 'highlight' => true]
                ]
            ]);
            ?>

            <!-- Table Card (Desktop & Print) -->
            <div class="card border-0 shadow-sm desktop-report-table hide-in-mobile">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-list me-2"></i>Daftar Penjualan per Produk</h6>
                    <span class="badge bg-light text-dark border"><?php echo count($items); ?> Baris Produk</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 40px;" class="text-center">#</th>
                                    <th>Kode</th>
                                    <th>Nama Produk</th>
                                    <th>Kategori</th>
                                    <th class="text-center">Terjual</th>
                                    <th class="text-center">Satuan</th>
                                    <th class="text-end">Omzet</th>
                                    <th class="text-end">Diskon</th>
                                    <th class="text-end">Retur</th>
                                    <th class="text-end">Penjualan Bersih</th>
                                    <th class="text-end">Harga Modal (HPP)</th>
                                    <th class="text-end">Estimasi Laba</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($items)): ?>
                                    <tr>
                                        <td colspan="12" class="text-center py-4 text-muted">
                                            <i class="fas fa-info-circle me-1"></i> Tidak ada transaksi penjualan produk pada periode yang dipilih.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($items as $item): ?>
                                        <tr>
                                            <td class="text-center" data-label="#"><?php echo $no++; ?></td>
                                            <td data-label="Kode"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($item['kode_produk']); ?></span></td>
                                            <td class="fw-bold" data-label="Nama Produk"><?php echo htmlspecialchars($item['nama_produk']); ?></td>
                                            <td data-label="Kategori"><small class="text-muted"><?php echo htmlspecialchars($item['kategori_nama']); ?></small></td>
                                            <td class="text-center fw-bold text-primary" data-label="Terjual">
                                                <?php echo htmlspecialchars(format_sbp_sold_qty($item['total_qty'], $item['satuan_dasar'])); ?>
                                            </td>
                                            <td class="text-center" data-label="Satuan"><small class="text-secondary"><?php echo htmlspecialchars($item['satuan_dasar']); ?></small></td>
                                            <td class="text-end" data-label="Omzet"><?php echo format_rupiah_id($item['total_omzet']); ?></td>
                                            <td class="text-end text-danger" data-label="Diskon"><?php echo $item['total_diskon'] > 0 ? '-' . format_rupiah_id($item['total_diskon']) : '-'; ?></td>
                                            <td class="text-end text-warning" data-label="Retur"><?php echo $item['total_retur'] > 0 ? '-' . format_rupiah_id($item['total_retur']) : '-'; ?></td>
                                            <td class="text-end fw-bold" data-label="Penjualan Bersih"><?php echo format_rupiah_id($item['penjualan_bersih']); ?></td>
                                            <td class="text-end text-muted" data-label="Harga Modal"><?php echo format_rupiah_id($item['total_modal']); ?></td>
                                            <td class="text-end fw-bold <?php echo $item['laba_bersih'] >= 0 ? 'text-success' : 'text-danger'; ?>" data-label="Estimasi Laba">
                                                <?php echo format_rupiah_id($item['laba_bersih']); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="4" class="text-end">TOTAL</td>
                                    <td class="text-center text-primary"><?php echo number_format($total_kuantitas, 0, ',', '.'); ?></td>
                                    <td></td>
                                    <td class="text-end"><?php echo format_rupiah_id($grand_omzet); ?></td>
                                    <td class="text-end text-danger"><?php echo $grand_diskon > 0 ? '-' . format_rupiah_id($grand_diskon) : '-'; ?></td>
                                    <td class="text-end text-warning"><?php echo $grand_retur > 0 ? '-' . format_rupiah_id($grand_retur) : '-'; ?></td>
                                    <td class="text-end"><?php echo format_rupiah_id($grand_penjualan_bersih); ?></td>
                                    <td class="text-end text-muted"><?php echo format_rupiah_id($grand_modal); ?></td>
                                    <td class="text-end text-success"><?php echo format_rupiah_id($grand_laba); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            </div>

            <!-- Format Cetak Standar Laporan (Sesuai Laporan POS Lainnya) -->
            <div id="salesByProductPrintSection" class="print-container">
                <style>
                    .sbp-print-table {
                        width: 100%;
                        border-collapse: collapse;
                        table-layout: auto;
                    }
                    .sbp-print-table th,
                    .sbp-print-table td {
                        word-break: normal !important;
                        overflow-wrap: break-word;
                        padding: 4px 5px !important;
                        font-size: 8.5px !important;
                    }
                    .sbp-print-table th,
                    .sbp-print-table td.nowrap-cell,
                    .sbp-print-table tfoot th {
                        white-space: nowrap !important;
                    }
                </style>
                <?php if (!empty($settings['logo_toko'])): ?>
                    <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
                <?php endif; ?>
                <h2>Laporan Penjualan per Produk</h2>
                <div style="text-align: center; margin-bottom: 10px;">
                    <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                    <?php if ($alamat_toko_report !== ''): ?>
                        <div style="font-size: 0.9rem; color: #555;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                    <?php endif; ?>
                </div>
                <p style="text-align: right; margin-bottom: 12px; color: #555;">Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
                <table class="sbp-print-table">
                    <thead>
                        <tr>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th style="text-align: center;">Terjual</th>
                            <th style="text-align: center;">Satuan</th>
                            <th style="text-align: right;">Omzet</th>
                            <th style="text-align: right;">Diskon</th>
                            <th style="text-align: right;">Retur</th>
                            <th style="text-align: right;">Penjualan Bersih</th>
                            <th style="text-align: right;">Modal (HPP)</th>
                            <th style="text-align: right;">Est. Laba</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="10" style="text-align: center;">Tidak ada transaksi penjualan produk pada periode yang dipilih.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['nama_produk']); ?></td>
                                    <td><?php echo htmlspecialchars($item['kategori_nama']); ?></td>
                                    <td class="nowrap-cell" style="text-align: center;"><?php echo (fmod((float)$item['total_qty'], 1.0) == 0.0) ? number_format($item['total_qty'], 0, ',', '.') : number_format($item['total_qty'], 2, ',', '.'); ?></td>
                                    <td class="nowrap-cell" style="text-align: center;"><?php echo htmlspecialchars($item['satuan_dasar']); ?></td>
                                    <td class="nowrap-cell" style="text-align: right;"><?php echo format_rupiah_id($item['total_omzet']); ?></td>
                                    <td class="nowrap-cell" style="text-align: right;"><?php echo $item['total_diskon'] > 0 ? '-' . format_rupiah_id($item['total_diskon']) : '-'; ?></td>
                                    <td class="nowrap-cell" style="text-align: right;"><?php echo $item['total_retur'] > 0 ? '-' . format_rupiah_id($item['total_retur']) : '-'; ?></td>
                                    <td class="nowrap-cell" style="text-align: right;"><strong><?php echo format_rupiah_id($item['penjualan_bersih']); ?></strong></td>
                                    <td class="nowrap-cell" style="text-align: right;"><?php echo format_rupiah_id($item['total_modal']); ?></td>
                                    <td class="nowrap-cell" style="text-align: right;"><strong><?php echo format_rupiah_id($item['laba_bersih']); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2" style="text-align: right;">TOTAL</th>
                            <th style="text-align: center;"><?php echo number_format($total_kuantitas, 0, ',', '.'); ?></th>
                            <th></th>
                            <th style="text-align: right;"><?php echo format_rupiah_id($grand_omzet); ?></th>
                            <th style="text-align: right;"><?php echo $grand_diskon > 0 ? '-' . format_rupiah_id($grand_diskon) : '-'; ?></th>
                            <th style="text-align: right;"><?php echo $grand_retur > 0 ? '-' . format_rupiah_id($grand_retur) : '-'; ?></th>
                            <th style="text-align: right;"><?php echo format_rupiah_id($grand_penjualan_bersih); ?></th>
                            <th style="text-align: right;"><?php echo format_rupiah_id($grand_modal); ?></th>
                            <th style="text-align: right;"><?php echo format_rupiah_id($grand_laba); ?></th>
                        </tr>
                    </tfoot>
                </table>
                <div class="print-summary">
                    <div class="total-line">Total Jenis Produk Terjual: <?php echo number_format($total_jenis_produk, 0, ',', '.'); ?> Item</div>
                    <div class="total-line">Total Penjualan Bersih: <?php echo format_rupiah_id($grand_penjualan_bersih); ?></div>
                    <div class="total-line">Total Modal (HPP): <?php echo format_rupiah_id($grand_modal); ?></div>
                    <div class="total-line" style="font-weight: 700;">Total Estimasi Laba: <?php echo format_rupiah_id($grand_laba); ?></div>
                </div>
            </div>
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

            window.printSalesByProductReport = function() {
                const printContent = document.getElementById('salesByProductPrintSection');
                if (!printContent) {
                    window.print();
                    return;
                }

                if (typeof window.buildReportPrintHtmlSimple !== 'function') {
                    window.print();
                    return;
                }

                const htmlContent = window.buildReportPrintHtmlSimple(
                    'Laporan Penjualan per Produk',
                    printConfig.cssUrl || '',
                    printConfig.paperWidth || '210mm',
                    printConfig.pageMargin || '10mm',
                    printConfig.bodyFontSize || '12px',
                    printConfig.tableFontSize || '10px',
                    'report-print-window',
                    printContent.innerHTML
                );

                if (typeof window.printHtmlWithKiosk === 'function') {
                    window.printHtmlWithKiosk(htmlContent, 'Laporan Penjualan per Produk').then(function(success) {
                        if (!success) {
                            const w = window.open('', 'PrintSalesByProduct', 'width=1000,height=800');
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
            const productOptions = <?php echo json_encode(array_map(function($p) {
                return [
                    'id' => (int)$p['id'],
                    'kode' => (string)($p['kode'] ?? ''),
                    'nama' => (string)$p['nama'],
                    'kode_bar' => (string)($p['kode_bar'] ?? ''),
                    'stok' => (float)$p['stok'],
                    'satuan' => (string)($p['satuan'] ?? 'pcs')
                ];
            }, $product_options), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            const searchInput = document.getElementById('searchProductSalesByProduct');
            const suggestionsBox = document.getElementById('salesProductSuggestions');
            const btnClear = document.getElementById('btnClearSalesProductSearch');
            const formFilter = document.getElementById('formFilterSalesByProduct');

            function escapeHtml(text) {
                if (!text) return '';
                return String(text).replace(/[&<>"']/g, function(m) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
                });
            }

            function renderSuggestions(query) {
                if (!suggestionsBox) return;
                const q = (query || '').toLowerCase().trim();

                let matches = productOptions;
                if (q !== '') {
                    matches = productOptions.filter(function(p) {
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
                    const formattedStok = (p.stok % 1 === 0) ? p.stok.toLocaleString('id-ID') : p.stok.toFixed(2);
                    html += '<a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-start py-2 px-3 sbp-product-option" data-name="' + escapeHtml(p.nama) + '">' +
                        '<div style="min-width: 0; flex: 1;" class="me-2">' +
                            '<div class="fw-semibold text-dark" style="white-space: normal; word-break: break-word; line-height: 1.3;">' + escapeHtml(p.nama) + '</div>' +
                            '<div class="small text-muted mt-1"><span class="badge bg-light text-secondary border me-1">' + escapeHtml(p.kode || '-') + '</span>' + (p.kode_bar ? '<i class="fas fa-barcode ms-1"></i> ' + escapeHtml(p.kode_bar) : '') + '</div>' +
                        '</div>' +
                        '<div class="text-end flex-shrink-0">' +
                            '<span class="badge bg-light text-dark border">Stok: ' + formattedStok + ' ' + escapeHtml(p.satuan) + '</span>' +
                        '</div>' +
                    '</a>';
                });

                suggestionsBox.innerHTML = html;
                suggestionsBox.style.display = 'block';
            }

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const val = this.value.trim();
                    if (btnClear) btnClear.style.display = val ? 'inline-block' : 'none';
                    renderSuggestions(val);
                });

                searchInput.addEventListener('focus', function() {
                    renderSuggestions(this.value);
                });

                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && suggestionsBox) {
                        suggestionsBox.style.display = 'none';
                    }
                });
            }

            if (suggestionsBox) {
                suggestionsBox.addEventListener('click', function(e) {
                    const item = e.target.closest('.sbp-product-option');
                    if (!item) return;
                    e.preventDefault();

                    const name = item.getAttribute('data-name') || '';
                    if (searchInput) searchInput.value = name;
                    if (btnClear) btnClear.style.display = name ? 'inline-block' : 'none';
                    suggestionsBox.style.display = 'none';

                    if (formFilter) {
                        formFilter.submit();
                    }
                });
            }

            if (btnClear && searchInput) {
                btnClear.addEventListener('click', function() {
                    searchInput.value = '';
                    this.style.display = 'none';
                    searchInput.focus();
                    renderSuggestions('');
                });
            }

            document.addEventListener('click', function(e) {
                if (searchInput && suggestionsBox) {
                    if (!searchInput.contains(e.target) && !suggestionsBox.contains(e.target) && !(btnClear && btnClear.contains(e.target))) {
                        suggestionsBox.style.display = 'none';
                    }
                }
            });
        });
    </script>
</body>
</html>

