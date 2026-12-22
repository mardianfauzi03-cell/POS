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

if (!function_exists('getTenantEnabledFeatures')) {
    function getTenantEnabledFeatures(mysqli $conn, ?int $tenantId = null): array {
        static $cache = [];
        $tid = $tenantId !== null ? $tenantId : (function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1);
        if ($tid <= 0) return [];
        if (isset($cache[$tid])) return $cache[$tid];

        $defs = getPlatformFeatureDefinitions();

        // 1. Cek override eksplisit di tenant_features
        $stmt = @$conn->prepare("SELECT feature_key, is_enabled FROM tenant_features WHERE tenant_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $map = [];
                    while ($row = $res->fetch_assoc()) {
                        $map[(string)$row['feature_key']] = ((int)$row['is_enabled'] === 1);
                    }
                    $stmt->close();
                    $cache[$tid] = $map;
                    return $cache[$tid];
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
                            $cache[$tid] = array_fill_keys(array_keys($defs), true);
                            return $cache[$tid];
                        }
                        $map = array_fill_keys(array_keys($defs), false);
                        foreach ($decoded as $fk) {
                            $map[(string)$fk] = true;
                        }
                        $stmtLic->close();
                        $cache[$tid] = $map;
                        return $cache[$tid];
                    }
                }
            }
            $stmtLic->close();
        }

        // 3. Default backward-compatible (belum ada pembatasan paket)
        $cache[$tid] = array_fill_keys(array_keys($defs), true);
        return $cache[$tid];
    }
}

if (!function_exists('hasTenantFeature')) {
    function hasTenantFeature(mysqli $conn, string $featureKey, ?int $tenantId = null): bool {
        $map = getTenantEnabledFeatures($conn, $tenantId);
        if (empty($map)) return false;
        if (!array_key_exists($featureKey, $map)) {
            return true;
        }
        return !empty($map[$featureKey]);
    }
}

if (!function_exists('enforceTenantFeature')) {
    function enforceTenantFeature(mysqli $conn, string $featureKey, bool $isAjax = false): void {
        if (!hasTenantFeature($conn, $featureKey)) {
            http_response_code(403);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'Fitur ini tidak termasuk dalam paket langganan Anda.'
                ]);
            } else {
                echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fitur Tidak Tersedia</title></head><body style="font-family:Arial,sans-serif;background:#f8f9fa;padding:24px"><div style="max-width:520px;margin:40px auto;background:#fff;border:1px solid #ddd;border-radius:8px;padding:20px"><h3>Fitur Tidak Tersedia</h3><p>Fitur <strong>' . htmlspecialchars($featureKey) . '</strong> belum diaktifkan pada paket toko Anda. Hubungi Super Admin untuk upgrade paket.</p><p><a href="javascript:history.back()">Kembali</a></p></div></body></html>';
            }
            exit;
        }
    }
}
