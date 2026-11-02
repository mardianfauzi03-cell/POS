# 📝 CHECKLIST VERIFIKASI OFFLINE MODE

**Gunakan checklist ini untuk memverifikasi setiap fitur di mode offline.**

---

## 🔄 Persiapan

- [ ] Clear browser cache (Ctrl + Shift + Delete)
- [ ] Close semua tab aplikasi
- [ ] Hard reload (Ctrl + F5) setelah login
- [ ] Buka DevTools (F12) untuk monitor console
- [ ] Catat waktu testing

---

## 🔌 TEST MODE OFFLINE

### Metode A: Disconnect Internet
```
1. ❌ Putus koneksi WiFi / Ethernet
2. 🔄 Refresh browser
3. ✅ Aplikasi masih responsive
```

### Metode B: Browser DevTools Offline
```
1. F12 → Network tab
2. Centang "Offline"
3. Refresh halaman
4. Verifikasi no CDN requests
```

### Metode C: DevTools No Throttling Check
```
Pastikan di Network tab:
- Tidak ada request ke cdn.jsdelivr.net
- Tidak ada request ke cdnjs.cloudflare.com
- Tidak ada request ke googleapis.com
- Semuanya dari localhost ✅
```

---

## 🎯 DASHBOARD (index.php)

### Visual/CSS
- [ ] Header "Selamat Datang" tampil
- [ ] Sidebar menu terlihat (warna hijau)
- [ ] Font Awesome icons muncul (⭐ dalam menu)
- [ ] Bootstrap styling (buttons, cards, badges)
- [ ] Responsive design (coba resize window)

### Konten
- [ ] Stats cards tampil (Omset, Keuntungan, Produk)
- [ ] Angka-angka muncul dengan benar
- [ ] Tabel "Barang Terlaris" populated (jika ada transaksi)
- [ ] Tabel "Stok Paling Sedikit" populated

### Interaksi
- [ ] Logout button berfungsi
- [ ] Menu sidebar bisa diklik
- [ ] Dropdown menu buka/tutup lancar
- [ ] Tidak ada error di console (F12)

---

## 💰 PENJUALAN (Sales)

### Halaman Load
- [ ] Sidebar berfungsi
- [ ] Form penjualan tampil
- [ ] Search box untuk produk muncul
- [ ] Keranjang kosong saat buka pertama

### Autocomplete Produk
- [ ] Ketik nama produk di search box
- [ ] Autocomplete suggestion muncul (lokal)
- [ ] Klik suggestion untuk select
- [ ] Produk langsung masuk ke keranjang

### Keranjang (Cart)
- [ ] Item muncul di tabel keranjang
- [ ] Jumlah item bisa diubah (input field)
- [ ] Harga otomatis kalkulasi
- [ ] Subtotal muncul dengan format Rp
- [ ] Tombol hapus item berfungsi
- [ ] Keranjang tetap saat refresh (optional)

### Pembayaran
- [ ] Tombol "Proses Pembayaran" berfungsi
- [ ] Modal pembayaran tampil
- [ ] Bisa input nominal pembayaran
- [ ] Kembalian otomatis kalkulasi
- [ ] Tombol "Bayar" berfungsi
- [ ] Transaksi disimpan ke database

### Print Receipt
- [ ] Tombol print muncul setelah bayar
- [ ] Preview print window terbuka
- [ ] Format receipt monospace (thermal printer)
- [ ] Bisa print/save to PDF
- [ ] Receipt number tergenerate (STRxxxxxxxx)

### Edge Cases
- [ ] Stock tidak melebihi stok tersedia
- [ ] Harga produk sesuai database
- [ ] Tidak bisa proses dengan keranjang kosong
- [ ] Error alert untuk input tidak valid

---

## 📦 PRODUK (Products)

### List Produk
- [ ] Daftar produk muncul
- [ ] Kolom: Kode, Nama, Kategori, Stok, Harga
- [ ] Font Awesome icons tampil (edit, delete)
- [ ] Dropdown kategori berfungsi
- [ ] Search/filter berfungsi

### Tambah Produk
- [ ] Tombol "Tambah Produk" berfungsi
- [ ] Modal form tampil
- [ ] Bisa input nama, kode, kategori
- [ ] Bisa input harga beli/jual
- [ ] Bisa set stok awal
- [ ] Submit button menyimpan ke database
- [ ] Konfirmasi berhasil muncul

### Edit Produk
- [ ] Klik icon edit (pencil)
- [ ] Modal edit tampil dengan data lama
- [ ] Update data berfungsi
- [ ] Database ter-update
- [ ] Konfirmasi berhasil muncul

### Hapus Produk
- [ ] Klik icon delete (trash)
- [ ] Popup konfirmasi muncul
- [ ] Klik OK: produk dihapus
- [ ] Refresh otomatis setelah delete
- [ ] Konfirmasi hapus muncul

### Multi-Satuan
- [ ] Bisa set satuan (pcs, kg, liter)
- [ ] Bisa set konversi satuan
- [ ] Saat jual bisa pilih satuan
- [ ] Konversi otomatis saat ubah satuan

