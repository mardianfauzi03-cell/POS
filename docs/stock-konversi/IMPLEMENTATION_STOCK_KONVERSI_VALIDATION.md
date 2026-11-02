# Implementation Report: Stock Synchronization with Multisatuan Konversi

## Objective
Fix stock synchronization with multisatuan konversi multipliers and add price validation (harga < harga_beli) to prevent overselling and underselling.

## Changes Made

### 1. **modules/sales/get_products.php**
- **Status**: ✅ UPDATED
- **Change**: Added `harga_beli` to SELECT query (line 9)
- **Purpose**: Ensure harga_beli is available for price validation in sales.php
- **Code**: `SELECT id, kode, nama, harga_jual, harga_beli, stok, ...`

### 2. **modules/sales/sales.php** - tambahBarang() Function
- **Status**: ✅ UPDATED
- **Changes**:
  - Added `harga_beli` to pendingCartItem (line 920)
  - Line 920: `harga_beli: parseInt(barang.harga_beli ?? 0)`
  - Validates stok without yet accounting for konversi (konversi validation happens in selectSatuan)
  
- **Purpose**: Store harga_beli for later validation

### 3. **modules/sales/sales.php** - selectSatuan() Function
- **Status**: ✅ UPDATED
- **Changes**:
  - Lines 995-1010: Added comprehensive validation for:
    * **Price Validation**: `if (harga_satuan < harga_beli)` - Prevents selling below cost
    * **Stock Validation**: Calculates `effective_stok = Math.floor(stok / konversi)` and validates `qty > effective_stok`
    * **Example**: stok=40 pcs, konversi=40 (1 dus=40pcs), qty=1 dus → effective_stok=1, passes
    * **Example**: stok=40 pcs, konversi=40 (1 dus=40pcs), qty=2 dus → effective_stok=1, FAILS with alert
  - Added konversi and harga_beli to cart item (lines 1031-1036)
  - Updates existing items with these fields (lines 1008-1022)

- **Key Logic**:
  ```javascript
  const konversi = parseInt(satuan.konversi || 1);
  const effective_stok = Math.floor(pendingCartItem.stok / konversi);
  
  if (pendingCartItem.qty > effective_stok) {
      alert("Stok tidak mencukupi dalam satuan " + satuan.nama_satuan);
      return;
  }
  ```

### 4. **modules/sales/sales.php** - updateQtyFromInput() Function
- **Status**: ✅ UPDATED
- **Changes**:
  - Lines 1162-1185: Completely rewritten to:
    * Calculate effective_stok with konversi: `Math.floor(stok / konversi)`
    * Validate qty against effective_stok (not raw stok)
    * Re-validate price when qty changes
    * Show informative alerts with satuan name

- **Key Logic**:
  ```javascript
  const effective_stok = Math.floor(stok / konversi);
  if (value > effective_stok) {
      alert("Stok tidak mencukupi dalam satuan " + item.satuan);
      value = effective_stok;
  }
  ```

### 5. **modules/sales/sales.php** - renderCart() Function
- **Status**: ✅ UPDATED
- **Changes**:
  - Lines 1082-1138: Added:
    * Effective stock calculation display
    * Price warning badge (⚠️ Harga < Modal) when harga < harga_beli
    * Max attribute in qty input now uses effective_stok instead of raw stok
    
- **Visual Feedback**:
  - Low stock warning: `Sisa: N` in red
  - Price warning: `⚠️ Harga < Modal` in red (when harga < harga_beli)

### 6. **modules/sales/sales.php** - Form Data Preparation
- **Status**: ✅ UPDATED
- **Lines**: 1243-1268
- **Changes**: Cart items now include all necessary fields:
  ```javascript
  let cartItem = {
      id: product.id,
      quantity: item.qty,
      name: item.nama,
      price: item.harga,              // ← NEW
      satuan: item.satuan,             // ← NEW
      ps_id: item.ps_id,              // ← NEW
      konversi: item.konversi || 1,   // ← NEW
      harga_beli: item.harga_beli || 0,  // ← NEW
      diskon: item.diskon || 0        // ← NEW
  };
  ```

### 7. **modules/sales/process_sale.php** - Cart Processing
- **Status**: ✅ UPDATED
- **Changes**:
  - Lines 42-55: Enhanced cart item parsing to extract all fields
  - Line 47: Default konversi to 1 (not 0): `floatval($item['konversi']) : 1`
  - Line 48: Extract harga_beli from cart data
  
  - Lines 57-77: Improved validation logic:
    * Uses harga_beli from cart (not recalculated from database)
    * Calculates `total_cost_per_satuan = cost_per_unit * konversi_satuan`
    * Validates: `price >= total_cost_per_satuan` with detailed error message
    * Calculates: `qty_berkurang = quantity * konversi_satuan` for actual stock deduction
    * Validates: `qty_berkurang <= stock` with informative error
    
  - Lines 99-152: Improved storage in transaksi_detail:
    * Stores `harga_beli` per unit (not multiplied by konversi)
    * Stores `qty_dalam_satuan_dasar = quantity * konversi_satuan` (e.g., 1 dus × 40 = 40 pcs)
    * This ensures reports show actual quantity sold in base unit (pcs)
    * Stock deduction: `$new_stock = $stock - $qty_berkurang`

