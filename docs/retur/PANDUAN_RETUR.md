# Panduan Implementasi Sistem Retur - POS Toko Beras

## 📋 Ringkasan Fitur

Sistem retur telah berhasil diimplementasikan dengan fitur lengkap untuk mengelola:
- **Retur Penjualan** - Pengembalian barang dari pelanggan
- **Retur Pembelian** - Pengembalian barang ke supplier

---

## 🎯 Langkah-Langkah Setup

### 1. Buat Tabel Database
Buka browser dan akses: `http://localhost/pos beras/setup_retur.php`
- Jika sudah login, script akan otomatis membuat tabel `retur_penjualan` dan `retur_pembelian`
- Akan melihat konfirmasi "Status Tabel" menunjukkan kedua tabel sudah ada

### 2. Verifikasi Menu Sidebar
- Reload aplikasi, akan melihat menu baru **"Manajemen Retur"** di sidebar
- Menu terpilah menjadi:
  - **Retur Penjualan** - Kelola pengembalian dari penjualan
  - **Retur Pembelian** - Kelola pengembalian dari pembelian

---

## 📖 Panduan Penggunaan

### Retur Penjualan

#### Akses Menu
```
Sidebar → Manajemen Retur → Retur Penjualan
```

#### Menambah Retur Baru
1. Klik tombol **"+ Tambah Retur"** (berwarna biru)
2. Modal form akan muncul dengan field:
   - **Pilih Transaksi Penjualan** (wajib): Pilih dari dropdown transaksi yang sudah ada
   - **No Struk**: Otomatis terisi sesuai transaksi
   - **Produk**: Otomatis terisi sesuai transaksi
   - **Jumlah Retur** (wajib): Masukkan jumlah barang yang diretur
   - **Satuan**: Otomatis terisi dari transaksi
   - **Harga Satuan**: Otomatis terisi dari transaksi
   - **Alasan Retur** (wajib): Pilih alasan (Rusak, Cacat/Tidak Sesuai, Kadaluarsa, Kesalahan Pengiriman, Lainnya)
   - **Keterangan**: Masukkan detail tambahan (opsional)

3. Klik **"Simpan Retur"** untuk menyimpan

#### Komponen Data Retur Penjualan
```
Struktur: retur_penjualan
├── nomor_retur           (Auto-generated: RTP + YYYYMMDD + 0001)
├── nomor_struk           (Dari transaksi penjualan)
├── tanggal_retur         (Timestamp)
├── penjualan_id          (Reference ke penjualan)
├── produk_id             (Reference ke produk)
├── nama_produk           (Nama produk)
├── jumlah_retur          (Jumlah yang diretur)
├── satuan_digunakan      (Unit satuan)
├── harga_satuan          (Harga per unit)
├── total_retur           (jumlah_retur × harga_satuan)
├── alasan_retur          (Alasan pengembalian)
├── status                (pending/approved/rejected)
└── keterangan            (Catatan tambahan)
```

#### Edit Retur
1. Pada tabel daftar retur, klik ikon **Edit** (pensil biru)
2. Form akan terpopulasi dengan data retur
3. Ubah field yang diinginkan
4. Klik **"Simpan Retur"**

#### Hapus Retur
1. Pada tabel daftar retur, klik ikon **Hapus** (trash merah)
2. Konfirmasi penghapusan
3. Retur akan dihapus dari database

#### Tabel Daftar Retur
Menampilkan kolom:
| Kolom | Keterangan |
|-------|-----------|
| No Retur | Nomor retur otomatis (RTP202601010001) |
| No Struk | Nomor struk dari penjualan |
| Tanggal | Tanggal & waktu retur |
| Produk | Nama produk yang diretur |
| Jumlah | Jumlah retur + satuan |
| Total Retur | Total nilai retur |
| Status | pending/approved/rejected |
| Aksi | Edit/Hapus |

---

### Retur Pembelian

#### Akses Menu
```
Sidebar → Manajemen Retur → Retur Pembelian
```

