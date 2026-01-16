-- Add konversi column to satuan table for tiered unit support
-- 1 satuan = X unit of smallest satuan

ALTER TABLE satuan ADD COLUMN konversi DECIMAL(10,3) DEFAULT 1.000 COMMENT 'Conversion factor to base unit (1 satuan = konversi x base unit)';

-- Example data:
-- satuan "pcs" (smallest unit) = 1.000 konversi
-- satuan "karton" = 40.000 konversi (1 karton = 40 pcs)
-- satuan "dus" = 12.000 konversi (1 dus = 12 pcs)
