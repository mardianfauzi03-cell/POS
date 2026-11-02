# Edit Product - Multi Satuan Redesign (Kasir Pintar Style)

## Summary of Changes

### Overview
Replaced the old dropdown-based satuan edit form with a new Kasir Pintar style form that matches the add product modal. The new UI provides a clearer workflow and better user experience.

### Files Modified

#### 1. **modules/products/products.php** (Lines 173-310)
**Changes:**
- Removed old satuan edit form with dropdown select, auto-calc checkbox, and basic table
- Added new Kasir Pintar style multi-satuan section with three cards:
  1. **Satuan Terkecil (Base Unit)** - Shows the smallest unit of measurement
  2. **Tambah Satuan Konversi** - Inline form to add satuan conversions
  3. **Daftar Satuan Produk** - Table displaying all satuan mappings

**Key Elements:**
- Card-based layout for visual clarity
- Dynamic label update for satuan terkecil name
- Auto-calculated harga (quantity × base unit price)
- Table with columns: Nama Satuan, Jumlah, Harga, Barcode, Default, Aksi

**Table IDs Changed:**
- Old: `#tableSatuanEdit{id}`
- New: `#tableSatuanEditKP{id}` + `#tbodySatuanEditKP{id}`

#### 2. **modules/products/products.php** (Lines 835-1100 - JavaScript)
**Changes:**
- Removed old functions: `calculateHargaSatuanEdit()`, `tambahSatuanEdit()`, `reloadSatuanTableEdit()`, `hapusSatuanEdit()`, `setDefaultSatuanEdit()`
- Added new Kasir Pintar style functions:
  - `simpanSatuanKonversiEdit()` - Saves new satuan conversion
  - `reloadSatuanTableEditKP()` - Reloads satuan table after changes
  - `hapusSatuanEditKP()` - Deletes satuan from product
  - `setDefaultSatuanEditKP()` - Sets default satuan

**New Event Listeners:**
- Updates satuan terkecil label when user changes it
- Auto-calculates harga when jumlah changes
- Auto-calculates harga when harga_jual changes
- Duplicate satuan name checking

#### 3. **modules/products/add_satuan_to_product.php**
**Changes:**
- Added support for both old style (satuan_id) and new style (nama_satuan, konversi)
- New parameters:
  - `nama_satuan` - Name of the satuan
  - `konversi` - Conversion factor (jumlah in base unit)
  - `barcode` - Barcode for this satuan variant
- Logic:
  - Checks if satuan exists, creates if not
  - Creates produk_satuan mapping
  - Handles barcode if provided
  - Sets first satuan as default automatically

**Database Operations:**
- Checks for existing satuan by name
- Creates new satuan record if needed
- Checks for duplicate satuan assignment
- Inserts into produk_satuan with barcode

#### 4. **modules/products/get_product_satuan.php**
**Changes:**
- Updated table output format to match Kasir Pintar style
- Changed column order: Nama Satuan, Jumlah, Harga, Barcode, Default, Aksi
- Changed function calls:
  - Old: `setDefaultSatuanEdit()` → New: `setDefaultSatuanEditKP()`
  - Old: `hapusSatuanEdit()` → New: `hapusSatuanEditKP()`
- Updated columns count in empty message: 5 → 6
- Added konversi column to SELECT query for display

### Database Schema (No Changes)
All database tables remain the same:
- `satuan` (id, nama_satuan, konversi, is_active, created_at)
- `produk_satuan` (id, produk_id, satuan_id, harga_jual, barcode, is_default)

### Form Flow

**Edit Product Multi Satuan:**
1. User clicks "Edit" on a product row
2. Edit form opens with expanded multi satuan section
3. **Satuan Terkecil Card** shows:
   - Nama Satuan Terkecil (default: pcs)
   - Barcode (optional)
   - Info: "Harga satuan terkecil mengikuti Harga Jual"
4. **Tambah Satuan Konversi Card** allows:
   - Nama Satuan (e.g., Lusin, Dus, Karton)
   - Barcode (optional)
   - Jumlah (conversion factor, e.g., 12 for Lusin)
   - Harga (auto-calculated: Jumlah × Harga Jual)
   - Button: "Tambah"
