<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/csrf_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'po_barang'
enforceMenuAccess($conn, 'po_barang');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$po_id = intval($_GET['id'] ?? 0);
if (!$po_id) {
    header("Location: po_barang.php");
    exit;
}

// Get PO data (scoped to active store)
$query = "SELECT * FROM po_barang WHERE id = ? AND tenant_id = ? AND store_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $po_id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();
$po = $result->fetch_assoc();

if (!$po || $po['status'] !== 'Draft') {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Hanya PO Draft yang dapat diedit'];
    header("Location: po_barang.php");
    exit;
}

// Get PO detail items
$detail_query = "SELECT pd.*, 
                        COALESCE(pd.nama_produk, p.nama) as nama_produk,
                        p.kode as kode_produk,
                        pd.satuan as satuan_display
                 FROM po_barang_detail pd 
                 JOIN produk p ON pd.produk_id = p.id AND p.tenant_id = pd.tenant_id AND p.store_id = pd.store_id
                 WHERE pd.po_id = ? AND pd.tenant_id = ? AND pd.store_id = ?
                 ORDER BY pd.id";
$detail_stmt = $conn->prepare($detail_query);
$detail_stmt->bind_param("iii", $po_id, $tenantId, $storeId);
$detail_stmt->execute();
$detail_result = $detail_stmt->get_result();
$detail_items = [];
while ($row = $detail_result->fetch_assoc()) {
    $detail_items[] = $row;
}

// Get suppliers for active store
$supplier_query = "SELECT id, nama FROM pemasok WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama";
$suppliers = [];
$supplier_result = $conn->query($supplier_query);
while ($row = $supplier_result->fetch_assoc()) {
    $suppliers[] = $row;
}

$storeSettings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko = !empty($storeSettings['nama_toko']) ? $storeSettings['nama_toko'] : 'Toko';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit PO - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <style>
        .po-form-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        @media (max-width: 767.98px) {
            .po-form-section {
                padding: 12px;
            }
            .po-items-header {
                display: none !important;
            }
            .po-items-body {
                max-height: none;
            }
            .po-item-row .row > div {
                flex-direction: column;
                align-items: stretch;
            }
            .po-item-row .mobile-field-label {
                display: block;
                font-size: 0.75rem;
                font-weight: 600;
                color: #64748b;
                margin-bottom: 2px;
            }
        }
        .po-items-table {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            overflow: hidden;
            background: #fff;
            margin-bottom: 12px;
        }
        .po-items-header {
            background: #eef2ff;
            border-bottom: 1px solid #dee2e6;
            font-weight: 600;
            color: #374151;
            padding: 10px 12px;
            margin: 0;
            position: sticky;
            top: 0;
            z-index: 2;
        }
        .po-items-body {
            max-height: 320px;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 10px;
            background: #f8fafc;
        }
        .po-item-row {
            background: white;
            padding: 10px;
            margin-bottom: 8px;
            border: 1px solid #dbe2ea;
            border-radius: 6px;
        }
        .po-item-row:last-child {
            margin-bottom: 0;
        }
        .po-item-row .form-label {
            display: none;
        }
        .po-items-header > div,
        .po-item-row .row > div {
            display: flex;
            align-items: center;
        }
    </style>