---

## 📥 PEMBELIAN (Purchases)

### Halaman Pembelian
- [ ] Sidebar menu "Pembelian" visible
- [ ] Form pembelian tampil
- [ ] Dropdown produk berfungsi
- [ ] Dropdown supplier berfungsi

### Tambah Pembelian
- [ ] Bisa pilih produk
- [ ] Bisa pilih supplier
- [ ] Input jumlah dan harga
- [ ] Tombol tambah item berfungsi
- [ ] Tabel pembelian ter-update
- [ ] Submit pembelian menyimpan ke database

### List Pembelian
- [ ] Daftar pembelian muncul
- [ ] Bisa lihat detail pembelian
- [ ] Timestamp pembelian tampil
- [ ] Status supplier tampil

---

## 🏪 SUPPLIER (Suppliers)

### List Supplier
- [ ] Daftar supplier muncul
- [ ] Kolom: Nama, Kontak, Alamat, Kota
- [ ] Icons edit/delete tampil

### CRUD Supplier
- [ ] Tambah supplier berfungsi
- [ ] Edit supplier berfungsi
- [ ] Hapus supplier berfungsi
- [ ] Database ter-update

---

## 📊 LAPORAN (Reports)

### Sales Report
- [ ] Halaman load dengan cepat
- [ ] Date range filter berfungsi
- [ ] Bisa filter by date
- [ ] Total omset kalkulasi benar
- [ ] Tabel transaksi muncul
- [ ] Print button berfungsi

### Stock Report
- [ ] List produk dengan stok muncul
- [ ] Stok kurang dari 5 highlight (orange)
- [ ] Stok 0 highlight (merah)
- [ ] Total value kalkulasi benar

### Profit Report
- [ ] Omset tampil
- [ ] Modal costs tampil
- [ ] Profit (Omset - Modal) benar
- [ ] Margin percentage kalkulasi
- [ ] Print berfungsi

### Transaction Details
- [ ] Detail setiap transaksi muncul
- [ ] Item per transaksi terlihat
- [ ] Tanggal transaksi benar
- [ ] Waktu transaksi benar

### Receivables Report
- [ ] List piutang muncul
- [ ] Nama customer tampil
- [ ] Total piutang kalkulasi benar
- [ ] Status bayar ter-update

---

## 👤 USER MANAGEMENT (Admin Only)

### List User
- [ ] Daftar user muncul
- [ ] Kolom: Username, Role, Actions
- [ ] Admin/User badge tampil

### Tambah User
- [ ] Modal form tampil
- [ ] Input username, password, role
- [ ] Password validation (min 6 char)
- [ ] User tersimpan ke database

### Edit User
- [ ] Klik edit user
- [ ] Modal form tampil
- [ ] Bisa ubah role
- [ ] Bisa ubah password (optional)
- [ ] Update berfungsi

### Hapus User
- [ ] Klik delete user
- [ ] Konfirmasi popup muncul
- [ ] User terhapus dari database

---

## 🛠️ PENGATURAN (Settings)

### Password Change
- [ ] Form ubah password muncul
- [ ] Input password lama
- [ ] Input password baru
- [ ] Input konfirmasi password
- [ ] Validation: minimum 6 character
- [ ] Error handling jika password salah
- [ ] Success message jika berhasil

### App Settings (Admin)
- [ ] Bisa ubah nama toko
- [ ] Bisa ubah pengaturan lainnya
- [ ] Settings tersimpan ke database
- [ ] Change reflect di dashboard

---

## 💳 PIUTANG (Receivables)

### Daftar Pelanggan
- [ ] List pelanggan muncul
- [ ] Bisa tambah pelanggan baru
- [ ] Bisa edit data pelanggan
- [ ] Bisa hapus pelanggan

### Detail Piutang
- [ ] Klik pelanggan → detail piutang
- [ ] History transaksi piutang muncul
- [ ] Total piutang kalkulasi benar
- [ ] Status pembayaran tampil

### Bayar Piutang
- [ ] Tombol bayar muncul
- [ ] Modal pembayaran tampil
- [ ] Input nominal pembayaran
- [ ] Piutang ter-update di database
- [ ] Konfirmasi pembayaran muncul

---

## 🔐 AUTH (Authentication)

### Login Page
- [ ] Form login tampil
- [ ] Logo/styling muncul
- [ ] Input username dan password
- [ ] Tombol login berfungsi
- [ ] Error untuk credential salah
- [ ] Redirect ke dashboard setelah login

### Register Page
- [ ] Form register tampil
- [ ] Input username, password, confirm password
- [ ] Validation username tidak duplicate
- [ ] Validation password min 6 char
- [ ] Create account berfungsi

### Logout
- [ ] Logout button di navbar berfungsi
- [ ] Redirect ke login page
- [ ] Session ter-clear
- [ ] Tidak bisa balik ke dashboard tanpa login

---

## 🎨 UI/UX

