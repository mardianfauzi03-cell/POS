<?php
/**
 * Centralized Application Version & Build Identity
 * Satu sumber kebenaran untuk versi aplikasi, cache Service Worker, dan asset busting CSS/JS.
 * Jangan menggunakan time() / random per-request agar caching tetap efisien dan deterministik per rilis.
 */

if (!defined('POS_APP_VERSION')) {
    $envVer = isset($appEnv['APP_VERSION']) && trim((string)$appEnv['APP_VERSION']) !== ''
        ? trim((string)$appEnv['APP_VERSION'])
        : (getenv('APP_VERSION') !== false && trim((string)getenv('APP_VERSION')) !== '' ? trim((string)getenv('APP_VERSION')) : '2.5.0');
    define('POS_APP_VERSION', $envVer);
}

if (!defined('POS_BUILD_ID')) {
    $envBuild = isset($appEnv['BUILD_ID']) && trim((string)$appEnv['BUILD_ID']) !== ''
        ? trim((string)$appEnv['BUILD_ID'])
        : (getenv('BUILD_ID') !== false && trim((string)getenv('BUILD_ID')) !== '' ? trim((string)getenv('BUILD_ID')) : '2027010101');
    define('POS_BUILD_ID', $envBuild);
}

if (!defined('POS_RELEASE_DATE')) {
    $envRel = isset($appEnv['RELEASE_DATE']) && trim((string)$appEnv['RELEASE_DATE']) !== ''
        ? trim((string)$appEnv['RELEASE_DATE'])
        : (getenv('RELEASE_DATE') !== false && trim((string)getenv('RELEASE_DATE')) !== '' ? trim((string)getenv('RELEASE_DATE')) : '2027-01-01');
    define('POS_RELEASE_DATE', $envRel);
}

if (!defined('POS_MIN_SUPPORTED_VERSION')) {
    define('POS_MIN_SUPPORTED_VERSION', '2.0.0');
}

if (!function_exists('getPosAssetVersion')) {
    function getPosAssetVersion(): string {
        return preg_replace('/[^a-zA-Z0-9._-]/', '', POS_APP_VERSION . '-' . POS_BUILD_ID);
    }
}

if (!function_exists('getPosAppVersionInfo')) {
    function getPosAppVersionInfo(): array {
        return [
            'app_version' => POS_APP_VERSION,
            'build_id' => POS_BUILD_ID,
            'release_date' => POS_RELEASE_DATE,
            'minimum_supported_version' => POS_MIN_SUPPORTED_VERSION,
            'asset_version' => getPosAssetVersion()
        ];
    }
}
