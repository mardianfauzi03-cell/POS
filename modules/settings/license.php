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
if (!isAdminPusat($conn)) {
    http_response_code(403);
    die('Akses ditolak (403): Hanya Admin Pusat yang diizinkan mengakses Pengaturan Lisensi.');
}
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
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h3 class="mb-0"><i class="fas fa-key text-primary"></i> Status Lisensi & Aktivasi</h3>
                        <small class="text-muted">Mode Deployment: <strong><?php echo strtoupper(POS_EDITION); ?> EDITION</strong></small>
                    </div>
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
                <div class="col-12 col-lg-6">
                    <div class="card h-100 shadow-sm">
                        <div class="card-header bg-light fw-bold">Informasi Lisensi Saat Ini</div>
                        <div class="card-body p-3">
                            <style>
                                .lic-info-list .lic-row {
                                    display: flex;
                                    flex-wrap: wrap;
                                    gap: 0.25rem 0.75rem;
                                    padding: 0.5rem 0;
                                    border-bottom: 1px solid #f1f5f9;
                                }
                                .lic-info-list .lic-row:last-child { border-bottom: 0; }
                                .lic-info-list .lic-label {
                                    flex: 0 0 155px;
                                    font-weight: 600;
                                    font-size: 0.85rem;
                                    color: #475569;
                                }
                                .lic-info-list .lic-val {
                                    flex: 1 1 180px;
                                    min-width: 0;
                                    font-size: 0.88rem;
                                    overflow-wrap: anywhere;
                                    word-break: break-word;
                                }
                                .lic-device-code {
                                    display: block;
                                    background: #f8fafc;
                                    border: 1px solid #e2e8f0;
                                    border-radius: 6px;
                                    padding: 0.4rem 0.55rem;
                                    font-size: 0.76rem;
                                    word-break: break-all;
                                    overflow-wrap: anywhere;
                                }
                                @media (max-width: 575.98px) {
                                    .lic-info-list .lic-label { flex: 0 0 100%; font-size: 0.78rem; }
                                    .lic-info-list .lic-val { flex: 0 0 100%; }
                                }
                            </style>
                            <div class="lic-info-list">
                                <div class="lic-row">
                                    <div class="lic-label">Status</div>
                                    <div class="lic-val"><span class="badge bg-<?php echo ($licenseInfo['status'] === 'active') ? 'success' : (($licenseInfo['status'] === 'grace') ? 'warning text-dark' : (($licenseInfo['status'] === 'unlicensed') ? 'secondary' : 'danger')); ?>"><?php echo strtoupper((string)$licenseInfo['status']); ?></span></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">Keterangan</div>
                                    <div class="lic-val"><?php echo htmlspecialchars((string)($licenseInfo['message'] ?? '-')); ?></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">License Key</div>
                                    <div class="lic-val"><code style="word-break:break-all;"><?php echo htmlspecialchars((string)($licenseInfo['license_key'] ?? 'Belum diaktivasi')); ?></code></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">Jenis Lisensi</div>
                                    <div class="lic-val"><?php echo ($licenseInfo['license_type'] ?? '') === 'perpetual' ? 'Sekali Beli (Permanen)' : (($licenseInfo['license_type'] ?? '') === 'subscription' ? 'Berlangganan (Bulanan / Tahunan)' : '-'); ?></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">Paket</div>
                                    <div class="lic-val"><?php echo htmlspecialchars((string)($licenseInfo['plan_name'] ?? '-')); ?></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">Berlaku Sampai</div>
                                    <div class="lic-val"><?php echo !empty($licenseInfo['expires_at']) ? htmlspecialchars($licenseInfo['expires_at']) : (($licenseInfo['license_type'] ?? '') === 'perpetual' ? 'Permanen (Tanpa Batas Waktu)' : '-'); ?></div>
                                </div>
                                <div class="lic-row">
                                    <div class="lic-label">Device ID Instalasi</div>
                                    <div class="lic-val">
                                        <code class="lic-device-code user-select-all" id="deviceIdCodeText"><?php echo htmlspecialchars($deviceFp); ?></code>
                                        <button type="button" class="btn btn-outline-secondary btn-sm mt-1 py-0 px-2" style="font-size:0.75rem;" onclick="navigator.clipboard?.writeText(document.getElementById('deviceIdCodeText').textContent)">
                                            <i class="far fa-copy me-1"></i>Salin Device ID
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-6">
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
    <script src="../../assets/js/common.js"></script>
</body>
</html>
