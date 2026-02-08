<?php
require_once __DIR__ . '/config/db.php';

echo "=== CURRENT DATABASE STRUCTURE ===\n\n";

$tables = [
    'pengguna', 'produk', 'penjualan', 'pemasok', 'pembelian', 
    'pelanggan', 'piutang', 'pembayaran_piutang', 'penyesuaian_stok', 
    'pengeluaran', 'log_aktivitas', 'pengaturan', 'kategori', 'satuan', 
    'produk_satuan', 'transaksi_detail'
];

foreach($tables as $table) {
    echo "Table: $table\n";
    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        while($row = $result->fetch_assoc()) {
            echo "  " . $row['Field'] . " - " . $row['Type'] . "\n";
        }
    } else {
        echo "  Error: " . $conn->error . "\n";
    }
    echo "\n";
}

echo "=== ALTER STATEMENTS TO FIX COLUMN NAMES ===\n\n";

// Generate ALTER TABLE statements to rename columns to match PHP code
$alter_statements = [];

// pengguna table
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN username nama_pengguna VARCHAR(50) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN password kata_sandi VARCHAR(255) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN full_name nama_lengkap VARCHAR(255) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN email surel VARCHAR(255) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN phone telepon VARCHAR(20) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN role peran ENUM('admin', 'kasir', 'manager', 'owner') DEFAULT 'kasir'";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN last_login login_terakhir TIMESTAMP NULL";
$alter_statements[] = "ALTER TABLE pengguna CHANGE COLUMN is_active aktif BOOLEAN DEFAULT TRUE";

// produk table
$alter_statements[] = "ALTER TABLE produk CHANGE COLUMN barcode kode_bar VARCHAR(100) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE produk CHANGE COLUMN is_active aktif BOOLEAN DEFAULT TRUE";
$alter_statements[] = "ALTER TABLE produk CHANGE COLUMN created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$alter_statements[] = "ALTER TABLE produk CHANGE COLUMN updated_at diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";

// penjualan table
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN product_id produk_id INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN quantity jumlah INT NOT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN total total DECIMAL(10,2) NOT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN receipt_number nomor_struk VARCHAR(20) NOT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN customer_name nama_pelanggan VARCHAR(255) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN payment_method metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash'";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN payment_amount jumlah_dibayar DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN change_amount kembalian DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN cashier_id kasir_id INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE penjualan CHANGE COLUMN sale_date tanggal_penjualan TIMESTAMP DEFAULT CURRENT_TIMESTAMP";

// pemasok table
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN code kode VARCHAR(50) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN contact_person kontak_person VARCHAR(255) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN phone telepon VARCHAR(20) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN address alamat TEXT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN city kota VARCHAR(100) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN postal_code kode_pos VARCHAR(10) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN tax_number npwp VARCHAR(50) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN payment_terms syarat_pembayaran VARCHAR(100) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN is_active aktif BOOLEAN DEFAULT TRUE";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$alter_statements[] = "ALTER TABLE pemasok CHANGE COLUMN updated_at diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";

// pembelian table
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN purchase_number nomor_pembelian VARCHAR(20) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN supplier_id pemasok_id INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN quantity jumlah INT NOT NULL";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN cost biaya DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN total_cost total_biaya DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN payment_status status_pembayaran ENUM('pending', 'paid', 'partial') DEFAULT 'paid'";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN payment_amount jumlah_dibayar DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN user_id pengguna_id INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE pembelian CHANGE COLUMN purchase_date tanggal_pembelian TIMESTAMP DEFAULT CURRENT_TIMESTAMP";

// pelanggan table
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN total_purchases total_pembelian DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN total_transactions total_transaksi INT DEFAULT 0";
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN last_transaction_date tanggal_transaksi_terakhir TIMESTAMP NULL";
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN is_active aktif BOOLEAN DEFAULT TRUE";
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$alter_statements[] = "ALTER TABLE pelanggan CHANGE COLUMN updated_at diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";

// piutang table
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN invoice_number nomor_faktur VARCHAR(20) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN customer_id pelanggan_id INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN receipt_number nomor_struk VARCHAR(20) DEFAULT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN total_amount total_jumlah DECIMAL(10,2) NOT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN paid_amount jumlah_dibayar DECIMAL(10,2) DEFAULT 0";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN remaining_amount sisa_jumlah DECIMAL(10,2) NOT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN due_date tanggal_jatuh_tempo DATE DEFAULT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN created_by dibuat_oleh INT DEFAULT NULL";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN created_at dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$alter_statements[] = "ALTER TABLE piutang CHANGE COLUMN updated_at diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";

// pembayaran_piutang table
$alter_statements[] = "ALTER TABLE pembayaran_piutang CHANGE COLUMN receivable_id piutang_id INT NOT NULL";
$alter_statements[] = "ALTER TABLE pembayaran_piutang CHANGE COLUMN payment_amount jumlah_pembayaran DECIMAL(10,2) NOT NULL";
$alter_statements[] = "ALTER TABLE pembayaran_piutang CHANGE COLUMN payment_method metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash'";
$alter_statements[] = "ALTER TABLE pembayaran_piutang CHANGE COLUMN payment_date tanggal_pembayaran TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$alter_statements[] = "ALTER TABLE pembayaran_piutang CHANGE COLUMN created_by dibuat_oleh INT DEFAULT NULL";

// pengaturan table - keep as is since PHP code uses these names

// kategori table - already correct

// satuan table - already correct

// produk_satuan table - already correct

// transaksi_detail table - already correct

foreach($alter_statements as $sql) {
    echo $sql . ";\n";
}

echo "\n=== EXECUTING ALTER STATEMENTS ===\n\n";

foreach($alter_statements as $sql) {
    echo "Executing: $sql\n";
    if ($conn->query($sql) === TRUE) {
        echo "✓ Success\n";
    } else {
        echo "✗ Error: " . $conn->error . "\n";
    }
    echo "\n";
}
?>