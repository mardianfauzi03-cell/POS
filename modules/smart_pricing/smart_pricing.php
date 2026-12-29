<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/pricing_engine.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_smart_pricing.php';

// Enforce access
enforceMenuAccess($conn, 'smart_pricing');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Ambil nama toko aktif untuk indikator yang jelas di halaman Smart Pricing
$activeStoreName = trim((string)($_SESSION['active_store_name'] ?? ''));
if ($activeStoreName === '') {
    $stNameStmt = $conn->prepare("SELECT store_name FROM stores WHERE id = ? AND tenant_id = ? LIMIT 1");
    if ($stNameStmt) {
        $stNameStmt->bind_param("ii", $storeId, $tenantId);
        $stNameStmt->execute();
        $stNameRow = $stNameStmt->get_result()->fetch_assoc();
        $activeStoreName = trim((string)($stNameRow['store_name'] ?? 'Toko'));
        $stNameStmt->close();
    }
}

// Ambil semua kategori aktif
$categories = [];
$catRes = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY nama ASC");
if ($catRes) {
    while ($c = $catRes->fetch_assoc()) {
        $categories[] = $c;
    }
}

// Ambil semua level pelanggan aktif
$levels = [];
$lvlRes = $conn->query("SELECT id, kode, nama, is_default_umum, is_default_baru FROM level_pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY urutan ASC, nama ASC");
if ($lvlRes) {
    while ($l = $lvlRes->fetch_assoc()) {
        $levels[] = $l;
    }
}

// Filter kategori
$filterCat = isset($_GET['kategori_id']) ? intval($_GET['kategori_id']) : 0;
$search = isset($_GET['q']) ? trim($_GET['q']) : '';

// Query produk beserta jumlah aturan harga bertingkat
$prodSql = "
    SELECT p.id, p.kode, p.kode_bar, p.nama, p.harga_jual, p.harga_beli, p.stok, p.satuan_default,
           COALESCE(k.nama, 'Tanpa Kategori') as kategori_nama,
           COUNT(hb.id) as total_rules
    FROM produk p
    LEFT JOIN kategori k ON p.kategori_id = k.id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
    LEFT JOIN harga_bertingkat hb ON hb.produk_id = p.id AND hb.tenant_id = p.tenant_id AND hb.store_id = p.store_id AND hb.is_active = 1
    WHERE p.tenant_id = {$tenantId} AND p.store_id = {$storeId} AND p.is_active = 1
";
if ($filterCat > 0) {
    $prodSql .= " AND p.kategori_id = $filterCat";
}
if ($search !== '') {
    $searchEsc = $conn->real_escape_string($search);
    $prodSql .= " AND (p.kode LIKE '%$searchEsc%' OR p.kode_bar LIKE '%$searchEsc%' OR p.nama LIKE '%$searchEsc%')";
}
$prodSql .= " GROUP BY p.id ORDER BY p.nama ASC";

$prodRes = $conn->query($prodSql);
$products = [];
$totalProductsWithTiers = 0;
$totalTierRules = 0;

if ($prodRes) {
    while ($p = $prodRes->fetch_assoc()) {
        $products[] = $p;
        if ((int)$p['total_rules'] > 0) {
            $totalProductsWithTiers++;
        }
        $totalTierRules += (int)$p['total_rules'];
    }
}

