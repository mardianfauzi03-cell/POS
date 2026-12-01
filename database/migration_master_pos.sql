-- Migration Master POS: Shift Kasir, Setoran Kas, dan Kartu Stok (Mutasi Stok)
-- Aman dijalankan berulang kali (Idempotent)

CREATE TABLE IF NOT EXISTS `shift_kasir` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `shift_number` VARCHAR(50) NOT NULL UNIQUE,
  `user_id` INT NOT NULL,
  `nama_kasir` VARCHAR(255) NOT NULL,
  `waktu_buka` DATETIME NOT NULL,
  `waktu_tutup` DATETIME NULL,
  `modal_awal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_penjualan_tunai` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_penjualan_qris` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_penjualan_transfer` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_penjualan_piutang` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_pengeluaran_tunai` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_setoran_tunai` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_penerimaan_lain` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `kas_seharusnya` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `kas_aktual` DECIMAL(15,2) NULL,
  `selisih` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
  `catatan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_user_status` (`user_id`, `status`),
  KEY `idx_waktu_buka` (`waktu_buka`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `setoran_kas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nomor_setoran` VARCHAR(50) NOT NULL UNIQUE,
  `shift_id` INT NULL,
  `user_id` INT NOT NULL,
  `nama_kasir` VARCHAR(255) NOT NULL,
  `tanggal_jam` DATETIME NOT NULL,
  `nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `metode_setoran` VARCHAR(50) NOT NULL DEFAULT 'tunai',
  `keterangan` TEXT NULL,
  `bukti_lampiran` VARCHAR(255) NULL,
  `status` ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'confirmed',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_shift_id` (`shift_id`),
  KEY `idx_tanggal_jam` (`tanggal_jam`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `riwayat_mutasi_stok` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `produk_id` INT NOT NULL,
  `tanggal` DATETIME NOT NULL,
  `jenis_transaksi` ENUM('pembelian','penjualan','retur_pembelian','retur_penjualan','stok_opname','penyesuaian_stok','lainnya') NOT NULL,
  `nomor_referensi` VARCHAR(100) NULL,
  `qty_masuk` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `qty_keluar` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `saldo_akhir` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `satuan` VARCHAR(50) NOT NULL DEFAULT 'pcs',
  `user_id` INT NULL,
  `nama_user` VARCHAR(255) NULL,
  `keterangan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_produk_tanggal` (`produk_id`, `tanggal`),
  KEY `idx_nomor_referensi` (`nomor_referensi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

