-- Database for POS Toko Beras (Updated Version)
CREATE DATABASE IF NOT EXISTS pos_beras;
USE pos_beras;

-- Table for products (rice varieties)
CREATE TABLE IF NOT EXISTS produk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE,
    nama VARCHAR(255) NOT NULL,
    kategori_id INT,
    harga_beli DECIMAL(10,2) NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    satuan_default VARCHAR(20) DEFAULT 'kg',
    barcode VARCHAR(100) UNIQUE,
    deskripsi TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL
);

-- Table for sales
CREATE TABLE IF NOT EXISTS penjualan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT,
    quantity INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    receipt_number VARCHAR(20) NOT NULL,
    customer_name VARCHAR(255),
    payment_method ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    payment_amount DECIMAL(10,2) DEFAULT 0,
    change_amount DECIMAL(10,2) DEFAULT 0,
    discount DECIMAL(10,2) DEFAULT 0,
    tax DECIMAL(10,2) DEFAULT 0,
    notes TEXT,
    cashier_id INT,
    sale_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES produk(id) ON DELETE SET NULL,
    FOREIGN KEY (cashier_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_receipt_number (receipt_number),
    INDEX idx_sale_date (sale_date)
);

-- Table for users
CREATE TABLE IF NOT EXISTS pengguna (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(255),
    email VARCHAR(255),
    phone VARCHAR(20),
    role ENUM('admin', 'kasir', 'manager', 'owner') DEFAULT 'kasir',
    is_active BOOLEAN DEFAULT TRUE,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username)
);

-- Table for suppliers
CREATE TABLE IF NOT EXISTS pemasok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) UNIQUE,
    name VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255),
    phone VARCHAR(20),
    email VARCHAR(255),
    address TEXT,
    city VARCHAR(100),
    postal_code VARCHAR(10),
    tax_number VARCHAR(50),
    payment_terms VARCHAR(100),
    notes TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for purchases
CREATE TABLE IF NOT EXISTS pembelian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_number VARCHAR(20) UNIQUE,
    supplier_id INT,
    product_id INT,
    quantity INT NOT NULL,
    cost DECIMAL(10,2) NOT NULL,
    total_cost DECIMAL(10,2) NOT NULL,
    discount DECIMAL(10,2) DEFAULT 0,
    tax DECIMAL(10,2) DEFAULT 0,
    payment_status ENUM('pending', 'paid', 'partial') DEFAULT 'paid',
    payment_amount DECIMAL(10,2) DEFAULT 0,
    notes TEXT,
    user_id INT,
    purchase_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES pemasok(id) ON DELETE SET NULL,
    FOREIGN KEY (product_id) REFERENCES produk(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_purchase_number (purchase_number),
    INDEX idx_purchase_date (purchase_date)
);

-- Table for customers
CREATE TABLE IF NOT EXISTS pelanggan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) UNIQUE,
    name VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(255),
    address TEXT,
    city VARCHAR(100),
    postal_code VARCHAR(10),
    total_purchases DECIMAL(10,2) DEFAULT 0,
    total_transactions INT DEFAULT 0,
    last_transaction_date TIMESTAMP NULL,
    notes TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_phone (phone),
    INDEX idx_code (code)
);

-- Table for receivables (Piutang)
CREATE TABLE IF NOT EXISTS piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(20) UNIQUE,
    customer_id INT,
    receipt_number VARCHAR(20),
    total_amount DECIMAL(10,2) NOT NULL,
    paid_amount DECIMAL(10,2) DEFAULT 0,
    remaining_amount DECIMAL(10,2) NOT NULL,
    due_date DATE,
    status ENUM('unpaid', 'partial', 'paid', 'overdue') DEFAULT 'unpaid',
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES pelanggan(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_invoice_number (invoice_number),
    INDEX idx_status (status),
    INDEX idx_due_date (due_date)
);

-- Table for receivable payments
CREATE TABLE IF NOT EXISTS pembayaran_piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    receivable_id INT NOT NULL,
    payment_amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    created_by INT,
    FOREIGN KEY (receivable_id) REFERENCES piutang(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES pengguna(id) ON DELETE SET NULL
);

-- Table for stock adjustments
CREATE TABLE IF NOT EXISTS penyesuaian_stok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    adjustment_type ENUM('in', 'out', 'damaged', 'expired', 'correction') NOT NULL,
    quantity INT NOT NULL,
    previous_stock INT NOT NULL,
    new_stock INT NOT NULL,
    reason TEXT,
    reference_number VARCHAR(50),
    user_id INT,
    adjustment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES produk(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_product_id (product_id),
    INDEX idx_adjustment_date (adjustment_date)
);