### Typography
- [ ] Font legible (tidak ada garbled text)
- [ ] Heading ukuran sesuai
- [ ] Body text readable
- [ ] Indonesian text tampil benar (ā, é, ö, dll)

### Colors
- [ ] Sidebar hijau (gradient)
- [ ] Button warna sesuai (primary, danger, success)
- [ ] Alerts warna benar (danger = red, success = green)
- [ ] Text colors contrast cukup

### Icons
- [ ] Font Awesome icons muncul semua
- [ ] Icons ukuran sesuai (dari CSS class)
- [ ] Icon styling benar

### Buttons
- [ ] Hover effect berfungsi
- [ ] Disabled state terlihat
- [ ] Loading state (jika ada) berfungsi

### Forms
- [ ] Input fields styling benar
- [ ] Placeholder text tampil
- [ ] Validation error message jelas
- [ ] Success message tampil

### Tables
- [ ] Striped rows alternate color
- [ ] Header sticky (jika ada)
- [ ] Responsive (bisa scroll di mobile)
- [ ] Sorting/filtering bekerja

### Modals
- [ ] Backdrop muncul
- [ ] Modal centered
- [ ] Close button berfungsi (X)
- [ ] Keyboard ESC close berfungsi
- [ ] Backdrop click close (jika enabled)

### Responsive Design
- [ ] Desktop (1920px): layout sempurna
- [ ] Tablet (768px): layout mobile-friendly
- [ ] Mobile (375px): sidebar bisa collapse
- [ ] Zoom 150%: masih readable

---

## 💾 DATABASE

### Query Tests
- [ ] SELECT queries berfungsi
- [ ] INSERT queries berfungsi
- [ ] UPDATE queries berfungsi
- [ ] DELETE queries berfungsi
- [ ] JOIN queries berfungsi
- [ ] Aggregate (SUM, COUNT) berfungsi

### Data Integrity
- [ ] Tidak ada data duplikat
- [ ] Foreign keys terjaga
- [ ] Timestamps update otomatis
- [ ] Default values ter-set

### Performance
- [ ] Query time < 500ms
- [ ] UI responsif saat load data
- [ ] Tidak ada hanging/freeze

---

## 🚀 PERFORMANCE

### Load Time
- [ ] Dashboard load < 2 detik
- [ ] Sales page load < 1 detik
- [ ] Report load < 2 detik

### Asset Size
- [ ] Bootstrap CSS (~227KB) ✅
- [ ] Bootstrap JS (~79KB) ✅
- [ ] Font Awesome (~87KB + fonts) ✅
- [ ] jQuery (~87KB) ✅
- [ ] Chart.js (~200KB) ✅

### Network
- [ ] Tidak ada 404 errors
- [ ] Tidak ada failed requests
- [ ] Semua requests dari localhost

---

## 🛡️ SECURITY

### Input Validation
- [ ] Form input di-validate
- [ ] Special characters di-escape
- [ ] SQL injection test: tidak vulnerable

### Session
- [ ] Session cookie ter-set
- [ ] Logout clear session
- [ ] Tidak bisa akses tanpa login

### Password
- [ ] Password di-hash (bcrypt)
- [ ] Tidak ada plaintext password di database

---

## 📱 OFFLINE SPECIFIC

### Network Offline Test
- [ ] Matikan WiFi/Ethernet
- [ ] Aplikasi masih accessible di localhost
- [ ] Semua fitur bekerja
- [ ] Database query berjalan (lokal MySQL)

### Service Worker (Optional)
- [ ] Register di console (jika ada)
- [ ] Cache strategy berfungsi
- [ ] Offline page muncul (jika ada)

### Local Storage (Optional)
- [ ] Data cache tersimpan
- [ ] Cache di-clear saat logout
- [ ] Sync saat online lagi (jika applicable)

---

## 🧪 EDGE CASES

### Empty State
- [ ] Dashboard saat pertama kali: layout ok
- [ ] Empty product list: "no data" message
- [ ] Empty transaction: "no records" message

### Error Handling
- [ ] Invalid input: error message jelas
- [ ] Database error: graceful error
- [ ] Missing field: field highlight
- [ ] Duplicate entry: warning message

### Boundary Testing
- [ ] Large number (999,999,999): format benar
- [ ] Small number (0.01): format benar
- [ ] Empty string: handled
- [ ] Special characters: escaped properly
- [ ] Long text: truncated/wrapped properly

### Concurrency (Optional)
- [ ] Two sales simultaneously: no conflict
- [ ] Stock update: tidak oversold
- [ ] Receipt number: unique

---

## ✅ FINAL SIGN-OFF

Setelah semua test passed:

```
Tested Date: _______________
Tested By: _______________
Environment: Offline ☐  Offline DevTools ☐  Production ☐

Total Items Checked: _____
Passed: _____
Failed: _____
Notes: _____________________________________

Sign: _______________
```

---

**Created**: 18 Januari 2026  
**Status**: Ready for testing  
**Next**: Fix any failed items
