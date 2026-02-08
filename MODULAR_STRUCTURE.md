# Struktur File Modular - POS Toko Beras

## Prinsip Organisasi
Setiap menu/modul memiliki file terpisah untuk PHP, CSS, dan JavaScript mengikuti praktik profesional:
- **1 Menu = 1 File PHP** - Logika bisnis dan tampilan
- **1 Menu = 1 File CSS** - Styling spesifik menu
- **1 Menu = 1 File JS** - Fungsi interaktif spesifik menu

## Struktur Direktori

```
pos beras/
│
├── assets/
│   ├── css/
│   │   ├── common.css                          # CSS global (sidebar, navbar, alerts, dll)
│   │   └── modules/
│   │       ├── dashboard/
│   │       │   └── index.css                   # CSS dashboard
│   │       ├── sales/
│   │       │   └── sales.css                   # CSS penjualan
│   │       ├── products/
│   │       │   ├── products.css                # CSS produk
│   │       │   └── multisatuan.css             # CSS multisatuan
│   │       ├── suppliers/
│   │       │   └── suppliers.css               # CSS supplier
│   │       ├── users/
│   │       │   └── users.css                   # CSS pengguna
│   │       ├── purchases/
│   │       │   └── purchases.css               # CSS pembelian
│   │       ├── receivables/
│   │       │   ├── piutang.css                 # CSS piutang
│   │       │   ├── pelanggan.css               # CSS pelanggan
│   │       │   └── detail_piutang.css          # CSS detail piutang
│   │       ├── reports/
│   │       │   └── common-reports.css          # CSS laporan (semua)
│   │       └── settings/
│   │           └── settings.css                # CSS pengaturan
│   │
│   └── js/
│       ├── common.js                           # JavaScript global
│       └── modules/
│           ├── dashboard/
│           │   └── index.js                    # JS dashboard
│           ├── sales/
│           │   └── sales.js                    # JS penjualan
│           ├── products/
│           │   ├── products.js                 # JS produk
│           │   └── multisatuan.js              # JS multisatuan
│           ├── suppliers/
│           │   └── suppliers.js                # JS supplier
│           ├── users/
│           │   └── users.js                    # JS pengguna
│           ├── purchases/
│           │   └── purchases.js                # JS pembelian
│           ├── receivables/
│           │   ├── piutang.js                  # JS piutang
│           │   ├── pelanggan.js                # JS pelanggan
│           │   └── detail_piutang.js           # JS detail piutang
│           ├── reports/
│           │   └── common-reports.js           # JS laporan (semua)
│           └── settings/
│               └── settings.js                 # JS pengaturan
│
└── modules/
    ├── dashboard/
    │   └── index.php                           # Halaman dashboard
    ├── sales/
    │   ├── sales.php                           # Halaman penjualan
    │   └── process_sale.php                    # Backend process penjualan
    ├── products/
    │   ├── products.php                        # Halaman produk
    │   ├── multisatuan.php                     # Halaman multisatuan
    │   └── process_*.php                       # Backend processes
    ├── suppliers/
    │   ├── suppliers.php                       # Halaman supplier
    │   └── process_supplier.php                # Backend process
    ├── users/
    │   ├── users.php                           # Halaman pengguna
    │   └── process_user.php                    # Backend process
    ├── purchases/
    │   ├── purchases.php                       # Halaman pembelian
    │   └── process_purchase.php                # Backend process
    ├── receivables/
    │   ├── piutang.php                         # Halaman piutang
    │   ├── pelanggan.php                       # Halaman pelanggan
    │   ├── detail_piutang.php                  # Halaman detail
    │   └── process_*.php                       # Backend processes
    ├── reports/
    │   ├── sales_report.php                    # Laporan penjualan
    │   ├── purchases_report.php                # Laporan pembelian
    │   ├── stock_report.php                    # Laporan stok
    │   ├── profit_report.php                   # Laporan keuntungan
    │   └── receivables_report.php              # Laporan piutang
    └── settings/
        ├── settings.php                        # Halaman pengaturan
        └── process_settings.php                # Backend process
```

## File Common (Global)

### common.css
File CSS yang berisi styling untuk komponen yang digunakan di seluruh aplikasi:
- Layout (sidebar, main-content, navbar)
- Komponen Bootstrap override (card, table, button, modal)
- Responsive breakpoints
- Animasi global (alerts, transitions)

### common.js
File JavaScript yang berisi fungsi utility global:
- `formatRupiah(number)` - Format angka ke Rupiah
- `formatDate(dateString)` - Format tanggal ke format Indonesia
- `confirmAction(message)` - Dialog konfirmasi
- `validateForm(form)` - Validasi form
- `removeTrailingZeros(num, decimals)` - Hapus trailing zeros
- Event handler untuk dropdown, mobile menu, auto-dismiss alerts

## File Spesifik Module Receivables

### 1. Piutang (Kelola Piutang)

#### piutang.php
- Tampilan daftar piutang dengan summary cards
- Modal tambah piutang dan pelanggan
- Modal pembayaran piutang
- Table dengan status badge

#### piutang.css
- Styling summary cards dengan hover effect
- Styling tabel piutang
- Status badges dengan warna berbeda
- Action buttons layout
- Responsive design

