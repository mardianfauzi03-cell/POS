<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/bundle_helper.php';
require_once __DIR__ . '/../../helpers/report_mobile_helper.php';
require_once __DIR__ . '/../../helpers/cancel_transaction_helper.php';

ensureTaxBundlePrintSchema($conn);
ensureCancelTransactionSchema($conn);
enforceMenuAccess($conn, 'bundle_report');

$start_date = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$start_dt = $start_date . ' 00:00:00';
$end_dt = $end_date . ' 23:59:59';
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

// 1. Summary KPI (hanya membaca baris parent is_bundle = 1 sehingga tidak double-counting)
$kpiSql = "
    SELECT
        COALESCE(SUM(td.jumlah), 0) AS total_paket_terjual,
        COALESCE(SUM(td.subtotal), 0) AS total_omzet,
        COALESCE(SUM(td.keuntungan), 0) AS total_laba,
        COALESCE(SUM(td.jumlah * COALESCE(p.bundle_diskon_nominal, 0)), 0) AS total_diskon_bundling
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id AND p.tenant_id = td.tenant_id
    WHERE td.tenant_id = $repTid AND td.store_id = $repSid AND td.is_bundle = 1 AND td.tanggal_transaksi BETWEEN ? AND ?
      AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')
";
$stmtKpi = $conn->prepare($kpiSql);
$stmtKpi->bind_param('ss', $start_dt, $end_dt);
$stmtKpi->execute();
$kpi = $stmtKpi->get_result()->fetch_assoc() ?: ['total_paket_terjual' => 0, 'total_omzet' => 0, 'total_laba' => 0, 'total_diskon_bundling' => 0];
$stmtKpi->close();

// 2. Paket terjual per produk bundle
$bundleSales = [];
$bsSql = "
    SELECT td.produk_id,
           MAX(td.kode_produk) AS kode_paket,
           MAX(td.nama_produk) AS nama_paket,
           COALESCE(SUM(td.jumlah), 0) AS qty_terjual,
           COALESCE(SUM(td.subtotal), 0) AS total_omzet,
           COALESCE(SUM(td.keuntungan), 0) AS total_laba,
           COALESCE(SUM(td.jumlah * COALESCE(p.bundle_diskon_nominal, 0)), 0) AS total_diskon
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id AND p.tenant_id = td.tenant_id
    WHERE td.tenant_id = $repTid AND td.store_id = $repSid AND td.is_bundle = 1 AND td.tanggal_transaksi BETWEEN ? AND ?
      AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')
    GROUP BY td.produk_id
    ORDER BY qty_terjual DESC
";
$stmtBs = $conn->prepare($bsSql);
$stmtBs->bind_param('ss', $start_dt, $end_dt);
$stmtBs->execute();
$resBs = $stmtBs->get_result();
while ($r = $resBs->fetch_assoc()) $bundleSales[] = $r;
$stmtBs->close();

// 3. Komponen paling sering digunakan dalam bundling
$topComps = [];
$tcSql = "
    SELECT bsd.component_product_id,
           MAX(p.kode) AS kode_komponen,
           MAX(p.nama) AS nama_komponen,
           MAX(COALESCE(p.satuan_default, 'pcs')) AS satuan_dasar,
           SUM(bsd.quantity_sold) AS total_qty_terpakai,
           SUM(bsd.returned_qty) AS total_qty_retur,
           COUNT(DISTINCT bsd.nomor_struk) AS jml_transaksi
    FROM bundle_sales_detail bsd
    JOIN produk p ON p.id = bsd.component_product_id AND p.tenant_id = bsd.tenant_id
    WHERE bsd.tenant_id = $repTid AND bsd.store_id = $repSid AND bsd.created_at BETWEEN ? AND ?
      AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = bsd.nomor_struk AND pj_c.tenant_id = bsd.tenant_id AND pj_c.store_id = bsd.store_id AND pj_c.status = 'cancelled')
    GROUP BY bsd.component_product_id
    ORDER BY total_qty_terpakai DESC
";
$stmtTc = $conn->prepare($tcSql);
$stmtTc->bind_param('ss', $start_dt, $end_dt);
$stmtTc->execute();
$resTc = $stmtTc->get_result();
while ($r = $resTc->fetch_assoc()) $topComps[] = $r;
$stmtTc->close();

