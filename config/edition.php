<?php
/**
 * Konfigurasi Edisi Aplikasi POS (Online SaaS vs Offline Single PC/LAN)
 * Menggunakan satu basis kode dengan perilaku deployment yang disesuaikan.
 */

if (!defined('POS_EDITION')) {
    $rawEdition = '';
    if (isset($appEnv) && is_array($appEnv) && !empty($appEnv['APP_EDITION'])) {
        $rawEdition = strtolower(trim((string)$appEnv['APP_EDITION']));
    } elseif (getenv('APP_EDITION') !== false && getenv('APP_EDITION') !== '') {
        $rawEdition = strtolower(trim((string)getenv('APP_EDITION')));
    }
    define('POS_EDITION', $rawEdition === 'online' ? 'online' : 'offline');
}

if (!defined('POS_LICENSE_GRACE_DAYS')) {
    $grace = 7;
    if (isset($appEnv) && is_array($appEnv) && isset($appEnv['LICENSE_GRACE_DAYS'])) {
        $grace = max(0, (int)$appEnv['LICENSE_GRACE_DAYS']);
    }
    define('POS_LICENSE_GRACE_DAYS', $grace);
}

if (!defined('POS_LICENSE_SERVER_URL')) {
    $srvUrl = 'https://kasirposkita.my.id/api/license_status.php';
    if (isset($appEnv) && is_array($appEnv) && isset($appEnv['LICENSE_SERVER_URL'])) {
        $srvUrl = trim((string)$appEnv['LICENSE_SERVER_URL']);
    } elseif (getenv('LICENSE_SERVER_URL') !== false) {
        $srvUrl = trim((string)getenv('LICENSE_SERVER_URL'));
    }
    define('POS_LICENSE_SERVER_URL', $srvUrl);
}

if (!function_exists('isOnlineEdition')) {
    function isOnlineEdition(): bool {
        return POS_EDITION === 'online';
    }
}

if (!function_exists('isOfflineEdition')) {
    function isOfflineEdition(): bool {
        return POS_EDITION === 'offline';
    }
}
