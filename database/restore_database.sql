-- Restore Database POS Toko Beras
-- Script ini akan menghapus dan membuat ulang database dengan struktur bersih

-- Drop database jika ada dan buat ulang
DROP DATABASE IF EXISTS pos_beras;
CREATE DATABASE pos_beras;
USE pos_beras;

-- Table for users (harus dibuat pertama karena ada foreign key)
CREATE TABLE pengguna (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_pengguna VARCHAR(50) NOT NULL UNIQUE,
    kata_sandi VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(255),
    surel VARCHAR(255),
    telepon VARCHAR(20),
    peran ENUM('admin', 'kasir', 'manager', 'owner') DEFAULT 'kasir',
    aktif BOOLEAN DEFAULT TRUE,
    login_terakhir TIMESTAMP NULL,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_nama_pengguna (nama_pengguna)
);

-- Table for products
CREATE TABLE produk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE NOT NULL,
    nama VARCHAR(255) NOT NULL,
    harga_beli DECIMAL(10,2) NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    stok_minimal INT DEFAULT 10,
    kategori VARCHAR(100) DEFAULT 'Beras',
    satuan VARCHAR(20) DEFAULT 'kg',
    kode_bar VARCHAR(100) UNIQUE,
    deskripsi TEXT,
    aktif BOOLEAN DEFAULT TRUE,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for customers
CREATE TABLE pelanggan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE,
    nama VARCHAR(255) NOT NULL,
    telepon VARCHAR(20),
    surel VARCHAR(255),
    alamat TEXT,
    kota VARCHAR(100),
    kode_pos VARCHAR(10),
    total_pembelian DECIMAL(10,2) DEFAULT 0,
    total_transaksi INT DEFAULT 0,
    tanggal_transaksi_terakhir TIMESTAMP NULL,
    catatan TEXT,
    aktif BOOLEAN DEFAULT TRUE,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_telepon (telepon),
    INDEX idx_kode (kode)
);

-- Table for sales
CREATE TABLE penjualan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT,
    jumlah INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    nomor_struk VARCHAR(20) NOT NULL,
    nama_pelanggan VARCHAR(255),
    metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    jumlah_bayar DECIMAL(10,2) DEFAULT 0,
    kembalian DECIMAL(10,2) DEFAULT 0,
    diskon DECIMAL(10,2) DEFAULT 0,
    pajak DECIMAL(10,2) DEFAULT 0,
    catatan TEXT,
    kasir_id INT,
    tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL,
    FOREIGN KEY (kasir_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_nomor_struk (nomor_struk),
    INDEX idx_tanggal_penjualan (tanggal_penjualan)
);

-- Table for suppliers
CREATE TABLE pemasok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE,
    nama VARCHAR(255) NOT NULL,
    orang_kontak VARCHAR(255),
    telepon VARCHAR(20),
    surel VARCHAR(255),
    alamat TEXT,
    kota VARCHAR(100),
    kode_pos VARCHAR(10),
    nomor_pajak VARCHAR(50),
    syarat_pembayaran VARCHAR(100),
    catatan TEXT,
    aktif BOOLEAN DEFAULT TRUE,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for purchases
CREATE TABLE pembelian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_pembelian VARCHAR(20) UNIQUE,
    pemasok_id INT,
    produk_id INT,
    jumlah INT NOT NULL,
    biaya DECIMAL(10,2) NOT NULL,
    total_biaya DECIMAL(10,2) NOT NULL,
    diskon DECIMAL(10,2) DEFAULT 0,
    pajak DECIMAL(10,2) DEFAULT 0,
    status_pembayaran ENUM('pending', 'paid', 'partial') DEFAULT 'paid',
    jumlah_bayar DECIMAL(10,2) DEFAULT 0,
    catatan TEXT,
    pengguna_id INT,
    tanggal_pembelian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE SET NULL,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_nomor_pembelian (nomor_pembelian),
    INDEX idx_tanggal_pembelian (tanggal_pembelian)
);

-- Table for receivables (Piutang)
CREATE TABLE piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_faktur VARCHAR(20) UNIQUE,
    pelanggan_id INT,
    nomor_struk VARCHAR(20),
    total_jumlah DECIMAL(10,2) NOT NULL,
    jumlah_dibayar DECIMAL(10,2) DEFAULT 0,
    sisa_jumlah DECIMAL(10,2) NOT NULL,
    tanggal_jatuh_tempo DATE,
    status ENUM('unpaid', 'partial', 'paid', 'overdue') DEFAULT 'unpaid',
    catatan TEXT,
    dibuat_oleh INT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(id) ON DELETE SET NULL,
    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_nomor_faktur (nomor_faktur),
    INDEX idx_status (status),
    INDEX idx_tanggal_jatuh_tempo (tanggal_jatuh_tempo)
);

-- Table for receivable payments
CREATE TABLE pembayaran_piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    piutang_id INT NOT NULL,
    jumlah_pembayaran DECIMAL(10,2) NOT NULL,
    metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    tanggal_pembayaran TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    catatan TEXT,
    dibuat_oleh INT,
    FOREIGN KEY (piutang_id) REFERENCES piutang(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL
);

-- Table for stock adjustments
CREATE TABLE penyesuaian_stok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT NOT NULL,
    jenis_penyesuaian ENUM('in', 'out', 'damaged', 'expired', 'correction') NOT NULL,
    jumlah INT NOT NULL,
    stok_sebelumnya INT NOT NULL,
    stok_baru INT NOT NULL,
    alasan TEXT,
    nomor_referensi VARCHAR(50),
    pengguna_id INT,
    tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_produk_id (produk_id),
    INDEX idx_tanggal_penyesuaian (tanggal_penyesuaian)
);

