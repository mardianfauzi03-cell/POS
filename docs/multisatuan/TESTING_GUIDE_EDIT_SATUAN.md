# Edit Product Multi Satuan - Testing Guide

## Prerequisites
- POS Toko Beras application running at http://localhost/pos%20beras/
- Login as admin
- Database with products and satuan tables populated

## Test Cases

### Test 1: Open Product Edit Form - No Satuan Conversions
**Objective:** Verify the new Kasir Pintar style form displays correctly for a product without satuan mappings

**Steps:**
1. Navigate to Products page: http://localhost/pos%20beras/modules/products/products.php
2. Find a product without satuan conversions (e.g., Magnum - should have 0 entries)
3. Click the "Edit" button (pencil icon)
4. Scroll down to the "Multi Satuan" section

**Expected Results:**
- [ ] Three cards visible: "Satuan Terkecil (Base Unit)", "Tambah Satuan Konversi", "Daftar Satuan Produk"
- [ ] Satuan Terkecil card shows:
  - Nama Satuan Terkecil input (default value: "pcs")
  - Barcode (Opsional) input
  - Green alert: "Harga satuan terkecil (per pcs/kg) mengikuti Harga Jual yang diinput di atas"
- [ ] Tambah Satuan Konversi card shows:
  - Nama Satuan input
  - Barcode input
  - Jumlah input
  - Harga input (readonly)
  - "Tambah" button
  - Instruction text about auto-calculation
- [ ] Daftar Satuan Produk card shows table with:
  - Message: "Belum ada satuan konversi ditambahkan"

### Test 2: Add First Satuan Conversion
**Objective:** Test adding satuan conversion to a product with no existing satuan

**Steps:**
1. In the "Tambah Satuan Konversi" form, enter:
   - Nama Satuan: "Lusin"
   - Barcode: "123456789"
   - Jumlah: "12"
   - (Harga should auto-calculate to 12 × Harga Jual)
2. Click "Tambah" button
3. Wait for table to reload

**Expected Results:**
- [ ] Success - no error message
- [ ] Daftar Satuan Produk table now shows 1 row:
  - Nama Satuan: "Lusin"
  - Jumlah: "12 pcs"
  - Harga: (calculated value)
  - Barcode: "123456789"
  - Default: "✓ Default" badge (first satuan is automatically default)
  - Aksi: Delete button
- [ ] Form fields are cleared and ready for next entry
- [ ] Focus returns to Nama Satuan input

### Test 3: Add Multiple Satuan Conversions
**Objective:** Test adding additional satuan conversions

**Steps:**
1. Add second satuan:
   - Nama Satuan: "Karton"
   - Barcode: "987654321"
   - Jumlah: "40"
2. Click "Tambah"
3. Add third satuan:
   - Nama Satuan: "Dus"
   - Barcode: "555555555"
   - Jumlah: "6"
4. Click "Tambah"

**Expected Results:**
- [ ] All three satuan appear in the table
- [ ] First satuan (Lusin) shows "✓ Default"
- [ ] Other satuan show "Set Default" buttons
- [ ] All harga values are correctly calculated
- [ ] All barcode values are displayed

### Test 4: Auto-Calculate Harga
**Objective:** Verify harga calculation updates when base price changes

**Steps:**
1. Go back to product details (top of edit form)
2. Change Harga Jual to a new value (e.g., 2000)
3. Return to Multi Satuan section
4. In "Tambah Satuan Konversi", enter Jumlah: "5"
5. Observe Harga field

**Expected Results:**
- [ ] Harga field auto-calculates: 5 × 2000 = 10000
- [ ] If you change Harga Jual while form is open, all calculations update

### Test 5: Update Satuan Terkecil Label
**Objective:** Verify label updates when satuan terkecil name changes

**Steps:**
1. In Satuan Terkecil card, change "Nama Satuan Terkecil" from "pcs" to "butir"
2. Observe the label in the green alert

