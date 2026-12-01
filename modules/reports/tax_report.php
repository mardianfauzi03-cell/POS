<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';

ensureTaxBundlePrintSchema($conn);
enforceMenuAccess($conn, 'tax_report');

$start_date = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$kategori_id = isset($_GET['kategori_id']) && $_GET['kategori_id'] !== '' ? intval($_GET['kategori_id']) : 0;
$tab_view = isset($_GET['view']) ? $_GET['view'] : 'harian';

$store_row = $conn->query("SELECT nama_toko, alamat_toko FROM pengaturan WHERE id = 1 LIMIT 1")->fetch_assoc() ?: [];
$nama_toko = $store_row['nama_toko'] ?? 'POS Toko Beras';
$alamat_toko = $store_row['alamat_toko'] ?? '';

$categories = [];
$kRes = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama ASC");
if ($kRes) {
    while ($k = $kRes->fetch_assoc()) {
        $categories[] = $k;
    }
}

$start_dt = $start_date . ' 00:00:00';
$end_dt = $end_date . ' 23:59:59';

// Summary KPI from transaksi_detail (snapshot immutable)
$whereKat = $kategori_id > 0 ? " AND p.kategori_id = " . (int)$kategori_id : "";

$summarySql = "
    SELECT
        COUNT(DISTINCT td.nomor_struk) AS total_transaksi,
        COALESCE(SUM(CASE WHEN td.dpp > 0 THEN td.dpp ELSE td.subtotal END), 0) AS total_dpp,
        COALESCE(SUM(td.pajak_nominal), 0) AS total_pajak,
        COALESCE(SUM(CASE WHEN td.total_incl_pajak > 0 THEN td.total_incl_pajak ELSE (td.subtotal + td.pajak_nominal) END), 0) AS total_bruto
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id
    WHERE td.tanggal_transaksi BETWEEN ? AND ? {$whereKat}
";
$stmtSum = $conn->prepare($summarySql);
$stmtSum->bind_param('ss', $start_dt, $end_dt);
$stmtSum->execute();
$summary = $stmtSum->get_result()->fetch_assoc() ?: ['total_transaksi' => 0, 'total_dpp' => 0, 'total_pajak' => 0, 'total_bruto' => 0];
$stmtSum->close();

// Purchase Tax Summary
$buyTaxSql = "
    SELECT
        COALESCE(SUM(pb.harga_sebelum_pajak), 0) AS total_modal_dpp,
        COALESCE(SUM(pb.pajak_nominal), 0) AS total_pajak_modal
    FROM pembelian pb
    LEFT JOIN produk p ON p.id = pb.produk_id
    WHERE pb.tanggal_pembelian BETWEEN ? AND ? {$whereKat}
";
$stmtBuy = $conn->prepare($buyTaxSql);
$stmtBuy->bind_param('ss', $start_dt, $end_dt);
$stmtBuy->execute();
$buySummary = $stmtBuy->get_result()->fetch_assoc() ?: ['total_modal_dpp' => 0, 'total_pajak_modal' => 0];
$stmtBuy->close();

// 1. Pajak Harian
$dailyRows = [];
$dailySql = "
    SELECT DATE(td.tanggal_transaksi) AS tgl,
           COUNT(DISTINCT td.nomor_struk) AS jml_trx,
           COALESCE(SUM(CASE WHEN td.dpp > 0 THEN td.dpp ELSE td.subtotal END), 0) AS dpp,
           COALESCE(SUM(td.pajak_nominal), 0) AS pajak,
           COALESCE(SUM(CASE WHEN td.total_incl_pajak > 0 THEN td.total_incl_pajak ELSE (td.subtotal + td.pajak_nominal) END), 0) AS total
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id
    WHERE td.tanggal_transaksi BETWEEN ? AND ? {$whereKat}
    GROUP BY DATE(td.tanggal_transaksi)
    ORDER BY tgl DESC
";
$stmtDaily = $conn->prepare($dailySql);
$stmtDaily->bind_param('ss', $start_dt, $end_dt);
$stmtDaily->execute();
$resDaily = $stmtDaily->get_result();
while ($r = $resDaily->fetch_assoc()) $dailyRows[] = $r;
$stmtDaily->close();

// 2. Pajak Bulanan
$monthlyRows = [];
$monthlySql = "
    SELECT DATE_FORMAT(td.tanggal_transaksi, '%Y-%m') AS bulan,
           COUNT(DISTINCT td.nomor_struk) AS jml_trx,
           COALESCE(SUM(CASE WHEN td.dpp > 0 THEN td.dpp ELSE td.subtotal END), 0) AS dpp,
           COALESCE(SUM(td.pajak_nominal), 0) AS pajak,
           COALESCE(SUM(CASE WHEN td.total_incl_pajak > 0 THEN td.total_incl_pajak ELSE (td.subtotal + td.pajak_nominal) END), 0) AS total
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id
    WHERE td.tanggal_transaksi BETWEEN ? AND ? {$whereKat}
    GROUP BY DATE_FORMAT(td.tanggal_transaksi, '%Y-%m')
    ORDER BY bulan DESC