-- Table for expenses (Pengeluaran)
CREATE TABLE IF NOT EXISTS pengeluaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expense_number VARCHAR(20) UNIQUE,
    category VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    expense_date DATE NOT NULL,
    receipt_file VARCHAR(255),
    notes TEXT,
    user_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_expense_number (expense_number),
    INDEX idx_expense_date (expense_date),
    INDEX idx_category (category)
);

-- Table for activity logs
CREATE TABLE IF NOT EXISTS log_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at),
    INDEX idx_module (module)
);

-- Table for system settings
CREATE TABLE IF NOT EXISTS pengaturan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_type VARCHAR(50) DEFAULT 'string',
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert sample data for products
INSERT INTO products (code, name, cost_price, price, stock, min_stock, barcode) VALUES
('BR001', 'Beras Premium', 45000, 50000, 100, 20, '8991234567001'),
('BR002', 'Beras Medium', 35000, 40000, 150, 30, '8991234567002'),
('BR003', 'Beras Ekonomis', 25000, 30000, 200, 50, '8991234567003')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Insert sample suppliers
INSERT INTO suppliers (code, name, contact_person, phone, address, city) VALUES
('SUP001', 'CV Beras Sejahtera', 'Budi Santoso', '08123456789', 'Jl. Raya Makmur No. 123', 'Jakarta'),
('SUP002', 'UD Padi Makmur', 'Siti Aminah', '08234567890', 'Jl. Padi Emas No. 45', 'Bandung')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Insert sample customers
INSERT INTO customers (code, name, phone, address, city) VALUES
('CUST001', 'Toko Sembako Jaya', '08345678901', 'Jl. Pasar Baru No. 67', 'Jakarta'),
('CUST002', 'Warung Makan Sederhana', '08456789012', 'Jl. Raya Selatan No. 89', 'Bogor')
ON DUPLICATE KEY UPDATE code = code;

-- Insert system settings
INSERT INTO settings (setting_key, setting_value, setting_type, description) VALUES
('store_name', 'POS Toko Beras', 'string', 'Nama toko'),
('store_address', 'Jl. Contoh No. 123, Jakarta', 'string', 'Alamat toko'),
('store_phone', '08123456789', 'string', 'Nomor telepon toko'),
('tax_percentage', '0', 'number', 'Persentase pajak (%)'),
('receipt_footer', 'Terima kasih atas kunjungan Anda', 'string', 'Footer struk penjualan'),
('low_stock_alert', '1', 'boolean', 'Aktifkan alert stok menipis'),
('auto_print_receipt', '0', 'boolean', 'Cetak struk otomatis setelah transaksi')
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP;

-- Update existing products with codes if code is null
UPDATE products SET code = CONCAT('BR', LPAD(id, 3, '0')) WHERE code IS NULL OR code = '';

-- Add barcode if not exists
UPDATE products SET barcode = CONCAT('899123456700', id) WHERE barcode IS NULL OR barcode = '';

-- Table for categories
CREATE TABLE IF NOT EXISTS kategori (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(255) NOT NULL UNIQUE,
    deskripsi TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for units
CREATE TABLE IF NOT EXISTS satuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_satuan VARCHAR(50) NOT NULL UNIQUE,
    berat_kg DECIMAL(10,3) NOT NULL, -- berat dalam kg
    deskripsi TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for product units (multisatuan)
CREATE TABLE IF NOT EXISTS produk_satuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT NOT NULL,
    satuan_id INT NOT NULL,
    harga_jual DECIMAL(10,2) NOT NULL,
    is_default BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    FOREIGN KEY (satuan_id) REFERENCES satuan(id) ON DELETE CASCADE,
    UNIQUE KEY unique_produk_satuan (produk_id, satuan_id)
);

-- Insert default categories
INSERT IGNORE INTO kategori (nama, deskripsi) VALUES 
('Beras', 'Berbagai jenis beras'),
('Bahan Pokok', 'Bahan makanan pokok lainnya'),
('Lainnya', 'Kategori lainnya');

-- Insert default units
INSERT IGNORE INTO satuan (nama_satuan, berat_kg, deskripsi) VALUES 
('kg', 1.000, 'Kilogram'),
('karung', 50.000, 'Karung beras 50kg'),
('sak', 25.000, 'Sak beras 25kg'),
('ons', 0.100, 'Ons'),
('gram', 0.001, 'Gram');
