<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';

// Enforce menu access untuk users
enforceMenuAccess($conn, 'users');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: users.php?error=method");
    exit;
}

verifyCsrfOrDie(false);

if (($_POST['action'] ?? '') === 'delete') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $tenantId = (int)requireValidTenantContext(false);
    $storeId = (int)getCurrentStoreId();
    $currentUserId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
    if ($id <= 0 || $id === $currentUserId) {
        header("Location: users.php?error=self_delete");
        exit;
    }

    try {
        $getStmt = $conn->prepare("SELECT nama_pengguna FROM pengguna WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $getStmt->bind_param("iii", $id, $tenantId, $storeId);
        $getStmt->execute();
        $getResult = $getStmt->get_result();
        $user = $getResult->fetch_assoc();
        $getStmt->close();

        if (!$user) {
            header("Location: users.php?error=2");
            exit;
        }

        try {
            $delAccess = $conn->prepare("DELETE FROM user_menu_access WHERE user_id = ? AND tenant_id = ? AND (store_id = ? OR store_id IS NULL OR store_id = 0)");
            if ($delAccess) {
                $delAccess->bind_param("iii", $id, $tenantId, $storeId);
                $delAccess->execute();
                $delAccess->close();
            }
        } catch (Throwable $ignored) {}

        $sql = "DELETE FROM pengguna WHERE id = ? AND tenant_id = ? AND store_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iii", $id, $tenantId, $storeId);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
                if ($user_id && $user) {
                    logActivity($conn, $user_id, "Hapus pengguna - " . $user['nama_pengguna'], "pengguna", $id);
                }
            }
            header("Location: users.php?success=2");
        } else {
            header("Location: users.php?error=2");
        }
    } catch (Throwable $e) {
        error_log('process_user delete error: ' . $e->getMessage());
        $code = method_exists($e, 'getCode') ? (int)$e->getCode() : 0;
        if ($code === 1451 || stripos($e->getMessage(), 'foreign key constraint') !== false) {
            header("Location: users.php?error=fk");
        } else {
            header("Location: users.php?error=2");
        }
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenantId = (int)requireValidTenantContext(false);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        header("Location: users.php?error=1");
        exit;
    }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $username = trim((string)($_POST['username'] ?? ''));
    $rawRole = strtolower(trim((string)($_POST['role'] ?? 'user')));
    $role = in_array($rawRole, ['user', 'admin'], true) ? $rawRole : 'user';
    $roleId = isset($_POST['role_id']) && (int)$_POST['role_id'] > 0 ? (int)$_POST['role_id'] : null;

    if ($roleId !== null) {
        $chkRole = $conn->prepare("SELECT id, is_system_admin FROM roles WHERE id = ? AND tenant_id = ? LIMIT 1");
        if ($chkRole) {
            $chkRole->bind_param("ii", $roleId, $tenantId);
            $chkRole->execute();
            $roleRes = $chkRole->get_result()->fetch_assoc();
            $chkRole->close();
            if (!$roleRes) {
                $roleId = null;
            } elseif ((int)$roleRes['is_system_admin'] === 1) {
                $role = 'admin';
            }
        }
    }
    
    $rawLanding = strtolower(trim((string)($_POST['default_landing_page'] ?? 'dashboard')));
    $defaultLandingPage = in_array($rawLanding, ['dashboard', 'sales'], true) ? $rawLanding : 'dashboard';
    $hasLandingCol = false;
    $chkLandingCol = @$conn->query("SHOW COLUMNS FROM pengguna LIKE 'default_landing_page'");
    if ($chkLandingCol && $chkLandingCol->num_rows > 0) {
        $hasLandingCol = true;
    }

    if ($id > 0) {
        // Pastikan user target benar-benar milik tenant & toko aktif (tolak lintas cabang/pusat)
        $chkTarget = $conn->prepare("SELECT id FROM pengguna WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        if (!$chkTarget) {
            header("Location: users.php?error=1");
            exit;
        }
        $chkTarget->bind_param("iii", $id, $tenantId, $storeId);
        $chkTarget->execute();
        $targetExists = $chkTarget->get_result()->num_rows > 0;
        $chkTarget->close();
        if (!$targetExists) {
            header("Location: users.php?error=1");
            exit;
        }

        // Update existing user (tanpa mengubah tenant_id/store_id)
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            if ($hasLandingCol) {
                $sql = "UPDATE pengguna SET nama_pengguna = ?, kata_sandi = ?, peran = ?, role_id = ?, default_landing_page = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssisiii", $username, $password, $role, $roleId, $defaultLandingPage, $id, $tenantId, $storeId);
            } else {
                $sql = "UPDATE pengguna SET nama_pengguna = ?, kata_sandi = ?, peran = ?, role_id = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssiiii", $username, $password, $role, $roleId, $id, $tenantId, $storeId);
            }
        } else {
            if ($hasLandingCol) {
                $sql = "UPDATE pengguna SET nama_pengguna = ?, peran = ?, role_id = ?, default_landing_page = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssisiii", $username, $role, $roleId, $defaultLandingPage, $id, $tenantId, $storeId);
            } else {
                $sql = "UPDATE pengguna SET nama_pengguna = ?, peran = ?, role_id = ? WHERE id = ? AND tenant_id = ? AND store_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssiiii", $username, $role, $roleId, $id, $tenantId, $storeId);
            }
        }
    } else {
        // Insert new user
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        if ($hasLandingCol) {
            $sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran, role_id, default_landing_page, tenant_id, store_id, default_store_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssisiii", $username, $password, $role, $roleId, $defaultLandingPage, $tenantId, $storeId, $storeId);
        } else {
            $sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran, role_id, tenant_id, store_id, default_store_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssiiii", $username, $password, $role, $roleId, $tenantId, $storeId, $storeId);
        }
    }

    try {
        if ($stmt->execute()) {
            $userId = $id > 0 ? $id : $conn->insert_id;

            // Log aktivitas
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            if ($user_id) {
                $action = $id > 0 ? 'Edit' : 'Tambah';
                logActivity($conn, $user_id, "$action pengguna - $username ($role)", "pengguna", $userId);
            }

            // Ensure user_menu_access table exists
            ensureUserMenuAccessTable($conn);

            // Set default menu access hanya saat membuat user baru (agar edit halaman awal tidak menimpa hak akses custom)
            if ($id === 0 && strtolower($role) !== 'admin') {
                $defaultMenus = getDefaultAllowedMenuKeysForRole($role);
                saveUserAllowedMenuKeys($conn, $userId, $defaultMenus, $role);
            }

            header("Location: users.php?success=" . ($id > 0 ? "3" : "1"));
        } else {
            header("Location: users.php?error=1");
        }
    } catch (Throwable $e) {
        error_log('process_user save error: ' . $e->getMessage());
        header("Location: users.php?error=1");
    }
    exit;
}

header("Location: users.php");
?>