-- Table for expenses (Pengeluaran)
CREATE TABLE pengeluaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_pengeluaran VARCHAR(20) UNIQUE,
    kategori VARCHAR(100) NOT NULL,
    deskripsi TEXT NOT NULL,
    jumlah DECIMAL(10,2) NOT NULL,
    metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    tanggal_pengeluaran DATE NOT NULL,
    file_struk VARCHAR(255),
    catatan TEXT,
    pengguna_id INT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_nomor_pengeluaran (nomor_pengeluaran),
    INDEX idx_tanggal_pengeluaran (tanggal_pengeluaran),
    INDEX idx_kategori (kategori)
);

-- Table for activity logs
CREATE TABLE log_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT,
    aksi VARCHAR(100) NOT NULL,
    modul VARCHAR(50) NOT NULL,
    deskripsi TEXT,
    alamat_ip VARCHAR(45),
    agen_pengguna TEXT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_pengguna_id (pengguna_id),
    INDEX idx_dibuat_pada (dibuat_pada),
    INDEX idx_modul (modul)
);

-- Table for system settings
CREATE TABLE pengaturan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kunci_pengaturan VARCHAR(100) UNIQUE NOT NULL,
    nilai_pengaturan TEXT,
    tipe_pengaturan VARCHAR(50) DEFAULT 'string',
    deskripsi TEXT,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ===================================
-- INSERT SAMPLE DATA
-- ===================================

-- Insert default admin user (username: admin, password: admin)
INSERT INTO pengguna (nama_pengguna, kata_sandi, nama_lengkap, peran) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'admin');

-- Insert sample products
INSERT INTO produk (kode, nama, harga_beli, harga_jual, stok, stok_minimal, kode_bar, kategori) VALUES
('BR001', 'Beras Premium Pandan Wangi', 45000, 50000, 100, 20, '8991234567001', 'Beras Premium'),
('BR002', 'Beras Medium Grade A', 35000, 40000, 150, 30, '8991234567002', 'Beras Medium'),
('BR003', 'Beras Ekonomis IR64', 25000, 30000, 200, 50, '8991234567003', 'Beras Ekonomis'),
('BR004', 'Beras Organik', 60000, 70000, 50, 10, '8991234567004', 'Beras Premium'),
('BR005', 'Beras Merah', 55000, 65000, 75, 15, '8991234567005', 'Beras Khusus');

-- Insert sample suppliers
INSERT INTO pemasok (kode, nama, orang_kontak, telepon, alamat, kota, syarat_pembayaran) VALUES
('SUP001', 'CV Beras Sejahtera', 'Budi Santoso', '08123456789', 'Jl. Raya Makmur No. 123', 'Jakarta', 'Net 30'),
('SUP002', 'UD Padi Makmur', 'Siti Aminah', '08234567890', 'Jl. Padi Emas No. 45', 'Bandung', 'Net 14'),
('SUP003', 'PT Beras Nusantara', 'Ahmad Yani', '08345678901', 'Jl. Industri No. 78', 'Surabaya', 'Cash on Delivery');

-- Insert sample customers
INSERT INTO pelanggan (kode, nama, telepon, alamat, kota) VALUES
('CUST001', 'Toko Sembako Jaya', '08345678901', 'Jl. Pasar Baru No. 67', 'Jakarta'),
('CUST002', 'Warung Makan Sederhana', '08456789012', 'Jl. Raya Selatan No. 89', 'Bogor'),
('CUST003', 'Restoran Padang Minang', '08567890123', 'Jl. Kuliner No. 23', 'Depok');

-- Insert system settings
INSERT INTO pengaturan (kunci_pengaturan, nilai_pengaturan, tipe_pengaturan, deskripsi) VALUES
('store_name', 'POS Toko Beras', 'string', 'Nama toko'),
('store_address', 'Jl. Contoh No. 123, Jakarta', 'string', 'Alamat toko'),
('store_phone', '08123456789', 'string', 'Nomor telepon toko'),
('store_email', 'info@tokoberas.com', 'string', 'Email toko'),
('tax_percentage', '0', 'number', 'Persentase pajak (%)'),
('receipt_footer', 'Terima kasih atas kunjungan Anda. Barang yang sudah dibeli tidak dapat dikembalikan.', 'string', 'Footer struk penjualan'),
('low_stock_alert', '1', 'boolean', 'Aktifkan alert stok menipis'),
('auto_print_receipt', '0', 'boolean', 'Cetak struk otomatis setelah transaksi'),
('currency', 'IDR', 'string', 'Mata uang');

-- Insert sample purchases (untuk history)
INSERT INTO pembelian (nomor_pembelian, pemasok_id, produk_id, jumlah, biaya, total_biaya, status_pembayaran, jumlah_bayar, pengguna_id) VALUES
('PO20260101001', 1, 1, 100, 45000, 4500000, 'paid', 4500000, 1),
('PO20260102001', 2, 2, 150, 35000, 5250000, 'paid', 5250000, 1),
('PO20260103001', 3, 3, 200, 25000, 5000000, 'paid', 5000000, 1);

-- Selesai restore database
SELECT 'Database berhasil di-restore!' as status;
SELECT CONCAT('Total Products: ', COUNT(*)) as info FROM produk;
SELECT CONCAT('Total Users: ', COUNT(*)) as info FROM pengguna;
SELECT CONCAT('Total Suppliers: ', COUNT(*)) as info FROM pemasok;
SELECT CONCAT('Total Customers: ', COUNT(*)) as info FROM pelanggan;
