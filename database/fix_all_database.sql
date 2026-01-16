-- ==========================================
-- SCRIPT PERBAIKAN DATABASE POS TOKO BERAS
-- Tanggal: 13 Januari 2026
-- Deskripsi: Memastikan semua kolom ada dengan nama yang benar
-- ==========================================

USE pos_beras;

-- ==========================================
-- 1. PERBAIKAN TABEL PRODUK
-- ==========================================
ALTER TABLE produk 
CHANGE COLUMN IF EXISTS name nama VARCHAR(255) NOT NULL,
CHANGE COLUMN IF EXISTS cost_price harga_beli DECIMAL(10,2) NOT NULL,
CHANGE COLUMN IF EXISTS selling_price harga_jual DECIMAL(10,2) NOT NULL,
CHANGE COLUMN IF EXISTS price harga_jual DECIMAL(10,2) NOT NULL,
CHANGE COLUMN IF EXISTS stock stok INT NOT NULL,
CHANGE COLUMN IF EXISTS created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- Pastikan kolom kode ada
ALTER TABLE produk 
ADD COLUMN IF NOT EXISTS kode VARCHAR(50) UNIQUE AFTER id;

-- Update kode produk yang belum ada
UPDATE produk SET kode = CONCAT('BR', LPAD(id, 3, '0')) WHERE kode IS NULL OR kode = '';

-- ==========================================
-- 2. PERBAIKAN TABEL PENJUALAN
-- ==========================================
ALTER TABLE penjualan 
CHANGE COLUMN IF EXISTS product_id produk_id INT,
CHANGE COLUMN IF EXISTS quantity jumlah INT NOT NULL,
CHANGE COLUMN IF EXISTS receipt_number nomor_struk VARCHAR(20) NOT NULL,
CHANGE COLUMN IF EXISTS customer_name nama_pelanggan VARCHAR(255),
CHANGE COLUMN IF EXISTS sale_date tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
CHANGE COLUMN IF EXISTS created_at tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- Tambah kolom baru untuk fitur piutang
ALTER TABLE penjualan 
ADD COLUMN IF NOT EXISTS status_pembayaran ENUM('lunas', 'belum_lunas', 'kredit') DEFAULT 'lunas' AFTER nama_pelanggan,
ADD COLUMN IF NOT EXISTS jumlah_bayar DECIMAL(10,2) DEFAULT 0 AFTER status_pembayaran,
ADD COLUMN IF NOT EXISTS sisa_hutang DECIMAL(10,2) DEFAULT 0 AFTER jumlah_bayar,
ADD COLUMN IF NOT EXISTS metode_pembayaran ENUM('tunai', 'transfer', 'kredit') DEFAULT 'tunai' AFTER sisa_hutang;

-- Update data lama
UPDATE penjualan 
SET status_pembayaran = 'lunas', 
    jumlah_bayar = total, 
    sisa_hutang = 0,
    metode_pembayaran = 'tunai'
WHERE status_pembayaran IS NULL OR jumlah_bayar IS NULL;

-- ==========================================
-- 3. PERBAIKAN TABEL PEMBELIAN
-- ==========================================
ALTER TABLE pembelian 
CHANGE COLUMN IF EXISTS supplier_id pemasok_id INT,
CHANGE COLUMN IF EXISTS product_id produk_id INT,
CHANGE COLUMN IF EXISTS quantity jumlah INT NOT NULL,
CHANGE COLUMN IF EXISTS cost biaya DECIMAL(10,2) NOT NULL,
CHANGE COLUMN IF EXISTS purchase_date tanggal_pembelian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
CHANGE COLUMN IF EXISTS created_at tanggal_pembelian TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- ==========================================
-- 4. PERBAIKAN TABEL PEMASOK (SUPPLIER)
-- ==========================================
ALTER TABLE pemasok 
CHANGE COLUMN IF EXISTS name nama VARCHAR(255) NOT NULL,
CHANGE COLUMN IF EXISTS contact kontak VARCHAR(255),
CHANGE COLUMN IF EXISTS created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- ==========================================
-- 5. PERBAIKAN TABEL PENGGUNA (USER)
-- ==========================================
ALTER TABLE pengguna 
CHANGE COLUMN IF EXISTS username nama_pengguna VARCHAR(50) NOT NULL UNIQUE,
CHANGE COLUMN IF EXISTS password kata_sandi VARCHAR(255) NOT NULL,
CHANGE COLUMN IF EXISTS role peran ENUM('admin', 'user') DEFAULT 'user',
CHANGE COLUMN IF EXISTS created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- ==========================================
-- 6. BUAT TABEL BARU: PEMBAYARAN PIUTANG
-- ==========================================
CREATE TABLE IF NOT EXISTS pembayaran_piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    penjualan_id INT NOT NULL,
    jumlah_bayar DECIMAL(10,2) NOT NULL,
    metode_pembayaran ENUM('tunai', 'transfer') DEFAULT 'tunai',
    tanggal_bayar TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    keterangan TEXT,
    FOREIGN KEY (penjualan_id) REFERENCES penjualan(id) ON DELETE CASCADE
);

