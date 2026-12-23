<?php
require_once __DIR__ . '/auth_guard.php';

if (!empty($_SESSION['super_admin_loggedin']) && !empty($_SESSION['super_admin_id'])) {
    header('Location: index.php');
    exit;
}

function ensureSuperAdminLoginAttemptsTable(mysqli $conn): void {
    @$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        username VARCHAR(100) NOT NULL,
        attempted_at DATETIME NOT NULL,
        INDEX idx_ip_time (ip_address, attempted_at),
        INDEX idx_user_time (username, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function isSuperAdminRateLimited(mysqli $conn, string $ip, string $username): bool {
    ensureSuperAdminLoginAttemptsTable($conn);
    $key = 'SA:' . $username;
    $since = date('Y-m-d H:i:s', time() - 900);
    $stmt = @$conn->prepare("SELECT COUNT(*) AS cnt FROM login_attempts WHERE (ip_address = ? OR username = ?) AND attempted_at >= ?");
    if (!$stmt) return false;
    $stmt->bind_param("sss", $ip, $key, $since);
    $stmt->execute();
    $cnt = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    return $cnt >= 5;
}

function recordSuperAdminFailedAttempt(mysqli $conn, string $ip, string $username): void {
    ensureSuperAdminLoginAttemptsTable($conn);
    $key = 'SA:' . $username;
    $now = date('Y-m-d H:i:s');
    $stmt = @$conn->prepare("INSERT INTO login_attempts (ip_address, username, attempted_at) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sss", $ip, $key, $now);
        $stmt->execute();
        $stmt->close();
    }
}

$hasSuperAdmin = false;
try {
    $cntRes = @$conn->query("SELECT COUNT(*) AS cnt FROM super_admins");
    $hasSuperAdmin = $cntRes && ((int)($cntRes->fetch_assoc()['cnt'] ?? 0) > 0);
} catch (Throwable $e) {
    $hasSuperAdmin = false;
}

$setupTokenConfigured = trim((string)($appEnv['SUPERADMIN_SETUP_TOKEN'] ?? getenv('SUPERADMIN_SETUP_TOKEN') ?: ''));
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientIp = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    $username = trim((string)($_POST['username'] ?? ''));

    if (!validateCsrfToken()) {
        $error = 'Sesi keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif (!$hasSuperAdmin && ($_POST['action'] ?? '') === 'init_setup') {
        $providedToken = trim((string)($_POST['setup_token'] ?? ''));
        if ($setupTokenConfigured === '' || !hash_equals($setupTokenConfigured, $providedToken)) {
            $error = 'Setup Super Admin awal melalui web memerlukan SUPERADMIN_SETUP_TOKEN yang valid di .env, atau gunakan CLI create_superadmin_cli.php.';
        } else {
            $fullName = trim((string)($_POST['full_name'] ?? 'Super Admin'));
            $password = (string)($_POST['password'] ?? '');
            if ($username === '' || strlen($password) < 8) {
                $error = 'Username wajib diisi dan password minimal 8 karakter.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO super_admins (username, password_hash, full_name, is_active) VALUES (?, ?, ?, 1)");
                $stmt->bind_param("sss", $username, $hash, $fullName);
                if ($stmt->execute()) {
                    $hasSuperAdmin = true;
                    $success = 'Akun Super Admin pertama berhasil dibuat. Silakan login.';
                } else {
                    $error = 'Gagal membuat akun Super Admin.';
                }
                $stmt->close();
            }
        }
    } elseif (isSuperAdminRateLimited($conn, $clientIp, $username)) {
        $error = 'Terlalu banyak percobaan login gagal. Silakan tunggu 15 menit.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $stmt = $conn->prepare("SELECT id, username, password_hash, full_name, is_active FROM super_admins WHERE username = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && (int)$row['is_active'] === 1 && password_verify($password, $row['password_hash'])) {
                $delAtt = @$conn->prepare("DELETE FROM login_attempts WHERE ip_address = ? OR username = ?");
                if ($delAtt) {
                    $saKey = 'SA:' . $username;
                    $delAtt->bind_param("ss", $clientIp, $saKey);
                    $delAtt->execute();
                    $delAtt->close();
                }
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                getCsrfToken();

                $_SESSION['super_admin_loggedin'] = true;
                $_SESSION['super_admin_id'] = (int)$row['id'];
                $_SESSION['super_admin_username'] = $row['username'];
                $_SESSION['super_admin_name'] = $row['full_name'];
                $_SESSION['is_super_admin'] = true;

                $upd = $conn->prepare("UPDATE super_admins SET last_login_at = NOW() WHERE id = ?");
                $upd->bind_param("i", $row['id']);
                $upd->execute();
                $upd->close();

                header('Location: index.php');
                exit;
            }
        }
        recordSuperAdminFailedAttempt($conn, $clientIp, $username);
        $error = 'Username atau password Super Admin salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Portal - POS Platform</title>
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card shadow-lg border-0" style="width: 100%; max-width: 420px; border-radius: 16px;">
        <div class="card-body p-4">
            <div class="text-center mb-3">
                <i class="fas fa-shield-alt fa-2x text-primary mb-2"></i>
                <h4 class="fw-bold mb-0"><?php echo $hasSuperAdmin ? 'Super Admin Login' : 'Setup Super Admin Awal'; ?></h4>
                <small class="text-muted">Platform & License Management Center</small>
                <div class="text-muted mt-1" style="font-size: 11px;">Gunakan akun khusus Super Admin (terpisah dari akun Admin Toko/Kasir).</div>
            </div>
            <?php if ($error): ?><div class="alert alert-danger py-2 small"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <?php if ($success): ?><div class="alert alert-success py-2 small"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

            <form method="POST">
                <?php echo csrfField(); ?>
                <?php if (!$hasSuperAdmin): ?>
                    <input type="hidden" name="action" value="init_setup">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Setup Token (.env SUPERADMIN_SETUP_TOKEN)</label>
                        <input type="password" name="setup_token" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nama Lengkap</label>
                        <input type="text" name="full_name" class="form-control" value="Super Admin" required>
                    </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Username</label>
                    <input type="text" name="username" class="form-control" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Password <?php echo !$hasSuperAdmin ? '(min. 8 karakter)' : ''; ?></label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 fw-bold">
                    <?php echo $hasSuperAdmin ? 'Masuk ke Super Admin' : 'Buat Akun Super Admin'; ?>
                </button>
            </form>
        </div>
    </div>
</body>
</html>
