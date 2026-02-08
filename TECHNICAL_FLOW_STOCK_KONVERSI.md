# Stock Konversi & Price Validation - Technical Flow Diagram

## Data Flow Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                  SALES TRANSACTION FLOW                         │
└─────────────────────────────────────────────────────────────────┘

1. SEARCH PRODUCT
   │
   ├─→ User types in search box
   │   │
   ├─→ get_products.php returns:
   │   │
   │   └─ Product data + harga_beli + satuan_list
   │      ├─ id, kode, nama
   │      ├─ harga_jual, harga_beli ← NEW
   │      ├─ stok (always in pcs)
   │      └─ satuan_list (array):
   │         ├─ nama_satuan
   │         ├─ konversi (e.g., 1 for pcs, 40 for dus)
   │         ├─ harga_jual (price for this satuan)
   │         └─ ps_id
   │
   └─→ dataBarang array loaded in JavaScript


2. ADD TO CART - Single Satuan Path
   │
   ├─→ tambahBarang() called
   │   ├─ Find product in dataBarang
   │   ├─ Get stokTersedia (raw stock)
   │   ├─ Calculate proposedQty
   │   │
   │   └─ if satuanList.length == 1:
   │      │
   │      ├─→ Skip modal
   │      ├─→ selectSatuan() called automatically
   │      │   ├─ Get satuan.konversi (=1 for base unit)
   │      │   ├─ Validate price: harga >= harga_beli ← NEW
   │      │   │  └─ If harga < harga_beli → Alert + Return
   │      │   │
   │      │   ├─ Calculate effective_stok:
   │      │   │  effective_stok = Math.floor(stok / konversi)
   │      │   │  effective_stok = Math.floor(40 / 1) = 40
   │      │   │
   │      │   ├─ Validate qty: proposedQty > effective_stok?
   │      │   │  └─ If yes → Alert + Return
   │      │   │
   │      │   └─→ Push to cart WITH:
   │      │      ├─ kode, nama, harga, qty
   │      │      ├─ satuan ← NEW
   │      │      ├─ konversi ← NEW
   │      │      ├─ harga_beli ← NEW
   │      │      └─ stok
   │      │
   │      └─→ saveCartToStorage()


3. ADD TO CART - Multiple Satuan Path
   │
   ├─→ tambahBarang() called
   │   ├─ Find product
   │   │
   │   └─ if satuanList.length > 1:
   │      │
   │      ├─→ Set pendingCartItem with:
   │      │   ├─ Product data
   │      │   ├─ Proposed qty
   │      │   └─ harga_beli ← NEW
   │      │
   │      └─→ showSatuanSelectionModal(satuanList)
   │
   ├─→ User sees modal with buttons for each satuan
   │   └─ E.g. "pcs (Rp 500)", "dus (Rp 18.000)"
   │
   └─→ User clicks satuan button
      │
      └─→ selectSatuan(satuan) called
         ├─ Get selected satuan.konversi
         │
         ├─ Validate price:
         │  harga_satuan < harga_beli?
         │  └─ Alert: "Harga jual tidak boleh lebih kecil..."
         │
         ├─ Calculate effective_stok:
         │  effective_stok = Math.floor(stok / konversi)
         │  
         │  EXAMPLE 1 (pcs):
         │  └─ effective_stok = Math.floor(40 / 1) = 40 pcs
         │
         │  EXAMPLE 2 (dus):
         │  └─ effective_stok = Math.floor(40 / 40) = 1 dus
         │
         ├─ Validate qty:
         │  pendingCartItem.qty > effective_stok?
         │  │
         │  EXAMPLE 1: qty=1 pcs, effective=40
         │  └─ 1 > 40? NO → PASS ✅
         │
         │  EXAMPLE 2: qty=1 dus, effective=1
         │  └─ 1 > 1? NO → PASS ✅
         │
         │  EXAMPLE 3: qty=2 dus, effective=1
         │  └─ 2 > 1? YES → FAIL ❌
         │     Alert: "Stok tidak mencukupi... Maksimal: 1 dus"
         │
         └─→ Push to cart with konversi & harga_beli


4. EDIT QUANTITY IN CART
   │
   ├─→ User manually changes qty input
   │
   └─→ updateQtyFromInput(index) called
      │
      ├─ Get item from cart
      ├─ Get stok, konversi
      │
      ├─ Calculate effective_stok:
      │  effective_stok = Math.floor(stok / konversi) ← SAME FORMULA
      │
      ├─ Validate new qty:
      │  if (value > effective_stok)
      │  └─ Alert + Reset to effective_stok
      │
      ├─ Re-validate price:
      │  if (item.harga < barang.harga_beli)
      │  └─ Alert: "Harga jual tidak boleh..."
      │
      └─→ renderCart()


