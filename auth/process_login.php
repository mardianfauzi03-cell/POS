<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/log_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';

function ensureLoginAttemptsTable(mysqli $conn): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    @$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        username VARCHAR(100) NOT NULL,
        attempted_at DATETIME NOT NULL,
        INDEX idx_ip_time (ip_address, attempted_at),
        INDEX idx_user_time (username, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function isLoginRateLimited(mysqli $conn, string $ip, string $username, int $maxAttempts = 5, int $windowMinutes = 15): bool {
    ensureLoginAttemptsTable($conn);
    $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM login_attempts WHERE (ip_address = ? OR username = ?) AND attempted_at >= ?");
    if (!$stmt) return false;
    $stmt->bind_param("sss", $ip, $username, $since);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return (int)($row['cnt'] ?? 0) >= $maxAttempts;
}

function recordFailedLoginAttempt(mysqli $conn, string $ip, string $username): void {
    ensureLoginAttemptsTable($conn);
    $now = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("INSERT INTO login_attempts (ip_address, username, attempted_at) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sss", $ip, $username, $now);
        $stmt->execute();
        $stmt->close();
    }
    // Cleanup old attempts (> 24 hours)
    $cutoff = date('Y-m-d H:i:s', time() - 86400);
    $del = $conn->prepare("DELETE FROM login_attempts WHERE attempted_at < ?");
    if ($del) {
        $del->bind_param("s", $cutoff);
        $del->execute();
        $del->close();
    }
}

function clearLoginAttempts(mysqli $conn, string $ip, string $username): void {
    ensureLoginAttemptsTable($conn);
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE ip_address = ? AND username = ?");
    if ($stmt) {
        $stmt->bind_param("ss", $ip, $username);
        $stmt->execute();
        $stmt->close();
    }
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.php");
    exit;
}

if (!validateCsrfToken()) {
    $_SESSION['error'] = "Sesi keamanan tidak valid atau kedaluwarsa. Silakan coba lagi.";
    header("Location: login.php");
    exit;
}

$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$clientIp = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);

if ($username === '' || $password === '') {
    $_SESSION['error'] = "Username dan password tidak boleh kosong";
    header("Location: login.php");
    exit;
}

if (isLoginRateLimited($conn, $clientIp, $username)) {
    $_SESSION['error'] = "Terlalu banyak percobaan login gagal. Silakan tunggu 15 menit sebelum mencoba lagi.";
    header("Location: login.php");
    exit;
}

// Auto-run SaaS v1 schema migration sekali jika database hosting belum dimigrasi
try {
    $tblChk = @$conn->query("SHOW TABLES LIKE 'tenants'");
    if (!$tblChk || $tblChk->num_rows === 0) {
        $migHelper = __DIR__ . '/../helpers/saas_migration_helper.php';
        if (file_exists($migHelper)) {
            require_once $migHelper;
            if (function_exists('ensureSaasV1Schema')) {
                ensureSaasV1Schema($conn);
            }
        }
    }
} catch (Throwable $e) {
    error_log("Auto SaaS v1 migration on login skipped/failed: " . $e->getMessage());
}

$stmt = null;
try {
    $sql = "SELECT p.*, t.status AS tenant_status, COALESCE(t.is_archived, 0) AS tenant_archived, COALESCE(t.session_version, 1) AS tenant_session_version
            FROM pengguna p
            LEFT JOIN tenants t ON t.id = p.tenant_id
            WHERE p.nama_pengguna = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
} catch (Throwable $e) {
    $stmt = null;
}

if (!$stmt) {
    try {
        $sql = "SELECT p.*, t.status AS tenant_status FROM pengguna p LEFT JOIN tenants t ON t.id = p.tenant_id WHERE p.nama_pengguna = ? LIMIT 1";
        $stmt = $conn->prepare($sql);
    } catch (Throwable $e) {
        $stmt = null;
    }
}

if (!$stmt) {
    try {
        $stmt = $conn->prepare("SELECT * FROM pengguna WHERE nama_pengguna = ? LIMIT 1");
    } catch (Throwable $e) {
        $stmt = null;
    }
}

if (!$stmt) {
    error_log("Login prepare error: " . $conn->error);
    $_SESSION['error'] = "Terjadi kesalahan sistem. Silakan coba beberapa saat lagi.";
    header("Location: login.php");
    exit;
}

