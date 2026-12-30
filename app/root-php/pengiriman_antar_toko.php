<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/csrf_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'pengiriman_antar_toko'
enforceMenuAccess($conn, 'pengiriman_antar_toko');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';
$alamat_toko = (string)($storeSettings['alamat_toko'] ?? '');

// Helper untuk cek kolom/tabel (agar kompatibel jika struktur berbeda)
function table_exists($table_name) {
    global $conn;
    $query = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $table_name);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result && $result->num_rows > 0;
}

function column_exists($table_name, $column_name) {
    global $conn;
    $query = "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $table_name, $column_name);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result && $result->num_rows > 0;
}

function format_qty_no_trailing($value) {
    $formatted = number_format((float)$value, 3, ',', '.');
    $formatted = rtrim(rtrim($formatted, '0'), ',');
    return $formatted === '' ? '0' : $formatted;
}

// Get daftar toko nyata dari pengaturan toko, riwayat pengiriman_antar_toko, dan daftar_toko (tanpa dummy Toko A/B/C)
$toko_map = [];
$dummy_toko = ['toko a', 'toko b', 'toko c'];
$add_toko = function ($name) use (&$toko_map, $dummy_toko) {
    $clean = trim((string)$name);
    if ($clean === '') return;
    $lower = strtolower($clean);
    if (in_array($lower, $dummy_toko, true)) return;
    if (!isset($toko_map[$lower])) {
        $toko_map[$lower] = $clean;
    }
};

$cfg_toko = get_app_setting('daftar_toko', '');
if ($cfg_toko !== '') {
    foreach (preg_split('/\s*,\s*/', $cfg_toko) as $t) {
        $add_toko($t);
    }
}

$add_toko($nama_toko);
$targetStores = [];
foreach (getTenantStores($conn, $tenantId) as $_ts) {
    $isAct = (int)($_ts['is_active'] ?? 1) === 1;
    $isArc = (int)($_ts['is_archived'] ?? 0) === 1;
    if ($isAct && !$isArc) {
        $add_toko($_ts['store_name'] ?? '');
        if ((int)$_ts['id'] !== (int)$storeId) {
            $targetStores[] = $_ts;
        }
    }
}

