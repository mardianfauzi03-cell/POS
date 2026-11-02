# Dependency Map - POS Project

Peta hubungan dan ketergantungan antar-komponen dalam aplikasi POS.

```mermaid
graph TD
    User([Pengguna / Kasir]) --> Login[auth/login.php]
    Login --> ProcLogin[auth/process_login.php]
    ProcLogin --> DB[(config/db.php)]
    
    User --> RootWrappers[Root Forwarders: sales.php, products.php, etc.]
    RootWrappers --> Modules[modules/]
    
    subgraph Modules
        ModSales[modules/sales/]
        ModProd[modules/products/]
        ModPurch[modules/purchases/]
        ModRec[modules/receivables/]
        ModExp[modules/expenses/]
        ModRep[modules/reports/]
        ModSmart[modules/smart_pricing/]
        ModRet[modules/retur/]
    end
    
    ModSales --> Helpers
    ModProd --> Helpers
    ModPurch --> Helpers
    ModSmart --> Helpers
    
    subgraph Helpers
        H_Price[helpers/pricing_engine.php]
        H_Point[helpers/point_helper.php]
        H_Menu[helpers/menu_access_helper.php]
        H_Csrf[helpers/csrf_helper.php]
        H_Log[helpers/log_helper.php]
        H_Print[helpers/printer_helper.php]
    end
    
    ModSales --> API_Print[api/simple-print.php / api/print-service.php]
    ModSales --> DB
    ModProd --> DB
    ModPurch --> DB
    Helpers --> DB
    
    subgraph Templates & Assets
        T_Sidebar[templates/sidebar.php]
        T_Vendor[templates/vendor_js.php]
        A_JS[assets/js/modules/]
        A_Vendor[assets/vendor/]
    end
    
    Modules --> T_Sidebar
    Modules --> T_Vendor
    T_Vendor --> H_Csrf
```

## Detail Ketergantungan Komponen
1. **Database Hub (`config/db.php`)**: Dipanggil oleh seluruh modul, API, helper, dan autentikasi. Menjadi titik sentral penyesuaian host/kredensial dan charset.
2. **Security & Session Helper (`helpers/menu_access_helper.php`, `helpers/csrf_helper.php`)**: Memastikan validasi hak akses per role (Admin, Kasir) dan verifikasi token anti-pemalsuan permintaan lintas situs.
3. **Pricing Engine (`helpers/pricing_engine.php`)**: Menghitung harga bertingkat untuk kasir berdasarkan kuantiti barang, satuan yang dipilih, dan kelompok diskon pelanggan.
4. **Loyalty System (`helpers/point_helper.php`)**: Menghitung dan menyimpan poin pelanggan secara otomatis setiap kali transaksi penjualan berhasil diselesaikan.
5. **Print Spooler Client (`assets/js/print-service-client.js`, `assets/js/kiosk-print.js`)**: Menghubungkan antarmuka kasir ke peranti pencetak struk via dialog peramban atau iframe otomatis (kiosk thermal).
