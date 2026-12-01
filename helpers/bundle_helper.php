<?php
/**
 * Bundle Product Engine Helper
 * Manages bundle composition validation, live component-derived stock,
 * ACID FOR UPDATE stock locking, component deduction, and bundle return helpers.
 */

require_once __DIR__ . '/feature_migration_helper.php';
require_once __DIR__ . '/stock_mutation_helper.php';

if (!function_exists('getBundleWithComponents')) {
    function getBundleWithComponents($conn, $bundleProductId) {
        ensureTaxBundlePrintSchema($conn);
        $bundleProductId = (int)$bundleProductId;
        if ($bundleProductId <= 0 || !$conn) {
            return null;
        }

        $stmt = $conn->prepare("SELECT p.*, k.nama AS kategori_nama FROM produk p LEFT JOIN kategori k ON k.id = p.kategori_id WHERE p.id = ? AND p.is_bundle = 1 LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('i', $bundleProductId);
        $stmt->execute();
        $bundle = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$bundle) return null;

        $compStmt = $conn->prepare("
            SELECT bc.*,
                   cp.kode AS component_kode,
                   cp.kode_bar AS component_barcode,
                   cp.nama AS component_nama,
                   cp.stok AS component_stok,
                   cp.harga_beli AS component_harga_beli,
                   cp.harga_jual AS component_harga_jual,
                   cp.satuan_default AS component_satuan_default,
                   cp.is_active AS component_is_active,
                   cp.is_bundle AS component_is_bundle
            FROM bundle_components bc
            JOIN produk cp ON cp.id = bc.component_product_id
            WHERE bc.bundle_product_id = ?
            ORDER BY bc.id ASC
        ");
        $components = [];
        if ($compStmt) {
            $compStmt->bind_param('i', $bundleProductId);
            $compStmt->execute();
            $res = $compStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $qtyPerBundle = (float)$row['quantity'];
                $konv = max(0.001, (float)$row['konversi']);
                $baseReqPerBundle = $qtyPerBundle * $konv;
                $row['base_qty_per_bundle'] = $baseReqPerBundle;
                $row['max_bundles_from_component'] = ((int)$row['component_is_active'] === 1 && $baseReqPerBundle > 0)
                    ? (int)floor((float)$row['component_stok'] / $baseReqPerBundle)
                    : 0;
                $components[] = $row;
            }
            $compStmt->close();
        }

        $bundle['components'] = $components;
        $bundle['available_bundle_stock'] = computeBundleAvailableStockFromComponents($components);
        $bundle['promo_active_now'] = isBundlePromoActiveNow($bundle);
        return $bundle;
    }
}

if (!function_exists('computeBundleAvailableStockFromComponents')) {
    function computeBundleAvailableStockFromComponents($components) {
        if (empty($components)) {
            return 0;
        }
        $minAvail = PHP_INT_MAX;
        foreach ($components as $comp) {
            if ((int)($comp['component_is_active'] ?? 0) !== 1 || (int)($comp['component_is_bundle'] ?? 0) === 1) {
                return 0;
            }
            $baseNeed = max(0.0001, (float)($comp['quantity'] ?? 0) * max(0.001, (float)($comp['konversi'] ?? 1)));
            $stok = max(0.0, (float)($comp['component_stok'] ?? 0));
            $canMake = (int)floor($stok / $baseNeed);
            if ($canMake < $minAvail) {
                $minAvail = $canMake;
            }
        }
        return $minAvail === PHP_INT_MAX ? 0 : max(0, $minAvail);
    }
}

if (!function_exists('computeBundleAvailableStock')) {
    function computeBundleAvailableStock($conn, $bundleProductId) {
        $bundle = getBundleWithComponents($conn, $bundleProductId);
        if (!$bundle) return 0;
        return (int)$bundle['available_bundle_stock'];
    }
}

if (!function_exists('isBundlePromoActiveNow')) {
    function isBundlePromoActiveNow($bundleRow, $today = null) {
        if ((int)($bundleRow['is_active'] ?? 0) !== 1) {
            return false;
        }
        $today = $today ?: date('Y-m-d');
        $start = trim((string)($bundleRow['bundle_tgl_mulai'] ?? ''));
        $end = trim((string)($bundleRow['bundle_tgl_berakhir'] ?? ''));
        if ($start !== '' && $today < $start) return false;
        if ($end !== '' && $today > $end) return false;
        return true;
    }
}

