<?php
// Store helper for retrieving settings, store logo, and base64 conversions for receipts & reports
require_once __DIR__ . '/../app/root-php/migrate_create_discounts_and_logo.php';

if (!function_exists('getStoreSettings')) {
    function getStoreSettings($conn) {
        static $cachedSettings = null;
        if ($cachedSettings !== null) {
            return $cachedSettings;
        }

        $default = [
            'nama_toko' => 'POS Toko Beras',
            'alamat_toko' => '',
            'no_tlp_toko' => '',
            'footer_struk' => 'Terima Kasih Atas Kunjungannya',
            'logo_toko' => null
        ];

        if (!$conn || $conn->connect_error) {
            return $default;
        }

        try {
            $query = "SELECT * FROM pengaturan WHERE id = 1 LIMIT 1";
            $res = $conn->query($query);
            if ($res && $res->num_rows > 0) {
                $cachedSettings = array_merge($default, $res->fetch_assoc());
            } else {
                $cachedSettings = $default;
            }
        } catch (Exception $e) {
            $cachedSettings = $default;
        }

        return $cachedSettings;
    }
}

require_once __DIR__ . '/layout_helper.php';

if (!function_exists('getStoreLogoUrl')) {
    function getStoreLogoUrl($logoPath) {
        if (empty($logoPath)) {
            return '';
        }

        $normalized = ltrim(str_replace('\\', '/', $logoPath), '/');
        if (strpos($normalized, 'pos/') === 0) {
            $normalized = substr($normalized, 4);
        }

        $serverFile = dirname(__DIR__) . '/' . $normalized;
        if (file_exists($serverFile)) {
            $base = getAppBasePath();
            return $base . '/' . $normalized;
        }

        return '';
    }
}

if (!function_exists('getStoreLogoBase64')) {
    function getStoreLogoBase64($logoPath) {
        if (empty($logoPath)) {
            return '';
        }

        $normalized = ltrim(str_replace('\\', '/', $logoPath), '/');
        if (strpos($normalized, 'pos/') === 0) {
            $normalized = substr($normalized, 4);
        }

        $serverFile = dirname(__DIR__) . '/' . $normalized;
        if (file_exists($serverFile) && is_readable($serverFile)) {
            $ext = strtolower(pathinfo($serverFile, PATHINFO_EXTENSION));
            $mime = 'image/png';
            if ($ext === 'jpg' || $ext === 'jpeg') $mime = 'image/jpeg';
            else if ($ext === 'svg') $mime = 'image/svg+xml';
            else if ($ext === 'webp') $mime = 'image/webp';
            else if ($ext === 'gif') $mime = 'image/gif';

            $data = @file_get_contents($serverFile);
            if ($data !== false) {
                return 'data:' . $mime . ';base64,' . base64_encode($data);
            }
        }

        return '';
    }
}

if (!function_exists('renderStoreLogoReceiptHtml')) {
    function renderStoreLogoReceiptHtml($logoPath, $maxHeight = '42px', $maxWidth = '130px', $grayscale = true) {
        $base64 = getStoreLogoBase64($logoPath);
        if ($base64 === '') {
            $url = getStoreLogoUrl($logoPath);
            if ($url === '') return '';
            $src = htmlspecialchars($url);
        } else {
            $src = $base64;
        }

        $filterStyle = $grayscale ? ' filter: grayscale(100%);' : '';
        return '<div class="receipt-logo-wrapper" style="text-align: center; margin-top: 0; margin-bottom: 1mm;">' .
               '<img src="' . $src . '" class="receipt-logo" alt="Logo Toko" style="max-height: ' . $maxHeight . '; max-width: ' . $maxWidth . '; width: auto; height: auto; object-fit: contain;' . $filterStyle . ' display: inline-block; margin: 0 auto; padding: 0;">' .
               '</div>';
    }
}

if (!function_exists('renderStoreLogoReportHtml')) {
    function renderStoreLogoReportHtml($logoPath, $maxHeight = '55px', $maxWidth = '160px') {
        $url = getStoreLogoUrl($logoPath);
        if ($url === '') return '';

        return '<div class="report-logo-wrapper" style="text-align: center; margin-bottom: 8px;">' .
               '<img src="' . htmlspecialchars($url) . '" class="report-logo" alt="Logo Toko" style="max-height: ' . $maxHeight . '; max-width: ' . $maxWidth . '; object-fit: contain; display: inline-block;">' .
               '</div>';
    }
}
