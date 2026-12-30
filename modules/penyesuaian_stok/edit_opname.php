<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

require_once __DIR__ . '/../../helpers/layout_helper.php';

// Define BASE_URL dynamically if not already defined
if (!defined('BASE_URL')) {
    define('BASE_URL', getAppBasePath() . '/');
}

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

// Enforce menu access
enforceMenuAccess($conn, 'stock_adjustment');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Check if user has admin or manager role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager')) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$opname_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($opname_id <= 0) {
    header("Location: " . BASE_URL . "modules/penyesuaian_stok/penyesuaian_stok.php");
    exit;
}

// Get opname header
$opname_sql = "SELECT * FROM stok_opname WHERE id = ? AND tenant_id = ? AND store_id = ?";
$opname_stmt = $conn->prepare($opname_sql);
$opname_stmt->bind_param("iii", $opname_id, $tenantId, $storeId);
$opname_stmt->execute();
$opname_result = $opname_stmt->get_result();
$opname = $opname_result->fetch_assoc();

if (!$opname) {
    header("Location: " . BASE_URL . "modules/penyesuaian_stok/penyesuaian_stok.php");
    exit;
}

// Only allow editing of draft status
if ($opname['status'] !== 'draft') {
    $_SESSION['error'] = "Hanya opname dengan status draft yang dapat diedit";
    header("Location: " . BASE_URL . "modules/penyesuaian_stok/detail_opname.php?id=" . $opname_id);
    exit;
}

// Get opname details with product info
$detail_sql = "SELECT sod.id, sod.opname_id, sod.produk_id, sod.stok_sistem, sod.stok_fisik, 
                      sod.selisih, sod.keterangan, p.nama as produk_nama, p.kode as produk_kode
               FROM stok_opname_detail sod
               LEFT JOIN produk p ON sod.produk_id = p.id
               WHERE sod.opname_id = ?
               ORDER BY p.nama ASC";
$detail_stmt = $conn->prepare($detail_sql);
$detail_stmt->bind_param("i", $opname_id);
$detail_stmt->execute();
$detail_result = $detail_stmt->get_result();
$opname_details = [];
while ($row = $detail_result->fetch_assoc()) {
    $opname_details[] = $row;
}

