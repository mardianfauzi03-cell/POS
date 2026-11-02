# Panduan Stok Opname

## Pengenalan Stok Opname

Stok Opname adalah proses verifikasi dan pencatatan stok fisik produk secara berkala. Sistem Stok Opname di POS Toko Beras memungkinkan Anda untuk:

- **Membuat sesi opname** dengan berbagai produk
- **Menginput stok fisik** hasil pencatatan langsung
- **Otomatis menghitung selisih** stok (selisih = stok fisik - stok sistem)
- **Menyetujui dan menerapkan** penyesuaian stok secara batch
- **Melacak history** penyesuaian dari setiap opname

## Alur Kerja Stok Opname

```
1. BUAT OPNAME
   ↓
2. PILIH PRODUK & TANGGAL
   ↓
3. INPUT STOK FISIK
   ↓
4. REVIEW & EDIT (kalau perlu)
   ↓
5. SETUJUI & TERAPKAN
   ↓
6. STOK OTOMATIS TERUPDATE
```

## Langkah-Langkah Penggunaan

### 1. Membuat Stok Opname Baru

1. Buka menu **Penyesuaian Stok** → **Stok Opname**
2. Klik tombol **+ Buat Opname Baru** (hijau di atas kanan)
3. Isi form:
   - **Tanggal Opname**: Tanggal dan waktu pelaksanaan opname
   - **Keterangan**: Catatan atau deskripsi (contoh: "Opname bulanan Januari", "Opname fisik setelah inventori")
   - **Pilih Produk**: Cari dan pilih produk yang akan diopname

4. Anda dapat menambahkan beberapa produk:
   - Gunakan kolom pencarian untuk menemukan produk
   - Klik kotak checkbox di samping nama produk untuk memilih
   - Produk yang dipilih akan ditampilkan di bagian bawah

5. Klik **BUAT OPNAME** untuk membuat sesi opname baru

**Hasil**: Sistem akan membuat opname dengan status **Draft** dan nomor unik (contoh: OPN20250314143022)

### 2. Melengkapi Data Stok Fisik

1. Dari list Stok Opname, klik card opname dengan status **Draft**
2. Halaman detail akan menampilkan:
   - **Info Opname**: Nomor, tanggal, status, dan progress
   - **Tabel Produk**: List semua produk yang dipilih

3. Untuk setiap produk:
   - **Stok Sistem**: Stok yang tercatat di sistem (tidak bisa diedit)
   - **Stok Fisik**: INPUT NILAI di sini (hasil pencatatan langsung)
   - **Selisih**: Otomatis dihitung (Stok Fisik - Stok Sistem)
   - **Keterangan**: Opsional, catatan per produk

4. Saat Anda input **Stok Fisik**:
   - Kolom Selisih akan otomatis menampilkan perhitungan
   - **Selisih Positif** (+): Ada tambahan stok dari yang tercatat
   - **Selisih Negatif** (-): Ada kurang stok dari yang tercatat
   - **Selisih 0**: Stok sesuai

**Progress Tracking**:
- Jumlah produk yang sudah diisi ditampilkan di atas
- Tombol **Setujui & Terapkan** hanya bisa diklik jika SEMUA produk sudah diisi

### 3. Edit Opname (Status Draft Saja)

Jika Anda ingin mengubah data opname sebelum approval:

1. Di halaman detail opname, klik tombol **🖊️ Edit Opname** (kuning)
2. Pada halaman edit, Anda dapat:
   - Mengubah **Tanggal Opname**
   - Mengubah **Keterangan**
   - **Menambah produk** ke opname
   - **Menghapus produk** dari opname
3. Klik **Simpan Perubahan** untuk menyimpan
4. Kembali ke halaman detail untuk lanjut input stok fisik

**Catatan**: Setelah opname disetujui (status = Selesai), tidak bisa lagi diedit. Hanya opname dengan status **Draft** yang bisa diedit.

### 4. Menyetujui dan Menerapkan Opname

Setelah semua stok fisik sudah diinput:

1. Di halaman detail opname, pastikan semua produk sudah terisi
2. Klik tombol hijau **✓ Setujui & Terapkan** (besar di bawah tabel)
3. Sistem akan:
   - Mengubah status opname menjadi **Selesai**
   - **Otomatis update stok produk** di sistem
     - Jika selisih positif → stok ditambah
     - Jika selisih negatif → stok dikurang
   - Mencatat history penyesuaian di tabel `stok_opname_penyesuaian`

4. Setelah approval, halaman akan menampilkan status **Selesai** dan Anda tidak bisa lagi mengedit atau menginput

### 5. Menghapus Opname (Status Draft Saja)

Jika ingin membatalkan opname yang masih draft:

1. Di halaman detail opname draft, klik tombol merah **🗑️ Hapus Opname** di bawah
2. Konfirmasi delete
3. Opname akan dihapus beserta semua detail produknya

**Catatan**: Tidak bisa menghapus opname yang sudah selesai (status Selesai, Proses, atau Dibatalkan)

## Melihat Daftar Opname

Di halaman utama Stok Opname dapat Anda:

- **Filter berdasarkan**:
  - Status (Draft, Proses, Selesai, Dibatalkan)
  - Tanggal range (Dari - Sampai)

