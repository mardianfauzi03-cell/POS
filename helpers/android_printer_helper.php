<?php
/**
 * Android Universal Bluetooth Printer Security, Auth, Pairing & Audit Helper
 * - Enforces SHA-256 device token storage (never stores raw device tokens)
 * - Prevents pairing brute force with sliding-window rate limiting
 * - Resolves per-device / per-terminal printer bindings cleanly without global override
 */

if (!function_exists('androidPrinterGetClientIp')) {
    function androidPrinterGetClientIp(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
            $_SERVER['REMOTE_ADDR'] ?? ''
        ];
        foreach ($candidates as $raw) {
            $raw = trim((string)$raw);
            if ($raw === '') {
                continue;
            }
            if (strpos($raw, ',') !== false) {
                $parts = explode(',', $raw);
                $raw = trim((string)($parts[0] ?? ''));
            }
            if (filter_var($raw, FILTER_VALIDATE_IP)) {
                return $raw;
            }
        }
        return '0.0.0.0';
    }
}

if (!function_exists('androidPrinterHashSecret')) {
    function androidPrinterHashSecret(string $rawSecret): string
    {
        return hash('sha256', trim($rawSecret));
    }
}

if (!function_exists('androidPrinterSanitizeTerminalKey')) {
    function androidPrinterSanitizeTerminalKey($raw): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)$raw));
        return substr($clean, 0, 64);
    }
}

if (!function_exists('androidPrinterSanitizeDeviceUid')) {
    function androidPrinterSanitizeDeviceUid($raw): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)$raw));
        return substr($clean, 0, 64);
    }
}

if (!function_exists('androidPrinterGeneratePairingCode')) {
    function androidPrinterGeneratePairingCode(int $length = 8): string
    {
        // Avoid ambiguous chars: 0, O, 1, I, L
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $max = strlen($alphabet) - 1;
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }
        return $code;
    }
}

if (!function_exists('androidPrinterAuditLog')) {
    function androidPrinterAuditLog($conn, string $eventType, ?int $deviceId = null, ?string $deviceUid = null, ?int $userId = null, ?string $jobUid = null, string $details = '', int $tenantId = 0, int $storeId = 0): void
    {
        if (!$conn) {
            return;
        }
        if ($tenantId <= 0 || $storeId <= 0) {
            if (!function_exists('getCurrentTenantId')) {
                @require_once __DIR__ . '/tenant_helper.php';
            }
            $tenantId = $tenantId > 0 ? $tenantId : (function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0);
            $storeId = $storeId > 0 ? $storeId : (function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0);
        }
        if ($tenantId <= 0 || $storeId <= 0) {
            return;
        }
        $ip = androidPrinterGetClientIp();
        $stmt = @$conn->prepare("INSERT INTO printer_audit_logs (tenant_id, store_id, event_type, device_id, device_uid, user_id, job_uid, ip_address, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('iisisisss', $tenantId, $storeId, $eventType, $deviceId, $deviceUid, $userId, $jobUid, $ip, $details);
            @$stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('androidPrinterCheckRateLimit')) {
    function androidPrinterCheckRateLimit($conn, string $eventType, int $maxHits, int $windowSeconds, ?string $deviceUid = null): bool
    {
        if (!$conn) {
            return true;
        }
        $ip = androidPrinterGetClientIp();
        $cutoff = date('Y-m-d H:i:s', time() - max(1, $windowSeconds));
        if ($deviceUid !== null && $deviceUid !== '') {
            $stmt = @$conn->prepare("SELECT COUNT(*) AS cnt FROM printer_audit_logs WHERE event_type = ? AND (ip_address = ? OR device_uid = ?) AND created_at >= ?");
            if ($stmt) {
                $stmt->bind_param('ssss', $eventType, $ip, $deviceUid, $cutoff);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                return ((int)($row['cnt'] ?? 0)) < $maxHits;
            }
        } else {
            $stmt = @$conn->prepare("SELECT COUNT(*) AS cnt FROM printer_audit_logs WHERE event_type = ? AND ip_address = ? AND created_at >= ?");
            if ($stmt) {
                $stmt->bind_param('sss', $eventType, $ip, $cutoff);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                return ((int)($row['cnt'] ?? 0)) < $maxHits;
            }
        }
        return true;
    }
}

if (!function_exists('androidPrinterExtractDeviceToken')) {
    function androidPrinterExtractDeviceToken(): string
    {
        $authHeader = '';
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $authHeader = (string)$_SERVER['HTTP_AUTHORIZATION'];
        } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $authHeader = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        } elseif (function_exists('getallheaders')) {
            $hdrs = getallheaders();
            foreach ($hdrs as $k => $v) {
                if (strcasecmp((string)$k, 'Authorization') === 0) {
                    $authHeader = (string)$v;
                    break;
                }
                if (strcasecmp((string)$k, 'X-Device-Token') === 0) {
                    return trim((string)$v);
                }
            }
        }

        if ($authHeader !== '' && preg_match('/^Bearer\s+([A-Za-z0-9._-]+)$/i', trim($authHeader), $m)) {
            return trim($m[1]);
        }

        if (!empty($_SERVER['HTTP_X_DEVICE_TOKEN'])) {
            return trim((string)$_SERVER['HTTP_X_DEVICE_TOKEN']);
        }

        return '';
    }
}