**Expected Results:**
- [ ] Alert text changes from "per pcs/kg" to "per butir/kg"
- [ ] Change persists while editing

### Test 6: Duplicate Satuan Prevention
**Objective:** Verify duplicate satuan names are prevented

**Steps:**
1. Try to add a satuan with a name that already exists (e.g., "Lusin" if already added)
2. Click "Tambah"

**Expected Results:**
- [ ] Error alert: "Satuan dengan nama ini sudah ditambahkan"
- [ ] Satuan is not added to table

### Test 7: Set Default Satuan
**Objective:** Test changing default satuan

**Steps:**
1. In Daftar Satuan Produk table, click "Set Default" on a non-default satuan (e.g., Karton)
2. Wait for table to reload

**Expected Results:**
- [ ] Karton now shows "✓ Default" badge
- [ ] Lusin now shows "Set Default" button
- [ ] Other satuan remain unchanged

### Test 8: Delete Satuan
**Objective:** Test deleting satuan conversion

**Steps:**
1. In table, click Delete button (trash icon) for any satuan
2. Confirm deletion in popup

**Expected Results:**
- [ ] Satuan is removed from table
- [ ] If deleted satuan was default, first remaining satuan becomes default
- [ ] Table updates correctly

### Test 9: Form Validation
**Objective:** Test form validation for required fields

**Steps (Test each):**
1. Try adding satuan without Nama Satuan:
   - Leave Nama Satuan empty
   - Enter Jumlah: "10"
   - Click "Tambah"
   - Expected: Error alert "Masukkan nama satuan"

2. Try adding satuan without Jumlah:
   - Nama Satuan: "Test"
   - Leave Jumlah empty
   - Click "Tambah"
   - Expected: Error alert "Masukkan jumlah yang valid (minimal 1)"

3. Try adding satuan with Jumlah = 0:
   - Nama Satuan: "Test"
   - Jumlah: "0"
   - Click "Tambah"
   - Expected: Error alert "Masukkan jumlah yang valid (minimal 1)"

**Expected Results:**
- [ ] All validation messages display correctly
- [ ] Focus moves to appropriate field

### Test 10: Save Product Changes
**Objective:** Test that product updates including satuan changes are saved

**Steps:**
1. Make a small change to product (e.g., change Harga Jual by 1)
2. Add or modify satuan conversions
3. Click "Simpan" button
4. Verify alert appears and page redirects
5. Re-open product to verify changes persisted

**Expected Results:**
- [ ] Success alert appears
- [ ] Page redirects to products list
- [ ] Re-editing product shows all satuan conversions still exist
- [ ] Product price change is persisted

### Test 11: Compare with Add Product Modal
**Objective:** Verify edit form matches add product modal structure

**Steps:**
1. Click "Tambah Produk" button to open add modal
2. Scroll to Multi Satuan section
3. Compare layout with edit form (use Test 1 results)

**Expected Results:**
- [ ] Edit form layout matches add modal exactly
- [ ] Same card structure and ordering
- [ ] Same form fields and labels
- [ ] Same styling and colors

### Test 12: Edit Product with Existing Satuan
**Objective:** Test editing product that already has satuan conversions

**Steps:**
1. Find product with existing satuan conversions (e.g., Beras Organik)
2. Click Edit
3. Verify all satuan conversions display
4. Try adding a new satuan
5. Try changing default satuan
6. Click Simpan

**Expected Results:**
- [ ] All existing satuan display in table
- [ ] Can add new satuan to existing product
- [ ] Can change defaults
- [ ] All changes persist on save

### Test 13: Barcode Functionality
**Objective:** Test barcode input and display

**Steps:**
1. Add satuan with barcode: "8993344556677"
2. Verify it displays in table
3. Add satuan without barcode
4. Verify table shows "-" for missing barcode

**Expected Results:**
- [ ] Barcode with value displays as <code> formatted text
- [ ] Missing barcode displays as "-"
- [ ] Can leave barcode empty (optional field)

