-- Database for POS Toko Beras
CREATE DATABASE IF NOT EXISTS pos_beras;
USE pos_beras;

-- Table for products (rice varieties)
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) UNIQUE,
    name VARCHAR(255) NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for sales
CREATE TABLE sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT,
    quantity INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    receipt_number VARCHAR(20) NOT NULL,
    customer_name VARCHAR(255),
    sale_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Table for users
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for suppliers
CREATE TABLE suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    contact VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table for purchases
CREATE TABLE purchases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT,
    product_id INT,
    quantity INT NOT NULL,
    cost DECIMAL(10,2) NOT NULL,
    purchase_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Insert sample data
INSERT INTO products (code, name, price, stock) VALUES
('BR001', 'Beras Premium', 50000, 100),
('BR002', 'Beras Medium', 40000, 150),
('BR003', 'Beras Ekonomis', 30000, 200);

-- Alter table to add role column if not exists
ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM('admin', 'user') DEFAULT 'user';

-- Alter table to add code column if not exists
ALTER TABLE products ADD COLUMN IF NOT EXISTS code VARCHAR(50) UNIQUE AFTER id;

-- Update existing products with codes if code is null
UPDATE products SET code = CONCAT('BR', LPAD(id, 3, '0')) WHERE code IS NULL;

-- Insert sample user with admin role
INSERT INTO users (username, password, role) VALUES ('admin', MD5('admin123'), 'admin') ON DUPLICATE KEY UPDATE role = 'admin';

-- Insert sample supplier
INSERT INTO suppliers (name, contact) VALUES ('Supplier A', '08123456789');
