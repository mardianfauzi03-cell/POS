<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'laporan_pengiriman'
enforceMenuAccess($conn, 'laporan_pengiriman');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';

// Filter parameters
$filter_type = $_GET['type'] ?? 'all'; // all, po, pengiriman
$filter_status = $_GET['status'] ?? '';
$filter_tanggal_dari = $_GET['tanggal_dari'] ?? date('Y-m-d', strtotime('-30 days'));
$filter_tanggal_sampai = $_GET['tanggal_sampai'] ?? date('Y-m-d');

function format_rupiah_id($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function format_item_count_label($value) {
    return intval($value) . ' item';
}

// Get data untuk tab PO
$po_data = [];
if ($filter_type === 'all' || $filter_type === 'po') {
    $po_query = "SELECT p.*, pm.nama as nama_supplier, 
                        COUNT(pd.id) as jumlah_item
                 FROM po_barang p
                 LEFT JOIN pemasok pm ON p.supplier_id = pm.id AND pm.tenant_id = p.tenant_id AND pm.store_id = p.store_id
                 LEFT JOIN po_barang_detail pd ON p.id = pd.po_id
                 WHERE p.tenant_id = ? AND p.store_id = ? AND DATE(p.tanggal_po) BETWEEN ? AND ?";
    
    if ($filter_status) {
        $po_query .= " AND p.status = ?";
    }
    
    $po_query .= " GROUP BY p.id ORDER BY p.tanggal_po DESC";
    
    if ($filter_status) {
        $stmt = $conn->prepare($po_query);
        $stmt->bind_param("iisss", $tenantId, $storeId, $filter_tanggal_dari, $filter_tanggal_sampai, $filter_status);
    } else {
        $stmt = $conn->prepare($po_query);
        $stmt->bind_param("iiss", $tenantId, $storeId, $filter_tanggal_dari, $filter_tanggal_sampai);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $po_data[] = $row;
    }
}

// Get data untuk tab PENGIRIMAN
$pengiriman_data = [];
if ($filter_type === 'all' || $filter_type === 'pengiriman') {
    $has_pgr_price_ship = false;
    try {
        $chk_lps = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko LIKE 'metode_harga'");
        $has_pgr_price_ship = ($chk_lps && $chk_lps->num_rows > 0);
    } catch (Throwable $e) {}
    $lps_cols = $has_pgr_price_ship
        ? "COALESCE(NULLIF(p.metode_harga, ''), 'harga_modal') as metode_harga, COALESCE(p.ongkos_kirim, 0) as ongkos_kirim, (COALESCE(SUM(pd.subtotal), 0) + COALESCE(p.ongkos_kirim, 0)) as total_nominal"
        : "'harga_modal' as metode_harga, 0 as ongkos_kirim, COALESCE(SUM(pd.subtotal), 0) as total_nominal";

    $pengiriman_query = "SELECT p.*, 
                                COUNT(pd.id) as jumlah_item,
                                COALESCE(SUM(pd.subtotal), 0) as total_barang,
                                {$lps_cols}
                         FROM pengiriman_antar_toko p
                         LEFT JOIN pengiriman_antar_toko_detail pd ON p.id = pd.pengiriman_id
                         WHERE p.tenant_id = ? AND (p.store_id = ? OR p.source_store_id = ? OR p.target_store_id = ?) AND DATE(p.tanggal_pengiriman) BETWEEN ? AND ?";
    
    if ($filter_status) {
        $pengiriman_query .= " AND p.status = ?";
    }
    
    $pengiriman_query .= " GROUP BY p.id ORDER BY p.tanggal_pengiriman DESC";
    
    if ($filter_status) {
        $stmt = $conn->prepare($pengiriman_query);
        $stmt->bind_param("iiiisss", $tenantId, $storeId, $storeId, $storeId, $filter_tanggal_dari, $filter_tanggal_sampai, $filter_status);
    } else {
        $stmt = $conn->prepare($pengiriman_query);
        $stmt->bind_param("iiiiss", $tenantId, $storeId, $storeId, $storeId, $filter_tanggal_dari, $filter_tanggal_sampai);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $pengiriman_data[] = $row;
    }
}

// Summary statistics
$po_summary = ['total_po' => 0, 'total_nominal' => 0, 'status_counts' => []];
$pengiriman_summary = ['total_pengiriman' => 0, 'total_nominal' => 0, 'status_counts' => []];

if (!empty($po_data)) {
    $po_summary['total_po'] = count($po_data);
    $po_summary['total_nominal'] = array_sum(array_column($po_data, 'total_harga'));
    
    foreach ($po_data as $po) {
        $status = $po['status'];
        $po_summary['status_counts'][$status] = ($po_summary['status_counts'][$status] ?? 0) + 1;
    }
}

if (!empty($pengiriman_data)) {
    $pengiriman_summary['total_pengiriman'] = count($pengiriman_data);
    $pengiriman_summary['total_nominal'] = array_sum(array_column($pengiriman_data, 'total_nominal'));
    
    foreach ($pengiriman_data as $pengiriman) {
        $status = $pengiriman['status'];
        $pengiriman_summary['status_counts'][$status] = ($pengiriman_summary['status_counts'][$status] ?? 0) + 1;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Pengiriman - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <link href="assets/css/sticky-header-scroll-body.css?v=20261226" rel="stylesheet">
    <link href="assets/css/modules/mobile-crud-list.css" rel="stylesheet">
    <link href="assets/css/modules/mobile-pos-txn.css" rel="stylesheet">
    <style>
        .summary-card {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #007bff;
            margin-bottom: 15px;
        }
        .summary-card.po-card { border-left-color: #0066cc; }
        .summary-card.pengiriman-card { border-left-color: #28a745; }
        .summary-card h5 {
            margin: 0;
            font-size: 0.9rem;
            color: #666;
        }
        .summary-card .value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #333;
            margin-top: 5px;
        }
        .table-report {
            font-size: 0.9rem;
        }
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-draft { background: #e2e3e5; color: #383d41; }
        .status-sent { background: #cce5ff; color: #004085; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-received { background: #d1ecf1; color: #0c5460; }
        .status-dikirim { background: #cce5ff; color: #004085; }
        .status-diterima { background: #d4edda; color: #155724; }
        .status-dibatalkan { background: #f8d7da; color: #721c24; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar mb-3 sticky-top">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h3 class="h5 mb-0 text-truncate">📊 Laporan Pengiriman</h3>
            </div>
            <div class="top-info d-none d-md-flex align-items-center">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>

        <!-- Content -->
        <div class="container-fluid px-2 px-md-4">
            <!-- Filter Section -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label for="tanggal_dari" class="form-label">Dari Tanggal</label>
                            <input type="date" class="form-control" id="tanggal_dari" name="tanggal_dari" value="<?php echo $filter_tanggal_dari; ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="tanggal_sampai" class="form-label">Sampai Tanggal</label>
                            <input type="date" class="form-control" id="tanggal_sampai" name="tanggal_sampai" value="<?php echo $filter_tanggal_sampai; ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="type" class="form-label">Tipe Laporan</label>
                            <select class="form-select" id="type" name="type">
                                <option value="all" <?php echo $filter_type === 'all' ? 'selected' : ''; ?>>Semua</option>
                                <option value="po" <?php echo $filter_type === 'po' ? 'selected' : ''; ?>>PO BARANG</option>
                                <option value="pengiriman" <?php echo $filter_type === 'pengiriman' ? 'selected' : ''; ?>>PENGIRIMAN ANTAR TOKO</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-filter"></i> Tampilkan
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="window.print()">
                                <i class="fas fa-print"></i> Cetak
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Summary Section -->
            <?php if ($filter_type === 'all' || $filter_type === 'po'): ?>
            <div class="row g-2 g-md-3 mb-3 mb-md-4">
                <div class="col-5 col-md-4">
                    <div class="summary-card po-card h-100 mb-0">
                        <h5>Total PO</h5>
                        <div class="value"><?php echo $po_summary['total_po']; ?></div>
                    </div>
                </div>
                <div class="col-7 col-md-4">
                    <div class="summary-card po-card h-100 mb-0">
                        <h5>Total Nominal PO</h5>
                        <div class="value" style="font-size: clamp(1.05rem, 3.8vw, 1.5rem);"><?php echo format_rupiah_id($po_summary['total_nominal']); ?></div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="summary-card po-card h-100 mb-0">
                        <h5>Status Breakdown</h5>
                        <div class="d-flex flex-wrap gap-2 mt-1" style="font-size: 0.85rem;">
                            <?php foreach ($po_summary['status_counts'] as $status => $count): ?>
                                <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($status); ?>: <strong><?php echo $count; ?></strong></span>
                            <?php endforeach; ?>
                            <?php if (empty($po_summary['status_counts'])): ?><span class="text-muted">-</span><?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($filter_type === 'all' || $filter_type === 'pengiriman'): ?>
            <div class="row g-2 g-md-3 mb-3 mb-md-4">
                <div class="col-5 col-md-4">
                    <div class="summary-card pengiriman-card h-100 mb-0">
                        <h5>Total Pengiriman</h5>
                        <div class="value"><?php echo $pengiriman_summary['total_pengiriman']; ?></div>
                    </div>
                </div>
                <div class="col-7 col-md-4">
                    <div class="summary-card pengiriman-card h-100 mb-0">
                        <h5>Total Nominal Pengiriman</h5>
                        <div class="value" style="font-size: clamp(1.05rem, 3.8vw, 1.5rem);"><?php echo format_rupiah_id($pengiriman_summary['total_nominal']); ?></div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="summary-card pengiriman-card h-100 mb-0">
                        <h5>Status Breakdown</h5>
                        <div class="d-flex flex-wrap gap-2 mt-1" style="font-size: 0.85rem;">
                            <?php foreach ($pengiriman_summary['status_counts'] as $status => $count): ?>
                                <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($status); ?>: <strong><?php echo $count; ?></strong></span>
                            <?php endforeach; ?>
                            <?php if (empty($pengiriman_summary['status_counts'])): ?><span class="text-muted">-</span><?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <ul class="nav nav-tabs mb-4" role="tablist">
                <?php if ($filter_type === 'all' || $filter_type === 'po'): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="po-tab" data-bs-toggle="tab" data-bs-target="#po-content" type="button" role="tab" aria-controls="po-content" aria-selected="true">
                        <i class="fas fa-file-invoice"></i> PO BARANG
                    </button>
                </li>
                <?php endif; ?>
                <?php if ($filter_type === 'all' || $filter_type === 'pengiriman'): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $filter_type === 'pengiriman' ? 'active' : ''; ?>" id="pengiriman-tab" data-bs-toggle="tab" data-bs-target="#pengiriman-content" type="button" role="tab" aria-controls="pengiriman-content" aria-selected="false">
                        <i class="fas fa-truck"></i> PENGIRIMAN ANTAR TOKO
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- PO Tab -->
                <?php if ($filter_type === 'all' || $filter_type === 'po'): ?>
                <div class="tab-pane fade show active" id="po-content" role="tabpanel" aria-labelledby="po-tab">
                    <div class="mobile-only-view">
                        <div class="mobile-crud-toolbar" data-mobile-crud-container data-active-filter="all">
                            <div class="mobile-crud-search-box">
                                <i class="fas fa-search"></i>
                                <input type="text" placeholder="Cari No. PO / Supplier..." data-crud-search>
                                <button type="button" class="btn-clear-search" data-crud-clear style="display: none;" aria-label="Hapus">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <div class="mobile-crud-list mt-2">
                                <?php foreach ($po_data as $po):
                                    $stL = strtolower((string)($po['status'] ?? 'draft'));
                                    $stClass = $stL === 'diterima' ? 'status-success' : ($stL === 'dikirim' ? 'status-primary' : ($stL === 'dibatalkan' ? 'status-danger' : 'status-warning'));
                                    $nominal = format_rupiah_id($po['total_harga']);
                                    $itemLbl = format_item_count_label($po['jumlah_item']);
                                    $hay = strtolower(($po['nomor_po'] ?? '') . ' ' . ($po['nama_supplier'] ?? '') . ' ' . ($po['status'] ?? ''));
                                ?>
                                <div class="mobile-crud-item"
                                     data-search="<?php echo htmlspecialchars($hay, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-id="<?php echo (int)$po['id']; ?>"
                                     data-nomor="<?php echo htmlspecialchars($po['nomor_po'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-tanggal="<?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?>"
                                     data-supplier="<?php echo htmlspecialchars($po['nama_supplier'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>"
                                     data-items="<?php echo htmlspecialchars($itemLbl, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-nominal="<?php echo htmlspecialchars($nominal, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-status="<?php echo htmlspecialchars($po['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-status-class="<?php echo $stClass; ?>"
                                     onclick="openLapPoSheet(this)">
                                    <div class="crud-avatar tone-indigo"><i class="fas fa-file-invoice"></i></div>
                                    <div class="crud-body">
                                        <div class="crud-title-row">
                                            <span class="crud-title"><?php echo htmlspecialchars($po['nomor_po']); ?></span>
                                            <span class="crud-pill-tag <?php echo $stClass; ?>"><?php echo htmlspecialchars($po['status']); ?></span>
                                        </div>
                                        <div class="crud-subtitle"><?php echo htmlspecialchars($po['nama_supplier'] ?? '-'); ?></div>
                                        <div class="crud-meta-row">
                                            <span class="crud-meta-pill"><i class="far fa-calendar-alt me-1"></i><?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></span>
                                            <span class="crud-meta-pill text-primary fw-bold"><?php echo htmlspecialchars($nominal); ?></span>
                                        </div>
                                    </div>
                                    <div class="crud-chevron"><i class="fas fa-chevron-right"></i></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mobile-crud-empty" data-crud-empty style="display: <?php echo empty($po_data) ? 'block' : 'none'; ?>;">
                                <i class="fas fa-file-invoice"></i> Tidak ada data PO.
                            </div>
                        </div>
                    </div>

                    <div class="card desktop-table-hide-mobile">
                        <div class="card-body p-0">
                            <div class="table-responsive table-scroll-container">
                            <table class="table table-hover table-report mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>No PO</th>
                                        <th>Tanggal</th>
                                        <th>Supplier</th>
                                        <th>Jumlah Item</th>
                                        <th>Total Nominal</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($po_data)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">Tidak ada data PO</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($po_data as $po): ?>
                                            <tr>
                                                <td data-label="No PO"><strong><?php echo htmlspecialchars($po['nomor_po']); ?></strong></td>
                                                <td data-label="Tanggal"><?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></td>
                                                <td data-label="Supplier"><?php echo htmlspecialchars($po['nama_supplier'] ?? '-'); ?></td>
                                                <td data-label="Jumlah Item"><?php echo format_item_count_label($po['jumlah_item']); ?></td>
                                                <td data-label="Total Nominal"><?php echo format_rupiah_id($po['total_harga']); ?></td>
                                                <td data-label="Status">
                                                    <span class="status-badge status-<?php echo strtolower($po['status']); ?>">
                                                        <?php echo $po['status']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Pengiriman Tab -->
                <?php if ($filter_type === 'all' || $filter_type === 'pengiriman'): ?>
                <div class="tab-pane fade <?php echo $filter_type === 'pengiriman' ? 'show active' : ''; ?>" id="pengiriman-content" role="tabpanel" aria-labelledby="pengiriman-tab">
                    <div class="mobile-only-view">
                        <div class="mobile-crud-toolbar" data-mobile-crud-container data-active-filter="all">
                            <div class="mobile-crud-search-box">
                                <i class="fas fa-search"></i>
                                <input type="text" placeholder="Cari No. Pengiriman / Toko..." data-crud-search>
                                <button type="button" class="btn-clear-search" data-crud-clear style="display: none;" aria-label="Hapus">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <div class="mobile-crud-list mt-2">
                                <?php foreach ($pengiriman_data as $pengiriman):
                                    $stL = strtolower((string)($pengiriman['status'] ?? 'draft'));
                                    $stClass = $stL === 'diterima' ? 'status-success' : ($stL === 'dikirim' ? 'status-primary' : ($stL === 'dibatalkan' ? 'status-danger' : 'status-warning'));
                                    $nominal = format_rupiah_id($pengiriman['total_nominal'] ?? 0);
                                    $ongkirLbl = format_rupiah_id($pengiriman['ongkos_kirim'] ?? 0);
                                    $metodeLbl = (trim((string)($pengiriman['metode_harga'] ?? 'harga_modal')) === 'harga_jual') ? 'Harga Jual' : 'Harga Modal';
                                    $itemLbl = format_item_count_label($pengiriman['jumlah_item']);
                                    $hay = strtolower(($pengiriman['nomor_pengiriman'] ?? '') . ' ' . ($pengiriman['toko_asal'] ?? '') . ' ' . ($pengiriman['toko_tujuan'] ?? '') . ' ' . ($pengiriman['status'] ?? '') . ' ' . $metodeLbl);
                                ?>
                                <div class="mobile-crud-item"
                                     data-search="<?php echo htmlspecialchars($hay, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-id="<?php echo (int)$pengiriman['id']; ?>"
                                     data-nomor="<?php echo htmlspecialchars($pengiriman['nomor_pengiriman'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-tanggal="<?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?>"
                                     data-asal="<?php echo htmlspecialchars($pengiriman['toko_asal'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-tujuan="<?php echo htmlspecialchars($pengiriman['toko_tujuan'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-metode="<?php echo htmlspecialchars($metodeLbl, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-ongkir="<?php echo htmlspecialchars($ongkirLbl, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-items="<?php echo htmlspecialchars($itemLbl, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-nominal="<?php echo htmlspecialchars($nominal, ENT_QUOTES, 'UTF-8'); ?>"
                                     data-status="<?php echo htmlspecialchars($pengiriman['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                     data-status-class="<?php echo $stClass; ?>"
                                     onclick="openLapPengirimanSheet(this)">
                                    <div class="crud-avatar tone-green"><i class="fas fa-truck"></i></div>
                                    <div class="crud-body">
                                        <div class="crud-title-row">
                                            <span class="crud-title"><?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></span>
                                            <span class="crud-pill-tag <?php echo $stClass; ?>"><?php echo htmlspecialchars($pengiriman['status']); ?></span>
                                        </div>
                                        <div class="crud-subtitle"><?php echo htmlspecialchars($pengiriman['toko_asal']); ?> &rarr; <?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?></div>
                                        <div class="crud-meta-row">
                                            <span class="crud-meta-pill"><i class="far fa-calendar-alt me-1"></i><?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></span>
                                            <span class="crud-meta-pill"><?php echo htmlspecialchars($metodeLbl); ?></span>
                                            <span class="crud-meta-pill text-success fw-bold"><?php echo htmlspecialchars($nominal); ?></span>
                                        </div>
                                    </div>
                                    <div class="crud-chevron"><i class="fas fa-chevron-right"></i></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mobile-crud-empty" data-crud-empty style="display: <?php echo empty($pengiriman_data) ? 'block' : 'none'; ?>;">
                                <i class="fas fa-truck"></i> Tidak ada data pengiriman.
                            </div>
                        </div>
                    </div>

                    <div class="card desktop-table-hide-mobile">
                        <div class="card-body p-0">
                            <div class="table-responsive table-scroll-container">
                            <table class="table table-hover table-report mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>No Pengiriman</th>
                                        <th>Tanggal</th>
                                        <th>Dari Toko</th>
                                        <th>Ke Toko</th>
                                        <th>Metode Harga</th>
                                        <th>Jumlah Item</th>
                                        <th>Ongkos Kirim</th>
                                        <th>Total Pengiriman</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($pengiriman_data)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted py-4">Tidak ada data pengiriman</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($pengiriman_data as $pengiriman):
                                            $isJualLap = (trim((string)($pengiriman['metode_harga'] ?? 'harga_modal')) === 'harga_jual');
                                        ?>
                                            <tr>
                                                <td data-label="No Pengiriman"><strong><?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></strong></td>
                                                <td data-label="Tanggal"><?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></td>
                                                <td data-label="Dari Toko"><?php echo htmlspecialchars($pengiriman['toko_asal']); ?></td>
                                                <td data-label="Ke Toko"><?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?></td>
                                                <td data-label="Metode Harga"><span class="badge <?php echo $isJualLap ? 'bg-primary' : 'bg-success'; ?>"><?php echo $isJualLap ? 'Harga Jual' : 'Harga Modal'; ?></span></td>
                                                <td data-label="Jumlah Item"><?php echo format_item_count_label($pengiriman['jumlah_item']); ?></td>
                                                <td data-label="Ongkos Kirim"><?php echo format_rupiah_id($pengiriman['ongkos_kirim'] ?? 0); ?></td>
                                                <td data-label="Total Pengiriman"><strong><?php echo format_rupiah_id($pengiriman['total_nominal'] ?? 0); ?></strong></td>
                                                <td data-label="Status">
                                                    <span class="status-badge status-<?php echo str_replace(' ', '', strtolower($pengiriman['status'])); ?>">
                                                        <?php echo $pengiriman['status']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php include 'templates/mobile_crud_detail_modal.php'; ?>
    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js"></script>
    <script src="assets/js/modules/mobile-crud-list.js"></script>
    <script>
        function openLapPoSheet(el) {
            if (!window.MobileCrudList || !el) return;
            const d = el.dataset;
            window.MobileCrudList.openDetailSheet({
                title: d.nomor,
                subtitle: d.supplier,
                avatar: '📦',
                avatarTone: 'tone-indigo',
                badgeText: d.status,
                badgeClass: d.statusClass || 'status-muted',
                fields: [
                    { label: 'Tanggal', value: d.tanggal },
                    { label: 'Supplier', value: d.supplier },
                    { label: 'Jumlah Item', value: d.items },
                    { label: 'Total Nominal', value: d.nominal, valueClass: 'text-primary fw-bold' }
                ],
                actions: [
                    {
                        label: 'Lihat Detail PO',
                        icon: 'fas fa-eye',
                        btnClass: 'btn-primary',
                        onClick: function() { window.location.href = 'view_po_barang.php?id=' + encodeURIComponent(d.id); }
                    }
                ]
            });
        }

        function openLapPengirimanSheet(el) {
            if (!window.MobileCrudList || !el) return;
            const d = el.dataset;
            window.MobileCrudList.openDetailSheet({
                title: d.nomor,
                subtitle: d.asal + ' -> ' + d.tujuan,
                avatar: '🚚',
                avatarTone: 'tone-green',
                badgeText: d.status,
                badgeClass: d.statusClass || 'status-muted',
                fields: [
                    { label: 'Tanggal', value: d.tanggal },
                    { label: 'Jumlah Item', value: d.items },
                    { label: 'Toko Asal', value: d.asal },
                    { label: 'Toko Tujuan', value: d.tujuan },
                    { label: 'Metode Harga', value: d.metode || 'Harga Modal' },
                    { label: 'Ongkos Kirim', value: d.ongkir || 'Rp 0' },
                    { label: 'Total Pengiriman', value: d.nominal, valueClass: 'text-success fw-bold', fullWidth: true }
                ],
                actions: [
                    {
                        label: 'Lihat Detail Pengiriman',
                        icon: 'fas fa-eye',
                        btnClass: 'btn-success',
                        onClick: function() { window.location.href = 'view_pengiriman_antar_toko.php?id=' + encodeURIComponent(d.id); }
                    }
                ]
            });
        }
    </script>
    <script src="assets/js/pos-table-pagination.js?v=20261226"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '#tab-po .table-report tbody',
                    mobileSelector: '#tab-po .mobile-crud-list',
                    label: 'PO',
                    perPage: 25
                });
                window.POSTablePagination.init({
                    tableSelector: '#tab-pengiriman .table-report tbody',
                    mobileSelector: '#tab-pengiriman .mobile-crud-list',
                    label: 'pengiriman',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>