#### piutang.js
- `bayarPiutang(id, nomor, sisa)` - Tampilkan modal pembayaran
- `lihatDetail(id)` - Navigasi ke detail piutang
- `filterByStatus(status)` - Filter piutang berdasarkan status
- `searchPiutang(query)` - Search piutang by nama/nomor
- Form validation untuk pembayaran

### 2. Pelanggan (Kelola Pelanggan)

#### pelanggan.php
- Tampilan daftar pelanggan
- Modal tambah pelanggan
- Modal edit pelanggan
- Status aktif/nonaktif

#### pelanggan.css
- Styling tabel pelanggan
- Customer card dengan border kiri
- Status indicators dengan color coding
- Form styling untuk modal
- Action buttons

#### pelanggan.js
- `editPelanggan(data)` - Populate modal edit dengan data pelanggan
- `searchPelanggan(query)` - Search by kode/nama/telepon
- `filterByStatus(status)` - Filter aktif/nonaktif
- `validatePhone(phone)` - Validasi format telepon
- `validateEmail(email)` - Validasi format email
- Form validation sebelum submit

### 3. Detail Piutang

#### detail_piutang.php
- Informasi lengkap piutang
- Data pelanggan
- Riwayat pembayaran
- Modal pembayaran

#### detail_piutang.css
- Info cards dengan styling rapi
- Info table layout
- Payment history table
- Notes section dengan border kiri
- Back button positioning

#### detail_piutang.js
- `bayarPiutang(id, nomor, sisa)` - Modal pembayaran (reused)
- `printPaymentHistory()` - Print riwayat pembayaran
- `exportToCSV()` - Export riwayat ke CSV
- Form validation

## Cara Menambahkan Menu Baru

Untuk menambahkan menu baru, ikuti struktur ini:

1. **Buat file PHP** di `modules/{category}/{menu}.php`
2. **Buat file CSS** di `assets/css/modules/{category}/{menu}.css`
3. **Buat file JS** di `assets/js/modules/{category}/{menu}.js`

### Template Head Section untuk PHP:
```php
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nama Menu - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/{category}/{menu}.css" rel="stylesheet">
</head>
```

### Template Footer Section untuk PHP:
```php
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/{category}/{menu}.js"></script>
</body>
</html>
```

## Keuntungan Struktur Modular

### 1. **Maintainability** (Kemudahan Pemeliharaan)
- Perubahan pada satu menu tidak mempengaruhi menu lain
- Mudah menemukan dan memperbaiki bug
- Code lebih terbaca dan terorganisir

### 2. **Scalability** (Skalabilitas)
- Mudah menambahkan menu baru tanpa mengubah kode existing
- Tidak ada file CSS/JS raksasa yang sulit dikelola
- Setiap developer bisa bekerja pada modul berbeda tanpa konflik

### 3. **Performance** (Performa)
- Browser hanya load CSS/JS yang dibutuhkan per halaman
- Mengurangi ukuran file yang di-download
- Caching lebih efektif per modul

### 4. **Reusability** (Penggunaan Ulang)
- Fungsi umum di `common.js` bisa digunakan di semua modul
- CSS global di `common.css` konsisten di seluruh aplikasi
- Komponen bisa di-import ke modul lain jika diperlukan

### 5. **Team Collaboration** (Kolaborasi Tim)
- Multiple developer bisa bekerja paralel tanpa merge conflict
- Code review lebih mudah karena perubahan terisolasi
- Dokumentasi per modul lebih jelas

## Best Practices

1. **Gunakan common.js untuk fungsi yang dipakai ≥ 3 modul**
2. **Buat file spesifik jika fungsi hanya untuk 1-2 modul**
3. **Pisahkan CSS global (layout, typography) dari CSS modul (component-specific)**
4. **Gunakan naming convention yang konsisten**:
   - File: `nama_menu.php`, `nama_menu.css`, `nama_menu.js`
   - Class CSS: `.{menu}-table`, `.{menu}-card`, `.{menu}-form`
   - Function JS: `{action}{Menu}()` contoh: `editPelanggan()`, `bayarPiutang()`

5. **Dokumentasi setiap fungsi dengan JSDoc**:
```javascript
/**
 * Deskripsi fungsi
 * @param {type} paramName - Deskripsi parameter
 * @returns {type} - Deskripsi return value
 */
function namaFungsi(paramName) {
    // implementation
}
```

6. **Gunakan CSS BEM methodology** untuk naming class:
```css
.block {}
.block__element {}
.block--modifier {}
```

## Migration Path (Menu Lama → Modular)

Untuk menu existing yang masih menggunakan `style.css` dan inline script:

1. Identifikasi CSS spesifik menu dan pindahkan ke file `{menu}.css`
2. Extract inline `<script>` ke file `{menu}.js`
3. Update `<head>` untuk include `common.css` + `{menu}.css`
4. Update footer untuk include `common.js` + `{menu}.js`
5. Test semua fungsi untuk memastikan tidak ada yang break
6. Hapus style/script lama yang sudah tidak digunakan

---

**Last Updated**: January 18, 2026
**Author**: POS Toko Beras Development Team
