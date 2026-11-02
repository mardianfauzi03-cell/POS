-- Add keterangan_persetujuan column to retur_penjualan and retur_pembelian tables
-- This script checks if the column exists before adding it using the PHP migration script

ALTER TABLE retur_penjualan 
ADD COLUMN keterangan_persetujuan TEXT NULL AFTER tanggal_persetujuan;

ALTER TABLE retur_pembelian 
ADD COLUMN keterangan_persetujuan TEXT NULL AFTER tanggal_persetujuan;