5. RENDER CART DISPLAY
   │
   ├─→ renderCart() displays table with:
   │   ├─ Product name
   │   ├─ Price per satuan
   │   ├─ Qty input
   │   ├─ Satuan (clickable if multiple options)
   │   └─ Subtotal
   │
   ├─→ Calculate effective_stok for max attribute:
   │   └─ effective_stok = Math.floor(stok / konversi)
   │       → Used as input max (was using raw stok before)
   │
   ├─→ Add visual warnings:
   │   ├─ Low stock: "Sisa: N" (in red)
   │   └─ Price warning: "⚠️ Harga < Modal" (in red) ← NEW
   │
   └─→ Display satuan as clickable link if multiple options exist


6. PREPARE SUBMISSION
   │
   ├─→ User clicks "Pembayaran"
   │
   └─→ Populate hidden form (cartInputs div):
      │
      └─→ For each cart item, create input with JSON:
         {
           "id": product.id,
           "quantity": item.qty,          // In selected satuan unit
           "name": item.nama,
           "price": item.harga,           // Price per satuan
           "satuan": item.satuan,         // ← NEW
           "ps_id": item.ps_id,           // ← NEW
           "konversi": item.konversi,     // ← NEW
           "harga_beli": item.harga_beli, // ← NEW
           "diskon": item.diskon          // ← NEW
         }


7. PROCESS SALE (process_sale.php)
   │
   ├─→ For each cart item JSON:
   │
   ├─ Extract fields:
   │  ├─ quantity (qty in selected satuan)
   │  ├─ konversi (multiplier)
   │  ├─ price (satuan price from cart)
   │  └─ harga_beli (cost per unit from cart)
   │
   ├─ Validate price:
   │  total_cost_per_satuan = harga_beli × konversi
   │  if (price < total_cost_per_satuan)
   │  └─ Reject: "Harga jual lebih kecil dari harga modal"
   │
   ├─ Calculate qty_berkurang (actual qty to subtract from stock):
   │  qty_berkurang = quantity × konversi
   │
   │  EXAMPLE 1: Sold 1 pcs (konversi=1)
   │  └─ qty_berkurang = 1 × 1 = 1 pcs
   │
   │  EXAMPLE 2: Sold 1 dus (konversi=40)
   │  └─ qty_berkurang = 1 × 40 = 40 pcs
   │
   ├─ Validate stock:
   │  if (qty_berkurang > stock)
   │  └─ Reject: "Stok tidak cukup"
   │
   ├─ INSERT into penjualan table:
   │  ├─ produk_id, jumlah (qty in satuan), total, ...
   │  └─ satuan_digunakan (for reference)
   │
   ├─ INSERT into transaksi_detail table:
   │  ├─ jumlah = qty_berkurang (in pcs, after konversi)
   │  ├─ harga_beli = cost per unit
   │  └─ berat_kg_satuan = konversi (for conversion reference)
   │
   ├─ UPDATE produk.stok:
   │  new_stock = stock - qty_berkurang
   │
   │  EXAMPLE 1: Old stock 40 pcs, sold 1 pcs
   │  └─ new_stock = 40 - 1 = 39 pcs
   │
   │  EXAMPLE 2: Old stock 40 pcs, sold 1 dus (40 pcs)
   │  └─ new_stock = 40 - 40 = 0 pcs
   │
   └─→ Return success


8. REPORT VIEW (laporan_penjualan.php)
   │
   └─→ Query transaksi_detail table:
      ├─ Quantity shown = jumlah (always in base unit/pcs)
      ├─ Example: If sold 1 dus (konversi=40), shows "40" in report
      └─ This is accurate regardless of satuan used during transaction

```

## Stock Validation Formula

```
EFFECTIVE STOCK = floor(STOCK_IN_BASE_UNIT / KONVERSI)

Examples:
─────────────────────────────────────────────────────────

Scenario 1: Beras (stok=40 pcs)
├─ Satuan pcs (konversi=1):
│  └─ Effective = floor(40 / 1) = 40 pcs
│     ✅ Can buy: 1 pcs, 5 pcs, 40 pcs
│     ❌ Can't buy: 41 pcs or more
│
└─ Satuan dus (konversi=40):
   └─ Effective = floor(40 / 40) = 1 dus
      ✅ Can buy: 1 dus
      ❌ Can't buy: 2 dus or more

Scenario 2: Gula (stok=150 kg)
├─ Satuan kg (konversi=1):
│  └─ Effective = floor(150 / 1) = 150 kg
│     ✅ Can buy: 1-150 kg
│     ❌ Can't buy: 151 kg
│
└─ Satuan karung (konversi=50):
   └─ Effective = floor(150 / 50) = 3 karung
      ✅ Can buy: 1, 2, or 3 karung
      ❌ Can't buy: 4 karung

