USE pos_beras;

-- Add code column to products table
ALTER TABLE products ADD COLUMN code VARCHAR(50) UNIQUE AFTER id;

-- Update existing products with codes
UPDATE products SET code = CONCAT('BR', LPAD(id, 3, '0')) WHERE code IS NULL;
