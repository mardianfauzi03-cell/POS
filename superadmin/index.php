<?php
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/superadmin_schema_helper.php';
require_once dirname(__DIR__) . '/helpers/feature_gate_helper.php';
require_once dirname(__DIR__) . '/helpers/license_helper.php';
require_once dirname(__DIR__) . '/app/root-php/migrate_smart_pricing.php';

$superAdminId = requireSuperAdmin();
ensureSuperAdminManagementSchema($conn);

$privateKeyPath = getenv('POS_LICENSE_PRIVATE_KEY') ?: (dirname(__DIR__) . '/database/keys/license_private.pem');

$alert = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(false);
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'create_tenant') {
        $businessName = trim((string)($_POST['business_name'] ?? ''));
        $ownerName = trim((string)($_POST['owner_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $depMode = ($_POST['deployment_mode'] ?? 'online') === 'offline' ? 'offline' : 'online';
        $adminUser = trim((string)($_POST['admin_username'] ?? ''));
        $adminPass = (string)($_POST['admin_password'] ?? '');

        if ($businessName === '' || $adminUser === '' || strlen($adminPass) < 6) {
            $alert = ['type' => 'danger', 'message' => 'Nama usaha, username admin, dan password (min. 6 karakter) wajib diisi.'];
        } else {
            $tenantCode = 'TN-' . strtoupper(bin2hex(random_bytes(3)));
            $conn->begin_transaction();
            try {
                $st = $conn->prepare("INSERT INTO tenants (tenant_code, business_name, owner_name, email, phone, deployment_mode, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                $st->bind_param("ssssss", $tenantCode, $businessName, $ownerName, $email, $phone, $depMode);
                $st->execute();
                $newTenantId = (int)$conn->insert_id;
                $st->close();

                $ss = $conn->prepare("INSERT INTO stores (tenant_id, store_code, store_name, phone, is_pusat, is_active) VALUES (?, 'PUSAT', ?, ?, 1, 1)");
                $ss->bind_param("iss", $newTenantId, $businessName, $phone);
                $ss->execute();
                $newStoreId = (int)$conn->insert_id;
                $ss->close();

                $sp = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, no_tlp_toko, footer_struk) VALUES (?, ?, ?, ?, 'Terima Kasih Atas Kunjungannya')");
                $sp->bind_param("iiss", $newTenantId, $newStoreId, $businessName, $phone);
                $sp->execute();
                $sp->close();

                ensureDefaultCustomerLevelsForStore($conn, $newTenantId, $newStoreId);

                $srAdmin = $conn->prepare("INSERT INTO roles (tenant_id, role_name, is_system_admin) VALUES (?, 'Admin Toko', 1)");
                $srAdmin->bind_param("i", $newTenantId);
                $srAdmin->execute();
                $adminRoleId = (int)$conn->insert_id;
                $srAdmin->close();

                foreach (['Kasir', 'Gudang', 'Purchasing', 'Supervisor', 'Akuntansi'] as $rn) {
                    $sr = $conn->prepare("INSERT INTO roles (tenant_id, role_name, is_system_admin) VALUES (?, ?, 0)");
                    $sr->bind_param("is", $newTenantId, $rn);
                    $sr->execute();
                    $sr->close();
                }

                $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
                $su = $conn->prepare("INSERT INTO pengguna (nama_pengguna, kata_sandi, peran, role_id, tenant_id, store_id, default_store_id, is_active) VALUES (?, ?, 'admin', ?, ?, ?, ?, 1)");
                $su->bind_param("ssiiii", $adminUser, $passHash, $adminRoleId, $newTenantId, $newStoreId, $newStoreId);
                $su->execute();
                $su->close();

                $conn->commit();
                logPlatformAudit($conn, 'create_tenant', $newTenantId, 'tenants', (string)$newTenantId, ['business_name' => $businessName, 'mode' => $depMode]);
                $alert = ['type' => 'success', 'message' => "Pelanggan '$businessName' berhasil dibuat (Kode: $tenantCode) dengan master produk kosong."];
            } catch (Throwable $e) {
                $conn->rollback();
                $alert = ['type' => 'danger', 'message' => 'Gagal membuat pelanggan: ' . $e->getMessage()];
            }
        }
    } elseif ($action === 'toggle_status') {
        $tid = (int)($_POST['tenant_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
        if ($tid > 0) {
            $st = $conn->prepare("UPDATE tenants SET status = ?, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
            $st->bind_param("si", $newStatus, $tid);
            $st->execute();
            $st->close();
            logPlatformAudit($conn, 'toggle_tenant_status', $tid, 'tenants', (string)$tid, ['status' => $newStatus]);
            $alert = ['type' => 'success', 'message' => "Status pelanggan #$tid diubah menjadi " . strtoupper($newStatus) . "."];
        }
    } elseif ($action === 'issue_license') {
        $tid = (int)($_POST['tenant_id'] ?? 0);
        $depType = ($_POST['deployment_type'] ?? 'offline') === 'online' ? 'online' : 'offline';
        $licType = ($_POST['license_type'] ?? 'subscription') === 'perpetual' ? 'perpetual' : 'subscription';
        $planId = (int)($_POST['plan_id'] ?? 1);
        $maxDev = max(1, (int)($_POST['max_devices'] ?? 1));
        $maxStores = max(1, (int)($_POST['max_stores'] ?? 1));
        $startsAt = trim((string)($_POST['starts_at'] ?? date('Y-m-d')));
        $expiresAt = $licType === 'perpetual' ? null : trim((string)($_POST['expires_at'] ?? date('Y-m-d', strtotime('+30 days'))));
        $graceDays = max(0, (int)($_POST['grace_days'] ?? 7));
        $deviceFp = trim((string)($_POST['device_fingerprint'] ?? '*'));
        if ($deviceFp === '') $deviceFp = '*';
        $amount = parseRupiahNominal($_POST['payment_amount'] ?? 0);

        if ($tid <= 0) {
            $alert = ['type' => 'danger', 'message' => 'Silakan pilih pelanggan (tenant) yang valid.'];
        } elseif (!is_file($privateKeyPath)) {
            $alert = ['type' => 'danger', 'message' => 'Private Signing Key belum dipasang di server Super Admin.'];
        } else {
            $pStmt = $conn->prepare("SELECT plan_code FROM plans WHERE id = ? LIMIT 1");
            $pStmt->bind_param("i", $planId);
            $pStmt->execute();
            $planRow = $pStmt->get_result()->fetch_assoc();
            $pStmt->close();
            $planCode = $planRow['plan_code'] ?? 'standard';
            $uid = bin2hex(random_bytes(16));
            $licKey = 'POS-' . strtoupper(substr($depType, 0, 3)) . '-' . strtoupper(bin2hex(random_bytes(4)));

            $enabledFeatures = getTenantEnabledFeatures($conn, $tid);
            $payloadArr = [
                'license_uid' => $uid,
                'license_key' => $licKey,
                'tenant_id' => $tid,
                'deployment_type' => $depType,
                'license_type' => $licType,
                'plan_code' => $planCode,
                'max_devices' => $maxDev,
                'max_stores' => $maxStores,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'grace_days' => $graceDays,
                'device_fingerprint' => $deviceFp,
                'features' => $enabledFeatures
            ];
            $payloadJson = json_encode($payloadArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $privKey = openssl_pkey_get_private(file_get_contents($privateKeyPath));
            $sigRaw = '';
            openssl_sign($payloadJson, $sigRaw, $privKey, OPENSSL_ALGO_SHA256);
            $sigB64 = base64_encode($sigRaw);

            $ins = $conn->prepare("INSERT INTO licenses (license_uid, tenant_id, license_key, deployment_type, license_type, plan_id, max_devices, max_stores, starts_at, expires_at, grace_days, status, signed_payload, signature) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)");
            $ins->bind_param("sisssiiississ", $uid, $tid, $licKey, $depType, $licType, $planId, $maxDev, $maxStores, $startsAt, $expiresAt, $graceDays, $payloadJson, $sigB64);
            if ($ins->execute()) {
                $newLicId = (int)$conn->insert_id;
                $ins->close();
                $updT = $conn->prepare("UPDATE tenants SET deployment_mode = ? WHERE id = ?");
                if ($updT) {
                    $updT->bind_param("si", $depType, $tid);
                    $updT->execute();
                    $updT->close();
                }
                if ($amount > 0) {
                    $pay = $conn->prepare("INSERT INTO subscription_payments (tenant_id, license_id, payment_type, amount, payment_method, payment_status, paid_at, recorded_by) VALUES (?, ?, ?, ?, 'manual', 'paid', NOW(), ?)");
                    $pType = $licType === 'perpetual' ? 'perpetual' : 'subscription';
                    $pay->bind_param("iisdi", $tid, $newLicId, $pType, $amount, $superAdminId);
                    $pay->execute();
                    $pay->close();
                }
                logPlatformAudit($conn, 'issue_license', $tid, 'licenses', (string)$newLicId, ['license_key' => $licKey, 'type' => $licType]);
                $alert = ['type' => 'success', 'message' => "Lisensi $licKey berhasil diterbitkan dan ditandatangani."];
            } else {
                $alert = ['type' => 'danger', 'message' => 'Gagal menerbitkan lisensi.'];
            }
        }
    }
}

$tenantShowArchived = ((int)($_GET['tenant_archived'] ?? 0) === 1) ? 1 : 0;

// 5 KPI Dashboard
$totalTenants = (int)($conn->query("SELECT COUNT(*) FROM tenants WHERE COALESCE(is_archived, 0) = 0")->fetch_row()[0] ?? 0);
$totalStores = (int)($conn->query("SELECT COUNT(*) FROM stores WHERE COALESCE(is_archived, 0) = 0")->fetch_row()[0] ?? 0);
$activeLicenses = (int)($conn->query("SELECT COUNT(*) FROM licenses WHERE COALESCE(is_archived, 0) = 0 AND status IN ('active','grace')")->fetch_row()[0] ?? 0);
$revokedLicenses = (int)($conn->query("SELECT COUNT(*) FROM licenses WHERE status = 'revoked'")->fetch_row()[0] ?? 0);
$expiredLicenses = (int)($conn->query("SELECT COUNT(*) FROM licenses WHERE status = 'expired' OR (license_type = 'subscription' AND status = 'active' AND expires_at < CURDATE())")->fetch_row()[0] ?? 0);

$plans = $conn->query("SELECT id, name, plan_code FROM plans WHERE is_active = 1 ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$allTenantsOpt = $conn->query("SELECT id, business_name, tenant_code FROM tenants WHERE COALESCE(is_archived, 0) = 0 ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);

$tenants = [];
$q = $conn->query("SELECT t.*,
    (SELECT COUNT(*) FROM stores s WHERE s.tenant_id = t.id AND COALESCE(s.is_archived, 0) = 0) AS store_count,
    (SELECT COUNT(*) FROM pengguna u WHERE u.tenant_id = t.id) AS user_count,
    (SELECT l.status FROM licenses l WHERE l.tenant_id = t.id AND COALESCE(l.is_archived, 0) = 0 ORDER BY l.id DESC LIMIT 1) AS license_status,
    (SELECT l.license_type FROM licenses l WHERE l.tenant_id = t.id AND COALESCE(l.is_archived, 0) = 0 ORDER BY l.id DESC LIMIT 1) AS license_type,
    (SELECT l.expires_at FROM licenses l WHERE l.tenant_id = t.id AND COALESCE(l.is_archived, 0) = 0 ORDER BY l.id DESC LIMIT 1) AS expires_at,
    (SELECT COALESCE(SUM(sp.amount), 0) FROM subscription_payments sp WHERE sp.tenant_id = t.id AND sp.payment_status = 'paid') AS total_paid
    FROM tenants t
    WHERE COALESCE(t.is_archived, 0) = {$tenantShowArchived}
    ORDER BY t.id DESC");
while ($q && $r = $q->fetch_assoc()) {
    $tenants[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard - Platform & License Center</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/superadmin.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body class="sa-body">
    <!-- 1. Header Dashboard Super Admin -->
    <nav class="navbar sa-navbar sticky-top">
        <div class="container-fluid px-lg-4">
            <span class="sa-brand">
                <span class="sa-brand-badge"><i class="fas fa-shield-alt"></i></span>
                <span>
                    <span>POS Super Admin</span>
                    <small class="d-none d-sm-inline text-white-50 fw-normal ms-1">Platform &amp; License Center</small>
                </span>
            </span>
            <div class="d-flex align-items-center gap-2">
                <a href="#licenseSection" class="btn btn-outline-light btn-sm d-none d-md-inline-flex align-items-center"><i class="fas fa-key me-1"></i> Lisensi</a>
                <a href="#tenantSection" class="btn btn-outline-light btn-sm d-none d-md-inline-flex align-items-center"><i class="fas fa-store me-1"></i> Manajemen Toko</a>
                <button class="btn btn-sa-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newTenantModal"><i class="fas fa-plus me-1"></i> <span class="d-none d-sm-inline">Tambah Pelanggan</span><span class="d-inline d-sm-none">Pelanggan</span></button>
                <a href="logout.php" class="btn btn-outline-danger btn-sm" title="Keluar"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-lg-4 py-4">
        <div id="saAlertContainer">
            <?php if ($alert): ?>
                <div class="alert alert-<?php echo $alert['type']; ?> alert-dismissible fade show shadow-sm">
                    <?php echo htmlspecialchars($alert['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
        </div>

        <!-- 2-6. Ringkasan 5 KPI -->
        <div class="sa-kpi-grid mb-4">
            <div class="sa-kpi-card">
                <div>
                    <div class="sa-kpi-label">Jumlah Tenant</div>
                    <div class="sa-kpi-value"><?php echo $totalTenants; ?></div>
                </div>
                <span class="sa-kpi-icon sa-icon-blue"><i class="fas fa-building"></i></span>
            </div>
            <div class="sa-kpi-card">
                <div>
                    <div class="sa-kpi-label">Jumlah Toko</div>
                    <div class="sa-kpi-value"><?php echo $totalStores; ?></div>
                </div>
                <span class="sa-kpi-icon sa-icon-indigo"><i class="fas fa-store"></i></span>
            </div>
            <div class="sa-kpi-card">
                <div>
                    <div class="sa-kpi-label">Lisensi Aktif</div>
                    <div class="sa-kpi-value text-success"><?php echo $activeLicenses; ?></div>
                </div>
                <span class="sa-kpi-icon sa-icon-green"><i class="fas fa-check-circle"></i></span>
            </div>
            <div class="sa-kpi-card">
                <div>
                    <div class="sa-kpi-label">Lisensi Dicabut</div>
                    <div class="sa-kpi-value text-danger"><?php echo $revokedLicenses; ?></div>
                </div>
                <span class="sa-kpi-icon sa-icon-red"><i class="fas fa-ban"></i></span>
            </div>
            <div class="sa-kpi-card">
                <div>
                    <div class="sa-kpi-label">Kedaluwarsa</div>
                    <div class="sa-kpi-value text-warning"><?php echo $expiredLicenses; ?></div>
                </div>
                <span class="sa-kpi-icon sa-icon-amber"><i class="fas fa-hourglass-end"></i></span>
            </div>
        </div>

        <!-- 7. Form Penerbitan Lisensi -->
        <div class="sa-card mb-4">
            <div class="sa-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="fas fa-file-signature text-primary me-2"></i>Penerbitan Lisensi Baru</h5>
                    <small class="text-muted">Tanda tangan digital ECDSA SHA-256 (.poslic) tetap menggunakan kunci server pusat.</small>
                </div>
                <a href="licenses.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-cog me-1"></i> Pengaturan Key</a>
            </div>
            <div class="sa-card-body">
                <?php if (!is_file($privateKeyPath)): ?>
                    <div class="alert alert-warning mb-3 small">
                        <i class="fas fa-exclamation-triangle me-1"></i> <strong>Private Signing Key belum terpasang</strong> di server Super Admin. Pasang melalui <a href="licenses.php">halaman Lisensi &amp; Key</a> terlebih dahulu.
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="issue_license">
                    <div class="row g-3">
                        <div class="col-12 col-lg-4">
                            <div class="sa-form-group-box">
                                <div class="sa-form-group-title"><i class="fas fa-user-tie"></i> Pelanggan &amp; Mode</div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Pelanggan (Tenant) *</label>
                                    <select name="tenant_id" class="form-select form-select-sm" required>
                                        <?php foreach ($allTenantsOpt as $opt): ?>
                                            <option value="<?php echo (int)$opt['id']; ?>"><?php echo htmlspecialchars($opt['business_name'] . ' (' . $opt['tenant_code'] . ')'); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Mode Aplikasi</label>
                                    <select name="deployment_type" class="form-select form-select-sm">
                                        <option value="offline">Offline (Lokal / LAN)</option>
                                        <option value="online">Online (Cloud / SaaS)</option>
                                    </select>
                                </div>
                                <div class="mb-0">
                                    <label class="form-label small fw-semibold">Device ID <span class="text-muted fw-normal">(Opsional, <code>*</code> = bebas)</span></label>
                                    <input type="text" name="device_fingerprint" class="form-control form-control-sm font-monospace" value="*" placeholder="*">
                                    <small class="text-muted d-block mt-1" style="font-size:0.74rem;line-height:1.35;">
                                        Biarkan <code>*</code> untuk <strong>Mode Online</strong> atau bebas perangkat. Untuk <strong>Mode Offline</strong> yang ingin dikunci ke 1 komputer/server saja, tempelkan <em>Device ID Instalasi</em> dari menu Kelola Lisensi toko pelanggan.
                                    </small>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-lg-4">
                            <div class="sa-form-group-box">
                                <div class="sa-form-group-title"><i class="fas fa-layer-group"></i> Jenis, Paket &amp; Batas</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-semibold">Jenis Lisensi</label>
                                        <select name="license_type" class="form-select form-select-sm">
                                            <option value="subscription">Berlangganan (Bulanan / Tahunan)</option>
                                            <option value="perpetual">Sekali Beli (Permanen)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-semibold">Paket</label>
                                        <select name="plan_id" id="issuePlanSelect" class="form-select form-select-sm" onchange="saUpdatePlanNote()">
                                            <?php foreach ($plans as $pl): ?>
                                                <option value="<?php echo (int)$pl['id']; ?>" data-code="<?php echo htmlspecialchars(strtolower((string)$pl['plan_code'])); ?>"><?php echo htmlspecialchars($pl['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">Max Perangkat</label>
                                        <input type="number" name="max_devices" id="issueMaxDevices" class="form-control form-control-sm" value="2" min="1">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">Max Toko/Cabang</label>
                                        <input type="number" name="max_stores" id="issueMaxStores" class="form-control form-control-sm" value="1" min="1">
                                    </div>
                                </div>
                                <div id="saPlanInfoBox" class="alert alert-light border small mb-0 py-2 px-2" style="font-size:0.76rem;line-height:1.35;"></div>
                            </div>
                        </div>
                        <div class="col-12 col-lg-4">
                            <div class="sa-form-group-box">
                                <div class="sa-form-group-title"><i class="fas fa-calendar-check"></i> Masa Berlaku &amp; Pembayaran</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-12 col-sm-5">
                                        <label class="form-label small fw-semibold">Mulai</label>
                                        <input type="date" name="starts_at" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small fw-semibold">Berakhir</label>
                                        <input type="date" name="expires_at" class="form-control form-control-sm" value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>">
                                    </div>
                                    <div class="col-12 col-sm-3">
                                        <label class="form-label small fw-semibold">Grace</label>
                                        <input type="number" name="grace_days" class="form-control form-control-sm" value="7" min="0">
                                    </div>
                                </div>
                                <div class="mb-0">
                                    <label class="form-label small fw-semibold">Nominal Pembayaran (Rp)</label>
                                    <input type="text" inputmode="numeric" data-rupiah="1" name="payment_amount" class="form-control form-control-sm" value="0" placeholder="0">
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-sa-primary w-100 py-2">
                                <i class="fas fa-key me-2"></i>Terbitkan &amp; Tandatangani Lisensi (.poslic)
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- 8. Daftar Lisensi Terbit (Search, Filter, Pagination, Desktop Table & Mobile Cards) -->
        <div class="sa-card mb-4" id="licenseSection">
            <div class="sa-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="fas fa-certificate text-primary me-2"></i>Daftar Lisensi Terbit</h5>
                    <small class="text-muted">Kelola unduhan .poslic, pencabutan, pengarsipan, dan penghapusan permanen.</small>
                </div>
                <ul class="nav nav-pills nav-pills-sm">
                    <li class="nav-item"><button type="button" id="tabLicMain" class="nav-link active py-1 px-3 small" onclick="saSwitchLicenseTab(0)">Daftar Utama</button></li>
                    <li class="nav-item"><button type="button" id="tabLicArch" class="nav-link py-1 px-3 small" onclick="saSwitchLicenseTab(1)">Arsip Lisensi</button></li>
                </ul>
            </div>
            <div class="sa-card-body">
                <!-- Filter & Search -->
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-4 col-lg-3">
                        <input type="text" id="licSearch" class="form-control form-control-sm" placeholder="Cari license key / pelanggan...">
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="licFilterStatus" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            <option value="active">Active</option>
                            <option value="grace">Grace</option>
                            <option value="expired">Expired</option>
                            <option value="revoked">Revoked</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="licFilterMode" class="form-select form-select-sm">
                            <option value="">Semua Mode</option>
                            <option value="online">Online</option>
                            <option value="offline">Offline</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="licFilterPlan" class="form-select form-select-sm">
                            <option value="">Semua Paket</option>
                            <?php foreach ($plans as $pl): ?>
                                <option value="<?php echo (int)$pl['id']; ?>"><?php echo htmlspecialchars($pl['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="licFilterTenant" class="form-select form-select-sm">
                            <option value="">Semua Pelanggan</option>
                            <?php foreach ($allTenantsOpt as $opt): ?>
                                <option value="<?php echo (int)$opt['id']; ?>"><?php echo htmlspecialchars($opt['business_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-12 col-lg-1">
                        <select id="licPerPage" class="form-select form-select-sm" title="Per Halaman">
                            <option value="10">10</option>
                            <option value="15" selected>15</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="sa-table-wrap sa-desktop-table">
                    <table class="table sa-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>License Key</th>
                                <th>Pelanggan</th>
                                <th>Mode / Paket</th>
                                <th>Masa Berlaku</th>
                                <th>Pembayaran</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="licDesktopBody">
                            <tr><td colspan="7" class="text-center text-muted py-4">Memuat data lisensi...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card List -->
                <div id="licMobileList" class="sa-mobile-list"></div>

                <!-- Pagination -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
                    <small id="licPaginationInfo" class="text-muted"></small>
                    <nav><ul id="licPaginationNav" class="pagination pagination-sm mb-0"></ul></nav>
                </div>
            </div>
        </div>

        <!-- 9. Manajemen Toko / Tenant -->
        <div class="sa-card" id="tenantSection">
            <div class="sa-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="fas fa-store-alt text-primary me-2"></i>Manajemen Toko / Tenant</h5>
                    <small class="text-muted">Kelola status, cabang, pengarsipan, dan penghapusan aman toko pelanggan.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input type="text" id="tenantSearchInput" class="form-control form-control-sm" style="width: 210px;" placeholder="Cari nama / kode tenant..." oninput="saFilterTenantsTable()">
                    <div class="btn-group btn-group-sm">
                        <a href="?tenant_archived=0#tenantSection" class="btn btn-outline-primary <?php echo $tenantShowArchived === 0 ? 'active' : ''; ?>">Aktif / Utama</a>
                        <a href="?tenant_archived=1#tenantSection" class="btn btn-outline-secondary <?php echo $tenantShowArchived === 1 ? 'active' : ''; ?>">Arsip</a>
                    </div>
                </div>
            </div>
            <div class="sa-card-body">
                <!-- Desktop Table -->
                <div class="sa-table-wrap sa-desktop-table">
                    <table class="table sa-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Toko / Pelanggan</th>
                                <th>Kode Tenant</th>
                                <th>Mode</th>
                                <th>Cabang / User</th>
                                <th>Terdaftar</th>
                                <th>Status Lisensi</th>
                                <th>Status</th>
                                <th class="text-end">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($tenants)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada toko pada daftar ini.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($tenants as $t):
                                $tid = (int)$t['id'];
                                $isArch = ((int)($t['is_archived'] ?? 0) === 1);
                                $searchAttr = htmlspecialchars(($t['business_name'] ?? '') . ' ' . ($t['tenant_code'] ?? '') . ' ' . ($t['owner_name'] ?? ''));
                            ?>
                            <tr class="sa-tenant-row" data-search="<?php echo $searchAttr; ?>">
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($t['business_name']); ?></div>
                                    <small class="text-muted">Pemilik: <?php echo htmlspecialchars($t['owner_name'] ?: '-'); ?></small>
                                </td>
                                <td><code><?php echo htmlspecialchars($t['tenant_code']); ?></code></td>
                                <td><span class="sa-badge sa-badge-<?php echo $t['deployment_mode'] === 'online' ? 'online' : 'offline'; ?>"><?php echo strtoupper($t['deployment_mode']); ?></span></td>
                                <td class="small"><strong><?php echo (int)$t['store_count']; ?></strong> toko / <strong><?php echo (int)$t['user_count']; ?></strong> user</td>
                                <td class="small text-muted"><?php echo htmlspecialchars(substr((string)$t['created_at'], 0, 10)); ?></td>
                                <td>
                                    <?php if ($t['license_status']): ?>
                                        <span class="sa-badge sa-badge-<?php echo $t['license_status'] === 'active' ? 'active' : ($t['license_status'] === 'revoked' ? 'revoked' : 'expired'); ?>"><?php echo strtoupper($t['license_status']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum ada</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isArch): ?>
                                        <span class="sa-badge sa-badge-suspended">DIARSIPKAN</span>
                                    <?php else: ?>
                                        <span class="sa-badge sa-badge-<?php echo $t['status'] === 'active' ? 'active' : 'revoked'; ?>"><?php echo strtoupper($t['status']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="saOpenTenantDetail(<?php echo $tid; ?>)" title="Lihat Detail &amp; Cabang">
                                            <i class="fas fa-eye me-1"></i>Detail
                                        </button>
                                        <a href="tenant_features.php?tenant_id=<?php echo $tid; ?>" class="btn btn-sm btn-outline-info text-dark" title="Atur Fitur Toko">
                                            <i class="fas fa-sliders-h me-1"></i>Fitur
                                        </a>
                                        <?php if (!$isArch): ?>
                                            <form method="POST" class="d-inline">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="tenant_id" value="<?php echo $tid; ?>">
                                                <input type="hidden" name="new_status" value="<?php echo $t['status'] === 'active' ? 'suspended' : 'active'; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-<?php echo $t['status'] === 'active' ? 'warning' : 'success'; ?>">
                                                    <i class="fas fa-power-off me-1"></i><?php echo $t['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <div class="dropdown d-inline-block">
                                            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-label="Menu Lainnya"></button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <?php if (!$isArch): ?>
                                                    <li><button type="button" class="dropdown-item" data-name="<?php echo htmlspecialchars($t['business_name'], ENT_QUOTES, 'UTF-8'); ?>" onclick="saArchiveTenant(<?php echo $tid; ?>, this.dataset.name)"><i class="fas fa-archive me-2 text-secondary"></i>Arsipkan Toko</button></li>
                                                <?php else: ?>
                                                    <li><button type="button" class="dropdown-item text-success" onclick="saRestoreTenant(<?php echo $tid; ?>)"><i class="fas fa-undo me-2"></i>Pulihkan dari Arsip</button></li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" data-name="<?php echo htmlspecialchars($t['business_name'], ENT_QUOTES, 'UTF-8'); ?>" onclick="saDeleteTenantPermanent(<?php echo $tid; ?>, this.dataset.name)"><i class="fas fa-trash-alt me-2"></i>Hapus Permanen</button></li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card View -->
                <div class="sa-mobile-list">
                    <?php if (empty($tenants)): ?>
                        <div class="text-center text-muted py-4 small">Tidak ada toko pada daftar ini.</div>
                    <?php endif; ?>
                    <?php foreach ($tenants as $t):
                        $tid = (int)$t['id'];
                        $isArch = ((int)($t['is_archived'] ?? 0) === 1);
                        $searchAttr = htmlspecialchars(($t['business_name'] ?? '') . ' ' . ($t['tenant_code'] ?? '') . ' ' . ($t['owner_name'] ?? ''));
                    ?>
                    <div class="sa-mobile-item sa-tenant-row" data-search="<?php echo $searchAttr; ?>">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-bold"><?php echo htmlspecialchars($t['business_name']); ?></div>
                                <code class="small"><?php echo htmlspecialchars($t['tenant_code']); ?></code>
                                <span class="sa-badge sa-badge-<?php echo $t['deployment_mode'] === 'online' ? 'online' : 'offline'; ?> ms-1"><?php echo strtoupper($t['deployment_mode']); ?></span>
                            </div>
                            <span class="sa-badge sa-badge-<?php echo $isArch ? 'suspended' : ($t['status'] === 'active' ? 'active' : 'revoked'); ?>">
                                <?php echo $isArch ? 'ARSIP' : strtoupper($t['status']); ?>
                            </span>
                        </div>
                        <div class="row g-1 small text-muted mb-2">
                            <div class="col-6">Cabang: <strong class="text-dark"><?php echo (int)$t['store_count']; ?> toko</strong></div>
                            <div class="col-6">Pengguna: <strong class="text-dark"><?php echo (int)$t['user_count']; ?> user</strong></div>
                            <div class="col-6">Terdaftar: <strong class="text-dark"><?php echo htmlspecialchars(substr((string)$t['created_at'], 0, 10)); ?></strong></div>
                            <div class="col-6">Lisensi: <strong class="text-dark"><?php echo strtoupper($t['license_status'] ?: '-'); ?></strong></div>
                        </div>
                        <div class="sa-mobile-actions-grid">
                            <button type="button" class="btn btn-sm btn-sa-primary btn-full" onclick="saOpenTenantDetail(<?php echo $tid; ?>)"><i class="fas fa-eye me-1"></i>Detail &amp; Cabang</button>
                            <a href="tenant_features.php?tenant_id=<?php echo $tid; ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-sliders-h me-1"></i>Atur Fitur</a>
                            <?php if (!$isArch): ?>
                                <form method="POST" class="d-grid">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="tenant_id" value="<?php echo $tid; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $t['status'] === 'active' ? 'suspended' : 'active'; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?php echo $t['status'] === 'active' ? 'warning' : 'success'; ?>">
                                        <i class="fas fa-power-off me-1"></i><?php echo $t['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-name="<?php echo htmlspecialchars($t['business_name'], ENT_QUOTES, 'UTF-8'); ?>" onclick="saArchiveTenant(<?php echo $tid; ?>, this.dataset.name)"><i class="fas fa-archive me-1"></i>Arsipkan</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-success" onclick="saRestoreTenant(<?php echo $tid; ?>)"><i class="fas fa-undo me-1"></i>Pulihkan</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-name="<?php echo htmlspecialchars($t['business_name'], ENT_QUOTES, 'UTF-8'); ?>" onclick="saDeleteTenantPermanent(<?php echo $tid; ?>, this.dataset.name)"><i class="fas fa-trash-alt me-1"></i>Hapus</button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Pelanggan -->
    <div class="modal fade" id="newTenantModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="create_tenant">
                    <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Pelanggan Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="mb-2"><label class="form-label small fw-bold">Nama Usaha / Toko *</label><input type="text" name="business_name" class="form-control" required></div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-sm-6"><label class="form-label small">Nama Pemilik</label><input type="text" name="owner_name" class="form-control"></div>
                            <div class="col-12 col-sm-6"><label class="form-label small">No. HP</label><input type="text" name="phone" class="form-control"></div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-sm-6"><label class="form-label small">Email</label><input type="email" name="email" class="form-control"></div>
                            <div class="col-12 col-sm-6"><label class="form-label small fw-bold">Mode Deployment</label><select name="deployment_mode" class="form-select"><option value="online">Online (SaaS)</option><option value="offline">Offline (Lokal)</option></select></div>
                        </div>
                        <hr>
                        <div class="row g-2">
                            <div class="col-12 col-sm-6"><label class="form-label small fw-bold">Username Admin Toko *</label><input type="text" name="admin_username" class="form-control" required></div>
                            <div class="col-12 col-sm-6"><label class="form-label small fw-bold">Password Admin *</label><input type="password" name="admin_password" class="form-control" required minlength="6"></div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-sa-primary btn-sm">Simpan Pelanggan</button></div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Detail Toko / Tenant & Cabang -->
    <div class="modal fade" id="tenantDetailModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-store text-primary me-2"></i>Detail Toko &amp; Manajemen Cabang</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="tenantDetailBody"></div>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Berlapis Hapus Permanen Lisensi -->
    <div class="modal fade" id="deleteLicenseModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form onsubmit="saSubmitDeleteLicense(event)">
                    <input type="hidden" id="delLicId">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Hapus Permanen Lisensi</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger small">
                            <strong>Tindakan ini tidak dapat dibatalkan!</strong> Record lisensi akan dihapus permanen, namun kunci lisensi otomatis masuk ke daftar blokir agar tidak dapat diaktifkan ulang. Data toko, pengguna, dan transaksi pelanggan tetap aman.
                        </div>
                        <table class="table table-sm table-bordered small mb-3">
                            <tr><th width="38%">Pelanggan</th><td id="delLicTenant" class="fw-bold"></td></tr>
                            <tr><th>License Key</th><td><code id="delLicKey"></code></td></tr>
                            <tr><th>Jenis Lisensi</th><td id="delLicType"></td></tr>
                            <tr><th>Status Saat Ini</th><td id="delLicStatus" class="fw-bold"></td></tr>
                        </table>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">Alasan Penghapusan *</label>
                            <textarea id="delLicReason" class="form-control form-control-sm" rows="2" required placeholder="Contoh: Lisensi salah terbit / penggantian paket"></textarea>
                        </div>
                        <div id="delLicActiveConfirmWrap" class="form-check mb-2 p-2 bg-warning bg-opacity-10 border border-warning rounded">
                            <input class="form-check-input ms-0 me-2" type="checkbox" id="delLicActiveConfirm">
                            <label class="form-check-label small fw-semibold text-danger" for="delLicActiveConfirm">
                                Saya sadar lisensi ini masih AKTIF dan akan langsung diblokir permanen.
                            </label>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-bold">Ketik <code>HAPUS LISENSI</code> untuk konfirmasi *</label>
                            <input type="text" id="delLicConfirmText" class="form-control form-control-sm" required placeholder="HAPUS LISENSI">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-bold">Hapus Permanen</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        window.SA_CSRF_TOKEN = <?php echo json_encode(getCsrfToken()); ?>;
        function saUpdatePlanNote() {
            const sel = document.getElementById('issuePlanSelect');
            const box = document.getElementById('saPlanInfoBox');
            if (!sel || !box) return;
            const code = (sel.options[sel.selectedIndex]?.getAttribute('data-code') || 'basic').toLowerCase();
            const notes = {
                basic: '<strong>Basic (1 Toko, 2 Perangkat):</strong> Kasir penjualan, produk, kategori, piutang, laporan penjualan, &amp; pengaturan dasar.',
                standard: '<strong>Standard (1 Toko, 5 Perangkat):</strong> Semua fitur Basic + Multi Satuan, Barcode, Pembelian, Supplier, Pengeluaran, Shift, Setoran Kas, Laporan Stok/Pembelian, &amp; User.',
                premium: '<strong>Premium (5 Toko, 20 Perangkat):</strong> <u>Semua fitur aktif</u> termasuk Smart Pricing, Paket Bundling, PO Barang, Pengiriman Antar Toko, Retur, Stok Opname, Import/Export Excel, &amp; Multi-Cabang.',
                custom: '<strong>Custom (10 Toko, 50 Perangkat):</strong> <u>Semua fitur aktif</u> dengan kapasitas besar &amp; dapat disesuaikan per fitur di menu <em>Atur Fitur</em>.'
            };
            box.innerHTML = (notes[code] || notes.basic) + '<div class="text-muted mt-1">* Jika menu <em>Atur Fitur</em> sudah dicentang manual, checklist tersebut menggantikan bawaan paket.</div>';
        }
        document.addEventListener('DOMContentLoaded', saUpdatePlanNote);
    </script>
    <script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/common.js"></script>
    <script src="assets/superadmin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
