<?php
/**
 * Migration: Create transaksi_detail table
 * Purpose: Menyimpan detail lengkap setiap transaksi penjualan
 * Digunakan oleh: Laporan Penjualan, Detail Transaksi, Keuntungan, Dashboard
 */

require_once __DIR__ . '/../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS transaksi_detail (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_struk VARCHAR(20) NOT NULL,
    tanggal_transaksi DATETIME NOT NULL,
    produk_id INT NOT NULL,
    nama_produk VARCHAR(255) NOT NULL,
    kode_produk VARCHAR(50),
    harga_beli DECIMAL(12,2) NOT NULL,
    harga_jual DECIMAL(12,2) NOT NULL,
    jumlah INT NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL,
    keuntungan DECIMAL(14,2) NOT NULL,
    kasir_id INT,
    nama_kasir VARCHAR(100),
    nama_pelanggan VARCHAR(255),
    catatan TEXT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (produk_id) REFERENCES produk(id),
    FOREIGN KEY (kasir_id) REFERENCES pengguna(id),
    INDEX idx_nomor_struk (nomor_struk),
    INDEX idx_tanggal_transaksi (tanggal_transaksi),
    INDEX idx_produk_id (produk_id),
    INDEX idx_kasir_id (kasir_id)
);";

if ($conn->query($sql) === TRUE) {
    echo "✓ Tabel transaksi_detail berhasil dibuat/sudah ada<br>";
} else {
    echo "✗ Error membuat tabel: " . $conn->error . "<br>";
}

// Jika tabel penjualan lama ada dan transaksi_detail kosong, migrate data
$check_penjualan = $conn->query("SHOW TABLES LIKE 'penjualan'");
if ($check_penjualan && $check_penjualan->num_rows > 0) {
    $check_migration = $conn->query("SELECT COUNT(*) as cnt FROM transaksi_detail");
    $migration_row = $check_migration->fetch_assoc();
    
    if ($migration_row['cnt'] == 0) {
        $migrate_sql = "INSERT INTO transaksi_detail 
        (nomor_struk, tanggal_transaksi, produk_id, nama_produk, kode_produk, harga_beli, harga_jual, jumlah, subtotal, keuntungan, kasir_id, nama_kasir, nama_pelanggan, dibuat_pada)
        SELECT 
            pj.nomor_struk,
            pj.tanggal_penjualan,
            pj.produk_id,
            p.nama,
            p.kode,
            p.harga_beli,
            p.harga_jual,
            pj.jumlah,
            pj.total,
            (pj.total - (p.harga_beli * pj.jumlah)),
            pj.kasir_id,
            COALESCE(pg.nama_lengkap, 'N/A'),
            pj.nama_pelanggan,
            pj.tanggal_penjualan
        FROM penjualan pj
        JOIN produk p ON pj.produk_id = p.id
        LEFT JOIN pengguna pg ON pj.kasir_id = pg.id";
        
        if ($conn->query($migrate_sql) === TRUE) {
            $affected = $conn->affected_rows;
            echo "✓ Migrasi data lama: $affected record berhasil dimigrasikan ke transaksi_detail<br>";
        } else {
            echo "✗ Error migrasi: " . $conn->error . "<br>";
        }
    } else {
        echo "✓ Data transaksi_detail sudah ada, skip migrasi<br>";
    }
}

echo "<br><strong>Migration Complete!</strong><br>";
echo "Tabel transaksi_detail siap digunakan.<br>";
?>
