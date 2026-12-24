<?php
/**
 * Read-Only License Status Check Endpoint (Online Central Server Only)
 * Digunakan oleh instalasi Offline Edition untuk sinkronisasi status pencabutan lisensi secara berkala
 * ketika PC pelanggan sedang terhubung ke internet.
 *
 * Keamanan:
 * - Hanya aktif pada Online Edition (server pusat).
 * - Tidak memberi akses ke Super Admin, data tenant, atau daftar lisensi.
 * - Respons ditandatangani digital (ECDSA SHA-256) menggunakan private key server pusat.
 */

error_reporting(0);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/edition.php';

function ls_send(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isOnlineEdition()) {
    ls_send(['success' => false, 'message' => 'Endpoint hanya tersedia pada server pusat.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ls_send(['success' => false, 'message' => 'Method not allowed'], 405);
}

// Simple per-IP rate limit (max 30 hits per 5 minutes)
$ip = preg_replace('/[^a-zA-Z0-9._:-]/', '_', (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
$rlFile = sys_get_temp_dir() . '/pos_lic_rl_' . md5($ip) . '.json';
$now = time();
$hits = [];
if (is_file($rlFile)) {
    $rawRl = @file_get_contents($rlFile);
    $decRl = json_decode((string)$rawRl, true);
    if (is_array($decRl)) {
        $hits = array_values(array_filter($decRl, fn($t) => is_int($t) && ($now - $t) < 300));
    }
}
if (count($hits) >= 30) {
    ls_send(['success' => false, 'message' => 'Terlalu banyak permintaan.'], 429);
}
$hits[] = $now;
@file_put_contents($rlFile, json_encode($hits), LOCK_EX);

$rawInput = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($rawInput)) {
    $rawInput = $_POST;
}

$licenseUid = trim((string)($rawInput['license_uid'] ?? ''));
$licenseKey = trim((string)($rawInput['license_key'] ?? ''));
if ($licenseUid === '' || $licenseKey === '' || strlen($licenseUid) > 64 || strlen($licenseKey) > 100) {
    ls_send(['success' => false, 'message' => 'Parameter lisensi tidak valid.'], 400);
}

$privateKeyPath = getenv('POS_LICENSE_PRIVATE_KEY') ?: (dirname(__DIR__) . '/database/keys/license_private.pem');
$privPem = is_file($privateKeyPath) ? @file_get_contents($privateKeyPath) : false;
$privKey = $privPem ? @openssl_pkey_get_private($privPem) : false;
if (!$privKey) {
    ls_send(['success' => false, 'message' => 'Layanan penandatanganan status belum siap.'], 503);
}

$remoteStatus = null;

// 1. Cek blocklist lisensi yang dicabut / dihapus permanen
$blkTable = @$conn->query("SHOW TABLES LIKE 'revoked_license_blocklist'");
if ($blkTable && $blkTable->num_rows > 0) {
    $blkStmt = $conn->prepare("SELECT id FROM revoked_license_blocklist WHERE license_uid = ? AND license_key = ? LIMIT 1");
    if ($blkStmt) {
        $blkStmt->bind_param('ss', $licenseUid, $licenseKey);
        $blkStmt->execute();
        $isBlocked = $blkStmt->get_result()->fetch_assoc();
        $blkStmt->close();
        if ($isBlocked) {
            $remoteStatus = 'revoked';
        }
    }
}

// 2. Cek tabel licenses + tenants jika belum ditemukan di blocklist
if ($remoteStatus === null) {
    $stmt = $conn->prepare("SELECT l.status, COALESCE(l.is_archived, 0) AS is_archived, t.status AS tenant_status, COALESCE(t.is_archived, 0) AS tenant_archived
                            FROM licenses l
                            JOIN tenants t ON t.id = l.tenant_id
                            WHERE l.license_uid = ? AND l.license_key = ?
                            LIMIT 1");
    if (!$stmt) {
        ls_send(['success' => false, 'message' => 'Gagal memeriksa status lisensi.'], 500);
    }
    $stmt->bind_param('ss', $licenseUid, $licenseKey);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        ls_send(['success' => false, 'status' => 'not_found', 'message' => 'Lisensi tidak terdaftar.'], 404);
    }

    $licStatus = strtolower((string)($row['status'] ?? ''));
    $tenStatus = strtolower((string)($row['tenant_status'] ?? ''));
    if ($licStatus === 'revoked' || (int)$row['is_archived'] === 1 || (int)$row['tenant_archived'] === 1) {
        $remoteStatus = 'revoked';
    } elseif ($licStatus === 'suspended' || $tenStatus === 'suspended') {
        $remoteStatus = 'suspended';
    } else {
        $remoteStatus = 'active';
    }
}

$respPayload = json_encode([
    'license_uid' => $licenseUid,
    'license_key' => $licenseKey,
    'remote_status' => $remoteStatus,
    'checked_at' => gmdate('c'),
    'ts' => time(),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$sigRaw = '';
if (!@openssl_sign($respPayload, $sigRaw, $privKey, OPENSSL_ALGO_SHA256)) {
    ls_send(['success' => false, 'message' => 'Gagal menandatangani respons status.'], 500);
}

ls_send([
    'success' => true,
    'payload' => $respPayload,
    'signature' => base64_encode($sigRaw),
]);
