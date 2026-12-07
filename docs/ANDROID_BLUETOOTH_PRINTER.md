# POS Universal Bluetooth Printer — Panduan Arsitektur, Instalasi, Build APK, dan Penggunaan

Dokumen ini menjelaskan implementasi fitur **Universal Android Bluetooth Printer** untuk aplikasi POS (`d:\laragon\www\pos`) agar pelanggan dapat mencetak struk ESC/POS secara otomatis maupun cetak ulang melalui browser **Chrome / Firefox Android** dan **Desktop** ke berbagai merek printer thermal Bluetooth tanpa bergantung pada satu merek.

---

## 1. Ringkasan Arsitektur

```
[Chrome / Firefox Android / Desktop]
        │ (HTTPS / HTTP API + terminal_key + device_uid)
        ▼
[POS PHP Backend]
  ├── helpers/receipt_formatter.php   (format struk & ESC/POS tunggal)
  ├── api/print-jobs.php              (antrean print_jobs, status, retry, deduplikasi)
  └── api/android-printer.php         (pairing 1x, Bearer token SHA-256, lease lock, ack)
        │ (HTTPS Polling + Atomic Lease Lock 45 detik)
        ▼
[Android App: POS Universal Bluetooth Printer (Kotlin)]
  ├── PrintForegroundService          (polling + notifikasi persisten)
  ├── PairingManager + PosApiClient   (EncryptedSharedPreferences, Bearer token)
  ├── BluetoothDeviceScanner        (Classic SPP + BLE scan, filter kandidat printer)
  ├── BluetoothConnectionManager      (RFCOMM SPP 00001101 + Insecure fallback + BLE GATT)
  └── EscPosPrinterService            (chunking, encoding ID, cutter/feed, status uncertain)
        │ (RFCOMM SPP / BLE GATT)
        ▼
[Printer Thermal Bluetooth 58mm / 80mm]
```

**Keunggulan Arsitektur:**
- **Bebas Masalah Mixed-Content & Akses Browser Bluetooth:** Browser Chrome/Firefox Android tidak perlu memanggil `http://127.0.0.1` saat POS diakses via HTTPS online (`https://kasirposkita.my.id`), maupun memanggil Web Bluetooth yang belum didukung Firefox Android.
- **Berfungsi di POS Lokal & Hosting Online:** Cocok untuk Laragon lokal (`http://IP-PC-POS/pos`), Wi-Fi toko lokal, maupun hosting online HTTPS.
- **Multi-HP / Multi-Kasir Terisolasi:** Setiap browser menyimpan `terminal_key` & terikat ke `device_uid` HP masing-masing di tabel `android_printer_devices`. HP Kasir A dan HP Kasir B tidak saling menimpa printer.
- **Anti Cetak Ganda & Aman Putus Koneksi:** Menggunakan lease token (`45` detik), transaksi `SELECT ... FOR UPDATE`, serta status **`uncertain`** bila koneksi Bluetooth terputus di tengah pengiriman byte (tidak otomatis mengulang cetak tanpa konfirmasi manual kasir).

---

## 2. Membuka Project Android di Android Studio

1. Buka **Android Studio** (versi **Ladybug / Meerkat** atau lebih baru dengan JDK 17).
2. Pilih **File → Open...**
3. Arahkan ke folder:
   `d:\laragon\www\pos\android\pos-bluetooth-printer`
4. Tunggu proses **Gradle Sync** hingga selesai mengunduh dependensi (`androidx`, `okhttp`, `gson`, `security-crypto`, `zxing-android-embedded`).

### Struktur Paket Kotlin
Lokasi: `android/pos-bluetooth-printer/app/src/main/java/com/pos/bluetoothprinter/`

| Komponen | Lokasi | Fungsi |
|---|---|---|
| `BluetoothManager` | `bluetooth/BluetoothManager.kt` | Cek status adaptor Bluetooth, bonded devices, nama HP |
| `BluetoothDeviceScanner` | `bluetooth/BluetoothDeviceScanner.kt` | Scan Classic + BLE, klasifikasi kandidat printer vs non-printer |
| `BluetoothConnectionManager` | `bluetooth/BluetoothConnectionManager.kt` | Koneksi Classic RFCOMM SPP (Secure + Insecure) & BLE GATT + MTU chunking |
| `EscPosPrinterService` | `printer/EscPosPrinterService.kt` | Kirim byte ESC/POS dari server + penyesuaian cutter/feed + cetak uji lokal |
| `PrinterProfileManager` | `printer/PrinterProfileManager.kt` | Profil Generic SPP 58/80mm, Generic BLE, & Profil Kustom |
| `PrintJobManager` | `printjob/PrintJobManager.kt` | Claim job, auto-reconnect printer terakhir, ack `success`/`failed`/`uncertain` |
| `PosApiClient` | `network/PosApiClient.kt` | Klien HTTP/HTTPS ke `api/android-printer.php` dengan Bearer Token |
| `PairingManager` | `pairing/PairingManager.kt` | Pairing kode 1x / QR + simpan token terenkripsi (`EncryptedSharedPreferences`) |
| `PrintForegroundService` | `service/PrintForegroundService.kt` | Polling latar belakang + notifikasi persisten + Start/Stop |
| `MainActivity` | `ui/MainActivity.kt` | Halaman utama Android (status, scan, hubungkan, cetak uji, riwayat) |
| `PrinterSettingsActivity` | `ui/PrinterSettingsActivity.kt` | Pairing POS, scan QR, profil printer, kertas, encoding, optimasi baterai |
| `PermissionHelper` | `util/PermissionHelper.kt` | Penanganan izin Android 12+ (`BLUETOOTH_SCAN`/`CONNECT`) & Android <=11 |

