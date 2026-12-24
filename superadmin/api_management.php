<?php
/**
 * Super Admin Management API (Manajemen Toko/Tenant & Manajemen Lisensi)
 * Hanya dapat diakses oleh Super Admin pada Online Edition.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/superadmin_schema_helper.php';
require_once dirname(__DIR__) . '/app/root-php/migrate_smart_pricing.php';

header('Content-Type: application/json; charset=utf-8');
$superAdminId = requireSuperAdmin(true);
ensureSuperAdminManagementSchema($conn);

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

function saRespond(bool $ok, string $message, array $data = [], int $code = 200): void {
    http_response_code($code);
    echo json_encode(array_merge(['success' => $ok, 'message' => $message], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(true);
}

try {
    switch ($action) {
        // =====================================================================
        // 1. DETAIL TENANT & CABANG
        // =====================================================================
        case 'get_tenant_detail':
            $tid = (int)($_GET['tenant_id'] ?? 0);
            if ($tid <= 0) saRespond(false, 'Tenant tidak valid.', [], 400);

            $st = $conn->prepare("SELECT * FROM tenants WHERE id = ? LIMIT 1");
            $st->bind_param("i", $tid);
            $st->execute();
            $tenant = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$tenant) saRespond(false, 'Tenant tidak ditemukan.', [], 404);

            $stores = [];
            $ss = $conn->prepare("SELECT * FROM stores WHERE tenant_id = ? ORDER BY is_pusat DESC, id ASC");
            $ss->bind_param("i", $tid);
            $ss->execute();
            $sRes = $ss->get_result();
            while ($sRow = $sRes->fetch_assoc()) {
                $sRow['operational'] = getStoreOperationalCounts($conn, $tid, (int)$sRow['id']);
                $stores[] = $sRow;
            }
            $ss->close();

            $users = [];
            $us = $conn->prepare("SELECT id, nama_pengguna, peran, default_store_id, is_active, dibuat_pada FROM pengguna WHERE tenant_id = ? ORDER BY id ASC");
            $us->bind_param("i", $tid);
            $us->execute();
            $uRes = $us->get_result();
            while ($uRow = $uRes->fetch_assoc()) {
                $users[] = $uRow;
            }
            $us->close();

            $summary = getTenantOperationalSummary($conn, $tid);

            saRespond(true, 'OK', [
                'tenant' => $tenant,
                'stores' => $stores,
                'users' => $users,
                'operational_summary' => $summary
            ]);
            break;

        // =====================================================================
        // 2. TAMBAH CABANG BARU PADA TENANT
        // =====================================================================
        case 'add_store':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $storeName = trim((string)($_POST['store_name'] ?? ''));
            $storeCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($_POST['store_code'] ?? ''))));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));

            if ($tid <= 0 || $storeName === '' || $storeCode === '') {
                saRespond(false, 'Tenant, nama toko, dan kode cabang wajib diisi.', [], 400);
            }

            $chkT = $conn->prepare("SELECT id FROM tenants WHERE id = ? LIMIT 1");
            $chkT->bind_param("i", $tid);
            $chkT->execute();
            if (!$chkT->get_result()->fetch_assoc()) {
                $chkT->close();
                saRespond(false, 'Tenant tidak ditemukan.', [], 404);
            }
            $chkT->close();

            $conn->begin_transaction();
            try {
                $insS = $conn->prepare("INSERT INTO stores (tenant_id, store_code, store_name, address, phone, is_pusat, is_active) VALUES (?, ?, ?, ?, ?, 0, 1)");
                $insS->bind_param("issss", $tid, $storeCode, $storeName, $address, $phone);
                if (!$insS->execute()) {
                    throw new RuntimeException('Kode cabang sudah digunakan atau gagal membuat toko.');
                }
                $newSid = (int)$conn->insert_id;
                $insS->close();

                $insP = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, alamat_toko, no_tlp_toko, footer_struk) VALUES (?, ?, ?, ?, ?, 'Terima Kasih Atas Kunjungannya')");
                $insP->bind_param("iisss", $tid, $newSid, $storeName, $address, $phone);
                $insP->execute();
                $insP->close();

                ensureDefaultCustomerLevelsForStore($conn, $tid, $newSid);
                $conn->commit();

                logPlatformAudit($conn, 'add_store', $tid, 'stores', (string)$newSid, ['store_code' => $storeCode, 'store_name' => $storeName]);
                saRespond(true, "Cabang '$storeName' ($storeCode) berhasil ditambahkan dengan master produk kosong.", ['store_id' => $newSid]);
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, $e->getMessage(), [], 400);
            }
            break;

        // =====================================================================
        // 3. AKTIFKAN / NONAKTIFKAN / ARSIPKAN / PULIHKAN / HAPUS CABANG (STORE)
        // =====================================================================
        case 'toggle_store_status':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $sid = (int)($_POST['store_id'] ?? 0);
            $newActive = ((int)($_POST['is_active'] ?? 0) === 1) ? 1 : 0;
            if ($tid <= 0 || $sid <= 0) saRespond(false, 'Parameter toko tidak valid.', [], 400);

            $st = $conn->prepare("UPDATE stores SET is_active = ? WHERE id = ? AND tenant_id = ?");
            $st->bind_param("iii", $newActive, $sid, $tid);
            $st->execute();
            $aff = $st->affected_rows;
            $st->close();
            if ($aff === 0) {
                // Pastikan store memang milik tenant
                $chk = $conn->prepare("SELECT id FROM stores WHERE id = ? AND tenant_id = ? LIMIT 1");
                $chk->bind_param("ii", $sid, $tid);
                $chk->execute();
                $exists = $chk->get_result()->fetch_assoc();
                $chk->close();
                if (!$exists) saRespond(false, 'Toko tidak ditemukan atau bukan milik tenant tersebut.', [], 404);
            }
            logPlatformAudit($conn, $newActive ? 'activate_store' : 'deactivate_store', $tid, 'stores', (string)$sid);
            saRespond(true, $newActive ? 'Toko berhasil diaktifkan kembali.' : 'Toko berhasil dinonaktifkan.');
            break;

        case 'archive_store':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $sid = (int)($_POST['store_id'] ?? 0);
            if ($tid <= 0 || $sid <= 0) saRespond(false, 'Parameter toko tidak valid.', [], 400);

            $st = $conn->prepare("UPDATE stores SET is_archived = 1, is_active = 0, archived_at = NOW() WHERE id = ? AND tenant_id = ?");
            $st->bind_param("ii", $sid, $tid);
            $st->execute();
            $st->close();
            logPlatformAudit($conn, 'archive_store', $tid, 'stores', (string)$sid);
            saRespond(true, 'Toko berhasil diarsipkan.');
            break;

        case 'restore_store':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $sid = (int)($_POST['store_id'] ?? 0);
            if ($tid <= 0 || $sid <= 0) saRespond(false, 'Parameter toko tidak valid.', [], 400);

            $st = $conn->prepare("UPDATE stores SET is_archived = 0, is_active = 1, archived_at = NULL WHERE id = ? AND tenant_id = ?");
            $st->bind_param("ii", $sid, $tid);
            $st->execute();
            $st->close();
            logPlatformAudit($conn, 'restore_store', $tid, 'stores', (string)$sid);
            saRespond(true, 'Toko berhasil dipulihkan dari arsip.');
            break;

        case 'delete_store_permanent':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $sid = (int)($_POST['store_id'] ?? 0);
            if ($tid <= 0 || $sid <= 0) saRespond(false, 'Parameter toko tidak valid.', [], 400);

            $chk = $conn->prepare("SELECT id, store_name, is_pusat FROM stores WHERE id = ? AND tenant_id = ? LIMIT 1");
            $chk->bind_param("ii", $sid, $tid);
            $chk->execute();
            $sRow = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$sRow) saRespond(false, 'Toko tidak ditemukan atau bukan milik tenant ini.', [], 404);

            $cntAll = $conn->prepare("SELECT COUNT(*) AS c FROM stores WHERE tenant_id = ?");
            $cntAll->bind_param("i", $tid);
            $cntAll->execute();
            $totalStores = (int)($cntAll->get_result()->fetch_assoc()['c'] ?? 0);
            $cntAll->close();
            if ($totalStores <= 1) {
                saRespond(false, 'Tidak dapat menghapus satu-satunya toko milik tenant. Gunakan nonaktifkan atau arsipkan toko/tenant.', [], 400);
            }

            $ops = getStoreOperationalCounts($conn, $tid, $sid);
            if ($ops['total'] > 0) {
                $nonZero = [];
                foreach ($ops['details'] as $d) {
                    if ($d['count'] > 0) $nonZero[] = "{$d['label']}: {$d['count']}";
                }
                saRespond(false, 'Penghapusan permanen ditolak karena toko masih memiliki data operasional/transaksi (' . implode(', ', $nonZero) . '). Silakan nonaktifkan atau arsipkan toko ini.', ['operational' => $ops], 409);
            }

            // Cek apakah ada pengguna yang default_store_id-nya mengarah ke toko ini
            $uChk = $conn->prepare("SELECT COUNT(*) AS c FROM pengguna WHERE tenant_id = ? AND (default_store_id = ? OR store_id = ?)");
            $uChk->bind_param("iii", $tid, $sid, $sid);
            $uChk->execute();
            $uCnt = (int)($uChk->get_result()->fetch_assoc()['c'] ?? 0);
            $uChk->close();
            if ($uCnt > 0) {
                saRespond(false, "Masih ada $uCnt akun pengguna yang terhubung ke cabang ini. Pindahkan default toko pengguna terlebih dahulu atau arsipkan toko.", [], 409);
            }

            $conn->begin_transaction();
            try {
                foreach (['level_pelanggan', 'pengaturan'] as $cleanTbl) {
                    $delC = $conn->prepare("DELETE FROM `$cleanTbl` WHERE tenant_id = ? AND store_id = ?");
                    $delC->bind_param("ii", $tid, $sid);
                    $delC->execute();
                    $delC->close();
                }
                $delS = $conn->prepare("DELETE FROM stores WHERE id = ? AND tenant_id = ?");
                $delS->bind_param("ii", $sid, $tid);
                $delS->execute();
                $delS->close();
                $conn->commit();

                logPlatformAudit($conn, 'delete_store_permanent', $tid, 'stores', (string)$sid, ['store_name' => $sRow['store_name']]);
                saRespond(true, "Cabang '{$sRow['store_name']}' berhasil dihapus permanen. Tenant dan cabang lainnya tetap utuh.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal menghapus toko: ' . $e->getMessage(), [], 500);
            }
            break;

        // =====================================================================
        // 4. ARSIP / PULIHKAN / HAPUS TENANT
        // =====================================================================
        case 'archive_tenant':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            if ($tid <= 0) saRespond(false, 'Tenant tidak valid.', [], 400);
            $conn->begin_transaction();
            try {
                $st = $conn->prepare("UPDATE tenants SET is_archived = 1, status = 'suspended', archived_at = NOW(), session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
                $st->bind_param("i", $tid);
                $st->execute();
                $st->close();
                $conn->commit();
                logPlatformAudit($conn, 'archive_tenant', $tid, 'tenants', (string)$tid);
                saRespond(true, "Tenant #$tid berhasil diarsipkan dan seluruh sesi penggunanya dibatalkan.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal mengarsipkan tenant: ' . $e->getMessage(), [], 500);
            }
            break;

        case 'restore_tenant':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            if ($tid <= 0) saRespond(false, 'Tenant tidak valid.', [], 400);
            $conn->begin_transaction();
            try {
                $st = $conn->prepare("UPDATE tenants SET is_archived = 0, status = 'active', archived_at = NULL, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
                $st->bind_param("i", $tid);
                $st->execute();
                $st->close();
                $conn->commit();
                logPlatformAudit($conn, 'restore_tenant', $tid, 'tenants', (string)$tid);
                saRespond(true, "Tenant #$tid berhasil dipulihkan dari arsip. Pengguna harus login ulang.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal memulihkan tenant: ' . $e->getMessage(), [], 500);
            }
            break;

        case 'delete_tenant_permanent':
            $tid = (int)($_POST['tenant_id'] ?? 0);
            $confirm = trim((string)($_POST['confirm_text'] ?? ''));
            if ($tid <= 0) saRespond(false, 'Tenant tidak valid.', [], 400);
            if ($confirm !== 'HAPUS TOKO') saRespond(false, 'Ketik konfirmasi HAPUS TOKO dengan benar.', [], 400);

            $chk = $conn->prepare("SELECT id, business_name FROM tenants WHERE id = ? LIMIT 1");
            $chk->bind_param("i", $tid);
            $chk->execute();
            $tRow = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$tRow) saRespond(false, 'Tenant tidak ditemukan.', [], 404);

            $ops = getTenantOperationalSummary($conn, $tid);
            if ($ops['total'] > 0) {
                $nonZero = [];
                foreach ($ops['details'] as $d) {
                    if ($d['count'] > 0) $nonZero[] = "{$d['label']}: {$d['count']}";
                }
                saRespond(false, 'Penghapusan permanen ditolak karena tenant masih memiliki transaksi/data operasional (' . implode(', ', $nonZero) . '). Gunakan Nonaktifkan atau Arsipkan.', ['operational' => $ops], 409);
            }

            $conn->begin_transaction();
            try {
                // Catat audit sebelum data tenant dihapus agar jejak audit tetap tersimpan
                logPlatformAudit($conn, 'delete_tenant_permanent', null, 'tenants', (string)$tid, ['business_name' => $tRow['business_name']]);

                foreach (['level_pelanggan', 'pengaturan', 'user_menu_access', 'pengguna', 'tenant_features'] as $tbl) {
                    if (!saTableExists($conn, $tbl)) continue;
                    $del = $conn->prepare("DELETE FROM `$tbl` WHERE tenant_id = ?");
                    $del->bind_param("i", $tid);
                    $del->execute();
                    $del->close();
                }
                // Hapus role_permissions sebelum roles
                $conn->query("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.tenant_id = " . $tid);
                $delR = $conn->prepare("DELETE FROM roles WHERE tenant_id = ?");
                $delR->bind_param("i", $tid);
                $delR->execute();
                $delR->close();

                $delS = $conn->prepare("DELETE FROM stores WHERE tenant_id = ?");
                $delS->bind_param("i", $tid);
                $delS->execute();
                $delS->close();

                $delT = $conn->prepare("DELETE FROM tenants WHERE id = ?");
                $delT->bind_param("i", $tid);
                $delT->execute();
                $delT->close();

                $conn->commit();
                logPlatformAudit($conn, 'delete_tenant_permanent', null, 'tenants', (string)$tid, ['business_name' => $tRow['business_name']]);
                saRespond(true, "Tenant '{$tRow['business_name']}' (tanpa data operasional) berhasil dihapus permanen.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal menghapus tenant: ' . $e->getMessage(), [], 500);
            }
            break;

        // =====================================================================
        // 5. MANAJEMEN LISENSI (LIST/FILTER/PAGINATE, CABUT, ARSIP, PULIH, HAPUS)
        // =====================================================================
        case 'list_licenses':
            $q = trim((string)($_GET['q'] ?? ''));
            $status = trim((string)($_GET['status'] ?? ''));
            $mode = trim((string)($_GET['mode'] ?? ''));
            $planId = (int)($_GET['plan_id'] ?? 0);
            $tenantId = (int)($_GET['tenant_id'] ?? 0);
            $showArchived = ((int)($_GET['archived'] ?? 0) === 1) ? 1 : 0;
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = (int)($_GET['per_page'] ?? 15);
            if (!in_array($perPage, [10, 15, 25, 50], true)) $perPage = 15;
            $offset = ($page - 1) * $perPage;

            $where = ['COALESCE(l.is_archived, 0) = ?'];
            $types = 'i';
            $args = [$showArchived];

            if ($q !== '') {
                $like = '%' . $q . '%';
                $where[] = '(l.license_key LIKE ? OR t.business_name LIKE ? OR t.tenant_code LIKE ?)';
                $types .= 'sss';
                $args[] = $like;
                $args[] = $like;
                $args[] = $like;
            }
            if ($status !== '' && in_array($status, ['active', 'grace', 'expired', 'revoked', 'suspended'], true)) {
                $where[] = 'l.status = ?';
                $types .= 's';
                $args[] = $status;
            }
            if ($mode !== '' && in_array($mode, ['online', 'offline'], true)) {
                $where[] = 'l.deployment_type = ?';
                $types .= 's';
                $args[] = $mode;
            }
            if ($planId > 0) {
                $where[] = 'l.plan_id = ?';
                $types .= 'i';
                $args[] = $planId;
            }
            if ($tenantId > 0) {
                $where[] = 'l.tenant_id = ?';
                $types .= 'i';
                $args[] = $tenantId;
            }

            $whereSql = 'WHERE ' . implode(' AND ', $where);
            $cntSql = "SELECT COUNT(*) AS cnt FROM licenses l JOIN tenants t ON t.id = l.tenant_id $whereSql";
            $cStmt = $conn->prepare($cntSql);
            $cStmt->bind_param($types, ...$args);
            $cStmt->execute();
            $total = (int)($cStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $cStmt->close();

            $sql = "SELECT l.id, l.license_uid, l.tenant_id, l.license_key, l.deployment_type, l.license_type, l.plan_id,
                           l.max_devices, l.max_stores, l.starts_at, l.expires_at, l.grace_days, l.status, l.is_archived,
                           l.archived_at, l.created_at, t.business_name, t.tenant_code, p.name AS plan_name,
                           (SELECT COALESCE(SUM(sp.amount), 0) FROM subscription_payments sp WHERE sp.license_id = l.id AND sp.payment_status = 'paid') AS paid_amount
                    FROM licenses l
                    JOIN tenants t ON t.id = l.tenant_id
                    LEFT JOIN plans p ON p.id = l.plan_id
                    $whereSql
                    ORDER BY l.id DESC
                    LIMIT ? OFFSET ?";
            $lStmt = $conn->prepare($sql);
            $qTypes = $types . 'ii';
            $qArgs = array_merge($args, [$perPage, $offset]);
            $lStmt->bind_param($qTypes, ...$qArgs);
            $lStmt->execute();
            $rows = $lStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $lStmt->close();

            saRespond(true, 'OK', [
                'items' => $rows,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, (int)ceil($total / $perPage))
            ]);
            break;

        case 'revoke_license':
            $lid = (int)($_POST['license_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? 'Dicabut oleh Super Admin'));
            if ($lid <= 0) saRespond(false, 'ID lisensi tidak valid.', [], 400);

            $st = $conn->prepare("SELECT id, tenant_id, license_uid, license_key FROM licenses WHERE id = ? LIMIT 1");
            $st->bind_param("i", $lid);
            $st->execute();
            $lic = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$lic) saRespond(false, 'Lisensi tidak ditemukan.', [], 404);

            $conn->begin_transaction();
            try {
                $upd = $conn->prepare("UPDATE licenses SET status = 'revoked' WHERE id = ?");
                $upd->bind_param("i", $lid);
                $upd->execute();
                $upd->close();

                blocklistLicenseRecord($conn, (string)$lic['license_uid'], (string)$lic['license_key'], (int)$lic['tenant_id'], $reason, $superAdminId);
                $conn->commit();

                logPlatformAudit($conn, 'revoke_license', (int)$lic['tenant_id'], 'licenses', (string)$lid, ['license_key' => $lic['license_key'], 'reason' => $reason]);
                saRespond(true, "Lisensi {$lic['license_key']} berhasil dicabut dan dimasukkan ke daftar blokir.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal mencabut lisensi: ' . $e->getMessage(), [], 500);
            }
            break;

        case 'archive_license':
            $lid = (int)($_POST['license_id'] ?? 0);
            if ($lid <= 0) saRespond(false, 'ID lisensi tidak valid.', [], 400);

            $st = $conn->prepare("SELECT id, tenant_id, license_key, status FROM licenses WHERE id = ? LIMIT 1");
            $st->bind_param("i", $lid);
            $st->execute();
            $lic = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$lic) saRespond(false, 'Lisensi tidak ditemukan.', [], 404);
            if (!in_array($lic['status'], ['revoked', 'expired'], true)) {
                saRespond(false, 'Hanya lisensi berstatus Dicabut (revoked) atau Kedaluwarsa (expired) yang dapat diarsipkan.', [], 400);
            }

            $upd = $conn->prepare("UPDATE licenses SET is_archived = 1, archived_at = NOW(), archived_by = ? WHERE id = ?");
            $upd->bind_param("ii", $superAdminId, $lid);
            $upd->execute();
            $upd->close();
            logPlatformAudit($conn, 'archive_license', (int)$lic['tenant_id'], 'licenses', (string)$lid, ['license_key' => $lic['license_key']]);
            saRespond(true, "Lisensi {$lic['license_key']} berhasil diarsipkan.");
            break;

        case 'restore_license':
            $lid = (int)($_POST['license_id'] ?? 0);
            if ($lid <= 0) saRespond(false, 'ID lisensi tidak valid.', [], 400);

            $st = $conn->prepare("SELECT id, tenant_id, license_key, status FROM licenses WHERE id = ? LIMIT 1");
            $st->bind_param("i", $lid);
            $st->execute();
            $lic = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$lic) saRespond(false, 'Lisensi tidak ditemukan.', [], 404);

            $upd = $conn->prepare("UPDATE licenses SET is_archived = 0, archived_at = NULL, archived_by = NULL WHERE id = ?");
            $upd->bind_param("i", $lid);
            $upd->execute();
            $upd->close();
            logPlatformAudit($conn, 'restore_license', (int)$lic['tenant_id'], 'licenses', (string)$lid, ['license_key' => $lic['license_key'], 'status' => $lic['status']]);
            saRespond(true, "Lisensi {$lic['license_key']} dipulihkan ke daftar utama (status tetap: {$lic['status']}).");
            break;

        case 'delete_license_permanent':
            $lid = (int)($_POST['license_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            $confirmText = trim((string)($_POST['confirm_text'] ?? ''));
            $confirmActive = ((string)($_POST['confirm_active'] ?? '') === '1');

            if ($lid <= 0) saRespond(false, 'ID lisensi tidak valid.', [], 400);
            if ($reason === '') saRespond(false, 'Alasan penghapusan wajib diisi untuk audit.', [], 400);
            if ($confirmText !== 'HAPUS LISENSI') saRespond(false, 'Konfirmasi tidak sesuai. Ketik HAPUS LISENSI.', [], 400);

            $st = $conn->prepare("SELECT id, tenant_id, license_uid, license_key, license_type, status FROM licenses WHERE id = ? LIMIT 1");
            $st->bind_param("i", $lid);
            $st->execute();
            $lic = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$lic) saRespond(false, 'Lisensi tidak ditemukan.', [], 404);

            if (in_array($lic['status'], ['active', 'grace'], true) && !$confirmActive) {
                saRespond(false, 'Lisensi masih AKTIF. Diperlukan konfirmasi berlapis untuk menghapus lisensi aktif.', ['require_active_confirm' => true], 400);
            }

            $conn->begin_transaction();
            try {
                // 1. Blokir UID & Key secara permanen agar file .poslic lama tidak pernah bisa diaktifkan ulang
                blocklistLicenseRecord($conn, (string)$lic['license_uid'], (string)$lic['license_key'], (int)$lic['tenant_id'], 'DELETED: ' . $reason, $superAdminId);

                // 2. Lepas referensi license_id di subscription_payments jika ada (tidak menghapus catatan pembayaran!)
                if (saTableExists($conn, 'subscription_payments')) {
                    $upPay = $conn->prepare("UPDATE subscription_payments SET license_id = NULL WHERE license_id = ?");
                    if ($upPay) {
                        $upPay->bind_param("i", $lid);
                        $upPay->execute();
                        $upPay->close();
                    }
                }

                // 3. Hapus license_activations perangkat terkait lisensi ini
                if (saTableExists($conn, 'license_activations')) {
                    $delAct = $conn->prepare("DELETE FROM license_activations WHERE license_id = ?");
                    $delAct->bind_param("i", $lid);
                    $delAct->execute();
                    $delAct->close();
                }

                // 4. Hapus record lisensi (tenant, toko, pengguna, & transaksi TIDAK disentuh)
                $delLic = $conn->prepare("DELETE FROM licenses WHERE id = ?");
                $delLic->bind_param("i", $lid);
                $delLic->execute();
                $delLic->close();

                $conn->commit();
                logPlatformAudit($conn, 'delete_license_permanent', (int)$lic['tenant_id'], 'licenses', (string)$lid, [
                    'license_key' => $lic['license_key'],
                    'license_uid' => $lic['license_uid'],
                    'previous_status' => $lic['status'],
                    'reason' => $reason
                ]);
                saRespond(true, "Lisensi {$lic['license_key']} dihapus permanen & diblokir dari aktivasi ulang. Data toko & transaksi tetap utuh.");
            } catch (Throwable $e) {
                $conn->rollback();
                saRespond(false, 'Gagal menghapus lisensi: ' . $e->getMessage(), [], 500);
            }
            break;

        default:
            saRespond(false, 'Action tidak dikenali.', [], 400);
    }
} catch (Throwable $e) {
    saRespond(false, 'Server error: ' . $e->getMessage(), [], 500);
}
