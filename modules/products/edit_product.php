<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'products'
enforceMenuAccess($conn, 'products');
require_once __DIR__ . '/../../helpers/price_calculator.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/expiry_helper.php';

$globalTax = getGlobalTaxSettings($conn);

$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Produk tidak ditemukan.'
    ];
    header('Location: products.php');
    exit;
}

ensureExpiryBatchSchema($conn);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['expiry_action'])) {
    $expAct = $_POST['expiry_action'];
    if ($expAct === 'add_batch') {
        $edDate = normalizeExpiryDate($_POST['expired_date'] ?? '');
        $edQty = (float)($_POST['qty_awal_base'] ?? 0);
        $edNote = trim((string)($_POST['catatan'] ?? ''));
        if ($edDate === null || $edQty <= 0) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Tanggal expiry dan jumlah batch harus valid.'];
        } else {
            addProductExpiryBatch($conn, $id, $edDate, $edQty, 'manual', 'MANUAL', $edNote);
            $_SESSION['alert'] = ['type' => 'success', 'message' => 'Batch kedaluwarsa berhasil ditambahkan.'];
        }
    } elseif ($expAct === 'delete_batch') {
        $bid = (int)($_POST['batch_id'] ?? 0);
        if ($bid > 0) {
            $delB = $conn->prepare("UPDATE produk_batch_expiry SET status = 'cancelled', qty_sisa_base = 0 WHERE id = ? AND produk_id = ? AND tenant_id = ? AND store_id = ?");
            if ($delB) {
                $delB->bind_param('iiii', $bid, $id, $tenantId, $storeId);
                $delB->execute();
                $delB->close();
                $_SESSION['alert'] = ['type' => 'success', 'message' => 'Batch kedaluwarsa dinonaktifkan.'];
            }
        }
    }
    header('Location: edit_product.php?id=' . $id);
    exit;
}

$stmt = $conn->prepare('SELECT * FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?');
$stmt->bind_param('iii', $id, $tenantId, $storeId);
$stmt->execute();
$result = $stmt->get_result();
$product = $result->fetch_assoc();
$stmt->close();

if (!$product) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Produk tidak ditemukan.'
    ];
    header('Location: products.php');
    exit;
}

$kategori = [];
$katRes = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY nama");
if ($katRes) {
    while ($row = $katRes->fetch_assoc()) {
        $kategori[] = $row;
    }
}

// Pastikan kolom konversi_override ada di table produk_satuan
$hasKonversiOverride = false;
try {
    $check_col = $conn->query("SHOW COLUMNS FROM produk_satuan LIKE 'konversi_override'");
    if ($check_col && $check_col->num_rows > 0) {
        $hasKonversiOverride = true;
    } else {
        if ($conn->query("ALTER TABLE produk_satuan ADD COLUMN konversi_override DECIMAL(10,3) NULL AFTER barcode")) {
            $hasKonversiOverride = true;
        }
    }
} catch (Throwable $e) {
    error_log('edit_product konversi_override check error: ' . $e->getMessage());
}

