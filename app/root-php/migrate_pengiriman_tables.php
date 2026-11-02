<?php
/**
 * Migration untuk membuat tabel Pengiriman dan PO Barang
 * Jalankan file ini sekali untuk membuat tabel
 */

require_once dirname(__DIR__, 2) . '/config/db.php';

try {
    // 1. Tabel untuk PO BARANG (Purchase Order - Usulan barang ke supplier)
    $po_table = "CREATE TABLE IF NOT EXISTS po_barang (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nomor_po VARCHAR(50) UNIQUE NOT NULL,
        tanggal_po DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        supplier_id INT NOT NULL,
        status ENUM('Draft', 'Sent', 'Confirmed', 'Received', 'Cancelled') DEFAULT 'Draft',
        total_harga DECIMAL(15, 2) DEFAULT 0,
        keterangan TEXT,
        dibuat_oleh INT NOT NULL,
        dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        diupdate_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_supplier_id (supplier_id),
        INDEX idx_tanggal_po (tanggal_po),
        INDEX idx_status (status),
        FOREIGN KEY (supplier_id) REFERENCES pemasok(id),
        FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($po_table)) {
        echo "✓ Tabel po_barang berhasil dibuat<br>";
    } else {
        echo "✗ Error membuat tabel po_barang: " . $conn->error . "<br>";
    }

    // 2. Tabel detail PO BARANG
    $po_detail_table = "CREATE TABLE IF NOT EXISTS po_barang_detail (
        id INT AUTO_INCREMENT PRIMARY KEY,
        po_id INT NOT NULL,
        produk_id INT NOT NULL,
        jumlah DECIMAL(10, 2) NOT NULL,
        satuan VARCHAR(50) NOT NULL,
        harga_satuan DECIMAL(12, 2) NOT NULL,
        subtotal DECIMAL(15, 2) NOT NULL,
        INDEX idx_po_id (po_id),
        INDEX idx_produk_id (produk_id),
        FOREIGN KEY (po_id) REFERENCES po_barang(id) ON DELETE CASCADE,
        FOREIGN KEY (produk_id) REFERENCES produk(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($po_detail_table)) {
        echo "✓ Tabel po_barang_detail berhasil dibuat<br>";
    } else {
        echo "✗ Error membuat tabel po_barang_detail: " . $conn->error . "<br>";
    }

    // 3. Tabel untuk PENGIRIMAN ANTAR TOKO
    $pengiriman_table = "CREATE TABLE IF NOT EXISTS pengiriman_antar_toko (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nomor_pengiriman VARCHAR(50) UNIQUE NOT NULL,
        tanggal_pengiriman DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        toko_asal VARCHAR(100) NOT NULL,
        toko_tujuan VARCHAR(100) NOT NULL,
        status ENUM('Draft', 'Dikirim', 'Diterima', 'Dibatalkan') DEFAULT 'Draft',
        total_jumlah DECIMAL(10, 2) DEFAULT 0,
        keterangan TEXT,
        dibuat_oleh INT NOT NULL,
        dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        diupdate_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_toko_asal (toko_asal),
        INDEX idx_toko_tujuan (toko_tujuan),
        INDEX idx_tanggal_pengiriman (tanggal_pengiriman),
        INDEX idx_status (status),
        FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($pengiriman_table)) {
        echo "✓ Tabel pengiriman_antar_toko berhasil dibuat<br>";
    } else {
        echo "✗ Error membuat tabel pengiriman_antar_toko: " . $conn->error . "<br>";
    }

    // 4. Tabel detail PENGIRIMAN ANTAR TOKO
    $pengiriman_detail_table = "CREATE TABLE IF NOT EXISTS pengiriman_antar_toko_detail (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pengiriman_id INT NOT NULL,
        produk_id INT NOT NULL,
        jumlah DECIMAL(10, 2) NOT NULL,
        satuan VARCHAR(50) NOT NULL,
        harga_per_unit DECIMAL(12, 2) NOT NULL,
        subtotal DECIMAL(15, 2) NOT NULL,
        INDEX idx_pengiriman_id (pengiriman_id),
        INDEX idx_produk_id (produk_id),
        FOREIGN KEY (pengiriman_id) REFERENCES pengiriman_antar_toko(id) ON DELETE CASCADE,
        FOREIGN KEY (produk_id) REFERENCES produk(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($pengiriman_detail_table)) {
        echo "✓ Tabel pengiriman_antar_toko_detail berhasil dibuat<br>";
    } else {
        echo "✗ Error membuat tabel pengiriman_antar_toko_detail: " . $conn->error . "<br>";
    }

    // 5. Tabel log pengurangan stok (untuk tracking pengiriman antar toko)
    $stok_log_table = "CREATE TABLE IF NOT EXISTS log_pengurangan_stok (
        id INT AUTO_INCREMENT PRIMARY KEY,
        produk_id INT NOT NULL,
        jumlah_dikurangi DECIMAL(10, 2) NOT NULL,
        alasan ENUM('Pengiriman_Antar_Toko', 'Penjualan', 'Adjustment', 'Return') DEFAULT 'Adjustment',
        referensi_id INT,
        referensi_tipe VARCHAR(50),
        keterangan TEXT,
        dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_produk_id (produk_id),
        INDEX idx_alasan (alasan),
        FOREIGN KEY (produk_id) REFERENCES produk(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if ($conn->query($stok_log_table)) {
        echo "✓ Tabel log_pengurangan_stok berhasil dibuat<br>";
    } else {
        echo "✗ Error membuat tabel log_pengurangan_stok: " . $conn->error . "<br>";
    }

    echo "<br><strong>✓ Semua tabel berhasil dibuat!</strong>";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>
