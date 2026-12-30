<?php
session_start();

if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce granular permission untuk manajemen hak akses pengguna
if (!hasSettingsPermission($conn, 'settings_user_management')) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Anda tidak memiliki izin untuk mengatur hak akses pengguna.'
    ];
    header('Location: settings.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: settings.php');
    exit;
}

if (!ensureUserMenuAccessTable($conn)) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Gagal menyiapkan tabel akses menu pengguna.'
    ];
    header('Location: settings.php');
    exit;
}

$userId = isset($_POST['target_user_id']) ? (int)$_POST['target_user_id'] : 0;
$selectedKeys = isset($_POST['menu_keys']) && is_array($_POST['menu_keys']) ? $_POST['menu_keys'] : [];

if ($userId <= 0) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Pengguna tidak valid.'
    ];
    header('Location: settings.php');
    exit;
}

$tenantId = (int)requireValidTenantContext(false);
$storeId = (int)getCurrentStoreId();
$userStmt = $conn->prepare("SELECT id, nama_pengguna, peran FROM pengguna WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
if (!$userStmt) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Gagal membaca data pengguna.'
    ];
    header('Location: settings.php');
    exit;
}

$userStmt->bind_param('iii', $userId, $tenantId, $storeId);
$userStmt->execute();
$userResult = $userStmt->get_result();
$targetUser = $userResult ? $userResult->fetch_assoc() : null;
$userStmt->close();

if (!$targetUser) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Pengguna tidak ditemukan.'
    ];
    header('Location: settings.php');
    exit;
}

if ($targetUser['peran'] === 'admin') {
    $_SESSION['alert'] = [
        'type' => 'warning',
        'message' => 'Akses menu untuk admin tidak perlu diatur karena admin otomatis memiliki akses penuh.'
    ];
    header('Location: settings.php?tab=user&target_user_id=' . urlencode((string)$userId));
    exit;
}

if (!saveUserAllowedMenuKeys($conn, $userId, $selectedKeys, $targetUser['peran'])) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Gagal menyimpan pengaturan akses menu.'
    ];
    header('Location: settings.php?tab=user&target_user_id=' . urlencode((string)$userId));
    exit;
}

$_SESSION['alert'] = [
    'type' => 'success',
    'message' => 'Akses menu untuk pengguna ' . $targetUser['nama_pengguna'] . ' berhasil diperbarui.'
];
header('Location: settings.php?tab=user&target_user_id=' . urlencode((string)$userId));
exit;
