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
    $currentUserId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
    if ($id <= 0 || $id === $currentUserId) {
        header("Location: users.php?error=self_delete");
        exit;
    }

    try {
        $getStmt = $conn->prepare("SELECT nama_pengguna FROM pengguna WHERE id = ?");
        $getStmt->bind_param("i", $id);
        $getStmt->execute();
        $getResult = $getStmt->get_result();
        $user = $getResult->fetch_assoc();
        $getStmt->close();

        try {
            $delAccess = $conn->prepare("DELETE FROM user_menu_access WHERE user_id = ?");
            if ($delAccess) {
                $delAccess->bind_param("i", $id);
                $delAccess->execute();
                $delAccess->close();
            }
        } catch (Throwable $ignored) {}

        $sql = "DELETE FROM pengguna WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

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
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $username = trim((string)($_POST['username'] ?? ''));
    $rawRole = strtolower(trim((string)($_POST['role'] ?? 'user')));
    $role = in_array($rawRole, ['user', 'admin'], true) ? $rawRole : 'user';
    
    if ($id > 0) {
        // Update existing user
        if (!empty($_POST['password'])) {
            // Update with new password
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $sql = "UPDATE pengguna SET nama_pengguna = ?, kata_sandi = ?, peran = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssi", $username, $password, $role, $id);
        } else {
            // Update without changing password
            $sql = "UPDATE pengguna SET nama_pengguna = ?, peran = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssi", $username, $role, $id);
        }
    } else {
        // Insert new user
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $sql = "INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $username, $password, $role);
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

            // Set default menu access berdasarkan role
            if (strtolower($role) !== 'admin') {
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