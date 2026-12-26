<?php
/**
 * Cryptographic License Verification & Activation Helper
 * Mendukung: Offline/Online x Subscription/Perpetual, Signed .poslic, Device Binding, & Anti-Rollback Jam.
 */

require_once __DIR__ . '/../config/edition.php';
require_once __DIR__ . '/../config/license_public_key.php';
require_once __DIR__ . '/tenant_helper.php';

if (!function_exists('getLocalInstallationUuid')) {
    function getLocalInstallationUuid(): string {
        $idFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '.install_id';
        if (is_file($idFile) && is_readable($idFile)) {
            $val = trim((string)file_get_contents($idFile));
            if ($val !== '') return $val;
        }
        $uuid = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
        @mkdir(dirname($idFile), 0755, true);
        @file_put_contents($idFile, $uuid);
        return $uuid;
    }
}

if (!function_exists('getDeviceFingerprint')) {
    function getDeviceFingerprint(): string {
        $uuid = getLocalInstallationUuid();
        $host = php_uname('n');
        $os = PHP_OS_FAMILY;
        return hash('sha256', $uuid . '|' . $host . '|' . $os);
    }
}

if (!function_exists('verifySignedLicensePayload')) {
    function verifySignedLicensePayload(string $payloadJson, string $signatureB64, ?string $publicKeyPem = null): bool {
        if ($payloadJson === '' || $signatureB64 === '') return false;
        $sig = base64_decode($signatureB64, true);
        if ($sig === false) return false;
        $pubPem = $publicKeyPem ?? (defined('POS_LICENSE_PUBLIC_KEY') ? POS_LICENSE_PUBLIC_KEY : '');
        if ($pubPem === '') return false;
        $pubKey = openssl_pkey_get_public($pubPem);
        if (!$pubKey) return false;
        return openssl_verify($payloadJson, $sig, $pubKey, OPENSSL_ALGO_SHA256) === 1;
    }
}

