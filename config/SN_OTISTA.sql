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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kategori`
--

LOCK TABLES `kategori` WRITE;
/*!40000 ALTER TABLE `kategori` DISABLE KEYS */;
INSERT INTO `kategori` VALUES (7,'beras','',1,'2026-03-19 02:49:31','2026-03-19 02:49:31');
/*!40000 ALTER TABLE `kategori` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `kategori_pengeluaran`
--

LOCK TABLES `kategori_pengeluaran` WRITE;
/*!40000 ALTER TABLE `kategori_pengeluaran` DISABLE KEYS */;
INSERT INTO `kategori_pengeluaran` VALUES (6,'Utilitas','Listrik, air, internet, telepon',1,'2026-02-03 04:55:14','2026-02-03 04:55:14'),(7,'Transportasi','Bahan bakar, ongkos kirim, parkir',1,'2026-02-03 04:55:14','2026-02-03 04:55:14'),(8,'Akomodasi','Sewa tempat usaha',1,'2026-02-03 04:55:14','2026-02-03 04:55:14'),(9,'Promosi','Iklan, diskon, hadiah',1,'2026-02-03 04:55:14','2026-02-03 04:55:14'),(10,'Lainnya','Pengeluaran lainnya',1,'2026-02-03 04:55:14','2026-02-03 04:55:14'),(11,'beli makan','',1,'2026-02-03 05:18:55','2026-02-03 05:18:55');
/*!40000 ALTER TABLE `kategori_pengeluaran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `log_aktivitas`
--

DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_aktivitas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pengguna_id` int DEFAULT NULL,
  `deskripsi` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tabel` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tabel_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pengguna_id` (`pengguna_id`),
  KEY `idx_tabel` (`tabel`),
  KEY `idx_dibuat_pada` (`dibuat_pada`),
  CONSTRAINT `log_aktivitas_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=812 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_aktivitas`
--

LOCK TABLES `log_aktivitas` WRITE;
/*!40000 ALTER TABLE `log_aktivitas` DISABLE KEYS */;
INSERT INTO `log_aktivitas` VALUES (1,1,'Tambah','penyesuaian_stok',1,'2026-02-02 10:05:11'),(2,1,'Tambah pembelian - No: sj2124','pembelian',NULL,'2026-02-03 06:17:10'),(3,1,'Tambah pembelian - No: sj 21555, Total: Rp 12.000','pembelian',NULL,'2026-02-03 06:19:23'),(4,1,'Cetak slip keuangan - SLK202602030001','slip_keuangan',NULL,'2026-02-03 06:40:31'),(5,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 07:12:52'),(6,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 07:26:16'),(7,1,'Penjualan baru - Struk: STR202602030001, Total: Rp 1.500','penjualan',NULL,'2026-02-03 07:27:09'),(8,1,'Penjualan baru - Struk: STR202602030002, Total: Rp 400.000','penjualan',NULL,'2026-02-03 07:40:04'),(9,1,'Cetak slip keuangan - SLK202602030002','slip_keuangan',NULL,'2026-02-03 07:46:07'),(10,1,'Tambah pembelian - No: SJ 202152, Total: Rp 3.760.000','pembelian',NULL,'2026-02-03 08:33:04'),(11,1,'Tambah pembelian - No: SJ20201225, Total: Rp 320.000','pembelian',NULL,'2026-02-03 08:44:37'),(12,1,'Tambah pembelian - No: SJ2026010101, Total: Rp 1.832.580','pembelian',NULL,'2026-02-03 08:52:40'),(13,1,'Tambah pembelian - No: SJ02011, Total: Rp 1.398.000','pembelian',NULL,'2026-02-03 09:10:34'),(14,1,'Penjualan baru - Struk: STR202602030003, Total: Rp 151.500','penjualan',NULL,'2026-02-03 09:22:31'),(15,1,'Penjualan baru - Struk: STR202602030005, Total: Rp 150.000','penjualan',NULL,'2026-02-03 09:23:52'),(16,1,'Penjualan baru - Struk: STR202602030006, Total: Rp 200.000','penjualan',NULL,'2026-02-03 09:27:23'),(17,1,'Penjualan baru - Struk: STR202602030007, Total: Rp 200.000','penjualan',NULL,'2026-02-03 09:31:35'),(18,1,'Penjualan baru - Struk: STR202602030008, Total: Rp 4.000','penjualan',NULL,'2026-02-03 09:32:12'),(19,1,'Tambah pembelian - No: sj01, Total: Rp 36.000','pembelian',NULL,'2026-02-03 09:49:07'),(20,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-03 10:28:35'),(21,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 10:29:00'),(22,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 12:09:00'),(23,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-03 12:10:31'),(24,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 12:11:27'),(25,1,'Penjualan baru - Struk: STR202602030009, Total: Rp 4.500','penjualan',NULL,'2026-02-03 12:13:06'),(26,1,'Login ke sistem - mardian','pengguna',1,'2026-02-03 14:29:06'),(27,1,'Membuat Pengiriman Antar Toko #PGR202602030001 dari Toko A ke Toko B','pengiriman_antar_toko',1,'2026-02-03 15:10:11'),(28,1,'Membuat Pengiriman Antar Toko #PGR202602030002 dari Toko A ke Toko B','pengiriman_antar_toko',2,'2026-02-03 15:14:29'),(29,1,'Membuat PO Barang #PO202602030001','po_barang',2,'2026-02-03 15:23:14'),(30,1,'Membuat Pengiriman Antar Toko #PGR202602030003 dari Toko A ke Toko B','pengiriman_antar_toko',3,'2026-02-03 15:42:06'),(31,1,'Membuat Pengiriman Antar Toko #PGR202602030004 dari Toko A ke Toko B','pengiriman_antar_toko',4,'2026-02-03 15:42:57'),(32,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 04:57:40'),(33,1,'Membuat PO Barang #PO202602040001','po_barang',3,'2026-02-04 06:59:27'),(34,1,'Membuat PO Barang #PO202602040002','po_barang',4,'2026-02-04 07:08:27'),(35,1,'Membuat Pengiriman Antar Toko #PGR202602040001 dari Toko A ke Toko B','pengiriman_antar_toko',5,'2026-02-04 07:10:04'),(36,1,'Membuat Pengiriman Antar Toko #PGR202602040002 dari Toko A ke Toko B','pengiriman_antar_toko',6,'2026-02-04 07:14:47'),(37,1,'Penjualan baru - Struk: STR202602040001, Total: Rp 1.500','penjualan',NULL,'2026-02-04 07:15:44'),(38,1,'Penjualan baru - Struk: STR202602040002, Total: Rp 1.500','penjualan',NULL,'2026-02-04 07:22:33'),(39,1,'Penjualan baru - Struk: STR202602040003, Total: Rp 4.000','penjualan',NULL,'2026-02-04 07:23:14'),(40,1,'Penjualan baru - Struk: STR202602040004, Total: Rp 1.500','penjualan',NULL,'2026-02-04 07:26:03'),(41,1,'Penjualan baru - Struk: STR202602040005, Total: Rp 7.000','penjualan',NULL,'2026-02-04 07:33:29'),(42,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-04 07:34:00'),(43,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 07:34:03'),(44,1,'Penjualan baru - Struk: STR202602040007, Total: Rp 5.500','penjualan',NULL,'2026-02-04 07:34:44'),(45,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-04 08:07:03'),(46,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 08:07:06'),(47,1,'Penjualan baru - Struk: STR202602040009, Total: Rp 14.400','penjualan',NULL,'2026-02-04 08:23:29'),(48,1,'Penjualan baru - Struk: STR202602040012, Total: Rp 6.000','penjualan',NULL,'2026-02-04 08:34:24'),(49,1,'Penjualan baru - Struk: STR202602040013, Total: Rp 9.200','penjualan',NULL,'2026-02-04 08:51:17'),(50,1,'Penjualan baru - Struk: STR202602040016, Total: Rp 3.000','penjualan',NULL,'2026-02-04 08:53:00'),(51,1,'Penjualan baru - Struk: STR202602040017, Total: Rp 48.000','penjualan',NULL,'2026-02-04 09:04:31'),(52,1,'Penjualan baru - Struk: STR202602040018, Total: Rp 120.000','penjualan',NULL,'2026-02-04 09:06:56'),(53,1,'Penjualan baru - Struk: STR202602040019, Total: Rp 5.200.000','penjualan',NULL,'2026-02-04 09:22:04'),(54,1,'Penjualan baru - Struk: STR202602040020, Total: Rp 121.500','penjualan',NULL,'2026-02-04 09:36:03'),(55,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 11:36:30'),(56,1,'Penjualan baru - Struk: STR202602040022, Total: Rp 553.500','penjualan',NULL,'2026-02-04 12:03:20'),(57,1,'Penjualan baru - Struk: STR202602040029, Total: Rp 150.000','penjualan',NULL,'2026-02-04 12:04:59'),(58,1,'Penjualan baru - Struk: STR202602040030, Total: Rp 123.000','penjualan',NULL,'2026-02-04 12:29:11'),(59,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 12:29:59'),(60,1,'Penjualan baru - Struk: STR202602040032, Total: Rp 120.000','penjualan',NULL,'2026-02-04 12:30:19'),(61,1,'Penjualan baru - Struk: STR202602040033, Total: Rp 2.000','penjualan',NULL,'2026-02-04 12:31:01'),(62,1,'Penjualan baru - Struk: STR202602040034, Total: Rp 36.000','penjualan',NULL,'2026-02-04 12:38:52'),(63,1,'Penjualan baru - Struk: STR202602040035, Total: Rp 270.000','penjualan',NULL,'2026-02-04 12:39:19'),(64,1,'Penjualan baru - Struk: STR202602040037, Total: Rp 124.500','penjualan',NULL,'2026-02-04 12:40:28'),(65,1,'Penjualan baru - Struk: STR202602040039, Total: Rp 120.000','penjualan',NULL,'2026-02-04 12:41:16'),(66,1,'Penjualan baru - Struk: STR202602040040, Total: Rp 2.000','penjualan',NULL,'2026-02-04 12:41:37'),(67,1,'Login ke sistem - mardian','pengguna',1,'2026-02-04 12:59:47'),(68,1,'Penjualan baru - Struk: STR202602040041, Total: Rp 1.500','penjualan',NULL,'2026-02-04 13:05:29'),(69,1,'Penjualan baru - Struk: STR202602040042, Total: Rp 150.000','penjualan',NULL,'2026-02-04 13:05:49'),(70,1,'Penjualan baru - Struk: STR202602040043, Total: Rp 200.000','penjualan',NULL,'2026-02-04 13:06:34'),(71,1,'Penjualan baru - Struk: STR202602040044, Total: Rp 1.500','penjualan',NULL,'2026-02-04 13:13:12'),(72,1,'Penjualan baru - Struk: STR202602040045, Total: Rp 4.000','penjualan',NULL,'2026-02-04 13:13:45'),(73,1,'Penjualan baru - Struk: STR202602040046, Total: Rp 150.000','penjualan',NULL,'2026-02-04 13:18:56'),(74,1,'Penjualan baru - Struk: STR202602040047, Total: Rp 150.000','penjualan',NULL,'2026-02-04 13:19:28'),(75,1,'Penjualan baru - Struk: STR202602040048, Total: Rp 150.000','penjualan',NULL,'2026-02-04 13:19:45'),(76,1,'Penjualan baru - Struk: STR202602040049, Total: Rp 36.000','penjualan',NULL,'2026-02-04 13:26:17'),(77,1,'Penjualan baru - Struk: STR202602040050, Total: Rp 36.000','penjualan',NULL,'2026-02-04 13:34:43'),(78,1,'Penjualan baru - Struk: STR202602040051, Total: Rp 1.500','penjualan',NULL,'2026-02-04 13:35:17'),(79,1,'Login ke sistem - mardian','pengguna',1,'2026-02-06 01:38:11'),(80,1,'Login ke sistem - mardian','pengguna',1,'2026-02-06 01:47:34'),(81,1,'Penjualan baru - Struk: STR202602060001, Total: Rp 150.000','penjualan',NULL,'2026-02-06 01:48:07'),(82,1,'Penjualan baru - Struk: STR202602060002, Total: Rp 150.000','penjualan',NULL,'2026-02-06 01:54:49'),(83,1,'Penjualan baru - Struk: STR202602060003, Total: Rp 150.000','penjualan',NULL,'2026-02-06 02:01:52'),(84,1,'Login ke sistem - mardian','pengguna',1,'2026-02-06 02:16:22'),(85,1,'Penjualan baru - Struk: STR202602060004, Total: Rp 228.000','penjualan',NULL,'2026-02-06 02:39:33'),(86,1,'Penjualan baru - Struk: STR202602060007, Total: Rp 6.500','penjualan',NULL,'2026-02-06 02:43:36'),(87,1,'Penjualan baru - Struk: STR202602060010, Total: Rp 4.000','penjualan',NULL,'2026-02-06 02:44:17'),(88,1,'Penjualan baru - Struk: STR202602060011, Total: Rp 1.500','penjualan',NULL,'2026-02-06 02:44:39'),(89,1,'Penjualan baru - Struk: STR202602060012, Total: Rp 1.500','penjualan',NULL,'2026-02-06 02:51:34'),(90,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 06:36:06'),(91,1,'Membuat PO Barang #PO202602080001','po_barang',5,'2026-02-08 06:37:08'),(92,1,'Membuat Pengiriman Antar Toko #PGR202602080001 dari Toko A ke Toko B','pengiriman_antar_toko',7,'2026-02-08 06:38:31'),(93,1,'Penjualan baru - Struk: STR202602080001, Total: Rp 1.500','penjualan',NULL,'2026-02-08 06:40:10'),(94,1,'Penjualan baru - Struk: STR202602080002, Total: Rp 4.000','penjualan',NULL,'2026-02-08 06:41:32'),(95,1,'Penjualan baru - Struk: STR202602080003, Total: Rp 120.000','penjualan',NULL,'2026-02-08 06:43:00'),(96,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 06:46:41'),(97,1,'Penjualan baru - Struk: STR202602080004, Total: Rp 120.000','penjualan',NULL,'2026-02-08 06:47:03'),(98,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 06:52:35'),(99,1,'Penjualan baru - Struk: STR202602080005, Total: Rp 120.000','penjualan',NULL,'2026-02-08 06:53:00'),(100,1,'Penjualan baru - Struk: STR202602080006, Total: Rp 7.500','penjualan',NULL,'2026-02-08 06:53:53'),(101,1,'Penjualan baru - Struk: STR202602080009, Total: Rp 5.500','penjualan',NULL,'2026-02-08 06:54:58'),(102,1,'Penjualan baru - Struk: STR202602080011, Total: Rp 5.500','penjualan',NULL,'2026-02-08 06:57:59'),(103,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 06:58:22'),(104,1,'Penjualan baru - Struk: STR202602080013, Total: Rp 8.500','penjualan',NULL,'2026-02-08 06:58:52'),(105,1,'Penjualan baru - Struk: STR202602080016, Total: Rp 5.500','penjualan',NULL,'2026-02-08 07:01:15'),(106,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 07:04:44'),(107,1,'Penjualan baru - Struk: STR202602080018, Total: Rp 153.000','penjualan',NULL,'2026-02-08 07:06:34'),(108,1,'Penjualan baru - Struk: STR202602080020, Total: Rp 36.000','penjualan',NULL,'2026-02-08 07:10:45'),(109,1,'Tambah pembelian - No: 12225555, Total: Rp 140.000','pembelian',NULL,'2026-02-08 07:26:57'),(110,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 09:08:12'),(111,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 09:08:19'),(112,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 09:18:57'),(113,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 09:53:07'),(114,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 09:59:59'),(115,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 10:09:35'),(116,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 11:26:02'),(117,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 11:26:22'),(118,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 11:45:38'),(119,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 11:51:31'),(120,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 11:51:50'),(121,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 11:51:56'),(122,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 11:52:07'),(123,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 11:59:51'),(124,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 12:32:58'),(125,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 12:33:01'),(126,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 12:36:42'),(127,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 12:55:07'),(128,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 12:55:10'),(129,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 13:05:35'),(130,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 13:05:38'),(131,1,'Penjualan baru - Struk: STR202602080021, Total: Rp 158.600','penjualan',NULL,'2026-02-08 13:13:35'),(132,1,'Penjualan baru - Struk: STR202602080026, Total: Rp 876.300','penjualan',NULL,'2026-02-08 13:28:40'),(133,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-08 13:40:25'),(134,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 13:40:28'),(135,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 15:55:47'),(136,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 16:14:02'),(137,1,'Penjualan baru - Struk: STR202602080030, Total: Rp 195.300','penjualan',NULL,'2026-02-08 16:15:20'),(138,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 16:32:01'),(139,1,'Login ke sistem - mardian','pengguna',1,'2026-02-08 16:32:42'),(140,1,'Penjualan baru - Struk: STR202602080034, Total: Rp 1.500','penjualan',NULL,'2026-02-08 16:56:03'),(141,1,'Penjualan baru - Struk: STR202602080035, Total: Rp 4.000','penjualan',NULL,'2026-02-08 16:57:56'),(142,1,'Penjualan baru - Struk: STR202602080036, Total: Rp 1.500','penjualan',NULL,'2026-02-08 16:58:59'),(143,1,'Penjualan baru - Struk: STR202602080001, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:02:20'),(144,1,'Penjualan baru - Struk: STR202602080002, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:05:07'),(145,1,'Penjualan baru - Struk: STR202602080003, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:05:30'),(146,1,'Penjualan baru - Struk: STR202602080004, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:05:46'),(147,1,'Penjualan baru - Struk: STR202602080005, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:07:43'),(148,1,'Penjualan baru - Struk: STR202602080006, Total: Rp 1.500','penjualan',NULL,'2026-02-08 17:11:01'),(149,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 02:14:38'),(150,1,'Penjualan baru - Struk: STR202602090007, Total: Rp 1.500','penjualan',NULL,'2026-02-09 02:21:40'),(151,1,'Penjualan baru - Struk: STR202602090008, Total: Rp 1.500','penjualan',NULL,'2026-02-09 02:49:55'),(152,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 02:50:39'),(153,1,'Penjualan baru - Struk: STR202602090009, Total: Rp 1.500','penjualan',NULL,'2026-02-09 02:50:58'),(154,1,'Penjualan baru - Struk: STR202602090010, Total: Rp 1.500','penjualan',NULL,'2026-02-09 02:51:25'),(155,1,'Penjualan baru - Struk: STR202602090011, Total: Rp 1.500','penjualan',NULL,'2026-02-09 03:14:42'),(156,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 03:17:02'),(157,1,'Penjualan baru - Struk: STR202602090012, Total: Rp 45.000','penjualan',NULL,'2026-02-09 03:24:01'),(158,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 03:32:25'),(159,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 03:40:12'),(160,1,'Tambah produk - [202211141] roma sandwitch butter','produk',16,'2026-02-09 03:50:06'),(161,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 04:12:59'),(162,1,'Penjualan baru - Struk: STR202602090013, Total: Rp 41.000','penjualan',NULL,'2026-02-09 04:22:51'),(163,1,'Penjualan baru - Struk: STR202602090014, Total: Rp 1.500','penjualan',NULL,'2026-02-09 04:23:56'),(164,1,'Penjualan baru - Struk: STR202602090015, Total: Rp 1.500','penjualan',NULL,'2026-02-09 04:27:36'),(165,1,'Penjualan baru - Struk: STR202602090016, Total: Rp 1.500','penjualan',NULL,'2026-02-09 04:30:34'),(166,1,'Penjualan baru - Struk: STR202602090017, Total: Rp 150.000','penjualan',NULL,'2026-02-09 04:35:17'),(167,1,'Penjualan baru - Struk: STR202602090018, Total: Rp 4.000','penjualan',NULL,'2026-02-09 04:40:34'),(168,1,'Penjualan baru - Struk: STR202602090019, Total: Rp 4.000','penjualan',NULL,'2026-02-09 04:43:24'),(169,1,'Penjualan baru - Struk: STR202602090020, Total: Rp 6.400','penjualan',NULL,'2026-02-09 04:44:41'),(170,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 04:51:30'),(171,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 04:56:33'),(172,1,'Membuat Pengiriman Antar Toko #PGR202602090001 dari CIOMAS ke PANCASAN','pengiriman_antar_toko',8,'2026-02-09 05:25:22'),(173,1,'Membuat Pengiriman Antar Toko #PGR202602090002 dari CIOMAS ke PANCASAN','pengiriman_antar_toko',9,'2026-02-09 05:33:13'),(174,1,'Membuat PO Barang #PO202602090001','po_barang',6,'2026-02-09 05:46:49'),(175,1,'Penjualan baru - Struk: STR202602090021, Total: Rp 205.500','penjualan',NULL,'2026-02-09 05:48:17'),(176,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-09 06:04:04'),(177,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 06:04:12'),(178,1,'Membuat PO Barang #PO202602090002','po_barang',7,'2026-02-09 06:04:30'),(179,1,'Membuat Pengiriman Antar Toko #PGR202602090003 dari CIOMAS ke PANCASAN','pengiriman_antar_toko',10,'2026-02-09 06:08:07'),(180,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-09 06:09:37'),(181,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 06:10:20'),(182,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 06:34:11'),(183,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 06:36:10'),(184,1,'Tambah pembelian - No: SJ-20260209-001, Total: Rp 140.000','pembelian',NULL,'2026-02-09 06:38:34'),(185,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-09 06:58:21'),(186,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 06:58:25'),(187,1,'Tambah pembelian - No: SJ-20260209-002, Total: Rp 70.000','pembelian',NULL,'2026-02-09 06:59:27'),(188,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-09 07:04:13'),(189,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 07:04:15'),(190,1,'Tambah pembelian - No: SJ-20260209-003, Total: Rp 164.000','pembelian',NULL,'2026-02-09 07:05:34'),(191,1,'Tambah pembelian - No: SJ-20260209-004, Total: Rp 1.265.000','pembelian',NULL,'2026-02-09 07:30:23'),(192,1,'Tambah pembelian - No: SJ-20260209-005, Total: Rp 10.450.000','pembelian',NULL,'2026-02-09 07:41:32'),(193,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 11:42:35'),(194,1,'Penjualan baru - Struk: STR202602090024, Total: Rp 1.500','penjualan',NULL,'2026-02-09 12:10:43'),(195,1,'Penjualan baru - Struk: STR202602090025, Total: Rp 1.500','penjualan',NULL,'2026-02-09 12:11:01'),(196,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 12:46:33'),(197,1,'Penjualan baru - Struk: STR202602090026, Total: Rp 1.500','penjualan',NULL,'2026-02-09 13:07:29'),(198,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:28:28'),(199,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:31:37'),(200,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:39:52'),(201,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:44:32'),(202,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:45:13'),(203,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:46:56'),(204,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 13:56:51'),(205,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:02:44'),(206,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:07:57'),(207,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:10:25'),(208,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-09 14:10:54'),(209,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:16:57'),(210,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:18:42'),(211,1,'Penjualan baru - Struk: STR202602090027, Total: Rp 4.000','penjualan',NULL,'2026-02-09 14:24:47'),(212,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:28:50'),(213,1,'Penjualan baru - Struk: STR202602090028, Total: Rp 1.500','penjualan',NULL,'2026-02-09 14:29:01'),(214,1,'Penjualan baru - Struk: STR202602090029, Total: Rp 1.500','penjualan',NULL,'2026-02-09 14:29:16'),(215,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:33:59'),(216,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:37:10'),(217,1,'Penjualan baru - Struk: STR202602090030, Total: Rp 1.500','penjualan',NULL,'2026-02-09 14:41:41'),(218,1,'Penjualan baru - Struk: STR202602090031, Total: Rp 150.000','penjualan',NULL,'2026-02-09 14:42:22'),(219,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:49:55'),(220,1,'Penjualan baru - Struk: STR202602090032, Total: Rp 1.500','penjualan',NULL,'2026-02-09 14:56:53'),(221,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 14:57:09'),(222,1,'Penjualan baru - Struk: STR202602090033, Total: Rp 201.500','penjualan',NULL,'2026-02-09 15:01:13'),(223,1,'Penjualan baru - Struk: STR202602090035, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:04:16'),(224,1,'Penjualan baru - Struk: STR202602090036, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:07:54'),(225,1,'Penjualan baru - Struk: STR202602090037, Total: Rp 200.000','penjualan',NULL,'2026-02-09 15:08:26'),(226,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 15:18:40'),(227,1,'Penjualan baru - Struk: STR202602090038, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:18:51'),(228,1,'Penjualan baru - Struk: STR202602090039, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:25:50'),(229,1,'Penjualan baru - Struk: STR202602090040, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:26:23'),(230,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 15:28:26'),(231,1,'Penjualan baru - Struk: STR202602090041, Total: Rp 4.000','penjualan',NULL,'2026-02-09 15:28:40'),(232,1,'Penjualan baru - Struk: STR202602090042, Total: Rp 3.000','penjualan',NULL,'2026-02-09 15:32:48'),(233,1,'Penjualan baru - Struk: STR202602090043, Total: Rp 4.000','penjualan',NULL,'2026-02-09 15:37:34'),(234,1,'Penjualan baru - Struk: STR202602090044, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:38:18'),(235,1,'Penjualan baru - Struk: STR202602090045, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:38:54'),(236,1,'Penjualan baru - Struk: STR202602090046, Total: Rp 150.000','penjualan',NULL,'2026-02-09 15:40:07'),(237,1,'Penjualan baru - Struk: STR202602090047, Total: Rp 4.000','penjualan',NULL,'2026-02-09 15:40:53'),(238,1,'Penjualan baru - Struk: STR202602090048, Total: Rp 2.000','penjualan',NULL,'2026-02-09 15:42:08'),(239,1,'Penjualan baru - Struk: STR202602090049, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:42:30'),(240,1,'Penjualan baru - Struk: STR202602090050, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:47:05'),(241,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 15:47:22'),(242,1,'Penjualan baru - Struk: STR202602090051, Total: Rp 4.000','penjualan',NULL,'2026-02-09 15:47:34'),(243,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 15:51:03'),(244,1,'Penjualan baru - Struk: STR202602090052, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:51:18'),(245,1,'Penjualan baru - Struk: STR202602090053, Total: Rp 4.000','penjualan',NULL,'2026-02-09 15:59:20'),(246,1,'Penjualan baru - Struk: STR202602090054, Total: Rp 1.500','penjualan',NULL,'2026-02-09 15:59:45'),(247,1,'Penjualan baru - Struk: STR202602090055, Total: Rp 1.500','penjualan',NULL,'2026-02-09 16:04:10'),(248,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 16:09:42'),(249,1,'Penjualan baru - Struk: STR202602090056, Total: Rp 3.000','penjualan',NULL,'2026-02-09 16:10:27'),(250,1,'Penjualan baru - Struk: STR202602090057, Total: Rp 4.000','penjualan',NULL,'2026-02-09 16:15:19'),(251,1,'Penjualan baru - Struk: STR202602090058, Total: Rp 403.500','penjualan',NULL,'2026-02-09 16:19:19'),(252,1,'Penjualan baru - Struk: STR202602090061, Total: Rp 777.000','penjualan',NULL,'2026-02-09 16:23:43'),(253,1,'Penjualan baru - Struk: STR202602090070, Total: Rp 4.000','penjualan',NULL,'2026-02-09 16:27:46'),(254,1,'Penjualan baru - Struk: STR202602090071, Total: Rp 1.500','penjualan',NULL,'2026-02-09 16:35:24'),(255,1,'Penjualan baru - Struk: STR202602090072, Total: Rp 1.500','penjualan',NULL,'2026-02-09 16:37:23'),(256,1,'Login ke sistem - mardian','pengguna',1,'2026-02-09 16:43:25'),(257,1,'Penjualan baru - Struk: STR202602090073, Total: Rp 8.500','penjualan',NULL,'2026-02-09 16:43:46'),(258,1,'Penjualan baru - Struk: STR202602090076, Total: Rp 7.000','penjualan',NULL,'2026-02-09 16:46:42'),(259,1,'Penjualan baru - Struk: STR202602090078, Total: Rp 403.000','penjualan',NULL,'2026-02-09 16:49:13'),(260,1,'Penjualan baru - Struk: STR202602090080, Total: Rp 9.000','penjualan',NULL,'2026-02-09 16:51:29'),(261,1,'Penjualan baru - Struk: STR202602090083, Total: Rp 15.500','penjualan',NULL,'2026-02-09 16:55:08'),(262,1,'Penjualan baru - Struk: STR202602090087, Total: Rp 12.800','penjualan',NULL,'2026-02-09 16:56:45'),(263,1,'Login ke sistem - mardian','pengguna',1,'2026-02-11 11:48:05'),(264,1,'Penjualan baru - Struk: STR202602110001, Total: Rp 1.500','penjualan',NULL,'2026-02-11 11:48:41'),(265,1,'Penjualan baru - Struk: STR202602110002, Total: Rp 1.500','penjualan',NULL,'2026-02-11 11:52:01'),(266,1,'Penjualan baru - Struk: STR202602110003, Total: Rp 1.500','penjualan',NULL,'2026-02-11 11:59:03'),(267,1,'Login ke sistem - mardian','pengguna',1,'2026-02-11 11:59:31'),(268,1,'Penjualan baru - Struk: STR202602110004, Total: Rp 1.500','penjualan',NULL,'2026-02-11 11:59:45'),(269,1,'Penjualan baru - Struk: STR202602110005, Total: Rp 1.500','penjualan',NULL,'2026-02-11 12:11:00'),(270,1,'Penjualan baru - Struk: STR202602110006, Total: Rp 1.500','penjualan',NULL,'2026-02-11 12:11:27'),(271,1,'Penjualan baru - Struk: STR202602110007, Total: Rp 1.500','penjualan',NULL,'2026-02-11 12:23:34'),(272,1,'Login ke sistem - mardian','pengguna',1,'2026-02-11 12:29:36'),(273,1,'Penjualan baru - Struk: STR202602110008, Total: Rp 1.500','penjualan',NULL,'2026-02-11 12:29:51'),(274,1,'Penjualan baru - Struk: STR202602110009, Total: Rp 1.500','penjualan',NULL,'2026-02-11 12:30:20'),(275,1,'Penjualan baru - Struk: STR202602110010, Total: Rp 4.000','penjualan',NULL,'2026-02-11 12:34:55'),(276,1,'Penjualan baru - Struk: STR202602110011, Total: Rp 4.000','penjualan',NULL,'2026-02-11 12:38:50'),(277,1,'Penjualan baru - Struk: STR202602110012, Total: Rp 4.000','penjualan',NULL,'2026-02-11 12:39:34'),(278,1,'Login ke sistem - mardian','pengguna',1,'2026-02-11 12:48:53'),(279,1,'Penjualan baru - Struk: STR202602110013, Total: Rp 4.000','penjualan',NULL,'2026-02-11 12:49:10'),(280,1,'Login ke sistem - mardian','pengguna',1,'2026-02-11 12:59:57'),(281,1,'Penjualan baru - Struk: STR202602110014, Total: Rp 3.000','penjualan',NULL,'2026-02-11 13:00:13'),(282,1,'Penjualan baru - Struk: STR202602110015, Total: Rp 3.000','penjualan',NULL,'2026-02-11 13:03:06'),(283,1,'Penjualan baru - Struk: STR202602110016, Total: Rp 4.000','penjualan',NULL,'2026-02-11 13:03:48'),(284,1,'Penjualan baru - Struk: STR202602110017, Total: Rp 1.500','penjualan',NULL,'2026-02-11 13:04:15'),(285,1,'Penjualan baru - Struk: STR202602110018, Total: Rp 3.000','penjualan',NULL,'2026-02-11 13:12:42'),(286,1,'Login ke sistem - mardian','pengguna',1,'2026-02-14 02:36:47'),(287,1,'Penjualan baru - Struk: STR202602140001, Total: Rp 1.500','penjualan',NULL,'2026-02-14 02:43:55'),(288,1,'Penjualan baru - Struk: STR202602140002, Total: Rp 1.500','penjualan',NULL,'2026-02-14 02:46:57'),(289,1,'Penjualan baru - Struk: STR202602140003, Total: Rp 1.500','penjualan',NULL,'2026-02-14 02:53:26'),(290,1,'Login ke sistem - mardian','pengguna',1,'2026-02-14 03:02:11'),(291,1,'Penjualan baru - Struk: STR202602140004, Total: Rp 1.500','penjualan',NULL,'2026-02-14 03:02:39'),(292,1,'Penjualan baru - Struk: STR202602140005, Total: Rp 1.500','penjualan',NULL,'2026-02-14 03:03:36'),(293,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-14 03:07:58'),(294,1,'Login ke sistem - mardian','pengguna',1,'2026-02-14 03:08:01'),(295,1,'Penjualan baru - Struk: STR202602140006, Total: Rp 3.000','penjualan',NULL,'2026-02-14 03:08:14'),(296,1,'Login ke sistem - mardian','pengguna',1,'2026-02-14 03:12:38'),(297,1,'Penjualan baru - Struk: STR202602140007, Total: Rp 75.000','penjualan',NULL,'2026-02-14 03:22:19'),(298,1,'Login ke sistem - mardian','pengguna',1,'2026-02-18 07:35:05'),(299,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 02:58:40'),(300,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-19 03:12:44'),(301,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 03:12:58'),(302,1,'Tambah pembelian - No: SJ-20260219-001, Total: Rp 1.158.160','pembelian',NULL,'2026-02-19 03:27:38'),(303,1,'Tambah pembelian - No: SJ-20260219-002, Total: Rp 4.030.000','pembelian',NULL,'2026-02-19 03:35:21'),(304,1,'Tambah pembelian - No: SJ-20260219-003, Total: Rp 1.940.000','pembelian',NULL,'2026-02-19 03:39:23'),(305,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 03:41:55'),(306,1,'Tambah pembelian - No: SJ-20260219-004, Total: Rp 725.000','pembelian',NULL,'2026-02-19 03:42:26'),(307,1,'Tambah pembelian - No: SJ-20260219-005, Total: Rp 4.000','pembelian',NULL,'2026-02-19 03:58:57'),(308,1,'Tambah pembelian - No: SJ-20260219-006, Total: Rp 12.000','pembelian',NULL,'2026-02-19 04:14:49'),(309,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 04:21:25'),(310,1,'Penjualan baru - Struk: STR202602190001, Total: Rp 1.500','penjualan',NULL,'2026-02-19 04:40:19'),(311,1,'Penjualan baru - Struk: STR202602190002, Total: Rp 1.500','penjualan',NULL,'2026-02-19 04:50:40'),(312,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 05:00:04'),(313,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 05:10:18'),(314,1,'Login ke sistem - mardian','pengguna',1,'2026-02-19 05:58:43'),(315,1,'Login ke sistem - mardian','pengguna',1,'2026-02-20 14:16:55'),(316,1,'Login ke sistem - mardian','pengguna',1,'2026-02-20 14:52:26'),(317,1,'Membuat PO Barang #PO202602200001','po_barang',8,'2026-02-20 15:07:15'),(318,1,'Tambah pembelian - No: SJ-20260220-001, Total: Rp 132.000','pembelian',NULL,'2026-02-20 15:21:28'),(319,1,'Tambah pembelian - No: SJ-20260220-002, Total: Rp 758.000','pembelian',NULL,'2026-02-20 15:23:09'),(320,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 04:24:04'),(321,1,'Penjualan baru - Struk: STR202602210001, Total: Rp 1.500','penjualan',NULL,'2026-02-21 04:29:13'),(322,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 04:34:35'),(323,1,'Penjualan baru - Struk: STR202602210002, Total: Rp 1.500','penjualan',NULL,'2026-02-21 04:34:59'),(324,1,'Penjualan baru - Struk: STR202602210003, Total: Rp 1.500','penjualan',NULL,'2026-02-21 04:35:55'),(325,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-21 04:47:27'),(326,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 04:47:39'),(327,1,'Penjualan baru - Struk: STR202602210004, Total: Rp 1.500','penjualan',NULL,'2026-02-21 04:47:55'),(328,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 05:11:23'),(329,1,'Penjualan baru - Struk: STR202602210005, Total: Rp 1.500','penjualan',NULL,'2026-02-21 05:11:35'),(330,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 05:13:04'),(331,1,'Penjualan baru - Struk: STR202602210006, Total: Rp 1.500','penjualan',NULL,'2026-02-21 05:13:15'),(332,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 05:18:05'),(333,1,'Penjualan baru - Struk: STR202602210007, Total: Rp 150.000','penjualan',NULL,'2026-02-21 05:18:22'),(334,1,'Penjualan baru - Struk: STR202602210008, Total: Rp 1.500','penjualan',NULL,'2026-02-21 05:20:36'),(335,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 05:41:49'),(336,1,'Penjualan baru - Struk: STR202602210009, Total: Rp 1.500','penjualan',NULL,'2026-02-21 05:42:04'),(337,1,'Penjualan baru - Struk: STR202602210010, Total: Rp 3.000','penjualan',NULL,'2026-02-21 05:47:41'),(338,1,'Penjualan baru - Struk: STR202602210011, Total: Rp 1.500','penjualan',NULL,'2026-02-21 05:56:15'),(339,1,'Login ke sistem - mardian','pengguna',1,'2026-02-21 13:42:22'),(340,1,'Penjualan baru - Struk: STR202602210012, Total: Rp 4.000','penjualan',NULL,'2026-02-21 13:42:46'),(341,1,'Penjualan baru - Struk: STR202602210013, Total: Rp 1.500','penjualan',NULL,'2026-02-21 13:46:25'),(342,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 04:42:05'),(343,1,'Penjualan baru - Struk: STR202602220001, Total: Rp 1.500','penjualan',NULL,'2026-02-22 04:42:35'),(344,1,'Penjualan baru - Struk: STR202602220002, Total: Rp 3.000','penjualan',NULL,'2026-02-22 04:43:56'),(345,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 05:15:41'),(346,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 05:32:07'),(347,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 05:34:08'),(348,1,'Penjualan baru - Struk: STR202602220003, Total: Rp 1.500','penjualan',NULL,'2026-02-22 05:34:26'),(349,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 05:41:54'),(350,1,'Penjualan baru - Struk: STR202602220004, Total: Rp 1.500','penjualan',NULL,'2026-02-22 05:51:32'),(351,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 06:00:40'),(352,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 06:06:55'),(353,1,'Penjualan baru - Struk: STR202602220005, Total: Rp 150.000','penjualan',NULL,'2026-02-22 06:13:05'),(354,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 06:37:14'),(355,1,'Penjualan baru - Struk: STR202602220006, Total: Rp 300.000','penjualan',NULL,'2026-02-22 06:45:24'),(356,1,'Penjualan baru - Struk: STR202602220007, Total: Rp 150.000','penjualan',NULL,'2026-02-22 06:46:31'),(357,1,'Penjualan baru - Struk: STR202602220008, Total: Rp 1.500','penjualan',NULL,'2026-02-22 06:49:03'),(358,1,'Penjualan baru - Struk: STR202602220009, Total: Rp 3.000','penjualan',NULL,'2026-02-22 06:54:58'),(359,1,'Penjualan baru - Struk: STR202602220010, Total: Rp 4.000','penjualan',NULL,'2026-02-22 06:59:21'),(360,1,'Penjualan baru - Struk: STR202602220011, Total: Rp 3.000','penjualan',NULL,'2026-02-22 07:03:07'),(361,1,'Penjualan baru - Struk: STR202602220012, Total: Rp 3.000','penjualan',NULL,'2026-02-22 07:03:39'),(362,1,'Penjualan baru - Struk: STR202602220013, Total: Rp 1.500','penjualan',NULL,'2026-02-22 07:05:57'),(363,1,'Penjualan baru - Struk: STR202602220014, Total: Rp 201.500','penjualan',NULL,'2026-02-22 07:06:29'),(364,1,'Penjualan baru - Struk: STR202602220016, Total: Rp 200.000','penjualan',NULL,'2026-02-22 07:07:10'),(365,1,'Penjualan baru - Struk: STR202602220017, Total: Rp 1.500','penjualan',NULL,'2026-02-22 07:08:42'),(366,1,'Penjualan baru - Struk: STR202602220018, Total: Rp 150.000','penjualan',NULL,'2026-02-22 07:11:09'),(367,1,'Penjualan baru - Struk: STR202602220019, Total: Rp 150.000','penjualan',NULL,'2026-02-22 07:11:54'),(368,1,'Penjualan baru - Struk: STR202602220020, Total: Rp 200.000','penjualan',NULL,'2026-02-22 07:14:23'),(369,1,'Penjualan baru - Struk: STR202602220021, Total: Rp 4.000','penjualan',NULL,'2026-02-22 07:17:33'),(370,1,'Penjualan baru - Struk: STR202602220022, Total: Rp 1.500','penjualan',NULL,'2026-02-22 07:20:03'),(371,1,'Penjualan baru - Struk: STR202602220023, Total: Rp 3.000','penjualan',NULL,'2026-02-22 07:23:54'),(372,1,'Penjualan baru - Struk: STR202602220024, Total: Rp 120.000','penjualan',NULL,'2026-02-22 07:26:06'),(373,1,'Penjualan baru - Struk: STR202602220025, Total: Rp 3.000','penjualan',NULL,'2026-02-22 07:26:53'),(374,1,'Penjualan baru - Struk: STR202602220026, Total: Rp 1.500','penjualan',NULL,'2026-02-22 09:02:25'),(375,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 10:40:12'),(376,1,'Penjualan baru - Struk: STR202602220027, Total: Rp 120.000','penjualan',NULL,'2026-02-22 11:40:23'),(377,1,'Membuat PO Barang #PO202602220001','po_barang',9,'2026-02-22 12:28:08'),(378,1,'Membuat Pengiriman Antar Toko #PGR202602220001 dari cumpok ke pancasan','pengiriman_antar_toko',11,'2026-02-22 12:30:26'),(379,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-22 12:39:14'),(380,1,'Login ke sistem - mardian','pengguna',1,'2026-02-22 13:48:39'),(381,1,'Penjualan baru - Struk: STR202602220028, Total: Rp 120.000','penjualan',NULL,'2026-02-22 13:55:26'),(382,1,'Tambah pembelian - No: SJ-20260222-001, Total: Rp 335.600','pembelian',NULL,'2026-02-22 13:56:42'),(383,1,'Membuat PO Barang #PO202602220002','po_barang',10,'2026-02-22 14:02:11'),(384,1,'Membuat Pengiriman Antar Toko #PGR202602220002 dari Toko A ke Toko B','pengiriman_antar_toko',12,'2026-02-22 14:14:00'),(385,1,'Membuat PO Barang #PO202602220003','po_barang',11,'2026-02-22 14:14:55'),(386,1,'Membuat PO Barang #PO202602220004','po_barang',12,'2026-02-22 14:14:56'),(387,1,'Membuat PO Barang #PO202602220005','po_barang',13,'2026-02-22 14:16:16'),(388,1,'Membuat PO Barang #PO202602220006','po_barang',14,'2026-02-22 14:16:16'),(389,1,'Membuat Pengiriman Antar Toko #PGR202602220003 dari PANCASAN ke CIOMAS','pengiriman_antar_toko',13,'2026-02-22 14:18:44'),(390,1,'Membuat Pengiriman Antar Toko #PGR202602220004 dari PANCASAN ke CIOMAS','pengiriman_antar_toko',14,'2026-02-22 14:18:49'),(391,1,'Membuat PO Barang #PO202602220007','po_barang',15,'2026-02-22 14:21:14'),(392,1,'Membuat PO Barang #PO202602220008','po_barang',16,'2026-02-22 14:34:19'),(393,1,'Membuat PO Barang #PO202602220009','po_barang',17,'2026-02-22 14:35:20'),(394,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-22 14:49:03'),(395,1,'Login ke sistem - mardian','pengguna',1,'2026-02-24 22:54:00'),(396,1,'Login ke sistem - mardian','pengguna',1,'2026-02-24 23:34:30'),(397,1,'Logout dari sistem - mardian','pengguna',1,'2026-02-25 00:35:39'),(398,1,'Login ke sistem - mardian','pengguna',1,'2026-02-25 10:36:07'),(399,1,'Penjualan baru - Struk: STR202602250001, Total: Rp 3.000','penjualan',NULL,'2026-02-25 10:55:29'),(400,1,'Login ke sistem - mardian','pengguna',1,'2026-02-25 10:56:23'),(401,1,'Penjualan baru - Struk: STR202602250002, Total: Rp 150.000','penjualan',NULL,'2026-02-25 10:56:45'),(402,1,'Login ke sistem - mardian','pengguna',1,'2026-02-27 09:58:11'),(403,1,'Login ke sistem - mardian','pengguna',1,'2026-03-04 03:08:11'),(404,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 02:06:29'),(405,1,'Penjualan baru - Struk: STR202603050001, Total: Rp 3.000','penjualan',NULL,'2026-03-05 02:06:44'),(406,1,'Penjualan baru - Struk: STR202603050002, Total: Rp 5.000','penjualan',NULL,'2026-03-05 02:09:49'),(407,1,'Membuat Pengiriman Antar Toko #PGR202603050001 dari Toko A ke Toko B','pengiriman_antar_toko',15,'2026-03-05 02:12:28'),(408,1,'Membuat Pengiriman Antar Toko #PGR202603050002 dari Toko A ke Toko B','pengiriman_antar_toko',16,'2026-03-05 02:25:04'),(409,1,'Membuat Pengiriman Antar Toko #PGR202603050003 dari Toko A ke Toko B','pengiriman_antar_toko',17,'2026-03-05 02:28:57'),(410,1,'Membuat Pengiriman Antar Toko #PGR202603050004 dari Toko A ke Toko C','pengiriman_antar_toko',18,'2026-03-05 02:33:28'),(411,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-05 02:39:16'),(412,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 02:39:19'),(413,1,'Penjualan baru - Struk: STR202603050003, Total: Rp 3.000','penjualan',NULL,'2026-03-05 02:40:36'),(414,1,'Penjualan baru - Struk: STR202603050004, Total: Rp 14.200','penjualan',NULL,'2026-03-05 02:58:49'),(415,1,'Penjualan baru - Struk: STR202603050006, Total: Rp 138.000','penjualan',NULL,'2026-03-05 03:03:29'),(416,1,'Penjualan baru - Struk: STR202603050007, Total: Rp 31.000','penjualan',NULL,'2026-03-05 03:24:36'),(417,1,'Penjualan baru - Struk: STR202603050008, Total: Rp 140.000','penjualan',NULL,'2026-03-05 03:36:18'),(418,1,'Penjualan baru - Struk: STR202603050009, Total: Rp 150.000','penjualan',NULL,'2026-03-05 03:36:58'),(419,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 03:46:08'),(420,1,'Penjualan baru - Struk: STR202603050010, Total: Rp 3.000','penjualan',NULL,'2026-03-05 03:57:47'),(421,1,'Penjualan baru - Struk: STR202603050011, Total: Rp 3.000','penjualan',NULL,'2026-03-05 04:09:45'),(422,1,'Penjualan baru - Struk: STR202603050012, Total: Rp 5.000','penjualan',NULL,'2026-03-05 04:49:12'),(423,1,'Penjualan baru - Struk: STR202603050013, Total: Rp 3.000','penjualan',NULL,'2026-03-05 04:57:44'),(424,1,'Penjualan baru - Struk: STR202603050014, Total: Rp 4.200','penjualan',NULL,'2026-03-05 04:58:25'),(425,1,'Penjualan baru - Struk: STR202603050015, Total: Rp 4.200','penjualan',NULL,'2026-03-05 04:59:21'),(426,1,'Penjualan baru - Struk: STR202603050016, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:03:18'),(427,1,'Penjualan baru - Struk: STR202603050017, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:05:11'),(428,1,'Penjualan baru - Struk: STR202603050018, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:15:40'),(429,1,'Penjualan baru - Struk: STR202603050019, Total: Rp 5.000','penjualan',NULL,'2026-03-05 05:22:48'),(430,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 05:41:21'),(431,1,'Penjualan baru - Struk: STR202603050020, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:41:48'),(432,1,'Penjualan baru - Struk: STR202603050021, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:52:09'),(433,1,'Penjualan baru - Struk: STR202603050022, Total: Rp 200.000','penjualan',NULL,'2026-03-05 05:57:30'),(434,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 05:58:22'),(435,1,'Penjualan baru - Struk: STR202603050023, Total: Rp 5.000','penjualan',NULL,'2026-03-05 05:58:50'),(436,1,'Penjualan baru - Struk: STR202603050024, Total: Rp 3.000','penjualan',NULL,'2026-03-05 05:59:18'),(437,1,'Penjualan baru - Struk: STR202603050025, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:00:28'),(438,1,'Penjualan baru - Struk: STR202603050026, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:02:49'),(439,1,'Penjualan baru - Struk: STR202603050027, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:03:15'),(440,1,'Penjualan baru - Struk: STR202603050028, Total: Rp 36.000','penjualan',NULL,'2026-03-05 06:06:35'),(441,1,'Login ke sistem - mardian','pengguna',1,'2026-03-05 06:07:10'),(442,1,'Penjualan baru - Struk: STR202603050029, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:07:21'),(443,1,'Penjualan baru - Struk: STR202603050030, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:10:02'),(444,1,'Penjualan baru - Struk: STR202603050031, Total: Rp 3.000','penjualan',NULL,'2026-03-05 06:11:54'),(445,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 03:23:06'),(446,1,'Tambah pembelian - No: SJ-20260309-001, Total: Rp 13.680.000','pembelian',NULL,'2026-03-09 03:28:44'),(447,1,'Penjualan baru - Struk: STR202603090001, Total: Rp 4.900','penjualan',NULL,'2026-03-09 03:31:30'),(448,1,'Tambah pengeluaran - No: PGR202603090001, Kategori: Transportasi, Jumlah: Rp 50.000','pengeluaran',NULL,'2026-03-09 03:33:11'),(449,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 08:23:26'),(450,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 13:43:17'),(451,1,'Penjualan baru - Struk: STR202603090002, Total: Rp 3.000','penjualan',NULL,'2026-03-09 13:44:00'),(452,1,'Penjualan baru - Struk: STR202603090003, Total: Rp 3.000','penjualan',NULL,'2026-03-09 13:47:29'),(453,1,'Penjualan baru - Struk: STR202603090004, Total: Rp 7.000','penjualan',NULL,'2026-03-09 14:13:32'),(454,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 14:27:36'),(455,1,'Penjualan baru - Struk: STR202603090005, Total: Rp 4.200','penjualan',NULL,'2026-03-09 14:27:52'),(456,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 14:30:04'),(457,1,'Penjualan baru - Struk: STR202603090006, Total: Rp 2.000','penjualan',NULL,'2026-03-09 14:30:19'),(458,1,'Penjualan baru - Struk: STR202603090007, Total: Rp 4.200','penjualan',NULL,'2026-03-09 14:34:51'),(459,1,'Penjualan baru - Struk: STR202603090008, Total: Rp 25.000','penjualan',NULL,'2026-03-09 14:38:52'),(460,1,'Penjualan baru - Struk: STR202603090009, Total: Rp 4.200','penjualan',NULL,'2026-03-09 14:41:11'),(461,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 14:49:26'),(462,1,'Penjualan baru - Struk: STR202603090010, Total: Rp 2.000','penjualan',NULL,'2026-03-09 14:49:37'),(463,1,'Penjualan baru - Struk: STR202603090011, Total: Rp 4.200','penjualan',NULL,'2026-03-09 14:57:09'),(464,1,'Penjualan baru - Struk: STR202603090012, Total: Rp 5.000','penjualan',NULL,'2026-03-09 15:01:52'),(465,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 15:11:55'),(466,1,'Penjualan baru - Struk: STR202603090013, Total: Rp 4.200','penjualan',NULL,'2026-03-09 15:12:06'),(467,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 15:41:55'),(468,1,'Penjualan baru - Struk: STR202603090014, Total: Rp 5.000','penjualan',NULL,'2026-03-09 15:42:10'),(469,1,'Penjualan baru - Struk: STR202603090015, Total: Rp 4.200','penjualan',NULL,'2026-03-09 15:43:41'),(470,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 15:54:44'),(471,1,'Penjualan baru - Struk: STR202603090016, Total: Rp 5.000','penjualan',NULL,'2026-03-09 15:54:55'),(472,1,'Penjualan baru - Struk: STR202603090017, Total: Rp 5.000','penjualan',NULL,'2026-03-09 15:55:20'),(473,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 16:05:35'),(474,1,'Penjualan baru - Struk: STR202603090018, Total: Rp 4.200','penjualan',NULL,'2026-03-09 16:05:46'),(475,1,'Penjualan baru - Struk: STR202603090019, Total: Rp 5.000','penjualan',NULL,'2026-03-09 16:06:57'),(476,1,'Penjualan baru - Struk: STR202603090020, Total: Rp 5.000','penjualan',NULL,'2026-03-09 16:16:08'),(477,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 16:24:34'),(478,1,'Penjualan baru - Struk: STR202603090021, Total: Rp 150.000','penjualan',NULL,'2026-03-09 16:24:45'),(479,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 16:26:15'),(480,1,'Penjualan baru - Struk: STR202603090022, Total: Rp 200.000','penjualan',NULL,'2026-03-09 16:26:41'),(481,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 16:30:09'),(482,1,'Penjualan baru - Struk: STR202603090023, Total: Rp 2.000','penjualan',NULL,'2026-03-09 16:30:37'),(483,1,'Penjualan baru - Struk: STR202603090024, Total: Rp 200.000','penjualan',NULL,'2026-03-09 16:36:49'),(484,1,'Penjualan baru - Struk: STR202603090025, Total: Rp 150.000','penjualan',NULL,'2026-03-09 16:44:36'),(485,1,'Login ke sistem - mardian','pengguna',1,'2026-03-09 16:45:16'),(486,1,'Penjualan baru - Struk: STR202603090026, Total: Rp 150.000','penjualan',NULL,'2026-03-09 16:45:27'),(487,1,'Penjualan baru - Struk: STR202603090001, Total: Rp 425.000','penjualan',NULL,'2026-03-09 17:20:45'),(488,1,'Penjualan baru - Struk: STR202603090004, Total: Rp 750.000','penjualan',NULL,'2026-03-09 17:26:46'),(489,1,'Penjualan baru - Struk: STR202603090007, Total: Rp 12.000','penjualan',NULL,'2026-03-09 17:32:05'),(490,1,'Penjualan baru - Struk: STR202603090009, Total: Rp 555.000','penjualan',NULL,'2026-03-09 17:36:40'),(491,1,'Penjualan baru - Struk: STR202603090012, Total: Rp 60.500','penjualan',NULL,'2026-03-09 17:38:06'),(492,1,'Penjualan baru - Struk: STR202603090015, Total: Rp 12.000','penjualan',NULL,'2026-03-09 17:41:55'),(493,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 01:49:30'),(494,1,'Penjualan baru - Struk: STR202603100017, Total: Rp 5.000','penjualan',NULL,'2026-03-10 01:49:47'),(495,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:04:13'),(496,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:22:24'),(497,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:42:47'),(498,1,'Penjualan baru - Struk: STR202603100018, Total: Rp 150.000','penjualan',NULL,'2026-03-10 02:48:29'),(499,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:53:31'),(500,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:55:34'),(501,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 02:58:29'),(502,1,'Penjualan baru - Struk: STR202603100019, Total: Rp 5.000','penjualan',NULL,'2026-03-10 03:03:19'),(503,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 03:24:06'),(504,1,'Penjualan baru - Struk: STR202603100020, Total: Rp 5.000','penjualan',NULL,'2026-03-10 03:24:19'),(505,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 03:42:47'),(506,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 03:48:10'),(507,1,'Penjualan baru - Struk: STR202603100021, Total: Rp 575.000','penjualan',NULL,'2026-03-10 04:02:56'),(508,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 05:12:37'),(509,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 05:31:53'),(510,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 10:44:10'),(511,1,'Penjualan baru - Struk: STR202603100024, Total: Rp 5.000','penjualan',NULL,'2026-03-10 10:44:29'),(512,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 10:49:41'),(513,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 10:50:33'),(514,1,'Penjualan baru - Struk: STR202603100025, Total: Rp 5.000','penjualan',NULL,'2026-03-10 10:50:44'),(515,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 10:55:13'),(516,1,'Penjualan baru - Struk: STR202603100026, Total: Rp 5.000','penjualan',NULL,'2026-03-10 10:55:25'),(517,1,'Penjualan baru - Struk: STR202603100027, Total: Rp 5.000','penjualan',NULL,'2026-03-10 10:58:41'),(518,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:10:30'),(519,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 11:10:48'),(520,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:11:09'),(521,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 11:40:20'),(522,3,'Login ke sistem - hanif','pengguna',3,'2026-03-10 11:40:27'),(523,3,'Logout dari sistem - hanif','pengguna',3,'2026-03-10 11:40:51'),(524,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:40:56'),(525,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 11:45:17'),(526,3,'Login ke sistem - hanif','pengguna',3,'2026-03-10 11:45:31'),(527,3,'Login ke sistem - hanif','pengguna',3,'2026-03-10 11:46:11'),(528,3,'Login ke sistem - hanif','pengguna',3,'2026-03-10 11:46:31'),(529,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:47:30'),(530,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 11:48:20'),(531,3,'Login ke sistem - hanif','pengguna',3,'2026-03-10 11:48:27'),(532,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:52:52'),(533,3,'Logout dari sistem - hanif','pengguna',3,'2026-03-10 11:56:07'),(534,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 11:56:19'),(535,1,'Login ke sistem - mardian','pengguna',1,'2026-03-10 12:23:20'),(536,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-10 12:27:55'),(537,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 09:12:39'),(538,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 09:12:57'),(539,1,'Penjualan baru - Struk: STR202603110001, Total: Rp 150.000','penjualan',NULL,'2026-03-11 09:19:36'),(540,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 09:42:11'),(541,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 09:42:29'),(542,1,'Penjualan baru - Struk: STR202603110002, Total: Rp 5.000','penjualan',NULL,'2026-03-11 09:43:39'),(543,1,'Penjualan baru - Struk: STR202603110003, Total: Rp 5.000','penjualan',NULL,'2026-03-11 09:46:13'),(544,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 09:53:47'),(545,1,'Penjualan baru - Struk: STR202603110004, Total: Rp 150.000','penjualan',NULL,'2026-03-11 09:54:24'),(546,1,'Penjualan baru - Struk: STR202603110005, Total: Rp 200.000','penjualan',NULL,'2026-03-11 09:55:37'),(547,1,'Penjualan baru - Struk: STR202603110006, Total: Rp 400.000','penjualan',NULL,'2026-03-11 09:59:21'),(548,1,'Penjualan baru - Struk: STR202603110007, Total: Rp 7.000','penjualan',NULL,'2026-03-11 10:02:56'),(549,1,'Penjualan baru - Struk: STR202603110008, Total: Rp 75.000','penjualan',NULL,'2026-03-11 10:04:51'),(550,1,'Penjualan baru - Struk: STR202603110009, Total: Rp 409.500','penjualan',NULL,'2026-03-11 10:08:05'),(551,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 10:08:41'),(552,1,'Penjualan baru - Struk: STR202603110012, Total: Rp 355.000','penjualan',NULL,'2026-03-11 10:09:21'),(553,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 10:17:17'),(554,1,'Penjualan baru - Struk: STR202603110015, Total: Rp 14.500','penjualan',NULL,'2026-03-11 10:17:50'),(555,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 10:18:27'),(556,1,'Penjualan baru - Struk: STR202603110018, Total: Rp 155.000','penjualan',NULL,'2026-03-11 10:18:42'),(557,1,'Penjualan baru - Struk: STR202603110020, Total: Rp 5.000','penjualan',NULL,'2026-03-11 10:19:43'),(558,1,'Penjualan baru - Struk: STR202603110021, Total: Rp 7.000','penjualan',NULL,'2026-03-11 10:21:38'),(559,1,'Penjualan baru - Struk: STR202603110022, Total: Rp 7.000','penjualan',NULL,'2026-03-11 10:26:38'),(560,1,'Penjualan baru - Struk: STR202603110023, Total: Rp 5.000','penjualan',NULL,'2026-03-11 10:51:43'),(561,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 10:54:15'),(562,1,'Penjualan baru - Struk: STR202603110025, Total: Rp 212.000','penjualan',NULL,'2026-03-11 10:54:41'),(563,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 10:59:03'),(564,1,'Penjualan baru - Struk: STR202603110029, Total: Rp 475.000','penjualan',NULL,'2026-03-11 10:59:24'),(565,1,'Penjualan baru - Struk: STR202603110031, Total: Rp 605.000','penjualan',NULL,'2026-03-11 11:00:19'),(566,1,'Penjualan baru - Struk: STR202603110034, Total: Rp 20.800','penjualan',NULL,'2026-03-11 11:02:24'),(567,1,'Penjualan baru - Struk: STR202603110036, Total: Rp 202.500','penjualan',NULL,'2026-03-11 11:04:30'),(568,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 11:30:30'),(569,1,'Penjualan baru - Struk: STR202603110038, Total: Rp 352.000','penjualan',NULL,'2026-03-11 11:31:31'),(570,1,'Penjualan baru - Struk: STR202603110041, Total: Rp 610.000','penjualan',NULL,'2026-03-11 11:33:59'),(571,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 12:00:08'),(572,1,'Penjualan baru - Struk: STR202603110044, Total: Rp 17.000','penjualan',NULL,'2026-03-11 12:05:06'),(573,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-11 12:21:29'),(574,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 12:21:32'),(575,1,'Penjualan baru - Struk: STR202603110046, Total: Rp 155.000','penjualan',NULL,'2026-03-11 12:21:57'),(576,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-11 13:27:17'),(577,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 13:27:24'),(578,1,'Penjualan baru - Struk: STR202603110048, Total: Rp 602.000','penjualan',NULL,'2026-03-11 13:56:15'),(579,1,'Penjualan baru - Struk: STR202603110051, Total: Rp 407.000','penjualan',NULL,'2026-03-11 13:58:14'),(580,1,'Penjualan baru - Struk: STR202603110054, Total: Rp 92.000','penjualan',NULL,'2026-03-11 13:59:57'),(581,1,'Penjualan baru - Struk: STR202603110056, Total: Rp 8.000','penjualan',NULL,'2026-03-11 14:32:25'),(582,1,'Penjualan baru - Struk: STR202603110058, Total: Rp 762.000','penjualan',NULL,'2026-03-11 14:34:19'),(583,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 15:50:55'),(584,1,'Penjualan baru - Struk: STR202603110063, Total: Rp 5.000','penjualan',NULL,'2026-03-11 16:03:12'),(585,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 16:10:28'),(586,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 22:26:00'),(587,1,'Penjualan baru - Struk: STR202603110001, Total: Rp 80.000','penjualan',NULL,'2026-03-11 22:30:11'),(588,1,'Penjualan baru - Struk: STR202603110003, Total: Rp 405.000','penjualan',NULL,'2026-03-11 22:55:39'),(589,1,'Penjualan baru - Struk: STR202603110005, Total: Rp 53.000','penjualan',NULL,'2026-03-11 22:58:46'),(590,1,'Penjualan baru - Struk: STR202603110007, Total: Rp 380.500','penjualan',NULL,'2026-03-11 23:27:06'),(591,1,'Penjualan baru - Struk: STR202603110012, Total: Rp 485.000','penjualan',NULL,'2026-03-11 23:49:33'),(592,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-11 23:57:23'),(593,1,'Login ke sistem - mardian','pengguna',1,'2026-03-11 23:57:28'),(594,1,'Penjualan baru - Struk: STR202603110014, Total: Rp 470.000','penjualan',NULL,'2026-03-11 23:59:22'),(595,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-12 00:40:48'),(596,1,'Login ke sistem - mardian','pengguna',1,'2026-03-12 00:41:00'),(597,1,'Login ke sistem - mardian','pengguna',1,'2026-03-12 01:07:20'),(598,1,'Login ke sistem - mardian','pengguna',1,'2026-03-12 01:14:03'),(599,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 03:25:59'),(600,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-14 03:40:22'),(601,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 03:40:29'),(602,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 03:45:45'),(603,2,'Retur Penjualan','Menambahkan retur penjualan RTP202603140001 untuk struk STR202603110014 - Rp 1.500.000',NULL,'2026-03-14 03:50:40'),(604,2,'Retur Penjualan','Menambahkan retur penjualan RTP202603140002 untuk struk STR202603110012 - Rp 4.000.000',NULL,'2026-03-14 03:52:45'),(605,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 04:41:25'),(606,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-14 04:42:52'),(607,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 04:42:56'),(608,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-14 04:43:30'),(609,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 04:43:33'),(610,2,'Tambah pengeluaran - No: PGR202603140001, Kategori: beli makan, Jumlah: Rp 50.000','pengeluaran',NULL,'2026-03-14 05:00:23'),(611,2,'Penjualan baru - Struk: STR202603140001, Total: Rp 205.000','penjualan',NULL,'2026-03-14 05:01:28'),(612,2,'Tambah supplier - INDOMARCO','supplier',5,'2026-03-14 05:05:02'),(613,2,'Tambah pembelian - No: SJ-20260314-001, Total: Rp 600.000','pembelian',NULL,'2026-03-14 05:19:22'),(614,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-14 05:20:20'),(615,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 05:20:24'),(616,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-14 05:33:20'),(617,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 05:33:24'),(618,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-14 05:33:56'),(619,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 05:33:59'),(620,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 05:35:01'),(621,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 05:46:43'),(622,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-14 05:47:04'),(623,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 05:47:16'),(624,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-14 06:00:08'),(625,2,'Login ke sistem - ammar','pengguna',2,'2026-03-14 06:00:16'),(626,2,'Hapus PO Barang - PO202602030001','po_barang',2,'2026-03-14 06:14:25'),(627,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-14 06:14:28'),(628,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 06:14:36'),(629,1,'Login ke sistem - mardian','pengguna',1,'2026-03-14 06:43:28'),(630,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-14 06:46:28'),(631,1,'Login ke sistem - mardian','pengguna',1,'2026-03-16 02:28:35'),(632,1,'Login ke sistem - mardian','pengguna',1,'2026-03-16 02:53:32'),(633,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-16 03:06:02'),(634,3,'Login ke sistem - hanif','pengguna',3,'2026-03-16 03:06:11'),(635,3,'Tambah pembelian - No: SJ-20260316-001, Total: Rp 30.000','pembelian',NULL,'2026-03-16 03:06:57'),(636,3,'Logout dari sistem - hanif','pengguna',3,'2026-03-16 03:07:56'),(637,2,'Login ke sistem - ammar','pengguna',2,'2026-03-16 03:08:04'),(638,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-16 03:08:25'),(639,1,'Login ke sistem - mardian','pengguna',1,'2026-03-16 03:08:33'),(640,1,'Tambah retur pembelian - RTP202603160001 untuk nomor SJ-20260309-001 (Rp 144.000) | Stok -1','retur_pembelian',1,'2026-03-16 03:18:05'),(641,1,'Login ke sistem - mardian','pengguna',1,'2026-03-16 03:31:16'),(642,1,'Tolak retur penjualan - RTP202603140002 dari struk STR202603110012 (Rp 4.000.000)','retur_penjualan',2,'2026-03-16 03:39:40'),(643,1,'Setujui retur penjualan - RTP202603140001 dari struk STR202603110014 (Rp 150.000)','retur_penjualan',1,'2026-03-16 04:06:34'),(644,1,'Tambah retur penjualan - RTP202603160001 untuk struk STR202603110007 (Rp 200.000) | Stok +1','retur_penjualan',3,'2026-03-16 04:08:49'),(645,1,'Setujui retur penjualan - RTP202603160001 dari struk STR202603110007 (Rp 200.000)','retur_penjualan',3,'2026-03-16 04:09:19'),(646,1,'Tambah penyesuaian stok - roma sandwitch butter (2 kurang)','penyesuaian_stok',2,'2026-03-16 04:18:45'),(647,1,'Tambah penyesuaian stok - air galon besar le mineral (2 tambah)','penyesuaian_stok',3,'2026-03-16 05:41:09'),(648,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:23:13'),(649,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:29:10'),(650,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:30:18'),(651,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:44:12'),(652,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:47:04'),(653,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:47:23'),(654,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 01:58:28'),(655,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 02:06:55'),(656,2,'Login ke sistem - ammar','pengguna',2,'2026-03-17 02:20:13'),(657,2,'Logout dari sistem - ammar','pengguna',2,'2026-03-17 02:20:20'),(658,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 02:20:22'),(659,1,'Login ke sistem - mardian','pengguna',1,'2026-03-17 02:49:23'),(660,1,'Login ke sistem - mardian','pengguna',1,'2026-03-18 08:01:29'),(661,1,'Login ke sistem - mardian','pengguna',1,'2026-03-18 08:13:57'),(662,1,'Login ke sistem - mardian','pengguna',1,'2026-03-18 08:42:12'),(663,1,'Hapus retur penjualan - RTP202603160001','retur_penjualan',3,'2026-03-18 08:42:40'),(664,1,'Hapus retur penjualan - RTP202603140002','retur_penjualan',2,'2026-03-18 08:42:43'),(665,1,'Hapus retur penjualan - RTP202603140001','retur_penjualan',1,'2026-03-18 08:42:46'),(666,1,'Hapus retur pembelian - RTP202603160001','retur_pembelian',1,'2026-03-18 08:43:04'),(667,1,'Login ke sistem - mardian','pengguna',1,'2026-03-18 09:10:14'),(668,1,'Tambah retur penjualan - RTP202603180001 untuk struk STR202603090001 (Rp 4.875) | Stok +1','retur_penjualan',4,'2026-03-18 09:21:00'),(669,1,'Setujui retur penjualan - RTP202603180001 dari struk STR202603090001 (Rp 4.875)','retur_penjualan',4,'2026-03-18 09:21:07'),(670,1,'Penjualan baru - Struk: STR202603180001, Total: Rp 485.200','penjualan',NULL,'2026-03-18 09:22:07'),(671,1,'Tambah retur penjualan - RTP202603180002 untuk struk STR202603180001 (Rp 300.000) | Stok +1','retur_penjualan',5,'2026-03-18 09:23:00'),(672,1,'Setujui retur penjualan - RTP202603180002 dari struk STR202603180001 (Rp 300.000)','retur_penjualan',5,'2026-03-18 09:23:08'),(673,1,'Login ke sistem - mardian','pengguna',1,'2026-03-19 02:24:39'),(674,1,'Penjualan baru - Struk: STR202603190001, Total: Rp 150.000','penjualan',NULL,'2026-03-19 02:25:27'),(675,1,'Penjualan baru - Struk: STR202603190002, Total: Rp 425.000','penjualan',NULL,'2026-03-19 02:26:23'),(676,1,'Penjualan baru - Struk: STR202603190005, Total: Rp 155.000','penjualan',NULL,'2026-03-19 02:31:40'),(677,1,'Penjualan baru - Struk: STR202603190007, Total: Rp 875.000','penjualan',NULL,'2026-03-19 02:32:43'),(678,1,'Penjualan baru - Struk: STR202603190009, Total: Rp 550.000','penjualan',NULL,'2026-03-19 02:35:03'),(679,1,'Hapus pengeluaran - No: PGR202603140001, Kategori: beli makan','pengeluaran',NULL,'2026-03-19 02:40:25'),(680,1,'Hapus pengeluaran - No: PGR202603090001, Kategori: Transportasi','pengeluaran',NULL,'2026-03-19 02:40:28'),(681,1,'Hapus supplier - INDOMARCO','supplier',5,'2026-03-19 02:41:17'),(682,1,'Edit supplier - CIOMAS','supplier',4,'2026-03-19 02:41:26'),(683,1,'Edit supplier - PANCASAN','supplier',1,'2026-03-19 02:41:35'),(684,1,'Edit supplier - CIOMAS','supplier',4,'2026-03-19 02:41:46'),(685,1,'Edit supplier - CIOMAS','supplier',4,'2026-03-19 02:41:52'),(686,1,'Tambah supplier - CUMPOK','supplier',6,'2026-03-19 02:42:02'),(687,1,'Edit pengguna - ZIHAN (user)','pengguna',2,'2026-03-19 02:43:08'),(688,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-19 02:44:53'),(689,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 02:45:09'),(690,2,'Hapus PO Barang - PO202602220001','po_barang',9,'2026-03-19 02:45:53'),(691,2,'Hapus PO Barang - PO202602220002','po_barang',10,'2026-03-19 02:45:57'),(692,2,'Hapus PO Barang - PO202602220003','po_barang',11,'2026-03-19 02:46:01'),(693,2,'Hapus PO Barang - PO202602220005','po_barang',13,'2026-03-19 02:46:04'),(694,2,'Hapus PO Barang - PO202602220006','po_barang',14,'2026-03-19 02:46:08'),(695,2,'Hapus PO Barang - PO202602220007','po_barang',15,'2026-03-19 02:46:11'),(696,2,'Hapus PO Barang - PO202602220009','po_barang',17,'2026-03-19 02:46:15'),(697,2,'Hapus PO Barang - PO202602200001','po_barang',8,'2026-03-19 02:46:18'),(698,2,'Hapus PO Barang - PO202602090001','po_barang',6,'2026-03-19 02:46:21'),(699,2,'Hapus PO Barang - PO202602090002','po_barang',7,'2026-03-19 02:46:25'),(700,2,'Hapus PO Barang - PO202602040001','po_barang',3,'2026-03-19 02:46:28'),(701,2,'Hapus PO Barang - PO202602040002','po_barang',4,'2026-03-19 02:46:31'),(702,2,'Logout dari sistem - ZIHAN','pengguna',2,'2026-03-19 02:47:30'),(703,1,'Login ke sistem - mardian','pengguna',1,'2026-03-19 02:47:38'),(704,1,'Tambah produk - [BR001] MANGKOK 20kg','produk',17,'2026-03-19 02:50:15'),(705,1,'Tambah produk - [BR002] BELALANG 10kg','produk',20,'2026-03-19 02:53:18'),(706,1,'Tambah produk - [BR003] PW SN 20kg','produk',22,'2026-03-19 02:55:58'),(707,1,'Tambah produk - [BR004] AP CIANJUR 25kg','produk',23,'2026-03-19 02:56:44'),(708,1,'Tambah produk - [BR005] KELAPA 50kg','produk',24,'2026-03-19 02:57:51'),(709,1,'Tambah produk - [BR006] BELALANG 25kg','produk',25,'2026-03-19 02:59:28'),(710,1,'Tambah produk - [BR007] DS A 50kg','produk',26,'2026-03-19 03:00:22'),(711,1,'Tambah produk - [BR008] JAMBU 50kg','produk',27,'2026-03-19 03:01:55'),(712,1,'Tambah produk - [BR009] BELALANG 50kg','produk',28,'2026-03-19 03:02:46'),(713,1,'Tambah produk - [BR010] DS 50KG','produk',29,'2026-03-19 03:03:38'),(714,1,'Tambah pelanggan - [PLG0001] BAPAK AMIEN','pelanggan',7,'2026-03-19 03:04:07'),(715,1,'Tambah pelanggan - [PLG0002] LULU','pelanggan',8,'2026-03-19 03:04:20'),(716,1,'Tambah pelanggan - [PLG0003] BAPAK YADI','pelanggan',9,'2026-03-19 03:05:11'),(717,1,'Tambah pelanggan - [PLG0004] BAPAK MULYA','pelanggan',10,'2026-03-19 03:05:22'),(718,1,'Tambah pelanggan - [PLG0005] BAPAK ACIM','pelanggan',11,'2026-03-19 03:08:35'),(719,1,'Tambah pelanggan - [PLG0006] SAGITA','pelanggan',12,'2026-03-19 03:08:49'),(720,1,'Penjualan baru - Struk: STR202603190001, Total: Rp 310.000','penjualan',NULL,'2026-03-19 03:10:31'),(721,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-19 03:11:05'),(722,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 03:11:27'),(723,2,'Penjualan baru - Struk: STR202603190002, Total: Rp 160.000','penjualan',NULL,'2026-03-19 03:11:58'),(724,2,'Penjualan baru - Struk: STR202603190003, Total: Rp 310.000','penjualan',NULL,'2026-03-19 03:13:26'),(725,2,'Penjualan baru - Struk: STR202603190004, Total: Rp 1.240.000','penjualan',NULL,'2026-03-19 03:16:21'),(726,1,'Login ke sistem - mardian','pengguna',1,'2026-03-19 03:32:38'),(727,1,'Edit pengguna - ZIHAN (admin)','pengguna',2,'2026-03-19 03:32:48'),(728,1,'Logout dari sistem - mardian','pengguna',1,'2026-03-19 03:33:55'),(729,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 03:34:01'),(730,2,'Logout dari sistem - ZIHAN','pengguna',2,'2026-03-19 03:36:33'),(731,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 03:36:40'),(732,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 03:37:24'),(733,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 03:41:33'),(734,2,'Penjualan baru - Struk: STR202603190005, Total: Rp 730.000','penjualan',NULL,'2026-03-19 04:23:28'),(735,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 04:24:12'),(736,2,'Penjualan baru - Struk: STR202603190006, Total: Rp 1.440.000','penjualan',NULL,'2026-03-19 04:26:26'),(737,2,'Penjualan baru - Struk: STR202603190007, Total: Rp 320.000','penjualan',NULL,'2026-03-19 04:28:52'),(738,2,'Penjualan baru - Struk: STR202603190008, Total: Rp 160.000','penjualan',NULL,'2026-03-19 04:30:08'),(739,2,'Penjualan baru - Struk: STR202603190009, Total: Rp 720.000','penjualan',NULL,'2026-03-19 05:17:00'),(740,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-19 05:26:39'),(741,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 00:46:02'),(742,2,'Penjualan baru - Struk: STR202603250001, Total: Rp 160.000','penjualan',NULL,'2026-03-25 00:51:18'),(743,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 00:52:44'),(744,2,'Tambah retur penjualan - RTP202603250001 untuk struk STR202603250001 (Rp 160.000) | Stok +1','retur_penjualan',6,'2026-03-25 01:25:07'),(745,2,'Hapus retur penjualan - RTP202603250001','retur_penjualan',6,'2026-03-25 01:26:25'),(746,2,'Penjualan baru - Struk: STR202603250002, Total: Rp 330.000','penjualan',NULL,'2026-03-25 01:47:04'),(747,2,'Penjualan baru - Struk: STR202603250003, Total: Rp 660.000','penjualan',NULL,'2026-03-25 01:56:23'),(748,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:10:22'),(749,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:11:49'),(750,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:12:59'),(751,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:15:07'),(752,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:44:05'),(753,2,'Penjualan baru - Struk: STR202603250004, Total: Rp 310.000','penjualan',NULL,'2026-03-25 02:44:29'),(754,2,'Penjualan baru - Struk: STR202603250005, Total: Rp 310.000','penjualan',NULL,'2026-03-25 02:45:45'),(755,2,'Penjualan baru - Struk: STR202603250006, Total: Rp 390.000','penjualan',NULL,'2026-03-25 02:51:14'),(756,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 02:59:40'),(757,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 03:49:51'),(758,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 03:52:34'),(759,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 03:58:48'),(760,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 04:28:26'),(761,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-25 05:06:20'),(762,2,'Penjualan baru - Struk: STR202603250007, Total: Rp 720.000','penjualan',NULL,'2026-03-25 05:11:50'),(763,2,'Penjualan baru - Struk: STR202603250008, Total: Rp 330.000','penjualan',NULL,'2026-03-25 05:31:07'),(764,2,'Penjualan baru - Struk: STR202603250009, Total: Rp 720.000','penjualan',NULL,'2026-03-25 05:45:49'),(765,2,'Penjualan baru - Struk: STR202603250010, Total: Rp 310.000','penjualan',NULL,'2026-03-25 07:39:26'),(766,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-26 00:16:01'),(767,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-26 00:19:59'),(768,2,'Penjualan baru - Struk: STR202603260001, Total: Rp 765.000','penjualan',NULL,'2026-03-26 01:07:24'),(769,2,'Penjualan baru - Struk: STR202603260002, Total: Rp 1.530.000','penjualan',NULL,'2026-03-26 01:10:17'),(770,2,'Penjualan baru - Struk: STR202603260003, Total: Rp 330.000','penjualan',NULL,'2026-03-26 01:44:39'),(771,2,'Tambah produk - [BR011] DS B','produk',30,'2026-03-26 03:17:30'),(772,2,'Penjualan baru - Struk: STR202603260004, Total: Rp 330.000','penjualan',NULL,'2026-03-26 03:25:56'),(773,2,'Penjualan baru - Struk: STR202603260005, Total: Rp 330.000','penjualan',NULL,'2026-03-26 05:01:00'),(774,2,'Penjualan baru - Struk: STR202603260006, Total: Rp 1.530.000','penjualan',NULL,'2026-03-26 05:08:52'),(775,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-27 00:31:43'),(776,2,'Penjualan baru - Struk: STR202603270001, Total: Rp 765.000','penjualan',NULL,'2026-03-27 00:34:21'),(777,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-27 00:40:40'),(778,2,'Penjualan baru - Struk: STR202603270002, Total: Rp 720.000','penjualan',NULL,'2026-03-27 01:59:40'),(779,2,'Penjualan baru - Struk: STR202603270003, Total: Rp 330.000','penjualan',NULL,'2026-03-27 02:00:20'),(780,2,'Penjualan baru - Struk: STR202603270004, Total: Rp 330.000','penjualan',NULL,'2026-03-27 02:02:10'),(781,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-27 02:09:18'),(782,2,'Edit pelanggan - BAPAK ACIM','pelanggan',11,'2026-03-27 02:10:58'),(783,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-27 02:16:28'),(784,2,'Penjualan baru - Struk: STR202603270005, Total: Rp 3.060.000','penjualan',NULL,'2026-03-27 02:33:19'),(785,2,'Penjualan baru - Struk: STR202603270006, Total: Rp 300.000','penjualan',NULL,'2026-03-27 03:01:28'),(786,2,'Penjualan baru - Struk: STR202603270007, Total: Rp 330.000','penjualan',NULL,'2026-03-27 03:09:26'),(787,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-27 03:17:51'),(788,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-28 00:19:57'),(789,2,'Penjualan baru - Struk: STR202603280001, Total: Rp 390.000','penjualan',NULL,'2026-03-28 00:47:00'),(790,2,'Penjualan baru - Struk: STR202603280002, Total: Rp 390.000','penjualan',NULL,'2026-03-28 01:04:32'),(791,2,'Penjualan baru - Struk: STR202603280003, Total: Rp 300.000','penjualan',NULL,'2026-03-28 02:31:33'),(792,2,'Penjualan baru - Struk: STR202603280004, Total: Rp 300.000','penjualan',NULL,'2026-03-28 03:10:27'),(793,2,'Penjualan baru - Struk: STR202603280005, Total: Rp 330.000','penjualan',NULL,'2026-03-28 07:54:02'),(794,2,'Penjualan baru - Struk: STR202603280006, Total: Rp 330.000','penjualan',NULL,'2026-03-28 08:14:07'),(795,2,'Penjualan baru - Struk: STR202603280007, Total: Rp 330.000','penjualan',NULL,'2026-03-28 08:36:11'),(796,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-29 00:19:54'),(797,2,'Tambah produk - [BR012] kembang 10kg','produk',31,'2026-03-29 00:30:13'),(798,2,'Hapus produk - [BR012] kembang 10kg','produk',31,'2026-03-29 00:34:45'),(799,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-29 01:12:44'),(800,2,'Penjualan baru - Struk: STR202603290001, Total: Rp 720.000','penjualan',NULL,'2026-03-29 01:13:52'),(801,2,'Tambah produk - [BR012] Bunga Ramos','produk',32,'2026-03-29 01:23:53'),(802,2,'Penjualan baru - Struk: STR202603290002, Total: Rp 720.000','penjualan',NULL,'2026-03-29 01:32:23'),(803,2,'Penjualan baru - Struk: STR202603290003, Total: Rp 300.000','penjualan',NULL,'2026-03-29 02:27:58'),(804,2,'Penjualan baru - Struk: STR202603290004, Total: Rp 300.000','penjualan',NULL,'2026-03-29 02:29:28'),(805,2,'Penjualan baru - Struk: STR202603290005, Total: Rp 145.000','penjualan',NULL,'2026-03-29 04:26:15'),(806,2,'Penjualan baru - Struk: STR202603290006, Total: Rp 1.320.000','penjualan',NULL,'2026-03-29 04:41:50'),(807,2,'Login ke sistem - ZIHAN','pengguna',2,'2026-03-30 00:12:42'),(808,2,'Penjualan baru - Struk: STR202603300001, Total: Rp 390.000','penjualan',NULL,'2026-03-30 01:14:13'),(809,2,'Penjualan baru - Struk: STR202603300002, Total: Rp 720.000','penjualan',NULL,'2026-03-30 01:44:50'),(810,2,'Penjualan baru - Struk: STR202603300003, Total: Rp 330.000','penjualan',NULL,'2026-03-30 01:47:40'),(811,2,'Penjualan baru - Struk: STR202603300004, Total: Rp 300.000','penjualan',NULL,'2026-03-30 02:22:25');
/*!40000 ALTER TABLE `log_aktivitas` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_pengurangan_stok`
--

