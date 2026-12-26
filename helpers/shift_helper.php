<?php
/**
 * Shift Kasir Helper
 * Mengelola status shift kasir, pembukaan shift, penghitungan kas, dan penutupan shift.
 */

require_once __DIR__ . '/schema_helper.php';
require_once __DIR__ . '/tenant_helper.php';
require_once __DIR__ . '/log_helper.php';

if (!function_exists('getActiveShift')) {
    function getActiveShift($conn, $user_id = null) {
        if (!$conn) return null;
        ensureMasterPosSchema($conn);

        if ($user_id === null) {
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        }
        if (!$user_id) return null;

        $tid = (int)getCurrentTenantId();
        $sid = (int)getCurrentStoreId();
        if ($tid <= 0 || $sid <= 0) return null;
        $stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE user_id = ? AND tenant_id = ? AND store_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("iii", $user_id, $tid, $sid);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = ($result && $result->num_rows > 0) ? $result->fetch_assoc() : null;
        $stmt->close();
        return $row;
    }
}

if (!function_exists('generateShiftNumber')) {
    function generateShiftNumber($conn) {
        ensureMasterPosSchema($conn);
        $tid = (int)getCurrentTenantId();
        $sid = (int)getCurrentStoreId();
        $date_prefix = 'SHF' . date('Ymd');
        $count = 0;
        if ($tid > 0 && $sid > 0) {
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM shift_kasir WHERE tenant_id = ? AND store_id = ? AND DATE(waktu_buka) = CURDATE()");
            if ($stmt) {
                $stmt->bind_param("ii", $tid, $sid);
                $stmt->execute();
                $res = $stmt->get_result();
                $count = ($res && $row = $res->fetch_assoc()) ? (int)$row['count'] : 0;
                $stmt->close();
            }
        }
        return $date_prefix . '-' . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('openShift')) {
    function openShift($conn, $user_id, $nama_kasir, $modal_awal, $catatan = '') {
        ensureMasterPosSchema($conn);

        $tid = (int)getCurrentTenantId();
        $sid = (int)getCurrentStoreId();
        if ($tid <= 0 || $sid <= 0) {
            return ['success' => false, 'message' => 'Konteks tenant atau toko aktif tidak valid.'];
        }

        // Validasi: 1 kasir tidak boleh memiliki 2 shift aktif bersamaan
        $existing = getActiveShift($conn, $user_id);
        if ($existing) {
            return [
                'success' => false,
                'message' => 'Anda masih memiliki shift aktif (' . $existing['shift_number'] . '). Tutup shift sebelumnya terlebih dahulu.'
            ];
        }

        $shift_number = generateShiftNumber($conn);
        $modal_awal = max(0, (float)$modal_awal);
        $catatan = trim((string)$catatan);

        $stmt = $conn->prepare("INSERT INTO shift_kasir 
            (tenant_id, store_id, shift_number, user_id, nama_kasir, waktu_buka, modal_awal, kas_seharusnya, status, catatan) 
            VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, 'open', ?)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Gagal menyiapkan query buka shift: ' . $conn->error];
        }

        $stmt->bind_param("iisisdds", $tid, $sid, $shift_number, $user_id, $nama_kasir, $modal_awal, $modal_awal, $catatan);
        if ($stmt->execute()) {
            $shift_id = $conn->insert_id;
            $stmt->close();

            // Log aktivitas
            logActivity($conn, $user_id, "Buka shift $shift_number dengan modal awal Rp " . number_format($modal_awal, 0, ',', '.'), 'shift_kasir', $shift_id);

            return [
                'success' => true,
                'message' => 'Shift berhasil dibuka.',
                'shift_id' => $shift_id,
                'shift_number' => $shift_number
            ];
        } else {
            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Gagal membuka shift: ' . $err];
        }
    }
}

