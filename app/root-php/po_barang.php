<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'po_barang'
enforceMenuAccess($conn, 'po_barang');

$nama_toko = 'POS Toko Beras';
$alamat_toko = '';
if (isset($conn)) {
    $nama_toko_query = "SELECT nama_toko, alamat_toko FROM pengaturan WHERE id = 1 LIMIT 1";
    $result = $conn->query($nama_toko_query);
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if (isset($row['nama_toko']) && $row['nama_toko'] !== '') {
            $nama_toko = $row['nama_toko'];
        }
        if (isset($row['alamat_toko']) && $row['alamat_toko'] !== '') {
            $alamat_toko = $row['alamat_toko'];
        }
    }
}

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

// Get suppliers untuk dropdown
$suppliers = [];
$supplier_query = "SELECT id, nama FROM pemasok";
if (column_exists('pemasok', 'is_active')) {
    $supplier_query .= " WHERE is_active = 1";
}
$supplier_query .= " ORDER BY nama ASC";
$supplier_result = $conn->query($supplier_query);
if ($supplier_result) {
    while ($row = $supplier_result->fetch_assoc()) {
        $suppliers[] = $row;
    }
}

// Get filter parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_supplier = isset($_GET['supplier_id']) ? intval($_GET['supplier_id']) : 0;
$filter_status = isset($_GET['status']) ? trim($_GET['status']) : '';
$filter_date_start = isset($_GET['date_start']) ? trim($_GET['date_start']) : '';
$filter_date_end = isset($_GET['date_end']) ? trim($_GET['date_end']) : '';

// Get data PO untuk ditampilkan
$po_list = [];
$po_detail_qty_expr = column_exists('po_barang_detail', 'jumlah_konversi')
    ? "COALESCE(NULLIF(d.jumlah_konversi, 0), d.jumlah)"
    : "d.jumlah";

$po_where = [];
$po_params = [];
$po_types = '';

if ($search_query !== '') {
    $po_where[] = "(p.nomor_po LIKE ? OR pm.nama LIKE ? OR p.keterangan LIKE ?)";
    $search_param = '%' . $search_query . '%';
    $po_params[] = $search_param;
    $po_params[] = $search_param;
    $po_params[] = $search_param;
    $po_types .= 'sss';
}

if ($filter_supplier > 0) {
    $po_where[] = "p.supplier_id = ?";
    $po_params[] = $filter_supplier;
    $po_types .= 'i';
}

if ($filter_status !== '') {
    $po_where[] = "p.status = ?";
    $po_params[] = $filter_status;
    $po_types .= 's';
}

if ($filter_date_start !== '') {
    $po_where[] = "DATE(p.tanggal_po) >= ?";
    $po_params[] = $filter_date_start;
    $po_types .= 's';
}

if ($filter_date_end !== '') {
    $po_where[] = "DATE(p.tanggal_po) <= ?";
    $po_params[] = $filter_date_end;
    $po_types .= 's';
}

$where_clause = !empty($po_where) ? ('WHERE ' . implode(' AND ', $po_where)) : '';

$po_query = "SELECT p.*, pm.nama as nama_supplier, COALESCE(pd.total_barang, 0) as total_barang
             FROM po_barang p
             LEFT JOIN pemasok pm ON p.supplier_id = pm.id
             LEFT JOIN (
                SELECT d.po_id, SUM({$po_detail_qty_expr}) AS total_barang
                FROM po_barang_detail d
                GROUP BY d.po_id
             ) pd ON pd.po_id = p.id
             {$where_clause}
             ORDER BY p.tanggal_po DESC LIMIT 200";

if (!empty($po_params)) {
    $stmt = $conn->prepare($po_query);
    $stmt->bind_param($po_types, ...$po_params);
    $stmt->execute();
    $po_result = $stmt->get_result();
} else {
    $po_result = $conn->query($po_query);
}

