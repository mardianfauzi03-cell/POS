# Visual Guide: Multisatuan Bertingkat Feature

## System Flow Diagram

```
┌─────────────────────────────────────────────────────────────────┐
│                        MULTISATUAN SYSTEM                        │
└─────────────────────────────────────────────────────────────────┘

                          ┌─────────────┐
                          │   ADMIN     │
                          └──────┬──────┘
                                 │
                    ┌────────────┴────────────┐
                    │                         │
        ┌───────────▼──────────┐   ┌────────▼───────────┐
        │  Manage Units        │   │ Map Units to      │
        │  (Multisatuan)       │   │ Products          │
        └───────────┬──────────┘   └────────┬───────────┘
                    │                        │
        ┌───────────▼────────────┐           │
        │  Add/Edit Satuan       │           │
        │  - Nama Satuan: Pcs    │           │
        │  - Berat: 0.1 kg       │           │
        │  - Konversi: 1 ────────┼───────────┤
        │  - Deskripsi: Pieces   │           │
        └────────────────────────┘           │
                                             │
        ┌────────────────────────┐           │
        │  Add/Edit Satuan       │           │
        │  - Nama Satuan: Karton │           │
        │  - Berat: 4 kg         │           │
        │  - Konversi: 40 ───────┼───────────┤
        │  - Deskripsi: Box(40pc)│           │
        └────────────────────────┘           │
                                    ┌────────▼──────────┐
                                    │  Product: Mie     │
                                    │  - Pcs: Rp 1.000  │
                                    │  - Karton: Rp35k  │
                                    │  - Stock: 80 pcs  │
                                    └────────┬──────────┘
                                             │
                          ┌──────────────────▼─────────────────┐
                          │          DATABASE (satuan)          │
                          │  ┌──────────────────────────────┐  │
                          │  │ id │ nama_satuan │ konversi │  │
                          │  │ 1  │ Pcs         │ 1.000    │  │
                          │  │ 2  │ Karton      │ 40.000   │  │
                          │  └──────────────────────────────┘  │
                          └──────────────────────────────────────┘
                                             │
                          ┌──────────────────▼────────────────────┐
                          │          CASHIER (Sales)               │
                          │  Penjualan Interface                  │
                          └──────────────────┬───────────────────┘
                                             │
                          ┌──────────────────▼──────────────────┐
                          │   Add Product to Cart                │
                          │   ┌────────────────────────────────┐ │
                          │   │ Product: Mie Instan            │ │
                          │   │ Satuan: [Pcs▼] or Karton (×40) │ │
                          │   │ Price: Rp 1.000 (auto-update)  │ │
                          │   │ Qty: [5]                       │ │
                          │   │ Total: Rp 5.000                │ │
                          │   └────────────────────────────────┘ │
                          └──────────────────┬──────────────────┘
                                             │
                          ┌──────────────────▼──────────────────┐
                          │   Select Different Unit              │
                          │   ┌────────────────────────────────┐ │
                          │   │ Satuan: Pcs or [Karton (×40)▼] │ │
                          │   │ Price: Rp 35.000 (updated!)    │ │
                          │   │ Qty: [1]                       │ │
                          │   │ Total: Rp 35.000               │ │
                          │   └────────────────────────────────┘ │
                          └──────────────────┬──────────────────┘
                                             │
                          ┌──────────────────▼──────────────────┐
                          │   Pay & Print Receipt                │
                          │   Process Sale with Konversi         │
                          └──────────────────┬──────────────────┘
                                             │
    ┌────────────────────────────────────────▼──────────────────────┐
    │          BACKEND: Stock Calculation with Konversi             │
    │  ┌──────────────────────────────────────────────────────────┐ │
    │  │ 1. Fetch satuan konversi from database                   │ │
    │  │    → SELECT konversi FROM satuan WHERE id=2              │ │
    │  │    → Result: konversi = 40                               │ │
    │  │                                                           │ │
    │  │ 2. Calculate qty to reduce from stock                    │ │
    │  │    → qty_berkurang = quantity × konversi                 │ │
    │  │    → qty_berkurang = 1 × 40 = 40 pieces                 │ │
    │  │                                                           │ │
    │  │ 3. Validate sufficient stock                             │ │
    │  │    → Current stock: 80 pieces                            │ │
    │  │    → Needed: 40 pieces                                   │ │
    │  │    → Check: 40 ≤ 80 ? YES → Proceed                    │ │
    │  │                                                           │ │
    │  │ 4. Update stock in database                              │ │
    │  │    → new_stock = 80 - 40 = 40 pieces                    │ │
    │  │    → UPDATE produk SET stok=40 WHERE id=X                │ │
    │  │                                                           │ │
    │  │ 5. Store transaction data for receipt                    │ │
    │  │    → items[].satuan_nama = 'Karton'                      │ │
    │  │    → items[].konversi = 40                               │ │
    │  │    → items[].quantity = 1                                │ │
    │  └──────────────────────────────────────────────────────────┘ │
    └────────────────────────────┬─────────────────────────────────┘
                                 │
                    ┌────────────▼────────────┐
                    │   RECEIPT (Struk)       │
                    │   ┌──────────────────┐  │
                    │   │ Produk:          │  │
                    │   │ Mie Instan       │  │
                    │   │                  │  │
                    │   │ 1 Karton         │  │◄── Shows Unit Name
                    │   │ x Rp 35.000      │  │
                    │   │ = Rp 35.000      │  │
                    │   │                  │  │
                    │   │ (Konversi:       │  │◄── Shows Conversion
                    │   │  1 Karton =      │  │    Info (if != 1)
                    │   │  40 unit basis)  │  │
                    │   │                  │  │
                    │   │ Total: Rp35.000  │  │
                    │   └──────────────────┘  │
                    │   [Print] [Close]       │
                    └────────────────────────┘
                                 │
                    ┌────────────▼────────────┐
                    │   STOCK UPDATED         │
                    │   ┌──────────────────┐  │
                    │   │ Product: Mie     │  │
                    │   │ Old Stock: 80    │  │
                    │   │ Sold: 1 Karton   │  │
                    │   │      = 40 pcs    │  │
                    │   │ New Stock: 40    │  │
                    │   └──────────────────┘  │
                    └────────────────────────┘
```