$res_hist = @$conn->query("
    SELECT DISTINCT TRIM(toko_asal) AS nama_toko FROM pengiriman_antar_toko WHERE tenant_id = {$tenantId} AND toko_asal IS NOT NULL AND TRIM(toko_asal) != ''
    UNION
    SELECT DISTINCT TRIM(toko_tujuan) AS nama_toko FROM pengiriman_antar_toko WHERE tenant_id = {$tenantId} AND toko_tujuan IS NOT NULL AND TRIM(toko_tujuan) != ''
");
if ($res_hist) {
    while ($hr = $res_hist->fetch_assoc()) {
        $add_toko($hr['nama_toko'] ?? '');
    }
}

$toko_list = array_values($toko_map);
natcasesort($toko_list);
$toko_list = array_values($toko_list);

// Get filter parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_toko_asal = isset($_GET['toko_asal']) ? trim($_GET['toko_asal']) : '';
$filter_toko_tujuan = isset($_GET['toko_tujuan']) ? trim($_GET['toko_tujuan']) : '';
$filter_status = isset($_GET['status']) ? trim($_GET['status']) : '';
$filter_direction = isset($_GET['direction']) ? trim($_GET['direction']) : '';
$filter_date_start = isset($_GET['date_start']) ? trim($_GET['date_start']) : '';
$filter_date_end = isset($_GET['date_end']) ? trim($_GET['date_end']) : '';

// Get data pengiriman untuk ditampilkan
$pengiriman_list = [];
if ($filter_direction === 'outgoing') {
    $pgr_where = ["p.tenant_id = ?", "(p.source_store_id = ? OR (p.source_store_id IS NULL AND p.store_id = ?))"];
    $pgr_params = [$tenantId, $storeId, $storeId];
    $pgr_types = 'iii';
} elseif ($filter_direction === 'incoming') {
    $pgr_where = ["p.tenant_id = ?", "p.target_store_id = ?"];
    $pgr_params = [$tenantId, $storeId];
    $pgr_types = 'ii';
} else {
    $pgr_where = ["p.tenant_id = ?", "(p.store_id = ? OR p.source_store_id = ? OR p.target_store_id = ?)"];
    $pgr_params = [$tenantId, $storeId, $storeId, $storeId];
    $pgr_types = 'iiii';
}

if ($search_query !== '') {
    $pgr_where[] = "(p.nomor_pengiriman LIKE ? OR p.toko_asal LIKE ? OR p.toko_tujuan LIKE ? OR p.keterangan LIKE ?)";
    $search_param = '%' . $search_query . '%';
    $pgr_params[] = $search_param;
    $pgr_params[] = $search_param;
    $pgr_params[] = $search_param;
    $pgr_params[] = $search_param;
    $pgr_types .= 'ssss';
}

if ($filter_toko_asal !== '') {
    $pgr_where[] = "p.toko_asal = ?";
    $pgr_params[] = $filter_toko_asal;
    $pgr_types .= 's';
}

if ($filter_toko_tujuan !== '') {
    $pgr_where[] = "p.toko_tujuan = ?";
    $pgr_params[] = $filter_toko_tujuan;
    $pgr_types .= 's';
}

if ($filter_status !== '') {
    $pgr_where[] = "p.status = ?";
    $pgr_params[] = $filter_status;
    $pgr_types .= 's';
}

if ($filter_date_start !== '') {
    $pgr_where[] = "DATE(p.tanggal_pengiriman) >= ?";
    $pgr_params[] = $filter_date_start;
    $pgr_types .= 's';
}

if ($filter_date_end !== '') {
    $pgr_where[] = "DATE(p.tanggal_pengiriman) <= ?";
    $pgr_params[] = $filter_date_end;
    $pgr_types .= 's';
}

$where_clause = !empty($pgr_where) ? ('WHERE ' . implode(' AND ', $pgr_where)) : '';

$has_price_ship_cols = false;
try {
    $chk_ps = $conn->query("SHOW COLUMNS FROM pengiriman_antar_toko LIKE 'metode_harga'");
    $has_price_ship_cols = ($chk_ps && $chk_ps->num_rows > 0);
} catch (Throwable $e) {}
$ps_select = $has_price_ship_cols
    ? "COALESCE(NULLIF(p.metode_harga, ''), 'harga_modal') AS metode_harga, COALESCE(p.ongkos_kirim, 0) AS ongkos_kirim, (COALESCE(pd.total_harga, 0) + COALESCE(p.ongkos_kirim, 0)) AS total_harga"
    : "'harga_modal' AS metode_harga, 0 AS ongkos_kirim, COALESCE(pd.total_harga, 0) AS total_harga";

$pengiriman_query = "SELECT p.*, COALESCE(pd.total_harga, 0) as total_barang, {$ps_select}
                     FROM pengiriman_antar_toko p
                     LEFT JOIN (
                         SELECT d.pengiriman_id, SUM(COALESCE(d.subtotal, 0)) AS total_harga
                         FROM pengiriman_antar_toko_detail d
                         GROUP BY d.pengiriman_id
                     ) pd ON pd.pengiriman_id = p.id
                     {$where_clause}
                     ORDER BY p.tanggal_pengiriman DESC LIMIT 200";

if (!empty($pgr_params)) {
    $stmt = $conn->prepare($pengiriman_query);
    $stmt->bind_param($pgr_types, ...$pgr_params);
    $stmt->execute();
    $pengiriman_result = $stmt->get_result();
} else {
    $pengiriman_result = $conn->query($pengiriman_query);
}

if ($pengiriman_result) {
    while ($row = $pengiriman_result->fetch_assoc()) {
        $pengiriman_list[] = $row;
    }
}

// Helper function untuk mengambil setting aplikasi
function get_app_setting($key, $default = '') {
    global $conn;
    if (!table_exists('pengaturan_app')) {
        return $default;
    }
    $query = "SELECT value FROM pengaturan_app WHERE key_setting = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    return $row ? $row['value'] : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengiriman Antar Toko - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/vendor/jquery-ui/jquery-ui.css" rel="stylesheet">
    <link href="assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="assets/css/barcode-scanner.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="assets/css/sticky-header-scroll-body.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="assets/css/modules/mobile-pos-txn.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        /* Modern Sticky Header Scroll Body container */
        .table-scroll-container {
            max-height: 520px;
            overflow-y: auto;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            background: #fff;
            position: relative;
        }

        .table-scroll-container table {
            margin-bottom: 0;
            width: 100%;
        }

        .table-scroll-container thead th {
            position: sticky;
            top: 0;
            z-index: 10;
            background-color: #f1f5f9 !important;
            color: #1e293b !important;
            box-shadow: inset 0 -2px 0 #cbd5e1;
            white-space: nowrap;
        }

        #deliveryCartTable {
            width: 100%;
            margin-bottom: 0;
            font-size: 0.9rem;
        }
        
        #deliveryCartTable td, #deliveryCartTable th {
            padding: 0.5rem 0.65rem !important;
            vertical-align: middle;
        }

        .cart-scroll-wrapper {
            max-height: 380px;
            overflow-y: auto;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            position: relative;
        }

        .cart-scroll-wrapper thead th {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #f8fafc !important;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-draft { background: #e2e3e5; color: #383d41; }
        .status-dikirim { background: #cce5ff; color: #004085; }
        .status-diterima { background: #d4edda; color: #155724; }
        .status-dibatalkan { background: #f8d7da; color: #721c24; }
        .table-pengiriman {
            font-size: 0.9rem;
        }
        /* Mobile Responsive Layout for Pengiriman Antar Toko */
        @media (max-width: 768px) {
            .table-responsive {
                overflow-x: auto !important;
                -webkit-overflow-scrolling: touch !important;
            }
        }
        
        /* Autocomplete styling */
        .ui-autocomplete {
            z-index: 9999 !important;
            max-height: 300px;
            overflow-y: auto;
            overflow-x: hidden;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        .ui-autocomplete .ui-menu-item {
            padding: 8px 12px;
            border-bottom: 1px solid #f0f0f0;
        }
        @media (max-width: 767.98px) {
            #form-content .pos-txn-bottom-bar {
                background: #ffffff !important;
                border: 1px solid #e2e8f0 !important;
                box-shadow: 0 -4px 14px rgba(15, 23, 42, 0.12) !important;
                color: #1e293b !important;
            }
            #mobileDeliveryCartList .cart-fields-grid.cols-qty-price {
                display: grid !important;
                grid-template-columns: 1fr 1.25fr !important;
                gap: 8px !important;
                align-items: end !important;
            }
            #mobileDeliveryCartList .cart-grid-field input.delivery-cart-qty-input {
                height: 36px !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 8px !important;
                background: #ffffff !important;
                text-align: center !important;
                font-weight: 700 !important;
                font-size: 14px !important;
                padding: 0 8px !important;
                width: 100% !important;
            }
            #mobileDeliveryCartList .cart-grid-field input.delivery-cart-price-input {
                height: 36px !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 8px !important;
                padding: 0 10px !important;
                font-weight: 600 !important;
                text-align: right !important;
                width: 100% !important;
            }
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryCartTopBar,
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryCartSection,
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryExtrasWrap,
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryCartBottomBar {
                display: none !important;
            }
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryCatalogView {
                display: block !important;
            }
            #form-content[data-mobile-delivery-view="catalog"] #mobileDeliveryCatalogBottomBar {
                display: flex !important;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCatalogView,
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCatalogBottomBar {
                display: none !important;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCartSection,
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryExtrasWrap {
                display: block !important;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCartTopBar {
                display: flex !important;
                justify-content: space-between;
                align-items: center;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCartBottomBar {
                display: flex !important;
                gap: 8px;
                padding: 10px 12px calc(10px + env(safe-area-inset-bottom, 0px)) 12px;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliveryCartBottomBar .btn {
                flex: 1 1 auto;
                min-height: 42px;
                font-weight: 600;
            }
            #form-content[data-mobile-delivery-view="cart"] #mobileDeliverySubmitBtn {
                flex: 2 1 auto;
            }
            #form-content .pos-txn-bottom-spacer {
                height: calc(82px + env(safe-area-inset-bottom, 0px));
            }
            #mobileDeliveryCatalogGrid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 8px;
                max-height: none;
            }
            #mobileDeliveryCatalogGrid .pos-txn-prod-card {
                display: flex !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 4px !important;
                width: 100% !important;
                text-align: left !important;
                padding: 10px 12px !important;
            }
            #mobileDeliveryCatalogGrid .pos-txn-prod-row {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 8px;
                width: 100%;
            }
            .mobile-deliv-prod-card {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                width: 100%;
                text-align: left;
                background: #fff;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                padding: 10px 12px;
                overflow: hidden;
            }
            .mobile-deliv-prod-card > div:first-child {
                flex: 1 1 auto;
                min-width: 0;
            }
        }
        .mobile-deliv-unit-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .mobile-deliv-unit-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            width: 100%;
            text-align: left;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 10px 12px;
            cursor: pointer;
            background: #fff;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .mobile-deliv-unit-card.is-selected {
            border-color: #198754;
            background: #ecfdf5;
        }

        .ui-autocomplete .ui-menu-item:hover,
        .ui-autocomplete .ui-menu-item.ui-state-hover {
            background: #f5f5f5 !important;
            color: #333;
        }

        .ui-autocomplete .ui-menu-item-wrapper {
            padding: 0;
        }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-3 mb-md-4 px-2 px-md-4 sticky-top top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h3 class="h5 h4-md mb-0 text-truncate">🚚 PENGIRIMAN ANTAR TOKO</h3>
            <div class="user-info top-info d-none d-md-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <!-- Content -->
        <div class="container-fluid px-2 px-md-4 pos-txn-page-wrap">
            <!-- Tab Navigation -->
            <ul class="nav nav-tabs mb-4" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="form-tab" data-bs-toggle="tab" data-bs-target="#form-content" type="button" role="tab" aria-controls="form-content" aria-selected="true">
                        <i class="fas fa-plus-circle"></i> Buat Pengiriman Baru
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-content" type="button" role="tab" aria-controls="list-content" aria-selected="false">
                        <i class="fas fa-list"></i> Daftar Pengiriman (<?php echo count($pengiriman_list); ?>)
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Form Tab -->
                <div class="tab-pane fade show active" id="form-content" role="tabpanel" aria-labelledby="form-tab" data-mobile-delivery-view="catalog">
                    <div class="card shadow-sm border-0 pos-txn-outer-card">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="fas fa-truck-loading me-1"></i> Form Pengiriman Antar Toko Baru</h5>
                        </div>
                        <div class="card-body">
                            <form id="pengiriman-form" method="POST" action="process_pengiriman_antar_toko.php">
                                <?php echo csrfField(); ?>
                                <!-- Notifikasi Draft Belum Diselesaikan -->
                                <div class="pos-txn-draft-banner" id="deliveryDraftBanner" style="display: none;">
                                    <div>
                                        <i class="fas fa-history me-1 text-warning"></i>
                                        <span id="deliveryDraftBannerText">Ada draft pengiriman yang belum diselesaikan.</span>
                                    </div>
                                    <div class="draft-actions">
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="discardDeliveryDraft()" title="Hapus draft">
                                            <i class="fas fa-trash-alt me-1"></i>Hapus Draft
                                        </button>
                                    </div>
                                </div>
                                <input type="hidden" name="items_json" id="pengiriman_items_json" value="[]">
                                <input type="hidden" name="save_mode" id="delivery_save_mode" value="send">

                                <!-- Mobile Cart Top Bar -->
                                <div id="mobileDeliveryCartTopBar" class="d-md-none mb-2">
                                    <button type="button" class="btn btn-sm btn-outline-success" id="btnBackToDeliveryCatalog">
                                        <i class="fas fa-arrow-left me-1"></i>Kembali ke Katalog
                                    </button>
                                    <span class="badge bg-success rounded-pill px-3 py-2" id="mobileDeliveryCartHeaderCount">0 Item</span>
                                </div>

                                <!-- Header Info Toko Asal, Tujuan, Tanggal & Metode Harga -->
                                <div id="deliveryHeaderInfoWrap" class="mb-3">
                                    <button type="button" class="pos-txn-collapse-btn d-md-none mb-2" data-bs-toggle="collapse" data-bs-target="#deliveryHeaderCollapse" aria-expanded="true" id="btnToggleDeliveryHeader">
                                        <span><i class="fas fa-store me-1 text-success"></i>Informasi Pengiriman &amp; Metode Harga</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                    <div class="collapse show d-md-block" id="deliveryHeaderCollapse">
                                        <div class="row g-2 mb-3">
                                            <div class="col-6 col-md-4">
                                                <label for="toko_asal" class="form-label mb-1"><strong>Toko Asal (Pengirim)</strong> <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm bg-light fw-semibold" id="toko_asal" name="toko_asal" value="<?php echo htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>" readonly required>
                                            </div>
                                            <div class="col-6 col-md-4">
                                                <label for="target_store_id" class="form-label mb-1"><strong>Toko Tujuan (Penerima)</strong> <span class="text-danger">*</span></label>
                                                <select class="form-select form-select-sm" id="target_store_id" name="target_store_id" required>
                                                    <option value="">-- Pilih Toko Tujuan --</option>
                                                    <?php foreach ($targetStores as $ts): ?>
                                                        <option value="<?php echo (int)$ts['id']; ?>" data-store-name="<?php echo htmlspecialchars($ts['store_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php echo htmlspecialchars($ts['store_name']); ?><?php echo ((int)($ts['is_pusat'] ?? 0) === 1) ? ' (Pusat)' : ''; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if (empty($targetStores)): ?>
                                                    <small class="text-danger d-block mt-1">Belum ada toko/cabang tujuan lain yang aktif.</small>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <label for="tanggal_pengiriman" class="form-label mb-1"><strong>Tanggal Pengiriman</strong> <span class="text-danger">*</span></label>
                                                <input type="date" class="form-control form-control-sm" id="tanggal_pengiriman" name="tanggal_pengiriman" value="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                        </div>

                                        <!-- Pilihan Metode Harga Pengiriman -->
                                        <div class="card mb-2 border border-success border-opacity-25 bg-light bg-opacity-50">
                                            <div class="card-body py-2 px-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                                                <div>
                                                    <strong class="text-dark"><i class="fas fa-tags text-success me-1"></i> Metode Harga Pengiriman <span class="text-danger">*</span></strong>
                                                    <div class="small text-muted">Berlaku untuk seluruh item dalam dokumen pengiriman ini</div>
                                                </div>
                                                <div class="btn-group" role="group" aria-label="Metode Harga Pengiriman">
                                                    <input type="radio" class="btn-check" name="metode_harga" id="metode_harga_modal" value="harga_modal" autocomplete="off" checked>
                                                    <label class="btn btn-outline-success btn-sm fw-semibold px-3" for="metode_harga_modal">
                                                        <i class="fas fa-coins me-1"></i> Harga Modal
                                                    </label>
                                                    <input type="radio" class="btn-check" name="metode_harga" id="metode_harga_jual" value="harga_jual" autocomplete="off">
                                                    <label class="btn btn-outline-primary btn-sm fw-semibold px-3" for="metode_harga_jual">
                                                        <i class="fas fa-tag me-1"></i> Harga Jual
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Mobile Catalog View -->
                                <div id="mobileDeliveryCatalogView" class="d-md-none mb-3">
                                    <div class="pos-txn-sticky-bar">
                                        <div class="pos-txn-search-row">
                                            <div class="pos-txn-search-box">
                                                <i class="fas fa-search text-muted"></i>
                                                <input type="text" id="mobileDeliveryCatalogSearch" placeholder="Cari nama / kode / barcode..." autocomplete="off">
                                            </div>
                                            <button type="button" class="pos-txn-tool-btn btn-scan" id="btnMobileScanDeliveryProduct" title="Scan Barcode Kamera">
                                                <i class="fas fa-barcode"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="pos-txn-catalog-wrap mt-2" id="mobileDeliveryCatalogWrap">
                                        <div class="pos-txn-catalog-header">
                                            <span class="small fw-bold text-dark"><i class="fas fa-boxes text-success me-1"></i>Katalog Produk (<span id="mobileDeliveryCatalogCount">0</span>)</span>
                                            <span class="small text-muted">Tap produk untuk pilih satuan</span>
                                        </div>
                                        <div class="pos-txn-catalog-grid" id="mobileDeliveryCatalogGrid"></div>
                                    </div>
                                </div>

                                <!-- Card Entry Produk (Desktop Only) -->
                                <div class="card mb-3 border pos-txn-flat-card d-none d-md-block" id="deliveryDesktopItemCard" style="position: relative; z-index: 25; overflow: visible;">
                                    <div class="card-header bg-light">
                                        <strong><i class="fas fa-box-open me-1"></i> Detail Item Pengiriman</strong>
                                    </div>
                                    <div class="card-body" style="overflow: visible;">
                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label class="form-label mb-0"><strong>Produk</strong></label>
                                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-barcode-scan" id="btnScanDeliveryProduct" title="Scan Barcode Kamera">
                                                        <i class="fas fa-camera"></i> <span style="font-size: 11px;">Scan</span>
                                                    </button>
                                                </div>
                                                <div class="position-relative">
                                                    <input type="text" class="form-control" id="entryDeliverySearchInput" placeholder="Ketik nama / kode produk..." autocomplete="off">
                                                    <div id="entryDeliverySuggestions" class="list-group position-absolute w-100 shadow" style="display: none; z-index: 1060; max-height: 260px; overflow-y: auto; top: 100%; left: 0; background: #ffffff; border: 1px solid #cbd5e1;"></div>
                                                </div>
                                                <select class="form-select d-none" id="entryDeliveryProductSelect">
                                                    <option value="">-- Pilih Produk --</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Jumlah Kirim</strong></label>
                                                <input type="number" class="form-control" id="entryDeliveryQty" placeholder="0" min="0.01" step="0.01">
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Satuan</strong></label>
                                                <select class="form-select" id="entryDeliveryUnit">
                                                    <option value="">-- Satuan --</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Harga / Unit</strong></label>
                                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="entryDeliveryPrice" placeholder="0">
                                            </div>
                                            <div class="col-6 col-md-2 d-flex align-items-end">
                                                <button type="button" class="btn btn-success w-100" id="entryDeliveryAddBtn" style="min-height: 42px;">
                                                    <i class="fas fa-plus"></i> Tambah
                                                </button>
                                            </div>
                                        </div>
                                        <div class="row mt-1">
                                            <div class="col-md-6">
                                                <small id="entryDeliveryStockInfo" class="text-success fw-bold"></small>
                                            </div>
                                            <div class="col-md-6 text-md-end">
                                                <small id="entryDeliveryPriceInfo" class="text-info" style="font-style: italic;"></small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Cart Table Section -->
                                <div class="card mb-3 border pos-txn-flat-card" id="mobileDeliveryCartSection">
                                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                        <strong><i class="fas fa-pallet me-1"></i> Keranjang Pengiriman</strong>
                                        <span class="badge bg-success" id="deliveryCartCount">0 item</span>
                                    </div>
                                    <div class="card-body p-2 p-md-0">
                                        <div class="mobile-only-view">
                                            <div class="pos-txn-cart-list" id="mobileDeliveryCartList">
                                                <div class="text-center text-muted small py-3">Belum ada barang yang dimasukkan</div>
                                            </div>
                                        </div>
                                        <div class="desktop-table-hide-mobile">
                                        <div class="cart-scroll-wrapper">
                                            <table class="table table-bordered table-hover align-middle mb-0" id="deliveryCartTable">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width: 28%;">Produk</th>
                                                        <th class="text-center" style="width: 14%;">Stok Tersedia</th>
                                                        <th class="text-center" style="width: 12%;">Jumlah Kirim</th>
                                                        <th class="text-center" style="width: 10%;">Satuan</th>
                                                        <th class="text-center" style="width: 14%;">Harga Modal/kg</th>
                                                        <th class="text-end" style="width: 12%;">Harga/Unit</th>
                                                        <th class="text-end" style="width: 14%;">Subtotal</th>
                                                        <th class="text-center" style="width: 6%;">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="deliveryCartBody">
                                                    <tr id="emptyDeliveryCartRow">
                                                        <td colspan="8" class="text-center text-muted py-3">Belum ada barang yang dimasukkan ke pengiriman</td>
                                                    </tr>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="table-secondary" style="position: sticky; bottom: 0; z-index: 10; background: #e9ecef;">
                                                        <td colspan="2" class="text-end"><strong>Total Unit Dikirim:</strong></td>
                                                        <td class="text-center"><strong id="totalQtySummary" class="text-dark">0</strong></td>
                                                        <td colspan="3" class="text-end"><strong>Total Nilai Pengiriman:</strong></td>
                                                        <td colspan="2"><strong id="totalCostSummary" style="color: #059669; font-size: 1.05rem;">Rp 0</strong></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        </div>
                                    </div>
                                </div>

                                <div id="mobileDeliveryExtrasWrap">
                                <div class="d-md-none mb-2">
                                    <button type="button" class="pos-txn-collapse-btn" data-bs-toggle="collapse" data-bs-target="#mobileDeliveryExtrasCollapse" aria-expanded="false">
                                        <span><i class="fas fa-shipping-fast me-1 text-success"></i>Ongkos Kirim dan Keterangan (Opsional)</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                <div class="collapse d-md-block" id="mobileDeliveryExtrasCollapse">
                                <div class="row g-2 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label for="ongkos_kirim" class="form-label mb-1"><strong><i class="fas fa-shipping-fast text-success me-1"></i> Ongkos Kirim (Rp)</strong></label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="ongkos_kirim" name="ongkos_kirim" value="0" placeholder="0">
                                        </div>
                                        <small class="text-muted">Opsional, biaya kirim terpisah (tidak mengubah stok maupun harga produk).</small>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="border rounded p-2 px-3 bg-light h-100 d-flex flex-column justify-content-center">
                                            <div class="d-flex justify-content-between small mb-1">
                                                <span class="text-muted">Total Barang:</span>
                                                <strong id="totalBarangSummary">Rp 0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between small mb-1">
                                                <span class="text-muted">Ongkos Kirim:</span>
                                                <strong id="ongkosKirimSummary">Rp 0</strong>
                                            </div>
                                            <div class="d-flex justify-content-between border-top pt-1">
                                                <span class="fw-bold text-dark">Total Pengiriman:</span>
                                                <strong id="totalPengirimanSummary" style="color: #059669; font-size: 1.05rem;">Rp 0</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-md-none mb-2">
                                    <button type="button" class="pos-txn-collapse-btn" data-bs-toggle="collapse" data-bs-target="#mobileDeliveryNotesCollapse" aria-expanded="false">
                                        <span><i class="fas fa-sticky-note me-1 text-success"></i>Tambah Keterangan (Opsional)</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                <div class="collapse d-md-block" id="mobileDeliveryNotesCollapse">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="keterangan" class="form-label">Keterangan</label>
                                            <textarea class="form-control" id="keterangan" name="keterangan" rows="2" placeholder="Catatan pengiriman..."></textarea>
                                        </div>
                                        <div class="col-md-6 d-none d-md-block">
                                            <label class="form-label">Total Jumlah Barang</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control fw-bold" id="total_jumlah" readonly value="0">
                                                <span class="input-group-text">unit</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                </div>

                                <div class="row d-none d-md-flex">
                                    <div class="col-md-12 d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-outline-secondary px-3" id="simpan-draft-pengiriman-btn" onclick="submitDeliveryWithMode('draft')">
                                            <i class="fas fa-file-alt me-1"></i> Simpan Draft (Tanpa Potong Stok)
                                        </button>
                                        <button type="submit" class="btn btn-success px-4" id="simpan-pengiriman-btn" onclick="document.getElementById('delivery_save_mode').value='send'">
                                            <i class="fas fa-paper-plane me-1"></i> Kirim Sekarang (Stok Dikurangi)
                                        </button>
                                        <button type="button" class="btn btn-outline-success" id="preview-delivery-draft-btn" onclick="previewCurrentDeliveryDraft()">
                                            <i class="fas fa-eye me-1"></i> Preview
                                        </button>
                                        <button type="button" class="btn btn-secondary" id="reset-pengiriman-btn">
                                            <i class="fas fa-redo me-1"></i> Reset
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="pos-txn-bottom-spacer d-md-none"></div>
                    <!-- Sticky Bottom Bar Mobile: Mode Katalog -->
                    <div class="pos-txn-bottom-bar theme-green d-md-none" id="mobileDeliveryCatalogBottomBar">
                        <div>
                            <div class="small text-muted">Keranjang (<strong id="mobileDeliveryBottomCount">0</strong> Item)</div>
                            <div class="fw-bold text-success" id="mobileDeliveryBottomTotal">Rp 0</div>
                        </div>
                        <button type="button" class="btn btn-success btn-sm px-3 py-2 fw-semibold ms-auto" id="btnOpenMobileDeliveryCart">
                            <i class="fas fa-pallet me-1"></i>Lihat Keranjang
                        </button>
                    </div>
                    <!-- Sticky Bottom Bar Mobile: Mode Keranjang -->
                    <div class="pos-txn-bottom-bar theme-green d-md-none" id="mobileDeliveryCartBottomBar">
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="discardDeliveryDraft()">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" id="btnMobileDeliveryCloseCart">Tutup</button>
                        <button type="button" class="btn btn-outline-success btn-sm" onclick="submitDeliveryWithMode('draft')">Draft</button>
                        <button type="button" class="btn btn-success btn-sm" id="mobileDeliverySubmitBtn" onclick="submitDeliveryWithMode('send')">
                            <i class="fas fa-paper-plane me-1"></i>Kirim
                        </button>
                    </div>
                </div>

                <!-- Modal Pemilihan Multisatuan Pengiriman (Mobile) -->
                <div class="modal fade" id="mobileDeliveryUnitModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-success text-white py-2 px-3">
                                <div>
                                    <h6 class="modal-title mb-0 fw-bold" id="mobileDeliveryUnitModalTitle">Pilih Satuan Kirim</h6>
                                    <small class="opacity-75" id="mobileDeliveryUnitModalCode">-</small>
                                </div>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div id="mobileDeliveryUnitErrorBox" class="alert alert-danger py-2 small mb-2" style="display: none;"></div>
                                <div class="mb-2 small fw-semibold text-success" id="mobileDeliveryUnitStockInfo">-</div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold mb-2">Pilih Satuan:</label>
                                    <div id="mobileDeliveryUnitList" class="mobile-deliv-unit-list"></div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Jumlah Kirim</label>
                                        <input type="number" class="form-control" id="mobileDeliveryUnitQty" min="0.001" step="any" inputmode="decimal" value="1">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1" id="mobileDeliveryUnitPriceLabel">Harga / Satuan</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="mobileDeliveryUnitPrice" value="0">
                                    </div>
                                </div>
                                <div class="mt-2 p-2 rounded bg-light border small d-flex justify-content-between align-items-center">
                                    <span class="text-muted">Subtotal Item:</span>
                                    <strong class="text-success fs-6" id="mobileDeliveryUnitSubtotal">Rp 0</strong>
                                </div>
                            </div>
                            <div class="modal-footer d-flex gap-2">
                                <button type="button" class="btn btn-secondary flex-fill" data-bs-dismiss="modal">BATAL</button>
                                <button type="button" class="btn btn-success flex-fill fw-bold" id="btnConfirmMobileDeliveryUnit">OK</button>
                            </div>
                        </div>
                    </div>
                </div>
                </div>

                <!-- List Tab -->
                <div class="tab-pane fade" id="list-content" role="tabpanel" aria-labelledby="list-tab">
                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <!-- Filter Arah Transfer (Keluar / Masuk) -->
                            <div class="btn-group btn-group-sm mb-3 flex-wrap" role="group" aria-label="Arah Transfer">
                                <a href="pengiriman_antar_toko.php?tab=list" class="btn <?php echo $filter_direction === '' ? 'btn-success' : 'btn-outline-success'; ?>">Semua Transfer</a>
                                <a href="pengiriman_antar_toko.php?tab=list&amp;direction=outgoing" class="btn <?php echo $filter_direction === 'outgoing' ? 'btn-success' : 'btn-outline-success'; ?>"><i class="fas fa-arrow-up me-1"></i>Pengiriman Keluar</a>
                                <a href="pengiriman_antar_toko.php?tab=list&amp;direction=incoming" class="btn <?php echo $filter_direction === 'incoming' ? 'btn-primary' : 'btn-outline-primary'; ?>"><i class="fas fa-arrow-down me-1"></i>Pengiriman Masuk (Terima Barang)</a>
                            </div>

                            <!-- Mobile Filter Toggle -->
                            <?php $hasActiveAdvFilter = ($search_query !== '' || $filter_toko_asal !== '' || $filter_toko_tujuan !== '' || $filter_status !== '' || $filter_date_start !== '' || $filter_date_end !== ''); ?>
                            <div class="d-md-none mb-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#filterPengirimanCollapse" aria-expanded="<?php echo $hasActiveAdvFilter ? 'true' : 'false'; ?>">
                                    <span><i class="fas fa-sliders-h me-1"></i>Filter Periode &amp; Toko <?php echo $hasActiveAdvFilter ? '<span class="badge bg-success ms-1">Aktif</span>' : ''; ?></span>
                                    <i class="fas fa-chevron-down small"></i>
                                </button>
                            </div>

                            <!-- Filter & Search Bar -->
                            <div class="collapse d-md-block <?php echo $hasActiveAdvFilter ? 'show' : ''; ?>" id="filterPengirimanCollapse">
                            <form method="GET" action="pengiriman_antar_toko.php" id="filterPengirimanForm" class="row g-2 mb-3 align-items-end">
                                <input type="hidden" name="tab" value="list">
                                <input type="hidden" name="direction" value="<?php echo htmlspecialchars($filter_direction); ?>">
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Cari No Pengiriman / Toko</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control" name="search" id="searchPengirimanTable" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="No PGR / Toko...">
                                        <button type="button" class="btn btn-outline-secondary" id="btnClearSearchPengiriman" title="Bersihkan">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-2 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Dari Toko</label>
                                    <input type="text" class="form-control form-control-sm" name="toko_asal" value="<?php echo htmlspecialchars($filter_toko_asal); ?>" placeholder="Toko asal...">
                                </div>
                                <div class="col-md-2 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Ke Toko</label>
                                    <input type="text" class="form-control form-control-sm" name="toko_tujuan" value="<?php echo htmlspecialchars($filter_toko_tujuan); ?>" placeholder="Toko tujuan...">
                                </div>
                                <div class="col-md-1 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Status</label>
                                    <select class="form-select form-select-sm" name="status">
                                        <option value="">Semua</option>
                                        <option value="Draft" <?php echo $filter_status === 'Draft' ? 'selected' : ''; ?>>Draft</option>
                                        <option value="Dikirim" <?php echo $filter_status === 'Dikirim' ? 'selected' : ''; ?>>Dalam Perjalanan (Dikirim)</option>
                                        <option value="Diterima" <?php echo $filter_status === 'Diterima' ? 'selected' : ''; ?>>Diterima</option>
                                        <option value="Diterima Sebagian" <?php echo $filter_status === 'Diterima Sebagian' ? 'selected' : ''; ?>>Diterima Sebagian</option>
                                        <option value="Dibatalkan" <?php echo $filter_status === 'Dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
                                    </select>
                                </div>
                                <div class="col-md-2 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Periode</label>
                                    <input type="date" class="form-control form-control-sm" name="date_start" value="<?php echo htmlspecialchars($filter_date_start); ?>">
                                </div>
                                <div class="col-md-2 col-sm-6 d-flex gap-1">
                                    <div class="flex-grow-1">
                                        <label class="form-label small fw-bold mb-1">Sampai</label>
                                        <input type="date" class="form-control form-control-sm" name="date_end" value="<?php echo htmlspecialchars($filter_date_end); ?>">
                                    </div>
                                    <div class="d-flex align-items-end gap-1">
                                        <button type="submit" class="btn btn-sm btn-success" title="Terapkan Filter">
                                            <i class="fas fa-filter"></i>
                                        </button>
                                        <a href="pengiriman_antar_toko.php?tab=list" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                                            <i class="fas fa-sync"></i>
                                        </a>
                                    </div>
                                </div>
                            </form>
                            </div>

                            <!-- Mobile Card List Pengiriman (<768px) -->
                            <div class="mobile-only-view">
                                <div class="mobile-crud-toolbar" data-mobile-crud-container data-active-filter="all">
                                    <div class="mobile-crud-search-wrap">
                                        <i class="fas fa-search search-icon"></i>
                                        <input type="text" class="form-control" placeholder="Cari No. Pengiriman, Toko Asal / Tujuan..." data-crud-search>
                                        <button type="button" class="btn-clear-search" data-crud-clear style="display: none;" aria-label="Hapus pencarian">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                    <div class="mobile-crud-pills">
                                        <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua (<?php echo count($pengiriman_list); ?>)</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="draft">Draft</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="dikirim">Dikirim</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="diterima">Diterima</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="diterima sebagian">Sebagian</button>
                                    </div>
                                    <div class="mobile-crud-list mt-2">
                                        <?php if (!empty($pengiriman_list)): ?>
                                            <?php foreach ($pengiriman_list as $pengiriman):
                                                $stLower = strtolower((string)($pengiriman['status'] ?? 'draft'));
                                                $stBadgeClass = $stLower === 'diterima' ? 'status-success' : ($stLower === 'diterima sebagian' ? 'status-warning' : ($stLower === 'dikirim' ? 'status-primary' : ($stLower === 'dibatalkan' ? 'status-danger' : 'status-warning')));
                                                $isIncomingRow = ((int)($pengiriman['target_store_id'] ?? 0) === (int)$storeId);
                                                $isOutgoingRow = ((int)($pengiriman['source_store_id'] ?? $pengiriman['store_id'] ?? 0) === (int)$storeId);
                                                $qtyLabel = format_qty_no_trailing($pengiriman['total_jumlah']) . ' unit';
                                                $hargaFormatted = 'Rp ' . number_format((float)($pengiriman['total_harga'] ?? 0), 0, ',', '.');
                                                $ongkosFormatted = 'Rp ' . number_format((float)($pengiriman['ongkos_kirim'] ?? 0), 0, ',', '.');
                                                $metodeLbl = (trim((string)($pengiriman['metode_harga'] ?? 'harga_modal')) === 'harga_jual') ? 'Harga Jual' : 'Harga Modal';
                                                $searchHay = strtolower(($pengiriman['nomor_pengiriman'] ?? '') . ' ' . ($pengiriman['toko_asal'] ?? '') . ' ' . ($pengiriman['toko_tujuan'] ?? '') . ' ' . ($pengiriman['status'] ?? '') . ' ' . $metodeLbl);
                                            ?>
                                            <div class="mobile-crud-item"
                                                 data-search="<?php echo htmlspecialchars($searchHay, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-filter="<?php echo htmlspecialchars($stLower, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-id="<?php echo (int)$pengiriman['id']; ?>"
                                                 data-nomor="<?php echo htmlspecialchars($pengiriman['nomor_pengiriman'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-tanggal="<?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?>"
                                                 data-asal="<?php echo htmlspecialchars($pengiriman['toko_asal'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-tujuan="<?php echo htmlspecialchars($pengiriman['toko_tujuan'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-metode="<?php echo htmlspecialchars($metodeLbl, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-ongkir="<?php echo htmlspecialchars($ongkosFormatted, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-status="<?php echo htmlspecialchars($pengiriman['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-incoming="<?php echo $isIncomingRow ? '1' : '0'; ?>"
                                                 data-outgoing="<?php echo $isOutgoingRow ? '1' : '0'; ?>"
                                                 data-status-class="<?php echo $stBadgeClass; ?>"
                                                 data-qty="<?php echo htmlspecialchars($qtyLabel, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-total="<?php echo htmlspecialchars($hargaFormatted, ENT_QUOTES, 'UTF-8'); ?>"
                                                 onclick="openPengirimanMobileSheet(this)">
                                                <div class="crud-avatar tone-green"><i class="fas fa-truck"></i></div>
                                                <div class="crud-body">
                                                    <div class="crud-title-row">
                                                        <span class="crud-title"><?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></span>
                                                        <span class="crud-pill-tag <?php echo $stBadgeClass; ?>"><?php echo htmlspecialchars($pengiriman['status']); ?></span>
                                                    </div>
                                                    <div class="crud-subtitle">
                                                        <?php echo htmlspecialchars($pengiriman['toko_asal']); ?> &rarr; <?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?>
                                                    </div>
                                                    <div class="crud-meta-row">
                                                        <span class="crud-meta-pill"><i class="far fa-calendar-alt me-1"></i><?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></span>
                                                        <span class="crud-meta-pill"><?php echo htmlspecialchars($metodeLbl); ?></span>
                                                        <span class="crud-meta-pill text-success fw-bold"><?php echo $hargaFormatted; ?></span>
                                                    </div>
                                                </div>
                                                <div class="crud-chevron"><i class="fas fa-chevron-right"></i></div>
                                            </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mobile-crud-empty" data-crud-empty style="display: <?php echo empty($pengiriman_list) ? 'block' : 'none'; ?>;">
                                        <i class="fas fa-truck"></i>
                                        Belum ada data pengiriman yang sesuai filter.
                                    </div>
                                </div>
                            </div>

                            <!-- Table Scroll Container (Sticky Header Desktop) -->
                            <div class="desktop-table-hide-mobile mobile-untrap-scroll">
                            <div class="table-scroll-container">
                                <table class="table table-hover table-pengiriman align-middle mb-0" id="pengirimanMainTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>No Pengiriman</th>
                                            <th>Tanggal</th>
                                            <th>Dari Toko</th>
                                            <th>Ke Toko</th>
                                            <th>Status</th>
                                            <th>Metode Harga</th>
                                            <th>Total Barang</th>
                                            <th>Ongkos Kirim</th>
                                            <th>Total Pengiriman</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($pengiriman_list)): ?>
                                            <tr>
                                                <td colspan="10" class="text-center text-muted py-4">Belum ada data pengiriman yang sesuai filter</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($pengiriman_list as $pengiriman):
                                                $isJualRow = (trim((string)($pengiriman['metode_harga'] ?? 'harga_modal')) === 'harga_jual');
                                                $isIncomingRow = ((int)($pengiriman['target_store_id'] ?? 0) === (int)$storeId);
                                                $isOutgoingRow = ((int)($pengiriman['source_store_id'] ?? $pengiriman['store_id'] ?? 0) === (int)$storeId);
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></strong>
                                                        <?php if ($isIncomingRow): ?>
                                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">Masuk</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Keluar</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></td>
                                                    <td><?php echo htmlspecialchars($pengiriman['toko_asal']); ?></td>
                                                    <td><?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?></td>
                                                    <td>
                                                        <span class="status-badge status-<?php echo str_replace(' ', '', strtolower($pengiriman['status'])); ?>">
                                                            <?php echo $pengiriman['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?php echo $isJualRow ? 'bg-primary' : 'bg-success'; ?>">
                                                            <?php echo $isJualRow ? 'Harga Jual' : 'Harga Modal'; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo format_qty_no_trailing($pengiriman['total_jumlah']); ?> unit</td>
                                                    <td>Rp <?php echo number_format((float)($pengiriman['ongkos_kirim'] ?? 0), 0, ',', '.'); ?></td>
                                                    <td><strong style="color: #059669;">Rp <?php echo number_format((float)($pengiriman['total_harga'] ?? 0), 0, ',', '.'); ?></strong></td>
                                                    <td class="text-center">
                                                        <div class="btn-group">
                                                            <a href="view_pengiriman_antar_toko.php?id=<?php echo $pengiriman['id']; ?>" class="btn btn-sm btn-outline-primary" title="Detail & Audit">
                                                                <i class="fas fa-file-alt"></i>
                                                            </a>
                                                            <button type="button" class="btn btn-sm btn-info text-white print-pengiriman-btn" data-id="<?php echo $pengiriman['id']; ?>" title="Lihat Preview / Cetak">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                            <?php if ($isIncomingRow && $pengiriman['status'] === 'Dikirim'): ?>
                                                                <button type="button" class="btn btn-sm btn-success fw-bold" onclick="openReceiveDeliveryModal(<?php echo (int)$pengiriman['id']; ?>)" title="Periksa & Terima Barang">
                                                                    <i class="fas fa-box-open me-1"></i>Terima
                                                                </button>
                                                            <?php endif; ?>
                                                            <?php if ($isOutgoingRow && $pengiriman['status'] === 'Draft'): ?>
                                                                <button type="button" class="btn btn-sm btn-success" onclick="confirmDeliverySend(<?php echo (int)$pengiriman['id']; ?>)" title="Konfirmasi Kirim">
                                                                    <i class="fas fa-paper-plane"></i>
                                                                </button>
                                                                <a href="edit_pengiriman_antar_toko.php?id=<?php echo $pengiriman['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                                <button class="btn btn-sm btn-danger delete-pengiriman-btn" data-id="<?php echo $pengiriman['id']; ?>" title="Hapus">
                                                                    <i class="fas fa-trash"></i>
                                                                </button>
                                                            <?php endif; ?>
                                                        </div>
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
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Print Pengiriman & Bagikan -->
    <div class="modal fade" id="printPengirimanModal" tabindex="-1" aria-labelledby="printPengirimanLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius: 15px; overflow: hidden;">
                <div class="modal-header d-flex justify-content-between align-items-center text-white" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); padding: 12px 16px;">
                    <h5 class="modal-title mb-0" id="printPengirimanLabel" style="font-size: 15.5px; font-weight: 700;">
                        <i class="fas fa-truck me-2"></i> Preview Pengiriman Barang
                    </h5>
                    <div class="d-flex align-items-center flex-wrap gap-1">
                        <button type="button" class="btn btn-sm btn-light text-primary fw-bold" id="btnDownloadDeliveryPhoto" onclick="downloadDeliveryPreviewImage(this)" title="Download Foto PNG">
                            <i class="fas fa-image me-1"></i> Foto
                        </button>
                        <button type="button" class="btn btn-sm btn-light text-danger fw-bold" id="btnDownloadDeliveryPdf" onclick="downloadDeliveryPreviewPdf(this)" title="Download PDF">
                            <i class="fas fa-file-pdf me-1"></i> PDF
                        </button>
                        <button type="button" class="btn btn-sm btn-light text-success fw-bold" id="btnShareDeliveryPhoto" onclick="shareDeliveryPreviewImage()" title="Bagikan Foto">
                            <i class="fas fa-share-alt me-1"></i> Bagikan
                        </button>
                        <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body" style="background: #f1f5f9;">
                    <div id="printPreviewContent" style="background: white; padding: 18px; border: 1px solid #ddd; border-radius: 6px; max-height: 60vh; overflow-y: auto;">
                        <!-- Print preview akan diisi dengan JavaScript -->
                    </div>
                </div>
                <div class="modal-footer justify-content-center flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i> Tutup
                    </button>
                    <button type="button" class="btn btn-primary btn-sm px-3 fw-bold" id="printBtnModal">
                        <i class="fas fa-print me-1"></i> Cetak
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Penerimaan Barang Transfer (Toko Penerima) -->
    <div class="modal fade" id="receiveDeliveryModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-success text-white py-2 px-3">
                    <h5 class="modal-title mb-0 fw-bold"><i class="fas fa-box-open me-2"></i>Konfirmasi Penerimaan Barang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="receiveDeliveryBody">
                    <div class="text-center py-4 text-muted">Memuat detail pengiriman...</div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success fw-bold" id="btnSubmitReceiveDelivery" onclick="submitReceiveDelivery()" disabled>
                        <i class="fas fa-check-circle me-1"></i> Konfirmasi Terima Barang
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'templates/mobile_crud_detail_modal.php'; ?>
    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/jquery-ui/jquery-ui.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script>
        function openPengirimanMobileSheet(el) {
            if (!window.MobileCrudList || !el) return;
            const d = el.dataset;
            const actions = [
                {
                    label: 'Lihat Preview',
                    icon: 'fas fa-eye',
                    btnClass: 'btn-info text-white',
                    onClick: function() {
                        const btn = document.querySelector('#pengirimanMainTable .print-pengiriman-btn[data-id="' + d.id + '"]');
                        if (btn) btn.click();
                        else window.location.href = 'view_pengiriman_antar_toko.php?id=' + encodeURIComponent(d.id);
                    }
                },
                {
                    label: 'Print',
                    icon: 'fas fa-print',
                    btnClass: 'btn-secondary',
                    onClick: function() {
                        const btn = document.querySelector('#pengirimanMainTable .print-pengiriman-btn[data-id="' + d.id + '"]');
                        if (btn) btn.click();
                    }
                }
            ];
            if (d.incoming === '1' && (d.status || '').toLowerCase() === 'dikirim') {
                actions.unshift({
                    label: 'Terima Barang',
                    icon: 'fas fa-box-open',
                    btnClass: 'btn-success fw-bold',
                    onClick: function() { openReceiveDeliveryModal(d.id); }
                });
            }
            if (d.outgoing === '1' && (d.status || '').toLowerCase() === 'draft') {
                actions.push({
                    label: 'Konfirmasi Kirim',
                    icon: 'fas fa-paper-plane',
                    btnClass: 'btn-success',
                    onClick: function() { confirmDeliverySend(d.id); }
                });
                actions.push({
                    label: 'Edit',
                    icon: 'fas fa-edit',
                    btnClass: 'btn-warning',
                    onClick: function() { window.location.href = 'edit_pengiriman_antar_toko.php?id=' + encodeURIComponent(d.id); }
                });
                actions.push({
                    label: 'Hapus',
                    icon: 'fas fa-trash',
                    btnClass: 'btn-danger',
                    onClick: function() {
                        const btn = document.querySelector('#pengirimanMainTable .delete-pengiriman-btn[data-id="' + d.id + '"]');
                        if (btn) btn.click();
                    }
                });
            }
            window.MobileCrudList.openDetailSheet({
                title: d.nomor,
                subtitle: d.asal + ' -> ' + d.tujuan,
                avatar: '🚚',
                avatarTone: 'tone-green',
                badgeText: d.status,
                badgeClass: d.statusClass || 'status-muted',
                fields: [
                    { label: 'No. Pengiriman', value: d.nomor },
                    { label: 'Tanggal', value: d.tanggal },
                    { label: 'Toko Asal', value: d.asal },
                    { label: 'Toko Tujuan', value: d.tujuan },
                    { label: 'Metode Harga', value: d.metode || 'Harga Modal' },
                    { label: 'Total Barang', value: d.qty },
                    { label: 'Ongkos Kirim', value: d.ongkir || 'Rp 0' },
                    { label: 'Total Pengiriman', value: d.total, valueClass: 'text-success fw-bold' }
                ],
                actions: actions
            });
        }
    </script>
    <script>
        // Pass toko list & default toko asal to JavaScript
        const tokoList = <?php echo json_encode(array_values($toko_list), JSON_UNESCAPED_UNICODE); ?>;
        const defaultTokoAsal = <?php echo json_encode($nama_toko, JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="assets/js/modules/delivery/pengiriman-antar-toko.js?v=<?php echo time(); ?>"></script>

    <?php
    $settings = $storeSettings;
    $printer_type = $settings['printer_pengiriman_type'] ?? 'large';
    $nama_printer = ($printer_type === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
    ?>
    <script>
        window.PRINTER_CONFIG = {
            printerName: <?php echo json_encode($nama_printer); ?>,
            printerType: <?php echo json_encode($printer_type); ?>
        };

        // Print functionality untuk Pengiriman Antar Toko
        var currentPengirimanData = window.currentPengirimanData || null;
        var isPengirimanSubmitting = window.isPengirimanSubmitting || false;

        function parsePengirimanNumber(value, fallback = 0) {
            const parsed = parseFloat(value);
            return Number.isFinite(parsed) ? parsed : fallback;
        }

        function resetPengirimanFormAfterSuccess() {
            const formEl = document.getElementById('pengiriman-form');
            if (formEl) {
                formEl.reset();
            }

            if (typeof deliveryCart !== 'undefined') {
                deliveryCart = [];
                window.deliveryCart = deliveryCart;
                if (typeof clearDeliveryDraftStorage === 'function') {
                    clearDeliveryDraftStorage();
                }
                if (typeof renderDeliveryCart === 'function') {
                    renderDeliveryCart();
                }
            }

            $('#pengiriman-form').find('input[name="items_json"]').remove();
            $('#items-container').empty();
            $('#total_jumlah').val('0');
            $('#totalQtySummary').text('0');
            $('#totalCostSummary').text('Rp 0');
            $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name');
            $('#entryDeliveryProductSelect').val('');
            $('#entryDeliveryStockInfo').text('');
            $('#entryDeliveryPriceInfo').text('');
            $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');

            const today = new Date().toISOString().slice(0, 10);
            $('#tanggal_pengiriman').val(today);
        }

        function openBrowserPrintDialog(htmlContent) {
            const popup = window.open('', '_blank', 'width=900,height=700');
            if (!popup) {
                if (typeof showAlertDialog === 'function') showAlertDialog('Popup diblokir browser. Izinkan popup untuk melanjutkan cetak.', { tone: 'warning' });
                else alert('Popup diblokir browser. Izinkan popup untuk melanjutkan cetak.');
                return;
            }

            popup.document.open();
            popup.document.write(htmlContent);
            popup.document.close();
            popup.focus();

            const doPrint = function() {
                try {
                    let autoClosed = false;
                    const closePopup = function() {
                        if (autoClosed) return;
                        autoClosed = true;
                        try {
                            popup.close();
                        } catch (e) {}
                    };

                    popup.onafterprint = closePopup;
                    setTimeout(closePopup, 2500);
                    popup.print();
                } catch (error) {
                    console.error('Gagal membuka dialog print browser:', error);
                }
            };

            if (popup.document.readyState === 'complete') {
                doPrint();
            } else {
                popup.onload = doPrint;
            }
        }

        // Submit handler dikelola terpusat di assets/js/modules/delivery/pengiriman-antar-toko.js

        // Print dari daftar pengiriman
        $(document).on('click', '.print-pengiriman-btn', function(e) {
            e.preventDefault();
            const pengirimanId = $(this).data('id');

            if (!pengirimanId) {
                if (typeof showAlertDialog === 'function') showAlertDialog('Data pengiriman tidak ditemukan.', { tone: 'warning' });
                else alert('Data pengiriman tidak ditemukan');
                return;
            }

            $.ajax({
                url: 'api/get_pengiriman_antar_toko.php',
                type: 'GET',
                dataType: 'json',
                data: { id: pengirimanId },
                success: function(response) {
                    if (response.success) {
                        currentPengirimanData = response;
                        showPrintModal(response.pengiriman, response.items);
                    } else {
                        const msg = response.message || 'Gagal memuat data pengiriman';
                        if (typeof showAlertDialog === 'function') showAlertDialog(msg, { tone: 'error' });
                        else alert('❌ Error: ' + msg);
                    }
                },
                error: function() {
                    if (typeof showAlertDialog === 'function') showAlertDialog('Gagal memuat data pengiriman.', { tone: 'error' });
                    else alert('❌ Gagal memuat data pengiriman');
                }
            });
        });
        
        function showPrintModal(pengiriman, items) {
            // Build HTML for print preview
            let html = generatePrintHTML(pengiriman, items);
            $('#printPreviewContent').html(html);
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('printPengirimanModal'));
            modal.show();
        }
        
        function generatePrintHTML(pengiriman, items) {
            const tanggal = new Date(pengiriman.tanggal_pengiriman).toLocaleDateString('id-ID');
            const nama_toko = <?php echo json_encode($nama_toko, JSON_UNESCAPED_UNICODE); ?>;
            const alamat_toko = <?php echo json_encode($alamat_toko, JSON_UNESCAPED_UNICODE); ?>;

            const extractKgFromName = (productName) => {
                const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
                return match ? parseFloat(match[1]) : null;
            };
            
            const hasAnyModalKg = items.some((item) => {
                const kg = extractKgFromName(item.nama_produk);
                return kg && kg > 0 && parseFloat(item.harga_beli || 0) > 0;
            });

            let itemsHTML = '';
            let totalSubtotal = 0;
            
            items.forEach((item, index) => {
                const subtotal = parseFloat(item.subtotal || 0);
                const jumlah = parseFloat(item.jumlah || 0);
                const hargaBeli = parseFloat(item.harga_beli || 0);
                const kg = extractKgFromName(item.nama_produk);
                const hargaModalPerKg = (kg && kg > 0 && hargaBeli > 0)
                    ? `Rp ${(hargaBeli / kg).toLocaleString('id-ID')}`
                    : '-';
                totalSubtotal += subtotal;
                
                itemsHTML += `
                    <tr>
                        <td>${index + 1}</td>
                        <td>${item.kode || '-'}</td>
                        <td>${item.nama_produk || '-'}</td>
                        <td style="text-align: right; padding-right: 14px; white-space: nowrap;">${jumlah.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}</td>
                        <td style="padding-left: 14px; white-space: nowrap;">${item.satuan_display || item.satuan || 'unit'}</td>
                        ${hasAnyModalKg ? `<td>${hargaModalPerKg}</td>` : ''}
                        <td style="text-align: right;">Rp ${parseFloat(item.harga_per_unit || 0).toLocaleString('id-ID')}</td>
                        <td style="text-align: right;">Rp ${parseInt(subtotal).toLocaleString('id-ID')}</td>
                    </tr>
                `;
            });
            
            const metodeLabel = (String(pengiriman.metode_harga || 'harga_modal') === 'harga_jual') ? 'Harga Jual' : 'Harga Modal';
            const ongkosKirim = Math.max(0, parseFloat(pengiriman.ongkos_kirim || 0) || 0);
            const totalPengiriman = totalSubtotal + ongkosKirim;

            return `
                <div style="font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4;">
                    <div style="text-align: center; margin-bottom: 20px;">
                        <h3 style="margin: 0; font-size: 14px;">${nama_toko}</h3>
                        ${alamat_toko ? `<p style="margin: 4px 0; font-size: 10px;">${alamat_toko}</p>` : ''}
                        <p style="margin: 5px 0; font-size: 11px; font-weight: 700;">PENGIRIMAN ANTAR TOKO</p>
                    </div>
                    
                    <div style="border-bottom: 2px solid #000; margin-bottom: 15px;"></div>
                    
                    <table style="width: 100%; margin-bottom: 15px;">
                        <tr>
                            <td style="width: 50%;"><strong>Nomor Pengiriman:</strong></td>
                            <td>${pengiriman.nomor_pengiriman}</td>
                        </tr>
                        <tr>
                            <td><strong>Tanggal Pengiriman:</strong></td>
                            <td>${tanggal}</td>
                        </tr>
                        <tr>
                            <td><strong>Toko Asal:</strong></td>
                            <td>${pengiriman.toko_asal}</td>
                        </tr>
                        <tr>
                            <td><strong>Toko Tujuan:</strong></td>
                            <td>${pengiriman.toko_tujuan}</td>
                        </tr>
                        <tr>
                            <td><strong>Metode Harga:</strong></td>
                            <td>${metodeLabel}</td>
                        </tr>
                        <tr>
                            <td><strong>Dibuat Oleh:</strong></td>
                            <td>${pengiriman.pembuat_nama || 'Pengguna tidak diketahui'}</td>
                        </tr>
                        <tr>
                            <td><strong>Status:</strong></td>
                            <td>${String(pengiriman.status || 'Dikirim').toUpperCase()}</td>
                        </tr>
                    </table>
                    
                    <div style="border-bottom: 1px solid #000; margin-bottom: 10px;"></div>
                    
                    <table style="width: 100%; margin-bottom: 15px; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid #000;">
                                <th style="text-align: left; padding: 5px;">No</th>
                                <th style="text-align: left; padding: 5px;">Kode Produk</th>
                                <th style="text-align: left; padding: 5px;">Nama Produk</th>
                                <th style="text-align: right; padding: 5px 14px 5px 5px; width: 85px;">Qty</th>
                                <th style="text-align: left; padding: 5px 5px 5px 14px; width: 90px;">Satuan</th>
                                ${hasAnyModalKg ? '<th style="text-align: left; padding: 5px;">Harga Modal/kg</th>' : ''}
                                <th style="text-align: right; padding: 5px;">Harga/Unit</th>
                                <th style="text-align: right; padding: 5px;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${itemsHTML}
                            <tr style="border-top: 1px solid #000;">
                                <td colspan="${hasAnyModalKg ? 7 : 6}" style="text-align: right; padding: 6px 5px;">Total Barang:</td>
                                <td style="text-align: right; padding: 6px 5px;">Rp ${Math.round(totalSubtotal).toLocaleString('id-ID')}</td>
                            </tr>
                            <tr>
                                <td colspan="${hasAnyModalKg ? 7 : 6}" style="text-align: right; padding: 4px 5px;">Ongkos Kirim:</td>
                                <td style="text-align: right; padding: 4px 5px;">Rp ${Math.round(ongkosKirim).toLocaleString('id-ID')}</td>
                            </tr>
                            <tr style="border-top: 1px solid #000; font-weight: bold;">
                                <td colspan="${hasAnyModalKg ? 7 : 6}" style="text-align: right; padding: 8px 5px;">TOTAL PENGIRIMAN:</td>
                                <td style="text-align: right; padding: 8px 5px;">Rp ${Math.round(totalPengiriman).toLocaleString('id-ID')}</td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <div style="border-bottom: 2px solid #000; margin-bottom: 15px;"></div>
                    
                    ${pengiriman.keterangan ? `<p><strong>Keterangan:</strong> ${pengiriman.keterangan}</p>` : ''}

                    <div style="margin-top: 24px; display: flex; justify-content: space-between; gap: 24px;">
                        <div style="flex: 1; text-align: center;">
                            <div style="font-size: 11px; font-weight: bold;">Pengirim</div>
                            <div style="height: 44px;">&nbsp;</div>
                            <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 10px;">(...........................)</div>
                            <div style="font-size: 10px; font-weight: 600; margin-top: 2px;">${pengiriman.toko_asal || '-'}</div>
                        </div>
                        <div style="flex: 1; text-align: center;">
                            <div style="font-size: 11px; font-weight: bold;">Penerima</div>
                            <div style="height: 44px;">&nbsp;</div>
                            <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 10px;">(...........................)</div>
                            <div style="font-size: 10px; font-weight: 600; margin-top: 2px;">${pengiriman.toko_tujuan || '-'}</div>
                        </div>
                    </div>
                    
                    <div style="text-align: center; margin-top: 30px; font-size: 10px; color: #666;">
                        <p>Dicetak: ${new Date().toLocaleDateString('id-ID')} ${new Date().toLocaleTimeString('id-ID')}</p>
                    </div>
                </div>
            `;
        }
        
        // Print button
        $('#printBtnModal').on('click', function() {
            const previewEl = document.getElementById('printPreviewContent');
            const printContent = previewEl ? previewEl.innerHTML : '';

            if (!printContent || printContent.trim() === '') {
                if (typeof showAlertDialog === 'function') showAlertDialog('Konten pengiriman tidak ditemukan!', { tone: 'warning' });
                else alert('Konten pengiriman tidak ditemukan!');
                return;
            }

            const htmlContent = `
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>Pengiriman Antar Toko</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                    </style>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `;

            const modalEl = document.getElementById('printPengirimanModal');
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.hide();

            setTimeout(function() {
                openBrowserPrintDialog(htmlContent);
            }, 220);
        });

        function previewCurrentDeliveryDraft() {
            const cart = Array.isArray(window.deliveryCart) ? window.deliveryCart : [];
            if (cart.length === 0) {
                if (typeof showAlertDialog === 'function') showAlertDialog('Keranjang pengiriman masih kosong. Tambahkan minimal 1 produk untuk melihat preview.', { tone: 'warning' });
                else alert('Keranjang pengiriman masih kosong. Tambahkan minimal 1 produk untuk melihat preview.');
                return;
            }
            const targetSel = document.getElementById('target_store_id');
            const targetLabel = targetSel && targetSel.selectedIndex >= 0 && targetSel.value
                ? targetSel.options[targetSel.selectedIndex].text.trim()
                : (document.getElementById('toko_tujuan')?.value || '-');
            const delObj = {
                nomor_pengiriman: 'DRAFT-PENGIRIMAN',
                tanggal_pengiriman: document.getElementById('tanggal_pengiriman')?.value || new Date().toISOString().slice(0, 10),
                toko_asal: document.getElementById('toko_asal')?.value || '-',
                toko_tujuan: targetLabel,
                metode_harga: (typeof getSelectedDeliveryPriceMethod === 'function') ? getSelectedDeliveryPriceMethod() : 'harga_modal',
                ongkos_kirim: (typeof getDeliveryOngkosKirim === 'function') ? getDeliveryOngkosKirim() : 0,
                keterangan: document.getElementById('keterangan')?.value || '',
                pembuat_nama: <?php echo json_encode((string)($_SESSION['username'] ?? '-')); ?>
            };
            const itemsList = cart.map(it => ({
                kode: it.kode || '-',
                nama_produk: it.nama_produk || it.nama || '-',
                jumlah: it.jumlah || 0,
                satuan_display: it.satuan || 'unit',
                harga_beli: it.harga_modal || it.harga_per_unit || 0,
                harga_per_unit: it.harga_per_unit || 0,
                subtotal: it.subtotal || ((parseFloat(it.jumlah || 0)) * (parseFloat(it.harga_per_unit || 0)))
            }));
            window.CURRENT_DELIVERY_DOC_NO = 'DRAFT_PENGIRIMAN';
            showPrintModal(delObj, itemsList);
        }

        function getDeliveryDocFileName() {
            const el = document.getElementById('printPreviewContent');
            const m = el ? (el.innerText || '').match(/Nomor Pengiriman:\s*([A-Za-z0-9_-]+)/i) : null;
            return 'Pengiriman_' + (m && m[1] ? m[1] : (window.CURRENT_DELIVERY_DOC_NO || 'Barang'));
        }

        function downloadDeliveryPreviewImage(btn) {
            if (window.PosDocShare) {
                window.PosDocShare.downloadImage('printPreviewContent', getDeliveryDocFileName(), btn || document.getElementById('btnDownloadDeliveryPhoto'));
            }
        }

        function downloadDeliveryPreviewPdf(btn) {
            if (window.PosDocShare) {
                window.PosDocShare.downloadPdf('printPreviewContent', getDeliveryDocFileName(), btn || document.getElementById('btnDownloadDeliveryPdf'));
            }
        }

        function openDeliveryWaModal() {
            if (!window.PosDocShare) return;
            const dlBtn = document.getElementById('docWaBtnDownload');
            if (dlBtn) {
                dlBtn.onclick = function() { downloadDeliveryPreviewImage(dlBtn); };
            }
            window.PosDocShare.openWaModal({ contentId: 'printPreviewContent' });
        }

        function shareDeliveryPreviewImage() {
            if (!window.PosDocShare) return;
            const name = getDeliveryDocFileName();
            window.PosDocShare.shareImage('printPreviewContent', name, 'Pengiriman Barang ' + name, 'Berikut dokumen Pengiriman Barang ' + name, null);
        }
    </script>
    <script src="assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="assets/vendor/html2canvas/html2canvas.min.js"></script>
    <script src="assets/js/modules/delivery/doc-preview-share.js?v=20261219b"></script>
    <script src="assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="assets/js/barcode-scanner.js?v=20261214"></script>
    <script src="assets/js/pos-table-pagination.js?v=20261226"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '#pengirimanMainTable tbody',
                    mobileSelector: '.mobile-crud-list',
                    label: 'pengiriman',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>
