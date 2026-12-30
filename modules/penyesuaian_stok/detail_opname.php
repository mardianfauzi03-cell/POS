<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

require_once __DIR__ . '/../../helpers/layout_helper.php';

// Define BASE_URL dynamically if not already defined
if (!defined('BASE_URL')) {
    define('BASE_URL', getAppBasePath() . '/');
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

enforceMenuAccess($conn, 'stock_adjustment');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$opname_id = intval($_GET['id'] ?? 0);
if ($opname_id <= 0) {
    header("Location: penyesuaian_stok.php");
    exit;
}

if (!function_exists('formatQtyDecPhp')) {
    function formatQtyDecPhp($val): string {
        $num = round((float)$val, 3);
        if (abs($num - round($num)) < 0.0005) {
            return (string)(int)round($num);
        }
        return rtrim(rtrim(number_format($num, 3, '.', ''), '0'), '.');
    }
}

// Get opname header + creator/approver names
$sql = "SELECT so.*,
               COALESCE(u_create.nama_pengguna, '-') AS creator_name,
               COALESCE(u_approve.nama_pengguna, '') AS approver_name
        FROM stok_opname so
        LEFT JOIN pengguna u_create ON so.dibuat_oleh = u_create.id
        LEFT JOIN pengguna u_approve ON so.disetujui_oleh = u_approve.id
        WHERE so.id = ? AND so.tenant_id = ? AND so.store_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iii", $opname_id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: penyesuaian_stok.php");
    exit;
}

$opname = $result->fetch_assoc();
$stmt->close();

// 1. Summary aggregate query (1 query cepat tanpa memuat ribuan baris ke PHP)
$sumStmt = $conn->prepare("SELECT
        COUNT(*) AS total_all,
        SUM(CASE WHEN sod.stok_fisik IS NULL THEN 1 ELSE 0 END) AS belum_input,
        SUM(CASE WHEN sod.stok_fisik IS NOT NULL AND ABS(sod.selisih) < 0.0005 THEN 1 ELSE 0 END) AS sesuai_count,
        SUM(CASE WHEN sod.stok_fisik IS NOT NULL AND sod.selisih > 0.0005 THEN 1 ELSE 0 END) AS bertambah_count,
        SUM(CASE WHEN sod.stok_fisik IS NOT NULL AND sod.selisih < -0.0005 THEN 1 ELSE 0 END) AS berkurang_count,
        SUM(CASE WHEN sod.stok_fisik IS NOT NULL AND ABS(sod.selisih) >= 0.0005 THEN 1 ELSE 0 END) AS ada_selisih,
        COALESCE(SUM(CASE WHEN sod.stok_fisik IS NOT NULL THEN sod.selisih * COALESCE(p.harga_beli, 0) ELSE 0 END), 0) AS total_selisih_rp
    FROM stok_opname_detail sod
    LEFT JOIN produk p ON sod.produk_id = p.id AND p.tenant_id = sod.tenant_id AND p.store_id = sod.store_id
    WHERE sod.opname_id = ? AND sod.tenant_id = ? AND sod.store_id = ?");
$total_all_items = 0;
$produk_belum_input = 0;
$total_sesuai = 0;
$total_bertambah = 0;
$total_berkurang = 0;
$total_selisih = 0;
$total_selisih_rupiah = 0.0;
if ($sumStmt) {
    $sumStmt->bind_param("iii", $opname_id, $tenantId, $storeId);
    $sumStmt->execute();
    $sr = $sumStmt->get_result()->fetch_assoc();
    if ($sr) {
        $total_all_items = (int)($sr['total_all'] ?? 0);
        $produk_belum_input = (int)($sr['belum_input'] ?? 0);
        $total_sesuai = (int)($sr['sesuai_count'] ?? 0);
        $total_bertambah = (int)($sr['bertambah_count'] ?? 0);
        $total_berkurang = (int)($sr['berkurang_count'] ?? 0);
        $total_selisih = (int)($sr['ada_selisih'] ?? 0);
        $total_selisih_rupiah = (float)($sr['total_selisih_rp'] ?? 0);
    }
    $sumStmt->close();
}

// 2. Muat HANYA 25 baris pertama di HTML awal agar render instan dan scan kamera tidak lag
$initial_per_page = 25;
$sql_detail = "SELECT sod.*, COALESCE(NULLIF(p.nama, ''), sod.nama_produk, '-') AS nama, p.kode, p.kode_bar, p.satuan_default, p.harga_beli,
                      COALESCE(sl.log_count, 0) AS log_count,
                      COALESCE(sl.last_user_name, '') AS last_user_name
               FROM stok_opname_detail sod
               LEFT JOIN produk p ON sod.produk_id = p.id AND p.tenant_id = sod.tenant_id AND p.store_id = sod.store_id
               LEFT JOIN (
                   SELECT opname_detail_id,
                          COUNT(*) AS log_count,
                          SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(user_name, '') ORDER BY id DESC SEPARATOR '||'), '||', 1) AS last_user_name
                   FROM stok_opname_scan_log
                   WHERE opname_id = ?
                   GROUP BY opname_detail_id
               ) sl ON sl.opname_detail_id = sod.id
               WHERE sod.opname_id = ? AND sod.tenant_id = ? AND sod.store_id = ?
               ORDER BY nama ASC
               LIMIT ?";
$stmt_detail = $conn->prepare($sql_detail);
$stmt_detail->bind_param("iiiii", $opname_id, $opname_id, $tenantId, $storeId, $initial_per_page);
$stmt_detail->execute();
$result_detail = $stmt_detail->get_result();

