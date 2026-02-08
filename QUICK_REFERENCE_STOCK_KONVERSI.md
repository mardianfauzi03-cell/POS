# Quick Reference: Stock Konversi & Price Validation

## What's New?

### Before Fix ❌
- Selling 2 dus when only 1 available was allowed
- Stock didn't account for konversi multiplier
- Could sell below cost
- Reports showed wrong quantities

### After Fix ✅
- Selling 2 dus when only 1 available is BLOCKED
- Stock properly accounts for konversi (e.g., 1 dus = 40 pcs)
- Can't sell below cost (alerts show)
- Reports show actual quantity in base unit

---

## How It Works (Simple Explanation)

### 1. Adding Items to Cart

```
User selects: Beras, satuan = Dus, qty = 2

System checks:
├─ How many dus are actually available?
│  └─ 40 pcs ÷ 40 pcs/dus = 1 dus available
├─ Can we sell 2 dus?
│  └─ 2 > 1? NO → ❌ BLOCKED
└─ Show alert: "Maximum: 1 dus"

User changes to qty = 1

System checks:
├─ 1 > 1? NO → ✅ ALLOWED
└─ Added to cart
```

### 2. Price Validation

```
Product: Beras (harga_beli = Rp 500/pcs)

User selects: Satuan Dus, Price = Rp 19,000

System checks:
├─ What's the minimum price for 1 dus?
│  └─ Rp 500/pcs × 40 pcs = Rp 20,000/dus
├─ Is Rp 19,000 >= Rp 20,000?
│  └─ NO → ❌ BLOCKED
└─ Alert: "Price must be >= Rp 20,000"

User changes to: Rp 20,000

System checks:
├─ Rp 20,000 >= Rp 20,000? YES → ✅ ALLOWED
└─ Added to cart with price warning badge
```

### 3. Stock Deduction

```
Transaction: Sell 1 Dus (qty=1, konversi=40)

System calculates:
├─ How much to subtract from stok?
│  └─ 1 × 40 = 40 pcs
├─ Old stok: 40 pcs
├─ New stok: 40 - 40 = 0 pcs
└─ Database updated: stok = 0

Report shows: Sold 40 pcs (accurate!)
```

---

## Visual Indicators in Cart

```
Product Name          Price    Qty  Satuan  Total      Action
─────────────────────────────────────────────────────────────────
Beras Sisa: 1        Rp 500    1    pcs     Rp 500    [Hapus]
⚠️ Harga < Modal

Gula                 Rp 10k    5    kg      Rp 50k    [Hapus]


Legend:
├─ "Sisa: 1" = Only 1 available (in selected satuan)
├─ "⚠️ Harga < Modal" = Price is below cost - WARNING!
└─ [Hapus] = Delete button
```

---

## Alerts You'll See

### Stock Alert
```
Stok tidak mencukupi dalam satuan Dus!
Stok tersedia: 1 Dus
```
**What to do**: Reduce quantity or select different satuan

---

### Price Alert (During Addition)
```
⚠️ Harga jual tidak boleh lebih kecil dari harga beli!

Harga Beli: Rp 500
Harga Satuan: Rp 499
```
**What to do**: Increase price or don't add this item

---

