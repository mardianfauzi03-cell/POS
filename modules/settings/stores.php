<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/license_helper.php';

enforceMenuAccess($conn, 'settings');
$tenantId = requireValidTenantContext(false);
if (!isAdminPusat($conn)) {
    http_response_code(403);
    die('Akses ditolak (403): Hanya Admin Pusat yang diizinkan mengakses halaman Kelola Cabang / Toko.');
}
$activeStoreId = getCurrentStoreId();
$stores = getTenantStores($conn, $tenantId);
$licInfo = getCurrentLicenseStatus($conn, $tenantId);
$maxStores = max(1, (int)($licInfo['max_stores'] ?? 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Cabang / Toko - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid mt-4">
            <?php if (!empty($_SESSION['alert'])): ?>
                <div class="alert alert-<?php echo htmlspecialchars($_SESSION['alert']['type']); ?> alert-dismissible fade show">
                    <?php echo htmlspecialchars($_SESSION['alert']['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['alert']); ?>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h3 class="mb-0"><i class="fas fa-store text-primary"></i> Kelola Cabang / Toko</h3>
                        <small class="text-muted">Setiap toko baru memiliki data operasional, laporan, dan pengaturan yang terpisah sepenuhnya (kosong dari nol).</small>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="settings.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali ke Pengaturan</a>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newStoreModal"><i class="fas fa-plus"></i> Buat Toko Baru</button>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Toko</th>
                                    <th>Alamat / Telp</th>
                                    <th>Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stores as $st): $isActiveStore = ((int)$st['id'] === $activeStoreId); ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($st['store_code']); ?></code></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($st['store_name']); ?></strong>
                                        <?php if ((int)$st['is_pusat'] === 1): ?><span class="badge bg-info text-dark ms-1">Pusat</span><?php endif; ?>
                                    </td>
                                    <td><small class="text-muted"><?php echo htmlspecialchars($st['address'] ?: '-'); ?> • <?php echo htmlspecialchars($st['phone'] ?: '-'); ?></small></td>
                                    <td>
                                        <?php if ($isActiveStore): ?>
                                            <span class="badge bg-success">Toko Aktif Saat Ini</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Nonaktif di Sesi</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if (!$isActiveStore): ?>
                                        <form method="POST" action="process_stores.php" class="d-inline">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="action" value="switch_store">
                                            <input type="hidden" name="store_id" value="<?php echo (int)$st['id']; ?>">
                                            <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fas fa-exchange-alt"></i> Aktifkan Toko Ini</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="newStoreModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="process_stores.php">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="create_store">
                    <div class="modal-header">
                        <h5 class="modal-title">Buat Toko / Cabang Baru</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info py-2 small">
                            Batas cabang paket Anda: <strong><?php echo count($stores); ?> / <?php echo $maxStores; ?></strong>.
                            Toko baru dibuat dengan data penjualan, pembelian, piutang, pengeluaran, dan laporan <strong>kosong (0)</strong>.
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">Nama Toko / Cabang *</label>
                            <input type="text" name="store_name" class="form-control" required maxlength="200">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">Kode Cabang *</label>
                            <input type="text" name="store_code" class="form-control" placeholder="Contoh: CAB-02" required maxlength="50">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">No. Telepon</label>
                            <input type="text" name="phone" class="form-control" maxlength="30">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">Alamat</label>
                            <textarea name="address" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="activate_after_create" value="1" id="activateAfterCreateCheck" checked>
                            <label class="form-check-label small" for="activateAfterCreateCheck">
                                Langsung masuk (aktifkan) ke toko baru setelah dibuat
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">Buat Toko Baru</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
</body>
</html>
