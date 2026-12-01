<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/bundle_helper.php';

ensureTaxBundlePrintSchema($conn);
$globalTax = getGlobalTaxSettings($conn);

$has_active_column = false;
$active_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
if ($active_col && $active_col->num_rows > 0) {
    $has_active_column = true;
}

$has_kategori_column = false;
$kat_col = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
if ($kat_col && $kat_col->num_rows > 0) {
    $has_kategori_column = true;
}

if ($has_kategori_column) {
    $query = "SELECT p.id, p.kode, p.kode_bar, p.nama, p.harga_jual, p.harga_beli, p.stok, p.satuan_default, p.kategori_id,
                     p.pajak_penjualan_mode, p.pajak_penjualan_persen,
                     COALESCE(p.is_bundle, 0) AS is_bundle, p.bundle_harga_normal, p.bundle_diskon_nominal, p.bundle_diskon_persen,
                     p.bundle_tgl_mulai, p.bundle_tgl_berakhir, p.bundle_foto,
                     k.pajak_penjualan_mode AS cat_pajak_mode, k.pajak_penjualan_persen AS cat_pajak_persen,
                     COALESCE(k.nama, 'Lainnya') as kategori_nama 
              FROM produk p 
              LEFT JOIN kategori k ON p.kategori_id = k.id";
    if ($has_active_column) {
        $query .= " WHERE p.is_active = 1";
    }
    $query .= " ORDER BY COALESCE(p.is_bundle, 0) DESC, p.nama ASC";
} else {
    $query = "SELECT id, kode, kode_bar, nama, harga_jual, harga_beli, stok, satuan_default, 0 as kategori_id,
                     pajak_penjualan_mode, pajak_penjualan_persen,
                     COALESCE(is_bundle, 0) AS is_bundle, bundle_harga_normal, bundle_diskon_nominal, bundle_diskon_persen,
                     bundle_tgl_mulai, bundle_tgl_berakhir, bundle_foto,
                     'inherit' AS cat_pajak_mode, NULL AS cat_pajak_persen,
                     'Semua' as kategori_nama FROM produk";
    if ($has_active_column) {
        $query .= " WHERE is_active = 1";
    }
    $query .= " ORDER BY COALESCE(is_bundle, 0) DESC, nama ASC";
}
$result = $conn->query($query);

