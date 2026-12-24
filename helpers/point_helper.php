<?php
// helpers/point_helper.php
// Helper untuk mengelola skema dan logika poin loyalitas pelanggan

if (!function_exists('ensurePointSchema')) {
    function ensurePointSchema($conn) {
        if (!$conn || $conn->connect_error) {
            return;
        }

        // 1. Pastikan kolom poin ada di tabel pengaturan
        $pengaturan_columns = [
            'poin_aktif' => 'TINYINT(1) DEFAULT 1',
            'poin_kelipatan' => 'INT DEFAULT 10000',
            'poin_didapat' => 'INT DEFAULT 1',
            'poin_min_transaksi' => 'INT DEFAULT 10000',
            'poin_nilai_rupiah' => 'INT DEFAULT 100'
        ];

        foreach ($pengaturan_columns as $col => $definition) {
            $check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$col'");
            if ($check && $check->num_rows == 0) {
                $conn->query("ALTER TABLE pengaturan ADD COLUMN $col $definition");
            }
        }

        // 2. Pastikan kolom poin ada di tabel pelanggan
        $check_pelanggan = $conn->query("SHOW COLUMNS FROM pelanggan LIKE 'poin'");
        if ($check_pelanggan && $check_pelanggan->num_rows == 0) {
            $conn->query("ALTER TABLE pelanggan ADD COLUMN poin INT DEFAULT 0 AFTER total_transaksi");
        }

        // 3. Pastikan kolom poin_didapat ada di tabel penjualan
        $check_penjualan = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'poin_didapat'");
        if ($check_penjualan && $check_penjualan->num_rows == 0) {
            $conn->query("ALTER TABLE penjualan ADD COLUMN poin_didapat INT DEFAULT 0 AFTER total");
        }
    }
}

if (!function_exists('getPointSettings')) {
    function getPointSettings($conn) {
        $defaults = [
            'poin_aktif' => 1,
            'poin_kelipatan' => 10000,
            'poin_didapat' => 1,
            'poin_min_transaksi' => 10000,
            'poin_nilai_rupiah' => 100
        ];

        if (!$conn || $conn->connect_error) {
            return $defaults;
        }

        ensurePointSchema($conn);

        require_once __DIR__ . '/store_helper.php';
        $row = getStoreSettings($conn);
        if (!empty($row) && isset($row['poin_aktif'])) {
            return [
                'poin_aktif' => (int)($row['poin_aktif'] ?? 1),
                'poin_kelipatan' => max(1, (int)($row['poin_kelipatan'] ?? 10000)),
                'poin_didapat' => max(1, (int)($row['poin_didapat'] ?? 1)),
                'poin_min_transaksi' => max(0, (int)($row['poin_min_transaksi'] ?? 10000)),
                'poin_nilai_rupiah' => max(1, (int)($row['poin_nilai_rupiah'] ?? 100))
            ];
        }

        return $defaults;
    }
}

if (!function_exists('calculatePointsEarned')) {
    function calculatePointsEarned($totalAmount, $pointSettings) {
        if (empty($pointSettings['poin_aktif'])) {
            return 0;
        }

        $minTrans = (int)($pointSettings['poin_min_transaksi'] ?? 0);
        if ($totalAmount < $minTrans) {
            return 0;
        }

        $kelipatan = max(1, (int)($pointSettings['poin_kelipatan'] ?? 10000));
        $poinRate = max(1, (int)($pointSettings['poin_didapat'] ?? 1));

        return (int)(floor($totalAmount / $kelipatan) * $poinRate);
    }
}

