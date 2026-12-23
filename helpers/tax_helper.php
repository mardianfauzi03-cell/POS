<?php
/**
 * Tax Engine Helper
 * Centralizes purchase tax (pajak modal) and sales tax (pajak penjualan) rules,
 * priority resolution (product -> category -> global -> exempt), and DPP calculation.
 */

require_once __DIR__ . '/feature_migration_helper.php';

if (!function_exists('getGlobalTaxSettings')) {
    function getGlobalTaxSettings($conn, $forceRefresh = false) {
        static $cachedByScope = [];
        $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
        $cacheKey = $tid . '_' . $sid;
        if (isset($cachedByScope[$cacheKey]) && !$forceRefresh) {
            return $cachedByScope[$cacheKey];
        }

        ensureTaxBundlePrintSchema($conn);

        $defaults = [
            'pajak_pembelian_aktif' => 0,
            'pajak_pembelian_persen' => 0.00,
            'pajak_pembelian_inklusif' => 0,
            'pajak_penjualan_aktif' => 0,
            'pajak_penjualan_persen' => 11.00,
            'pajak_penjualan_inklusif' => 0,
            'allow_negative_stock' => 0,
        ];

        if ($conn) {
            require_once __DIR__ . '/store_helper.php';
            $row = getStoreSettings($conn);
            if (!empty($row) && array_key_exists('pajak_penjualan_aktif', $row)) {
                $defaults = [
                    'pajak_pembelian_aktif' => (int)($row['pajak_pembelian_aktif'] ?? 0),
                    'pajak_pembelian_persen' => (float)($row['pajak_pembelian_persen'] ?? 0),
                    'pajak_pembelian_inklusif' => (int)($row['pajak_pembelian_inklusif'] ?? 0),
                    'pajak_penjualan_aktif' => (int)($row['pajak_penjualan_aktif'] ?? 0),
                    'pajak_penjualan_persen' => (float)($row['pajak_penjualan_persen'] ?? 11.0),
                    'pajak_penjualan_inklusif' => (int)($row['pajak_penjualan_inklusif'] ?? 0),
                    'allow_negative_stock' => (int)($row['allow_negative_stock'] ?? 0),
                ];
            }
        }

        $cachedByScope[$cacheKey] = $defaults;
        return $cachedByScope[$cacheKey];
    }
}

if (!function_exists('resolveProductPurchaseTaxPolicy')) {
    function resolveProductPurchaseTaxPolicy($conn, $product, $globalSettings = null) {
        if ($globalSettings === null) {
            $globalSettings = getGlobalTaxSettings($conn);
        }

        if (is_numeric($product)) {
            $pid = (int)$product;
            $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
            $stmt = $conn->prepare("SELECT id, pajak_pembelian_mode, pajak_pembelian_persen, harga_beli_inklusif_pajak FROM produk WHERE id = ? AND tenant_id = ? LIMIT 1");
            $product = [];
            if ($stmt) {
                $stmt->bind_param('ii', $pid, $tid);
                $stmt->execute();
                $res = $stmt->get_result();
                $product = $res ? ($res->fetch_assoc() ?: []) : [];
                $stmt->close();
            }
        }

        $mode = $product['pajak_pembelian_mode'] ?? 'inherit';
        $customRate = isset($product['pajak_pembelian_persen']) && $product['pajak_pembelian_persen'] !== null
            ? (float)$product['pajak_pembelian_persen']
            : null;
        $prodIncl = array_key_exists('harga_beli_inklusif_pajak', $product) && $product['harga_beli_inklusif_pajak'] !== null
            ? ((int)$product['harga_beli_inklusif_pajak'] === 1)
            : ((int)$globalSettings['pajak_pembelian_inklusif'] === 1);

        if ($mode === 'exempt') {
            return [
                'active' => false,
                'source' => 'exempt',
                'rate' => 0.0,
                'is_inclusive' => false,
            ];
        }

        if ($mode === 'custom' && $customRate !== null) {
            $rate = max(0.0, min(100.0, $customRate));
            return [
                'active' => ($rate > 0),
                'source' => 'product',
                'rate' => $rate,
                'is_inclusive' => $prodIncl,
            ];
        }

        $globalActive = ((int)$globalSettings['pajak_pembelian_aktif'] === 1);
        $globalRate = max(0.0, min(100.0, (float)$globalSettings['pajak_pembelian_persen']));
        return [
            'active' => ($globalActive && $globalRate > 0),
            'source' => 'global',
            'rate' => $globalActive ? $globalRate : 0.0,
            'is_inclusive' => $prodIncl,
        ];
    }
}