### Test 14: JavaScript Console Check
**Objective:** Verify no JavaScript errors occur

**Steps:**
1. Open browser DevTools (F12)
2. Go to Console tab
3. Perform Tests 1-6 above
4. Check console for errors

**Expected Results:**
- [ ] No red error messages in console
- [ ] No warnings related to undefined functions
- [ ] All AJAX requests complete successfully (visible in Network tab)

### Test 15: Mobile Responsiveness
**Objective:** Test form on mobile/smaller screens

**Steps:**
1. Open browser DevTools (F12)
2. Toggle device toolbar (Ctrl+Shift+M)
3. Select mobile device (iPhone 12, etc.)
4. Navigate to product edit
5. Test adding satuan on mobile

**Expected Results:**
- [ ] Satuan Terkecil card is readable on mobile
- [ ] Tambah Satuan Konversi form fields stack properly
- [ ] Table is scrollable on mobile
- [ ] All buttons are clickable on touch devices
- [ ] Form functions work on mobile

## Cross-Menu Testing

### Test 16: Purchase Module Integration
**Objective:** Verify satuan conversions work with purchases

**Steps:**
1. Go to Purchases page
2. Check if satuan conversions from products display
3. Try adding product with multiple satuan

**Expected Results:**
- [ ] All satuan conversions available in purchase form
- [ ] Can select different satuan for same product
- [ ] Prices reflect selected satuan

### Test 17: Sales Module Integration
**Objective:** Verify satuan conversions work with sales

**Steps:**
1. Go to Sales/POS page
2. Add product with satuan conversions
3. Check if satuan options display

**Expected Results:**
- [ ] All satuan conversions available in sales form
- [ ] Default satuan is selected by default
- [ ] Can change satuan and price updates accordingly

## Performance Testing

### Test 18: Large Product List
**Objective:** Test performance with many satuan conversions

**Steps:**
1. Add 10+ satuan conversions to a single product
2. Open edit form
3. Measure time to load

**Expected Results:**
- [ ] Form loads in < 1 second
- [ ] No lag when adding satuan
- [ ] Table rendering is smooth

## Browser Compatibility

### Test 19: Multiple Browsers
**Objective:** Test across different browsers

**Steps:**
- Test in Chrome
- Test in Firefox
- Test in Edge
- Test in Safari (if available)

**Expected Results:**
- [ ] Form displays correctly in all browsers
- [ ] JavaScript functions work in all browsers
- [ ] AJAX requests complete in all browsers
- [ ] Styling appears consistent

## Troubleshooting Guide

### Issue: Satuan not appearing in table after adding
**Possible Causes:**
1. JavaScript error in console (check console)
2. AJAX request failed (check Network tab)
3. Database error (check browser DevTools Network tab for response)
4. File path issue - verify `get_product_satuan.php` is in correct location

**Debug Steps:**
1. Check browser console (F12)
2. Check Network tab for AJAX responses
3. Verify add_satuan_to_product.php returns `{"success": true}`
4. Check database directly for produk_satuan entries

### Issue: Harga not calculating
**Possible Causes:**
1. Harga Jual field is empty
2. JavaScript event listeners not attached
3. Input class names don't match

**Debug Steps:**
1. Verify Harga Jual is filled in
2. Check DevTools for JavaScript errors
3. Inspect element to verify class names match

### Issue: Delete button not working
**Possible Causes:**
1. delete_satuan_from_product.php not found
2. AJAX error (check Network tab)
3. JavaScript console error

**Debug Steps:**
1. Verify file exists at correct path
2. Check AJAX response in Network tab
3. Check browser console for errors

## Sign-Off

- **Tester Name:** _________________
- **Test Date:** _________________
- **Browser/Device:** _________________
- **All Tests Passed:** [ ] YES [ ] NO
- **Issues Found:** 
  ```
  
  ```