---

## 3. Cara Build APK (Debug & Release)

### A. Build APK Debug (Sudah Berhasil Dibangun)
File APK debug siap pasang sudah berhasil di-compile menggunakan **Gradle 8.9** + **JBR JDK 21** + **Android SDK Platform 36 & Build-Tools 34**:
- **Lokasi file APK:** `d:\laragon\www\pos\android\pos-bluetooth-printer\app\build\outputs\apk\debug\app-debug.apk`

Untuk membangun ulang APK Debug di Android Studio:
1. Klik menu **Build → Build Bundle(s) / APK(s) → Build APK(s)**.
2. Lokasi output:
   `android/pos-bluetooth-printer/app/build/outputs/apk/debug/app-debug.apk`

Atau lewat PowerShell / Terminal (hemat memori untuk laptop RAM 4 GB):
```powershell
$env:JAVA_HOME = "C:\Users\MARDIAN\.jdks\jbr-21.0.11"
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
cd d:\laragon\www\pos\android\pos-bluetooth-printer
& "$env:USERPROFILE\.gradle\wrapper\dists\gradle-8.9-bin\90cnw93cvbtalezasaz0blq0a\gradle-8.9\bin\gradle.bat" assembleDebug --no-daemon
```

### B. Build APK Release (Siap Distribusi ke Pelanggan)
1. Buat keystore penandatanganan di Android Studio (**Build → Generate Signed Bundle / APK → APK → Create new...**), simpan file `.jks` dengan aman (jangan di-commit ke Git).
2. Pilih varian `release`, masukkan alias & password keystore, lalu klik **Create**.
3. Lokasi output:
   `android/pos-bluetooth-printer/app/build/outputs/apk/release/app-release.apk`

---

## 4. Cara Memasang APK di HP Pelanggan

1. Salin `app-debug.apk` (untuk uji coba) atau `app-release.apk` ke HP Android melalui kabel USB / WhatsApp / Google Drive.
2. Buka file `.apk` di File Manager HP.
3. Jika diminta, aktifkan izin **Izinkan dari sumber ini / Install unknown apps** untuk File Manager.
4. Tekan **Pasang / Install** lalu buka aplikasi **POS Universal Bluetooth Printer**.
5. Saat pertama kali dipakai:
   - Izinkan akses **Perangkat Terdekat (Bluetooth Scan & Connect)** (Android 12+) atau **Bluetooth & Lokasi** (Android 11 ke bawah).
   - Izinkan **Notifikasi** (Android 13+) agar status layanan cetak latar belakang terlihat.

---

## 5. Cara Pairing Printer Bluetooth

1. Nyalakan printer thermal Bluetooth dan pastikan lampu indikator Bluetooth berkedip / siap menerima koneksi.
2. Buka aplikasi **POS Universal Bluetooth Printer** di HP Android.
3. Jika Bluetooth HP mati, tekan tombol **Nyalakan Bluetooth** pada banner peringatan.
4. Tekan **Cari Printer**:
   - Aplikasi memindai perangkat **Bluetooth Classic** dan **BLE** sekaligus.
   - Perangkat printer (seperti `RPP02N`, `MPT-II`, `XPrinter`, `ZJ-5809`, `EPPOS`, `Kassen`, `Iware`, `Bixolon`, `Epson`, `Sunmi`) ditandai sebagai **Kandidat Printer**.
   - Perangkat non-printer (earphone/HP/jam) ditandai **Belum Terverifikasi**.
5. Tekan tombol **Pair & Pilih** atau **Hubungkan** pada printer target.
   - Jika diminta PIN Bluetooth di sistem Android (umumnya `0000` atau `1234`), masukkan lalu konfirmasi.
6. Setelah status berubah menjadi **Status: Terhubung**, tekan tombol **Cetak Uji** untuk memastikan struk uji tercetak rapi.
7. Buka **Pengaturan** di aplikasi Android untuk menyesuaikan:
   - **Lebar Kertas:** `58 mm` atau `80 mm`
   - **Auto-Cutter:** aktifkan HANYA jika printer fisik memiliki pemotong kertas otomatis
   - **Encoding:** `ASCII_ID` (direkomendasikan agar teks Rupiah & karakter Indonesia aman di semua merek) atau `CP858`/`CP437`.