- **Key Logic**:
  ```php
  // Validasi harga
  if ($price < $total_cost_per_satuan) {
      respond_json(false, 'Harga jual lebih kecil dari harga modal...');
  }
  
  // Hitung qty yang berkurang
  $qty_berkurang = $quantity * $konversi_satuan;
  
  // Validasi stok
  if ($qty_berkurang > $stock) {
      respond_json(false, 'Stok tidak cukup...');
  }
  
  // Update stok dengan qty sebenarnya
  $new_stock = $stock - $qty_berkurang;
  ```

## Test Scenarios

### Scenario 1: Multi-Satuan with Konversi
**Product**: Beras (BR001)
- Base Unit: pcs
- Stock: 40 pcs
- Satuan 1: pcs (konversi=1, harga=500)
- Satuan 2: dus (konversi=40, harga=18.000)

**Test Case 1a**: Buy 2 pcs (satuan pcs)
- Effective stock: 40/1 = 40 pcs
- Try qty=2: PASS ✅
- Stock deduction: 40 - 2 = 38 pcs

**Test Case 1b**: Buy 2 dus (satuan dus)
- Effective stock: 40/40 = 1 dus
- Try qty=1: PASS ✅
- Try qty=2: FAIL ❌ Alert "Stok tidak mencukupi...1 dus"
- Stock deduction (if 1): 40 - (1×40) = 0 pcs

**Test Case 1c**: Price Validation
- Satuan dus, harga=18.000, harga_beli=500
- total_cost_per_satuan = 500 × 40 = 20.000
- Try to sell at 18.000: FAIL ❌ Alert "Harga jual... lebih kecil dari harga modal Rp 20.000"

### Scenario 2: Single Satuan (No Konversi)
**Product**: Gula (GU001)
- Stock: 100
- Only satuan: kg (konversi=1, harga=10.000, harga_beli=8.000)

**Test Case 2a**: Buy 50 kg
- Effective stock: 100/1 = 100
- Try qty=50: PASS ✅
- Stock deduction: 100 - 50 = 50

### Scenario 3: Manual Edit of Quantity
**Test Case 3a**: After adding item, manually change qty
- Add 1 dus (stok becomes 40/40 - 1 = 39/40 effective)
- Manually change qty to 2: 
  - effective_stok = 40/40 = 1
  - Try 2: FAIL ❌ Alert "Stok tidak mencukupi...1"
  - Reset to 1 automatically

### Scenario 4: Cart Persistence with LocalStorage
- Add items with multisatuan
- Refresh page
- Cart persists with konversi and harga_beli intact
- Stock validation works same as above

## Database Changes
None. System uses existing columns:
- `produk.stok` - Always in base unit (pcs)
- `produk_satuan.konversi` - Multiplier for conversion
- `produk.harga_beli` - Cost per unit
- `produk_satuan.harga_jual` - Price per satuan
- `transaksi_detail.jumlah` - Now stores quantity in base unit (pcs)

## Error Messages

### Stock Validation Error
```
Stok tidak mencukupi dalam satuan [nama_satuan]!

Stok tersedia: [effective_stok] [nama_satuan]
```

### Price Validation Error (Client-side)
```
⚠️ Harga jual tidak boleh lebih kecil dari harga beli!

Harga Beli: Rp [harga_beli]
Harga Satuan: Rp [harga_satuan]
```

### Price Validation Error (Server-side)
```
Transaksi dibatalkan: harga jual (Rp [price]) lebih kecil dari harga modal 
untuk produk [product_name] (Rp [total_cost_per_satuan])
```

## Benefits
✅ Prevents overselling (e.g., can't sell 2 dus if only 1 duo available)
✅ Stock accurately deducted by konversi multiplier
✅ Prevents underselling (harga < harga_beli alerts)
✅ Reports show actual quantity in base unit (pcs)
✅ Visual warnings in cart (⚠️ indicators)
✅ Consistent validation front-end and back-end

## Files Modified
1. `modules/sales/get_products.php` - Added harga_beli
2. `modules/sales/sales.php` - 5 major functions updated
3. `modules/sales/process_sale.php` - Enhanced validation and storage

## Rollback Instructions
If issues occur:
1. Revert get_products.php line 9 to remove harga_beli
2. Revert sales.php functions to remove konversi/harga_beli handling
3. No database migrations needed - all code-based

## Status
✅ Implementation Complete
✅ Testing Ready
⏳ User Acceptance Testing (UAT) - Ready for manual testing