5. **Daftar Satuan Produk** table shows:
   - Existing satuan conversions
   - Set Default button for each
   - Delete button for each
6. User clicks "Simpan" to save product changes

### JavaScript Functions Reference

#### `simpanSatuanKonversiEdit(productId)`
- Validates form inputs
- Checks for duplicate satuan names
- Sends AJAX POST to `add_satuan_to_product.php`
- Parameters: nama_satuan, barcode, konversi, harga_jual
- Reloads table on success
- Clears form inputs

#### `reloadSatuanTableEditKP(productId)`
- Fetches from `get_product_satuan.php`
- Updates tbody with ID `tbodySatuanEditKP{productId}`

#### `hapusSatuanEditKP(psId, productId)`
- Confirms deletion
- Sends AJAX POST to `delete_satuan_from_product.php`
- Reloads table on success

#### `setDefaultSatuanEditKP(psId, productId)`
- Sends AJAX POST to `set_default_satuan.php`
- Reloads table on success

### Auto-Calculation Logic
- **Satuan Terkecil Harga:** Always equals Harga Jual (read-only alert)
- **Satuan Konversi Harga:** Jumlah × Harga Jual
- **Example:** 
  - Base: pcs, Harga Jual = Rp 1.000
  - Lusin: Jumlah = 12, Harga = 12 × 1.000 = Rp 12.000
  - Karton: Jumlah = 40, Harga = 40 × 1.000 = Rp 40.000

### Validation Rules
1. Nama Satuan is required
2. Jumlah must be > 0
3. Harga must be > 0
4. Cannot add duplicate satuan names for same product
5. Harga Jual cannot be less than Harga Beli (product level)

### API Endpoints

#### `add_satuan_to_product.php`
- **Method:** POST
- **Parameters:**
  - `produk_id` (required, int)
  - `harga_jual` (required, decimal)
  - Either `satuan_id` (old style) OR `nama_satuan` + `konversi` + `barcode` (new style)
- **Response:** JSON with `success` and `message`

#### `get_product_satuan.php`
- **Method:** GET
- **Parameters:** `produk_id`
- **Response:** HTML table rows for tbody

#### `delete_satuan_from_product.php`
- **Method:** POST
- **Parameters:** `id` (produk_satuan id)
- **Response:** JSON with `success` and `message`

#### `set_default_satuan.php`
- **Method:** POST
- **Parameters:** `id` (produk_satuan id)
- **Response:** JSON with `success` and `message`

### Testing Checklist

- [ ] Edit existing product with no satuan conversions (Magnum)
- [ ] Add satuan terkecil name and barcode
- [ ] Add first satuan conversion (should auto-set as default)
- [ ] Add multiple satuan conversions
- [ ] Verify auto-calculation of harga works
- [ ] Test duplicate name prevention
- [ ] Test set default functionality
- [ ] Test delete satuan functionality
- [ ] Test with Harga Jual changes (updates all satuan harga)
- [ ] Test barcode input and display
- [ ] Verify form reset after adding satuan
- [ ] Test edit form submission (save product changes)
- [ ] Compare with add product modal (should look identical)

### Backward Compatibility

✓ **Fully Backward Compatible:**
- Old add_satuan_to_product.php still accepts `satuan_id` parameter
- All AJAX handlers remain functional
- Database schema unchanged
- No migration required

### Visual Changes

**Before:**
- Compact row-based form with dropdown
- Separate inputs for satuan, harga, auto-calc checkbox
- Single "Tambah" button
- Basic table display

**After:**
- Three prominent cards for clarity
- "Satuan Terkecil (Base Unit)" card with explanatory text
- "Tambah Satuan Konversi" card with inline form
- "Daftar Satuan Produk" card with full table
- Icons and colors for better UX
- Success alert explaining auto-calculation

### Next Steps

1. ✓ Replace edit form HTML
2. ✓ Update JavaScript functions
3. ✓ Update add_satuan_to_product.php to support new parameters
4. ✓ Update get_product_satuan.php for new table format
5. Test all workflows
6. Verify cross-menu compatibility (purchases, add product)
7. Performance testing with products having many satuan variants