### Price Alert (Server)
```
Transaksi dibatalkan: harga jual (Rp 19.000) lebih kecil 
dari harga modal untuk produk Beras (Rp 20.000)
```
**What to do**: Go back and fix prices (this shouldn't happen - prevents data bypass)

---

## Common Scenarios

### Scenario 1: Buy Smaller Units
```
Product: Beras (stok=100 pcs)
Satuan options: Pcs (1 pcs), Dos (12 pcs)

✅ Can buy: 100 pcs at Satuan Pcs
✅ Can buy: 8 dos at Satuan Dos (8×12=96 pcs)
❌ Can't buy: 9 dos at Satuan Dos (9×12=108 pcs > 100)
```

### Scenario 2: Buy Larger Units
```
Product: Gula (stok=200 kg)
Satuan options: Kg (1 kg), Karung (50 kg)

✅ Can buy: 200 kg at Satuan Kg
✅ Can buy: 4 karung at Satuan Karung (4×50=200 kg)
❌ Can't buy: 5 karung at Satuan Karung (5×50=250 kg > 200)
```

### Scenario 3: Verify Stock After Purchase
```
Before: Beras stok = 100 pcs

Transaction: Sell 1 Dus (konversi=50 pcs)
├─ Quantity deducted: 1 × 50 = 50 pcs
├─ New stok: 100 - 50 = 50 pcs
└─ Report shows: "Terjual: 50 pcs" ✅

Go to Products → Find Beras → Check stok = 50 ✅
```

---

## For Admin: Configuration

### Setting Product Konversi
```
1. Go to Produk Management
2. Find product (e.g., Beras)
3. Go to Satuan tab
4. For each satuan, set konversi:
   ├─ Pcs: konversi = 1
   ├─ Dus: konversi = 40 (1 dus = 40 pcs)
   └─ Karung: konversi = 100 (1 karung = 100 pcs)
5. Set harga for each satuan
6. Save
```

### Setting Harga Beli
```
1. Go to Produk Management
2. Find product
3. In main tab, set "Harga Beli" (cost per base unit)
4. Save
5. System will validate against all satuan prices
```

---

## Troubleshooting

### Problem: "Stok tidak mencukupi" but I have stock!
**Solution**: 
- Check which satuan you selected
- Calculate effective stock: stok ÷ konversi
- Example: stok=40, satuan Dus (konversi=40) → effective=1

---

### Problem: Can't add item, shows "Harga < Modal"
**Solution**:
- Your selling price is below cost
- Check: Harga Satuan must be >= (Harga Beli × Konversi)
- Example: If harga_beli=500, satuan dus (konversi=40)
  - Min price = 500 × 40 = Rp 20,000

---

### Problem: Report shows wrong quantity
**Solution**:
- Quantity in report is ALWAYS in base unit (pcs)
- If sold 1 dus (konversi=40), report shows 40
- This is correct - ensures accurate inventory tracking

---

## Testing Your System

Quick test to verify it's working:

1. **Find product with multisatuan** (e.g., Beras)
2. **Note the stok** (must be less than smallest konversi)
   - E.g., stok=40, konversi of largest=40
3. **Try buying maximum units in largest satuan**
   - Should succeed
4. **Try buying one more unit**
   - Should fail with alert
5. **Try setting price below cost**
   - Should fail with alert
6. **Complete valid transaction**
   - Check stock was deducted correctly
7. **Check report**
   - Quantity should match expected amount in base unit

---

## Key Numbers to Remember

```
Effective Stock = floor(Stock ÷ Konversi)
Minimum Price = Harga Beli × Konversi
Stock Reduction = Qty × Konversi
```

---

## Success Indicators

✅ You'll know it's working when:
- Can't oversell in smaller/larger units
- Price validation prevents selling below cost
- Stock reduces correctly after transactions
- Reports show accurate quantities
- Cart shows warnings for problems
- All satuan options work properly

✅ You can test by:
- Attempting overselling (should fail)
- Attempting underselling (should fail)
- Completing valid transactions (should work)
- Checking stock after (should be accurate)

---

## Need Help?

Refer to:
- [TECHNICAL_FLOW_STOCK_KONVERSI.md](TECHNICAL_FLOW_STOCK_KONVERSI.md) - Detailed explanations
- [TEST_CHECKLIST_STOCK_KONVERSI.md](TEST_CHECKLIST_STOCK_KONVERSI.md) - Full test procedures
- [COMPLETION_REPORT_STOCK_KONVERSI.md](COMPLETION_REPORT_STOCK_KONVERSI.md) - Implementation details
