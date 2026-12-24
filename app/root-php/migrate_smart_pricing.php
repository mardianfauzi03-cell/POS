<?php
/**
 * Smart Pricing & Customer Levels Migration
 * Migrasi tabel level_pelanggan, harga_bertingkat, log_harga_bertingkat,
 * serta penambahan kolom level_id pada pelanggan dan snapshot pada transaksi_detail & penjualan.
 */

require_once dirname(__DIR__, 2) . '/config/db.php';

function runSmartPricingMigration($conn) {
    if (!$conn || $conn->connect_error) {
        return false;
    }

    // 1. Buat tabel level_pelanggan jika belum ada
    try {
        $createLevelSql = "CREATE TABLE IF NOT EXISTS level_pelanggan (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT NOT NULL DEFAULT 1,
            store_id INT NOT NULL DEFAULT 1,
            kode VARCHAR(50) NOT NULL,
            nama VARCHAR(100) NOT NULL,
            deskripsi TEXT NULL,
            urutan INT NOT NULL DEFAULT 0,
            is_default_umum TINYINT(1) NOT NULL DEFAULT 0,
            is_default_baru TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_level_pelanggan_tenant_store_kode (tenant_id, store_id, kode),
            INDEX idx_level_active (is_active, urutan),
            INDEX idx_level_pelanggan_tenant_store (tenant_id, store_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $conn->query($createLevelSql);

        // Seed initial customer levels ONLY for store (1,1) if completely empty & offline/fresh DB
        $checkLevelCount = $conn->query("SELECT COUNT(*) as count FROM level_pelanggan");
        $count = $checkLevelCount ? (int)$checkLevelCount->fetch_assoc()['count'] : 0;
        if ($count === 0) {
            $seedTid = 1;
            $seedSid = 1;
            $initialLevels = [
                ['ECERAN', 'Eceran', 'Pelanggan retail / eceran umum', 1, 1, 1, 1],
                ['RESELLER', 'Reseller', 'Mitra pengecer / reseller', 2, 0, 0, 1],
                ['GROSIR', 'Grosir', 'Pelanggan toko / pembelian skala menengah', 3, 0, 0, 1],
                ['GROSIR_BESAR', 'Grosir Besar', 'Pelanggan kulakan partai besar', 4, 0, 0, 1],
                ['DISTRIBUTOR', 'Distributor', 'Distributor utama / agen wilayah', 5, 0, 0, 1],
            ];
            $stmt = $conn->prepare("INSERT INTO level_pelanggan (tenant_id, store_id, kode, nama, deskripsi, urutan, is_default_umum, is_default_baru, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                foreach ($initialLevels as $lvl) {
                    $stmt->bind_param("iisssiiii", $seedTid, $seedSid, $lvl[0], $lvl[1], $lvl[2], $lvl[3], $lvl[4], $lvl[5], $lvl[6]);
                    $stmt->execute();
                }
                $stmt->close();
            }
        }
    } catch (Exception $e) {
        error_log("Error creating level_pelanggan table: " . $e->getMessage());
    }

    // 2. Tambahkan kolom level_id pada tabel pelanggan jika belum ada
    try {
        $checkCol = $conn->query("SHOW COLUMNS FROM pelanggan LIKE 'level_id'");
        if ($checkCol && $checkCol->num_rows === 0) {
            $conn->query("ALTER TABLE pelanggan ADD COLUMN level_id INT NULL DEFAULT NULL AFTER nama");
            $conn->query("ALTER TABLE pelanggan ADD INDEX idx_pelanggan_level (level_id)");

            // Tetapkan pelanggan lama ke level default baru milik tenant & store yang sama (TIDAK lintas toko)
            $conn->query("UPDATE pelanggan p
                          JOIN level_pelanggan lp ON lp.tenant_id = p.tenant_id AND lp.store_id = p.store_id AND lp.is_default_baru = 1
                          SET p.level_id = lp.id
                          WHERE p.level_id IS NULL OR p.level_id = 0");
        }
    } catch (Exception $e) {
        error_log("Error adding level_id to pelanggan: " . $e->getMessage());
    }

    // 3. Buat tabel harga_bertingkat jika belum ada
    try {
        $createHargaSql = "CREATE TABLE IF NOT EXISTS harga_bertingkat (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT NOT NULL,
            store_id INT NOT NULL,
            produk_id INT NOT NULL,
            satuan_id INT NULL DEFAULT NULL,
            level_id INT NOT NULL,
            min_qty INT NOT NULL DEFAULT 1,
            max_qty INT NULL DEFAULT NULL,
            harga_satuan DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            catatan VARCHAR(255) NULL DEFAULT NULL,
            created_by INT NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_prod_level_satuan (produk_id, level_id, satuan_id, is_active),
            INDEX idx_tier_qty (min_qty, max_qty),
            INDEX idx_level_id (level_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $conn->query($createHargaSql);
    } catch (Exception $e) {
        error_log("Error creating harga_bertingkat table: " . $e->getMessage());
    }

    // 4. Buat tabel log_harga_bertingkat untuk audit perubahan harga
    try {
        $createLogSql = "CREATE TABLE IF NOT EXISTS log_harga_bertingkat (
            id INT AUTO_INCREMENT PRIMARY KEY,
            harga_bertingkat_id INT NULL DEFAULT NULL,
            produk_id INT NOT NULL,
            level_id INT NOT NULL,
            satuan_id INT NULL DEFAULT NULL,
            aksi ENUM('create', 'update', 'delete', 'bulk_update') NOT NULL,
            harga_lama DECIMAL(12,2) NULL DEFAULT NULL,
            harga_baru DECIMAL(12,2) NULL DEFAULT NULL,
            min_qty_lama INT NULL DEFAULT NULL,
            max_qty_lama INT NULL DEFAULT NULL,
            min_qty_baru INT NULL DEFAULT NULL,
            max_qty_baru INT NULL DEFAULT NULL,
            alasan VARCHAR(255) NULL DEFAULT NULL,
            user_id INT NULL DEFAULT NULL,
            username VARCHAR(100) NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_log_produk (produk_id),
            INDEX idx_log_level (level_id),
            INDEX idx_log_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $conn->query($createLogSql);
    } catch (Exception $e) {
        error_log("Error creating log_harga_bertingkat table: " . $e->getMessage());
    }

    // 5. Tambahkan kolom snapshot pada tabel transaksi_detail
    try {
        $tdColumns = [
            'level_pelanggan_id' => "INT NULL DEFAULT NULL AFTER kasir_id",
            'nama_level_pelanggan' => "VARCHAR(100) NULL DEFAULT NULL AFTER level_pelanggan_id",
            'harga_bertingkat_id' => "INT NULL DEFAULT NULL AFTER nama_level_pelanggan",
            'tier_min_qty' => "INT NULL DEFAULT NULL AFTER harga_bertingkat_id",
            'tier_max_qty' => "INT NULL DEFAULT NULL AFTER tier_min_qty",
            'harga_standar' => "DECIMAL(12,2) NULL DEFAULT NULL AFTER tier_max_qty"
        ];
        foreach ($tdColumns as $col => $definition) {
            $check = $conn->query("SHOW COLUMNS FROM transaksi_detail LIKE '$col'");
            if ($check && $check->num_rows === 0) {
                $conn->query("ALTER TABLE transaksi_detail ADD COLUMN $col $definition");
            }
        }
    } catch (Exception $e) {
        error_log("Error updating transaksi_detail columns: " . $e->getMessage());
    }

    // 6. Tambahkan kolom snapshot pada tabel penjualan
    try {
        $pColumns = [
            'level_pelanggan_id' => "INT NULL DEFAULT NULL",
            'nama_level_pelanggan' => "VARCHAR(100) NULL DEFAULT NULL"
        ];
        foreach ($pColumns as $col => $definition) {
            $check = $conn->query("SHOW COLUMNS FROM penjualan LIKE '$col'");
            if ($check && $check->num_rows === 0) {
                $conn->query("ALTER TABLE penjualan ADD COLUMN $col $definition");
            }
        }
    } catch (Exception $e) {
        error_log("Error updating penjualan columns: " . $e->getMessage());
    }

    return true;
}

if (!function_exists('ensureDefaultCustomerLevelsForStore')) {
    /**
     * Membuat level pelanggan default netral (Eceran) untuk toko baru
     * hanya jika toko tersebut belum memiliki level pelanggan sama sekali.
     * Tidak menyalin level atau aturan harga dari toko lain.
     */
    function ensureDefaultCustomerLevelsForStore($conn, $tenantId, $storeId) {
        $tenantId = (int)$tenantId;
        $storeId = (int)$storeId;
        if ($tenantId <= 0 || $storeId <= 0 || !$conn) {
            return false;
        }
        $chk = $conn->prepare("SELECT COUNT(*) AS cnt FROM level_pelanggan WHERE tenant_id = ? AND store_id = ?");
        if (!$chk) return false;
        $chk->bind_param("ii", $tenantId, $storeId);
        $chk->execute();
        $res = $chk->get_result();
        $cnt = ($res && $row = $res->fetch_assoc()) ? (int)$row['cnt'] : 0;
        $chk->close();

        if ($cnt === 0) {
            $ins = $conn->prepare("INSERT INTO level_pelanggan (tenant_id, store_id, kode, nama, deskripsi, urutan, is_default_umum, is_default_baru, is_active) VALUES (?, ?, 'ECERAN', 'Eceran', 'Pelanggan retail / eceran umum', 1, 1, 1, 1)");
            if ($ins) {
                $ins->bind_param("ii", $tenantId, $storeId);
                $ins->execute();
                $ins->close();
            }
        }
        return true;
    }
}

// Otomatis jalankan jika dieksekusi langsung
if (isset($conn)) {
    runSmartPricingMigration($conn);
}
