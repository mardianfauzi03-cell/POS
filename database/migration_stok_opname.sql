-- Migration untuk Stok Opname Tables
-- Ganti penyesuaian stok manual dengan proses stok opname terstruktur

-- 1. Tabel utama stok opname (session/periode)
CREATE TABLE IF NOT EXISTS stok_opname (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nomor_opname VARCHAR(50) NOT NULL UNIQUE,
    tanggal_opname DATE NOT NULL,
    tanggal_dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    tanggal_disetujui DATETIME NULL,
    status ENUM('draft', 'proses', 'selesai', 'dibatalkan') DEFAULT 'draft',
    keterangan TEXT,
    dibuat_oleh INT,
    disetujui_oleh INT NULL,
    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id),
    FOREIGN KEY (disetujui_oleh) REFERENCES pengguna(id),
    INDEX idx_status (status),
    INDEX idx_tanggal (tanggal_opname)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel detail stok opname (per produk)
CREATE TABLE IF NOT EXISTS stok_opname_detail (
    id INT PRIMARY KEY AUTO_INCREMENT,
    opname_id INT NOT NULL,
    produk_id INT NOT NULL,
    stok_sistem INT NOT NULL DEFAULT 0,
    stok_fisik INT DEFAULT NULL,
    selisih INT GENERATED ALWAYS AS (stok_fisik - stok_sistem) STORED,
    keterangan TEXT,
    tanggal_dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (opname_id) REFERENCES stok_opname(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    UNIQUE KEY unique_opname_produk (opname_id, produk_id),
    INDEX idx_opname (opname_id),
    INDEX idx_produk (produk_id),
    INDEX idx_selisih (selisih)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel history penyesuaian dari opname
CREATE TABLE IF NOT EXISTS stok_opname_penyesuaian (
    id INT PRIMARY KEY AUTO_INCREMENT,
    opname_id INT NOT NULL,
    opname_detail_id INT NOT NULL,
    produk_id INT NOT NULL,
    jumlah_awal INT NOT NULL,
    jumlah_akhir INT NOT NULL,
    selisih INT NOT NULL,
    tipe ENUM('tambah', 'kurang') NOT NULL,
    tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (opname_id) REFERENCES stok_opname(id) ON DELETE CASCADE,
    FOREIGN KEY (opname_detail_id) REFERENCES stok_opname_detail(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    INDEX idx_opname (opname_id),
    INDEX idx_produk (produk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel log scan dan input fisik multi-user (akumulasi)
CREATE TABLE IF NOT EXISTS stok_opname_scan_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    opname_id INT NOT NULL,
    opname_detail_id INT NOT NULL,
    produk_id INT NOT NULL,
    jumlah INT NOT NULL,
    mode ENUM('tambah', 'set') DEFAULT 'tambah',
    lokasi VARCHAR(100) NULL,
    keterangan VARCHAR(255) NULL,
    user_id INT NULL,
    user_name VARCHAR(100) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (opname_id) REFERENCES stok_opname(id) ON DELETE CASCADE,
    FOREIGN KEY (opname_detail_id) REFERENCES stok_opname_detail(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    INDEX idx_opname_detail (opname_detail_id),
    INDEX idx_opname (opname_id),
    INDEX idx_produk (produk_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Alter penyesuaian_stok table untuk kompatibilitas backwards (opsional)
-- Dapat ditambahkan kolom referensi ke stok opname
-- ALTER TABLE penyesuaian_stok ADD COLUMN opname_id INT NULL;
-- ALTER TABLE penyesuaian_stok ADD FOREIGN KEY (opname_id) REFERENCES stok_opname(id) ON DELETE SET NULL;