if (!function_exists('calculatePurchaseCostWithTax')) {
    function calculatePurchaseCostWithTax($inputCost, $rate, $isInclusive = false) {
        $inputCost = max(0.0, (float)$inputCost);
        $rate = max(0.0, min(100.0, (float)$rate));
        $isInclusive = (bool)$isInclusive;

        if ($rate <= 0.0) {
            $rounded = round($inputCost, 2);
            return [
                'harga_sebelum_pajak' => $rounded,
                'pajak_persen' => 0.0,
                'pajak_nominal' => 0.0,
                'pajak_inklusif' => $isInclusive ? 1 : 0,
                'harga_setelah_pajak' => $rounded,
            ];
        }

        if ($isInclusive) {
            $postTax = round($inputCost, 2);
            $preTax = round($postTax / (1.0 + ($rate / 100.0)), 2);
            $taxNominal = round($postTax - $preTax, 2);
        } else {
            $preTax = round($inputCost, 2);
            $taxNominal = round($preTax * ($rate / 100.0), 2);
            $postTax = round($preTax + $taxNominal, 2);
        }

        return [
            'harga_sebelum_pajak' => $preTax,
            'pajak_persen' => round($rate, 2),
            'pajak_nominal' => $taxNominal,
            'pajak_inklusif' => $isInclusive ? 1 : 0,
            'harga_setelah_pajak' => $postTax,
        ];
    }
}

