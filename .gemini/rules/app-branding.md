# Aturan Identitas & Nama Aplikasi POS

1. **DILARANG keras** menulis atau mengembalikan nama aplikasi, `<title>`, header struk fallback, atau default nama toko menjadi `"POS Toko Beras"` atau `"Toko Beras"` pada file PHP, HTML, JS, maupun migrasi baru.
2. Untuk nama aplikasi/platform di `<title>` atau UI, **wajib** gunakan `getAppBrandName()` dari `config/branding.php` (atau fallback `'Kasir POS'`).
3. Untuk nama toko/cabang aktif, **wajib** gunakan `pengaturan.nama_toko` atau `stores.store_name` dari konteks tenant/store yang sedang aktif.
4. Setiap kali membuat halaman atau melakukan revisi modul baru, pastikan `<title>` memakai `getAppBrandName()` atau nama toko aktif, bukan template lama.