if (!function_exists('androidPrinterAuthenticateDevice')) {
    function androidPrinterAuthenticateDevice($conn): ?array
    {
        $rawToken = androidPrinterExtractDeviceToken();
        if ($rawToken === '' || strlen($rawToken) < 24 || !$conn) {
            return null;
        }

        $tokenHash = androidPrinterHashSecret($rawToken);
        $stmt = @$conn->prepare("SELECT * FROM android_printer_devices WHERE token_hash = ? AND pairing_status = 'paired' AND revoked_at IS NULL LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $tokenHash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || empty($row['token_hash']) || !hash_equals((string)$row['token_hash'], $tokenHash)) {
            return null;
        }

        return $row;
    }
}

if (!function_exists('androidPrinterIsDeviceOnline')) {
    function androidPrinterIsDeviceOnline(array $device, int $ttlSeconds = 45): bool
    {
        if (($device['pairing_status'] ?? '') !== 'paired' || !empty($device['revoked_at'])) {
            return false;
        }
        $lastSeen = (string)($device['last_seen_at'] ?? '');
        if ($lastSeen === '') {
            return false;
        }
        $ts = strtotime($lastSeen);
        if ($ts === false) {
            return false;
        }
        return (time() - $ts) <= $ttlSeconds;
    }
}

if (!function_exists('androidPrinterFormatPublicDevice')) {
    function androidPrinterFormatPublicDevice(array $row): array
    {
        $isOnline = androidPrinterIsDeviceOnline($row, 45);
        return [
            'id' => (int)$row['id'],
            'device_uid' => (string)$row['device_uid'],
            'device_name' => (string)($row['device_name'] ?? ''),
            'device_model' => (string)($row['device_model'] ?? ''),
            'user_id' => isset($row['user_id']) ? (int)$row['user_id'] : null,
            'username' => (string)($row['username'] ?? ''),
            'terminal_key' => (string)($row['terminal_key'] ?? ''),
            'pairing_status' => (string)($row['pairing_status'] ?? 'pending'),
            'printer_name' => (string)($row['printer_name'] ?? ''),
            'printer_address' => (string)($row['printer_address'] ?? ''),
            'printer_protocol' => (string)($row['printer_protocol'] ?? 'classic_spp'),
            'printer_profile' => (string)($row['printer_profile'] ?? 'generic_classic_spp'),
            'paper_width' => (int)($row['paper_width'] ?? 58),
            'auto_cut' => ((int)($row['auto_cut'] ?? 0) === 1),
            'char_encoding' => (string)($row['char_encoding'] ?? 'cp858'),
            'connection_status' => (string)($row['connection_status'] ?? 'disconnected'),
            'app_version' => (string)($row['app_version'] ?? ''),
            'last_error' => (string)($row['last_error'] ?? ''),
            'last_seen_at' => (string)($row['last_seen_at'] ?? ''),
            'paired_at' => (string)($row['paired_at'] ?? ''),
            'is_online' => $isOnline,
            'token_hint' => !empty($row['token_prefix']) ? ($row['token_prefix'] . '••••') : ''
        ];
    }
}