";
$stmtMonthly = $conn->prepare($monthlySql);
$stmtMonthly->bind_param('ss', $start_dt, $end_dt);
$stmtMonthly->execute();
$resMonthly = $stmtMonthly->get_result();
while ($r = $resMonthly->fetch_assoc()) $monthlyRows[] = $r;
$stmtMonthly->close();

// 3. Pajak per Produk
$prodRows = [];
$prodSql = "
    SELECT td.produk_id,
           MAX(td.kode_produk) AS kode_produk,
           MAX(td.nama_produk) AS nama_produk,
           MAX(COALESCE(k.nama, '-')) AS kategori_nama,
           SUM(td.jumlah) AS total_qty,
           COALESCE(SUM(CASE WHEN td.dpp > 0 THEN td.dpp ELSE td.subtotal END), 0) AS dpp,
           COALESCE(SUM(td.pajak_nominal), 0) AS pajak,
           COALESCE(SUM(CASE WHEN td.total_incl_pajak > 0 THEN td.total_incl_pajak ELSE (td.subtotal + td.pajak_nominal) END), 0) AS total
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id
    LEFT JOIN kategori k ON k.id = p.kategori_id
    WHERE td.tanggal_transaksi BETWEEN ? AND ? {$whereKat}
    GROUP BY td.produk_id
    ORDER BY pajak DESC, dpp DESC
";
$stmtProd = $conn->prepare($prodSql);
$stmtProd->bind_param('ss', $start_dt, $end_dt);
$stmtProd->execute();
$resProd = $stmtProd->get_result();
while ($r = $resProd->fetch_assoc()) $prodRows[] = $r;
$stmtProd->close();

// 4. Pajak per Kategori
$catRows = [];
$catSql = "
    SELECT COALESCE(k.id, 0) AS kategori_id,
           COALESCE(k.nama, 'Tanpa Kategori') AS kategori_nama,
           COUNT(DISTINCT td.nomor_struk) AS jml_trx,
           COALESCE(SUM(CASE WHEN td.dpp > 0 THEN td.dpp ELSE td.subtotal END), 0) AS dpp,
           COALESCE(SUM(td.pajak_nominal), 0) AS pajak,
           COALESCE(SUM(CASE WHEN td.total_incl_pajak > 0 THEN td.total_incl_pajak ELSE (td.subtotal + td.pajak_nominal) END), 0) AS total
    FROM transaksi_detail td
    LEFT JOIN produk p ON p.id = td.produk_id
    LEFT JOIN kategori k ON k.id = p.kategori_id
    WHERE td.tanggal_transaksi BETWEEN ? AND ? {$whereKat}
    GROUP BY COALESCE(k.id, 0), COALESCE(k.nama, 'Tanpa Kategori')
    ORDER BY pajak DESC, dpp DESC