#### Menambah Retur Baru
1. Klik tombol **"+ Tambah Retur"** (berwarna biru)
2. Modal form akan muncul dengan field:
   - **Pilih Transaksi Pembelian** (wajib): Pilih dari dropdown transaksi pembelian
   - **No Pembelian**: Otomatis terisi
   - **Produk**: Otomatis terisi
   - **Jumlah Retur** (wajib): Masukkan jumlah barang yang diretur
   - **Satuan**: Otomatis terisi
   - **Harga Satuan**: Otomatis terisi dari pembelian
   - **Alasan Retur** (wajib): Pilih alasan (Rusak, Cacat/Tidak Sesuai, Kadaluarsa, Kesalahan Pengiriman, Over Supply, Lainnya)
   - **Keterangan**: Masukkan detail tambahan

3. Klik **"Simpan Retur"**

#### Komponen Data Retur Pembelian
```
Struktur: retur_pembelian
├── nomor_retur           (Auto-generated: RTP + YYYYMMDD + 0001)
├── nomor_pembelian       (Dari transaksi pembelian)
├── tanggal_retur         (Timestamp)
├── pembelian_id          (Reference ke pembelian)
├── produk_id             (Reference ke produk)
├── nama_produk           (Nama produk)
├── jumlah_retur          (Jumlah yang diretur)
├── satuan_digunakan      (Unit satuan)
├── harga_satuan          (Harga per unit)
├── total_retur           (jumlah_retur × harga_satuan)
├── alasan_retur          (Alasan pengembalian)
├── status                (pending/approved/rejected)
└── keterangan            (Catatan tambahan)
```

#### Edit & Hapus
- Sama seperti retur penjualan

---

## 📂 Struktur File

Semua file retur tersimpan di: `modules/retur/`

```
modules/retur/
├── retur_penjualan.php                  (Main page - Retur Penjualan)
├── retur_pembelian.php                  (Main page - Retur Pembelian)
├── process_retur_penjualan.php          (Form submission handler)
├── process_retur_pembelian.php          (Form submission handler)
├── get_sale_details.php                 (AJAX - Get sale info)
├── get_purchase_details.php             (AJAX - Get purchase info)
├── get_retur_details.php                (AJAX - Get retur info)
├── get_retur_pembelian_details.php      (AJAX - Get retur info)
├── delete_retur_penjualan.php           (AJAX - Delete operation)
└── delete_retur_pembelian.php           (AJAX - Delete operation)
```

---

## 🗄️ Database Tables

### Tabel: retur_penjualan

| Column | Type | Constraint | Description |
|--------|------|-----------|-------------|
| id | INT | PRIMARY KEY, AUTO_INCREMENT | ID |
| nomor_retur | VARCHAR(20) | UNIQUE | Auto-generated (RTP20260101...) |
| tanggal_retur | TIMESTAMP | DEFAULT NOW | Date of return |
| nomor_struk | VARCHAR(20) | - | Receipt number from sales |
| penjualan_id | INT | FK → penjualan | Reference to sales transaction |
| produk_id | INT | FK → produk | Reference to product |
| nama_produk | VARCHAR(255) | - | Product name |
| jumlah_retur | INT | NOT NULL | Return quantity |
| satuan_digunakan | VARCHAR(50) | - | Unit used |
| harga_satuan | DECIMAL(15,2) | NOT NULL | Unit price |
| total_retur | DECIMAL(15,2) | NOT NULL | Total return value |
| alasan_retur | VARCHAR(255) | - | Return reason |
| keterangan | TEXT | - | Additional notes |
| status | ENUM | DEFAULT 'pending' | pending/approved/rejected |
| diinput_oleh | INT | FK → pengguna | Input by user |
| disetujui_oleh | INT | FK → pengguna | Approved by user |
| tanggal_persetujuan | TIMESTAMP | NULL | Approval date |
| created_at | TIMESTAMP | DEFAULT NOW | Created at |
| updated_at | TIMESTAMP | DEFAULT NOW | Updated at |

### Tabel: retur_pembelian
*(Struktur sama dengan retur_penjualan, tapi reference ke pembelian)*

---

## ⚙️ Fitur Teknis

### Auto-Generate Nomor Retur
- Format: `RTP` + `YYYYMMDD` + `0001`
- Contoh: `RTP202601010001`, `RTP202601010002`, dst.
- Trigger otomatis tersimpan di database

### Menu Integration
- Menu tersimpan di: `helpers/menu_access_helper.php`
- Sidebar integration: `templates/sidebar.php`
- Role-based access: Hanya admin yang bisa akses retur

