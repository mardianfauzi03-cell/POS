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

enforceMenuAccess($conn, 'users');

$tenantId = requireValidTenantContext(false);
$roles = getTenantRoles($conn, $tenantId);
$selectedRoleId = isset($_GET['role_id']) ? (int)$_GET['role_id'] : (int)($roles[0]['id'] ?? 0);

$selectedRole = null;
foreach ($roles as $r) {
    if ((int)$r['id'] === $selectedRoleId) {
        $selectedRole = $r;
        break;
    }
}
if (!$selectedRole && !empty($roles)) {
    $selectedRole = $roles[0];
    $selectedRoleId = (int)$selectedRole['id'];
}

$featureDefs = getPlatformFeatureDefinitions();
$enabledFeatures = getTenantEnabledFeatures($conn, $tenantId);
$permMap = $selectedRole ? getRolePermissionsMap($conn, $selectedRoleId) : [];
$actions = getPermissionActions();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Role & Permission - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <style>
        .perm-checkbox {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #475569 !important;
            border-radius: 0.25rem;
            background-color: #ffffff;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .perm-checkbox:hover {
            border-color: #0d6efd !important;
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.15);
        }
        .perm-checkbox:checked {
            background-color: #0d6efd !important;
            border-color: #0d6efd !important;
        }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid mt-4">
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    Perubahan role & permission berhasil disimpan.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    Gagal memproses perubahan role. Pastikan nama role valid dan tidak duplikat.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h3 class="mb-0">Kelola Role & Permission</h3>
                        <small class="text-muted">Atur hak akses granular per role karyawan untuk fitur yang aktif pada paket toko Anda.</small>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="users.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali ke Pengguna</a>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addRoleModal"><i class="fas fa-plus"></i> Tambah Role</button>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-3">
                    <div class="card">
                        <div class="card-header bg-light fw-bold">Daftar Role</div>
                        <div class="list-group list-group-flush">
                            <?php foreach ($roles as $r): ?>
                                <a href="?role_id=<?php echo (int)$r['id']; ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?php echo ((int)$r['id'] === $selectedRoleId) ? 'active' : ''; ?>">
                                    <span><?php echo htmlspecialchars($r['role_name']); ?></span>
                                    <?php if ((int)$r['is_system_admin'] === 1): ?>
                                        <span class="badge bg-warning text-dark">Admin</span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-9">
                    <?php if ($selectedRole): ?>
                    <div class="card">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <strong>Permission: <?php echo htmlspecialchars($selectedRole['role_name']); ?></strong>
                            <?php if ((int)$selectedRole['is_system_admin'] === 1): ?>
                                <span class="badge bg-info text-dark">Admin Toko memiliki akses penuh pada fitur paket aktif</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if ((int)$selectedRole['is_system_admin'] === 1): ?>
                                <p class="text-muted mb-0">Role sistem <strong>Admin Toko</strong> otomatis memiliki seluruh izin (View, Create, Edit, Delete, Export, Print, Approval) untuk semua fitur yang diaktifkan pada paket toko.</p>
                            <?php else: ?>
                                <form action="process_role.php" method="POST">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="save_permissions">
                                    <input type="hidden" name="role_id" value="<?php echo (int)$selectedRole['id']; ?>">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Modul / Fitur</th>
                                                    <?php foreach ($actions as $act): ?>
                                                        <th class="text-center text-uppercase" style="font-size: 0.78rem;"><?php echo $act; ?></th>
                                                    <?php endforeach; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($featureDefs as $fKey => $fLabel): ?>
                                                    <?php if (empty($enabledFeatures[$fKey])) continue; ?>
                                                    <tr>
                                                        <td><strong><?php echo htmlspecialchars($fLabel); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($fKey); ?></small></td>
                                                        <?php foreach ($actions as $act): ?>
                                                            <?php $checked = !empty($permMap[$fKey][$act]); ?>
                                                            <td class="text-center">
                                                                <input type="checkbox" class="form-check-input perm-checkbox" name="perms[<?php echo htmlspecialchars($fKey); ?>][<?php echo $act; ?>]" value="1" <?php echo $checked ? 'checked' : ''; ?>>
                                                            </td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="mt-3 text-end">
                                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Permission</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addRoleModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <form action="process_role.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="create_role">
                    <div class="modal-header">
                        <h5 class="modal-title">Tambah Custom Role</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label">Nama Role</label>
                        <input type="text" name="role_name" class="form-control" placeholder="Contoh: Kepala Gudang" required maxlength="80">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
</body>
</html>