Scenario 3: Minyak (stok=100 liter)
├─ Satuan liter (konversi=1):
│  └─ Effective = floor(100 / 1) = 100 liters
│
├─ Satuan galon (konversi=5):
│  └─ Effective = floor(100 / 5) = 20 galons
│
└─ Satuan drum (konversi=50):
   └─ Effective = floor(100 / 50) = 2 drums
```

## Price Validation Formula

```
VALIDATE: PRICE_SATUAN >= (HARGA_BELI × KONVERSI)

Example:
─────────────────────────────────────────────────────────

Product: Beras (harga_beli = 500 per pcs)

Satuan pcs (konversi=1):
├─ Min price = 500 × 1 = 500
├─ ✅ Can sell at: 500, 600, 1000
└─ ❌ Can't sell at: 499 or less

Satuan dus (konversi=40):
├─ Min price = 500 × 40 = 20.000
├─ ✅ Can sell at: 20.000, 20.500, 25.000
└─ ❌ Can't sell at: 19.999 or less
```

## Stock Deduction Formula

```
QTY_BERKURANG = QTY_TERJUAL × KONVERSI

Database Update:
new_stok = stok - (qty × konversi)

Examples:
─────────────────────────────────────────────────────────

Transaction 1: Sell 1 pcs (konversi=1)
├─ Old stok: 100 pcs
├─ qty_berkurang: 1 × 1 = 1 pcs
└─ New stok: 100 - 1 = 99 pcs

Transaction 2: Sell 2 dus (konversi=40 per dus)
├─ Old stok: 100 pcs
├─ qty_berkurang: 2 × 40 = 80 pcs
└─ New stok: 100 - 80 = 20 pcs

Transaction 3: Sell 1.5 karung (if fractional allowed, konversi=50)
├─ Old stok: 200 kg
├─ qty_berkurang: 1.5 × 50 = 75 kg
└─ New stok: 200 - 75 = 125 kg
```

## JavaScript Cart Item Structure (After Update)

```javascript
// OLD STRUCTURE (Before Fix)
const oldCartItem = {
  kode: "BR001",
  nama: "Beras",
  harga: 18000,
  qty: 1,
  diskon: 0,
  satuan: "dus",
  ps_id: 5,
  stok: 40
  // ❌ MISSING: konversi, harga_beli
};

// NEW STRUCTURE (After Fix)
const newCartItem = {
  kode: "BR001",
  nama: "Beras",
  harga: 18000,        // Price per satuan
  qty: 1,              // Qty in selected satuan
  diskon: 0,
  satuan: "dus",
  ps_id: 5,
  stok: 40,            // Always in base unit (pcs)
  konversi: 40,        // ← NEW: Multiplier (1 dus = 40 pcs)
  harga_beli: 500      // ← NEW: Cost per base unit (pcs)
};
```

## Error Flow

```
┌─ User adds item
│
├─→ [JavaScript Validation]
│   ├─ Stock check: qty <= floor(stok/konversi)?
│   ├─ Price check: harga >= harga_beli × konversi?
│   │
│   ├─ IF FAIL → Show Alert (client-side block)
│   │  └─ "Stok tidak mencukupi..." or "Harga jual tidak..."
│   │
│   └─ IF PASS → Add to cart, save to localStorage
│
└─→ [Server Validation] (When submitting transaction)
    ├─ Re-validate all items (defense in depth)
    ├─ Price: price >= cost_per_unit × konversi?
    ├─ Stock: qty_berkurang <= current_stock?
    │
    ├─ IF FAIL → Return error JSON
    │  └─ Show error modal in browser
    │     "Transaksi dibatalkan: [reason]"
    │
    └─ IF PASS → Insert records, deduct stock
       └─ Redirect with success message
```

## Chart: Before vs After

```
BEFORE FIX:
──────────
Stock: 40 pcs, Satuan Dus (konversi=40)

User tries to buy 2 dus:
├─ Check: qty (2) > stok (40)?
├─ Result: 2 > 40? NO
└─ ALLOW ✅ ← WRONG!
   (Actually only has 1 dus)

Report shows: Sold 2 (but should be 2 dus = 80 pcs?)
Stock becomes: 40 - 2 = 38 (not accounting for konversi!)

─────────────────────────────────────────────────

AFTER FIX:
─────────
Stock: 40 pcs, Satuan Dus (konversi=40)

User tries to buy 2 dus:
├─ Calculate effective_stok: floor(40 / 40) = 1 dus
├─ Check: qty (2) > effective_stok (1)?
├─ Result: 2 > 1? YES
└─ BLOCK ❌ ← CORRECT!
   Alert: "Maksimal: 1 dus"

If allowed qty=1 dus:
├─ Stock becomes: 40 - (1 × 40) = 0 pcs ✅
└─ Report shows: Qty 40 (1 dus converted) ✅
```

---
**Key Takeaway**: The fix ensures that stock validation, price validation, and stock
deduction all use the same konversi multiplier, preventing overselling and underselling.