if (!function_exists('parseAndValidatePoslicFile')) {
    function parseAndValidatePoslicFile(string $rawContent, ?string $publicKeyPem = null, ?int $expectedTenantId = null): array {
        $outer = json_decode(trim($rawContent), true);
        if (!is_array($outer) || empty($outer['payload']) || empty($outer['signature'])) {
            return ['ok' => false, 'message' => 'Format file lisensi (.poslic) tidak valid.'];
        }
        $payloadStr = is_string($outer['payload']) ? $outer['payload'] : json_encode($outer['payload'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sigB64 = (string)$outer['signature'];

        if (!verifySignedLicensePayload($payloadStr, $sigB64, $publicKeyPem)) {
            return ['ok' => false, 'message' => 'Tanda tangan digital lisensi tidak valid atau file telah dimodifikasi.'];
        }

        $data = json_decode($payloadStr, true);
        if (!is_array($data) || empty($data['license_uid']) || empty($data['license_key']) || empty($data['license_type'])) {
            return ['ok' => false, 'message' => 'Isi payload lisensi tidak lengkap.'];
        }

        if ($expectedTenantId !== null && $expectedTenantId > 0) {
            if (isOnlineEdition() && (!isset($data['tenant_id']) || (int)$data['tenant_id'] <= 0)) {
                return ['ok' => false, 'message' => 'Lisensi Online wajib mencantumkan tenant_id yang valid.'];
            }
            if (isset($data['tenant_id']) && (int)$data['tenant_id'] > 0 && (int)$data['tenant_id'] !== $expectedTenantId) {
                return ['ok' => false, 'message' => 'Lisensi ini diterbitkan untuk pelanggan (tenant) lain.'];
            }
        }

        $licTypeRaw = strtolower(trim((string)($data['license_type'] ?? '')));
        if (!in_array($licTypeRaw, ['subscription', 'perpetual'], true)) {
            return ['ok' => false, 'message' => 'Jenis lisensi (.poslic) tidak valid.'];
        }

        $startsAtRaw = trim((string)($data['starts_at'] ?? ''));
        if ($startsAtRaw !== '' && strtotime($startsAtRaw) === false) {
            return ['ok' => false, 'message' => 'Format tanggal mulai lisensi tidak valid.'];
        }
        if ($licTypeRaw === 'subscription') {
            $expAtRaw = trim((string)($data['expires_at'] ?? ''));
            $expTsCheck = $expAtRaw !== '' ? strtotime($expAtRaw) : false;
            if ($expTsCheck === false) {
                return ['ok' => false, 'message' => 'Lisensi berlangganan wajib memiliki tanggal kedaluwarsa yang valid.'];
            }
            if ($startsAtRaw !== '' && $expTsCheck < strtotime($startsAtRaw)) {
                return ['ok' => false, 'message' => 'Tanggal kedaluwarsa lisensi tidak boleh lebih awal dari tanggal mulai.'];
            }
        }

        $depType = strtolower((string)($data['deployment_type'] ?? 'offline'));
        if (isOfflineEdition() && $depType !== 'offline') {
            return ['ok' => false, 'message' => 'Lisensi ini khusus untuk Online Edition dan tidak dapat dipakai pada Offline Edition.'];
        }
        if (isOnlineEdition() && $depType !== 'online') {
            return ['ok' => false, 'message' => 'Lisensi ini khusus untuk Offline Edition.'];
        }

        // Validasi Device Fingerprint jika dikunci ke perangkat tertentu (selain wildcard '*')
        $boundFp = trim((string)($data['device_fingerprint'] ?? '*'));
        $localFp = getDeviceFingerprint();
        if ($boundFp !== '' && $boundFp !== '*' && !hash_equals($boundFp, $localFp)) {
            return ['ok' => false, 'message' => 'Lisensi ini terikat pada perangkat lain (Device ID tidak cocok).'];
        }

        return [
            'ok' => true,
            'payload_raw' => $payloadStr,
            'signature' => $sigB64,
            'data' => $data
        ];
    }
}

if (!function_exists('activateLicenseForTenant')) {
    function activateLicenseForTenant(mysqli $conn, int $tenantId, string $rawPoslic): array {
        $parsed = parseAndValidatePoslicFile($rawPoslic, null, $tenantId);
        if (!$parsed['ok']) {
            return $parsed;
        }
        $d = $parsed['data'];
        $uid = (string)$d['license_uid'];
        $key = (string)$d['license_key'];
        $depType = strtolower((string)($d['deployment_type'] ?? 'offline'));
        $licType = strtolower((string)($d['license_type'] ?? 'subscription')) === 'perpetual' ? 'perpetual' : 'subscription';
        $planCode = strtolower((string)($d['plan_code'] ?? 'standard'));
        $maxDev = max(1, (int)($d['max_devices'] ?? 1));
        $maxStores = max(1, (int)($d['max_stores'] ?? 1));
        $startsAt = (string)($d['starts_at'] ?? date('Y-m-d'));
        $expiresAt = $licType === 'perpetual' ? null : (!empty($d['expires_at']) ? (string)$d['expires_at'] : null);
        $graceDays = max(0, (int)($d['grace_days'] ?? (defined('POS_LICENSE_GRACE_DAYS') ? POS_LICENSE_GRACE_DAYS : 7)));

        $planId = null;
        $stmtPlan = $conn->prepare("SELECT id FROM plans WHERE plan_code = ? LIMIT 1");
        if ($stmtPlan) {
            $stmtPlan->bind_param("s", $planCode);
            $stmtPlan->execute();
            $pr = $stmtPlan->get_result()->fetch_assoc();
            if ($pr) $planId = (int)$pr['id'];
            $stmtPlan->close();
        }

        $conn->begin_transaction();
        try {
            // Cek blocklist lisensi yang pernah dicabut / dihapus permanen (fail-closed jika query gagal)
            $blkTable = @$conn->query("SHOW TABLES LIKE 'revoked_license_blocklist'");
            if ($blkTable && $blkTable->num_rows > 0) {
                $blk = $conn->prepare("SELECT id FROM revoked_license_blocklist WHERE license_uid = ? OR license_key = ? LIMIT 1");
                if (!$blk || !$blk->bind_param("ss", $uid, $key) || !$blk->execute()) {
                    throw new RuntimeException('Gagal memverifikasi daftar blokir lisensi.');
                }
                $isBlocked = $blk->get_result()->fetch_assoc();
                $blk->close();
                if ($isBlocked) {
                    throw new RuntimeException('Lisensi ini telah dicabut atau dihapus permanen oleh Super Admin dan tidak dapat digunakan kembali.');
                }
            } elseif (isOnlineEdition()) {
                throw new RuntimeException('Tabel verifikasi pencabutan lisensi tidak tersedia.');
            }

            // Cek apakah license_uid sudah ada milik tenant ini (FOR UPDATE cegah race condition aktivasi bersamaan)
            $chk = $conn->prepare("SELECT id, status FROM licenses WHERE license_uid = ? AND tenant_id = ? LIMIT 1 FOR UPDATE");
            $chk->bind_param("si", $uid, $tenantId);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($existing) {
                $licId = (int)$existing['id'];
                if ($existing['status'] === 'revoked') {
                    throw new RuntimeException('Lisensi ini telah dicabut oleh Super Admin.');
                }
                $upd = $conn->prepare("UPDATE licenses SET tenant_id = ?, license_key = ?, deployment_type = ?, license_type = ?, plan_id = ?, max_devices = ?, max_stores = ?, starts_at = ?, expires_at = ?, grace_days = ?, status = 'active', signed_payload = ?, signature = ? WHERE id = ?");
                $upd->bind_param("isssiiississi", $tenantId, $key, $depType, $licType, $planId, $maxDev, $maxStores, $startsAt, $expiresAt, $graceDays, $parsed['payload_raw'], $parsed['signature'], $licId);
                $upd->execute();
                $upd->close();
            } else {
                $ins = $conn->prepare("INSERT INTO licenses (license_uid, tenant_id, license_key, deployment_type, license_type, plan_id, max_devices, max_stores, starts_at, expires_at, grace_days, status, signed_payload, signature) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)");
                $ins->bind_param("sisssiiississ", $uid, $tenantId, $key, $depType, $licType, $planId, $maxDev, $maxStores, $startsAt, $expiresAt, $graceDays, $parsed['payload_raw'], $parsed['signature']);
                $ins->execute();
                $licId = (int)$conn->insert_id;
                $ins->close();
            }

            // Catat / perbarui aktivasi perangkat dengan row lock & validasi batas perangkat
            $fp = getDeviceFingerprint();
            $devName = substr(php_uname('n'), 0, 150);
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
            $now = date('Y-m-d H:i:s');

            $chkDev = $conn->prepare("SELECT id, status FROM license_activations WHERE license_id = ? AND device_fingerprint = ? LIMIT 1 FOR UPDATE");
            $chkDev->bind_param("is", $licId, $fp);
            $chkDev->execute();
            $devRow = $chkDev->get_result()->fetch_assoc();
            $chkDev->close();

            if ($devRow && ($devRow['status'] ?? '') === 'active') {
                $updDev = $conn->prepare("UPDATE license_activations SET last_seen_at = GREATEST(last_seen_at, ?), ip_address = ? WHERE id = ?");
                $updDev->bind_param("ssi", $now, $ip, $devRow['id']);
                $updDev->execute();
                $updDev->close();
            } else {
                $cntQ = $conn->prepare("SELECT COUNT(*) AS cnt FROM license_activations WHERE license_id = ? AND status = 'active' FOR UPDATE");
                $cntQ->bind_param("i", $licId);
                $cntQ->execute();
                $activeDevices = (int)($cntQ->get_result()->fetch_assoc()['cnt'] ?? 0);
                $cntQ->close();
                if ($activeDevices >= $maxDev) {
                    throw new RuntimeException("Batas maksimal perangkat ($maxDev) untuk lisensi ini telah tercapai.");
                }
                if ($devRow) {
                    $updDev = $conn->prepare("UPDATE license_activations SET status = 'active', last_seen_at = GREATEST(last_seen_at, ?), ip_address = ? WHERE id = ?");
                    $updDev->bind_param("ssi", $now, $ip, $devRow['id']);
                    $updDev->execute();
                    $updDev->close();
                } else {
                    $insDev = $conn->prepare("INSERT INTO license_activations (license_id, device_fingerprint, device_name, ip_address, activated_at, last_seen_at, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                    $insDev->bind_param("isssss", $licId, $fp, $devName, $ip, $now, $now);
                    $insDev->execute();
                    $insDev->close();
                }
            }

            // Sinkronkan fitur dari signed payload jika ada
            if (!empty($d['features']) && is_array($d['features'])) {
                $delFeat = $conn->prepare("DELETE FROM tenant_features WHERE tenant_id = ?");
                $delFeat->bind_param("i", $tenantId);
                $delFeat->execute();
                $delFeat->close();

                $insFeat = $conn->prepare("INSERT INTO tenant_features (tenant_id, feature_key, is_enabled) VALUES (?, ?, ?)");
                foreach ($d['features'] as $fk => $enabled) {
                    $en = $enabled ? 1 : 0;
                    $fkStr = (string)$fk;
                    $insFeat->bind_param("isi", $tenantId, $fkStr, $en);
                    $insFeat->execute();
                }
                $insFeat->close();
            }

            $act = $existing ? 'renew_or_update' : 'activate';
            $hist = $conn->prepare("INSERT INTO license_history (license_id, tenant_id, action, old_status, new_status, notes) VALUES (?, ?, ?, ?, 'active', 'Aktivasi melalui file .poslic')");
            $oldSt = $existing['status'] ?? null;
            $hist->bind_param("iiss", $licId, $tenantId, $act, $oldSt);
            $hist->execute();
            $hist->close();

            $conn->commit();
            return ['ok' => true, 'message' => 'Lisensi berhasil diaktifkan.', 'license_id' => $licId];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('getCurrentLicenseStatus')) {
    function getCurrentLicenseStatus(mysqli $conn, ?int $tenantId = null): array {
        $tid = $tenantId !== null ? $tenantId : getCurrentTenantId();
        if ($tid <= 0) {
            return ['status' => 'unlicensed', 'writable' => false, 'message' => 'Konteks tenant tidak valid.'];
        }

        $stmt = @$conn->prepare("SELECT l.*, p.name AS plan_name, p.plan_code FROM licenses l LEFT JOIN plans p ON p.id = l.plan_id WHERE l.tenant_id = ? AND COALESCE(l.is_archived, 0) = 0 ORDER BY l.id DESC LIMIT 1");
        if (!$stmt) {
            return ['status' => 'error', 'writable' => false, 'message' => 'Gagal memverifikasi tabel lisensi.'];
        }
        $stmt->bind_param("i", $tid);
        $stmt->execute();
        $lic = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$lic) {
            return [
                'status' => 'unlicensed',
                'writable' => false,
                'message' => 'Lisensi belum diaktivasi. Aplikasi dalam Mode Baca Saja sampai lisensi valid diaktifkan.',
                'device_fingerprint' => getDeviceFingerprint()
            ];
        }

        if ((int)($lic['is_archived'] ?? 0) === 1 || $lic['status'] === 'revoked' || $lic['status'] === 'suspended') {
            return array_merge($lic, [
                'writable' => false,
                'message' => 'Lisensi berstatus ' . strtoupper((string)$lic['status']) . '. Aplikasi dalam mode baca saja.'
            ]);
        }

        // Cek blocklist pencabutan lisensi secara runtime
        $blkTableRt = @$conn->query("SHOW TABLES LIKE 'revoked_license_blocklist'");
        if ($blkTableRt && $blkTableRt->num_rows > 0) {
            $blkRt = $conn->prepare("SELECT id FROM revoked_license_blocklist WHERE license_uid = ? OR license_key = ? LIMIT 1");
            if (!$blkRt || !$blkRt->bind_param("ss", $lic['license_uid'], $lic['license_key']) || !$blkRt->execute()) {
                return array_merge($lic, [
                    'status' => 'error',
                    'writable' => false,
                    'message' => 'Gagal memverifikasi status blokir lisensi.'
                ]);
            }
            $isBlockedRt = $blkRt->get_result()->fetch_assoc();
            $blkRt->close();
            if ($isBlockedRt) {
                return array_merge($lic, [
                    'status' => 'revoked',
                    'writable' => false,
                    'message' => 'Lisensi ini telah dicabut dan masuk daftar blokir.'
                ]);
            }
        }

        // Re-verifikasi tanda tangan digital ECDSA-SHA256 pada runtime (cegah manipulasi DB)
        $rawPayload = (string)($lic['signed_payload'] ?? '');
        $rawSig = (string)($lic['signature'] ?? '');
        if ($rawPayload === '' || $rawSig === '' || !verifySignedLicensePayload($rawPayload, $rawSig)) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Tanda tangan digital lisensi tidak valid atau data lisensi telah dimanipulasi.'
            ]);
        }

        $signedData = json_decode($rawPayload, true);
        if (!is_array($signedData)) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Payload lisensi rusak.'
            ]);
        }

        if (isOnlineEdition() && (!isset($signedData['tenant_id']) || (int)$signedData['tenant_id'] <= 0)) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Payload lisensi Online tidak memiliki identitas tenant yang valid.'
            ]);
        }
        if (isset($signedData['tenant_id']) && (int)$signedData['tenant_id'] > 0 && (int)$signedData['tenant_id'] !== $tid) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Lisensi tidak sesuai dengan identitas tenant.'
            ]);
        }

        $depType = strtolower((string)($signedData['deployment_type'] ?? 'offline'));
        if ((isOfflineEdition() && $depType !== 'offline') || (isOnlineEdition() && $depType !== 'online')) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Mode deployment lisensi tidak sesuai dengan edisi aplikasi.'
            ]);
        }

        $boundFp = trim((string)($signedData['device_fingerprint'] ?? '*'));
        $fp = getDeviceFingerprint();
        if ($boundFp !== '' && $boundFp !== '*' && !hash_equals($boundFp, $fp)) {
            return array_merge($lic, [
                'status' => 'device_mismatch',
                'writable' => false,
                'message' => 'Identitas instalasi perangkat tidak cocok dengan lisensi.'
            ]);
        }

        // Anti-Rollback Jam & Validasi Aktivasi Perangkat Aktif saat ini
        $nowTs = time();
        $nowStr = date('Y-m-d H:i:s', $nowTs);
        $stmtAct = $conn->prepare("SELECT MAX(last_seen_at) AS max_seen FROM license_activations WHERE license_id = ?");
        if (!$stmtAct) {
            return array_merge($lic, [
                'status' => 'error',
                'writable' => false,
                'message' => 'Gagal memverifikasi riwayat aktivasi perangkat.'
            ]);
        }
        $stmtAct->bind_param("i", $lic['id']);
        $stmtAct->execute();
        $maxSeen = $stmtAct->get_result()->fetch_assoc()['max_seen'] ?? null;
        $stmtAct->close();
        if ($maxSeen) {
            $maxSeenTs = strtotime($maxSeen);
            if ($maxSeenTs !== false && $nowTs < ($maxSeenTs - 300)) {
                return array_merge($lic, [
                    'status' => 'clock_tampered',
                    'writable' => false,
                    'message' => 'Terdeteksi perubahan tanggal sistem mundur. Perbaiki jam server untuk melanjutkan transaksi.'
                ]);
            }
        }

        $stmtCurDev = $conn->prepare("SELECT id, status FROM license_activations WHERE license_id = ? AND device_fingerprint = ? LIMIT 1");
        if (!$stmtCurDev) {
            return array_merge($lic, [
                'status' => 'error',
                'writable' => false,
                'message' => 'Gagal memverifikasi status aktivasi perangkat.'
            ]);
        }
        $stmtCurDev->bind_param("is", $lic['id'], $fp);
        $stmtCurDev->execute();
        $curDevRow = $stmtCurDev->get_result()->fetch_assoc();
        $stmtCurDev->close();
        if (!$curDevRow || ($curDevRow['status'] ?? '') !== 'active') {
            return array_merge($lic, [
                'status' => 'device_not_activated',
                'writable' => false,
                'message' => 'Perangkat ini belum diaktivasi atau telah dinonaktifkan dari lisensi ini.'
            ]);
        }

        $updSeen = $conn->prepare("UPDATE license_activations SET last_seen_at = GREATEST(last_seen_at, ?) WHERE id = ? AND status = 'active'");
        if ($updSeen) {
            $updSeen->bind_param("si", $nowStr, $curDevRow['id']);
            $updSeen->execute();
            $updSeen->close();
        }

        // Gunakan nilai dari signed payload (bukan kolom DB yang bisa diubah)
        $licType = strtolower((string)($signedData['license_type'] ?? 'subscription')) === 'perpetual' ? 'perpetual' : 'subscription';
        $startsAtStr = (string)($signedData['starts_at'] ?? date('Y-m-d'));
        $expiresAtStr = $licType === 'perpetual' ? null : (!empty($signedData['expires_at']) ? (string)$signedData['expires_at'] : null);
        $graceDays = max(0, (int)($signedData['grace_days'] ?? 7));

        $today = strtotime(date('Y-m-d'));
        $startsTs = strtotime($startsAtStr);
        if ($startsTs !== false && $today < $startsTs) {
            return array_merge($lic, [
                'status' => 'not_started',
                'writable' => false,
                'message' => 'Masa aktif lisensi baru dimulai pada ' . $startsAtStr . '.'
            ]);
        }

        if ($licType === 'perpetual') {
            $offlineRemote = syncOfflineLicenseStatusIfOnline($conn, $lic);
            if ($offlineRemote === 'revoked' || $offlineRemote === 'suspended') {
                return array_merge($lic, [
                    'status' => $offlineRemote,
                    'writable' => false,
                    'message' => 'Lisensi berstatus ' . strtoupper($offlineRemote) . ' dari server pusat. Aplikasi dalam mode baca saja.'
                ]);
            }
            return array_merge($lic, [
                'license_type' => 'perpetual',
                'status' => 'active',
                'writable' => true,
                'days_remaining' => null,
                'message' => 'Lisensi Perpetual Aktif'
            ]);
        }

        // Subscription date evaluation (wajib memiliki tanggal kedaluwarsa valid)
        $expTs = $expiresAtStr ? strtotime($expiresAtStr) : false;
        if ($expTs === false) {
            return array_merge($lic, [
                'status' => 'tampered',
                'writable' => false,
                'message' => 'Tanggal kedaluwarsa lisensi berlangganan tidak valid.'
            ]);
        }
        $graceEndTs = strtotime('+' . $graceDays . ' days', $expTs);

        if ($today <= $expTs) {
            $offlineRemote = syncOfflineLicenseStatusIfOnline($conn, $lic);
            if ($offlineRemote === 'revoked' || $offlineRemote === 'suspended') {
                return array_merge($lic, [
                    'status' => $offlineRemote,
                    'writable' => false,
                    'message' => 'Lisensi berstatus ' . strtoupper($offlineRemote) . ' dari server pusat. Aplikasi dalam mode baca saja.'
                ]);
            }
            $daysLeft = (int)floor(($expTs - $today) / 86400);
            return array_merge($lic, [
                'license_type' => 'subscription',
                'expires_at' => $expiresAtStr,
                'status' => 'active',
                'writable' => true,
                'days_remaining' => $daysLeft,
                'message' => "Lisensi aktif ($daysLeft hari tersisa)"
            ]);
        }

        if ($today <= $graceEndTs) {
            $offlineRemote = syncOfflineLicenseStatusIfOnline($conn, $lic);
            if ($offlineRemote === 'revoked' || $offlineRemote === 'suspended') {
                return array_merge($lic, [
                    'status' => $offlineRemote,
                    'writable' => false,
                    'message' => 'Lisensi berstatus ' . strtoupper($offlineRemote) . ' dari server pusat. Aplikasi dalam mode baca saja.'
                ]);
            }
            $graceLeft = (int)floor(($graceEndTs - $today) / 86400);
            return array_merge($lic, [
                'license_type' => 'subscription',
                'expires_at' => $expiresAtStr,
                'status' => 'grace',
                'writable' => true,
                'days_remaining' => 0,
                'grace_days_left' => $graceLeft,
                'message' => "Masa tenggang aktif ($graceLeft hari tersisa). Segera perpanjang lisensi."
            ]);
        }

        return array_merge($lic, [
            'license_type' => 'subscription',
            'expires_at' => $expiresAtStr,
            'status' => 'expired',
            'writable' => false,
            'days_remaining' => 0,
            'message' => 'Masa langganan telah berakhir. Aplikasi berada dalam Mode Terbatas (Baca Saja).'
        ]);
    }
}

