<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'suppliers'
enforceMenuAccess($conn, 'suppliers');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Supplier - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/suppliers/suppliers.css" rel="stylesheet">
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
            <h2>Kelola Supplier</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <div class="container-fluid mt-4">
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php 
                    if ($_GET['success'] == 1) echo "Supplier berhasil ditambahkan!";
                    elseif ($_GET['success'] == 2) echo "Supplier berhasil dihapus!";
                    elseif ($_GET['success'] == 3) echo "Supplier berhasil diperbarui!";
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php 
                    if ($_GET['error'] == 'used') echo "Gagal: Supplier tidak bisa dihapus karena sudah memiliki data transaksi pembelian.";
                    else echo "Terjadi kesalahan sistem!";
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3>Daftar Supplier</h3>
                <button class="btn btn-primary" onclick="addSupplier()">
                    <i class="fas fa-plus"></i> Tambah Supplier
                </button>
            </div>

            <?php
            $supplierRows = [];
            $sql = "SELECT * FROM pemasok WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY dibuat_pada DESC";
            $result = $conn->query($sql);
            if ($result && $result->num_rows > 0) {
                while ($r = $result->fetch_assoc()) {
                    $supplierRows[] = $r;
                }
            }
            ?>

            <!-- Mobile Supplier Card List (< 768px) -->
            <div class="mobile-only-view mb-4">
                <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                    <div class="mobile-crud-toolbar">
                        <div class="mobile-crud-search-wrap">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="form-control" data-crud-search placeholder="Cari nama, telepon, atau alamat supplier...">
                            <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <div class="mobile-crud-list">
                        <?php foreach ($supplierRows as $row):
                            $supName = (string)($row['nama'] ?? '');
                            $initials = strtoupper(substr(trim($supName) ?: 'SP', 0, 2));
                            $isAct = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                        ?>
                        <div class="mobile-crud-item"
                             data-filter="all"
                             data-search="<?php echo htmlspecialchars(strtolower($supName . ' ' . ($row['telepon'] ?? '') . ' ' . ($row['alamat'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="crud-avatar tone-info"><?php echo htmlspecialchars($initials); ?></div>
                            <div class="crud-info">
                                <div class="crud-title"><?php echo htmlspecialchars($supName); ?></div>
                                <div class="crud-sub"><i class="fas fa-phone-alt me-1"></i><?php echo htmlspecialchars($row['telepon'] ?: '-'); ?> &bull; <?php echo htmlspecialchars($row['alamat'] ?: 'Alamat belum diisi'); ?></div>
                                <div class="crud-badges">
                                    <span class="crud-pill-tag <?php echo $isAct ? 'status-success' : 'status-muted'; ?>"><?php echo $isAct ? 'Aktif' : 'Nonaktif'; ?></span>
                                    <span class="crud-pill-tag">Dibuat: <?php echo date('d/m/Y', strtotime($row['dibuat_pada'])); ?></span>
                                </div>
                                <div class="crud-inline-actions">
                                    <button type="button" class="btn btn-warning btn-edit-supplier" data-supplier='<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>'>
                                        <i class="fas fa-edit me-1"></i> Edit
                                    </button>
                                    <button type="button" class="btn btn-danger btn-delete-supplier" data-id="<?php echo intval($row['id']); ?>">
                                        <i class="fas fa-trash me-1"></i> Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($supplierRows) ? 'display:block;' : 'display:none;'; ?>">
                            <i class="fas fa-truck"></i>
                            <div class="fw-bold text-dark">Belum ada data supplier</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table (>= 768px) -->
            <div class="card desktop-table-hide-mobile">
                <div class="card-body">
                    <div class="table-scroll-container">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>ID</th>
                                <th>Telepon</th>
                                <th>Alamat</th>
                                <th>Dibuat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($supplierRows)) {
                                foreach($supplierRows as $row) {
                                    echo "<tr>";
                                    echo "<td data-label='Nama Supplier'><strong>" . htmlspecialchars($row['nama']) . "</strong></td>";
                                    echo "<td data-label='ID'>#" . $row['id'] . "</td>";
                                    echo "<td data-label='Telepon'>" . htmlspecialchars($row['telepon'] ?? '-') . "</td>";
                                    echo "<td data-label='Alamat'>" . htmlspecialchars($row['alamat'] ?? '-') . "</td>";
                                    echo "<td data-label='Tanggal'>" . date('d/m/Y', strtotime($row['dibuat_pada'])) . "</td>";
                                    echo "<td data-label='Aksi'>";
                                    echo "<div class='btn-group'>";
                                    echo "<button class='btn btn-sm btn-warning btn-edit-supplier' title='Edit' data-supplier='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i> Edit</button>";
                                    echo "<button class='btn btn-sm btn-danger btn-delete-supplier' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i> Hapus</button>";
                                    echo "</div>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='6' class='text-center'>Belum ada data supplier</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Supplier Modal -->
    <div class="modal fade" id="supplierModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="process_supplier.php" method="POST">
                    <input type="hidden" name="id" id="supplier_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="name" class="form-label">Nama Supplier</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="contact" class="form-label">Telepon/WhatsApp</label>
                            <input type="text" class="form-control" id="contact" name="contact">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Alamat</label>
                            <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="btnSubmit">Simpan</button>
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
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus supplier ini?</p>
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
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/suppliers/suppliers.js"></script>
    <script>
        const supplierModal = new bootstrap.Modal(document.getElementById('supplierModal'));
        const deleteConfirmModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
        let pendingDeleteId = null;

        function addSupplier() {
            document.getElementById('modalTitle').innerText = 'Tambah Supplier';
            document.getElementById('supplier_id').value = '';
            document.getElementById('name').value = '';
            document.getElementById('contact').value = '';
            document.getElementById('address').value = '';
            document.getElementById('btnSubmit').innerText = 'Simpan';
            supplierModal.show();
        }

        function editSupplier(data) {
            document.getElementById('modalTitle').innerText = 'Edit Supplier';
            document.getElementById('supplier_id').value = data.id;
            document.getElementById('name').value = data.nama;
            document.getElementById('contact').value = data.telepon || '';
            document.getElementById('address').value = data.alamat || '';
            document.getElementById('btnSubmit').innerText = 'Update';
            supplierModal.show();
        }

        function showDeleteConfirm(id) {
            pendingDeleteId = id;
            document.getElementById('deleteMessage').innerHTML = 'Apakah Anda yakin ingin menghapus supplier ini?<br><br><small class="text-muted">Catatan: Supplier yang sudah memiliki data transaksi pembelian tidak dapat dihapus.</small>';
            deleteConfirmModal.show();
        }

        function confirmDelete() {
            if (pendingDeleteId) {
                window.location.href = 'process_supplier.php?action=delete&id=' + pendingDeleteId;
            }
        }
        
        // Event listeners for buttons
        document.addEventListener('DOMContentLoaded', function() {
            // Edit buttons
            document.querySelectorAll('.btn-edit-supplier').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const data = JSON.parse(this.getAttribute('data-supplier'));
                    editSupplier(data);
                });
            });
            
            // Delete buttons
            document.querySelectorAll('.btn-delete-supplier').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    showDeleteConfirm(id);
                });
            });

            // Confirm delete button in modal
            document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
                confirmDelete();
            });
        });
    </script>
</body>
</html>