if (!function_exists('androidPrinterResolveTargetDevice')) {
    /**
     * Resolves which paired Android Bluetooth device should print a browser job.
     * Strict multi-tenant & multi-device isolation: scoped by tenant_id & store_id.
     */
    function androidPrinterResolveTargetDevice($conn, string $requestedDeviceUid = '', string $terminalKey = '', ?int $userId = null, int $tenantId = 0, int $storeId = 0): array
    {
        if ($tenantId <= 0 || $storeId <= 0) {
            if (!function_exists('getCurrentTenantId')) {
                @require_once __DIR__ . '/tenant_helper.php';
            }
            $tenantId = $tenantId > 0 ? $tenantId : (function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0);
            $storeId = $storeId > 0 ? $storeId : (function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0);
        }
        if ($tenantId <= 0 || $storeId <= 0) {
            return [
                'ok' => false,
                'error' => 'Konteks toko aktif tidak valid untuk resolusi perangkat Android.'
            ];
        }

        $reqUid = androidPrinterSanitizeDeviceUid($requestedDeviceUid);
        $term = androidPrinterSanitizeTerminalKey($terminalKey);

        if ($reqUid !== '') {
            $stmt = $conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND device_uid = ? AND pairing_status = 'paired' AND revoked_at IS NULL LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('iis', $tenantId, $storeId, $reqUid);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return ['ok' => true, 'device' => $row, 'matched_by' => 'device_uid'];
                }
            }
        }

        if ($term !== '') {
            $stmt = $conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND terminal_key = ? AND pairing_status = 'paired' AND revoked_at IS NULL ORDER BY last_seen_at DESC, id DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('iis', $tenantId, $storeId, $term);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return ['ok' => true, 'device' => $row, 'matched_by' => 'terminal_key'];
                }
            }
        }

        if ($userId !== null && $userId > 0) {
            $stmt = $conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND user_id = ? AND pairing_status = 'paired' AND revoked_at IS NULL ORDER BY last_seen_at DESC, id DESC LIMIT 2");
            if ($stmt) {
                $stmt->bind_param('iii', $tenantId, $storeId, $userId);
                $stmt->execute();
                $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                if (count($rows) === 1) {
                    return ['ok' => true, 'device' => $rows[0], 'matched_by' => 'user_id'];
                }
                if (count($rows) > 1) {
                    // Pick most recently active device for that cashier when terminal key was not bound yet
                    return ['ok' => true, 'device' => $rows[0], 'matched_by' => 'user_id_latest'];
                }
            }
        }

        // Fallback ONLY when there is a single paired device in the active store (single-phone setup)
        $stmtAll = $conn->prepare("SELECT * FROM android_printer_devices WHERE tenant_id = ? AND store_id = ? AND pairing_status = 'paired' AND revoked_at IS NULL ORDER BY last_seen_at DESC, id DESC LIMIT 2");
        if ($stmtAll) {
            $stmtAll->bind_param('ii', $tenantId, $storeId);
            $stmtAll->execute();
            $all = $stmtAll->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtAll->close();
            if (count($all) === 1) {
                return ['ok' => true, 'device' => $all[0], 'matched_by' => 'single_store_device'];
            }
            if (count($all) > 1) {
                return [
                    'ok' => false,
                    'error' => 'Terdapat lebih dari 1 HP Android terhubung. Pilih perangkat Android Anda di Pengaturan Printer pada browser ini agar struk tidak tercetak ke HP kasir lain.'
                ];
            }
        }

        return [
            'ok' => false,
            'error' => 'Belum ada perangkat Android Bluetooth Printer yang terhubung (pairing). Buka Pengaturan Printer > Hubungkan Android terlebih dahulu.'
        ];
    }
}
