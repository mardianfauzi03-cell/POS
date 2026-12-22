<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/license_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';

enforceMenuAccess($conn, 'settings');

$tenantId = requireValidTenantContext(false);
$alert = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(false);
    $rawPoslic = '';
    if (isset($_FILES['poslic_file']) && (int)$_FILES['poslic_file']['error'] === UPLOAD_ERR_OK) {
        $rawPoslic = (string)file_get_contents($_FILES['poslic_file']['tmp_name']);
    } elseif (!empty($_POST['poslic_text'])) {
        $rawPoslic = trim((string)$_POST['poslic_text']);
    }

    if ($rawPoslic === '') {
        $alert = ['type' => 'danger', 'message' => 'Silakan pilih file lisensi (.poslic) atau tempel isi lisensi.'];
    } else {
        $res = activateLicenseForTenant($conn, $tenantId, $rawPoslic);
        $alert = ['type' => $res['ok'] ? 'success' : 'danger', 'message' => $res['message']];
    }
}

$licenseInfo = getCurrentLicenseStatus($conn, $tenantId);
$deviceFp = getDeviceFingerprint();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lisensi & Aktivasi - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="mb-0"><i class="fas fa-key text-primary"></i> Status Lisensi & Aktivasi</h3>
                    <small class="text-muted">Mode Deployment: <strong><?php echo strtoupper(POS_EDITION); ?> EDITION</strong></small>
                </div>
                <a href="settings.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali ke Pengaturan</a>
            </div>

            <?php if ($alert): ?>
                <div class="alert alert-<?php echo $alert['type']; ?> alert-dismissible fade show">
                    <?php echo htmlspecialchars($alert['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-light fw-bold">Informasi Lisensi Saat Ini</div>
                        <div class="card-body">
                            <table class="table table-sm table-borderless mb-0">
                                <tr><th width="40%">Status</th><td><span class="badge bg-<?php echo ($licenseInfo['status'] === 'active') ? 'success' : (($licenseInfo['status'] === 'grace') ? 'warning text-dark' : (($licenseInfo['status'] === 'unlicensed') ? 'secondary' : 'danger')); ?>"><?php echo strtoupper((string)$licenseInfo['status']); ?></span></td></tr>
                                <tr><th>Keterangan</th><td><?php echo htmlspecialchars((string)($licenseInfo['message'] ?? '-')); ?></td></tr>
                                <tr><th>License Key</th><td><code><?php echo htmlspecialchars((string)($licenseInfo['license_key'] ?? 'Belum diaktivasi')); ?></code></td></tr>
                                <tr><th>Jenis Lisensi</th><td><?php echo ($licenseInfo['license_type'] ?? '') === 'perpetual' ? 'Sekali Beli (Permanen)' : (($licenseInfo['license_type'] ?? '') === 'subscription' ? 'Berlangganan' : '-'); ?></td></tr>
                                <tr><th>Paket</th><td><?php echo htmlspecialchars((string)($licenseInfo['plan_name'] ?? '-')); ?></td></tr>
                                <tr><th>Berlaku Sampai</th><td><?php echo !empty($licenseInfo['expires_at']) ? htmlspecialchars($licenseInfo['expires_at']) : (($licenseInfo['license_type'] ?? '') === 'perpetual' ? 'Permanen (Tanpa Batas Waktu)' : '-'); ?></td></tr>
                                <tr><th>Device ID Instalasi</th><td><code class="small user-select-all"><?php echo htmlspecialchars($deviceFp); ?></code></td></tr>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-light fw-bold">Aktivasi / Perpanjangan Offline (.poslic)</div>
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <?php echo csrfField(); ?>
                                <div class="mb-3">
                                    <label class="form-label">Upload File Lisensi (.poslic)</label>
                                    <input type="file" name="poslic_file" class="form-control" accept=".poslic,.json,.txt">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Atau Tempel Isi File Lisensi</label>
                                    <textarea name="poslic_text" class="form-control" rows="4" placeholder='{"payload": "...", "signature": "..."}'></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-check-circle"></i> Verifikasi & Aktifkan Lisensi</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