// Pre-fetch all bundle_components in a single query
$bundle_comp_map = [];
$bcRes = @$conn->query("
    SELECT bc.*, cp.nama AS component_nama, cp.kode AS component_kode, cp.stok AS component_stok,
           cp.satuan_default AS component_satuan_default, cp.is_active AS component_is_active, cp.is_bundle AS component_is_bundle
    FROM bundle_components bc
    JOIN produk cp ON cp.id = bc.component_product_id
    ORDER BY bc.bundle_product_id ASC, bc.id ASC
");
if ($bcRes && $bcRes->num_rows > 0) {
    while ($bc = $bcRes->fetch_assoc()) {
        $bid = (int)$bc['bundle_product_id'];
        if (!isset($bundle_comp_map[$bid])) $bundle_comp_map[$bid] = [];
        $bundle_comp_map[$bid][] = $bc;
    }
}

// Pre-fetch all satuan in a single fast query
$satuan_map = [];
$check_table = $conn->query("SHOW TABLES LIKE 'produk_satuan'");
if ($check_table && $check_table->num_rows > 0) {
    $satuan_all_query = "SELECT ps.produk_id, ps.id as ps_id, s.id as satuan_id, s.nama_satuan, 
                                COALESCE(ps.konversi_override, s.konversi) as konversi, 
                                ps.harga_jual as satuan_harga, ps.is_default
                         FROM produk_satuan ps
                         JOIN satuan s ON ps.satuan_id = s.id
                         ORDER BY ps.produk_id ASC, COALESCE(ps.konversi_override, s.konversi) ASC";
    $satuan_all_result = $conn->query($satuan_all_query);
    if ($satuan_all_result && $satuan_all_result->num_rows > 0) {
        while ($s_row = $satuan_all_result->fetch_assoc()) {
            $pid = (int)$s_row['produk_id'];
            if (!isset($satuan_map[$pid])) {
                $satuan_map[$pid] = [];
            }
            $satuan_map[$pid][] = $s_row;
        }
    }
}

// Pre-fetch all active smart pricing tiers in a single fast query
$tier_map = [];
$check_hb = $conn->query("SHOW TABLES LIKE 'harga_bertingkat'");
if ($check_hb && $check_hb->num_rows > 0) {
    $tier_query = "SELECT hb.id, hb.produk_id, hb.satuan_id, hb.level_id, hb.min_qty, hb.max_qty, hb.harga_satuan, hb.is_active,
                          lp.nama as nama_level, lp.kode as kode_level
                   FROM harga_bertingkat hb
                   JOIN level_pelanggan lp ON hb.level_id = lp.id
                   WHERE hb.is_active = 1 AND lp.is_active = 1
                   ORDER BY hb.produk_id ASC, hb.level_id ASC, hb.min_qty ASC";
    $tier_res = $conn->query($tier_query);
    if ($tier_res && $tier_res->num_rows > 0) {
        while ($t_row = $tier_res->fetch_assoc()) {
            $pid = (int)$t_row['produk_id'];
            if (!isset($tier_map[$pid])) {
                $tier_map[$pid] = [];
            }
            $tier_map[$pid][] = [
                'id' => (int)$t_row['id'],
                'satuan_id' => $t_row['satuan_id'] ? (int)$t_row['satuan_id'] : null,
                'level_id' => (int)$t_row['level_id'],
                'min_qty' => (int)$t_row['min_qty'],
                'max_qty' => $t_row['max_qty'] !== null ? (int)$t_row['max_qty'] : null,
                'harga_satuan' => (float)$t_row['harga_satuan'],
                'nama_level' => $t_row['nama_level'],
                'kode_level' => $t_row['kode_level'],
                'is_active' => (int)($t_row['is_active'] ?? 1)
            ];
        }
    }
}

$products = [];
if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $product_id = (int)$row['id'];
        $satuan_list = $satuan_map[$product_id] ?? [];
        $default_satuan = null;
        $default_by_name = null;
        $smallest_satuan = null;
        $preferred_satuan_name = trim($row['satuan_default'] ?? '');
        
        foreach ($satuan_list as $satuan_row) {
            if (!$smallest_satuan) {
                $smallest_satuan = $satuan_row;
            }
            if ($preferred_satuan_name !== '' && strcasecmp($satuan_row['nama_satuan'], $preferred_satuan_name) === 0) {
                $default_by_name = $satuan_row;
            }
            if ($satuan_row['is_default']) {
                $default_satuan = $satuan_row;
            }
        }
        
        // If there's no satuan defined, add a default one
        if (empty($satuan_list)) {
            $fallback_satuan_name = $preferred_satuan_name !== '' ? $preferred_satuan_name : '';
            $satuan_list = array(array(
                'ps_id' => null,
                'satuan_id' => null,
                'nama_satuan' => $fallback_satuan_name,
                'konversi' => 1,
                'satuan_harga' => $row['harga_jual'],
                'is_default' => true
            ));
            $default_satuan = $satuan_list[0];
            $smallest_satuan = $satuan_list[0];
        }
        
        $is_bundle = ((int)($row['is_bundle'] ?? 0) === 1);
        if ($is_bundle) {
            if (!isBundlePromoActiveNow($row)) {
                continue;
            }
            $bComps = $bundle_comp_map[$product_id] ?? [];
            $row['stok'] = computeBundleAvailableStockFromComponents($bComps);
            $row['bundle_components'] = array_map(function ($c) {
                return [
                    'component_product_id' => (int)$c['component_product_id'],
                    'nama' => $c['component_nama'],
                    'kode' => $c['component_kode'],
                    'qty' => (float)$c['quantity'],
                    'satuan' => $c['satuan_nama'],
                    'konversi' => (float)$c['konversi'],
                    'stok_base' => (float)$c['component_stok'],
                    'satuan_default' => $c['component_satuan_default'] ?: 'pcs',
                ];
            }, $bComps);
        } else {
            $row['bundle_components'] = [];
        }

        $row['is_bundle'] = $is_bundle ? 1 : 0;
        $row['tax_policy'] = resolveProductSalesTaxPolicy($conn, $row, null, $globalTax);
        $row['satuan_list'] = $satuan_list;
        $row['default_satuan'] = $default_by_name ?? $default_satuan ?? $smallest_satuan;
        $row['smallest_satuan'] = $smallest_satuan;
        $row['tier_rules'] = $is_bundle ? [] : ($tier_map[$product_id] ?? []);
        $products[] = $row;
    }
}

header('Content-Type: application/json');
echo json_encode($products);
?>