if ($po_result) {
    while ($row = $po_result->fetch_assoc()) {
        $po_list[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PO BARANG - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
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

        /* Cart & Section Layout like Pembelian Baru */
        .card-header-clean {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            font-weight: 600;
        }

        #poCartTable {
            width: 100%;
            margin-bottom: 0;
            font-size: 0.9rem;
        }
        
        #poCartTable td, #poCartTable th {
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
        .status-sent { background: #cce5ff; color: #004085; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-received { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .table-po {
            font-size: 0.9rem;
        }

        /* Mobile Responsive Layout for PO Barang */
        @media (max-width: 768px) {
            .po-items-header {
                display: none !important;
            }
            .po-items-body {
                max-height: none !important;
                padding: 6px !important;
            }
            .po-item-row {
                padding: 12px !important;
                margin-bottom: 12px !important;
                box-shadow: 0 2px 6px rgba(0,0,0,0.06);
                border: 1px solid #c7d2fe !important;
            }
            .po-item-row .row > div {
                display: block !important;
                width: 100% !important;
                margin-bottom: 8px !important;
            }
            .po-item-row .mobile-label {
                display: block !important;
                font-size: 11px !important;
                font-weight: 700 !important;
                color: #4b5563 !important;
                margin-bottom: 3px !important;
                text-transform: uppercase !important;
            }
            .po-item-row .remove-item-btn {
                width: 100% !important;
                padding: 6px !important;
                margin-top: 4px !important;
            }
            .table-responsive {
                overflow-x: auto !important;
                -webkit-overflow-scrolling: touch !important;
            }
        }

        @media (min-width: 769px) {
            .po-item-row .mobile-label {
                display: none !important;
            }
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
            <h3 class="h5 h4-md mb-0 text-truncate">📦 PO BARANG</h3>
            <div class="user-info top-info d-none d-md-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <!-- Content -->
        <div class="container-fluid px-2 px-md-4">
            <!-- Tab Navigation -->
            <ul class="nav nav-tabs mb-4" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="form-tab" data-bs-toggle="tab" data-bs-target="#form-content" type="button" role="tab" aria-controls="form-content" aria-selected="true">
                        <i class="fas fa-plus-circle"></i> Buat PO Baru
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-content" type="button" role="tab" aria-controls="list-content" aria-selected="false">
                        <i class="fas fa-list"></i> Daftar PO (<?php echo count($po_list); ?>)
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Form Tab -->
                <div class="tab-pane fade show active" id="form-content" role="tabpanel" aria-labelledby="form-tab">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-file-invoice"></i> Form Purchase Order (PO) Baru</h5>
                        </div>
                        <div class="card-body">
                            <form id="po-form" method="POST" action="process_po_barang.php">
                                <input type="hidden" name="items_json" id="po_items_json" value="[]">
                                <!-- Mobile Kasir-Style Single Search & Katalog Produk -->
                                <div class="pos-txn-mobile-only">
                                    <div class="pos-txn-sticky-bar">
                                        <div class="pos-txn-search-row">
                                            <div class="pos-txn-search-box">
                                                <i class="fas fa-search text-muted"></i>
                                                <input type="text" id="mobilePoCatalogSearch" placeholder="Cari produk / scan barcode..." autocomplete="off">
                                            </div>
                                            <button type="button" class="pos-txn-tool-btn btn-scan" id="btnMobileScanPoProduct" title="Scan Barcode Kamera">
                                                <i class="fas fa-barcode"></i>
                                            </button>
                                            <button type="button" class="pos-txn-tool-btn" onclick="focusMobilePoEl('mobilePoCartSection')" title="Lihat Keranjang PO">
                                                <i class="fas fa-shopping-basket text-primary"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="pos-txn-catalog-wrap" id="mobilePoCatalogWrap" style="display: none;">
                                        <div class="pos-txn-catalog-header">
                                            <span class="small fw-bold text-dark"><i class="fas fa-list text-primary me-1"></i>Hasil Pencarian (<span id="mobilePoCatalogCount">0</span>)</span>
                                            <a href="#mobilePoCartSection" class="badge bg-primary text-decoration-none">Keranjang: <span id="mobilePoChipCount">0</span></a>
                                        </div>
                                        <div class="pos-txn-catalog-grid" id="mobilePoCatalogGrid"></div>
                                    </div>
                                </div>
                                <!-- Header Info -->
                                <div class="row g-2 mb-3">
                                    <div class="col-7 col-md-6">
                                        <label for="supplier_id" class="form-label mb-1"><strong>Supplier</strong> <span class="text-danger">*</span></label>
                                        <select class="form-select form-select-sm" id="supplier_id" name="supplier_id" required>
                                            <option value="">-- Pilih Supplier --</option>
                                            <?php foreach ($suppliers as $supplier): ?>
                                                <option value="<?php echo $supplier['id']; ?>">
                                                    <?php echo htmlspecialchars($supplier['nama']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-5 col-md-6">
                                        <label for="tanggal_po" class="form-label mb-1"><strong>Tanggal PO</strong> <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control form-control-sm" id="tanggal_po" name="tanggal_po" value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>

                                <!-- Card Tambah Produk ke PO -->
                                <div class="card mb-3 border pos-txn-flat-card">
                                    <div class="card-header bg-light">
                                        <strong><i class="fas fa-box-open me-1"></i> Detail Item PO</strong>
                                    </div>
                                    <div class="card-body">
                                        <div class="pos-txn-selected-pill d-md-none" id="mobileSelectedPoBanner">
                                            <span id="mobileSelectedPoText"><i class="fas fa-search me-1"></i>Cari produk di kolom atas</span>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-md-4 d-none d-md-block">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label class="form-label mb-0"><strong>Produk</strong></label>
                                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-barcode-scan" id="btnScanPoProduct" title="Scan Barcode Kamera">
                                                        <i class="fas fa-camera"></i> <span style="font-size: 11px;">Scan</span>
                                                    </button>
                                                </div>
                                                <div class="position-relative">
                                                    <input type="text" class="form-control" id="entryPoSearchInput" placeholder="Ketik nama / kode produk..." autocomplete="off">
                                                    <div id="entryPoSuggestions" class="list-group position-absolute w-100 shadow-sm" style="display: none; z-index: 1050; max-height: 250px; overflow-y: auto; top: 100%; left: 0;"></div>
                                                </div>
                                                <select class="form-select d-none" id="entryPoProductSelect">
                                                    <option value="">-- Pilih Produk --</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Jumlah</strong></label>
                                                <div class="pos-txn-qty-stepper">
                                                    <button type="button" class="btn-step d-md-none" onclick="stepPoEntryQty(-1)" aria-label="Kurangi jumlah">-</button>
                                                    <input type="number" class="form-control" id="entryPoQty" placeholder="0" min="0.01" step="0.01">
                                                    <button type="button" class="btn-step d-md-none" onclick="stepPoEntryQty(1)" aria-label="Tambah jumlah">+</button>
                                                </div>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Satuan</strong></label>
                                                <select class="form-select" id="entryPoUnit">
                                                    <option value="">-- Satuan --</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label mb-1"><strong>Harga Satuan</strong></label>
                                                <input type="number" class="form-control" id="entryPoPrice" placeholder="0" min="0" step="100">
                                            </div>
                                            <div class="col-6 col-md-2 d-flex align-items-end">
                                                <button type="button" class="btn btn-success w-100" id="entryPoAddBtn" style="min-height: 42px;">
                                                    <i class="fas fa-plus"></i> Tambah
                                                </button>
                                            </div>
                                        </div>
                                        <div class="row mt-1">
                                            <div class="col-12">
                                                <small id="entryPoPriceInfo" class="text-info" style="font-style: italic;"></small>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Cart Table Section -->
                                <div class="card mb-3 border pos-txn-flat-card" id="mobilePoCartSection">
                                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                        <strong><i class="fas fa-shopping-basket me-1"></i> Keranjang PO</strong>
                                        <span class="badge bg-primary" id="poCartCount">0 item</span>
                                    </div>
                                    <div class="card-body p-2 p-md-0">
                                        <div class="mobile-only-view">
                                            <div class="pos-txn-cart-list" id="mobilePoCartList">
                                                <div class="text-center text-muted small py-3">Belum ada produk yang ditambahkan ke PO</div>
                                            </div>
                                        </div>
                                        <div class="desktop-table-hide-mobile">
                                        <div class="cart-scroll-wrapper">
                                            <table class="table table-bordered table-hover align-middle mb-0" id="poCartTable">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width: 32%;">Produk</th>
                                                        <th class="text-center" style="width: 12%;">Jumlah</th>
                                                        <th class="text-center" style="width: 12%;">Satuan</th>
                                                        <th class="text-center" style="width: 16%;">Harga Modal/kg</th>
                                                        <th class="text-end" style="width: 14%;">Harga Satuan</th>
                                                        <th class="text-end" style="width: 14%;">Subtotal</th>
                                                        <th class="text-center" style="width: 6%;">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="poCartBody">
                                                    <tr id="emptyPoCartRow">
                                                        <td colspan="7" class="text-center text-muted py-3">Belum ada produk yang ditambahkan ke PO</td>
                                                    </tr>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="table-secondary" style="position: sticky; bottom: 0; z-index: 10; background: #e9ecef;">
                                                        <td colspan="5" class="text-end"><strong>Total Pembelian PO:</strong></td>
                                                        <td colspan="2"><strong id="poTotalSummary" style="color: #4f46e5; font-size: 1.05rem;">Rp 0</strong></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-md-none mb-2">
                                    <button type="button" class="pos-txn-collapse-btn" data-bs-toggle="collapse" data-bs-target="#mobilePoExtrasCollapse" aria-expanded="false">
                                        <span><i class="fas fa-sliders-h me-1 text-primary"></i>Catatan & Biaya (Sopir, Kuli, DP)</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                <div class="collapse d-md-block" id="mobilePoExtrasCollapse">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label for="keterangan" class="form-label">Keterangan</label>
                                            <textarea class="form-control" id="keterangan" name="keterangan" rows="2" placeholder="Catatan atau keterangan PO..."></textarea>
                                        </div>
                                        <div class="col-md-6 d-none d-md-block">
                                            <label class="form-label">Total Nilai Barang</label>
                                            <div class="input-group">
                                                <span class="input-group-text">Rp</span>
                                                <input type="text" class="form-control fw-bold" id="total_harga" readonly value="0">
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Biaya Tambahan -->
                                    <div class="row g-2 mb-3">
                                        <div class="col-4 col-md-4">
                                            <label for="biaya_sopir" class="form-label small mb-1">Biaya Sopir</label>
                                            <input type="number" class="form-control form-control-sm" id="biaya_sopir" name="biaya_sopir" placeholder="0" min="0" step="1000" value="0">
                                        </div>
                                        <div class="col-4 col-md-4">
                                            <label for="biaya_kuli" class="form-label small mb-1">Biaya Kuli</label>
                                            <input type="number" class="form-control form-control-sm" id="biaya_kuli" name="biaya_kuli" placeholder="0" min="0" step="1000" value="0">
                                        </div>
                                        <div class="col-4 col-md-4">
                                            <label for="dp" class="form-label small mb-1">DP</label>
                                            <input type="number" class="form-control form-control-sm" id="dp" name="dp" placeholder="0" min="0" step="1000" value="0">
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-primary px-4" id="simpan-po-btn">
                                            <i class="fas fa-save me-1"></i> Simpan PO
                                        </button>
                                        <button type="button" class="btn btn-secondary ms-2" id="reset-po-btn">
                                            <i class="fas fa-redo me-1"></i> Reset
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="pos-txn-bottom-spacer d-md-none"></div>
                    <div class="pos-txn-bottom-bar d-md-none" id="mobilePoBottomBar">
                        <div class="pos-txn-bottom-pill" onclick="focusMobilePoEl('poCartTable')">
                            <strong id="mobilePoBottomCount">0</strong>
                            <span>Item</span>
                        </div>
                        <button type="button" class="pos-txn-bottom-action" onclick="document.getElementById('simpan-po-btn')?.click()">
                            <span><i class="fas fa-save text-primary me-1"></i>Simpan PO</span>
                            <span class="text-primary" id="mobilePoBottomTotal">Rp 0</span>
                        </button>
                    </div>
                </div>

                <!-- List Tab -->
                <div class="tab-pane fade" id="list-content" role="tabpanel" aria-labelledby="list-tab">
                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <!-- Filter & Search Bar -->
                            <form method="GET" action="po_barang.php" id="filterPoForm" class="row g-2 mb-3 align-items-end">
                                <input type="hidden" name="tab" value="list">
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Cari PO / Supplier</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control" name="search" id="searchPoTable" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="No PO / Supplier...">
                                        <button type="button" class="btn btn-outline-secondary" id="btnClearSearchPo" title="Bersihkan">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-2 col-sm-6">
                                    <label class="form-label small fw-bold mb-1">Supplier</label>
                                    <select class="form-select form-select-sm" name="supplier_id" id="filterSupplierPo">
                                        <option value="">Semua Supplier</option>
                                        <?php foreach ($suppliers as $s): ?>
                                            <option value="<?php echo $s['id']; ?>" <?php echo $filter_supplier == $s['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($s['nama']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 col-sm-4">
                                    <label class="form-label small fw-bold mb-1">Status</label>
                                    <select class="form-select form-select-sm" name="status" id="filterStatusPo">
                                        <option value="">Semua Status</option>
                                        <option value="Draft" <?php echo $filter_status === 'Draft' ? 'selected' : ''; ?>>Draft</option>
                                        <option value="Sent" <?php echo $filter_status === 'Sent' ? 'selected' : ''; ?>>Sent</option>
                                        <option value="Confirmed" <?php echo $filter_status === 'Confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                        <option value="Received" <?php echo $filter_status === 'Received' ? 'selected' : ''; ?>>Received</option>
                                        <option value="Cancelled" <?php echo $filter_status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    </select>
                                </div>
                                <div class="col-md-2 col-sm-4">
                                    <label class="form-label small fw-bold mb-1">Dari Tgl</label>
                                    <input type="date" class="form-control form-control-sm" name="date_start" value="<?php echo htmlspecialchars($filter_date_start); ?>">
                                </div>
                                <div class="col-md-2 col-sm-4">
                                    <label class="form-label small fw-bold mb-1">Sampai Tgl</label>
                                    <input type="date" class="form-control form-control-sm" name="date_end" value="<?php echo htmlspecialchars($filter_date_end); ?>">
                                </div>
                                <div class="col-md-1 col-sm-12 d-flex gap-1">
                                    <button type="submit" class="btn btn-sm btn-primary w-100" title="Terapkan Filter">
                                        <i class="fas fa-filter"></i>
                                    </button>
                                    <a href="po_barang.php?tab=list" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                                        <i class="fas fa-sync"></i>
                                    </a>
                                </div>
                            </form>

                            <!-- Mobile Card List PO (<768px) -->
                            <div class="mobile-only-view">
                                <div class="mobile-crud-toolbar" data-mobile-crud-container data-active-filter="all">
                                    <div class="mobile-crud-search-box">
                                        <i class="fas fa-search"></i>
                                        <input type="text" placeholder="Cari No. PO atau Supplier..." data-crud-search>
                                        <button type="button" class="btn-clear-search" data-crud-clear style="display: none;" aria-label="Hapus pencarian">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                    <div class="mobile-crud-pills">
                                        <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua (<?php echo count($po_list); ?>)</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="draft">Draft</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="dikirim">Dikirim</button>
                                        <button type="button" class="mobile-crud-pill" data-filter-value="diterima">Diterima</button>
                                    </div>
                                    <div class="mobile-crud-list mt-2">
                                        <?php if (!empty($po_list)): ?>
                                            <?php foreach ($po_list as $po):
                                                $stLower = strtolower((string)($po['status'] ?? 'draft'));
                                                $stBadgeClass = $stLower === 'diterima' ? 'status-success' : ($stLower === 'dikirim' ? 'status-primary' : ($stLower === 'dibatalkan' ? 'status-danger' : 'status-warning'));
                                                $qtyLabel = format_qty_no_trailing($po['total_barang'] ?? 0) . ' pcs';
                                                $hargaFormatted = 'Rp ' . number_format($po['total_harga'], 0, ',', '.');
                                                $searchHay = strtolower(($po['nomor_po'] ?? '') . ' ' . ($po['nama_supplier'] ?? '') . ' ' . ($po['status'] ?? ''));
                                            ?>
                                            <div class="mobile-crud-item"
                                                 data-search="<?php echo htmlspecialchars($searchHay, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-filter="<?php echo htmlspecialchars($stLower, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-id="<?php echo (int)$po['id']; ?>"
                                                 data-nomor="<?php echo htmlspecialchars($po['nomor_po'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-tanggal="<?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?>"
                                                 data-supplier="<?php echo htmlspecialchars($po['nama_supplier'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-status="<?php echo htmlspecialchars($po['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-status-class="<?php echo $stBadgeClass; ?>"
                                                 data-qty="<?php echo htmlspecialchars($qtyLabel, ENT_QUOTES, 'UTF-8'); ?>"
                                                 data-total="<?php echo htmlspecialchars($hargaFormatted, ENT_QUOTES, 'UTF-8'); ?>"
                                                 onclick="openPoMobileSheet(this)">
                                                <div class="crud-avatar tone-indigo"><i class="fas fa-file-invoice"></i></div>
                                                <div class="crud-body">
                                                    <div class="crud-title-row">
                                                        <span class="crud-title"><?php echo htmlspecialchars($po['nomor_po']); ?></span>
                                                        <span class="crud-pill-tag <?php echo $stBadgeClass; ?>"><?php echo htmlspecialchars($po['status']); ?></span>
                                                    </div>
                                                    <div class="crud-subtitle">
                                                        <?php echo htmlspecialchars($po['nama_supplier'] ?? '-'); ?>
                                                    </div>
                                                    <div class="crud-meta-row">
                                                        <span class="crud-meta-pill"><i class="far fa-calendar-alt me-1"></i><?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></span>
                                                        <span class="crud-meta-pill text-primary fw-bold"><?php echo $hargaFormatted; ?></span>
                                                    </div>
                                                </div>
                                                <div class="crud-chevron"><i class="fas fa-chevron-right"></i></div>
                                            </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mobile-crud-empty" data-crud-empty style="display: <?php echo empty($po_list) ? 'block' : 'none'; ?>;">
                                        <i class="fas fa-file-invoice"></i>
                                        Belum ada data PO yang sesuai filter.
                                    </div>
                                </div>
                            </div>

                            <!-- Table Scroll Container (Sticky Header Desktop) -->
                            <div class="desktop-table-hide-mobile mobile-untrap-scroll">
                            <div class="table-scroll-container">
                                <table class="table table-hover table-po align-middle mb-0" id="poMainTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>No PO</th>
                                            <th>Tanggal</th>
                                            <th>Supplier</th>
                                            <th>Status</th>
                                            <th>Total Barang</th>
                                            <th>Total Harga</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($po_list)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">Belum ada data PO yang sesuai filter</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($po_list as $po): ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($po['nomor_po']); ?></strong></td>
                                                    <td><?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></td>
                                                    <td><?php echo htmlspecialchars($po['nama_supplier'] ?? '-'); ?></td>
                                                    <td>
                                                        <span class="status-badge status-<?php echo strtolower($po['status']); ?>">
                                                            <?php echo $po['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo format_qty_no_trailing($po['total_barang'] ?? 0); ?> pcs</td>
                                                    <td><strong style="color: #4f46e5;">Rp <?php echo number_format($po['total_harga'], 0, ',', '.'); ?></strong></td>
                                                    <td class="text-center">
                                                        <div class="btn-group">
                                                            <a href="view_po_barang.php?id=<?php echo $po['id']; ?>" class="btn btn-sm btn-info" title="Lihat">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                            <button class="btn btn-sm btn-secondary print-po-btn" data-id="<?php echo $po['id']; ?>" title="Print">
                                                                <i class="fas fa-print"></i>
                                                            </button>
                                                            <?php if ($po['status'] === 'Draft'): ?>
                                                                <a href="edit_po_barang.php?id=<?php echo $po['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                                <button class="btn btn-sm btn-danger delete-po-btn" data-id="<?php echo $po['id']; ?>" title="Hapus">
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

    <!-- Modal Print PO Barang -->
    <div class="modal fade" id="printPoModal" tabindex="-1" aria-labelledby="printPoLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="printPoLabel">
                        <i class="fas fa-print"></i> Pratinjau & Cetak PO Barang
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="printPreviewContent" style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; max-height: 500px; overflow-y: auto;">
                        <!-- Print preview akan diisi dengan JavaScript -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Tutup
                    </button>
                    <button type="button" class="btn btn-primary" id="printBtnModal">
                        <i class="fas fa-print"></i> Cetak dengan Browser
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'templates/mobile_crud_detail_modal.php'; ?>
    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script>
        function openPoMobileSheet(el) {
            if (!window.MobileCrudList || !el) return;
            const d = el.dataset;
            const actions = [
                {
                    label: 'Lihat Detail',
                    icon: 'fas fa-eye',
                    btnClass: 'btn-info text-white',
                    onClick: function() { window.location.href = 'view_po_barang.php?id=' + encodeURIComponent(d.id); }
                },
                {
                    label: 'Print',
                    icon: 'fas fa-print',
                    btnClass: 'btn-secondary',
                    onClick: function() {
                        const btn = document.querySelector('#poMainTable .print-po-btn[data-id="' + d.id + '"]');
                        if (btn) btn.click();
                    }
                }
            ];
            if ((d.status || '').toLowerCase() === 'draft') {
                actions.push({
                    label: 'Edit',
                    icon: 'fas fa-edit',
                    btnClass: 'btn-warning',
                    onClick: function() { window.location.href = 'edit_po_barang.php?id=' + encodeURIComponent(d.id); }
                });
                actions.push({
                    label: 'Hapus',
                    icon: 'fas fa-trash',
                    btnClass: 'btn-danger',
                    onClick: function() {
                        const btn = document.querySelector('#poMainTable .delete-po-btn[data-id="' + d.id + '"]');
                        if (btn) btn.click();
                    }
                });
            }
            window.MobileCrudList.openDetailSheet({
                title: d.nomor,
                subtitle: d.supplier,
                avatar: '📦',
                avatarTone: 'tone-indigo',
                badgeText: d.status,
                badgeClass: d.statusClass || 'status-muted',
                fields: [
                    { label: 'No. PO', value: d.nomor },
                    { label: 'Tanggal', value: d.tanggal },
                    { label: 'Supplier', value: d.supplier },
                    { label: 'Status', value: d.status },
                    { label: 'Total Barang', value: d.qty },
                    { label: 'Total Harga', value: d.total, valueClass: 'text-primary fw-bold' }
                ],
                actions: actions
            });
        }
    </script>
    <script src="assets/js/modules/delivery/po-barang.js?v=<?php echo time(); ?>"></script>
    
    <script>
        // Print functionality untuk PO Barang
        var currentPoData = window.currentPoData || null;
        var isPoSubmitting = window.isPoSubmitting || false;

        function parsePoNumber(value, fallback = 0) {
            const parsed = parseFloat(value);
            return Number.isFinite(parsed) ? parsed : fallback;
        }

        function openBrowserPrintDialog(htmlContent) {
            const popup = window.open('', '_blank', 'width=900,height=700');
            if (!popup) {
                alert('Popup diblokir browser. Izinkan popup untuk melanjutkan cetak.');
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

        function buildPoItemsFromForm() {
            if (typeof poCart !== 'undefined' && Array.isArray(poCart) && poCart.length > 0) {
                return poCart.map(function(item) {
                    const konversi = parsePoNumber(item.konversi_satuan, 1);
                    const qty = parsePoNumber(item.jumlah, 0);
                    const price = parsePoNumber(item.harga_satuan, 0);
                    return {
                        produk_id: parseInt(item.produk_id, 10),
                        nama_produk: item.nama_produk || '',
                        jumlah: qty,
                        satuan: item.satuan || 'unit',
                        satuan_id: item.satuan_id ? parseInt(item.satuan_id, 10) : null,
                        produk_satuan_id: item.produk_satuan_id ? parseInt(item.produk_satuan_id, 10) : null,
                        konversi_satuan: konversi > 0 ? konversi : 1,
                        jumlah_konversi: parsePoNumber(item.jumlah_konversi, qty * (konversi > 0 ? konversi : 1)),
                        harga_satuan: price,
                        subtotal: parsePoNumber(item.subtotal, qty * price)
                    };
                });
            }

            const items = [];

            $('#po-items-container').find('.po-item-row').each(function() {
                const produkId = $(this).find('.produk-select').val();
                const jumlah = parsePoNumber($(this).find('.jumlah-input').val(), 0);
                const $satuanOption = $(this).find('.satuan-input option:selected');
                const satuan = $satuanOption.val() || '';
                const satuanIdRaw = $satuanOption.data('satuan-id');
                const satuanId = (satuanIdRaw === '' || typeof satuanIdRaw === 'undefined' || satuanIdRaw === null) ? null : parseInt(satuanIdRaw, 10);
                const konversi = parsePoNumber($satuanOption.data('konversi'), 1);
                const hargaSatuan = parsePoNumber($(this).find('.harga-satuan-input').val(), 0);

                if (produkId && jumlah > 0 && hargaSatuan > 0) {
                    items.push({
                        produk_id: parseInt(produkId, 10),
                        jumlah: jumlah,
                        satuan: satuan,
                        satuan_id: Number.isFinite(satuanId) ? satuanId : null,
                        konversi_satuan: konversi > 0 ? konversi : 1,
                        jumlah_konversi: jumlah * (konversi > 0 ? konversi : 1),
                        harga_satuan: hargaSatuan,
                        subtotal: jumlah * hargaSatuan
                    });
                }
            });

            return items;
        }
        
        // Override form submission untuk AJAX
        $(function() {
            $('#po-form').off('submit').on('submit', function(e) {
                e.preventDefault();

                if (isPoSubmitting) {
                    return;
                }

                const items = buildPoItemsFromForm();
                if (items.length === 0) {
                    alert('❌ Lengkapi data produk (produk, jumlah, dan harga satuan wajib diisi)!');
                    return;
                }

                isPoSubmitting = true;
                const $submitBtn = $('#simpan-po-btn');
                $submitBtn.prop('disabled', true);

                $(this).find('input[name="items_json"]').remove();
                $(this).append(
                    $('<input>', {
                        type: 'hidden',
                        name: 'items_json',
                        value: JSON.stringify(items)
                    })
                );
            
                const formData = new FormData(this);
            
                $.ajax({
                    url: 'process_po_barang.php',
                    type: 'POST',
                    dataType: 'json',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        if (response.success) {
                            currentPoData = response;
                            showPrintModal(response.po, response.items);
                            
                            // Reset form & cart setelah sukses simpan
                            if (typeof poCart !== 'undefined') {
                                poCart = [];
                                if (typeof renderPoCart === 'function') {
                                    renderPoCart();
                                }
                            }
                            $('#po-form')[0].reset();
                            $('#tanggal_po').val(new Date().toISOString().slice(0, 10));
                            $('#entryPoSearchInput').val('').removeData('selected-id').removeData('selected-name');
                            $('#entryPoProductSelect').val('');
                            $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
                            $('#entryPoPriceInfo').text('');
                            $('#poTotalSummary').text('Rp 0');
                            $('#total_harga').val('0');

                            // Show success message
                            alert('✅ ' + response.message);
                        } else {
                            alert('❌ Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        let errorMsg = 'Terjadi kesalahan saat menyimpan PO';
                        try {
                            const response = JSON.parse(xhr.responseText);
                            errorMsg = response.message || errorMsg;
                        } catch(e) {}
                        alert('❌ ' + errorMsg);
                    },
                    complete: function() {
                        isPoSubmitting = false;
                        $submitBtn.prop('disabled', false);
                    }
                });
            });
        });

        // Print dari daftar PO
        $(document).on('click', '.print-po-btn', function(e) {
            e.preventDefault();
            const poId = $(this).data('id');

            if (!poId) {
                alert('Data PO tidak ditemukan');
                return;
            }

            $.ajax({
                url: 'api/get_po_barang.php',
                type: 'GET',
                dataType: 'json',
                data: { id: poId },
                success: function(response) {
                    if (response.success) {
                        currentPoData = response;
                        showPrintModal(response.po, response.items);
                    } else {
                        alert('❌ Error: ' + (response.message || 'Gagal memuat data PO'));
                    }
                },
                error: function() {
                    alert('❌ Gagal memuat data PO');
                }
            });
        });
        
        function showPrintModal(po, items) {
            // Build HTML for print preview
            let html = generatePrintHTML(po, items);
            $('#printPreviewContent').html(html);
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('printPoModal'));
            modal.show();
        }
        
        function generatePrintHTML(po, items) {
            const tanggal = new Date(po.tanggal_po).toLocaleDateString('id-ID');
            const nama_toko = <?php echo json_encode($nama_toko, JSON_UNESCAPED_UNICODE); ?>;
            const alamat_toko = <?php echo json_encode($alamat_toko, JSON_UNESCAPED_UNICODE); ?>;

            const extractKgFromName = (productName) => {
                const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
                return match ? parseFloat(match[1]) : null;
            };
            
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
                        <td>${hargaModalPerKg}</td>
                        <td style="text-align: right;">Rp ${parseFloat(item.harga_satuan || 0).toLocaleString('id-ID')}</td>
                        <td style="text-align: right;">Rp ${parseInt(subtotal).toLocaleString('id-ID')}</td>
                    </tr>
                `;
            });
            
            // Get additional costs
            const biayaSopir = parseFloat(po.biaya_sopir || 0);
            const biayaKuli = parseFloat(po.biaya_kuli || 0);
            const dp = parseFloat(po.dp || 0);
            const totalBayar = totalSubtotal - biayaSopir - biayaKuli - dp;
            
            // Build costs HTML if any costs exist
            let costsHTML = '';
            if (biayaSopir > 0 || biayaKuli > 0 || dp > 0) {
                costsHTML = `
                    <tr>
                        <td colspan="8" style="padding: 10px 5px;">
                            <div style="border: 1px solid #000; padding: 8px; font-size: 11px;">
                                <div style="font-weight: bold; margin-bottom: 5px;">Rincian Biaya:</div>
                                <div style="margin-bottom: 3px;">Subtotal Items: <span style="float: right;">Rp ${parseInt(totalSubtotal).toLocaleString('id-ID')}</span></div>
                                ${biayaSopir > 0 ? `<div style="color: #dc3545; margin-bottom: 3px;">Biaya Sopir: <span style="float: right;">- Rp ${parseInt(biayaSopir).toLocaleString('id-ID')}</span></div>` : ''}
                                ${biayaKuli > 0 ? `<div style="color: #dc3545; margin-bottom: 3px;">Biaya Kuli: <span style="float: right;">- Rp ${parseInt(biayaKuli).toLocaleString('id-ID')}</span></div>` : ''}
                                ${dp > 0 ? `<div style="color: #dc3545; margin-bottom: 5px;">DP: <span style="float: right;">- Rp ${parseInt(dp).toLocaleString('id-ID')}</span></div>` : ''}
                                <div style="border-top: 2px solid #000; padding-top: 5px; font-weight: bold; font-size: 12px;">
                                    TOTAL BAYAR: <span style="float: right; color: #28a745;">Rp ${parseInt(totalBayar).toLocaleString('id-ID')}</span>
                                </div>
                            </div>
                        </td>
                    </tr>
                `;
            }
            
            return `
                <div style="font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4;">
                    <div style="text-align: center; margin-bottom: 20px;">
                        <h3 style="margin: 0; font-size: 14px;">${nama_toko}</h3>
                        ${alamat_toko ? `<p style="margin: 4px 0; font-size: 10px;">${alamat_toko}</p>` : ''}
                        <p style="margin: 5px 0; font-size: 11px;">PURCHASE ORDER BARANG</p>
                    </div>
                    
                    <div style="border-bottom: 2px solid #000; margin-bottom: 15px;"></div>
                    
                    <table style="width: 100%; margin-bottom: 15px;">
                        <tr>
                            <td style="width: 50%;"><strong>Nomor PO:</strong></td>
                            <td>${po.nomor_po}</td>
                        </tr>
                        <tr>
                            <td><strong>Tanggal PO:</strong></td>
                            <td>${tanggal}</td>
                        </tr>
                        <tr>
                            <td><strong>Supplier:</strong></td>
                            <td>${po.nama_supplier || '-'}</td>
                        </tr>
                    </table>
                    
                    <div style="border-bottom: 1px solid #000; margin-bottom: 10px;"></div>
                    
                    <table style="width: 100%; margin-bottom: 15px; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid #000;">
                                <th style="text-align: left; padding: 5px;">No</th>
                                <th style="text-align: left; padding: 5px;">Kode Produk</th>
                                <th style="text-align: left; padding: 5px;">Nama Produk</th>
                                <th style="text-align: right; padding: 5px 14px 5px 5px; width: 80px;">Qty</th>
                                <th style="text-align: left; padding: 5px 5px 5px 14px; width: 90px;">Satuan</th>
                                <th style="text-align: left; padding: 5px;">Harga Modal/kg</th>
                                <th style="text-align: right; padding: 5px;">Harga/Unit</th>
                                <th style="text-align: right; padding: 5px;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${itemsHTML}
                            <tr style="border-top: 1px solid #000; font-weight: bold;">
                                <td colspan="7" style="text-align: right; padding: 10px 5px;">TOTAL:</td>
                                <td style="text-align: right; padding: 10px 5px;">Rp ${parseInt(totalSubtotal).toLocaleString('id-ID')}</td>
                            </tr>
                            ${costsHTML}
                        </tbody>
                    </table>
                    
                    <div style="border-bottom: 2px solid #000; margin-bottom: 15px;"></div>
                    
                    ${po.keterangan ? `<p><strong>Keterangan:</strong> ${po.keterangan}</p>` : ''}
                    
                    <div style="text-align: center; margin-top: 30px; font-size: 10px; color: #666;">
                        <p>Dicetak: ${new Date().toLocaleDateString('id-ID')} ${new Date().toLocaleTimeString('id-ID')}</p>
                    </div>
                </div>
            `;
        }
        
        // Browser print button
        $('#printBtnModal').on('click', function() {
            const previewEl = document.getElementById('printPreviewContent');
            const printContent = previewEl ? previewEl.innerHTML : '';

            if (!printContent || printContent.trim() === '') {
                alert('Konten PO tidak ditemukan!');
                return;
            }

            const htmlContent = `
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>PO Barang</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                    </style>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `;

            const modalEl = document.getElementById('printPoModal');
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.hide();

            setTimeout(function() {
                openBrowserPrintDialog(htmlContent);
            }, 220);
        });
    </script>
    <script src="assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="assets/js/barcode-scanner.js?v=3.0"></script>
</body>
</html>
