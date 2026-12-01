<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Multisatuan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/products/multisatuan.css" rel="stylesheet">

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
        <h2>Kelola Satuan</h2>
        
        <!-- Alert Display -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : ($_SESSION['alert']['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'exclamation-circle' : ($_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                <?php echo $_SESSION['alert']['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
        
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

        <!-- Units Table -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Daftar Satuan</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nama Satuan</th>
                            <th>ID</th>
                            <th>Konversi</th>
                            <th>Deskripsi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "SELECT * FROM satuan ORDER BY nama_satuan";
                        $result = $conn->query($sql);
                        if ($result) {
                            while ($row = $result->fetch_assoc()) {
                                $isActive = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                                $status = $isActive ? 'Aktif' : 'Tidak Aktif';
                                $statusClass = $isActive ? 'success' : 'danger';
                                
                                // Format konversi: hapus trailing zeros dan titik jika tidak ada desimal
                                $konversi = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                                $konversiDisplay = ($konversi == floor($konversi)) ? (string)intval($konversi) : rtrim(rtrim(number_format($konversi, 3, '.', ''), '0'), '.');
                                
                                echo "<tr>";
                                echo "<td data-label='Nama Satuan'><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
                                echo "<td data-label='ID'>#" . $row['id'] . "</td>";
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
                        <div class="col-md-4">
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
                        <div class="col-md-3">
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

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/products/multisatuan.js?v=<?php echo time(); ?>"></script>
    </div> <!-- End main-content -->
</body>
</html>