## Data Structure Example

### Database: satuan Table
```
┌────┬──────────────┬───────────┐
│ id │ nama_satuan  │ konversi  │
├────┼──────────────┼───────────┤
│  1 │ Pcs          │ 1.000     │ ← Base unit
│  2 │ Karton       │ 40.000    │ ← 1 Karton = 40 Pcs
│  3 │ Dus          │ 12.000    │ ← 1 Dus = 12 Pcs
│  4 │ Bungkus      │ 0.5       │ ← Fractional example
└────┴──────────────┴───────────┘
```

### Frontend: Cart Array (JavaScript)
```javascript
cart = [
  {
    id: 5,
    kode: "BR005",
    nama: "Mie Instan",
    satuan_id: 2,
    satuan_nama: "Karton",
    konversi: 40,        // ← Stored for calculation
    harga: 35000,
    qty: 1,
    diskon: 0,
    stok: 80,
    satuanData: [
      {
        satuan_id: 1,
        nama_satuan: "Pcs",
        konversi: 1,        // ← Available from API
        harga_jual: 1000
      },
      {
        satuan_id: 2,
        nama_satuan: "Karton",
        konversi: 40,       // ← Shown as "(×40)" in dropdown
        harga_jual: 35000
      }
    ]
  }
]
```

## User Interface Mockup

### Step 1: Add Unit in Multisatuan Menu
```
╔════════════════════════════════════════════╗
║         Tambah Satuan Baru                 ║
╠════════════════════════════════════════════╣
║                                            ║
║  Nama Satuan: [Karton___________]         ║
║  Berat (kg): [4________________]           ║
║  Konversi:   [40_______________] ← NEW     ║
║  Deskripsi:  [Box of 40 pieces_]          ║
║                                            ║
║              [Tambah Button]               ║
║                                            ║
╚════════════════════════════════════════════╝
```

### Step 2: Units Table
```
╔═══════════════════════════════════════════════════════╗
║  Daftar Satuan                                        ║
╠═══╦════════╦════════╦═════════╦═════════╦═════════════╣
║ ID║ Nama   ║ Berat  ║Konversi ║Status   ║ Aksi        ║
╠═══╬════════╬════════╬═════════╬═════════╬═════════════╣
║ 1 ║ Pcs    ║ 0.1    ║ 1.000   ║ Aktif   ║ Edit Hapus  ║
║ 2 ║ Karton ║ 4.0    ║ 40.000  ║ Aktif   ║ Edit Hapus  ║
║ 3 ║ Dus    ║ 1.2    ║ 12.000  ║ Aktif   ║ Edit Hapus  ║
╚═══╩════════╩════════╩═════════╩═════════╩═════════════╝
         ↑
    NEW: Konversi column
```

### Step 3: Cart Display in Sales
```
╔═════════════════════════════════════════════════════╗
║  KERANJANG PENJUALAN                               ║
╠═════════════════════════════════════════════════════╣
║                                                     ║
║ Kode │ Produk │ Satuan │ Harga │ Qty │ Diskon │... ║
╠──────┼────────┼────────┼───────┼─────┼────────┼──...║
║BR005 │Mie     │[▼]     │Rp     │[1]  │Rp0     │    ║
║      │Instan  │Pcs     │1.000  │     │        │    ║
║      │        │Karton  │(×40)  │     │        │    ║
║      │        │        │       │     │        │    ║
║      │        │        │ ↑ Shows konversi factor    ║
║                                                     ║
║ [Pcs selected by default, shows Rp 1.000]         ║
║ Click Karton (×40) → Price updates to Rp 35.000   ║
║                                                     ║
╚═════════════════════════════════════════════════════╝
```

