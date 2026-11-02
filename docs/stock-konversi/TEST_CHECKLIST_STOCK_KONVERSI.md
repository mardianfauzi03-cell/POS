# Testing Checklist: Stock Konversi & Price Validation

## Pre-Test Requirements
- [ ] Database has products with multiple satuan (e.g., Beras with pcs and dus)
- [ ] Products have harga_beli set in database
- [ ] produk_satuan table has konversi values (e.g., 1 for pcs, 40 for dus)

## Manual Testing Steps

### Test 1: Load Sales Page
- [ ] Go to http://localhost/pos%20beras/modules/sales/sales.php
- [ ] Page loads without errors
- [ ] Search autocomplete works
- [ ] Product list shows in dropdown

### Test 2: Add Product with Single Satuan
- [ ] Search and select product with only 1 satuan (e.g., basic unit)
- [ ] Item appears in cart
- [ ] Satuan column shows correctly
- [ ] No modal appears (only 1 satuan option)

### Test 3: Add Product with Multiple Satuan
- [ ] Search and select product with multiple satuan (e.g., Beras)
- [ ] Modal appears: "Pilih Satuan & Harga"
- [ ] All satuan options displayed with prices
- [ ] Select different satuan options
- [ ] Selected satuan appears in cart

### Test 4: Stock Validation with Konversi
**Setup**: Beras with stok=40 pcs
- du satuan "pcs" (konversi=1)
- satuan "dus" (konversi=40, so 1 dus = 40 pcs)

- [ ] **Test 4a - Buy 1 pcs**:
  - Select satuan "pcs"
  - Type qty=1
  - Should succeed (1 <= 40/1)

- [ ] **Test 4b - Buy 1 dus**:
  - Select satuan "dus"
  - Type qty=1
  - Should succeed (1 <= 40/40)

- [ ] **Test 4c - Buy 2 dus (should fail)**:
  - Select satuan "dus"
  - Type qty=2
  - Should fail with alert: "Stok tidak mencukupi... Maksimal: 1 dus"

### Test 5: Price Validation - Harga < Harga Beli
**Setup**: Product where satuan_harga < harga_beli

- [ ] Try to add product with price below cost
- [ ] Modal shows alert: "⚠️ Harga jual tidak boleh lebih kecil dari harga beli"
- [ ] Item NOT added to cart
- [ ] Modal closes

### Test 6: Manual Qty Edit in Cart
- [ ] Add item with qty=1
- [ ] Manually change qty input to exceed stock limit
- [ ] Alert shows: "Stok tidak mencukupi dalam satuan [satuan_name]"
- [ ] Qty automatically resets to max available

### Test 7: Edit Satuan of Existing Item
- [ ] Add item with satuan "pcs"
- [ ] Click on satuan in cart (should be clickable/underlined)
- [ ] Modal appears to change satuan
- [ ] Select different satuan
- [ ] Satuan in cart updates
- [ ] Price may change based on selected satuan

### Test 8: localStorage Persistence
- [ ] Add multiple items with different satuan
- [ ] Refresh page (F5)
- [ ] Cart items persist
- [ ] konversi and satuan intact
- [ ] stock validation still works

### Test 9: Cart with Price Warning Badge
- [ ] Look at cart table
- [ ] For items with harga < harga_beli, should see: "⚠️ Harga < Modal" badge
- [ ] Badge appears in red next to product name

### Test 10: Complete Transaction
- [ ] Add valid items to cart
- [ ] Click "Pembayaran" button
- [ ] Payment modal appears
- [ ] Enter payment details
- [ ] Click "Proses & Cetak"
- [ ] Should succeed OR show error with specific reason

### Test 11: Transaction Should Fail If:
- [ ] Stock exceeds available (multiplied by konversi)
- [ ] Any item has harga < harga_beli
- [ ] Cart is empty

### Test 12: Stock Deduction Verification
**After successful transaction**:
- [ ] Go to products management
- [ ] Find purchased product
- [ ] Stock should be reduced by: qty × konversi
- [ ] Example: Bought 1 dus (konversi=40), stock should reduce by 40 pcs

### Test 13: Laporan / Report
- [ ] Go to Sales Report
- [ ] Check transactions
- [ ] Quantity column should show qty in base unit (pcs)
- [ ] Example: If sold 1 dus (konversi=40), report shows "40"

### Test 14: Browser Console
- [ ] Open F12 Developer Tools → Console
- [ ] No JavaScript errors while adding items
- [ ] No console.log spam or warnings

### Test 15: Edge Cases
- [ ] [ ] Try qty=0: Should reset to 1
- [ ] [ ] Try qty=negative: Should reset to 1
- [ ] [ ] Try very large qty: Should alert and reset to max
- [ ] [ ] Edit satuan then edit satuan again: Should work smoothly
- [ ] [ ] Add same product with different satuan: Should be separate line items

## Expected Behavior Summary

| Scenario | Before | After |
|----------|--------|-------|
| Stock=40, Buy 2 dus (konversi=40) | Allowed ❌ | Blocked ✅ |
| Add below-cost item | Allowed ❌ | Blocked ✅ |
| Manual edit qty over limit | Allowed ❌ | Alert + Reset ✅ |
| Stock deduction | Only qty | qty × konversi ✅ |
| Report shows qty | Variable | Always base unit ✅ |

## Bug Report Template
If issues found, note:
- [ ] Browser (Chrome/Firefox/Safari)
- [ ] Product name and code
- [ ] Satuan involved
- [ ] Exact qty entered
- [ ] Expected behavior vs actual
- [ ] Error message (if any)
- [ ] Screenshot (if possible)

---
**Status**: ✅ Ready for UAT