$detail_list = [];
while ($row = $result_detail->fetch_assoc()) {
    $detail_list[] = $row;
}
$stmt_detail->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Detail Stok Opname - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=20261214" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        @media (max-width: 1024px) { .main-content { margin-left: 0; } }
        .opname-mobile-cards { display: none; }
        @media (max-width: 767.98px) {
            .opname-table-wrapper { display: none !important; }
            .opname-mobile-cards { display: flex; flex-direction: column; gap: 10px; padding: 12px; }
            .opname-mobile-card {
                background: #fff;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                padding: 12px;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
                transition: border-color 0.2s, box-shadow 0.2s;
            }
            .opname-mobile-card.is-highlight {
                border-color: #16a34a;
                box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.15);
            }
            .opname-mobile-card-grid {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 8px;
                margin-top: 8px;
                padding-top: 8px;
                border-top: 1px dashed #e2e8f0;
                text-align: center;
            }
            .opname-mobile-metric-label { font-size: 0.72rem; color: #64748b; display: block; }
            .opname-mobile-metric-val { font-size: 0.95rem; font-weight: 700; }
        }
        .stok-fisik-col {
            min-width: 220px;
            width: 235px;
        }
        .stok-input-wrapper {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: nowrap;
            gap: 5px;
            width: 100%;
        }
        .total-stok-badge {
            min-width: 48px;
            padding: 6px 8px;
            font-size: 0.95rem;
            font-weight: 700;
            text-align: center;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s;
            user-select: none;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .total-stok-badge:hover {
            opacity: 0.9;
            transform: scale(1.05);
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        }
        .input-stok-tambah {
            text-align: center;
            width: 65px !important;
            min-width: 60px !important;
            max-width: 75px !important;
            flex: 0 0 65px !important;
            font-weight: 600;
            font-size: 0.9rem;
            padding: 5px 6px;
            border-radius: 6px;
            border: 1.5px dashed #198754;
            background-color: #f8fff9;
        }
        .input-stok-tambah:focus {
            border-color: #198754;
            border-style: solid;
            background-color: #fff;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
        }
        .input-stok-tambah::-webkit-outer-spin-button,
        .input-stok-tambah::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .input-stok-tambah[type=number] {
            -moz-appearance: textfield;
            appearance: textfield;
        }
        .selisih-badge { padding: 5px 10px; border-radius: 5px; }
        .selisih-plus { background-color: #d4edda; color: #155724; }
        .selisih-minus { background-color: #f8d7da; color: #721c24; }
        .product-row { padding: 10px 0; border-bottom: 1px solid #eee; transition: background-color 0.3s; }
        .row-highlight { animation: flashHighlight 2s ease-out; }
        @keyframes flashHighlight {
            0% { background-color: #a3cfbb !important; }
            50% { background-color: #d1e7dd !important; }
            100% { background-color: transparent !important; }
        }
        .opname-fab-scanner {
            position: fixed;
            bottom: calc(74px + env(safe-area-inset-bottom, 0px));
            right: 16px;
            width: 56px;
            height: 56px;
            z-index: 1040;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(25, 135, 84, 0.4);
            animation: pulseFab 2.5s infinite;
        }
        @keyframes pulseFab {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(25, 135, 84, 0.7); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 12px rgba(25, 135, 84, 0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(25, 135, 84, 0); }
        }
        .btn-scan-item {
            flex-shrink: 0 !important;
            padding: 4px 8px;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 33px;
            width: 33px;
        }
        .btn-scan-history {
            flex-shrink: 0 !important;
            padding: 3px 6px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 33px;
            gap: 3px;
            white-space: nowrap;
        }
        .log-item-row { border-bottom: 1px dashed #dee2e6; padding: 4px 0; }
        .log-item-row:last-child { border-bottom: none; }
        .page-title-wrap h2 { margin-bottom: 4px; }
        .opname-table-wrapper {
            max-height: 65vh;
            overflow-y: auto;
            overflow-x: auto;
        }
        .opname-table-wrapper thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #f8f9fa;
        }
        .nominal-amount {
            white-space: nowrap;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .nominal-plus { color: #155724; }
        .nominal-minus { color: #721c24; }
        .total-selisih-summary {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 16px 20px;
            background: #fff;
        }
        .total-selisih-summary h5 { margin-bottom: 4px; }
        .total-selisih-value {
            font-size: 1.6rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }
        .print-only { display: none; }
        @media print {
            @page { size: A4; margin: 6mm 6mm; }
            * { margin: 0 !important; padding: 0 !important; }
            html, body { height: auto !important; }
            body { background: #fff !important; font-size: 10px; line-height: 1.3; }
            .sidebar,
            .no-print,
            .no-print-col,
            .input-stok-tambah,
            .btn-scan-item,
            .btn-scan-history,
            .opname-fab-scanner {
                display: none !important;
            }
            .print-only { display: block !important; margin: 0 0 3mm 0; }
            .print-only h4 { font-size: 12px; margin-bottom: 1mm; }
            .print-only p { margin: 0; font-size: 9px; }
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
            }
            .container-lg {
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .card {
                border: 1px solid #999 !important;
                box-shadow: none !important;
                margin: 0 0 2mm 0 !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .card-header {
                background: #f5f5f5 !important;
                padding: 1mm 2mm !important;
                margin: 0 !important;
                font-size: 10px;
                font-weight: 700;
            }
            .card-body {
                padding: 1mm 2mm !important;
            }
            .total-selisih-summary {
                border: 1px solid #999 !important;
                border-radius: 0 !important;
                padding: 2mm !important;
                margin: 0 !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .total-selisih-summary h5,
            .total-selisih-summary p {
                margin: 0 !important;
                font-size: 9px;
            }
            .total-selisih-value {
                font-size: 11px !important;
                font-weight: 700;
            }
            .opname-table-wrapper {
                max-height: none !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .opname-table-wrapper thead th {
                position: static !important;
                background: #f5f5f5 !important;
            }
            .table {
                margin: 0 !important;
                font-size: 9px;
                line-height: 1.2;
            }
            .table th {
                padding: 1mm 1.5mm !important;
                font-weight: 700;
                text-align: left;
            }
            .table td {
                background: #fff !important;
                color: #000 !important;
                padding: 0.75mm 1.5mm !important;
                border: 0.5px solid #ddd !important;
            }
            .table th {
                border: 0.5px solid #999 !important;
            }
            .product-row { padding: 0 !important; border: none !important; }
            .text-center { text-align: center !important; }
            .text-end { text-align: right !important; }
            .text-muted { color: #666 !important; }
            input.form-control {
                border: 0 !important;
                padding: 0 !important;
                min-height: auto !important;
                background: transparent !important;
                box-shadow: none !important;
                font-size: 9px;
            }
            .badge {
                padding: 0.5mm 1mm !important;
                font-size: 8px;
            }
            .nominal-amount {
                white-space: nowrap;
                font-size: 9px;
                font-weight: 700;
            }
            .page-title-wrap { margin: 0 !important; padding: 0 !important; }
        }
        .summary-cards .card {
            height: 100%;
        }
        @media (max-width: 767.98px) {
            .summary-cards .card-body {
                padding: 14px 10px;
            }
            .summary-cards h5 {
                font-size: 1.05rem;
                margin-bottom: 6px;
            }
            .summary-cards p {
                font-size: 0.84rem;
            }
        }
        /* Styling Modal Pilihan Filter Cetak SO */
        .print-filter-card {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #fff;
        }
        .print-filter-card:hover {
            border-color: #0d6efd;
            background: #f8fbff;
            transform: translateY(-1px);
        }
        .print-filter-card.active,
        .print-filter-card:has(input:checked) {
            border-color: #0d6efd;
            background: #eff6ff;
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.12);
        }
        .print-filter-card .filter-icon-box {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            flex-shrink: 0;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-lg mt-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3 page-title-wrap no-print">
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-outline-secondary d-md-none" id="menuToggle" type="button" aria-label="Buka Menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h2><i class="fas fa-clipboard-list text-success"></i> Detail Stok Opname</h2>
                        <p class="text-muted mb-0">Input stok fisik dan pantau selisih kuantitas serta nilai rupiah</p>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <div class="btn-group">
                        <button type="button" class="btn btn-primary" onclick="openModalFilterCetak('a4')">
                            <i class="fas fa-print me-1"></i> Cetak Hasil SO
                        </button>
                        <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" title="Pilihan Cepat Filter Cetak">
                            <span class="visually-hidden">Toggle Dropdown</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow">
                            <li><h6 class="dropdown-header"><i class="fas fa-filter me-1"></i> Filter Cetak Cepat (A4)</h6></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="executeOpnamePrint('all', 'a4')"><i class="fas fa-boxes me-2 text-primary"></i> Cetak Semua Produk</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="executeOpnamePrint('minus', 'a4')"><i class="fas fa-arrow-down me-2 text-danger"></i> Cetak Item Minus</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="executeOpnamePrint('plus', 'a4')"><i class="fas fa-arrow-up me-2 text-success"></i> Cetak Item Plus</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="executeOpnamePrint('top20_minus', 'a4')"><i class="fas fa-sort-amount-down me-2 text-danger"></i> Cetak 20 Item Minus Terbesar</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="executeOpnamePrint('top20_plus', 'a4')"><i class="fas fa-sort-amount-up me-2 text-success"></i> Cetak 20 Item Plus Terbesar</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="openModalFilterCetak('a4')"><i class="fas fa-sliders-h me-2 text-secondary"></i> Pengaturan & Pratinjau Lengkap...</a></li>
                        </ul>
                    </div>
                    <button type="button" class="btn btn-dark" onclick="openModalFilterCetak('thermal')">
                        <i class="fas fa-receipt me-1"></i> Cetak Struk 58mm
                    </button>
                    <a href="penyesuaian_stok.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar
                    </a>
                </div>
            </div>

            <div class="print-only mb-3">
                <h4 class="mb-1">Hasil Stok Opname</h4>
                <p class="mb-0"><strong>No. Opname:</strong> <?php echo htmlspecialchars($opname['nomor_opname']); ?></p>
                <p class="mb-0"><strong>Tanggal Opname:</strong> <?php echo date('d/m/Y', strtotime($opname['tanggal_opname'])); ?></p>
                <p class="mb-0"><strong>Dicetak:</strong> <?php echo date('d/m/Y H:i'); ?></p>
            </div>

            <!-- Header Info -->
            <?php
                $counted_items = max(0, $total_all_items - $produk_belum_input);
                $progress_pct = $total_all_items > 0 ? round(($counted_items / $total_all_items) * 100) : 0;
            ?>
            <div class="card mb-3 no-print border-0 shadow-sm">
                <div class="card-body">
                    <div class="row align-items-center g-2">
                        <div class="col-md-6">
                            <h4 class="mb-1 fw-bold"><?php echo htmlspecialchars($opname['nomor_opname']); ?></h4>
                            <div class="d-flex flex-wrap align-items-center gap-2 text-muted small">
                                <span>
                                    <strong>Status:</strong>
                                    <span class="badge bg-<?php 
                                        echo $opname['status'] === 'draft' ? 'secondary' : 
                                             ($opname['status'] === 'proses' ? 'warning text-dark' : 
                                              ($opname['status'] === 'selesai' ? 'success' : 'danger'));
                                    ?>">
                                        <?php echo ucfirst($opname['status']); ?>
                                    </span>
                                </span>
                                <span>&bull; <strong>Dibuat:</strong> <?php echo htmlspecialchars($opname['creator_name'] ?? '-'); ?></span>
                                <?php if (!empty($opname['approver_name'])): ?>
                                    <span>&bull; <strong>Disetujui:</strong> <?php echo htmlspecialchars($opname['approver_name']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($opname['approval_reference'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><?php echo htmlspecialchars($opname['approval_reference']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <div class="small mb-1">
                                <strong>Tanggal:</strong> <?php echo date('d/m/Y', strtotime($opname['tanggal_opname'])); ?>
                                &nbsp;|&nbsp;
                                <strong>Progress:</strong> <span id="headerProgressText"><?php echo $counted_items; ?> / <?php echo $total_all_items; ?></span> produk (<span id="headerProgressPct"><?php echo $progress_pct; ?>%</span>)
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar bg-success" id="headerProgressBar" role="progressbar" style="width: <?php echo $progress_pct; ?>%;" aria-valuenow="<?php echo $progress_pct; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Info Cards -->
            <div class="row g-2 mb-3 summary-cards no-print">
                <div class="col-6 col-md">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 class="mb-0 fw-bold" id="sumCardTotal"><?php echo $total_all_items; ?></h5>
                            <small class="text-muted">Total Produk</small>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 class="mb-0 fw-bold text-warning" id="sumCardUnfilled"><?php echo $produk_belum_input; ?></h5>
                            <small class="text-muted">Belum Diisi</small>
                        </div>
                    </div>
                </div>
                <div class="col-4 col-md">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 class="mb-0 fw-bold text-success" id="sumCardMatch"><?php echo $total_sesuai; ?></h5>
                            <small class="text-muted">Sesuai</small>
                        </div>
                    </div>
                </div>
                <div class="col-4 col-md">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 class="mb-0 fw-bold text-primary" id="sumCardPlus"><?php echo $total_bertambah; ?></h5>
                            <small class="text-muted">Bertambah (+)</small>
                        </div>
                    </div>
                </div>
                <div class="col-4 col-md">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 class="mb-0 fw-bold text-danger" id="sumCardMinus"><?php echo $total_berkurang; ?></h5>
                            <small class="text-muted">Berkurang (-)</small>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="card text-center h-100">
                        <div class="card-body py-2 px-2">
                            <h5 id="sumCardRp" class="mb-0 fw-bold <?php echo $total_selisih_rupiah >= 0 ? 'text-success' : 'text-danger'; ?>">
                                <?php echo ($total_selisih_rupiah >= 0 ? '+' : '-'); ?>Rp <?php echo number_format(abs($total_selisih_rupiah), 0, ',', '.'); ?>
                            </h5>
                            <small class="text-muted">Estimasi Selisih (Rp)</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Barcode Scanner & Search Bar Toolbar (Gaya Menu Produk: Cari & Scan Cepat) -->
            <div class="card mb-3 no-print border-primary border-opacity-25 shadow-sm">
                <div class="card-body p-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-7 col-lg-8">
                            <div class="input-group">
                                <input type="text" class="form-control" id="opnameBarcodeInput" placeholder="Cari kode, barcode, atau nama barang..." autocomplete="off">
                                <button class="btn btn-outline-primary btn-barcode-scan fw-semibold d-flex align-items-center gap-2" type="button" id="btnScanOpname" title="Scan Barcode Kamera HP">
                                    <i class="fas fa-camera"></i>
                                    <span class="d-none d-sm-inline">Scan</span>
                                </button>
                                <button class="btn btn-outline-secondary" type="button" id="btnClearBarcode" title="Hapus pencarian">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <small class="text-muted mt-1 d-block">
                                <i class="fas fa-info-circle text-primary"></i> Klik nama produk untuk input/detail SO, atau scan barcode untuk langsung masuk ke input stok fisik.
                            </small>
                        </div>
                        <div class="col-md-5 col-lg-4 text-md-end d-flex gap-2 justify-content-md-end flex-wrap">
                            <select id="opnameFilterStatus" class="form-select form-select-sm w-auto flex-grow-1 flex-md-grow-0">
                                <option value="all">Semua Produk (<?php echo $total_all_items; ?>)</option>
                                <option value="unfilled">Belum Diisi (<?php echo $produk_belum_input; ?>)</option>
                                <option value="match">Sesuai (<?php echo $total_sesuai; ?>)</option>
                                <option value="plus">Bertambah / + (<?php echo $total_bertambah; ?>)</option>
                                <option value="minus">Berkurang / - (<?php echo $total_berkurang; ?>)</option>
                                <option value="diff">Semua Selisih (<?php echo $total_selisih; ?>)</option>
                                <option value="filled">Sudah Diisi</option>
                            </select>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="refreshOpnameData()" title="Muat ulang data terbaru dari server">
                                <i class="fas fa-sync-alt" id="refreshIcon"></i> Sinkronkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Product Input Table -->
            <div class="card">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="mb-0">Daftar Hitung Stok Fisik</h5>
                    <span class="badge bg-secondary" id="tableFilteredCount">Menampilkan <?php echo count($detail_list); ?> dari <?php echo $total_all_items; ?> produk</span>
                </div>
                <div class="opname-mobile-cards no-print" id="opnameMobileCards">
                    <?php foreach ($detail_list as $detail): ?>
                        <?php
                            $mStokSis = round((float)($detail['stok_sistem'] ?? 0), 3);
                            $mHasFisik = $detail['stok_fisik'] !== null && $detail['stok_fisik'] !== '';
                            $mStokFis = $mHasFisik ? round((float)$detail['stok_fisik'], 3) : null;
                            $mSelisih = $mHasFisik ? round((float)($detail['selisih'] ?? 0), 3) : 0.0;
                            $mStatusText = !$mHasFisik ? 'Belum Diisi' : (abs($mSelisih) < 0.0005 ? 'Sesuai' : ($mSelisih > 0 ? 'Bertambah' : 'Berkurang'));
                            $mStatusCls = !$mHasFisik ? 'bg-warning-subtle text-warning-emphasis' : (abs($mSelisih) < 0.0005 ? 'bg-success-subtle text-success' : ($mSelisih > 0 ? 'bg-primary-subtle text-primary' : 'bg-danger-subtle text-danger'));
                        ?>
                        <div class="opname-mobile-card" id="mobile-card-detail-<?php echo $detail['id']; ?>" onclick="openInputModalByDetailId(<?php echo $detail['id']; ?>)">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($detail['nama']); ?></div>
                                    <div class="small text-muted">
                                        <?php echo htmlspecialchars($detail['kode'] ?: '-'); ?>
                                        <?php if (!empty($detail['kode_bar'])): ?>
                                            &bull; <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($detail['kode_bar']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="badge <?php echo $mStatusCls; ?>"><?php echo $mStatusText; ?></span>
                            </div>
                            <div class="opname-mobile-card-grid">
                                <div>
                                    <span class="opname-mobile-metric-label">Sistem</span>
                                    <span class="opname-mobile-metric-val text-info"><?php echo formatQtyDecPhp($mStokSis); ?></span>
                                </div>
                                <div>
                                    <span class="opname-mobile-metric-label">Fisik</span>
                                    <span class="opname-mobile-metric-val text-primary"><?php echo $mHasFisik ? formatQtyDecPhp($mStokFis) : '-'; ?></span>
                                </div>
                                <div>
                                    <span class="opname-mobile-metric-label">Selisih</span>
                                    <span class="opname-mobile-metric-val <?php echo !$mHasFisik ? 'text-muted' : ($mSelisih > 0 ? 'text-success' : ($mSelisih < 0 ? 'text-danger' : 'text-secondary')); ?>">
                                        <?php echo $mHasFisik ? (($mSelisih > 0 ? '+' : '') . formatQtyDecPhp($mSelisih)) : '-'; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small">
                                <span class="text-muted">
                                    <?php if (!empty($detail['last_user_name'])): ?>
                                        <i class="fas fa-user-check text-primary"></i> <?php echo htmlspecialchars($detail['last_user_name']); ?>
                                    <?php else: ?>
                                        <i class="fas fa-hand-pointer"></i> Tap untuk hitung
                                    <?php endif; ?>
                                </span>
                                <span class="btn btn-sm btn-outline-primary py-0 px-2">Edit / Hitung</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="table-responsive opname-table-wrapper">
                    <table class="table table-hover mb-0 mobile-opname-table" id="opnameTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 200px;">Produk</th>
                                <th style="width: 100px;" class="text-center">Stok Sistem</th>
                                <th class="text-center stok-fisik-col">Stok Fisik</th>
                                <th style="width: 100px;" class="text-center">Selisih</th>
                                <th style="width: 160px;" class="text-end">Jumlah</th>
                                <th>Keterangan</th>
                                <th style="width: 80px;" class="no-print-col text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="opnameTableBody">
                            <?php foreach ($detail_list as $detail): ?>
                                <?php
                                    $stok_sistem_dec = round((float)($detail['stok_sistem'] ?? 0), 3);
                                    $has_fisik_row = $detail['stok_fisik'] !== null && $detail['stok_fisik'] !== '';
                                    $stok_fisik_dec = $has_fisik_row ? round((float)$detail['stok_fisik'], 3) : null;
                                    $selisih_qty = round((float)($detail['selisih'] ?? 0), 3);
                                    $harga_modal = floatval($detail['harga_beli'] ?? 0);
                                    $nominal_selisih = $selisih_qty * $harga_modal;
                                    $log_count = intval($detail['log_count'] ?? 0);
                                ?>
                                <tr class="product-row" 
                                    id="row-detail-<?php echo $detail['id']; ?>"
                                    data-detail-id="<?php echo $detail['id']; ?>"
                                    data-produk-id="<?php echo $detail['produk_id']; ?>"
                                    data-nama="<?php echo htmlspecialchars(strtolower($detail['nama'] ?? '')); ?>"
                                    data-kode="<?php echo htmlspecialchars(strtolower($detail['kode'] ?? '')); ?>"
                                    data-barcode="<?php echo htmlspecialchars($detail['kode_bar'] ?? ''); ?>"
                                    data-stok-sistem="<?php echo $stok_sistem_dec; ?>"
                                    data-harga-beli="<?php echo floatval($detail['harga_beli'] ?? 0); ?>"
                                    data-satuan="<?php echo htmlspecialchars($detail['satuan_default'] ?? 'pcs'); ?>"
                                    data-stok-fisik="<?php echo $has_fisik_row ? $stok_fisik_dec : ''; ?>">
                                    <td class="mobile-opname-product-cell" onclick="openInputModalByDetailId(<?php echo $detail['id']; ?>)" style="cursor:pointer;">
                                        <strong class="text-primary"><?php echo htmlspecialchars($detail['nama']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($detail['kode']); ?></small>
                                        <?php if (!empty($detail['kode_bar'])): ?>
                                            <span class="badge bg-light text-dark border ms-1"><i class="fas fa-barcode"></i> <?php echo htmlspecialchars($detail['kode_bar']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($detail['last_user_name'])): ?>
                                            <div class="small text-muted mt-1"><i class="fas fa-user-check text-primary"></i> <?php echo htmlspecialchars($detail['last_user_name']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center" data-label="Stok Sistem">
                                        <span class="badge bg-info" title="Stok menurut sistem">
                                            <?php echo formatQtyDecPhp($stok_sistem_dec); ?>
                                        </span>
                                    </td>
                                    <td data-label="Stok Fisik">
                                        <div class="stok-input-wrapper">
                                            <span class="total-stok-badge badge <?php echo $has_fisik_row ? 'bg-primary' : 'bg-light text-muted border'; ?>" 
                                                  id="badge-total-<?php echo $detail['id']; ?>"
                                                  onclick="openInputModalByDetailId(<?php echo $detail['id']; ?>)"
                                                  title="Total fisik saat ini (Klik untuk rincian / koreksi)">
                                                <?php echo $has_fisik_row ? formatQtyDecPhp($stok_fisik_dec) : '-'; ?>
                                            </span>
                                            <input type="number" class="form-control form-control-sm input-stok-tambah" 
                                                   data-detail-id="<?php echo $detail['id']; ?>"
                                                   placeholder="+ Qty"
                                                   min="0.001" step="any"
                                                   autocomplete="off"
                                                   title="Ketik angka untuk menambah fisik, tekan Enter">
                                            <button type="button" class="btn btn-sm btn-outline-success btn-scan-item" 
                                                    onclick="openInputModalByDetailId(<?php echo $detail['id']; ?>)" 
                                                    title="Input Fisik & Akumulasi (Scan / Koreksi)">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-info btn-scan-history <?php echo $log_count > 0 ? '' : 'd-none'; ?>" 
                                                    id="btn-log-<?php echo $detail['id']; ?>"
                                                    onclick="showScanHistoryModal(<?php echo $detail['id']; ?>)" 
                                                    title="Lihat riwayat inputan multi-user">
                                                <i class="fas fa-history"></i> <span class="badge bg-info p-1 log-counter"><?php echo $log_count; ?></span>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="text-center cell-selisih" data-label="Selisih">
                                        <?php if ($has_fisik_row && abs($selisih_qty) >= 0.0005): ?>
                                            <span class="selisih-badge <?php echo $selisih_qty > 0 ? 'selisih-plus' : 'selisih-minus'; ?>">
                                                <?php echo ($selisih_qty > 0 ? '+' : '') . formatQtyDecPhp($selisih_qty); ?>
                                            </span>
                                        <?php elseif ($has_fisik_row): ?>
                                            <span class="badge bg-secondary">0</span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end cell-nominal" data-label="Nilai Selisih">
                                        <?php if ($detail['stok_fisik'] !== null && $detail['selisih'] != 0): ?>
                                            <span class="nominal-amount <?php echo $nominal_selisih >= 0 ? 'nominal-plus' : 'nominal-minus'; ?>">
                                                <?php echo ($nominal_selisih >= 0 ? '+' : '-'); ?>Rp <?php echo number_format(abs($nominal_selisih), 0, ',', '.'); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">Rp 0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Keterangan">
                                        <input type="text" class="form-control form-control-sm cell-keterangan" 
                                               placeholder="Catatan..." 
                                               value="<?php echo htmlspecialchars($detail['keterangan'] === 'Input langsung tabel' ? '' : ($detail['keterangan'] ?? '')); ?>"
                                               onchange="updateKeterangan(<?php echo $detail['id']; ?>, <?php echo $opname_id; ?>, this.value, this)">
                                    </td>
                                    <td class="no-print-col text-center" data-label="Aksi">
                                        <button class="btn btn-sm btn-outline-danger" onclick="removeDetailItem(this)" title="Hapus item dari opname">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-light d-flex justify-content-between align-items-center flex-wrap gap-2 no-print" id="opnamePaginationBar" style="display: none !important;">
                    <small class="text-muted" id="opnamePageInfo">Menampilkan 0 dari 0 produk</small>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="btnOpnamePrev" onclick="changeOpnamePage(-1)">&laquo; Sebelumnya</button>
                        <button type="button" class="btn btn-outline-secondary" id="btnOpnameNext" onclick="changeOpnamePage(1)">Berikutnya &raquo;</button>
                    </div>
                </div>
            </div>

            <div class="total-selisih-summary mt-4">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h5><i class="fas fa-wallet text-success"></i> Total Selisih Rupiah</h5>
                        <p class="text-muted mb-0">Akumulasi nilai selisih berdasarkan selisih kuantitas x harga modal</p>
                    </div>
                    <div class="total-selisih-value <?php echo $total_selisih_rupiah >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php echo ($total_selisih_rupiah >= 0 ? '+' : '-'); ?>Rp <?php echo number_format(abs($total_selisih_rupiah), 0, ',', '.'); ?>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-4 d-flex flex-wrap gap-2 no-print pb-5 mobile-admin-actions-bar">
                <?php if (in_array($opname['status'], ['draft', 'proses'], true)): ?>
                    <button type="button" class="btn btn-success btn-lg" onclick="approveOpname(<?php echo $opname_id; ?>)" 
                            id="approveBtn"
                            <?php if ($produk_belum_input > 0): ?>disabled title="Lengkapi semua input terlebih dahulu (<?php echo $produk_belum_input; ?> produk)"<?php else: ?>title="Review ringkasan & setujui opname"<?php endif; ?>>
                        <i class="fas fa-check-double"></i> Review &amp; Setujui
                    </button>
                    <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/edit_opname.php?id=<?php echo $opname_id; ?>" class="btn btn-warning btn-lg">
                        <i class="fas fa-edit"></i> Edit Opname
                    </a>
                <?php endif; ?>
                
                <a href="penyesuaian_stok.php" class="btn btn-secondary btn-lg">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
                
                <?php if (in_array($opname['status'], ['draft', 'proses'], true)): ?>
                    <button type="button" class="btn btn-danger btn-lg ms-auto" onclick="deleteOpname(<?php echo $opname_id; ?>)">
                        <i class="fas fa-trash"></i> Hapus Opname
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Floating Action Button for Mobile & Tablet Scanner -->
    <button type="button" class="btn btn-success rounded-circle shadow-lg d-lg-none opname-fab-scanner no-print" id="btnFabScanOpname" title="Scan Barcode">
        <i class="fas fa-camera fa-lg"></i>
    </button>

    <!-- Modal Input Stok Fisik & Akumulasi (Multi-User) -->
    <div class="modal fade" id="modalInputFisik" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-success text-white py-3">
                    <h5 class="modal-title d-flex align-items-center gap-2 mb-0">
                        <i class="fas fa-barcode"></i>
                        <span>Input Stok Fisik</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Info Produk -->
                    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                        <div>
                            <h5 class="mb-1 fw-bold text-dark" id="modalProdukNama">-</h5>
                            <div class="text-muted small">
                                <span id="modalProdukKode">-</span>
                                <span id="modalProdukBarcode" class="badge bg-secondary ms-1"></span>
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="small text-muted d-block">Stok Sistem</span>
                            <span class="badge bg-info fs-6" id="modalStokSistem">0</span>
                            <span class="small text-muted d-block" id="modalSatuan">pcs</span>
                        </div>
                    </div>

                    <!-- Alert Transparansi Input Sebelumnya (Multi-User) -->
                    <div id="modalPreviousAlert" class="alert alert-info py-2 px-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="small fw-bold d-block text-secondary"><i class="fas fa-users text-primary"></i> Inputan Sebelumnya:</span>
                                <span id="modalPreviousTotalText" class="fs-5 fw-bold text-primary">0 pcs</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-link text-decoration-none" id="btnToggleRecentLogs" onclick="toggleModalRecentLogs()">
                                <i class="fas fa-history"></i> <span id="textToggleLogs">Rincian</span> <i class="fas fa-chevron-down" id="chevronLogs"></i>
                            </button>
                        </div>
                        <!-- Breakdown recent logs list -->
                        <div id="modalRecentLogsContainer" class="mt-2 pt-2 border-top border-info border-opacity-25 small" style="display: none; max-height: 120px; overflow-y: auto;">
                            <ul class="list-unstyled mb-0" id="modalRecentLogsList">
                                <!-- Populated dynamically -->
                            </ul>
                        </div>
                    </div>

                    <!-- Form Input Fisik -->
                    <form id="formInputFisik" onsubmit="event.preventDefault(); submitStokFisik(false);">
                        <input type="hidden" id="modalOpnameDetailId" value="">
                        <input type="hidden" id="modalProdukId" value="">

                        <!-- Mode Selection -->
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted text-uppercase mb-1">Metode Penghitungan:</label>
                            <div class="btn-group w-100" role="group">
                                <input type="radio" class="btn-check" name="inputMode" id="modeTambah" value="tambah" checked onchange="updateAccumulationPreview()">
                                <label class="btn btn-outline-success" for="modeTambah">
                                    <i class="fas fa-plus-circle"></i> Tambah / Akumulasi (+)
                                </label>

                                <input type="radio" class="btn-check" name="inputMode" id="modeSet" value="set" onchange="updateAccumulationPreview()">
                                <label class="btn btn-outline-secondary" for="modeSet">
                                    <i class="fas fa-edit"></i> Koreksi / Ganti Total
                                </label>
                            </div>
                        </div>

                        <!-- Jumlah Input -->
                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark d-flex justify-content-between mb-1">
                                <span id="labelJumlahInput">Jumlah Fisik yang Dihitung Sekarang:</span>
                                <span class="text-muted small" id="unitHelper">pcs</span>
                            </label>
                            <div class="input-group input-group-lg">
                                <button class="btn btn-outline-secondary" type="button" onclick="adjustModalQty(-1)"><i class="fas fa-minus"></i></button>
                                <input type="number" class="form-control text-center fw-bold fs-3" id="inputModalJumlah" value="" placeholder="Masukkan jumlah..." min="0" step="any" inputmode="decimal" required autocomplete="off" oninput="updateAccumulationPreview()" onfocus="this.select()">
                                <button class="btn btn-outline-secondary" type="button" onclick="adjustModalQty(1)"><i class="fas fa-plus"></i></button>
                            </div>
                        </div>

                        <!-- Live Accumulation Preview Banner -->
                        <div class="card bg-light border-0 p-2 mb-3 text-center" id="accumulationPreviewCard">
                            <div class="small text-muted" id="previewFormulaText">Belum ada jumlah yang diinput</div>
                            <div class="fw-bold fs-5 text-dark" id="previewTotalFisikText">Total Stok Fisik: -</div>
                            <div class="small text-muted" id="previewSelisihText">Masukkan angka untuk melihat estimasi selisih</div>
                        </div>

                        <!-- Lokasi & Catatan -->
                        <div class="row g-2 mb-3">
                            <div class="col-12 col-sm-5">
                                <label class="form-label small text-muted mb-1" for="inputModalLokasi">Pilih Lokasi (Opsional):</label>
                                <select class="form-select form-select-sm" id="inputModalLokasi">
                                    <option value="">-- Pilih Lokasi --</option>
                                    <option value="toko">Toko</option>
                                    <option value="gudang">Gudang</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-7">
                                <label class="form-label small text-muted mb-1" for="inputModalKeterangan">Catatan (Opsional):</label>
                                <input type="text" class="form-control form-control-sm" id="inputModalKeterangan" placeholder="Kondisi barang, rak belakang...">
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-success btn-lg fw-bold" id="btnSimpanFisik">
                                <i class="fas fa-check-circle me-1"></i> Simpan & Akumulasikan
                            </button>
                            <button type="button" class="btn btn-outline-success" onclick="submitStokFisik(true)">
                                <i class="fas fa-camera me-1"></i> Simpan & Lanjut Scan Berikutnya
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Riwayat Log Scan (Multi-User Audit) -->
    <div class="modal fade" id="modalHistoryLogs" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow">
                <div class="modal-header bg-info text-white py-3">
                    <h5 class="modal-title d-flex align-items-center gap-2 mb-0">
                        <i class="fas fa-history"></i>
                        <span>Riwayat Scan & Input Fisik</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-2 pb-2 border-bottom">
                        <strong id="historyProdukNama" class="d-block">-</strong>
                        <small class="text-muted" id="historyProdukKode">-</small>
                    </div>
                    <div id="historyLogsContent" style="max-height: 350px; overflow-y: auto;">
                        <!-- Populated dynamically -->
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Review & Setujui Stok Opname -->
    <div class="modal fade" id="modalReviewApprove" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-success text-white py-3">
                    <h5 class="modal-title mb-0"><i class="fas fa-clipboard-check me-2"></i>Review Sebelum Setujui Stok Opname</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3 p-md-4" id="reviewApproveBody">
                    <div class="text-center py-4 text-muted">
                        <div class="spinner-border text-success mb-2" role="status"></div>
                        <div>Memuat ringkasan &amp; memeriksa mutasi stok berjalan...</div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success fw-bold" id="btnConfirmApprove" onclick="confirmApproveOpname()" disabled>
                        <i class="fas fa-check-circle me-1"></i> Setujui &amp; Terapkan Penyesuaian
                    </button>
                </div>
            </div>
        </div>
    </div>
        </div>
    </div>

    <!-- Modal Pilihan Filter Cetak Hasil SO -->
    <div class="modal fade" id="modalFilterCetakSO" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content shadow">
                <div class="modal-header bg-primary text-white py-3">
                    <h5 class="modal-title d-flex align-items-center gap-2 mb-0">
                        <i class="fas fa-print"></i>
                        <span>Pilih Filter Cetak Hasil Stok Opname</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3 p-md-4">
                    <p class="text-muted mb-3">
                        Pilih jenis filter data yang ingin dicetak ke laporan fisik ataupun struk thermal:
                    </p>

                    <div class="d-flex flex-column gap-2 mb-3" id="printFilterOptionsList">
                        <!-- Opsi 1: Cetak Semua -->
                        <label class="print-filter-card d-flex align-items-center justify-content-between" for="filterOptAll">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="printFilterChoice" id="filterOptAll" value="all" checked onchange="updatePrintModalPreview()">
                                <div class="filter-icon-box bg-primary bg-opacity-10 text-primary">
                                    <i class="fas fa-boxes"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark">Cetak Semua Produk</div>
                                    <small class="text-muted">Mencetak seluruh produk dalam daftar stok opname</small>
                                </div>
                            </div>
                            <span class="badge bg-primary rounded-pill px-3 py-2" id="badgeModalCountAll">0 produk</span>
                        </label>

                        <!-- Opsi 2: Cetak Item Minus Saja -->
                        <label class="print-filter-card d-flex align-items-center justify-content-between" for="filterOptMinus">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="printFilterChoice" id="filterOptMinus" value="minus" onchange="updatePrintModalPreview()">
                                <div class="filter-icon-box bg-danger bg-opacity-10 text-danger">
                                    <i class="fas fa-arrow-down"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-danger">Cetak Item Minus (Selisih &lt; 0)</div>
                                    <small class="text-muted">Hanya item dengan fisik kurang dari sistem (kehilangan/defisit)</small>
                                </div>
                            </div>
                            <span class="badge bg-danger rounded-pill px-3 py-2" id="badgeModalCountMinus">0 produk</span>
                        </label>

                        <!-- Opsi 3: Cetak Item Plus Saja -->
                        <label class="print-filter-card d-flex align-items-center justify-content-between" for="filterOptPlus">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="printFilterChoice" id="filterOptPlus" value="plus" onchange="updatePrintModalPreview()">
                                <div class="filter-icon-box bg-success bg-opacity-10 text-success">
                                    <i class="fas fa-arrow-up"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-success">Cetak Item Plus (Selisih &gt; 0)</div>
                                    <small class="text-muted">Hanya item dengan fisik lebih dari sistem (kelebihan/surplus)</small>
                                </div>
                            </div>
                            <span class="badge bg-success rounded-pill px-3 py-2" id="badgeModalCountPlus">0 produk</span>
                        </label>

                        <!-- Opsi 4: Cetak 20 Item Minus Terbesar -->
                        <label class="print-filter-card d-flex align-items-center justify-content-between" for="filterOptTopMinus">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="printFilterChoice" id="filterOptTopMinus" value="top20_minus" onchange="updatePrintModalPreview()">
                                <div class="filter-icon-box bg-danger bg-opacity-10 text-danger">
                                    <i class="fas fa-sort-amount-down"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-danger">Cetak 20 Item Minus Terbesar</div>
                                    <small class="text-muted">20 item dengan kehilangan terbesar, diurutkan dari minus tertinggi</small>
                                </div>
                            </div>
                            <span class="badge bg-danger rounded-pill px-3 py-2" id="badgeModalCountTopMinus">Top 20</span>
                        </label>

                        <!-- Opsi 5: Cetak 20 Item Plus Terbesar -->
                        <label class="print-filter-card d-flex align-items-center justify-content-between" for="filterOptTopPlus">
                            <div class="d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="radio" name="printFilterChoice" id="filterOptTopPlus" value="top20_plus" onchange="updatePrintModalPreview()">
                                <div class="filter-icon-box bg-success bg-opacity-10 text-success">
                                    <i class="fas fa-sort-amount-up"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-success">Cetak 20 Item Plus Terbesar</div>
                                    <small class="text-muted">20 item dengan surplus fisik tertinggi, diurutkan dari plus terbesar</small>
                                </div>
                            </div>
                            <span class="badge bg-success rounded-pill px-3 py-2" id="badgeModalCountTopPlus">Top 20</span>
                        </label>
                    </div>

                    <!-- Pilihan Format Cetak -->
                    <div class="card bg-light border-0 p-3 mb-3">
                        <label class="form-label fw-bold mb-2 small text-uppercase text-muted">Format Pencetakan:</label>
                        <div class="d-flex gap-4 flex-wrap">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="printFormatChoice" id="formatA4" value="a4" checked>
                                <label class="form-check-label fw-semibold" for="formatA4">
                                    <i class="fas fa-file-alt text-primary me-1"></i> Laporan Standar (A4 / HVS)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="printFormatChoice" id="formatThermal" value="thermal">
                                <label class="form-check-label fw-semibold" for="formatThermal">
                                    <i class="fas fa-receipt text-dark me-1"></i> Struk Thermal (58mm)
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Live Summary Preview -->
                    <div class="border rounded p-3 bg-white" id="printFilterSummaryPreview">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">Target Filter:</span>
                            <strong id="previewPrintTitle" class="text-primary">Semua Produk</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">Jumlah Baris Produk:</span>
                            <strong id="previewPrintCount">0 produk</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted small">Total Selisih Rupiah:</span>
                            <strong id="previewPrintTotalNominal" class="text-dark">Rp 0</strong>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary fw-bold px-4" id="btnExecutePrint" onclick="onExecutePrintFromModal()">
                        <i class="fas fa-print me-1"></i> Cetak Sekarang
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <script>
        const opnameHeaderInfo = {
            nomor: <?php echo json_encode($opname['nomor_opname'] ?? '-'); ?>,
            tanggal: <?php echo json_encode(date('d/m/Y', strtotime($opname['tanggal_opname'] ?? 'now'))); ?>,
            status: <?php echo json_encode(ucfirst($opname['status'] ?? '-')); ?>,
            userName: <?php echo json_encode($_SESSION['username'] ?? 'Petugas'); ?>
        };

        let modalFilterCetakInstance = null;

        // ==========================================
        // EKSTRAKSI & FILTER DATA CETAK OPNAME
        // ==========================================
        function getOpnameItemsFromDOM() {
            const rows = document.querySelectorAll('#opnameTableBody tr.product-row');
            const items = [];

            rows.forEach((row, idx) => {
                const id = row.getAttribute('data-detail-id');
                const nama = row.querySelector('strong')?.textContent?.trim() || '';
                const kode = row.querySelector('small')?.textContent?.trim() || '';
                const barcode = row.getAttribute('data-barcode') || '';
                const stokSistem = parseInt(row.getAttribute('data-stok-sistem')) || 0;
                const stokFisikAttr = row.getAttribute('data-stok-fisik');
                const isFilled = (stokFisikAttr !== '' && stokFisikAttr !== null);
                const stokFisik = isFilled ? parseInt(stokFisikAttr) : null;
                const satuan = row.getAttribute('data-satuan') || 'pcs';
                const hargaBeli = parseFloat(row.getAttribute('data-harga-beli')) || 0;
                const selisih = isFilled ? (stokFisik - stokSistem) : 0;
                const nominal = selisih * hargaBeli;
                const keterangan = row.querySelector('.cell-keterangan')?.value?.trim() || '';

                items.push({
                    originalIndex: idx + 1,
                    id,
                    nama,
                    kode,
                    barcode,
                    stokSistem,
                    stokFisik,
                    isFilled,
                    satuan,
                    hargaBeli,
                    selisih,
                    nominal,
                    keterangan
                });
            });

            return items;
        }

        function getFilteredOpnameItems(filterType = 'all') {
            const allItems = getOpnameItemsFromDOM();
            let filtered = [];
            let title = '';
            let subtitle = '';

            switch (filterType) {
                case 'minus':
                    filtered = allItems.filter(item => item.isFilled && item.selisih < 0);
                    // Urutkan dari selisih paling negatif (minus terbesar)
                    filtered.sort((a, b) => a.selisih - b.selisih || a.nominal - b.nominal);
                    title = 'Item Minus Saja';
                    subtitle = 'Produk dengan selisih fisik minus (stok berkurang / selisih < 0)';
                    break;

                case 'plus':
                    filtered = allItems.filter(item => item.isFilled && item.selisih > 0);
                    // Urutkan dari selisih paling positif (plus terbesar)
                    filtered.sort((a, b) => b.selisih - a.selisih || b.nominal - a.nominal);
                    title = 'Item Plus Saja';
                    subtitle = 'Produk dengan selisih fisik plus (stok berlebih / selisih > 0)';
                    break;

                case 'top20_minus':
                    filtered = allItems.filter(item => item.isFilled && item.selisih < 0);
                    filtered.sort((a, b) => a.selisih - b.selisih || a.nominal - b.nominal);
                    filtered = filtered.slice(0, 20);
                    title = '20 Item Minus Terbesar';
                    subtitle = '20 produk dengan defisit/kehilangan tertinggi, diurutkan dari minus terbesar';
                    break;

                case 'top20_plus':
                    filtered = allItems.filter(item => item.isFilled && item.selisih > 0);
                    filtered.sort((a, b) => b.selisih - a.selisih || b.nominal - a.nominal);
                    filtered = filtered.slice(0, 20);
                    title = '20 Item Plus Terbesar';
                    subtitle = '20 produk dengan surplus/kelebihan tertinggi, diurutkan dari plus terbesar';
                    break;

                case 'all':
                default:
                    filtered = [...allItems];
                    title = 'Semua Produk';
                    subtitle = 'Seluruh produk dalam daftar stok opname';
                    break;
            }

            return {
                filterType,
                title,
                subtitle,
                items: filtered,
                totalItems: filtered.length,
                totalSelisihQty: filtered.reduce((acc, it) => acc + (it.selisih || 0), 0),
                totalSelisihNominal: filtered.reduce((acc, it) => acc + (it.nominal || 0), 0)
            };
        }

        // ==========================================
        // MODAL FILTER CETAK CONTROLLER
        // ==========================================
        function openModalFilterCetak(preferredFormat = 'a4') {
            const allItems = getOpnameItemsFromDOM();
            const minusItems = allItems.filter(it => it.isFilled && it.selisih < 0);
            const plusItems = allItems.filter(it => it.isFilled && it.selisih > 0);

            const badgeAll = document.getElementById('badgeModalCountAll');
            const badgeMinus = document.getElementById('badgeModalCountMinus');
            const badgePlus = document.getElementById('badgeModalCountPlus');
            const badgeTopMinus = document.getElementById('badgeModalCountTopMinus');
            const badgeTopPlus = document.getElementById('badgeModalCountTopPlus');

            if (badgeAll) badgeAll.textContent = `${allItems.length} produk`;
            if (badgeMinus) badgeMinus.textContent = `${minusItems.length} produk`;
            if (badgePlus) badgePlus.textContent = `${plusItems.length} produk`;
            if (badgeTopMinus) badgeTopMinus.textContent = `Top ${Math.min(20, minusItems.length)}`;
            if (badgeTopPlus) badgeTopPlus.textContent = `Top ${Math.min(20, plusItems.length)}`;

            // Set radio format
            if (preferredFormat === 'thermal') {
                const radioThermal = document.getElementById('formatThermal');
                if (radioThermal) radioThermal.checked = true;
            } else {
                const radioA4 = document.getElementById('formatA4');
                if (radioA4) radioA4.checked = true;
            }

            updatePrintModalPreview();

            if (!modalFilterCetakInstance) {
                const modalEl = document.getElementById('modalFilterCetakSO');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    modalFilterCetakInstance = new bootstrap.Modal(modalEl);
                }
            }
            if (modalFilterCetakInstance) {
                modalFilterCetakInstance.show();
            }
        }

        function updatePrintModalPreview() {
            const selectedRadio = document.querySelector('input[name="printFilterChoice"]:checked');
            const filterType = selectedRadio ? selectedRadio.value : 'all';
            const data = getFilteredOpnameItems(filterType);

            // Highlight active option card
            document.querySelectorAll('#printFilterOptionsList .print-filter-card').forEach(card => {
                const radio = card.querySelector('input[type="radio"]');
                if (radio && radio.checked) {
                    card.classList.add('active');
                } else {
                    card.classList.remove('active');
                }
            });

            const previewTitle = document.getElementById('previewPrintTitle');
            const previewCount = document.getElementById('previewPrintCount');
            const previewNominal = document.getElementById('previewPrintTotalNominal');
            const btnExecute = document.getElementById('btnExecutePrint');

            if (previewTitle) previewTitle.textContent = data.title;
            if (previewCount) previewCount.textContent = `${data.totalItems} produk ditemukan`;
            if (previewNominal) {
                const sign = data.totalSelisihNominal >= 0 ? '+' : '-';
                const formatted = 'Rp ' + Math.abs(data.totalSelisihNominal).toLocaleString('id-ID');
                previewNominal.textContent = `${sign}${formatted}`;
                previewNominal.className = data.totalSelisihNominal >= 0 ? 'text-success' : 'text-danger';
            }

            if (btnExecute) {
                if (data.totalItems === 0) {
                    btnExecute.disabled = true;
                    btnExecute.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i> Tidak Ada Data Produk';
                } else {
                    btnExecute.disabled = false;
                    btnExecute.innerHTML = '<i class="fas fa-print me-1"></i> Cetak Sekarang';
                }
            }
        }

        function onExecutePrintFromModal() {
            const selectedFilter = document.querySelector('input[name="printFilterChoice"]:checked')?.value || 'all';
            const selectedFormat = document.querySelector('input[name="printFormatChoice"]:checked')?.value || 'a4';

            if (modalFilterCetakInstance) {
                modalFilterCetakInstance.hide();
            }

            executeOpnamePrint(selectedFilter, selectedFormat);
        }

        function executeOpnamePrint(filterType = 'all', formatType = 'a4') {
            if (formatType === 'thermal') {
                printOpnameReceipt58mm(filterType);
            } else {
                printOpnameReportA4(filterType);
            }
        }

        // Backward compatibility
        function printOpnameResult() {
            openModalFilterCetak('a4');
        }

        // ==========================================
        // CETAK LAPORAN STANDAR A4 (FILTERABLE)
        // ==========================================
        function printOpnameReportA4(filterType = 'all') {
            const filterData = getFilteredOpnameItems(filterType);
            if (filterData.items.length === 0) {
                alert(`Tidak ada produk untuk dicetak pada filter "${filterData.title}".`);
                return;
            }

            const escapeHtml = (text) => String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');

            const formatRp = (val) => {
                const abs = Math.abs(Number(val) || 0);
                return 'Rp ' + abs.toLocaleString('id-ID');
            };

            const printTime = new Date().toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

            let rowsHtml = '';
            filterData.items.forEach((item, index) => {
                const selisihSign = item.selisih > 0 ? '+' : '';
                const nominalSign = item.nominal >= 0 ? '+' : '-';
                const selisihClass = item.selisih > 0 ? 'qty-plus' : (item.selisih < 0 ? 'qty-minus' : '');
                const nominalClass = item.nominal > 0 ? 'nom-plus' : (item.nominal < 0 ? 'nom-minus' : '');
                const barcodeText = item.barcode ? `<div style="font-size:8.5px; color:#555;"><i class="fas fa-barcode"></i> ${escapeHtml(item.barcode)}</div>` : '';
                const fisikText = item.isFilled ? `<strong>${item.stokFisik}</strong> ${escapeHtml(item.satuan)}` : '<span style="color:#999;">-</span>';
                const selisihText = item.isFilled ? `<span class="${selisihClass}">${selisihSign}${item.selisih} ${escapeHtml(item.satuan)}</span>` : '<span style="color:#999;">-</span>';
                const nominalText = (item.isFilled && item.nominal !== 0) ? `<span class="${nominalClass}">${nominalSign}${formatRp(item.nominal)}</span>` : '<span style="color:#666;">Rp 0</span>';

                rowsHtml += `
                    <tr>
                        <td class="text-center">${index + 1}</td>
                        <td>
                            <div style="font-weight:600;">${escapeHtml(item.kode)}</div>
                            ${barcodeText}
                        </td>
                        <td>
                            <div style="font-weight:700;">${escapeHtml(item.nama)}</div>
                        </td>
                        <td class="text-center">${item.stokSistem} ${escapeHtml(item.satuan)}</td>
                        <td class="text-center">${fisikText}</td>
                        <td class="text-center">${selisihText}</td>
                        <td class="text-end">${formatRp(item.hargaBeli)}</td>
                        <td class="text-end" style="font-weight:600;">${nominalText}</td>
                        <td style="font-size:9px;">${escapeHtml(item.keterangan || '-')}</td>
                    </tr>
                `;
            });

            const totalQtySign = filterData.totalSelisihQty > 0 ? '+' : '';
            const totalNomSign = filterData.totalSelisihNominal >= 0 ? '+' : '-';
            const totalNomClass = filterData.totalSelisihNominal >= 0 ? 'color:#0f5132;' : 'color:#842029;';

            const fullHtml = `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Hasil Stok Opname - ${escapeHtml(opnameHeaderInfo.nomor)} - ${escapeHtml(filterData.title)}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 8mm 10mm 8mm;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.3;
            color: #212529;
            background: #fff;
            padding: 4mm;
        }
        .header-wrap {
            border-bottom: 2px solid #212529;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .store-name {
            font-size: 15px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .doc-title {
            font-size: 13px;
            font-weight: 700;
            color: #0d6efd;
            margin-top: 2px;
        }
        .meta-grid {
            display: table;
            width: 100%;
            margin-top: 6px;
            font-size: 10px;
        }
        .meta-row {
            display: table-row;
        }
        .meta-cell {
            display: table-cell;
            padding: 1px 4px;
        }
        .meta-label {
            font-weight: 600;
            color: #555;
            width: 110px;
        }
        .meta-val {
            font-weight: 700;
        }
        .filter-tag {
            display: inline-block;
            background: #eef5ff;
            color: #0d6efd;
            padding: 1px 6px;
            border-radius: 3px;
            border: 1px solid #b6d4fe;
            font-weight: 700;
        }
        table.opname-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 9.5px;
        }
        table.opname-table th {
            background-color: #f1f3f5;
            border: 1px solid #333;
            padding: 4px 3px;
            font-weight: 700;
            text-align: center;
        }
        table.opname-table td {
            border: 1px solid #777;
            padding: 3px 3px;
            vertical-align: middle;
        }
        table.opname-table tr:nth-child(even) td {
            background-color: #fafafa;
        }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .qty-plus, .nom-plus { color: #0f5132; font-weight: 700; }
        .qty-minus, .nom-minus { color: #842029; font-weight: 700; }
        
        .summary-box {
            margin-top: 8px;
            border: 1px solid #333;
            padding: 6px 10px;
            background: #f8f9fa;
            display: flex;
            justify-content: space-between;
            align-items: center;
            page-break-inside: avoid;
        }
        .summary-box-title {
            font-weight: 700;
            font-size: 10px;
        }
        .summary-box-val {
            font-size: 12px;
            font-weight: 800;
        }
        .signatures {
            margin-top: 18px;
            display: table;
            width: 100%;
            text-align: center;
            page-break-inside: avoid;
        }
        .sig-col {
            display: table-cell;
            width: 33.33%;
            padding: 0 15px;
            vertical-align: top;
        }
        .sig-space {
            height: 40px;
        }
        .sig-line {
            border-bottom: 1px solid #000;
            margin: 0 10px;
        }
        .sig-name {
            font-weight: 700;
            margin-top: 3px;
            font-size: 9.5px;
        }
        .sig-role {
            font-size: 8.5px;
            color: #555;
        }
        .footer-note {
            margin-top: 10px;
            font-size: 8px;
            color: #777;
            display: flex;
            justify-content: space-between;
            border-top: 1px dashed #bbb;
            padding-top: 3px;
        }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="header-wrap">
        <div class="store-name"><?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></div>
        <div class="doc-title">LAPORAN HASIL STOK OPNAME</div>
        <div class="meta-grid">
            <div class="meta-row">
                <div class="meta-cell meta-label">No. Opname:</div>
                <div class="meta-cell meta-val">${escapeHtml(opnameHeaderInfo.nomor)}</div>
                <div class="meta-cell meta-label">Filter Laporan:</div>
                <div class="meta-cell meta-val"><span class="filter-tag">${escapeHtml(filterData.title)}</span></div>
            </div>
            <div class="meta-row">
                <div class="meta-cell meta-label">Tanggal Opname:</div>
                <div class="meta-cell meta-val">${escapeHtml(opnameHeaderInfo.tanggal)}</div>
                <div class="meta-cell meta-label">Jumlah Produk:</div>
                <div class="meta-cell meta-val">${filterData.totalItems} Produk</div>
            </div>
            <div class="meta-row">
                <div class="meta-cell meta-label">Status SO:</div>
                <div class="meta-cell meta-val">${escapeHtml(opnameHeaderInfo.status)}</div>
                <div class="meta-cell meta-label">Waktu Cetak:</div>
                <div class="meta-cell meta-val">${escapeHtml(printTime)} WIB</div>
            </div>
        </div>
    </div>

    <table class="opname-table">
        <thead>
            <tr>
                <th style="width: 25px;">No</th>
                <th style="width: 85px;">Kode</th>
                <th>Nama Produk</th>
                <th style="width: 65px;">Stok Sistem</th>
                <th style="width: 65px;">Stok Fisik</th>
                <th style="width: 70px;">Selisih Qty</th>
                <th style="width: 75px;">Harga Modal</th>
                <th style="width: 85px;">Nilai Selisih</th>
                <th style="width: 80px;">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            ${rowsHtml}
        </tbody>
    </table>

    <div class="summary-box">
        <div>
            <div class="summary-box-title">Total Selisih Kuantitas:</div>
            <div style="font-weight:700; font-size:11px;">${totalQtySign}${filterData.totalSelisihQty} item</div>
        </div>
        <div style="text-align: right;">
            <div class="summary-box-title">Total Akumulasi Selisih Rupiah:</div>
            <div class="summary-box-val" style="${totalNomClass}">
                ${totalNomSign}${formatRp(filterData.totalSelisihNominal)}
            </div>
        </div>
    </div>

    <div class="signatures">
        <div class="sig-col">
            <div class="sig-role">Petugas Opname</div>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-name">${escapeHtml(opnameHeaderInfo.userName)}</div>
        </div>
        <div class="sig-col">
            <div class="sig-role">Pemeriksa / Supervisor</div>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-name">( .................................... )</div>
        </div>
        <div class="sig-col">
            <div class="sig-role">Penanggung Jawab / Toko</div>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-name">( .................................... )</div>
        </div>
    </div>

    <div class="footer-note">
        <div>Dicetak melalui Aplikasi Kasir POS - Modul Penyesuaian Stok</div>
        <div>Halaman 1 / Laporan Resmi</div>
    </div>
</body>
</html>`;

            printHtmlViaIframe(fullHtml, `Laporan SO - ${escapeHtml(filterData.title)}`);
        }

        function printHtmlViaIframe(htmlContent, docTitle) {
            let iframe = document.getElementById('printOpnameHiddenIframe');
            if (iframe && iframe.parentNode) {
                iframe.parentNode.removeChild(iframe);
            }

            iframe = document.createElement('iframe');
            iframe.id = 'printOpnameHiddenIframe';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '10px';
            iframe.style.height = '10px';
            iframe.style.border = '0';
            iframe.style.opacity = '0.01';
            iframe.style.pointerEvents = 'none';
            document.body.appendChild(iframe);

            try {
                const iframeDoc = iframe.contentWindow.document;
                iframeDoc.open();
                iframeDoc.write(htmlContent);
                iframeDoc.close();

                setTimeout(() => {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (printErr) {
                        console.warn('Iframe print error, falling back to window.open:', printErr);
                        fallbackPrintWindow(htmlContent, docTitle);
                    }
                }, 350);
            } catch (e) {
                console.warn('Iframe access error, falling back to window.open:', e);
                fallbackPrintWindow(htmlContent, docTitle);
            }
        }

        function fallbackPrintWindow(htmlContent, docTitle) {
            const popup = window.open('', '_blank', 'width=900,height=700');
            if (!popup) {
                alert('Popup cetak diblokir browser. Izinkan popup untuk mencetak laporan.');
                return;
            }
            popup.document.open();
            popup.document.write(htmlContent);
            popup.document.close();
            setTimeout(() => {
                popup.focus();
                popup.print();
                popup.onafterprint = () => popup.close();
            }, 400);
        }

        // ==========================================
        // CETAK STRUK THERMAL 58mm (FILTERABLE)
        // ==========================================
        function printOpnameReceipt58mm(filterType = 'all') {
            const filterData = getFilteredOpnameItems(filterType);
            const items = filterData.items;

            if (items.length === 0) {
                alert(`Tidak ada produk yang memenuhi kriteria filter "${filterData.title}".`);
                return;
            }

            const popup = window.open('', '_blank', 'width=420,height=760');
            if (!popup) {
                alert('Popup cetak diblokir browser. Izinkan popup lalu coba lagi.');
                return;
            }

            const escapeHtml = (text) => String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');

            const formatRupiahPlain = (value) => {
                const abs = Math.abs(Number(value) || 0);
                return 'Rp ' + abs.toLocaleString('id-ID');
            };

            const rowsHtml = items.map((item, index) => {
                const nominal = Number(item.nominal) || 0;
                const signNominal = nominal >= 0 ? '+' : '-';
                const selisihQty = Number(item.selisih) || 0;
                const signQty = selisihQty >= 0 ? '+' : '';

                return `
                    <tr>
                        <td class="idx">${index + 1}</td>
                        <td>
                            <div class="name">${escapeHtml(item.nama)}</div>
                            <div class="meta">${escapeHtml(item.kode)} | Selisih: ${signQty}${selisihQty} ${escapeHtml(item.satuan)}</div>
                        </td>
                        <td class="amt">${signNominal}${formatRupiahPlain(nominal)}</td>
                    </tr>
                `;
            }).join('');

            const totalSign = Number(filterData.totalSelisihNominal) >= 0 ? '+' : '-';

            popup.document.open();
            popup.document.write(`
                <!doctype html>
                <html lang="id">
                <head>
                    <meta charset="utf-8">
                    <meta name="viewport" content="width=device-width, initial-scale=1">
                    <title>Struk SO 58mm - ${escapeHtml(filterData.title)}</title>
                    <style>
                        * { box-sizing: border-box; margin: 0; padding: 0; }
                        body {
                            font-family: 'Courier New', monospace;
                            width: 58mm;
                            color: #000;
                            padding: 4mm 3mm;
                            font-size: 10px;
                            line-height: 1.35;
                        }
                        .center { text-align: center; }
                        .title { font-weight: 700; font-size: 12px; }
                        .sub { font-size: 10px; }
                        .filter-note { font-size: 9px; font-weight: 700; padding: 2px 0; }
                        .line { border-top: 1px dashed #000; margin: 6px 0; }
                        table { width: 100%; border-collapse: collapse; }
                        td { vertical-align: top; padding: 2px 0; }
                        .idx { width: 14px; font-size: 9px; }
                        .name { font-weight: 700; }
                        .meta { font-size: 9px; }
                        .amt { width: 70px; text-align: right; font-weight: 700; }
                        .empty { text-align: center; padding: 6px 0; }
                        .total-box {
                            margin-top: 6px;
                            border-top: 1px dashed #000;
                            padding-top: 6px;
                            font-weight: 700;
                        }
                        .footer { margin-top: 8px; text-align: center; font-size: 9px; }
                        @media print {
                            @page { size: 58mm auto; margin: 0; }
                            body { width: 58mm; }
                        }
                    </style>
                </head>
                <body>
                    <div class="center">
                        <div class="title">HASIL STOK OPNAME</div>
                        <div class="sub"><?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></div>
                        <div class="filter-note">[ ${escapeHtml(filterData.title)} ]</div>
                    </div>

                    <div class="line"></div>
                    <div>No: ${escapeHtml(opnameHeaderInfo.nomor)}</div>
                    <div>Tgl: ${escapeHtml(opnameHeaderInfo.tanggal)}</div>
                    <div>Dicetak: ${new Date().toLocaleString('id-ID')}</div>
                    <div>Item Dicetak: ${items.length}</div>

                    <div class="line"></div>
                    <table>
                        ${rowsHtml}
                    </table>

                    <div class="total-box">
                        TOTAL SELISIH: ${totalSign}${formatRupiahPlain(filterData.totalSelisihNominal)}
                    </div>

                    <div class="footer">-- Akhir Struk --</div>
                </body>
                </html>
            `);
            popup.document.close();

            setTimeout(() => {
                popup.focus();
                popup.print();
                popup.onafterprint = () => popup.close();
                setTimeout(() => popup.close(), 1500);
            }, 400);
        }

        const currentOpnameId = <?php echo $opname_id; ?>;
        let produkBelumInput = <?php echo $produk_belum_input; ?>;
        let modalInputFisikInstance = null;
        let modalHistoryLogsInstance = null;
        let activeModalProduct = null;
        let searchDebounceTimer = null;

        // Audio Beep & Chime Generator via Web Audio API
        function playSuccessChime() {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                const now = ctx.currentTime;
                
                // Tone 1
                const osc1 = ctx.createOscillator();
                const gain1 = ctx.createGain();
                osc1.type = 'sine';
                osc1.frequency.setValueAtTime(659.25, now); // E5
                gain1.gain.setValueAtTime(0.12, now);
                gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.15);
                osc1.connect(gain1);
                gain1.connect(ctx.destination);
                osc1.start(now);
                osc1.stop(now + 0.15);

                // Tone 2
                const osc2 = ctx.createOscillator();
                const gain2 = ctx.createGain();
                osc2.type = 'sine';
                osc2.frequency.setValueAtTime(880, now + 0.08); // A5
                gain2.gain.setValueAtTime(0.15, now + 0.08);
                gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.3);
                osc2.connect(gain2);
                gain2.connect(ctx.destination);
                osc2.start(now + 0.08);
                osc2.stop(now + 0.3);
            } catch (e) {
                // Ignore audio errors
            }
        }

        function triggerHaptic(duration = 40) {
            if ('vibrate' in navigator) {
                try {
                    navigator.vibrate(duration);
                } catch (e) {}
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const modalInputEl = document.getElementById('modalInputFisik');
            if (modalInputEl && typeof bootstrap !== 'undefined') {
                modalInputFisikInstance = new bootstrap.Modal(modalInputEl);
                modalInputEl.addEventListener('shown.bs.modal', function() {
                    const input = document.getElementById('inputModalJumlah');
                    if (input) {
                        input.focus();
                        input.select();
                        setTimeout(() => { input.focus(); input.select(); }, 120);
                    }
                });
                modalInputEl.addEventListener('hidden.bs.modal', function() {
                    // Otomatis bersihkan kolom input barcode dan fokuskan kembali saat modal ditutup
                    const inputBarcode = document.getElementById('opnameBarcodeInput');
                    if (inputBarcode) {
                        inputBarcode.value = '';
                        filterOpnameTable();
                        setTimeout(() => inputBarcode.focus(), 150);
                    }
                });
            }

            const modalHistoryEl = document.getElementById('modalHistoryLogs');
            if (modalHistoryEl && typeof bootstrap !== 'undefined') {
                modalHistoryLogsInstance = new bootstrap.Modal(modalHistoryEl);
            }

            const modalFilterEl = document.getElementById('modalFilterCetakSO');
            if (modalFilterEl && typeof bootstrap !== 'undefined') {
                modalFilterCetakInstance = new bootstrap.Modal(modalFilterEl);
            }

            // Inisialisasi Scanner Kamera Barcode
            const btnScan = document.getElementById('btnScanOpname');
            const btnFab = document.getElementById('btnFabScanOpname');
            
            const scannerHandler = function(e) {
                if (e) e.preventDefault();
                const scanOptions = {
                    title: 'Scan Barcode Produk (Stok Opname)',
                    allowModeSwitch: true,
                    onScan: function(decodedText, _res, meta) {
                        if (meta && meta.mode === 'single' && typeof meta.runAfterClose === 'function') {
                            meta.runAfterClose(function() { handleScannedBarcode(decodedText); });
                        } else {
                            handleScannedBarcode(decodedText);
                        }
                    }
                };

                if (typeof window.openCameraBarcodeScanner === 'function') {
                    window.openCameraBarcodeScanner(scanOptions);
                } else if (typeof BarcodeScannerModule !== 'undefined' && typeof BarcodeScannerModule.open === 'function') {
                    BarcodeScannerModule.open(scanOptions);
                } else {
                    alert('Modul scanner barcode sedang dimuat. Silakan tunggu beberapa detik dan coba kembali.');
                }
            };

            if (btnScan) btnScan.addEventListener('click', scannerHandler);
            if (btnFab) btnFab.addEventListener('click', scannerHandler);

            // Input Barcode Manual / Scanner Gun (Hardware Barcode Reader)
            const inputBarcode = document.getElementById('opnameBarcodeInput');
            if (inputBarcode) {
                inputBarcode.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const val = this.value.trim();
                        // Otomatis kosongkan input barcode seketika agar siap untuk scan selanjutnya
                        this.value = '';
                        if (val) {
                            handleScannedBarcode(val);
                        }
                    }
                });

                // Live server-side search as user types (hanya fetch 25 baris, tetap instan untuk 3800+ produk)
                inputBarcode.addEventListener('input', function() {
                    clearTimeout(searchDebounceTimer);
                    searchDebounceTimer = setTimeout(() => {
                        opnameCurrentPage = 1;
                        loadOpnamePage(1);
                    }, 260);
                });

                // Auto-select text saat barcode input mendapat fokus
                inputBarcode.addEventListener('focus', function() {
                    this.select();
                });
            }

            // Auto-clean & submit addition pada .input-stok-tambah di tabel
            document.addEventListener('focusin', function(e) {
                if (e.target && e.target.classList.contains('input-stok-tambah')) {
                    e.target.value = ''; // Otomatis bersih seketika saat diklik / fokus
                }
            });
            document.addEventListener('keydown', function(e) {
                if (e.target && e.target.classList.contains('input-stok-tambah') && e.key === 'Enter') {
                    e.preventDefault();
                    submitDirectAddition(e.target);
                    e.target.blur();
                }
            });
            document.addEventListener('focusout', function(e) {
                if (e.target && e.target.classList.contains('input-stok-tambah')) {
                    if (e.target.value.trim() !== '') {
                        submitDirectAddition(e.target);
                    }
                }
            });

            const btnClear = document.getElementById('btnClearBarcode');
            if (btnClear && inputBarcode) {
                btnClear.addEventListener('click', function() {
                    inputBarcode.value = '';
                    filterOpnameTable();
                    inputBarcode.focus();
                });
            }

            // Status Filter Dropdown
            const filterSelect = document.getElementById('opnameFilterStatus');
            if (filterSelect) {
                filterSelect.addEventListener('change', () => {
                    opnameCurrentPage = 1;
                    loadOpnamePage(1);
                });
            }

            // Klik item produk pada tabel untuk membuka detail & input SO
            const tbodyEl = document.getElementById('opnameTableBody');
            if (tbodyEl) {
                tbodyEl.addEventListener('click', function(e) {
                    const firstCell = e.target.closest('td:first-child');
                    if (!firstCell) return;
                    const row = firstCell.closest('tr.product-row');
                    if (!row) return;
                    const did = parseInt(row.getAttribute('data-detail-id') || '0', 10);
                    if (did > 0) {
                        openInputModalByDetailId(did);
                    }
                });
            }

            // Inisialisasi bar pagination awal dari total server
            updateOpnamePaginationBar({
                page: 1,
                per_page: OPNAME_PAGE_SIZE,
                total: <?php echo (int)$total_all_items; ?>,
                total_pages: <?php echo max(1, (int)ceil($total_all_items / 25)); ?>,
                from: <?php echo $total_all_items > 0 ? 1 : 0; ?>,
                to: <?php echo min(25, (int)$total_all_items); ?>
            });
        });

        // ==========================================
        // SCAN & LOOKUP HANDLER
        // ==========================================
        function handleScannedBarcode(barcode) {
            if (!barcode) return;
            barcode = String(barcode).trim();

            // Otomatis bersihkan kolom input barcode agar langsung bersih dan siap untuk scan berikutnya
            const inputBarcode = document.getElementById('opnameBarcodeInput');
            if (inputBarcode && inputBarcode.value !== '') {
                inputBarcode.value = '';
            }

            fetch(`process_opname.php?action=get_scan_detail&opname_id=${currentOpnameId}&barcode=${encodeURIComponent(barcode)}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.found && data.in_opname) {
                    // Produk ditemukan dan sudah terdaftar di sesi opname ini
                    playSuccessChime();
                    triggerHaptic();
                    openInputModalWithData(data.detail);
                } else if (data.success && data.found && !data.in_opname) {
                    // Produk ada di master barang tetapi belum di sesi opname ini
                    playSuccessChime();
                    const prod = data.product;
                    const ask = (message, options) => {
                        if (typeof showConfirmDialog === 'function') {
                            return showConfirmDialog(message, options);
                        }
                        return Promise.resolve(confirm(message));
                    };

                    ask(`Produk "${prod.nama}" (${prod.kode}) ditemukan di master barang, tetapi belum dimasukkan ke sesi opname ini.\n\nTambahkan produk ini ke daftar opname sekarang?`, {
                        title: 'Produk Belum Masuk Opname',
                        confirmText: 'Ya, Tambahkan & Hitung',
                        tone: 'info'
                    }).then((confirmed) => {
                        if (!confirmed) return;
                        
                        // Tambahkan ke sesi opname
                        const fd = new FormData();
                        fd.append('action', 'quick_add_product');
                        fd.append('opname_id', currentOpnameId);
                        fd.append('produk_id', prod.id);

                        fetch('process_opname.php', {
                            method: 'POST',
                            body: fd
                        })
                        .then(r => r.json())
                        .then(resp => {
                            if (resp.success) {
                                // Ambil ulang detail dan buka modal
                                handleScannedBarcode(barcode);
                            } else {
                                alert('Gagal menambahkan produk: ' + resp.message);
                            }
                        })
                        .catch(err => alert('Error: ' + err.message));
                    });
                } else {
                    triggerHaptic(100);
                    alert('Produk dengan barcode/kode "' + barcode + '" tidak ditemukan di database.');
                }
            })
            .catch(err => {
                console.error('Error lookup scan:', err);
                alert('Gagal memproses pemindaian: ' + err.message);
            });
        }

        function openInputModalByDetailId(detailId) {
            fetch(`process_opname.php?action=get_scan_detail&opname_id=${currentOpnameId}&opname_detail_id=${detailId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.found && data.in_opname) {
                    openInputModalWithData(data.detail);
                } else {
                    alert(data.message || 'Gagal mengambil data detail');
                }
            })
            .catch(err => alert('Error: ' + err.message));
        }

        // ==========================================
        // MODAL INPUT & ACCUMULATION SETUP
        // ==========================================
        function openInputModalWithData(detail) {
            if (!detail) return;
            activeModalProduct = detail;

            // Set Header & Product Info
            const elDetailId = document.getElementById('modalOpnameDetailId');
            if (elDetailId) elDetailId.value = detail.id || '';

            const elProdukId = document.getElementById('modalProdukId');
            if (elProdukId) elProdukId.value = detail.produk_id || '';

            const elNama = document.getElementById('modalProdukNama');
            if (elNama) elNama.textContent = detail.nama || '-';

            const elKode = document.getElementById('modalProdukKode');
            if (elKode) elKode.textContent = detail.kode || '-';

            const barcodeBadge = document.getElementById('modalProdukBarcode');
            if (barcodeBadge) {
                if (detail.kode_bar) {
                    barcodeBadge.textContent = detail.kode_bar;
                    barcodeBadge.classList.remove('d-none');
                } else {
                    barcodeBadge.classList.add('d-none');
                }
            }

            const elStokSistem = document.getElementById('modalStokSistem');
            if (elStokSistem) elStokSistem.textContent = detail.stok_sistem !== undefined ? detail.stok_sistem : 0;

            const elSatuan = document.getElementById('modalSatuan');
            if (elSatuan) elSatuan.textContent = detail.satuan_default || 'pcs';

            const elUnitHelper = document.getElementById('unitHelper');
            if (elUnitHelper) elUnitHelper.textContent = detail.satuan_default || 'pcs';

            // Set Previous Input Summary (Multi-User Transparency)
            const prevTotalText = document.getElementById('modalPreviousTotalText');
            const alertBox = document.getElementById('modalPreviousAlert');
            const logsContainer = document.getElementById('modalRecentLogsContainer');
            let logsList = document.getElementById('modalRecentLogsList');

            // Fallback aman jika elemen list belum ada di DOM
            if (!logsList && logsContainer) {
                logsList = document.createElement('ul');
                logsList.className = 'list-unstyled mb-0';
                logsList.id = 'modalRecentLogsList';
                logsContainer.appendChild(logsList);
            }

            if (logsList) {
                logsList.innerHTML = '';
            }

            const hasPrev = detail.stok_fisik !== null && detail.stok_fisik !== undefined && detail.stok_fisik !== '';
            const prevQty = hasPrev ? (parseFloat(detail.stok_fisik) || 0) : 0;

            if (hasPrev) {
                if (prevTotalText) prevTotalText.textContent = `${formatQtyDec(prevQty)} ${detail.satuan_default || 'pcs'}`;
                if (alertBox) alertBox.className = 'alert alert-info py-2 px-3 mb-3';
            } else {
                if (prevTotalText) prevTotalText.textContent = `0 ${detail.satuan_default || 'pcs'} (Belum pernah diinput)`;
                if (alertBox) alertBox.className = 'alert alert-light border py-2 px-3 mb-3';
            }

            // Render Recent Scan Logs
            const btnToggleLogs = document.getElementById('btnToggleRecentLogs');
            if (detail.recent_logs && detail.recent_logs.length > 0) {
                detail.recent_logs.forEach(log => {
                    const li = document.createElement('li');
                    li.className = 'log-item-row d-flex justify-content-between align-items-center';
                    const sign = log.mode === 'set' ? '=' : '+';
                    const locText = log.lokasi ? ` <span class="badge bg-light text-dark border ms-1">${escapeHtml(log.lokasi)}</span>` : '';
                    const noteText = log.keterangan ? ` - <em class="text-muted">${escapeHtml(log.keterangan)}</em>` : '';
                    
                    li.innerHTML = `
                        <div>
                            <strong>${sign}${log.jumlah}</strong> oleh <span class="text-primary">${escapeHtml(log.user_name || 'Petugas')}</span>${locText}${noteText}
                        </div>
                        <div class="text-muted small">${log.waktu_format || ''}</div>
                    `;
                    if (logsList) logsList.appendChild(li);
                });
                if (btnToggleLogs) btnToggleLogs.classList.remove('d-none');
            } else {
                const li = document.createElement('li');
                li.className = 'text-muted fst-italic';
                li.textContent = 'Belum ada log input untuk item ini.';
                if (logsList) logsList.appendChild(li);
                if (btnToggleLogs) btnToggleLogs.classList.add('d-none');
            }

            // Reset logs container hidden
            if (logsContainer) logsContainer.style.display = 'none';
            const chevron = document.getElementById('chevronLogs');
            if (chevron) chevron.className = 'fas fa-chevron-down';

            // Reset Form Fields
            const modeTambah = document.getElementById('modeTambah');
            if (modeTambah) modeTambah.checked = true;

            const inputJumlah = document.getElementById('inputModalJumlah');
            if (inputJumlah) inputJumlah.value = '';

            const inputLokasi = document.getElementById('inputModalLokasi');
            if (inputLokasi) inputLokasi.value = '';

            const inputKeterangan = document.getElementById('inputModalKeterangan');
            if (inputKeterangan) inputKeterangan.value = '';

            updateAccumulationPreview();

            if (modalInputFisikInstance) {
                modalInputFisikInstance.show();
            }
        }

        function toggleModalRecentLogs() {
            const container = document.getElementById('modalRecentLogsContainer');
            const chevron = document.getElementById('chevronLogs');
            if (!container) return;
            if (container.style.display === 'none' || container.style.display === '') {
                container.style.display = 'block';
                if (chevron) chevron.className = 'fas fa-chevron-up';
            } else {
                container.style.display = 'none';
                if (chevron) chevron.className = 'fas fa-chevron-down';
            }
        }

        function adjustModalQty(delta) {
            const input = document.getElementById('inputModalJumlah');
            if (!input) return;
            const raw = (input.value || '').trim();
            if (raw === '') {
                if (delta > 0) {
                    input.value = delta;
                } else {
                    input.value = '';
                }
                updateAccumulationPreview();
                return;
            }
            let current = parseFloat(raw) || 0;
            current = Math.round((current + delta) * 1000) / 1000;
            const mode = document.querySelector('input[name="inputMode"]:checked')?.value || 'tambah';
            const minVal = mode === 'set' ? 0 : 1;
            if (current < minVal) current = minVal;
            input.value = formatQtyDec(current);
            updateAccumulationPreview();
        }

        function formatQtyDec(val) {
            const num = Math.round((parseFloat(val) || 0) * 1000) / 1000;
            if (Math.abs(num - Math.round(num)) < 0.0005) {
                return String(Math.round(num));
            }
            return String(parseFloat(num.toFixed(3)));
        }

        function generateClientReqId() {
            return 'so_' + Date.now() + '_' + Math.random().toString(36).slice(2, 9);
        }

        function updateAccumulationPreview() {
            if (!activeModalProduct) return;

            const mode = document.querySelector('input[name="inputMode"]:checked')?.value || 'tambah';
            const rawStr = (document.getElementById('inputModalJumlah')?.value || '').trim();
            const hasPrev = activeModalProduct.stok_fisik !== null && activeModalProduct.stok_fisik !== undefined && activeModalProduct.stok_fisik !== '';
            const prevFisik = hasPrev ? (parseFloat(activeModalProduct.stok_fisik) || 0) : 0;
            const stokSistem = parseFloat(activeModalProduct.stok_sistem) || 0;
            const satuan = activeModalProduct.satuan_default || 'pcs';

            if (mode === 'tambah') {
                document.getElementById('labelJumlahInput').textContent = 'Jumlah Fisik yang Dihitung Sekarang:';
                document.getElementById('btnSimpanFisik').innerHTML = '<i class="fas fa-plus-circle me-1"></i> Simpan & Akumulasikan';
            } else {
                document.getElementById('labelJumlahInput').textContent = 'Total Fisik Baru (Koreksi):';
                document.getElementById('btnSimpanFisik').innerHTML = '<i class="fas fa-check-circle me-1"></i> Simpan Total Baru';
            }

            if (rawStr === '' || isNaN(parseFloat(rawStr))) {
                document.getElementById('previewFormulaText').textContent = 'Belum ada jumlah yang diinput';
                document.getElementById('previewTotalFisikText').textContent = `Total Stok Fisik: ${hasPrev ? formatQtyDec(prevFisik) + ' ' + satuan : '- ' + satuan}`;
                const selisihEl = document.getElementById('previewSelisihText');
                selisihEl.textContent = 'Masukkan angka untuk melihat estimasi selisih';
                selisihEl.className = 'small text-muted';
                return;
            }

            const inputQty = parseFloat(rawStr) || 0;
            let totalFisik = 0;
            let formula = '';

            if (mode === 'tambah') {
                totalFisik = Math.round((prevFisik + inputQty) * 1000) / 1000;
                formula = `Sebelumnya: ${formatQtyDec(prevFisik)} + Tambahan Baru: ${formatQtyDec(inputQty)}`;
            } else {
                totalFisik = Math.round(inputQty * 1000) / 1000;
                formula = `Koreksi manual mengganti total langsung (sebelumnya: ${formatQtyDec(prevFisik)})`;
            }

            const selisih = Math.round((totalFisik - stokSistem) * 1000) / 1000;
            const signSelisih = selisih > 0 ? '+' : '';

            document.getElementById('previewFormulaText').textContent = formula;
            document.getElementById('previewTotalFisikText').textContent = `Total Stok Fisik: ${formatQtyDec(totalFisik)} ${satuan}`;

            const selisihEl = document.getElementById('previewSelisihText');
            if (Math.abs(selisih) >= 0.0005) {
                selisihEl.textContent = `Selisih: ${signSelisih}${formatQtyDec(selisih)} ${satuan}`;
                selisihEl.className = 'small fw-bold ' + (selisih > 0 ? 'text-success' : 'text-danger');
            } else {
                selisihEl.textContent = `Selisih: 0 ${satuan} (Sesuai Stok Sistem)`;
                selisihEl.className = 'small fw-bold text-muted';
            }
        }

        // ==========================================
        // SUBMIT PHYSICAL COUNT & REAL-TIME ACCUMULATION
        // ==========================================
        function submitStokFisik(reopenScannerAfter = false) {
            const detailId = document.getElementById('modalOpnameDetailId').value;
            const produkId = document.getElementById('modalProdukId').value;
            const rawJumlah = (document.getElementById('inputModalJumlah')?.value || '').trim();
            const mode = document.querySelector('input[name="inputMode"]:checked')?.value || 'tambah';
            const lokasi = (document.getElementById('inputModalLokasi')?.value || '').trim();
            const keterangan = (document.getElementById('inputModalKeterangan')?.value || '').trim();

            if (!detailId && !produkId) {
                alert('Data produk tidak valid');
                return;
            }

            if (rawJumlah === '') {
                alert('Masukkan jumlah stok fisik terlebih dahulu.');
                document.getElementById('inputModalJumlah')?.focus();
                return;
            }

            const jumlah = parseFloat(rawJumlah);
            if (!Number.isFinite(jumlah)) {
                alert('Jumlah stok fisik tidak valid.');
                document.getElementById('inputModalJumlah')?.focus();
                return;
            }

            if (mode === 'tambah' && jumlah <= 0) {
                alert('Jumlah tambahan pada mode Tambah/Akumulasi harus lebih dari 0.');
                document.getElementById('inputModalJumlah')?.focus();
                return;
            }

            if (mode === 'set' && jumlah < 0) {
                alert('Jumlah pada mode Koreksi tidak boleh negatif.');
                document.getElementById('inputModalJumlah')?.focus();
                return;
            }

            const btnSubmit = document.getElementById('btnSimpanFisik');
            if (btnSubmit) {
                if (btnSubmit.disabled) return;
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';
            }

            const fd = new FormData();
            fd.append('action', 'accumulate_stok');
            fd.append('opname_id', currentOpnameId);
            fd.append('opname_detail_id', detailId);
            fd.append('produk_id', produkId);
            fd.append('jumlah', jumlah);
            fd.append('mode', mode);
            fd.append('lokasi', lokasi);
            fd.append('keterangan', keterangan);
            fd.append('client_request_id', generateClientReqId());

            fetch('process_opname.php', {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btnSubmit) btnSubmit.disabled = false;

                if (data.success && data.data) {
                    playSuccessChime();
                    triggerHaptic();

                    // Tutup modal input
                    if (modalInputFisikInstance) {
                        modalInputFisikInstance.hide();
                    }

                    // Update DOM baris tabel secara real-time
                    updateTableRowDOM(data.data);

                    // Update ringkasan kartu di atas
                    updateSummaryCards();

                    // Bersihkan input barcode pencarian
                    const inputBarcode = document.getElementById('opnameBarcodeInput');
                    if (inputBarcode) {
                        inputBarcode.value = '';
                        filterOpnameTable();
                    }

                    if (reopenScannerAfter) {
                        setTimeout(() => {
                            const scanOptions = {
                                title: 'Scan Barcode Produk (Stok Opname)',
                                allowModeSwitch: true,
                                onScan: function(decodedText, _res, meta) {
                                    if (meta && meta.mode === 'single' && typeof meta.runAfterClose === 'function') {
                                        meta.runAfterClose(function() { handleScannedBarcode(decodedText); });
                                    } else {
                                        handleScannedBarcode(decodedText);
                                    }
                                }
                            };
                            if (typeof window.openCameraBarcodeScanner === 'function') {
                                window.openCameraBarcodeScanner(scanOptions);
                            } else if (typeof BarcodeScannerModule !== 'undefined' && typeof BarcodeScannerModule.open === 'function') {
                                BarcodeScannerModule.open(scanOptions);
                            }
                        }, 400);
                    } else if (inputBarcode) {
                        setTimeout(() => inputBarcode.focus(), 300);
                    }
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan stok'));
                }
            })
            .catch(err => {
                if (btnSubmit) btnSubmit.disabled = false;
                console.error('Error submit akumulasi:', err);
                alert('Gagal menyimpan: ' + err.message);
            });
        }

        // Update baris DOM spesifik tanpa reload halaman
        function updateTableRowDOM(itemData) {
            let row = document.getElementById('row-detail-' + itemData.id);

            // Jika baris belum ada di tabel (karena baru ditambahkan via scanner):
            if (!row) {
                const tbody = document.getElementById('opnameTableBody');
                if (!tbody) return;

                row = document.createElement('tr');
                row.id = 'row-detail-' + itemData.id;
                row.className = 'product-row';
                row.setAttribute('data-detail-id', itemData.id);
                row.setAttribute('data-produk-id', itemData.produk_id);
                row.setAttribute('data-nama', String(itemData.nama || '').toLowerCase());
                row.setAttribute('data-kode', String(itemData.kode || '').toLowerCase());
                row.setAttribute('data-barcode', itemData.kode_bar || '');
                row.setAttribute('data-stok-sistem', itemData.stok_sistem);
                row.setAttribute('data-harga-beli', itemData.harga_beli || 0);
                row.setAttribute('data-satuan', itemData.satuan_default || 'pcs');

                row.innerHTML = `
                    <td>
                        <strong>${escapeHtml(itemData.nama)}</strong><br>
                        <small class="text-muted">${escapeHtml(itemData.kode)}</small>
                        ${itemData.kode_bar ? `<span class="badge bg-light text-dark border ms-1"><i class="fas fa-barcode"></i> ${escapeHtml(itemData.kode_bar)}</span>` : ''}
                    </td>
                    <td class="text-center">
                        <span class="badge bg-info" title="Stok menurut sistem">${itemData.stok_sistem}</span>
                    </td>
                    <td>
                        <div class="stok-input-wrapper">
                            <span class="total-stok-badge badge ${itemData.stok_fisik !== null && itemData.stok_fisik !== '' ? 'bg-primary' : 'bg-light text-muted border'}" 
                                  id="badge-total-${itemData.id}"
                                  onclick="openInputModalByDetailId(${itemData.id})"
                                  title="Total fisik saat ini (Klik untuk rincian / koreksi)">
                                ${itemData.stok_fisik !== null && itemData.stok_fisik !== '' ? itemData.stok_fisik : '-'}
                            </span>
                            <input type="number" class="form-control form-control-sm input-stok-tambah" 
                                   data-detail-id="${itemData.id}"
                                   placeholder="+ Qty"
                                   min="1"
                                   autocomplete="off"
                                   title="Ketik angka untuk menambah fisik, tekan Enter">
                            <button type="button" class="btn btn-sm btn-outline-success btn-scan-item" 
                                    onclick="openInputModalByDetailId(${itemData.id})" title="Input Fisik & Akumulasi (Scan / Koreksi)">
                                <i class="fas fa-plus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-info btn-scan-history" 
                                    id="btn-log-${itemData.id}"
                                    onclick="showScanHistoryModal(${itemData.id})" title="Lihat riwayat inputan multi-user">
                                <i class="fas fa-history"></i> <span class="badge bg-info p-1 log-counter">1</span>
                            </button>
                        </div>
                    </td>
                    <td class="text-center cell-selisih"></td>
                    <td class="text-end cell-nominal"></td>
                    <td>
                        <input type="text" class="form-control form-control-sm cell-keterangan" 
                               placeholder="Catatan..." value="${escapeHtml(itemData.keterangan === 'Input langsung tabel' ? '' : (itemData.keterangan || ''))}"
                               onchange="updateKeterangan(${itemData.id}, ${currentOpnameId}, this.value)">
                    </td>
                    <td class="no-print-col text-center">
                        <button class="btn btn-sm btn-outline-danger" onclick="removeDetailItem(this)" title="Hapus item dari opname">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                tbody.prepend(row);
            }

            // Update atribut data
            row.setAttribute('data-stok-fisik', itemData.stok_fisik);

            // Update badge total stok fisik
            const badgeTotal = row.querySelector('.total-stok-badge');
            if (badgeTotal) {
                if (itemData.stok_fisik !== null && itemData.stok_fisik !== undefined && itemData.stok_fisik !== '') {
                    badgeTotal.textContent = itemData.stok_fisik;
                    badgeTotal.className = 'total-stok-badge badge bg-primary';
                } else {
                    badgeTotal.textContent = '-';
                    badgeTotal.className = 'total-stok-badge badge bg-light text-muted border';
                }
            }

            // Pastikan kotak input tambah selalu bersih
            const inputTambah = row.querySelector('.input-stok-tambah');
            if (inputTambah) {
                inputTambah.value = '';
            }

            // Update selisih badge
            const cellSelisih = row.querySelector('.cell-selisih');
            if (cellSelisih) {
                const selisih = parseFloat(itemData.selisih) || 0;
                if (Math.abs(selisih) >= 0.0005) {
                    const badgeClass = selisih > 0 ? 'selisih-plus' : 'selisih-minus';
                    const sign = selisih > 0 ? '+' : '';
                    cellSelisih.innerHTML = `<span class="selisih-badge ${badgeClass}">${sign}${formatQtyDec(selisih)}</span>`;
                } else {
                    cellSelisih.innerHTML = `<span class="badge bg-secondary">0</span>`;
                }
            }

            // Update cell nominal rupiah
            const cellNominal = row.querySelector('.cell-nominal');
            if (cellNominal) {
                const nominal = Number(itemData.nominal_selisih) || 0;
                if (nominal !== 0) {
                    const badgeClass = nominal >= 0 ? 'nominal-plus' : 'nominal-minus';
                    const sign = nominal >= 0 ? '+' : '-';
                    const formatted = 'Rp ' + Math.abs(nominal).toLocaleString('id-ID');
                    cellNominal.innerHTML = `<span class="nominal-amount ${badgeClass}">${sign}${formatted}</span>`;
                } else {
                    cellNominal.innerHTML = `<span class="text-muted">Rp 0</span>`;
                }
            }

            // Update keterangan jika ada
            const cellKet = row.querySelector('.cell-keterangan');
            if (cellKet) {
                const ketVal = (itemData.keterangan === 'Input langsung tabel') ? '' : (itemData.keterangan || '');
                cellKet.value = ketVal;
            }

            // Update log counter button
            const btnLog = row.querySelector('#btn-log-' + itemData.id) || row.querySelector('.btn-scan-history');
            if (btnLog) {
                btnLog.classList.remove('d-none');
                const badge = btnLog.querySelector('.log-counter');
                const logLen = (itemData.recent_logs && itemData.recent_logs.length) ? itemData.recent_logs.length : 1;
                if (badge) badge.textContent = logLen;
            }

            // Animasi sorot hijau & scroll ke baris
            row.classList.remove('row-highlight');
            void row.offsetWidth; // trigger reflow
            row.classList.add('row-highlight');
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });

            // Sinkronkan mobile card jika ada
            const mCard = document.getElementById('mobile-card-detail-' + itemData.id);
            if (mCard && typeof buildOpnameMobileCardElement === 'function') {
                const freshCard = buildOpnameMobileCardElement(itemData);
                freshCard.classList.add('is-highlight');
                mCard.replaceWith(freshCard);
            }
        }

        // ==========================================
        // HISTORY MODAL (MULTI-USER AUDIT)
        // ==========================================
        function showScanHistoryModal(detailId) {
            const content = document.getElementById('historyLogsContent');
            if (!content) return;

            content.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm text-primary mb-2" role="status"></div>
                    <div>Memuat riwayat scan...</div>
                </div>
            `;

            // Cari info nama dari row
            const row = document.getElementById('row-detail-' + detailId);
            if (row) {
                document.getElementById('historyProdukNama').textContent = row.querySelector('strong')?.textContent || 'Produk';
                document.getElementById('historyProdukKode').textContent = row.querySelector('small')?.textContent || '';
            }

            if (modalHistoryLogsInstance) {
                modalHistoryLogsInstance.show();
            }

            fetch(`process_opname.php?action=get_scan_history&opname_detail_id=${detailId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.logs) {
                    if (data.logs.length === 0) {
                        content.innerHTML = `<div class="text-center py-4 text-muted fst-italic">Belum ada catatan log scan untuk produk ini.</div>`;
                        return;
                    }

                    let html = `
                        <div class="table-responsive">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead>
                                    <tr class="table-light">
                                        <th>Waktu</th>
                                        <th>Petugas</th>
                                        <th class="text-center">Jumlah</th>
                                        <th>Lokasi/Rak</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;

                    data.logs.forEach(log => {
                        const sign = log.mode === 'set' ? '=' : '+';
                        const badgeClass = log.mode === 'set' ? 'bg-secondary' : 'bg-success';
                        html += `
                            <tr>
                                <td class="small text-muted">${escapeHtml(log.waktu)}</td>
                                <td class="fw-semibold text-primary">${escapeHtml(log.user_name)}</td>
                                <td class="text-center"><span class="badge ${badgeClass}">${sign}${log.jumlah}</span></td>
                                <td class="small">${escapeHtml(log.lokasi || '-')}</td>
                                <td class="small text-muted">${escapeHtml(log.keterangan || '-')}</td>
                            </tr>
                        `;
                    });

                    html += `
                                </tbody>
                            </table>
                        </div>
                    `;
                    content.innerHTML = html;
                } else {
                    content.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(data.message || 'Gagal memuat log')}</div>`;
                }
            })
            .catch(err => {
                content.innerHTML = `<div class="alert alert-danger mb-0">Error: ${escapeHtml(err.message)}</div>`;
            });
        }

        // ==========================================
        // SERVER-SIDE SEARCH & PAGINATION (25 baris/halaman — 0ms lag untuk ribuan produk)
        // ==========================================
        const OPNAME_PAGE_SIZE = 25;
        let opnameCurrentPage = 1;
        let opnameFetchController = null;

        function changeOpnamePage(delta) {
            const next = Math.max(1, opnameCurrentPage + delta);
            loadOpnamePage(next);
        }

        function filterOpnameTable() {
            loadOpnamePage(opnameCurrentPage);
        }

        function updateOpnamePaginationBar(pag) {
            const pagBar = document.getElementById('opnamePaginationBar');
            const pageInfo = document.getElementById('opnamePageInfo');
            const btnPrev = document.getElementById('btnOpnamePrev');
            const btnNext = document.getElementById('btnOpnameNext');
            const countBadge = document.getElementById('tableFilteredCount');
            if (countBadge) {
                countBadge.textContent = `Menampilkan ${pag.from}–${pag.to} dari ${pag.total} produk`;
            }
            if (!pagBar) return;
            if (pag.total > pag.per_page) {
                pagBar.style.removeProperty('display');
                if (pageInfo) {
                    pageInfo.textContent = `Menampilkan ${pag.from}–${pag.to} dari ${pag.total} produk (Hal ${pag.page}/${pag.total_pages})`;
                }
                if (btnPrev) btnPrev.disabled = (pag.page <= 1);
                if (btnNext) btnNext.disabled = (pag.page >= pag.total_pages);
            } else {
                pagBar.style.setProperty('display', 'none', 'important');
            }
        }

        function buildOpnameMobileCardElement(item) {
            const card = document.createElement('div');
            card.className = 'opname-mobile-card';
            card.id = 'mobile-card-detail-' + item.id;
            card.onclick = () => openInputModalByDetailId(item.id);

            const hasFisik = item.stok_fisik !== null && item.stok_fisik !== undefined && item.stok_fisik !== '';
            const stokSis = parseFloat(item.stok_sistem || 0) || 0;
            const stokFis = hasFisik ? (parseFloat(item.stok_fisik) || 0) : null;
            const selisih = hasFisik ? (parseFloat(item.selisih || 0) || 0) : 0;

            let statusText = 'Belum Diisi';
            let statusCls = 'bg-warning-subtle text-warning-emphasis';
            let selisihCls = 'text-muted';
            if (hasFisik) {
                if (Math.abs(selisih) < 0.0005) {
                    statusText = 'Sesuai';
                    statusCls = 'bg-success-subtle text-success';
                    selisihCls = 'text-secondary';
                } else if (selisih > 0) {
                    statusText = 'Bertambah';
                    statusCls = 'bg-primary-subtle text-primary';
                    selisihCls = 'text-success';
                } else {
                    statusText = 'Berkurang';
                    statusCls = 'bg-danger-subtle text-danger';
                    selisihCls = 'text-danger';
                }
            }

            const lastUser = item.last_user_name
                ? `<i class="fas fa-user-check text-primary"></i> ${escapeHtml(item.last_user_name)}`
                : '<i class="fas fa-hand-pointer"></i> Tap untuk hitung';

            card.innerHTML = `
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-bold text-dark">${escapeHtml(item.nama || '-')}</div>
                        <div class="small text-muted">
                            ${escapeHtml(item.kode || '-')}
                            ${item.kode_bar ? ` &bull; <i class="fas fa-barcode"></i> ${escapeHtml(item.kode_bar)}` : ''}
                        </div>
                    </div>
                    <span class="badge ${statusCls}">${statusText}</span>
                </div>
                <div class="opname-mobile-card-grid">
                    <div>
                        <span class="opname-mobile-metric-label">Sistem</span>
                        <span class="opname-mobile-metric-val text-info">${formatQtyDec(stokSis)}</span>
                    </div>
                    <div>
                        <span class="opname-mobile-metric-label">Fisik</span>
                        <span class="opname-mobile-metric-val text-primary">${hasFisik ? formatQtyDec(stokFis) : '-'}</span>
                    </div>
                    <div>
                        <span class="opname-mobile-metric-label">Selisih</span>
                        <span class="opname-mobile-metric-val ${selisihCls}">${hasFisik ? ((selisih > 0 ? '+' : '') + formatQtyDec(selisih)) : '-'}</span>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small">
                    <span class="text-muted">${lastUser}</span>
                    <span class="btn btn-sm btn-outline-primary py-0 px-2">Edit / Hitung</span>
                </div>
            `;
            return card;
        }

        function buildOpnameRowElement(item) {
            const tr = document.createElement('tr');
            tr.id = 'row-detail-' + item.id;
            tr.className = 'product-row';
            tr.setAttribute('data-detail-id', item.id);
            tr.setAttribute('data-produk-id', item.produk_id);
            tr.setAttribute('data-nama', String(item.nama || '').toLowerCase());
            tr.setAttribute('data-kode', String(item.kode || '').toLowerCase());
            tr.setAttribute('data-barcode', item.kode_bar || '');
            tr.setAttribute('data-stok-sistem', item.stok_sistem);
            tr.setAttribute('data-stok-fisik', item.stok_fisik !== null && item.stok_fisik !== '' ? item.stok_fisik : '');
            tr.setAttribute('data-harga-beli', item.harga_beli || 0);
            tr.setAttribute('data-satuan', item.satuan_default || 'pcs');

            const hasFisik = item.stok_fisik !== null && item.stok_fisik !== undefined && item.stok_fisik !== '';
            const selisih = parseFloat(item.selisih || 0) || 0;
            const nominal = selisih * parseFloat(item.harga_beli || 0);
            const logCnt = parseInt(item.log_count || 0, 10);

            let selisihHtml = '<span class="text-muted">-</span>';
            if (hasFisik) {
                const badgeCls = selisih > 0.0005 ? 'selisih-plus' : (selisih < -0.0005 ? 'selisih-minus' : 'badge bg-secondary');
                const sign = selisih > 0.0005 ? '+' : '';
                if (Math.abs(selisih) >= 0.0005) {
                    selisihHtml = `<span class="selisih-badge ${badgeCls}">${sign}${formatQtyDec(selisih)}</span>`;
                } else {
                    selisihHtml = '<span class="badge bg-secondary">0</span>';
                }
            }

            let nominalHtml = '<span class="text-muted">Rp 0</span>';
            if (hasFisik && Math.abs(selisih) >= 0.0005) {
                const nomCls = nominal >= 0 ? 'nominal-plus' : 'nominal-minus';
                const signN = nominal >= 0 ? '+' : '-';
                nominalHtml = `<span class="nominal-amount ${nomCls}">${signN}Rp ${Math.abs(Math.round(nominal)).toLocaleString('id-ID')}</span>`;
            }

            tr.innerHTML = `
                <td data-label="Produk" onclick="openInputModalByDetailId(${item.id})" style="cursor:pointer;" title="Klik untuk melihat detail & input stok fisik">
                    <strong class="text-primary">${escapeHtml(item.nama)}</strong><br>
                    <small class="text-muted">${escapeHtml(item.kode)}</small>
                    ${item.kode_bar ? `<span class="badge bg-light text-dark border ms-1"><i class="fas fa-barcode"></i> ${escapeHtml(item.kode_bar)}</span>` : ''}
                    ${item.last_user_name ? `<div class="small text-muted mt-1"><i class="fas fa-user-check text-primary"></i> ${escapeHtml(item.last_user_name)}</div>` : ''}
                </td>
                <td class="text-center" data-label="Stok Sistem">
                    <span class="badge bg-info" title="Stok menurut sistem">${formatQtyDec(item.stok_sistem)}</span>
                </td>
                <td data-label="Stok Fisik">
                    <div class="stok-input-wrapper">
                        <span class="total-stok-badge badge ${hasFisik ? 'bg-primary' : 'bg-light text-muted border'}"
                              id="badge-total-${item.id}"
                              onclick="openInputModalByDetailId(${item.id})"
                              title="Total fisik saat ini (Klik untuk rincian / koreksi)">
                            ${hasFisik ? formatQtyDec(item.stok_fisik) : '-'}
                        </span>
                        <input type="number" class="form-control form-control-sm input-stok-tambah"
                               data-detail-id="${item.id}" placeholder="+ Qty" min="0.001" step="any" autocomplete="off"
                               title="Ketik angka untuk menambah fisik, tekan Enter">
                        <button type="button" class="btn btn-sm btn-outline-success btn-scan-item"
                                onclick="openInputModalByDetailId(${item.id})" title="Input Fisik & Akumulasi">
                            <i class="fas fa-plus"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info btn-scan-history ${logCnt === 0 ? 'd-none' : ''}"
                                id="btn-log-${item.id}"
                                onclick="showScanHistoryModal(${item.id})" title="Lihat riwayat inputan multi-user">
                            <i class="fas fa-history"></i> <span class="badge bg-info p-1 log-counter">${logCnt}</span>
                        </button>
                    </div>
                </td>
                <td class="text-center cell-selisih" data-label="Selisih">${selisihHtml}</td>
                <td class="text-end cell-nominal" data-label="Nilai Selisih">${nominalHtml}</td>
                <td data-label="Keterangan">
                    <input type="text" class="form-control form-control-sm cell-keterangan" placeholder="Catatan..."
                           value="${escapeHtml(item.keterangan || '')}"
                           onchange="updateKeterangan(${item.id}, ${item.opname_id}, this.value, this)">
                </td>
                <td class="no-print-col text-center" data-label="Aksi">
                    <button class="btn btn-sm btn-outline-danger" onclick="removeDetailItem(this)" title="Hapus item dari opname">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            return tr;
        }

        function loadOpnamePage(page) {
            opnameCurrentPage = Math.max(1, parseInt(page, 10) || 1);
            const query = (document.getElementById('opnameBarcodeInput')?.value || '').trim();
            const filterStatus = document.getElementById('opnameFilterStatus')?.value || 'all';
            const tbody = document.getElementById('opnameTableBody');
            if (!tbody) return;

            if (opnameFetchController) {
                opnameFetchController.abort();
            }
            opnameFetchController = new AbortController();

            const url = `process_opname.php?action=list_details&opname_id=${currentOpnameId}&page=${opnameCurrentPage}&per_page=${OPNAME_PAGE_SIZE}&q=${encodeURIComponent(query)}&status=${encodeURIComponent(filterStatus)}`;
            fetch(url, { signal: opnameFetchController.signal })
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) return;
                const mobileWrap = document.getElementById('opnameMobileCards');
                tbody.innerHTML = '';
                if (mobileWrap) mobileWrap.innerHTML = '';
                const items = data.items || [];
                if (items.length === 0) {
                    const emptyTr = document.createElement('tr');
                    emptyTr.innerHTML = '<td colspan="7" class="text-center py-4 text-muted">Tidak ada produk yang cocok dengan pencarian/filter.</td>';
                    tbody.appendChild(emptyTr);
                    if (mobileWrap) {
                        mobileWrap.innerHTML = '<div class="text-center py-4 text-muted">Tidak ada produk yang cocok dengan pencarian/filter.</div>';
                    }
                } else {
                    const frag = document.createDocumentFragment();
                    const mFrag = document.createDocumentFragment();
                    items.forEach(item => {
                        frag.appendChild(buildOpnameRowElement(item));
                        if (mobileWrap) mFrag.appendChild(buildOpnameMobileCardElement(item));
                    });
                    tbody.appendChild(frag);
                    if (mobileWrap) mobileWrap.appendChild(mFrag);
                }
                if (data.pagination) {
                    updateOpnamePaginationBar(data.pagination);
                }
                if (data.summary) {
                    applyServerSummaryToCards(data.summary);
                }
            })
            .catch(err => {
                if (err.name !== 'AbortError') {
                    console.error('loadOpnamePage error:', err);
                }
            });
        }

        function applyServerSummaryToCards(sum) {
            const totalProduk = parseInt(sum.total_all || 0, 10);
            const belumInput = parseInt(sum.belum_input || 0, 10);
            const adaSelisih = parseInt(sum.ada_selisih || 0, 10);
            const sesuaiCnt = parseInt(sum.sesuai || 0, 10);
            const plusCnt = parseInt(sum.bertambah || 0, 10);
            const minusCnt = parseInt(sum.berkurang || 0, 10);
            const totalSelisihRp = parseFloat(sum.total_selisih_rp || 0);
            produkBelumInput = belumInput;

            const counted = Math.max(0, totalProduk - belumInput);
            const pct = totalProduk > 0 ? Math.round((counted / totalProduk) * 100) : 0;
            const progText = document.getElementById('headerProgressText');
            const progPct = document.getElementById('headerProgressPct');
            const progBar = document.getElementById('headerProgressBar');
            if (progText) progText.textContent = `${counted} / ${totalProduk}`;
            if (progPct) progPct.textContent = `${pct}%`;
            if (progBar) progBar.style.width = `${pct}%`;

            const filterSelect = document.getElementById('opnameFilterStatus');
            if (filterSelect) {
                const optAll = filterSelect.querySelector('option[value="all"]');
                const optUnfilled = filterSelect.querySelector('option[value="unfilled"]');
                const optMatch = filterSelect.querySelector('option[value="match"]');
                const optPlus = filterSelect.querySelector('option[value="plus"]');
                const optMinus = filterSelect.querySelector('option[value="minus"]');
                const optDiff = filterSelect.querySelector('option[value="diff"]');
                if (optAll) optAll.textContent = `Semua Produk (${totalProduk})`;
                if (optUnfilled) optUnfilled.textContent = `Belum Diisi (${belumInput})`;
                if (optMatch) optMatch.textContent = `Sesuai (${sesuaiCnt})`;
                if (optPlus) optPlus.textContent = `Bertambah / + (${plusCnt})`;
                if (optMinus) optMinus.textContent = `Berkurang / - (${minusCnt})`;
                if (optDiff) optDiff.textContent = `Semua Selisih (${adaSelisih})`;
            }

            const elTotal = document.getElementById('sumCardTotal');
            const elUnfilled = document.getElementById('sumCardUnfilled');
            const elMatch = document.getElementById('sumCardMatch');
            const elPlus = document.getElementById('sumCardPlus');
            const elMinus = document.getElementById('sumCardMinus');
            const elRp = document.getElementById('sumCardRp');
            if (elTotal) elTotal.textContent = totalProduk;
            if (elUnfilled) elUnfilled.textContent = belumInput;
            if (elMatch) elMatch.textContent = sesuaiCnt;
            if (elPlus) elPlus.textContent = plusCnt;
            if (elMinus) elMinus.textContent = minusCnt;
            if (elRp) {
                elRp.textContent = `${totalSelisihRp >= 0 ? '+' : '-'}Rp ${Math.abs(Math.round(totalSelisihRp)).toLocaleString('id-ID')}`;
                elRp.className = 'mb-0 fw-bold ' + (totalSelisihRp >= 0 ? 'text-success' : 'text-danger');
            }

            const bigSummary = document.querySelector('.total-selisih-value');
            if (bigSummary) {
                bigSummary.textContent = `${totalSelisihRp >= 0 ? '+' : '-'}Rp ${Math.abs(Math.round(totalSelisihRp)).toLocaleString('id-ID')}`;
                bigSummary.className = 'total-selisih-value ' + (totalSelisihRp >= 0 ? 'text-success' : 'text-danger');
            }
        }

        // ==========================================
        // RECALCULATE SUMMARY CARDS (AMBIL RINGKASAN AKURAT DARI SERVER)
        // ==========================================
        function updateSummaryCards() {
            loadOpnamePage(opnameCurrentPage);
            const approveBtn = document.getElementById('approveBtn');
            if (approveBtn) {
                if (produkBelumInput > 0) {
                    approveBtn.disabled = true;
                    approveBtn.title = `Lengkapi semua input terlebih dahulu (${produkBelumInput} produk belum diisi)`;
                } else {
                    approveBtn.disabled = false;
                    approveBtn.title = 'Klik untuk menyetujui opname';
                }
            }
        }

        // ==========================================
        // SYNC & EXISTING HANDLERS
        // ==========================================
        function refreshOpnameData() {
            const icon = document.getElementById('refreshIcon');
            if (icon) icon.classList.add('fa-spin');
            setTimeout(() => {
                location.reload();
            }, 300);
        }

        // ==========================================
        // INPUT CEPAT PENAMBAH FISIK (AUTO-CLEAN)
        // ==========================================
        function submitDirectAddition(inputEl) {
            if (!inputEl) return;
            const val = inputEl.value.trim();
            if (!val || val === '') return;

            const qty = parseFloat(val);
            if (isNaN(qty) || qty <= 0) {
                inputEl.value = '';
                return;
            }

            const detailId = inputEl.getAttribute('data-detail-id');
            if (!detailId) return;

            // Kotak input otomatis KOSONG kembali seketika (Clean!)
            inputEl.value = '';

            const formData = new FormData();
            formData.append('action', 'accumulate_stok');
            formData.append('opname_id', currentOpnameId);
            formData.append('opname_detail_id', detailId);
            formData.append('jumlah', qty);
            formData.append('mode', 'tambah'); // Akumulasi / penambahan
            formData.append('keterangan', '');
            formData.append('client_request_id', generateClientReqId());

            fetch('process_opname.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    playSuccessChime();
                    triggerHaptic();
                    updateTableRowDOM(data.data);
                    updateSummaryCards();
                } else {
                    alert('Error: ' + (data.message || 'Gagal menambah stok'));
                }
            })
            .catch(error => {
                console.error('Error accumulate:', error);
                alert('Gagal menyimpan penambahan: ' + error.message);
            });
        }

        function updateDetail(detailId, opnameId, stokFisik, event) {
            const row = document.getElementById('row-detail-' + detailId);
            const currentKet = row ? (row.querySelector('.cell-keterangan')?.value || '') : '';

            const formData = new FormData();
            formData.append('action', 'accumulate_stok');
            formData.append('opname_id', opnameId);
            formData.append('opname_detail_id', detailId);
            formData.append('jumlah', stokFisik === '' ? 0 : stokFisik);
            formData.append('mode', 'set');
            formData.append('keterangan', currentKet === 'Input langsung tabel' ? '' : currentKet);

            fetch('process_opname.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    playSuccessChime();
                    triggerHaptic();
                    updateTableRowDOM(data.data);
                    updateSummaryCards();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error: ' + error.message);
            });
        }

        function updateKeterangan(detailId, opnameId, keterangan, inputElement) {
            const el = inputElement || (typeof event !== 'undefined' && event ? event.target : null);
            const row = el ? el.closest('tr') : document.getElementById('row-detail-' + detailId);
            const stokFisik = row ? row.getAttribute('data-stok-fisik') : '';

            const formData = new FormData();
            formData.append('action', 'save_detail');
            formData.append('opname_id', opnameId);
            formData.append('opname_detail_id', detailId);
            if (stokFisik !== null && stokFisik !== '') {
                formData.append('stok_fisik', stokFisik);
            }
            formData.append('keterangan', keterangan);

            fetch('process_opname.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .catch(error => console.error('Error:', error));
        }

        let modalReviewApproveInstance = null;
        let pendingApproveOpnameId = 0;

        function approveOpname(opnameId) {
            pendingApproveOpnameId = opnameId;
            const modalEl = document.getElementById('modalReviewApprove');
            const bodyEl = document.getElementById('reviewApproveBody');
            const btnConfirm = document.getElementById('btnConfirmApprove');
            if (!modalEl || !bodyEl || !btnConfirm) return;

            if (!modalReviewApproveInstance && typeof bootstrap !== 'undefined') {
                modalReviewApproveInstance = new bootstrap.Modal(modalEl);
            }
            btnConfirm.disabled = true;
            btnConfirm.innerHTML = '<i class="fas fa-check-circle me-1"></i> Setujui &amp; Terapkan Penyesuaian';
            bodyEl.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border text-success mb-2" role="status"></div>
                    <div>Memuat ringkasan &amp; memeriksa mutasi stok berjalan...</div>
                </div>
            `;
            if (modalReviewApproveInstance) modalReviewApproveInstance.show();

            fetch(`process_opname.php?action=review_summary&opname_id=${opnameId}`)
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) {
                    bodyEl.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(data?.message || 'Gagal memuat ringkasan SO')}</div>`;
                    return;
                }
                const st = data.stats || {};
                const conflicts = data.mutation_conflicts || [];
                const diffs = data.diff_items || [];
                const nilai = parseFloat(st.estimasi_nilai_selisih || 0);
                const nilaiSign = nilai >= 0 ? '+' : '-';

                let html = `
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-4 col-md-2"><div class="border rounded p-2"><div class="fw-bold">${st.total_all || 0}</div><small class="text-muted">Total</small></div></div>
                        <div class="col-4 col-md-2"><div class="border rounded p-2"><div class="fw-bold text-warning">${st.belum_input || 0}</div><small class="text-muted">Belum Diisi</small></div></div>
                        <div class="col-4 col-md-2"><div class="border rounded p-2"><div class="fw-bold text-success">${st.sesuai || 0}</div><small class="text-muted">Sesuai</small></div></div>
                        <div class="col-6 col-md-2"><div class="border rounded p-2"><div class="fw-bold text-primary">${st.bertambah || 0} (+${formatQtyDec(st.total_qty_plus || 0)})</div><small class="text-muted">Bertambah</small></div></div>
                        <div class="col-6 col-md-2"><div class="border rounded p-2"><div class="fw-bold text-danger">${st.berkurang || 0} (-${formatQtyDec(st.total_qty_minus || 0)})</div><small class="text-muted">Berkurang</small></div></div>
                        <div class="col-12 col-md-2"><div class="border rounded p-2"><div class="fw-bold ${nilai >= 0 ? 'text-success' : 'text-danger'}">${nilaiSign}Rp ${Math.abs(Math.round(nilai)).toLocaleString('id-ID')}</div><small class="text-muted">Nilai Selisih</small></div></div>
                    </div>
                `;

                const hasMissingTimeConflict = conflicts.some(c => c.missing_count_time && Math.abs(parseFloat(c.stok_sekarang || 0) - parseFloat(c.stok_sistem_awal || 0)) >= 0.0005);
                if ((st.belum_input || 0) > 0) {
                    html += `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            Masih ada <strong>${st.belum_input} produk</strong> yang belum diinput stok fisiknya. Lengkapi seluruh item terlebih dahulu sebelum menyetujui SO.
                        </div>
                    `;
                    btnConfirm.disabled = true;
                } else if (hasMissingTimeConflict) {
                    html += `
                        <div class="alert alert-danger">
                            <i class="fas fa-clock me-1"></i>
                            Sebagian produk lama belum memiliki patokan <strong>waktu penghitungan (counted_at)</strong> dan stoknya telah berubah. Hitung ulang item tersebut terlebih dahulu sebelum menyetujui SO.
                        </div>
                    `;
                    btnConfirm.disabled = true;
                } else {
                    btnConfirm.disabled = false;
                }

                if (conflicts.length > 0) {
                    html += `
                        <div class="alert alert-warning">
                            <div class="fw-bold mb-1"><i class="fas fa-exchange-alt me-1"></i> Rekonsiliasi Mutasi Setelah Waktu Penghitungan (${conflicts.length} Produk)</div>
                            <p class="small mb-2">Stok Akhir = Stok Fisik + Mutasi Masuk setelah hitung &minus; Mutasi Keluar setelah hitung:</p>
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="radio" name="reconcileModeChoice" id="recApplyMutations" value="apply_with_mutations" checked>
                                <label class="form-check-label small fw-semibold" for="recApplyMutations">
                                    Pertahankan Mutasi Setelah Waktu Hitung (Direkomendasikan): Stok Akhir = Fisik + Mutasi Masuk &minus; Mutasi Keluar
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="reconcileModeChoice" id="recOverridePhysical" value="override_physical">
                                <label class="form-check-label small" for="recOverridePhysical">
                                    Timpa Paksa ke Stok Fisik: Abaikan mutasi setelah hitung, set stok produk persis sama dengan hasil fisik SO
                                </label>
                            </div>
                            <div class="table-responsive" style="max-height:220px;">
                                <table class="table table-sm table-bordered bg-white mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Produk</th>
                                            <th class="text-end">Awal SO</th>
                                            <th class="text-end">Fisik</th>
                                            <th>Waktu &amp; Petugas</th>
                                            <th class="text-end">+Masuk</th>
                                            <th class="text-end">-Keluar</th>
                                            <th class="text-end">Target</th>
                                            <th class="text-end">Stok Kini</th>
                                            <th class="text-end">Selisih Apply</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${conflicts.map(c => `
                                            <tr>
                                                <td>${escapeHtml(c.nama)} <small class="text-muted">(${escapeHtml(c.kode)})</small></td>
                                                <td class="text-end">${formatQtyDec(c.stok_sistem_awal)}</td>
                                                <td class="text-end fw-bold">${c.stok_fisik !== null ? formatQtyDec(c.stok_fisik) : '-'}</td>
                                                <td>
                                                    <div>${c.counted_at ? escapeHtml(c.counted_at) : '<span class="badge bg-danger">Tidak ada waktu</span>'}</div>
                                                    <small class="text-muted">${escapeHtml(c.counted_by_name || '-')}</small>
                                                </td>
                                                <td class="text-end text-success">+${formatQtyDec(c.mutasi_masuk || 0)}</td>
                                                <td class="text-end text-danger">-${formatQtyDec(c.mutasi_keluar || 0)}</td>
                                                <td class="text-end fw-bold text-primary">${c.target_with_mutations !== null ? formatQtyDec(c.target_with_mutations) : '-'}</td>
                                                <td class="text-end">${formatQtyDec(c.stok_sekarang)}</td>
                                                <td class="text-end fw-bold ${(c.selisih_diterapkan || 0) >= 0 ? 'text-success' : 'text-danger'}">${(c.selisih_diterapkan || 0) >= 0 ? '+' : ''}${formatQtyDec(c.selisih_diterapkan || 0)}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }

                if (diffs.length > 0) {
                    html += `
                        <h6 class="fw-bold mb-2">Daftar Item Berselisih (${diffs.length})</h6>
                        <div class="table-responsive border rounded" style="max-height:220px;">
                            <table class="table table-sm table-striped mb-0 small">
                                <thead class="table-light">
                                    <tr><th>Produk</th><th class="text-end">Awal SO</th><th class="text-end">Fisik</th><th>Waktu Hitung</th><th>Petugas</th><th class="text-end">Stok Kini</th><th class="text-end">Target</th><th class="text-end">Selisih Apply</th></tr>
                                </thead>
                                <tbody>
                                    ${diffs.map(d => `
                                        <tr>
                                            <td>${escapeHtml(d.nama)} <small class="text-muted">(${escapeHtml(d.kode || '-')})</small></td>
                                            <td class="text-end">${formatQtyDec(d.stok_sistem)}</td>
                                            <td class="text-end fw-bold">${formatQtyDec(d.stok_fisik)}</td>
                                            <td>${d.counted_at ? escapeHtml(d.counted_at) : '-'}</td>
                                            <td>${escapeHtml(d.counted_by_name || '-')}</td>
                                            <td class="text-end">${formatQtyDec(d.stok_sekarang)}</td>
                                            <td class="text-end fw-bold text-primary">${d.target_stok !== null ? formatQtyDec(d.target_stok) : '-'}</td>
                                            <td class="text-end fw-bold ${(d.selisih_diterapkan || 0) >= 0 ? 'text-success' : 'text-danger'}">${(d.selisih_diterapkan || 0) >= 0 ? '+' : ''}${formatQtyDec(d.selisih_diterapkan || 0)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `;
                } else {
                    html += '<div class="alert alert-success mb-0"><i class="fas fa-check-circle me-1"></i> Seluruh produk sesuai dengan stok sistem (tidak ada selisih).</div>';
                }

                bodyEl.innerHTML = html;
            })
            .catch(err => {
                bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Gagal memuat ringkasan: ${escapeHtml(err.message)}</div>`;
            });
        }

        function confirmApproveOpname() {
            if (!pendingApproveOpnameId) return;
            const btn = document.getElementById('btnConfirmApprove');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses persetujuan...';

            const recMode = document.querySelector('input[name="reconcileModeChoice"]:checked')?.value || '';
            const formData = new FormData();
            formData.append('action', 'approve');
            formData.append('opname_id', pendingApproveOpnameId);
            if (recMode) formData.append('reconcile_mode', recMode);

            fetch('process_opname.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data && data.success) {
                    alert(`Opname berhasil disetujui! Ref: ${data.approval_reference || '-'}\nItem disesuaikan: ${data.adjusted_count ?? 0}`);
                    location.href = 'penyesuaian_stok.php';
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check-circle me-1"></i> Setujui &amp; Terapkan Penyesuaian';
                    alert('Error: ' + (data?.message || 'Gagal menyetujui opname'));
                }
            })
            .catch(error => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check-circle me-1"></i> Setujui &amp; Terapkan Penyesuaian';
                alert('Error: ' + error.message);
            });
        }

        function deleteOpname(opnameId) {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            ask('Hapus stok opname ini? Aksi ini tidak dapat dibatalkan.', {
                title: 'Konfirmasi Hapus',
                confirmText: 'Ya, Hapus',
                tone: 'danger'
            }).then((confirmed) => {
                if (!confirmed) return;

                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('id', opnameId);

                fetch('process_opname.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Opname berhasil dihapus');
                        location.href = 'penyesuaian_stok.php';
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error: ' + error.message);
                });
            });
        }

        function removeDetailItem(btn) {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            const row = btn.closest('tr');
            const detailId = row.getAttribute('data-detail-id');
            const produkId = row.getAttribute('data-produk-id');

            ask('Hapus item produk ini dari opname?', {
                title: 'Konfirmasi Hapus Item',
                confirmText: 'Ya, Hapus',
                tone: 'danger'
            }).then((confirmed) => {
                if (!confirmed) return;

                fetch('process_opname.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'remove_product',
                        opname_id: currentOpnameId,
                        produk_id: produkId
                    })
                })
                .then(res => res.json())
                .then(res => {
                    if (res.success) {
                        row.remove();
                        updateSummaryCards();
                    } else {
                        alert(res.message || 'Gagal menghapus item');
                    }
                })
                .catch(e => {
                    row.remove();
                    updateSummaryCards();
                });
            });
        }

        function escapeHtml(text) {
            return String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
    </script>
</body>
</html>