</head>
<body>
    <?php include 'templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="top-navbar mb-3 sticky-top">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h3 class="h5 mb-0 text-truncate">Edit PO #<?php echo htmlspecialchars($po['nomor_po']); ?></h3>
            </div>
            <div class="top-info d-none d-md-flex align-items-center gap-2">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            </div>
        </nav>

        <div class="container-fluid px-2 px-md-4">
            <div class="alert alert-warning">
                <i class="fas fa-info-circle"></i> Anda sedang mengedit PO dalam status Draft. Ubah data sesuai kebutuhan dan klik Simpan.
            </div>

            <div class="card">
                <div class="card-body">
                    <form id="po-form" method="POST" action="process_po_barang.php">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="po_id" value="<?php echo $po_id; ?>">

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="supplier_id" class="form-label">Supplier <span class="text-danger">*</span></label>
                                <select class="form-select" id="supplier_id" name="supplier_id" required>
                                    <option value="">-- Pilih Supplier --</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                        <option value="<?php echo $supplier['id']; ?>" <?php echo $supplier['id'] == $po['supplier_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($supplier['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="tanggal_po" class="form-label">Tanggal PO <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="tanggal_po" name="tanggal_po" value="<?php echo date('Y-m-d', strtotime($po['tanggal_po'])); ?>" required>
                            </div>
                        </div>

                        <!-- Produk Items -->
                        <div class="po-form-section">
                            <h5 class="mb-3">Daftar Barang (<?php echo count($detail_items); ?> item)</h5>
                            <div class="po-items-table">
                                <div class="row g-2 po-items-header">
                                    <div class="col-md-3">Produk</div>
                                    <div class="col-md-2">Jumlah</div>
                                    <div class="col-md-1">Satuan</div>
                                    <div class="col-md-2">Harga Modal/kg</div>
                                    <div class="col-md-2">Harga/Unit</div>
                                    <div class="col-md-1">Subtotal</div>
                                    <div class="col-md-1 text-center">Aksi</div>
                                </div>
                                <div id="po-items-container" class="po-items-body">
                                    <?php foreach ($detail_items as $idx => $item): ?>
                                    <div class="po-item-row" data-item-id="<?php echo $item['id']; ?>">
                                        <div class="row g-2">
                                            <div class="col-md-3">
                                                <span class="mobile-field-label d-md-none">Produk</span>
                                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($item['nama_produk'] . ' (' . $item['kode_produk'] . ')'); ?>" readonly>
                                                <input type="hidden" name="produk_id[]" value="<?php echo $item['produk_id']; ?>">
                                            </div>
                                            <div class="col-md-2 col-6">
                                                <span class="mobile-field-label d-md-none">Jumlah</span>
                                                <input type="number" class="form-control item-jumlah" name="jumlah[]" value="<?php echo $item['jumlah']; ?>" step="0.01" required onchange="updateTotal()">
                                            </div>
                                            <div class="col-md-1 col-6">
                                                <span class="mobile-field-label d-md-none">Satuan</span>
                                                <input type="text" class="form-control" name="satuan[]" value="<?php echo htmlspecialchars($item['satuan_display'] ?? $item['satuan']); ?>" required style="font-size: 0.9rem;">
                                            </div>
                                            <div class="col-md-2 col-6">
                                                <span class="mobile-field-label d-md-none">Harga Modal/kg</span>
                                                <input type="text" class="form-control" readonly style="background: #f0f0f0; font-size: 0.9rem;">
                                            </div>
                                            <div class="col-md-2 col-6">
                                                <span class="mobile-field-label d-md-none">Harga/Unit</span>
                                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control item-harga" name="harga_satuan[]" value="<?php echo rtrim(rtrim(number_format((float)$item['harga_satuan'], 2, '.', ''), '0'), '.'); ?>" required onchange="updateTotal()">
                                            </div>
                                            <div class="col-md-1 col-9">
                                                <span class="mobile-field-label d-md-none">Subtotal</span>
                                                <input type="text" class="form-control item-subtotal" value="Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?>" readonly style="font-size: 0.9rem;">
                                            </div>
                                            <div class="col-md-1 col-3 text-center d-flex justify-content-end justify-content-md-center">
                                                <span class="mobile-field-label d-md-none">&nbsp;</span>
                                                <button type="button" class="btn btn-sm btn-danger w-100 w-md-auto" onclick="removeItem(this)" style="min-height: 38px;">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <?php if (empty($detail_items)): ?>
                            <div class="alert alert-info">Belum ada barang. Gunakan tombol Tambah Barang untuk menambahkan.</div>
                            <?php endif; ?>

                            <button type="button" class="btn btn-sm btn-info" id="add-item-btn" onclick="showProductModal()">
                                <i class="fas fa-plus"></i> Tambah Barang
                            </button>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="keterangan" class="form-label">Keterangan</label>
                                <textarea class="form-control" id="keterangan" name="keterangan" rows="3" placeholder="Catatan atau keterangan PO..."><?php echo htmlspecialchars($po['keterangan'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Total Harga</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="text" class="form-control" id="total_harga" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary" id="simpan-po-btn">
                                    <i class="fas fa-save"></i> Simpan Perubahan
                                </button>
                                <a href="po_barang.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Kembali
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Selection Modal -->
    <div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="productModalLabel">Pilih Produk</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <input type="text" class="form-control" id="product-search" placeholder="Cari produk...">
                    </div>
                    <div id="product-list" style="max-height: 400px; overflow-y: auto;"></div>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js"></script>
    <script>
        const productModal = new bootstrap.Modal(document.getElementById('productModal'));
        let existingProducts = new Set([<?php echo implode(',', array_column($detail_items, 'produk_id')); ?>]);

        function updateTotal() {
            let total = 0;
            document.querySelectorAll('.po-item-row').forEach(row => {
                const jumlah = parseFloat(row.querySelector('.item-jumlah').value) || 0;
                const rawHarga = row.querySelector('.item-harga').value;
                const harga = window.POSRupiah ? window.POSRupiah.parse(rawHarga) : (parseFloat(rawHarga) || 0);
                const subtotal = jumlah * harga;
                row.querySelector('.item-subtotal').value = 'Rp ' + new Intl.NumberFormat('id-ID').format(subtotal);
                total += subtotal;
            });
            document.getElementById('total_harga').value = new Intl.NumberFormat('id-ID').format(total);
        }

        function removeItem(btn) {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            ask('Hapus barang ini?', {
                title: 'Konfirmasi Hapus',
                confirmText: 'Ya, Hapus',
                tone: 'danger'
            }).then((confirmed) => {
                if (!confirmed) return;
                btn.closest('.po-item-row').remove();
                updateTotal();
            });
        }

        function showProductModal() {
            loadProducts();
            productModal.show();
        }

        function loadProducts() {
            fetch('api/get_produk_list.php')
                .then(response => response.json())
                .then(data => {
                    const container = document.getElementById('product-list');
                    container.innerHTML = data.map(p => 
                        `<div class="p-2 border-bottom" style="cursor: pointer; ${existingProducts.has(p.id) ? 'opacity: 0.5;' : ''}">
                            <strong>${p.nama}</strong> (${p.kode})<br>
                            <small>Stok: ${p.stok}, Harga Modal: Rp ${new Intl.NumberFormat('id-ID').format(p.harga_modal || 0)}</small>
                            <button type="button" class="btn btn-sm btn-primary float-end" ${existingProducts.has(p.id) ? 'disabled' : ''} onclick="selectProduct(${p.id}, '${p.nama}', '${p.kode}', ${p.harga_modal || 0})">
                                Pilih
                            </button>
                        </div>`
                    ).join('');
                })
                .catch(error => console.error('Error:', error));
        }

        function selectProduct(id, nama, kode, hargaModal) {
            const container = document.getElementById('po-items-container');
            const itemHtml = `
                <div class="po-item-row" data-product-id="${id}">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <span class="mobile-field-label d-md-none">Produk</span>
                            <input type="text" class="form-control" value="${nama} (${kode})" readonly>
                            <input type="hidden" name="produk_id[]" value="${id}">
                        </div>
                        <div class="col-md-2 col-6">
                            <span class="mobile-field-label d-md-none">Jumlah</span>
                            <input type="number" class="form-control item-jumlah" name="jumlah[]" value="1" step="0.01" required onchange="updateTotal()">
                        </div>
                        <div class="col-md-1 col-6">
                            <span class="mobile-field-label d-md-none">Satuan</span>
                            <input type="text" class="form-control" name="satuan[]" value="unit" required style="font-size: 0.9rem;">
                        </div>
                        <div class="col-md-2 col-6">
                            <span class="mobile-field-label d-md-none">Harga Modal/kg</span>
                            <input type="text" class="form-control" value="Rp ${new Intl.NumberFormat('id-ID').format(hargaModal || 0)}" readonly style="background: #f0f0f0; font-size: 0.9rem;">
                        </div>
                        <div class="col-md-2 col-6">
                            <span class="mobile-field-label d-md-none">Harga/Unit</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control item-harga" name="harga_satuan[]" value="${Math.round(hargaModal || 0)}" required onchange="updateTotal()">
                        </div>
                        <div class="col-md-1 col-9">
                            <span class="mobile-field-label d-md-none">Subtotal</span>
                            <input type="text" class="form-control item-subtotal" value="Rp 0" readonly style="font-size: 0.9rem;">
                        </div>
                        <div class="col-md-1 col-3 text-center d-flex justify-content-end justify-content-md-center">
                            <span class="mobile-field-label d-md-none">&nbsp;</span>
                            <button type="button" class="btn btn-sm btn-danger w-100 w-md-auto" onclick="removeItem(this)" style="min-height: 38px;">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', itemHtml);
            existingProducts.add(id);
            productModal.hide();
            updateTotal();
        }

        document.getElementById('po-form').addEventListener('submit', function(e) {
            const items = document.querySelectorAll('.po-item-row');
            if (items.length === 0) {
                e.preventDefault();
                alert('Minimal harus ada 1 barang dalam PO');
                return false;
            }
        });

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', updateTotal);
    </script>
</body>
</html>
