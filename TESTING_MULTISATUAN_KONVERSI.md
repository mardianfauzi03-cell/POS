# Testing Guide: Multisatuan Bertingkat dengan Konversi Factor

## Overview
This test guide verifies the implementation of tiered units (multisatuan bertingkat) with automatic stock conversion based on konversi factors.

## Feature Summary
- **Konversi Column**: Added to `satuan` table to track conversion factors (1 unit = X base units)
- **Tiered Units**: Support for multiple units per product (e.g., Pcs, Karton where 1 Karton = 40 Pcs)
- **Automatic Stock Reduction**: Stock decreases based on selected unit's konversi factor
- **Receipt Display**: Shows selected unit and konversi factor on transaction receipt

## Database Changes
```sql
ALTER TABLE satuan ADD COLUMN konversi DECIMAL(10,3) DEFAULT 1.000 COMMENT 'Conversion factor to base unit';
```

## Test Scenario: Mie Instan with Tiered Units

### Step 1: Create Units in Multisatuan Menu
1. Go to **Multisatuan** menu
2. Add new units:
   - **Unit 1: Pcs (pieces)**
     - Nama Satuan: Pcs
     - Berat (kg): 0.1
     - **Konversi: 1** (base unit)
     - Deskripsi: Pieces
   
   - **Unit 2: Karton**
     - Nama Satuan: Karton
     - Berat (kg): 4.0
     - **Konversi: 40** (1 karton = 40 pcs)
     - Deskripsi: Carton with 40 pieces

3. Verify units appear in table with konversi values displayed

### Step 2: Configure Product with Multiple Units
1. Go to **Multisatuan** menu → **Kelola Harga Produk per Satuan**
2. Select product: "Mie Instan" (or any existing product)
3. Map units to product:
   - **Pcs Unit**: Set harga_jual = Rp 1.000 (per piece)
   - **Karton Unit**: Set harga_jual = Rp 35.000 (per carton, 35 pcs)
   
4. Set one as default (e.g., Pcs as default)
5. Verify both units appear in product units table

### Step 3: Initialize Stock
1. Go to **Products** menu
2. Edit "Mie Instan" product
3. Set stock to **80** (representing 80 pieces or 2 kartons)
4. Save product

### Step 4: Test Sales Transaction
1. Go to **Penjualan (Sales)** menu
2. Search and add "Mie Instan" product
3. In cart table:
   - Verify satuan dropdown shows both options: "Pcs" and "Karton (×40)"
   - Default satuan should be "Pcs" (if configured)
   
4. **Test Pcs Purchase**:
   - Select "Pcs" satuan
   - Set quantity to 10
   - Price should update to Rp 1.000/pcs
   - Subtotal should be Rp 10.000
   - Click "Bayar & Cetak" (pay & print)
   
5. **Verify Stock Reduction**:
   - Go back to Products → check Mie Instan stock
   - Expected: 80 - 10 = **70 pieces** ✓

6. **Test Karton Purchase**:
   - Add Mie Instan again (stock should be 70)
   - Select "Karton" satuan in dropdown
   - Set quantity to 1
   - Price should update to Rp 35.000 (per karton)
   - Click "Bayar & Cetak"
   
7. **Verify Stock Reduction with Konversi**:
   - Go back to Products → check Mie Instan stock
   - Expected: 70 - (1 × 40) = **30 pieces** ✓
   - Stock reduced by 40 because 1 karton = 40 pcs

### Step 5: Verify Receipt Display
1. In the sales transaction:
   - After clicking "Bayar & Cetak", a popup window opens
   - Receipt (Struk) should show:
     - Product name: "Mie Instan"
     - **Unit/Satuan**: "Karton" (should display the selected unit name)
     - Quantity: 1
     - Price per unit: Rp 35.000
     - Total: Rp 35.000
   
2. Verify receipt shows all selected units correctly (Pcs or Karton)

### Step 6: Edge Cases Testing

#### Test 6a: Exceed Stock Limit
1. Current stock: 30 pcs
2. Try to purchase 2 kartons (80 pcs needed, only 30 available)
3. Expected: Error alert "Stok tidak mencukupi" (insufficient stock)
4. Transaction should NOT be processed

#### Test 6b: Mixed Units in Single Transaction
1. Add Mie Instan twice to cart:
   - First item: 5 Pcs @ Rp 1.000 = Rp 5.000
   - Second item: 1 Karton @ Rp 35.000 = Rp 35.000
2. Total: Rp 40.000
3. Stock reduction: 5 + 40 = 45 pcs
4. New stock: 30 - 45 = -15 (should be blocked with stock validation error)

#### Test 6c: Fractional Konversi
1. Create unit: "Bundle" with Konversi: 2.5
2. Add product with 100 pcs stock
3. Purchase 10 bundles
4. Expected stock: 100 - (10 × 2.5) = 75 pcs

### Step 7: Database Verification
```sql
-- Check satuan table has konversi column
SELECT id, nama_satuan, konversi FROM satuan;

-- Example output:
-- id | nama_satuan | konversi
-- 1  | Pcs         | 1.000
-- 2  | Karton      | 40.000
-- 3  | Dus         | 12.000

-- Verify penjualan (sales) records
SELECT p.id, p.nama, s.nama_satuan, pj.satuan_id, pj.jumlah 
FROM penjualan pj
JOIN produk p ON pj.produk_id = p.id
JOIN satuan s ON pj.satuan_id = s.id
WHERE p.nama LIKE '%Mie%'
ORDER BY pj.created_at DESC;
```

## Expected Behavior Summary

| Action | Input | Expected Output | Status |
|--------|-------|-----------------|--------|
| Add unit with konversi | Karton, konversi=40 | Unit saved with konversi | ✓ |
| Display satuan in dropdown | Multiple satuan | Shows "Karton (×40)" format | ✓ |
| Purchase with konversi | 1 Karton, stok=80 | Stock reduced by 40 (80-40=40) | ✓ |
| Receipt shows unit | Transaction saved | Struk displays "Karton" satuan | ✓ |
| Insufficient stock | Need 100, have 50 | Error alert, no transaction | ✓ |
| Fractional konversi | Konversi=2.5 | Math: qty × 2.5 = reduction | ✓ |

## Rollback Instructions (If Needed)
If you need to remove the konversi feature:
```sql
-- Drop the column (WARNING: loses data)
ALTER TABLE satuan DROP COLUMN konversi;

-- Or set all konversi to 1 (preserves functionality)
UPDATE satuan SET konversi = 1;
```

## Files Modified
1. **Database Migration**: `database/add_konversi_column.sql`
2. **Satuan Management**: `modules/products/multisatuan.php`
3. **Satuan Processing**: `modules/products/process_satuan.php`
4. **Sales Display**: `modules/sales/sales.php`
5. **Sales Processing**: `modules/sales/process_sale.php`
6. **Satuan AJAX**: `modules/sales/get_satuan_produk.php`

## Notes
- Konversi factor is stored as DECIMAL(10,3) for precision (supports up to 1000.000)
- Default konversi = 1.000 for backward compatibility
- Stock calculation uses: `new_stock = current_stock - (quantity × konversi)`
- Receipt always shows the exact unit name and quantity purchased, regardless of konversi

## Success Criteria
✓ Database: satuan table has konversi column  
✓ UI: Multisatuan form allows setting konversi  
✓ Display: Satuan dropdown shows konversi info (×40, ×12, etc)  
✓ Logic: Stock calculation uses konversi factor  
✓ Receipt: Shows selected satuan name and quantity  
✓ Validation: Blocks transactions exceeding available stock with konversi factor  