LOCK TABLES `log_pengurangan_stok` WRITE;
/*!40000 ALTER TABLE `log_pengurangan_stok` DISABLE KEYS */;
/*!40000 ALTER TABLE `log_pengurangan_stok` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `pelanggan`
--

LOCK TABLES `pelanggan` WRITE;
/*!40000 ALTER TABLE `pelanggan` DISABLE KEYS */;
INSERT INTO `pelanggan` VALUES (7,'PLG0001','BAPAK AMIEN','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:04:07','2026-03-19 03:04:07'),(8,'PLG0002','LULU','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:04:20','2026-03-19 03:04:20'),(9,'PLG0003','BAPAK YADI','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:05:11','2026-03-19 03:05:11'),(10,'PLG0004','BAPAK MULYA','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:05:22','2026-03-19 03:05:22'),(11,'PLG0005','BAPAK ACIM','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:08:35','2026-03-19 03:08:35'),(12,'PLG0006','SAGITA','','','','',NULL,0.00,0,NULL,NULL,1,'2026-03-19 03:08:49','2026-03-19 03:08:49');
/*!40000 ALTER TABLE `pelanggan` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pemasok`
--

LOCK TABLES `pemasok` WRITE;
/*!40000 ALTER TABLE `pemasok` DISABLE KEYS */;
INSERT INTO `pemasok` VALUES (1,'PANCASAN','','pancasan',NULL,'2026-01-22 12:47:50',NULL,NULL),(4,'CIOMAS','','CIOMAS',NULL,'2026-01-24 09:01:15',NULL,NULL),(6,'CUMPOK','','CUMPOK',NULL,'2026-03-19 02:42:02',NULL,NULL);
/*!40000 ALTER TABLE `pemasok` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pembayaran_piutang`
--

LOCK TABLES `pembayaran_piutang` WRITE;
/*!40000 ALTER TABLE `pembayaran_piutang` DISABLE KEYS */;
INSERT INTO `pembayaran_piutang` VALUES (12,10,1460000.00,'cash','2026-03-25 05:05:16','',2,NULL),(13,17,1.00,'cash','2026-03-25 05:10:33','',2,NULL),(14,16,1440000.00,'cash','2026-03-25 05:44:39','',2,NULL),(15,19,720000.00,'cash','2026-03-27 01:58:16','',2,NULL),(16,12,2295000.00,'credit','2026-03-27 02:07:05','',2,NULL),(17,15,1240000.00,'credit','2026-03-27 03:00:04','',2,NULL),(18,14,310000.00,'cash','2026-03-27 03:00:20','',2,NULL),(19,22,300000.00,'cash','2026-03-28 02:32:30','',2,NULL),(20,21,720000.00,'cash','2026-03-29 01:08:48','',2,NULL),(21,18,720000.00,'cash','2026-03-29 04:27:50','',2,NULL),(22,13,660000.00,'cash','2026-03-30 03:09:10','',2,NULL);
/*!40000 ALTER TABLE `pembayaran_piutang` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `pembelian`
--

LOCK TABLES `pembelian` WRITE;
/*!40000 ALTER TABLE `pembelian` DISABLE KEYS */;
/*!40000 ALTER TABLE `pembelian` ENABLE KEYS */;
UNLOCK TABLES;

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
  `head_font_family` varchar(50) DEFAULT 'monospace',
  `footer_font_family` varchar(50) DEFAULT 'monospace',
  `info_font_family` varchar(50) DEFAULT 'monospace',
  `product_font_family` varchar(50) DEFAULT 'monospace',
  `qty_font_family` varchar(50) DEFAULT 'monospace',
  `auto_cut_thermal` tinyint(1) DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengaturan`
--

LOCK TABLES `pengaturan` WRITE;
/*!40000 ALTER TABLE `pengaturan` DISABLE KEYS */;
INSERT INTO `pengaturan` VALUES (1,'SUMBER NEGERI','JL. OTISTA NO.30','085692271985','Terima Kasih Atas Kunjungannya','2026-01-22 10:24:41','2026-03-19 02:48:38','58','A4','POS80 Printer','POS80 Printer','58','58','58','A4','A4','A4','80','100','small','small','large','small','large','large','POS80 Printer','POS80 Printer','large','large','large','large','large',58,1.50,1.90,0.00,5.00,12,'bold',8,'bold',8,'bold',9,'bold',10,'bold');
/*!40000 ALTER TABLE `pengaturan` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `pengeluaran`
--

LOCK TABLES `pengeluaran` WRITE;
/*!40000 ALTER TABLE `pengeluaran` DISABLE KEYS */;
INSERT INTO `pengeluaran` VALUES (2,'PGR202602030001','Transportasi','ongkos kirim',200000.00,'transfer','2026-02-03',NULL,'',1,'2026-02-03 05:38:09');
/*!40000 ALTER TABLE `pengeluaran` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `pengguna`
--

LOCK TABLES `pengguna` WRITE;
/*!40000 ALTER TABLE `pengguna` DISABLE KEYS */;
INSERT INTO `pengguna` VALUES (1,'mardian','$2y$10$yQyGuPounUIrSIrlrOPJeu3zoax8k2BR9584j0fNt0hHMu05nmgFO','admin','2026-01-22 10:28:07'),(2,'ZIHAN','$2y$10$ULJdMPijLcyBcJjakS0pP.Ok9b6W9rdz0fSTUpZRbI7PydX7ufLkG','admin','2026-01-22 12:49:07'),(3,'hanif','$2y$10$VfsWY/7dtapKwYBwDvRRYu1M6Gpzy1pqjB.v6n/NYrYA4FpHjPamG','user','2026-01-24 16:25:11');
/*!40000 ALTER TABLE `pengguna` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengiriman_antar_toko`
--

