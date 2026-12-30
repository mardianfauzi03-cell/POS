<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header('Location: ../../auth/login.php'); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/permission_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'users'
enforceMenuAccess($conn, 'users'); 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengguna - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/users/users.css" rel="stylesheet">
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
            <h2>Kelola Pengguna</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>

        <div class="container-fluid mt-4">
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php 
                    if ($_GET['success'] == 1) echo "Pengguna berhasil ditambahkan!";
                    elseif ($_GET['success'] == 2) echo "Pengguna berhasil dihapus!";
                    elseif ($_GET['success'] == 3) echo "Pengguna berhasil diperbarui!";
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php
                    if ($_GET['error'] === 'fk') {
                        echo "Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau aktivitas di sistem.";
                    } elseif ($_GET['error'] === 'self_delete') {
                        echo "Tidak dapat menghapus akun yang sedang digunakan untuk login.";
                    } else {
                        echo "Terjadi kesalahan sistem!";
                    }
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="mb-0">Daftar Pengguna</h3>
                <div class="d-flex gap-2">
                    <a href="roles.php" class="btn btn-outline-primary">
                        <i class="fas fa-user-shield"></i> Kelola Role
                    </a>
                    <button class="btn btn-primary" onclick="addUser()">
                        <i class="fas fa-plus"></i> Tambah Pengguna
                    </button>
                </div>
            </div>

            <?php
            $userRows = [];
            $tenantId = (int)getCurrentTenantId();
            $storeId = (int)getCurrentStoreId();
            $stmtUsers = $conn->prepare("SELECT * FROM pengguna WHERE tenant_id = ? AND store_id = ? ORDER BY dibuat_pada DESC");
            if ($stmtUsers) {
                $stmtUsers->bind_param("ii", $tenantId, $storeId);
                $stmtUsers->execute();
                $result = $stmtUsers->get_result();
                if ($result && $result->num_rows > 0) {
                    while ($r = $result->fetch_assoc()) {
                        $userRows[] = $r;
                    }
                }
                $stmtUsers->close();
            }
            ?>

            <!-- Mobile User Card List (< 768px) -->
            <div class="mobile-only-view mb-4">
                <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                    <div class="mobile-crud-toolbar">
                        <div class="mobile-crud-search-wrap">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="form-control" data-crud-search placeholder="Cari username atau role...">
                            <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="mobile-crud-pills">
                            <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($userRows); ?></span></button>
                            <button type="button" class="mobile-crud-pill" data-filter-value="admin">Admin</button>
                            <button type="button" class="mobile-crud-pill" data-filter-value="user">User / Kasir</button>
                        </div>
                    </div>
                    <div class="mobile-crud-list">
                        <?php foreach ($userRows as $row):
                            $uName = (string)($row['nama_pengguna'] ?? '');
                            $role = strtolower((string)($row['peran'] ?? 'user'));
                            $initials = strtoupper(substr(trim($uName) ?: 'US', 0, 2));
                        ?>
                        <div class="mobile-crud-item"
                             data-filter="<?php echo htmlspecialchars($role); ?>"
                             data-search="<?php echo htmlspecialchars(strtolower($uName . ' ' . $role . ' #' . $row['id']), ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="crud-avatar <?php echo $role === 'admin' ? 'tone-primary' : 'tone-info'; ?>"><?php echo htmlspecialchars($initials); ?></div>
                            <div class="crud-info">
                                <div class="crud-title"><?php echo htmlspecialchars($uName); ?></div>
                                <div class="crud-sub">ID #<?php echo (int)$row['id']; ?> &bull; Dibuat <?php echo date('d/m/Y', strtotime($row['dibuat_pada'])); ?></div>
                                <div class="crud-badges">
                                    <span class="crud-pill-tag <?php echo $role === 'admin' ? 'status-primary' : 'status-info'; ?>"><?php echo ucfirst($role); ?></span>
                                </div>
                                <div class="crud-inline-actions">
                                    <button type="button" class="btn btn-warning btn-edit-user" data-user='<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>'>
                                        <i class="fas fa-edit me-1"></i> Edit
                                    </button>
                                    <button type="button" class="btn btn-danger btn-delete-user" data-id="<?php echo intval($row['id']); ?>">
                                        <i class="fas fa-trash me-1"></i> Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($userRows) ? 'display:block;' : 'display:none;'; ?>">
                            <i class="fas fa-users"></i>
                            <div class="fw-bold text-dark">Belum ada pengguna</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table (>= 768px) -->
            <div class="card desktop-table-hide-mobile">
                <div class="card-body">
                    <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Dibuat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($userRows)) {
                                foreach ($userRows as $row) {
                                    echo "<tr>";
                                    echo "<td data-label='ID'>#" . $row['id'] . "</td>";
                                    echo "<td data-label='Username'><strong>" . htmlspecialchars($row['nama_pengguna']) . "</strong></td>";
                                    echo "<td data-label='Role'><span class='badge bg-info text-dark'>" . ucfirst($row['peran']) . "</span></td>";
                                    echo "<td data-label='Dibuat'>" . date('d/m/Y', strtotime($row['dibuat_pada'])) . "</td>";
                                    echo "<td data-label='Aksi'>";
                                    echo "<div class='btn-group'>";
                                    echo "<button class='btn btn-sm btn-warning btn-edit-user' title='Edit' data-user='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i> Edit</button>";
                                    echo "<button class='btn btn-sm btn-danger btn-delete-user' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i> Hapus</button>";
                                    echo "</div>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
                                echo "<tr><td colspan='5' class='text-center'>Belum ada pengguna</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="process_user.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="edit_username" class="form-label">Username</label>
                            <input type="text" class="form-control" id="edit_username" name="username" required>
                        </div>
                        <div class="mb-3" id="passwordGroup">
                            <label for="edit_password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="edit_password" name="password">
                            <small class="text-muted" id="passwordHelp">Kosongkan jika tidak ingin mengubah password.</small>
                        </div>
                        <div class="mb-3">
                            <label for="edit_role" class="form-label">Role Dasar</label>
                            <select class="form-control" id="edit_role" name="role" required>
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="edit_role_id" class="form-label">Custom Role / Permission (Opsional)</label>
                            <select class="form-control" id="edit_role_id" name="role_id">
                                <option value="">-- Gunakan Hak Akses Default/Menu --</option>
                                <?php foreach (getTenantRoles($conn) as $tRole): ?>
                                    <option value="<?php echo (int)$tRole['id']; ?>"><?php echo htmlspecialchars($tRole['role_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="edit_default_landing_page" class="form-label">Halaman Awal Setelah Login</label>
                            <select class="form-control" id="edit_default_landing_page" name="default_landing_page">
                                <option value="dashboard">Dashboard</option>
                                <option value="sales">Kasir / Transaksi Penjualan</option>
                            </select>
                            <small class="text-muted">Mengikuti izin akses menu yang dimiliki pengguna.</small>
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
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus pengguna ini?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <form id="deleteUserForm" action="process_user.php" method="POST" class="d-inline">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" id="delete_user_id" value="">
                        <button type="submit" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        const deleteConfirmModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
        let pendingDeleteId = null;

        function addUser() {
            document.getElementById('modalTitle').innerText = 'Tambah Pengguna';
            document.getElementById('edit_id').value = '';
            document.getElementById('edit_username').value = '';
            document.getElementById('edit_password').value = '';
            document.getElementById('edit_password').required = true;
            document.getElementById('passwordHelp').style.display = 'none';
            document.getElementById('edit_role').value = 'user';
            const roleIdEl = document.getElementById('edit_role_id');
            if (roleIdEl) roleIdEl.value = '';
            const landingEl = document.getElementById('edit_default_landing_page');
            if (landingEl) landingEl.value = 'dashboard';
            document.getElementById('btnSubmit').innerText = 'Simpan';
            const modal = new bootstrap.Modal(document.getElementById('editUserModal'));
            modal.show();
        }

        function showDeleteConfirm(id) {
            pendingDeleteId = id;
            const deleteInput = document.getElementById('delete_user_id');
            if (deleteInput) deleteInput.value = id;
            deleteConfirmModal.show();
        }

        function confirmDelete() {
            if (pendingDeleteId) {
                const form = document.getElementById('deleteUserForm');
                if (form) form.submit();
            }
        }
        
        // Event listeners for buttons
        document.addEventListener('DOMContentLoaded', function() {
            // Edit buttons
            document.querySelectorAll('.btn-edit-user').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const data = JSON.parse(this.getAttribute('data-user'));
                    editUser(data);
                    const roleIdEl = document.getElementById('edit_role_id');
                    if (roleIdEl) roleIdEl.value = data.role_id ? String(data.role_id) : '';
                    const landingEl = document.getElementById('edit_default_landing_page');
                    if (landingEl) landingEl.value = (data.default_landing_page === 'sales') ? 'sales' : 'dashboard';
                });
            });
            
            // Delete buttons
            document.querySelectorAll('.btn-delete-user').forEach(btn => {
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
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/users/users.js"></script>
</body>
</html>