if (!function_exists('resolveProductSalesTaxPolicy')) {
    /**
     * Resolves sales tax rule in strict priority order:
     * 1. Product override (exempt / custom)
     * 2. Category override (exempt / custom)
     * 3. Global sales tax setting
     * 4. No tax if inactive or 0%
     */
    function resolveProductSalesTaxPolicy($conn, $productRowOrId, $categoryRow = null, $globalSettings = null) {
        if ($globalSettings === null) {
            $globalSettings = getGlobalTaxSettings($conn);
        }

        if (is_numeric($productRowOrId)) {
            $pid = (int)$productRowOrId;
            $stmt = $conn->prepare("
                SELECT p.id, p.kategori_id, p.pajak_penjualan_mode, p.pajak_penjualan_persen,
                       k.pajak_penjualan_mode AS cat_pajak_mode, k.pajak_penjualan_persen AS cat_pajak_persen
                FROM produk p
                LEFT JOIN kategori k ON p.kategori_id = k.id
                WHERE p.id = ? LIMIT 1
            ");
            $productRow = [];
            if ($stmt) {
                $stmt->bind_param('i', $pid);
                $stmt->execute();
                $res = $stmt->get_result();
                $productRow = $res ? ($res->fetch_assoc() ?: []) : [];
                $stmt->close();
            }
        } else {
            $productRow = is_array($productRowOrId) ? $productRowOrId : [];
            if ($categoryRow === null && !isset($productRow['cat_pajak_mode']) && !empty($productRow['kategori_id']) && $conn) {
                $kid = (int)$productRow['kategori_id'];
                $kStmt = $conn->prepare("SELECT pajak_penjualan_mode, pajak_penjualan_persen FROM kategori WHERE id = ? LIMIT 1");
                if ($kStmt) {
                    $kStmt->bind_param('i', $kid);
                    $kStmt->execute();
                    $kRes = $kStmt->get_result();
                    if ($kRes && ($kRow = $kRes->fetch_assoc())) {
                        $productRow['cat_pajak_mode'] = $kRow['pajak_penjualan_mode'];
                        $productRow['cat_pajak_persen'] = $kRow['pajak_penjualan_persen'];
                    }
                    $kStmt->close();
                }
            } elseif (is_array($categoryRow)) {
                $productRow['cat_pajak_mode'] = $categoryRow['pajak_penjualan_mode'] ?? 'inherit';
                $productRow['cat_pajak_persen'] = $categoryRow['pajak_penjualan_persen'] ?? null;
            }
        }

        $isInclusive = ((int)$globalSettings['pajak_penjualan_inklusif'] === 1);
        $prodMode = $productRow['pajak_penjualan_mode'] ?? 'inherit';
        $prodRate = isset($productRow['pajak_penjualan_persen']) && $productRow['pajak_penjualan_persen'] !== null
            ? (float)$productRow['pajak_penjualan_persen']
            : null;

        // 1. Product priority
        if ($prodMode === 'exempt') {
            return [
                'active' => false,
                'source' => 'product_exempt',
                'rate' => 0.0,
                'is_inclusive' => false,
                'mode' => 'exempt',
            ];
        }
        if ($prodMode === 'custom' && $prodRate !== null) {
            $rate = max(0.0, min(100.0, $prodRate));
            return [
                'active' => ($rate > 0),
                'source' => 'product_custom',
                'rate' => $rate,
                'is_inclusive' => $isInclusive,
                'mode' => ($rate > 0 ? ($isInclusive ? 'inclusive' : 'exclusive') : 'exempt'),
            ];
        }

        // 2. Category priority
        $catMode = $productRow['cat_pajak_mode'] ?? 'inherit';
        $catRate = isset($productRow['cat_pajak_persen']) && $productRow['cat_pajak_persen'] !== null
            ? (float)$productRow['cat_pajak_persen']
            : null;

        if ($catMode === 'exempt') {
            return [
                'active' => false,
                'source' => 'category_exempt',
                'rate' => 0.0,
                'is_inclusive' => false,
                'mode' => 'exempt',
            ];
        }
        if ($catMode === 'custom' && $catRate !== null) {
            $rate = max(0.0, min(100.0, $catRate));
            return [
                'active' => ($rate > 0),
                'source' => 'category_custom',
                'rate' => $rate,
                'is_inclusive' => $isInclusive,
                'mode' => ($rate > 0 ? ($isInclusive ? 'inclusive' : 'exclusive') : 'exempt'),
            ];
        }

        // 3. Global sales tax priority
        $globalActive = ((int)$globalSettings['pajak_penjualan_aktif'] === 1);
        $globalRate = max(0.0, min(100.0, (float)$globalSettings['pajak_penjualan_persen']));
        if (!$globalActive || $globalRate <= 0) {
            return [
                'active' => false,
                'source' => 'global_disabled',
                'rate' => 0.0,
                'is_inclusive' => false,
                'mode' => 'none',
            ];
        }

        return [
            'active' => true,
            'source' => 'global',
            'rate' => $globalRate,
            'is_inclusive' => $isInclusive,
            'mode' => ($isInclusive ? 'inclusive' : 'exclusive'),
        ];
    }
}

if (!function_exists('calculateLineSalesTax')) {
    /**
     * Calculates DPP, tax amount, and final line total from post-discount amount.
     */
    function calculateLineSalesTax($discountedLineAmount, $taxPolicy) {
        $amount = max(0.0, (float)$discountedLineAmount);
        $active = !empty($taxPolicy['active']);
        $rate = max(0.0, min(100.0, (float)($taxPolicy['rate'] ?? 0)));
        $isInclusive = !empty($taxPolicy['is_inclusive']);

        if (!$active || $rate <= 0.0) {
            $dpp = round($amount, 2);
            return [
                'pajak_mode' => ($taxPolicy['mode'] ?? 'none') === 'exempt' ? 'exempt' : 'none',
                'pajak_persen' => 0.00,
                'pajak_inklusif' => 0,
                'dpp' => $dpp,
                'pajak_nominal' => 0.00,
                'total_incl_pajak' => $dpp,
            ];
        }

        if ($isInclusive) {
            $totalIncl = round($amount, 2);
            $dpp = round($totalIncl / (1.0 + ($rate / 100.0)), 2);
            $taxNominal = round($totalIncl - $dpp, 2);
            return [
                'pajak_mode' => 'inclusive',
                'pajak_persen' => round($rate, 2),
                'pajak_inklusif' => 1,
                'dpp' => $dpp,
                'pajak_nominal' => $taxNominal,
                'total_incl_pajak' => $totalIncl,
            ];
        }

        $dpp = round($amount, 2);
        $taxNominal = round($dpp * ($rate / 100.0), 2);
        $totalIncl = round($dpp + $taxNominal, 2);
        return [
            'pajak_mode' => 'exclusive',
            'pajak_persen' => round($rate, 2),
            'pajak_inklusif' => 0,
            'dpp' => $dpp,
            'pajak_nominal' => $taxNominal,
            'total_incl_pajak' => $totalIncl,
        ];
    }
}
