-- Update database untuk fitur piutang/hutang
-- Jalankan script ini di phpMyAdmin atau MySQL CLI

USE pos_beras;

-- Tambahkan kolom status_pembayaran di tabel penjualan
ALTER TABLE penjualan 
ADD COLUMN IF NOT EXISTS status_pembayaran ENUM('lunas', 'belum_lunas', 'kredit') DEFAULT 'lunas' AFTER nama_pelanggan;

-- Tambahkan kolom jumlah_bayar dan sisa_hutang
ALTER TABLE penjualan 
ADD COLUMN IF NOT EXISTS jumlah_bayar DECIMAL(10,2) DEFAULT 0 AFTER status_pembayaran,
ADD COLUMN IF NOT EXISTS sisa_hutang DECIMAL(10,2) DEFAULT 0 AFTER jumlah_bayar;

-- Tambahkan kolom metode pembayaran
ALTER TABLE penjualan 
ADD COLUMN IF NOT EXISTS metode_pembayaran ENUM('tunai', 'transfer', 'kredit') DEFAULT 'tunai' AFTER sisa_hutang;

-- Buat tabel pembayaran piutang untuk tracking cicilan
CREATE TABLE IF NOT EXISTS pembayaran_piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    penjualan_id INT NOT NULL,
    jumlah_bayar DECIMAL(10,2) NOT NULL,
    metode_pembayaran ENUM('tunai', 'transfer') DEFAULT 'tunai',
    tanggal_bayar TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    keterangan TEXT,
    FOREIGN KEY (penjualan_id) REFERENCES penjualan(id) ON DELETE CASCADE
);

-- Update data lama, set semua yang sudah ada menjadi lunas
UPDATE penjualan 
SET status_pembayaran = 'lunas', 
    jumlah_bayar = total, 
    sisa_hutang = 0
WHERE status_pembayaran IS NULL OR status_pembayaran = '';

-- Tambahkan index untuk performa
CREATE INDEX idx_status_pembayaran ON penjualan(status_pembayaran);
CREATE INDEX idx_penjualan_id ON pembayaran_piutang(penjualan_id);

-- Insert sample data piutang (optional, untuk testing)
-- INSERT INTO penjualan (produk_id, jumlah, total, nomor_struk, nama_pelanggan, status_pembayaran, jumlah_bayar, sisa_hutang, metode_pembayaran) 
-- VALUES (1, 10, 500000, 'STR202601130001', 'Pelanggan Kredit', 'kredit', 200000, 300000, 'kredit');
