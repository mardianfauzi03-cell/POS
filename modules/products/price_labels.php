<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';
enforceMenuAccess($conn, 'products');
enforceTenantFeature($conn, 'barcode', false);

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Load store settings (read-only)
$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$storeName = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';

// Categories for filter
$categories = [];
$resCat = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY nama ASC");
if ($resCat) {
    while ($c = $resCat->fetch_assoc()) {
        $categories[] = $c;
    }
}

// Active products (read-only)
$productsList = [];
$resProd = $conn->query("
    SELECT p.id, p.kode, p.kode_bar, p.nama, p.harga_jual, p.satuan_default, p.kategori_id, p.stok
    FROM produk p
    WHERE p.tenant_id = {$tenantId} AND p.store_id = {$storeId} AND COALESCE(p.is_active, 1) = 1
    ORDER BY p.nama ASC
");
if ($resProd) {
    while ($p = $resProd->fetch_assoc()) {
        $p['units'] = [];
        $productsList[(int)$p['id']] = $p;
    }
}

// Attach multisatuan pricing (read-only)
$resUnits = $conn->query("
    SELECT ps.produk_id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi) AS konversi, ps.harga_jual, ps.is_default
    FROM produk_satuan ps
    JOIN satuan s ON ps.satuan_id = s.id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
    WHERE ps.tenant_id = {$tenantId} AND ps.store_id = {$storeId}
    ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi) ASC, s.nama_satuan ASC
");
if ($resUnits) {
    while ($u = $resUnits->fetch_assoc()) {
        $pid = (int)$u['produk_id'];
        if (isset($productsList[$pid])) {
            $productsList[$pid]['units'][] = [
                'nama_satuan' => $u['nama_satuan'],
                'konversi' => (float)$u['konversi'],
                'harga_jual' => (float)($u['harga_jual'] ?? 0),
                'is_default' => (int)($u['is_default'] ?? 0)
            ];
        }
    }
}

$productsJson = array_values($productsList);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Cetak Label Harga - <?php echo htmlspecialchars($storeName); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=20261214" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=20261214" rel="stylesheet">
    <link href="../../assets/css/modules/products/price-labels.css?v=20261214" rel="stylesheet">