// Satuan untuk daftar konversi
$satuan_list = [];
$konvExpr = $hasKonversiOverride ? 'COALESCE(ps.konversi_override, s.konversi)' : 's.konversi';
$sql_ps = "SELECT ps.*, s.nama_satuan, s.konversi, {$konvExpr} as konversi_aktif FROM produk_satuan ps JOIN satuan s ON ps.satuan_id = s.id WHERE ps.produk_id = $id AND ps.tenant_id = {$tenantId} AND ps.store_id = {$storeId} ORDER BY ps.is_default DESC, s.nama_satuan";
try {
    $result_ps = $conn->query($sql_ps);
    if ($result_ps) {
        while ($row_ps = $result_ps->fetch_assoc()) {
            $satuan_list[] = $row_ps;
        }
    }
} catch (Throwable $e) {
    error_log('edit_product satuan_list error: ' . $e->getMessage());
}
$max_konversi = 0;
foreach ($satuan_list as $row_ps) {
    $konv = isset($row_ps['konversi']) ? (float)$row_ps['konversi'] : 0;
    if ($konv > $max_konversi) {
        $max_konversi = $konv;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Edit Produk - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/products/products.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body class="font-aria-readable">
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <nav class="navbar navbar-light bg-white shadow-sm mb-3 px-3 rounded-3 d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <a href="products.php" class="btn btn-outline-secondary btn-sm d-lg-none" style="min-height: 40px; display: inline-flex; align-items: center;">
                    <i class="fas fa-arrow-left me-1"></i> Produk
                </a>
                <h2 class="h5 mb-0 fw-bold">Edit Produk</h2>
            </div>
            <div class="user-info d-flex align-items-center">
                <a href="products.php" class="btn btn-secondary btn-sm me-2 fw-semibold"><i class="fas fa-arrow-left me-1"></i> Kembali ke Produk</a>
                <span class="me-3 text-dark">Hi, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="../../auth/logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <div class="container-fluid" style="max-width: 820px;">
            <?php if (isset($_SESSION['alert'])): ?>
                <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : 'success'; ?> alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['alert']['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['alert']); ?>
            <?php endif; ?>

            <div class="card shadow-sm mb-3">
                <div class="card-body" style="padding: 0.9rem 1rem;">
                    <h6 class="mb-3"><i class="fas fa-box-open me-2"></i>Data Produk</h6>
                    <form method="post" action="update_product.php" enctype="multipart/form-data" class="row g-2">
                        <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
                        <div class="col-md-6">
                            <label class="form-label">Kode <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control form-control-sm" name="kode" id="kodeEditProduk" value="<?php echo htmlspecialchars($product['kode']); ?>" required>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="btnAutoKodeEdit" title="Buat kode otomatis">Auto</button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nama Produk <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" name="nama" value="<?php echo htmlspecialchars($product['nama']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Barcode</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control form-control-sm" name="kode_bar" id="editKodeBar" value="<?php echo htmlspecialchars($product['kode_bar'] ?? ''); ?>" placeholder="Scan / isi barcode">
                                <button type="button" class="btn btn-outline-secondary btn-sm btn-barcode-scan" data-barcode-target="#editKodeBar" title="Scan Barcode Kamera HP">
                                    <i class="fas fa-camera"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kategori</label>
                            <div class="input-group input-group-sm">
                                <select class="form-select form-select-sm" name="kategori_id" id="kategoriSelect" required>
                                    <option value="">-- Pilih Kategori --</option>
                                    <?php foreach ($kategori as $kat): ?>
                                        <option value="<?php echo $kat['id']; ?>" <?php echo ($kat['id'] == $product['kategori_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($kat['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambahKategori" title="Tambah kategori baru">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Harga Beli <span class="text-danger">*</span></label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="hargaBeliEdit" name="harga_beli" value="<?php echo rtrim(rtrim(number_format(((float)($product['harga_modal_sebelum_pajak'] ?? 0) > 0 && (($product['pajak_pembelian_mode'] ?? 'inherit') !== 'exempt') ? (float)$product['harga_modal_sebelum_pajak'] : (float)$product['harga_beli']), 2, '.', ''), '0'), '.'); ?>" required onchange="updatePricePerKgDisplayEdit(); updateProductTaxPreviewEdit();">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg (sesuai status pajak modal)</small>
                            <small id="hargaPerKgInfoEdit" class="text-info d-block mt-1" style="font-style: italic; display: none;"></small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Harga Jual <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm" id="hargaJualEdit" name="harga_jual" value="<?php echo rtrim(rtrim(number_format($product['harga_jual'], 2, '.', ''), '0'), '.'); ?>" required>
                                <button type="button" class="btn btn-outline-success" id="btnApplyDefaultSellEdit" onclick="applyDefaultSellFromTaxEdit()" title="Gunakan Modal + Pajak sebagai Harga Jual">Modal+Pjk</button>
                            </div>
                            <small class="text-muted" style="font-size: 0.75rem;">per pcs/kg (dapat diedit bebas)</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Stok <span class="text-danger">*</span></label>
                            <input type="number" class="form-control form-control-sm" name="stok" value="<?php echo (int) $product['stok']; ?>" required>
                        </div>
                        <div class="col-12 mt-2">
                            <label class="form-label">Foto Produk <span class="text-muted fw-normal">(Opsional - JPG, PNG, WEBP)</span></label>
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <?php $curFoto = trim((string)($product['foto'] ?? '')); ?>
                                <img id="previewFotoEdit" src="<?php echo $curFoto !== '' ? '../../' . htmlspecialchars($curFoto) : ''; ?>" alt="Foto Produk" style="<?php echo $curFoto !== '' ? 'display:inline-block;' : 'display:none;'; ?> width:64px; height:64px; object-fit:cover; border-radius:8px; border:1px solid #cbd5e1;">
                                <div class="flex-grow-1" style="max-width: 360px;">
                                    <input type="file" class="form-control form-control-sm" name="foto" id="inputFotoEdit" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" onchange="previewEditProductPhoto(this)">
                                    <?php if ($curFoto !== ''): ?>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" name="hapus_foto" value="1" id="chkHapusFotoEdit" onchange="toggleHapusFotoEdit(this)">
                                            <label class="form-check-label small text-danger" for="chkHapusFotoEdit">Hapus foto produk ini</label>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <script>
                            function previewEditProductPhoto(input) {
                                const prev = document.getElementById('previewFotoEdit');
                                const chk = document.getElementById('chkHapusFotoEdit');
                                const file = input && input.files && input.files[0];
                                if (!file) return;
                                if (chk) chk.checked = false;
                                const reader = new FileReader();
                                reader.onload = function(e) {
                                    if (prev) { prev.src = e.target.result; prev.style.display = 'inline-block'; }
                                };
                                reader.readAsDataURL(file);
                            }
                            function toggleHapusFotoEdit(chk) {
                                const prev = document.getElementById('previewFotoEdit');
                                const inp = document.getElementById('inputFotoEdit');
                                if (chk && chk.checked) {
                                    if (inp) inp.value = '';
                                    if (prev) prev.style.opacity = '0.35';
                                } else if (prev) {
                                    prev.style.opacity = '1';
                                }
                            }
                            </script>
                        </div>

                        <!-- Pengaturan Pajak Produk (Mekanisme C + Pengecualian) -->
                        <div class="col-12 mt-2">
                            <div class="card border-success-subtle">
                                <div class="card-header bg-light py-1 d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-percent text-success me-1"></i> Pajak Produk &amp; Mekanisme Harga Modal</h6>
                                    <small class="text-muted">Opsional per produk</small>
                                </div>
                                <div class="card-body py-2 px-3">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Pajak Pembelian/Modal</label>
                                            <select class="form-select form-select-sm" name="pajak_pembelian_mode" id="editPajakBeliMode" onchange="updateProductTaxPreviewEdit()">
                                                <option value="inherit" <?php echo (($product['pajak_pembelian_mode'] ?? 'inherit') === 'inherit') ? 'selected' : ''; ?>>Ikut Global (<?php echo $globalTax['pajak_pembelian_aktif'] ? number_format((float)$globalTax['pajak_pembelian_persen'], 2) . '%' : 'Nonaktif'; ?>)</option>
                                                <option value="custom" <?php echo (($product['pajak_pembelian_mode'] ?? '') === 'custom') ? 'selected' : ''; ?>>Tarif Khusus (%)</option>
                                                <option value="exempt" <?php echo (($product['pajak_pembelian_mode'] ?? '') === 'exempt') ? 'selected' : ''; ?>>Bebas Pajak Modal</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small mb-1">Tarif Modal (%)</label>
                                            <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="pajak_pembelian_persen" id="editPajakBeliPersen" value="<?php echo $product['pajak_pembelian_persen'] !== null ? htmlspecialchars($product['pajak_pembelian_persen']) : ''; ?>" placeholder="Global" oninput="updateProductTaxPreviewEdit()">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Status Modal Input</label>
                                            <select class="form-select form-select-sm" name="harga_beli_inklusif_pajak" id="editHargaBeliIncl" onchange="updateProductTaxPreviewEdit()">
                                                <option value="" <?php echo ($product['harga_beli_inklusif_pajak'] === null) ? 'selected' : ''; ?>>Ikut Global (<?php echo $globalTax['pajak_pembelian_inklusif'] ? 'Sudah Termasuk' : 'Belum Termasuk'; ?>)</option>
                                                <option value="0" <?php echo ($product['harga_beli_inklusif_pajak'] !== null && (int)$product['harga_beli_inklusif_pajak'] === 0) ? 'selected' : ''; ?>>Belum Termasuk Pajak</option>
                                                <option value="1" <?php echo ($product['harga_beli_inklusif_pajak'] !== null && (int)$product['harga_beli_inklusif_pajak'] === 1) ? 'selected' : ''; ?>>Sudah Termasuk Pajak</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Pajak Penjualan (Kasir)</label>
                                            <div class="input-group input-group-sm">
                                                <select class="form-select form-select-sm" name="pajak_penjualan_mode" id="editPajakJualMode">
                                                    <option value="inherit" <?php echo (($product['pajak_penjualan_mode'] ?? 'inherit') === 'inherit') ? 'selected' : ''; ?>>Ikut Kat/Global</option>
                                                    <option value="custom" <?php echo (($product['pajak_penjualan_mode'] ?? '') === 'custom') ? 'selected' : ''; ?>>Khusus (%)</option>
                                                    <option value="exempt" <?php echo (($product['pajak_penjualan_mode'] ?? '') === 'exempt') ? 'selected' : ''; ?>>Bebas Pajak</option>
                                                </select>
                                                <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="pajak_penjualan_persen" value="<?php echo $product['pajak_penjualan_persen'] !== null ? htmlspecialchars($product['pajak_penjualan_persen']) : ''; ?>" placeholder="%">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="small text-muted mt-2" id="editModalTaxPreview"></div>
                                </div>
                            </div>
                        </div>

                        <script>
                        window.POS_GLOBAL_TAX_EDIT = <?php echo json_encode($globalTax); ?>;
                        function calcModalAfterTaxEdit() {
                            const inp = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('hargaBeliEdit')?.value) : (parseFloat(document.getElementById('hargaBeliEdit')?.value || 0) || 0);
                            const mode = document.getElementById('editPajakBeliMode')?.value || 'inherit';
                            const customPct = parseFloat(document.getElementById('editPajakBeliPersen')?.value || 0) || 0;
                            const inclVal = document.getElementById('editHargaBeliIncl')?.value ?? '';
                            const g = window.POS_GLOBAL_TAX_EDIT || {};
                            let rate = 0;
                            if (mode === 'custom') rate = customPct;
                            else if (mode === 'inherit' && Number(g.pajak_pembelian_aktif) === 1) rate = parseFloat(g.pajak_pembelian_persen || 0) || 0;
                            const isIncl = (inclVal === '1') ? true : ((inclVal === '0') ? false : Number(g.pajak_pembelian_inklusif) === 1);
                            if (rate <= 0) return { pre: inp, tax: 0, post: inp, rate: 0 };
                            if (isIncl) {
                                const pre = Math.round((inp / (1 + rate / 100)) * 100) / 100;
                                return { pre: pre, tax: Math.round((inp - pre) * 100) / 100, post: inp, rate: rate };
                            }
                            const tax = Math.round((inp * (rate / 100)) * 100) / 100;
                            return { pre: inp, tax: tax, post: Math.round((inp + tax) * 100) / 100, rate: rate };
                        }
                        function updateProductTaxPreviewEdit() {
                            const el = document.getElementById('editModalTaxPreview');
                            if (!el) return;
                            const r = calcModalAfterTaxEdit();
                            el.innerHTML = 'Modal Sebelum Pajak: <strong>Rp ' + r.pre.toLocaleString('id-ID') + '</strong> | Pajak Modal (' + r.rate + '%): <strong>Rp ' + r.tax.toLocaleString('id-ID') + '</strong> | Modal Efektif &amp; Saran Harga Jual Default: <strong class="text-success">Rp ' + r.post.toLocaleString('id-ID') + '</strong>';
                        }
                        function applyDefaultSellFromTaxEdit() {
                            const r = calcModalAfterTaxEdit();
                            const sellEl = document.getElementById('hargaJualEdit');
                            if (sellEl && r.post > 0) {
                                if (window.POSRupiah) window.POSRupiah.setValue(sellEl, Math.round(r.post));
                                else sellEl.value = r.post;
                            }
                        }
                        document.addEventListener('DOMContentLoaded', function() {
                            updatePricePerKgDisplayEdit();
                            updateProductTaxPreviewEdit();
                        });
                        </script>

                        <div class="col-12">
                            <h6 class="mt-3 mb-2"><i class="fas fa-balance-scale me-2"></i>Multi Satuan</h6>

                            <!-- Editable Satuan Terkecil Section -->
                            <div class="card mb-2">
                                <div class="card-body" style="padding: 0.75rem;">
                                    <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box me-1"></i> Satuan Terkecil</h6>
                                    <div class="row g-2">
                                        <div class="col-md-9">
                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan <span class="text-danger">*</span></label>
                                            <select class="form-select form-select-sm" name="satuan_default" id="satuanDefaultEdit" required>
                                                <option value="">-- Pilih Satuan --</option>
                                                <?php
                                                $res_satuan = $conn->query("SELECT id, nama_satuan FROM satuan ORDER BY nama_satuan");
                                                $current_satuan = $product['satuan_default'] ?? 'pcs';
                                                if ($res_satuan) {
                                                    while ($sat = $res_satuan->fetch_assoc()) {
                                                        $selected = ($sat['nama_satuan'] === $current_satuan) ? 'selected' : '';
                                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "' $selected>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                            <small class="text-muted d-block mt-1" style="font-size: 0.75rem;">Unit dasar untuk stok produk</small>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalTambahSatuan" style="font-size: 0.8rem;">
                                                <i class="fas fa-plus"></i> Satuan Baru
                                            </button>
                                        </div>
                                    </div>
                                    <div class="alert alert-success mt-2 mb-0 py-2" style="font-size: 0.8rem;">
                                        <i class="fas fa-check-circle"></i> Harga: <strong><span id="labelSatuanEdit"><?php echo htmlspecialchars($current_satuan); ?></span></strong> = Rp <span id="labelHargaSatuanEdit"><?php echo number_format($product['harga_jual'], 0, ',', '.'); ?></span> 
                                        <span class="text-muted">| Barcode: <?php echo htmlspecialchars($product['kode_bar'] ?? '-'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-2">
                                <div class="card-header bg-light py-1">
                                    <h6 class="mb-0" style="font-size: 0.95rem;"><i class="fas fa-plus-circle"></i> Tambah Satuan Konversi (Satuan Lebih Besar)</h6>
                                </div>
                                <div class="card-body" style="padding: 0.65rem;">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label">Nama</label>
                                            <input type="text" class="form-control form-control-sm inputNamaSatuanEdit" placeholder="Dus, Karton" data-product-id="<?php echo $product['id']; ?>">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Barcode <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control form-control-sm inputBarcodeSatuanEdit" placeholder="WAJIB & berbeda" data-product-id="<?php echo $product['id']; ?>">
                                            <small class="text-muted" style="font-size: 0.7rem;">Harus berbeda</small>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Isi</label>
                                            <input type="number" class="form-control form-control-sm inputJumlahKonversiEdit" placeholder="24" min="1" step="1" data-product-id="<?php echo $product['id']; ?>">
                                            <small class="text-muted" style="font-size: 0.7rem;">Per satuan besar</small>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Harga</label>
                                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm inputHargaSatuanEdit" placeholder="Auto" readonly data-product-id="<?php echo $product['id']; ?>">
                                        </div>
                                        <div class="col-md-2 d-grid">
                                            <label class="form-label">&nbsp;</label>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="simpanSatuanKonversiEdit(<?php echo $product['id']; ?>)">
                                                <i class="fas fa-plus"></i> Tambah
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header bg-light py-1">
                                    <h6 class="mb-0" style="font-size: 0.95rem;"><i class="fas fa-layer-group"></i> Daftar Satuan</h6>
                                </div>
                                <div class="card-body" style="padding: 0.65rem;">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 satuan-edit-table-compact" id="tableSatuanEditKP<?php echo $product['id']; ?>" style="font-size: 0.85rem;">
                                            <thead class="table-light">
                                                <tr>
                                                    <th width="25%">Satuan</th>
                                                    <th width="15%">Isi Per Unit</th>
                                                    <th width="20%">Harga</th>
                                                    <th width="25%">Barcode</th>
                                                    <th width="15%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody id="tbodySatuanEditKP<?php echo $product['id']; ?>">
                                                <?php if (count($satuan_list) > 0): ?>
                                                    <?php foreach ($satuan_list as $row_ps): ?>
                                                        <tr>
                                                            <td data-label="Satuan"><strong><?php echo htmlspecialchars($row_ps['nama_satuan']); ?></strong></td>
                                                            <td data-label="Isi Per Unit"><?php echo intval($row_ps['konversi_aktif']); ?> <?php echo htmlspecialchars($product['satuan_default'] ?? 'pcs'); ?></td>
                                                            <td data-label="Harga">
                                                                <?php if (!empty($row_ps['is_default'])): ?>
                                                                    Rp <span class="harga-default-edit" data-product-id="<?php echo $product['id']; ?>"><?php echo number_format($product['harga_jual'], 0, ',', '.'); ?></span>
                                                                <?php else: ?>
                                                                    Rp <?php echo number_format($row_ps['harga_jual'], 0, ',', '.'); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td data-label="Barcode"><code><?php echo (!empty($row_ps['is_default']) && $product['kode_bar']) ? htmlspecialchars($product['kode_bar']) : (($row_ps['barcode']) ? htmlspecialchars($row_ps['barcode']) : '-'); ?></code></td>
                                                            <td data-label="Aksi" class="text-center">
                                                                <?php if (empty($row_ps['is_default'])): ?>
                                                                    <button type="button" class="btn btn-sm btn-warning me-1" onclick="editHargaSatuanModal(<?php echo $row_ps['id']; ?>, <?php echo $product['id']; ?>, <?php echo $row_ps['satuan_id']; ?>, <?php echo $row_ps['harga_jual']; ?>, <?php echo $row_ps['konversi_aktif']; ?>, '<?php echo htmlspecialchars($row_ps['nama_satuan']); ?>', <?php echo $product['harga_jual']; ?>)" title="Edit harga, barcode & isi per unit"><i class="fas fa-edit"></i></button>
                                                                <?php endif; ?>
                                                                <button type="button" class="btn btn-sm btn-danger" onclick="hapusSatuanEditKP(<?php echo $row_ps['id']; ?>, <?php echo $product['id']; ?>)"><i class="fas fa-trash"></i></button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr><td colspan="5" class="text-center text-muted"><em>Belum ada satuan konversi. Satuan terkecil: <?php echo htmlspecialchars($product['satuan_default'] ?? 'pcs'); ?></em></td></tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                            <a href="products.php" class="btn btn-secondary btn-sm fw-semibold"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
                            <button type="submit" class="btn btn-primary btn-sm" id="btnSimpanEditProduk"><i class="fas fa-save me-1"></i> Simpan Produk</button>
                        </div>
                        <script>
                        (function() {
                            const editForm = document.querySelector('form[action="update_product.php"]');
                            const editBtn = document.getElementById('btnSimpanEditProduk');
                            if (editForm && editBtn) {
                                editForm.addEventListener('submit', function() {
                                    editBtn.disabled = true;
                                    editBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
                                });
                            }
                        })();
                        </script>
                    </form>
                </div>
            </div>

            <!-- Batch & Tanggal Kedaluwarsa (Multi-Batch, tidak menimpa stok lama) -->
            <div class="card shadow-sm mb-3">
                <div class="card-body" style="padding: 0.9rem 1rem;">
                    <h6 class="mb-2"><i class="fas fa-calendar-times me-2 text-danger"></i>Batch &amp; Tanggal Kedaluwarsa (Opsional)</h6>
                    <p class="small text-muted mb-3">Setiap pembelian atau penambahan batch memiliki tanggal kedaluwarsa masing-masing dan berkurang otomatis (FEFO) saat penjualan, tanpa mengubah total stok master secara paksa saat tanggal terlewati.</p>
                    <?php
                    $prodBatches = getBatchExpirySummariesForProducts($conn, [(int)$product['id']]);
                    $activeBatches = $prodBatches[(int)$product['id']]['batches'] ?? [];
                    ?>
                    <form method="post" action="edit_product.php?id=<?php echo (int)$product['id']; ?>" class="row g-2 align-items-end mb-3">
                        <input type="hidden" name="expiry_action" value="add_batch">
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1">Tanggal Expiry</label>
                            <input type="date" class="form-control form-control-sm" name="expired_date" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1">Jumlah (<?php echo htmlspecialchars($product['satuan_default'] ?? 'pcs'); ?>)</label>
                            <input type="number" class="form-control form-control-sm" name="qty_awal_base" step="0.001" min="0.001" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small mb-1">Catatan (Opsional)</label>
                            <input type="text" class="form-control form-control-sm" name="catatan" placeholder="Mis. Batch gudang depan">
                        </div>
                        <div class="col-12 col-md-2">
                            <button type="submit" class="btn btn-outline-primary btn-sm w-100"><i class="fas fa-plus me-1"></i>Tambah Batch</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tgl Expiry</th>
                                    <th>Status</th>
                                    <th class="text-end">Sisa / Awal</th>
                                    <th>Sumber</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($activeBatches)): ?>
                                    <tr><td colspan="5" class="text-center text-muted small py-2">Belum ada catatan batch kedaluwarsa untuk produk ini.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($activeBatches as $b):
                                        $badgeCls = $b['status_slug'] === 'expired' ? 'bg-danger' : ($b['status_slug'] === 'near_expiry' ? 'bg-warning text-dark' : 'bg-success');
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo date('d/m/Y', strtotime($b['expired_date'])); ?></td>
                                        <td><span class="badge <?php echo $badgeCls; ?>"><?php echo htmlspecialchars($b['status_label']); ?></span></td>
                                        <td class="text-end"><?php echo rtrim(rtrim(number_format($b['qty_sisa_base'], 3, ',', '.'), '0'), ','); ?> / <?php echo rtrim(rtrim(number_format($b['qty_awal_base'], 3, ',', '.'), '0'), ','); ?> <?php echo htmlspecialchars($product['satuan_default'] ?? 'pcs'); ?></td>
                                        <td class="small text-muted"><?php echo htmlspecialchars($b['sumber_transaksi'] . ($b['referensi_nomor'] ? ' #' . $b['referensi_nomor'] : '')); ?></td>
                                        <td class="text-center">
                                            <form method="post" action="edit_product.php?id=<?php echo (int)$product['id']; ?>" class="d-inline" onsubmit="return confirm('Nonaktifkan batch expiry ini?');">
                                                <input type="hidden" name="expiry_action" value="delete_batch">
                                                <input type="hidden" name="batch_id" value="<?php echo (int)$b['id']; ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="fas fa-trash"></i></button>
                                            </form>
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


    <!-- Modal Edit Harga & Barcode Satuan Terbesar -->
    <div class="modal fade" id="modalEditHargaSatuanTerbesar" tabindex="-1" aria-labelledby="modalEditHargaSatuanTerbesarLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">
                <div class="modal-header bg-gradient" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 12px 12px 0 0;">
                    <h5 class="modal-title" id="modalEditHargaSatuanTerbesarLabel">
                        <i class="fas fa-edit me-2"></i>Edit Harga & Barcode Satuan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formEditHargaSatuan">
                    <div class="modal-body" style="padding: 1.5rem;">
                        <input type="hidden" id="editPsId">
                        <input type="hidden" id="editProductId">
                        <input type="hidden" id="editSatuanId">
                        
                        <div class="alert alert-info mb-3" style="background-color: #e7f3ff; border-color: #b3d9ff; color: #004085;">
                            <i class="fas fa-pencil-alt me-2"></i><strong>Edit Satuan: <span id="editNamaSatuan">-</span></strong>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editIsiPerUnit" class="form-label fw-semibold">
                                <i class="fas fa-layer-group me-2" style="color: #667eea;"></i>Isi Per Unit
                            </label>
                            <input type="number" class="form-control form-control-lg" id="editIsiPerUnit" min="0.01" step="0.01" required style="border: 1px solid #ddd; font-size: 1rem; font-weight: 500;">
                            <small class="text-muted d-block mt-2"><i class="fas fa-info-circle"></i> Berapa banyak unit terkecil dalam satuan ini (contoh: 40 pcs dalam 1 dus, atau 12.5 pcs)</small>
                            <small class="text-success d-block mt-1"><i class="fas fa-sync-alt"></i> <strong>Harga satuan akan otomatis berubah sesuai dengan nilai di sini</strong></small>
                        </div>
                        
                        <div class="mb-4">
                            <label for="editHargaSatuan" class="form-label fw-semibold">
                                <i class="fas fa-tag me-2" style="color: #667eea;"></i>Harga Satuan (Rp)
                            </label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text" style="background-color: #f0f0f0; border: 1px solid #ddd;">Rp</span>
                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-lg" id="editHargaSatuan" required style="border: 1px solid #ddd; font-size: 1.1rem; font-weight: 500;">
                            </div>
                            <small class="text-muted d-block mt-2"><i class="fas fa-info-circle"></i> Harga akan otomatis dihitung: <strong>Harga Terkecil × Isi Per Unit</strong> (dapat diubah manual)</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="editBarcodeSatuan" class="form-label fw-semibold">
                                <i class="fas fa-barcode me-2" style="color: #764ba2;"></i>Barcode Satuan
                            </label>
                            <input type="text" class="form-control form-control-lg" id="editBarcodeSatuan" placeholder="Isi barcode satuan" style="border: 1px solid #ddd; font-size: 1rem;">
                            <small class="text-muted d-block mt-2"><i class="fas fa-lightbulb"></i> Barcode harus berbeda dengan produk utama</small>
                        </div>
                    </div>
                    <div class="modal-footer" style="background-color: #f8f9fa; border-top: 1px solid #dee2e6; gap: 0.5rem;">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i>Batal
                        </button>
                        <button type="button" class="btn btn-primary btn-sm" onclick="simpanEditHargaSatuan()" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none;">
                            <i class="fas fa-check me-1"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Kategori Baru -->
    <div class="modal fade" id="modalTambahKategori" tabindex="-1" aria-labelledby="modalTambahKategoriLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalTambahKategoriLabel">
                        <i class="fas fa-folder-plus"></i> Tambah Kategori Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formTambahKategori">
                        <div class="mb-3">
                            <label for="namaKategoriBaru" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="namaKategoriBaru" placeholder="Masukkan nama kategori" required>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsiKategoriBaru" class="form-label">Deskripsi (Opsional)</label>
                            <textarea class="form-control" id="deskripsiKategoriBaru" rows="2" placeholder="Deskripsi kategori"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="simpanKategoriBaru()">
                        <i class="fas fa-save"></i> Simpan Kategori
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Satuan Baru -->
    <div class="modal fade" id="modalTambahSatuan" tabindex="-1" aria-labelledby="modalTambahSatuanLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="modalTambahSatuanLabel">
                        <i class="fas fa-plus-circle"></i> Tambah Satuan Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formTambahSatuanBaru">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="namaSatuanBaru" class="form-label">Nama Satuan <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="namaSatuanBaru" placeholder="Contoh: pcs, kg, liter, dus, kotak" required>
                            <small class="text-muted">Contoh: pcs, kg, liter, dus, kotak, pak, bundle, dll</small>
                        </div>
                        <div class="mb-3">
                            <label for="konversiSatuanBaru" class="form-label">Konversi (dalam satuan terkecil) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control form-control-sm" id="konversiSatuanBaru" placeholder="Contoh: 1000" value="1" step="0.001" min="0.001" required>
                            <small class="text-muted">Nilai konversi satuan ini ke satuan terkecil (contoh: 1 karung = 50 kg, maka isi 50)</small>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsiSatuanBaru" class="form-label">Deskripsi (Opsional)</label>
                            <textarea class="form-control form-control-sm" id="deskripsiSatuanBaru" rows="2" placeholder="Keterangan satuan"></textarea>
                        </div>
                        <div class="alert alert-info alert-sm" role="alert">
                            <small><i class="fas fa-info-circle"></i> Satuan yang ditambahkan akan tersedia di dropdown pilihan satuan terkecil.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-check"></i> Simpan Satuan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/products/edit_product.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
</body>
</html>