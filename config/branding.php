<?php
/**
 * Konfigurasi Identitas Aplikasi / Platform POS
 * Memisahkan secara tegas:
 *   1. Nama Aplikasi / Platform (APP_NAME - milik developer, tidak berubah saat nama toko diganti)
 *   2. Nama Tenant (tenants.business_name - identitas perusahaan pelanggan)
 *   3. Nama Toko (pengaturan.nama_toko / stores.store_name - identitas cabang aktif)
 */

if (!defined('POS_APP_NAME')) {
    $envAppName = '';
    if (isset($appEnv) && is_array($appEnv) && !empty($appEnv['APP_NAME'])) {
        $envAppName = trim((string)$appEnv['APP_NAME']);
    } elseif (getenv('APP_NAME') !== false && trim((string)getenv('APP_NAME')) !== '') {
        $envAppName = trim((string)getenv('APP_NAME'));
    }
    define('POS_APP_NAME', $envAppName !== '' ? $envAppName : 'Kasir POS');
}

if (!defined('POS_APP_SHORT_NAME')) {
    $envShort = '';
    if (isset($appEnv) && is_array($appEnv) && !empty($appEnv['APP_SHORT_NAME'])) {
        $envShort = trim((string)$appEnv['APP_SHORT_NAME']);
    } elseif (getenv('APP_SHORT_NAME') !== false && trim((string)getenv('APP_SHORT_NAME')) !== '') {
        $envShort = trim((string)getenv('APP_SHORT_NAME'));
    }
    define('POS_APP_SHORT_NAME', $envShort !== '' ? $envShort : POS_APP_NAME);
}

if (!defined('POS_APP_TAGLINE')) {
    $envTagline = '';
    if (isset($appEnv) && is_array($appEnv) && !empty($appEnv['APP_TAGLINE'])) {
        $envTagline = trim((string)$appEnv['APP_TAGLINE']);
    } elseif (getenv('APP_TAGLINE') !== false && trim((string)getenv('APP_TAGLINE')) !== '') {
        $envTagline = trim((string)getenv('APP_TAGLINE'));
    }
    define('POS_APP_TAGLINE', $envTagline !== '' ? $envTagline : 'Point of Sales System');
}

if (!function_exists('getAppBrandName')) {
    function getAppBrandName(): string {
        return POS_APP_NAME;
    }
}

if (!function_exists('getAppShortName')) {
    function getAppShortName(): string {
        return POS_APP_SHORT_NAME;
    }
}

if (!function_exists('getAppTagline')) {
    function getAppTagline(): string {
        return POS_APP_TAGLINE;
    }
}