### Logging
- Setiap retur baru menciptakan log aktivitas
- Log tersimpan di tabel `log_aktivitas` (jika ada)

---

## 🔒 Keamanan

Fitur keamanan yang diimplementasikan:
- ✓ Session-based authentication (harus login)
- ✓ Prepared statements untuk mencegah SQL injection
- ✓ XSS prevention dengan htmlspecialchars()
- ✓ CSRF token ready (bisa ditambahkan di form)
- ✓ Role-based access control

---

## 🚀 Cara Menggunakan

### First Time Setup
1. Login ke aplikasi
2. Akses: `http://localhost/pos beras/setup_retur.php`
3. Klik setup untuk membuat tabel

### Akses Menu Retur
1. Pada sidebar, akan melihat menu baru **"Manajemen Retur"**
2. Klik untuk melihat submenu:
   - Retur Penjualan
   - Retur Pembelian

### Workflow Retur Penjualan
```
1. Pelanggan mengembalikan barang
   ↓
2. Klik "Tambah Retur" di menu Retur Penjualan
   ↓
3. Pilih transaksi penjualan asli
   ↓
4. Masukkan jumlah dan alasan retur
   ↓
5. Klik "Simpan Retur"
   ↓
6. Retur tersimpan dengan status "pending"
   ↓
7. Admin bisa approve/reject retur (bisa ditambahkan di masa depan)
```

### Workflow Retur Pembelian
```
1. Barang pembelian rusak/tidak sesuai diterima
   ↓
2. Klik "Tambah Retur" di menu Retur Pembelian
   ↓
3. Pilih transaksi pembelian asli
   ↓
4. Masukkan jumlah dan alasan retur
   ↓
5. Klik "Simpan Retur"
   ↓
6. Retur tersimpan dengan status "pending"
   ↓
7. Admin bisa approve untuk proses pengembalian ke supplier
```

---

## 📊 Laporan Retur (Fitur Masa Depan)

Rekomendasi untuk pengembangan lebih lanjut:
- [ ] Laporan Retur Penjualan (dashboard)
- [ ] Laporan Retur Pembelian (dashboard)
- [ ] Approval workflow (pending → approved/rejected)
- [ ] Automatic stock adjustment ketika retur diapprove
- [ ] Email notification ke pelanggan/supplier
- [ ] Return tracking & analytics

---

## ❓ FAQ

### Q: Bagaimana jika transaksi penjualan tidak muncul di dropdown?
A: Pastikan sudah ada transaksi penjualan di database. Buka menu **Penjualan** terlebih dahulu untuk membuat transaksi.

### Q: Dapatkah satu retur di-edit setelah disimpan?
A: Ya, klik ikon **Edit** pada tabel daftar retur, ubah data, lalu klik **Simpan Retur**.

### Q: Bagaimana cara menghapus retur?
A: Klik ikon **Hapus** (trash) pada tabel daftar, lalu konfirmasi penghapusan.

### Q: Apakah retur otomatis mengupdate stok barang?
A: Saat ini tidak (pending feature). Retur hanya mencatat pengembalian barang. Update stok bisa dilakukan manual melalui menu **Penyesuaian Stok**.

### Q: Apa perbedaan antara Retur Penjualan dan Retur Pembelian?
A: 
- **Retur Penjualan**: Pelanggan mengembalikan barang yang dibeli
- **Retur Pembelian**: Pengembalian barang ke supplier karena rusak/tidak sesuai

---

## 📞 Support

Jika ada issue atau pertanyaan:
1. Cek log di folder `modules/log_aktivitas/` (jika ada)
2. Lihat error di browser console (F12)
3. Check database untuk verifikasi data

---

## ✅ Checklist Implementasi

- ✓ Database tables created (retur_penjualan, retur_pembelian)
- ✓ Sidebar menu added (Manajemen Retur)
- ✓ Sales return page implemented
- ✓ Purchase return page implemented
- ✓ Form creation & editing working
- ✓ AJAX endpoints for data loading
- ✓ Delete functionality implemented
- ✓ Auto-generate nomor retur with triggers
- ✓ Logging integration
- ✓ Setup script created

---

**Sistem retur telah siap digunakan! 🎉**
