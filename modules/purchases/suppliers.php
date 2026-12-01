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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/suppliers/suppliers.css" rel="stylesheet">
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

            <div class="card">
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
                            $sql = "SELECT * FROM pemasok ORDER BY dibuat_pada DESC";
                            $result = $conn->query($sql);
                            if ($result && $result->num_rows > 0) {
                                while($row = $result->fetch_assoc()) {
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