-- ==========================================
-- 7. BUAT TABEL: KATEGORI PRODUK (Optional)
-- ==========================================
CREATE TABLE IF NOT EXISTS kategori (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    deskripsi TEXT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tambah kolom kategori_id di tabel produk
ALTER TABLE produk 
ADD COLUMN IF NOT EXISTS kategori_id INT AFTER kode,
ADD FOREIGN KEY IF NOT EXISTS (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL;

-- Insert kategori default
INSERT IGNORE INTO kategori (nama, deskripsi) VALUES 
('Beras Premium', 'Beras kualitas premium'),
('Beras Medium', 'Beras kualitas medium'),
('Beras Ekonomis', 'Beras kualitas ekonomis');

-- ==========================================
-- 8. BUAT TABEL: SATUAN PRODUK (Multisatuan)
-- ==========================================
CREATE TABLE IF NOT EXISTS satuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(50) NOT NULL UNIQUE,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert satuan default
INSERT IGNORE INTO satuan (nama) VALUES 
('Kg'),
('Gram'),
('Karung'),
('Liter');

-- Tambah kolom satuan di tabel produk
ALTER TABLE produk 
ADD COLUMN IF NOT EXISTS satuan VARCHAR(50) DEFAULT 'Kg' AFTER stok;

-- Tabel relasi produk dengan multiple satuan
CREATE TABLE IF NOT EXISTS produk_satuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT NOT NULL,
    satuan_id INT NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    konversi DECIMAL(10,2) DEFAULT 1 COMMENT 'Konversi ke satuan dasar',
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    FOREIGN KEY (satuan_id) REFERENCES satuan(id) ON DELETE CASCADE,
    UNIQUE KEY unique_produk_satuan (produk_id, satuan_id)
);

-- ==========================================
-- 9. BUAT INDEX UNTUK PERFORMA
-- ==========================================
CREATE INDEX IF NOT EXISTS idx_produk_kode ON produk(kode);
CREATE INDEX IF NOT EXISTS idx_produk_nama ON produk(nama);
CREATE INDEX IF NOT EXISTS idx_penjualan_tanggal ON penjualan(tanggal_penjualan);
CREATE INDEX IF NOT EXISTS idx_penjualan_status ON penjualan(status_pembayaran);
CREATE INDEX IF NOT EXISTS idx_pembelian_tanggal ON pembelian(tanggal_pembelian);
CREATE INDEX IF NOT EXISTS idx_nomor_struk ON penjualan(nomor_struk);

-- ==========================================
-- 10. UPDATE DATA SAMPLE (Optional)
-- ==========================================
-- Update produk dengan kategori
UPDATE produk SET kategori_id = 1 WHERE kode = 'BR001';
UPDATE produk SET kategori_id = 2 WHERE kode = 'BR002';
UPDATE produk SET kategori_id = 3 WHERE kode = 'BR003';

-- ==========================================
-- SELESAI! 
-- ==========================================
-- Database sudah konsisten dengan nama kolom bahasa Indonesia
-- Semua query di aplikasi sekarang akan berjalan dengan benar

SELECT 'Database berhasil diperbaiki!' AS status;
SELECT COUNT(*) AS total_produk FROM produk;
SELECT COUNT(*) AS total_penjualan FROM penjualan;
SELECT COUNT(*) AS total_pembelian FROM pembelian;
SELECT COUNT(*) AS total_piutang FROM penjualan WHERE status_pembayaran IN ('belum_lunas', 'kredit');