if (!function_exists('applySignedRemoteLicenseStatusResponse')) {
    /**
     * Memverifikasi respons status lisensi bertanda tangan digital dari server pusat
     * dan memperbarui status lokal jika lisensi dicabut / ditangguhkan.
     */
    function applySignedRemoteLicenseStatusResponse(mysqli $conn, array $lic, string $payloadJson, string $sigB64, ?string $publicKeyPem = null): ?string {
        if ($payloadJson === '' || $sigB64 === '' || !verifySignedLicensePayload($payloadJson, $sigB64, $publicKeyPem)) {
            return null;
        }
        $data = json_decode($payloadJson, true);
        if (!is_array($data)) {
            return null;
        }
        $uid = (string)($lic['license_uid'] ?? '');
        $key = (string)($lic['license_key'] ?? '');
        if (($data['license_uid'] ?? '') !== $uid || ($data['license_key'] ?? '') !== $key) {
            return null;
        }
        $ts = isset($data['ts']) ? (int)$data['ts'] : 0;
        if ($ts <= 0 || abs(time() - $ts) > 900) {
            return null;
        }

        $remoteStatus = strtolower(trim((string)($data['remote_status'] ?? '')));
        if (!in_array($remoteStatus, ['active', 'revoked', 'suspended'], true)) {
            return null;
        }

        $licId = (int)($lic['id'] ?? 0);
        $tid = (int)($lic['tenant_id'] ?? 0);
        if ($remoteStatus === 'revoked' && $licId > 0) {
            $up = $conn->prepare("UPDATE licenses SET status = 'revoked' WHERE id = ?");
            if ($up) {
                $up->bind_param('i', $licId);
                $up->execute();
                $up->close();
            }
            $blkTable = @$conn->query("SHOW TABLES LIKE 'revoked_license_blocklist'");
            if ($blkTable && $blkTable->num_rows > 0) {
                $chkB = $conn->prepare("SELECT id FROM revoked_license_blocklist WHERE license_uid = ? LIMIT 1");
                if ($chkB) {
                    $chkB->bind_param('s', $uid);
                    $chkB->execute();
                    $hasB = $chkB->get_result()->num_rows > 0;
                    $chkB->close();
                    if (!$hasB) {
                        $insB = $conn->prepare("INSERT INTO revoked_license_blocklist (license_uid, license_key, tenant_id, reason) VALUES (?, ?, ?, 'Sinkronisasi pencabutan dari server pusat')");
                        if ($insB) {
                            $insB->bind_param('ssi', $uid, $key, $tid);
                            @$insB->execute();
                            $insB->close();
                        }
                    }
                }
            }
            $hist = @$conn->prepare("INSERT INTO license_history (license_id, tenant_id, action, old_status, new_status, notes) VALUES (?, ?, 'remote_revoked_sync', ?, 'revoked', 'Sinkronisasi otomatis dari server pusat')");
            if ($hist) {
                $oldSt = (string)($lic['status'] ?? 'active');
                $hist->bind_param('iis', $licId, $tid, $oldSt);
                @$hist->execute();
                $hist->close();
            }
        } elseif ($remoteStatus === 'suspended' && $licId > 0) {
            $up = $conn->prepare("UPDATE licenses SET status = 'suspended' WHERE id = ?");
            if ($up) {
                $up->bind_param('i', $licId);
                $up->execute();
                $up->close();
            }
        }

        return $remoteStatus;
    }
}

