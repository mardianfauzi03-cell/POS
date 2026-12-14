<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } 
require_once dirname(__DIR__, 2) . '/config/db.php'; 
require_once dirname(__DIR__, 2) . '/helpers/price_calculator.php';
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';

// Ambil setting printer laporan STOK dari helper terpusat.
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? [];
$nama_toko_report = trim((string)($settings['nama_toko'] ?? 'POS Toko Beras'));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'stock');
$ukuran_kertas = $report_printer['paper_size'];

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Stok - POS Toko Beras</title>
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
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <!-- Filter Card -->
        <div class="filter-card">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Mulai</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Akhir</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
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
        $start_date = isset($_GET['start_date']) && $_GET['start_date'] !== '' ? $_GET['start_date'] : date('Y-m-d');
        $end_date = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : date('Y-m-d');
        $show_report = true;
        ?>

        <?php if ($show_report): ?>
        <?php
            if (!function_exists('getProductInitials')) {
                function getProductInitials($name) {
                    $name = trim(strip_tags((string)$name));
                    if (empty($name)) return 'Pr';
                    $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $name);
                    if (empty($clean)) return 'Pr';
                    $first = mb_substr($clean, 0, 1, 'UTF-8');
                    $second = mb_substr($clean, 1, 1, 'UTF-8');
                    return mb_strtoupper($first, 'UTF-8') . mb_strtolower($second, 'UTF-8');
                }
            }

            $has_active_column = false;
            $active_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
            if ($active_col && $active_col->num_rows > 0) {
                $has_active_column = true;
            }

            $has_kat_table = false;
            $checkKat = $conn->query("SHOW TABLES LIKE 'kategori'");
            if ($checkKat && $checkKat->num_rows > 0) {
                $has_kat_table = true;
            }

            $produk_satuan_map = [];
            $checkPs = $conn->query("SHOW TABLES LIKE 'produk_satuan'");
            $checkSat = $conn->query("SHOW TABLES LIKE 'satuan'");
            if ($checkPs && $checkPs->num_rows > 0 && $checkSat && $checkSat->num_rows > 0) {
                $colOverride = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
                $hasKonvOverride = ($colOverride && $colOverride->num_rows > 0);
                $konvExpr = $hasKonvOverride
                    ? "COALESCE(ps.konversi_override, s.konversi, 1)"
                    : "COALESCE(s.konversi, 1)";
                $psSql = "SELECT ps.produk_id, s.nama_satuan, {$konvExpr} AS konversi_aktif
                          FROM produk_satuan ps
                          JOIN satuan s ON ps.satuan_id = s.id
                          ORDER BY konversi_aktif DESC, s.nama_satuan ASC";
                $psRes = $conn->query($psSql);
                if ($psRes) {
                    while ($psRow = $psRes->fetch_assoc()) {
                        $pid = (int)($psRow['produk_id'] ?? 0);
                        if ($pid <= 0) continue;
                        if (!isset($produk_satuan_map[$pid])) {
                            $produk_satuan_map[$pid] = [];
                        }
                        $produk_satuan_map[$pid][] = [
                            'nama_satuan' => trim((string)($psRow['nama_satuan'] ?? '')),
                            'konversi' => (float)($psRow['konversi_aktif'] ?? 1)
                        ];
                    }
                }
            }

            if (!function_exists('formatMultisatuanStock')) {
                function formatMultisatuanStock($stokBase, $satuanDefault, $unitList) {
                    $fmtQty = function($val) {
                        $s = number_format((float)$val, 3, ',', '.');
                        if (strpos($s, ',') !== false) {
                            $s = rtrim(rtrim($s, '0'), ',');
                        }
                        return $s;
                    };

                    $baseUnit = trim((string)$satuanDefault);
                    if ($baseUnit === '') $baseUnit = 'pcs';
                    $effectiveBaseUnit = $baseUnit;

                    $largerUnits = [];
                    $seenKonv = [];
                    foreach ((array)$unitList as $u) {
                        $name = trim((string)($u['nama_satuan'] ?? ''));
                        $konv = (float)($u['konversi'] ?? 1);
                        if ($name === '' || $konv <= 0) continue;
                        if (abs($konv - 1.0) <= 0.0001) {
                            $effectiveBaseUnit = $name;
                            continue;
                        }
                        if ($konv > 1.0001) {
                            $kKey = number_format($konv, 4, '.', '');
                            if (!isset($seenKonv[$kKey])) {
                                $seenKonv[$kKey] = true;
                                $largerUnits[] = [
                                    'nama_satuan' => $name,
                                    'konversi' => $konv
                                ];
                            }
                        }
                    }

                    if (empty($largerUnits)) {
                        return [
                            'display' => $fmtQty($stokBase) . ' ' . $effectiveBaseUnit,
                            'sub' => '',
                            'base_unit' => $effectiveBaseUnit
                        ];
                    }

                    usort($largerUnits, function($a, $b) {
                        return $b['konversi'] <=> $a['konversi'];
                    });

                    $rem = (float)$stokBase;
                    if ($rem <= 0.0001) {
                        return [
                            'display' => $fmtQty($rem) . ' ' . $effectiveBaseUnit,
                            'sub' => '',
                            'base_unit' => $effectiveBaseUnit
                        ];
                    }

                    $parts = [];
                    $infoParts = [];
                    foreach ($largerUnits as $u) {
                        $konv = (float)$u['konversi'];
                        $uName = $u['nama_satuan'];
                        $infoParts[] = '1 ' . $uName . ' = ' . $fmtQty($konv) . ' ' . $effectiveBaseUnit;
                        if (($rem + 1e-6) >= $konv) {
                            $whole = (int)floor(($rem + 1e-6) / $konv);
                            if ($whole > 0) {
                                $parts[] = number_format($whole, 0, ',', '.') . ' ' . $uName;
                                $rem -= ($whole * $konv);
                                if ($rem < 0) $rem = 0.0;
                            }
                        }
                    }

                    if ($rem > 0.0001 || empty($parts)) {
                        $parts[] = $fmtQty($rem) . ' ' . $effectiveBaseUnit;
                    }

                    $display = implode(' ', $parts);
                    $sub = 'Total: ' . $fmtQty($stokBase) . ' ' . $effectiveBaseUnit;
                    if (!empty($infoParts)) {
                        $sub .= ' (' . implode(', ', $infoParts) . ')';
                    }

                    return [
                        'display' => $display,
                        'sub' => $sub,
                        'base_unit' => $effectiveBaseUnit
                    ];
                }
            }

            if ($has_kat_table) {
                $sql = "SELECT p.*, k.nama AS kategori_nama 
                        FROM produk p 
                        LEFT JOIN kategori k ON p.kategori_id = k.id";
                if ($has_active_column) {
                    $sql .= " WHERE p.is_active = 1";
                }
                $sql .= " ORDER BY p.nama";
            } else {
                $sql = "SELECT * FROM produk";
                if ($has_active_column) {
                    $sql .= " WHERE is_active = 1";
                }
                $sql .= " ORDER BY nama";
            }

            $result = $conn->query($sql);
            $stock_rows = [];
            $total_produk = 0;
            $total_stok = 0;
            $total_modal = 0;

            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $status = $row['stok'] > 10 ? 'Tersedia' : ($row['stok'] > 0 ? 'Sedikit' : 'Habis');
                    $price_per_kg = format_price_per_kg($row['harga_beli'], $row['nama']);
                    $jumlah_rupiah = (float)$row['stok'] * (float)$row['harga_beli'];
                    $potensi_omset = (float)$row['stok'] * (float)$row['harga_jual'];
                    $potensi_laba = $potensi_omset - $jumlah_rupiah;
                    $margin_unit = (float)$row['harga_jual'] - (float)$row['harga_beli'];
                    $margin_pct = ((float)$row['harga_beli'] > 0) ? round(($margin_unit / (float)$row['harga_beli']) * 100, 1) : 0;

                    $total_produk++;
                    $total_stok += (float)$row['stok'];
                    $total_modal += $jumlah_rupiah;

                    $pid = (int)($row['id'] ?? 0);
                    $satInfo = formatMultisatuanStock(
                        (float)$row['stok'],
                        $row['satuan_default'] ?? 'pcs',
                        $produk_satuan_map[$pid] ?? []
                    );

                    $row['status_stok'] = $status;
                    $row['price_per_kg'] = $price_per_kg;
                    $row['jumlah_rupiah'] = $jumlah_rupiah;
                    $row['potensi_omset'] = $potensi_omset;
                    $row['potensi_laba'] = $potensi_laba;
                    $row['margin_unit'] = $margin_unit;
                    $row['margin_pct'] = $margin_pct;
                    $row['stok_multisatuan'] = $satInfo['display'];
                    $row['stok_multisatuan_sub'] = $satInfo['sub'];
                    $row['satuan_dasar_efektif'] = $satInfo['base_unit'];
                    $stock_rows[] = $row;
                }
            }
        ?>

        <div class="stock-summary-grid mb-3">
            <div class="stock-summary-card">
                <div class="stock-summary-icon produk"><i class="fas fa-boxes"></i></div>
                <div class="stock-summary-value"><?php echo number_format($total_produk, 0, ',', '.'); ?></div>
                <div class="stock-summary-label">Total Produk</div>
            </div>
            <div class="stock-summary-card">
                <div class="stock-summary-icon stok"><i class="fas fa-cubes"></i></div>
                <div class="stock-summary-value"><?php echo rtrim(rtrim(number_format($total_stok, 3, ',', '.'), '0'), ','); ?></div>
                <div class="stock-summary-label">Total Stok</div>
            </div>
            <div class="stock-summary-card">
                <div class="stock-summary-icon total-modal"><i class="fas fa-coins"></i></div>
                <div class="stock-summary-value">Rp <?php echo number_format($total_modal, 0, ',', '.'); ?></div>
                <div class="stock-summary-label">Total Modal</div>
            </div>
        </div>

        <div class="no-print mb-3 d-flex flex-wrap gap-2 align-items-center">
            <button id="btn-print-stock-report" class="btn btn-secondary" type="button">
                <i class="fas fa-print me-2"></i> Cetak
            </button>
        </div>

        <?php
            $count_all = count($stock_rows);
            $count_tersedia = 0;
            $count_sedikit = 0;
            $count_habis = 0;
            foreach ($stock_rows as $sr) {
                $st = strtolower($sr['status_stok'] ?? '');
                if ($st === 'tersedia') $count_tersedia++;
                elseif ($st === 'sedikit') $count_sedikit++;
                elseif ($st === 'habis') $count_habis++;
            }
        ?>

        <!-- ======================================================== -->
        <!-- 1. TAMPILAN MOBILE: LIST DENGAN AVATAR & TANPA KODE BARANG -->
        <!-- ======================================================== -->
        <div class="mobile-stock-container hide-in-desktop hide-in-print mb-4">
            <!-- Toolbar Pencarian & Filter Mobile -->
            <div class="mobile-stock-toolbar">
                <div class="mobile-stock-search-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="mobileStockSearch" class="form-control" placeholder="Cari nama barang..." autocomplete="off" oninput="handleStockSearch(this.value)">
                    <button type="button" id="btnClearStockSearch" class="btn-clear-search" style="display:none;" title="Hapus pencarian" onclick="clearStockSearch()">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="mobile-filter-pills" id="mobileStockPills">
                    <button type="button" class="mobile-pill active" data-filter="all" onclick="handleStockFilter('all', this)">Semua item <span class="badge-count"><?php echo $count_all; ?></span></button>
                    <button type="button" class="mobile-pill" data-filter="tersedia" onclick="handleStockFilter('tersedia', this)">Tersedia <span class="badge-count"><?php echo $count_tersedia; ?></span></button>
                    <button type="button" class="mobile-pill" data-filter="sedikit" onclick="handleStockFilter('sedikit', this)">Sedikit <span class="badge-count"><?php echo $count_sedikit; ?></span></button>
                    <button type="button" class="mobile-pill" data-filter="habis" onclick="handleStockFilter('habis', this)">Habis <span class="badge-count"><?php echo $count_habis; ?></span></button>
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
                    <div style="font-size: 0.85rem; font-weight: 600;">Total Produk: <?php echo $total_produk; ?></div>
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
                    <tbody>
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
                                onclick="openStockDetailModal(this)">
                                <td class="hide-in-print col-kode"><?php echo htmlspecialchars($row['kode']); ?></td>
                                <td class="col-nama">
                                    <div class="prod-card-header-inner">
                                        <div class="stock-prod-title fw-semibold"><?php echo htmlspecialchars($row['nama']); ?></div>
                                        <?php if (!empty($row['price_per_kg'])): ?>
                                            <small class="stock-desktop-perkg" style="font-style: italic; color: #666;">(<?php echo htmlspecialchars($row['price_per_kg']); ?>)</small>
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
                                <span class="total-stok-val fw-bold"><?php echo rtrim(rtrim(number_format($total_stok, 3, ',', '.'), '0'), ','); ?></span>
                            </th>
                            <th class="col-jumlah text-end">
                                <span class="total-modal-val fw-bold text-success">Rp <?php echo number_format($total_modal, 0, ',', '.'); ?></span>
                            </th>
                            <th class="hide-in-print col-status"></th>
                        </tr>
                    </tfoot>
                </table>
                </div>
            </div>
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
    <script src="../../assets/js/modules/reports/stock-report.js?v=<?php echo time(); ?>"></script>
</body>
</html>