// Get all products for selection in active store
$products_sql = "SELECT id, kode, kode_bar, nama, stok FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama ASC";
$products_result = $conn->query($products_sql);
$all_products = [];
while ($row = $products_result->fetch_assoc()) {
    $all_products[$row['id']] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit Stok Opname - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="<?php echo BASE_URL; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/common.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/barcode-scanner.css?v=20261214" rel="stylesheet">
    <style>
        .product-item {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 12px;
            background-color: #f8f9fa;
        }
        .product-item.selected {
            border-color: #198754;
            background-color: #d1e7dd;
        }
        .remove-product-btn {
            opacity: 0;
            transition: opacity 0.2s;
        }
        .product-item:hover .remove-product-btn {
            opacity: 1;
        }
        @media (max-width: 1024px), (hover: none) {
            .remove-product-btn {
                opacity: 1 !important;
                min-width: 40px;
                min-height: 40px;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../templates/sidebar.php'; ?>
            
            <!-- Main Content -->
            <main class="main-content">
                <div class="page-header">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <h1 class="page-title mb-0">
                                    <i class="fas fa-edit"></i> Edit Stok Opname
                                </h1>
                                <p class="text-muted mb-0">Edit data stok opname dengan status draft</p>
                            </div>
                        </div>
                        <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/penyesuaian_stok.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Kembali
                        </a>
                    </div>
                </div>

                <!-- Edit Form -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card mb-4">
                            <div class="card-header bg-light">
                                <h6 class="mb-0">Informasi Opname</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Nomor Opname</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($opname['nomor_opname']); ?>" disabled>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Status</label>
                                            <input type="text" class="form-control" value="<?php echo ucfirst($opname['status']); ?>" disabled>
                                        </div>
                                    </div>
                                </div>

                                <form id="editOpnameForm">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Tanggal Opname <span class="text-danger">*</span></label>
                                                <input type="datetime-local" id="tanggal_opname" class="form-control" 
                                                       value="<?php echo date('Y-m-d\TH:i', strtotime($opname['tanggal_opname'])); ?>" required>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Keterangan</label>
                                        <textarea id="keterangan" class="form-control" rows="3" placeholder="Catatan atau deskripsi opname"><?php echo htmlspecialchars($opname['keterangan'] ?? ''); ?></textarea>
                                    </div>

                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Simpan Perubahan
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Product List -->
                        <div class="card">
                            <div class="card-header bg-light">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0">Daftar Produk (<?php echo count($opname_details); ?>)</h6>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                                        <i class="fas fa-plus"></i> Tambah Produk
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div id="productList">
                                    <?php foreach ($opname_details as $detail): ?>
                                    <div class="product-item selected" data-product-id="<?php echo $detail['produk_id']; ?>">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div class="flex-grow-1">
                                                <h6 class="mb-1"><?php echo htmlspecialchars($detail['produk_nama']); ?></h6>
                                                <small class="text-muted d-block">
                                                    Kode: <?php echo htmlspecialchars($detail['produk_kode']); ?>
                                                </small>
                                                <small class="text-muted d-block">
                                                    Stok Sistem: <?php echo rtrim(rtrim(number_format((float)$detail['stok_sistem'], 3, '.', ''), '0'), '.'); ?>
                                                </small>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-danger remove-product-btn" 
                                                    onclick="removeProduct(<?php echo $detail['produk_id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (empty($opname_details)): ?>
                                <div class="alert alert-info" role="alert">
                                    <i class="fas fa-info-circle"></i> Belum ada produk yang dipilih. Tambahkan produk untuk opname ini.
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Summary -->
                    <div class="col-lg-4">
                        <div class="card sticky-top" style="top: 20px;">
                            <div class="card-header bg-light">
                                <h6 class="mb-0">Ringkasan</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Total Produk</span>
                                        <strong id="totalProduk"><?php echo count($opname_details); ?></strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-3">
                                        <span>Dibuat Oleh</span>
                                        <strong><?php echo htmlspecialchars($opname['dibuat_oleh'] ?? 'System'); ?></strong>
                                    </div>
                                    <hr>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar"></i> 
                                        <?php echo date('d/m/Y H:i', strtotime($opname['tanggal_dibuat'])); ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Produk ke Opname</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Cari Produk</label>
                        <div class="input-group">
                            <button class="btn btn-outline-success" type="button" id="btnScanEditOpname" title="Scan Barcode Produk">
                                <i class="fas fa-camera"></i>
                            </button>
                            <input type="text" id="productSearch" class="form-control" placeholder="Nama, kode, atau barcode produk..." autocomplete="off">
                        </div>
                    </div>
                    <div id="productSelectList" style="max-height: 400px; overflow-y: auto;">
                        <!-- Loaded via JavaScript -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo BASE_URL; ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/common.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/barcode-scanner.js?v=20261214"></script>
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
        const OPNAME_ID = <?php echo $opname_id; ?>;
        const existingProducts = <?php echo json_encode(array_column($opname_details, 'produk_id')); ?>;
        const allProducts = <?php echo json_encode($all_products); ?>;

        // Handle form submission
        document.getElementById('editOpnameForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const tanggalOpname = document.getElementById('tanggal_opname').value;
            const keterangan = document.getElementById('keterangan').value;

            try {
                const response = await fetch(BASE_URL + 'modules/penyesuaian_stok/process_opname.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        action: 'update',
                        opname_id: OPNAME_ID,
                        tanggal_opname: tanggalOpname,
                        keterangan: keterangan
                    })
                });

                const data = await response.json();
                if (data.success) {
                    alert('Perubahan berhasil disimpan');
                    window.location.href = BASE_URL + 'modules/penyesuaian_stok/detail_opname.php?id=' + OPNAME_ID;
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan perubahan'));
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan: ' + error.message);
            }
        });

        // Load product list on modal open
        document.getElementById('addProductModal').addEventListener('show.bs.modal', function() {
            renderProductSelectList();
        });

        // Product search
        document.getElementById('productSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            document.querySelectorAll('#productSelectList .product-checkbox-item').forEach(item => {
                const productName = (item.dataset.productName || '').toLowerCase();
                const productKode = (item.dataset.productKode || '').toLowerCase();
                const productBarcode = (item.dataset.productBarcode || '').toLowerCase();
                const matches = !searchTerm || productName.includes(searchTerm) || productKode.includes(searchTerm) || productBarcode.includes(searchTerm);
                item.style.display = matches ? 'block' : 'none';
            });
        });

        // Camera scanner for edit opname
        const btnScanEdit = document.getElementById('btnScanEditOpname');
        if (btnScanEdit) {
            btnScanEdit.addEventListener('click', function(e) {
                e.preventDefault();
                const scanOptions = {
                    title: 'Scan Barcode Produk Tambahan',
                    allowModeSwitch: true,
                    restoreFocusTo: '#productSearch',
                    onScan: function(decodedText, _res, meta) {
                        const code = decodedText.toLowerCase().trim();
                        let foundItem = null;
                        document.querySelectorAll('#productSelectList .product-checkbox-item').forEach(item => {
                            const bc = (item.dataset.productBarcode || '').toLowerCase();
                            const kd = (item.dataset.productKode || '').toLowerCase();
                            if (bc === code || kd === code) {
                                foundItem = item;
                            }
                        });

                        if (foundItem) {
                            const input = document.getElementById('productSearch');
                            if (input && input.value) {
                                input.value = '';
                                input.dispatchEvent(new Event('input'));
                            }
                            const cb = foundItem.querySelector('.product-checkbox');
                            if (cb && !cb.checked) {
                                cb.checked = true;
                                updateProductSelection(cb);
                            }
                            foundItem.style.display = 'block';
                            const scrollTarget = () => foundItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (meta && meta.mode === 'single' && typeof meta.runAfterClose === 'function') meta.runAfterClose(scrollTarget);
                            else scrollTarget();
                        } else {
                            const input = document.getElementById('productSearch');
                            if (input) {
                                input.value = decodedText;
                                input.dispatchEvent(new Event('input'));
                            }
                        }
                    }
                };

                if (typeof window.openCameraBarcodeScanner === 'function') {
                    window.openCameraBarcodeScanner(scanOptions);
                } else if (typeof BarcodeScannerModule !== 'undefined') {
                    BarcodeScannerModule.open(scanOptions);
                }
            });
        }

        function renderProductSelectList() {
            const container = document.getElementById('productSelectList');
            container.innerHTML = '';
            
            Object.values(allProducts).forEach(product => {
                const isSelected = existingProducts.includes(product.id);
                const div = document.createElement('div');
                div.className = 'form-check product-checkbox-item';
                div.dataset.productName = product.nama;
                div.dataset.productKode = product.kode;
                div.dataset.productBarcode = product.kode_bar || '';
                
                div.innerHTML = `
                    <div class="d-flex align-items-center p-2 border-bottom">
                        <input type="checkbox" class="form-check-input product-checkbox" 
                               id="prod_${product.id}" value="${product.id}" 
                               ${isSelected ? 'checked' : ''} onchange="updateProductSelection(this)">
                        <label class="form-check-label flex-grow-1 mb-0 ms-2" for="prod_${product.id}">
                            <strong>${escapeHtml(product.nama)}</strong>
                            ${product.kode_bar ? `<span class="badge bg-light text-dark border ms-1"><i class="fas fa-barcode"></i> ${escapeHtml(product.kode_bar)}</span>` : ''}
                            <small class="text-muted d-block">${escapeHtml(product.kode)} | Stok: ${product.stok}</small>
                        </label>
                    </div>
                `;
                container.appendChild(div);
            });
        }

        function updateProductSelection(checkbox) {
            const productId = parseInt(checkbox.value);
            const isChecked = checkbox.checked;
            const productList = document.getElementById('productList');
            
            if (isChecked) {
                if (!existingProducts.includes(productId)) {
                    existingProducts.push(productId);
                    addProductToList(productId);
                }
            } else {
                existingProducts.splice(existingProducts.indexOf(productId), 1);
                removeProductFromDOM(productId);
            }
            
            updateTotalCount();
        }

        function addProductToList(productId) {
            const product = allProducts[productId];
            const productList = document.getElementById('productList');
            
            const div = document.createElement('div');
            div.className = 'product-item selected';
            div.dataset.productId = productId;
            div.innerHTML = `
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <h6 class="mb-1">${escapeHtml(product.nama)}</h6>
                        <small class="text-muted d-block">Kode: ${escapeHtml(product.kode)}</small>
                        <small class="text-muted d-block">Stok Sistem: ${product.stok}</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger remove-product-btn" 
                            onclick="removeProduct(${productId})">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            `;
            productList.appendChild(div);
        }

        function removeProductFromDOM(productId) {
            const item = document.querySelector(`[data-product-id="${productId}"]`);
            if (item) {
                item.remove();
            }
        }

        function removeProduct(productId) {
            const cb = document.getElementById(`prod_${productId}`);
            if (cb) {
                cb.checked = false;
                updateProductSelection(cb);
            } else {
                const idx = existingProducts.indexOf(parseInt(productId));
                if (idx !== -1) existingProducts.splice(idx, 1);
                removeProductFromDOM(productId);
                updateTotalCount();
            }
        }

        function updateTotalCount() {
            document.getElementById('totalProduk').textContent = existingProducts.length;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    </script>
</body>
</html>

<?php $conn->close(); ?>
