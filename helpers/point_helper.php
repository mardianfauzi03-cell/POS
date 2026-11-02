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

        $res = $conn->query("SELECT poin_aktif, poin_kelipatan, poin_didapat, poin_min_transaksi, poin_nilai_rupiah FROM pengaturan WHERE id = 1 LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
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
    function awardCustomerPoints($conn, $customerName, $totalAmount, $customerPhone = '') {
        if (!$conn || empty($customerName)) {
            return ['points_earned' => 0, 'total_points' => 0];
        }

        $normalizedName = trim($customerName);
        if (strcasecmp($normalizedName, 'umum') === 0 || strcasecmp($normalizedName, 'pelanggan umum') === 0) {
            return ['points_earned' => 0, 'total_points' => 0];
        }

        $settings = getPointSettings($conn);
        $pointsEarned = calculatePointsEarned($totalAmount, $settings);

        $nameEsc = $conn->real_escape_string($normalizedName);
        $phoneEsc = $conn->real_escape_string(trim($customerPhone));

        // Cek apakah pelanggan sudah terdaftar
        $checkCust = $conn->query("SELECT id, poin, telepon FROM pelanggan WHERE LOWER(TRIM(nama)) = LOWER(TRIM('$nameEsc')) LIMIT 1");
        $customerId = null;
        $currentPoints = 0;

        if ($checkCust && $checkCust->num_rows > 0) {
            $custRow = $checkCust->fetch_assoc();
            $customerId = (int)$custRow['id'];
            $currentPoints = (int)($custRow['poin'] ?? 0);
            
            $newPoints = $currentPoints + $pointsEarned;
            $updateSql = "UPDATE pelanggan SET 
                            poin = $newPoints,
                            total_pembelian = total_pembelian + $totalAmount,
                            total_transaksi = total_transaksi + 1,
                            tanggal_transaksi_terakhir = NOW()";
            if (!empty($phoneEsc) && empty($custRow['telepon'])) {
                $updateSql .= ", telepon = '$phoneEsc'";
            }
            $updateSql .= " WHERE id = $customerId";
            $conn->query($updateSql);

            return [
                'points_earned' => $pointsEarned,
                'total_points' => $newPoints,
                'customer_id' => $customerId
            ];
        } else {
            // Pelanggan baru otomatis didaftarkan
            $newPoints = $pointsEarned;
            $insertSql = "INSERT INTO pelanggan (nama, telepon, poin, total_pembelian, total_transaksi, tanggal_transaksi_terakhir, aktif)
                          VALUES ('$nameEsc', " . (!empty($phoneEsc) ? "'$phoneEsc'" : "NULL") . ", $newPoints, $totalAmount, 1, NOW(), 1)";
            $conn->query($insertSql);
            $customerId = $conn->insert_id;

            return [
                'points_earned' => $pointsEarned,
                'total_points' => $newPoints,
                'customer_id' => $customerId
            ];
        }
    }
}
