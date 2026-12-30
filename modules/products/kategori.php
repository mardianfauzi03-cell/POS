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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Kategori - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/products/products.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Kelola Kategori</h2>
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
        
        <!-- Add Category Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Tambah Kategori Baru</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_kategori.php">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nama Kategori</label>
                            <input type="text" class="form-control" name="nama_kategori" placeholder="Nama Kategori" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Deskripsi</label>
                            <input type="text" class="form-control" name="deskripsi" placeholder="Deskripsi">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold">Pajak Penjualan</label>
                            <select class="form-select" name="pajak_penjualan_mode">
                                <option value="inherit">Ikut Global</option>
                                <option value="custom">Persen Khusus</option>
                                <option value="exempt">Bebas Pajak</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold">Tarif (%)</label>
                            <input type="number" step="0.01" min="0" max="100" class="form-control" name="pajak_penjualan_persen" placeholder="Global">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="action" value="add" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Categories List / Table -->
        <?php
        $kategoriRows = [];
        $tenantId = requireValidTenantContext(false);
        $storeId = getCurrentStoreId();
        $sql = "SELECT * FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY id DESC";
        $result = $conn->query($sql);
        if ($result) {
            while ($r = $result->fetch_assoc()) {
                $kategoriRows[] = $r;
            }
        }
        ?>

        <!-- Mobile Card List (< 768px) -->
        <div class="mobile-only-view mb-4">
            <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                <div class="mobile-crud-toolbar">
                    <div class="mobile-crud-search-wrap">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control" data-crud-search placeholder="Cari nama kategori...">
                        <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="mobile-crud-pills">
                        <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($kategoriRows); ?></span></button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif</button>
                    </div>
                </div>
                <div class="mobile-crud-list">
                    <?php foreach ($kategoriRows as $row):
                        $statusValue = isset($row['status']) ? strtolower($row['status']) : null;
                        $activeFlag = $statusValue !== null ? ($statusValue === 'aktif') : (isset($row['is_active']) ? (int)$row['is_active'] === 1 : 1);
                        $status = $activeFlag ? 'Aktif' : 'Nonaktif';
                        $namaKategori = $row['nama_kategori'] ?? ($row['nama'] ?? '');
                        $taxMode = $row['pajak_penjualan_mode'] ?? 'inherit';
                        $taxPct = $row['pajak_penjualan_persen'] ?? null;
                        $taxPlain = $taxMode === 'exempt' ? 'Bebas Pajak' : ($taxMode === 'custom' ? number_format((float)$taxPct, 2, ',', '.') . '%' : 'Pajak Global');
                        $initials = strtoupper(substr(trim($namaKategori) ?: 'KT', 0, 2));
                    ?>
                    <div class="mobile-crud-item"
                         data-filter="<?php echo $activeFlag ? 'active' : 'inactive'; ?>"
                         data-search="<?php echo htmlspecialchars(strtolower($namaKategori . ' ' . ($row['deskripsi'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="crud-avatar <?php echo $activeFlag ? 'tone-info' : 'tone-dark'; ?>"><?php echo htmlspecialchars($initials); ?></div>
                        <div class="crud-info">
                            <div class="crud-title"><?php echo htmlspecialchars($namaKategori); ?></div>
                            <div class="crud-sub"><?php echo htmlspecialchars($row['deskripsi'] ?: 'Tanpa deskripsi'); ?></div>
                            <div class="crud-badges">
                                <span class="crud-pill-tag <?php echo $activeFlag ? 'status-success' : 'status-danger'; ?>"><?php echo $status; ?></span>
                                <span class="crud-pill-tag status-primary"><?php echo htmlspecialchars($taxPlain); ?></span>
                            </div>
                            <div class="crud-inline-actions">
                                <button type="button" class="btn btn-warning btn-edit-category" data-kategori='<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>'>
                                    <i class="fas fa-edit me-1"></i> Edit
                                </button>
                                <button type="button" class="btn btn-danger btn-delete-category" data-id="<?php echo intval($row['id']); ?>">
                                    <i class="fas fa-trash me-1"></i> Hapus
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($kategoriRows) ? 'display:block;' : 'display:none;'; ?>">
                        <i class="fas fa-tags"></i>
                        <div class="fw-bold text-dark">Belum ada kategori</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Desktop Categories Table -->
        <div class="card desktop-table-hide-mobile">
            <div class="card-header">
                <h5>Daftar Kategori</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nama Kategori</th>
                            <th>ID</th>
                            <th>Deskripsi</th>
                            <th>Pajak Penjualan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($kategoriRows as $row) {
                            $statusValue = isset($row['status']) ? strtolower($row['status']) : null;
                            $activeFlag = $statusValue !== null ? ($statusValue === 'aktif') : (isset($row['is_active']) ? (int)$row['is_active'] === 1 : 1);
                            $status = $activeFlag ? 'Aktif' : 'Tidak Aktif';
                            $statusClass = $activeFlag ? 'success' : 'danger';
                            $namaKategori = $row['nama_kategori'] ?? ($row['nama'] ?? '');
                            $taxMode = $row['pajak_penjualan_mode'] ?? 'inherit';
                            $taxPct = $row['pajak_penjualan_persen'] ?? null;
                            $taxLabel = $taxMode === 'exempt'
                                ? '<span class="badge bg-secondary">Bebas Pajak</span>'
                                : ($taxMode === 'custom'
                                    ? '<span class="badge bg-info text-dark">' . number_format((float)$taxPct, 2, ',', '.') . '%</span>'
                                    : '<span class="text-muted small">Ikut Global</span>');
                            echo "<tr>";
                            echo "<td data-label='Nama Kategori'><strong>" . htmlspecialchars($namaKategori) . "</strong></td>";
                            echo "<td data-label='ID'>#" . $row['id'] . "</td>";
                            echo "<td data-label='Deskripsi'>" . htmlspecialchars($row['deskripsi'] ?: '-') . "</td>";
                            echo "<td data-label='Pajak Penjualan'>" . $taxLabel . "</td>";
                            echo "<td data-label='Status'><span class='badge bg-$statusClass'>$status</span></td>";
                            echo "<td data-label='Aksi'>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning btn-edit-category' title='Edit' data-kategori='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i></button>";
                            echo "<button class='btn btn-sm btn-danger btn-delete-category' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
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
    </div>

    <!-- Edit Modal -->
    <div class="modal fade mobile-management-modal" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_kategori.php">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editId">
                        <div class="mb-3">
                            <label class="form-label">Nama Kategori</label>
                            <input type="text" class="form-control" name="nama_kategori" id="editNama" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <input type="text" class="form-control" name="deskripsi" id="editDeskripsi">
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">Pajak Penjualan</label>
                                <select class="form-select" name="pajak_penjualan_mode" id="editPajakMode">
                                    <option value="inherit">Ikut Global</option>
                                    <option value="custom">Persen Khusus</option>
                                    <option value="exempt">Bebas Pajak</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Tarif (%)</label>
                                <input type="number" step="0.01" min="0" max="100" class="form-control" name="pajak_penjualan_persen" id="editPajakPersen" placeholder="Global">
                            </div>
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
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus kategori ini?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/products/kategori.js?v=<?php echo time(); ?>"></script>
</body>
</html>