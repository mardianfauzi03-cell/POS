<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/cancel_transaction_helper.php';
ensureCancelTransactionSchema($conn);

// Enforce menu access - izinkan user jika memiliki akses ke menu 'purchases'
enforceMenuAccess($conn, 'purchases');
$globalPurchaseTax = getGlobalTaxSettings($conn);

function purchase_column_exists($conn, $column_name) {
        $sql = "SELECT 1
                        FROM information_schema.columns
                        WHERE table_schema = DATABASE()
                            AND table_name = 'pembelian'
                            AND column_name = ?
                        LIMIT 1";
        $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $column_name);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result && $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

function format_decimal_id_purchase($value) {
    $formatted = number_format((float)$value, 3, ',', '.');
    $formatted = rtrim(rtrim($formatted, '0'), ',');
    return $formatted === '' ? '0' : $formatted;
}

function format_purchase_summary_qty($total_original, $unit_count, $unit_name, $total_converted, $total_rows) {
    $converted_text = format_decimal_id_purchase($total_converted) . ' pcs';

    if ((int)$unit_count === 1 && trim((string)$unit_name) !== '') {
        return format_decimal_id_purchase($total_original) . ' ' . strtoupper(trim((string)$unit_name)) . ' = ' . $converted_text;
    }

    if ((int)$unit_count > 1) {
        return 'Campuran (' . (int)$total_rows . ' baris) = ' . $converted_text;
    }

    return $converted_text;
}

