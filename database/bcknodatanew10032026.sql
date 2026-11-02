-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Server version:               8.0.30 - MySQL Community Server - GPL
-- Server OS:                    Win64
-- HeidiSQL Version:             12.1.0.6537
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Dumping database structure for pos_beras
CREATE DATABASE IF NOT EXISTS `pos_beras` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
USE `pos_beras`;

-- Dumping structure for table pos_beras.kategori
CREATE TABLE IF NOT EXISTS `kategori` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.kategori_pengeluaran
CREATE TABLE IF NOT EXISTS `kategori_pengeluaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.log_aktivitas
CREATE TABLE IF NOT EXISTS `log_aktivitas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pengguna_id` int DEFAULT NULL,
  `deskripsi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tabel` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tabel_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pengguna_id` (`pengguna_id`),
  KEY `idx_tabel` (`tabel`),
  KEY `idx_dibuat_pada` (`dibuat_pada`),
  CONSTRAINT `log_aktivitas_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=510 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.log_pengurangan_stok
CREATE TABLE IF NOT EXISTS `log_pengurangan_stok` (
  `id` int NOT NULL AUTO_INCREMENT,
  `produk_id` int NOT NULL,
  `jumlah_dikurangi` decimal(10,2) NOT NULL,
  `alasan` enum('Pengiriman_Antar_Toko','Penjualan','Adjustment','Return') DEFAULT 'Adjustment',
  `referensi_id` int DEFAULT NULL,
  `referensi_tipe` varchar(50) DEFAULT NULL,
  `keterangan` text,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_produk_id` (`produk_id`),
  KEY `idx_alasan` (`alasan`),
  CONSTRAINT `log_pengurangan_stok_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pelanggan
CREATE TABLE IF NOT EXISTS `pelanggan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode` varchar(50) DEFAULT NULL,
  `nama` varchar(255) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `surel` varchar(255) DEFAULT NULL,
  `alamat` text,
  `kota` varchar(100) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `total_pembelian` decimal(10,2) DEFAULT '0.00',
  `total_transaksi` int DEFAULT '0',
  `tanggal_transaksi_terakhir` timestamp NULL DEFAULT NULL,
  `catatan` text,
  `aktif` tinyint(1) DEFAULT '1',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diperbarui_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`),
  KEY `idx_telepon` (`telepon`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pemasok
CREATE TABLE IF NOT EXISTS `pemasok` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `alamat` text,
  `kontak` varchar(255) DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `email` varchar(255) DEFAULT NULL,
  `notes` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pembayaran_piutang
CREATE TABLE IF NOT EXISTS `pembayaran_piutang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `piutang_id` int NOT NULL,
  `jumlah_pembayaran` decimal(10,2) NOT NULL,
  `metode_pembayaran` enum('cash','transfer','debit','credit') DEFAULT 'cash',
  `tanggal_pembayaran` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `catatan` text,
  `dibuat_oleh` int DEFAULT NULL,
  `notes` text,
  PRIMARY KEY (`id`),
  KEY `piutang_id` (`piutang_id`),
  KEY `dibuat_oleh` (`dibuat_oleh`),
  CONSTRAINT `pembayaran_piutang_ibfk_1` FOREIGN KEY (`piutang_id`) REFERENCES `piutang` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pembayaran_piutang_ibfk_2` FOREIGN KEY (`dibuat_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pembelian
CREATE TABLE IF NOT EXISTS `pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pemasok_id` int DEFAULT NULL,
  `produk_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `jumlah_konversi` decimal(15,3) NOT NULL DEFAULT '0.000',
  `satuan_digunakan` varchar(50) DEFAULT NULL,
  `satuan_id` int DEFAULT NULL,
  `konversi_satuan` decimal(10,3) NOT NULL DEFAULT '1.000',
  `biaya` decimal(10,2) NOT NULL,
  `tanggal_pembelian` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `discount` decimal(10,2) DEFAULT '0.00',
  `tax` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `biaya_sopir` decimal(15,2) DEFAULT '0.00',
  `biaya_kuli` decimal(15,2) DEFAULT '0.00',
  `dp` decimal(15,2) DEFAULT '0.00',
  `nomor_pembelian` varchar(20) DEFAULT NULL,
  `total_biaya` decimal(10,2) DEFAULT '0.00',
  `status_pembayaran` enum('pending','paid','partial') DEFAULT 'paid',
  PRIMARY KEY (`id`),
  KEY `pemasok_id` (`pemasok_id`),
  KEY `produk_id` (`produk_id`),
  CONSTRAINT `pembelian_ibfk_1` FOREIGN KEY (`pemasok_id`) REFERENCES `pemasok` (`id`),
  CONSTRAINT `pembelian_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=63 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pengaturan
CREATE TABLE IF NOT EXISTS `pengaturan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_toko` varchar(255) NOT NULL,
  `alamat_toko` text,
  `no_tlp_toko` varchar(20) DEFAULT NULL,
  `footer_struk` text,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diperbarui_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `printer_penjualan` varchar(10) DEFAULT '58',
  `printer_laporan` varchar(10) DEFAULT 'A4',
  `nama_printer_penjualan` varchar(255) DEFAULT '',
  `nama_printer_laporan` varchar(255) DEFAULT '',
  `print_penjualan_size` varchar(10) DEFAULT '58',
  `print_pembeli_size` varchar(10) DEFAULT '58',
  `print_retur_size` varchar(10) DEFAULT '58',
  `print_hutang_size` varchar(10) DEFAULT 'A4',
  `print_pulang_size` varchar(10) DEFAULT 'A4',
  `print_laporan_size` varchar(10) DEFAULT 'A4',
  `ukuran_kertas_struk` varchar(10) DEFAULT '58',
  `mode_pembulatan` varchar(20) DEFAULT 'none',
  `printer_struk_type` varchar(10) DEFAULT 'small',
  `printer_pembelian_type` varchar(10) DEFAULT 'small',
  `printer_laporan_type` varchar(10) DEFAULT 'large',
  `printer_retur_type` varchar(10) DEFAULT 'small',
  `printer_hutang_type` varchar(10) DEFAULT 'large',
  `printer_pulang_type` varchar(10) DEFAULT 'large',
  `nama_printer_kecil` varchar(255) DEFAULT '',
  `nama_printer_besar` varchar(255) DEFAULT '',
  `printer_stok_type` varchar(10) DEFAULT 'large',
  `printer_pembelian_report_type` varchar(10) DEFAULT 'large',
  `printer_slip_keuangan_type` varchar(10) DEFAULT 'large',
  `printer_piutang_type` varchar(10) DEFAULT 'large',
  `printer_pengiriman_type` varchar(10) DEFAULT 'large',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pengeluaran
CREATE TABLE IF NOT EXISTS `pengeluaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_pengeluaran` varchar(20) DEFAULT NULL,
  `kategori` varchar(100) DEFAULT NULL,
  `description` text NOT NULL,
  `jumlah` decimal(10,2) NOT NULL,
  `metode_pembayaran` enum('cash','transfer','debit','credit') DEFAULT 'cash',
  `tanggal_pengeluaran` date DEFAULT NULL,
  `receipt_file` varchar(255) DEFAULT NULL,
  `notes` text,
  `pengguna_id` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `expense_number` (`nomor_pengeluaran`),
  KEY `user_id` (`pengguna_id`),
  KEY `idx_expense_number` (`nomor_pengeluaran`),
  KEY `idx_expense_date` (`tanggal_pengeluaran`),
  KEY `idx_category` (`kategori`),
  CONSTRAINT `pengeluaran_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pengguna
CREATE TABLE IF NOT EXISTS `pengguna` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_pengguna` varchar(50) NOT NULL,
  `kata_sandi` varchar(255) NOT NULL,
  `peran` enum('admin','user') DEFAULT 'user',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama_pengguna` (`nama_pengguna`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pengiriman_antar_toko
CREATE TABLE IF NOT EXISTS `pengiriman_antar_toko` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_pengiriman` varchar(50) NOT NULL,
  `tanggal_pengiriman` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `toko_asal` varchar(100) NOT NULL,
  `toko_tujuan` varchar(100) NOT NULL,
  `status` enum('Draft','Dikirim','Diterima','Dibatalkan') DEFAULT 'Draft',
  `total_jumlah` decimal(10,2) DEFAULT '0.00',
  `keterangan` text,
  `dibuat_oleh` int NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `diupdate_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_pengiriman` (`nomor_pengiriman`),
  KEY `idx_toko_asal` (`toko_asal`),
  KEY `idx_toko_tujuan` (`toko_tujuan`),
  KEY `idx_tanggal_pengiriman` (`tanggal_pengiriman`),
  KEY `idx_status` (`status`),
  KEY `dibuat_oleh` (`dibuat_oleh`),
  CONSTRAINT `pengiriman_antar_toko_ibfk_1` FOREIGN KEY (`dibuat_oleh`) REFERENCES `pengguna` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.pengiriman_antar_toko_detail
CREATE TABLE IF NOT EXISTS `pengiriman_antar_toko_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pengiriman_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `jumlah` decimal(10,2) NOT NULL,
  `jumlah_konversi` decimal(15,3) NOT NULL DEFAULT '0.000',
  `satuan` varchar(50) NOT NULL,
  `satuan_id` int DEFAULT NULL,
  `konversi_satuan` decimal(10,3) NOT NULL DEFAULT '1.000',
  `harga_per_unit` decimal(12,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pengiriman_id` (`pengiriman_id`),
  KEY `idx_produk_id` (`produk_id`),
  CONSTRAINT `pengiriman_antar_toko_detail_ibfk_1` FOREIGN KEY (`pengiriman_id`) REFERENCES `pengiriman_antar_toko` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pengiriman_antar_toko_detail_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.penjualan
CREATE TABLE IF NOT EXISTS `penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `produk_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `nomor_struk` varchar(20) NOT NULL,
  `nama_pelanggan` varchar(255) DEFAULT NULL,
  `kasir_id` int DEFAULT NULL,
  `metode_pembayaran` enum('cash','transfer','debit','credit','piutang') DEFAULT 'cash',
  `tanggal_penjualan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `discount` decimal(10,2) DEFAULT '0.00',
  `tax` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `satuan_digunakan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `produk_id` (`produk_id`),
  KEY `fk_penjualan_kasir` (`kasir_id`),
  CONSTRAINT `fk_penjualan_kasir` FOREIGN KEY (`kasir_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL,
  CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=403 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.penyesuaian_stok
CREATE TABLE IF NOT EXISTS `penyesuaian_stok` (
  `id` int NOT NULL AUTO_INCREMENT,
  `produk_id` int NOT NULL,
  `jumlah` int NOT NULL,
  `tipe_penyesuaian` enum('tambah','kurang') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `pengguna_id` int DEFAULT NULL,
  `tanggal_penyesuaian` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_produk_id` (`produk_id`),
  KEY `idx_tanggal_penyesuaian` (`tanggal_penyesuaian`),
  KEY `idx_pengguna_id` (`pengguna_id`),
  CONSTRAINT `penyesuaian_stok_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  CONSTRAINT `penyesuaian_stok_ibfk_2` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.piutang
CREATE TABLE IF NOT EXISTS `piutang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_faktur` varchar(20) DEFAULT NULL,
  `pelanggan_id` int DEFAULT NULL,
  `nomor_struk` varchar(20) DEFAULT NULL,
  `total_jumlah` decimal(10,2) NOT NULL,
  `jumlah_dibayar` decimal(10,2) DEFAULT '0.00',
  `sisa_jumlah` decimal(10,2) NOT NULL,
  `tanggal_jatuh_tempo` date DEFAULT NULL,
  `status` enum('unpaid','partial','paid','overdue') DEFAULT 'unpaid',
  `catatan` text,
  `dibuat_oleh` int DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diperbarui_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `notes` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_faktur` (`nomor_faktur`),
  KEY `pelanggan_id` (`pelanggan_id`),
  KEY `dibuat_oleh` (`dibuat_oleh`),
  KEY `idx_nomor_faktur` (`nomor_faktur`),
  KEY `idx_status` (`status`),
  KEY `idx_tanggal_jatuh_tempo` (`tanggal_jatuh_tempo`),
  CONSTRAINT `piutang_ibfk_1` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE SET NULL,
  CONSTRAINT `piutang_ibfk_2` FOREIGN KEY (`dibuat_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.po_barang
CREATE TABLE IF NOT EXISTS `po_barang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_po` varchar(50) NOT NULL,
  `tanggal_po` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `supplier_id` int NOT NULL,
  `status` enum('Draft','Sent','Confirmed','Received','Cancelled') DEFAULT 'Draft',
  `total_harga` decimal(15,2) DEFAULT '0.00',
  `keterangan` text,
  `biaya_sopir` decimal(15,2) DEFAULT '0.00',
  `biaya_kuli` decimal(15,2) DEFAULT '0.00',
  `dp` decimal(15,2) DEFAULT '0.00',
  `dibuat_oleh` int NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `diupdate_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_po` (`nomor_po`),
  KEY `idx_supplier_id` (`supplier_id`),
  KEY `idx_tanggal_po` (`tanggal_po`),
  KEY `idx_status` (`status`),
  KEY `dibuat_oleh` (`dibuat_oleh`),
  CONSTRAINT `po_barang_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `pemasok` (`id`),
  CONSTRAINT `po_barang_ibfk_2` FOREIGN KEY (`dibuat_oleh`) REFERENCES `pengguna` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.po_barang_detail
CREATE TABLE IF NOT EXISTS `po_barang_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `po_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `jumlah` decimal(10,2) NOT NULL,
  `jumlah_konversi` decimal(15,3) NOT NULL DEFAULT '0.000',
  `satuan` varchar(50) NOT NULL,
  `satuan_id` int DEFAULT NULL,
  `konversi_satuan` decimal(10,3) NOT NULL DEFAULT '1.000',
  `harga_satuan` decimal(12,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_po_id` (`po_id`),
  KEY `idx_produk_id` (`produk_id`),
  CONSTRAINT `po_barang_detail_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `po_barang` (`id`) ON DELETE CASCADE,
  CONSTRAINT `po_barang_detail_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.print_logs
CREATE TABLE IF NOT EXISTS `print_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `printer_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `printer_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'small or large',
  `success` tinyint(1) DEFAULT '1',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_username` (`username`),
  KEY `idx_printer` (`printer_name`),
  KEY `idx_date` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.produk
CREATE TABLE IF NOT EXISTS `produk` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode` varchar(50) DEFAULT NULL,
  `kode_bar` varchar(100) DEFAULT NULL,
  `nama` varchar(255) NOT NULL,
  `harga_beli` decimal(10,2) NOT NULL,
  `harga_jual` decimal(10,2) NOT NULL,
  `stok` int NOT NULL,
  `kategori_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `satuan_default` varchar(20) DEFAULT 'kg',
  `deskripsi` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`),
  UNIQUE KEY `kode_bar` (`kode_bar`),
  KEY `kategori_id` (`kategori_id`),
  CONSTRAINT `produk_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.produk_satuan
CREATE TABLE IF NOT EXISTS `produk_satuan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `produk_id` int NOT NULL,
  `satuan_id` int NOT NULL,
  `harga_jual` decimal(10,2) NOT NULL,
  `barcode` varchar(100) DEFAULT NULL,
  `konversi_override` decimal(10,3) DEFAULT NULL,
  `is_default` tinyint(1) DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_produk_satuan` (`produk_id`,`satuan_id`),
  KEY `satuan_id` (`satuan_id`),
  CONSTRAINT `produk_satuan_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  CONSTRAINT `produk_satuan_ibfk_2` FOREIGN KEY (`satuan_id`) REFERENCES `satuan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=88 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.satuan
CREATE TABLE IF NOT EXISTS `satuan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_satuan` varchar(50) NOT NULL,
  `konversi` decimal(10,3) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama_satuan` (`nama_satuan`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.slip_keuangan
CREATE TABLE IF NOT EXISTS `slip_keuangan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_slip` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date NOT NULL,
  `omzet` decimal(15,2) NOT NULL DEFAULT '0.00',
  `keuntungan` decimal(15,2) NOT NULL DEFAULT '0.00',
  `piutang` decimal(15,2) NOT NULL DEFAULT '0.00',
  `pembayaran_piutang` decimal(15,2) NOT NULL DEFAULT '0.00',
  `pengeluaran` decimal(15,2) NOT NULL DEFAULT '0.00',
  `saldo_bersih` decimal(15,2) NOT NULL DEFAULT '0.00',
  `pengguna_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_slip` (`nomor_slip`),
  KEY `idx_slip_tanggal` (`tanggal_awal`,`tanggal_akhir`),
  KEY `idx_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_slip_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data exporting was unselected.

-- Dumping structure for table pos_beras.transaksi_detail
CREATE TABLE IF NOT EXISTS `transaksi_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_struk` varchar(20) NOT NULL,
  `tanggal_transaksi` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `produk_id` int DEFAULT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
  `kode_produk` varchar(50) DEFAULT NULL,
  `harga_beli` decimal(10,2) DEFAULT NULL,
  `harga_jual` decimal(10,2) DEFAULT NULL,
  `jumlah` int DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `diskon` decimal(15,2) DEFAULT '0.00',
  `keuntungan` decimal(10,2) DEFAULT NULL,
  `kasir_id` int DEFAULT NULL,
  `nama_kasir` varchar(255) DEFAULT NULL,
  `nama_pelanggan` varchar(255) DEFAULT NULL,
  `satuan_digunakan` varchar(255) DEFAULT NULL,
  `berat_kg_satuan` decimal(10,3) DEFAULT '0.000',
  PRIMARY KEY (`id`),
  KEY `kasir_id` (`kasir_id`),
  KEY `idx_nomor_struk` (`nomor_struk`),
  KEY `idx_tanggal_transaksi` (`tanggal_transaksi`),
  KEY `idx_produk_id` (`produk_id`),
  CONSTRAINT `transaksi_detail_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`),
  CONSTRAINT `transaksi_detail_ibfk_2` FOREIGN KEY (`kasir_id`) REFERENCES `pengguna` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=401 DEFAULT CHARSET=latin1;

-- Data exporting was unselected.

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