";
$stmtCat = $conn->prepare($catSql);
$stmtCat->bind_param('ss', $start_dt, $end_dt);
$stmtCat->execute();
$resCat = $stmtCat->get_result();
while ($r = $resCat->fetch_assoc()) $catRows[] = $r;
$stmtCat->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Pajak - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .tax-kpi-card { background: #fff; border-radius: 12px; padding: 14px 16px; border: 1px solid #e2e8f0; box-shadow: 0 2px 6px rgba(15,23,42,0.04); height: 100%; }
        .tax-kpi-label { font-size: 0.78rem; text-transform: uppercase; font-weight: 700; color: #64748b; margin-bottom: 4px; }
        .tax-kpi-val { font-size: 1.25rem; font-weight: 700; color: #0f172a; }
        @media print {
            .no-print, .sidebar, .top-navbar, .pos-mobile-bottom-nav { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content" id="main-content">
        <nav class="top-navbar no-print">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>
                <h2 class="h5 mb-0"><i class="fas fa-file-invoice-dollar me-2 text-success"></i>Laporan Pajak</h2>
            </div>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</span>
            </div>
        </nav>

        <div class="p-3">
            <!-- Filter -->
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
                        <div class="col-12 col-md-3">
                            <label class="form-label small fw-bold">Kategori</label>
                            <select class="form-select form-select-sm" name="kategori_id">
                                <option value="">-- Semua Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php echo ($kategori_id === (int)$cat['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['nama']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-3 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Tampilkan</button>
                            <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm"><i class="fas fa-print"></i></button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Summary KPI -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="tax-kpi-card">
                        <div class="tax-kpi-label">Total DPP Penjualan</div>
                        <div class="tax-kpi-val text-primary">Rp <?php echo number_format((float)$summary['total_dpp'], 0, ',', '.'); ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="tax-kpi-card">
                        <div class="tax-kpi-label">Total Pajak Penjualan Terkumpul</div>
                        <div class="tax-kpi-val text-success">Rp <?php echo number_format((float)$summary['total_pajak'], 0, ',', '.'); ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="tax-kpi-card">
                        <div class="tax-kpi-label">Total Penjualan (Incl. Pajak)</div>
                        <div class="tax-kpi-val">Rp <?php echo number_format((float)$summary['total_bruto'], 0, ',', '.'); ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="tax-kpi-card">
                        <div class="tax-kpi-label">Pajak Pembelian (Modal)</div>
                        <div class="tax-kpi-val text-warning">Rp <?php echo number_format((float)$buySummary['total_pajak_modal'], 0, ',', '.'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Tabs -->
            <ul class="nav nav-tabs mb-3 no-print" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabHarian" type="button">Pajak Harian</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabBulanan" type="button">Pajak Bulanan</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabProduk" type="button">Per Produk</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabKategori" type="button">Per Kategori</button></li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="tabHarian">
                    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Tanggal</th><th class="text-center">Transaksi</th><th class="text-end">DPP</th><th class="text-end">Pajak Terkumpul</th><th class="text-end">Total Incl. Pajak</th></tr></thead>
                            <tbody>
                                <?php if (empty($dailyRows)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">Belum ada data pada periode ini.</td></tr>
                                <?php else: foreach ($dailyRows as $r): ?>
                                    <tr>
                                        <td data-label="Tanggal"><?php echo date('d/m/Y', strtotime($r['tgl'])); ?></td>
                                        <td data-label="Transaksi" class="text-center"><?php echo (int)$r['jml_trx']; ?></td>
                                        <td data-label="DPP" class="text-end">Rp <?php echo number_format((float)$r['dpp'], 0, ',', '.'); ?></td>
                                        <td data-label="Pajak" class="text-end text-success fw-bold">Rp <?php echo number_format((float)$r['pajak'], 0, ',', '.'); ?></td>
                                        <td data-label="Total" class="text-end fw-bold">Rp <?php echo number_format((float)$r['total'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>

                <div class="tab-pane fade" id="tabBulanan">
                    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Bulan</th><th class="text-center">Transaksi</th><th class="text-end">DPP</th><th class="text-end">Pajak Terkumpul</th><th class="text-end">Total Incl. Pajak</th></tr></thead>
                            <tbody>
                                <?php if (empty($monthlyRows)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">Belum ada data pada periode ini.</td></tr>
                                <?php else: foreach ($monthlyRows as $r): ?>
                                    <tr>
                                        <td data-label="Bulan"><?php echo htmlspecialchars($r['bulan']); ?></td>
                                        <td data-label="Transaksi" class="text-center"><?php echo (int)$r['jml_trx']; ?></td>
                                        <td data-label="DPP" class="text-end">Rp <?php echo number_format((float)$r['dpp'], 0, ',', '.'); ?></td>
                                        <td data-label="Pajak" class="text-end text-success fw-bold">Rp <?php echo number_format((float)$r['pajak'], 0, ',', '.'); ?></td>
                                        <td data-label="Total" class="text-end fw-bold">Rp <?php echo number_format((float)$r['total'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>

                <div class="tab-pane fade" id="tabProduk">
                    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Produk</th><th>Kategori</th><th class="text-center">Qty</th><th class="text-end">DPP</th><th class="text-end">Pajak</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                                <?php if (empty($prodRows)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada data pada periode ini.</td></tr>
                                <?php else: foreach ($prodRows as $r): ?>
                                    <tr>
                                        <td data-label="Produk"><strong><?php echo htmlspecialchars($r['nama_produk']); ?></strong> <small class="text-muted">(<?php echo htmlspecialchars($r['kode_produk']); ?>)</small></td>
                                        <td data-label="Kategori"><?php echo htmlspecialchars($r['kategori_nama']); ?></td>
                                        <td data-label="Qty" class="text-center"><?php echo number_format((float)$r['total_qty'], 0, ',', '.'); ?></td>
                                        <td data-label="DPP" class="text-end">Rp <?php echo number_format((float)$r['dpp'], 0, ',', '.'); ?></td>
                                        <td data-label="Pajak" class="text-end text-success fw-bold">Rp <?php echo number_format((float)$r['pajak'], 0, ',', '.'); ?></td>
                                        <td data-label="Total" class="text-end fw-bold">Rp <?php echo number_format((float)$r['total'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>

                <div class="tab-pane fade" id="tabKategori">
                    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light"><tr><th>Kategori</th><th class="text-center">Transaksi</th><th class="text-end">DPP</th><th class="text-end">Pajak</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                                <?php if (empty($catRows)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">Belum ada data pada periode ini.</td></tr>
                                <?php else: foreach ($catRows as $r): ?>
                                    <tr>
                                        <td data-label="Kategori"><strong><?php echo htmlspecialchars($r['kategori_nama']); ?></strong></td>
                                        <td data-label="Transaksi" class="text-center"><?php echo (int)$r['jml_trx']; ?></td>
                                        <td data-label="DPP" class="text-end">Rp <?php echo number_format((float)$r['dpp'], 0, ',', '.'); ?></td>
                                        <td data-label="Pajak" class="text-end text-success fw-bold">Rp <?php echo number_format((float)$r['pajak'], 0, ',', '.'); ?></td>
                                        <td data-label="Total" class="text-end fw-bold">Rp <?php echo number_format((float)$r['total'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div></div></div>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
</body>
</html>