function build_purchase_unit_breakdown($conn, $nomor_pembelian, $has_satuan_digunakan) {
    if (!$has_satuan_digunakan || trim((string)$nomor_pembelian) === '') {
        return '';
    }

    $pTenantId = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
    $pStoreId = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
    $sql = "SELECT UPPER(COALESCE(NULLIF(TRIM(satuan_digunakan), ''), 'PCS')) as unit_name,
                   SUM(jumlah) as qty_total
            FROM pembelian
            WHERE nomor_pembelian = ? AND tenant_id = ? AND store_id = ?
            GROUP BY UPPER(COALESCE(NULLIF(TRIM(satuan_digunakan), ''), 'PCS'))
            ORDER BY unit_name ASC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return '';
    }

    $stmt->bind_param('sii', $nomor_pembelian, $pTenantId, $pStoreId);
    $stmt->execute();
    $result = $stmt->get_result();

    $parts = [];
    while ($row = $result->fetch_assoc()) {
        $parts[] = format_decimal_id_purchase($row['qty_total'] ?? 0) . ' ' . ($row['unit_name'] ?? 'PCS');
    }
    $stmt->close();

    return implode(' + ', $parts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Pembelian - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/purchases/purchases.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/mobile-report-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-pos-txn.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        /* Cart table styling dengan scroll container */
        #cartTable {
            width: 100%;
            margin-bottom: 0;
            font-size: 0.9rem;
        }
        
        #cartTable td, #cartTable th {
            padding: 0.45rem 0.6rem !important;
            vertical-align: middle;
            word-wrap: break-word;
        }

        #cartTable th {
            font-size: 0.8rem;
            line-height: 1.1;
            white-space: nowrap;
            word-wrap: normal;
        }
        
        /* Column widths - desktop */
        @media (min-width: 769px) {
            #cartTable {
                table-layout: fixed;
            }
            #cartTable th:nth-child(1),
            #cartTable td:nth-child(1) { width: 32%; }
            
            #cartTable th:nth-child(2),
            #cartTable td:nth-child(2) { width: 12%; }
            
            #cartTable th:nth-child(3),
            #cartTable td:nth-child(3) { width: 18%; }
            
            #cartTable th:nth-child(4),
            #cartTable td:nth-child(4) { width: 18%; }
            
            #cartTable th:nth-child(5),
            #cartTable td:nth-child(5) { width: 14%; }
            
            #cartTable th:nth-child(6),
            #cartTable td:nth-child(6) { width: 6%; }
        }

        @media (max-width: 768px) {
            #cartTable {
                min-width: 620px;
                table-layout: auto;
            }
            #cartTable th:nth-child(1),
            #cartTable td:nth-child(1) { min-width: 160px; }
            
            #cartTable th:nth-child(2),
            #cartTable td:nth-child(2) { min-width: 80px; }
            
            #cartTable th:nth-child(3),
            #cartTable td:nth-child(3) { min-width: 110px; }
            
            #cartTable th:nth-child(4),
            #cartTable td:nth-child(4) { min-width: 110px; }
            
            #cartTable th:nth-child(5),
            #cartTable td:nth-child(5) { min-width: 100px; }
            
            #cartTable th:nth-child(6),
            #cartTable td:nth-child(6) { min-width: 50px; }
        }

        #cartTable .qty-input {
            width: 70px;
            padding: 0.25rem 0.4rem;
            text-align: center;
            margin: 0 auto;
        }
        
        /* Scrollbar styling */
        .cart-scroll-wrapper::-webkit-scrollbar {
            width: 6px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 3px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 3px;
        }
        
        .cart-scroll-wrapper::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        
        /* Firefox scrollbar */
        .cart-scroll-wrapper {
            scrollbar-width: thin;
            scrollbar-color: #888 #f1f1f1;
        }

        /* Modal pembelian: lebih lebar, lebih ringkas */
        #addPurchaseModal .modal-dialog {
            max-width: min(980px, calc(100vw - 1rem));
        }

        #addPurchaseModal .modal-header,
        #addPurchaseModal .modal-footer {
            padding: 0.5rem 0.85rem;
        }

        #addPurchaseModal .modal-body {
            padding: 0.5rem 0.85rem;
        }

        #addPurchaseModal .modal-body .row.mb-4 {
            margin-bottom: 0.5rem !important;
        }

        #addPurchaseModal .modal-body .card {
            margin-bottom: 0.5rem;
        }

        #addPurchaseModal .modal-body .card-header {
            padding: 0.4rem 0.75rem;
        }

        #addPurchaseModal .modal-body .card-body {
            padding: 0.6rem 0.75rem;
        }

        #addPurchaseModal .form-label {
            margin-bottom: 0.2rem;
        }

        #addPurchaseModal .form-control,
        #addPurchaseModal .form-select {
            padding: 0.3rem 0.5rem;
        }

        #addPurchaseModal .input-group-text {
            padding: 0.3rem 0.5rem;
        }

        #addPurchaseModal .btn {
            padding: 0.35rem 0.65rem;
        }

        .qty-summary-hover {
            cursor: help;
            text-decoration: underline dotted;
            text-underline-offset: 2px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Manajemen Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-3 mt-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h2 class="mb-0 mobile-hide-dup-title">Manajemen Pembelian</h2>
                <div class="d-flex gap-2 flex-wrap w-100 w-md-auto justify-content-md-end">
                    <button type="button" class="btn btn-primary flex-fill flex-md-grow-0" data-bs-toggle="modal" data-bs-target="#addPurchaseModal">
                        <i class="fas fa-plus"></i> Tambah Pembelian Baru
                    </button>
                </div>
            </div>

            <!-- Search filter with camera barcode scanner -->
            <div class="row mb-3 g-2 align-items-center">
                <div class="col-md-5 col-12">
                    <div class="input-group">
                        <input type="text" class="form-control" id="searchPurchaseTable" placeholder="Cari No SJ / Supplier / Barcode...">
                        <button type="button" class="btn btn-outline-primary btn-barcode-scan" id="btnScanPurchaseSearch" title="Scan Barcode Kamera">
                            <i class="fas fa-camera"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-7 col-12">
                    <div class="mobile-crud-pills" id="purchaseStatusPills">
                        <button type="button" class="mobile-crud-pill active" data-status-filter="">Semua</button>
                        <button type="button" class="mobile-crud-pill" data-status-filter="paid">Lunas</button>
                        <button type="button" class="mobile-crud-pill" data-status-filter="partial">Sebagian</button>
                        <button type="button" class="mobile-crud-pill" data-status-filter="pending">Pending</button>
                        <button type="button" class="mobile-crud-pill" data-status-filter="cancelled">Dibatalkan</button>
                        <button type="button" class="mobile-crud-pill" onclick="if(window.POSCancelTx) POSCancelTx.openHistoryModal('pembelian');"><i class="fas fa-history me-1"></i>Riwayat Batal</button>
                    </div>
                </div>
            </div>

            <?php
            // Group purchases by nomor_pembelian
            $has_jumlah_konversi = purchase_column_exists($conn, 'jumlah_konversi');
            $has_satuan_digunakan = purchase_column_exists($conn, 'satuan_digunakan');

            $total_converted_expr = $has_jumlah_konversi
                ? "SUM(CASE WHEN p.jumlah_konversi > 0 THEN p.jumlah_konversi ELSE p.jumlah END)"
                : "SUM(p.jumlah)";

            $unit_count_expr = $has_satuan_digunakan
                ? "COUNT(DISTINCT CASE WHEN TRIM(COALESCE(p.satuan_digunakan, '')) <> '' THEN UPPER(TRIM(p.satuan_digunakan)) END)"
                : "0";

            $unit_name_expr = $has_satuan_digunakan
                ? "COALESCE(MAX(CASE WHEN TRIM(COALESCE(p.satuan_digunakan, '')) <> '' THEN p.satuan_digunakan END), '')"
                : "''";

            $purTenantId = (int)getCurrentTenantId();
            $purStoreId = (int)getCurrentStoreId();
            $sql = "SELECT 
                        p.nomor_pembelian as nomor_pembelian,
                        p.tanggal_pembelian as tanggal_pembelian,
                        s.nama as supplier,
                        COUNT(p.id) as total_items,
                        SUM(p.jumlah) as total_qty_original,
                        {$total_converted_expr} as total_qty_converted,
                        {$unit_count_expr} as total_unit_types,
                        {$unit_name_expr} as unit_name,
                        SUM(p.total_biaya) as total_cost,
                        p.status_pembayaran as status_pembayaran,
                        COALESCE(MAX(p.status), 'completed') as pur_status,
                        MAX(p.cancel_reason) as cancel_reason,
                        MAX(p.cancelled_by_name) as cancelled_by_name,
                        MAX(p.cancelled_at) as cancelled_at
                    FROM pembelian p 
                    LEFT JOIN pemasok s ON p.pemasok_id = s.id AND s.tenant_id = p.tenant_id AND s.store_id = p.store_id
                    WHERE p.tenant_id = {$purTenantId} AND p.store_id = {$purStoreId} AND p.nomor_pembelian IS NOT NULL
                    GROUP BY p.nomor_pembelian, p.tanggal_pembelian, s.nama, p.status_pembayaran
                    ORDER BY p.tanggal_pembelian DESC";

            $result = $conn->query($sql);
            $purchaseRows = [];
            if ($result && $result->num_rows > 0) {
                while ($r = $result->fetch_assoc()) {
                    $purchaseRows[] = $r;
                }
            }
            $purDateGroups = [];
            foreach ($purchaseRows as $row) {
                $ts = strtotime($row['tanggal_pembelian']);
                $dKey = $ts ? date('Y-m-d', $ts) : 'unknown';
                $dLabel = $ts ? date('d/m/Y', $ts) : '-';
                $dayNum = $ts ? date('d', $ts) : '--';
                $timeStr = $ts ? date('H:i', $ts) : '';
                $purStatus = strtolower((string)($row['pur_status'] ?? 'completed'));
                $isCancelled = ($purStatus === 'cancelled');
                $statusVal = $isCancelled ? 'cancelled' : (string)($row['status_pembayaran'] ?? 'pending');
                $statusText = $isCancelled ? 'Dibatalkan' : ($statusVal === 'paid' ? 'Lunas' : ($statusVal === 'partial' ? 'Sebagian' : 'Pending'));
                $noSjRaw = (string)($row['nomor_pembelian'] ?? '');
                $supRaw = (string)(($row['supplier'] ?? '') !== '' ? $row['supplier'] : 'Tanpa Supplier');
                $totalCost = (float)($row['total_cost'] ?? 0);

                if (!isset($purDateGroups[$dKey])) {
                    $purDateGroups[$dKey] = [
                        'dateKey' => $dKey,
                        'dateLabel' => $dLabel,
                        'dayNum' => $dayNum,
                        'invoices' => []
                    ];
                }
                $purDateGroups[$dKey]['invoices'][] = [
                    'no_sj' => $noSjRaw,
                    'supplier' => $supRaw,
                    'total_cost' => $totalCost,
                    'status' => $statusVal,
                    'is_cancelled' => $isCancelled,
                    'cancel_reason' => (string)($row['cancel_reason'] ?? ''),
                    'cancelled_by_name' => (string)($row['cancelled_by_name'] ?? ''),
                    'cancelled_at' => (string)($row['cancelled_at'] ?? ''),
                    'status_text' => $statusText,
                    'time' => $timeStr,
                    'search' => strtolower($noSjRaw . ' ' . $supRaw . ' ' . $statusText . ' ' . $dLabel . ($isCancelled ? ' dibatalkan cancelled' : ''))
                ];
            }
            ?>

            <!-- Mobile Simple Drilldown (Tanggal tgl/bln/thn -> No SJ & Supplier -> Detail + Cetak) -->
            <div class="mobile-only-view mb-3">
                <div class="mobile-report-container" id="mobilePurchaseDrilldown">
                    <div id="purViewDates">
                        <div class="mobile-report-list" id="purDatesList"></div>
                        <div class="mobile-empty-state" id="purDatesEmpty" style="display: none;">
                            <i class="fas fa-calendar-times"></i>
                            <h6>Belum ada pembelian</h6>
                            <p class="small text-muted mb-0">Tidak ada data pembelian yang sesuai filter.</p>
                        </div>
                    </div>

                    <div id="purViewInvoices" style="display: none;">
                        <div class="td-drill-header">
                            <button type="button" class="td-back-btn" id="purBtnBackToDates">
                                <i class="fas fa-arrow-left"></i> Tanggal
                            </button>
                            <span class="td-drill-date-pill" id="purSelectedDateLabel">-</span>
                        </div>
                        <div class="mobile-report-list" id="purInvoicesList"></div>
                        <div class="mobile-empty-state" id="purInvoicesEmpty" style="display: none;">
                            <i class="fas fa-file-invoice"></i>
                            <h6>Data pembelian kosong</h6>
                            <p class="small text-muted mb-0">Tidak ada transaksi pembelian di tanggal ini.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="desktop-table-hide-mobile">
            <div class="table-scroll-container mobile-untrap-scroll">
            <table class="table table-striped table-hover" id="purchaseMainTable">
                <thead class="table-dark">
                    <tr>
                        <th>No SJ</th>
                        <th>Tanggal</th>
                        <th>Supplier</th>
                        <th>Total Item</th>
                        <th>Total Biaya</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (!empty($purchaseRows)) {
                        foreach ($purchaseRows as $row) {
                            $isPurCancelled = (strtolower((string)($row['pur_status'] ?? 'completed')) === 'cancelled');
                            $status_class = $isPurCancelled ? 'danger' : ($row['status_pembayaran'] == 'paid' ? 'success' : ($row['status_pembayaran'] == 'partial' ? 'warning' : 'danger'));
                            $status_text = $isPurCancelled ? 'Dibatalkan' : ($row['status_pembayaran'] == 'paid' ? 'Lunas' : ($row['status_pembayaran'] == 'partial' ? 'Sebagian' : 'Pending'));
                            $data_status = $isPurCancelled ? 'cancelled' : (string)($row['status_pembayaran'] ?? 'pending');
                            $qty_summary = format_purchase_summary_qty(
                                $row['total_qty_original'] ?? 0,
                                $row['total_unit_types'] ?? 0,
                                $row['unit_name'] ?? '',
                                $row['total_qty_converted'] ?? 0,
                                $row['total_items'] ?? 0
                            );
                            $qty_breakdown = build_purchase_unit_breakdown($conn, $row['nomor_pembelian'] ?? '', $has_satuan_digunakan);
                            $tooltip_text = $qty_breakdown !== '' ? ('Detail satuan: ' . $qty_breakdown) : ('Ringkasan qty: ' . $qty_summary);
                            
                            echo "<tr data-status='" . htmlspecialchars($data_status) . "'" . ($isPurCancelled ? " class='table-secondary opacity-75'" : "") . ">";
                            echo "<td data-label='No SJ'><strong>" . htmlspecialchars($row["nomor_pembelian"]) . "</strong></td>";
                            echo "<td data-label='Tanggal'>" . date('d/m/Y H:i:s', strtotime($row["tanggal_pembelian"])) . "</td>";
                            echo "<td data-label='Supplier'>" . htmlspecialchars($row["supplier"]) . "</td>";
                            echo "<td data-label='Total Item'><span class='qty-summary-hover' data-bs-toggle='tooltip' data-bs-placement='top' data-bs-title='" . htmlspecialchars($tooltip_text, ENT_QUOTES, 'UTF-8') . "'>" . htmlspecialchars($qty_summary) . "</span></td>";
                            echo "<td data-label='Total Biaya'><strong style='color: " . ($isPurCancelled ? "#64748b; text-decoration: line-through;" : "#4f46e5;") . "'>Rp " . number_format($row["total_cost"], 0, ',', '.') . "</strong></td>";
                            echo "<td data-label='Status'><span class='badge bg-{$status_class}'>{$status_text}</span></td>";
                            echo "<td data-label='Action'>
                                    <div class='btn-group'>
                                        <button class='btn btn-info btn-sm' onclick='viewPurchaseDetail(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\")' title='Detail'>
                                            <i class='fas fa-eye'></i>
                                        </button>
                                        <button class='btn btn-success btn-sm' onclick='printExisting(\"" . htmlspecialchars($row["nomor_pembelian"]) . "\")' title='Cetak'>
                                            <i class='fas fa-print'></i>
                                        </button>
                                    </div>
                                  </td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='7' class='text-center'>Belum ada pembelian</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
            </div>
            </div>
        </div>
    </div>

    <!-- Modal Form Pembelian -->
    <div class="modal fade mobile-management-modal" id="addPurchaseModal" tabindex="-1" aria-labelledby="addPurchaseModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addPurchaseModalLabel">
                        <i class="fas fa-shopping-cart"></i> Form Pembelian Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="purchaseForm">
                        <!-- Notifikasi Draft Belum Diselesaikan -->
                        <div class="pos-txn-draft-banner" id="purchaseDraftBanner" style="display: none;">
                            <div>
                                <i class="fas fa-history me-1 text-warning"></i>
                                <span id="purchaseDraftBannerText">Ada draft transaksi pembelian yang belum diselesaikan.</span>
                            </div>
                            <div class="draft-actions">
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="discardPurchaseDraft()" title="Hapus draft">
                                    <i class="fas fa-trash-alt me-1"></i>Hapus Draft
                                </button>
                            </div>
                        </div>
                        <!-- Mobile Catalog View (hanya tampil di HP saat view = catalog) -->
                        <div id="mobilePurchaseCatalogView" class="d-md-none">
                            <div class="pos-txn-sticky-bar">
                                <div class="pos-txn-search-row">
                                    <div class="pos-txn-search-box">
                                        <i class="fas fa-search text-muted"></i>
                                        <input type="text" id="mobilePurchaseCatalogSearch" placeholder="Cari nama produk / kode / barcode..." autocomplete="off">
                                    </div>
                                    <button type="button" class="pos-txn-tool-btn btn-scan" onclick="document.getElementById('btnScanPurchaseProduct')?.click()" title="Scan Barcode Kamera">
                                        <i class="fas fa-barcode"></i>
                                    </button>
                                    <button type="button" class="pos-txn-tool-btn" data-bs-toggle="modal" data-bs-target="#modalTambahProdukPurchase" title="Tambah Produk Baru">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="pos-txn-catalog-wrap mt-2" id="mobilePurchaseCatalogWrap">
                                <div class="pos-txn-catalog-header">
                                    <span class="small fw-bold text-dark"><i class="fas fa-boxes text-primary me-1"></i>Katalog Produk (<span id="mobilePurchaseCatalogCount">0</span>)</span>
                                    <span class="small text-muted">Tap produk untuk pilih satuan</span>
                                </div>
                                <div class="pos-txn-catalog-grid" id="mobilePurchaseCatalogGrid"></div>
                            </div>
                        </div>

                        <!-- Mobile Cart Top Bar (hanya tampil di HP saat view = cart) -->
                        <div id="mobilePurchaseCartTopBar" class="d-md-none mb-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnBackToPurchaseCatalog">
                                <i class="fas fa-arrow-left me-1"></i>Kembali ke Katalog
                            </button>
                            <span class="badge bg-primary rounded-pill px-3 py-2" id="mobileCartHeaderCount">0 Item</span>
                        </div>

                        <!-- Informasi Pembelian (Collapsible di Mobile Cart View, Normal di Desktop) -->
                        <div id="purchaseHeaderInfoWrap" class="mb-3">
                            <button type="button" class="pos-txn-collapse-btn d-md-none mb-2" data-bs-toggle="collapse" data-bs-target="#purchaseHeaderCollapse" aria-expanded="true" id="btnTogglePurchaseHeaderInfo">
                                <span><i class="fas fa-file-invoice me-1 text-primary"></i>Informasi Pembelian (No SJ, Tanggal, Supplier)</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            <div class="collapse show d-md-block" id="purchaseHeaderCollapse">
                                <div class="row g-2" id="purchaseHeaderInfo">
                                    <div class="col-7 col-md-4" id="purchaseNoSjGroup">
                                        <label class="form-label mb-1"><strong>No SJ</strong> <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="noSJ" name="no_sj" placeholder="SJ-..." required>
                                        <small class="text-info d-none d-md-block">✓ Nomor digunakan apa adanya. Pastikan UNIK!</small>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" id="autoNoSJ" checked>
                                            <label class="form-check-label small" for="autoNoSJ">Otomatis</label>
                                        </div>
                                    </div>
                                    <div class="col-5 col-md-4" id="purchaseDateGroup">
                                        <label class="form-label mb-1"><strong>Tanggal</strong></label>
                                        <input type="datetime-local" class="form-control form-control-sm" id="purchaseDate" name="purchase_date" value="<?php echo date('Y-m-d\TH:i:s'); ?>" step="1" required>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label mb-1"><strong>Supplier</strong> <span class="text-danger">*</span></label>
                                        <div class="input-group input-group-sm">
                                            <select class="form-control" id="supplierId" name="supplier_id" required>
                                                <option value="">-- Pilih Supplier --</option>
                                                <?php
                                                // Use aktif filter only if column exists, otherwise select all suppliers
                                                $colCheck = $conn->query("SHOW COLUMNS FROM pemasok LIKE 'aktif'");
                                                if ($colCheck && $colCheck->num_rows > 0) {
                                                    $sql = "SELECT * FROM pemasok WHERE tenant_id = {$purTenantId} AND store_id = {$purStoreId} AND aktif = 1 ORDER BY nama";
                                                } else {
                                                    $sql = "SELECT * FROM pemasok WHERE tenant_id = {$purTenantId} AND store_id = {$purStoreId} ORDER BY nama";
                                                }
                                                $result = $conn->query($sql);
                                                if ($result && $result->num_rows > 0) {
                                                    while($row = $result->fetch_assoc()) {
                                                        echo "<option value='" . $row["id"] . "'>" . htmlspecialchars($row["nama"]) . "</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addSupplierModal" title="Tambah Supplier Baru">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Product Selection (Desktop Form - Hidden on Mobile Flow) -->
                        <div class="card mb-3 pos-txn-flat-card d-none d-md-block" id="purchaseDesktopItemCard">
                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                <strong>Detail Item Dibeli</strong>
                            </div>
                            <div class="card-body">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="form-label mb-0"><strong>Produk</strong></label>
                                            <div class="d-flex gap-1">
                                                <button type="button" class="btn btn-success btn-sm py-0 px-2" id="btnAddNewProductPurchase" data-bs-toggle="modal" data-bs-target="#modalTambahProdukPurchase" title="Tambah Produk Baru Langsung">
                                                    <i class="fas fa-plus"></i> <span style="font-size: 11px;">+ Produk Baru</span>
                                                </button>
                                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-barcode-scan" id="btnScanPurchaseProduct" title="Scan Barcode Kamera HP">
                                                    <i class="fas fa-camera"></i> <span style="font-size: 11px;">Scan</span>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="position-relative">
                                            <input type="text" class="form-control" id="productSearchInput" placeholder="Ketik nama produk / scan..." autocomplete="off">
                                            <div id="productSuggestions" class="list-group position-absolute w-100 shadow-sm" style="display: none; z-index: 1050; max-height: 250px; overflow-y: auto; top: 100%; left: 0;"></div>
                                        </div>
                                        <select class="form-control d-none" id="productSelect">
                                            <option value="">-- Pilih Produk --</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label class="form-label mb-1">Jumlah</label>
                                        <input type="number" class="form-control" id="productQty" placeholder="0" value="" min="0.001" step="any">
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label class="form-label mb-1">Satuan</label>
                                        <select class="form-control" id="productUnit">
                                            <option value="">-- Pilih Satuan --</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-2 pos-txn-desktop-only-field" id="purchaseCostCol">
                                        <label class="form-label mb-1">Harga Beli</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="productCost" placeholder="0">
                                    </div>
                                    <div class="col-6 col-md-2 pos-txn-desktop-only-field" id="purchaseSellCol">
                                        <label class="form-label mb-1">Harga Jual</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="productSell" placeholder="0">
                                    </div>
                                </div>
                                <!-- Harga Modal Per Kg & Pajak Modal Info -->
                                <div class="row g-2 mt-1 align-items-center">
                                    <div class="col-md-7">
                                        <small id="pricePerKgInfo" class="text-info d-block" style="font-style: italic;"></small>
                                        <small id="purchaseTaxPreviewInfo" class="text-success d-block fw-semibold"></small>
                                    </div>
                                    <div class="col-md-5">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="purchaseApplyDefaultSellPrice">
                                            <label class="form-check-label small" for="purchaseApplyDefaultSellPrice">
                                                Pakai Modal+Pajak sbg Saran Harga Jual (Mekanisme C)
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-2 mt-2 align-items-end">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label mb-1 small text-muted">Tgl Kedaluwarsa / Expiry <span class="fw-normal">(Opsional)</span></label>
                                        <input type="date" class="form-control form-control-sm" id="productExpiredDate">
                                    </div>
                                    <div class="col-12 col-md-3 ms-auto">
                                        <button type="button" class="btn btn-success w-100" id="addToCartBtn" style="min-height: 40px;">
                                            <i class="fas fa-plus me-1"></i> Tambah ke Keranjang
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Cart Table -->
                        <div class="card pos-txn-flat-card mb-3" id="mobilePurchaseCartSection">
                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                <strong>Keranjang Pembelian</strong>
                                <span class="badge bg-primary" id="cartCount">0 item</span>
                            </div>
                            <div class="card-body">
                                <!-- Mobile Compact Cart List -->
                                <div class="mobile-only-view">
                                    <div class="pos-txn-cart-list" id="mobilePurchaseCartList">
                                        <div class="text-center text-muted small py-3">Keranjang masih kosong</div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small">
                                        <span class="text-muted">Pajak Modal: <strong class="text-success" id="mobilePurchaseTaxTotal">Rp 0</strong></span>
                                        <span>Total: <strong class="text-primary fs-6" id="mobilePurchaseInlineTotal">Rp 0</strong></span>
                                    </div>
                                </div>

                                <div class="table-responsive desktop-table-hide-mobile">
                                    <div class="cart-scroll-wrapper" style="max-height: 400px; overflow-y: auto; overflow-x: auto; -webkit-overflow-scrolling: touch; position: relative;">
                                        <table class="table table-bordered align-middle" id="cartTable">
                                            <thead class="table-light" style="position: sticky; top: 0; z-index: 10; background: white;">
                                                <tr>
                                                    <th>Produk</th>
                                                    <th class="text-center">Jumlah</th>
                                                    <th class="text-end">Harga Beli</th>
                                                    <th class="text-end">Harga Jual</th>
                                                    <th class="text-end">Subtotal</th>
                                                    <th class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody id="cartBody">
                                                <tr id="emptyCartRow">
                                                    <td colspan="6" class="text-center text-muted">Keranjang masih kosong</td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="table-light">
                                                    <td colspan="4" class="text-end"><small class="text-muted">Total Pajak Modal:</small></td>
                                                    <td colspan="2"><small class="fw-bold text-success" id="totalPurchaseTax">Rp 0</small></td>
                                                </tr>
                                                <tr class="table-secondary" style="position: sticky; bottom: 0; z-index: 10; background: #e9ecef;">
                                                    <td colspan="4" class="text-end"><strong>Total Pembelian (Termasuk Pajak):</strong></td>
                                                    <td colspan="2"><strong id="totalCost">Rp 0</strong></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Info -->
                        <div id="purchasePaymentSection">
                        <div class="row g-2 mt-2">
                            <div class="col-md-6">
                                <label class="form-label mb-1">Status Pembayaran</label>
                                <select class="form-control" id="paymentStatus" name="payment_status">
                                    <option value="paid">Lunas</option>
                                    <option value="partial">Pembayaran Sebagian</option>
                                    <option value="pending">Belum Dibayar</option>
                                </select>
                            </div>
                            <div class="col-12 d-md-none mt-2">
                                <button type="button" class="pos-txn-collapse-btn" data-bs-toggle="collapse" data-bs-target="#mobilePurchaseExtrasCollapse" aria-expanded="false">
                                    <span><i class="fas fa-sliders-h me-1 text-primary"></i>Detail Tambahan (Catatan, Biaya Sopir, Kuli, DP)</span>
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                        </div>

                        <div class="collapse d-md-block mt-2" id="mobilePurchaseExtrasCollapse">
                            <div class="row g-2">
                                <div class="col-md-12">
                                    <label class="form-label mb-1">Catatan</label>
                                    <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Catatan tambahan (opsional)"></textarea>
                                </div>
                                <div class="col-4 col-md-4">
                                    <label class="form-label mb-1 small">Biaya Sopir</label>
                                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="biayaSopir" name="biaya_sopir" placeholder="0" value="0">
                                </div>
                                <div class="col-4 col-md-4">
                                    <label class="form-label mb-1 small">Biaya Kuli</label>
                                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="biayaKuli" name="biaya_kuli" placeholder="0" value="0">
                                </div>
                                <div class="col-4 col-md-4">
                                    <label class="form-label mb-1 small">DP</label>
                                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="dp" name="dp" placeholder="0" value="0">
                                </div>
                            </div>
                        </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer flex-wrap gap-2" id="purchaseModalFooter">
                    <!-- Sticky Bottom Bar Mobile: Mode Katalog (Hanya Indikator Keranjang & Lihat Item) -->
                    <div class="d-flex d-md-none w-100 justify-content-between align-items-center bg-light border rounded-3 px-3 py-2" id="mobileCatalogStickyBar">
                        <div>
                            <div class="small text-muted">Keranjang Pembelian (<strong id="mobilePurchaseCartBadge">0 Item</strong>)</div>
                            <div class="fw-bold text-primary" id="mobilePurchaseTotalCost">Rp 0</div>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm px-3 py-2 fw-semibold" id="btnOpenMobilePurchaseCart">
                            <i class="fas fa-shopping-cart me-1"></i>Lihat Item
                        </button>
                    </div>
                    <!-- Tombol Aksi (Desktop normal; Mobile hanya tampil saat Mode Keranjang) -->
                    <div class="purchase-footer-actions d-flex flex-wrap gap-2 ms-auto" id="mobileCartStickyActions">
                        <button type="button" class="btn btn-outline-danger" id="btnResetPurchaseDraft" onclick="discardPurchaseDraft()">
                            <i class="fas fa-trash-alt me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-secondary" id="btnClosePurchaseModal" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-primary" id="btnSubmitPurchase" onclick="submitPurchase()">
                            <i class="fas fa-save"></i> Simpan Pembelian
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Pemilihan Multisatuan (Khusus Mobile Flow) -->
    <div class="modal fade" id="mobilePurchaseUnitModal" tabindex="-1" aria-labelledby="mobilePurchaseUnitModalLabel" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white py-2 px-3">
                    <div>
                        <h6 class="modal-title mb-0 fw-bold" id="mobilePurchaseUnitModalLabel">Pilih Satuan Produk</h6>
                        <small class="opacity-75" id="mobileUnitProductCode">-</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="mobileUnitErrorBox" class="alert alert-danger py-2 small mb-2" style="display: none;"></div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-2">Pilih Satuan Pembelian:</label>
                        <div id="mobileUnitOptionsList" class="mobile-unit-options-list"></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Jumlah</label>
                            <input type="number" class="form-control" id="mobileUnitQty" min="0.001" step="any" inputmode="decimal" value="1">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Harga Modal / Satuan</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="mobileUnitCost" value="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Harga Jual / Satuan</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="mobileUnitSell" value="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted mb-1">Tgl Kedaluwarsa</label>
                            <input type="date" class="form-control" id="mobileUnitExpiry">
                        </div>
                    </div>
                    <div class="mt-2 p-2 rounded bg-light border small" id="mobileUnitRefBox">
                        <div class="text-muted" id="mobileUnitBaseRef">-</div>
                        <div class="text-success fw-semibold mt-1" id="mobileUnitTaxPreview"></div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="mobileUnitApplyDefaultSell">
                            <label class="form-check-label small" for="mobileUnitApplyDefaultSell">Pakai Modal+Pajak sbg Saran Harga Jual</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer d-flex gap-2">
                    <button type="button" class="btn btn-secondary flex-fill" data-bs-dismiss="modal">BATAL</button>
                    <button type="button" class="btn btn-primary flex-fill fw-bold" id="btnConfirmMobileUnit">OK</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Detail Pembelian -->
    <div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="detailModalLabel">Detail Pembelian</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <div class="text-center">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer flex-wrap gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <?php if (strtolower((string)($_SESSION['role'] ?? '')) === 'admin'): ?>
                    <button type="button" class="btn btn-danger" id="btnCancelPurchaseModal" style="display:none;">
                        <i class="fas fa-ban me-1"></i> Batalkan Pembelian
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary" id="btnPreviewShareFromDetailModal" onclick="if (window.CURRENT_DETAIL_NO_SJ) openPurchasePreviewModal(window.CURRENT_DETAIL_NO_SJ);">
                        <i class="fas fa-share-alt me-1"></i> Preview &amp; Bagikan
                    </button>
                    <button type="button" class="btn btn-success" id="btnPrintFromDetailModal" onclick="if (window.CURRENT_DETAIL_NO_SJ) printExisting(window.CURRENT_DETAIL_NO_SJ);">
                        <i class="fas fa-print me-1"></i> Cetak
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Preview Pembelian & Bagikan (Gaya Transaksi Detail Penjualan) -->
    <div class="modal fade" id="printPreviewModal" tabindex="-1" aria-labelledby="printPreviewModalLabel" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.2); overflow: hidden;">
                <div class="modal-header d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px 15px 0 0; padding: 12px 16px;">
                    <h5 class="modal-title text-white mb-0" id="printPreviewModalLabel" style="font-size: 15.5px; font-weight: 700;">
                        <i class="fas fa-receipt me-2"></i> Preview Pembelian
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-light text-primary fw-bold" id="btnDownloadPurchasePhoto" onclick="downloadPurchasePreviewImage()" style="border-radius: 8px; font-size: 12px; padding: 5px 10px;">
                            <i class="fas fa-download me-1"></i> Download
                        </button>
                        <button type="button" class="btn btn-sm btn-light text-success fw-bold" id="btnSharePurchasePhoto" onclick="sharePurchasePreviewImage()" style="border-radius: 8px; font-size: 12px; padding: 5px 10px;">
                            <i class="fas fa-share-alt me-1"></i> Bagikan
                        </button>
                        <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-3" style="max-height: 70vh; overflow-y: auto; background: #e2e8f0; display: flex; flex-direction: column; align-items: center;">
                    <div id="printPreviewContent" style="background: #fff; padding: 10px; border-radius: 6px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); max-width: 100%;"></div>
                </div>
                <div class="modal-footer justify-content-center flex-wrap gap-2" style="border-top: 1px solid #e9ecef; padding: 10px 12px; background: #ffffff;">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 py-2" data-bs-dismiss="modal" style="border-radius: 8px;">
                        <i class="fas fa-times me-1"></i> Tutup
                    </button>
                    <button type="button" class="btn btn-primary btn-sm px-3 py-2 fw-bold" id="btnPrintFromPreviewModal" onclick="printCurrentPurchasePreview()" style="border-radius: 8px;">
                        <i class="fas fa-print me-1"></i> Cetak
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Bagikan Pembelian via WhatsApp (Foto / Teks) -->
    <div class="modal fade" id="purchaseWaModal" tabindex="-1" aria-hidden="true" style="z-index: 1068;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.22); overflow: hidden;">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); padding: 12px 16px;">
                    <h6 class="modal-title mb-0 fw-bold"><i class="fab fa-whatsapp me-2"></i> Kirim / Bagikan Struk Pembelian</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted mb-1">Nomor WhatsApp Tujuan (Opsional)</label>
                        <input type="tel" class="form-control form-control-sm" id="purchaseWaPhoneInput" placeholder="Contoh: 081234567890">
                    </div>

                    <ul class="nav nav-pills nav-fill mb-3 small" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-1" id="pur-wa-photo-tab" data-bs-toggle="pill" data-bs-target="#purWaPhotoPane" type="button" role="tab">
                                <i class="fas fa-image me-1"></i> Foto Struk
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1" id="pur-wa-text-tab" data-bs-toggle="pill" data-bs-target="#purWaTextPane" type="button" role="tab">
                                <i class="fas fa-align-left me-1"></i> Teks Struk
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active text-center" id="purWaPhotoPane" role="tabpanel">
                            <div id="purchaseWaImageLoading" class="py-4 text-muted small">
                                <i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i>
                                <div>Membuat gambar foto struk pembelian...</div>
                            </div>
                            <div id="purchaseWaImageWrap" style="display:none;">
                                <img id="purchaseWaImagePreview" src="" alt="Preview Foto Pembelian" style="max-width: 100%; max-height: 260px; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                            </div>
                        </div>
                        <div class="tab-pane fade" id="purWaTextPane" role="tabpanel">
                            <textarea id="purchaseWaTextPreview" class="form-control form-control-sm font-monospace" rows="8" style="font-size: 11.5px;"></textarea>
                        </div>
                    </div>

                    <div id="purchaseWaAlert" class="alert alert-success py-1 px-2 mt-2 mb-0 small text-center" style="display:none;"></div>
                </div>
                <div class="modal-footer p-2 border-top d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="downloadPurchasePreviewImage()">
                        <i class="fas fa-download me-1"></i> Download Foto
                    </button>
                    <button type="button" class="btn btn-success btn-sm flex-fill fw-bold" onclick="sendPurchaseWa()">
                        <i class="fab fa-whatsapp me-1"></i> Kirim WhatsApp
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Produk Baru Langsung dari Pembelian -->
    <div class="modal fade" id="modalTambahProdukPurchase" tabindex="-1" aria-labelledby="modalTambahProdukPurchaseLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" style="max-width: min(720px, calc(100vw - 1rem));">
            <div class="modal-content font-aria-readable">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="modalTambahProdukPurchaseLabel"><i class="fas fa-plus-circle me-1"></i> Tambah Produk Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formTambahProdukPurchase">
                    <input type="hidden" name="is_ajax" value="1">
                    <div class="modal-body" style="padding: 1rem;">
                        <div class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.85rem;">
                            <i class="fas fa-info-circle me-1"></i> Produk yang ditambahkan di sini akan otomatis dipilih untuk pembelian. Stok produk akan bertambah saat transaksi pembelian disimpan.
                        </div>
                        <h6 class="border-bottom pb-1 mb-2" style="font-size: 0.95rem;"><i class="fas fa-box"></i> Data Produk</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kode Produk <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control form-control-sm" name="kode" id="kodeTambahPurchase" placeholder="BR001" required>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoGenerateProductCodePurchase(this)" title="Buat kode otomatis">Auto</button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama Produk <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="nama" id="namaTambahPurchase" placeholder="Nama Produk" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control form-control-sm" name="barcode" id="barcodeTambahPurchase" placeholder="Barcode">
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-barcode-scan" data-barcode-target="#barcodeTambahPurchase" title="Scan Barcode"><i class="fas fa-camera"></i></button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoGenerateProductBarcodePurchase(this)" title="Buat barcode otomatis">Auto</button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kategori</label>
                                <select class="form-control form-control-sm" name="kategori_id" id="kategoriSelectPurchase">
                                    <option value="">-- Pilih Kategori --</option>
                                    <?php
                                    $res_kat = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = " . (int)getCurrentTenantId() . " AND store_id = " . (int)getCurrentStoreId() . " AND is_active = 1 ORDER BY nama");
                                    if ($res_kat) {
                                        while ($k = $res_kat->fetch_assoc()) {
                                            echo "<option value='" . $k['id'] . "'>" . htmlspecialchars($k['nama']) . "</option>";
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mt-1">
                            <div class="col-md-4">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Beli <span class="text-danger">*</span></label>
                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" name="harga_beli" id="hargaBeliTambahPurchase" placeholder="0" required>
                                <small class="text-muted d-block" style="font-size: 0.75rem;">per satuan dasar</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Jual <span class="text-danger">*</span></label>
                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" name="harga_jual" id="hargaJualTambahPurchase" placeholder="0" required>
                                <small class="text-muted d-block" style="font-size: 0.75rem;">per satuan dasar</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Stok Awal</label>
                                <input type="number" class="form-control form-control-sm bg-light" name="stok" id="stokTambahPurchase" value="0" readonly title="Stok awal 0. Stok bertambah saat pembelian selesai.">
                                <small class="text-muted d-block" style="font-size: 0.75rem;">(Stok bertambah via pembelian)</small>
                            </div>
                        </div>

                        <!-- Multisatuan Section -->
                        <h6 class="border-bottom pb-1 mb-2 mt-3" style="font-size: 0.95rem;"><i class="fas fa-balance-scale"></i> Multi Satuan</h6>
                        
                        <!-- Satuan Terkecil -->
                        <div class="card mb-2">
                            <div class="card-body" style="padding: 0.75rem;">
                                <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box"></i> Satuan Terkecil (Dasar)</h6>
                                <div class="row g-2">
                                    <div class="col-md-12">
                                        <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan Dasar <span class="text-danger">*</span></label>
                                        <select class="form-control form-control-sm" id="satuanTerkecilSelectPurchase" name="satuanTerkecilSelect" onchange="updateSatuanTerkecilPurchaseDisplay()">
                                            <option value="pcs">pcs</option>
                                            <option value="kg">kg</option>
                                            <option value="gram">gram</option>
                                            <option value="liter">liter</option>
                                            <option value="bungkus">bungkus</option>
                                            <?php
                                            $res_satuan_p = $conn->query("SELECT id, nama_satuan FROM satuan WHERE tenant_id = " . (int)getCurrentTenantId() . " AND store_id = " . (int)getCurrentStoreId() . " ORDER BY nama_satuan");
                                            if ($res_satuan_p) {
                                                while ($sat = $res_satuan_p->fetch_assoc()) {
                                                    if (!in_array(strtolower($sat['nama_satuan']), ['pcs','kg','gram','liter','bungkus'])) {
                                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "'>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                                    }
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Form Tambah Satuan Konversi Inline -->
                        <div class="card mb-2">
                            <div class="card-header bg-light py-1">
                                <h6 class="mb-0" style="font-size: 0.88rem;"><i class="fas fa-plus-circle"></i> Satuan Konversi (Opsional)</h6>
                            </div>
                            <div class="card-body" style="padding: 0.75rem;">
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label" style="font-size: 0.8rem; margin-bottom: 0.25rem;">Nama Satuan</label>
                                        <input type="text" class="form-control form-control-sm" id="inputNamaSatuanPurchase" placeholder="Dus, Karung, Pak">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label" style="font-size: 0.8rem; margin-bottom: 0.25rem;">Isi / Konv</label>
                                        <input type="number" class="form-control form-control-sm" id="inputJumlahKonversiPurchase" placeholder="10" min="1" step="1">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" style="font-size: 0.8rem; margin-bottom: 0.25rem;">Harga Jual</label>
                                        <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="inputHargaSatuanPurchase" placeholder="Auto">
                                    </div>
                                    <div class="col-md-3 d-flex align-items-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm w-100" onclick="simpanSatuanKonversiPurchase()">
                                            <i class="fas fa-plus"></i> Tambah
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tabel Satuan Konversi -->
                        <div class="card">
                            <div class="card-body p-2">
                                <table class="table table-sm mb-0" id="tableSatuanPurchase" style="font-size: 0.82rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Satuan</th>
                                            <th>Isi</th>
                                            <th>Harga Jual</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="text-center text-muted" id="emptySatuanPurchaseRow">
                                            <td colspan="4"><em>Belum ada satuan konversi tambahan</em></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <input type="hidden" name="satuan_data" id="satuanDataPurchase" value="[]">
                        <input type="hidden" name="satuan_terkecil_nama" id="hiddenSatuanTerkecilNamaPurchase" value="pcs">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-success" id="btnSimpanProdukPurchase" onclick="submitProdukBaruPurchase()">
                            <i class="fas fa-save me-1"></i> Simpan Produk
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Satuan Konversi -->
    <div class="modal fade" id="msModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-secondary text-white">
                    <h5 class="modal-title"><i class="fas fa-layer-group me-2"></i>Tambah Satuan Konversi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Produk</label>
                        <input type="text" class="form-control" id="msProductName" readonly>
                        <input type="hidden" id="msProductId">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Satuan</label>
                            <input type="text" class="form-control" id="productMsName" placeholder="contoh: karung" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Konversi</label>
                            <input type="number" class="form-control" id="productMsKonversi" step="0.001" value="1" min="0.001">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Berat (kg)</label>
                            <input type="number" class="form-control" id="productMsBerat" step="0.001" value="1" min="0.001">
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <label class="form-label">Harga Dasar (satuan terkecil)</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="productMsBasePrice" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Harga Jual Satuan Ini</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="productMsPriceNew">
                        </div>
                    </div>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="productMsDefault">
                        <label class="form-check-label" for="productMsDefault">Jadikan satuan default produk</label>
                    </div>
                    <small class="text-muted">Harga dihitung dari harga dasar × konversi. Sesuaikan jika perlu.</small>
                    <div class="alert alert-danger mt-3 d-none" id="msError"></div>
                    <div class="alert alert-success mt-3 d-none" id="msSuccess"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="btnSaveMs" onclick="saveMultisatuan()">
                        <i class="fas fa-save"></i> Simpan Satuan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($_SESSION['last_purchase'])): 
        require_once dirname(__DIR__, 2) . '/config/db.php';
        require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
        $pTid = (int)getCurrentTenantId();
        $pSid = (int)getCurrentStoreId();
        $settings = getStoreSettings($conn, $pTid, $pSid);
        
        // Use new printer type system for purchases
        $printer_type = $settings['printer_pembelian_type'] ?? 'small';
        $nama_printer = ($printer_type === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
        $ukuran_kertas = ($printer_type === 'small') ? '58' : '80';
        
        // Get supplier name
        $supplier_name = 'Unknown';
        if ($_SESSION['last_purchase']['supplier_id'] > 0) {
            $supplier_query = $conn->prepare("SELECT nama FROM pemasok WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $supplier_query->bind_param('iii', $_SESSION['last_purchase']['supplier_id'], $pTid, $pSid);
            $supplier_query->execute();
            $supplier_result = $supplier_query->get_result();
            if ($supplier_row = $supplier_result->fetch_assoc()) {
                $supplier_name = $supplier_row['nama'];
            }
        }
    ?>
    <!-- Hidden receipt for printing -->
    <div id="receiptPurchase" style="display: none;">
        <div style="width: 200mm; max-width: 100%; font-family: Arial, sans-serif; font-size: 11px; line-height: 1.4; padding: 10px; background: white;">
            <div style="text-align: center; margin-bottom: 12px; border-bottom: 1px solid #000; padding-bottom: 8px;">
                <div style="font-size: 13px; font-weight: 700;"><?php echo htmlspecialchars($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')); ?></div>
                <?php if (!empty($settings['alamat_toko'])): ?>
                    <div style="font-size: 10px; color: #666;"><?php echo nl2br(htmlspecialchars($settings['alamat_toko'])); ?></div>
                <?php endif; ?>
            </div>
            
            <!-- Header Info -->
            <div style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #000;">
                <div style="font-size: 10px; font-weight: 700; margin-bottom: 3px; letter-spacing: 0.4px;">
                    JENIS TRANSAKSI: PEMBELIAN BARANG
                </div>
                <div style="font-size: 10px; margin-bottom: 2px;">
                    <strong>No SJ:</strong> <?php echo htmlspecialchars($_SESSION['last_purchase']['no_sj']); ?>
                </div>
                <div style="font-size: 10px; margin-bottom: 2px;">
                    <strong>Supplier:</strong> <?php echo strtoupper(htmlspecialchars($supplier_name)); ?>
                </div>
                <div style="font-size: 10px; margin-bottom: 2px;">
                    <strong>Tanggal:</strong> <?php echo date('d/m/Y H:i', strtotime($_SESSION['last_purchase']['date'])); ?>
                </div>
                <div style="font-size: 10px;">
                    <strong>Dibuat Oleh:</strong> <?php echo htmlspecialchars(trim((string)($_SESSION['last_purchase']['creator_name'] ?? '')) ?: 'Pengguna tidak diketahui'); ?>
                </div>
            </div>
            
            <!-- Items Table -->
            <?php 
            $grand_total = 0;
            $total_qty = 0;

            $format_decimal_id = function($value) {
                $formatted = number_format((float)$value, 3, ',', '.');
                $formatted = rtrim(rtrim($formatted, '0'), ',');
                return $formatted === '' ? '0' : $formatted;
            };

            $format_qty_unit_purchase = function($jumlah, $satuan, $jumlah_konversi) use ($format_decimal_id) {
                $jumlah_display = $format_decimal_id($jumlah);
                $satuan_display = trim((string)$satuan);
                $konversi_val = (float)$jumlah_konversi;

                if ($satuan_display !== '') {
                    if ($konversi_val > 0 && abs($konversi_val - (float)$jumlah) > 0.0001) {
                        return $jumlah_display . ' ' . $satuan_display . ' = ' . $format_decimal_id($konversi_val) . ' pcs';
                    }
                    return $jumlah_display . ' ' . $satuan_display;
                }

                if ($konversi_val > 0 && abs($konversi_val - (float)$jumlah) > 0.0001) {
                    return $jumlah_display . ' = ' . $format_decimal_id($konversi_val) . ' pcs';
                }

                return $jumlah_display;
            };

            if (isset($_SESSION['last_purchase']['items']) && is_array($_SESSION['last_purchase']['items'])): 
            ?>
                <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10px; border: 1px solid #000;">
                    <thead>
                        <tr style="border-bottom: 1px solid #000;">
                            <th style="text-align: left; padding: 5px 5px; font-weight: bold; word-wrap: break-word; border-right: 1px solid #000;">Produk</th>
                            <th style="text-align: center; padding: 5px 5px; width: 12%; font-weight: bold; border-right: 1px solid #000;">Jumlah</th>
                            <th style="text-align: right; padding: 5px 5px; width: 22%; font-weight: bold; border-right: 1px solid #000;">Harga Beli</th>
                            <th style="text-align: right; padding: 5px 5px; width: 22%; font-weight: bold;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php 
                    foreach ($_SESSION['last_purchase']['items'] as $item): 
                        $harga_beli = isset($item['price']) ? (float)$item['price'] : (isset($item['cost']) ? (float)$item['cost'] : (float)($item['harga_beli'] ?? 0));
                        $jumlah = isset($item['qty']) ? (float)$item['qty'] : (float)($item['jumlah'] ?? 0);
                        $jumlah_konversi = isset($item['qty_konversi']) ? (float)$item['qty_konversi'] : (float)($item['jumlah_konversi'] ?? 0);
                        $satuan_digunakan = $item['satuan'] ?? ($item['satuan_digunakan'] ?? '');
                        $nama_produk = isset($item['name']) ? $item['name'] : ($item['nama_produk'] ?? ($item['nama'] ?? 'Produk'));
                        $subtotal = $harga_beli * $jumlah;
                        $grand_total += $subtotal;
                        $total_qty += ($jumlah_konversi > 0 ? $jumlah_konversi : $jumlah);
                        $qty_display = $format_qty_unit_purchase($jumlah, $satuan_digunakan, $jumlah_konversi);
                    ?>
                        <tr style="border-bottom: 1px solid #e0e0e0;">
                            <td style="padding: 4px 5px; word-wrap: break-word; border-right: 1px solid #e0e0e0;"><?php echo htmlspecialchars($nama_produk); ?></td>
                            <td style="text-align: center; padding: 4px 5px; border-right: 1px solid #e0e0e0;"><?php echo htmlspecialchars($qty_display); ?></td>
                            <td style="text-align: right; padding: 4px 5px; border-right: 1px solid #e0e0e0;">Rp <?php echo number_format($harga_beli, 0, ',', '.'); ?></td>
                            <td style="text-align: right; padding: 4px 5px;">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; font-size: 10px; margin: 10px 0; color: #999;">
                    (Tidak ada item)
                </div>
            <?php endif; ?>
            
            <!-- Total -->
            <?php 
            // Ambil biaya tambahan dari session
            $biaya_sopir = isset($_SESSION['last_purchase']['biaya_sopir']) ? (float)$_SESSION['last_purchase']['biaya_sopir'] : 0;
            $biaya_kuli = isset($_SESSION['last_purchase']['biaya_kuli']) ? (float)$_SESSION['last_purchase']['biaya_kuli'] : 0;
            $dp = isset($_SESSION['last_purchase']['dp']) ? (float)$_SESSION['last_purchase']['dp'] : 0;
            
            // Hitung total bayar
            $total_bayar = $grand_total - $biaya_sopir - $biaya_kuli - $dp;
            ?>
            <div style="margin-bottom: 12px; border: 1px solid #000; border-top: 2px solid #000;">
                <div style="display: grid; grid-template-columns: 1fr 12% 22% 22%; gap: 0; font-weight: bold; font-size: 11px;">
                    <div style="padding: 6px 5px; border-right: 1px solid #000; text-align: left;">Total</div>
                    <div style="padding: 6px 5px; border-right: 1px solid #000; text-align: center;"><?php echo $format_decimal_id($total_qty); ?> pcs</div>
                    <div style="padding: 6px 5px; border-right: 1px solid #000;">&nbsp;</div>
                    <div style="padding: 6px 5px; text-align: right;">Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></div>
                </div>
                <?php if ($biaya_sopir > 0 || $biaya_kuli > 0 || $dp > 0): ?>
                <div style="border-top: 1px solid #000; padding: 6px 5px; font-size: 10px;">
                    <?php if ($biaya_sopir > 0): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                        <span>Biaya Sopir</span>
                        <span>- Rp <?php echo number_format($biaya_sopir, 0, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($biaya_kuli > 0): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                        <span>Biaya Kuli</span>
                        <span>- Rp <?php echo number_format($biaya_kuli, 0, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($dp > 0): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                        <span>DP (Down Payment)</span>
                        <span>- Rp <?php echo number_format($dp, 0, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>
                    <div style="border-top: 1px solid #000; padding-top: 4px; display: flex; justify-content: space-between; font-weight: bold; font-size: 11px;">
                        <span>Total Bayar</span>
                        <span>Rp <?php echo number_format($total_bayar, 0, ',', '.'); ?></span>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Status -->
            <div style="text-align: center; font-size: 10px; margin-bottom: 12px;">
                <strong>Status: <?php echo htmlspecialchars(strtoupper((string)($_SESSION['last_purchase']['payment_status'] ?? 'PAID'))); ?></strong>
            </div>
            
            <!-- Catatan -->
            <?php if (!empty($_SESSION['last_purchase']['notes'])): ?>
                <div style="font-size: 9px; margin-bottom: 12px; word-break: break-word;">
                    <strong>Keterangan:</strong><br>
                    <?php echo nl2br(htmlspecialchars($_SESSION['last_purchase']['notes'])); ?>
                </div>
            <?php endif; ?>
            
            <!-- Signature Section -->
            <div style="margin-top: 24px;">
                <div style="display: flex; justify-content: space-between; gap: 20px;">
                    <!-- Pengirim -->
                    <div style="flex: 1; text-align: center;">
                        <div style="font-size: 10px; font-weight: bold;">Pengirim</div>
                        <div style="height: 44px;">&nbsp;</div>
                        <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 9px;">(...........................)</div>
                    </div>
                    <!-- Penerima -->
                    <div style="flex: 1; text-align: center;">
                        <div style="font-size: 10px; font-weight: bold;">Penerima</div>
                        <div style="height: 44px;">&nbsp;</div>
                        <div style="border-top: 1px solid #000; padding-top: 4px; font-size: 9px;">(...........................)</div>
                        <div style="font-size: 9px; font-weight: 600; margin-top: 2px;"><?php echo htmlspecialchars(trim((string)($_SESSION['last_purchase']['creator_name'] ?? '')) ?: 'Pengguna tidak diketahui'); ?></div>
                    </div>
                </div>
            </div>
            
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('show_print') === '1') {
                const receiptContent = document.getElementById('receiptPurchase');
                const previewContent = document.getElementById('printPreviewContent');
                window.CURRENT_PREVIEW_PURCHASE_NO_SJ = <?php echo json_encode($_SESSION['last_purchase']['no_sj'] ?? ''); ?>;
                if (receiptContent && previewContent) {
                    previewContent.innerHTML = receiptContent.innerHTML;
                    const modalEl = document.getElementById('printPreviewModal');
                    const modal = new bootstrap.Modal(modalEl);
                    modal.show();
                }
            }
        });
        
        function printPurchaseReceipt() {
            const receiptContent = document.getElementById('receiptPurchase');
            if (!receiptContent) {
                window.location.href = 'purchases.php';
                return;
            }
            
            const htmlContent = receiptContent.innerHTML;
            const noSjEl = receiptContent.textContent ? receiptContent.textContent.match(/SJ-[A-Za-z0-9\-]+/) : null;
            const noSj = noSjEl ? noSjEl[0] : '';

            const printBtn = document.querySelector('#printPreviewModal button[onclick*="printPurchaseReceipt"]');
            if (typeof window.printPurchaseHtmlSafe === 'function') {
                window.printPurchaseHtmlSafe(htmlContent, noSj, true, printBtn);
                return;
            }

            if (typeof PrintServiceClient !== 'undefined' && typeof PrintServiceClient.printViaBrowser === 'function') {
                PrintServiceClient.printViaBrowser(htmlContent);
                return;
            }

            fallbackBrowserPrintPurchase(htmlContent);
        }
        
        function fallbackBrowserPrintPurchase(htmlContent) {
            const printWindow = window.open('', '', 'height=600,width=400');
            if (!printWindow) {
                alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
                window.location.href = 'purchases.php';
                return;
            }
            
            printWindow.document.write('<html><head><title>Print Purchase Receipt</title>');
            printWindow.document.write('<style>body { margin: 0; padding: 5px; font-family: "Courier New", monospace; }</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(htmlContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
            setTimeout(function() {
                printWindow.close();
                window.location.href = 'purchases.php';
            }, 500);
        }
    </script>
    <?php 
    unset($_SESSION['last_purchase']); 
    endif; 
    ?>

    <?php
    // Printer settings for direct print (scoped to active store)
    require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
    $settings = getStoreSettings($conn);
    // Use new printer type system for purchases
    $printer_type = $settings['printer_pembelian_type'] ?? 'small';
    $nama_printer = ($printer_type === 'small') ? ($settings['nama_printer_kecil'] ?? '') : ($settings['nama_printer_besar'] ?? '');
    $ukuran_kertas = ($printer_type === 'small') ? '58' : '80';
    ?>
    <script>
        window.PRINTER_CONFIG_PURCHASE = {
            printerName: <?php echo json_encode($nama_printer); ?>,
            paperSize: <?php echo json_encode($ukuran_kertas); ?>,
            printerType: <?php echo json_encode($printer_type); ?>
        };
    </script>

    <!-- Modal Tambah Supplier Baru -->
    <div class="modal fade" id="addSupplierModal" tabindex="-1" aria-labelledby="addSupplierModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="addSupplierModalLabel">
                        <i class="fas fa-truck"></i> Tambah Supplier Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formTambahSupplier">
                        <div class="mb-3">
                            <label for="namaSupplier" class="form-label">Nama Supplier <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="namaSupplier" name="nama" required placeholder="Masukkan nama supplier">
                        </div>
                        <div class="mb-3">
                            <label for="kontakSupplier" class="form-label">Kontak</label>
                            <input type="text" class="form-control" id="kontakSupplier" name="kontak" placeholder="Nomor telepon/HP">
                        </div>
                        <div class="mb-3">
                            <label for="alamatSupplier" class="form-label">Alamat</label>
                            <textarea class="form-control" id="alamatSupplier" name="alamat" rows="3" placeholder="Alamat lengkap supplier"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="btnSimpanSupplier">
                        <i class="fas fa-save"></i> Simpan Supplier
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray-config.js?v=20270101"></script>
    <script src="../../assets/js/modules/settings/windows-printer-agent.js?v=20270101"></script>
    <script src="../../assets/js/print-service-client.js?v=20270101"></script>
    <script src="../../assets/js/cancel-transaction-modal.js?v=20261214"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.forEach(function (tooltipTriggerEl) {
                new bootstrap.Tooltip(tooltipTriggerEl, {
                    trigger: 'hover focus',
                    delay: { show: 150, hide: 50 }
                });
            });
        });
    </script>
    <script>
        window.POS_CURRENT_TENANT_ID = <?php echo (int)getCurrentTenantId(); ?>;
        window.POS_CURRENT_STORE_ID = <?php echo (int)getCurrentStoreId(); ?>;
    </script>
    <script src="../../assets/js/modules/purchases/purchases.js?v=<?php echo time(); ?>"></script>
    <script>
        // Handler untuk menyimpan supplier baru
        document.getElementById('btnSimpanSupplier').addEventListener('click', function() {
            const form = document.getElementById('formTambahSupplier');
            const namaSupplier = document.getElementById('namaSupplier').value.trim();
            
            if (!namaSupplier) {
                alert('Nama supplier harus diisi!');
                return;
            }
            
            const formData = new FormData(form);
            
            fetch('../../utils/add_supplier.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Tutup modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('addSupplierModal'));
                    modal.hide();
                    
                    // Reset form
                    form.reset();
                    
                    // Update dropdown supplier
                    const supplierSelect = document.getElementById('supplierId');
                    const newOption = new Option(data.nama, data.id, true, true);
                    supplierSelect.add(newOption);
                    
                    // Tampilkan pesan sukses
                    alert('Supplier berhasil ditambahkan!');
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan supplier'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menyimpan supplier');
            });
        });

        // Barcode Scanner Handler in Purchases Modal
        document.addEventListener('DOMContentLoaded', function() {
            // Scanner in Add Purchase Modal
            const btnScanProduct = document.getElementById('btnScanPurchaseProduct');
            if (btnScanProduct) {
                btnScanProduct.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (typeof window.openCameraBarcodeScanner === 'function') {
                        let lastScanMatched = false;
                        window.openCameraBarcodeScanner({
                            title: 'Scan Barcode Produk Pembelian',
                            allowModeSwitch: true,
                            restoreFocusTo: function() {
                                if (lastScanMatched) return document.getElementById('productQty');
                                const mobSearch = document.getElementById('mobilePurchaseCatalogSearch');
                                if (mobSearch && mobSearch.offsetParent !== null) return mobSearch;
                                return document.getElementById('productSearchInput');
                            },
                            onScan: async function(barcode, _res, meta) {
                                const cleanBarcode = (barcode || '').trim().toLowerCase();
                                const selectEl = document.getElementById('productSelect');
                                if (!selectEl) return;

                                let matchedOption = null;
                                for (let i = 0; i < selectEl.options.length; i++) {
                                    const opt = selectEl.options[i];
                                    const bCode = (opt.getAttribute('data-barcode') || '').toLowerCase();
                                    const kCode = (opt.getAttribute('data-kode') || '').toLowerCase();
                                    if (bCode === cleanBarcode || kCode === cleanBarcode) {
                                        matchedOption = opt;
                                        break;
                                    }
                                }

                                if (!matchedOption && cleanBarcode) {
                                    try {
                                        const res = await fetch('../../api/get_produk_list.php?mode=search&exclude_bundle=1&limit=1&barcode=' + encodeURIComponent(barcode.trim()), { cache: 'no-store' });
                                        const data = await res.json();
                                        if (data && data.success && Array.isArray(data.items) && data.items.length > 0 && typeof window.upsertPurchaseSelectOption === 'function') {
                                            matchedOption = window.upsertPurchaseSelectOption(data.items[0]);
                                        }
                                    } catch (err) {}
                                }

                                if (matchedOption) {
                                    lastScanMatched = true;
                                    selectEl.value = matchedOption.value;
                                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                                    const sugg = document.getElementById('productSuggestions');
                                    if (sugg) sugg.style.display = 'none';
                                    const mobSearch = document.getElementById('mobilePurchaseCatalogSearch');
                                    if (mobSearch) mobSearch.value = '';
                                    if (typeof renderMobilePurchaseCatalog === 'function') renderMobilePurchaseCatalog();

                                    const qtyInput = document.getElementById('productQty');
                                    if (qtyInput) {
                                        qtyInput.value = '';
                                    }
                                } else {
                                    lastScanMatched = false;
                                    const showNotFound = () => alert('Produk dengan barcode "' + barcode + '" tidak ditemukan dalam daftar produk!');
                                    if (meta && typeof meta.runAfterClose === 'function') meta.runAfterClose(showNotFound);
                                    else showNotFound();
                                }
                            }
                        });
                    }
                });
            }

            // Scanner in Purchase Table Filter
            const btnScanSearch = document.getElementById('btnScanPurchaseSearch');
            const searchInput = document.getElementById('searchPurchaseTable');
            const mainTable = document.getElementById('purchaseMainTable');
            const statusPills = document.querySelectorAll('#purchaseStatusPills .mobile-crud-pill');
            let activeStatusFilter = '';

            window.PURCHASE_DATE_GROUPS = <?php echo json_encode(array_values($purDateGroups), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
            let activeDateKey = null;

            function formatRpPur(val) {
                return 'Rp ' + new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(Number(val) || 0);
            }

            function escPur(s) {
                return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
                });
            }

            function getFilteredDateGroups(filter) {
                const groups = Array.isArray(window.PURCHASE_DATE_GROUPS) ? window.PURCHASE_DATE_GROUPS : [];
                return groups.map(function(g) {
                    const matched = (g.invoices || []).filter(function(inv) {
                        const matchQ = !filter || (inv.search || '').indexOf(filter) !== -1;
                        const matchS = !activeStatusFilter || inv.status === activeStatusFilter;
                        return matchQ && matchS;
                    });
                    if (matched.length === 0) return null;
                    const sum = matched.reduce(function(acc, inv) {
                        if (inv.is_cancelled && activeStatusFilter !== 'cancelled') return acc;
                        return acc + (Number(inv.total_cost) || 0);
                    }, 0);
                    return {
                        dateKey: g.dateKey,
                        dateLabel: g.dateLabel,
                        dayNum: g.dayNum,
                        totalCost: sum,
                        invoices: matched
                    };
                }).filter(Boolean);
            }

            function renderMobilePurchaseDrilldown(filter) {
                const viewDates = document.getElementById('purViewDates');
                const viewInvoices = document.getElementById('purViewInvoices');
                const datesList = document.getElementById('purDatesList');
                const datesEmpty = document.getElementById('purDatesEmpty');
                const invoicesList = document.getElementById('purInvoicesList');
                const invoicesEmpty = document.getElementById('purInvoicesEmpty');
                const dateLabelEl = document.getElementById('purSelectedDateLabel');
                if (!viewDates || !viewInvoices || !datesList || !invoicesList) return;

                const filteredGroups = getFilteredDateGroups(filter);

                // Render daftar tanggal (Tahap 1)
                if (filteredGroups.length === 0) {
                    datesList.innerHTML = '';
                    if (datesEmpty) datesEmpty.style.display = 'block';
                } else {
                    if (datesEmpty) datesEmpty.style.display = 'none';
                    datesList.innerHTML = filteredGroups.map(function(g) {
                        return `
                            <div class="mobile-report-item" data-pur-date-key="${escPur(g.dateKey)}">
                                <div class="report-avatar">${escPur(g.dayNum)}</div>
                                <div class="report-info">
                                    <div class="report-title">${escPur(g.dateLabel)}</div>
                                    <div class="report-sub-badge">${g.invoices.length} pembelian</div>
                                </div>
                                <div class="report-meta-right">
                                    <div class="report-metric-top" style="color: #4f46e5;">${formatRpPur(g.totalCost)}</div>
                                    <div class="report-metric-bottom" style="font-size: 11.5px; color: #64748b;">Lihat <i class="fas fa-chevron-right ms-1"></i></div>
                                </div>
                            </div>
                        `;
                    }).join('');
                }

                // Jika sedang membuka tanggal tertentu (Tahap 2)
                if (activeDateKey) {
                    const currentGroup = filteredGroups.find(function(g) { return g.dateKey === activeDateKey; });
                    viewDates.style.display = 'none';
                    viewInvoices.style.display = 'block';
                    if (dateLabelEl) {
                        const rawGroup = (window.PURCHASE_DATE_GROUPS || []).find(function(g) { return g.dateKey === activeDateKey; });
                        dateLabelEl.textContent = currentGroup ? currentGroup.dateLabel : (rawGroup ? rawGroup.dateLabel : activeDateKey);
                    }
                    if (!currentGroup || currentGroup.invoices.length === 0) {
                        invoicesList.innerHTML = '';
                        if (invoicesEmpty) invoicesEmpty.style.display = 'block';
                    } else {
                        if (invoicesEmpty) invoicesEmpty.style.display = 'none';
                        invoicesList.innerHTML = currentGroup.invoices.map(function(inv) {
                            const initials = escPur((inv.supplier || 'SP').substring(0, 2).toUpperCase());
                            const toneClass = inv.is_cancelled ? 'tone-danger' : (inv.status === 'paid' ? 'tone-success' : (inv.status === 'partial' ? 'tone-warning' : 'tone-danger'));
                            return `
                                <div class="mobile-report-item ${inv.is_cancelled ? 'opacity-75' : ''}" data-pur-no-sj="${escPur(inv.no_sj)}">
                                    <div class="report-avatar ${toneClass}">${initials}</div>
                                    <div class="report-info">
                                        <div class="report-title">${escPur(inv.no_sj)} ${inv.is_cancelled ? '<span class="badge bg-danger ms-1" style="font-size:10px;">DIBATALKAN</span>' : ''}</div>
                                        <div class="report-sub-badge">${escPur(inv.supplier)} &bull; ${escPur(inv.status_text)}</div>
                                    </div>
                                    <div class="report-meta-right">
                                        <div class="report-metric-top" style="color: ${inv.is_cancelled ? '#64748b; text-decoration: line-through;' : '#4f46e5'};">${formatRpPur(inv.total_cost)}</div>
                                        <div class="report-metric-bottom" style="font-size: 11.5px; color: #64748b;">${escPur(inv.time)} <i class="fas fa-chevron-right ms-1"></i></div>
                                    </div>
                                </div>
                            `;
                        }).join('');
                    }
                } else {
                    viewDates.style.display = 'block';
                    viewInvoices.style.display = 'none';
                }
            }

            const datesListEl = document.getElementById('purDatesList');
            if (datesListEl) {
                datesListEl.addEventListener('click', function(e) {
                    const row = e.target.closest('[data-pur-date-key]');
                    if (!row) return;
                    activeDateKey = row.getAttribute('data-pur-date-key');
                    filterPurchases();
                });
            }

            const invoicesListEl = document.getElementById('purInvoicesList');
            if (invoicesListEl) {
                invoicesListEl.addEventListener('click', function(e) {
                    const row = e.target.closest('[data-pur-no-sj]');
                    if (!row) return;
                    const noSj = row.getAttribute('data-pur-no-sj');
                    if (noSj && typeof viewPurchaseDetail === 'function') {
                        viewPurchaseDetail(noSj);
                    }
                });
            }

            const backToDatesBtn = document.getElementById('purBtnBackToDates');
            if (backToDatesBtn) {
                backToDatesBtn.addEventListener('click', function() {
                    activeDateKey = null;
                    filterPurchases();
                });
            }

            function filterPurchases(query) {
                const filter = (query !== undefined ? query : (searchInput ? searchInput.value : '') || '').toLowerCase().trim();
                if (mainTable) {
                    const rows = mainTable.querySelectorAll('tbody tr');
                    rows.forEach(row => {
                        const text = (row.textContent || '').toLowerCase();
                        const rowStatus = row.getAttribute('data-status') || '';
                        const matchQuery = !filter || text.indexOf(filter) !== -1;
                        const matchStatus = !activeStatusFilter || rowStatus === activeStatusFilter;
                        row.style.display = (matchQuery && matchStatus) ? '' : 'none';
                    });
                }

                renderMobilePurchaseDrilldown(filter);
            }

            renderMobilePurchaseDrilldown('');

            statusPills.forEach(pill => {
                pill.addEventListener('click', function() {
                    statusPills.forEach(p => p.classList.remove('active'));
                    this.classList.add('active');
                    activeStatusFilter = this.getAttribute('data-status-filter') || '';
                    filterPurchases();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    filterPurchases(this.value);
                });
            }

            if (btnScanSearch) {
                btnScanSearch.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (typeof window.openCameraBarcodeScanner === 'function') {
                        window.openCameraBarcodeScanner({
                            title: 'Scan Cari Pembelian',
                            targetInput: '#searchPurchaseTable',
                            allowModeSwitch: false,
                            restoreFocusTo: '#searchPurchaseTable',
                            onScan: function(code) {
                                if (searchInput) {
                                    searchInput.value = code;
                                    filterPurchases(code);
                                }
                            }
                        });
                    }
                });
            }
        });

        // Script Pendukung Tambah Produk Baru Langsung dari Pembelian
        let satuanDataPurchaseList = [];

        function updateSatuanTerkecilPurchaseDisplay() {
            const sel = document.getElementById('satuanTerkecilSelectPurchase');
            const hid = document.getElementById('hiddenSatuanTerkecilNamaPurchase');
            if (sel && hid) {
                hid.value = sel.value;
            }
        }

        function autoGenerateProductCodePurchase(btn) {
            if (btn) btn.disabled = true;
            fetch('../products/generate_product_code.php')
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.code) {
                        document.getElementById('kodeTambahPurchase').value = data.code;
                    } else {
                        alert('Gagal menghasilkan kode otomatis');
                    }
                })
                .catch(err => console.error(err))
                .finally(() => { if (btn) btn.disabled = false; });
        }

        function autoGenerateProductBarcodePurchase(btn) {
            if (btn) btn.disabled = true;
            fetch('../products/generate_product_barcode.php')
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.barcode) {
                        document.getElementById('barcodeTambahPurchase').value = data.barcode;
                    } else {
                        alert('Gagal menghasilkan barcode otomatis');
                    }
                })
                .catch(err => console.error(err))
                .finally(() => { if (btn) btn.disabled = false; });
        }

        function simpanSatuanKonversiPurchase() {
            const nama = document.getElementById('inputNamaSatuanPurchase').value.trim();
            const jml = parseFloat(document.getElementById('inputJumlahKonversiPurchase').value);
            const harga = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('inputHargaSatuanPurchase').value) : (parseFloat(document.getElementById('inputHargaSatuanPurchase').value) || 0);

            if (!nama) {
                alert('Nama satuan konversi tidak boleh kosong');
                return;
            }
            if (!jml || jml <= 1) {
                alert('Jumlah konversi harus lebih dari 1');
                return;
            }

            satuanDataPurchaseList.push({
                nama_satuan: nama,
                jumlah_konversi: jml,
                harga_jual: harga,
                barcode: '',
                is_default: 0
            });

            renderSatuanPurchaseTable();
            document.getElementById('inputNamaSatuanPurchase').value = '';
            document.getElementById('inputJumlahKonversiPurchase').value = '';
            document.getElementById('inputHargaSatuanPurchase').value = '';
        }

        function hapusSatuanPurchase(index) {
            satuanDataPurchaseList.splice(index, 1);
            renderSatuanPurchaseTable();
        }

        function renderSatuanPurchaseTable() {
            const tbody = document.querySelector('#tableSatuanPurchase tbody');
            const hiddenInput = document.getElementById('satuanDataPurchase');
            hiddenInput.value = JSON.stringify(satuanDataPurchaseList);

            if (satuanDataPurchaseList.length === 0) {
                tbody.innerHTML = '<tr class="text-center text-muted" id="emptySatuanPurchaseRow"><td colspan="4"><em>Belum ada satuan konversi tambahan</em></td></tr>';
                return;
            }

            let html = '';
            satuanDataPurchaseList.forEach((s, idx) => {
                html += `<tr>
                    <td><strong>${s.nama_satuan}</strong></td>
                    <td>${s.jumlah_konversi}</td>
                    <td>Rp ${parseInt(s.harga_jual).toLocaleString('id-ID')}</td>
                    <td>
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" onclick="hapusSatuanPurchase(${idx})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>`;
            });
            tbody.innerHTML = html;
        }

        function submitProdukBaruPurchase() {
            const form = document.getElementById('formTambahProdukPurchase');
            const kode = document.getElementById('kodeTambahPurchase').value.trim();
            const nama = document.getElementById('namaTambahPurchase').value.trim();
            const beli = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('hargaBeliTambahPurchase').value) : parseFloat(document.getElementById('hargaBeliTambahPurchase').value);
            const jual = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('hargaJualTambahPurchase').value) : parseFloat(document.getElementById('hargaJualTambahPurchase').value);

            if (!kode || !nama) {
                alert('Kode dan nama produk wajib diisi!');
                return;
            }
            if (isNaN(beli) || beli <= 0 || isNaN(jual) || jual <= 0) {
                alert('Harga beli dan harga jual harus lebih besar dari 0!');
                return;
            }
            if (jual < beli) {
                alert('Harga jual tidak boleh lebih kecil dari harga beli/modal!');
                return;
            }

            updateSatuanTerkecilPurchaseDisplay();
            const formData = new FormData(form);

            const btn = document.getElementById('btnSimpanProdukPurchase');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';

            fetch('../products/add_product.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success && data.product) {
                    // Tutup modal
                    const modalEl = document.getElementById('modalTambahProdukPurchase');
                    const modalInstance = bootstrap.Modal.getInstance(modalEl);
                    if (modalInstance) modalInstance.hide();

                    // Tambahkan produk baru ke <select id="productSelect">
                    const selectEl = document.getElementById('productSelect');
                    const newOpt = document.createElement('option');
                    newOpt.value = data.product.id;
                    newOpt.setAttribute('data-kode', data.product.kode || '');
                    newOpt.setAttribute('data-barcode', data.product.kode_bar || '');
                    newOpt.setAttribute('data-name', data.product.nama);
                    newOpt.setAttribute('data-cost', data.product.harga_beli);
                    newOpt.setAttribute('data-sell', data.product.harga_jual);
                    newOpt.setAttribute('data-unit', data.product.satuan_default || 'pcs');
                    newOpt.textContent = data.product.nama;
                    selectEl.appendChild(newOpt);

                    // Auto-pilih produk baru di form pembelian
                    selectEl.value = data.product.id;
                    const searchInput = document.getElementById('productSearchInput');
                    if (searchInput) {
                        searchInput.value = data.product.nama;
                    }
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));

                    // Isi harga beli & jual
                    const costInput = document.getElementById('productCost');
                    if (costInput) costInput.value = data.product.harga_beli;
                    const sellInput = document.getElementById('productSell');
                    if (sellInput) sellInput.value = data.product.harga_jual;

                    // Fokus ke input jumlah pembelian (biarkan kosong agar user mengetik sendiri)
                    const qtyInput = document.getElementById('productQty');
                    if (qtyInput) {
                        qtyInput.value = '';
                        qtyInput.focus();
                    }

                    // Reset form tambah produk
                    form.reset();
                    satuanDataPurchaseList = [];
                    renderSatuanPurchaseTable();
                    document.getElementById('stokTambahPurchase').value = 0;

                    // Feedback notifikasi
                    alert(`Produk "${data.product.nama}" berhasil ditambahkan dan otomatis dipilih. Silakan masukkan jumlah pembelian.`);
                } else {
                    alert('Gagal menyimpan produk: ' + (data.message || 'Terjadi kesalahan sistem'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('Terjadi kesalahan jaringan atau sistem saat menyimpan produk.');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan Produk';
            });
        }
    </script>
    <script>
        window.POS_PURCHASE_TAX_CONFIG = <?php echo json_encode($globalPurchaseTax); ?>;
    </script>
    <!-- Barcode Scanner & Image Share Dependencies -->
    <script src="../../assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="../../assets/vendor/html2canvas/html2canvas.min.js"></script>
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <script src="../../assets/js/pos-table-pagination.js?v=20261230"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.POSTablePagination) {
                window.POSTablePagination.init({
                    tableSelector: '#purchaseMainTable tbody',
                    label: 'pembelian',
                    perPage: 25
                });
            }
        });
    </script>
</body>
</html>