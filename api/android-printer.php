<?php
/**
 * Android Universal Bluetooth Printer API
 * Handles:
 *  - Session-authenticated browser pairing (one-time code + QR payload), device listing, terminal binding, disconnect/revoke
 *  - Public rate-limited one-time pairing code exchange (returns per-device secret token once; server stores SHA-256 hash only)
 *  - Device-token-authenticated Android polling: heartbeat, atomic lease-locked claim_jobs, renew_lease, ack_job, unpair
 */

error_reporting(0);
ini_set('display_errors', '0');

ob_start();
@session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/feature_migration_helper.php';
require_once __DIR__ . '/../helpers/layout_helper.php';
require_once __DIR__ . '/../helpers/android_printer_helper.php';
require_once __DIR__ . '/../helpers/menu_access_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';

ensureTaxBundlePrintSchema($conn);

if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

function ap_send($payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Transitions expired processing leases into `uncertain` so neither duplicate auto-prints
 * nor permanently stuck `processing` rows can happen.
 */
function ap_expireStaleLeases($conn, int $tenantId, int $storeId, ?int $deviceId = null): void
{
    if (!$conn || $tenantId <= 0 || $storeId <= 0) {
        return;
    }
    $reason = 'Waktu konfirmasi cetak habis (koneksi Android terputus saat proses). Periksa fisik kertas sebelum Cetak Ulang.';
    if ($deviceId !== null && $deviceId > 0) {
        $stmt = @$conn->prepare("UPDATE print_jobs SET status = 'uncertain', uncertain_reason = COALESCE(NULLIF(uncertain_reason,''), ?), updated_at = NOW() WHERE tenant_id = ? AND store_id = ? AND device_id = ? AND status = 'processing' AND leased_until IS NOT NULL AND leased_until < NOW()");
        if ($stmt) {
            $stmt->bind_param('siii', $reason, $tenantId, $storeId, $deviceId);
            @$stmt->execute();
            $stmt->close();
        }
    } else {
        $stmt = @$conn->prepare("UPDATE print_jobs SET status = 'uncertain', uncertain_reason = COALESCE(NULLIF(uncertain_reason,''), ?), updated_at = NOW() WHERE tenant_id = ? AND store_id = ? AND target_mode = 'android_bluetooth' AND status = 'processing' AND leased_until IS NOT NULL AND leased_until < NOW()");
        if ($stmt) {
            $stmt->bind_param('sii', $reason, $tenantId, $storeId);
            @$stmt->execute();
            $stmt->close();
        }
    }
}

$rawBody = file_get_contents('php://input');
$rawInput = json_decode($rawBody ?: '{}', true);
if (!is_array($rawInput)) {
    $rawInput = [];
}
$action = trim((string)($_REQUEST['action'] ?? ($rawInput['action'] ?? 'status')));

require_once __DIR__ . '/../helpers/tenant_helper.php';
require_once __DIR__ . '/../helpers/store_helper.php';
$isSessionAuthed = !empty($_SESSION['loggedin']);
$sessionUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$sessionUsername = (string)($_SESSION['username'] ?? '');
$sessionTenantId = $isSessionAuthed ? (int)getCurrentTenantId() : 0;
$sessionStoreId = $isSessionAuthed ? (int)getCurrentStoreId() : 0;
$settings = ($isSessionAuthed && $sessionTenantId > 0 && $sessionStoreId > 0) ? getStoreSettings($conn) : [];

// =========================================================================
// A. PUBLIC (RATE-LIMITED, ONE-TIME) PAIRING EXCHANGE FROM ANDROID APP
// =========================================================================
if ($action === 'exchange_pairing') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
    }

    if (!androidPrinterCheckRateLimit($conn, 'pairing_failed', 12, 300)) {
        ap_send(['success' => false, 'error' => 'Terlalu banyak percobaan pairing gagal. Coba lagi dalam 5 menit.'], 429);
    }

    $pairingCode = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)($rawInput['pairing_code'] ?? '')));
    $deviceName = substr(trim((string)($rawInput['device_name'] ?? 'Android POS')), 0, 120);
    $deviceModel = substr(trim((string)($rawInput['device_model'] ?? '')), 0, 120);
    $appVersion = substr(trim((string)($rawInput['app_version'] ?? '')), 0, 32);
    $clientDeviceUid = androidPrinterSanitizeDeviceUid($rawInput['device_uid'] ?? '');

    if (strlen($pairingCode) < 6) {
        androidPrinterAuditLog($conn, 'pairing_failed', null, $clientDeviceUid ?: null, null, null, 'Format kode pairing tidak valid');
        ap_send(['success' => false, 'error' => 'Kode pairing wajib diisi minimal 6 karakter.'], 400);
    }

    $codeHash = androidPrinterHashSecret($pairingCode);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM android_printer_devices WHERE pairing_code_hash = ? AND pairing_status = 'pending' FOR UPDATE");
        $stmt->bind_param('s', $codeHash);
        $stmt->execute();
        $pending = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$pending) {
            $conn->rollback();
            androidPrinterAuditLog($conn, 'pairing_failed', null, $clientDeviceUid ?: null, null, null, 'Kode pairing tidak ditemukan atau sudah terpakai');
            ap_send(['success' => false, 'error' => 'Kode pairing tidak ditemukan atau sudah kedaluwarsa. Buat kode baru di menu Pengaturan POS.'], 401);
        }

        $expTs = strtotime((string)($pending['pairing_expires_at'] ?? ''));
        if ($expTs === false || $expTs < time()) {
            $revStmt = $conn->prepare("UPDATE android_printer_devices SET pairing_status = 'revoked', pairing_code_hash = NULL WHERE id = ?");
            $revStmt->bind_param('i', $pending['id']);
            $revStmt->execute();
            $revStmt->close();
            $conn->commit();
            androidPrinterAuditLog($conn, 'pairing_failed', (int)$pending['id'], $pending['device_uid'], null, null, 'Kode pairing kedaluwarsa');
            ap_send(['success' => false, 'error' => 'Kode pairing sudah kedaluwarsa. Buat kode pairing baru di Pengaturan POS.'], 401);
        }

        $pendingTid = (int)($pending['tenant_id'] ?? 0);
        $pendingSid = (int)($pending['store_id'] ?? 0);
        $finalDeviceUid = $clientDeviceUid !== '' ? $clientDeviceUid : (string)$pending['device_uid'];

        // Generate cryptographically secure 256-bit raw device token (never stored in plaintext)
        $rawDeviceToken = 'posbt_' . bin2hex(random_bytes(28));
        $tokenHash = androidPrinterHashSecret($rawDeviceToken);
        $tokenPrefix = substr($rawDeviceToken, 0, 10);

        $targetDeviceId = (int)$pending['id'];
        $existingSameStore = null;
        if ($clientDeviceUid !== '' && $pendingTid > 0 && $pendingSid > 0) {
            $exStmt = $conn->prepare("SELECT id FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND device_uid = ? AND id <> ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            if ($exStmt) {
                $exStmt->bind_param('iisi', $pendingTid, $pendingSid, $clientDeviceUid, $pending['id']);
                $exStmt->execute();
                $existingSameStore = $exStmt->get_result()->fetch_assoc();
                $exStmt->close();
            }
        }

        if ($existingSameStore && !empty($existingSameStore['id'])) {
            // Re-activate existing record in the same tenant & store, preserving print_jobs.device_id
            $targetDeviceId = (int)$existingSameStore['id'];
            $pUserId = isset($pending['user_id']) ? (int)$pending['user_id'] : null;
            $pUsername = (string)($pending['username'] ?? '');
            $pTerminalKey = (string)($pending['terminal_key'] ?? '');
            $pPaperWidth = (int)($pending['paper_width'] ?? 58);
            $pAutoCut = (int)($pending['auto_cut'] ?? 0);

            $upEx = $conn->prepare("UPDATE android_printer_devices SET
                device_name = ?,
                device_model = ?,
                app_version = ?,
                user_id = COALESCE(?, user_id),
                username = COALESCE(NULLIF(?, ''), username),
                terminal_key = COALESCE(NULLIF(?, ''), terminal_key),
                paper_width = ?,
                auto_cut = ?,
                token_hash = ?,
                token_prefix = ?,
                pairing_code_hash = NULL,
                pairing_expires_at = NULL,
                pairing_status = 'paired',
                connection_status = 'disconnected',
                paired_at = NOW(),
                last_seen_at = NOW(),
                revoked_at = NULL
                WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $upEx->bind_param(
                'sssissiissiii',
                $deviceName,
                $deviceModel,
                $appVersion,
                $pUserId,
                $pUsername,
                $pTerminalKey,
                $pPaperWidth,
                $pAutoCut,
                $tokenHash,
                $tokenPrefix,
                $targetDeviceId,
                $pendingTid,
                $pendingSid
            );
            $upEx->execute();
            $upEx->close();

            $delPend = $conn->prepare("DELETE FROM android_printer_devices WHERE id = ?");
            if ($delPend) {
                $delPend->bind_param('i', $pending['id']);
                $delPend->execute();
                $delPend->close();
            }
        } else {
            $up = $conn->prepare("UPDATE android_printer_devices SET
                device_uid = ?,
                device_name = ?,
                device_model = ?,
                app_version = ?,
                token_hash = ?,
                token_prefix = ?,
                pairing_code_hash = NULL,
                pairing_expires_at = NULL,
                pairing_status = 'paired',
                connection_status = 'disconnected',
                paired_at = NOW(),
                last_seen_at = NOW(),
                revoked_at = NULL
                WHERE id = ?");
            $up->bind_param('ssssssi', $finalDeviceUid, $deviceName, $deviceModel, $appVersion, $tokenHash, $tokenPrefix, $pending['id']);
            $up->execute();
            $up->close();
        }

        $conn->commit();

        androidPrinterAuditLog(
            $conn,
            'pairing_success',
            $targetDeviceId,
            $finalDeviceUid,
            isset($pending['user_id']) ? (int)$pending['user_id'] : null,
            null,
            'Paired HP: ' . $deviceName . ' (' . $deviceModel . ')',
            $pendingTid,
            $pendingSid
        );

        $storeSettings = ($pendingTid > 0 && $pendingSid > 0) ? getStoreSettings($conn, $pendingTid, $pendingSid) : [];
        ap_send([
            'success' => true,
            'message' => 'Pairing berhasil! Perangkat Android kini terhubung ke POS.',
            'tenant_id' => $pendingTid,
            'store_id' => $pendingSid,
            'device_uid' => $finalDeviceUid,
            'device_token' => $rawDeviceToken,
            'store_name' => (string)($storeSettings['nama_toko'] ?? 'Kasir POS'),
            'username' => (string)($pending['username'] ?? ''),
            'paper_width' => (int)($pending['paper_width'] ?: ($storeSettings['kertas_print_width'] ?? 58)),
            'auto_cut' => ((int)($storeSettings['auto_cut_thermal'] ?? 0) === 1),
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        androidPrinterAuditLog(
            $conn,
            'pairing_failed',
            isset($pending['id']) ? (int)$pending['id'] : null,
            $clientDeviceUid ?: null,
            null,
            null,
            'Pairing exception: ' . substr($e->getMessage(), 0, 200),
            isset($pending['tenant_id']) ? (int)$pending['tenant_id'] : null,
            isset($pending['store_id']) ? (int)$pending['store_id'] : null
        );
        ap_send(['success' => false, 'error' => 'Gagal memproses pairing. Silakan buat kode baru atau hubungi administrator.'], 500);
    }
}

// =========================================================================
// B. SESSION-AUTHENTICATED BROWSER ENDPOINTS (SETTINGS & POS TERMINAL)
// =========================================================================
$sessionOnlyActions = ['create_pairing', 'pairing_status', 'list_devices', 'bind_terminal', 'disconnect_device'];
if (in_array($action, $sessionOnlyActions, true)) {
    if (!$isSessionAuthed || $sessionTenantId <= 0 || $sessionStoreId <= 0) {
        ap_send(['success' => false, 'error' => 'Unauthorized: Silakan login POS dan pilih toko aktif terlebih dahulu'], 401);
    }

    if ($action === 'create_pairing') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
        }
        verifyCsrfOrDie(true);
        if (!hasSettingsPermission($conn, 'settings_printer_connect')) {
            ap_send(['success' => false, 'error' => 'Forbidden: Anda tidak memiliki izin menghubungkan perangkat HP Android.'], 403);
        }
        if (!androidPrinterCheckRateLimit($conn, 'pairing_created', 20, 300)) {
            ap_send(['success' => false, 'error' => 'Terlalu sering membuat kode pairing. Tunggu sebentar.'], 429);
        }

        $terminalKey = androidPrinterSanitizeTerminalKey($rawInput['terminal_key'] ?? '');
        $paperWidth = in_array((int)($rawInput['paper_width'] ?? ($settings['kertas_print_width'] ?? 58)), [58, 65, 80], true)
            ? (int)($rawInput['paper_width'] ?? ($settings['kertas_print_width'] ?? 58))
            : 58;
        $autoCut = ((int)($settings['auto_cut_thermal'] ?? 0) === 1) ? 1 : 0;

        // Clean up stale expired pending records for active tenant & store
        $delStale = @$conn->prepare("DELETE FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND pairing_status = 'pending' AND pairing_expires_at < NOW()");
        if ($delStale) {
            $delStale->bind_param('ii', $sessionTenantId, $sessionStoreId);
            @$delStale->execute();
            $delStale->close();
        }

        $pairingCode = androidPrinterGeneratePairingCode(8);
        $codeHash = androidPrinterHashSecret($pairingCode);
        $pendingUid = 'pending_' . bin2hex(random_bytes(8));
        $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes TTL

        $ins = $conn->prepare("INSERT INTO android_printer_devices
            (tenant_id, store_id, device_uid, device_name, user_id, username, terminal_key, pairing_code_hash, pairing_expires_at, pairing_status, paper_width, auto_cut, connection_status)
            VALUES (?, ?, ?, 'Menunggu Pairing HP...', ?, ?, ?, ?, ?, 'pending', ?, ?, 'unpaired')");
        $ins->bind_param('iisissssii', $sessionTenantId, $sessionStoreId, $pendingUid, $sessionUserId, $sessionUsername, $terminalKey, $codeHash, $expiresAt, $paperWidth, $autoCut);
        if (!$ins->execute()) {
            $ins->close();
            ap_send(['success' => false, 'error' => 'Gagal membuat sesi pairing'], 500);
        }
        $rowId = (int)$ins->insert_id;
        $ins->close();

        $serverUrl = rtrim(getAppBaseUrl(), '/');
        $qrPayload = json_encode([
            'v' => 1,
            'app' => 'POS_BT_PRINTER',
            'server_url' => $serverUrl,
            'pairing_code' => $pairingCode,
            'tenant_id' => $sessionTenantId,
            'store_id' => $sessionStoreId,
            'store' => (string)($settings['nama_toko'] ?? 'POS'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        androidPrinterAuditLog($conn, 'pairing_created', $rowId, $pendingUid, $sessionUserId, null, 'TTL 10m terminal=' . $terminalKey, $sessionTenantId, $sessionStoreId);

        ap_send([
            'success' => true,
            'pairing_id' => $rowId,
            'pairing_code' => $pairingCode,
            'expires_at' => $expiresAt,
            'expires_in_seconds' => 600,
            'server_url' => $serverUrl,
            'qr_payload' => $qrPayload,
        ]);
    }

    if ($action === 'pairing_status') {
        if (!hasSettingsPermission($conn, 'settings_printer_connect') && !hasSettingsPermission($conn, 'settings_printer_view')) {
            ap_send(['success' => false, 'error' => 'Forbidden: Anda tidak memiliki izin melihat status pairing.'], 403);
        }
        $pairingId = (int)($_REQUEST['pairing_id'] ?? ($rawInput['pairing_id'] ?? 0));
        if ($pairingId <= 0) {
            ap_send(['success' => false, 'error' => 'pairing_id wajib diisi'], 400);
        }
        $stmt = $conn->prepare("SELECT * FROM android_printer_devices WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
        $stmt->bind_param('iii', $pairingId, $sessionTenantId, $sessionStoreId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            ap_send(['success' => false, 'error' => 'Sesi pairing tidak ditemukan'], 404);
        }
        ap_send([
            'success' => true,
            'pairing_status' => (string)$row['pairing_status'],
            'device' => $row['pairing_status'] === 'paired' ? androidPrinterFormatPublicDevice($row) : null,
        ]);
    }

    if ($action === 'list_devices') {
        if (!hasSettingsPermission($conn, 'settings_printer_view') && !hasSettingsPermission($conn, 'settings_printer_connect') && !hasSettingsPermission($conn, 'settings_printer_test') && !hasSettingsPermission($conn, 'settings_printer_config')) {
            ap_send(['success' => false, 'error' => 'Forbidden: Anda tidak memiliki izin melihat daftar perangkat printer Android.'], 403);
        }
        ap_expireStaleLeases($conn, $sessionTenantId, $sessionStoreId, null);
        $terminalKey = androidPrinterSanitizeTerminalKey($_REQUEST['terminal_key'] ?? ($rawInput['terminal_key'] ?? ''));
        $requestedUid = androidPrinterSanitizeDeviceUid($_REQUEST['device_uid'] ?? ($rawInput['device_uid'] ?? ''));

        $devices = [];
        $lStmt = @$conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND pairing_status IN ('paired','pending') AND (pairing_status = 'paired' OR pairing_expires_at >= NOW()) ORDER BY (pairing_status = 'paired') DESC, last_seen_at DESC, id DESC LIMIT 30");
        if ($lStmt) {
            $lStmt->bind_param('ii', $sessionTenantId, $sessionStoreId);
            $lStmt->execute();
            $res = $lStmt->get_result();
            while ($res && ($r = $res->fetch_assoc())) {
                if ($r['pairing_status'] === 'paired') {
                    $devices[] = androidPrinterFormatPublicDevice($r);
                }
            }
            $lStmt->close();
        }

        $resolved = androidPrinterResolveTargetDevice($conn, $requestedUid, $terminalKey, $sessionUserId, $sessionTenantId, $sessionStoreId);
        ap_send([
            'success' => true,
            'devices' => $devices,
            'active_device' => $resolved['ok'] ? androidPrinterFormatPublicDevice($resolved['device']) : null,
            'matched_by' => $resolved['ok'] ? $resolved['matched_by'] : null,
            'resolve_error' => $resolved['ok'] ? null : ($resolved['error'] ?? null),
        ]);
    }

    if ($action === 'bind_terminal') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
        }
        verifyCsrfOrDie(true);
        if (!hasSettingsPermission($conn, 'settings_printer_connect')) {
            ap_send(['success' => false, 'error' => 'Forbidden: Anda tidak memiliki izin memilih atau mengikat perangkat Android.'], 403);
        }
        $deviceUid = androidPrinterSanitizeDeviceUid($rawInput['device_uid'] ?? '');
        $terminalKey = androidPrinterSanitizeTerminalKey($rawInput['terminal_key'] ?? '');
        if ($deviceUid === '' || $terminalKey === '') {
            ap_send(['success' => false, 'error' => 'device_uid dan terminal_key wajib diisi'], 400);
        }
        $up = $conn->prepare("UPDATE android_printer_devices SET terminal_key = ?, user_id = COALESCE(user_id, ?), username = COALESCE(NULLIF(username,''), ?) WHERE tenant_id = ? AND store_id = ? AND device_uid = ? AND pairing_status = 'paired' AND revoked_at IS NULL");
        $up->bind_param('sisiis', $terminalKey, $sessionUserId, $sessionUsername, $sessionTenantId, $sessionStoreId, $deviceUid);
        $up->execute();
        $affected = $up->affected_rows;
        $up->close();

        $sel = $conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND device_uid = ? AND pairing_status = 'paired' LIMIT 1");
        $sel->bind_param('iis', $sessionTenantId, $sessionStoreId, $deviceUid);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        if (!$row) {
            ap_send(['success' => false, 'error' => 'Perangkat tidak ditemukan atau sudah dicabut'], 404);
        }
        ap_send([
            'success' => true,
            'updated' => $affected,
            'device' => androidPrinterFormatPublicDevice($row),
        ]);
    }

    if ($action === 'disconnect_device') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
        }
        verifyCsrfOrDie(true);
        if (!hasSettingsPermission($conn, 'settings_printer_disconnect')) {
            ap_send(['success' => false, 'error' => 'Forbidden: Anda tidak memiliki izin memutuskan koneksi perangkat Android.'], 403);
        }
        $deviceUid = androidPrinterSanitizeDeviceUid($rawInput['device_uid'] ?? '');
        if ($deviceUid === '') {
            ap_send(['success' => false, 'error' => 'device_uid wajib diisi'], 400);
        }
        $sel = $conn->prepare("SELECT id FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND device_uid = ? ORDER BY (pairing_status = 'paired') DESC, id DESC LIMIT 1");
        $sel->bind_param('iis', $sessionTenantId, $sessionStoreId, $deviceUid);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        if (!$row) {
            ap_send(['success' => false, 'error' => 'Perangkat tidak ditemukan'], 404);
        }

        $rev = $conn->prepare("UPDATE android_printer_devices SET pairing_status = 'revoked', revoked_at = NOW(), token_hash = NULL, pairing_code_hash = NULL, connection_status = 'unpaired' WHERE id = ? AND tenant_id = ? AND store_id = ?");
        $rev->bind_param('iii', $row['id'], $sessionTenantId, $sessionStoreId);
        $rev->execute();
        $rev->close();

        // Any still-queued jobs for the revoked device are marked failed (never auto-printed after unpair)
        $failQ = $conn->prepare("UPDATE print_jobs SET status = 'failed', error_message = 'Koneksi perangkat Android diputus sebelum cetak dijalankan.' WHERE tenant_id = ? AND store_id = ? AND device_id = ? AND status = 'queued'");
        if ($failQ) {
            $failQ->bind_param('iii', $sessionTenantId, $sessionStoreId, $row['id']);
            $failQ->execute();
            $failQ->close();
        }

        androidPrinterAuditLog($conn, 'token_revoked', (int)$row['id'], $deviceUid, $sessionUserId, null, 'Dicabut via POS Settings', $sessionTenantId, $sessionStoreId);
        ap_send(['success' => true, 'message' => 'Koneksi perangkat Android berhasil diputus dan token dicabut.']);
    }
}

// =========================================================================
// C. DEVICE-TOKEN-AUTHENTICATED ANDROID APP ENDPOINTS
// =========================================================================
$device = androidPrinterAuthenticateDevice($conn);
if (!$device) {
    ap_send(['success' => false, 'error' => 'Unauthorized: Token perangkat tidak valid atau sudah dicabut.'], 401);
}

$deviceId = (int)$device['id'];
$deviceUid = (string)$device['device_uid'];
$deviceUserId = isset($device['user_id']) ? (int)$device['user_id'] : null;
$deviceTenantId = (int)($device['tenant_id'] ?? 0);
$deviceStoreId = (int)($device['store_id'] ?? 0);
if ($deviceTenantId <= 0 || $deviceStoreId <= 0) {
    ap_send(['success' => false, 'error' => 'Unauthorized: Identitas toko perangkat tidak valid.'], 403);
}

if ($action === 'heartbeat') {
    $allowedConn = ['disconnected', 'connecting', 'connected', 'error'];
    $connStatus = in_array($rawInput['connection_status'] ?? '', $allowedConn, true)
        ? $rawInput['connection_status']
        : (string)($device['connection_status'] ?: 'disconnected');
    $printerName = substr(trim((string)($rawInput['printer_name'] ?? ($device['printer_name'] ?? ''))), 0, 150);
    $printerAddr = substr(trim((string)($rawInput['printer_address'] ?? ($device['printer_address'] ?? ''))), 0, 64);
    $printerProto = in_array($rawInput['printer_protocol'] ?? '', ['classic_spp', 'ble'], true)
        ? $rawInput['printer_protocol']
        : (string)($device['printer_protocol'] ?: 'classic_spp');
    $printerProfile = substr(trim((string)($rawInput['printer_profile'] ?? ($device['printer_profile'] ?: 'generic_classic_spp'))), 0, 64);
    $paperWidth = in_array((int)($rawInput['paper_width'] ?? ($device['paper_width'] ?: 58)), [58, 65, 80], true)
        ? (int)($rawInput['paper_width'] ?? ($device['paper_width'] ?: 58))
        : 58;
    $autoCut = isset($rawInput['auto_cut']) ? (!empty($rawInput['auto_cut']) ? 1 : 0) : (int)($device['auto_cut'] ?? 0);
    $charEncoding = substr(trim((string)($rawInput['char_encoding'] ?? ($device['char_encoding'] ?: 'cp858'))), 0, 32);
    $lastError = substr(trim((string)($rawInput['last_error'] ?? '')), 0, 255);
    $appVersion = substr(trim((string)($rawInput['app_version'] ?? ($device['app_version'] ?? ''))), 0, 32);
    $deviceName = substr(trim((string)($rawInput['device_name'] ?? ($device['device_name'] ?? ''))), 0, 120);

    $up = $conn->prepare("UPDATE android_printer_devices SET
        device_name = ?,
        printer_name = ?,
        printer_address = ?,
        printer_protocol = ?,
        printer_profile = ?,
        paper_width = ?,
        auto_cut = ?,
        char_encoding = ?,
        connection_status = ?,
        last_error = ?,
        app_version = ?,
        last_seen_at = NOW()
        WHERE id = ?");
    $up->bind_param(
        'sssssiissssi',
        $deviceName,
        $printerName,
        $printerAddr,
        $printerProto,
        $printerProfile,
        $paperWidth,
        $autoCut,
        $charEncoding,
        $connStatus,
        $lastError,
        $appVersion,
        $deviceId
    );
    $up->execute();
    $up->close();

    ap_expireStaleLeases($conn, $deviceTenantId, $deviceStoreId, $deviceId);

    $pendRes = $conn->prepare("SELECT COUNT(*) AS cnt FROM print_jobs WHERE tenant_id = ? AND store_id = ? AND device_id = ? AND status = 'queued'");
    $pendCount = 0;
    if ($pendRes) {
        $pendRes->bind_param('iii', $deviceTenantId, $deviceStoreId, $deviceId);
        $pendRes->execute();
        $pendRow = $pendRes->get_result()->fetch_assoc();
        $pendCount = (int)($pendRow['cnt'] ?? 0);
        $pendRes->close();
    }

    $devStoreSettings = getStoreSettings($conn, false, $deviceTenantId, $deviceStoreId);
    ap_send([
        'success' => true,
        'server_time' => date('Y-m-d H:i:s'),
        'pending_jobs' => $pendCount,
        'store_name' => (string)($devStoreSettings['nama_toko'] ?? 'Kasir POS'),
        'printer_name' => $printerName,
        'paper_width' => $paperWidth,
        'auto_cut' => ($autoCut === 1),
    ]);
}

if ($action === 'claim_jobs') {
    // Update last_seen_at quietly + expire any timed-out processing jobs into uncertain first
    $seenUp = @$conn->prepare("UPDATE android_printer_devices SET last_seen_at = NOW() WHERE id = ?");
    if ($seenUp) {
        $seenUp->bind_param('i', $deviceId);
        @$seenUp->execute();
        $seenUp->close();
    }
    ap_expireStaleLeases($conn, $deviceTenantId, $deviceStoreId, $deviceId);

    $conn->begin_transaction();
    try {
        // Atomic row lock for ONLY queued jobs assigned to THIS device within its tenant & store
        $sel = $conn->prepare("SELECT * FROM print_jobs WHERE tenant_id = ? AND store_id = ? AND device_id = ? AND target_mode = 'android_bluetooth' AND status = 'queued' ORDER BY id ASC LIMIT 1 FOR UPDATE");
        $sel->bind_param('iii', $deviceTenantId, $deviceStoreId, $deviceId);
        $sel->execute();
        $job = $sel->get_result()->fetch_assoc();
        $sel->close();

        if (!$job) {
            $conn->commit();
            ap_send(['success' => true, 'job' => null]);
        }

        $leaseToken = bin2hex(random_bytes(16));
        $leasedUntil = date('Y-m-d H:i:s', time() + 45);
        $claim = $conn->prepare("UPDATE print_jobs SET status = 'processing', lease_token = ?, leased_until = ?, attempt_count = attempt_count + 1, updated_at = NOW() WHERE id = ? AND tenant_id = ? AND store_id = ? AND status = 'queued'");
        $claim->bind_param('ssiii', $leaseToken, $leasedUntil, $job['id'], $deviceTenantId, $deviceStoreId);
        $claim->execute();
        $claimedRows = $claim->affected_rows;
        $claim->close();

        if ($claimedRows !== 1) {
            $conn->rollback();
            ap_send(['success' => true, 'job' => null]);
        }

        $conn->commit();
        androidPrinterAuditLog($conn, 'job_claimed', $deviceId, $deviceUid, $deviceUserId, (string)$job['job_uid'], 'Claimed with lease 45s', $deviceTenantId, $deviceStoreId);

        ap_send([
            'success' => true,
            'job' => [
                'id' => (int)$job['id'],
                'job_uid' => (string)$job['job_uid'],
                'nomor_struk' => (string)($job['nomor_struk'] ?? ''),
                'job_type' => (string)($job['job_type'] ?? 'receipt'),
                'paper_width' => (int)($job['paper_width'] ?? 58),
                'copies' => max(1, (int)($job['copies'] ?? 1)),
                'auto_cut' => ((int)($device['auto_cut'] ?? 0) === 1),
                'is_reprint' => ((int)($job['is_reprint'] ?? 0) === 1),
                'escpos_base64' => (string)($job['payload_escpos'] ?? ''),
                'lease_token' => $leaseToken,
                'leased_until' => $leasedUntil,
                'created_at' => (string)($job['created_at'] ?? ''),
            ],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        ap_send(['success' => false, 'error' => 'Gagal mengklaim antrean cetak'], 500);
    }
}

if ($action === 'renew_lease') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
    }
    $jobUid = trim((string)($rawInput['job_uid'] ?? ''));
    $leaseToken = trim((string)($rawInput['lease_token'] ?? ''));
    if ($jobUid === '' || $leaseToken === '') {
        ap_send(['success' => false, 'error' => 'job_uid dan lease_token wajib diisi'], 400);
    }
    $newLeaseUntil = date('Y-m-d H:i:s', time() + 45);
    $up = $conn->prepare("UPDATE print_jobs SET leased_until = ?, updated_at = NOW() WHERE job_uid = ? AND tenant_id = ? AND store_id = ? AND device_id = ? AND lease_token = ? AND status = 'processing'");
    $up->bind_param('ssiiis', $newLeaseUntil, $jobUid, $deviceTenantId, $deviceStoreId, $deviceId, $leaseToken);
    $up->execute();
    $ok = $up->affected_rows > 0;
    $up->close();
    if (!$ok) {
        ap_send(['success' => false, 'error' => 'Lease tidak valid atau job sudah selesai'], 409);
    }
    ap_send(['success' => true, 'leased_until' => $newLeaseUntil]);
}

if ($action === 'ack_job') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
    }
    $jobUid = trim((string)($rawInput['job_uid'] ?? ''));
    $leaseToken = trim((string)($rawInput['lease_token'] ?? ''));
    $ackStatus = trim((string)($rawInput['status'] ?? ''));
    $errMsg = substr(trim((string)($rawInput['error_message'] ?? '')), 0, 500);
    $uncertainReason = substr(trim((string)($rawInput['uncertain_reason'] ?? '')), 0, 500);

    if ($jobUid === '' || !in_array($ackStatus, ['success', 'failed', 'uncertain'], true)) {
        ap_send(['success' => false, 'error' => 'job_uid dan status (success|failed|uncertain) wajib diisi'], 400);
    }

    $conn->begin_transaction();
    try {
        $sel = $conn->prepare("SELECT * FROM print_jobs WHERE job_uid = ? AND tenant_id = ? AND store_id = ? LIMIT 1 FOR UPDATE");
        $sel->bind_param('sii', $jobUid, $deviceTenantId, $deviceStoreId);
        $sel->execute();
        $job = $sel->get_result()->fetch_assoc();
        $sel->close();

        if (!$job) {
            $conn->rollback();
            ap_send(['success' => false, 'error' => 'Print job tidak ditemukan'], 404);
        }

        // Strict ownership check
        if ((int)($job['device_id'] ?? 0) !== $deviceId) {
            $conn->rollback();
            ap_send(['success' => false, 'error' => 'Forbidden: Job bukan milik perangkat ini'], 403);
        }

        // Replay protection: never overwrite already-succeeded job
        if ($job['status'] === 'success') {
            $conn->commit();
            ap_send(['success' => true, 'job_uid' => $jobUid, 'status' => 'success', 'idempotent' => true]);
        }

        // Verify lease token if job is still processing
        if ($job['status'] === 'processing' && !empty($job['lease_token']) && $leaseToken !== '' && !hash_equals((string)$job['lease_token'], $leaseToken)) {
            $conn->rollback();
            ap_send(['success' => false, 'error' => 'Lease token tidak cocok (replay ditolak)'], 409);
        }

        $finalErr = $ackStatus === 'failed' ? ($errMsg ?: 'Gagal mencetak di printer Bluetooth') : null;
        $finalUncertain = $ackStatus === 'uncertain' ? ($uncertainReason ?: $errMsg ?: 'Koneksi Bluetooth terputus di tengah pengiriman data.') : null;
        $printerLabel = trim((string)($rawInput['printer_name'] ?? ($device['printer_name'] ?: 'Android Bluetooth')));
        $printerAddr = trim((string)($rawInput['printer_address'] ?? ($device['printer_address'] ?? '')));
        $printerProto = trim((string)($rawInput['printer_protocol'] ?? ($device['printer_protocol'] ?? 'classic_spp')));

        $up = $conn->prepare("UPDATE print_jobs SET
            status = ?,
            printer_name = COALESCE(NULLIF(?,''), printer_name),
            printer_address = COALESCE(NULLIF(?,''), printer_address),
            printer_protocol = COALESCE(NULLIF(?,''), printer_protocol),
            error_message = ?,
            uncertain_reason = ?,
            lease_token = NULL,
            leased_until = NULL,
            completed_at = IF(? = 'success', NOW(), completed_at),
            updated_at = NOW()
            WHERE id = ?");
        $up->bind_param('sssssssi', $ackStatus, $printerLabel, $printerAddr, $printerProto, $finalErr, $finalUncertain, $ackStatus, $job['id']);
        $up->execute();
        $up->close();

        $conn->commit();

        $logSuccess = ($ackStatus === 'success') ? 1 : 0;
        $logErr = $finalUncertain ?: ($finalErr ?? '');
        $logStmt = @$conn->prepare("INSERT INTO print_logs (tenant_id, store_id, username, printer_name, printer_type, success, error_message, created_at) VALUES (?, ?, ?, ?, 'small', ?, ?, NOW())");
        if ($logStmt) {
            $uLog = (string)($job['requested_username'] ?: ($device['username'] ?: 'Android'));
            $logStmt->bind_param('iissis', $deviceTenantId, $deviceStoreId, $uLog, $printerLabel, $logSuccess, $logErr);
            @$logStmt->execute();
            $logStmt->close();
        }

        androidPrinterAuditLog($conn, 'job_ack_' . $ackStatus, $deviceId, $deviceUid, $deviceUserId, $jobUid, $logErr, $deviceTenantId, $deviceStoreId);
        ap_send(['success' => true, 'job_uid' => $jobUid, 'status' => $ackStatus]);
    } catch (Throwable $e) {
        $conn->rollback();
        ap_send(['success' => false, 'error' => 'Gagal menyimpan status job: ' . $e->getMessage()], 500);
    }
}

if ($action === 'unpair') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ap_send(['success' => false, 'error' => 'Method not allowed'], 405);
    }
    $rev = $conn->prepare("UPDATE android_printer_devices SET pairing_status = 'revoked', revoked_at = NOW(), token_hash = NULL, connection_status = 'unpaired' WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $rev->bind_param('iii', $deviceId, $deviceTenantId, $deviceStoreId);
    $rev->execute();
    $rev->close();

    androidPrinterAuditLog($conn, 'token_revoked', $deviceId, $deviceUid, $deviceUserId, null, 'Dicabut dari aplikasi Android', $deviceTenantId, $deviceStoreId);
    ap_send(['success' => true, 'message' => 'Perangkat berhasil diputus dari server POS.']);
}

ap_send(['success' => false, 'error' => 'Unknown action'], 400);
