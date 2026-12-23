<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if (!isset($_SESSION['loggedin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../config/db.php';
require_once '../../../helpers/menu_access_helper.php';
require_once '../../../helpers/log_helper.php';
require_once '../../../helpers/stock_mutation_helper.php';
require_once '../../../helpers/feature_migration_helper.php';

ensureTaxBundlePrintSchema($conn);

try {
    enforceMenuAccess($conn, 'retur_penjualan');
} catch (Exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$alasan_retur = trim((string)($_POST['alasan_retur'] ?? ''));
$keterangan = trim((string)($_POST['keterangan'] ?? ''));
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
$username = $_SESSION['username'] ?? 'Kasir';
$selected_items = json_decode($_POST['selected_items'] ?? '[]', true);

if ($alasan_retur === '' || empty($selected_items) || !is_array($selected_items)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Semua field yang wajib harus diisi']);
    exit;
}

$success_count = 0;
$error_messages = [];

foreach ($selected_items as $item) {
    $penjualan_id = (int)($item['id'] ?? 0);
    $jumlah_retur = (int)($item['jumlah_retur'] ?? 0);
    $komponen_id = !empty($item['komponen_produk_id']) ? (int)$item['komponen_produk_id'] : 0;

    if ($penjualan_id <= 0 || $jumlah_retur <= 0) {
        $error_messages[] = 'Item tidak lengkap';
        continue;
    }

    try {
        $tenantId = requireValidTenantContext(true);
        $storeId = getCurrentStoreId();
        $conn->begin_transaction();

        // Lock penjualan row (scoped to active store)
        $stmt = $conn->prepare("SELECT p.id, p.nomor_struk, p.produk_id, p.jumlah, p.total, p.nama_pelanggan,
                                       p.satuan_digunakan, COALESCE(pd.nama, 'Produk') AS nama_produk,
                                       COALESCE(pd.is_bundle, 0) AS is_bundle, COALESCE(pd.satuan_default, 'pcs') AS satuan_default
                                FROM penjualan p
                                LEFT JOIN produk pd ON p.produk_id = pd.id
                                WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('iii', $penjualan_id, $tenantId, $storeId);
        $stmt->execute();
        $sale = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$sale) {
            throw new Exception('Transaksi tidak ditemukan untuk ID ' . $penjualan_id);
        }

        $is_bundle = ((int)$sale['is_bundle'] === 1);
        $retur_mode = $is_bundle ? ($komponen_id > 0 ? 'partial_component' : 'full_bundle') : 'regular';

        // Check existing pending/approved retur count
        $exStmt = $conn->prepare("SELECT COALESCE(SUM(jumlah_retur), 0) AS total_existing
                                  FROM retur_penjualan
                                  WHERE penjualan_id = ? AND tenant_id = ? AND store_id = ? AND status IN ('pending', 'approved')");
        $exStmt->bind_param('iii', $penjualan_id, $tenantId, $storeId);
        $exStmt->execute();
        $total_existing_retur = (int)($exStmt->get_result()->fetch_assoc()['total_existing'] ?? 0);
        $exStmt->close();

        if ($retur_mode !== 'partial_component') {
            if ($jumlah_retur > (int)$sale['jumlah'] || ($total_existing_retur + $jumlah_retur) > (int)$sale['jumlah']) {
                throw new Exception('Total retur melebihi jumlah penjualan asli (' . $sale['jumlah'] . ' ' . ($sale['satuan_digunakan'] ?: 'pcs') . '). Sudah diretur: ' . $total_existing_retur);
            }
        }

        $harga_satuan = ((float)$sale['jumlah'] > 0) ? ((float)$sale['total'] / (float)$sale['jumlah']) : (float)$sale['total'];
        $total_retur = round($jumlah_retur * $harga_satuan, 2);

        $today = date('Ymd');
        $cntRow = $conn->query("SELECT COUNT(*) AS cnt FROM retur_penjualan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND DATE(tanggal_retur) = CURDATE()")->fetch_assoc();
        $nomor_retur = 'RTP' . $today . str_pad(((int)($cntRow['cnt'] ?? 0)) + 1, 4, '0', STR_PAD_LEFT);

        // Determine unit conversion for regular items
        $konversi = 1.0;
        if (!$is_bundle) {
            $tdStmt = $conn->prepare("SELECT berat_kg_satuan FROM transaksi_detail WHERE nomor_struk = ? AND produk_id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if ($tdStmt) {
                $tdStmt->bind_param('siii', $sale['nomor_struk'], $sale['produk_id'], $tenantId, $storeId);
                $tdStmt->execute();
                $tdRow = $tdStmt->get_result()->fetch_assoc();
                $tdStmt->close();
                if ($tdRow && (float)($tdRow['berat_kg_satuan'] ?? 0) > 0) {
                    $konversi = (float)$tdRow['berat_kg_satuan'];
                }
            }
            if ($konversi <= 1.0 && !empty($sale['satuan_digunakan'])) {
                $sStmt = $conn->prepare("SELECT COALESCE(ps.konversi_override, s.konversi, 1) AS k
                                         FROM satuan s
                                         LEFT JOIN produk_satuan ps ON ps.satuan_id = s.id AND ps.produk_id = ? AND ps.tenant_id = s.tenant_id AND ps.store_id = s.store_id
                                         WHERE s.tenant_id = ? AND s.store_id = ? AND LOWER(s.nama_satuan) = LOWER(?) LIMIT 1");
                if ($sStmt) {
                    $sStmt->bind_param('iiis', $sale['produk_id'], $tenantId, $storeId, $sale['satuan_digunakan']);
                    $sStmt->execute();
                    $sRow = $sStmt->get_result()->fetch_assoc();
                    $sStmt->close();
                    if ($sRow && (float)$sRow['k'] > 0) {
                        $konversi = (float)$sRow['k'];
                    }
                }
            }
        }

        $insStmt = $conn->prepare("INSERT INTO retur_penjualan
            (tenant_id, store_id, nomor_retur, nomor_struk, tanggal_retur, penjualan_id, produk_id, nama_produk, jumlah_retur, satuan_digunakan,
             harga_satuan, total_retur, alasan_retur, keterangan, status, diinput_oleh, is_bundle, retur_mode, konversi_satuan, komponen_produk_id)
            VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?)");
        $satUsed = $sale['satuan_digunakan'] ?: $sale['satuan_default'];
        $kompDb = $komponen_id > 0 ? $komponen_id : null;
        $isBundleInt = $is_bundle ? 1 : 0;
        $insStmt->bind_param(
            'iissiisisddssiisdi',
            $tenantId,
            $storeId,
            $nomor_retur,
            $sale['nomor_struk'],
            $penjualan_id,
            $sale['produk_id'],
            $sale['nama_produk'],
            $jumlah_retur,
            $satUsed,
            $harga_satuan,
            $total_retur,
            $alasan_retur,
            $keterangan,
            $user_id,
            $isBundleInt,
            $retur_mode,
            $konversi,
            $kompDb
        );
        if (!$insStmt->execute()) {
            throw new Exception('Gagal menyimpan retur: ' . $insStmt->error);
        }
        $retur_id = (int)$conn->insert_id;
        $insStmt->close();

        if ($is_bundle) {
            // Kembalikan stok komponen bundling dari bundle_sales_detail (anti double return)
            $bsdSql = "SELECT * FROM bundle_sales_detail WHERE nomor_struk = ? AND bundle_product_id = ? AND tenant_id = ? AND store_id = ?"
                    . ($komponen_id > 0 ? " AND component_product_id = ?" : "")
                    . " FOR UPDATE";
            $bsdStmt = $conn->prepare($bsdSql);
            if ($komponen_id > 0) {
                $bsdStmt->bind_param('siiii', $sale['nomor_struk'], $sale['produk_id'], $tenantId, $storeId, $komponen_id);
            } else {
                $bsdStmt->bind_param('siii', $sale['nomor_struk'], $sale['produk_id'], $tenantId, $storeId);
            }
            $bsdStmt->execute();
            $bsdRows = $bsdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $bsdStmt->close();

            if (empty($bsdRows)) {
                throw new Exception('Detail komponen paket pada struk ' . $sale['nomor_struk'] . ' tidak ditemukan.');
            }

            $partialTotalAdjusted = 0.0;
            foreach ($bsdRows as $bRow) {
                $compId = (int)$bRow['component_product_id'];
                $soldBase = (float)$bRow['quantity_sold'];
                $alreadyRet = (float)$bRow['returned_qty'];
                $remainingAllowed = max(0.0, $soldBase - $alreadyRet);

                $perBundleBase = (float)$bRow['quantity_per_bundle'] * max(0.001, (float)$bRow['konversi']);
                $restoreQty = ($retur_mode === 'partial_component')
                    ? min($remainingAllowed, (float)$jumlah_retur * max(0.001, (float)$bRow['konversi']))
                    : ($perBundleBase * $jumlah_retur);

                if ($restoreQty <= 0 || ($restoreQty - $remainingAllowed) > 0.0001) {
                    throw new Exception("Jumlah retur melebihi sisa kuota retur komponen (tersisa {$remainingAllowed} unit dasar).");
                }

                // Update returned_qty on bundle_sales_detail
                $upBsd = $conn->prepare("UPDATE bundle_sales_detail SET returned_qty = returned_qty + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $upBsd->bind_param('diii', $restoreQty, $bRow['id'], $tenantId, $storeId);
                $upBsd->execute();
                $upBsd->close();

                // Restore component physical stock safely
                $addInt = (int)round($restoreQty);
                $upStk = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $upStk->bind_param('iiii', $addInt, $compId, $tenantId, $storeId);
                $upStk->execute();
                $upStk->close();

                $stkRes = $conn->prepare("SELECT stok, COALESCE(satuan_default, 'pcs') AS sat, nama FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $stkRes->bind_param('iii', $compId, $tenantId, $storeId);
                $stkRes->execute();
                $cProd = $stkRes->get_result()->fetch_assoc();
                $stkRes->close();

                logStockMutation(
                    $conn,
                    $compId,
                    'retur_bundling',
                    $nomor_retur,
                    $restoreQty,
                    0,
                    (float)($cProd['stok'] ?? 0),
                    $cProd['sat'] ?? 'pcs',
                    "Retur paket {$sale['nama_produk']} struk {$sale['nomor_struk']}",
                    $user_id,
                    $username
                );

                if ($retur_mode === 'partial_component') {
                    $partialTotalAdjusted += round(($jumlah_retur * (float)$bRow['harga_jual_snapshot']), 2);
                }
            }

            if ($retur_mode === 'partial_component' && $partialTotalAdjusted > 0) {
                $upRetAmt = $conn->prepare("UPDATE retur_penjualan SET total_retur = ?, harga_satuan = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $unitPartial = $partialTotalAdjusted / max(1, $jumlah_retur);
                $upRetAmt->bind_param('ddiii', $partialTotalAdjusted, $unitPartial, $retur_id, $tenantId, $storeId);
                $upRetAmt->execute();
                $upRetAmt->close();
                $total_retur = $partialTotalAdjusted;
            }
        } else {
            // Produk reguler dengan konversi satuan
            $restoreBase = (int)round($jumlah_retur * $konversi);
            $upStk = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $upStk->bind_param('iiii', $restoreBase, $sale['produk_id'], $tenantId, $storeId);
            $upStk->execute();
            $upStk->close();

            $resStk = $conn->prepare("SELECT stok, COALESCE(satuan_default, 'pcs') AS sat FROM produk WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $resStk->bind_param('iii', $sale['produk_id'], $tenantId, $storeId);
            $resStk->execute();
            $curStk = $resStk->get_result()->fetch_assoc();
            $resStk->close();

            logStockMutation(
                $conn,
                (int)$sale['produk_id'],
                'retur_penjualan',
                $nomor_retur,
                (float)$restoreBase,
                0,
                (float)($curStk['stok'] ?? 0),
                $curStk['sat'] ?? ($sale['satuan_digunakan'] ?: 'pcs'),
                "Retur penjualan struk: {$sale['nomor_struk']}",
                $user_id,
                $username
            );
        }

        if ($user_id) {
            logActivity($conn, $user_id, "Tambah retur penjualan - $nomor_retur untuk struk {$sale['nomor_struk']} (Rp " . number_format($total_retur, 0, ',', '.') . ")", "retur_penjualan", $retur_id);
        }

        $conn->commit();
        $success_count++;
    } catch (Throwable $e) {
        @$conn->rollback();
        $error_messages[] = $e->getMessage();
    }
}

if ($success_count > 0) {
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Retur berhasil ditambahkan (' . $success_count . ' item)' . (!empty($error_messages) ? '. Peringatan: ' . implode(', ', $error_messages) : ''),
        'count' => $success_count
    ]);
} else {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Gagal memproses retur: ' . implode(', ', $error_messages)
    ]);
}
