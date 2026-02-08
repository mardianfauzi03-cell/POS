# ✅ Database Migration - Log Aktivitas & Penyesuaian Stok Tables

## 🔧 Masalah yang Diperbaiki

### Error: `Unknown column 'la.deskripsi' in 'field list'`

**Penyebab**: Tabel `log_aktivitas` dan `penyesuaian_stok` belum dibuat di database

**Solusi**: Buat migration script untuk membuat tabel otomatis

---

## 📋 Tabel yang Dibuat

### 1. log_aktivitas

**Struktur**:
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

**Kolom**:
| Kolom | Tipe | Keterangan |
|-------|------|-----------|
| id | INT | Primary Key, Auto Increment |
| pengguna_id | INT | Foreign Key ke tabel pengguna |
| deskripsi | VARCHAR(255) | Deskripsi aktivitas (Tambah, Hapus, Edit, dsb) |
| tabel | VARCHAR(100) | Nama tabel yang di-update |
| tabel_id | INT | ID record di tabel tersebut |
| dibuat_pada | TIMESTAMP | Waktu aktivitas terjadi |

**Indexes**: pengguna_id, tabel, dibuat_pada

---

### 2. penyesuaian_stok

**Struktur**:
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

**Kolom**:
| Kolom | Tipe | Keterangan |
|-------|------|-----------|
| id | INT | Primary Key, Auto Increment |
| produk_id | INT | Foreign Key ke tabel produk |
| jumlah | INT | Jumlah penyesuaian |
| tipe_penyesuaian | ENUM | 'tambah' atau 'kurang' |
| keterangan | TEXT | Alasan penyesuaian |
| pengguna_id | INT | Foreign Key ke tabel pengguna |
| tanggal_penyesuaian | TIMESTAMP | Waktu penyesuaian |

**Indexes**: produk_id, tanggal_penyesuaian, pengguna_id

---

## 🚀 Cara Menggunakan Migration Script

### Otomatis (Recommended)
Akses URL ini di browser:
```
http://localhost/pos%20beras/migrate_tables.php
```

Script akan:
- ✅ Cek apakah tabel sudah ada
- ✅ Jika belum ada, buat tabel otomatis
- ✅ Tampilkan status di layar

### Manual
Jika ingin buat tabel manual, copy-paste SQL di atas ke MySQL client.

---

## ✅ Verifikasi

Setelah migration, cek apakah tabel sudah ada:

```sql
SHOW TABLES LIKE 'log_aktivitas';
SHOW TABLES LIKE 'penyesuaian_stok';

DESCRIBE log_aktivitas;
DESCRIBE penyesuaian_stok;
```

---

## 📝 Activity Logging

Tabel `log_aktivitas` akan otomatis mencatat:
- ✅ Siapa yang melakukan aksi (pengguna_id)
- ✅ Apa aksi yang dilakukan (deskripsi)
- ✅ Di mana aksi dilakukan (tabel, tabel_id)
- ✅ Kapan aksi dilakukan (dibuat_pada)

### Contoh Log Entry
```
pengguna_id: 1
deskripsi: "Tambah"
tabel: "produk"
tabel_id: 123
dibuat_pada: 2026-02-02 10:30:45
```

---

## 📊 Migration Script Details

File: `migrate_tables.php`

**Fitur**:
- ✅ Cek keberadaan tabel
- ✅ Buat tabel jika belum ada
- ✅ Tampilkan struktur tabel
- ✅ Error handling yang baik
- ✅ Output informatif

**Status Output**:
- ✅ Green check: Tabel sudah ada atau berhasil dibuat
- ❌ Red X: Error saat membuat tabel

---

## 🔐 Referential Integrity

### log_aktivitas
- Foreign Key `pengguna_id` → `pengguna.id`
- ON DELETE SET NULL (jika pengguna dihapus, log tidak ikut dihapus)

### penyesuaian_stok
- Foreign Key `produk_id` → `produk.id`
  - ON DELETE CASCADE (jika produk dihapus, penyesuaian ikut terhapus)
- Foreign Key `pengguna_id` → `pengguna.id`
  - ON DELETE SET NULL (jika pengguna dihapus, pengguna_id set NULL)

---

## 📈 Performance Considerations

### Indexes
Kedua tabel memiliki indexes pada kolom:
- Foreign Keys (untuk join performance)
- Tanggal (untuk filter dan sorting)
- Tabel/Produk (untuk lookup)

### Scalability
- ✅ Dapat menampung jutaan records
- ✅ Query dengan filter tetap cepat (thanks to indexes)
- ✅ ENUM untuk tipe_penyesuaian menghemat storage

---

## 🧹 Cleanup (Optional)

Jika ingin drop tabel:
```sql
DROP TABLE penyesuaian_stok;
DROP TABLE log_aktivitas;
```

Kemudian jalankan migration script lagi untuk membuat ulang.

---

## 🎯 Status

✅ **COMPLETED** - Tabel berhasil dibuat dan modul siap digunakan

**Next Steps**:
1. ✅ Tabel sudah dibuat
2. ✅ Modul Log Aktivitas siap digunakan
3. ✅ Modul Penyesuaian Stok siap digunakan
4. ⏳ Mulai gunakan modul dan catat aktivitas

---

## 📞 Troubleshooting

### Tabel masih tidak ada setelah migration?
- Cek koneksi database (pastikan MySQL running)
- Cek permission database user
- Lihat error message di `migrate_tables.php`

### Foreign Key constraint error?
- Pastikan tabel `pengguna` dan `produk` sudah ada
- Pastikan kolom references sesuai (id di tabel tersebut)

### Kolom tidak sesuai?
- Drop tabel dan jalankan migration ulang
- Atau tambah kolom dengan ALTER TABLE

---

## 📚 Related Files

- `migrate_tables.php` - Migration script
- `modules/log_aktivitas/log_aktivitas.php` - Log Aktivitas module
- `modules/penyesuaian_stok/penyesuaian_stok.php` - Stock Adjustment module
- `DOKUMENTASI_MODUL_BARU.md` - Full documentation

