<?php
/**
 * QZ Tray Certificate & Message Signing Endpoint
 * - Hanya melayani sesi POS yang terautentikasi (loggedin + valid tenant/store)
 * - Private key HANYA dibaca di server (env/file di luar webroot), TIDAK PERNAH dikirim ke browser
 */
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/tenant_helper.php';
requireValidTenantContext(true);

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

function qz_resolve_env_value(string $key): string {
    $val = getenv($key);
    if ($val !== false && trim((string)$val) !== '') {
        return trim((string)$val);
    }
    $envFile = dirname(__DIR__) . '/.env';
    if (is_file($envFile) && is_readable($envFile)) {
        $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                if (str_starts_with($line, $key . '=')) {
                    $raw = trim(substr($line, strlen($key) + 1));
                    return trim($raw, "\"'");
                }
            }
        }
    }
    return '';
}

function qz_load_pem(string $envContentKey, string $envPathKey): string {
    $inline = qz_resolve_env_value($envContentKey);
    if ($inline !== '') {
        return str_replace('\\n', "\n", $inline);
    }
    $path = qz_resolve_env_value($envPathKey);
    if ($path !== '' && is_file($path) && is_readable($path)) {
        return (string)@file_get_contents($path);
    }
    return '';
}

if ($action === 'cert') {
    $certPem = qz_load_pem('QZ_PUBLIC_CERT', 'QZ_PUBLIC_CERT_PATH');
    if ($certPem === '') {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'configured' => false,
            'message' => 'Sertifikat QZ Tray belum dikonfigurasi di server (.env QZ_PUBLIC_CERT_PATH).'
        ]);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo $certPem;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$rawBody = file_get_contents('php://input');
$jsonBody = json_decode($rawBody ?: '', true);
$toSign = is_array($jsonBody) && isset($jsonBody['toSign'])
    ? (string)$jsonBody['toSign']
    : (string)($_POST['toSign'] ?? '');

if ($toSign === '' || strlen($toSign) > 4096) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Payload signing tidak valid.']);
    exit;
}

$privatePem = qz_load_pem('QZ_PRIVATE_KEY', 'QZ_PRIVATE_KEY_PATH');
if ($privatePem === '') {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Private key QZ Tray belum dikonfigurasi di server.']);
    exit;
}

$passphrase = qz_resolve_env_value('QZ_PRIVATE_KEY_PASSPHRASE');
$pkey = $passphrase !== ''
    ? @openssl_pkey_get_private($privatePem, $passphrase)
    : @openssl_pkey_get_private($privatePem);

if (!$pkey) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memuat private key QZ Tray di server.']);
    exit;
}

$signature = '';
$ok = @openssl_sign($toSign, $signature, $pkey, OPENSSL_ALGO_SHA256);
if (!$ok) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menandatangani permintaan QZ Tray.']);
    exit;
}

echo json_encode([
    'success' => true,
    'signature' => base64_encode($signature)
]);