if (!function_exists('calculateShiftSummary')) {
    function calculateShiftSummary($conn, $shift_id) {
        ensureMasterPosSchema($conn);
        $shift_id = (int)$shift_id;
        $tid = (int)getCurrentTenantId();
        $sid = (int)getCurrentStoreId();
        if ($shift_id <= 0 || $tid <= 0 || $sid <= 0) {
            return null;
        }
        $stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ?");
        $stmt->bind_param("iii", $shift_id, $tid, $sid);
        $stmt->execute();
        $shift = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$shift) {
            return null;
        }

        $modal_awal = (float)$shift['modal_awal'];

        // 1. Total Penjualan Tunai (scoped tenant & store)
        $total_cash_pure = 0.0;
        $stCash = $conn->prepare("SELECT COALESCE(SUM(total), 0) as total_cash FROM penjualan WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND metode_pembayaran = 'cash' AND COALESCE(status, 'completed') != 'cancelled'");
        if ($stCash) {
            $stCash->bind_param("iii", $shift_id, $tid, $sid);
            $stCash->execute();
            $r = $stCash->get_result()->fetch_assoc();
            $total_cash_pure = (float)($r['total_cash'] ?? 0);
            $stCash->close();
        }

        $total_split_cash = 0.0;
        $total_split_nontunai = 0.0;
        $stSplit = $conn->prepare("SELECT COALESCE(SUM(uang_tunai), 0) as total_split_cash, COALESCE(SUM(uang_non_tunai), 0) as total_split_nontunai FROM penjualan WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND metode_pembayaran = 'split' AND COALESCE(status, 'completed') != 'cancelled'");
        if ($stSplit) {
            $stSplit->bind_param("iii", $shift_id, $tid, $sid);
            $stSplit->execute();
            $r = $stSplit->get_result()->fetch_assoc();
            if ($r) {
                $total_split_cash = (float)$r['total_split_cash'];
                $total_split_nontunai = (float)$r['total_split_nontunai'];
            }
            $stSplit->close();
        }

        $total_penjualan_tunai = $total_cash_pure + $total_split_cash;

        // 2. Total Penjualan Non-Tunai (Transfer / Debit / QRIS)
        $total_nontunai_pure = 0.0;
        $stNt = $conn->prepare("SELECT COALESCE(SUM(total), 0) as total_nontunai FROM penjualan WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND metode_pembayaran IN ('transfer','debit','credit') AND COALESCE(status, 'completed') != 'cancelled'");
        if ($stNt) {
            $stNt->bind_param("iii", $shift_id, $tid, $sid);
            $stNt->execute();
            $r = $stNt->get_result()->fetch_assoc();
            $total_nontunai_pure = (float)($r['total_nontunai'] ?? 0);
            $stNt->close();
        }
        $total_penjualan_transfer = $total_nontunai_pure + $total_split_nontunai;

        // 3. Total Penjualan Piutang
        $total_penjualan_piutang = 0.0;
        $stPiu = $conn->prepare("SELECT COALESCE(SUM(total), 0) as total_piutang FROM penjualan WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND metode_pembayaran = 'piutang' AND COALESCE(status, 'completed') != 'cancelled'");
        if ($stPiu) {
            $stPiu->bind_param("iii", $shift_id, $tid, $sid);
            $stPiu->execute();
            $r = $stPiu->get_result()->fetch_assoc();
            $total_penjualan_piutang = (float)($r['total_piutang'] ?? 0);
            $stPiu->close();
        }

        // 4. Total Pengeluaran Tunai
        $total_pengeluaran_tunai = 0.0;
        $stExp = $conn->prepare("SELECT COALESCE(SUM(jumlah), 0) as total_exp FROM pengeluaran WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND (metode_pembayaran = 'cash' OR metode_pembayaran IS NULL)");
        if ($stExp) {
            $stExp->bind_param("iii", $shift_id, $tid, $sid);
            $stExp->execute();
            $r = $stExp->get_result()->fetch_assoc();
            $total_pengeluaran_tunai = (float)($r['total_exp'] ?? 0);
            $stExp->close();
        }

        // 5. Total Setoran Tunai
        $total_setoran_tunai = 0.0;
        $stSet = $conn->prepare("SELECT COALESCE(SUM(nominal), 0) as total_setoran FROM setoran_kas WHERE shift_id = ? AND tenant_id = ? AND store_id = ? AND status = 'confirmed'");
        if ($stSet) {
            $stSet->bind_param("iii", $shift_id, $tid, $sid);
            $stSet->execute();
            $r = $stSet->get_result()->fetch_assoc();
            $total_setoran_tunai = (float)($r['total_setoran'] ?? 0);
            $stSet->close();
        }

        // 6. Total Penerimaan Kas Lainnya
        $total_penerimaan_lain = (float)($shift['total_penerimaan_lain'] ?? 0);

        // Rumus Kas Seharusnya:
        // Modal Awal + Penjualan Tunai - Pengeluaran Tunai - Setoran Tunai + Penerimaan Lainnya
        $kas_seharusnya = $modal_awal + $total_penjualan_tunai - $total_pengeluaran_tunai - $total_setoran_tunai + $total_penerimaan_lain;

        return [
            'shift' => $shift,
            'modal_awal' => $modal_awal,
            'total_penjualan_tunai' => $total_penjualan_tunai,
            'total_penjualan_transfer' => $total_penjualan_transfer,
            'total_penjualan_piutang' => $total_penjualan_piutang,
            'total_pengeluaran_tunai' => $total_pengeluaran_tunai,
            'total_setoran_tunai' => $total_setoran_tunai,
            'total_penerimaan_lain' => $total_penerimaan_lain,
            'kas_seharusnya' => $kas_seharusnya
        ];
    }
}

