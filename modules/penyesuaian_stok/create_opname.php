<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/layout_helper.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . getAppBasePath() . "/auth/login.php");
    exit;
}

enforceMenuAccess($conn, 'stock_adjustment');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager') {
    header("Location: " . getAppBasePath() . "/index.php");
    exit;
}

// Check dan create tabel jika belum ada
$checkTable = $conn->query("SHOW TABLES LIKE 'stok_opname'");
if ($checkTable->num_rows == 0) {
    $migrateSQL = file_get_contents(__DIR__ . '/../../database/migration_stok_opname.sql');
    $statements = array_filter(array_map('trim', explode(';', $migrateSQL)));
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            try {
                $conn->multi_query($stmt);
                while ($conn->next_result()) {}
            } catch (Exception $e) {
                error_log("Migration error: " . $e->getMessage());
            }
        }
    }
}

// Get all products for active store
$sql_produk = "SELECT id, nama, kode, kode_bar, stok, satuan_default FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama";
$result_produk = $conn->query($sql_produk);
$produk_list = [];
while ($row = $result_produk->fetch_assoc()) {
    $produk_list[] = $row;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Buat Stok Opname - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=20261214" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        @media (max-width: 1024px) { .main-content { margin-left: 0; } }
        .product-list { max-height: 400px; overflow-y: auto; }
        .product-item { padding: 8px; cursor: pointer; border-bottom: 1px solid #eee; transition: background-color 0.2s; }
        .product-item:hover { background-color: #f5f5f5; }
        .product-item.item-highlight { background-color: #d1e7dd !important; }
        .product-item input[type="checkbox"] { margin-right: 10px; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-lg mt-4">
            <div class="row">
                <div class="col-lg-8">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <button class="menu-toggle" id="menuToggle" type="button" aria-label="Buka Menu">
                            <i class="fas fa-bars"></i>
                        </button>
                        <h2 class="mb-0"><i class="fas fa-plus-circle text-success"></i> Buat Stok Opname Baru</h2>
                    </div>
                    <p class="text-muted mb-4">Mulai proses penghitungan stok fisik</p>

                    <div class="card">
                        <div class="card-body">
                            <form id="createOpnameForm">
                                <div class="mb-3">
                                    <label class="form-label">Tanggal Opname</label>
                                    <input type="date" name="tanggal_opname" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                                    <small class="text-muted">Tanggal dilakukannya penghitungan stok fisik</small>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Keterangan</label>
                                    <textarea name="keterangan" class="form-control" rows="3" placeholder="Catatan atau alasan pelaksanaan opname"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Pilih Produk untuk Opname</label>
                                    <div class="input-group mb-2">
                                        <button class="btn btn-outline-success" type="button" id="btnScanCreateOpname" title="Scan Barcode Produk">
                                            <i class="fas fa-camera"></i>
                                        </button>
                                        <input type="text" class="form-control" id="searchProduk" placeholder="Cari nama, kode, atau scan barcode...">
                                        <button class="btn btn-outline-secondary" type="button" onclick="selectAllProducts()">
                                            <i class="fas fa-check-square"></i> Pilih Semua
                                        </button>
                                    </div>

                                    <div class="product-list border rounded p-2">
                                        <?php foreach ($produk_list as $produk): ?>
                                            <label class="product-item mobile-opname-product-option" 
                                                 data-produk-id="<?php echo $produk['id']; ?>" 
                                                 data-produk-nama="<?php echo htmlspecialchars(strtolower($produk['nama'])); ?>"
                                                 data-produk-kode="<?php echo htmlspecialchars(strtolower($produk['kode'] ?? '')); ?>"
                                                 data-produk-barcode="<?php echo htmlspecialchars($produk['kode_bar'] ?? ''); ?>">
                                                <input type="checkbox" class="produk-checkbox" value="<?php echo $produk['id']; ?>" name="produk_ids[]">
                                                <div class="flex-grow-1" style="min-width:0;">
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($produk['nama']); ?></div>
                                                    <?php if (!empty($produk['kode_bar'])): ?>
                                                        <span class="badge bg-light text-dark border mt-1"><i class="fas fa-barcode"></i> <?php echo htmlspecialchars($produk['kode_bar']); ?></span>
                                                    <?php endif; ?>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($produk['kode']); ?> - Stok: <?php echo rtrim(rtrim(number_format((float)$produk['stok'], 3, '.', ''), '0'), '.'); ?></small>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <small class="text-muted d-block mt-2">
                                        <span id="selectedCount">0</span> produk dipilih
                                    </small>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-arrow-right"></i> Lanjutkan ke Input Stok
                                    </button>
                                    <a href="penyesuaian_stok.php" class="btn btn-secondary">
                                        <i class="fas fa-times"></i> Batal
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card bg-light">
                        <div class="card-body">
                            <h5 class="card-title"><i class="fas fa-lightbulb text-warning"></i> Panduan</h5>
                            <p><strong>Stok Opname</strong> adalah proses penghitungan stok fisik produk untuk memverifikasi kesesuaian dengan data sistem.</p>
                            
                            <h6>Alur Proses:</h6>
                            <ol class="small">
                                <li>Buat session opname baru</li>
                                <li>Pilih produk yang akan dihitung</li>
                                <li>Input stok fisik hasil penghitungan</li>
                                <li>Sistem akan menghitung selisih</li>
                                <li>Review dan setujui penyesuaian</li>
                                <li>Terapkan ke data stok sistem</li>
                            </ol>

                            <hr>

                            <h6>Tips:</h6>
                            <ul class="small">
                                <li>Pilih lokasi penyimpanan yang sama</li>
                                <li>Gunakan barcode untuk mempercepat input</li>
                                <li>Verifikasi ulang sebelum approve</li>
                                <li>Catat keterangan untuk discrepancy</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <script>
        // Search filter
        function filterProducts(query) {
            query = (query || '').toLowerCase().trim();
            document.querySelectorAll('.product-item').forEach(item => {
                const nama = (item.getAttribute('data-produk-nama') || '').toLowerCase();
                const kode = (item.getAttribute('data-produk-kode') || '').toLowerCase();
                const barcode = (item.getAttribute('data-produk-barcode') || '').toLowerCase();
                item.style.display = (!query || nama.includes(query) || kode.includes(query) || barcode.includes(query)) ? '' : 'none';
            });
        }

        const inputSearch = document.getElementById('searchProduk');
        if (inputSearch) {
            inputSearch.addEventListener('input', function() {
                filterProducts(this.value);
            });
        }

        // Camera Barcode Scanner
        const btnScan = document.getElementById('btnScanCreateOpname');
        if (btnScan) {
            btnScan.addEventListener('click', function(e) {
                e.preventDefault();
                const scanOptions = {
                    title: 'Scan Barcode Produk',
                    allowModeSwitch: true,
                    restoreFocusTo: '#searchProduk',
                    onScan: function(decodedText, _res, meta) {
                        const code = decodedText.toLowerCase().trim();
                        let matchedItem = null;
                        document.querySelectorAll('.product-item').forEach(item => {
                            const barcode = (item.getAttribute('data-produk-barcode') || '').toLowerCase();
                            const pCode = (item.getAttribute('data-produk-kode') || '').toLowerCase();
                            if (barcode === code || pCode === code) {
                                matchedItem = item;
                            }
                        });

                        if (matchedItem) {
                            if (inputSearch) inputSearch.value = '';
                            filterProducts('');
                            const cb = matchedItem.querySelector('.produk-checkbox');
                            if (cb) cb.checked = true;
                            updateSelectedCount();
                            matchedItem.style.display = '';
                            matchedItem.classList.add('item-highlight');
                            const scrollTarget = () => matchedItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (meta && meta.mode === 'single' && typeof meta.runAfterClose === 'function') meta.runAfterClose(scrollTarget);
                            else scrollTarget();
                            setTimeout(() => matchedItem.classList.remove('item-highlight'), 2000);
                        } else {
                            if (inputSearch) inputSearch.value = decodedText;
                            filterProducts(code);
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

        // Select all
        function selectAllProducts() {
            document.querySelectorAll('.produk-checkbox').forEach(cb => {
                cb.checked = true;
            });
            updateSelectedCount();
        }

        // Update count
        document.querySelectorAll('.produk-checkbox').forEach(cb => {
            cb.addEventListener('change', updateSelectedCount);
        });

        function updateSelectedCount() {
            const count = document.querySelectorAll('.produk-checkbox:checked').length;
            document.getElementById('selectedCount').textContent = count;
        }

        // Submit form
        document.getElementById('createOpnameForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const checkedBoxes = document.querySelectorAll('.produk-checkbox:checked');
            if (checkedBoxes.length === 0) {
                alert('Pilih minimal 1 produk!');
                return;
            }

            const selectedIds = Array.from(checkedBoxes).map(cb => parseInt(cb.value, 10)).filter(id => id > 0);
            const formData = new FormData(this);
            // Kirim sebagai 1 field JSON agar tidak terpotong batas max_input_vars PHP saat memilih ribuan produk
            formData.delete('produk_ids[]');
            formData.set('action', 'create');
            formData.set('produk_ids_json', JSON.stringify(selectedIds));

            const submitBtn = this.querySelector('button[type="submit"]');
            const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan (' + selectedIds.length + ' produk)...';
            }

            fetch('process_opname.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.href = 'detail_opname.php?id=' + data.opname_id;
                } else {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = origBtnHtml;
                    }
                    alert('Error: ' + (data.message || 'Gagal membuat opname'));
                }
            })
            .catch(error => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origBtnHtml;
                }
                console.error('Error:', error);
                alert('Error: ' + error.message);
            });
        });
    </script>
</body>
</html>