- **Informasi di card**:
  - Nomor opname
  - Tanggal opname
  - Status (dengan warna badge)
  - Jumlah produk dalam opname
  - Jumlah produk dengan selisih
  - Nama pembuat opname
  - Catatan/keterangan singkat

- **Aksi**:
  - Klik card untuk masuk ke detail/input
  - Jika draft, tambahan tombol Edit dan Delete di halaman detail

## Statistik Opname

Halaman utama Stok Opname menampilkan 4 statistik:

1. **Total Opname**: Jumlah seluruh opname (semua status)
2. **Draft**: Opname yang belum disetujui
3. **Dalam Proses**: Opname yang sedang diproses
4. **Selesai**: Opname yang sudah disetujui dan stok terupdate

## Tabel Database (Teknis)

Fitur Stok Opname menggunakan 3 tabel:

### `stok_opname` (Header)
Menyimpan informasi sesi opname:
- `id`: Primary key
- `nomor_opname`: Nomor unik opname (OPN + timestamp)
- `tanggal_opname`: Tanggal/waktu opname dilaksanakan
- `status`: draft | proses | selesai | dibatalkan
- `keterangan`: Catatan opname
- `dibuat_oleh`: ID pengguna pembuat (FK → pengguna.id)
- `disetujui_oleh`: ID pengguna yang approve (FK → pengguna.id)
- `tanggal_dibuat`: Timestamp pembuatan
- `tanggal_disetujui`: Timestamp approval

### `stok_opname_detail` (Per Produk)
Menyimpan data per produk dalam opname:
- `id`: Primary key
- `opname_id`: FK → stok_opname.id
- `produk_id`: FK → produk.id
- `stok_sistem`: Stok dari produk saat pembuatan opname
- `stok_fisik`: Stok dari hasil pencatatan fisik (diisi manual)
- `selisih`: GENERATED ALWAYS (stok_fisik - stok_sistem) - otomatis
- `keterangan`: Catatan per produk

### `stok_opname_penyesuaian` (History)
Menyimpan history penyesuaian yang diterapkan:
- `id`: Primary key
- `opname_id`: FK → stok_opname.id
- `opname_detail_id`: FK → stok_opname_detail.id
- `produk_id`: FK → produk.id
- `jumlah_awal`: Stok sebelum penyesuaian
- `jumlah_akhir`: Stok setelah penyesuaian
- `selisih`: Jumlah perubahan
- `tipe`: tambah | kurang (tipe penyesuaian)
- `tanggal_penyesuaian`: Timestamp penyesuaian diterapkan

## API Endpoints

### Membuat Opname
**POST** `/modules/penyesuaian_stok/process_opname.php`
```json
{
  "action": "create",
  "tanggal_opname": "2025-03-14 14:30:00",
  "keterangan": "Opname bulanan",
  "produk_ids": [1, 2, 3]
}
```

### Update Opname (Edit)
**POST** `/modules/penyesuaian_stok/process_opname.php` (JSON body)
```json
{
  "action": "update",
  "opname_id": 5,
  "tanggal_opname": "2025-03-14 14:30:00",
  "keterangan": "Opname bulanan diubah"
}
```

### Simpan Stok Fisik
**POST** `/modules/penyesuaian_stok/process_opname.php`
```json
{
  "action": "save_detail",
  "opname_id": 5,
  "opname_detail_id": 1,
  "stok_fisik": 150,
  "keterangan": "Ada kerusakan"
}
```

### Setujui/Approve Opname
**POST** `/modules/penyesuaian_stok/process_opname.php`
```json
{
  "action": "approve",
  "opname_id": 5
}
```

### Hapus Opname
**POST** `/modules/penyesuaian_stok/process_opname.php`
```json
{
  "action": "delete",
  "id": 5
}
```

### Hapus Produk dari Opname
**POST** `/modules/penyesuaian_stok/process_opname.php` (JSON body)
```json
{
  "action": "remove_product",
  "opname_id": 5,
  "produk_id": 2
}
```

## Troubleshooting

### "Semua produk harus diisi terlebih dahulu"
**Solusi**: Pastikan Anda sudah mengisi kolom **Stok Fisik** untuk SEMUA produk dalam opname. Nilai 0 itu valid, tidak boleh kosong.

### "Hanya opname draft yang dapat diedit"
**Solusi**: Opname tidak bisa diedit setelah disetujui. Jika perlu perubahan, buat opname baru.

### Stok tidak berubah setelah approve
**Solusi**: Periksa di tabel `stok_opname_penyesuaian` apakah ada record untuk opname tersebut. Jika tidak ada, berarti semua produk punya selisih = 0 (stok sesuai).

### Nomor opname tidak unik
**Solusi**: Nomor dibuat otomatis dari timestamp (OPN + YYYYMMDDHHmmss). Jika ada duplikasi, berarti ada 2 opname dibuat di detik yang sama.

## Best Practices

1. **Lakukan opname secara berkala** (bulanan/triwulanan)
2. **Libatkan beberapa orang** dalam penghitungan fisik untuk akurasi
3. **Catat keterangan** jika ada ketidaksesuaian stok
4. **Tunggu semua data terinput** sebelum approval
5. **Simpan record** penyesuaian untuk audit trail
6. **Jangan hapus opname** yang sudah selesai untuk keperluan audit

