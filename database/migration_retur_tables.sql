-- ============================================================================
-- MIGRATION: Tabel Retur Penjualan dan Retur Pembelian
-- ============================================================================

-- Tabel RETUR PENJUALAN (Sales Return)
CREATE TABLE IF NOT EXISTS retur_penjualan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_retur VARCHAR(20) NOT NULL UNIQUE,
    tanggal_retur TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    nomor_struk VARCHAR(20) NOT NULL,
    penjualan_id INT NOT NULL,
    produk_id INT NOT NULL,
    nama_produk VARCHAR(255) NOT NULL,
    jumlah_retur INT NOT NULL,
    satuan_digunakan VARCHAR(50),
    harga_satuan DECIMAL(15,2) NOT NULL,
    total_retur DECIMAL(15,2) NOT NULL,
    alasan_retur VARCHAR(255),
    keterangan TEXT,
    keterangan_persetujuan TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    diinput_oleh INT,
    disetujui_oleh INT,
    tanggal_persetujuan TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (penjualan_id) REFERENCES penjualan(id) ON DELETE RESTRICT,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE RESTRICT,
    FOREIGN KEY (diinput_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    FOREIGN KEY (disetujui_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    
    INDEX idx_nomor_retur (nomor_retur),
    INDEX idx_nomor_struk (nomor_struk),
    INDEX idx_status (status),
    INDEX idx_tanggal (tanggal_retur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel RETUR PEMBELIAN (Purchase Return)
CREATE TABLE IF NOT EXISTS retur_pembelian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_retur VARCHAR(20) NOT NULL UNIQUE,
    tanggal_retur TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    nomor_pembelian VARCHAR(20) NOT NULL,
    pembelian_id INT NOT NULL,
    produk_id INT NOT NULL,
    nama_produk VARCHAR(255) NOT NULL,
    jumlah_retur INT NOT NULL,
    satuan_digunakan VARCHAR(50),
    harga_satuan DECIMAL(15,2) NOT NULL,
    total_retur DECIMAL(15,2) NOT NULL,
    alasan_retur VARCHAR(255),
    keterangan TEXT,
    keterangan_persetujuan TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    diinput_oleh INT,
    disetujui_oleh INT,
    tanggal_persetujuan TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE RESTRICT,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE RESTRICT,
    FOREIGN KEY (diinput_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    FOREIGN KEY (disetujui_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    
    INDEX idx_nomor_retur (nomor_retur),
    INDEX idx_nomor_pembelian (nomor_pembelian),
    INDEX idx_status (status),
    INDEX idx_tanggal (tanggal_retur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TRIGGER: Auto-generate nomor_retur untuk retur_penjualan
-- ============================================================================
DELIMITER //

CREATE TRIGGER trg_retur_penjualan_nomor_retur
BEFORE INSERT ON retur_penjualan
FOR EACH ROW
BEGIN
    IF NEW.nomor_retur IS NULL OR NEW.nomor_retur = '' THEN
        SET NEW.nomor_retur = CONCAT(
            'RTP',
            DATE_FORMAT(NOW(), '%Y%m%d'),
            LPAD((SELECT COUNT(*) + 1 FROM retur_penjualan WHERE DATE(tanggal_retur) = CURDATE()), 4, '0')
        );
    END IF;
END//

-- ============================================================================
-- TRIGGER: Auto-generate nomor_retur untuk retur_pembelian
-- ============================================================================
CREATE TRIGGER trg_retur_pembelian_nomor_retur
BEFORE INSERT ON retur_pembelian
FOR EACH ROW
BEGIN
    IF NEW.nomor_retur IS NULL OR NEW.nomor_retur = '' THEN
        SET NEW.nomor_retur = CONCAT(
            'RTP',
            DATE_FORMAT(NOW(), '%Y%m%d'),
            LPAD((SELECT COUNT(*) + 1 FROM retur_pembelian WHERE DATE(tanggal_retur) = CURDATE()), 4, '0')
        );
    END IF;
END//

DELIMITER ;
