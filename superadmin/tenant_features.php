<?php
require_once __DIR__ . '/auth_guard.php';
require_once dirname(__DIR__) . '/helpers/feature_gate_helper.php';
$superAdminId = requireSuperAdmin();

$tenantId = isset($_GET['tenant_id']) ? (int)$_GET['tenant_id'] : 1;
$stmtT = $conn->prepare("SELECT * FROM tenants WHERE id = ? LIMIT 1");
$stmtT->bind_param("i", $tenantId);
$stmtT->execute();
$tenant = $stmtT->get_result()->fetch_assoc();
$stmtT->close();
if (!$tenant) {
    header('Location: index.php');
    exit;
}

$alert = null;
$defs = getPlatformFeatureDefinitions();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(false);
    $posted = $_POST['features'] ?? [];
    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM tenant_features WHERE tenant_id = ?");
        $del->bind_param("i", $tenantId);
        $del->execute();
        $del->close();

        $ins = $conn->prepare("INSERT INTO tenant_features (tenant_id, feature_key, is_enabled, updated_by_superadmin) VALUES (?, ?, ?, ?)");
        foreach ($defs as $fKey => $fLabel) {
            $en = !empty($posted[$fKey]) ? 1 : 0;
            $ins->bind_param("isii", $tenantId, $fKey, $en, $superAdminId);
            $ins->execute();
        }
        $ins->close();
        $conn->commit();
        clearTenantFeatureCache($tenantId);
        logPlatformAudit($conn, 'update_tenant_features', $tenantId, 'tenant_features', (string)$tenantId, ['enabled_count' => count($posted)]);
        $alert = ['type' => 'success', 'message' => 'Checklist fitur pelanggan berhasil disimpan.'];
    } catch (Throwable $e) {
        $conn->rollback();
        $alert = ['type' => 'danger', 'message' => 'Gagal menyimpan checklist fitur: ' . $e->getMessage()];
    }
}

$enabledMap = getTenantEnabledFeatures($conn, $tenantId);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checklist Fitur Pelanggan - Super Admin</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <style>
        .feature-checkbox {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #475569 !important;
            cursor: pointer;
            flex-shrink: 0;
        }
        .feature-checkbox:checked {
            background-color: #0d6efd !important;
            border-color: #0d6efd !important;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark px-3">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-arrow-left"></i> Kembali ke Dashboard</a>
    </nav>
    <div class="container py-4">
        <?php if ($alert): ?><div class="alert alert-<?php echo $alert['type']; ?>"><?php echo htmlspecialchars($alert['message']); ?></div><?php endif; ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">Checklist Fitur: <?php echo htmlspecialchars($tenant['business_name']); ?> (#<?php echo $tenantId; ?>)</h5>
                <small class="text-muted">Fitur yang dinonaktifkan otomatis hilang dari navigasi dan diblokir di URL/API tanpa mengubah kode aplikasi.</small>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?php echo csrfField(); ?>
                    <div class="row g-2">
                        <?php foreach ($defs as $fKey => $fLabel): ?>
                            <div class="col-md-4 col-sm-6">
                                <label class="border rounded p-2 d-flex align-items-center gap-2 bg-white w-100">
                                    <input type="checkbox" class="form-check-input mt-0 feature-checkbox" name="features[<?php echo htmlspecialchars($fKey); ?>]" value="1" <?php echo !empty($enabledMap[$fKey]) ? 'checked' : ''; ?>>
                                    <span><strong><?php echo htmlspecialchars($fLabel); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($fKey); ?></small></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-4 text-end">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Checklist Fitur</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
