<?php
/**
 * Session Status, Extend, Admin Diagnostics & Timeout Settings API
 */
$reqAction = trim((string)($_POST['action'] ?? $_GET['action'] ?? 'status'));
if ($reqAction === 'status' || $reqAction === 'diagnostics') {
    define('POS_SESSION_READ_ONLY', true);
}

session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'session_expired' => true,
        'message' => 'Sesi login tidak aktif.'
    ]);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';

if ($reqAction === 'status') {
    $cfg = pos_get_session_config();
    $now = time();
    $idleLimit = $cfg['idle_timeout_minutes'] * 60;
    $absLimit = $cfg['absolute_timeout_hours'] > 0 ? ($cfg['absolute_timeout_hours'] * 3600) : 0;
    $lastAct = (int)($_SESSION['last_activity_at'] ?? $now);
    $loginAt = (int)($_SESSION['login_started_at'] ?? $now);

    $remIdle = max(0, $idleLimit - ($now - $lastAct));
    $remAbs = $absLimit > 0 ? max(0, $absLimit - ($now - $loginAt)) : null;

    echo json_encode([
        'success' => true,
        'loggedin' => true,
        'remaining_idle_sec' => $remIdle,
        'remaining_abs_sec' => $remAbs,
        'idle_timeout_sec' => $idleLimit,
        'warn_before_sec' => (int)$cfg['warn_before_seconds'],
        'server_time' => $now
    ]);
    exit;
}

if ($reqAction === 'extend') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
    $tok = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($tok)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF token tidak valid.']);
        exit;
    }
    $_SESSION['last_activity_at'] = time();
    $cfg = pos_get_session_config();
    echo json_encode([
        'success' => true,
        'remaining_idle_sec' => $cfg['idle_timeout_minutes'] * 60,
        'message' => 'Sesi diperpanjang.'
    ]);
    exit;
}

if ($reqAction === 'diagnostics') {
    if (!function_exists('isAdminPusat') || !isAdminPusat($conn)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Hanya Admin Pusat yang dapat melihat diagnostik session.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'diagnostics' => pos_get_session_diagnostics()
    ]);
    exit;
}

if ($reqAction === 'save_settings') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
    $tok = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($tok)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF token tidak valid.']);
        exit;
    }
    if (!function_exists('isAdminPusat') || !isAdminPusat($conn)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Hanya Admin Pusat yang dapat mengubah batas waktu session.']);
        exit;
    }
    $idleMin = (int)($_POST['idle_timeout_minutes'] ?? 480);
    $absHours = (int)($_POST['absolute_timeout_hours'] ?? 24);
    if (!pos_save_session_config($idleMin, $absHours)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan konfigurasi session.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'policy' => pos_get_session_config(),
        'message' => 'Pengaturan batas waktu sesi berhasil disimpan.'
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali.']);
