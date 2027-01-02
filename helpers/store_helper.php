<?php
// Store helper for retrieving settings, store logo, and base64 conversions for receipts & reports
require_once __DIR__ . '/../config/edition.php';
require_once __DIR__ . '/../config/branding.php';
require_once __DIR__ . '/../app/root-php/migrate_create_discounts_and_logo.php';

if (!function_exists('clearStoreSettingsCache')) {
    function clearStoreSettingsCache(?int $tenantId = null, ?int $storeId = null): void {
        if (!isset($GLOBALS['__pos_store_settings_cache']) || !is_array($GLOBALS['__pos_store_settings_cache'])) {
            $GLOBALS['__pos_store_settings_cache'] = [];
            return;
        }
        if ($tenantId !== null && $storeId !== null) {
            unset($GLOBALS['__pos_store_settings_cache'][$tenantId . '_' . $storeId]);
        } else {
            $GLOBALS['__pos_store_settings_cache'] = [];
        }
    }
}

if (!function_exists('getStoreSettings')) {
    function getStoreSettings($conn, $tenantId = null, $storeId = null) {
        if (!isset($GLOBALS['__pos_store_settings_cache']) || !is_array($GLOBALS['__pos_store_settings_cache'])) {
            $GLOBALS['__pos_store_settings_cache'] = [];
        }

        $tid = $tenantId !== null ? (int)$tenantId : (function_exists('getCurrentTenantId') ? getCurrentTenantId() : 0);
        $sid = $storeId !== null ? (int)$storeId : (function_exists('getCurrentStoreId') ? getCurrentStoreId() : 0);

        $default = [
            'nama_toko' => 'Toko',
            'alamat_toko' => '',
            'no_tlp_toko' => '',
            'footer_struk' => 'Terima Kasih Atas Kunjungannya',
            'logo_toko' => null,
            'sales_scan_mode' => 'select_unit',
            'sales_camera_mode' => 'single'
        ];

        if ($tid <= 0 || $sid <= 0) {
            return $default;
        }

        $cacheKey = $tid . '_' . $sid;
        if (isset($GLOBALS['__pos_store_settings_cache'][$cacheKey])) {
            return $GLOBALS['__pos_store_settings_cache'][$cacheKey];
        }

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

                // Jika nama_toko di pengaturan kosong, ambil nama cabang dari tabel stores (milik tenant & store ini)
                if (!$row || trim((string)($row['nama_toko'] ?? '')) === '') {
                    $stStmt = @$conn->prepare("SELECT store_name, address, phone FROM stores WHERE id = ? AND tenant_id = ? LIMIT 1");
                    if ($stStmt) {
                        $stStmt->bind_param("ii", $sid, $tid);
                        $stStmt->execute();
                        $stRow = $stStmt->get_result()->fetch_assoc();
                        $stStmt->close();
                        if ($stRow) {
                            if (!$row) $row = [];
                            if (trim((string)($row['nama_toko'] ?? '')) === '' && trim((string)($stRow['store_name'] ?? '')) !== '') {
                                $row['nama_toko'] = trim((string)$stRow['store_name']);
                            }
                            if (trim((string)($row['alamat_toko'] ?? '')) === '' && trim((string)($stRow['address'] ?? '')) !== '') {
                                $row['alamat_toko'] = trim((string)$stRow['address']);
                            }
                            if (trim((string)($row['no_tlp_toko'] ?? '')) === '' && trim((string)($stRow['phone'] ?? '')) !== '') {
                                $row['no_tlp_toko'] = trim((string)$stRow['phone']);
                            }
                        }
                    }
                }
            } else {
                // Hanya untuk database offline lama yang belum dimigrasi sama sekali (dilarang di Online Edition)
                if (!function_exists('isOnlineEdition') || !isOnlineEdition()) {
                    $resFallback = @$conn->query("SELECT * FROM pengaturan ORDER BY id ASC LIMIT 1");
                    if ($resFallback && $resFallback->num_rows > 0) {
                        $row = $resFallback->fetch_assoc();
                    }
                }
            }

            $GLOBALS['__pos_store_settings_cache'][$cacheKey] = $row ? array_merge($default, $row) : $default;
        } catch (Throwable $e) {
            $GLOBALS['__pos_store_settings_cache'][$cacheKey] = $default;
        }

        return $GLOBALS['__pos_store_settings_cache'][$cacheKey];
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
