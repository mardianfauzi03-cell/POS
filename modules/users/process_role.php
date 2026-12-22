<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/permission_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/log_helper.php';

enforceMenuAccess($conn, 'users');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: roles.php');
    exit;
}

verifyCsrfOrDie(false);

$tenantId = requireValidTenantContext(false);
$action = trim((string)($_POST['action'] ?? ''));

if ($action === 'create_role') {
    $roleName = trim((string)($_POST['role_name'] ?? ''));
    if ($roleName === '') {
        header('Location: roles.php?error=1');
        exit;
    }
    try {
        $stmt = $conn->prepare("INSERT INTO roles (tenant_id, role_name, is_system_admin) VALUES (?, ?, 0)");
        $stmt->bind_param("is", $tenantId, $roleName);
        if ($stmt->execute()) {
            $newId = (int)$conn->insert_id;
            $stmt->close();
            if (!empty($_SESSION['user_id'])) {
                logActivity($conn, (int)$_SESSION['user_id'], "Tambah role - $roleName", 'roles', $newId);
            }
            header("Location: roles.php?role_id=$newId&success=1");
            exit;
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('create_role error: ' . $e->getMessage());
    }
    header('Location: roles.php?error=1');
    exit;
}

if ($action === 'save_permissions') {
    $roleId = (int)($_POST['role_id'] ?? 0);
    if ($roleId <= 0) {
        header('Location: roles.php?error=1');
        exit;
    }

    // Pastikan role milik tenant ini dan bukan system admin
    $chk = $conn->prepare("SELECT id, role_name, is_system_admin FROM roles WHERE id = ? AND tenant_id = ? LIMIT 1");
    $chk->bind_param("ii", $roleId, $tenantId);
    $chk->execute();
    $roleRow = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$roleRow || (int)$roleRow['is_system_admin'] === 1) {
        header('Location: roles.php?error=1');
        exit;
    }

    $featureDefs = getPlatformFeatureDefinitions();
    $enabledFeatures = getTenantEnabledFeatures($conn, $tenantId);
    $postedPerms = $_POST['perms'] ?? [];

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM role_permissions WHERE role_id = ?");
        $del->bind_param("i", $roleId);
        $del->execute();
        $del->close();

        $ins = $conn->prepare("INSERT INTO role_permissions (role_id, module_key, can_view, can_create, can_edit, can_delete, can_export, can_print, can_approval) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($featureDefs as $fKey => $fLabel) {
            if (empty($enabledFeatures[$fKey])) continue;
            $p = $postedPerms[$fKey] ?? [];
            $v = !empty($p['view']) ? 1 : 0;
            $c = !empty($p['create']) ? 1 : 0;
            $e = !empty($p['edit']) ? 1 : 0;
            $d = !empty($p['delete']) ? 1 : 0;
            $x = !empty($p['export']) ? 1 : 0;
            $pr = !empty($p['print']) ? 1 : 0;
            $ap = !empty($p['approval']) ? 1 : 0;
            if ($v || $c || $e || $d || $x || $pr || $ap) {
                $ins->bind_param("isiiiiiii", $roleId, $fKey, $v, $c, $e, $d, $x, $pr, $ap);
                $ins->execute();
            }
        }
        $ins->close();
        $conn->commit();

        if (!empty($_SESSION['user_id'])) {
            logActivity($conn, (int)$_SESSION['user_id'], "Update permission role - " . $roleRow['role_name'], 'roles', $roleId);
        }
        header("Location: roles.php?role_id=$roleId&success=1");
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('save_permissions error: ' . $e->getMessage());
        header("Location: roles.php?role_id=$roleId&error=1");
        exit;
    }
}

header('Location: roles.php');
exit;