---

## 6. Cara Menghubungkan Android ke POS

1. Login ke aplikasi **POS** lewat Chrome / Firefox Android (atau PC Desktop).
2. Buka **Pengaturan → Pengaturan Aplikasi → Pengaturan Printer**.
3. Pada **Strategi Cetak Struk (Desktop & Android)** pilih:
   **`2. Android Bluetooth Printer (Universal ESC/POS)`** lalu klik **Simpan Setup Printer**.
4. Pada panel **Android Bluetooth Printer**, klik tombol **Hubungkan Android**.
5. Layar POS menampilkan **QR Code** dan **Kode Pairing 8 Karakter** (berlaku 10 menit, sekali pakai, tanpa menyimpan password POS di HP).
6. Di aplikasi Android: buka **Pengaturan → Scan QR POS** (atau ketik **Alamat Server POS** & **Kode Pairing** manual) lalu tekan **Hubungkan**.
7. Kembali ke halaman utama aplikasi Android dan tekan **Mulai Layanan** agar notifikasi *"Layanan Cetak POS Aktif"* muncul.
8. Kembali ke Chrome/Firefox POS, pilih HP tersebut pada dropdown **Perangkat HP Android untuk Browser Ini** jika terdapat beberapa HP kasir, lalu klik **Tes Koneksi** atau **Cetak Struk Uji**.

---

## 7. Mengatasi Printer Tidak Kompatibel

Jika printer gagal dihubungkan atau hasil cetak rusak:
1. **Pesan "Perangkat BLE tidak memiliki GATT characteristic...":** Printer menggunakan profil BLE proprietary non-standar atau sebenarnya bekerja via Bluetooth Classic SPP. Lakukan pairing lewat **Pengaturan Bluetooth Android** terlebih dahulu, lalu pilih ulang di aplikasi sebagai **Generic ESC/POS Bluetooth Classic (SPP)**.
2. **Pesan "Gagal menghubungkan Classic SPP":** Matikan printer 5 detik lalu nyalakan ulang, pastikan printer tidak sedang terhubung ke HP lain (banyak printer thermal hanya mendukung 1 koneksi SPP aktif sekaligus).
3. **Kertas bergeser / huruf terpotong / garis putus:** Sesuaikan lebar kertas (`58 mm` / `80 mm`) dan kurangi **Ukuran potongan data (Chunk Size)** misalnya ke `120` bytes (Classic) atau `20` bytes (BLE).
4. **Struk terpotong di tengah atau tidak maju cukup jauh:** Matikan toggle **Auto-Cutter** jika printer Anda sobek manual, lalu naikkan jumlah **Feed lines** menjadi `4` atau `5`.
5. **Layanan berhenti saat browser POS dibuka:** Buka **Pengaturan Aplikasi Android → Atur Penghemat Baterai Android** lalu pilih *Tidak dibatasi / Unrestricted*.

---

## 8. Daftar Protokol & Status Pengujian

| Protokol / Komponen | Dukungan Implementasi | Status Verifikasi |
|---|---|---|
| **Bluetooth Classic SPP (`00001101-...`, Secure & Insecure RFCOMM)** | Terimplementasi di `BluetoothConnectionManager.kt` | **Ter-compile ke `app-debug.apk`**; belum diuji di printer fisik |
| **Bluetooth Low Energy (BLE GATT dynamic writable characteristic + MTU)** | Terimplementasi di `BluetoothConnectionManager.kt` | **Ter-compile ke `app-debug.apk`**; belum diuji di printer fisik |
| **Backend Pairing, Token SHA-256, Lease Lock, ESC/POS 58/80mm** | Terimplementasi di `api/android-printer.php`, `api/print-jobs.php` | **Lulus tes PHP CLI & MySQL lokal** (`php -l`, schema, ESC/POS, resolve device) |
| **Browser Chrome/Firefox Android JS Client & QR SVG Offline** | Terimplementasi di `android-bluetooth-client.js`, `print-service-client.js` | **Lulus `node -c` & Node VM test**; UI browser & print end-to-end siap diuji dengan `app-debug.apk` |
| **Cetak Windows USB, LAN/Wi-Fi, Manual Browser, Retur, Laporan** | Dipertahankan utuh | Kode tidak diubah/dirusak (`php -l` lulus); regresi fisik perlu dicek bersama |

> **Penting:** Aplikasi tidak mengklaim kompatibilitas pada merek printer tertentu sebelum diuji langsung dengan perangkat keras fisik pelanggan.

---

## 9. Memperbarui Aplikasi Android

1. Naikkan `versionCode` dan `versionName` di `android/pos-bluetooth-printer/app/build.gradle.kts`.
2. Build ulang APK Release menggunakan keystore yang **sama**.
3. Pasang APK terbaru di HP pelanggan (data pairing terenkripsi & profil printer akan tetap tersimpan selama ditandatangani dengan keystore yang sama).