if (!function_exists('awardCustomerPoints')) {
    function awardCustomerPoints($conn, $customerName, $totalAmount, $customerPhone = '', $customerIdHint = null) {
        if (!$conn || empty($customerName)) {
            return ['points_earned' => 0, 'total_points' => 0];
        }

        $normalizedName = trim((string)$customerName);
        if (strcasecmp($normalizedName, 'umum') === 0 || strcasecmp($normalizedName, 'pelanggan umum') === 0) {
            return ['points_earned' => 0, 'total_points' => 0];
        }

        require_once __DIR__ . '/tenant_helper.php';
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        if ($tenantId <= 0 || $storeId <= 0) {
            error_log("awardCustomerPoints rejected: invalid tenant/store context (tenant_id=$tenantId, store_id=$storeId)");
            return ['points_earned' => 0, 'total_points' => 0];
        }

        $settings = getPointSettings($conn);
        $pointsEarned = calculatePointsEarned($totalAmount, $settings);
        $totalAmountFloat = (float)$totalAmount;
        $phoneTrimmed = trim((string)$customerPhone);

        $custRow = null;
        $hintId = (int)$customerIdHint;
        if ($hintId > 0) {
            $chkId = $conn->prepare("SELECT id, poin, telepon FROM pelanggan WHERE id = ? AND tenant_id = ? AND store_id = ? LIMIT 1");
            if ($chkId) {
                $chkId->bind_param("iii", $hintId, $tenantId, $storeId);
                $chkId->execute();
                $resId = $chkId->get_result();
                if ($resId && $resId->num_rows > 0) {
                    $custRow = $resId->fetch_assoc();
                }
                $chkId->close();
            }
        }

        if ($custRow === null) {
            $chkName = $conn->prepare("SELECT id, poin, telepon FROM pelanggan WHERE tenant_id = ? AND store_id = ? AND LOWER(TRIM(nama)) = LOWER(TRIM(?)) LIMIT 1");
            if ($chkName) {
                $chkName->bind_param("iis", $tenantId, $storeId, $normalizedName);
                $chkName->execute();
                $resName = $chkName->get_result();
                if ($resName && $resName->num_rows > 0) {
                    $custRow = $resName->fetch_assoc();
                }
                $chkName->close();
            }
        }

        if ($custRow !== null) {
            $customerId = (int)$custRow['id'];
            $currentPoints = (int)($custRow['poin'] ?? 0);
            $newPoints = $currentPoints + $pointsEarned;

            if ($phoneTrimmed !== '' && empty($custRow['telepon'])) {
                $upd = $conn->prepare("UPDATE pelanggan SET poin = ?, total_pembelian = total_pembelian + ?, total_transaksi = total_transaksi + 1, tanggal_transaksi_terakhir = NOW(), telepon = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if ($upd) {
                    $upd->bind_param("idsiii", $newPoints, $totalAmountFloat, $phoneTrimmed, $customerId, $tenantId, $storeId);
                    $upd->execute();
                    $upd->close();
                }
            } else {
                $upd = $conn->prepare("UPDATE pelanggan SET poin = ?, total_pembelian = total_pembelian + ?, total_transaksi = total_transaksi + 1, tanggal_transaksi_terakhir = NOW() WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if ($upd) {
                    $upd->bind_param("idiii", $newPoints, $totalAmountFloat, $customerId, $tenantId, $storeId);
                    $upd->execute();
                    $upd->close();
                }
            }

            return [
                'points_earned' => $pointsEarned,
                'total_points' => $newPoints,
                'customer_id' => $customerId
            ];
        }

        // Pelanggan baru otomatis didaftarkan khusus untuk tenant & toko aktif
        $newPoints = $pointsEarned;
        $phoneOrNull = $phoneTrimmed !== '' ? $phoneTrimmed : null;
        $ins = $conn->prepare("INSERT INTO pelanggan (tenant_id, store_id, nama, telepon, poin, total_pembelian, total_transaksi, tanggal_transaksi_terakhir, aktif) VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), 1)");
        $customerId = 0;
        if ($ins) {
            $ins->bind_param("iissid", $tenantId, $storeId, $normalizedName, $phoneOrNull, $newPoints, $totalAmountFloat);
            if ($ins->execute()) {
                $customerId = (int)$conn->insert_id;
            } else {
                error_log("awardCustomerPoints insert failed: " . $ins->error);
            }
            $ins->close();
        }

        return [
            'points_earned' => $pointsEarned,
            'total_points' => $newPoints,
            'customer_id' => $customerId
        ];
    }
}