if (!function_exists('closeShift')) {
    function closeShift($conn, $shift_id, $kas_aktual, $catatan = '') {
        $shift_id = (int)$shift_id;
        $tid = (int)getCurrentTenantId();
        $sid = (int)getCurrentStoreId();
        if ($shift_id <= 0 || $tid <= 0 || $sid <= 0) {
            return ['success' => false, 'message' => 'Konteks shift atau toko aktif tidak valid.'];
        }

        $conn->begin_transaction();
        try {
            // Lock shift row in active tenant & store
            $lk = $conn->prepare("SELECT id, status FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1 FOR UPDATE");
            $lk->bind_param("iii", $shift_id, $tid, $sid);
            $lk->execute();
            $lkRow = $lk->get_result()->fetch_assoc();
            $lk->close();
            if (!$lkRow) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Data shift tidak ditemukan pada toko aktif.'];
            }
            if ($lkRow['status'] === 'closed') {
                $conn->rollback();
                return ['success' => false, 'message' => 'Shift ini sudah ditutup sebelumnya.'];
            }

            $summary = calculateShiftSummary($conn, $shift_id);
            if (!$summary) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Data shift tidak ditemukan.'];
            }

            $kas_aktual = max(0, (float)$kas_aktual);
            $kas_seharusnya = (float)$summary['kas_seharusnya'];
            $selisih = $kas_aktual - $kas_seharusnya;
            $catatan = trim((string)$catatan);

            $stmt = $conn->prepare("UPDATE shift_kasir SET 
                waktu_tutup = NOW(),
                total_penjualan_tunai = ?,
                total_penjualan_transfer = ?,
                total_penjualan_piutang = ?,
                total_pengeluaran_tunai = ?,
                total_setoran_tunai = ?,
                kas_seharusnya = ?,
                kas_aktual = ?,
                selisih = ?,
                status = 'closed',
                catatan = IF(? != '', CONCAT(COALESCE(catatan, ''), ' | Tutup: ', ?), catatan)
                WHERE id = ? AND tenant_id = ? AND store_id = ?");

            if (!$stmt) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Gagal query tutup shift: ' . $conn->error];
            }

            $stmt->bind_param("ddddddddssiii", 
                $summary['total_penjualan_tunai'],
                $summary['total_penjualan_transfer'],
                $summary['total_penjualan_piutang'],
                $summary['total_pengeluaran_tunai'],
                $summary['total_setoran_tunai'],
                $kas_seharusnya,
                $kas_aktual,
                $selisih,
                $catatan,
                $catatan,
                $shift_id,
                $tid,
                $sid
            );

            if ($stmt->execute()) {
                $stmt->close();
                $conn->commit();
                $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
                logActivity($conn, $user_id, "Tutup shift #$shift_id: Kas seharusnya Rp " . number_format($kas_seharusnya,0,',','.') . ", Kas aktual Rp " . number_format($kas_aktual,0,',','.') . ", Selisih Rp " . number_format($selisih,0,',','.'), 'shift_kasir', $shift_id);

                return [
                    'success' => true,
                    'message' => 'Shift berhasil ditutup.',
                    'summary' => $summary,
                    'kas_aktual' => $kas_aktual,
                    'selisih' => $selisih
                ];
            } else {
                $err = $stmt->error;
                $stmt->close();
                $conn->rollback();
                return ['success' => false, 'message' => 'Gagal menyimpan tutup shift: ' . $err];
            }
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Gagal menyimpan tutup shift.'];
        }
    }
}