### Step 4: Receipt (Struk)
```
╔═════════════════════════════════════╗
║      TOKO BERAS KAMI                ║
║      Jl. Merdeka No. 123            ║
║      Telp: 0812-3456-7890           ║
║─────────────────────────────────────║
║ 2024-01-15         Kasir: Admin     ║
║ 14:30:45                            ║
║─────────────────────────────────────║
║                                     ║
║ MIE INSTAN                          ║
║ 1 Karton x Rp 35.000 .... Rp 35.000│
║ (Konversi: 1 Karton = 40 unit basis)│  ← NEW INFO
║                                     ║
║─────────────────────────────────────║
║ Sub Total        Rp 35.000          ║
║ TOTAL            Rp 35.000          ║
║─────────────────────────────────────║
║ Bayar (Cash)     Rp 40.000          ║
║ Kembali          Rp  5.000          ║
║─────────────────────────────────────║
║ Terima Kasih!                       ║
║ Barang yang sudah dibeli tidak dapat║
║ dikembalikan                        ║
╚═════════════════════════════════════╝
```

## Stock Calculation Example

### Transaction Scenario
```
Product: Mie Instan
Initial Stock: 80 pieces

Transaction 1: Buy 5 Pcs
  └─ qty_berkurang = 5 × 1.000 = 5
     New Stock = 80 - 5 = 75 ✓

Transaction 2: Buy 2 Karton
  └─ qty_berkurang = 2 × 40.000 = 80
     New Stock = 75 - 80 = -5 ✗ ERROR: Not enough stock!

Transaction 2 (corrected): Buy 1 Karton
  └─ qty_berkurang = 1 × 40.000 = 40
     New Stock = 75 - 40 = 35 ✓

Transaction 3: Buy 1 Dus
  └─ qty_berkurang = 1 × 12.000 = 12
     New Stock = 35 - 12 = 23 ✓

Transaction 4: Buy 3 Pcs
  └─ qty_berkurang = 3 × 1.000 = 3
     New Stock = 23 - 3 = 20 ✓

Final Stock: 20 pieces
```

## Color & Status Indicators

### Satuan Dropdown Display
```
Pcs              ← Plain (no conversion shown, konversi=1)
Karton (×40)     ← Shows multiplier for clarity
Dus (×12)        ← Easy to understand
Bundle (×2.5)    ← Supports fractional conversion
```

### Stock Status
```
Stock: 150 pcs            ← Normal (green)
Stock: 8 pcs              ← Low Stock (orange)
Stock: 0 pcs              ← Out of Stock (red)
Stock: 50 - Need 80       ← Insufficient (error on purchase)
```

## Integration Points

```
┌────────────────────────────────────────────────────────┐
│                  SYSTEM INTEGRATION                    │
├────────────────────────────────────────────────────────┤
│                                                         │
│  Frontend (sales.php)                                 │
│  └─ renderCart()      ← Shows dropdown with konversi  │
│  └─ updateSatuanChange() ← Updates konversi on select │
│  └─ openReceiptWindow()   ← Displays receipt          │
│         │                                              │
│         ├─→ API: get_satuan_produk.php                │
│         │   (Fetch: satuan_id, nama, konversi,        │
│         │    harga for dropdown)                       │
│         │                                              │
│         └─→ Backend: process_sale.php                 │
│             (Calculate: qty × konversi for stok)      │
│             (Update: produk.stok -= qty_berkurang)    │
│             (Store: items[].konversi for receipt)     │
│                                                         │
│  Database                                             │
│  └─ satuan.konversi    ← Conversion factor stored    │
│  └─ produk_satuan      ← Unit-price mapping          │
│  └─ produk.stok        ← Always in base unit         │
│                                                         │
└────────────────────────────────────────────────────────┘
```

## Key Formulas

```
Stock Reduction = Quantity × Konversi
                = 1 × 40
                = 40 pieces

New Stock = Current Stock - Stock Reduction
          = 80 - 40
          = 40 pieces

Revenue = Quantity × Price per Unit
        = 1 × Rp 35.000
        = Rp 35.000

Dropdown Label = Unit Name + (if konversi ≠ 1: "(×konversi)")
               = "Karton (×40)"
```

---

**Visual Guide Complete!** 
Use this diagram to understand the complete flow from admin setup to customer receipt.
