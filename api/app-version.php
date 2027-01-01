<?php
/**
 * Centralized Application Version Endpoint (No-Cache, No Secrets)
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Load .env only if needed for APP_VERSION / BUILD_ID / RELEASE_DATE
$envPath = dirname(__DIR__) . '/.env';
$appEnv = [];
if (is_file($envPath) && is_readable($envPath)) {
    $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) continue;
            list($k, $v) = explode('=', $line, 2);
            $k = trim($k);
            $v = trim(trim($v), "\"'");
            if (in_array($k, ['APP_VERSION', 'BUILD_ID', 'RELEASE_DATE'], true)) {
                $appEnv[$k] = $v;
            }
        }
    }
}

require_once dirname(__DIR__) . '/config/version.php';

echo json_encode(array_merge(['success' => true], getPosAppVersionInfo()), JSON_UNESCAPED_UNICODE);
