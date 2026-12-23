<?php
/**
 * Shift Kasir Helper
 * Mengelola status shift kasir, pembukaan shift, penghitungan kas, dan penutupan shift.
 */

require_once __DIR__ . '/schema_helper.php';
require_once __DIR__ . '/log_helper.php';

if (!function_exists('getActiveShift')) {
    function getActiveShift($conn, $user_id = null) {
        if (!$conn) return null;
        ensureMasterPosSchema($conn);

        if ($user_id === null) {
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
        }
        if (!$user_id) return null;

        $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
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
        $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
        $date_prefix = 'SHF' . date('Ymd');
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM shift_kasir WHERE tenant_id = ? AND store_id = ? AND DATE(waktu_buka) = CURDATE()");
        $count = 0;
        if ($stmt) {
            $stmt->bind_param("ii", $tid, $sid);
            $stmt->execute();
            $res = $stmt->get_result();
            $count = ($res && $row = $res->fetch_assoc()) ? (int)$row['count'] : 0;
            $stmt->close();
        }
        return $date_prefix . '-' . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('openShift')) {
    function openShift($conn, $user_id, $nama_kasir, $modal_awal, $catatan = '') {
        ensureMasterPosSchema($conn);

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

        $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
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
            logActivity($conn, $user_id, 'Buka Shift', "Buka shift $shift_number dengan modal awal Rp " . number_format($modal_awal, 0, ',', '.'));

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
        $tid = function_exists('getCurrentTenantId') ? getCurrentTenantId() : 1;
        $sid = function_exists('getCurrentStoreId') ? getCurrentStoreId() : 1;
        $stmt = $conn->prepare("SELECT * FROM shift_kasir WHERE id = ? AND tenant_id = ? AND store_id = ?");
        $stmt->bind_param("iii", $shift_id, $tid, $sid);
        $stmt->execute();
        $shift = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$shift) {
            return null;
        }

        $modal_awal = (float)$shift['modal_awal'];

        // 1. Total Penjualan Tunai
        // a. Metode cash murni (total transaksi)
        $q_cash = "SELECT COALESCE(SUM(total), 0) as total_cash FROM penjualan WHERE shift_id = $shift_id AND metode_pembayaran = 'cash'";
        $res_cash = $conn->query($q_cash);
        $total_cash_pure = ($res_cash && $r = $res_cash->fetch_assoc()) ? (float)$r['total_cash'] : 0;

        // b. Split payment tunai
        $q_split = "SELECT COALESCE(SUM(uang_tunai), 0) as total_split_cash, COALESCE(SUM(uang_non_tunai), 0) as total_split_nontunai FROM penjualan WHERE shift_id = $shift_id AND metode_pembayaran = 'split'";
        $res_split = $conn->query($q_split);
        $total_split_cash = 0;
        $total_split_nontunai = 0;
        if ($res_split && $r = $res_split->fetch_assoc()) {
            $total_split_cash = (float)$r['total_split_cash'];
            $total_split_nontunai = (float)$r['total_split_nontunai'];
        }

        $total_penjualan_tunai = $total_cash_pure + $total_split_cash;

        // 2. Total Penjualan Non-Tunai (Transfer / Debit / QRIS)
        $q_nontunai = "SELECT COALESCE(SUM(total), 0) as total_nontunai FROM penjualan WHERE shift_id = $shift_id AND metode_pembayaran IN ('transfer','debit','credit')";
        $res_nontunai = $conn->query($q_nontunai);
        $total_nontunai_pure = ($res_nontunai && $r = $res_nontunai->fetch_assoc()) ? (float)$r['total_nontunai'] : 0;
        $total_penjualan_transfer = $total_nontunai_pure + $total_split_nontunai;

        // 3. Total Penjualan Piutang
        $q_piutang = "SELECT COALESCE(SUM(total), 0) as total_piutang FROM penjualan WHERE shift_id = $shift_id AND metode_pembayaran = 'piutang'";
        $res_piutang = $conn->query($q_piutang);
        $total_penjualan_piutang = ($res_piutang && $r = $res_piutang->fetch_assoc()) ? (float)$r['total_piutang'] : 0;

        // 4. Total Pengeluaran Tunai
        $q_exp = "SELECT COALESCE(SUM(jumlah), 0) as total_exp FROM pengeluaran WHERE shift_id = $shift_id AND (metode_pembayaran = 'cash' OR metode_pembayaran IS NULL)";
        $res_exp = $conn->query($q_exp);
        $total_pengeluaran_tunai = ($res_exp && $r = $res_exp->fetch_assoc()) ? (float)$r['total_exp'] : 0;

        // 5. Total Setoran Tunai
        $q_setor = "SELECT COALESCE(SUM(nominal), 0) as total_setoran FROM setoran_kas WHERE shift_id = $shift_id AND status = 'confirmed'";
        $res_setor = $conn->query($q_setor);
        $total_setoran_tunai = ($res_setor && $r = $res_setor->fetch_assoc()) ? (float)$r['total_setoran'] : 0;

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
        $summary = calculateShiftSummary($conn, $shift_id);
        if (!$summary) {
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
            WHERE id = ?");

        if (!$stmt) {
            return ['success' => false, 'message' => 'Gagal query tutup shift: ' . $conn->error];
        }

        $stmt->bind_param("ddddddddsii", 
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
            $shift_id
        );

        if ($stmt->execute()) {
            $stmt->close();
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
            logActivity($conn, $user_id, 'Tutup Shift', "Tutup shift #$shift_id: Kas seharusnya Rp " . number_format($kas_seharusnya,0,',','.') . ", Kas aktual Rp " . number_format($kas_aktual,0,',','.') . ", Selisih Rp " . number_format($selisih,0,',','.'));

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
            return ['success' => false, 'message' => 'Gagal menyimpan tutup shift: ' . $err];
        }
    }
}

