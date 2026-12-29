<?php
require_once __DIR__ . '/auth_guard.php';
require_once dirname(__DIR__) . '/helpers/feature_gate_helper.php';
require_once dirname(__DIR__) . '/helpers/license_helper.php';
$superAdminId = requireSuperAdmin();

$filterTenantId = isset($_GET['tenant_id']) ? (int)$_GET['tenant_id'] : 0;
$privateKeyPath = getenv('POS_LICENSE_PRIVATE_KEY') ?: (dirname(__DIR__) . '/database/keys/license_private.pem');

// Download signed .poslic file
if (isset($_GET['download_poslic']) && (int)$_GET['download_poslic'] > 0) {
    $dlId = (int)$_GET['download_poslic'];
    $st = $conn->prepare("SELECT license_key, signed_payload, signature FROM licenses WHERE id = ? LIMIT 1");
    $st->bind_param("i", $dlId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if ($row && !empty($row['signed_payload']) && !empty($row['signature'])) {
        $fileName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $row['license_key']) . '.poslic';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        echo json_encode(['payload' => $row['signed_payload'], 'signature' => $row['signature']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$alert = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(false);
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'upload_private_key') {
        $pemText = '';
        if (isset($_FILES['private_key_file']) && (int)$_FILES['private_key_file']['error'] === UPLOAD_ERR_OK) {
            $pemText = trim((string)file_get_contents($_FILES['private_key_file']['tmp_name']));
        } elseif (!empty($_POST['private_key_pem'])) {
            $pemText = trim((string)$_POST['private_key_pem']);
        }
        $privRes = $pemText !== '' ? @openssl_pkey_get_private($pemText) : false;
        $testSig = '';
        $probe = 'POS-KEYPAIR-VERIFY-' . time();
        if (!$privRes || !@openssl_sign($probe, $testSig, $privRes, OPENSSL_ALGO_SHA256) || !verifySignedLicensePayload($probe, base64_encode($testSig))) {
            $alert = ['type' => 'danger', 'message' => 'Private Key tidak valid atau tidak cocok dengan Public Key aplikasi POS.'];
        } else {
            $keyDir = dirname($privateKeyPath);
            if (!is_dir($keyDir)) {
                @mkdir($keyDir, 0700, true);
            }
            @file_put_contents($keyDir . DIRECTORY_SEPARATOR . '.htaccess', "Deny from all\n");
            if (@file_put_contents($privateKeyPath, $pemText) !== false) {
                @chmod($privateKeyPath, 0600);
                logPlatformAudit($conn, 'install_private_key', null, 'system', 'license_private_key');
                $alert = ['type' => 'success', 'message' => 'Private Signing Key berhasil dipasang di server Super Admin. Anda sekarang dapat menerbitkan lisensi.'];
            } else {
                $alert = ['type' => 'danger', 'message' => 'Gagal menyimpan file Private Key ke ' . htmlspecialchars($privateKeyPath)];
            }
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
            $alert = ['type' => 'danger', 'message' => 'Private Signing Key belum dipasang di server Super Admin. Silakan upload file license_private.pem terlebih dahulu pada panel di bawah.'];
        } else {
            $planRow = $conn->query("SELECT plan_code FROM plans WHERE id = $planId LIMIT 1")->fetch_assoc();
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
                // Sinkronkan deployment_mode pada tabel tenants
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
    } elseif ($action === 'revoke_license') {
        $lid = (int)($_POST['license_id'] ?? 0);
        if ($lid > 0) {
            require_once __DIR__ . '/superadmin_schema_helper.php';
            ensureSuperAdminManagementSchema($conn);
            $qLic = $conn->prepare("SELECT tenant_id, license_uid, license_key FROM licenses WHERE id = ? LIMIT 1");
            $qLic->bind_param("i", $lid);
            $qLic->execute();
            $licRow = $qLic->get_result()->fetch_assoc();
            $qLic->close();

            $st = $conn->prepare("UPDATE licenses SET status = 'revoked' WHERE id = ?");
            $st->bind_param("i", $lid);
            $st->execute();
            $st->close();
            if ($licRow) {
                blocklistLicenseRecord($conn, (string)$licRow['license_uid'], (string)$licRow['license_key'], (int)$licRow['tenant_id'], 'Dicabut oleh Super Admin', $superAdminId);
                logPlatformAudit($conn, 'revoke_license', (int)$licRow['tenant_id'], 'licenses', (string)$lid, ['license_key' => $licRow['license_key']]);
            }
            $alert = ['type' => 'warning', 'message' => "Lisensi #$lid telah dicabut (REVOKED)."];
        }
    }
}

$tenants = $conn->query("SELECT id, business_name FROM tenants ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$plans = $conn->query("SELECT id, name, plan_code FROM plans WHERE is_active = 1 ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$whereLic = $filterTenantId > 0 ? "WHERE l.tenant_id = $filterTenantId" : "";
$licenses = $conn->query("SELECT l.*, t.business_name, p.name AS plan_name,
    (SELECT COALESCE(SUM(sp.amount), 0) FROM subscription_payments sp WHERE sp.license_id = l.id AND sp.payment_status = 'paid') AS paid_amount
    FROM licenses l JOIN tenants t ON t.id = l.tenant_id LEFT JOIN plans p ON p.id = l.plan_id $whereLic ORDER BY l.id DESC")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>License Management Center - Super Admin</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark px-3">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-arrow-left"></i> Dashboard Super Admin</a>
    </nav>
    <div class="container-fluid py-4">
        <?php if ($alert): ?><div class="alert alert-<?php echo $alert['type']; ?>"><?php echo htmlspecialchars($alert['message']); ?></div><?php endif; ?>
        <?php if (!is_file($privateKeyPath)): ?>
        <div class="card border-warning shadow-sm mb-3">
            <div class="card-header bg-warning text-dark fw-bold"><i class="fas fa-exclamation-triangle"></i> Pasang Private Signing Key Server Super Admin</div>
            <div class="card-body">
                <p class="small text-muted mb-2">Demi keamanan, <code>license_private.pem</code> tidak disertakan di GitHub. Upload file <code>database/keys/license_private.pem</code> dari komputer lokal Anda (atau tempel isinya) satu kali saja di server ini.</p>
                <form method="POST" enctype="multipart/form-data" class="row g-2 align-items-end">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="upload_private_key">
                    <div class="col-md-4"><label class="form-label small fw-bold">File license_private.pem</label><input type="file" name="private_key_file" class="form-control form-control-sm" accept=".pem,.key,.txt"></div>
                    <div class="col-md-6"><label class="form-label small">Atau Tempel Isi PEM</label><textarea name="private_key_pem" class="form-control form-control-sm" rows="2" placeholder="-----BEGIN EC PRIVATE KEY-----"></textarea></div>
                    <div class="col-md-2"><button type="submit" class="btn btn-warning btn-sm w-100 fw-bold">Simpan Key</button></div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">Terbitkan Lisensi Baru</div>
                    <div class="card-body">
                        <form method="POST">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="issue_license">
                            <div class="mb-2"><label class="form-label small fw-bold">Pelanggan</label><select name="tenant_id" class="form-select" required><?php foreach ($tenants as $t): ?><option value="<?php echo (int)$t['id']; ?>" <?php echo $filterTenantId === (int)$t['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['business_name']); ?></option><?php endforeach; ?></select></div>
                            <div class="row g-2 mb-2">
                                <div class="col-6"><label class="form-label small fw-bold">Mode Aplikasi</label><select name="deployment_type" class="form-select"><option value="offline">Offline (Lokal / LAN)</option><option value="online">Online (Cloud / Hosting)</option></select></div>
                                <div class="col-6"><label class="form-label small fw-bold">Jenis Lisensi</label><select name="license_type" class="form-select"><option value="subscription">Berlangganan (Bulanan/Tahunan)</option><option value="perpetual">Sekali Beli (Permanen)</option></select></div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6"><label class="form-label small fw-bold">Paket</label><select name="plan_id" class="form-select"><?php foreach ($plans as $pl): ?><option value="<?php echo (int)$pl['id']; ?>"><?php echo htmlspecialchars($pl['name']); ?></option><?php endforeach; ?></select></div>
                                <div class="col-3"><label class="form-label small">Max PC</label><input type="number" name="max_devices" class="form-control" value="2" min="1"></div>
                                <div class="col-3"><label class="form-label small">Max Toko</label><input type="number" name="max_stores" class="form-control" value="1" min="1"></div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-4"><label class="form-label small">Mulai</label><input type="date" name="starts_at" class="form-control" value="<?php echo date('Y-m-d'); ?>"></div>
                                <div class="col-5"><label class="form-label small">Berakhir (Sub)</label><input type="date" name="expires_at" class="form-control" value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>"></div>
                                <div class="col-3"><label class="form-label small">Grace</label><input type="number" name="grace_days" class="form-control" value="7" min="0"></div>
                            </div>
                            <div class="mb-2"><label class="form-label small">Device ID (Opsional, `*` = bebas)</label><input type="text" name="device_fingerprint" class="form-control" value="*"></div>
                            <div class="mb-3"><label class="form-label small">Nominal Pembayaran Tercatat (Rp)</label><input type="text" inputmode="numeric" data-rupiah="1" name="payment_amount" class="form-control" value="0"></div>
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-signature"></i> Terbitkan & Tandatangani (.poslic)</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">Daftar Lisensi Terbit</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light"><tr><th>Key</th><th>Pelanggan</th><th>Tipe / Paket</th><th>Masa Berlaku</th><th>Pembayaran</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                                <tbody>
                                    <?php foreach ($licenses as $l): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($l['license_key']); ?></code></td>
                                        <td><?php echo htmlspecialchars($l['business_name']); ?></td>
                                        <td><?php echo strtoupper($l['deployment_type']) . ' / ' . ($l['license_type'] === 'perpetual' ? 'Sekali Beli (Permanen)' : 'Berlangganan'); ?><br><small class="text-muted"><?php echo htmlspecialchars($l['plan_name'] ?? '-'); ?> (<?php echo (int)$l['max_devices']; ?> perangkat)</small></td>
                                        <td><?php echo htmlspecialchars($l['starts_at']); ?> s/d <?php echo $l['expires_at'] ? htmlspecialchars($l['expires_at']) : '<strong>Permanen</strong>'; ?></td>
                                        <td><strong>Rp <?php echo number_format((float)($l['paid_amount'] ?? 0), 0, ',', '.'); ?></strong></td>
                                        <td><span class="badge bg-<?php echo $l['status'] === 'active' ? 'success' : 'danger'; ?>"><?php echo strtoupper($l['status']); ?></span></td>
                                        <td class="text-end">
                                            <a href="?download_poslic=<?php echo (int)$l['id']; ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-download"></i> .poslic</a>
                                            <?php if ($l['status'] !== 'revoked'): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Cabut lisensi ini?');">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="revoke_license">
                                                <input type="hidden" name="license_id" value="<?php echo (int)$l['id']; ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Cabut</button>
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
    </div>
    <script src="../assets/js/common.js"></script>
</body>
</html>
