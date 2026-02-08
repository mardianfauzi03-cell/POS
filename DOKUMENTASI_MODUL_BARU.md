# Dokumentasi Modul Log Aktivitas & Penyesuaian Stok

## 📋 Daftar Isi
1. [Log Aktivitas](#log-aktivitas)
2. [Penyesuaian Stok](#penyesuaian-stok)
3. [Offline Mode](#offline-mode)
4. [Struktur Database](#struktur-database)
5. [Struktur Folder](#struktur-folder)

---

## Log Aktivitas

### 📊 Fitur Utama
- **Pemantauan Aktivitas**: Catat semua aktivitas pengguna dalam sistem
- **Filter Lanjutan**: Filter berdasarkan pengguna, jenis aktivitas, dan tanggal
- **Statistik Real-Time**: Menampilkan total aktivitas, aktivitas hari ini, dan pengguna aktif
- **Export Data**: Export ke Excel, PDF, dan fungsi cetak
- **Detail Aktivitas**: Lihat detail lengkap setiap aktivitas dalam modal

### 🔧 File Struktur
```
modules/
├── log_aktivitas/
│   ├── log_aktivitas.php              # Interface utama
│   └── get_log_aktivitas.php          # AJAX endpoint untuk detail

assets/
├── js/modules/log_aktivitas/
│   └── log_aktivitas.js               # JavaScript functionality
├── css/modules/log_aktivitas/
│   └── log_aktivitas.css              # Styling
```

### 📁 Rincian File

#### `log_aktivitas.php`
**Fungsi**: Menampilkan daftar log aktivitas dengan filter dan statistik

**Fitur**:
- Pagination (20 item per halaman)
- Filter: Pengguna, Aktivitas, Tanggal
- Statistik cards: Total, Hari Ini, Pengguna Aktif
- Tabel dengan badge warna untuk tipe aktivitas:
  - ✅ Hijau (Tambah)
  - ❌ Merah (Hapus)
  - ⚠️ Kuning (Edit/Ubah)
  - ℹ️ Biru (Lihat/Akses)

**Flow**:
```
User → Filter Form → Query Database → Display Table → View Detail (Modal)
```

#### `get_log_aktivitas.php`
**Fungsi**: Endpoint AJAX untuk mengambil detail aktivitas

**Parameter**: 
- `id` (integer) - ID log aktivitas

**Response**:
```json
{
    "success": true,
    "data": {
        "id": 1,
        "deskripsi": "Tambah",
        "tabel": "produk",
        "tabel_id": 5,
        "dibuat_pada": "2026-02-02 10:30:00",
        "nama_pengguna": "Admin User",
        "username": "admin"
    }
}
```

#### `log_aktivitas.js`
**Fungsi**: Menangani interaksi frontend

**Fungsi Utama**:
- `showDetail(id)` - Tampilkan modal detail
- `exportToExcel()` - Export ke Excel
- `exportToPDF()` - Export ke PDF
- `printData()` - Cetak ke printer
- `searchTable(searchText)` - Search real-time
- `clearFilters()` - Reset filter

**Fitur Offline**:
- Simpan data terakhir ke localStorage
- Catat waktu terakhir diakses

#### `log_aktivitas.css`
**Style**:
- Color scheme hijau (primary: #2ecc71)
- Responsive design
- Print-friendly styles
- Smooth animations & transitions

### 🚀 Penggunaan

#### Akses Menu
```
Sidebar → Administrasi → Log Aktivitas
```

#### Filter Data
```
1. Masukkan pencarian pengguna (opsional)
2. Masukkan pencarian aktivitas (opsional)
3. Pilih range tanggal (opsional)
4. Klik "Cari"
```

#### Export Data
```
- Excel: Untuk analisis di spreadsheet
- PDF: Untuk laporan formal
- Cetak: Langsung ke printer
```

#### Lihat Detail
- Klik icon mata pada baris log
- Modal akan menampilkan detail lengkap

---

## Penyesuaian Stok

### 📊 Fitur Utama
- **Manajemen Penyesuaian Stok**: Tambah/edit/hapus penyesuaian stok
- **Validasi Stok**: Cegah pengurangan stok melebihi kapasitas
- **Autocomplete Produk**: Pencarian produk dengan real-time
- **Tipe Penyesuaian**: Penambahan atau pengurangan stok
- **Tracking**: Catat setiap penyesuaian dengan pengguna dan tanggal
- **Statistik**: Total penyesuaian, penambahan, dan pengurangan

### 🔧 File Struktur
```
modules/
├── penyesuaian_stok/
│   ├── penyesuaian_stok.php           # Interface utama
│   ├── process_penyesuaian_stok.php   # Backend processor (add/edit/delete)
│   ├── search_products.php            # AJAX autocomplete produk
│   └── get_adjustment.php             # AJAX untuk edit data

assets/
├── js/modules/penyesuaian_stok/
│   └── penyesuaian_stok.js            # JavaScript functionality
├── css/modules/penyesuaian_stok/
│   └── penyesuaian_stok.css           # Styling
```

### 📁 Rincian File

#### `penyesuaian_stok.php`
**Fungsi**: Menampilkan daftar penyesuaian stok dengan form modal

**Fitur**:
- Tombol "Tambah Penyesuaian" di header
- Filter: Produk, Tipe, Tanggal
- Statistik: Total, Penambahan, Pengurangan
- Tabel dengan badge warna:
  - ✅ Hijau dengan + (Penambahan)
  - ❌ Merah dengan - (Pengurangan)
- Action buttons: Edit & Delete

**Form Modal**:
```
1. Produk (autocomplete)
2. Tipe Penyesuaian (dropdown: Tambah/Kurang)
3. Jumlah (number input)
4. Keterangan (textarea)
```

**Flow**:
```
Form Modal → Process (Backend) → Update Stok → Log Activity → Reload
```

#### `process_penyesuaian_stok.php`
**Fungsi**: Backend processor untuk CRUD penyesuaian stok

**Actions**:
- `save` (default) - Tambah atau edit penyesuaian
- `delete` - Hapus penyesuaian

**Validasi**:
- Produk harus valid dan aktif
- Tipe harus 'tambah' atau 'kurang'
- Jumlah harus > 0
- Stok tidak boleh negatif (untuk pengurangan)

**Process Tambah**:
```
1. Validasi input
2. Update stok produk (+/-)
3. Insert ke tabel penyesuaian_stok
4. Log aktivitas
5. Return JSON response
```

**Process Edit**:
```
1. Validasi input
2. Revert perubahan lama
3. Apply perubahan baru
4. Update record
5. Log aktivitas
```

**Process Hapus**:
```
1. Get data lama
2. Revert stok (reverse operation)
3. Delete record
4. Log aktivitas
```

#### `search_products.php`
**Fungsi**: Autocomplete produk untuk form

**Parameter**:
- `q` (string) - Query pencarian

**Response**:
```json
{
    "success": true,
    "products": [
        {
            "id": 1,
            "nama": "Beras Putih Banyumas",
            "kode": "BR001",
            "stok": 500,
            "satuan_default": "kg"
        }
    ]
}
```

#### `get_adjustment.php`
**Fungsi**: Ambil data penyesuaian untuk edit

**Parameter**:
- `id` (integer) - ID penyesuaian

**Response**:
```json
{
    "success": true,
    "data": {
        "id": 1,
        "produk_id": 1,
        "produk_nama": "Beras Putih Banyumas",
        "jumlah": 50,
        "tipe_penyesuaian": "tambah",
        "keterangan": "Stok Opname"
    }
}
```

#### `penyesuaian_stok.js`
**Fungsi**: Menangani interaksi frontend

**Fungsi Utama**:
- `searchProducts(event)` - Autocomplete produk
- `selectProduct(id, name, event)` - Pilih produk
- `submitAdjustment(event)` - Submit form
- `editAdjustment(id)` - Edit data
- `deleteAdjustment(id)` - Hapus data
- `exportToExcel()` - Export Excel
- `exportToPDF()` - Export PDF
- `printData()` - Cetak

**Fitur Offline**:
- Simpan data terakhir ke localStorage
- Debounce untuk search (300ms)

#### `penyesuaian_stok.css`
**Style**:
- Color scheme hijau (primary: #2ecc71)
- Responsive design
- Print-friendly styles
- Autocomplete styling

### 🚀 Penggunaan

#### Akses Menu
```
Sidebar → Administrasi → Penyesuaian Stok
```

#### Tambah Penyesuaian
```
1. Klik "Tambah Penyesuaian"
2. Cari dan pilih produk
3. Pilih tipe (Tambah/Kurang)
4. Masukkan jumlah
5. (Opsional) Masukkan keterangan
6. Klik "Simpan"
```

#### Edit Penyesuaian
```
1. Klik tombol edit (ikon pensil)
2. Form modal akan terbuka dengan data lama
3. Ubah data yang diperlukan
4. Klik "Simpan"
```

#### Hapus Penyesuaian
```
1. Klik tombol hapus (ikon trash)
2. Konfirmasi penghapusan
3. Sistem akan revert perubahan stok
```

#### Filter Data
```
1. Masukkan nama/kode produk (opsional)
2. Pilih tipe penyesuaian (opsional)
3. Pilih range tanggal (opsional)
4. Klik "Cari"
```

#### Export Data
```
- Excel: Untuk analisis
- PDF: Untuk laporan
- Cetak: Langsung ke printer
```

---

## Offline Mode

### Dukungan Offline

Kedua modul mendukung mode offline dengan cara:

#### Log Aktivitas
```javascript
// Disimpan ke localStorage
localStorage.setItem('lastLogAktivitasData', tableHTML);
localStorage.setItem('lastLogAktivitasTime', timestamp);
```

#### Penyesuaian Stok
```javascript
// Disimpan ke localStorage
localStorage.setItem('lastAdjustmentData', tableHTML);
localStorage.setItem('lastAdjustmentTime', timestamp);
```

### Fitur Offline
1. **Data Persisten**: Data terakhir disimpan di browser
2. **Timestamp**: Catat kapan data terakhir disinkronkan
3. **Graceful Degradation**: Tetap berfungsi meski offline
4. **Auto Sync**: Sinkronisasi otomatis saat online

### Limitasi Offline
- ❌ Tidak bisa tambah/edit/hapus data (perlu koneksi)
- ❌ Tidak bisa filter (hanya data terakhir)
- ✅ Bisa lihat data terakhir yang disimpan
- ✅ Bisa export dan cetak

---

## Struktur Database

### Tabel log_aktivitas
```sql
CREATE TABLE log_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT,
    deskripsi VARCHAR(255),
    tabel VARCHAR(100),
    tabel_id INT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX (pengguna_id),
    INDEX (tabel),
    INDEX (dibuat_pada)
);
```

### Tabel penyesuaian_stok
```sql
CREATE TABLE penyesuaian_stok (
    id INT AUTO_INCREMENT PRIMARY KEY,
    produk_id INT NOT NULL,
    jumlah INT NOT NULL,
    tipe_penyesuaian ENUM('tambah', 'kurang'),
    keterangan TEXT,
    pengguna_id INT,
    tanggal_penyesuaian TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX (produk_id),
    INDEX (tanggal_penyesuaian),
    INDEX (pengguna_id)
);
```

---

## Struktur Folder

```
pos beras/
├── modules/
│   ├── log_aktivitas/
│   │   ├── log_aktivitas.php
│   │   └── get_log_aktivitas.php
│   └── penyesuaian_stok/
│       ├── penyesuaian_stok.php
│       ├── process_penyesuaian_stok.php
│       ├── search_products.php
│       └── get_adjustment.php
│
├── assets/
│   ├── js/modules/
│   │   ├── log_aktivitas/
│   │   │   └── log_aktivitas.js
│   │   └── penyesuaian_stok/
│   │       └── penyesuaian_stok.js
│   └── css/modules/
│       ├── log_aktivitas/
│       │   └── log_aktivitas.css
│       └── penyesuaian_stok/
│           └── penyesuaian_stok.css
│
├── templates/
│   └── sidebar.php (Updated)
│
└── config/
    └── db.php
```

---

## 🔐 Kontrol Akses

### Role Requirements

**Log Aktivitas**: 
- Admin ✅
- Manager ✅
- Kasir ❌

**Penyesuaian Stok**:
- Admin ✅
- Manager ✅
- Kasir ❌

### Security Features
- ✅ Session validation
- ✅ Role-based access control
- ✅ Prepared statements (SQL injection prevention)
- ✅ XSS protection (htmlspecialchars)
- ✅ Input validation

---

## 📱 Responsive Design

Kedua modul fully responsive untuk:
- 📱 Mobile (< 576px)
- 📱 Tablet (576px - 992px)
- 💻 Desktop (> 992px)

---

## 🎨 Color Scheme

| Element | Color | Hex |
|---------|-------|-----|
| Primary | Hijau | #2ecc71 |
| Secondary | Dark Blue | #34495e |
| Success | Dark Green | #27ae60 |
| Danger | Red | #e74c3c |
| Warning | Orange | #f39c12 |
| Info | Blue | #3498db |
| Light BG | Light Gray | #ecf0f1 |

---

## 📚 Panduan Troubleshooting

### Log Aktivitas

**Problem**: Data tidak muncul
- ✅ Cek permissions (harus admin/manager)
- ✅ Cek database connection
- ✅ Pastikan tabel log_aktivitas ada dan memiliki data

**Problem**: Filter tidak bekerja
- ✅ Refresh page
- ✅ Clear browser cache
- ✅ Check console untuk error

**Problem**: Export tidak berfungsi
- ✅ Pastikan XLSX library ter-load
- ✅ Cek browser permission untuk download
- ✅ Refresh dan coba lagi

### Penyesuaian Stok

**Problem**: Autocomplete produk tidak muncul
- ✅ Pastikan ada produk di database
- ✅ Cek koneksi internet
- ✅ Cek browser console untuk error

**Problem**: Stok menjadi negatif
- ✅ Validasi sudah mencegah ini
- ✅ Jika terjadi, manual fix di database

**Problem**: Perubahan stok tidak ter-update
- ✅ Reload page
- ✅ Check database connection
- ✅ Pastikan produk ID valid

---

## 📝 Changelog

### Version 1.0 (Initial Release)
- ✅ Log Aktivitas module created
- ✅ Penyesuaian Stok module created
- ✅ Offline mode support
- ✅ Export functionality (Excel, PDF, Print)
- ✅ Responsive design
- ✅ Full CRUD operations
- ✅ Role-based access control

---

## 🤝 Support

Untuk pertanyaan atau masalah, silakan hubungi:
- Dokumentasi: `/pos beras/DOKUMENTASI_MODUL_BARU.md`
- Database: Backup tersedia di `/pos beras/backup/`