// Produk yang sedang dipilih (default: produk pertama jika ada)
$selectedProductId = isset($_GET['product_id']) ? intval($_GET['product_id']) : (!empty($products) ? (int)$products[0]['id'] : 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Harga Bertingkat (Smart Pricing) - <?php echo htmlspecialchars($activeStoreName); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="smart_pricing.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body class="font-aria-readable">
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <div>
                <h2 class="mb-0">Smart Pricing — Harga Bertingkat</h2>
                <small class="text-primary fw-semibold"><i class="fas fa-store me-1"></i>Sedang mengelola toko: <?php echo htmlspecialchars($activeStoreName); ?></small>
            </div>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>!</span>
            </div>
        </nav>

        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type']; ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
                <?php echo htmlspecialchars($_SESSION['alert']['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

        <!-- Stat Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card sp-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">PRODUK DENGAN ATURAN HARGA</div>
                            <h3 class="fw-bold mb-0 text-primary mt-1"><?php echo $totalProductsWithTiers; ?> <span class="fs-6 fw-normal text-muted">/ <?php echo count($products); ?> Produk</span></h3>
                        </div>
                        <div class="stat-icon-wrapper bg-primary bg-opacity-10 text-primary p-3 rounded-3 fs-3">
                            <i class="fas fa-boxes"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card sp-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">TOTAL ATURAN HARGA AKTIF</div>
                            <h3 class="fw-bold mb-0 text-success mt-1"><?php echo $totalTierRules; ?> <span class="fs-6 fw-normal text-muted">Rentang</span></h3>
                        </div>
                        <div class="stat-icon-wrapper bg-success bg-opacity-10 text-success p-3 rounded-3 fs-3">
                            <i class="fas fa-layer-group"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card sp-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">LEVEL PELANGGAN AKTIF</div>
                            <h3 class="fw-bold mb-0 text-indigo mt-1" style="color: #6366f1;"><?php echo count($levels); ?> <span class="fs-6 fw-normal text-muted">Level</span></h3>
                        </div>
                        <div class="stat-icon-wrapper text-white p-3 rounded-3 fs-3" style="background: #6366f1;">
                            <i class="fas fa-user-tag"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Global Action Toolbar -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 10px;">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <button type="button" class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#bulkPricingModal">
                            <i class="fas fa-magic me-1"></i> Pengaturan Harga Massal
                        </button>
                        <button type="button" class="btn btn-outline-secondary fw-bold" data-bs-toggle="modal" data-bs-target="#copyPricingModal">
                            <i class="fas fa-copy me-1"></i> Salin Aturan Harga
                        </button>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="../customer_levels/customer_levels.php" class="btn btn-outline-primary fw-bold">
                            <i class="fas fa-users-cog me-1"></i> Kelola Level Pelanggan
                        </a>
                        <a href="../sales/sales.php" class="btn btn-outline-success fw-bold">
                            <i class="fas fa-cash-register me-1"></i> Buka Kasir
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2-Column Layout: Left Products Selector, Right Tier Matrix Editor -->
        <div class="row g-3 mobile-sp-layout">
            <!-- Left Column: Product Selection -->
            <div class="col-lg-4 col-md-5" id="spProductSelectorCol">
                <div class="card border-0 shadow-sm h-100" style="border-radius: 10px;">
                    <div class="card-header bg-white border-bottom p-3">
                        <h6 class="fw-bold mb-2"><i class="fas fa-list me-1 text-primary"></i> Pilih Produk</h6>
                        <!-- Category Filter -->
                        <div class="mb-2">
                            <select id="selectKategoriFilter" class="form-select form-select-sm" onchange="filterProductsByCategory(this.value)">
                                <option value="0">-- Semua Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php echo $filterCat === (int)$cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['nama']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <!-- Search Box -->
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="productSearchInput" class="form-control border-start-0" placeholder="Cari nama, kode, barcode..." oninput="filterProductCards()">
                        </div>
                    </div>
                    <div class="card-body p-2" style="max-height: 650px; overflow-y: auto;" id="productCardsContainer">
                        <?php if (empty($products)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="fas fa-box-open fa-2x mb-2 text-secondary" style="opacity: 0.3;"></i>
                                <div class="small">Tidak ada produk ditemukan</div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($products as $prod): ?>
                                <?php $isSelected = (int)$prod['id'] === $selectedProductId; ?>
                                <div class="sp-product-card p-3 mb-2 <?php echo $isSelected ? 'selected' : ''; ?>" 
                                     id="prod-card-<?php echo $prod['id']; ?>"
                                     onclick="selectProduct(<?php echo $prod['id']; ?>)"
                                     data-id="<?php echo $prod['id']; ?>"
                                     data-kategori="<?php echo $filterCat; ?>"
                                     data-search="<?php echo htmlspecialchars(strtolower($prod['kode'] . ' ' . ($prod['kode_bar'] ?? '') . ' ' . $prod['nama'] . ' ' . $prod['kategori_nama'])); ?>">
                                    <div class="d-flex justify-content-between align-items-start mb-1 gap-2">
                                        <div class="fw-bold text-dark text-truncate flex-grow-1" style="min-width: 0;" title="<?php echo htmlspecialchars($prod['nama']); ?>">
                                            <?php echo htmlspecialchars($prod['nama']); ?>
                                        </div>
                                        <?php if ((int)$prod['total_rules'] > 0): ?>
                                            <span class="badge bg-success-subtle text-success border border-success sp-tier-badge">
                                                <i class="fas fa-check-circle me-1"></i><?php echo $prod['total_rules']; ?> Aturan
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border sp-tier-badge">Standar</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center text-muted small mt-1">
                                        <div><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($prod['kode']); ?></span></div>
                                        <div class="fw-semibold text-primary">Rp <?php echo number_format($prod['harga_jual'], 0, ',', '.'); ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Tier Matrix Editor for Selected Product -->
            <div class="col-lg-8 col-md-7" id="spEditorCol">
                <div class="d-md-none mb-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-2 fw-semibold" onclick="showMobileProductList()">
                        <i class="fas fa-arrow-left me-1"></i> Ganti Produk
                    </button>
                </div>
                <div class="card border-0 shadow-sm" style="border-radius: 10px;">
                    <!-- Product Header Banner -->
                    <div class="card-header bg-white border-bottom p-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div>
                                <span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1 mb-1" id="dispProductCode">MEMUAT...</span>
                                <h4 class="fw-bold text-dark mb-0" id="dispProductName">Memuat data produk...</h4>
                                <div class="text-muted small mt-1" id="dispProductMeta"></div>
                            </div>
                            <!-- Satuan Selector if Multisatuan -->
                            <div id="satuanSelectorContainer" style="display: none;">
                                <label class="form-label small fw-bold mb-1">Pilihan Satuan:</label>
                                <select id="selectProductSatuan" class="form-select form-select-sm" onchange="loadProductTiers(currentProductId, this.value)">
                                    <!-- Populated dynamically -->
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-3">
                        <!-- Level Pills Navigation -->
                        <ul class="nav nav-pills sp-nav-pills mb-3 border-bottom pb-2" id="levelTabs" role="tablist">
                            <!-- Populated dynamically -->
                        </ul>

                        <!-- Active Level Tier Editor Section -->
                        <div id="tierEditorContainer">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h5 class="fw-bold mb-0" id="activeLevelTitle">Aturan Harga untuk Level</h5>
                                    <div class="text-muted small" id="activeLevelSubtitle">Harga akan berlaku saat kasir memilih pelanggan level ini.</div>
                                </div>
                                <button type="button" class="btn btn-sm btn-success fw-bold" onclick="addNewTierRow()">
                                    <i class="fas fa-plus me-1"></i> Tambah Rentang Kuantitas
                                </button>
                            </div>

                            <!-- Overlap / Gap Alert Banner -->
                            <div id="tierValidationAlerts"></div>

                            <!-- Table of Tiers -->
                            <div class="table-responsive mb-3">
                                <table class="table table-bordered sp-table-rules align-middle" id="tierRulesTable">
                                    <thead>
                                        <tr>
                                            <th style="width: 130px;">Min Qty <span class="text-danger">*</span></th>
                                            <th style="width: 130px;">Max Qty</th>
                                            <th>Harga Jual Satuan (Rp) <span class="text-danger">*</span></th>
                                            <th>Catatan / Keterangan</th>
                                            <th style="width: 60px;" class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tierRulesBody">
                                        <!-- Dynamically generated rows -->
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div class="text-muted small">
                                    <i class="fas fa-info-circle me-1 text-primary"></i> Batas Max kosong = kuantitas tanpa batas atas (contoh: 12 unit ke atas).
                                </div>
                                <button type="button" class="btn btn-primary fw-bold px-4" id="btnSaveTiers" onclick="saveCurrentLevelTiers()">
                                    <i class="fas fa-save me-1"></i> Simpan Perubahan Aturan
                                </button>
                            </div>

                            <!-- Live Price Simulator Box -->
                            <div class="sp-simulator-box">
                                <h6 class="fw-bold text-dark mb-2"><i class="fas fa-calculator text-primary me-2"></i>Simulasi Penentuan Harga Otomatis (Live Tester)</h6>
                                <p class="text-muted small mb-3">Uji logika harga langsung untuk memastikan rentang tier bekerja sesuai aturan bisnis yang diharapkan.</p>
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">Level Pelanggan:</label>
                                        <select id="simLevelSelect" class="form-select form-select-sm" onchange="runSimulation()">
                                            <?php foreach ($levels as $lvl): ?>
                                                <option value="<?php echo $lvl['id']; ?>"><?php echo htmlspecialchars($lvl['nama']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-bold">Jumlah Pembelian (Qty):</label>
                                        <input type="number" id="simQtyInput" class="form-control form-control-sm" value="1" min="1" oninput="runSimulation()">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold">Hasil Harga yang Didapat:</label>
                                        <div class="p-2 rounded bg-white border d-flex justify-content-between align-items-center">
                                            <strong class="text-success fs-6" id="simResultPrice">Rp 0</strong>
                                            <span class="badge bg-primary" id="simResultTier">Standar</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-muted small mt-2" id="simExplanationText"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Pricing Modal -->
    <div class="modal fade" id="bulkPricingModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-magic me-2"></i>Pengaturan Harga Bertingkat Massal</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="bulkPricingForm" onsubmit="executeBulkPricing(event)">
                    <div class="modal-body p-4">
                        <div class="alert alert-info py-2 px-3 small mb-3">
                            <i class="fas fa-info-circle me-1"></i> Terapkan template potongan harga bertingkat untuk seluruh produk dalam kategori atau produk pilihan sekaligus.
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Pilih Level Pelanggan Sasaran <span class="text-danger">*</span></label>
                                <select name="level_id" class="form-select" required>
                                    <?php foreach ($levels as $lvl): ?>
                                        <option value="<?php echo $lvl['id']; ?>"><?php echo htmlspecialchars($lvl['nama']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Target Produk <span class="text-danger">*</span></label>
                                <select name="target_type" id="bulkTargetType" class="form-select" onchange="toggleBulkTargetInput(this.value)" required>
                                    <option value="category">Berdasarkan Kategori Produk</option>
                                    <option value="products">Produk Tertentu Saja</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3" id="bulkCategoryWrapper">
                            <label class="form-label fw-bold">Pilih Kategori</label>
                            <select name="category_id" class="form-select">
                                <option value="0">-- Semua Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['nama']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Template Tier Definition -->
                        <div class="border rounded p-3 bg-light mb-3">
                            <h6 class="fw-bold mb-2 text-dark"><i class="fas fa-layer-group me-1"></i> Template Rentang & Potongan Harga</h6>
                            <p class="text-muted small mb-3">Harga bertingkat tiap produk dihitung otomatis dari harga jual standar dikurangi potongan persen.</p>
                            
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered bg-white" id="bulkTemplateTable">
                                    <thead class="table-light small">
                                        <tr>
                                            <th>Min Qty</th>
                                            <th>Max Qty</th>
                                            <th>Tipe Potongan</th>
                                            <th>Nilai Potongan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><input type="number" class="form-control form-control-sm" name="template[0][min_qty]" value="1" readonly></td>
                                            <td><input type="number" class="form-control form-control-sm" name="template[0][max_qty]" value="5"></td>
                                            <td>
                                                <select class="form-select form-select-sm" name="template[0][discount_type]">
                                                    <option value="percent">Persen (%)</option>
                                                    <option value="nominal">Nominal (Rp)</option>
                                                </select>
                                            </td>
                                            <td><input type="number" step="0.1" class="form-control form-control-sm" name="template[0][discount_value]" value="0" placeholder="0"></td>
                                        </tr>
                                        <tr>
                                            <td><input type="number" class="form-control form-control-sm" name="template[1][min_qty]" value="6"></td>
                                            <td><input type="number" class="form-control form-control-sm" name="template[1][max_qty]" value="11"></td>
                                            <td>
                                                <select class="form-select form-select-sm" name="template[1][discount_type]">
                                                    <option value="percent" selected>Persen (%)</option>
                                                    <option value="nominal">Nominal (Rp)</option>
                                                </select>
                                            </td>
                                            <td><input type="number" step="0.1" class="form-control form-control-sm" name="template[1][discount_value]" value="3" placeholder="3%"></td>
                                        </tr>
                                        <tr>
                                            <td><input type="number" class="form-control form-control-sm" name="template[2][min_qty]" value="12"></td>
                                            <td><input type="number" class="form-control form-control-sm" name="template[2][max_qty]" value="" placeholder="Ke atas"></td>
                                            <td>
                                                <select class="form-select form-select-sm" name="template[2][discount_type]">
                                                    <option value="percent" selected>Persen (%)</option>
                                                    <option value="nominal">Nominal (Rp)</option>
                                                </select>
                                            </td>
                                            <td><input type="number" step="0.1" class="form-control form-control-sm" name="template[2][discount_value]" value="6" placeholder="6%"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary fw-bold"><i class="fas fa-check me-1"></i> Terapkan Harga Massal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Copy Pricing Modal -->
    <div class="modal fade" id="copyPricingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-secondary text-white">
                    <h5 class="modal-title"><i class="fas fa-copy me-2"></i>Salin Aturan Harga Bertingkat</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="copyPricingForm" onsubmit="executeCopyPricing(event)">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Produk Sumber (Yang Memiliki Aturan) <span class="text-danger">*</span></label>
                            <select name="source_product_id" class="form-select" required>
                                <option value="">-- Pilih Produk Sumber --</option>
                                <?php foreach ($products as $p): ?>
                                    <?php if ((int)$p['total_rules'] > 0): ?>
                                        <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['nama']); ?> (<?php echo $p['total_rules']; ?> aturan)</option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Produk Tujuan (Yang Akan Menerima Aturan) <span class="text-danger">*</span></label>
                            <select name="target_product_id" class="form-select" required>
                                <option value="">-- Pilih Produk Tujuan --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['nama']); ?> (Rp <?php echo number_format($p['harga_jual'], 0, ',', '.'); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="fas fa-exclamation-triangle me-1"></i> Aturan harga bertingkat lama pada produk tujuan akan ditimpa dengan aturan produk sumber.
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary fw-bold"><i class="fas fa-clone me-1"></i> Salin Sekarang</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script>
        let currentProductId = <?php echo $selectedProductId; ?>;
        let currentLevelId = <?php echo !empty($levels) ? (int)$levels[0]['id'] : 0; ?>;
        let currentProductData = null;
        let currentLevels = <?php echo json_encode($levels); ?>;
        let currentTiers = [];

        document.addEventListener('DOMContentLoaded', function() {
            if (currentProductId > 0) {
                selectProduct(currentProductId);
            }
        });

        function filterProductsByCategory(catId) {
            window.location.href = 'smart_pricing.php?kategori_id=' + catId + '&product_id=' + currentProductId;
        }

        function filterProductCards() {
            const q = (document.getElementById('productSearchInput').value || '').toLowerCase().trim();
            const cards = document.querySelectorAll('.sp-product-card');
            cards.forEach(card => {
                const s = card.getAttribute('data-search') || '';
                if (!q || s.includes(q)) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        function showMobileProductList() {
            const listCol = document.getElementById('spProductSelectorCol');
            const editorCol = document.getElementById('spEditorCol');
            if (window.innerWidth < 768 && listCol && editorCol) {
                editorCol.classList.add('d-none', 'd-md-block');
                listCol.classList.remove('d-none');
                listCol.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function selectProduct(productId) {
            currentProductId = productId;
            document.querySelectorAll('.sp-product-card').forEach(c => c.classList.remove('selected'));
            const card = document.getElementById('prod-card-' + productId);
            if (card) card.classList.add('selected');

            if (window.innerWidth < 768) {
                const listCol = document.getElementById('spProductSelectorCol');
                const editorCol = document.getElementById('spEditorCol');
                if (listCol && editorCol) {
                    listCol.classList.add('d-none', 'd-md-block');
                    editorCol.classList.remove('d-none');
                }
            }

            loadProductTiers(productId);
        }

        function loadProductTiers(productId, satuanId = null) {
            let url = 'process_smart_pricing.php?action=get_tiers&product_id=' + productId;
            if (satuanId) url += '&satuan_id=' + satuanId;

            fetch(url)
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        alert(data.message || 'Gagal memuat aturan harga');
                        return;
                    }

                    currentProductData = data.product;
                    currentLevels = data.levels;
                    currentTiers = data.tiers;

                    // Update UI header
                    document.getElementById('dispProductCode').innerText = currentProductData.kode + (currentProductData.kode_bar ? ' • ' + currentProductData.kode_bar : '');
                    document.getElementById('dispProductName').innerText = currentProductData.nama;
                    document.getElementById('dispProductMeta').innerHTML = 
                        'Harga Jual Standar: <strong class="text-primary">Rp ' + formatRupiah(currentProductData.harga_jual_standar) + '</strong> / ' + currentProductData.nama_satuan + 
                        ' • Modal: <strong class="text-danger">Rp ' + formatRupiah(currentProductData.modal_per_satuan) + '</strong>' +
                        ' • Stok: <strong>' + currentProductData.stok + ' ' + currentProductData.nama_satuan + '</strong>';

                    renderLevelTabs(data.validations);
                    renderActiveLevelTiers(currentLevelId);
                    runSimulation();
                })
                .catch(err => {
                    console.error('Error loading tiers:', err);
                });
        }

        function renderLevelTabs(validations = {}) {
            const tabsContainer = document.getElementById('levelTabs');
            let html = '';

            currentLevels.forEach(lvl => {
                const isActive = lvl.id == currentLevelId;
                const lvlTiers = currentTiers.filter(t => t.level_id == lvl.id);
                const hasRules = lvlTiers.length > 0;
                const val = validations[lvl.id] || { valid: true, warnings: [] };
                let badgeWarning = '';

                if (val.warnings && val.warnings.length > 0) {
                    badgeWarning = ' <i class="fas fa-exclamation-triangle text-warning" title="' + escapeHtml(val.warnings.join(' ')) + '"></i>';
                }

                html += '<li class="nav-item">' +
                    '<button type="button" class="nav-link ' + (isActive ? 'active' : '') + '" onclick="switchLevelTab(' + lvl.id + ')">' +
                        lvl.nama + 
                        (hasRules ? ' <span class="badge ' + (isActive ? 'bg-light text-primary' : 'bg-primary') + ' ms-1">' + lvlTiers.length + '</span>' : '') +
                        badgeWarning +
                    '</button>' +
                '</li>';
            });

            tabsContainer.innerHTML = html;
        }

        function switchLevelTab(levelId) {
            currentLevelId = levelId;
            renderLevelTabs();
            renderActiveLevelTiers(levelId);
            runSimulation();
        }

        function renderActiveLevelTiers(levelId) {
            const level = currentLevels.find(l => l.id == levelId) || { nama: 'Level ' + levelId };
            document.getElementById('activeLevelTitle').innerText = 'Aturan Harga untuk Level ' + level.nama;

            const tbody = document.getElementById('tierRulesBody');
            const lvlTiers = currentTiers.filter(t => t.level_id == levelId);
            const alertsContainer = document.getElementById('tierValidationAlerts');
            alertsContainer.innerHTML = '';

            tbody.innerHTML = '';

            if (lvlTiers.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">' +
                    '<i class="fas fa-info-circle fa-2x mb-2 text-primary" style="opacity:0.4;"></i>' +
                    '<div>Belum ada aturan harga bertingkat untuk level <strong>' + level.nama + '</strong>.</div>' +
                    '<div class="small">Pelanggan level ini akan menggunakan <strong>Harga Jual Standar (Rp ' + formatRupiah(currentProductData.harga_jual_standar) + ')</strong>.</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addNewTierRow()"><i class="fas fa-plus me-1"></i> Buat Aturan Sekarang</button>' +
                '</td></tr>';
                return;
            }

            // Validasi overlap dan gap
            const modalPerSatuan = currentProductData ? currentProductData.modal_per_satuan : 0;
            for (let i = 0; i < lvlTiers.length; i++) {
                const t = lvlTiers[i];
                const min = parseInt(t.min_qty) || 1;
                const max = (t.max_qty !== null && t.max_qty !== '') ? parseInt(t.max_qty) : null;
                const price = parseFloat(t.harga_satuan) || 0;
                const catatan = t.catatan || '';

                addTierRowToDom(min, max, price, catatan, modalPerSatuan);
            }
        }

        function addNewTierRow() {
            const tbody = document.getElementById('tierRulesBody');
            // Jika sebelumnya baris kosong
            if (tbody.querySelector('td[colspan="5"]')) {
                tbody.innerHTML = '';
            }

            // Tentukan min default berdasarkan baris terakhir
            const rows = tbody.querySelectorAll('.tier-input-row');
            let nextMin = 1;
            if (rows.length > 0) {
                const lastRow = rows[rows.length - 1];
                const lastMaxInput = lastRow.querySelector('.input-tier-max');
                const lastMinInput = lastRow.querySelector('.input-tier-min');
                const lastMaxVal = parseInt(lastMaxInput.value);
                const lastMinVal = parseInt(lastMinInput.value);

                if (!isNaN(lastMaxVal) && lastMaxVal > 0) {
                    nextMin = lastMaxVal + 1;
                } else if (!isNaN(lastMinVal)) {
                    // Set baris sebelumnya ke min+4
                    lastMaxInput.value = lastMinVal + 4;
                    nextMin = lastMinVal + 5;
                }
            }

            const defaultPrice = currentProductData ? currentProductData.harga_jual_standar : 0;
            const modalPerSatuan = currentProductData ? currentProductData.modal_per_satuan : 0;
            addTierRowToDom(nextMin, '', defaultPrice, '', modalPerSatuan);
        }

        function addTierRowToDom(min, max, price, catatan, modalPerSatuan) {
            const tbody = document.getElementById('tierRulesBody');
            const row = document.createElement('tr');
            row.className = 'tier-input-row';

            const isBelowModal = price < modalPerSatuan;
            const warningDisplay = isBelowModal ? '' : 'display:none;';

            row.innerHTML = '<td data-label="Min Qty">' +
                '<input type="number" class="form-control form-control-sm input-tier-min fw-bold" value="' + min + '" min="1" required oninput="validateTableTiers()">' +
            '</td>' +
            '<td data-label="Max Qty">' +
                '<input type="number" class="form-control form-control-sm input-tier-max" value="' + (max !== null && max !== '' ? max : '') + '" min="1" placeholder="Ke atas (∞)" oninput="validateTableTiers()">' +
            '</td>' +
            '<td data-label="Harga">' +
                '<div class="input-group input-group-sm">' +
                    '<span class="input-group-text">Rp</span>' +
                    '<input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm input-tier-price text-end fw-bold" value="' + price + '" required oninput="checkPriceRowModal(this, ' + modalPerSatuan + ')">' +
                '</div>' +
                '<div class="sp-modal-warning" style="' + warningDisplay + '"><i class="fas fa-exclamation-triangle"></i> Harga di bawah modal (Rp ' + formatRupiah(modalPerSatuan) + ')</div>' +
            '</td>' +
            '<td data-label="Catatan">' +
                '<input type="text" class="form-control form-control-sm input-tier-note" value="' + escapeHtml(catatan) + '" placeholder="Catatan opsional">' +
            '</td>' +
            '<td data-label="Aksi" class="text-center">' +
                '<button type="button" class="btn btn-outline-danger btn-sm p-1" onclick="removeTierRow(this)" title="Hapus rentang ini"><i class="fas fa-trash-alt"></i></button>' +
            '</td>';

            tbody.appendChild(row);
            validateTableTiers();
        }

        function removeTierRow(btn) {
            const row = btn.closest('tr');
            row.remove();
            validateTableTiers();
            const tbody = document.getElementById('tierRulesBody');
            if (tbody.querySelectorAll('tr').length === 0) {
                renderActiveLevelTiers(currentLevelId);
            }
        }

        function checkPriceRowModal(input, modalPerSatuan) {
            const row = input.closest('tr');
            const val = window.POSRupiah ? window.POSRupiah.parse(input.value) : (parseFloat(input.value) || 0);
            const warningEl = row.querySelector('.sp-modal-warning');
            if (val < modalPerSatuan) {
                warningEl.style.display = 'flex';
            } else {
                warningEl.style.display = 'none';
            }
            runSimulation();
        }

        function validateTableTiers() {
            const rows = document.querySelectorAll('.tier-input-row');
            const alertsContainer = document.getElementById('tierValidationAlerts');
            alertsContainer.innerHTML = '';
            let prevMax = 0;
            let hasOverlap = false;
            let hasGap = false;

            for (let i = 0; i < rows.length; i++) {
                const min = parseInt(rows[i].querySelector('.input-tier-min').value) || 0;
                const maxVal = rows[i].querySelector('.input-tier-max').value;
                const max = maxVal !== '' ? parseInt(maxVal) : null;

                if (i > 0) {
                    const prevRow = rows[i - 1];
                    const prevMin = parseInt(prevRow.querySelector('.input-tier-min').value) || 0;
                    const prevMaxVal = prevRow.querySelector('.input-tier-max').value;
                    const pMax = prevMaxVal !== '' ? parseInt(prevMaxVal) : null;

                    if (pMax === null) {
                        hasOverlap = true;
                        alertsContainer.innerHTML += '<div class="sp-overlap-alert"><i class="fas fa-times-circle me-1"></i> Baris ' + (i+1) + ': Rentang kuantitas tumpang tindih. Baris sebelumnya tidak memiliki batas atas (≥ ' + prevMin + ').</div>';
                    } else if (min <= pMax) {
                        hasOverlap = true;
                        alertsContainer.innerHTML += '<div class="sp-overlap-alert"><i class="fas fa-times-circle me-1"></i> Baris ' + (i+1) + ': Kuantitas minimum (' + min + ') bertabrakan dengan rentang baris sebelumnya (' + prevMin + '–' + pMax + ').</div>';
                    } else if (min > pMax + 1) {
                        hasGap = true;
                        alertsContainer.innerHTML += '<div class="sp-gap-alert"><i class="fas fa-exclamation-triangle me-1"></i> Terdapat celah kuantitas ' + (pMax + 1) + ' sampai ' + (min - 1) + '. Pada rentang celah ini akan berlaku harga standar.</div>';
                    }
                }
            }
        }

        function saveCurrentLevelTiers() {
            const rows = document.querySelectorAll('.tier-input-row');
            const tiers = [];

            for (let i = 0; i < rows.length; i++) {
                const min = parseInt(rows[i].querySelector('.input-tier-min').value);
                const maxVal = rows[i].querySelector('.input-tier-max').value;
                const max = maxVal !== '' ? parseInt(maxVal) : null;
                const priceRaw = rows[i].querySelector('.input-tier-price').value;
                const price = window.POSRupiah ? window.POSRupiah.parse(priceRaw) : parseFloat(priceRaw);
                const note = rows[i].querySelector('.input-tier-note').value.trim();

                if (isNaN(min) || min < 1) {
                    alert('Baris ' + (i + 1) + ': Batas minimum kuantitas harus berupa bilangan bulat positif (>= 1).');
                    return;
                }
                if (max !== null && max < min) {
                    alert('Baris ' + (i + 1) + ': Batas maksimum (' + max + ') tidak boleh lebih kecil dari batas minimum (' + min + ').');
                    return;
                }
                if (isNaN(price) || price < 0) {
                    alert('Baris ' + (i + 1) + ': Harga satuan tidak boleh kosong atau negatif.');
                    return;
                }

                tiers.push({
                    min_qty: min,
                    max_qty: max,
                    harga_satuan: price,
                    catatan: note
                });
            }

            const btn = document.getElementById('btnSaveTiers');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';

            const payload = new URLSearchParams();
            payload.append('action', 'save_level_tiers');
            payload.append('product_id', currentProductId);
            payload.append('level_id', currentLevelId);
            payload.append('tiers', JSON.stringify(tiers));

            fetch('process_smart_pricing.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString()
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan Perubahan Aturan';

                if (data.success) {
                    alert(data.message);
                    loadProductTiers(currentProductId);
                } else {
                    alert('Gagal menyimpan: ' + data.message);
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan Perubahan Aturan';
                alert('Terjadi kesalahan jaringan: ' + err.message);
            });
        }

        function runSimulation() {
            if (!currentProductData) return;

            const lvlId = parseInt(document.getElementById('simLevelSelect').value) || currentLevelId;
            const qty = parseFloat(document.getElementById('simQtyInput').value) || 1;

            const apiBase = (window.POS_BASE_URL || '').replace(/\/$/, '');
            const url = apiBase + '/api/get_smart_price.php?product_id=' + currentProductId + '&level_id=' + lvlId + '&quantity=' + qty;
            fetch(url)
                .then(res => res.json())
                .then(res => {
                    if (res.success) {
                        document.getElementById('simResultPrice').innerText = 'Rp ' + formatRupiah(res.harga_satuan) + ' / unit';
                        const tierBadge = document.getElementById('simResultTier');
                        if (res.is_tiered) {
                            tierBadge.className = 'badge bg-success';
                            tierBadge.innerText = 'Tier ' + res.tier_min_qty + (res.tier_max_qty ? '–' + res.tier_max_qty : '+');
                        } else {
                            tierBadge.className = 'badge bg-secondary';
                            tierBadge.innerText = 'Harga Standar';
                        }
                        document.getElementById('simExplanationText').innerHTML = 
                            '<i class="fas fa-info-circle me-1 text-primary"></i> ' + escapeHtml(res.explanation) + 
                            ' • Subtotal: <strong>Rp ' + formatRupiah(res.subtotal) + '</strong>' +
                            (res.savings > 0 ? ' (Hemat <strong class="text-success">Rp ' + formatRupiah(res.savings) + '</strong>)' : '');
                    }
                })
                .catch(err => console.error(err));
        }

        function toggleBulkTargetInput(val) {
            document.getElementById('bulkCategoryWrapper').style.display = (val === 'category') ? 'block' : 'none';
        }

        function executeBulkPricing(e) {
            e.preventDefault();
            const form = document.getElementById('bulkPricingForm');
            const formData = new FormData(form);
            formData.append('action', 'bulk_pricing');

            fetch('process_smart_pricing.php', {
                method: 'POST',
                body: new URLSearchParams(formData)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Gagal: ' + data.message);
                }
            })
            .catch(err => alert('Error: ' + err.message));
        }

        function executeCopyPricing(e) {
            e.preventDefault();
            const form = document.getElementById('copyPricingForm');
            const formData = new FormData(form);
            formData.append('action', 'copy_tiers');

            fetch('process_smart_pricing.php', {
                method: 'POST',
                body: new URLSearchParams(formData)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Gagal: ' + data.message);
                }
            })
            .catch(err => alert('Error: ' + err.message));
        }

        function formatRupiah(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(num || 0);
        }

        function escapeHtml(text) {
            if (!text) return '';
            return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        }
    </script>
</body>
</html>