if (!function_exists('validateBundleComponentsInput')) {
    /**
     * Validates component list against anti-recursion, inactive product, duplicate & pricing rules.
     */
    function validateBundleComponentsInput($conn, $bundleProductId, $rawComponents) {
        if (!is_array($rawComponents) || empty($rawComponents)) {
            return ['valid' => false, 'message' => 'Paket bundling wajib memiliki minimal 1 produk penyusun.'];
        }

        $seen = [];
        $validated = [];
        $totalNormal = 0.0;
        $totalModal = 0.0;

        foreach ($rawComponents as $idx => $item) {
            $compId = (int)($item['component_product_id'] ?? $item['produk_id'] ?? 0);
            $qty = (float)($item['quantity'] ?? $item['qty'] ?? 0);
            $satuanId = !empty($item['satuan_id']) ? (int)$item['satuan_id'] : null;
            $satuanNama = trim((string)($item['satuan_nama'] ?? $item['satuan'] ?? ''));

            if ($compId <= 0 || $qty <= 0) {
                return ['valid' => false, 'message' => 'Baris komponen #' . ($idx + 1) . ' tidak valid (produk dan jumlah harus > 0).'];
            }
            if ($bundleProductId > 0 && $compId === (int)$bundleProductId) {
                return ['valid' => false, 'message' => 'Paket tidak boleh berisi dirinya sendiri.'];
            }
            if (isset($seen[$compId])) {
                return ['valid' => false, 'message' => 'Komposisi produk penyusun tidak boleh duplikat (gabungkan jumlah dalam 1 baris).'];
            }
            $seen[$compId] = true;

            $stmt = $conn->prepare("SELECT id, kode, nama, harga_beli, harga_jual, stok, satuan_default, is_active, is_bundle FROM produk WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $compId);
            $stmt->execute();
            $prod = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$prod) {
                return ['valid' => false, 'message' => "Produk penyusun ID {$compId} tidak ditemukan."];
            }
            if ((int)($prod['is_bundle'] ?? 0) === 1) {
                return ['valid' => false, 'message' => "Produk \"{$prod['nama']}\" adalah paket bundling. Bundling bertingkat/rekursif tidak diizinkan."];
            }
            if ((int)($prod['is_active'] ?? 0) !== 1) {
                return ['valid' => false, 'message' => "Produk penyusun \"{$prod['nama']}\" sedang nonaktif dan tidak dapat dimasukkan ke paket."];
            }
            if ((float)$prod['harga_beli'] <= 0 || (float)$prod['harga_jual'] <= 0) {
                return ['valid' => false, 'message' => "Produk penyusun \"{$prod['nama']}\" belum memiliki harga modal/jual yang valid (> 0)."];
            }

            // Resolve conversion & unit selling price cleanly
            $konversi = 1.0;
            $unitSellPrice = (float)$prod['harga_jual'];
            if ($satuanId || $satuanNama !== '') {
                $uSql = "SELECT s.id AS satuan_id, s.nama_satuan, COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif, ps.harga_jual AS ps_harga
                         FROM satuan s
                         LEFT JOIN produk_satuan ps ON ps.satuan_id = s.id AND ps.produk_id = ?
                         WHERE " . ($satuanId ? "s.id = ?" : "LOWER(s.nama_satuan) = LOWER(?)") . "
                         LIMIT 1";
                $uStmt = $conn->prepare($uSql);
                if ($uStmt) {
                    if ($satuanId) $uStmt->bind_param('ii', $compId, $satuanId);
                    else $uStmt->bind_param('is', $compId, $satuanNama);
                    $uStmt->execute();
                    $uRow = $uStmt->get_result()->fetch_assoc();
                    $uStmt->close();
                    if ($uRow) {
                        $satuanId = (int)$uRow['satuan_id'];
                        $satuanNama = $uRow['nama_satuan'];
                        $konversi = max(0.001, (float)$uRow['konversi_aktif']);
                        if ((float)($uRow['ps_harga'] ?? 0) > 0) {
                            $unitSellPrice = (float)$uRow['ps_harga'];
                        } else {
                            $unitSellPrice = (float)$prod['harga_jual'] * $konversi;
                        }
                    }
                }
            }
            if ($satuanNama === '') {
                $satuanNama = $prod['satuan_default'] ?: 'pcs';
            }

            $baseQty = $qty * $konversi;
            $lineModal = (float)$prod['harga_beli'] * $baseQty;
            $lineNormalSell = $unitSellPrice * $qty;

            $totalNormal += $lineNormalSell;
            $totalModal += $lineModal;

            $validated[] = [
                'component_product_id' => $compId,
                'component_nama' => $prod['nama'],
                'quantity' => $qty,
                'satuan_id' => $satuanId,
                'satuan_nama' => $satuanNama,
                'konversi' => $konversi,
                'base_qty' => $baseQty,
                'harga_beli_base' => (float)$prod['harga_beli'],
                'harga_jual_unit' => $unitSellPrice,
                'line_modal' => $lineModal,
                'line_normal' => $lineNormalSell,
            ];
        }

        return [
            'valid' => true,
            'components' => $validated,
            'total_normal' => round($totalNormal, 2),
            'total_modal' => round($totalModal, 2),
        ];
    }
}
