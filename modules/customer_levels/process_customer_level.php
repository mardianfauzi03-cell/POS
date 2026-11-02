<?php
/**
 * Process Customer Level
 * Backend handler untuk CRUD level pelanggan
 */

session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_smart_pricing.php';

// Enforce authentication & role
if (!isset($_SESSION['loggedin']) || !$_SESSION['loggedin']) {
    header("Location: ../../auth/login.php");
    exit;
}
enforceMenuAccess($conn, 'customer_levels');

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
          (isset($_POST['is_ajax']) && $_POST['is_ajax'] === '1');

function respondResult($success, $message, $isAjax) {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $success, 'message' => $message]);
        exit;
    }
    $_SESSION['alert'] = [
        'type' => $success ? 'success' : 'danger',
        'message' => $message
    ];
    header("Location: customer_levels.php");
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'add') {
    $kode = strtoupper(trim($_POST['kode'] ?? ''));
    $nama = trim($_POST['nama'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $urutan = intval($_POST['urutan'] ?? 0);
    $is_default_umum = isset($_POST['is_default_umum']) ? 1 : 0;
    $is_default_baru = isset($_POST['is_default_baru']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($kode === '' || $nama === '') {
        respondResult(false, 'Kode dan Nama Level wajib diisi.', $isAjax);
    }

    // Check kode duplicate
    $checkStmt = $conn->prepare("SELECT id FROM level_pelanggan WHERE LOWER(kode) = LOWER(?) LIMIT 1");
    $checkStmt->bind_param("s", $kode);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $checkStmt->close();
        respondResult(false, "Kode level '$kode' sudah digunakan. Gunakan kode lain.", $isAjax);
    }
    $checkStmt->close();

    // Reset default flags if this is marked as default
    if ($is_default_umum === 1) {
        $conn->query("UPDATE level_pelanggan SET is_default_umum = 0");
    }
    if ($is_default_baru === 1) {
        $conn->query("UPDATE level_pelanggan SET is_default_baru = 0");
    }

    $stmt = $conn->prepare("
        INSERT INTO level_pelanggan (kode, nama, deskripsi, urutan, is_default_umum, is_default_baru, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sssiiii", $kode, $nama, $deskripsi, $urutan, $is_default_umum, $is_default_baru, $is_active);

    if ($stmt->execute()) {
        $newId = $conn->insert_id;
        $userId = $_SESSION['user_id'] ?? null;
        if ($userId) {
            logActivity($conn, $userId, "Tambah level pelanggan [$kode] $nama", "level_pelanggan", $newId);
        }
        $stmt->close();
        respondResult(true, "Level pelanggan '$nama' berhasil ditambahkan.", $isAjax);
    } else {
        $stmt->close();
        respondResult(false, "Gagal menambahkan level pelanggan: " . $conn->error, $isAjax);
    }
}

if ($action === 'edit') {
    $id = intval($_POST['id'] ?? 0);
    $kode = strtoupper(trim($_POST['kode'] ?? ''));
    $nama = trim($_POST['nama'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $urutan = intval($_POST['urutan'] ?? 0);
    $is_default_umum = isset($_POST['is_default_umum']) ? 1 : 0;
    $is_default_baru = isset($_POST['is_default_baru']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || $kode === '' || $nama === '') {
        respondResult(false, 'Data level pelanggan tidak lengkap.', $isAjax);
    }

    // Check kode duplicate
    $checkStmt = $conn->prepare("SELECT id FROM level_pelanggan WHERE LOWER(kode) = LOWER(?) AND id != ? LIMIT 1");
    $checkStmt->bind_param("si", $kode, $id);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $checkStmt->close();
        respondResult(false, "Kode level '$kode' sudah digunakan oleh level lain.", $isAjax);
    }
    $checkStmt->close();

    // If making default, reset others
    if ($is_default_umum === 1) {
        $conn->query("UPDATE level_pelanggan SET is_default_umum = 0 WHERE id != $id");
    }
    if ($is_default_baru === 1) {
        $conn->query("UPDATE level_pelanggan SET is_default_baru = 0 WHERE id != $id");
    }

    $stmt = $conn->prepare("
        UPDATE level_pelanggan 
        SET kode = ?, nama = ?, deskripsi = ?, urutan = ?, is_default_umum = ?, is_default_baru = ?, is_active = ?
        WHERE id = ?
    ");
    $stmt->bind_param("sssiiiii", $kode, $nama, $deskripsi, $urutan, $is_default_umum, $is_default_baru, $is_active, $id);

    if ($stmt->execute()) {
        $userId = $_SESSION['user_id'] ?? null;
        if ($userId) {
            logActivity($conn, $userId, "Ubah level pelanggan #$id [$kode] $nama", "level_pelanggan", $id);
        }
        $stmt->close();
        respondResult(true, "Level pelanggan '$nama' berhasil diperbarui.", $isAjax);
    } else {
        $stmt->close();
        respondResult(false, "Gagal memperbarui level pelanggan: " . $conn->error, $isAjax);
    }
}

if ($action === 'toggle_status') {
    $id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        respondResult(false, 'ID level tidak valid.', $isAjax);
    }

    $curRes = $conn->query("SELECT is_active, is_default_umum, is_default_baru, nama FROM level_pelanggan WHERE id = $id");
    if (!$curRes || $curRes->num_rows === 0) {
        respondResult(false, 'Level tidak ditemukan.', $isAjax);
    }
    $cur = $curRes->fetch_assoc();

    if ($cur['is_active'] == 1 && ($cur['is_default_umum'] == 1 || $cur['is_default_baru'] == 1)) {
        respondResult(false, 'Level default umum atau baru tidak dapat dinonaktifkan. Tetapkan level lain sebagai default terlebih dahulu.', $isAjax);
    }

    $newStatus = $cur['is_active'] == 1 ? 0 : 1;
    $conn->query("UPDATE level_pelanggan SET is_active = $newStatus WHERE id = $id");

    $statusLabel = $newStatus == 1 ? 'diaktifkan' : 'dinonaktifkan';
    $userId = $_SESSION['user_id'] ?? null;
    if ($userId) {
        logActivity($conn, $userId, "Ubah status level #$id {$cur['nama']} menjadi $statusLabel", "level_pelanggan", $id);
    }

    respondResult(true, "Level '{$cur['nama']}' berhasil $statusLabel.", $isAjax);
}

if ($action === 'set_default') {
    $id = intval($_POST['id'] ?? 0);
    $type = $_POST['type'] ?? 'umum'; // 'umum' or 'baru'

    if ($id <= 0) {
        respondResult(false, 'ID level tidak valid.', $isAjax);
    }

    if ($type === 'baru') {
        $conn->query("UPDATE level_pelanggan SET is_default_baru = 0");
        $conn->query("UPDATE level_pelanggan SET is_default_baru = 1, is_active = 1 WHERE id = $id");
        $msg = "Level default pelanggan baru berhasil diatur.";
    } else {
        $conn->query("UPDATE level_pelanggan SET is_default_umum = 0");
        $conn->query("UPDATE level_pelanggan SET is_default_umum = 1, is_active = 1 WHERE id = $id");
        $msg = "Level default pelanggan umum berhasil diatur.";
    }

    respondResult(true, $msg, $isAjax);
}

if ($action === 'delete') {
    $id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        respondResult(false, 'ID level tidak valid.', $isAjax);
    }

    $curRes = $conn->query("SELECT * FROM level_pelanggan WHERE id = $id");
    if (!$curRes || $curRes->num_rows === 0) {
        respondResult(false, 'Level tidak ditemukan.', $isAjax);
    }
    $cur = $curRes->fetch_assoc();

    if ($cur['is_default_umum'] == 1 || $cur['is_default_baru'] == 1) {
        respondResult(false, 'Level default tidak boleh dihapus. Tetapkan level lain sebagai default terlebih dahulu.', $isAjax);
    }

    // Hitung pelanggan yang terikat ke level ini
    $custCountRes = $conn->query("SELECT COUNT(*) as count FROM pelanggan WHERE level_id = $id");
    $custCount = $custCountRes ? (int)$custCountRes->fetch_assoc()['count'] : 0;
    if ($custCount > 0) {
        // Reassign pelanggan ke default level
        $defLevel = $conn->query("SELECT id FROM level_pelanggan WHERE is_default_umum = 1 LIMIT 1")->fetch_assoc();
        $reassignId = (int)($defLevel['id'] ?? 1);
        $conn->query("UPDATE pelanggan SET level_id = $reassignId WHERE level_id = $id");
    }

    // Hapus aturan harga bertingkat yang terkait dengan level ini
    $conn->query("DELETE FROM harga_bertingkat WHERE level_id = $id");

    $conn->query("DELETE FROM level_pelanggan WHERE id = $id");

    $userId = $_SESSION['user_id'] ?? null;
    if ($userId) {
        logActivity($conn, $userId, "Hapus level pelanggan #$id {$cur['nama']}", "level_pelanggan", $id);
    }

    respondResult(true, "Level '{$cur['nama']}' berhasil dihapus. ($custCount pelanggan dialihkan ke level default)", $isAjax);
}

respondResult(false, 'Aksi tidak valid.', $isAjax);
