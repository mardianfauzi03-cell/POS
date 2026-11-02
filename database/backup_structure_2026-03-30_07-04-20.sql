-- MySQL dump 10.13  Distrib 8.0.30, for Win64 (x86_64)
--
-- Host: localhost    Database: pos_beras
-- ------------------------------------------------------
-- Server version	8.0.30

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `pos_beras`
--

/*!40000 DROP DATABASE IF EXISTS `pos_beras`*/;

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `pos_beras` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;

USE `pos_beras`;

--
-- Table structure for table `kategori`
--

DROP TABLE IF EXISTS `kategori`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kategori` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `kategori_pengeluaran`
--

DROP TABLE IF EXISTS `kategori_pengeluaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kategori_pengeluaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `deskripsi` text,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `log_aktivitas`
--

DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_aktivitas` (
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
) ENGINE=InnoDB AUTO_INCREMENT=779 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `log_pengurangan_stok`
--

DROP TABLE IF EXISTS `log_pengurangan_stok`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_pengurangan_stok` (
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pelanggan`
--

DROP TABLE IF EXISTS `pelanggan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pelanggan` (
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
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pemasok`
--

DROP TABLE IF EXISTS `pemasok`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pemasok` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `alamat` text,
  `kontak` varchar(255) DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `email` varchar(255) DEFAULT NULL,
  `notes` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pembayaran_piutang`
--

DROP TABLE IF EXISTS `pembayaran_piutang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran_piutang` (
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
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pembelian`
--

DROP TABLE IF EXISTS `pembelian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pemasok_id` int DEFAULT NULL,
  `produk_id` int DEFAULT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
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
) ENGINE=InnoDB AUTO_INCREMENT=68 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pengaturan`
--

DROP TABLE IF EXISTS `pengaturan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengaturan` (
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
  `kertas_print_width` int DEFAULT '58' COMMENT 'Lebar kertas dalam mm: 50, 53, 58, 65, 80',
  `margin_print_top` decimal(5,2) DEFAULT '1.50' COMMENT 'Margin atas dalam mm',
  `margin_print_bottom` decimal(5,2) DEFAULT '1.50' COMMENT 'Margin bawah dalam mm',
  `margin_print_left` decimal(5,2) DEFAULT '0.00' COMMENT 'Margin kiri dalam mm',
  `margin_print_right` decimal(5,2) DEFAULT '0.00' COMMENT 'Margin kanan dalam mm',
  `head_font_size` int DEFAULT '9' COMMENT 'Font size header/judul struk dalam px',
  `head_font_weight` varchar(20) DEFAULT 'bold' COMMENT 'Font weight header: normal, bold, 600, 700',
  `footer_font_size` int DEFAULT '6' COMMENT 'Font size footer struk dalam px',
  `footer_font_weight` varchar(20) DEFAULT 'normal' COMMENT 'Font weight footer',
  `info_font_size` int DEFAULT '6' COMMENT 'Font size info transaksi dalam px',
  `info_font_weight` varchar(20) DEFAULT 'normal' COMMENT 'Font weight info transaksi',
  `product_font_size` int DEFAULT '6' COMMENT 'Font size nama produk dalam px',
  `product_font_weight` varchar(20) DEFAULT 'normal' COMMENT 'Font weight nama produk',
  `qty_font_size` int DEFAULT '6' COMMENT 'Font size qty & subtotal dalam px',
  `qty_font_weight` varchar(20) DEFAULT 'normal' COMMENT 'Font weight qty & subtotal',
  `auto_cut_thermal` tinyint(1) DEFAULT '0',
  `head_font_family` varchar(50) DEFAULT 'monospace' COMMENT 'Font family header: monospace, sans-serif, serif, courier',
  `footer_font_family` varchar(50) DEFAULT 'monospace' COMMENT 'Font family footer',
  `info_font_family` varchar(50) DEFAULT 'monospace' COMMENT 'Font family info transaksi',
  `product_font_family` varchar(50) DEFAULT 'monospace' COMMENT 'Font family nama produk',
  `qty_font_family` varchar(50) DEFAULT 'monospace' COMMENT 'Font family qty & subtotal',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pengeluaran`
--

DROP TABLE IF EXISTS `pengeluaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengeluaran` (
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
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pengguna`
--

DROP TABLE IF EXISTS `pengguna`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengguna` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_pengguna` varchar(50) NOT NULL,
  `kata_sandi` varchar(255) NOT NULL,
  `peran` enum('admin','user') DEFAULT 'user',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama_pengguna` (`nama_pengguna`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pengiriman_antar_toko`
--

DROP TABLE IF EXISTS `pengiriman_antar_toko`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengiriman_antar_toko` (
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
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pengiriman_antar_toko_detail`
--

DROP TABLE IF EXISTS `pengiriman_antar_toko_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengiriman_antar_toko_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pengiriman_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `penjualan`
--

DROP TABLE IF EXISTS `penjualan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `produk_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `nomor_struk` varchar(20) NOT NULL,
  `nama_pelanggan` varchar(255) DEFAULT NULL,
  `kasir_id` int DEFAULT NULL,
  `metode_pembayaran` enum('cash','transfer','debit','credit','piutang','split') DEFAULT 'cash',
  `tanggal_penjualan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `discount` decimal(10,2) DEFAULT '0.00',
  `tax` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `satuan_digunakan` varchar(255) DEFAULT NULL,
  `shipping_fee` decimal(15,2) DEFAULT '0.00',
  `biaya_ongkir` decimal(15,2) DEFAULT '0.00',
  `uang_tunai` decimal(15,2) DEFAULT '0.00',
  `uang_non_tunai` decimal(15,2) DEFAULT '0.00',
  `metode_non_tunai` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `produk_id` (`produk_id`),
  KEY `fk_penjualan_kasir` (`kasir_id`),
  CONSTRAINT `fk_penjualan_kasir` FOREIGN KEY (`kasir_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL,
  CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=511 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `penyesuaian_stok`
--

DROP TABLE IF EXISTS `penyesuaian_stok`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `penyesuaian_stok` (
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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `piutang`
--

DROP TABLE IF EXISTS `piutang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `piutang` (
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
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `po_barang`
--

DROP TABLE IF EXISTS `po_barang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `po_barang` (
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
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `po_barang_detail`
--

DROP TABLE IF EXISTS `po_barang_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `po_barang_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `po_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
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
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `print_logs`
--

DROP TABLE IF EXISTS `print_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `print_logs` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `produk`
--

DROP TABLE IF EXISTS `produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `produk` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode` varchar(50) DEFAULT NULL,
  `kode_bar` varchar(100) DEFAULT NULL,
  `nama` varchar(255) NOT NULL,
  `harga_beli` decimal(10,2) NOT NULL,
  `harga_jual` decimal(10,2) NOT NULL,
  `stok` int NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `kategori_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `satuan_default` varchar(20) DEFAULT 'kg',
  `deskripsi` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`),
  UNIQUE KEY `kode_bar` (`kode_bar`),
  KEY `kategori_id` (`kategori_id`),
  CONSTRAINT `produk_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `produk_satuan`
--

DROP TABLE IF EXISTS `produk_satuan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `produk_satuan` (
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
) ENGINE=InnoDB AUTO_INCREMENT=99 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `retur_pembelian`
--

DROP TABLE IF EXISTS `retur_pembelian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retur_pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_retur` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_retur` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `nomor_pembelian` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pembelian_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah_retur` int NOT NULL,
  `satuan_digunakan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `harga_satuan` decimal(15,2) NOT NULL,
  `total_retur` decimal(15,2) NOT NULL,
  `alasan_retur` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `diinput_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL,
  `tanggal_persetujuan` timestamp NULL DEFAULT NULL,
  `keterangan_persetujuan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_retur` (`nomor_retur`),
  KEY `pembelian_id` (`pembelian_id`),
  KEY `produk_id` (`produk_id`),
  KEY `diinput_oleh` (`diinput_oleh`),
  KEY `disetujui_oleh` (`disetujui_oleh`),
  KEY `idx_nomor_retur` (`nomor_retur`),
  KEY `idx_nomor_pembelian` (`nomor_pembelian`),
  KEY `idx_status` (`status`),
  KEY `idx_tanggal` (`tanggal_retur`),
  CONSTRAINT `retur_pembelian_ibfk_1` FOREIGN KEY (`pembelian_id`) REFERENCES `pembelian` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retur_pembelian_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retur_pembelian_ibfk_3` FOREIGN KEY (`diinput_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retur_pembelian_ibfk_4` FOREIGN KEY (`disetujui_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `retur_penjualan`
--

DROP TABLE IF EXISTS `retur_penjualan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retur_penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_retur` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_retur` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `nomor_struk` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `penjualan_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah_retur` int NOT NULL,
  `satuan_digunakan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `harga_satuan` decimal(15,2) NOT NULL,
  `total_retur` decimal(15,2) NOT NULL,
  `alasan_retur` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `diinput_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL,
  `tanggal_persetujuan` timestamp NULL DEFAULT NULL,
  `keterangan_persetujuan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_retur` (`nomor_retur`),
  KEY `penjualan_id` (`penjualan_id`),
  KEY `produk_id` (`produk_id`),
  KEY `diinput_oleh` (`diinput_oleh`),
  KEY `disetujui_oleh` (`disetujui_oleh`),
  KEY `idx_nomor_retur` (`nomor_retur`),
  KEY `idx_nomor_struk` (`nomor_struk`),
  KEY `idx_status` (`status`),
  KEY `idx_tanggal` (`tanggal_retur`),
  CONSTRAINT `retur_penjualan_ibfk_1` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retur_penjualan_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `retur_penjualan_ibfk_3` FOREIGN KEY (`diinput_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retur_penjualan_ibfk_4` FOREIGN KEY (`disetujui_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `satuan`
--

DROP TABLE IF EXISTS `satuan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `satuan` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `slip_keuangan`
--

DROP TABLE IF EXISTS `slip_keuangan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `slip_keuangan` (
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
  `uang_tunai` decimal(15,2) DEFAULT '0.00',
  `uang_non_tunai` decimal(15,2) DEFAULT '0.00',
  `total_pembeli` int DEFAULT '0',
  `split_cash_only` decimal(15,2) DEFAULT '0.00',
  `split_non_tunai_only` decimal(15,2) DEFAULT '0.00',
  `split_payment_cash` decimal(15,2) DEFAULT '0.00',
  `split_payment_non_tunai` decimal(15,2) DEFAULT '0.00',
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_slip` (`nomor_slip`),
  KEY `idx_slip_tanggal` (`tanggal_awal`,`tanggal_akhir`),
  KEY `idx_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_slip_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stok_opname`
--

DROP TABLE IF EXISTS `stok_opname`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_opname` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_opname` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_opname` date NOT NULL,
  `tanggal_dibuat` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `tanggal_disetujui` datetime DEFAULT NULL,
  `status` enum('draft','proses','selesai','dibatalkan') COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `dibuat_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_opname` (`nomor_opname`),
  KEY `dibuat_oleh` (`dibuat_oleh`),
  KEY `disetujui_oleh` (`disetujui_oleh`),
  KEY `idx_status` (`status`),
  KEY `idx_tanggal` (`tanggal_opname`),
  CONSTRAINT `stok_opname_ibfk_1` FOREIGN KEY (`dibuat_oleh`) REFERENCES `pengguna` (`id`),
  CONSTRAINT `stok_opname_ibfk_2` FOREIGN KEY (`disetujui_oleh`) REFERENCES `pengguna` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stok_opname_detail`
--

DROP TABLE IF EXISTS `stok_opname_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_opname_detail` (
  `id` int NOT NULL AUTO_INCREMENT,
  `opname_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `stok_sistem` int NOT NULL DEFAULT '0',
  `stok_fisik` int DEFAULT NULL,
  `selisih` int GENERATED ALWAYS AS ((`stok_fisik` - `stok_sistem`)) STORED,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `tanggal_dibuat` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_opname_produk` (`opname_id`,`produk_id`),
  KEY `idx_opname` (`opname_id`),
  KEY `idx_produk` (`produk_id`),
  KEY `idx_selisih` (`selisih`),
  CONSTRAINT `stok_opname_detail_ibfk_1` FOREIGN KEY (`opname_id`) REFERENCES `stok_opname` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_detail_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=48 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stok_opname_penyesuaian`
--

DROP TABLE IF EXISTS `stok_opname_penyesuaian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_opname_penyesuaian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `opname_id` int NOT NULL,
  `opname_detail_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `jumlah_awal` int NOT NULL,
  `jumlah_akhir` int NOT NULL,
  `selisih` int NOT NULL,
  `tipe` enum('tambah','kurang') COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_penyesuaian` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `opname_detail_id` (`opname_detail_id`),
  KEY `idx_opname` (`opname_id`),
  KEY `idx_produk` (`produk_id`),
  CONSTRAINT `stok_opname_penyesuaian_ibfk_1` FOREIGN KEY (`opname_id`) REFERENCES `stok_opname` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_penyesuaian_ibfk_2` FOREIGN KEY (`opname_detail_id`) REFERENCES `stok_opname_detail` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_penyesuaian_ibfk_3` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `transaksi_detail`
--

DROP TABLE IF EXISTS `transaksi_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transaksi_detail` (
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
) ENGINE=InnoDB AUTO_INCREMENT=509 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_menu_access`
--

DROP TABLE IF EXISTS `user_menu_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_menu_access` (
  `user_id` int NOT NULL,
  `allowed_menu_keys` text COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_menu_access_user` FOREIGN KEY (`user_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping events for database 'pos_beras'
--

--
-- Dumping routines for database 'pos_beras'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-03-30 14:04:24
