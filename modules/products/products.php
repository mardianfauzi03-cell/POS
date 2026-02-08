<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../../index.php"); 
    exit; 
} 
// Load DB config directly
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/price_calculator.php';
// Ensure necessary columns exist to avoid runtime errors
try {
    $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$colKb || $colKb->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }
    $colKat = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
    if (!$colKat || $colKat->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL AFTER stok");
    }
} catch (Exception $e) {
    // silently ignore; page will still render
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produk - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/products/products.css" rel="stylesheet">
    <style>
        /* Font lebih jelas untuk modal tambah & halaman produk */
        .font-aria-readable,
        .font-aria-readable .form-control,
        .font-aria-readable .form-select,
        .font-aria-readable .btn,
        .font-aria-readable label,
        .font-aria-readable h2,
        .font-aria-readable h5,
        .font-aria-readable h6,
        .font-aria-readable small,
        .font-aria-readable .modal-title,
        .font-aria-readable table,
        .font-aria-readable .alert,
        .font-aria-readable span,
        .font-aria-readable p {
            font-family: Arial, sans-serif;
        }
    </style>
</head>
<body class="font-aria-readable">
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Manajemen Produk</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container mt-4">

            <!-- Alert Display -->
            <?php if (isset($_SESSION['alert'])): ?>
                <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : ($_SESSION['alert']['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                    <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'exclamation-circle' : ($_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                    <?php echo $_SESSION['alert']['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['alert']); ?>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2>Daftar Produk</h2>
                <div class="d-flex gap-2">
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalTambahProduk">
                        <i class="fa fa-plus"></i> Tambah Produk
                    </button>
                </div>
            </div>

            

            <!-- Pencarian Produk -->
            <form class="mb-3" method="get" action="">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" class="form-control" name="q" placeholder="Cari kode, barcode, atau nama barang..." value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="fa fa-search"></i> Cari</button>
                    </div>
                </div>
            </form>

            <?php
            $count = 0;
            $rc = $conn->query("SELECT COUNT(*) AS cnt FROM produk");
            if ($rc && ($rowc = $rc->fetch_assoc())) { $count = (int)$rowc['cnt']; }
            echo "<div class='mb-3'><span class='badge bg-info'>Jumlah Produk: $count</span></div>";
            ?>

            <div class="table-responsive" style="max-height: 600px; overflow-y: auto; position: relative;">
                <table class="table table-striped table-hover" style="width: 100%; table-layout: auto;">
                    <thead class="table-light" style="position: sticky; top: 0; z-index: 10; background-color: #f8f9fa;">
                        <tr>
                            <th style="min-width: 80px;">Kode</th>
                            <th style="min-width: 120px;">Barcode</th>
                            <th style="min-width: 200px;">Nama</th>
                            <th style="min-width: 120px;">Kategori</th>
                            <th style="min-width: 80px;">Satuan</th>
                            <th style="min-width: 120px;">Harga Beli (Rp)</th>
                            <th style="min-width: 120px;">Harga Jual (Rp)</th>
                            <th style="min-width: 60px;">Stok</th>
                            <th style="min-width: 150px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $where = "";
                        if (isset($_GET['q']) && $_GET['q'] !== '') {
                            $q = $conn->real_escape_string($_GET['q']);
                            $where = "WHERE p.kode LIKE '%$q%' OR p.kode_bar LIKE '%$q%' OR p.nama LIKE '%$q%' OR k.nama LIKE '%$q%'";
                        }
                        $sql = "SELECT p.*, k.nama as kategori_nama FROM produk p LEFT JOIN kategori k ON p.kategori_id = k.id $where ORDER BY p.id DESC";
                        $result = $conn->query($sql);
                        if ($result === false) {
                            echo "<tr><td colspan='9' class='text-center text-danger'>Terjadi kesalahan query: " . htmlspecialchars($conn->error) . "</td></tr>";
                        } elseif ($result->num_rows > 0) {
                            while($row = $result->fetch_assoc()) {
                                $id = (int)$row['id'];
                                ?>
                                <tr id="row-<?php echo $id; ?>">
                                    <td><?php echo htmlspecialchars($row["kode"]); ?></td>
                                    <td><?php echo htmlspecialchars($row["kode_bar"] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row["nama"]); ?></td>
                                    <td><?php echo htmlspecialchars($row["kategori_nama"] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row["satuan_default"] ?? '-'); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_beli"], 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_jual"], 0, ',', '.'); ?></td>
                                    <td><?php echo $row["stok"]; ?></td>
                                    <td class="text-nowrap">
                                        <div class="btn-group">
                                            <a class="btn btn-warning btn-sm" href="edit_product.php?id=<?php echo $id; ?>" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" class="btn btn-danger btn-sm" onclick="hapusProduk(<?php echo $id; ?>)" title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr id="edit-row-<?php echo $id; ?>" class="d-none">
                                    <td colspan="7" style="background-color: #f8f9fa; padding: 1rem;">
                                        <form method="post" action="update_product_inline.php" class="form-edit-produk" data-product-id="<?php echo $id; ?>">
                                            <input type="hidden" name="id" value="<?php echo $id; ?>">
                                            
                                            <h6 class="mb-2" style="font-size: 0.95rem;"><i class="fas fa-edit"></i> Edit Produk</h6>
                                            <div class="row g-2">
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kode</label>
                                                    <input type="text" class="form-control form-control-sm" name="kode" value="<?php echo htmlspecialchars($row['kode']); ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                                                    <input type="text" class="form-control form-control-sm" name="nama" value="<?php echo htmlspecialchars($row['nama']); ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                                                    <input type="text" class="form-control form-control-sm" name="kode_bar" value="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kategori</label>
                                                    <div class="input-group input-group-sm">
                                                        <select class="form-control form-control-sm" name="kategori_id" id="kategoriSelectEdit<?php echo $id; ?>">
                                                            <option value="">-- Pilih --</option>
                                                            <?php
                                                            $res_kat = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
                                                            if ($res_kat) {
                                                                while ($k = $res_kat->fetch_assoc()) {
                                                                    $selected = ($k['id'] == $row['kategori_id']) ? 'selected' : '';
                                                                    echo "<option value='" . $k['id'] . "' $selected>" . htmlspecialchars($k['nama']) . "</option>";
                                                                }
                                                            }
                                                            ?>
                                                        </select>
                                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openTambahKategoriModal('kategoriSelectEdit<?php echo $id; ?>')" title="Tambah kategori">
                                                            <i class="fas fa-plus"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row g-2 mt-1">
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Beli</label>
                                                    <input type="number" step="0.01" class="form-control form-control-sm harga-beli-input" name="harga_beli" value="<?php echo rtrim(rtrim(number_format($row['harga_beli'], 2, '.', ''), '0'), '.'); ?>" required data-product-id="<?php echo $id; ?>" onchange="updatePricePerKgDisplay(<?php echo $id; ?>)">
                                                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                                                    <small id="hargaPerKgEdit<?php echo $id; ?>" class="text-info d-block mt-1" style="font-style: italic; display: none;"></small>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Jual</label>
                                                    <input type="number" step="0.01" class="form-control form-control-sm harga-jual-input" name="harga_jual" value="<?php echo rtrim(rtrim(number_format($row['harga_jual'], 2, '.', ''), '0'), '.'); ?>" required data-product-id="<?php echo $id; ?>">
                                                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Stok</label>
                                                    <input type="number" class="form-control form-control-sm" name="stok" value="<?php echo $row['stok']; ?>" required>
                                                </div>
                                            </div>

                                            <script>
                                            // Initialize harga per kg display on page load
                                            document.addEventListener('DOMContentLoaded', function() {
                                                updatePricePerKgDisplay(<?php echo $id; ?>);
                                            });
                                            </script>
                                            
                                            <!-- Multi Satuan Section - Kasir Pintar Style -->
                                            <h6 class="border-bottom pb-1 mb-2 mt-2" style="font-size: 0.95rem;"><i class="fas fa-balance-scale"></i> Multi Satuan</h6>
                                            
                                            <!-- Satuan Terkecil -->
                                            <div class="card mb-2">
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box"></i> Satuan Terkecil</h6>
                                                    <div class="row g-2">
                                                        <div class="col-md-9">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan <span class="text-danger">*</span></label>
                                                            <select class="form-control form-control-sm satuanTerkecilSelectEdit" data-product-id="<?php echo $id; ?>" onchange="updateSatuanTerkecilDisplayEdit(<?php echo $id; ?>)">
                                                                <option value="">-- Pilih Satuan --</option>
                                                                <?php
                                                                $res_satuan = $conn->query("SELECT id, nama_satuan FROM satuan ORDER BY nama_satuan");
                                                                $current_satuan = $row['satuan_default'] ?? 'pcs';
                                                                if ($res_satuan) {
                                                                    while ($sat = $res_satuan->fetch_assoc()) {
                                                                        $selected = ($sat['nama_satuan'] === $current_satuan) ? 'selected' : '';
                                                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "' $selected>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                                                    }
                                                                }
                                                                ?>
                                                            </select>
                                                            <!-- Hidden input to capture selected satuan for form submission -->
                                                            <input type="hidden" name="satuan_default" class="hiddenSatuanDefaultEdit" data-product-id="<?php echo $id; ?>" value="<?php echo htmlspecialchars($current_satuan); ?>">
                                                            <small class="text-muted d-block" style="font-size: 0.75rem;">Unit dasar stok</small>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                                                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalTambahSatuan" style="font-size: 0.8rem;">
                                                                <i class="fas fa-plus"></i> Satuan Baru
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="row g-2 mt-2">
                                                        <div class="col-md-12">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode Satuan (Opsional)</label>
                                                            <input type="text" class="form-control form-control-sm satuanTerkecilBarcodeEdit" placeholder="Barcode untuk satuan terkecil" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                    </div>
                                                    <div class="alert alert-success mt-2 mb-0 py-2" style="font-size: 0.8rem;">
                                                        <i class="fas fa-check-circle"></i> Harga: <strong><span id="labelSatuanTerkecilEdit<?php echo $id; ?>">pcs</span></strong> = Harga Jual
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Form Tambah Satuan Konversi Inline -->
                                            <div class="card mb-2">
                                                <div class="card-header bg-light py-1">
                                                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-plus-circle"></i> Satuan Konversi</h6>
                                                </div>
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <div class="row g-2">
                                                        <div class="col-md-4">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                                                            <input type="text" class="form-control form-control-sm inputNamaSatuanEdit" placeholder="Dus, Karton" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                                                            <input type="text" class="form-control form-control-sm inputBarcodeSatuanEdit" placeholder="Scan" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Jml</label>
                                                            <input type="number" class="form-control form-control-sm inputJumlahKonversiEdit" placeholder="12" min="1" step="1" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga</label>
                                                            <input type="number" class="form-control form-control-sm inputHargaSatuanEdit" placeholder="Auto" step="0.01" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                                                            <button type="button" class="btn btn-primary btn-sm w-100" onclick="simpanSatuanKonversiEdit(<?php echo $id; ?>)" style="font-size: 0.8rem;">
                                                                <i class="fas fa-plus"></i> Tambah
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Tabel Satuan -->
                                            <div class="card">
                                                <div class="card-header bg-light py-1">
                                                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-layer-group"></i> Daftar Satuan</h6>
                                                </div>
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-bordered mb-0" id="tableSatuanEditKP<?php echo $id; ?>" style="font-size: 0.85rem;">
                                                            <thead class="table-light">
                                                                <tr>
                                                                    <th width="25%">Satuan</th>
                                                                    <th width="12%">Jml</th>
                                                                    <th width="18%">Harga</th>
                                                                    <th width="18%">Barcode</th>
                                                                    <th width="12%">Default</th>
                                                                    <th width="15%">Aksi</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="tbodySatuanEditKP<?php echo $id; ?>">
                                                                <?php
                                                                $sql_ps = "SELECT ps.*, s.id as satuan_id, s.nama_satuan, s.konversi
                                                                          FROM produk_satuan ps 
                                                                          JOIN satuan s ON ps.satuan_id = s.id 
                                                                          WHERE ps.produk_id = $id 
                                                                          ORDER BY ps.is_default DESC, s.nama_satuan";
                                                                $result_ps = $conn->query($sql_ps);
                                                                if ($result_ps && $result_ps->num_rows > 0) {
                                                                    while ($row_ps = $result_ps->fetch_assoc()) {
                                                                        echo "<tr>";
                                                                        echo "<td><strong>" . htmlspecialchars($row_ps['nama_satuan']) . "</strong></td>";
                                                                        echo "<td>" . intval($row_ps['konversi']) . " pcs</td>";
                                                                        echo "<td>";
                                                                        if ($row_ps['is_default']) {
                                                                            echo "<input type='number' class='form-control form-control-sm' style='max-width:120px;' value='" . intval($row_ps['harga_jual']) . "' readonly>";
                                                                        } else {
                                                                            // Non-default: show price with edit button
                                                                            $hargaDisplay = number_format($row_ps['harga_jual'], 0, ',', '.');
                                                                            echo "<span style='display:flex; gap:6px; align-items:center;'>";
                                                                            echo "<span>Rp " . $hargaDisplay . "</span>";
                                                                            echo "<button type=\"button\" class=\"btn btn-sm btn-warning\" onclick=\"editHargaSatuanModal(" . $row_ps['id'] . ", " . $id . ", " . $row_ps['satuan_id'] . ", " . $row_ps['harga_jual'] . ")\" title=\"Edit harga\"><i class=\"fas fa-edit\"></i></button>";
                                                                            echo "</span>";
                                                                        }
                                                                        echo "</td>";
                                                                        echo "<td><code>" . ($row_ps['barcode'] ? htmlspecialchars($row_ps['barcode']) : '-') . "</code></td>";
                                                                        echo "<td class='text-center'>";
                                                                        if ($row_ps['is_default']) {
                                                                            echo "<span class='badge bg-success'>✓ Default</span>";
                                                                        } else {
                                                                            echo "<button type='button' class='btn btn-sm btn-outline-secondary' onclick='setDefaultSatuanEditKP(" . $row_ps['id'] . ", " . $id . ")'>Set Default</button>";
                                                                        }
                                                                        echo "</td>";
                                                                        echo "<td class='text-center'><button type='button' class='btn btn-sm btn-danger' onclick='hapusSatuanEditKP(" . $row_ps['id'] . ", " . $id . ")'><i class='fas fa-trash'></i></button></td>";
                                                                        echo "</tr>";
                                                                    }
                                                                } else {
                                                                    echo "<tr><td colspan='6' class='text-center text-muted'><em style='font-size: 0.8rem;'>Kosong</em></td></tr>";
                                                                }
                                                                $result_ps->free();
                                                                ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mt-2 d-flex justify-content-end">
                                                <button type="submit" class="btn btn-success btn-sm" style="font-size: 0.85rem;">
                                                    <i class="fas fa-save"></i> Simpan Satuan
                                                </button>
                                            </div>

                                            <div class="mt-2">
                                                <button type="submit" class="btn btn-success btn-sm me-2 btn-submit-edit" data-product-id="<?php echo $id; ?>" style="font-size: 0.85rem;">
                                                    <i class="fa fa-save"></i> Simpan
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleEdit(<?php echo $id; ?>)" style="font-size: 0.85rem;">
                                                    <i class="fa fa-times"></i> Batal
                                                </button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo "<tr><td colspan='7' class='text-center'>Tidak ada produk</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Kategori Global -->
    <div class="modal fade" id="modalTambahKategoriGlobal" tabindex="-1" aria-labelledby="modalTambahKategoriLabel" aria-hidden="true">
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

    <!-- Modal Tambah Produk -->
        <div class="modal fade" id="modalTambahProduk" tabindex="-1" aria-labelledby="modalTambahProdukLabel" aria-hidden="true">
      <div class="modal-dialog modal-lg" style="max-width: 700px;">
                <div class="modal-content font-aria-readable">
          <div class="modal-header">
            <h5 class="modal-title" id="modalTambahProdukLabel">Tambah Produk</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form method="post" action="add_product.php" id="formTambahProduk">
          <div class="modal-body" style="padding: 1rem;">
            <h6 class="border-bottom pb-1 mb-2" style="font-size: 0.95rem;"><i class="fas fa-box"></i> Data Produk</h6>
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kode <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="kode" placeholder="BR001" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama Produk <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="nama" placeholder="Beras Premium" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                    <input type="text" class="form-control form-control-sm" name="barcode" placeholder="Barcode">
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kategori</label>
                    <div class="input-group input-group-sm">
                        <select class="form-control form-control-sm" name="kategori_id" id="kategoriSelectTambah">
                            <option value="">-- Pilih Kategori --</option>
                            <?php
                            $res = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
                            if ($res) {
                                while ($k = $res->fetch_assoc()) {
                                    echo "<option value='" . $k['id'] . "'>" . htmlspecialchars($k['nama']) . "</option>";
                                }
                            }
                            ?>
                        </select>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openTambahKategoriModal('kategoriSelectTambah')" title="Tambah kategori">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Beli <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm" name="harga_beli" id="hargaBeliTambah" placeholder="0" step="0.01" required>
                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Jual <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm" name="harga_jual" id="hargaJualTambah" placeholder="0" step="0.01" required>
                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Stok <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm" name="stok" placeholder="0" required>
                </div>
            </div>

            <!-- Multisatuan Section - Kasir Pintar Style -->
            <h6 class="border-bottom pb-1 mb-2 mt-2" style="font-size: 0.95rem;"><i class="fas fa-balance-scale"></i> Multi Satuan</h6>
            
            <!-- Satuan Terkecil -->
            <div class="card mb-2">
                <div class="card-body" style="padding: 0.75rem;">
                    <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box"></i> Satuan Terkecil</h6>
                    <div class="row g-2">
                        <div class="col-md-9">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan <span class="text-danger">*</span></label>
                            <select class="form-control form-control-sm" id="satuanTerkecilSelect" name="satuan_terkecil_nama" onchange="updateSatuanTerkecilDisplay()">
                                <option value="">-- Pilih atau Ketik Satuan Baru --</option>
                                <?php
                                $res_satuan = $conn->query("SELECT id, nama_satuan FROM satuan ORDER BY nama_satuan");
                                if ($res_satuan) {
                                    while ($sat = $res_satuan->fetch_assoc()) {
                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "'>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                    }
                                }
                                ?>
                            </select>
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Unit dasar stok</small>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalTambahSatuan" style="font-size: 0.8rem;">
                                <i class="fas fa-plus"></i> Satuan Baru
                            </button>
                        </div>
                    </div>
                    <div class="row g-2 mt-2">
                        <div class="col-md-12">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode Satuan (Opsional)</label>
                            <input type="text" class="form-control form-control-sm" id="satuanTerkecilBarcode" placeholder="Barcode untuk satuan terkecil">
                        </div>
                    </div>
                    <div class="alert alert-success mt-2 mb-0 py-2" style="font-size: 0.8rem;">
                        <i class="fas fa-check-circle"></i> Harga: <strong><span id="labelSatuanTerkecil">pcs</span></strong> = Harga Jual
                    </div>
                </div>
            </div>

            <!-- Form Tambah Satuan Konversi Inline -->
            <div class="card mb-2">
                <div class="card-header bg-light py-1">
                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-plus-circle"></i> Satuan Konversi</h6>
                </div>
                <div class="card-body" style="padding: 0.75rem;">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                            <input type="text" class="form-control form-control-sm" id="inputNamaSatuan" placeholder="Dus, Karton">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                            <input type="text" class="form-control form-control-sm" id="inputBarcodeSatuan" placeholder="Scan">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Jml</label>
                            <input type="number" class="form-control form-control-sm" id="inputJumlahKonversi" placeholder="12" min="1" step="1">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga</label>
                            <input type="number" class="form-control form-control-sm" id="inputHargaSatuan" placeholder="Auto" step="0.01">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                            <button type="button" class="btn btn-primary btn-sm w-100" onclick="simpanSatuanKonversi()" style="font-size: 0.8rem;">
                                <i class="fas fa-plus"></i> Tambah
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Satuan -->
            <div class="card">
                <div class="card-header bg-light py-1">
                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-layer-group"></i> Daftar Satuan</h6>
                </div>
                <div class="card-body" style="padding: 0.75rem;">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="tableSatuanTambah" style="font-size: 0.85rem;">
                            <thead class="table-light">
                                <tr>
                                    <th width="25%">Satuan</th>
                                    <th width="12%">Jml</th>
                                    <th width="18%">Harga</th>
                                    <th width="18%">Barcode</th>
                                    <th width="12%">Default</th>
                                    <th width="15%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="text-center text-muted">
                                    <td colspan="6"><em style="font-size: 0.8rem;">Kosong</em></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Hidden input to store satuan data -->
                        <input type="hidden" name="satuan_data" id="satuanDataTambah" value="[]">
                        <input type="hidden" name="satuan_terkecil_nama" id="hiddenSatuanTerkecilNama">
                        <input type="hidden" name="satuan_terkecil_barcode" id="hiddenSatuanTerkecilBarcode">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success" onclick="return prepareFormSubmit()"><i class="fas fa-save"></i> Simpan Produk</button>
          </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteConfirmModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Konfirmasi Hapus</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus produk ini?</p>
                    <small class="text-muted">Catatan: Produk yang masih memiliki data satuan atau transaksi tidak dapat dihapus.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Price Validation Error Modal -->
    <div class="modal fade" id="priceErrorModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-times-circle"></i> Validasi Harga Gagal</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger mb-0" role="alert">
                        <strong>Harga jual tidak boleh lebih kecil dari harga modal!</strong>
                        <p class="mt-2 mb-0" id="priceErrorMessage"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Perbaiki Harga</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
    const deleteConfirmModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
    const priceErrorModal = new bootstrap.Modal(document.getElementById('priceErrorModal'));
    let pendingDeleteId = null;

    function hapusProduk(id) {
        pendingDeleteId = id;
        deleteConfirmModal.show();
    }

    function confirmDelete() {
        if (pendingDeleteId) {
            window.location.href = 'delete_product.php?id=' + pendingDeleteId;
        }
    }
    
    function toggleEdit(id) {
        console.log('Toggle edit for ID:', id);
        var displayRow = document.getElementById('row-' + id);
        var editRow = document.getElementById('edit-row-' + id);
        
        if (!editRow) {
            console.error('Edit row not found for id:', id);
            alert('Error: Form edit tidak ditemukan');
            return;
        }
        
        // Toggle visibility
        editRow.classList.toggle('d-none');
        
        // Log status
        var isVisible = !editRow.classList.contains('d-none');
        console.log('Edit form is now ' + (isVisible ? 'visible' : 'hidden'));
    }

    // Price validation for inline edit forms
    document.addEventListener('DOMContentLoaded', function() {
        console.log('=== Product Page Loaded ===');
        console.log('Bootstrap loaded:', typeof bootstrap !== 'undefined');
        console.log('Modal element:', document.getElementById('modalTambahProduk') ? 'Found' : 'NOT FOUND');
        
        // Count rows
        var rows = document.querySelectorAll('tbody tr:not(.d-none)');
        console.log('Total product rows:', rows.length / 2); // Dibagi 2 karena ada edit row
        
        // Test buttons
        var editButtons = document.querySelectorAll('.btn-info');
        var deleteButtons = document.querySelectorAll('.btn-danger');
        console.log('Edit buttons:', editButtons.length);
        console.log('Delete buttons:', deleteButtons.length);

        // Attach confirm delete listener
        document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
            confirmDelete();
        });

        // Add price validation to submit buttons in edit forms
        var submitButtons = document.querySelectorAll('.btn-submit-edit');
        submitButtons.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                var productId = this.getAttribute('data-product-id');
                var editRow = document.getElementById('edit-row-' + productId);
                var hargaBeli = parseFloat(editRow.querySelector('.harga-beli-input').value);
                var hargaJual = parseFloat(editRow.querySelector('.harga-jual-input').value);

                if (hargaJual < hargaBeli) {
                    e.preventDefault();
                    document.getElementById('priceErrorMessage').textContent = 
                        'Harga jual (Rp ' + hargaJual.toLocaleString('id-ID') + ') tidak boleh lebih kecil dari harga modal (Rp ' + hargaBeli.toLocaleString('id-ID') + ')';
                    priceErrorModal.show();
                    return false;
                }
            });
        });

        // Real-time validation on price input change
        var priceInputs = document.querySelectorAll('.harga-beli-input, .harga-jual-input');
        priceInputs.forEach(function(input) {
            input.addEventListener('input', function() {
                var productId = this.getAttribute('data-product-id');
                var editRow = document.getElementById('edit-row-' + productId);
                var hargaBeli = parseFloat(editRow.querySelector('.harga-beli-input').value);
                var hargaJual = parseFloat(editRow.querySelector('.harga-jual-input').value);
                
                // Add visual feedback
                if (hargaJual < hargaBeli && !isNaN(hargaBeli) && !isNaN(hargaJual)) {
                    editRow.querySelector('.harga-jual-input').classList.add('is-invalid');
                    editRow.querySelector('.harga-beli-input').classList.add('is-invalid');
                } else {
                    editRow.querySelector('.harga-jual-input').classList.remove('is-invalid');
                    editRow.querySelector('.harga-beli-input').classList.remove('is-invalid');
                }

                const defaultPriceEl = editRow.querySelector('.harga-satuan-default');
                if (defaultPriceEl && !isNaN(hargaJual)) {
                    defaultPriceEl.textContent = 'Rp ' + hargaJual.toLocaleString('id-ID');
                }

                // Reload satuan table when price changes (untuk update harga satuan terkecil)
                if (this.classList.contains('harga-jual-input') && !isNaN(hargaJual)) {
                    reloadSatuanTableEditKP(productId);
                }
            });
        });
    });
    </script>
    
    <script>
    // ===== KASIR PINTAR STYLE MULTISATUAN (INLINE FORM) =====
    let satuanListTambah = [];
    
    // Update label satuan terkecil saat diubah
    document.addEventListener('change', function(e) {
        if (e.target.id === 'satuanTerkecilSelect') {
            updateSatuanTerkecilDisplay();
        }
    });
    
    // Auto calculate harga saat jumlah berubah
    document.addEventListener('input', function(e) {
        if (e.target.id === 'inputJumlahKonversi') {
            autoCalculateHargaInline();
        }
    });
    
    // Auto calculate dari harga jual terkecil
    document.addEventListener('input', function(e) {
        if (e.target.id === 'hargaJualTambah') {
            autoCalculateHargaInline();
            renderSatuanTableKasirPintar();
        }
    });

    document.addEventListener('change', function(e) {
        if (e.target.id === 'hargaJualTambah') {
            renderSatuanTableKasirPintar();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.id === 'inputHargaSatuan') {
            e.target.setAttribute('data-manual', '1');
        }
        if (e.target.id === 'satuanTerkecilBarcode') {
            const hiddenBarcode = document.getElementById('hiddenSatuanTerkecilBarcode');
            if (hiddenBarcode) {
                hiddenBarcode.value = e.target.value || '';
            }
            renderSatuanTableKasirPintar();
        }
    });
    
    function autoCalculateHargaInline() {
        const jumlah = parseFloat(document.getElementById('inputJumlahKonversi').value) || 0;
        const hargaJualTerkecil = getNumericInputValue(document.getElementById('hargaJualTambah'));
        const hargaInput = document.getElementById('inputHargaSatuan');
        const manual = hargaInput?.getAttribute('data-manual') === '1';
        
        if (!manual && jumlah > 0 && hargaJualTerkecil > 0) {
            const hargaHitung = jumlah * hargaJualTerkecil;
            document.getElementById('inputHargaSatuan').value = hargaHitung.toFixed(0);
        } else if (!manual) {
            document.getElementById('inputHargaSatuan').value = '';
        }
    }
    
    // Simpan satuan konversi dari form inline
    function simpanSatuanKonversiInline() {
        const namaSatuan = document.getElementById('inputNamaSatuan').value.trim();
        const jumlahKonversi = parseFloat(document.getElementById('inputJumlahKonversi').value);
        const hargaJual = parseFloat(document.getElementById('inputHargaSatuan').value);
        const barcode = document.getElementById('inputBarcodeSatuan').value.trim();
        const unitTerkecil = getSatuanTerkecilNama();
        
        // Validasi
        if (!namaSatuan) {
            alert('Masukkan nama satuan');
            document.getElementById('inputNamaSatuan').focus();
            return;
        }
        
        if (!jumlahKonversi || jumlahKonversi <= 0) {
            alert('Masukkan jumlah yang valid');
            document.getElementById('inputJumlahKonversi').focus();
            return;
        }
        
        if (!hargaJual || hargaJual <= 0) {
            alert('Harga tidak valid. Pastikan Harga Jual produk sudah diisi');
            return;
        }
        
        // Check duplikat nama
        if (satuanListTambah.find(s => s.nama_satuan.toLowerCase() === namaSatuan.toLowerCase())) {
            alert('Satuan dengan nama "' + namaSatuan + '" sudah ada');
            return;
        }
        
        // Tambah ke array
        satuanListTambah.push({
            nama_satuan: namaSatuan,
            jumlah_konversi: jumlahKonversi,
            harga_jual: hargaJual,
            barcode: barcode,
            is_default: 0
        });
        
        // Render table
        renderSatuanTableKasirPintar();
        
        // Reset form inline
        document.getElementById('inputNamaSatuan').value = '';
        document.getElementById('inputJumlahKonversi').value = '';
        document.getElementById('inputHargaSatuan').value = '';
        document.getElementById('inputHargaSatuan').removeAttribute('data-manual');
        document.getElementById('inputBarcodeSatuan').value = '';
        document.getElementById('inputNamaSatuan').focus();
    }
    
    // Render tabel satuan (Kasir Pintar style)
    function getSatuanTerkecilNama() {
        const select = document.getElementById('satuanTerkecilSelect');
        return (select && select.value) ? select.value : (document.getElementById('hiddenSatuanTerkecilNama')?.value || 'pcs');
    }

    function getNumericInputValue(el) {
        if (!el) return 0;
        const raw = String(el.value || '').replace(/[^0-9.-]/g, '');
        const parsed = parseFloat(raw);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function renderSatuanTableKasirPintar() {
        const tbody = document.querySelector('#tableSatuanTambah tbody');
        const unitTerkecil = getSatuanTerkecilNama();
        const hargaJualTerkecil = getNumericInputValue(document.getElementById('hargaJualTambah'));
        const barcodeTerkecil = document.getElementById('satuanTerkecilBarcode').value || '-';

        let html = '';
        if (unitTerkecil) {
            html += `
                <tr>
                    <td><strong>${unitTerkecil}</strong></td>
                    <td>1</td>
                    <td>
                        <input type="number" class="form-control form-control-sm" style="max-width:120px;" value="${hargaJualTerkecil}" readonly>
                    </td>
                    <td><code>${barcodeTerkecil || '-'}</code></td>
                    <td class="text-center"><span class="badge bg-success">✓ Default</span></td>
                    <td class="text-center"><span class="text-muted">-</span></td>
                </tr>
            `;
        }

        if (satuanListTambah.length === 0) {
            if (html) {
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = '<tr class="text-center text-muted"><td colspan="6"><em>Belum ada satuan konversi ditambahkan</em></td></tr>';
            }
            document.getElementById('satuanDataTambah').value = '[]';
            return;
        }

        satuanListTambah.forEach((item, index) => {
            html += `
                <tr>
                    <td><strong>${item.nama_satuan}</strong></td>
                    <td>${item.jumlah_konversi} ${unitTerkecil}</td>
                    <td>
                        <input type="number" class="form-control form-control-sm" style="max-width:120px;" value="${item.harga_jual}" oninput="updateHargaSatuanKP(${index}, this.value)">
                    </td>
                    <td><code>${item.barcode || '-'}</code></td>
                    <td class="text-center">
                        ${item.is_default ? '<span class="badge bg-success">✓ Default</span>' : 
                        '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="setDefaultSatuanKP(' + index + ')">Set Default</button>'}
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-danger" onclick="hapusSatuanKP(${index})" title="Hapus">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
        tbody.innerHTML = html;
        
        // Update hidden input with satuan data
        document.getElementById('satuanDataTambah').value = JSON.stringify(satuanListTambah);
    }

    function updateHargaSatuanKP(index, value) {
        const parsed = parseFloat(value) || 0;
        if (satuanListTambah[index]) {
            satuanListTambah[index].harga_jual = parsed;
            document.getElementById('satuanDataTambah').value = JSON.stringify(satuanListTambah);
        }
    }
    
    function hapusSatuanKP(index) {
        if (confirm('Hapus satuan "' + satuanListTambah[index].nama_satuan + '"?')) {
            const wasDefault = satuanListTambah[index].is_default;
            satuanListTambah.splice(index, 1);
            
            // Jika yang dihapus adalah default, set first sebagai default
            if (wasDefault && satuanListTambah.length > 0) {
                satuanListTambah[0].is_default = 1;
            }
            
            renderSatuanTableKasirPintar();
        }
    }
    
    function setDefaultSatuanKP(index) {
        satuanListTambah.forEach((item, i) => {
            item.is_default = (i === index) ? 1 : 0;
        });
        renderSatuanTableKasirPintar();
    }
    
        // Prepare form data before submit
            function prepareFormSubmit() {
            // Copy satuan terkecil data to hidden inputs - read from dropdown
            document.getElementById('hiddenSatuanTerkecilNama').value = document.getElementById('satuanTerkecilSelect').value || 'pcs';
            document.getElementById('hiddenSatuanTerkecilBarcode').value = document.getElementById('satuanTerkecilBarcode').value || '';
                // Ensure satuan list is serialized to hidden input
                document.getElementById('satuanDataTambah').value = JSON.stringify(satuanListTambah || []);
            return true; // Allow form submit
        }
    
    // Reset saat modal produk ditutup
    document.getElementById('modalTambahProduk').addEventListener('hidden.bs.modal', function() {
        satuanListTambah = [];
        renderSatuanTableKasirPintar();
        document.getElementById('formTambahProduk').reset();
        document.getElementById('satuanTerkecilSelect').value = '';
        document.getElementById('labelSatuanTerkecil').textContent = 'pcs';
        document.getElementById('hiddenSatuanTerkecilNama').value = '';
        document.getElementById('hiddenSatuanTerkecilBarcode').value = '';
    });

    document.getElementById('modalTambahProduk').addEventListener('shown.bs.modal', function() {
        renderSatuanTableKasirPintar();
    });
    </script>
    
    <!-- Removed legacy quick unit form scripts -->
    <script>
    // NOTE: legacy quick-unit listeners removed to avoid conflicts with Kasir Pintar multisatuan UI
    /* OLD MULTISATUAN FUNCTIONS - DEPRECATED
    function calculateHargaSatuan() {
        const satuanSelect = document.getElementById('addSatuanSelect');
        const selectedOption = satuanSelect.options[satuanSelect.selectedIndex];
        const hargaJual = parseFloat(document.getElementById('hargaJualTambah').value) || 0;
        
        if (selectedOption && selectedOption.value && hargaJual > 0) {
            const berat = parseFloat(selectedOption.getAttribute('data-berat')) || 1;
            const hargaJualSatuan = hargaJual * berat;
            document.getElementById('addHargaSatuan').value = hargaJualSatuan.toFixed(2);
        }
    }

    function tambahSatuanToTable() {
        const satuanSelect = document.getElementById('addSatuanSelect');
        const selectedOption = satuanSelect.options[satuanSelect.selectedIndex];
        const hargaSatuan = parseFloat(document.getElementById('addHargaSatuan').value);

        if (!selectedOption || !selectedOption.value) {
            alert('Pilih satuan terlebih dahulu');
            return;
        }

        if (!hargaSatuan || hargaSatuan <= 0) {
            alert('Masukkan harga satuan yang valid');
            return;
        }

        const satuanId = selectedOption.value;
        const namaSatuan = selectedOption.getAttribute('data-nama');
        const konversi = parseFloat(selectedOption.getAttribute('data-berat'));

        // Check if satuan already exists
        if (satuanListTambah.find(s => s.satuan_id == satuanId)) {
            alert('Satuan ini sudah ditambahkan');
            return;
        }

        // Add to list
        const isDefault = satuanListTambah.length === 0 ? 1 : 0;
        satuanListTambah.push({
            satuan_id: satuanId,
            nama_satuan: namaSatuan,
            konversi: konversi,
            harga_jual: hargaSatuan,
            is_default: isDefault
        });

        // Update table
        renderSatuanTableTambah();

        // Reset form
        satuanSelect.value = '';
        document.getElementById('addHargaSatuan').value = '';
    }

    function renderSatuanTableTambah() {
        const tbody = document.querySelector('#tableSatuanTambah tbody');
        
        if (satuanListTambah.length === 0) {
            tbody.innerHTML = '<tr class="text-center text-muted"><td colspan="5"><em>Belum ada satuan ditambahkan</em></td></tr>';
            document.getElementById('satuanDataTambah').value = '[]';
            return;
        }

        let html = '';
        satuanListTambah.forEach((item, index) => {
            const konversiDisplay = (item.konversi == Math.floor(item.konversi)) ? item.konversi : item.konversi.toFixed(3).replace(/\.?0+$/, '');
            html += \`
                <tr>
                    <td>\${item.nama_satuan}</td>
                    <td>×\${konversiDisplay}</td>
                    <td>Rp \${parseFloat(item.harga_jual).toLocaleString('id-ID')}</td>
                    <td class="text-center">
                        \${item.is_default ? '<span class="badge bg-success">Default</span>' : 
                        '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="setDefaultSatuanTambah(' + index + ')">Set Default</button>'}
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-danger" onclick="hapusSatuanTambah(\${index})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            \`;
        });
        tbody.innerHTML = html;

        // Update hidden input
        document.getElementById('satuanDataTambah').value = JSON.stringify(satuanListTambah);
    }

    function hapusSatuanTambah(index) {
        if (confirm('Hapus satuan ini?')) {
            // If deleting default, set first remaining as default
            const wasDefault = satuanListTambah[index].is_default;
            satuanListTambah.splice(index, 1);
            
            if (wasDefault && satuanListTambah.length > 0) {
                satuanListTambah[0].is_default = 1;
            }
            
            renderSatuanTableTambah();
        }
    }

    function setDefaultSatuanTambah(index) {
        satuanListTambah.forEach((item, i) => {
            item.is_default = (i === index) ? 1 : 0;
        });
        renderSatuanTableTambah();
    }
    */ // END OLD FUNCTIONS

    // ===== Multi Satuan Management for Edit Product Form (Kasir Pintar Style) =====
    
    // Auto-fill satuan terkecil barcode with main product barcode when form loads
    document.addEventListener('DOMContentLoaded', function() {
        const editForms = document.querySelectorAll('.form-edit-produk');
        editForms.forEach(form => {
            const mainBarcodeInput = form.querySelector('input[name="kode_bar"]');
            const satuanBarcodeInputs = form.querySelectorAll('.satuanTerkecilBarcodeEdit');
            
            satuanBarcodeInputs.forEach(satBarcodeInput => {
                if (mainBarcodeInput && mainBarcodeInput.value) {
                    satBarcodeInput.value = mainBarcodeInput.value;
                }
            });
        });
    });
    
    // Sync satuan dropdown to hidden input before form submission
    document.addEventListener('submit', function(e) {
        if (e.target.classList.contains('form-edit-produk')) {
            const productId = e.target.getAttribute('data-product-id');
            const satuanSelect = e.target.querySelector('.satuanTerkecilSelectEdit[data-product-id="' + productId + '"]');
            const hiddenInput = e.target.querySelector('.hiddenSatuanDefaultEdit[data-product-id="' + productId + '"]');
            if (satuanSelect && hiddenInput) {
                hiddenInput.value = satuanSelect.value || 'pcs';
            }
        }
    });
    
    // Sync satuan terkecil barcode when main barcode changes
    document.addEventListener('input', function(e) {
        if (e.target.getAttribute('name') === 'kode_bar') {
            const editForm = e.target.closest('.form-edit-produk');
            if (editForm) {
                const satuanBarcodeInputs = editForm.querySelectorAll('.satuanTerkecilBarcodeEdit');
                satuanBarcodeInputs.forEach(satBarcodeInput => {
                    satBarcodeInput.value = e.target.value;
                });
            }
        }
    });
    
    // Update satuan terkecil label when user changes it
    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('satuanTerkecilNamaEdit')) {
            const productId = e.target.getAttribute('data-product-id');
            const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
            if (label) {
                label.textContent = e.target.value || 'pcs';
            }
        }
    });

    // Auto calculate harga satuan konversi when jumlah changes
    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('inputJumlahKonversiEdit')) {
            const productId = e.target.getAttribute('data-product-id');
            const hargaJualInput = document.querySelector('.harga-jual-input[data-product-id="' + productId + '"]');
            const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
            
            if (hargaJualInput && inputHargaSatuan) {
                const jumlah = parseFloat(e.target.value) || 0;
                const hargaJual = parseFloat(hargaJualInput.value) || 0;
                const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
                if (!manual) {
                    const hargaSatuan = jumlah * hargaJual;
                    inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
                }
            }
        }
    });

    // Also update when harga jual changes (for edit form)
    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('harga-jual-input')) {
            const productId = e.target.getAttribute('data-product-id');
            const inputJumlah = document.querySelector('.inputJumlahKonversiEdit[data-product-id="' + productId + '"]');
            const inputHargaSatuan = document.querySelector('.inputHargaSatuanEdit[data-product-id="' + productId + '"]');
            
            if (inputJumlah && inputHargaSatuan) {
                const jumlah = parseFloat(inputJumlah.value) || 0;
                const hargaJual = parseFloat(e.target.value) || 0;
                const manual = inputHargaSatuan.getAttribute('data-manual') === '1';
                if (!manual) {
                    const hargaSatuan = jumlah * hargaJual;
                    inputHargaSatuan.value = hargaSatuan > 0 ? hargaSatuan.toFixed(2) : '';
                }
            }
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('inputHargaSatuanEdit')) {
            e.target.setAttribute('data-manual', '1');
        }
    });

    // Add satuan konversi to product (Kasir Pintar style)
    // Unified add/save satuan function used by both Add Product and Edit Product forms
    function simpanSatuanKonversi(productId) {
        if (productId) {
            // Edit-product flow: collect inputs scoped to productId and send AJAX to server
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

            // Check duplicates in existing table rows
            const existingRows = document.querySelectorAll('#tbodySatuanEditKP' + productId + ' tr');
            for (let row of existingRows) {
                const satuanName = row.querySelector('td:first-child')?.textContent.trim();
                if (satuanName && satuanName.toLowerCase() === namaSatuan.toLowerCase()) {
                    alert('Satuan dengan nama ini sudah ditambahkan');
                    return;
                }
            }

            fetch('add_satuan_to_product.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'produk_id=' + productId + '&nama_satuan=' + encodeURIComponent(namaSatuan) + '&barcode=' + encodeURIComponent(barcode) + '&konversi=' + jumlah + '&harga_jual=' + hargaSatuan
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    reloadSatuanTableEditKP(productId);
                    inputNamaSatuan.value = '';
                    if (inputBarcode) inputBarcode.value = '';
                    inputJumlah.value = '';
                    inputHargaSatuan.value = '';
                    inputHargaSatuan.removeAttribute('data-manual');
                    inputNamaSatuan.focus();
                } else {
                    alert(data.message || 'Gagal menambah satuan');
                }
            })
            .catch(error => { console.error('Error:', error); alert('Terjadi kesalahan saat menambah satuan'); });
        } else {
            // Add-product flow (no productId yet): collect from add modal and store client-side
            const namaSatuan = document.getElementById('inputNamaSatuan').value.trim();
            const jumlahKonversi = parseFloat(document.getElementById('inputJumlahKonversi').value);
            const hargaJual = parseFloat(document.getElementById('inputHargaSatuan').value);
            const barcode = document.getElementById('inputBarcodeSatuan').value.trim();
            const unitTerkecil = getSatuanTerkecilNama();

            if (!unitTerkecil) { alert('Pilih satuan terkecil terlebih dahulu'); document.getElementById('satuanTerkecilSelect').focus(); return; }
            if (!parseFloat(document.getElementById('hargaJualTambah').value)) { alert('Harga jual produk wajib diisi'); document.getElementById('hargaJualTambah').focus(); return; }

            if (!namaSatuan) { alert('Masukkan nama satuan'); document.getElementById('inputNamaSatuan').focus(); return; }
            if (!jumlahKonversi || jumlahKonversi <= 0) { alert('Masukkan jumlah yang valid'); document.getElementById('inputJumlahKonversi').focus(); return; }
            if (!hargaJual || hargaJual <= 0) { alert('Harga tidak valid. Pastikan Harga Jual produk sudah diisi'); return; }

            if (satuanListTambah.find(s => s.nama_satuan.toLowerCase() === namaSatuan.toLowerCase())) { alert('Satuan dengan nama "' + namaSatuan + '" sudah ada'); return; }

            satuanListTambah.push({ nama_satuan: namaSatuan, jumlah_konversi: jumlahKonversi, harga_jual: hargaJual, barcode: barcode, is_default: 0 });
            renderSatuanTableKasirPintar();

            document.getElementById('inputNamaSatuan').value = '';
            document.getElementById('inputJumlahKonversi').value = '';
            document.getElementById('inputHargaSatuan').value = '';
            document.getElementById('inputBarcodeSatuan').value = '';
            document.getElementById('inputNamaSatuan').focus();
        }
    }

    // Reload satuan table for edit form
    function reloadSatuanTableEditKP(productId) {
        fetch('get_product_satuan.php?produk_id=' + productId)
        .then(response => response.text())
        .then(html => {
            const tbody = document.getElementById('tbodySatuanEditKP' + productId);
            if (tbody) {
                tbody.innerHTML = html;
            }
        })
        .catch(error => {
            console.error('Error:', error);
        });
    }

    // Edit harga satuan dengan modal/prompt
    function editHargaSatuanModal(psId, productId, satuanId, currentHarga) {
        console.log('editHargaSatuanModal called:', {psId, productId, satuanId, currentHarga});
        
        const newHarga = prompt('Edit harga satuan (Rp):', currentHarga);
        console.log('User input:', newHarga);
        
        if (newHarga === null) return; // User cancel
        
        const parsedHarga = parseInt(newHarga) || 0;
        console.log('Parsed harga:', parsedHarga);
        
        if (parsedHarga <= 0) {
            alert('Harga harus lebih dari 0');
            return;
        }
        
        // Send to server
        const fetchBody = 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + parsedHarga;
        console.log('Fetch body:', fetchBody);
        
        fetch('process_produk_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: fetchBody
        })
        .then(response => {
            console.log('Response status:', response.status);
            return response.json();
        })
        .then(data => {
            console.log('Response data:', data);
            if (data.success) {
                // Reload daftar satuan
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menyimpan harga satuan');
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    }

    // Delete satuan from product (edit form)
    function hapusSatuanEditKP(psId, productId) {
        if (!confirm('Hapus satuan ini?')) return;
        
        fetch('delete_satuan_from_product.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + psId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menghapus satuan');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat menghapus satuan');
        });
    }

    // Add satuan konversi to product (edit form)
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

    // Set default satuan for product (edit form)
    function setDefaultSatuanEditKP(psId, productId) {
        fetch('set_default_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + psId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal set default');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat set default');
        });
    }

    function simpanHargaSatuanEdit(productId, satuanId) {
        const input = document.querySelector('.harga-satuan-edit[data-product-id="' + productId + '"][data-satuan-id="' + satuanId + '"]');
        if (!input) return;
        const harga = parseFloat(input.value) || 0;
        if (harga <= 0) { alert('Harga satuan tidak valid'); input.focus(); return; }

        fetch('process_produk_satuan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'produk_id=' + productId + '&satuan_id=' + satuanId + '&harga_jual=' + harga
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Reload daftar satuan setelah save sukses
                reloadSatuanTableEditKP(productId);
            } else {
                alert(data.message || 'Gagal menyimpan harga satuan');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat menyimpan harga satuan');
        });
    }
    </script>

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

    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/products/products.js"></script>
    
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
        
        // Check if satuan already exists (simple check by comparing dropdown options)
        const existingOptions = document.querySelectorAll('[id*="Select"] option');
        const satExists = Array.from(existingOptions).some(opt => 
            opt.value.toLowerCase() === namaSatuan.toLowerCase()
        );
        
        if (satExists) {
            alert('Satuan "' + namaSatuan + '" sudah ada');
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
                // Add to all dropdown selects
                const dropdowns = document.querySelectorAll('[id*="Select"][id*="Satuan"]');
                dropdowns.forEach(dropdown => {
                    if (dropdown.id === 'satuanTerkecilSelect' || dropdown.classList.contains('satuanTerkecilSelectEdit')) {
                        const option = document.createElement('option');
                        option.value = namaSatuan;
                        option.textContent = namaSatuan;
                        // Insert before the last option or at the end
                        const lastOption = dropdown.querySelector('option:last-child');
                        if (lastOption) {
                            dropdown.insertBefore(option, lastOption);
                        } else {
                            dropdown.appendChild(option);
                        }
                    }
                });
                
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
    
    // Update dropdown labels when selection changes
    function updateSatuanTerkecilDisplay() {
        const select = document.getElementById('satuanTerkecilSelect');
        const label = document.getElementById('labelSatuanTerkecil');
        const hiddenNama = document.getElementById('hiddenSatuanTerkecilNama');
        if (label && select) {
            label.textContent = select.value || 'pcs';
        }
        if (hiddenNama && select) {
            hiddenNama.value = select.value || '';
        }
        renderSatuanTableKasirPintar();
    }
    
    function updateSatuanTerkecilDisplayEdit(productId) {
        const select = document.querySelector('.satuanTerkecilSelectEdit[data-product-id="' + productId + '"]');
        const label = document.getElementById('labelSatuanTerkecilEdit' + productId);
        if (label && select) {
            label.textContent = select.value || 'pcs';
        }
    }
    
    // Fungsi untuk membuka modal tambah kategori
    let targetKategoriSelect = '';
    function openTambahKategoriModal(selectId) {
        targetKategoriSelect = selectId;
        const modal = new bootstrap.Modal(document.getElementById('modalTambahKategoriGlobal'));
        modal.show();
    }
    
    // Simpan kategori baru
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
                // Tambahkan ke dropdown target
                if (targetKategoriSelect) {
                    const dropdown = document.getElementById(targetKategoriSelect);
                    if (dropdown) {
                        const option = document.createElement('option');
                        option.value = data.id;
                        option.textContent = namaKategori;
                        option.selected = true;
                        dropdown.appendChild(option);
                    }
                }
                
                // Reset form dan close modal
                document.getElementById('formTambahKategori').reset();
                const modal = bootstrap.Modal.getInstance(document.getElementById('modalTambahKategoriGlobal'));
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
    function extractKgFromName(productName) {
        const match = productName.match(/(\d+(?:\.\d+)?)\s*kg/i);
        return match ? parseFloat(match[1]) : null;
    }

    /**
     * Update harga per kg info for inline edit in products table
     */
    function updatePricePerKgDisplay(productId) {
        const hargaBeliInput = document.querySelector('.harga-beli-input[data-product-id="' + productId + '"]');
        const infoElement = document.getElementById('hargaPerKgEdit' + productId);
        
        if (!hargaBeliInput || !infoElement) return;

        const editRow = document.getElementById('edit-row-' + productId);
        if (!editRow) return;

        const namaInput = editRow.querySelector('input[name="nama"]');
        const productName = namaInput ? namaInput.value : '';
        const modalPrice = parseFloat(hargaBeliInput.value) || 0;

        const kg = extractKgFromName(productName);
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

        const kg = extractKgFromName(productName);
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
    </script>
</body>
</html>