<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'products');

// Pastikan kolom konversi tersedia di tabel satuan
try {
    $colKonv = $conn->query("SHOW COLUMNS FROM satuan LIKE 'konversi'");
    if (!$colKonv || $colKonv->num_rows === 0) {
        $conn->query("ALTER TABLE satuan ADD COLUMN konversi DECIMAL(10,3) NOT NULL DEFAULT 1.000 AFTER nama_satuan");
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Multisatuan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/products/multisatuan.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">

</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2>Kelola Satuan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <!-- Alert Display -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : ($_SESSION['alert']['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'exclamation-circle' : ($_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                <?php echo $_SESSION['alert']['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
        
        <!-- Excel Export / Import Multisatuan Toolbar -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-outline-success btn-sm" onclick="MultisatuanExcel.exportExcel(this)">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="MultisatuanExcel.downloadTemplate()">
                <i class="fas fa-download me-1"></i> Template Excel
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportMultisatuan">
                <i class="fas fa-file-import me-1"></i> Import Excel
            </button>
        </div>

        <!-- Add Unit Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Tambah Satuan Baru</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_satuan.php">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <input type="text" class="form-control" name="nama_satuan" placeholder="Nama Satuan (cth: Dus, Pack, Karung)" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" class="form-control" name="konversi" placeholder="Konversi (cth: 12)" step="0.001" value="1" required title="Faktor konversi ke satuan terkecil (1 satuan = X unit terkecil)">
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control" name="deskripsi" placeholder="Deskripsi (Opsional)">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="action" value="add" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php
        $satuanRows = [];
        $sql = "SELECT * FROM satuan ORDER BY nama_satuan";
        $result = $conn->query($sql);
        if ($result) {
            while ($r = $result->fetch_assoc()) {
                $satuanRows[] = $r;
            }
        }
        ?>

        <!-- Mobile Units Card List (< 768px) -->
        <div class="mobile-only-view mb-4">
            <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                <div class="mobile-crud-toolbar">
                    <div class="mobile-crud-search-wrap">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control" data-crud-search placeholder="Cari nama satuan...">
                        <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="mobile-crud-pills">
                        <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($satuanRows); ?></span></button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif</button>
                    </div>
                </div>
                <div class="mobile-crud-list">
                    <?php foreach ($satuanRows as $row):
                        $isActive = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                        $konversi = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                        $konversiDisplay = ($konversi == floor($konversi)) ? (string)intval($konversi) : rtrim(rtrim(number_format($konversi, 3, '.', ''), '0'), '.');
                        $initials = strtoupper(substr(trim($row['nama_satuan']) ?: 'ST', 0, 2));
                    ?>
                    <div class="mobile-crud-item"
                         data-filter="<?php echo $isActive ? 'active' : 'inactive'; ?>"
                         data-search="<?php echo htmlspecialchars(strtolower($row['nama_satuan'] . ' ' . ($row['deskripsi'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="crud-avatar <?php echo $isActive ? 'tone-primary' : 'tone-dark'; ?>"><?php echo htmlspecialchars($initials); ?></div>
                        <div class="crud-info">
                            <div class="crud-title"><?php echo htmlspecialchars($row['nama_satuan']); ?></div>
                            <div class="crud-sub"><?php echo htmlspecialchars($row['deskripsi'] ?: 'Konversi: ' . $konversiDisplay); ?></div>
                            <div class="crud-badges">
                                <span class="crud-pill-tag <?php echo $isActive ? 'status-success' : 'status-danger'; ?>"><?php echo $isActive ? 'Aktif' : 'Nonaktif'; ?></span>
                                <span class="crud-pill-tag status-info">×<?php echo $konversiDisplay; ?></span>
                            </div>
                            <div class="crud-inline-actions">
                                <button type="button" class="btn btn-warning btn-edit-unit" data-unit='<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>'>
                                    <i class="fas fa-edit me-1"></i> Edit
                                </button>
                                <button type="button" class="btn btn-danger btn-delete-unit" data-id="<?php echo intval($row['id']); ?>">
                                    <i class="fas fa-trash me-1"></i> Hapus
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($satuanRows) ? 'display:block;' : 'display:none;'; ?>">
                        <i class="fas fa-balance-scale"></i>
                        <div class="fw-bold text-dark">Belum ada satuan</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Units Table (Desktop >= 768px) -->
        <div class="card mb-4 desktop-table-hide-mobile">
            <div class="card-header">
                <h5>Daftar Satuan</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nama Satuan</th>
                            <th>Konversi</th>
                            <th>Deskripsi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($satuanRows as $row) {
                            $isActive = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                            $status = $isActive ? 'Aktif' : 'Tidak Aktif';
                            $statusClass = $isActive ? 'success' : 'danger';
                            $konversi = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                            $konversiDisplay = ($konversi == floor($konversi)) ? (string)intval($konversi) : rtrim(rtrim(number_format($konversi, 3, '.', ''), '0'), '.');
                            echo "<tr>";
                            echo "<td data-label='Nama Satuan'><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
                            echo "<td data-label='Konversi'>" . $konversiDisplay . "</td>";
                            echo "<td data-label='Deskripsi'>" . htmlspecialchars($row['deskripsi'] ?: '-') . "</td>";
                            echo "<td data-label='Status'><span class='badge bg-$statusClass'>$status</span></td>";
                            echo "<td data-label='Aksi'>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning btn-edit-unit' title='Edit' data-unit='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i></button>";
                            echo "<button class='btn btn-sm btn-danger btn-delete-unit' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <!-- Product Units Management -->
        <div class="card">
            <div class="card-header">
                <h5>Kelola Harga Produk per Satuan</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_produk_satuan.php" id="productUnitForm">
                    <div class="row g-2 mb-3">
                        <div class="col-md-3">
                            <label class="form-label">Pilih Produk</label>
                            <select class="form-control" name="produk_id" id="produkSelect" required onchange="loadProductUnits()">
                                <option value="">-- Pilih Produk --</option>
                                <?php
                                $hasActiveProduk = false;
                                $colProduk = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
                                if ($colProduk && $colProduk->num_rows > 0) {
                                    $hasActiveProduk = true;
                                }
                                $whereProduk = $hasActiveProduk ? "WHERE is_active = 1" : "";
                                $sql = "SELECT id, nama FROM produk $whereProduk ORDER BY nama";
                                if ($result = $conn->query($sql)) {
                                    while ($row = $result->fetch_assoc()) {
                                        echo "<option value='" . $row['id'] . "'>" . $row['nama'] . "</option>";
                                    }
                                    $result->free();
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pilih Satuan</label>
                            <select class="form-control" name="satuan_id" id="satuanSelect" required onchange="calculatePrice()">
                                <option value="">-- Pilih Satuan --</option>
                                <?php
                                $hasActiveSatuan = false;
                                $colSatuan = $conn->query("SHOW COLUMNS FROM satuan LIKE 'is_active'");
                                if ($colSatuan && $colSatuan->num_rows > 0) {
                                    $hasActiveSatuan = true;
                                }
                                $whereSatuan = $hasActiveSatuan ? "WHERE is_active = 1" : "";
                                $sql = "SELECT * FROM satuan $whereSatuan ORDER BY nama_satuan";
                                if ($result = $conn->query($sql)) {
                                    while ($row = $result->fetch_assoc()) {
                                        $konversi_val = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                                        $konversi_info = ($konversi_val != 1) ? " (×" . (($konversi_val == floor($konversi_val)) ? (string)intval($konversi_val) : rtrim(rtrim(number_format($konversi_val, 3, '.', ''), '0'), '.')) . ")" : "";
                                        
                                        echo "<option value='" . $row['id'] . "' data-konversi='" . $konversi_val . "'>" . htmlspecialchars($row['nama_satuan']) . $konversi_info . "</option>";
                                    }
                                    $result->free();
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Isi / Konversi</label>
                            <input type="number" class="form-control" name="konversi_override" id="konversiOverrideInput" step="0.001" min="0.001" placeholder="Otomatis">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Harga Jual</label>
                            <input type="number" class="form-control" name="harga_jual" id="hargaJual" step="0.01" required>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" name="action" value="add" class="btn btn-success w-100">Tambah</button>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="autoCalculate" checked onchange="toggleAutoCalculate()">
                        <label class="form-check-label" for="autoCalculate">
                            Hitung otomatis berdasarkan harga per kg
                        </label>
                    </div>
                </form>

                <div id="productUnitsTable">
                    <!-- Product units will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    </div> <!-- End main-content -->

    <!-- Edit Unit Modal -->
    <div class="modal fade" id="editUnitModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Satuan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_satuan.php">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editUnitId">
                        <div class="mb-3">
                            <label class="form-label">Nama Satuan</label>
                            <input type="text" class="form-control" name="nama_satuan" id="editNamaSatuan" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Konversi (faktor ke satuan terkecil)</label>
                            <input type="number" class="form-control" name="konversi" id="editKonversi" step="0.001" value="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <input type="text" class="form-control" name="deskripsi" id="editUnitDeskripsi">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="action" value="edit" class="btn btn-primary">Simpan</button>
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
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus satuan ini?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Product Unit Confirmation Modal -->
    <div class="modal fade" id="deleteUnitModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content" style="border: 2px solid #dc3545; border-radius: 15px;">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white; border-radius: 13px 13px 0 0;">
                    <h5 class="modal-title">
                        <i class="fas fa-trash-alt"></i> Hapus Harga Satuan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div style="font-size: 50px; color: #dc3545; margin-bottom: 15px;">
                        <i class="fas fa-balance-scale"></i>
                    </div>
                    <h6 class="mb-3">Hapus harga satuan ini?</h6>
                    <p class="text-muted mb-0" style="font-size: 12px;">
                        <i class="fas fa-info-circle"></i> Data harga satuan akan dihapus permanen
                    </p>
                </div>
                <div class="modal-footer justify-content-center" style="border-top: none;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteUnitBtn">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Set Default Confirmation Modal -->
    <div class="modal fade" id="setDefaultModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content" style="border: 2px solid #28a745; border-radius: 15px;">
                <div class="modal-header" style="background: linear-gradient(135deg, #28a745 0%, #218838 100%); color: white; border-radius: 13px 13px 0 0;">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle"></i> Satuan Default
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div style="font-size: 50px; color: #28a745; margin-bottom: 15px;">
                        <i class="fas fa-star"></i>
                    </div>
                    <h6 class="mb-3">Jadikan satuan ini sebagai default?</h6>
                    <p class="text-muted mb-0" style="font-size: 12px;">
                        <i class="fas fa-info-circle"></i> Satuan ini akan menjadi pilihan utama
                    </p>
                </div>
                <div class="modal-footer justify-content-center" style="border-top: none;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="confirmSetDefaultBtn">
                        <i class="fas fa-check"></i> Ya, Jadikan Default
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Product Unit Modal (sinkron dengan Edit Produk) -->
    <div class="modal fade" id="editProductUnitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-1"></i> Edit Satuan Produk: <span id="epuSatuanTitle"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editProductUnitForm">
                    <div class="modal-body">
                        <input type="hidden" id="epuPsId">
                        <input type="hidden" id="epuProdukId">
                        <div class="mb-3">
                            <label class="form-label">Isi / Konversi Khusus Produk Ini</label>
                            <input type="number" class="form-control" id="epuKonversi" step="0.001" min="0.001" required>
                            <small class="text-muted">Perubahan hanya berlaku untuk produk ini dan tidak mengubah produk lain.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Harga Jual (Rp)</label>
                            <input type="number" class="form-control" id="epuHargaJual" step="1" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Barcode Satuan (Opsional)</label>
                            <input type="text" class="form-control" id="epuBarcode" placeholder="Kosongkan jika tidak diubah">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="epuSaveBtn">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel Multisatuan (dengan Preview & Persetujuan Konflik) -->
    <div class="modal fade mobile-management-modal" id="modalImportMultisatuan" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import Excel Multisatuan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>Unduh template resmi agar format kolom <strong>kode_barang, nama_barang, tipe_satuan, harga, jumlah_per_satuan, satuan_terkecil</strong> sesuai.</span>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="MultisatuanExcel.downloadTemplate()">
                                <i class="fas fa-download me-1"></i> Unduh Template (.xlsx)
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="msImportFileInput">Pilih File Excel (.xlsx, .xls, .csv)</label>
                        <input type="file" class="form-control" id="msImportFileInput" accept=".xlsx,.xls,.csv">
                    </div>

                    <div id="msPreviewContainer" style="display: none;">
                        <div class="mb-2" id="msPreviewSummary"></div>
                        <div class="table-responsive border rounded mb-2" style="max-height: 260px;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Baris</th>
                                        <th>Data</th>
                                        <th>Status</th>
                                        <th>Keterangan Validasi</th>
                                    </tr>
                                </thead>
                                <tbody id="msPreviewTableBody"></tbody>
                            </table>
                        </div>
                        <div class="alert alert-warning py-2 small" id="msConflictApprovalBox" style="display: none;">
                            <div class="fw-bold mb-1"><i class="fas fa-exclamation-triangle me-1"></i> Peringatan Satuan Sudah Digunakan dalam Transaksi</div>
                            <label class="form-check-label d-flex align-items-start gap-2">
                                <input type="checkbox" class="form-check-input mt-1 flex-shrink-0" id="msApproveTxConversionChk">
                                <span>Saya menyetujui perubahan nilai konversi pada satuan yang sudah pernah digunakan dalam transaksi (jika tidak dicentang, baris konflik akan dilewati/ditolak demi keamanan data).</span>
                            </label>
                        </div>
                    </div>

                    <div id="msResultContainer" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-primary fw-bold" id="msBtnCommitImport" disabled>
                        <i class="fas fa-check me-1"></i> Proses Import Data Valid
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/products/multisatuan.js?v=20261214b"></script>
    <script src="../../assets/js/modules/products/multisatuan-excel.js?v=20261214b"></script>
</body>
</html>