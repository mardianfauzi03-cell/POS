<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
if ($_SESSION['role'] !== 'admin') {
    header('Location: ../../index.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/price_calculator.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Produk tidak ditemukan.'
    ];
    header('Location: products.php');
    exit;
}

$stmt = $conn->prepare('SELECT * FROM produk WHERE id = ?');
$stmt->bind_param('i', $id);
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
$katRes = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
if ($katRes) {
    while ($row = $katRes->fetch_assoc()) {
        $kategori[] = $row;
    }
}

// Satuan untuk daftar konversi
$satuan_list = [];
$sql_ps = "SELECT ps.*, s.nama_satuan, s.konversi FROM produk_satuan ps JOIN satuan s ON ps.satuan_id = s.id WHERE ps.produk_id = $id ORDER BY ps.is_default DESC, s.nama_satuan";
$result_ps = $conn->query($sql_ps);
if ($result_ps) {
    while ($row_ps = $result_ps->fetch_assoc()) {
        $satuan_list[] = $row_ps;
    }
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Produk - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <style>
        /* Font lebih jelas untuk halaman edit produk */
        .font-aria-readable,
        .font-aria-readable .form-control,
        .font-aria-readable .form-select,
        .font-aria-readable .btn,
        .font-aria-readable label,
        .font-aria-readable h1,
        .font-aria-readable h2,
        .font-aria-readable h3,
        .font-aria-readable h4,
        .font-aria-readable h5,
        .font-aria-readable h6,
        .font-aria-readable small,
        .font-aria-readable table,
        .font-aria-readable .alert,
        .font-aria-readable span,
        .font-aria-readable p {
            font-family: Arial, sans-serif;
        }
    </style>
</head>
<body class="font-aria-readable">
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4" style="margin-left: -30px; margin-right: -30px; margin-top: -30px;">
            <h2 class="h4 mb-0">Edit Produk</h2>
            <div class="user-info d-flex align-items-center">
                <a href="products.php" class="btn btn-secondary btn-sm me-2 fw-semibold"><i class="fas fa-arrow-left me-1"></i> Kembali ke Produk</a>
                <span class="me-3">Hi, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="../../logout.php" class="btn btn-sm btn-danger">Logout</a>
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
                    <form method="post" action="update_product.php" class="row g-2">
                        <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
                        <div class="col-md-6">
                            <label class="form-label">Kode <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" name="kode" value="<?php echo htmlspecialchars($product['kode']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nama Produk <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" name="nama" value="<?php echo htmlspecialchars($product['nama']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Barcode</label>
                            <input type="text" class="form-control form-control-sm" name="kode_bar" value="<?php echo htmlspecialchars($product['kode_bar'] ?? ''); ?>" placeholder="Scan / isi barcode">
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
                            <input type="number" step="0.01" class="form-control form-control-sm" id="hargaBeliEdit" name="harga_beli" value="<?php echo rtrim(rtrim(number_format($product['harga_beli'], 2, '.', ''), '0'), '.'); ?>" required onchange="updatePricePerKgDisplayEdit()">
                            <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                            <small id="hargaPerKgInfoEdit" class="text-info d-block mt-1" style="font-style: italic; display: none;"></small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Harga Jual <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control form-control-sm" name="harga_jual" value="<?php echo rtrim(rtrim(number_format($product['harga_jual'], 2, '.', ''), '0'), '.'); ?>" required>
                            <small class="text-muted" style="font-size: 0.75rem;">per pcs/kg</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Stok <span class="text-danger">*</span></label>
                            <input type="number" class="form-control form-control-sm" name="stok" value="<?php echo (int) $product['stok']; ?>" required>
                        </div>

                        <script>
                        // Initialize harga per kg display on page load
                        document.addEventListener('DOMContentLoaded', function() {
                            updatePricePerKgDisplayEdit();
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
                                            <input type="number" class="form-control form-control-sm inputHargaSatuanEdit" placeholder="Auto" step="0.01" readonly data-product-id="<?php echo $product['id']; ?>">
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
                                        <table class="table table-sm table-bordered mb-0" id="tableSatuanEditKP<?php echo $product['id']; ?>" style="font-size: 0.85rem;">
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
                                                            <td><strong><?php echo htmlspecialchars($row_ps['nama_satuan']); ?></strong></td>
                                                            <td><?php echo intval($row_ps['konversi']); ?> <?php echo htmlspecialchars($product['satuan_default'] ?? 'pcs'); ?></td>
                                                            <td>
                                                                <?php if (!empty($row_ps['is_default'])): ?>
                                                                    Rp <span class="harga-default-edit" data-product-id="<?php echo $product['id']; ?>"><?php echo number_format($product['harga_jual'], 0, ',', '.'); ?></span>
                                                                <?php else: ?>
                                                                    Rp <?php echo number_format($row_ps['harga_jual'], 0, ',', '.'); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td><code><?php echo (!empty($row_ps['is_default']) && $product['kode_bar']) ? htmlspecialchars($product['kode_bar']) : (($row_ps['barcode']) ? htmlspecialchars($row_ps['barcode']) : '-'); ?></code></td>
                                                            <td class="text-center">
                                                                <?php if (empty($row_ps['is_default'])): ?>
                                                                    <button type="button" class="btn btn-sm btn-warning me-1" onclick="editHargaSatuanModal(<?php echo $row_ps['id']; ?>, <?php echo $product['id']; ?>, <?php echo $row_ps['satuan_id']; ?>, <?php echo $row_ps['harga_jual']; ?>)" title="Edit harga & barcode"><i class="fas fa-edit"></i></button>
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
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Simpan Produk</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sync satuan terkecil label dengan input
        document.addEventListener('input', function(e) {
            if (e.target.classList.contains('satuanTerkecilNamaEdit')) {
                const productId = e.target.getAttribute('data-product-id');
                const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
                if (label) {
                    label.textContent = e.target.value || 'pcs';
                }
            }
        });

        // Auto hitung harga konversi
        document.addEventListener('input', function(e) {
            if (e.target.classList.contains('inputJumlahKonversiEdit')) {
                const productId = e.target.getAttribute('data-product-id');
                const hargaJualInput = document.querySelector('input[name="harga_jual"]');
                const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
                if (hargaJualInput && inputHargaSatuan) {
                    const jumlah = parseFloat(e.target.value) || 0;
                    const hargaJual = parseFloat(hargaJualInput.value) || 0;
                    const hargaSatuan = jumlah * hargaJual;
                    inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
                }
            }
        });

        document.addEventListener('input', function(e) {
            if (e.target.name === 'harga_jual') {
                const productId = '<?php echo $product['id']; ?>';
                const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
                const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
                if (inputJumlah && inputHargaSatuan) {
                    const jumlah = parseFloat(inputJumlah.value) || 0;
                    const hargaJual = parseFloat(e.target.value) || 0;
                    const hargaSatuan = jumlah * hargaJual;
                    inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
                }

                const hargaJualUtama = parseFloat(e.target.value) || 0;
                const hargaFormatted = Math.round(hargaJualUtama).toLocaleString('id-ID');
                const labelHarga = document.getElementById('labelHargaSatuanEdit');
                if (labelHarga) {
                    labelHarga.textContent = hargaFormatted;
                }
                document.querySelectorAll('.harga-default-edit[data-product-id="' + productId + '"]').forEach(span => {
                    span.textContent = hargaFormatted;
                });
            }
        });

        function simpanSatuanKonversiEdit(productId) {
            const inputNamaSatuan = document.querySelector('.inputNamaSatuanEdit[data-product-id="' + productId + '"]');
            const inputBarcode = document.querySelector('.inputBarcodeSatuanEdit[data-product-id="' + productId + '"]');
            const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
            const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');

            if (!inputNamaSatuan || !inputJumlah || !inputHargaSatuan) return;

            const namaSatuan = inputNamaSatuan.value.trim();
            const barcode = inputBarcode ? inputBarcode.value.trim() : '';
            const jumlah = parseFloat(inputJumlah.value);
            const hargaSatuan = parseFloat(inputHargaSatuan.value);

            if (!namaSatuan) { alert('Masukkan nama satuan'); inputNamaSatuan.focus(); return; }
            if (!jumlah || jumlah <= 0) { alert('Masukkan jumlah yang valid (minimal 1)'); inputJumlah.focus(); return; }
            if (!hargaSatuan || hargaSatuan <= 0) { alert('Harga tidak valid atau harga jual belum diinput'); return; }
            if (!barcode) { alert('Barcode WAJIB diisi untuk satuan konversi!\nBarcode harus berbeda dari barcode produk utama.'); inputBarcode.focus(); return; }

            fetch('add_satuan_to_product.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'produk_id=' + productId +
                      '&nama_satuan=' + encodeURIComponent(namaSatuan) +
                      '&barcode=' + encodeURIComponent(barcode) +
                      '&konversi=' + jumlah +
                      '&harga_jual=' + hargaSatuan
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    reloadSatuanTableEditKP(productId);
                    inputNamaSatuan.value = '';
                    if (inputBarcode) inputBarcode.value = '';
                    inputJumlah.value = '';
                    inputHargaSatuan.value = '';
                } else {
                    alert(data.message || 'Gagal menambah satuan');
                }
            })
            .catch(() => alert('Terjadi kesalahan saat menambah satuan'));
        }

        function reloadSatuanTableEditKP(productId) {
            fetch('get_product_satuan.php?produk_id=' + productId)
                .then(r => r.text())
                .then(html => {
                    const tbody = document.getElementById('tbodySatuanEditKP' + productId);
                    if (tbody) { tbody.innerHTML = html; }
                });
        }

        function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
            // Ambil barcode dari tabel
            const row = event.target.closest('tr');
            const currentBarcode = row ? row.cells[3].textContent.trim() : '';
            
            document.getElementById('editPsId').value = psId;
            document.getElementById('editProductId').value = productId;
            document.getElementById('editSatuanId').value = satuanId;
            document.getElementById('editHargaSatuan').value = currentHarga;
            document.getElementById('editBarcodeSatuan').value = currentBarcode;
            
            const modal = new bootstrap.Modal(document.getElementById('modalEditHargaSatuanTerbesar'));
            modal.show();
        }

        function simpanEditHargaSatuan() {
            const psId = document.getElementById('editPsId').value;
            const productId = document.getElementById('editProductId').value;
            const satuanId = document.getElementById('editSatuanId').value;
            const hargaBaru = parseInt(document.getElementById('editHargaSatuan').value, 10) || 0;
            const barcodeBaru = document.getElementById('editBarcodeSatuan').value.trim();
            
            if (hargaBaru <= 0) {
                alert('Harga harus lebih dari 0');
                document.getElementById('editHargaSatuan').focus();
                return;
            }
            
            fetch('process_produk_satuan.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'ps_id=' + psId + '&produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + hargaBaru + '&barcode=' + encodeURIComponent(barcodeBaru)
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditHargaSatuanTerbesar'));
                    if (modal) modal.hide();
                    reloadSatuanTableEditKP(productId);
                    alert('Harga dan barcode satuan berhasil diupdate');
                } else {
                    alert(data.message || 'Gagal menyimpan data satuan');
                }
            })
            .catch(() => alert('Terjadi kesalahan saat menyimpan data'));
        }

        function hapusSatuanEditKP(psId, productId) {
            if (!confirm('Hapus satuan ini?')) return;
            fetch('delete_satuan_from_product.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'id=' + psId
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) reloadSatuanTableEditKP(productId);
                else alert(data.message || 'Gagal menghapus satuan');
            })
            .catch(() => alert('Terjadi kesalahan saat menghapus satuan'));
        }

        function setDefaultSatuanEditKP(psId, productId) {
            fetch('set_default_satuan.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'id=' + psId
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) reloadSatuanTableEditKP(productId);
                else alert(data.message || 'Gagal set default');
            })
            .catch(() => alert('Terjadi kesalahan saat set default'));
        }

        // Update label satuan when dropdown changes
        document.addEventListener('DOMContentLoaded', function() {
            const satuanSelect = document.getElementById('satuanDefaultEdit');
            if (satuanSelect) {
                satuanSelect.addEventListener('change', function() {
                    const label = document.getElementById('labelSatuanEdit');
                    if (label) {
                        label.textContent = this.value || 'pcs';
                    }
                });
            }
        });
    </script>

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
                        
                        <div class="mb-4">
                            <label for="editHargaSatuan" class="form-label fw-semibold">
                                <i class="fas fa-tag me-2" style="color: #667eea;"></i>Harga Satuan (Rp)
                            </label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text" style="background-color: #f0f0f0; border: 1px solid #ddd;">Rp</span>
                                <input type="number" class="form-control form-control-lg" id="editHargaSatuan" min="1" required style="border: 1px solid #ddd; font-size: 1.1rem; font-weight: 500;">
                            </div>
                            <small class="text-muted d-block mt-2"><i class="fas fa-info-circle"></i> Masukkan harga jual untuk satuan ini</small>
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
                            <label for="kodeBarcodeSatuanBaru" class="form-label">Barcode (Opsional)</label>
                            <input type="text" class="form-control form-control-sm" id="kodeBarcodeSatuanBaru" placeholder="Barcode satuan (jika ada)">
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

    <script>
    // Handle form submission for adding new satuan
    document.getElementById('formTambahSatuanBaru').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const namaSatuan = document.getElementById('namaSatuanBaru').value.trim();
        const kodeBarcode = document.getElementById('kodeBarcodeSatuanBaru').value.trim();
        
        if (!namaSatuan) {
            alert('Nama satuan tidak boleh kosong');
            document.getElementById('namaSatuanBaru').focus();
            return;
        }
        
        // Send to server
        fetch('add_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'nama_satuan=' + encodeURIComponent(namaSatuan) + '&kode_barcode=' + encodeURIComponent(kodeBarcode)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Add to dropdown
                const dropdown = document.getElementById('satuanDefaultEdit');
                if (dropdown) {
                    const option = document.createElement('option');
                    option.value = namaSatuan;
                    option.textContent = namaSatuan;
                    option.selected = true;
                    dropdown.appendChild(option);
                    
                    // Update label
                    const label = document.getElementById('labelSatuanEdit');
                    if (label) label.textContent = namaSatuan;
                }
                
                // Reset form and close modal
                document.getElementById('formTambahSatuanBaru').reset();
                const modal = bootstrap.Modal.getInstance(document.getElementById('modalTambahSatuan'));
                if (modal) modal.hide();
                
                alert('Satuan "' + namaSatuan + '" berhasil ditambahkan');
            } else {
                alert(data.message || 'Gagal menambah satuan');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    });
    </script>

    <script>
    // Handle simpan kategori baru
    function simpanKategoriBaru() {
        const namaKategori = document.getElementById('namaKategoriBaru').value.trim();
        const deskripsi = document.getElementById('deskripsiKategoriBaru').value.trim();
        
        if (!namaKategori) {
            alert('Nama kategori harus diisi');
            document.getElementById('namaKategoriBaru').focus();
            return;
        }
        
        fetch('add_kategori.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'nama=' + encodeURIComponent(namaKategori) + '&deskripsi=' + encodeURIComponent(deskripsi)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Tambahkan ke dropdown
                const dropdown = document.getElementById('kategoriSelect');
                if (dropdown) {
                    const option = document.createElement('option');
                    option.value = data.id;
                    option.textContent = namaKategori;
                    option.selected = true;
                    dropdown.appendChild(option);
                }
                
                // Reset form dan close modal
                document.getElementById('formTambahKategori').reset();
                const modal = bootstrap.Modal.getInstance(document.getElementById('modalTambahKategori'));
                if (modal) modal.hide();
                
                alert('Kategori "' + namaKategori + '" berhasil ditambahkan');
            } else {
                alert(data.message || 'Gagal menambah kategori');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    }

    /**
     * Extract kg from product name and update price per kg display
     */
    function extractKgFromNameEdit(productName) {
        const match = productName.match(/(\d+(?:\.\d+)?)\s*kg/i);
        return match ? parseFloat(match[1]) : null;
    }

    /**
     * Update harga per kg info for edit_product.php
     */
    function updatePricePerKgDisplayEdit() {
        const namaInput = document.querySelector('input[name="nama"]');
        const hargaBeliInput = document.getElementById('hargaBeliEdit');
        const infoElement = document.getElementById('hargaPerKgInfoEdit');
        
        if (!namaInput || !hargaBeliInput || !infoElement) return;

        const productName = namaInput.value;
        const modalPrice = parseFloat(hargaBeliInput.value) || 0;

        const kg = extractKgFromNameEdit(productName);
        if (kg && kg > 0 && modalPrice > 0) {
            const pricePerKg = modalPrice / kg;
            infoElement.innerHTML = 'Per 1kg: <strong>Rp ' + 
                pricePerKg.toLocaleString('id-ID', {minimumFractionDigits: 0, maximumFractionDigits: 0}) + 
                '</strong>';
            infoElement.style.display = 'block';
        } else {
            infoElement.innerHTML = '';
            infoElement.style.display = 'none';
        }
    }

    // Add event listener to nama input to update on change
    document.addEventListener('DOMContentLoaded', function() {
        const namaInput = document.querySelector('input[name="nama"]');
        if (namaInput) {
            namaInput.addEventListener('change', updatePricePerKgDisplayEdit);
            namaInput.addEventListener('input', updatePricePerKgDisplayEdit);
        }
        
        const hargaBeliInput = document.getElementById('hargaBeliEdit');
        if (hargaBeliInput) {
            hargaBeliInput.addEventListener('input', updatePricePerKgDisplayEdit);
        }
        
        // Initialize display
        updatePricePerKgDisplayEdit();
    });
    </script>
</body>
</html>