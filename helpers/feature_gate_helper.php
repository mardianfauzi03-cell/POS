<?php
/**
 * Tenant Feature Gate Helper
 * Memisahkan ketersediaan fitur berdasarkan paket/checklist Super Admin dari permission role pengguna.
 */

if (!function_exists('getPlatformFeatureDefinitions')) {
    function getPlatformFeatureDefinitions(): array {
        return [
            'dashboard'                 => 'Dashboard',
            'sales'                     => 'Transaksi Penjualan',
            'products'                  => 'Produk',
            'kategori'                  => 'Kategori Produk',
            'multisatuan'               => 'Multi Satuan',
            'barcode'                   => 'Barcode & Cetak Label Harga',
            'smart_pricing'             => 'Smart Pricing (Harga Bertingkat)',
            'bundles'                   => 'Paket Bundling (Promo)',
            'discounts'                 => 'Pengaturan Diskon',
            'customers'                 => 'Pelanggan',
            'customer_levels'           => 'Level Pelanggan',
            'suppliers'                 => 'Supplier',
            'purchases'                 => 'Pembelian',
            'po_barang'                 => 'PO Barang',
            'pengiriman'                => 'Pengiriman Antar Toko',
            'receivables'               => 'Piutang',
            'expenses'                  => 'Pengeluaran',
            'shift'                     => 'Shift Kasir',
            'setoran'                   => 'Setoran Kas',
            'penyesuaian_stok'          => 'Stok Opname & Penyesuaian',
            'retur_penjualan'           => 'Retur Penjualan',
            'retur_pembelian'           => 'Retur Pembelian',
            'sales_report'              => 'Laporan Penjualan',
            'transaction_detail_report' => 'Laporan Detail Transaksi',
            'sales_by_product'          => 'Laporan Penjualan per Produk',
            'purchases_report'          => 'Laporan Pembelian',
            'stock_report'              => 'Laporan Stok',
            'stock_card'                => 'Kartu Stok',
            'profit_report'             => 'Laporan Keuntungan',
            'receivables_report'        => 'Laporan Piutang',
            'tax_report'                => 'Laporan Pajak',
            'slip_keuangan'             => 'Slip Keuangan',
            'bundle_report'             => 'Laporan Bundling',
            'laporan_pengiriman'        => 'Laporan Pengiriman',
            'import_excel'              => 'Import Excel',
            'export_excel'              => 'Export Excel',
            'users'                     => 'Manajemen Pengguna & Role',
            'settings'                  => 'Pengaturan Toko',
            'log_aktivitas'             => 'Log Aktivitas',
        ];
    }
}

if (!function_exists('resolveCanonicalFeatureKey')) {
    function resolveCanonicalFeatureKey(string $featureKey): string {
        $key = strtolower(trim($featureKey));
        $aliases = [
            'pengiriman_antar_toko' => 'pengiriman',
            'stock_adjustment'      => 'penyesuaian_stok',
            'activity_log'          => 'log_aktivitas',
        ];
        return $aliases[$key] ?? $key;
    }
}

if (!function_exists('clearTenantFeatureCache')) {
    function clearTenantFeatureCache(?int $tenantId = null): void {
        if (!isset($GLOBALS['__pos_tenant_features_cache']) || !is_array($GLOBALS['__pos_tenant_features_cache'])) {
            $GLOBALS['__pos_tenant_features_cache'] = [];
        }
        if ($tenantId === null) {
            $GLOBALS['__pos_tenant_features_cache'] = [];
        } else {
            unset($GLOBALS['__pos_tenant_features_cache'][$tenantId]);
        }
    }
}