if (!function_exists('syncOfflineLicenseStatusIfOnline')) {
    /**
     * Best-effort check-in berkala untuk Offline Edition (tidak memblokir saat internet mati).
     */
    function syncOfflineLicenseStatusIfOnline(mysqli $conn, array $lic, int $ttlSeconds = 21600): ?string {
        if (!isOfflineEdition() || !defined('POS_LICENSE_SERVER_URL') || POS_LICENSE_SERVER_URL === '') {
            return null;
        }
        $uid = (string)($lic['license_uid'] ?? '');
        $key = (string)($lic['license_key'] ?? '');
        if ($uid === '' || $key === '') {
            return null;
        }

        $now = time();
        if ($ttlSeconds > 0 && isset($_SESSION['__pos_lic_sync_uid'], $_SESSION['__pos_lic_sync_ts'])
            && $_SESSION['__pos_lic_sync_uid'] === $uid
            && ($now - (int)$_SESSION['__pos_lic_sync_ts']) < $ttlSeconds) {
            return $_SESSION['__pos_lic_sync_status'] ?? null;
        }

        $body = json_encode(['license_uid' => $uid, 'license_key' => $key], JSON_UNESCAPED_SLASHES);
        $rawResp = false;
        $httpCode = 0;

        if (function_exists('curl_init')) {
            $ch = @curl_init(POS_LICENSE_SERVER_URL);
            if ($ch) {
                @curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_TIMEOUT => 3,
                ]);
                $rawResp = @curl_exec($ch);
                $httpCode = (int)@curl_getinfo($ch, CURLINFO_HTTP_CODE);
                @curl_close($ch);
            }
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => $body,
                    'timeout' => 3,
                    'ignore_errors' => true,
                ]
            ]);
            $rawResp = @file_get_contents(POS_LICENSE_SERVER_URL, false, $ctx);
            $httpCode = $rawResp !== false ? 200 : 0;
        }

        $_SESSION['__pos_lic_sync_uid'] = $uid;
        $_SESSION['__pos_lic_sync_ts'] = $now;

        if ($rawResp === false || $httpCode !== 200) {
            return null;
        }

        $decoded = json_decode((string)$rawResp, true);
        if (!is_array($decoded) || empty($decoded['success']) || empty($decoded['payload']) || empty($decoded['signature'])) {
            return null;
        }

        $status = applySignedRemoteLicenseStatusResponse($conn, $lic, (string)$decoded['payload'], (string)$decoded['signature']);
        if ($status !== null) {
            $_SESSION['__pos_lic_sync_status'] = $status;
        }
        return $status;
    }
}

if (!function_exists('enforceWritableLicense')) {
    function enforceWritableLicense(mysqli $conn, bool $isAjax = false): void {
        $lic = getCurrentLicenseStatus($conn);
        if (isset($lic['writable']) && $lic['writable'] === false) {
            http_response_code(403);
            $msg = (string)($lic['message'] ?? 'Lisensi kedaluwarsa atau tidak aktif. Aplikasi dalam mode baca saja.');
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                echo $msg;
            }
            exit;
        }
    }
}
