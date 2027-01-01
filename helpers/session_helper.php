<?php
/**
 * Server-Side Session Lifecycle, Timeout & Security Helper
 * - Idle timeout default: 8 jam (480 menit), dapat dikonfigurasi Admin Pusat
 * - Absolute session timeout default: 24 jam (tidak diperpanjang oleh aktivitas)
 * - Peringatan sebelum logout: 2 menit (120 detik)
 * - Tidak memperbarui last_activity_at pada polling background (POS_SESSION_READ_ONLY)
 */

if (!function_exists('pos_get_session_config_path')) {
    function pos_get_session_config_path(): string {
        return dirname(__DIR__) . '/config/session_config.json';
    }
}

if (!function_exists('pos_get_session_config')) {
    function pos_get_session_config(): array {
        $defaults = [
            'idle_timeout_minutes' => 480,   // 8 jam
            'absolute_timeout_hours' => 24,  // 24 jam (0 = nonaktif)
            'warn_before_seconds' => 120     // 2 menit
        ];
        $path = pos_get_session_config_path();
        if (is_file($path) && is_readable($path)) {
            $raw = @file_get_contents($path);
            $decoded = json_decode($raw ?: '', true);
            if (is_array($decoded)) {
                $idle = max(15, min(1440, (int)($decoded['idle_timeout_minutes'] ?? 480)));
                $abs = max(0, min(168, (int)($decoded['absolute_timeout_hours'] ?? 24)));
                $warn = max(30, min(600, (int)($decoded['warn_before_seconds'] ?? 120)));
                return [
                    'idle_timeout_minutes' => $idle,
                    'absolute_timeout_hours' => $abs,
                    'warn_before_seconds' => $warn
                ];
            }
        }
        return $defaults;
    }
}

if (!function_exists('pos_save_session_config')) {
    function pos_save_session_config(int $idleMinutes, int $absoluteHours): bool {
        $idleMinutes = max(15, min(1440, $idleMinutes));
        $absoluteHours = max(0, min(168, $absoluteHours));
        $payload = [
            'idle_timeout_minutes' => $idleMinutes,
            'absolute_timeout_hours' => $absoluteHours,
            'warn_before_seconds' => 120,
            'updated_at' => date('c')
        ];
        return @file_put_contents(pos_get_session_config_path(), json_encode($payload, JSON_PRETTY_PRINT)) !== false;
    }
}

if (!function_exists('pos_is_https_request')) {
    function pos_is_https_request(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return false;
    }
}

if (!function_exists('pos_apply_session_cookie_security')) {
    function pos_apply_session_cookie_security(): void {
        if (php_sapi_name() === 'cli') return;
        $cfg = pos_get_session_config();
        $idleSec = $cfg['idle_timeout_minutes'] * 60;
        if ((int)ini_get('session.gc_maxlifetime') < $idleSec) {
            @ini_set('session.gc_maxlifetime', (string)$idleSec);
        }
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_samesite', 'Lax');
        if (pos_is_https_request()) {
            @ini_set('session.cookie_secure', '1');
        }
    }
}

if (!function_exists('pos_get_session_diagnostics')) {
    function pos_get_session_diagnostics(): array {
        $cfg = pos_get_session_config();
        $now = time();
        $loginAt = isset($_SESSION['login_started_at']) ? (int)$_SESSION['login_started_at'] : null;
        $lastAct = isset($_SESSION['last_activity_at']) ? (int)$_SESSION['last_activity_at'] : null;
        return [
            'php_ini' => [
                'gc_maxlifetime' => (int)ini_get('session.gc_maxlifetime'),
                'cookie_lifetime' => (int)ini_get('session.cookie_lifetime'),
                'cookie_secure' => (string)ini_get('session.cookie_secure'),
                'cookie_httponly' => (string)ini_get('session.cookie_httponly'),
                'cookie_samesite' => (string)ini_get('session.cookie_samesite'),
                'use_strict_mode' => (string)ini_get('session.use_strict_mode')
            ],
            'policy' => $cfg,
            'current_session' => [
                'server_time' => $now,
                'login_started_at' => $loginAt,
                'last_activity_at' => $lastAct,
                'idle_elapsed_sec' => $lastAct ? max(0, $now - $lastAct) : 0,
                'abs_elapsed_sec' => $loginAt ? max(0, $now - $loginAt) : 0
            ]
        ];
    }
}

if (!function_exists('pos_is_background_polling_request')) {
    function pos_is_background_polling_request(): bool {
        if (defined('POS_SESSION_READ_ONLY') && POS_SESSION_READ_ONLY) {
            return true;
        }
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
        if (strpos($uri, 'app-version.php') !== false || strpos($uri, 'health-check.php') !== false) {
            return true;
        }
        if (strpos($uri, 'print-jobs.php') !== false && in_array($action, ['status', 'job_status'], true)) {
            return true;
        }
        if (strpos($uri, 'android-printer.php') !== false && in_array($action, ['poll', 'heartbeat', 'status'], true)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('pos_enforce_session_timeout')) {
    function pos_enforce_session_timeout($conn = null): void {
        if (php_sapi_name() === 'cli') return;
        pos_apply_session_cookie_security();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
            return;
        }

        $now = time();
        $cfg = pos_get_session_config();
        $idleLimit = $cfg['idle_timeout_minutes'] * 60;
        $absLimit = $cfg['absolute_timeout_hours'] > 0 ? ($cfg['absolute_timeout_hours'] * 3600) : 0;

        if (empty($_SESSION['login_started_at'])) {
            $_SESSION['login_started_at'] = $now;
        }
        if (empty($_SESSION['last_activity_at'])) {
            $_SESSION['last_activity_at'] = $now;
        }

        $idleElapsed = $now - (int)$_SESSION['last_activity_at'];
        $absElapsed = $now - (int)$_SESSION['login_started_at'];

        $expiredReason = '';
        if ($absLimit > 0 && $absElapsed > $absLimit) {
            $expiredReason = 'absolute_timeout';
        } elseif ($idleElapsed > $idleLimit) {
            $expiredReason = 'idle_timeout';
        }

        if ($expiredReason !== '') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                @setcookie(session_name(), '', time() - 42000, $params['path'] ?? '/', $params['domain'] ?? '', !empty($params['secure']), true);
            }
            @session_destroy();

            $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
            $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
            $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
            $isApi = ($xhr === 'xmlhttprequest') || strpos($accept, 'application/json') !== false || strpos($uri, '/api/') !== false || strpos($uri, '_api.php') !== false;

            $msg = $expiredReason === 'absolute_timeout'
                ? 'Sesi login telah mencapai batas maksimum waktu sesi. Silakan login kembali.'
                : 'Sesi login Anda berakhir karena tidak ada aktivitas. Silakan login kembali.';

            if ($isApi) {
                if (!headers_sent()) {
                    http_response_code(401);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'success' => false,
                    'session_expired' => true,
                    'reason' => $expiredReason,
                    'message' => $msg
                ]);
                exit;
            }

            if (!headers_sent()) {
                $base = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '';
                header('Location: ' . $base . '/auth/login.php?expired=1&reason=' . urlencode($expiredReason));
            }
            exit;
        }

        // Perbarui timestamp aktivitas hanya pada interaksi pengguna yang sah (bukan polling background)
        if (!pos_is_background_polling_request()) {
            $_SESSION['last_activity_at'] = $now;
        }
    }
}
