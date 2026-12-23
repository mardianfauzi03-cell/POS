<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/stock_mutation_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/expiry_helper.php';

ensureCancelTransactionSchema($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$auth = verifyAdminForCancellation($conn);
if (!$auth['ok']) {
    http_response_code($auth['code']);
    echo json_encode(['success' => false, 'message' => $auth['message']]);
    exit;
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$nomorStruk = trim((string)($raw['nomor_struk'] ?? ''));
$reason = trim((string)($raw['cancel_reason'] ?? ''));

if ($nomorStruk === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nomor struk wajib diisi.']);
    exit;
}
if (mb_strlen($reason, 'UTF-8') < 3) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Alasan pembatalan wajib diisi minimal 3 karakter.']);
    exit;
}

$adminId = $auth['user_id'];
$adminName = $auth['display_name'];
$tenantId = requireValidTenantContext(true);
$storeId = max(1, getCurrentStoreId());
$reversalNotes = [];

$conn->begin_transaction();
try {
    // 1. Lock sale rows (scoped to tenant & store)
    $sStmt = $conn->prepare("SELECT * FROM penjualan WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
    $sStmt->bind_param('sii', $nomorStruk, $tenantId, $storeId);
    $sStmt->execute();
    $saleRows = $sStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $sStmt->close();

    if (empty($saleRows)) {
        throw new Exception('Transaksi penjualan #' . $nomorStruk . ' tidak ditemukan.');
    }
    foreach ($saleRows as $sr) {
        if (strtolower((string)($sr['status'] ?? 'completed')) === 'cancelled') {
            throw new Exception('Transaksi #' . $nomorStruk . ' sudah dibatalkan sebelumnya.');
        }
    }

    // Block only if an active or approved retur exists (stock already altered by retur)
    $rChk = $conn->prepare("SELECT COUNT(*) AS c FROM retur_penjualan WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ? AND status IN ('pending','approved')");
    if ($rChk) {
        $rChk->bind_param('sii', $nomorStruk, $tenantId, $storeId);
        $rChk->execute();
        $rc = (int)($rChk->get_result()->fetch_assoc()['c'] ?? 0);
        $rChk->close();
        if ($rc > 0) {
            throw new Exception('Transaksi ini sudah memiliki retur penjualan (' . $rc . ' data). Tolak/hapus retur terlebih dahulu sebelum membatalkan transaksi.');
        }
    }

    $head = $saleRows[0];
    $payMethod = strtolower((string)($head['metode_pembayaran'] ?? 'cash'));
    $shiftId = !empty($head['shift_id']) ? (int)$head['shift_id'] : 0;
    $custName = trim((string)($head['nama_pelanggan'] ?? 'Umum'));
    $totalPoinDidapat = (int)($head['poin_didapat'] ?? 0);
    $ongkir = (float)($head['biaya_ongkir'] ?? 0);
    $sumLines = 0.0;
    foreach ($saleRows as $sr) {
        $sumLines += (float)($sr['total'] ?? 0);
    }
    $grandTotal = round($sumLines + $ongkir, 2);

    // 2. Lock transaksi_detail & reverse product / bundle stocks
    $tdStmt = $conn->prepare("SELECT * FROM transaksi_detail WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
    $tdStmt->bind_param('sii', $nomorStruk, $tenantId, $storeId);
    $tdStmt->execute();
    $tdRows = $tdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tdStmt->close();

    $restoredStockCount = 0;
    foreach ($tdRows as $td) {
        $tdId = (int)$td['id'];
        $prodId = (int)($td['produk_id'] ?? 0);
        $isBundle = ((int)($td['is_bundle'] ?? 0) === 1);

        if ($isBundle) {
            $bsdStmt = $conn->prepare("SELECT * FROM bundle_sales_detail WHERE transaksi_detail_id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
            if ($bsdStmt) {
                $bsdStmt->bind_param('iii', $tdId, $tenantId, $storeId);
                $bsdStmt->execute();
                $compRows = $bsdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $bsdStmt->close();
                foreach ($compRows as $comp) {
                    $cProdId = (int)$comp['component_product_id'];
                    $qtyRestore = (int)round((float)($comp['qty_sold_base'] ?? 0));
                    if ($qtyRestore > 0 && $cProdId > 0) {
                        $up = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                        $up->bind_param('iiii', $qtyRestore, $cProdId, $tenantId, $storeId);
                        $up->execute();
                        $up->close();

                        restoreProductExpiryFefo($conn, $cProdId, $qtyRestore);

                        $sRes = $conn->query("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = " . $cProdId . " AND tenant_id = " . (int)$tenantId . " AND store_id = " . (int)$storeId)->fetch_assoc();
                        logStockMutation(
                            $conn,
                            $cProdId,
                            'penyesuaian_stok',
                            $nomorStruk,
                            (float)$qtyRestore,
                            0,
                            (float)($sRes['stok'] ?? 0),
                            $sRes['sat'] ?? 'pcs',
                            "Pembatalan Penjualan Bundling {$nomorStruk}: {$reason}",
                            $adminId,
                            $adminName
                        );
                        $restoredStockCount++;
                    }
                }
            }
        } elseif ($prodId > 0) {
            $konv = max(0.001, (float)($td['berat_kg_satuan'] ?? 1));
            $qtyRestore = (int)round((float)$td['jumlah'] * $konv);
            if ($qtyRestore > 0) {
                $up = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                $up->bind_param('iiii', $qtyRestore, $prodId, $tenantId, $storeId);
                $up->execute();
                $up->close();

                restoreProductExpiryFefo($conn, $prodId, $qtyRestore);

                $sRes = $conn->query("SELECT stok, COALESCE(satuan_default,'pcs') AS sat FROM produk WHERE id = " . $prodId . " AND tenant_id = " . (int)$tenantId . " AND store_id = " . (int)$storeId)->fetch_assoc();
                logStockMutation(
                    $conn,
                    $prodId,
                    'penyesuaian_stok',
                    $nomorStruk,
                    (float)$qtyRestore,
                    0,
                    (float)($sRes['stok'] ?? 0),
                    (string)($td['satuan_digunakan'] ?? ($sRes['sat'] ?? 'pcs')),
                    "Pembatalan Penjualan {$nomorStruk}: {$reason}",
                    $adminId,
                    $adminName
                );
                $restoredStockCount++;
            }
        }
    }
    $reversalNotes[] = "Stok dipulihkan ({$restoredStockCount} entri)";

    // 3. Reverse piutang & pembayaran_piutang (allowed by Admin even if paid > 0)
    $piuStmt = $conn->prepare("SELECT * FROM piutang WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
    if ($piuStmt) {
        $piuStmt->bind_param('sii', $nomorStruk, $tenantId, $storeId);
        $piuStmt->execute();
        $piuRow = $piuStmt->get_result()->fetch_assoc();
        $piuStmt->close();
        if ($piuRow) {
            $piuId = (int)$piuRow['id'];
            $paidBefore = (float)($piuRow['jumlah_dibayar'] ?? 0);
            if ((float)$piuRow['total_jumlah'] > 0) {
                $grandTotal = (float)$piuRow['total_jumlah'];
            }
            $delPay = $conn->prepare("DELETE FROM pembayaran_piutang WHERE piutang_id = ? AND tenant_id = ? AND store_id = ?");
            if ($delPay) {
                $delPay->bind_param('iii', $piuId, $tenantId, $storeId);
                $delPay->execute();
                $delPay->close();
            }
            $noteAppend = "\n[DIBATALKAN " . date('d/m/Y H:i') . " oleh {$adminName}: {$reason}" . ($paidBefore > 0 ? " | Cicilan dibatalkan: Rp " . number_format($paidBefore, 0, ',', '.') : '') . "]";
            $upPiu = $conn->prepare("UPDATE piutang SET status = 'cancelled', jumlah_dibayar = 0, sisa_jumlah = 0, catatan = CONCAT(COALESCE(catatan,''), ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
            if ($upPiu) {
                $upPiu->bind_param('siii', $noteAppend, $piuId, $tenantId, $storeId);
                $upPiu->execute();
                $upPiu->close();
            }
            $reversalNotes[] = "Piutang #{$piuRow['nomor_faktur']} dibatalkan" . ($paidBefore > 0 ? " (cicilan Rp " . number_format($paidBefore, 0, ',', '.') . " disesuaikan)" : "");
        }
    }

    // 4. Reverse shift_kasir (works cleanly even on closed shift per Admin policy)
    if ($shiftId > 0) {
        $shStmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ? FOR UPDATE");
        if ($shStmt) {
            $shStmt->bind_param('iii', $shiftId, $tenantId, $storeId);
            $shStmt->execute();
            $sh = $shStmt->get_result()->fetch_assoc();
            $shStmt->close();
            if ($sh) {
                $adjCash = 0.0;
                $adjTransfer = 0.0;
                $adjPiutang = 0.0;
                $adjKasSeharusnya = 0.0;
                if ($payMethod === 'cash') {
                    $adjCash = $grandTotal;
                    $adjKasSeharusnya = $grandTotal;
                } elseif ($payMethod === 'split') {
                    $adjCash = (float)($head['uang_tunai'] ?? 0);
                    $adjTransfer = (float)($head['uang_non_tunai'] ?? 0);
                    $adjKasSeharusnya = $adjCash;
                } elseif ($payMethod === 'piutang') {
                    $adjPiutang = $grandTotal;
                } else {
                    $adjTransfer = $grandTotal;
                }

                $newTunai = max(0.0, (float)$sh['total_penjualan_tunai'] - $adjCash);
                $newTrans = max(0.0, (float)$sh['total_penjualan_transfer'] - $adjTransfer);
                $newPiut = max(0.0, (float)$sh['total_penjualan_piutang'] - $adjPiutang);
                $newKas = max(0.0, (float)$sh['kas_seharusnya'] - $adjKasSeharusnya);
                $newSelisih = ((string)$sh['status'] === 'closed') ? ((float)$sh['kas_aktual'] - $newKas) : (float)($sh['selisih'] ?? 0);
                $shiftNote = "\n[Penyesuaian Batal #{$nomorStruk} oleh {$adminName}: -Rp " . number_format($grandTotal, 0, ',', '.') . "]";

                $upSh = $conn->prepare("UPDATE shift_kasir SET total_penjualan_tunai = ?, total_penjualan_transfer = ?, total_penjualan_piutang = ?, kas_seharusnya = ?, selisih = ?, catatan = CONCAT(COALESCE(catatan,''), ?) WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if ($upSh) {
                    $upSh->bind_param('dddddsiii', $newTunai, $newTrans, $newPiut, $newKas, $newSelisih, $shiftNote, $shiftId, $tenantId, $storeId);
                    $upSh->execute();
                    $upSh->close();
                }
                $reversalNotes[] = "Shift #{$sh['shift_number']} (" . strtoupper($sh['status']) . ") disesuaikan";
            }
        }
    }

    // 5. Reverse pelanggan total_pembelian / total_transaksi / poin
    if ($custName !== '' && strcasecmp($custName, 'Umum') !== 0 && strcasecmp($custName, 'Pelanggan Umum') !== 0) {
        $pelStmt = $conn->prepare("SELECT id, poin, total_pembelian, total_transaksi FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1 FOR UPDATE");
        if ($pelStmt) {
            $pelStmt->bind_param('iis', $tenantId, $storeId, $custName);
            $pelStmt->execute();
            $pel = $pelStmt->get_result()->fetch_assoc();
            $pelStmt->close();
            if ($pel) {
                $newPoin = max(0, (int)($pel['poin'] ?? 0) - $totalPoinDidapat);
                $newBelanja = max(0.0, (float)($pel['total_pembelian'] ?? 0) - $grandTotal);
                $newTrx = max(0, (int)($pel['total_transaksi'] ?? 0) - 1);
                $upPel = $conn->prepare("UPDATE pelanggan SET poin = ?, total_pembelian = ?, total_transaksi = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if ($upPel) {
                    $upPel->bind_param('idiiii', $newPoin, $newBelanja, $newTrx, $pel['id'], $tenantId, $storeId);
                    $upPel->execute();
                    $upPel->close();
                }
                $reversalNotes[] = "Statistik & poin pelanggan {$custName} disesuaikan";
            }
        }
    }

    // 6. Mark penjualan rows as cancelled (never delete)
    $upPj = $conn->prepare("UPDATE penjualan SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancelled_by_name = ?, cancel_reason = ? WHERE nomor_struk = ? AND tenant_id = ? AND store_id = ?");
    $upPj->bind_param('isssii', $adminId, $adminName, $reason, $nomorStruk, $tenantId, $storeId);
    if (!$upPj->execute()) {
        throw new Exception('Gagal memperbarui status pembatalan penjualan: ' . $upPj->error);
    }
    $upPj->close();

    // 7. Record cancellation audit & log_aktivitas
    $summaryStr = implode(' | ', $reversalNotes);
    recordTransactionCancellation($conn, 'penjualan', $nomorStruk, $grandTotal, $reason, $adminId, $adminName, $summaryStr);

    $conn->commit();

    if (function_exists('logActivity')) {
        logActivity($conn, $adminId, "BATAL PENJUALAN #{$nomorStruk} (Rp " . number_format($grandTotal, 0, ',', '.') . ") — Alasan: {$reason} | {$summaryStr}", 'penjualan', (int)$head['id']);
    }

    echo json_encode([
        'success' => true,
        'message' => "Transaksi #{$nomorStruk} berhasil dibatalkan. {$summaryStr}",
        'nomor_struk' => $nomorStruk,
        'status' => 'cancelled',
        'reversal_summary' => $summaryStr
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
