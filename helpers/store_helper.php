<?php
// Store helper for retrieving settings, store logo, and base64 conversions for receipts & reports
require_once __DIR__ . '/../app/root-php/migrate_create_discounts_and_logo.php';

if (!function_exists('getStoreSettings')) {
    function getStoreSettings($conn, $tenantId = null, $storeId = null) {
        static $cachedByScope = [];

        $tid = $tenantId !== null ? (int)$tenantId : (function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1);
        $sid = $storeId !== null ? (int)$storeId : (function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1);
        if ($tid <= 0) $tid = 1;
        if ($sid <= 0) $sid = 1;
        $cacheKey = $tid . '_' . $sid;

        if (isset($cachedByScope[$cacheKey])) {
            return $cachedByScope[$cacheKey];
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
            $row = null;
            $hasTenantCol = false;
            $colChk = @$conn->query("SHOW COLUMNS FROM pengaturan LIKE 'tenant_id'");
            if ($colChk && $colChk->num_rows > 0) {
                $hasTenantCol = true;
            }

            if ($hasTenantCol) {
                $stmt = $conn->prepare("SELECT * FROM pengaturan WHERE tenant_id = ? AND store_id = ? ORDER BY id ASC LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("ii", $tid, $sid);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($res && $res->num_rows > 0) {
                        $row = $res->fetch_assoc();
                    }
                    $stmt->close();
                }
                if (!$row) {
                    $stmt2 = $conn->prepare("SELECT * FROM pengaturan WHERE tenant_id = ? ORDER BY id ASC LIMIT 1");
                    if ($stmt2) {
                        $stmt2->bind_param("i", $tid);
                        $stmt2->execute();
                        $res2 = $stmt2->get_result();
                        if ($res2 && $res2->num_rows > 0) {
                            $row = $res2->fetch_assoc();
                        }
                        $stmt2->close();
                    }
                }
            }

            if (!$row) {
                $resFallback = @$conn->query("SELECT * FROM pengaturan ORDER BY id ASC LIMIT 1");
                if ($resFallback && $resFallback->num_rows > 0) {
                    $row = $resFallback->fetch_assoc();
                }
            }

            $cachedByScope[$cacheKey] = $row ? array_merge($default, $row) : $default;
        } catch (Throwable $e) {
            try {
                $resFallback = @$conn->query("SELECT * FROM pengaturan ORDER BY id ASC LIMIT 1");
                if ($resFallback && $resFallback->num_rows > 0) {
                    $cachedByScope[$cacheKey] = array_merge($default, $resFallback->fetch_assoc());
                    return $cachedByScope[$cacheKey];
                }
            } catch (Throwable $ignored) {}
            $cachedByScope[$cacheKey] = $default;
        }

        return $cachedByScope[$cacheKey];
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