// 4. Riwayat komposisi & mutasi stok bundling
$mutasiRows = [];
$mutSql = "
    SELECT r.*, p.kode, p.nama AS nama_produk
    FROM riwayat_mutasi_stok r
    JOIN produk p ON p.id = r.produk_id AND p.tenant_id = r.tenant_id
    WHERE r.tenant_id = $repTid AND r.store_id = $repSid
      AND r.jenis_transaksi IN ('bundling', 'retur_bundling')
      AND r.tanggal BETWEEN ? AND ?
    ORDER BY r.tanggal DESC, r.id DESC
    LIMIT 200
";
$stmtMut = $conn->prepare($mutSql);
$stmtMut->bind_param('ss', $start_dt, $end_dt);
$stmtMut->execute();
$resMut = $stmtMut->get_result();
while ($r = $resMut->fetch_assoc()) $mutasiRows[] = $r;
$stmtMut->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Paket Bundling - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .bnd-kpi { background: #fff; border-radius: 12px; padding: 14px 16px; border: 1px solid #e2e8f0; height: 100%; }
        .bnd-kpi small { font-size: 0.76rem; color: #64748b; text-transform: uppercase; font-weight: 700; display: block; margin-bottom: 4px; }
        .bnd-kpi strong { font-size: 1.25rem; }
        @media print { .no-print, .sidebar, .top-navbar, .pos-mobile-bottom-nav { display: none !important; } .main-content { margin-left: 0 !important; padding: 0 !important; } }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content" id="main-content">
        <nav class="top-navbar no-print">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>
                <h2 class="h5 mb-0"><i class="fas fa-boxes-stacked text-warning me-2"></i>Laporan Paket Bundling</h2>
            </div>
            <div class="top-info d-none d-md-block"><span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</span></div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <div class="p-3">
            <div class="card border-0 shadow-sm mb-3 no-print">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold">Dari Tanggal</label>
                            <input type="date" class="form-control form-control-sm" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold">Sampai Tanggal</label>
                            <input type="date" class="form-control form-control-sm" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                        </div>
                        <div class="col-12 col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Tampilkan</button>
                            <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm"><i class="fas fa-print me-1"></i> Cetak</button>
                            <a href="../products/bundles.php" class="btn btn-outline-warning text-dark btn-sm"><i class="fas fa-cog me-1"></i> Kelola Paket</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3"><div class="bnd-kpi"><small>Paket Terjual</small><strong class="text-primary"><?php echo number_format((float)$kpi['total_paket_terjual'], 0, ',', '.'); ?> Paket</strong></div></div>
                <div class="col-6 col-md-3"><div class="bnd-kpi"><small>Total Omzet Bundling</small><strong class="text-success">Rp <?php echo number_format((float)$kpi['total_omzet'], 0, ',', '.'); ?></strong></div></div>
                <div class="col-6 col-md-3"><div class="bnd-kpi"><small>Total Diskon Promo</small><strong class="text-warning">Rp <?php echo number_format((float)$kpi['total_diskon_bundling'], 0, ',', '.'); ?></strong></div></div>
                <div class="col-6 col-md-3"><div class="bnd-kpi"><small>Estimasi Laba Bundling</small><strong class="text-dark">Rp <?php echo number_format((float)$kpi['total_laba'], 0, ',', '.'); ?></strong></div></div>
            </div>

            <ul class="nav nav-tabs mb-3 no-print">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabPaket" type="button">Penjualan Paket</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabKomponen" type="button">Komponen Terpakai</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMutasi" type="button">Mutasi Stok Bundling</button></li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="tabPaket">
                    <?php
                    $mobBndPaket = [];
                    foreach ($bundleSales as $r) {
                        $mobBndPaket[] = [
                            'avatar' => getReportInitials($r['nama_paket'], 'PK'),
                            'avatarTone' => 'warning',
                            'title' => (string)$r['nama_paket'],
                            'badge' => 'Kode: ' . $r['kode_paket'] . ' • Promo Rp ' . number_format((float)$r['total_diskon'], 0, ',', '.'),
                            'rightTop' => (int)$r['qty_terjual'] . ' paket',
                            'rightBottom' => 'Rp ' . number_format((float)$r['total_omzet'], 0, ',', '.'),
                            'search' => $r['nama_paket'] . ' ' . $r['kode_paket'],
                            'filter' => 'all',
                            'detail' => [
                                'avatar' => getReportInitials($r['nama_paket'], 'PK'),
                                'avatarTone' => 'warning',
                                'title' => (string)$r['nama_paket'],
                                'statusLabel' => (int)$r['qty_terjual'] . ' Terjual',
                                'statusClass' => 'status-warning',
                                'subtitle' => 'Kode: ' . $r['kode_paket'],
                                'highlights' => [
                                    ['label' => 'Omzet (DPP)', 'value' => 'Rp ' . number_format((float)$r['total_omzet'], 0, ',', '.'), 'bgClass' => 'bg-price', 'valClass' => 'text-primary'],
                                    ['label' => 'Estimasi Laba', 'value' => 'Rp ' . number_format((float)$r['total_laba'], 0, ',', '.'), 'bgClass' => 'bg-stock', 'valClass' => 'text-success']
                                ],
                                'summary' => [
                                    ['label' => 'Total Diskon Promo', 'value' => 'Rp ' . number_format((float)$r['total_diskon'], 0, ',', '.'), 'valClass' => 'text-warning']
                                ]
                            ]
                        ];
                    }
                    renderMobileReportList([
                        'id' => 'bundlePaket',
                        'searchPlaceholder' => 'Cari nama atau kode paket...',
                        'items' => $mobBndPaket,
                        'emptyTitle' => 'Belum ada penjualan paket',
                        'emptyText' => 'Tidak ada paket bundling terjual pada periode ini.'
                    ]);
                    ?>
                    <div class="card border-0 shadow-sm desktop-report-table hide-in-mobile"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Nama Paket</th><th>Kode</th><th class="text-center">Paket Terjual</th><th class="text-end">Total Diskon Promo</th><th class="text-end">Omzet (DPP)</th><th class="text-end">Estimasi Laba</th></tr></thead>
                            <tbody>
                                <?php if (empty($bundleSales)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada paket bundling terjual pada periode ini.</td></tr>
                                <?php else: foreach ($bundleSales as $r): ?>
                                    <tr>
                                        <td data-label="Nama Paket"><strong><?php echo htmlspecialchars($r['nama_paket']); ?></strong></td>
                                        <td data-label="Kode"><code><?php echo htmlspecialchars($r['kode_paket']); ?></code></td>
                                        <td data-label="Terjual" class="text-center fw-bold"><?php echo (int)$r['qty_terjual']; ?></td>
                                        <td data-label="Diskon Promo" class="text-end text-warning">Rp <?php echo number_format((float)$r['total_diskon'], 0, ',', '.'); ?></td>
                                        <td data-label="Omzet" class="text-end fw-bold">Rp <?php echo number_format((float)$r['total_omzet'], 0, ',', '.'); ?></td>
                                        <td data-label="Est. Laba" class="text-end text-success fw-bold">Rp <?php echo number_format((float)$r['total_laba'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>

                <div class="tab-pane fade" id="tabKomponen">
                    <?php
                    $mobBndComp = [];
                    foreach ($topComps as $r) {
                        $outQty = formatReportQty($r['total_qty_terpakai']);
                        $retQty = formatReportQty($r['total_qty_retur']);
                        $mobBndComp[] = [
                            'avatar' => getReportInitials($r['nama_komponen'], 'KM'),
                            'avatarTone' => 'info',
                            'title' => (string)$r['nama_komponen'],
                            'badge' => 'Kode: ' . $r['kode_komponen'] . ' • ' . (int)$r['jml_transaksi'] . ' trx',
                            'rightTop' => '-' . $outQty . ' ' . $r['satuan_dasar'],
                            'rightTopClass' => 'text-danger',
                            'rightBottom' => 'Retur: ' . $retQty . ' ' . $r['satuan_dasar'],
                            'rightBottomClass' => 'text-success',
                            'search' => $r['nama_komponen'] . ' ' . $r['kode_komponen'],
                            'filter' => 'all',
                            'detail' => [
                                'avatar' => getReportInitials($r['nama_komponen'], 'KM'),
                                'avatarTone' => 'info',
                                'title' => (string)$r['nama_komponen'],
                                'statusLabel' => (int)$r['jml_transaksi'] . ' Transaksi',
                                'statusClass' => 'status-info',
                                'subtitle' => 'Kode: ' . $r['kode_komponen'],
                                'highlights' => [
                                    ['label' => 'Total Keluar', 'value' => $outQty . ' ' . $r['satuan_dasar'], 'bgClass' => 'bg-danger-soft', 'valClass' => 'text-danger'],
                                    ['label' => 'Diretur', 'value' => $retQty . ' ' . $r['satuan_dasar'], 'bgClass' => 'bg-stock', 'valClass' => 'text-success']
                                ]
                            ]
                        ];
                    }
                    renderMobileReportList([
                        'id' => 'bundleKomponen',
                        'searchPlaceholder' => 'Cari komponen atau kode...',
                        'items' => $mobBndComp,
                        'emptyTitle' => 'Belum ada pemakaian komponen',
                        'emptyText' => 'Tidak ada pemakaian komponen bundling pada periode ini.'
                    ]);
                    ?>
                    <div class="card border-0 shadow-sm desktop-report-table hide-in-mobile"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Produk Komponen</th><th>Kode</th><th class="text-center">Transaksi</th><th class="text-end">Total Keluar (Satuan Dasar)</th><th class="text-end">Diretur</th></tr></thead>
                            <tbody>
                                <?php if (empty($topComps)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">Belum ada pemakaian komponen bundling pada periode ini.</td></tr>
                                <?php else: foreach ($topComps as $r): ?>
                                    <tr>
                                        <td data-label="Komponen"><strong><?php echo htmlspecialchars($r['nama_komponen']); ?></strong></td>
                                        <td data-label="Kode"><code><?php echo htmlspecialchars($r['kode_komponen']); ?></code></td>
                                        <td data-label="Transaksi" class="text-center"><?php echo (int)$r['jml_transaksi']; ?></td>
                                        <td data-label="Keluar" class="text-end fw-bold text-danger"><?php echo rtrim(rtrim(number_format((float)$r['total_qty_terpakai'], 3, ',', '.'), '0'), ','); ?> <?php echo htmlspecialchars($r['satuan_dasar']); ?></td>
                                        <td data-label="Diretur" class="text-end text-success"><?php echo rtrim(rtrim(number_format((float)$r['total_qty_retur'], 3, ',', '.'), '0'), ','); ?> <?php echo htmlspecialchars($r['satuan_dasar']); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>

                <div class="tab-pane fade" id="tabMutasi">
                    <?php
                    $mobBndMutasi = [];
                    $bndMutIn = 0;
                    $bndMutOut = 0;
                    foreach ($mutasiRows as $m) {
                        $isRet = ($m['jenis_transaksi'] === 'retur_bundling');
                        $qIn = (float)($m['qty_masuk'] ?? 0);
                        $qOut = (float)($m['qty_keluar'] ?? 0);
                        if ($qIn > 0) $bndMutIn++;
                        if ($qOut > 0) $bndMutOut++;
                        $mobBndMutasi[] = [
                            'avatar' => $qIn > 0 ? '+' : '-',
                            'avatarTone' => $isRet ? 'success' : 'warning',
                            'title' => (string)$m['nama_produk'],
                            'badge' => date('d/m H:i', strtotime($m['tanggal'])) . ' • ' . $m['nomor_referensi'],
                            'rightTop' => $qIn > 0 ? ('+' . $qIn) : ('-' . $qOut),
                            'rightTopClass' => $qIn > 0 ? 'text-success' : 'text-danger',
                            'rightBottom' => 'Saldo: ' . (float)$m['saldo_akhir'],
                            'search' => $m['nama_produk'] . ' ' . $m['nomor_referensi'] . ' ' . $m['jenis_transaksi'] . ' ' . $m['keterangan'],
                            'filter' => $isRet ? 'retur' : 'keluar',
                            'detail' => [
                                'avatar' => $qIn > 0 ? '+' : '-',
                                'avatarTone' => $isRet ? 'success' : 'warning',
                                'title' => (string)$m['nama_produk'],
                                'statusLabel' => (string)$m['jenis_transaksi'],
                                'statusClass' => $isRet ? 'status-success' : 'status-warning',
                                'subtitle' => 'Ref: ' . $m['nomor_referensi'],
                                'highlights' => [
                                    ['label' => $qIn > 0 ? 'Masuk' : 'Keluar', 'value' => $qIn > 0 ? ('+' . $qIn) : ('-' . $qOut), 'bgClass' => $qIn > 0 ? 'bg-stock' : 'bg-danger-soft', 'valClass' => $qIn > 0 ? 'text-success' : 'text-danger'],
                                    ['label' => 'Saldo Akhir', 'value' => (string)(float)$m['saldo_akhir'], 'bgClass' => 'bg-price', 'valClass' => 'text-primary']
                                ],
                                'sections' => [[
                                    'title' => 'Detail Mutasi Bundling',
                                    'icon' => 'fas fa-boxes-stacked text-warning',
                                    'fields' => [
                                        ['label' => 'Tanggal', 'value' => date('d/m/Y H:i', strtotime($m['tanggal']))],
                                        ['label' => 'Referensi', 'value' => $m['nomor_referensi']],
                                        ['label' => 'Keterangan', 'value' => $m['keterangan'] ?: '-', 'fullWidth' => true]
                                    ]
                                ]]
                            ]
                        ];
                    }
                    $bndPills = [
                        ['value' => 'all', 'label' => 'Semua', 'count' => count($mobBndMutasi)],
                        ['value' => 'keluar', 'label' => 'Bundling', 'count' => $bndMutOut],
                        ['value' => 'retur', 'label' => 'Retur', 'count' => $bndMutIn]
                    ];
                    renderMobileReportList([
                        'id' => 'bundleMutasi',
                        'searchPlaceholder' => 'Cari produk, ref, atau keterangan...',
                        'pills' => $bndPills,
                        'items' => $mobBndMutasi,
                        'emptyTitle' => 'Belum ada mutasi bundling',
                        'emptyText' => 'Tidak ada mutasi stok akibat bundling pada periode ini.'
                    ]);
                    ?>
                    <div class="card border-0 shadow-sm desktop-report-table hide-in-mobile"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Tanggal</th><th>Ref</th><th>Produk Komponen</th><th>Jenis</th><th class="text-end">Masuk</th><th class="text-end">Keluar</th><th class="text-end">Saldo Akhir</th><th>Keterangan</th></tr></thead>
                            <tbody>
                                <?php if (empty($mutasiRows)): ?>
                                    <tr><td colspan="8" class="text-center py-4 text-muted">Belum ada mutasi stok akibat bundling.</td></tr>
                                <?php else: foreach ($mutasiRows as $m): ?>
                                    <tr>
                                        <td data-label="Tanggal"><small><?php echo date('d/m/Y H:i', strtotime($m['tanggal'])); ?></small></td>
                                        <td data-label="Ref"><code><?php echo htmlspecialchars($m['nomor_referensi']); ?></code></td>
                                        <td data-label="Komponen"><strong><?php echo htmlspecialchars($m['nama_produk']); ?></strong></td>
                                        <td data-label="Jenis"><span class="badge <?php echo $m['jenis_transaksi'] === 'retur_bundling' ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo htmlspecialchars($m['jenis_transaksi']); ?></span></td>
                                        <td data-label="Masuk" class="text-end text-success"><?php echo $m['qty_masuk'] > 0 ? '+' . (float)$m['qty_masuk'] : '-'; ?></td>
                                        <td data-label="Keluar" class="text-end text-danger"><?php echo $m['qty_keluar'] > 0 ? '-' . (float)$m['qty_keluar'] : '-'; ?></td>
                                        <td data-label="Saldo" class="text-end fw-bold"><?php echo (float)$m['saldo_akhir']; ?></td>
                                        <td data-label="Ket"><small class="text-muted"><?php echo htmlspecialchars($m['keterangan']); ?></small></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>
            </div>
        </div>
    </div>
    <?php include dirname(__DIR__, 2) . '/templates/mobile_report_detail_modal.php'; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/reports/mobile-report-list.js?v=<?php echo time(); ?>"></script>
</body>
</html>
