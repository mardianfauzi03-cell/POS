# Quick Start: Multisatuan Bertingkat Feature

## What's New?
Your POS system now supports **tiered units with automatic stock conversion**. For example, selling Mie Instan in both Pcs (pieces) and Karton (cartons) where 1 Karton = 40 Pcs, and stock automatically decreases correctly.

## Quick Setup (5 Minutes)

### 1. Create Units
Go to **Multisatuan** → **Tambah Satuan Baru**
```
Unit 1:
- Nama Satuan: Pcs
- Berat (kg): 0.1
- Konversi: 1          ← Base unit (1 pcs = 1 pcs)
- Deskripsi: Pieces

Unit 2:
- Nama Satuan: Karton
- Berat (kg): 4
- Konversi: 40         ← 1 karton = 40 pieces
- Deskripsi: Box with 40 pieces
```

### 2. Map Units to Product
Go to **Multisatuan** → **Kelola Harga Produk per Satuan**
```
- Select Product: Mie Instan
- Add Pcs unit: Rp 1.000 per piece
- Add Karton unit: Rp 35.000 per carton
- Set Pcs as default (if you want)
```

### 3. Set Product Stock
Go to **Produk** → Edit Mie Instan
```
- Stock: 80     ← This is in base unit (pieces)
- Save
```

## Using in Sales

### Selling by Pcs
1. Go to **Penjualan** (Sales)
2. Add "Mie Instan" product
3. Cart shows dropdown: **Pcs** | Karton (×40)
4. Select **Pcs** (default)
5. Qty: 10 → Total: 10 × Rp 1.000 = **Rp 10.000**
6. Pay & Print
7. Stock reduces: **80 - 10 = 70 pcs** ✓

### Selling by Karton
1. Same product "Mie Instan"
2. Cart shows dropdown: Pcs | **Karton (×40)**
3. Select **Karton (×40)**
4. Qty: 1 → Total: 1 × Rp 35.000 = **Rp 35.000**
5. Pay & Print
6. Stock reduces: **70 - (1 × 40) = 30 pcs** ✓
   - Note: 1 Karton = 40 pieces, so stock decreases by 40!

## Receipt Display
When you print the receipt (Struk), it now shows:
```
Produk: Mie Instan
1 Karton x Rp 35.000 ← Shows unit name + quantity
(Konversi: 1 Karton = 40 unit basis)
Subtotal: Rp 35.000
```

## Key Features

✓ **Automatic Conversion**: Stock decreases based on unit's conversion factor
- Qty × Konversi = Units to reduce from stock
- Example: 1 Karton × 40 = 40 pieces reduced

✓ **Dropdown Display**: Shows conversion in cart
- "Pcs" (no conversion, 1=1)
- "Karton (×40)" (shows 40x multiplier)

✓ **Receipt Display**: Shows exactly what was sold
- Unit name: "Karton" or "Pcs"
- Quantity: "1" or "5"
- Conversion info: "1 Karton = 40 unit basis"

✓ **Stock Validation**: Prevents overselling
- System checks if qty × konversi ≤ available stock
- Example: Need 80 pcs but only 70 available? Error!

## Examples

### Scenario 1: Tiered Units
```
Product: Indomie
- Stock: 120 pcs

Units:
- Pcs (konversi: 1): Rp 1.000 each
- Bundle of 12 (konversi: 12): Rp 10.000 each
- Carton of 40 (konversi: 40): Rp 35.000 each

Transaction:
1. Sell 10 Pcs → Stock: 120 - 10 = 110 pcs
2. Sell 2 Bundles → Stock: 110 - (2×12) = 86 pcs
3. Sell 1 Carton → Stock: 86 - 40 = 46 pcs
4. Try sell 2 Cartons (needs 80) → ERROR: Not enough stock (only 46)
```

### Scenario 2: Fractional Conversion
```
Product: Sugar
- Stock: 50 kg

Units:
- Gram (konversi: 0.001): Rp 50 per gram
- Kg (konversi: 1): Rp 50.000 per kg
- Quintal (konversi: 100): Rp 5.000.000 per quintal

Sale: 1 Quintal
→ Stock reduces: 50 - (1 × 100) = -50 (ERROR - insufficient stock)
```

## Database Info
The `konversi` column is stored in the `satuan` table:
```sql
SELECT nama_satuan, konversi FROM satuan;

Result:
- Pcs: 1.000
- Karton: 40.000
- Dus: 12.000
```

## Troubleshooting

**Q: Dropdown doesn't show conversion factor?**
A: Check that satuan has konversi value set in Multisatuan menu

**Q: Stock math is wrong?**
A: Verify konversi value is correct (1 Karton = 40 Pcs means konversi should be 40)

**Q: Receipt doesn't show unit name?**
A: Make sure satuan_nama is set in satuan master data

**Q: "Stok tidak mencukupi" error?**
A: System is working correctly - you don't have enough stock when konversi is applied
- Stock: 50 pcs, trying to buy 2 Karton (needs 80 pcs) → ERROR ✓

## Tips & Best Practices

1. **Set Base Unit Carefully**
   - Always use the smallest unit as konversi = 1
   - Example: Pcs = 1, Karton = 40 (not other way around)

2. **Stock Tracking**
   - Stock is always displayed in base unit (pieces, grams, etc)
   - Admin can see total stock regardless of sales unit

3. **Price Strategy**
   - Set different prices per unit to encourage bulk buying
   - Example: Pcs = Rp 1.000, Karton = Rp 35.000 (wholesale discount)

4. **Testing**
   - Test with small numbers first
   - Verify receipt shows correct satuan before rollout

## Need More Help?
See detailed documentation:
- `IMPLEMENTATION_MULTISATUAN_KONVERSI.md` - Complete technical details
- `TESTING_MULTISATUAN_KONVERSI.md` - Comprehensive testing guide