$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    $user = $result->fetch_assoc();
    if (password_verify($password, $user['kata_sandi'])) {
        if (isset($user['is_active']) && (int)$user['is_active'] === 0) {
            $_SESSION['error'] = "Akun pengguna ini sedang dinonaktifkan. Hubungi Administrator toko.";
            header("Location: login.php");
            exit;
        }
        if ((int)($user['tenant_archived'] ?? 0) === 1 || (isset($user['tenant_status']) && $user['tenant_status'] === 'suspended')) {
            $_SESSION['error'] = "Akses toko Anda sedang dinonaktifkan atau diarsipkan oleh Super Admin. Hubungi pengelola aplikasi.";
            header("Location: login.php");
            exit;
        }

        $isOnline = function_exists('isOnlineEdition') && isOnlineEdition();
        $tenantId = (int)($user['tenant_id'] ?? 0);
        if ($tenantId <= 0) {
            if ($isOnline) {
                $_SESSION['error'] = "Akun tidak memiliki tenant yang valid. Hubungi Administrator.";
                header("Location: login.php");
                exit;
            }
            $tenantId = 1;
        }

        if ($isOnline) {
            $tStatus = strtolower(trim((string)($user['tenant_status'] ?? '')));
            if ($tStatus !== 'active') {
                $_SESSION['error'] = "Akun tenant tidak aktif atau belum terdaftar. Hubungi Super Admin.";
                header("Location: login.php");
                exit;
            }
        }

        $storeId = (int)($user['default_store_id'] ?? 0);
        if ($storeId <= 0 && !$isOnline) {
            $storeId = 1;
        }
        if ($storeId <= 0) {
            $_SESSION['error'] = "Akun belum memiliki toko default yang valid. Hubungi Administrator.";
            header("Location: login.php");
            exit;
        }

        // Validasi bahwa toko benar-benar milik tenant pengguna dan berstatus aktif & tidak diarsipkan
        $storeCheck = $conn->prepare("SELECT id, store_name FROM stores WHERE id = ? AND tenant_id = ? AND is_active = 1 AND COALESCE(is_archived, 0) = 0 LIMIT 1");
        if (!$storeCheck) {
            $_SESSION['error'] = "Gagal memvalidasi toko pengguna.";
            header("Location: login.php");
            exit;
        }
        $storeCheck->bind_param("ii", $storeId, $tenantId);
        $storeCheck->execute();
        $storeRow = $storeCheck->get_result()->fetch_assoc();
        $storeCheck->close();

        if (!$storeRow) {
            $_SESSION['error'] = "Toko default akun Anda tidak valid, nonaktif, atau bukan milik tenant Anda.";
            header("Location: login.php");
            exit;
        }

        clearLoginAttempts($conn, $clientIp, $username);
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        getCsrfToken();

        $_SESSION['loggedin'] = true;
        $_SESSION['login_started_at'] = time();
        $_SESSION['last_activity_at'] = time();
        $_SESSION['username'] = $user['nama_pengguna'];
        $_SESSION['role'] = $user['peran'];
        $_SESSION['role_id'] = isset($user['role_id']) ? (int)$user['role_id'] : null;
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['tenant_id'] = $tenantId;
        $_SESSION['default_store_id'] = $storeId;
        $_SESSION['active_store_id'] = $storeId;
        $_SESSION['active_store_name'] = (string)($storeRow['store_name'] ?? '');
        $_SESSION['tenant_session_version'] = max(1, (int)($user['tenant_session_version'] ?? 1));

        logLogin($conn, (int)$user['id'], $user['nama_pengguna']);

        require_once __DIR__ . '/../helpers/menu_access_helper.php';
        $targetRedirect = resolveUserPostLoginRedirect($conn, $user);
        if ($targetRedirect === null) {
            session_unset();
            session_destroy();
            session_start();
            $_SESSION['error'] = "Akun Anda belum memiliki hak akses ke halaman mana pun. Hubungi Administrator.";
            header("Location: login.php");
            exit;
        }

        header("Location: " . $targetRedirect);
        exit;
    }
}

recordFailedLoginAttempt($conn, $clientIp, $username);
$_SESSION['error'] = "Username atau password salah";
header("Location: login.php");
exit;