LOCK TABLES `pengiriman_antar_toko` WRITE;
/*!40000 ALTER TABLE `pengiriman_antar_toko` DISABLE KEYS */;
/*!40000 ALTER TABLE `pengiriman_antar_toko` ENABLE KEYS */;
UNLOCK TABLES;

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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengiriman_antar_toko_detail`
--

LOCK TABLES `pengiriman_antar_toko_detail` WRITE;
/*!40000 ALTER TABLE `pengiriman_antar_toko_detail` DISABLE KEYS */;
/*!40000 ALTER TABLE `pengiriman_antar_toko_detail` ENABLE KEYS */;
UNLOCK TABLES;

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
  `uang_tunai` decimal(15,2) DEFAULT '0.00',
  `uang_non_tunai` decimal(15,2) DEFAULT '0.00',
  `metode_non_tunai` varchar(50) DEFAULT NULL,
  `tanggal_penjualan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `discount` decimal(10,2) DEFAULT '0.00',
  `tax` decimal(10,2) DEFAULT '0.00',
  `notes` text,
  `satuan_digunakan` varchar(255) DEFAULT NULL,
  `shipping_fee` decimal(15,2) DEFAULT '0.00',
  `biaya_ongkir` decimal(15,2) DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `produk_id` (`produk_id`),
  KEY `fk_penjualan_kasir` (`kasir_id`),
  CONSTRAINT `fk_penjualan_kasir` FOREIGN KEY (`kasir_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL,
  CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=550 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `penjualan`
--

LOCK TABLES `penjualan` WRITE;
/*!40000 ALTER TABLE `penjualan` DISABLE KEYS */;
INSERT INTO `penjualan` VALUES (501,22,1,310000.00,'STR202603190001','',1,'cash','2026-03-19 03:10:31',0.00,0.00,NULL,'karung',0.00,0.00),(502,20,1,160000.00,'STR202603190002','',2,'cash','2026-03-19 03:11:58',0.00,0.00,NULL,'karung',0.00,0.00),(503,22,1,310000.00,'STR202603190003','SAGITA',2,'piutang','2026-03-19 03:13:26',0.00,0.00,NULL,'karung',0.00,0.00),(504,22,4,1240000.00,'STR202603190004','SAGITA',2,'piutang','2026-03-19 03:16:21',0.00,0.00,NULL,'karung',0.00,0.00),(505,26,1,730000.00,'STR202603190005','',2,'cash','2026-03-19 04:23:28',0.00,0.00,NULL,'karung',0.00,0.00),(506,29,2,1440000.00,'STR202603190006','BAPAK ACIM',2,'piutang','2026-03-19 04:26:26',0.00,0.00,NULL,'karung',0.00,0.00),(507,20,2,320000.00,'STR202603190007','',2,'cash','2026-03-19 04:28:52',0.00,0.00,NULL,'karung',0.00,0.00),(508,20,1,160000.00,'STR202603190008','',2,'cash','2026-03-19 04:30:08',0.00,0.00,NULL,'karung',0.00,0.00),(509,29,1,720000.00,'STR202603190009','',2,'cash','2026-03-19 05:17:00',0.00,0.00,NULL,'karung',0.00,0.00),(510,20,1,160000.00,'STR202603250001','',2,'cash','2026-03-25 00:51:18',0.00,0.00,NULL,'karung',0.00,0.00),(511,17,1,330000.00,'STR202603250002','',2,'cash','2026-03-25 01:47:04',0.00,0.00,NULL,'karung',0.00,0.00),(512,17,2,660000.00,'STR202603250003','',2,'cash','2026-03-25 01:56:23',0.00,0.00,NULL,'karung',0.00,0.00),(513,22,1,310000.00,'STR202603250004','',2,'cash','2026-03-25 02:44:29',0.00,0.00,NULL,'karung',0.00,0.00),(514,22,1,310000.00,'STR202603250005','',2,'cash','2026-03-25 02:45:45',0.00,0.00,NULL,'karung',0.00,0.00),(515,25,1,390000.00,'STR202603250006','',2,'cash','2026-03-25 02:51:14',0.00,0.00,NULL,'karung',0.00,0.00),(516,29,1,720000.00,'STR202603250007','BAPAK AMIEN',2,'piutang','2026-03-25 05:11:50',0.00,0.00,NULL,'karung',0.00,0.00),(517,17,1,330000.00,'STR202603250008','',2,'transfer','2026-03-25 05:31:07',0.00,0.00,NULL,'karung',0.00,0.00),(518,29,1,720000.00,'STR202603250009','BAPAK ACIM',2,'piutang','2026-03-25 05:45:49',0.00,0.00,NULL,'karung',0.00,0.00),(519,22,1,310000.00,'STR202603250010','',2,'cash','2026-03-25 07:39:26',0.00,0.00,NULL,'karung',0.00,0.00),(520,28,1,765000.00,'STR202603260001','',2,'cash','2026-03-26 01:07:24',0.00,0.00,NULL,'karung',0.00,0.00),(521,28,2,1530000.00,'STR202603260002','',2,'transfer','2026-03-26 01:10:17',0.00,0.00,NULL,'karung',0.00,0.00),(522,17,1,330000.00,'STR202603260003','',2,'cash','2026-03-26 01:44:39',0.00,0.00,NULL,'karung',0.00,0.00),(523,17,1,330000.00,'STR202603260004','',2,'cash','2026-03-26 03:25:56',0.00,0.00,NULL,'karung',0.00,0.00),(524,17,1,330000.00,'STR202603260005','',2,'transfer','2026-03-26 05:01:00',0.00,0.00,NULL,'karung',0.00,0.00),(525,28,2,1530000.00,'STR202603260006','BAPAK YADI',2,'piutang','2026-03-26 05:08:52',0.00,0.00,NULL,'karung',0.00,0.00),(526,28,1,765000.00,'STR202603270001','',2,'cash','2026-03-27 00:34:21',0.00,0.00,NULL,'karung',0.00,0.00),(527,29,1,720000.00,'STR202603270002','BAPAK ACIM',2,'piutang','2026-03-27 01:59:40',0.00,0.00,NULL,'karung',0.00,0.00),(528,17,1,330000.00,'STR202603270003','',2,'cash','2026-03-27 02:00:20',0.00,0.00,NULL,'karung',0.00,0.00),(529,17,1,330000.00,'STR202603270004','',2,'transfer','2026-03-27 02:02:10',0.00,0.00,NULL,'karung',0.00,0.00),(530,28,4,3060000.00,'STR202603270005','',2,'transfer','2026-03-27 02:33:19',0.00,0.00,NULL,'karung',0.00,0.00),(531,22,1,300000.00,'STR202603270006','SAGITA',2,'piutang','2026-03-27 03:01:28',0.00,0.00,NULL,'karung',0.00,0.00),(532,17,1,330000.00,'STR202603270007','',2,'cash','2026-03-27 03:09:26',0.00,0.00,NULL,'karung',0.00,0.00),(533,23,1,390000.00,'STR202603280001','',2,'cash','2026-03-28 00:47:00',0.00,0.00,NULL,'karung',0.00,0.00),(534,25,1,390000.00,'STR202603280002','',2,'cash','2026-03-28 01:04:32',0.00,0.00,NULL,'karung',0.00,0.00),(535,22,1,300000.00,'STR202603280003','',2,'cash','2026-03-28 02:31:33',0.00,0.00,NULL,'karung',0.00,0.00),(536,22,1,300000.00,'STR202603280004','',2,'cash','2026-03-28 03:10:27',0.00,0.00,NULL,'karung',0.00,0.00),(537,17,1,330000.00,'STR202603280005','',2,'cash','2026-03-28 07:54:02',0.00,0.00,NULL,'karung',0.00,0.00),(538,17,1,330000.00,'STR202603280006','',2,'transfer','2026-03-28 08:14:07',0.00,0.00,NULL,'karung',0.00,0.00),(539,17,1,330000.00,'STR202603280007','',2,'cash','2026-03-28 08:36:11',0.00,0.00,NULL,'karung',0.00,0.00),(540,29,1,720000.00,'STR202603290001','BAPAK ACIM',2,'piutang','2026-03-29 01:13:52',0.00,0.00,NULL,'karung',0.00,0.00),(541,29,1,720000.00,'STR202603290002','',2,'transfer','2026-03-29 01:32:23',0.00,0.00,NULL,'karung',0.00,0.00),(542,22,1,300000.00,'STR202603290003','',2,'cash','2026-03-29 02:27:58',0.00,0.00,NULL,'karung',0.00,0.00),(543,22,1,300000.00,'STR202603290004','',2,'cash','2026-03-29 02:29:27',0.00,0.00,NULL,'karung',0.00,0.00),(544,32,1,145000.00,'STR202603290005','',2,'cash','2026-03-29 04:26:15',0.00,0.00,NULL,'karung',0.00,0.00),(545,17,4,1320000.00,'STR202603290006','',2,'cash','2026-03-29 04:41:50',0.00,0.00,NULL,'karung',0.00,0.00),(546,25,1,390000.00,'STR202603300001','',2,'transfer','2026-03-30 01:14:13',0.00,0.00,NULL,'karung',0.00,0.00),(547,29,1,720000.00,'STR202603300002','',2,'cash','2026-03-30 01:44:50',0.00,0.00,NULL,'karung',0.00,0.00),(548,17,1,330000.00,'STR202603300003','',2,'transfer','2026-03-30 01:47:40',0.00,0.00,NULL,'karung',0.00,0.00),(549,22,1,300000.00,'STR202603300004','',2,'cash','2026-03-30 02:22:25',0.00,0.00,NULL,'karung',0.00,0.00);
/*!40000 ALTER TABLE `penjualan` ENABLE KEYS */;
UNLOCK TABLES;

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
  `tipe_penyesuaian` enum('tambah','kurang') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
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
-- Dumping data for table `penyesuaian_stok`
--

LOCK TABLES `penyesuaian_stok` WRITE;
/*!40000 ALTER TABLE `penyesuaian_stok` DISABLE KEYS */;
/*!40000 ALTER TABLE `penyesuaian_stok` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `piutang`
--

LOCK TABLES `piutang` WRITE;
/*!40000 ALTER TABLE `piutang` DISABLE KEYS */;
INSERT INTO `piutang` VALUES (10,'PIU202603190001',7,'',1460000.00,1460000.00,0.00,'2026-03-31','paid','DS A 50kg',1,'2026-03-19 03:06:08','2026-03-25 05:05:16',NULL),(11,'PIU202603190002',8,'',390000.00,0.00,390000.00,'2026-03-31','unpaid','BELALANG 25kg',1,'2026-03-19 03:06:41','2026-03-19 03:06:41',NULL),(12,'PIU202603190003',9,'',2295000.00,2295000.00,0.00,'2026-03-31','paid','BELALANG 50kg',1,'2026-03-19 03:07:28','2026-03-27 02:07:05',NULL),(13,'PIU202603190004',10,'',660000.00,660000.00,0.00,'2026-03-31','paid','KELAPA 50kg',1,'2026-03-19 03:08:00','2026-03-30 03:09:10',NULL),(14,'INV202603190005',12,'STR202603190003',310000.00,310000.00,0.00,'2026-03-26','paid','',2,'2026-03-19 03:13:26','2026-03-27 03:00:20',NULL),(15,'INV202603190006',12,'STR202603190004',1240000.00,1240000.00,0.00,'2026-03-26','paid','',2,'2026-03-19 03:16:21','2026-03-27 03:00:04',NULL),(16,'INV202603190007',11,'STR202603190006',1440000.00,1440000.00,0.00,'2026-03-26','paid','',2,'2026-03-19 04:26:26','2026-03-25 05:44:39',NULL),(17,'PIU202603250001',7,'',1.00,1.00,0.00,'2026-02-25','paid','',2,'2026-03-25 05:10:01','2026-03-25 05:10:33',NULL),(18,'INV202603250002',7,'STR202603250007',720000.00,720000.00,0.00,'2026-04-01','paid','',2,'2026-03-25 05:11:50','2026-03-29 04:27:50',NULL),(19,'INV202603250003',11,'STR202603250009',720000.00,720000.00,0.00,'2026-04-01','paid','',2,'2026-03-25 05:45:49','2026-03-27 01:58:16',NULL),(20,'INV202603260001',9,'STR202603260006',1530000.00,0.00,1530000.00,'2026-04-02','unpaid','',2,'2026-03-26 05:08:52','2026-03-26 05:08:52',NULL),(21,'INV202603270001',11,'STR202603270002',720000.00,720000.00,0.00,'2026-04-03','paid','',2,'2026-03-27 01:59:40','2026-03-29 01:08:48',NULL),(22,'INV202603270002',12,'STR202603270006',300000.00,300000.00,0.00,'2026-04-03','paid','',2,'2026-03-27 03:01:28','2026-03-28 02:32:30',NULL),(23,'INV202603290001',11,'STR202603290001',720000.00,0.00,720000.00,'2026-04-05','unpaid','',2,'2026-03-29 01:13:52','2026-03-29 01:13:52',NULL);
/*!40000 ALTER TABLE `piutang` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `po_barang`
--

LOCK TABLES `po_barang` WRITE;
/*!40000 ALTER TABLE `po_barang` DISABLE KEYS */;
/*!40000 ALTER TABLE `po_barang` ENABLE KEYS */;
UNLOCK TABLES;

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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `po_barang_detail`
--

LOCK TABLES `po_barang_detail` WRITE;
/*!40000 ALTER TABLE `po_barang_detail` DISABLE KEYS */;
/*!40000 ALTER TABLE `po_barang_detail` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `print_logs`
--

DROP TABLE IF EXISTS `print_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `print_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `printer_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `printer_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'small or large',
  `success` tinyint(1) DEFAULT '1',
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_username` (`username`),
  KEY `idx_printer` (`printer_name`),
  KEY `idx_date` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `print_logs`
--

LOCK TABLES `print_logs` WRITE;
/*!40000 ALTER TABLE `print_logs` DISABLE KEYS */;
INSERT INTO `print_logs` VALUES (1,'mardian','POS58','small',1,NULL,'2026-02-09 20:47:06'),(2,'mardian','POS58','small',1,NULL,'2026-02-09 20:48:18'),(3,'mardian','Canon G3010 series','large',1,NULL,'2026-02-09 20:49:45'),(4,'mardian','POS58','small',1,NULL,'2026-02-09 20:49:58'),(5,'mardian','POS58','small',1,NULL,'2026-02-09 20:50:10'),(6,'mardian','POS58','small',1,NULL,'2026-02-09 20:50:40'),(7,'mardian','POS58','small',1,NULL,'2026-02-09 20:53:51'),(8,'mardian','POS58','small',1,NULL,'2026-02-09 20:54:41'),(9,'mardian','POS58','small',1,NULL,'2026-02-09 21:05:46'),(10,'mardian','POS58','small',1,NULL,'2026-02-09 21:08:07'),(11,'mardian','POS58','small',1,NULL,'2026-02-09 21:10:37'),(12,'mardian','POS58','small',1,NULL,'2026-02-09 21:17:04'),(13,'mardian','POS58','small',1,NULL,'2026-02-09 21:18:49'),(14,'mardian','POS58','small',1,NULL,'2026-02-09 21:21:17'),(15,'mardian','POS58','small',1,NULL,'2026-02-09 21:24:05'),(16,'mardian','POS58','small',1,NULL,'2026-02-09 21:33:40'),(17,'mardian','POS58','small',1,NULL,'2026-02-09 21:34:13'),(18,'mardian','POS58','small',1,NULL,'2026-02-09 21:37:27'),(19,'mardian','POS58','large',1,NULL,'2026-02-09 21:48:58'),(20,'mardian','POS58','large',1,NULL,'2026-02-09 21:48:59'),(21,'mardian','POS58','small',1,NULL,'2026-02-09 21:50:22'),(22,'mardian','POS58','small',1,NULL,'2026-02-09 21:51:10'),(23,'mardian','POS58','small',1,NULL,'2026-02-09 21:57:17'),(24,'mardian','POS58','small',1,NULL,'2026-02-09 21:57:54'),(25,'mardian','POS58','large',1,NULL,'2026-02-09 22:05:47'),(26,'mardian','POS58','small',1,NULL,'2026-02-09 22:20:54'),(27,'mardian','POS58','small',1,NULL,'2026-02-09 22:32:11'),(28,'mardian','POS58','small',1,NULL,'2026-02-11 18:58:28'),(29,'mardian','POS58','small',1,NULL,'2026-02-11 18:58:42'),(30,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 10:33:43'),(31,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 10:57:34'),(32,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 10:57:40'),(33,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 10:58:21'),(34,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 10:59:02'),(35,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:01:26'),(36,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:05:52'),(37,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:14:00'),(38,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:14:26'),(39,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:14:52'),(40,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:15:21'),(41,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:15:21'),(42,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:15:21'),(43,'mardian','Canon G3010 series','large',1,NULL,'2026-02-19 11:21:03'),(44,'mardian','POS58','small',1,NULL,'2026-03-05 11:57:56'),(45,'mardian','POS58','small',1,NULL,'2026-03-05 11:58:30'),(46,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-05 12:00:31'),(47,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-05 12:03:29'),(48,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-05 12:04:21'),(49,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-05 12:05:21'),(50,'mardian','POS58','small',1,NULL,'2026-03-05 13:06:40'),(51,'mardian','POS58','small',1,NULL,'2026-03-05 13:07:24'),(52,'mardian','POS58','small',1,NULL,'2026-03-05 13:10:15'),(53,'mardian','POS58','small',1,NULL,'2026-03-05 13:11:58'),(54,'mardian','POS58','small',1,NULL,'2026-03-09 10:31:34'),(55,'mardian','POS58','small',1,NULL,'2026-03-09 10:31:45'),(56,'mardian','EPSON TM-L90 ReceiptE4','small',1,NULL,'2026-03-09 20:44:04'),(57,'mardian','EPSON TM-L90 ReceiptE4','small',1,NULL,'2026-03-09 20:44:08'),(58,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 20:47:34'),(59,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 20:47:54'),(60,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 21:13:39'),(61,'anonymous','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 21:26:26'),(62,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 21:28:00'),(63,'mardian','EPSON TM-T82 ReceiptSA4','small',1,NULL,'2026-03-09 21:30:53');
/*!40000 ALTER TABLE `print_logs` ENABLE KEYS */;
UNLOCK TABLES;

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
  `kategori_id` int DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `satuan_default` varchar(20) DEFAULT 'kg',
  `deskripsi` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`),
  UNIQUE KEY `kode_bar` (`kode_bar`),
  KEY `kategori_id` (`kategori_id`),
  CONSTRAINT `produk_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produk`
--

LOCK TABLES `produk` WRITE;
/*!40000 ALTER TABLE `produk` DISABLE KEYS */;
INSERT INTO `produk` VALUES (17,'BR001','BR2603191839','MANGKOK 20kg',300000.00,330000.00,0,7,'2026-03-19 02:50:15','karung',NULL),(20,'BR002','BR2603191835','BELALANG 10kg',145000.00,160000.00,0,7,'2026-03-19 02:53:18','karung',NULL),(22,'BR003','BR2603197873','PW SN 20kg',273000.00,300000.00,3,7,'2026-03-19 02:55:58','karung',NULL),(23,'BR004','BR2603198068','AP CIANJUR 25kg',355000.00,390000.00,2,7,'2026-03-19 02:56:44','karung',NULL),(24,'BR005','BR2603195828','KELAPA 50kg',640000.00,660000.00,0,7,'2026-03-19 02:57:51','karung',NULL),(25,'BR006','BR2603195100','BELALANG 25kg',355000.00,390000.00,0,7,'2026-03-19 02:59:28','karung',NULL),(26,'BR007','BR2603192275','DS A 50kg',692500.00,730000.00,0,7,'2026-03-19 03:00:22','karung',NULL),(27,'BR008','BR2603195572','JAMBU 50kg',640000.00,705000.00,0,7,'2026-03-19 03:01:55','karung',NULL),(28,'BR009','BR2603196805','BELALANG 50kg',697500.00,765000.00,3,7,'2026-03-19 03:02:46','karung',NULL),(29,'BR010','BR2603197252','DS 50KG',677500.00,720000.00,2,7,'2026-03-19 03:03:38','karung',NULL),(30,'BR011','BR2603261234','DS B',670000.00,710000.00,20,7,'2026-03-26 03:17:29','karung',NULL),(32,'BR012','BR2603292104','Bunga Ramos',138000.00,145000.00,4,7,'2026-03-29 01:23:53','karung',NULL);
/*!40000 ALTER TABLE `produk` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=130 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produk_satuan`
--

LOCK TABLES `produk_satuan` WRITE;
/*!40000 ALTER TABLE `produk_satuan` DISABLE KEYS */;
INSERT INTO `produk_satuan` VALUES (93,17,2,330000.00,'BR2603191839',1.000,1,'2026-03-19 02:50:15','2026-03-26 07:26:37'),(98,22,2,300000.00,'BR2603197873',1.000,1,'2026-03-19 02:55:58','2026-03-29 00:25:57'),(100,23,2,390000.00,'',NULL,1,'2026-03-19 02:56:44','2026-03-19 02:56:44'),(102,24,2,660000.00,'',NULL,1,'2026-03-19 02:57:51','2026-03-19 02:57:51'),(103,25,2,390000.00,'',NULL,1,'2026-03-19 02:59:28','2026-03-19 02:59:28'),(104,26,2,730000.00,'BR2603192275',1.000,1,'2026-03-19 03:00:22','2026-03-26 03:14:20'),(105,27,2,705000.00,'',NULL,1,'2026-03-19 03:01:55','2026-03-19 03:01:55'),(106,28,2,765000.00,'BR2603196805',1.000,1,'2026-03-19 03:02:46','2026-03-26 03:13:30'),(107,29,2,720000.00,'BR2603197252',1.000,1,'2026-03-19 03:03:38','2026-03-29 01:24:36'),(112,20,2,160000.00,'BR2603191835',1.000,1,'2026-03-25 01:42:56','2026-03-25 01:42:56'),(118,30,2,710000.00,'',NULL,1,'2026-03-26 03:17:30','2026-03-26 03:17:30'),(128,32,2,145000.00,'',NULL,1,'2026-03-29 01:23:53','2026-03-29 01:23:53');
/*!40000 ALTER TABLE `produk_satuan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `retur_pembelian`
--

DROP TABLE IF EXISTS `retur_pembelian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retur_pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_retur` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_retur` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `nomor_pembelian` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `pembelian_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah_retur` int NOT NULL,
  `satuan_digunakan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `harga_satuan` decimal(15,2) NOT NULL,
  `total_retur` decimal(15,2) NOT NULL,
  `alasan_retur` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `diinput_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL,
  `tanggal_persetujuan` timestamp NULL DEFAULT NULL,
  `keterangan_persetujuan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `retur_pembelian`
--

LOCK TABLES `retur_pembelian` WRITE;
/*!40000 ALTER TABLE `retur_pembelian` DISABLE KEYS */;
/*!40000 ALTER TABLE `retur_pembelian` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `retur_penjualan`
--

DROP TABLE IF EXISTS `retur_penjualan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retur_penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_retur` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_retur` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `nomor_struk` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `penjualan_id` int NOT NULL,
  `produk_id` int NOT NULL,
  `nama_produk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah_retur` int NOT NULL,
  `satuan_digunakan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `harga_satuan` decimal(15,2) NOT NULL,
  `total_retur` decimal(15,2) NOT NULL,
  `alasan_retur` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `diinput_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL,
  `tanggal_persetujuan` timestamp NULL DEFAULT NULL,
  `keterangan_persetujuan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `retur_penjualan`
--

LOCK TABLES `retur_penjualan` WRITE;
/*!40000 ALTER TABLE `retur_penjualan` DISABLE KEYS */;
/*!40000 ALTER TABLE `retur_penjualan` ENABLE KEYS */;
UNLOCK TABLES;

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
-- Dumping data for table `satuan`
--

LOCK TABLES `satuan` WRITE;
/*!40000 ALTER TABLE `satuan` DISABLE KEYS */;
INSERT INTO `satuan` VALUES (1,'kg',1000.000,'Kilogram',1,'2026-01-22 10:32:23','2026-01-26 09:27:09'),(2,'karung',1.000,'Karung beras 50kg',1,'2026-01-22 10:32:23','2026-02-09 06:45:56'),(3,'sak',25.000,'Sak beras 25kg',1,'2026-01-22 10:32:23','2026-01-22 10:37:35'),(4,'ons',0.100,'Ons',1,'2026-01-22 10:32:23','2026-01-22 10:37:35'),(5,'gram',1.000,'Gram',1,'2026-01-22 10:32:23','2026-01-26 09:28:37'),(6,'pcs',1.000,NULL,1,'2026-01-22 12:19:03','2026-01-22 12:19:03'),(7,'DUS',40.000,NULL,1,'2026-01-22 12:21:05','2026-03-05 03:02:25'),(8,'ktn',24.000,NULL,1,'2026-01-24 15:18:12','2026-01-24 15:18:12'),(9,'karton',12.000,NULL,1,'2026-02-02 08:23:19','2026-02-02 08:23:19'),(10,'10dus',120.000,NULL,1,'2026-02-02 08:44:01','2026-02-02 08:44:01'),(11,'100dus',2400.000,NULL,1,'2026-02-02 08:48:29','2026-02-02 08:48:29'),(12,'15dus',1200.000,NULL,1,'2026-02-02 08:50:24','2026-02-02 08:50:24'),(13,'pack',1.000,'',1,'2026-02-09 06:18:48','2026-02-09 06:18:48');
/*!40000 ALTER TABLE `satuan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `slip_keuangan`
--

DROP TABLE IF EXISTS `slip_keuangan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `slip_keuangan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_slip` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `slip_keuangan`
--

LOCK TABLES `slip_keuangan` WRITE;
/*!40000 ALTER TABLE `slip_keuangan` DISABLE KEYS */;
INSERT INTO `slip_keuangan` VALUES (1,'SLK202602030001','2026-02-01','2026-02-03',628500.00,132000.00,0.00,0.00,200000.00,-68000.00,1,'2026-02-03 06:40:31'),(2,'SLK202602030002','2026-02-03','2026-02-03',401500.00,51000.00,400000.00,28000.00,200000.00,-521000.00,1,'2026-02-03 07:46:07');
/*!40000 ALTER TABLE `slip_keuangan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stok_opname`
--

DROP TABLE IF EXISTS `stok_opname`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_opname` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nomor_opname` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_opname` date NOT NULL,
  `tanggal_dibuat` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `tanggal_disetujui` datetime DEFAULT NULL,
  `status` enum('draft','proses','selesai','dibatalkan') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stok_opname`
--

LOCK TABLES `stok_opname` WRITE;
/*!40000 ALTER TABLE `stok_opname` DISABLE KEYS */;
INSERT INTO `stok_opname` VALUES (1,'OPN20260316054516','2026-03-16','2026-03-16 05:45:16',NULL,'draft','',1,NULL),(2,'OPN20260316054629','2026-03-16','2026-03-16 05:46:29',NULL,'draft','so',1,NULL),(3,'OPN20260316054646','2026-03-16','2026-03-16 05:46:46','2026-03-16 12:54:00','selesai','so',1,1);
/*!40000 ALTER TABLE `stok_opname` ENABLE KEYS */;
UNLOCK TABLES;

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
  `stok_sistem` int NOT NULL DEFAULT '0',
  `stok_fisik` int DEFAULT NULL,
  `selisih` int GENERATED ALWAYS AS ((`stok_fisik` - `stok_sistem`)) STORED,
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `tanggal_dibuat` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_opname_produk` (`opname_id`,`produk_id`),
  KEY `idx_opname` (`opname_id`),
  KEY `idx_produk` (`produk_id`),
  KEY `idx_selisih` (`selisih`),
  CONSTRAINT `stok_opname_detail_ibfk_1` FOREIGN KEY (`opname_id`) REFERENCES `stok_opname` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_detail_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stok_opname_detail`
--

LOCK TABLES `stok_opname_detail` WRITE;
/*!40000 ALTER TABLE `stok_opname_detail` DISABLE KEYS */;
/*!40000 ALTER TABLE `stok_opname_detail` ENABLE KEYS */;
UNLOCK TABLES;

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
  `tipe` enum('tambah','kurang') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_penyesuaian` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `opname_detail_id` (`opname_detail_id`),
  KEY `idx_opname` (`opname_id`),
  KEY `idx_produk` (`produk_id`),
  CONSTRAINT `stok_opname_penyesuaian_ibfk_1` FOREIGN KEY (`opname_id`) REFERENCES `stok_opname` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_penyesuaian_ibfk_2` FOREIGN KEY (`opname_detail_id`) REFERENCES `stok_opname_detail` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stok_opname_penyesuaian_ibfk_3` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stok_opname_penyesuaian`
--

LOCK TABLES `stok_opname_penyesuaian` WRITE;
/*!40000 ALTER TABLE `stok_opname_penyesuaian` DISABLE KEYS */;
/*!40000 ALTER TABLE `stok_opname_penyesuaian` ENABLE KEYS */;
UNLOCK TABLES;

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
) ENGINE=InnoDB AUTO_INCREMENT=548 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transaksi_detail`
--

LOCK TABLES `transaksi_detail` WRITE;
/*!40000 ALTER TABLE `transaksi_detail` DISABLE KEYS */;
INSERT INTO `transaksi_detail` VALUES (499,'STR202603190001','2026-03-19 03:10:31',22,'PW SN 20kg','BR003',284000.00,310000.00,1,310000.00,0.00,26000.00,1,'mardian','','karung',1.000),(500,'STR202603190002','2026-03-19 03:11:58',20,'BELALANG 10kg','BR002',145000.00,160000.00,1,160000.00,0.00,15000.00,2,'ZIHAN','','karung',1.000),(501,'STR202603190003','2026-03-19 03:13:26',22,'PW SN 20kg','BR003',284000.00,310000.00,1,310000.00,0.00,26000.00,2,'ZIHAN','SAGITA','karung',1.000),(502,'STR202603190004','2026-03-19 03:16:21',22,'PW SN 20kg','BR003',284000.00,310000.00,4,1240000.00,0.00,104000.00,2,'ZIHAN','SAGITA','karung',1.000),(503,'STR202603190005','2026-03-19 04:23:28',26,'DS A 50kg','BR007',692500.00,730000.00,1,730000.00,0.00,37500.00,2,'ZIHAN','','karung',1.000),(504,'STR202603190006','2026-03-19 04:26:26',29,'DS 50KG','BR010',677500.00,720000.00,2,1440000.00,0.00,85000.00,2,'ZIHAN','BAPAK ACIM','karung',1.000),(505,'STR202603190007','2026-03-19 04:28:52',20,'BELALANG 10kg','BR002',145000.00,160000.00,2,320000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(506,'STR202603190008','2026-03-19 04:30:08',20,'BELALANG 10kg','BR002',145000.00,160000.00,1,160000.00,0.00,15000.00,2,'ZIHAN','','karung',1.000),(507,'STR202603190009','2026-03-19 05:17:00',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','','karung',1.000),(508,'STR202603250001','2026-03-25 00:51:18',20,'BELALANG 10kg','BR002',145000.00,160000.00,1,160000.00,0.00,15000.00,2,'ZIHAN','','karung',1.000),(509,'STR202603250002','2026-03-25 01:47:04',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(510,'STR202603250003','2026-03-25 01:56:23',17,'MANGKOK 20kg','BR001',300000.00,330000.00,2,660000.00,0.00,60000.00,2,'ZIHAN','','karung',1.000),(511,'STR202603250004','2026-03-25 02:44:29',22,'PW SN 20kg','BR003',284000.00,310000.00,1,310000.00,0.00,26000.00,2,'ZIHAN','','karung',1.000),(512,'STR202603250005','2026-03-25 02:45:45',22,'PW SN 20kg','BR003',284000.00,310000.00,1,310000.00,0.00,26000.00,2,'ZIHAN','','karung',1.000),(513,'STR202603250006','2026-03-25 02:51:14',25,'BELALANG 25kg','BR006',355000.00,390000.00,1,390000.00,0.00,35000.00,2,'ZIHAN','','karung',1.000),(514,'STR202603250007','2026-03-25 05:11:50',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','BAPAK AMIEN','karung',1.000),(515,'STR202603250008','2026-03-25 05:31:07',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(516,'STR202603250009','2026-03-25 05:45:49',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','BAPAK ACIM','karung',1.000),(517,'STR202603250010','2026-03-25 07:39:26',22,'PW SN 20kg','BR003',284000.00,310000.00,1,310000.00,0.00,26000.00,2,'ZIHAN','','karung',1.000),(518,'STR202603260001','2026-03-26 01:07:24',28,'BELALANG 50kg','BR009',720000.00,765000.00,1,765000.00,0.00,45000.00,2,'ZIHAN','','karung',1.000),(519,'STR202603260002','2026-03-26 01:10:17',28,'BELALANG 50kg','BR009',720000.00,765000.00,2,1530000.00,0.00,90000.00,2,'ZIHAN','','karung',1.000),(520,'STR202603260003','2026-03-26 01:44:39',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(521,'STR202603260004','2026-03-26 03:25:56',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(522,'STR202603260005','2026-03-26 05:01:00',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(523,'STR202603260006','2026-03-26 05:08:52',28,'BELALANG 50kg','BR009',697500.00,765000.00,2,1530000.00,0.00,135000.00,2,'ZIHAN','BAPAK YADI','karung',1.000),(524,'STR202603270001','2026-03-27 00:34:21',28,'BELALANG 50kg','BR009',697500.00,765000.00,1,765000.00,0.00,67500.00,2,'ZIHAN','','karung',1.000),(525,'STR202603270002','2026-03-27 01:59:40',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','BAPAK ACIM','karung',1.000),(526,'STR202603270003','2026-03-27 02:00:20',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(527,'STR202603270004','2026-03-27 02:02:10',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(528,'STR202603270005','2026-03-27 02:33:19',28,'BELALANG 50kg','BR009',697500.00,765000.00,4,3060000.00,0.00,270000.00,2,'ZIHAN','','karung',1.000),(529,'STR202603270006','2026-03-27 03:01:28',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','SAGITA','karung',1.000),(530,'STR202603270007','2026-03-27 03:09:26',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(531,'STR202603280001','2026-03-28 00:47:00',23,'AP CIANJUR 25kg','BR004',355000.00,390000.00,1,390000.00,0.00,35000.00,2,'ZIHAN','','karung',1.000),(532,'STR202603280002','2026-03-28 01:04:32',25,'BELALANG 25kg','BR006',355000.00,390000.00,1,390000.00,0.00,35000.00,2,'ZIHAN','','karung',1.000),(533,'STR202603280003','2026-03-28 02:31:33',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','','karung',1.000),(534,'STR202603280004','2026-03-28 03:10:27',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','','karung',1.000),(535,'STR202603280005','2026-03-28 07:54:02',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(536,'STR202603280006','2026-03-28 08:14:07',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(537,'STR202603280007','2026-03-28 08:36:11',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(538,'STR202603290001','2026-03-29 01:13:52',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','BAPAK ACIM','karung',1.000),(539,'STR202603290002','2026-03-29 01:32:23',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','','karung',1.000),(540,'STR202603290003','2026-03-29 02:27:58',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','','karung',1.000),(541,'STR202603290004','2026-03-29 02:29:28',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','','karung',1.000),(542,'STR202603290005','2026-03-29 04:26:15',32,'Bunga Ramos','BR012',138000.00,145000.00,1,145000.00,0.00,7000.00,2,'ZIHAN','','karung',1.000),(543,'STR202603290006','2026-03-29 04:41:50',17,'MANGKOK 20kg','BR001',300000.00,330000.00,4,1320000.00,0.00,120000.00,2,'ZIHAN','','karung',1.000),(544,'STR202603300001','2026-03-30 01:14:13',25,'BELALANG 25kg','BR006',355000.00,390000.00,1,390000.00,0.00,35000.00,2,'ZIHAN','','karung',1.000),(545,'STR202603300002','2026-03-30 01:44:50',29,'DS 50KG','BR010',677500.00,720000.00,1,720000.00,0.00,42500.00,2,'ZIHAN','','karung',1.000),(546,'STR202603300003','2026-03-30 01:47:40',17,'MANGKOK 20kg','BR001',300000.00,330000.00,1,330000.00,0.00,30000.00,2,'ZIHAN','','karung',1.000),(547,'STR202603300004','2026-03-30 02:22:25',22,'PW SN 20kg','BR003',273000.00,300000.00,1,300000.00,0.00,27000.00,2,'ZIHAN','','karung',1.000);
/*!40000 ALTER TABLE `transaksi_detail` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_menu_access`
--

DROP TABLE IF EXISTS `user_menu_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_menu_access` (
  `user_id` int NOT NULL,
  `allowed_menu_keys` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_menu_access_user` FOREIGN KEY (`user_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_menu_access`
--

LOCK TABLES `user_menu_access` WRITE;
/*!40000 ALTER TABLE `user_menu_access` DISABLE KEYS */;
INSERT INTO `user_menu_access` VALUES (2,'dashboard,sales,receivables,products,customers,suppliers,purchases,sales_report,transaction_detail_report,stock_report,profit_report,slip_keuangan,po_barang,pengiriman_antar_toko,expenses,retur_penjualan,retur_penjualan_report','2026-03-19 02:48:08'),(3,'dashboard,sales,receivables,suppliers,purchases,stock_report,profit_report','2026-03-10 11:45:14');
/*!40000 ALTER TABLE `user_menu_access` ENABLE KEYS */;
UNLOCK TABLES;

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

-- Dump completed on 2026-03-30 10:47:48
