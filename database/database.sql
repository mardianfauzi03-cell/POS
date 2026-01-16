-- Database for POS Toko Beras
CREATE DATABASE IF NOT EXISTS pos_beras;
USE pos_beras;

-- Table for products (rice varieties)
CREATE TABLE produk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE,
    nama VARCHAR(255) NOT NULL,
    harga_beli DECIMAL(10,2) NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    stok INT NOT NULL,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for sales
CREATE TABLE penjualan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT,
    jumlah INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    nomor_struk VARCHAR(20) NOT NULL,
    nama_pelanggan VARCHAR(255),
    tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id)
);

-- Table for users
CREATE TABLE pengguna (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_pengguna VARCHAR(50) NOT NULL UNIQUE,
    kata_sandi VARCHAR(255) NOT NULL,
    peran ENUM('admin', 'user') DEFAULT 'user',
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for suppliers
CREATE TABLE pemasok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(255) NOT NULL,
    kontak VARCHAR(255),
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for purchases
CREATE TABLE pembelian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pemasok_id INT,
    produk_id INT,
    jumlah INT NOT NULL,
    biaya DECIMAL(10,2) NOT NULL,
    tanggal_pembelian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pemasok_id) REFERENCES pemasok(id),
    FOREIGN KEY (produk_id) REFERENCES produk(id)
);

-- Insert sample data
INSERT INTO produk (kode, nama, harga_jual, stok) VALUES
('BR001', 'Beras Premium', 50000, 100),
('BR002', 'Beras Medium', 40000, 150),
('BR003', 'Beras Ekonomis', 30000, 200);

-- Alter table to add role column if not exists
ALTER TABLE pengguna ADD COLUMN IF NOT EXISTS peran ENUM('admin', 'user') DEFAULT 'user';

-- Alter table to add code column if not exists
ALTER TABLE produk ADD COLUMN IF NOT EXISTS kode VARCHAR(50) UNIQUE AFTER id;

-- Update existing products with codes if code is null
UPDATE produk SET kode = CONCAT('BR', LPAD(id, 3, '0')) WHERE kode IS NULL;

-- Insert sample user with admin role (password: admin123 hashed with bcrypt)
INSERT INTO pengguna (nama_pengguna, kata_sandi, peran) VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.nxeUgJ.i', 'admin') ON DUPLICATE KEY UPDATE peran = 'admin';

-- Insert sample supplier
INSERT INTO pemasok (nama, kontak) VALUES ('Supplier A', '08123456789');
-- Table for application settings
CREATE TABLE IF NOT EXISTS pengaturan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_toko VARCHAR(255) NOT NULL,
    alamat_toko TEXT,
    no_tlp_toko VARCHAR(20),
    footer_struk TEXT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default settings
INSERT INTO pengaturan (nama_toko, alamat_toko, no_tlp_toko, footer_struk) VALUES 
('PJB PUSAT JAJANAN BOGOR', 'Jl. Veteran III Tapos Citapen . jembatan citapen', '08123456789', 'Terima Kasih Atas Kunjungannya');