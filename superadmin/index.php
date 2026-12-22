<?php
require_once __DIR__ . '/auth_guard.php';
$superAdminId = requireSuperAdmin();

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

                // Buat store pusat default
                $ss = $conn->prepare("INSERT INTO stores (tenant_id, store_code, store_name, phone, is_pusat, is_active) VALUES (?, 'PUSAT', ?, ?, 1, 1)");
                $ss->bind_param("iss", $newTenantId, $businessName, $phone);
                $ss->execute();
                $newStoreId = (int)$conn->insert_id;
                $ss->close();

                // Buat baris pengaturan toko default
                $sp = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, no_tlp_toko, footer_struk) VALUES (?, ?, ?, ?, 'Terima Kasih Atas Kunjungannya')");
                $sp->bind_param("iiss", $newTenantId, $newStoreId, $businessName, $phone);
                $sp->execute();
                $sp->close();

                // Buat role default untuk tenant baru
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

                // Buat akun Admin Toko pertama
                $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
                $su = $conn->prepare("INSERT INTO pengguna (nama_pengguna, kata_sandi, peran, role_id, tenant_id, store_id, default_store_id, is_active) VALUES (?, ?, 'admin', ?, ?, ?, ?, 1)");
                $su->bind_param("ssiiii", $adminUser, $passHash, $adminRoleId, $newTenantId, $newStoreId, $newStoreId);
                $su->execute();
                $su->close();

                $conn->commit();
                logPlatformAudit($conn, 'create_tenant', $newTenantId, 'tenants', (string)$newTenantId, ['business_name' => $businessName, 'mode' => $depMode]);
                $alert = ['type' => 'success', 'message' => "Pelanggan '$businessName' berhasil dibuat (Kode: $tenantCode)."];
            } catch (Throwable $e) {
                $conn->rollback();
                $alert = ['type' => 'danger', 'message' => 'Gagal membuat pelanggan: ' . $e->getMessage()];
            }
        }
    } elseif ($action === 'toggle_status') {
        $tid = (int)($_POST['tenant_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
        if ($tid > 0) {
            $st = $conn->prepare("UPDATE tenants SET status = ? WHERE id = ?");
            $st->bind_param("si", $newStatus, $tid);
            $st->execute();
            $st->close();
            logPlatformAudit($conn, 'toggle_tenant_status', $tid, 'tenants', (string)$tid, ['status' => $newStatus]);
            $alert = ['type' => 'success', 'message' => "Status pelanggan #$tid diubah menjadi " . strtoupper($newStatus) . "."];
        }
    }
}

$totalTenants = (int)($conn->query("SELECT COUNT(*) FROM tenants")->fetch_row()[0] ?? 0);
$activeLicenses = (int)($conn->query("SELECT COUNT(*) FROM licenses WHERE status IN ('active','grace')")->fetch_row()[0] ?? 0);
$expiringSoon = (int)($conn->query("SELECT COUNT(*) FROM licenses WHERE license_type='subscription' AND status='active' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)")->fetch_row()[0] ?? 0);
$totalPayments = (float)($conn->query("SELECT COALESCE(SUM(amount),0) FROM subscription_payments WHERE payment_status='paid'")->fetch_row()[0] ?? 0);

$tenants = [];
$q = $conn->query("SELECT t.*,
    (SELECT COUNT(*) FROM stores s WHERE s.tenant_id = t.id AND s.is_active = 1) AS store_count,
    (SELECT COUNT(*) FROM pengguna u WHERE u.tenant_id = t.id) AS user_count,
    (SELECT l.status FROM licenses l WHERE l.tenant_id = t.id ORDER BY l.id DESC LIMIT 1) AS license_status,
    (SELECT l.license_type FROM licenses l WHERE l.tenant_id = t.id ORDER BY l.id DESC LIMIT 1) AS license_type,
    (SELECT l.expires_at FROM licenses l WHERE l.tenant_id = t.id ORDER BY l.id DESC LIMIT 1) AS expires_at,
    (SELECT COALESCE(SUM(sp.amount), 0) FROM subscription_payments sp WHERE sp.tenant_id = t.id AND sp.payment_status = 'paid') AS total_paid
    FROM tenants t ORDER BY t.id DESC");
while ($q && $r = $q->fetch_assoc()) {
    $tenants[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard - POS Platform</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-crown text-warning"></i> Super Admin POS</a>
        <div class="ms-auto d-flex align-items-center gap-2">
            <a href="licenses.php" class="btn btn-outline-light btn-sm"><i class="fas fa-key"></i> License Center</a>
            <a href="logout.php" class="btn btn-danger btn-sm"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <?php if ($alert): ?>
            <div class="alert alert-<?php echo $alert['type']; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($alert['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Total Pelanggan (Tenants)</small><h3 class="fw-bold mb-0"><?php echo $totalTenants; ?></h3></div></div></div>
            <div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Lisensi Aktif</small><h3 class="fw-bold text-success mb-0"><?php echo $activeLicenses; ?></h3></div></div></div>
            <div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Akan Habis (&le; 14 Hari)</small><h3 class="fw-bold text-warning mb-0"><?php echo $expiringSoon; ?></h3></div></div></div>
            <div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><small class="text-muted">Total Pembayaran Tercatat</small><h3 class="fw-bold text-primary mb-0">Rp <?php echo number_format($totalPayments, 0, ',', '.'); ?></h3></div></div></div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-bold">Daftar Pelanggan (Tenants)</h5>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newTenantModal"><i class="fas fa-plus"></i> Tambah Pelanggan</button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ID / Kode</th>
                                <th>Nama Usaha</th>
                                <th>Mode</th>
                                <th>Cabang / User</th>
                                <th>Lisensi</th>
                                <th>Pembayaran</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tenants as $t): ?>
                            <tr>
                                <td><strong>#<?php echo (int)$t['id']; ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($t['tenant_code']); ?></small></td>
                                <td><strong><?php echo htmlspecialchars($t['business_name']); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($t['owner_name'] ?? '-'); ?></small></td>
                                <td><span class="badge bg-<?php echo $t['deployment_mode'] === 'online' ? 'primary' : 'secondary'; ?>"><?php echo strtoupper($t['deployment_mode']); ?></span></td>
                                <td><?php echo (int)$t['store_count']; ?> toko / <?php echo (int)$t['user_count']; ?> user</td>
                                <td>
                                    <?php if ($t['license_status']): ?>
                                        <span class="badge bg-<?php echo $t['license_status'] === 'active' ? 'success' : 'warning text-dark'; ?>"><?php echo strtoupper($t['license_status']); ?></span>
                                        <small class="d-block text-muted"><?php echo htmlspecialchars($t['license_type'] ?? ''); ?> <?php echo $t['expires_at'] ? '(' . $t['expires_at'] . ')' : ''; ?></small>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum ada</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong class="text-primary">Rp <?php echo number_format((float)($t['total_paid'] ?? 0), 0, ',', '.'); ?></strong></td>
                                <td><span class="badge bg-<?php echo $t['status'] === 'active' ? 'success' : 'danger'; ?>"><?php echo strtoupper($t['status']); ?></span></td>
                                <td class="text-end">
                                    <a href="tenant_features.php?tenant_id=<?php echo (int)$t['id']; ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-sliders-h"></i> Fitur</a>
                                    <a href="licenses.php?tenant_id=<?php echo (int)$t['id']; ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-key"></i> Lisensi</a>
                                    <form method="POST" class="d-inline">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="tenant_id" value="<?php echo (int)$t['id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $t['status'] === 'active' ? 'suspended' : 'active'; ?>">
                                        <button type="submit" class="btn btn-outline-<?php echo $t['status'] === 'active' ? 'danger' : 'success'; ?> btn-sm">
                                            <?php echo $t['status'] === 'active' ? 'Suspend' : 'Aktifkan'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="newTenantModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="create_tenant">
                    <div class="modal-header"><h5 class="modal-title">Tambah Pelanggan Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="mb-2"><label class="form-label small fw-bold">Nama Usaha / Toko *</label><input type="text" name="business_name" class="form-control" required></div>
                        <div class="row g-2 mb-2">
                            <div class="col-6"><label class="form-label small">Nama Pemilik</label><input type="text" name="owner_name" class="form-control"></div>
                            <div class="col-6"><label class="form-label small">No. HP</label><input type="text" name="phone" class="form-control"></div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" class="form-control"></div>
                            <div class="col-6"><label class="form-label small fw-bold">Mode Deployment</label><select name="deployment_mode" class="form-select"><option value="online">Online (SaaS)</option><option value="offline">Offline (Lokal)</option></select></div>
                        </div>
                        <hr>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label small fw-bold">Username Admin Toko *</label><input type="text" name="admin_username" class="form-control" required></div>
                            <div class="col-6"><label class="form-label small fw-bold">Password Admin *</label><input type="password" name="admin_password" class="form-control" required minlength="6"></div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary btn-sm">Simpan Pelanggan</button></div>
                </form>
            </div>
        </div>
    </div>
    <script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