if (!function_exists('getTenantEnabledFeatures')) {
    function getTenantEnabledFeatures(mysqli $conn, ?int $tenantId = null): array {
        if (!isset($GLOBALS['__pos_tenant_features_cache']) || !is_array($GLOBALS['__pos_tenant_features_cache'])) {
            $GLOBALS['__pos_tenant_features_cache'] = [];
        }
        $tid = $tenantId !== null ? $tenantId : (function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1);
        if ($tid <= 0) return [];
        if (isset($GLOBALS['__pos_tenant_features_cache'][$tid])) {
            return $GLOBALS['__pos_tenant_features_cache'][$tid];
        }

        $defs = getPlatformFeatureDefinitions();

        // 1. Cek override eksplisit di tenant_features
        $stmt = @$conn->prepare("SELECT feature_key, is_enabled FROM tenant_features WHERE tenant_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $map = array_fill_keys(array_keys($defs), false);
                    while ($row = $res->fetch_assoc()) {
                        $fk = resolveCanonicalFeatureKey((string)$row['feature_key']);
                        $map[$fk] = ((int)$row['is_enabled'] === 1);
                    }
                    $stmt->close();
                    $GLOBALS['__pos_tenant_features_cache'][$tid] = $map;
                    return $GLOBALS['__pos_tenant_features_cache'][$tid];
                }
            }
            $stmt->close();
        }

        // 2. Fallback ke paket dari lisensi aktif tenant
        $stmtLic = @$conn->prepare("SELECT p.default_features_json FROM licenses l JOIN plans p ON p.id = l.plan_id WHERE l.tenant_id = ? AND l.status IN ('active','grace') ORDER BY l.id DESC LIMIT 1");
        if ($stmtLic) {
            $stmtLic->bind_param("i", $tid);
            if ($stmtLic->execute()) {
                $resLic = $stmtLic->get_result();
                if ($resLic && $rowLic = $resLic->fetch_assoc()) {
                    $decoded = json_decode((string)$rowLic['default_features_json'], true);
                    if (is_array($decoded)) {
                        if (in_array('*', $decoded, true)) {
                            $stmtLic->close();
                            $GLOBALS['__pos_tenant_features_cache'][$tid] = array_fill_keys(array_keys($defs), true);
                            return $GLOBALS['__pos_tenant_features_cache'][$tid];
                        }
                        $map = array_fill_keys(array_keys($defs), false);
                        foreach ($decoded as $fk) {
                            $canon = resolveCanonicalFeatureKey((string)$fk);
                            if (array_key_exists($canon, $map)) {
                                $map[$canon] = true;
                            }
                        }
                        $stmtLic->close();
                        $GLOBALS['__pos_tenant_features_cache'][$tid] = $map;
                        return $GLOBALS['__pos_tenant_features_cache'][$tid];
                    }
                }
            }
            $stmtLic->close();
        }

        // 3. Default backward-compatible (belum ada pembatasan paket)
        $GLOBALS['__pos_tenant_features_cache'][$tid] = array_fill_keys(array_keys($defs), true);
        return $GLOBALS['__pos_tenant_features_cache'][$tid];
    }
}

if (!function_exists('hasTenantFeature')) {
    function hasTenantFeature(mysqli $conn, string $featureKey, ?int $tenantId = null): bool {
        $canon = resolveCanonicalFeatureKey($featureKey);
        if ($canon === '') return false;
        $map = getTenantEnabledFeatures($conn, $tenantId);
        if (empty($map)) return false;
        if (!array_key_exists($canon, $map)) {
            return false;
        }
        return !empty($map[$canon]);
    }
}

if (!function_exists('enforceTenantFeature')) {
    function enforceTenantFeature(mysqli $conn, string $featureKey, bool $isAjax = false): void {
        if (!hasTenantFeature($conn, $featureKey)) {
            $isAjaxReq = $isAjax
                || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || (strpos(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json') !== false);

            if ($isAjaxReq) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'Akses fitur dinonaktifkan untuk toko Anda.'
                ]);
                exit;
            }

            require_once __DIR__ . '/layout_helper.php';
            $baseUrl = rtrim((string)getAppBaseUrl(), '/');
            $fallbackRoutes = [
                'dashboard' => '/index.php',
                'sales'     => '/sales.php',
                'products'  => '/products.php',
                'settings'  => '/settings.php',
            ];
            $targetUrl = $baseUrl . '/auth/logout.php';
            $currentScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
            foreach ($fallbackRoutes as $fk => $relPath) {
                if (hasTenantFeature($conn, $fk) && !($fk === 'dashboard' && $currentScript === 'index.php')) {
                    $targetUrl = $baseUrl . $relPath;
                    break;
                }
            }
            header('Location: ' . $targetUrl);
            exit;
        }
    }
}