</head>
<body class="font-aria-readable">
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <div class="main-content" id="main-content">
        <nav class="top-navbar mb-3 sticky-top">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h3 class="h5 mb-0 text-truncate"><i class="fas fa-tags me-2 text-primary"></i>Cetak Label Harga</h3>
            </div>
            <div class="top-info d-none d-md-flex align-items-center gap-2">
                <a href="products.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Daftar Produk</a>
            </div>
        </nav>

        <div class="price-labels-shell">
            <div class="row g-3">
                <!-- Kolom Kiri / Atas: Cari & Daftar Terpilih -->
                <div class="col-lg-6">
                    <div class="pl-card">
                        <div class="pl-card-header">
                            <span><i class="fas fa-search me-2 text-primary"></i>1. Cari &amp; Pilih Produk</span>
                            <span class="badge bg-light text-dark border" id="plCatalogCount">0 produk</span>
                        </div>
                        <div class="pl-card-body">
                            <div class="row g-2 mb-2">
                                <div class="col-12 col-sm-7">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        <input type="text" class="form-control" id="plSearchInput" placeholder="Cari nama, kode, atau barcode..." autocomplete="off">
                                        <button type="button" class="btn btn-outline-primary" id="plBtnScanBarcode" title="Scan Barcode Kamera">
                                            <i class="fas fa-barcode"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-12 col-sm-5">
                                    <select class="form-select form-select-sm" id="plCategoryFilter">
                                        <option value="">Semua Kategori</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo (int)$cat['id']; ?>"><?php echo htmlspecialchars($cat['nama']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="d-flex justify-content-end mb-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="plBtnSelectFiltered">
                                    <i class="fas fa-check-double me-1"></i> Pilih Hasil Filter (Maks. 50)
                                </button>
                            </div>
                            <div class="pl-catalog-list" id="plCatalogList"></div>
                        </div>
                    </div>

                    <div class="pl-card">
                        <div class="pl-card-header">
                            <span><i class="fas fa-list-check me-2 text-success"></i>2. Daftar Cetak Label</span>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary" id="plTotalLabelsBadge">0 produk (0 label)</span>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" id="plBtnClearQueue" title="Kosongkan">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="pl-card-body" id="plSelectedList"></div>
                    </div>
                </div>

                <!-- Kolom Kanan / Bawah: Pengaturan Label & Preview 1:1 -->
                <div class="col-lg-6">
                    <div class="pl-card">
                        <div class="pl-card-header">
                            <span><i class="fas fa-sliders-h me-2 text-warning"></i>3. Ukuran &amp; Margin Label</span>
                        </div>
                        <div class="pl-card-body">
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <label class="form-label small fw-semibold mb-1">Preset Ukuran</label>
                                    <select class="form-select form-select-sm" id="plPresetSelect">
                                        <option value="small">Kecil (38 x 22 mm)</option>
                                        <option value="medium" selected>Sedang (50 x 30 mm)</option>
                                        <option value="large">Besar (70 x 40 mm + QR)</option>
                                        <option value="thermal58">Thermal Roll 58mm (52 x 32 mm)</option>
                                        <option value="custom">Custom (Atur Sendiri)</option>
                                    </select>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <label class="form-label small fw-semibold mb-1">Lebar (mm)</label>
                                    <input type="number" class="form-control form-control-sm" id="plWidthMm" min="25" max="120" step="1" value="50">
                                </div>
                                <div class="col-6 col-sm-3">
                                    <label class="form-label small fw-semibold mb-1">Tinggi (mm)</label>
                                    <input type="number" class="form-control form-control-sm" id="plHeightMm" min="15" max="90" step="1" value="30">
                                </div>
                                <div class="col-4 col-sm-3">
                                    <label class="form-label small mb-1">Kolom</label>
                                    <input type="number" class="form-control form-control-sm" id="plCols" min="1" max="6" value="2">
                                </div>
                                <div class="col-4 col-sm-3">
                                    <label class="form-label small mb-1">Jarak (mm)</label>
                                    <input type="number" class="form-control form-control-sm" id="plGapMm" min="0" max="20" step="0.5" value="3">
                                </div>
                                <div class="col-4 col-sm-6">
                                    <label class="form-label small mb-1">Skala Font</label>
                                    <input type="number" class="form-control form-control-sm" id="plFontScale" min="0.7" max="1.8" step="0.05" value="1">
                                </div>
                                <div class="col-3">
                                    <label class="form-label small mb-1">M. Atas</label>
                                    <input type="number" class="form-control form-control-sm" id="plMarginTop" min="0" max="20" step="0.5" value="2">
                                </div>
                                <div class="col-3">
                                    <label class="form-label small mb-1">M. Kanan</label>
                                    <input type="number" class="form-control form-control-sm" id="plMarginRight" min="0" max="20" step="0.5" value="2">
                                </div>
                                <div class="col-3">
                                    <label class="form-label small mb-1">M. Bawah</label>
                                    <input type="number" class="form-control form-control-sm" id="plMarginBottom" min="0" max="20" step="0.5" value="2">
                                </div>
                                <div class="col-3">
                                    <label class="form-label small mb-1">M. Kiri</label>
                                    <input type="number" class="form-control form-control-sm" id="plMarginLeft" min="0" max="20" step="0.5" value="2">
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-3 mt-2 pt-2 border-top small">
                                <label class="form-check-label d-flex align-items-center gap-1">
                                    <input type="checkbox" class="form-check-input mt-0" id="plShowStore" checked> Tampilkan Nama Toko
                                </label>
                                <label class="form-check-label d-flex align-items-center gap-1">
                                    <input type="checkbox" class="form-check-input mt-0" id="plShowQr"> Sertakan QR Code
                                </label>
                                <label class="form-check-label d-flex align-items-center gap-1">
                                    <input type="checkbox" class="form-check-input mt-0" id="plShowBorderPrint" checked> Garis Batas Cetak
                                </label>
                                <label class="form-check-label d-flex align-items-center gap-1">
                                    <input type="checkbox" class="form-check-input mt-0" id="plCutPerLabel"> Potong Tiap Label (Thermal)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="pl-card">
                        <div class="pl-card-header">
                            <span><i class="fas fa-eye me-2 text-info"></i>4. Preview 1:1 Hasil Cetak</span>
                            <small class="text-muted fw-normal">Sesuai ukuran mm</small>
                        </div>
                        <div class="pl-card-body p-2">
                            <div class="pl-preview-stage" id="plPreviewStage"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="pl-action-bar">
            <a href="products.php" class="btn btn-outline-secondary d-md-none"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
            <div class="d-flex flex-wrap gap-2 ms-auto w-100 w-md-auto justify-content-end">
                <button type="button" class="btn btn-outline-primary fw-semibold" id="plBtnPrintSheet">
                    <i class="fas fa-print me-1"></i> Cetak Label / PDF
                </button>
                <button type="button" class="btn btn-primary fw-bold" id="plBtnPrintThermal">
                    <i class="fas fa-bluetooth me-1"></i> Cetak Thermal / Bluetooth
                </button>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=20261214"></script>
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <script src="../../assets/js/barcode-svg-generator.js?v=20261214"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script>
        window.PRICE_LABEL_STORE_NAME = <?php echo json_encode($storeName); ?>;
        window.PRICE_LABEL_PRODUCTS = <?php echo json_encode($productsJson, JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="../../assets/js/modules/products/price-labels.js?v=20261214"></script>
</body>
</html>
