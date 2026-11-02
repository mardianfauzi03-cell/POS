# 📱 Panduan Akses Mobile & PWA - POS Toko Beras

## Fitur yang Telah Diimplementasikan ✅

### 1. **Hamburger Menu untuk Mobile**
- ✅ Tombol hamburger (☰) di navbar untuk toggle sidebar
- ✅ Touch-friendly size (44px x 44px minimum)
- ✅ Responsive di semua ukuran layar
- ✅ Overlay untuk menutup sidebar dengan mudah

**File yang diupdate:**
- `assets/css/common.css` - CSS responsive
- `assets/js/common.js` - JavaScript toggle logic
- `modules/sales/sales.php`, `modules/products/products.php`, dll - Tambah hamburger button

---

### 2. **Progressive Web App (PWA)**
Aplikasi kini bisa dipasang sebagai aplikasi mobile!

#### Fitur PWA:
- 📱 **Installable**: Bisa ditambahkan ke homescreen
- 🔐 **Secure**: HTTPS required untuk production
- ⚡ **Fast**: Caching untuk loading lebih cepat
- 🌐 **Offline-ready**: Service worker untuk offline access

#### Cara Install PWA:

**Di Android (Chrome/Firefox):**
1. Buka https://`your-server`/pos%20beras/
2. Klik menu ⋮ (tiga titik) → "Install app"
3. atau lihat "Install" banner di bawah layar
4. Aplikasi akan muncul di homescreen

**Di iOS/iPadOS:**
1. Buka Safari
2. Kunjungi https://`your-server`/pos%20beras/
3. Tap "Share" (kotak dengan panah)
4. Pilih "Add to Home Screen"
5. Konfirmasi dengan "Add"

**Di Desktop:**
1. Buka Chrome/Edge di desktop
2. Kunjungi https://`your-server`/pos%20beras/
3. Lihat ikon instalasi (+) di address bar
4. Klik dan confirm

---

### 3. **Offline Mode**
Aplikasi bisa tetap diakses saat offline!

#### Apa yang tersimpan offline:
- ✅ Assets statis (CSS, JavaScript, gambar)
- ✅ Halaman yang pernah dibuka
- ✅ Struktur layout & menu

#### Yang memerlukan koneksi online:
- ❌ Data real-time dari database
- ❌ Simpan transaksi baru
- ❌ Update produk/stock

#### Cara kerja:
1. **Saat online**: Semua data diambil dari server + di-cache
2. **Saat offline**: Aplikasi load dari cache lokal
3. **Kembali online**: Otomatis refresh & sync data
4. **Notifikasi**: Muncul notifikasi saat status online/offline berubah

#### Halaman Offline:
Saat offline & mencoba akses halaman baru, user akan lihat:
- Status offline
- Informasi helpful
- Auto-refresh setiap 3 detik ketika kembali online

**File:** `offline.html`

---

### 4. **Mobile Responsiveness Improvements**

#### Dropdown Menu (Mobile):
- Lebih besar untuk touch
- Auto-scroll jika terlalu panjang
- Tutup overlay untuk UX lebih baik

#### Button & Form:
- Minimum 44px x 44px untuk touch targets
- Padding optimal di mobile
- Font size readable

#### Navbar:
- Hamburger button di mobile
- Konten adaptif untuk layar kecil
- Info user tetap terlihat

---

## File Baru yang Dibuat

### PWA Files:
```
manifest.json                      - PWA manifest dengan icon & metadata
assets/js/service-worker.js        - Service worker untuk caching
offline.html                       - Halaman offline
api/health-check.php              - Endpoint untuk check koneksi
```

### Updated Files:
```
assets/css/common.css             - CSS responsive hamburger & PWA
assets/js/common.js               - JS hamburger toggle (sudah ada)
app/root-php/index.php            - Tambah PWA meta tags & service worker
modules/sales/sales.php           - Tambah hamburger button
modules/products/products.php     - Tambah hamburger button
modules/settings/settings.php     - Tambah hamburger button
modules/users/users.php           - Tambah hamburger button
```

---

## Testing Checklist

### ✅ Mobile Responsiveness
- [ ] Test di browser mobile (Chrome/Safari)
- [ ] Hamburger button muncul di width < 768px
- [ ] Sidebar toggle berfungsi
- [ ] Overlay tutup sidebar dengan klik
- [ ] Layout tidak overflow di layar kecil

### ✅ PWA Installation
- [ ] Lihat prompt install di browser
- [ ] Bisa install sebagai app
- [ ] App muncul di homescreen
- [ ] Icon muncul di app launcher

### ✅ Offline Mode
- [ ] Restart browser dengan offline
- [ ] Halaman yang pernah diload masih bsa diakses
- [ ] Lihat halaman offline untuk halaman baru
- [ ] Notifikasi muncul saat offline/online
- [ ] Auto-refresh ketika online kembali

### ✅ Performance
- [ ] Halaman load lebih cepat di kali ke-2+ (dari cache)
- [ ] Service worker registered (lihat di DevTools → Application)
- [ ] Cache storage terlihat (DevTools → Storage → Cache Storage)

---

## Developer Info

### Service Worker Features:
1. **Cache Strategy**: Network-first with cache fallback
2. **Auto-caching**: Response yang berhasil di-cache otomatis
3. **Offline Fallback**: Redirect ke offline.html jika perlu
4. **Clean Up**: Old caches dihapus saat update
5. **File Harus HTTP/HTTPS**: Service worker require secure context

### Manifest JSON:
- Nama app: "POS Toko Beras"
- Theme color: #667eea (ungu)
- Display mode: `standalone` (fullscreen seperti app native)
- Icons: SVG embedded (untuk semua ukuran)
- Shortcuts: Quick links ke Penjualan & Laporan

### Important Notes:
- ⚠️ Service worker perlu **HTTPS** di production
- ⚠️ Cache bisa stale, user bisa clear manually
- ⚠️ Offline features terbatas (read-only mostly)
- ⚠️ Update app by clearing cache atau update manifest version

---

## Troubleshooting

### Hamburger button tidak muncul di mobile?
- Cek CSS media query di `common.css`
- Pastikan viewport meta tag ada
- Clear browser cache

### Service worker tidak register?
- Perlu HTTPS (development bisa localhost)
- Cek browser console untuk error
- Pastikan file `service-worker.js` accessible

### Offline page tidak muncul?
- Cek `offline.html` path di service worker
- Pastikan offline.html ada di root
- Cek network tab di DevTools

### Data tidak sync saat online kembali?
- Offline mode adalah read-only untuk sekarang
- User harus manual refresh atau navigate
- Future improvement: tambah background sync

---

## Next Steps / Future Improvements

### Phase 2:
- [ ] Background Sync - queue pending transactions offline
- [ ] Local Storage - simpan transaksi saat offline
- [ ] Sync data saat online kembali
- [ ] Encryption untuk data lokal

### Phase 3:
- [ ] Update indicator untuk cache outdated
- [ ] Manual sync button
- [ ] Offline transaction history
- [ ] Better offline UX

---

## Support Files Reference

- `manifest.json` - PWA metadata
- `offline.html` - Offline fallback page
- `assets/js/service-worker.js` - Caching & offline logic
- `api/health-check.php` - Connection status check
- `assets/css/common.css` - Responsive CSS

---

**Last Updated:** March 20, 2026
**Version:** 1.0 PWA Beta
