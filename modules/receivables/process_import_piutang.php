<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Sesi login tidak sah.']);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';

enforceMenuAccess($conn, 'receivables');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(true);
$storeId = (int)getCurrentStoreId();
if ($storeId <= 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Konteks toko aktif tidak valid.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? '';
$rows_json = $_POST['rows'] ?? '[]';
$rows = json_decode($rows_json, true);

if (!is_array($rows) || empty($rows)) {
    echo json_encode(['success' => false, 'message' => 'Tidak ada baris data piutang yang dikirim untuk diimpor.']);
    exit;
}

$imported = 0;
$updated = 0;
$skipped = 0;
$user_id = $_SESSION['user_id'] ?? null;
$today = date('Ymd');

// Counter untuk generate nomor faktur PIUYYYYMMDDxxxx (scoped tenant & store)
$last_seq = 0;
$stFak = $conn->prepare("SELECT nomor_faktur FROM piutang WHERE tenant_id = ? AND store_id = ? AND nomor_faktur LIKE ? ORDER BY nomor_faktur DESC LIMIT 1");
if ($stFak) {
    $piuPfx = "PIU{$today}%";
    $stFak->bind_param('iis', $tenantId, $storeId, $piuPfx);
    $stFak->execute();
    $lf = $stFak->get_result()->fetch_assoc();
    if ($lf) {
        $last_seq = intval(substr($lf['nomor_faktur'], -4));
    }
    $stFak->close();
}

foreach ($rows as $row) {
    $nama_pelanggan = trim($row['nama_pelanggan'] ?? ($row['pelanggan'] ?? ($row['Pelanggan'] ?? ($row['Nama Pelanggan'] ?? ''))));
    $total_jumlah = floatval($row['total_jumlah'] ?? ($row['total'] ?? ($row['Total'] ?? ($row['Total Piutang'] ?? 0))));

    if (empty($nama_pelanggan) || $total_jumlah <= 0) {
        $skipped++;
        continue;
    }

    $nomor_faktur = trim($row['nomor_faktur'] ?? ($row['faktur'] ?? ($row['No Faktur'] ?? ($row['No. Faktur'] ?? ''))));
    $nomor_struk = trim($row['nomor_struk'] ?? ($row['struk'] ?? ($row['No Struk'] ?? ($row['No. Struk'] ?? ''))));
    $jumlah_dibayar = floatval($row['jumlah_dibayar'] ?? ($row['dibayar'] ?? ($row['Dibayar'] ?? 0)));
    $sisa_jumlah = max(0, $total_jumlah - $jumlah_dibayar);

    // Tanggal Jatuh Tempo
    $tempo_raw = trim($row['tanggal_jatuh_tempo'] ?? ($row['jatuh_tempo'] ?? ($row['Jatuh Tempo'] ?? '')));
    $tempo_date = date('Y-m-d', strtotime('+30 days'));
    if (!empty($tempo_raw)) {
        $parsed_time = strtotime(str_replace('/', '-', $tempo_raw));
        if ($parsed_time !== false) {
            $tempo_date = date('Y-m-d', $parsed_time);
        }
    }

    $catatan = trim($row['catatan'] ?? ($row['Catatan'] ?? ($row['keterangan'] ?? 'Import XLS')));

    // Tentukan Status
    if ($sisa_jumlah <= 0) {
        $status = 'paid';
    } elseif ($jumlah_dibayar > 0) {
        $status = 'partial';
    } elseif ($tempo_date < date('Y-m-d')) {
        $status = 'overdue';
    } else {
        $status = 'unpaid';
    }

    // 1. Dapatkan atau buat pelanggan dalam tenant & toko aktif
    $nama_esc = $conn->real_escape_string($nama_pelanggan);
    $pelanggan_id = null;
    $stPel = $conn->prepare("SELECT id FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
    if ($stPel) {
        $stPel->bind_param('iis', $tenantId, $storeId, $nama_pelanggan);
        $stPel->execute();
        $pr = $stPel->get_result()->fetch_assoc();
        if ($pr) $pelanggan_id = (int)$pr['id'];
        $stPel->close();
    }
    if (!$pelanggan_id) {
        // Buat pelanggan baru otomatis
        $res_code = $conn->query("SELECT kode FROM pelanggan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND kode LIKE 'PLG%' ORDER BY id DESC LIMIT 1");
        $c_seq = 1;
        if ($res_code && $rc = $res_code->fetch_assoc()) {
            if (preg_match('/PLG(\d{4})/', $rc['kode'], $m)) {
                $c_seq = intval($m[1]) + 1;
            }
        }
        $new_plg_code = 'PLG' . str_pad($c_seq, 4, '0', STR_PAD_LEFT);
        $conn->query("INSERT INTO pelanggan (tenant_id, store_id, kode, nama, aktif) VALUES ({$tenantId}, {$storeId}, '$new_plg_code', '$nama_esc', 1)");
        $pelanggan_id = $conn->insert_id;
    }

    // 2. Tentukan nomor faktur unik
    if (empty($nomor_faktur)) {
        $last_seq++;
        $nomor_faktur = "PIU{$today}" . str_pad($last_seq, 4, '0', STR_PAD_LEFT);
    }

    $faktur_esc = $conn->real_escape_string($nomor_faktur);
    $struk_esc = !empty($nomor_struk) ? "'" . $conn->real_escape_string($nomor_struk) . "'" : "NULL";
    $catatan_esc = !empty($catatan) ? "'" . $conn->real_escape_string($catatan) . "'" : "NULL";
    $user_id_val = $user_id ? intval($user_id) : "NULL";

    // Cek apakah nomor faktur sudah ada di toko aktif
    $check_faktur = $conn->query("SELECT id FROM piutang WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND nomor_faktur = '$faktur_esc' LIMIT 1");
    if ($check_faktur && $check_faktur->num_rows > 0) {
        // Update data piutang yang sudah ada
        $exist_id = $check_faktur->fetch_assoc()['id'];
        $upd_sql = "UPDATE piutang SET 
                    pelanggan_id = $pelanggan_id,
                    nomor_struk = $struk_esc,
                    total_jumlah = $total_jumlah,
                    jumlah_dibayar = $jumlah_dibayar,
                    sisa_jumlah = $sisa_jumlah,
                    tanggal_jatuh_tempo = '$tempo_date',
                    status = '$status',
                    catatan = $catatan_esc
                    WHERE id = $exist_id AND tenant_id = {$tenantId} AND store_id = {$storeId}";
        $conn->query($upd_sql);
        $updated++;
    } else {
        // Insert piutang baru
        $ins_sql = "INSERT INTO piutang (
            tenant_id, store_id, nomor_faktur, pelanggan_id, nomor_struk, total_jumlah, jumlah_dibayar, sisa_jumlah, tanggal_jatuh_tempo, status, catatan, dibuat_oleh
        ) VALUES (
            {$tenantId}, {$storeId}, '$faktur_esc', $pelanggan_id, $struk_esc, $total_jumlah, $jumlah_dibayar, $sisa_jumlah, '$tempo_date', '$status', $catatan_esc, $user_id_val
        )";
        if ($conn->query($ins_sql)) {
            $imported++;
        } else {
            $skipped++;
        }
    }
}

if ($user_id) {
    logActivity($conn, $user_id, "Import piutang dari Excel: $imported baru, $updated diperbarui, $skipped dilewati", "piutang");
}

echo json_encode([
    'success' => true,
    'imported' => $imported,
    'updated' => $updated,
    'skipped' => $skipped,
    'total' => count($rows),
    'message' => "Proses import piutang selesai! Ditambahkan: $imported, Diperbarui: $updated, Dilewati: $skipped."
]);
