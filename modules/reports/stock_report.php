<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
require_once dirname(__DIR__, 2) . '/helpers/price_calculator.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'stock_report');
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once __DIR__ . '/stock_report_api.php';

// Ambil setting printer laporan STOK dari helper terpusat (scoped to tenant & store).
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'stock');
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
    <title>Laporan Stok - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/stock-report.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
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
            <h2>Laporan Stok</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <?php
        $initialQ = trim((string)($_GET['q'] ?? ''));
        $initialKat = isset($_GET['kategori_filter']) && $_GET['kategori_filter'] !== '' ? max(0, intval($_GET['kategori_filter'])) : 0;
        $initialStatus = strtolower(trim((string)($_GET['status_filter'] ?? 'all')));
        if (!in_array($initialStatus, ['all', 'tersedia', 'sedikit', 'habis'], true)) $initialStatus = 'all';
        $initialSort = strtolower(trim((string)($_GET['sort'] ?? 'nama_asc')));
        $initialPerPage = intval($_GET['per_page'] ?? 25);
        if (!in_array($initialPerPage, [25, 50, 100], true)) $initialPerPage = 25;

        $categories_list = [];
        $checkKatTbl = $conn->query("SHOW TABLES LIKE 'kategori'");
        if ($checkKatTbl && $checkKatTbl->num_rows > 0) {
            $katRes = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = $repTid AND store_id = $repSid ORDER BY nama ASC");
            if ($katRes) {
                while ($kRow = $katRes->fetch_assoc()) {
                    $categories_list[] = $kRow;
                }
            }
        }

        $initialStockData = queryStockReportData($conn, [
            'q' => $initialQ,
            'kategori_filter' => $initialKat,
            'status_filter' => $initialStatus,
            'sort' => $initialSort,
            'per_page' => $initialPerPage,
            'page' => max(1, intval($_GET['page'] ?? 1)),
            'mode' => 'paged'
        ]);
        $stock_rows = $initialStockData['items'];
        $summary = $initialStockData['summary'];
        $pagination = $initialStockData['pagination'];

        $total_produk = $summary['total_produk'];
        $total_stok = $summary['total_stok'];
        $total_modal = $summary['total_modal'];
        $count_all = $summary['count_all'];
        $count_tersedia = $summary['count_tersedia'];
        $count_sedikit = $summary['count_sedikit'];
        $count_habis = $summary['count_habis'];
        $show_report = true;
        ?>

        <!-- Filter Card (Desktop & Tablet/Mobile Unified Controls) -->
        <div class="filter-card no-print">
            <form id="stockReportFilterForm" method="GET" action="">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-4 col-lg-3">
                        <label class="form-label small fw-semibold mb-1">Cari Produk</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" class="form-control" id="desktopStockSearch" name="q" placeholder="Nama, kode, atau barcode..." value="<?php echo htmlspecialchars($initialQ); ?>" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary" id="btnClearDesktopSearch" style="<?php echo $initialQ !== '' ? '' : 'display:none;'; ?>" title="Hapus"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold mb-1">Kategori</label>
                        <select class="form-select form-select-sm" id="stockCategoryFilter" name="kategori_filter">
                            <option value="0">Semua Kategori</option>
                            <?php foreach ($categories_list as $cat): ?>
                                <option value="<?php echo (int)$cat['id']; ?>" <?php echo $initialKat === (int)$cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['nama']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold mb-1">Status Stok</label>
                        <select class="form-select form-select-sm" id="stockStatusFilter" name="status_filter">
                            <option value="all" <?php echo $initialStatus === 'all' ? 'selected' : ''; ?>>Semua Status</option>
                            <option value="tersedia" <?php echo $initialStatus === 'tersedia' ? 'selected' : ''; ?>>Tersedia</option>
                            <option value="sedikit" <?php echo $initialStatus === 'sedikit' ? 'selected' : ''; ?>>Sedikit</option>
                            <option value="habis" <?php echo $initialStatus === 'habis' ? 'selected' : ''; ?>>Habis</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold mb-1">Urutkan</label>
                        <select class="form-select form-select-sm" id="stockSortFilter" name="sort">
                            <option value="nama_asc" <?php echo $initialSort === 'nama_asc' ? 'selected' : ''; ?>>Nama (A - Z)</option>
                            <option value="nama_desc" <?php echo $initialSort === 'nama_desc' ? 'selected' : ''; ?>>Nama (Z - A)</option>
                            <option value="stok_asc" <?php echo $initialSort === 'stok_asc' ? 'selected' : ''; ?>>Stok Terendah</option>
                            <option value="stok_desc" <?php echo $initialSort === 'stok_desc' ? 'selected' : ''; ?>>Stok Tertinggi</option>
                            <option value="kategori_asc" <?php echo $initialSort === 'kategori_asc' ? 'selected' : ''; ?>>Kategori</option>
                            <option value="nilai_desc" <?php echo $initialSort === 'nilai_desc' ? 'selected' : ''; ?>>Nilai Modal Tertinggi</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 col-lg-1">
                        <label class="form-label small fw-semibold mb-1">Per Hal</label>
                        <select class="form-select form-select-sm" id="stockPerPageFilter" name="per_page">
                            <option value="25" <?php echo $initialPerPage === 25 ? 'selected' : ''; ?>>25</option>
                            <option value="50" <?php echo $initialPerPage === 50 ? 'selected' : ''; ?>>50</option>
                            <option value="100" <?php echo $initialPerPage === 100 ? 'selected' : ''; ?>>100</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-lg-2 d-flex gap-2">
                        <button type="button" id="btnResetStockFilter" class="btn btn-sm btn-outline-secondary w-100">
                            <i class="fas fa-redo me-1"></i> Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($show_report): ?>

        <div class="stock-summary-grid mb-3">
            <div class="stock-summary-card">
                <div class="stock-summary-icon produk"><i class="fas fa-boxes"></i></div>
                <div class="stock-summary-value" id="summaryTotalProduk"><?php echo number_format($total_produk, 0, ',', '.'); ?></div>
                <div class="stock-summary-label">Total Produk</div>
            </div>
            <div class="stock-summary-card">
                <div class="stock-summary-icon stok"><i class="fas fa-cubes"></i></div>
                <div class="stock-summary-value" id="summaryTotalStok"><?php echo rtrim(rtrim(number_format($total_stok, 3, ',', '.'), '0'), ','); ?></div>
                <div class="stock-summary-label">Total Stok</div>
            </div>
            <div class="stock-summary-card">
                <div class="stock-summary-icon total-modal"><i class="fas fa-coins"></i></div>
                <div class="stock-summary-value" id="summaryTotalModal">Rp <?php echo number_format($total_modal, 0, ',', '.'); ?></div>
                <div class="stock-summary-label">Total Modal</div>
            </div>
        </div>

        <div class="no-print mb-3 d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button id="btn-print-stock-report" class="btn btn-secondary btn-sm" type="button">
                    <i class="fas fa-print me-1"></i> Cetak Semua
                </button>
                <button id="btn-export-stock-excel" class="btn btn-success btn-sm" type="button">
                    <i class="fas fa-file-excel me-1"></i> Export Excel
                </button>
            </div>
            <div class="small text-muted" id="stockResultMeta">
                Menampilkan halaman <?php echo (int)$pagination['page']; ?> dari <?php echo (int)$pagination['total_pages']; ?> (<?php echo number_format((int)$pagination['total_items'], 0, ',', '.'); ?> produk)
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- 1. TAMPILAN MOBILE: LIST DENGAN AVATAR & TANPA KODE BARANG -->
        <!-- ======================================================== -->
        <div class="mobile-stock-container hide-in-desktop hide-in-print mb-4">
            <!-- Toolbar Pencarian & Filter Mobile -->
            <div class="mobile-stock-toolbar">
                <div class="mobile-stock-search-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="mobileStockSearch" class="form-control" placeholder="Cari nama, kode, atau barcode..." autocomplete="off" value="<?php echo htmlspecialchars($initialQ); ?>">
                    <button type="button" id="btnClearStockSearch" class="btn-clear-search" style="<?php echo $initialQ !== '' ? 'display:block;' : 'display:none;'; ?>" title="Hapus pencarian">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="mobile-filter-pills" id="mobileStockPills">
                    <button type="button" class="mobile-pill <?php echo $initialStatus === 'all' ? 'active' : ''; ?>" data-filter="all">Semua item <span class="badge-count" id="pillCountAll"><?php echo $count_all; ?></span></button>
                    <button type="button" class="mobile-pill <?php echo $initialStatus === 'tersedia' ? 'active' : ''; ?>" data-filter="tersedia">Tersedia <span class="badge-count" id="pillCountTersedia"><?php echo $count_tersedia; ?></span></button>
                    <button type="button" class="mobile-pill <?php echo $initialStatus === 'sedikit' ? 'active' : ''; ?>" data-filter="sedikit">Sedikit <span class="badge-count" id="pillCountSedikit"><?php echo $count_sedikit; ?></span></button>
                    <button type="button" class="mobile-pill <?php echo $initialStatus === 'habis' ? 'active' : ''; ?>" data-filter="habis">Habis <span class="badge-count" id="pillCountHabis"><?php echo $count_habis; ?></span></button>
                </div>
            </div>

            <!-- List Item Mobile (Identik dengan Tampilan Produk POS) -->
            <div class="mobile-stock-list" id="mobileStockList">
                <?php if (!empty($stock_rows)): ?>
                    <?php foreach ($stock_rows as $row): 
                        $status_slug = strtolower($row['status_stok']);
                        $initials = getProductInitials($row['nama']);
                        $stokVal = (float)$row['stok'];
                        $stock_class = '';
                        if ($stokVal <= 0) {
                            $stock_class = 'stock-empty';
                        } elseif ($stokVal <= 10) {
                            $stock_class = 'stock-warning';
                        }
                    ?>
                    <div class="mobile-prod-item"
                         data-id="<?php echo $row['id'] ?? ''; ?>"
                         data-nama="<?php echo htmlspecialchars($row['nama']); ?>"
                         data-kode="<?php echo htmlspecialchars($row['kode']); ?>"
                         data-barcode="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>"
                         data-kategori="<?php echo htmlspecialchars($row['kategori_nama'] ?? '-'); ?>"
                         data-satuan="<?php echo htmlspecialchars($row['satuan_dasar_efektif'] ?? $row['satuan_default'] ?? 'pcs'); ?>"
                         data-harga-beli="<?php echo $row['harga_beli']; ?>"
                         data-harga-jual="<?php echo $row['harga_jual']; ?>"
                         data-stok="<?php echo $row['stok']; ?>"
                         data-stok-multisatuan="<?php echo htmlspecialchars($row['stok_multisatuan'] ?? ''); ?>"
                         data-stok-multisatuan-sub="<?php echo htmlspecialchars($row['stok_multisatuan_sub'] ?? ''); ?>"
                         data-jumlah-rupiah="<?php echo $row['jumlah_rupiah']; ?>"
                         data-potensi-omset="<?php echo $row['potensi_omset']; ?>"
                         data-potensi-laba="<?php echo $row['potensi_laba']; ?>"
                         data-margin-unit="<?php echo $row['margin_unit']; ?>"
                         data-margin-pct="<?php echo $row['margin_pct']; ?>"
                         data-status="<?php echo $status_slug; ?>"
                         data-status-label="<?php echo $row['status_stok']; ?>"
                         data-price-per-kg="<?php echo htmlspecialchars($row['price_per_kg'] ?? ''); ?>"
                         onclick="openStockDetailModal(this)">
                        <div class="prod-avatar"><?php echo htmlspecialchars($initials); ?></div>
                        <div class="prod-info">
                            <div class="prod-title"><?php echo htmlspecialchars($row['nama']); ?></div>
                            <!-- Kode barang disembunyikan agar rapi seperti permintaan pengguna -->
                            <div class="badge-hrg-dasar">Hrg Dasar Rp <?php echo number_format((float)$row['harga_beli'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="prod-meta-right">
                            <div class="prod-stock <?php echo $stock_class; ?>"><?php echo rtrim(rtrim(number_format((float)$row['stok'], 3, ',', '.'), '0'), ','); ?></div>
                            <div class="prod-price">Rp <?php echo number_format((float)$row['harga_jual'], 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="mobile-empty-state" id="mobileStockEmptyState" style="<?php echo empty($stock_rows) ? 'display:block;' : 'display:none;'; ?>">
                    <i class="fas fa-box-open"></i>
                    <h6>Tidak ada produk ditemukan</h6>
                    <p class="small text-muted">Coba ubah kata kunci pencarian atau filter status stok.</p>
                </div>
            </div>
            <div id="mobileStockPagination" class="stock-pagination-bar mt-3"></div>
        </div>

        <!-- ======================================================== -->
        <!-- 2. TAMPILAN DESKTOP & PRINT: TABEL STANDAR LENGKAP        -->
        <!-- ======================================================== -->
        <div class="desktop-stock-table hide-in-mobile">
            <div class="print-container">
                <?php if (!empty($settings['logo_toko'])): ?>
                    <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
                <?php endif; ?>
                <h2>Laporan Stok Produk</h2>
                <div style="text-align: center; margin-bottom: 12px;">
                    <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                    <?php if ($alamat_toko_report !== ''): ?>
                        <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                    <?php endif; ?>
                </div>
                <div style="text-align: center; margin-bottom: 8px;">
                    <div style="font-size: 0.85rem; font-weight: 600;">Total Produk: <span id="desktopTotalProdukText"><?php echo number_format($total_produk, 0, ',', '.'); ?></span></div>
                </div>
                <div class="table-scroll-container stock-table-container">
                    <table class="table table-striped table-hover stock-card-table">
                    <thead>
                        <tr>
                            <th class="hide-in-print col-kode">Kode</th>
                            <th class="col-nama">Nama Produk</th>
                            <th class="col-harga-beli" style="text-align: right;">Harga Beli</th>
                            <th class="col-harga-jual" style="text-align: right;">Harga Jual</th>
                            <th class="col-stok" style="text-align: center;">Stok</th>
                            <th class="col-jumlah" style="text-align: right;">Jumlah (Rp)</th>
                            <th class="hide-in-print col-status">Status</th>
                        </tr>
                    </thead>
                    <tbody id="desktopStockTbody">
                        <?php foreach ($stock_rows as $row): 
                            $status_slug = strtolower($row['status_stok']);
                        ?>
                            <tr class="stock-item-row"
                                style="cursor: pointer;"
                                data-id="<?php echo $row['id'] ?? ''; ?>"
                                data-nama="<?php echo htmlspecialchars($row['nama']); ?>"
                                data-kode="<?php echo htmlspecialchars($row['kode']); ?>"
                                data-barcode="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>"
                                data-kategori="<?php echo htmlspecialchars($row['kategori_nama'] ?? '-'); ?>"
                                data-satuan="<?php echo htmlspecialchars($row['satuan_dasar_efektif'] ?? $row['satuan_default'] ?? 'pcs'); ?>"
                                data-harga-beli="<?php echo $row['harga_beli']; ?>"
                                data-harga-jual="<?php echo $row['harga_jual']; ?>"
                                data-stok="<?php echo $row['stok']; ?>"
                                data-stok-multisatuan="<?php echo htmlspecialchars($row['stok_multisatuan'] ?? ''); ?>"
                                data-stok-multisatuan-sub="<?php echo htmlspecialchars($row['stok_multisatuan_sub'] ?? ''); ?>"
                                data-jumlah-rupiah="<?php echo $row['jumlah_rupiah']; ?>"
                                data-potensi-omset="<?php echo $row['potensi_omset']; ?>"
                                data-potensi-laba="<?php echo $row['potensi_laba']; ?>"
                                data-margin-unit="<?php echo $row['margin_unit']; ?>"
                                data-margin-pct="<?php echo $row['margin_pct']; ?>"
                                data-status="<?php echo $status_slug; ?>"
                                data-status-label="<?php echo $row['status_stok']; ?>"
                                data-price-per-kg="<?php echo htmlspecialchars($row['price_per_kg'] ?? ''); ?>"
                                data-expiry-batches="<?php echo htmlspecialchars(json_encode($row['expiry_batches'] ?? [])); ?>"
                                onclick="openStockDetailModal(this)">
                                <td class="hide-in-print col-kode"><?php echo htmlspecialchars($row['kode']); ?></td>
                                <td class="col-nama">
                                    <div class="prod-card-header-inner">
                                        <div class="stock-prod-title fw-semibold"><?php echo htmlspecialchars($row['nama']); ?></div>
                                        <?php if (!empty($row['price_per_kg'])): ?>
                                            <small class="stock-desktop-perkg" style="font-style: italic; color: #666;">(<?php echo htmlspecialchars($row['price_per_kg']); ?>)</small>
                                        <?php endif; ?>
                                        <?php if (!empty($row['expiry_nearest_date'])):
                                            $edBadge = ($row['expiry_status_slug'] === 'expired') ? 'bg-danger' : (($row['expiry_status_slug'] === 'near_expiry') ? 'bg-warning text-dark' : 'bg-light text-muted border');
                                        ?>
                                            <div class="mt-1"><span class="badge <?php echo $edBadge; ?>" style="font-size: 10px;">ED: <?php echo date('d/m/Y', strtotime($row['expiry_nearest_date'])); ?> (<?php echo htmlspecialchars($row['expiry_status_label']); ?>)</span></div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="col-harga-beli text-end">
                                    <span class="val-beli">Rp <?php echo number_format((float)$row['harga_beli'], 0, ',', '.'); ?></span>
                                </td>
                                <td class="col-harga-jual text-end">
                                    <span class="val-jual fw-semibold text-primary">Rp <?php echo number_format((float)$row['harga_jual'], 0, ',', '.'); ?></span>
                                </td>
                                <td class="col-stok text-center">
                                    <span class="badge-stok-<?php echo $status_slug; ?> fw-bold">
                                        <?php echo rtrim(rtrim(number_format((float)$row['stok'], 3, ',', '.'), '0'), ','); ?>
                                    </span>
                                </td>
                                <td class="col-jumlah text-end">
                                    <span class="val-jumlah">Rp <?php echo number_format((float)$row['jumlah_rupiah'], 0, ',', '.'); ?></span>
                                </td>
                                <td class="hide-in-print col-status">
                                    <span class="stock-badge-status badge-status-<?php echo $status_slug; ?>">
                                        <?php echo $row['status_stok']; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="stock-total-row">
                            <th class="hide-in-print col-kode"></th>
                            <th class="col-nama">Total Keseluruhan</th>
                            <th class="col-harga-beli"></th>
                            <th class="col-harga-jual"></th>
                            <th class="col-stok text-center">
                                <span class="total-stok-val fw-bold" id="desktopTotalStokVal"><?php echo rtrim(rtrim(number_format($total_stok, 3, ',', '.'), '0'), ','); ?></span>
                            </th>
                            <th class="col-jumlah text-end">
                                <span class="total-modal-val fw-bold text-success" id="desktopTotalModalVal">Rp <?php echo number_format($total_modal, 0, ',', '.'); ?></span>
                            </th>
                            <th class="hide-in-print col-status"></th>
                        </tr>
                    </tfoot>
                </table>
                </div>
            </div>
            <div id="desktopStockPagination" class="stock-pagination-bar no-print mt-3"></div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL DETAIL LENGKAP PRODUK STOK (BOTTOM SHEET / DIALOG)  -->
        <!-- ======================================================== -->
        <div class="modal fade stock-detail-sheet" id="modalStockDetail" tabindex="-1" aria-labelledby="modalStockDetailLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content font-aria-readable shadow-lg border-0">
                    <div class="sheet-handle-bar hide-in-desktop"></div>
                    <div class="modal-header border-bottom px-3 py-3 align-items-center">
                        <div class="d-flex align-items-center gap-3 w-100 min-w-0">
                            <div class="prod-avatar" id="stockModalAvatar" style="width: 48px; height: 48px; min-width: 48px; font-size: 17px;">PR</div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <span class="stock-badge-status" id="stockModalStatusBadge">Tersedia</span>
                                    <span class="badge bg-light text-muted border" id="stockModalSatuan">Satuan: pcs</span>
                                </div>
                                <h6 class="modal-title fw-bold text-dark text-truncate mb-0" id="stockModalTitle">Nama Produk</h6>
                            </div>
                        </div>
                        <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    
                    <div class="modal-body p-3">
                        <!-- Identitas & Kode Barang (Muncul Lengkap Ketika Detail Diklik) -->
                        <div class="stock-modal-card mb-3">
                            <div class="stock-modal-card-title">
                                <i class="fas fa-barcode text-primary me-2"></i> Identitas & Kode Barang
                            </div>
                            <div class="stock-modal-grid">
                                <div class="stock-modal-field">
                                    <span class="field-label">Kode Barang</span>
                                    <span class="field-value fw-bold text-dark" id="stockModalKode">-</span>
                                </div>
                                <div class="stock-modal-field">
                                    <span class="field-label">Barcode Fisik</span>
                                    <span class="field-value" id="stockModalBarcode">-</span>
                                </div>
                                <div class="stock-modal-field">
                                    <span class="field-label">Kategori</span>
                                    <span class="field-value" id="stockModalKategori">-</span>
                                </div>
                                <div class="stock-modal-field">
                                    <span class="field-label">Info Konversi / Kg</span>
                                    <span class="field-value text-primary" id="stockModalPerKg">-</span>
                                </div>
                            </div>
                        </div>

                        <!-- Stok & Harga Satuan -->
                        <div class="stock-modal-card mb-3">
                            <div class="stock-modal-card-title">
                                <i class="fas fa-cubes text-success me-2"></i> Stok & Harga Satuan
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <div class="stat-highlight-box bg-stock">
                                        <div class="stat-highlight-label">Sisa Stok Fisik</div>
                                        <div class="stat-highlight-value text-success" id="stockModalStok">0</div>
                                        <div class="text-muted mt-1" id="stockModalStokSub" style="display: none; font-size: 11px; line-height: 1.25;"></div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-highlight-box bg-price">
                                        <div class="stat-highlight-label">Harga Jual Satuan</div>
                                        <div class="stat-highlight-value text-primary" id="stockModalHargaJual">Rp 0</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-highlight-box bg-cost">
                                        <div class="stat-highlight-label">Harga Beli (Modal)</div>
                                        <div class="stat-highlight-value text-secondary" id="stockModalHargaBeli">Rp 0</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-highlight-box bg-margin">
                                        <div class="stat-highlight-label">Margin Keuntungan</div>
                                        <div class="stat-highlight-value text-indigo" id="stockModalMargin">Rp 0 (0%)</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Total Akumulasi Nilai Aset Stok -->
                        <div class="stock-modal-card">
                            <div class="stock-modal-card-title">
                                <i class="fas fa-coins text-warning me-2"></i> Akumulasi Nilai Aset Stok
                            </div>
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                    <span class="text-muted small">Total Modal Aset (Stok × Hrg Beli)</span>
                                    <span class="fw-bold text-dark fs-6" id="stockModalTotalModal">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                    <span class="text-muted small">Potensi Penjualan (Stok × Hrg Jual)</span>
                                    <span class="fw-bold text-primary fs-6" id="stockModalPotensiOmset">Rp 0</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="text-muted small">Potensi Total Laba</span>
                                    <span class="fw-bold text-success fs-6" id="stockModalPotensiLaba">Rp 0</span>
                                </div>
                            </div>
                        </div>

                        <!-- Info Batch Kedaluwarsa (Multi-Batch) -->
                        <div class="stock-modal-card mt-2" id="stockModalExpirySection" style="display:none;">
                            <div class="stock-modal-card-title">
                                <i class="fas fa-calendar-times text-danger me-2"></i> Batch Kedaluwarsa (Expiry)
                            </div>
                            <div id="stockModalExpiryList" class="small"></div>
                        </div>
                    </div>

                    <div class="modal-footer p-2 border-top">
                        <button type="button" class="btn btn-secondary w-100 py-2 fw-semibold" data-bs-dismiss="modal">
                            <i class="fas fa-check me-1"></i> Tutup
                        </button>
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

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
    <script id="stock-report-print-config" type="application/json"><?php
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
    <script src="../../assets/vendor/xlsx/xlsx.min.js"></script>
    <script>
        window.POS_STOCK_STATE = <?php echo json_encode([
            'q' => $initialQ,
            'kategori_filter' => $initialKat,
            'status_filter' => $initialStatus,
            'sort' => $initialSort,
            'per_page' => (int)$initialPerPage,
            'page' => (int)($pagination['page'] ?? 1),
            'total_pages' => (int)($pagination['total_pages'] ?? 1),
            'total_items' => (int)($pagination['total_items'] ?? 0)
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="../../assets/js/modules/reports/stock-report.js?v=<?php echo time(); ?>"></script>
</body>
</html>