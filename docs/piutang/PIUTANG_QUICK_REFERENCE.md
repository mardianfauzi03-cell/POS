# ⚡ PIUTANG AUTOCOMPLETE - QUICK REFERENCE CARD

## 🎯 What's New?

When customer selects **PIUTANG** payment method:
- ✅ **REQUIRED:** Customer name (red * indicator)
- ✅ **AUTOCOMPLETE:** Type to search existing customers
- ✅ **VISUAL:** Orange border highlights required field
- ✅ **VALIDATION:** Can't submit without customer name

---

## 🔀 User Flow (3 Key Paths)

### **Path A: Cash Payment (unchanged)**
```
Klik Bayar → Tunai (default) → Masuk jumlah bayar → Selesai
```

### **Path B: Piutang - Select Existing Customer**
```
Klik Bayar → Pilih Piutang 
  → [Nama Customer] field muncul dengan orange border
  → Ketik "B" → Autocomplete shows customers
  → Click "Budi Santoso" → Auto-fill
  → Set jatuh tempo (default 7 hari)
  → Selesai
```

### **Path C: Piutang - New Customer (Manual Entry)**
```
Klik Bayar → Pilih Piutang
  → [Nama Customer] field muncul
  → Ketik nama baru: "PT Makmur Jaya"
  → No match in autocomplete → Just leave it
  → Set jatuh tempo
  → Selesai
  → Backend auto-create customer + piutang
```

---

## 🚫 Error Handling

| Scenario | What Happens | How to Fix |
|----------|-------------|-----------|
| Click Selesai with Piutang + Empty Name | Red alert box appears | Type customer name |
| Customer name field gets RED border | Validation failed | Fill in the name field |
| Autocomplete not showing | Ketik < 2 chars | Keep typing (need 2+ chars) |
| No customers in dropdown | Customer not in DB | Type manually (will create new) |

---

## 📋 Required Checklist Before Going Live

- [ ] Database has customer data (pelanggan table not empty)
- [ ] get_customers.php exists in modules/sales/
- [ ] jQuery UI included in page (for autocomplete widget)
- [ ] Tested with existing customers
- [ ] Tested with new customer entry
- [ ] Tested error validation
- [ ] Tested piutang record creation in database
- [ ] Tested receipt printing for piutang
- [ ] Team trained on piutang flow

---

## 🔧 Files Modified

| File | Location | Change |
|------|----------|--------|
| sales.php | modules/sales/ | UI + JavaScript logic |
| get_customers.php | modules/sales/ | NEW - AJAX endpoint |

---

## 📱 Key Functions

| Function | Purpose | When Called |
|----------|---------|-------------|
| `bayar()` | Open payment modal | User clicks Bayar button |
| `togglePiutangFields()` | Show/hide piutang fields | User selects payment method |
| `setupCustomerAutocomplete()` | Initialize autocomplete | Modal opens |
| `submitPayment()` | Validate & submit | User clicks Selesai |

---

## 💾 What Gets Saved

### **Sales Table:**
- Customer name
- Payment method (cash/piutang)
- Amount

### **Piutang Table (if piutang selected):**
- Customer ID
- Nomor Faktur (INV...)
- Total amount
- Jatuh Tempo (due date)
- Catatan (notes)
- Status: "unpaid"

### **Pelanggan Table:**
- Auto-create if customer not found
- Link to piutang record

---

## 🎓 Training Points for Staff

**1. When to Use Piutang:**
- Customer tidak bisa bayar tunai
- Sudah ada kesepakatan jatuh tempo
- Perlu track pembayaran kemudian

**2. How to Fill:**
- Nama: Search dropdown or type baru
- Jatuh Tempo: Berapa hari customer boleh bayar (default 7)
- Catatan: Optional, untuk reminder

**3. Follow-up:**
- Buka Menu → Piutang → lihat daftar piutang
- Click customer → lihat status & payment history
- Recordkan pembayaran saat customer bayar

---

## 🐛 Troubleshooting

**Q: Autocomplete tidak muncul saat ketik**
```
A: 1. Pastikan sudah ketik 2 karakter minimum
   2. Buka F12 → Network → check get_customers.php response
   3. Periksa database pelanggan ada data
```

**Q: Bisa submit piutang tanpa isi customer?**
```
A: Tidak bisa. Alert muncul kalau kosong.
   User harus isi nama sebelum Selesai.
```

**Q: Customer baru tidak muncul di autocomplete**
```
A: Normal, autocomplete hanya show dari database existing.
   Customer baru akan auto-create di backend.
```

**Q: Jatuh tempo tanggal berapa?**
```
A: Hari ini + (jatuh tempo yang diinput) hari
   Default: 7 hari
   Contoh: Transaksi 15 Jan + 7 hari = jatuh tempo 22 Jan
```

---

## ✨ Nice-to-Have Enhancements (Future)

- [ ] SMS reminder on due date
- [ ] Customer credit limit (auto-reject if exceeded)
- [ ] Automatic interest/fine calculation
- [ ] Email invoice with payment link
- [ ] Partial payment tracking
- [ ] Customer statement report

---

## 📞 Quick Help

**get_customers.php tidak ditemukan?**
```
1. Pastikan file ada di: modules/sales/get_customers.php
2. Check path di JavaScript: url: "get_customers.php"
3. Path sudah relatif dari sales.php
```

**Autocomplete masih tidak jalan?**
```
1. Check jQuery dan jQuery UI loaded
2. Check konsol (F12) untuk error
3. Refresh page (Ctrl+F5)
4. Check database connection
```

**Piutang record tidak created?**
```
1. Check process_sale.php - piutang logic ada?
2. Check pelanggan table - customer link ok?
3. Check error log di XAMPP
```

---

## 📊 Monitoring

**Track these metrics:**
- % of piutang vs cash transactions
- Avg jatuh tempo (days)
- On-time payment rate
- Overdue piutang (>0 days overdue)

**Via Dashboard:**
Menu → Piutang → Summary cards show:
- Total piutang (unpaid)
- Total terbayar (paid)
- Piutang jatuh tempo hari ini

---

## 🎉 Success Criteria

✅ Autocomplete shows customer list when typing
✅ Customer name required for piutang (prevented by validation)
✅ Red indicator shows on piutang selection
✅ Piutang record created in database
✅ Jatuh tempo calculated correctly
✅ Team understands piutang flow
✅ Follow-up system in place

---

**Version:** 1.0 | **Status:** LIVE | **Last Updated:** 2024
