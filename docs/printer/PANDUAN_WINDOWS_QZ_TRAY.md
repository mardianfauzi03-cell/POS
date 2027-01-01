# Panduan Instalasi & Konfigurasi Windows Bluetooth Printer & QZ Tray pada POS

Panduan ini menjelaskan cara mengaktifkan **Auto-Print (Silent Print tanpa dialog browser)** di **Google Chrome** maupun **Mozilla Firefox** pada laptop/PC **Windows** untuk printer **Bluetooth**, **USB**, **LAN/Wi-Fi**, maupun **Printer Windows lainnya**.

---

## 1. Memasangkan Printer Bluetooth di Windows

1. Nyalakan printer thermal Bluetooth Anda (58 mm atau 80 mm).
2. Di Windows, buka **Settings → Bluetooth & devices → Add device → Bluetooth**.
3. Pilih nama printer Anda (contoh: `RPP02N`, `Xprinter`, `POS-58`, `EPPOS`, `Kassen`, dll) dan masukkan PIN jika diminta (umumnya `0000` atau `1234`).
4. Jika printer membutuhkan driver Windows (atau muncul di *Unspecified* tanpa antrean printer):
   - Instal driver thermal printer dari vendor/CD/website resmi (atau driver Generic / Text Only jika menggunakan mode **ESC/POS RAW**).
   - Pastikan printer muncul di **Control Panel → Devices and Printers** / **Settings → Printers & scanners**.

---

## 2. Instalasi QZ Tray di Windows

1. Unduh installer **QZ Tray** resmi untuk Windows dari [https://qz.io/download/](https://qz.io/download/).
2. Jalankan installer hingga selesai (pastikan Java/runtime bawaan dari installer ikut terpasang).
3. Buka **QZ Tray** dari Start Menu.
4. Pastikan ikon **QZ Tray** muncul di **Windows System Tray** (pojok kanan bawah taskbar dekat jam).

---

## 3. Mengaktifkan Auto-Start QZ Tray Saat Windows Menyala

Agar QZ Tray otomatis aktif setiap kali laptop dinyalakan (tanpa perlu membuka manual setiap hari):

1. Klik kanan ikon **QZ Tray** di **System Tray** (pojok kanan bawah).
2. Centang menu **Automatically Start** (atau **Start on Login**).
3. *Alternatif (jika opsi tray tidak tersedia):*
   - Tekan `Win + R`, ketik `shell:startup`, lalu tekan **Enter**.
   - Salin shortcut **QZ Tray** dari Start Menu ke dalam folder **Startup** tersebut.

---

## 4. Memilih Printer & Tes Cetak di Aplikasi POS

1. Login ke POS melalui **Chrome** atau **Firefox** di laptop Windows.
2. Buka menu **Pengaturan → Pengaturan Aplikasi → Pengaturan Printer → Setup Printer**.
3. Pada bagian **Windows Print Agent / QZ Tray**:
   - Pastikan status menunjukkan **QZ Tray Aktif** dan jumlah printer Windows terdeteksi.
   - Jika baru saja menyalakan QZ Tray atau printer, klik **Refresh Printer** atau **Hubungkan Ulang**.
   - Pilih **Printer Struk Penjualan** (serta opsional **Struk Pembelian**, **Laporan/Dokumen**, dan **Printer Alternatif**).
   - Pilih **Ukuran Kertas** (`58 mm`, `65 mm`, atau `80 mm`).
   - Pilih **Metode Cetak**:
     - **ESC/POS RAW (Direkomendasikan):** Untuk printer thermal Bluetooth/USB/LAN yang mendukung perintah ESC/POS (mendukung auto-cut, karakter Rupiah, dan format struk cepat).
     - **Driver Windows:** Gunakan opsi ini jika printer Bluetooth/Windows Anda tidak mendukung ESC/POS RAW dan hanya bisa mencetak melalui driver Windows.
4. Klik **Simpan Pengaturan Terminal**, lalu klik **Tes Cetak QZ Tray**.
5. Pada pemakaian pertama di domain online, QZ Tray akan memunculkan pop-up konfirmasi kepercayaan sertifikat — centang **Remember this decision** lalu klik **Allow**.

---

## 5. Konfigurasi Sertifikat & Signing QZ Tray untuk Domain Online (Produksi)

Untuk menghindari pop-up peringatan setiap kali mencetak pada domain online (`https://domain-anda.my.id`), backend POS sudah menyediakan endpoint signing aman di `api/qz-sign.php` (private key **tidak pernah** dikirim ke browser):

1. Buat sepasang sertifikat publik (`.crt` / `.pem`) dan private key (`.pem`), atau gunakan sertifikat resmi QZ Tray.
2. Simpan file sertifikat dan private key **di luar folder publik web** (mis. `/home/user/qz-keys/`).
3. Tambahkan variabel berikut pada file `.env` server:
   ```env
   QZ_PUBLIC_CERT_PATH=/home/user/qz-keys/digital-certificate.txt
   QZ_PRIVATE_KEY_PATH=/home/user/qz-keys/private-key.pem
   # Opsional jika private key memakai passphrase:
   # QZ_PRIVATE_KEY_PASSPHRASE=rahasia_anda
   ```
4. Untuk pengembangan lokal di `http://localhost` atau `http://127.0.0.1`, `qz-tray-config.js` sudah mendukung koneksi lokal secara otomatis.
