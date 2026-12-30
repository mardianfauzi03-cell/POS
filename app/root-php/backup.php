<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'settings'
enforceMenuAccess($conn, 'settings');

$alert = null;
if (isset($_GET['error'])) {
    $err = (int) $_GET['error'];
    if ($err === 1) $alert = ['type' => 'danger', 'msg' => 'Gagal membuat backup. Pastikan mysqldump tersedia.'];
    elseif ($err === 2) $alert = ['type' => 'danger', 'msg' => 'Gagal mengembalikan backup ke database.'];
    elseif ($err === 3) $alert = ['type' => 'danger', 'msg' => 'File upload bermasalah.'];
}
if (isset($_GET['success'])) {
    $alert = ['type' => 'success', 'msg' => 'Backup berhasil dikembalikan.'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <base href="<?php echo rtrim($_SERVER['REQUEST_SCHEME'] . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']), '/') . '/'; ?>">
    <title>Backup Database - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="./assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="./assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="./assets/css/common.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container-fluid py-3 py-md-4 px-3" style="max-width: 900px;">
    <?php if ($alert): ?>
        <div class="alert alert-<?php echo htmlspecialchars($alert['type']); ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($alert['msg']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- Backup Section -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="card-title text-primary"><i class="fas fa-download"></i> Backup Database</h6>
                    <p class="small text-muted mb-3">Unduh snapshot database dalam format SQL</p>
                    <button type="button" class="btn btn-primary w-100 py-2" style="min-height: 44px;" data-bs-toggle="modal" data-bs-target="#backupTypeModal">
                        <i class="fas fa-download"></i> Buat Backup
                    </button>
                </div>
            </div>
        </div>

        <!-- Restore Section -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="card-title text-info"><i class="fas fa-upload"></i> Restore Database</h6>
                    <p class="small text-muted mb-3">Pulihkan database dari file backup</p>
                    <button type="button" class="btn btn-info w-100 py-2 text-white" style="min-height: 44px;" data-bs-toggle="modal" data-bs-target="#restoreModal">
                        <i class="fas fa-upload"></i> Restore Database
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-3 text-center">
        <a href="modules/settings/settings.php" class="btn btn-outline-secondary px-4" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>
</div>

<!-- Modal untuk Pemilihan Tipe Backup -->
<div class="modal fade" id="backupTypeModal" tabindex="-1" aria-labelledby="backupTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title" id="backupTypeModalLabel">
                    <i class="fas fa-database text-primary"></i> Pilih Jenis Backup
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="d-grid gap-2">
                    <a href="process_backup.php?action=backup&backup_type=structure" class="btn btn-outline-primary text-start">
                        <div>
                            <strong><i class="fas fa-table"></i> Struktur Saja</strong>
                            <div class="small text-muted">CREATE TABLE, tanpa data</div>
                        </div>
                    </a>
                    <a href="process_backup.php?action=backup&backup_type=full" class="btn btn-primary text-start">
                        <div>
                            <strong><i class="fas fa-database"></i> Backup Lengkap</strong>
                            <div class="small">Struktur + Semua Data</div>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal untuk Restore Database -->
<div class="modal fade" id="restoreModal" tabindex="-1" aria-labelledby="restoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title" id="restoreModalLabel">
                    <i class="fas fa-upload text-info"></i> Restore Database
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-2">
                <form method="post" action="process_backup.php" enctype="multipart/form-data" id="restoreForm">
                    <?php echo csrfField(); ?>
                    <div class="mb-3">
                        <label for="backupFile" class="form-label small">Pilih File Backup</label>
                        <input class="form-control form-control-sm" type="file" id="backupFile" name="backupFile" accept=".sql" required>
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> Hanya file .sql yang dapat di-restore. Pastikan file backup dari toko ini.
                        </small>
                    </div>
                </form>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="restoreForm" class="btn btn-info btn-sm">
                    <i class="fas fa-upload"></i> Restore Sekarang
                </button>
            </div>
        </div>
    </div>
</div>

<script src="./assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
