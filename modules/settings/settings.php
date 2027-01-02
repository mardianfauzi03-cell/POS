<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header('Location: ../../auth/login.php'); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'settings'
enforceMenuAccess($conn, 'settings');

// Include printer layout helper & migration
require_once __DIR__ . '/../../config/printers/transaction_layout.php';
require_once __DIR__ . '/../../app/root-php/migrate_add_printer_layout.php';
require_once __DIR__ . '/../../helpers/printer_helper.php';
require_once __DIR__ . '/../../helpers/point_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/layout_helper.php';
require_once __DIR__ . '/../../helpers/feature_migration_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ensureTaxBundlePrintSchema($conn);
$base_url = getAppBaseUrl();
$csrfTokenValue = getCsrfToken();

$canSettingsApp = canAccessAnyAppSettingsTab($conn);
$canStoreView = hasSettingsPermission($conn, 'settings_store_view') || hasSettingsPermission($conn, 'settings_store_edit');
$canStoreEdit = hasSettingsPermission($conn, 'settings_store_edit');
$canPrinterSetup = hasSettingsPermission($conn, 'settings_printer_view')
    || hasSettingsPermission($conn, 'settings_printer_connect')
    || hasSettingsPermission($conn, 'settings_printer_config')
    || hasSettingsPermission($conn, 'settings_printer_test')
    || hasSettingsPermission($conn, 'settings_printer_disconnect');
$canPrinterConnect = hasSettingsPermission($conn, 'settings_printer_connect');
$canPrinterConfig = hasSettingsPermission($conn, 'settings_printer_config');
$canPrinterTest = hasSettingsPermission($conn, 'settings_printer_test');
$canPrinterDisconnect = hasSettingsPermission($conn, 'settings_printer_disconnect');
$canPrinterLayout = hasSettingsPermission($conn, 'settings_printer_layout');
$canPrinterAny = $canPrinterSetup || $canPrinterLayout;
$canBackupExport = hasSettingsPermission($conn, 'settings_backup_export');
$canBackupRestore = hasSettingsPermission($conn, 'settings_backup_restore');
$canBackupAny = hasSettingsPermission($conn, 'settings_backup_view') || $canBackupExport || $canBackupRestore;
$canUserMgmt = hasSettingsPermission($conn, 'settings_user_management');
require_once __DIR__ . '/../../helpers/price_sync_helper.php';
$canPriceSync = isAdminPusat($conn);
require_once __DIR__ . '/../../helpers/offline_policy_helper.php';
$isAdminPusatOffline = isAdminPusat($conn);
$offlinePolicyData = offline_get_policy($conn, (int)getCurrentTenantId());

// Ensure point & feature settings schema exist and load values
ensurePointSchema($conn);
$pointSettings = getPointSettings($conn);
$taxSettings = getGlobalTaxSettings($conn, true);

// Fetch current store name for dynamic titles (scoped to active tenant & store)
require_once __DIR__ . '/../../helpers/store_helper.php';
$activeStoreSettings = getStoreSettings($conn);
$store_name = !empty($activeStoreSettings['nama_toko'])
    ? $activeStoreSettings['nama_toko']
    : (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - <?php echo htmlspecialchars($store_name); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <!-- Settings Module CSS (Modular Design) -->
    <link href="../../assets/css/modules/settings.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <div class="top-navbar-left">
                <a href="../../index.php" class="btn-mobile-back" onclick="if(window.history.length > 1 && document.referrer.indexOf(window.location.host) !== -1){ history.back(); return false; }" title="Kembali ke Dashboard">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h2 class="mb-0 text-truncate">Pengaturan</h2>
            </div>
            <div class="top-info d-flex align-items-center gap-2 flex-wrap">
                <?php if (isAdminPusat($conn)): ?>
                    <a href="stores.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-store me-1"></i> Cabang / Toko</a>
                    <a href="license.php" class="btn btn-outline-success btn-sm"><i class="fas fa-key me-1"></i> Lisensi</a>
                <?php endif; ?>
                <span class="d-none d-md-inline">Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>!</span>
            </div>
        </nav>

        <!-- Alert Messages -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="container mt-4">
                <div class="alert alert-<?php echo htmlspecialchars($_SESSION['alert']['type'] ?? 'info', ENT_QUOTES, 'UTF-8'); ?> alert-dismissible fade show" role="alert">
                    <i class="fas fa-<?php echo ($_SESSION['alert']['type'] ?? '') === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                    <?php echo htmlspecialchars($_SESSION['alert']['message'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

    <div class="container-fluid mt-2 mb-2 ps-3 pe-3 settings-main-container">
        <!-- Mobile Vertical Category Navigation (< 768px) -->
        <div id="mobileSettingsCategoryList" class="d-md-none mb-3">
            <div class="mobile-settings-group-label">Pengaturan Umum</div>
            <div class="mobile-settings-cat-list mb-3">
                <?php if (false): // Hidden: edit password sudah tersedia di menu Pengguna ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('keamanan', null, null, 'Keamanan &amp; Password')">
                    <span class="mobile-settings-cat-icon bg-primary-subtle text-primary"><i class="fas fa-lock"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Keamanan &amp; Password</strong>
                        <small>Ubah password akun kasir / admin</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('stok', null, null, 'Pengaturan Stok')">
                    <span class="mobile-settings-cat-icon bg-warning-subtle text-warning-emphasis"><i class="fas fa-boxes"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Pengaturan Stok</strong>
                        <small>Batas peringatan stok menipis</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('poin', null, null, 'Pengaturan Poin')">
                    <span class="mobile-settings-cat-icon bg-warning-subtle text-warning"><i class="fas fa-coins"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Pengaturan Poin Loyalitas</strong>
                        <small>Aturan poin member &amp; simulasi tukar</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('pajak', null, null, 'Pengaturan Pajak')">
                    <span class="mobile-settings-cat-icon bg-success-subtle text-success"><i class="fas fa-percent"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Pengaturan Pajak &amp; Kebijakan Stok</strong>
                        <small>PPN modal, PPN penjualan &amp; stok minus</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
            </div>

            <?php if ($canSettingsApp): ?>
            <div class="mobile-settings-group-label">Pengaturan Aplikasi &amp; Perangkat</div>
            <div class="mobile-settings-cat-list">
                <?php if ($canStoreView): ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'toko-tab', null, 'Pengaturan Toko')">
                    <span class="mobile-settings-cat-icon bg-info-subtle text-info-emphasis"><i class="fas fa-store"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Informasi &amp; Logo Toko</strong>
                        <small>Nama, alamat, logo, dan pembulatan</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <?php if ($canPrinterSetup): ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'printer-tab', 'printer-setup-tab', 'Setup Printer &amp; Bluetooth')">
                    <span class="mobile-settings-cat-icon bg-primary-subtle text-primary"><i class="fas fa-print"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Printer &amp; Android Bluetooth</strong>
                        <small>Strategi cetak, pairing HP, tes print</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <?php if ($canPrinterLayout): ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'printer-tab', 'printer-layout-tab', 'Layout Printer Struk')">
                    <span class="mobile-settings-cat-icon bg-secondary-subtle text-secondary"><i class="fas fa-ruler"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Layout &amp; Font Struk</strong>
                        <small>Lebar kertas, margin, ukuran font struk</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <?php if ($canBackupAny): ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'backup-tab', null, 'Backup &amp; Restore')">
                    <span class="mobile-settings-cat-icon bg-warning-subtle text-warning-emphasis"><i class="fas fa-database"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Backup &amp; Restore Database</strong>
                        <small>Unduh atau pulihkan data database</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <?php if ($canUserMgmt): ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'user-tab', null, 'Hak Akses Pengguna')">
                    <span class="mobile-settings-cat-icon bg-success-subtle text-success"><i class="fas fa-users"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Manajemen Hak Akses Pengguna</strong>
                        <small>Atur izin menu untuk kasir/staf</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <?php endif; ?>
                <?php if ($canPriceSync): ?>
                <a href="price_sync.php" class="mobile-settings-cat-item text-decoration-none">
                    <span class="mobile-settings-cat-icon bg-success-subtle text-success"><i class="fas fa-sync-alt"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Sinkronisasi Harga Antar Toko</strong>
                        <small>Sinkron harga manual &amp; otomatis antar cabang</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </a>
                <?php endif; ?>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('aplikasi', 'offline-tab', null, 'Transaksi Offline')">
                    <span class="mobile-settings-cat-icon bg-warning-subtle text-warning-emphasis"><i class="fas fa-wifi"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Transaksi Offline</strong>
                        <small><?php echo $isAdminPusatOffline ? 'Atur batas offline, TTL stok &amp; konflik' : 'Lihat status &amp; batas transaksi offline'; ?></small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
                <a href="offline_monitoring.php" class="mobile-settings-cat-item text-decoration-none">
                    <span class="mobile-settings-cat-icon bg-danger-subtle text-danger"><i class="fas fa-clipboard-list"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Monitoring Offline &amp; Konflik</strong>
                        <small>Riwayat sinkronisasi &amp; penyelesaian konflik stok</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </a>
                <button type="button" class="mobile-settings-cat-item" onclick="openMobileSettingCategory('keamanan', null, null, 'Pembaruan Aplikasi &amp; Sesi')">
                    <span class="mobile-settings-cat-icon bg-info-subtle text-info-emphasis"><i class="fas fa-cloud-download-alt"></i></span>
                    <span class="mobile-settings-cat-text">
                        <strong>Pembaruan Aplikasi &amp; Sesi</strong>
                        <small>Cek versi terbaru &amp; perbarui tanpa hapus cookies</small>
                    </span>
                    <i class="fas fa-chevron-right text-muted"></i>
                </button>
            </div>
            <?php endif; ?>
        </div>

        <div class="row">
            <div class="col-md-3 d-none d-md-block">
                <!-- Menu Pengaturan (Sidebar Kiri - Desktop/Tablet) -->
                <div class="list-group settings-primary-nav">
                    <button type="button" class="list-group-item list-group-item-action active" data-bs-toggle="list" onclick="showTab('keamanan', this)">
                        <i class="fas fa-sync-alt me-1"></i> Aplikasi &amp; Sesi
                    </button>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('stok', this)">
                        <i class="fas fa-boxes me-1"></i> Pengaturan Stok
                    </button>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('poin', this)">
                        <i class="fas fa-coins text-warning me-1"></i> Pengaturan Poin
                    </button>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('pajak', this)">
                        <i class="fas fa-percent text-success me-1"></i> Pengaturan Pajak
                    </button>
                    <?php if ($canSettingsApp): ?>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('aplikasi', this)">
                        <i class="fas fa-cog me-1"></i> Pengaturan Aplikasi
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-9" id="settingsContentCol">
                <!-- Mobile Back-to-Categories Bar -->
                <div id="mobileSettingsBackBar" class="d-md-none mobile-settings-back-bar mb-3" style="display:none;">
                    <button type="button" class="btn btn-light border mobile-settings-back-btn" onclick="backToMobileSettingsMenu()">
                        <i class="fas fa-arrow-left me-1"></i> Kategori
                    </button>
                    <span class="mobile-settings-active-title text-truncate" id="mobileSettingsActiveTitle">Pengaturan</span>
                </div>
                <!-- Konten Pengaturan -->
                
                <!-- Tab: Aplikasi & Sesi -->
                <div id="keamanan" class="settings-tab active">
                    <?php if (false): // Hidden: ubah password sudah tersedia di menu Pengguna ?>
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-lock"></i> Pengaturan Keamanan</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" action="process_settings.php">
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Password Lama</label>
                                    <input type="password" class="form-control" id="current_password" name="current_password" placeholder="Masukkan password lama" required>
                                </div>
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">Password Baru</label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Masukkan password baru (minimal 6 karakter)" required>
                                    <div class="form-text">Password minimal 6 karakter</div>
                                </div>
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Ulangi password baru" required>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Ubah Password
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Pembaruan Aplikasi POS (Tanpa Hapus Cookies / Data Offline) -->
                    <div class="card">
                        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="mb-0"><i class="fas fa-cloud-download-alt me-1"></i> Pembaruan Aplikasi POS</h5>
                            <span class="badge bg-light text-dark" id="posAppUpdateBadge">Aplikasi sudah terbaru</span>
                        </div>
                        <div class="card-body">
                            <?php $verInfo = function_exists('getPosAppVersionInfo') ? getPosAppVersionInfo() : ['app_version' => '2.5.0', 'build_id' => '-', 'release_date' => '-']; ?>
                            <div class="row g-2 small mb-3">
                                <div class="col-6 col-md-3"><strong>Versi Terpasang:</strong><br><span id="posInstalledVer"><?php echo htmlspecialchars($verInfo['app_version']); ?></span></div>
                                <div class="col-6 col-md-3"><strong>Build ID:</strong><br><span id="posInstalledBuild"><?php echo htmlspecialchars($verInfo['build_id']); ?></span></div>
                                <div class="col-6 col-md-3"><strong>Versi Server:</strong><br><span id="posServerVer"><?php echo htmlspecialchars($verInfo['app_version']); ?></span></div>
                                <div class="col-6 col-md-3"><strong>Tanggal Rilis:</strong><br><span id="posReleaseDate"><?php echo htmlspecialchars($verInfo['release_date']); ?></span></div>
                            </div>
                            <div id="posAppUpdateMsg" class="small text-muted mb-3">
                                Pembaruan hanya menyegarkan file aplikasi &amp; cache aset. Cookies, sesi login, pengaturan printer, dan antrean transaksi offline tetap aman.
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="btnPosCheckUpdate">
                                    <i class="fas fa-sync me-1"></i> Periksa Pembaruan
                                </button>
                                <button type="button" class="btn btn-success btn-sm fw-bold" id="btnPosApplyUpdate">
                                    <i class="fas fa-download me-1"></i> Perbarui Aplikasi Sekarang
                                </button>
                            </div>
                        </div>
                    </div>

                    <?php if (isAdminPusat($conn)): ?>
                    <?php $sessCfg = function_exists('pos_get_session_config') ? pos_get_session_config() : ['idle_timeout_minutes' => 480, 'absolute_timeout_hours' => 24]; ?>
                    <!-- Konfigurasi Session Timeout & Diagnostik PHP (Khusus Admin Pusat) -->
                    <div class="card mt-3">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0"><i class="fas fa-user-clock me-1"></i> Batas Waktu Sesi Login &amp; Diagnostik PHP</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold" for="sessIdleMinutes">Idle Timeout (Menit Tanpa Aktivitas)</label>
                                    <input type="number" class="form-control form-control-sm" id="sessIdleMinutes" min="15" max="1440" value="<?php echo (int)$sessCfg['idle_timeout_minutes']; ?>">
                                    <div class="form-text">Rekomendasi: 480 menit (8 jam). Peringatan muncul 2 menit sebelum logout.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold" for="sessAbsHours">Batas Maksimum Sesi Absolut (Jam)</label>
                                    <input type="number" class="form-control form-control-sm" id="sessAbsHours" min="0" max="168" value="<?php echo (int)$sessCfg['absolute_timeout_hours']; ?>">
                                    <div class="form-text">0 = nonaktif. Tidak diperpanjang oleh aktivitas pengguna.</div>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <button type="button" class="btn btn-primary btn-sm" id="btnSaveSessionConfig"><i class="fas fa-save me-1"></i> Simpan Batas Sesi</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnLoadSessionDiag"><i class="fas fa-stethoscope me-1"></i> Cek Diagnostik PHP Session</button>
                            </div>
                            <pre id="sessionDiagOutput" class="bg-light border rounded p-2 small mb-0" style="display:none;max-height:220px;overflow:auto;"></pre>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Tab: Pengaturan Stok -->
                <div id="stok" class="settings-tab" style="display: none;">
                    <div class="card">
                        <div class="card-header bg-warning text-dark">
                            <h5 class="mb-0"><i class="fas fa-boxes"></i> Pengaturan Stok</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" action="process_settings.php">
                                <div class="mb-3">
                                    <label for="low_stock_threshold" class="form-label">Batas Stok Rendah</label>
                                    <input type="number" min="1" class="form-control" id="low_stock_threshold" name="low_stock_threshold" value="<?php echo isset($_SESSION['low_stock_threshold']) ? intval($_SESSION['low_stock_threshold']) : 5; ?>" required>
                                    <div class="form-text">Tampilkan badge "Sisa: X" jika stok tersisa kurang atau sama dengan nilai ini.</div>
                                </div>
                                <button type="submit" class="btn btn-warning">
                                    <i class="fas fa-save"></i> Simpan Pengaturan Stok
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab: Pengaturan Poin (Loyalty Points) -->
                <div id="poin" class="settings-tab" style="display: none;">
                    <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                        <div class="card-header bg-gradient text-white d-flex align-items-center justify-content-between py-3" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
                            <h5 class="mb-0 fw-bold"><i class="fas fa-coins me-2"></i> Pengaturan Poin Loyalitas Pelanggan</h5>
                            <span class="badge bg-white text-dark fw-bold px-3 py-2 rounded-pill"><i class="fas fa-star text-warning me-1"></i> Reward System</span>
                        </div>
                        <div class="card-body p-4">
                            <form method="post" action="../../app/root-php/process_app_settings.php">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="save_point_settings" value="1">
                                
                                <div class="p-3 mb-4 rounded-3 border" style="background-color: #fefce8; border-color: #fef08a !important;">
                                    <div class="form-check form-switch fs-5 mb-0 d-flex align-items-center gap-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="poin_aktif" name="poin_aktif" value="1" <?php echo ($pointSettings['poin_aktif'] ? 'checked' : ''); ?> style="cursor: pointer;" onchange="hitungSimulasiPoin()">
                                        <label class="form-check-label fw-bold" for="poin_aktif" style="cursor: pointer; font-size: 1rem; color: #854d0e;">
                                            Aktifkan Sistem Poin Pelanggan
                                        </label>
                                    </div>
                                    <div class="small text-muted mt-2 ps-1">
                                        Jika diaktifkan, setiap transaksi kasir dengan nama pelanggan terdaftar akan otomatis menambahkan poin reward sesuai mekanisme di bawah.
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <label for="poin_kelipatan" class="form-label fw-bold text-dark">
                                                <i class="fas fa-money-bill-wave text-success me-1"></i> Kelipatan Transaksi Belanja (Rp)
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text fw-bold">Rp</span>
                                                <input type="number" min="100" step="100" class="form-control form-control-lg fw-bold" id="poin_kelipatan" name="poin_kelipatan" value="<?php echo htmlspecialchars($pointSettings['poin_kelipatan']); ?>" required oninput="hitungSimulasiPoin()">
                                            </div>
                                            <div class="form-text mt-2">
                                                Pelanggan memperoleh poin setiap kelipatan nominal belanja ini. Contoh: <strong>Rp 10.000</strong>.
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <label for="poin_didapat" class="form-label fw-bold text-dark">
                                                <i class="fas fa-gift text-primary me-1"></i> Poin Didapat per Kelipatan
                                            </label>
                                            <div class="input-group">
                                                <input type="number" min="1" step="1" class="form-control form-control-lg fw-bold" id="poin_didapat" name="poin_didapat" value="<?php echo htmlspecialchars($pointSettings['poin_didapat']); ?>" required oninput="hitungSimulasiPoin()">
                                                <span class="input-group-text fw-bold">Poin</span>
                                            </div>
                                            <div class="form-text mt-2">
                                                Berapa poin yang diterima untuk setiap kelipatan nominal di samping. Contoh: <strong>1 Poin</strong>.
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <label for="poin_min_transaksi" class="form-label fw-bold text-dark">
                                                <i class="fas fa-shopping-cart text-info me-1"></i> Minimal Transaksi Berhak Poin (Rp)
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text fw-bold">Rp</span>
                                                <input type="number" min="0" step="500" class="form-control form-control-lg fw-bold" id="poin_min_transaksi" name="poin_min_transaksi" value="<?php echo htmlspecialchars($pointSettings['poin_min_transaksi']); ?>" required oninput="hitungSimulasiPoin()">
                                            </div>
                                            <div class="form-text mt-2">
                                                Transaksi di bawah nominal ini tidak akan mendapatkan poin. Masukkan <strong>0</strong> jika tanpa syarat minimal belanja.
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <label for="poin_nilai_rupiah" class="form-label fw-bold text-dark">
                                                <i class="fas fa-tag text-danger me-1"></i> Nilai Tukar 1 Poin (Rp)
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text fw-bold">Rp</span>
                                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-lg fw-bold" id="poin_nilai_rupiah" name="poin_nilai_rupiah" value="<?php echo htmlspecialchars($pointSettings['poin_nilai_rupiah']); ?>" required oninput="hitungSimulasiPoin()">
                                            </div>
                                            <div class="form-text mt-2">
                                                Nilai rupiah jika poin ingin ditukar/dijadikan potongan belanja. Contoh: <strong>Rp 100 per 1 poin</strong>.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Box Simulasi / Contoh Perhitungan Interaktif -->
                                <div class="card mt-4 border-0" style="background: #f8fafc; border-radius: 10px; border-left: 4px solid #f59e0b !important;">
                                    <div class="card-body">
                                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-calculator text-warning me-1"></i> Simulasi Perhitungan Poin:</h6>
                                        <div class="row align-items-center g-2">
                                            <div class="col-md-5">
                                                <label class="small text-muted">Contoh Belanja Pelanggan:</label>
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text">Rp</span>
                                                    <input type="number" class="form-control fw-bold" id="simulasi_belanja" value="75000" oninput="hitungSimulasiPoin()">
                                                </div>
                                            </div>
                                            <div class="col-md-7">
                                                <div class="p-2 rounded bg-white border text-center shadow-sm">
                                                    <span class="small text-muted d-block">Poin yang Diterima:</span>
                                                    <span class="fs-5 fw-bold text-warning" id="simulasi_hasil_poin">7 Poin</span>
                                                    <span class="small text-muted ms-2">(Setara Rp <span id="simulasi_hasil_rupiah">700</span>)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 d-flex justify-content-end">
                                    <button type="submit" class="btn btn-warning btn-lg px-4 fw-bold text-dark shadow-sm">
                                        <i class="fas fa-save me-1"></i> Simpan Pengaturan Poin
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab: Pengaturan Pajak -->
                <div id="pajak" class="settings-tab" style="display: none;">
                    <div class="card">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="fas fa-percent me-1"></i> Pengaturan Pajak Pembelian &amp; Pajak Penjualan</h5>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info py-2 px-3 small">
                                <strong><i class="fas fa-layer-group me-1"></i> Prioritas Pajak Penjualan:</strong>
                                (1) Pajak Khusus / Pengecualian Produk &rarr; (2) Pajak Kategori &rarr; (3) Pajak Global. Transaksi lama mempertahankan snapshot pajak saat transaksi dibuat.
                            </div>

                            <form method="post" action="../../app/root-php/process_app_settings.php">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="save_tax_settings" value="1">
                                <div class="row g-3">
                                    <!-- A. Pajak Pembelian / Modal -->
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <h6 class="fw-bold text-primary mb-3"><i class="fas fa-truck-loading me-1"></i> A. Pajak Pembelian / Modal</h6>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="pajak_pembelian_aktif" name="pajak_pembelian_aktif" value="1" <?php echo ((int)$taxSettings['pajak_pembelian_aktif'] === 1) ? 'checked' : ''; ?> onchange="hitungSimulasiPajak()">
                                                <label class="form-check-label fw-semibold" for="pajak_pembelian_aktif">Aktifkan Pajak Modal Global</label>
                                            </div>
                                            <div class="mb-3">
                                                <label for="pajak_pembelian_persen" class="form-label small fw-bold">Persentase Pajak Modal Global (%)</label>
                                                <div class="input-group">
                                                    <input type="number" step="0.01" min="0" max="100" class="form-control" id="pajak_pembelian_persen" name="pajak_pembelian_persen" value="<?php echo number_format((float)$taxSettings['pajak_pembelian_persen'], 2, '.', ''); ?>" oninput="hitungSimulasiPajak()">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                            <div class="mb-1">
                                                <label for="pajak_pembelian_inklusif" class="form-label small fw-bold">Status Harga Modal yang Diinput</label>
                                                <select class="form-select" id="pajak_pembelian_inklusif" name="pajak_pembelian_inklusif" onchange="hitungSimulasiPajak()">
                                                    <option value="0" <?php echo ((int)$taxSettings['pajak_pembelian_inklusif'] === 0) ? 'selected' : ''; ?>>Belum Termasuk Pajak (Exclusive: Modal + Pajak)</option>
                                                    <option value="1" <?php echo ((int)$taxSettings['pajak_pembelian_inklusif'] === 1) ? 'selected' : ''; ?>>Sudah Termasuk Pajak (Inclusive)</option>
                                                </select>
                                                <div class="form-text">Digunakan untuk menghitung harga modal setelah pajak dan saran harga jual default (Mekanisme C).</div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- B. Pajak Penjualan -->
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border bg-light h-100">
                                            <h6 class="fw-bold text-success mb-3"><i class="fas fa-cash-register me-1"></i> B. Pajak Penjualan (PPN Kasir)</h6>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="pajak_penjualan_aktif" name="pajak_penjualan_aktif" value="1" <?php echo ((int)$taxSettings['pajak_penjualan_aktif'] === 1) ? 'checked' : ''; ?> onchange="hitungSimulasiPajak()">
                                                <label class="form-check-label fw-semibold" for="pajak_penjualan_aktif">Aktifkan Pajak Penjualan Global</label>
                                            </div>
                                            <div class="mb-3">
                                                <label for="pajak_penjualan_persen" class="form-label small fw-bold">Persentase Pajak Penjualan Global (%)</label>
                                                <div class="input-group">
                                                    <input type="number" step="0.01" min="0" max="100" class="form-control" id="pajak_penjualan_persen" name="pajak_penjualan_persen" value="<?php echo number_format((float)$taxSettings['pajak_penjualan_persen'], 2, '.', ''); ?>" oninput="hitungSimulasiPajak()">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label for="pajak_penjualan_inklusif" class="form-label small fw-bold">Skema Harga Jual Kasir</label>
                                                <select class="form-select" id="pajak_penjualan_inklusif" name="pajak_penjualan_inklusif" onchange="hitungSimulasiPajak()">
                                                    <option value="0" <?php echo ((int)$taxSettings['pajak_penjualan_inklusif'] === 0) ? 'selected' : ''; ?>>Belum Termasuk Pajak (Exclusive: DPP + Pajak)</option>
                                                    <option value="1" <?php echo ((int)$taxSettings['pajak_penjualan_inklusif'] === 1) ? 'selected' : ''; ?>>Sudah Termasuk Pajak (Inclusive di Harga Jual)</option>
                                                </select>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="allow_negative_stock" name="allow_negative_stock" value="1" <?php echo ((int)$taxSettings['allow_negative_stock'] === 1) ? 'checked' : ''; ?>>
                                                <label class="form-check-label small fw-semibold" for="allow_negative_stock">Izinkan Stok Negatif (Disarankan Nonaktif)</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Simulator Mekanisme C -->
                                <div class="card mt-3 border-0" style="background: #f8fafc; border-left: 4px solid #198754 !important;">
                                    <div class="card-body">
                                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-calculator text-success me-1"></i> Simulasi Mekanisme C (Modal + Pajak Modal &rarr; Pajak Penjualan)</h6>
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-4">
                                                <label class="small text-muted">Contoh Input Modal Produk (Rp)</label>
                                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm fw-bold" id="sim_modal_input" value="3000" oninput="hitungSimulasiPajak()">
                                            </div>
                                            <div class="col-md-8">
                                                <div class="p-2 rounded bg-white border small" id="sim_pajak_output">Memuat simulasi...</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3 d-flex justify-content-end gap-2">
                                    <a href="../reports/tax_report.php" class="btn btn-outline-success">
                                        <i class="fas fa-chart-bar me-1"></i> Lihat Laporan Pajak
                                    </a>
                                    <button type="submit" class="btn btn-success fw-bold px-4">
                                        <i class="fas fa-save me-1"></i> Simpan Pengaturan Pajak
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab: Pengaturan Aplikasi -->
                <?php if ($canSettingsApp): 
                    // Fetch current settings (scoped to active tenant & store)
                    $settings = getStoreSettings($conn);
                    if (empty($settings['nama_toko'])) {
                        $settings['nama_toko'] = 'Toko';
                    }
                    $firstAppTab = $canStoreView ? 'toko' : ($canPrinterAny ? 'printer' : ($canBackupAny ? 'backup' : 'user'));
                    // Prepare printer list from Windows Control Panel
                    $installedPrinters = getWindowsInstalledPrintersList();
                    $winDefaultPrinter = getWindowsDefaultPrinterName();
                    if (!empty($installedPrinters)) {
                        $printerList = $installedPrinters;
                        $_SESSION['printer_list'] = $installedPrinters;
                        $_SESSION['printer_list_ts'] = time();
                    } elseif (isset($_SESSION['printer_list']) && is_array($_SESSION['printer_list'])) {
                        $printerList = $_SESSION['printer_list'];
                    } else {
                        $printerList = [
                            'Microsoft Print to PDF',
                            'EPSON TM-T82',
                            'EPSON TM-U220',
                            'Brother',
                            'Canon PIXMA',
                            'HP LaserJet'
                        ];
                    }

                    ensureUserMenuAccessTable($conn);
                    $menuDefinitions = getMenuAccessDefinitions();

                    $userList = [];
                    $tenantId = (int)getCurrentTenantId();
                    $storeId = (int)getCurrentStoreId();
                    $usersStmt = $conn->prepare("SELECT id, nama_pengguna, peran FROM pengguna WHERE tenant_id = ? AND store_id = ? ORDER BY peran DESC, nama_pengguna ASC");
                    if ($usersStmt) {
                        $usersStmt->bind_param('ii', $tenantId, $storeId);
                        $usersStmt->execute();
                        $usersQuery = $usersStmt->get_result();
                        while ($usersQuery && $u = $usersQuery->fetch_assoc()) {
                            $userList[] = $u;
                        }
                        $usersStmt->close();
                    }

                    $selectedUserId = isset($_GET['target_user_id']) ? (int)$_GET['target_user_id'] : 0;
                    $selectedUser = null;
                    foreach ($userList as $u) {
                        if ((int)$u['id'] === $selectedUserId) {
                            $selectedUser = $u;
                            break;
                        }
                    }
                    if (!$selectedUser && !empty($userList)) {
                        $selectedUser = $userList[0];
                        $selectedUserId = (int)$selectedUser['id'];
                    }

                    $selectedUserAllowedMap = [];
                    if ($selectedUser) {
                        $selectedUserAllowedMap = getUserAllowedMenuMap(
                            $conn,
                            (int)$selectedUser['id'],
                            (string)$selectedUser['peran']
                        );
                    }
                ?>
                <div id="aplikasi" class="settings-tab" style="display: none;">
                    <div class="card">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="fas fa-cog"></i> Pengaturan Aplikasi</h5>
                        </div>
                        <div class="card-body">
                            <!-- Tab Navigation -->
                            <ul class="nav nav-tabs mb-3 settings-subtabs-scroll" role="tablist">
                                <?php if ($canStoreView): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $firstAppTab === 'toko' ? 'active' : ''; ?>" id="toko-tab" data-bs-toggle="tab" data-bs-target="#toko-content" type="button" role="tab" aria-controls="toko-content" aria-selected="<?php echo $firstAppTab === 'toko' ? 'true' : 'false'; ?>">
                                        <i class="fas fa-store"></i> Pengaturan Toko
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($canPrinterAny): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $firstAppTab === 'printer' ? 'active' : ''; ?>" id="printer-tab" data-bs-toggle="tab" data-bs-target="#printer-content" type="button" role="tab" aria-controls="printer-content" aria-selected="<?php echo $firstAppTab === 'printer' ? 'true' : 'false'; ?>">
                                        <i class="fas fa-print"></i> Pengaturan Printer
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($canBackupAny): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $firstAppTab === 'backup' ? 'active' : ''; ?>" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup-content" type="button" role="tab" aria-controls="backup-content" aria-selected="<?php echo $firstAppTab === 'backup' ? 'true' : 'false'; ?>">
                                        <i class="fas fa-database"></i> Backup & Restore
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($canUserMgmt): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $firstAppTab === 'user' ? 'active' : ''; ?>" id="user-tab" data-bs-toggle="tab" data-bs-target="#user-content" type="button" role="tab" aria-controls="user-content" aria-selected="<?php echo $firstAppTab === 'user' ? 'true' : 'false'; ?>">
                                        <i class="fas fa-users"></i> Manajemen Pengguna
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($canPriceSync): ?>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link" href="price_sync.php">
                                        <i class="fas fa-sync-alt"></i> Sinkronisasi Harga Antar Toko
                                    </a>
                                </li>
                                <?php endif; ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="offline-tab" data-bs-toggle="tab" data-bs-target="#offline-content" type="button" role="tab" aria-controls="offline-content" aria-selected="false">
                                        <i class="fas fa-wifi"></i> Transaksi Offline
                                    </button>
                                </li>
                            </ul>

                            <!-- Tab Content -->
                            <div class="tab-content">
                                <!-- Tab: Pengaturan Toko -->
                                <div class="tab-pane fade <?php echo $firstAppTab === 'toko' ? 'show active' : ''; ?>" id="toko-content" role="tabpanel" aria-labelledby="toko-tab">
                                    <form method="post" action="../../app/root-php/process_app_settings.php" enctype="multipart/form-data">
                                    <?php echo csrfField(); ?>
                                    <h6 class="mb-3"><i class="fas fa-edit"></i> Edit Informasi Toko</h6>
                                    
                                    <div class="mb-3">
                                        <label for="logo_toko" class="form-label fw-bold"><i class="fas fa-image me-1"></i> Logo Toko</label>
                                        <?php 
                                        $current_logo = $settings['logo_toko'] ?? '';
                                        $logo_web_url = getStoreLogoUrl($current_logo);
                                        ?>
                                        <?php if (!empty($logo_web_url)): ?>
                                            <div class="d-flex align-items-center gap-3 p-3 border rounded mb-2 bg-light shadow-sm">
                                                <div style="background: #fff; padding: 6px; border: 1px solid #ddd; border-radius: 6px;">
                                                    <img src="<?php echo htmlspecialchars($logo_web_url); ?>?v=<?php echo time(); ?>" alt="Logo Toko" style="max-height: 70px; max-width: 160px; object-fit: contain;">
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-success mb-1"><i class="fas fa-check-circle"></i> Logo Toko Aktif</div>
                                                    <div class="small text-muted mb-2">Logo ini muncul pada header struk kasir, dashboard, dan setiap cetakan dokumen.</div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="hapus_logo" name="hapus_logo" value="1">
                                                        <label class="form-check-label text-danger small fw-semibold" for="hapus_logo">
                                                            <i class="fas fa-trash-alt me-1"></i> Hapus Logo Toko (Gunakan Nama Toko saja)
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <input type="file" class="form-control" id="logo_toko" name="logo_toko" accept="image/png, image/jpeg, image/jpg, image/webp, image/svg+xml">
                                        <div class="form-text">Unggah file logo (.png, .jpg, .jpeg, .webp, .svg, max 2MB). Disarankan berlatar belakang transparan (PNG).</div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="nama_toko" class="form-label">Nama Toko</label>
                                        <input type="text" class="form-control" id="nama_toko" name="nama_toko" value="<?php echo htmlspecialchars($settings['nama_toko'] ?? ''); ?>" required>
                                        <div class="form-text">Nama toko akan ditampilkan di header struk penjualan</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="alamat_toko" class="form-label">Alamat Toko</label>
                                        <textarea class="form-control" id="alamat_toko" name="alamat_toko" rows="3"><?php echo htmlspecialchars($settings['alamat_toko'] ?? ''); ?></textarea>
                                        <div class="form-text">Alamat akan ditampilkan di bawah nama toko pada struk</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="no_tlp_toko" class="form-label">Nomor Telepon Toko</label>
                                        <input type="tel" class="form-control" id="no_tlp_toko" name="no_tlp_toko" value="<?php echo htmlspecialchars($settings['no_tlp_toko'] ?? ''); ?>" placeholder="08123456789">
                                        <div class="form-text">Nomor telepon untuk kontak pelanggan</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="footer_struk" class="form-label">Footer Struk Penjualan</label>
                                        <textarea class="form-control" id="footer_struk" name="footer_struk" rows="3"><?php echo htmlspecialchars($settings['footer_struk'] ?? ''); ?></textarea>
                                        <div class="form-text">Teks yang ditampilkan di bawah total pada struk penjualan</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="ukuran_kertas_struk" class="form-label">Ukuran Kertas Struk</label>
                                        <select class="form-select" id="ukuran_kertas_struk" name="ukuran_kertas_struk">
                                            <option value="58" <?php echo ($settings['ukuran_kertas_struk'] ?? '58') === '58' ? 'selected' : ''; ?>>58 mm (Thermal Printer Standar)</option>
                                            <option value="65" <?php echo ($settings['ukuran_kertas_struk'] ?? '58') === '65' ? 'selected' : ''; ?>>65 mm</option>
                                            <option value="80" <?php echo ($settings['ukuran_kertas_struk'] ?? '58') === '80' ? 'selected' : ''; ?>>80 mm (Kertas A6)</option>
                                        </select>
                                        <div class="form-text">Sesuaikan ukuran kertas dengan printer struk Anda</div>
                                    </div>
                                    <!-- Perhitungan berat transaksi dihapus -->
                                    <div class="mb-3">
                                        <label for="mode_pembulatan" class="form-label">Mode Pembulatan Otomatis</label>
                                        <select class="form-select" id="mode_pembulatan" name="mode_pembulatan">
                                            <option value="none" <?php echo ($settings['mode_pembulatan'] ?? 'none') === 'none' ? 'selected' : ''; ?>>Tidak Ada (Tanpa Pembulatan)</option>
                                            <option value="100" <?php echo ($settings['mode_pembulatan'] ?? '') === '100' ? 'selected' : ''; ?>>Pembulatan ke 100</option>
                                            <option value="500" <?php echo ($settings['mode_pembulatan'] ?? '') === '500' ? 'selected' : ''; ?>>Pembulatan ke 500</option>
                                            <option value="1000" <?php echo ($settings['mode_pembulatan'] ?? '') === '1000' ? 'selected' : ''; ?>>Pembulatan ke 1.000</option>
                                        </select>
                                        <div class="form-text">Otomatis bulatkan total transaksi ke nilai terdekat. Contoh: 1.250 → 1.000 (untuk mode 1.000)</div>
                                    </div>

                                    <?php
                                        $currentSalesScanMode = (($settings['sales_scan_mode'] ?? 'select_unit') === 'auto_add') ? 'auto_add' : 'select_unit';
                                        $currentSalesCameraMode = (($settings['sales_camera_mode'] ?? 'single') === 'continuous') ? 'continuous' : 'single';
                                    ?>
                                    <div class="mb-3 p-3 border rounded bg-light">
                                        <label class="form-label fw-bold mb-2"><i class="fas fa-barcode me-1 text-primary"></i> Metode Scan Barcode (Transaksi Penjualan)</label>
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="radio" name="sales_scan_mode" id="sales_scan_mode_auto" value="auto_add" <?php echo $currentSalesScanMode === 'auto_add' ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-semibold" for="sales_scan_mode_auto">
                                                1. Otomatis Masuk Keranjang
                                            </label>
                                            <div class="form-text mt-0">Barcode langsung dikenali sesuai satuan (Pcs, Dus, Pak, dll) dan masuk ke keranjang tanpa modal pilihan satuan. Kasir tetap bisa mengubah satuan langsung dari keranjang.</div>
                                        </div>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="radio" name="sales_scan_mode" id="sales_scan_mode_select" value="select_unit" <?php echo $currentSalesScanMode === 'select_unit' ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-semibold" for="sales_scan_mode_select">
                                                2. Tampilkan Pilihan Satuan (Default)
                                            </label>
                                            <div class="form-text mt-0">Jika produk memiliki beberapa satuan, sistem menampilkan jendela pilihan satuan terlebih dahulu sebelum masuk ke keranjang.</div>
                                        </div>

                                        <label class="form-label fw-bold mb-2 pt-2 border-top d-block"><i class="fas fa-camera me-1 text-primary"></i> Mode Pemindaian Kamera Default</label>
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="radio" name="sales_camera_mode" id="sales_camera_mode_single" value="single" <?php echo $currentSalesCameraMode === 'single' ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-semibold" for="sales_camera_mode_single">
                                                Sekali Scan (Default)
                                            </label>
                                            <div class="form-text mt-0">Kamera otomatis berhenti dan menutup setelah 1 barcode berhasil dipindai.</div>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="sales_camera_mode" id="sales_camera_mode_continuous" value="continuous" <?php echo $currentSalesCameraMode === 'continuous' ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-semibold" for="sales_camera_mode_continuous">
                                                Berkelanjutan (Scan Banyak Produk)
                                            </label>
                                            <div class="form-text mt-0">Kamera tetap aktif setelah barcode terbaca untuk memindai banyak produk berurutan sampai kasir menekan Tutup.</div>
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Simpan Pengaturan Toko
                                        </button>
                                        <button type="reset" class="btn btn-secondary">
                                            <i class="fas fa-undo"></i> Reset
                                        </button>
                                    </div>
                                    </form>
                                </div>
                                
                                <!-- Tab: Pengaturan Printer -->
                                <div class="tab-pane fade <?php echo $firstAppTab === 'printer' ? 'show active' : ''; ?>" id="printer-content" role="tabpanel" aria-labelledby="printer-tab">
                                    <h6 class="mb-3"><i class="fas fa-print"></i> Pengaturan Printer</h6>
                                    
                                    <!-- Sub-tabs untuk Printer Settings -->
                                    <ul class="nav nav-pills mb-3 settings-subpills-scroll" role="tablist">
                                        <?php if ($canPrinterSetup): ?>
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link active" id="printer-setup-tab" data-bs-toggle="pill" data-bs-target="#printer-setup-content" type="button" role="tab" aria-controls="printer-setup-content" aria-selected="true">
                                                <i class="fas fa-cog"></i> Setup Printer
                                            </button>
                                        </li>
                                        <?php endif; ?>
                                        <?php if ($canPrinterLayout): ?>
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link <?php echo !$canPrinterSetup ? 'active' : ''; ?>" id="printer-layout-tab" data-bs-toggle="pill" data-bs-target="#printer-layout-content" type="button" role="tab" aria-controls="printer-layout-content" aria-selected="<?php echo !$canPrinterSetup ? 'true' : 'false'; ?>">
                                                <i class="fas fa-ruler"></i> Layout Printer Transaksi
                                            </button>
                                        </li>
                                        <?php endif; ?>
                                    </ul>

                                    <!-- Sub-tab Content -->
                                    <div class="tab-content">
                                        <!-- Sub-tab: Setup Printer -->
                                        <div class="tab-pane fade <?php echo $canPrinterSetup ? 'show active' : ''; ?>" id="printer-setup-content" role="tabpanel" aria-labelledby="printer-setup-tab">
                                            <form method="post" action="../../app/root-php/process_app_settings.php">
                                                <?php echo csrfField(); ?>
                                                <!-- Bagian: Metode & Data Printer -->
                                                <div class="card mb-3">
                                                    <div class="card-header bg-light">
                                                        <h6 class="mb-0"><i class="fas fa-print"></i> Metode &amp; Data Printer</h6>
                                                    </div>
                                                    <div class="card-body">
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                <div id="windowsPrinterSourceCard">
                                                                <div class="mb-3">
                                                                    <label for="nama_printer" class="form-label fw-bold"><i class="fas fa-desktop text-primary me-1"></i> Nama Printer (Control Panel Windows)</label>
                                                                    <?php 
                                                                    $selected_printer = $settings['nama_printer_kecil'] ?? ($settings['nama_printer_penjualan'] ?? ($settings['nama_printer_besar'] ?? '')); 
                                                                    if (empty($selected_printer) && !empty($winDefaultPrinter)) {
                                                                        $selected_printer = $winDefaultPrinter;
                                                                    }
                                                                    ?>
                                                                    <select class="form-control" id="nama_printer" name="nama_printer">
                                                                        <option value="">-- Pilih printer dari Control Panel --</option>
                                                                        <?php foreach ($printerList as $p): ?>
                                                                            <?php $isDefault = (!empty($winDefaultPrinter) && strcasecmp($p, $winDefaultPrinter) === 0); ?>
                                                                            <option value="<?php echo htmlspecialchars($p); ?>" <?php echo ($selected_printer === $p) ? 'selected' : ''; ?>>
                                                                                <?php echo htmlspecialchars($p) . ($isDefault ? ' (Default Windows / Control Panel)' : ''); ?>
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <div class="form-text">Membaca printer yang ada di Control Panel Windows. Printer yang dipilih akan otomatis digunakan saat transaksi selesai.</div>
                                                                </div>

                                                                <div class="mb-3">
                                                                    <input type="hidden" name="auto_cut_thermal" value="0">
                                                                    <div class="form-check">
                                                                        <input class="form-check-input" type="checkbox" id="auto_cut_thermal" name="auto_cut_thermal" value="1" <?php echo ((int)($settings['auto_cut_thermal'] ?? 0) === 1) ? 'checked' : ''; ?>>
                                                                        <label class="form-check-label" for="auto_cut_thermal">
                                                                            Auto Cut (khusus printer thermal ESC/POS)
                                                                        </label>
                                                                    </div>
                                                                </div>
                                                                </div>

                                                                <!-- Windows Print Agent / QZ Tray (Chrome & Firefox Windows) -->
                                                                <link rel="stylesheet" href="../../assets/css/modules/settings/printer-settings.css?v=<?php echo time(); ?>">
                                                                <div class="win-qz-panel mb-3" id="windowsQzAgentPanel">
                                                                    <div class="win-qz-status-row">
                                                                        <div>
                                                                            <h6 class="fw-bold mb-1"><i class="fas fa-laptop text-primary me-1"></i> Windows Print Agent / QZ Tray (Chrome &amp; Firefox)</h6>
                                                                            <div class="small text-muted">Cetak otomatis tanpa dialog browser ke printer Bluetooth, USB, LAN, &amp; Driver Windows.</div>
                                                                        </div>
                                                                        <div class="d-flex flex-wrap gap-2">
                                                                            <span id="winQzStatusBadge" class="win-qz-badge is-checking"><i class="fas fa-spinner fa-spin"></i><span>Memeriksa...</span></span>
                                                                            <span id="winQzPrinterBadge" class="win-qz-badge is-checking"><i class="fas fa-spinner fa-spin"></i><span>Memuat printer...</span></span>
                                                                        </div>
                                                                    </div>
                                                                    <div id="winQzMessage" class="mb-3"></div>
                                                                    <div class="row g-2 mb-3">
                                                                        <div class="col-12">
                                                                            <div class="form-check">
                                                                                <input class="form-check-input" type="checkbox" id="qzAgentEnabled" checked>
                                                                                <label class="form-check-label small fw-bold" for="qzAgentEnabled">
                                                                                    Aktifkan QZ Tray sebagai jalur cetak otomatis pada laptop/PC Windows ini
                                                                                </label>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzSalesPrinter">Printer Struk Penjualan</label>
                                                                            <select class="form-select form-select-sm" id="qzSalesPrinter"></select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzPurchasePrinter">Printer Struk Pembelian</label>
                                                                            <select class="form-select form-select-sm" id="qzPurchasePrinter"></select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzReportPrinter">Printer Laporan / Dokumen</label>
                                                                            <select class="form-select form-select-sm" id="qzReportPrinter"></select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzFallbackPrinter">Printer Alternatif (Opsional)</label>
                                                                            <select class="form-select form-select-sm" id="qzFallbackPrinter"></select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzPrintMethod">Metode Cetak Windows</label>
                                                                            <select class="form-select form-select-sm" id="qzPrintMethod">
                                                                                <option value="escpos_raw">ESC/POS RAW (Bluetooth / USB / LAN Thermal)</option>
                                                                                <option value="windows_driver">Driver Windows (Printer Non-ESC/POS)</option>
                                                                            </select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label small fw-bold" for="qzPaperWidth">Ukuran Kertas Terminal</label>
                                                                            <select class="form-select form-select-sm" id="qzPaperWidth">
                                                                                <option value="58">58 mm (Thermal Standar)</option>
                                                                                <option value="65">65 mm (Medium)</option>
                                                                                <option value="80">80 mm (Lebar)</option>
                                                                            </select>
                                                                        </div>
                                                                    </div>
                                                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                                                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnQzRefreshPrinters"><i class="fas fa-sync me-1"></i>Refresh Printer</button>
                                                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnQzReconnect"><i class="fas fa-plug me-1"></i>Hubungkan Ulang</button>
                                                                        <button type="button" class="btn btn-sm btn-primary" id="btnQzSaveTerminalPrefs"><i class="fas fa-save me-1"></i>Simpan Pengaturan Terminal</button>
                                                                        <button type="button" class="btn btn-sm btn-success" id="btnQzTestPrint"><i class="fas fa-print me-1"></i>Tes Cetak QZ Tray</button>
                                                                    </div>
                                                                    <div class="mb-2">
                                                                        <div class="small fw-bold text-muted mb-1">Daftar Printer Windows Terdeteksi:</div>
                                                                        <ul class="list-group" id="winQzPrintersList" style="max-height:140px;overflow-y:auto;"></ul>
                                                                    </div>
                                                                    <div class="small text-muted">
                                                                        <strong>Auto-Start Windows:</strong> Klik kanan ikon <strong>QZ Tray</strong> di System Tray (pojok kanan bawah Windows) lalu centang <em>Automatically Start</em> agar otomatis aktif saat laptop dinyalakan.
                                                                        Lihat panduan lengkap di <code>docs/printer/PANDUAN_WINDOWS_QZ_TRAY.md</code>.
                                                                    </div>
                                                                </div>

                                                                <hr class="my-3">
                                                                <h6 class="fw-bold text-dark mb-3"><i class="fas fa-mobile-screen-button text-success me-1"></i> Pengaturan Cetak Otomatis Desktop &amp; Mobile Android</h6>

                                                                <div class="row g-3">
                                                                    <div class="col-md-4">
                                                                        <label class="form-label small fw-bold">Mode Pencetakan Struk</label>
                                                                        <select class="form-select" name="print_mode" id="print_mode">
                                                                            <option value="auto" <?php echo (($settings['print_mode'] ?? 'auto') === 'auto') ? 'selected' : ''; ?>>Otomatis (Silent Print Tanpa Dialog)</option>
                                                                            <option value="manual" <?php echo (($settings['print_mode'] ?? '') === 'manual') ? 'selected' : ''; ?>>Manual (Hanya saat klik Cetak)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label small fw-bold">Ukuran Kertas Thermal</label>
                                                                        <select class="form-select" name="paper_width_quick" id="paper_width_quick">
                                                                            <?php $curW = (int)($settings['kertas_print_width'] ?? ($settings['printer_penjualan'] ?? 58)); ?>
                                                                            <option value="58" <?php echo ($curW === 58) ? 'selected' : ''; ?>>58 mm (Thermal Standar)</option>
                                                                            <option value="65" <?php echo ($curW === 65) ? 'selected' : ''; ?>>65 mm (Medium)</option>
                                                                            <option value="80" <?php echo ($curW === 80) ? 'selected' : ''; ?>>80 mm (Lebar)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label small fw-bold">Jumlah Salinan</label>
                                                                        <input type="number" class="form-control" name="print_copies" min="1" max="5" value="<?php echo max(1, (int)($settings['print_copies'] ?? 1)); ?>">
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold">Strategi Cetak Struk (Desktop &amp; Android)</label>
                                                                        <select class="form-select" name="android_print_strategy" id="android_print_strategy">
                                                                            <option value="server_bridge" <?php echo (($settings['android_print_strategy'] ?? 'server_bridge') === 'server_bridge') ? 'selected' : ''; ?>>1. Windows Print Agent / Print Service</option>
                                                                            <option value="android_bluetooth" <?php echo (($settings['android_print_strategy'] ?? '') === 'android_bluetooth') ? 'selected' : ''; ?>>2. Android Bluetooth Printer (Universal ESC/POS)</option>
                                                                            <option value="android_bridge" <?php echo (($settings['android_print_strategy'] ?? '') === 'android_bridge') ? 'selected' : ''; ?>>3. Android Print Bridge (Termux / Lokal HTTP)</option>
                                                                            <option value="lan_tcp" <?php echo (($settings['android_print_strategy'] ?? '') === 'lan_tcp') ? 'selected' : ''; ?>>4. Printer LAN / Wi-Fi (TCP Port 9100)</option>
                                                                            <option value="browser_fallback" <?php echo (($settings['android_print_strategy'] ?? '') === 'browser_fallback') ? 'selected' : ''; ?>>5. Cetak Manual Melalui Browser</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold">URL Android Print Bridge (Skenario A)</label>
                                                                        <input type="text" class="form-control" name="android_bridge_url" value="<?php echo htmlspecialchars($settings['android_bridge_url'] ?: 'http://127.0.0.1:9191/print'); ?>" placeholder="http://127.0.0.1:9191/print">
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label small fw-bold">IP Printer Wi-Fi/LAN (Opsional, Port 9100)</label>
                                                                        <input type="text" class="form-control" name="lan_printer_ip" value="<?php echo htmlspecialchars($settings['lan_printer_ip'] ?? ''); ?>" placeholder="Contoh: 192.168.1.200">
                                                                    </div>
                                                                    <div class="col-md-2">
                                                                        <label class="form-label small fw-bold">Port</label>
                                                                        <input type="number" class="form-control" name="lan_printer_port" value="<?php echo (int)($settings['lan_printer_port'] ?? 9100); ?>">
                                                                    </div>
                                                                    <div class="col-md-6 d-flex align-items-end">
                                                                        <div class="form-check mb-2">
                                                                            <input type="hidden" name="print_after_sale" value="0">
                                                                            <input class="form-check-input" type="checkbox" id="print_after_sale" name="print_after_sale" value="1" <?php echo ((int)($settings['print_after_sale'] ?? 1) === 1) ? 'checked' : ''; ?>>
                                                                            <label class="form-check-label fw-semibold" for="print_after_sale">
                                                                                Cetak Struk Otomatis Setelah Transaksi Berhasil
                                                                            </label>
                                                                        </div>
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-bold">Token Keamanan Print Service API (Bridge / Internal)</label>
                                                                        <div class="input-group input-group-sm">
                                                                            <input type="text" class="form-control font-monospace" readonly value="<?php echo htmlspecialchars($settings['print_api_token'] ?? '-'); ?>">
                                                                            <div class="input-group-text">
                                                                                <input class="form-check-input mt-0 me-1" type="checkbox" name="regenerate_print_token" value="1" id="regenTok">
                                                                                <label class="small mb-0" for="regenTok">Buat Token Baru saat Simpan</label>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Status Koneksi Print Service & Tes Printer -->
                                                <div class="card mb-3 border-primary-subtle shadow-sm">
                                                    <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                        <h6 class="mb-0"><i class="fas fa-plug text-primary me-1"></i> Status Print Service &amp; Tes Printer</h6>
                                                        <div class="d-flex gap-2">
                                                            <?php if ($canPrinterTest): ?>
                                                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="checkLivePrinterStatus()"><i class="fas fa-sync me-1"></i> Cek Status</button>
                                                            <button type="button" class="btn btn-success btn-sm" id="btnRunSilentTestPrint" onclick="runSilentTestPrint()"><i class="fas fa-print me-1"></i> Tes Cetak Silent</button>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="card-body">
                                                        <div id="livePrinterStatusPanel" class="small text-muted mb-2">Memeriksa status print service...</div>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-bordered mb-0" style="font-size: 0.8rem;">
                                                                <thead class="table-light"><tr><th>Struk / Tipe</th><th>Target</th><th>Status</th><th>Waktu</th><th>Aksi</th></tr></thead>
                                                                <tbody id="recentPrintJobsBody"><tr><td colspan="5" class="text-center text-muted">Memuat log antrean cetak...</td></tr></tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Panel Perangkat Android Bluetooth Printer -->
                                                <div class="card mb-3 shadow-sm" id="androidBluetoothConfigCard">
                                                    <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                        <div>
                                                            <h6 class="mb-0"><i class="fab fa-bluetooth-b text-primary me-1"></i> Android Bluetooth Printer (Per-Perangkat Kasir)</h6>
                                                            <small class="text-muted">Setiap HP / browser kasir dapat dihubungkan ke printer Bluetooth yang berbeda secara terpisah.</small>
                                                        </div>
                                                        <div class="d-flex gap-2 flex-wrap">
                                                            <?php if ($canPrinterConnect): ?>
                                                            <button type="button" class="btn btn-primary btn-sm" onclick="AndroidBluetoothClient.startPairingFlow()"><i class="fas fa-qrcode me-1"></i> Hubungkan Android</button>
                                                            <?php endif; ?>
                                                            <?php if ($canPrinterTest): ?>
                                                            <button type="button" class="btn btn-outline-info btn-sm" id="btnAndroidBtTestConn" onclick="AndroidBluetoothClient.testConnection()"><i class="fas fa-signal me-1"></i> Tes Koneksi</button>
                                                            <button type="button" class="btn btn-success btn-sm" id="btnAndroidBtTestPrint" onclick="AndroidBluetoothClient.testPrint()"><i class="fas fa-print me-1"></i> Cetak Struk Uji</button>
                                                            <?php endif; ?>
                                                            <?php if ($canPrinterDisconnect): ?>
                                                            <button type="button" class="btn btn-outline-danger btn-sm" id="btnAndroidBtDisconnect" onclick="AndroidBluetoothClient.disconnectActiveDevice()"><i class="fas fa-unlink me-1"></i> Putuskan Koneksi</button>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="card-body">
                                                        <div class="row g-2 mb-3 align-items-end">
                                                            <div class="col-md-8">
                                                                <label class="form-label small fw-bold mb-1">Perangkat HP Android untuk Browser Ini</label>
                                                                <select class="form-select form-select-sm" id="androidBtDeviceSelect">
                                                                    <option value="">-- Memuat daftar perangkat Android --</option>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm w-100" onclick="AndroidBluetoothClient.refreshDevices()">
                                                                    <i class="fas fa-sync-alt me-1"></i> Muat Ulang Status HP
                                                                </button>
                                                            </div>
                                                        </div>
                                                        <div id="androidBtDeviceInfoPanel">
                                                            <div class="small text-muted">Memuat informasi perangkat Android Bluetooth...</div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Kiosk Printing Silent Mode (Chrome & Edge) -->
                                                <div class="card mb-3 border-success shadow-sm" id="windowsKioskModeCard">
                                                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                                                        <h6 class="mb-0 text-white"><i class="fas fa-bolt me-1"></i> Mode Kiosk Printing Otomatis (Chrome & Edge)</h6>
                                                        <span class="badge bg-light text-success fw-bold">Silent Print</span>
                                                    </div>
                                                    <div class="card-body">
                                                        <p class="mb-2 text-muted" style="font-size: 13.5px;">
                                                            Dengan mode <strong>Kiosk Silent Printing</strong>, struk transaksi penjualan akan <strong>langsung keluar dari printer thermal tanpa dialog print</strong> begitu pembayaran sukses.
                                                        </p>
                                                        <div class="d-flex gap-2 flex-wrap mb-3">
                                                            <button type="button" class="btn btn-success" id="btnCreateKioskShortcut" onclick="generateKioskShortcuts()">
                                                                <i class="fas fa-desktop me-1"></i> Buat Shortcut Kiosk di Desktop
                                                            </button>
                                                        </div>
                                                        <div class="alert alert-light border py-2 px-3 mb-0" style="font-size: 12.5px;">
                                                            <i class="fas fa-info-circle text-primary me-1"></i> Atau jalankan file <code>START_KIOSK_CHROME.bat</code> atau <code>START_KIOSK_EDGE.bat</code> di folder utama POS (<code>d:\laragon\www\pos</code>).
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Tombol Aksi -->
                                                <?php if ($canPrinterConfig): ?>
                                                <div class="card mb-3">
                                                    <div class="card-body">
                                                        <div class="d-flex gap-2 flex-wrap">
                                                            <button type="submit" class="btn btn-primary">
                                                                <i class="fas fa-save"></i> Simpan Setup Printer
                                                            </button>
                                                            <button type="reset" class="btn btn-secondary">
                                                                <i class="fas fa-undo"></i> Reset
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                            </form>
                                        </div>

                                        <!-- Sub-tab: Layout Printer Transaksi -->
                                        <div class="tab-pane fade <?php echo (!$canPrinterSetup && $canPrinterLayout) ? 'show active' : ''; ?>" id="printer-layout-content" role="tabpanel" aria-labelledby="printer-layout-tab">
                                            <?php 
                                                // Ambil setting layout printer
                                                $printer_layout = getTransactionPrinterLayout($settings);
                                            ?>
                                            <form method="post" action="../../app/root-php/process_app_settings.php" id="printerLayoutForm">
                                                <?php echo csrfField(); ?>
                                                <div class="row">
                                                    <!-- Kolom Kiri: Preview Struk (Diperbesar) -->
                                                    <div class="col-md-8 order-2 order-md-1">
                                                        <div class="card mb-3">
                                                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                                                <h6 class="mb-0"><i class="fas fa-receipt"></i> Preview Struk Penjualan</h6>
                                                                <small class="text-muted">Ukuran sebenarnya</small>
                                                            </div>
                                                            <div class="card-body" style="max-height: 600px; overflow-y: auto; background: #f5f5f5; display: flex; justify-content: center; align-items: flex-start; padding: 20px;">
                                                                <div id="printerLayoutPreview" style="margin: 0 auto; background: white; border: 2px solid #999; box-shadow: 0 2px 8px rgba(0,0,0,0.1); font-family: 'Courier New', monospace; font-size: 10px; line-height: 1.1; padding: 6px; max-width: 350px;">
                                                                    <!-- Preview struk akan di-render di sini via JavaScript -->
                                                                    <div style="text-align: center; padding: 30px 20px; color: #999;">
                                                                        <i class="fas fa-spinner fa-spin fa-3x" style="margin-bottom: 10px;"></i><br>
                                                                        <strong>Loading preview...</strong>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Kolom Kanan: Setting Ukuran & Margin -->
                                                    <div class="col-md-4 order-1 order-md-2">
                                                        <div class="card mb-3">
                                                            <div class="card-header bg-light">
                                                                <h6 class="mb-0"><i class="fas fa-ruler"></i> Ukuran & Margin Kertas</h6>
                                                            </div>
                                                            <div class="card-body">
                                                                <!-- Ukuran Kertas -->
                                                                <div class="mb-4">
                                                                    <label for="kertas_print_width" class="form-label"><i class="fas fa-square"></i> Lebar Kertas (mm)</label>
                                                                    <select class="form-select form-select-lg" id="kertas_print_width" name="kertas_print_width" onchange="updatePreview()">
                                                                        <option value="50" <?php echo ($printer_layout['kertas_width'] === 50) ? 'selected' : ''; ?>>50 mm (Narrow)</option>
                                                                        <option value="53" <?php echo ($printer_layout['kertas_width'] === 53) ? 'selected' : ''; ?>>53 mm (Medium)</option>
                                                                        <option value="58" <?php echo ($printer_layout['kertas_width'] === 58) ? 'selected' : ''; ?>>58 mm (Thermal Standar)</option>
                                                                        <option value="65" <?php echo ($printer_layout['kertas_width'] === 65) ? 'selected' : ''; ?>>65 mm (Wide)</option>
                                                                        <option value="80" <?php echo ($printer_layout['kertas_width'] === 80) ? 'selected' : ''; ?>>80 mm (A6 Paper)</option>
                                                                    </select>
                                                                    <div class="form-text">Pilih ukuran sesuai kertas printer Anda</div>
                                                                </div>

                                                                <!-- Margin Atas, Bawah, Kiri, Kanan -->
                                                                <div class="mb-4">
                                                                    <label class="form-label"><i class="fas fa-border-all"></i> Margin Kertas (mm)</label>
                                                                    <div class="row g-2 mb-3">
                                                                        <!-- Margin Atas -->
                                                                        <div class="col-6">
                                                                            <label for="margin_print_top" class="form-label small"><i class="fas fa-arrow-up"></i> Atas</label>
                                                                            <input type="number" step="0.1" min="0" max="10" class="form-control" id="margin_print_top" name="margin_print_top" value="<?php echo number_format($printer_layout['margin_top'], 1); ?>" onchange="updatePreview()">
                                                                        </div>
                                                                        <!-- Margin Bawah -->
                                                                        <div class="col-6">
                                                                            <label for="margin_print_bottom" class="form-label small"><i class="fas fa-arrow-down"></i> Bawah</label>
                                                                            <input type="number" step="0.1" min="0" max="10" class="form-control" id="margin_print_bottom" name="margin_print_bottom" value="<?php echo number_format($printer_layout['margin_bottom'], 1); ?>" onchange="updatePreview()">
                                                                        </div>
                                                                        <!-- Margin Kiri -->
                                                                        <div class="col-6">
                                                                            <label for="margin_print_left" class="form-label small"><i class="fas fa-arrow-left"></i> Kiri</label>
                                                                            <input type="number" step="0.1" min="0" max="10" class="form-control" id="margin_print_left" name="margin_print_left" value="<?php echo number_format($printer_layout['margin_left'], 1); ?>" onchange="updatePreview()">
                                                                        </div>
                                                                        <!-- Margin Kanan -->
                                                                        <div class="col-6">
                                                                            <label for="margin_print_right" class="form-label small"><i class="fas fa-arrow-right"></i> Kanan</label>
                                                                            <input type="number" step="0.1" min="0" max="10" class="form-control" id="margin_print_right" name="margin_print_right" value="<?php echo number_format($printer_layout['margin_right'], 1); ?>" onchange="updatePreview()">
                                                                        </div>
                                                                    </div>
                                                                    <div class="form-text mb-3">Atur margin untuk setiap sisi kertas. Max 10mm untuk setiap sisi.</div>

                                                                    <!-- Font Settings untuk berbagai elemen struk -->
                                                                    <hr class="my-4">
                                                                    <h6 class="mb-3"><i class="fas fa-font"></i> <strong>Pengaturan Font Struk</strong></h6>
                                                                    
                                                                    <!-- Font Header/Judul -->
                                                                    <div class="mb-3">
                                                                        <label class="form-label"><i class="fas fa-heading"></i> Header Struk (Nama Toko)</label>
                                                                        <div class="row g-2">
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <input type="number" min="5" max="16" class="form-control" id="head_font_size" name="head_font_size" placeholder="Ukuran (px)" value="<?php echo $printer_layout['head_font_size']; ?>" onchange="updatePreview()">
                                                                                <small class="text-muted">Ukuran (px)</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <select class="form-select" id="head_font_weight" name="head_font_weight" onchange="updatePreview()">
                                                                                    <option value="normal" <?php echo $printer_layout['head_font_weight'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                                                                    <option value="bold" <?php echo $printer_layout['head_font_weight'] === 'bold' ? 'selected' : ''; ?>>Bold</option>
                                                                                    <option value="600" <?php echo $printer_layout['head_font_weight'] === '600' ? 'selected' : ''; ?>>Semi-Bold (600)</option>
                                                                                    <option value="700" <?php echo $printer_layout['head_font_weight'] === '700' ? 'selected' : ''; ?>>Bold (700)</option>
                                                                                </select>
                                                                                <small class="text-muted">Ketebalan</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4">
                                                                                <select class="form-select" id="head_font_family" name="head_font_family" onchange="updatePreview()">
                                                                                    <option value="monospace" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'monospace' ? 'selected' : ''; ?>>Monospace</option>
                                                                                    <option value="sans-serif" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'sans-serif' ? 'selected' : ''; ?>>Sans-Serif</option>
                                                                                    <option value="serif" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'serif' ? 'selected' : ''; ?>>Serif</option>
                                                                                    <option value="courier" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'courier' ? 'selected' : ''; ?>>Courier</option>
                                                                                    <option value="arial" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'arial' ? 'selected' : ''; ?>>Arial</option>
                                                                                    <option value="verdana" <?php echo ($printer_layout['head_font_family'] ?? 'monospace') === 'verdana' ? 'selected' : ''; ?>>Verdana</option>
                                                                                </select>
                                                                                <small class="text-muted">Jenis Font</small>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <!-- Font Informasi Transaksi -->
                                                                    <div class="mb-3">
                                                                        <label class="form-label"><i class="fas fa-receipt"></i> Info Transaksi (No, Tanggal, Kasir)</label>
                                                                        <div class="row g-2">
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <input type="number" min="5" max="16" class="form-control" id="info_font_size" name="info_font_size" placeholder="Ukuran (px)" value="<?php echo $printer_layout['info_font_size']; ?>" onchange="updatePreview()">
                                                                                <small class="text-muted">Ukuran (px)</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <select class="form-select" id="info_font_weight" name="info_font_weight" onchange="updatePreview()">
                                                                                    <option value="normal" <?php echo $printer_layout['info_font_weight'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                                                                    <option value="bold" <?php echo $printer_layout['info_font_weight'] === 'bold' ? 'selected' : ''; ?>>Bold</option>
                                                                                </select>
                                                                                <small class="text-muted">Ketebalan</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4">
                                                                                <select class="form-select" id="info_font_family" name="info_font_family" onchange="updatePreview()">
                                                                                    <option value="monospace" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'monospace' ? 'selected' : ''; ?>>Monospace</option>
                                                                                    <option value="sans-serif" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'sans-serif' ? 'selected' : ''; ?>>Sans-Serif</option>
                                                                                    <option value="serif" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'serif' ? 'selected' : ''; ?>>Serif</option>
                                                                                    <option value="courier" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'courier' ? 'selected' : ''; ?>>Courier</option>
                                                                                    <option value="arial" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'arial' ? 'selected' : ''; ?>>Arial</option>
                                                                                    <option value="verdana" <?php echo ($printer_layout['info_font_family'] ?? 'monospace') === 'verdana' ? 'selected' : ''; ?>>Verdana</option>
                                                                                </select>
                                                                                <small class="text-muted">Jenis Font</small>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <!-- Font Daftar Produk -->
                                                                    <div class="mb-3">
                                                                        <label class="form-label"><i class="fas fa-list"></i> Nama Produk</label>
                                                                        <div class="row g-2">
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <input type="number" min="5" max="16" class="form-control" id="product_font_size" name="product_font_size" placeholder="Ukuran (px)" value="<?php echo $printer_layout['product_font_size']; ?>" onchange="updatePreview()">
                                                                                <small class="text-muted">Ukuran (px)</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <select class="form-select" id="product_font_weight" name="product_font_weight" onchange="updatePreview()">
                                                                                    <option value="normal" <?php echo $printer_layout['product_font_weight'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                                                                    <option value="bold" <?php echo $printer_layout['product_font_weight'] === 'bold' ? 'selected' : ''; ?>>Bold</option>
                                                                                </select>
                                                                                <small class="text-muted">Ketebalan</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4">
                                                                                <select class="form-select" id="product_font_family" name="product_font_family" onchange="updatePreview()">
                                                                                    <option value="monospace" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'monospace' ? 'selected' : ''; ?>>Monospace</option>
                                                                                    <option value="sans-serif" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'sans-serif' ? 'selected' : ''; ?>>Sans-Serif</option>
                                                                                    <option value="serif" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'serif' ? 'selected' : ''; ?>>Serif</option>
                                                                                    <option value="courier" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'courier' ? 'selected' : ''; ?>>Courier</option>
                                                                                    <option value="arial" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'arial' ? 'selected' : ''; ?>>Arial</option>
                                                                                    <option value="verdana" <?php echo ($printer_layout['product_font_family'] ?? 'monospace') === 'verdana' ? 'selected' : ''; ?>>Verdana</option>
                                                                                </select>
                                                                                <small class="text-muted">Jenis Font</small>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <!-- Font Qty dan Subtotal -->
                                                                    <div class="mb-3">
                                                                        <label class="form-label"><i class="fas fa-calculator"></i> Qty & Subtotal</label>
                                                                        <div class="row g-2">
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <input type="number" min="5" max="16" class="form-control" id="qty_font_size" name="qty_font_size" placeholder="Ukuran (px)" value="<?php echo $printer_layout['qty_font_size']; ?>" onchange="updatePreview()">
                                                                                <small class="text-muted">Ukuran (px)</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <select class="form-select" id="qty_font_weight" name="qty_font_weight" onchange="updatePreview()">
                                                                                    <option value="normal" <?php echo $printer_layout['qty_font_weight'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                                                                    <option value="bold" <?php echo $printer_layout['qty_font_weight'] === 'bold' ? 'selected' : ''; ?>>Bold</option>
                                                                                </select>
                                                                                <small class="text-muted">Ketebalan</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4">
                                                                                <select class="form-select" id="qty_font_family" name="qty_font_family" onchange="updatePreview()">
                                                                                    <option value="monospace" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'monospace' ? 'selected' : ''; ?>>Monospace</option>
                                                                                    <option value="sans-serif" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'sans-serif' ? 'selected' : ''; ?>>Sans-Serif</option>
                                                                                    <option value="serif" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'serif' ? 'selected' : ''; ?>>Serif</option>
                                                                                    <option value="courier" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'courier' ? 'selected' : ''; ?>>Courier</option>
                                                                                    <option value="arial" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'arial' ? 'selected' : ''; ?>>Arial</option>
                                                                                    <option value="verdana" <?php echo ($printer_layout['qty_font_family'] ?? 'monospace') === 'verdana' ? 'selected' : ''; ?>>Verdana</option>
                                                                                </select>
                                                                                <small class="text-muted">Jenis Font</small>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <!-- Font Footer -->
                                                                    <div class="mb-3">
                                                                        <label class="form-label"><i class="fas fa-shoe-prints"></i> Footer Struk</label>
                                                                        <div class="row g-2">
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <input type="number" min="5" max="16" class="form-control" id="footer_font_size" name="footer_font_size" placeholder="Ukuran (px)" value="<?php echo $printer_layout['footer_font_size']; ?>" onchange="updatePreview()">
                                                                                <small class="text-muted">Ukuran (px)</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4 mb-2 mb-sm-0">
                                                                                <select class="form-select" id="footer_font_weight" name="footer_font_weight" onchange="updatePreview()">
                                                                                    <option value="normal" <?php echo $printer_layout['footer_font_weight'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                                                                    <option value="bold" <?php echo $printer_layout['footer_font_weight'] === 'bold' ? 'selected' : ''; ?>>Bold</option>
                                                                                </select>
                                                                                <small class="text-muted">Ketebalan</small>
                                                                            </div>
                                                                            <div class="col-12 col-sm-4">
                                                                                <select class="form-select" id="footer_font_family" name="footer_font_family" onchange="updatePreview()">
                                                                                    <option value="monospace" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'monospace' ? 'selected' : ''; ?>>Monospace</option>
                                                                                    <option value="sans-serif" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'sans-serif' ? 'selected' : ''; ?>>Sans-Serif</option>
                                                                                    <option value="serif" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'serif' ? 'selected' : ''; ?>>Serif</option>
                                                                                    <option value="courier" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'courier' ? 'selected' : ''; ?>>Courier</option>
                                                                                    <option value="arial" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'arial' ? 'selected' : ''; ?>>Arial</option>
                                                                                    <option value="verdana" <?php echo ($printer_layout['footer_font_family'] ?? 'monospace') === 'verdana' ? 'selected' : ''; ?>>Verdana</option>
                                                                                </select>
                                                                                <small class="text-muted">Jenis Font</small>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <!-- Tombol Aksi -->
                                                                    <div class="d-flex gap-2 flex-wrap mb-3">
                                                                        <button type="submit" class="btn btn-success flex-grow-1">
                                                                            <i class="fas fa-save"></i> Simpan Layout Printer
                                                                        </button>
                                                                        <button type="reset" class="btn btn-secondary">
                                                                            <i class="fas fa-undo"></i> Reset
                                                                        </button>
                                                                    </div>
                                                                </div>

                                                                <!-- Info Box -->
                                                                <div class="alert alert-info small mb-0">
                                                                    <i class="fas fa-info-circle"></i>
                                                                    <strong>Sinkronisasi Otomatis:</strong> Settingan layout ini akan otomatis diterapkan di menu Reprint Transaksi Penjualan. Preview di sini menunjukkan hasil print sesungguhnya.
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Tab: Backup & Restore -->
                                <div class="tab-pane fade <?php echo $firstAppTab === 'backup' ? 'show active' : ''; ?>" id="backup-content" role="tabpanel" aria-labelledby="backup-tab">
                                    <h6 class="mb-2"><i class="fas fa-database"></i> Backup & Restore Database</h6>
                                    <div class="row g-2">
                                        <?php if ($canBackupExport): ?>
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body p-3">
                                                    <h6 class="card-title mb-2"><i class="fas fa-download"></i> Backup Database</h6>
                                                    <p class="card-text text-muted small mb-2">Download backup database aplikasi ke komputer Anda</p>
                                                    <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#backupTypeModal">
                                                        <i class="fas fa-download"></i> Backup Database
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if ($canBackupRestore): ?>
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body p-3">
                                                    <h6 class="card-title mb-2"><i class="fas fa-upload"></i> Restore Database</h6>
                                                    <p class="card-text text-muted small mb-2">Kembalikan database dari file backup</p>
                                                    <p class="text-warning small mb-2"><i class="fas fa-exclamation-triangle"></i> Hati-hati: Proses ini akan menimpa data saat ini</p>
                                                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#restoreModal">
                                                        <i class="fas fa-upload me-1"></i> Restore Database
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Tab: Manajemen Pengguna -->
                                <div class="tab-pane fade <?php echo $firstAppTab === 'user' ? 'show active' : ''; ?>" id="user-content" role="tabpanel" aria-labelledby="user-tab">
                                    <h6 class="mb-2"><i class="fas fa-users"></i> Manajemen Akses Menu Pengguna</h6>
                                    <p class="text-muted small mb-3">Pilih pengguna, lalu checklist menu yang boleh ditampilkan di sidebar pengguna tersebut.</p>

                                    <?php if (empty($userList)): ?>
                                        <div class="alert alert-warning mb-0">Belum ada data pengguna.</div>
                                    <?php else: ?>
                                        <form method="get" action="" class="row g-2 mb-3">
                                            <div class="col-md-8">
                                                <label class="form-label">Pilih Pengguna</label>
                                                <select name="target_user_id" class="form-select" onchange="this.form.submit()">
                                                    <?php foreach ($userList as $u): ?>
                                                        <option value="<?php echo (int)$u['id']; ?>" <?php echo ((int)$u['id'] === (int)$selectedUserId) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($u['nama_pengguna']); ?> (<?php echo htmlspecialchars($u['peran']); ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="tab" value="user">
                                            </div>
                                            <div class="col-md-4 d-flex align-items-end">
                                                <a href="../../users.php" class="btn btn-outline-secondary w-100"><i class="fas fa-users"></i> Kelola Data User</a>
                                            </div>
                                        </form>

                                        <?php if ($selectedUser): ?>
                                            <?php if (strtolower((string)$selectedUser['peran']) === 'admin'): ?>
                                                <div class="alert alert-info">User admin memiliki akses penuh ke semua menu dan tidak perlu checklist manual.</div>
                                            <?php else: ?>
                                                <form method="post" action="process_menu_access.php">
                                                    <input type="hidden" name="target_user_id" value="<?php echo (int)$selectedUser['id']; ?>">
                                                    
                                                    <?php 
                                                    // Ambil SEMUA menu yang tersedia (tidak filter berdasarkan role)
                                                    // Ini memungkinkan admin untuk memberikan akses ke menu apapun
                                                    $allMenus = $menuDefinitions;
                                                    $totalMenus = count($allMenus);
                                                    $initialCount = 3;
                                                    ?>
                                                    
                                                    <!-- Menu Awal (3 item) -->
                                                    <div id="initialMenus" class="menu-access-grid mb-3">
                                                        <?php 
                                                        $count = 0;
                                                        foreach ($allMenus as $menuKey => $menuMeta):
                                                            if ($count >= $initialCount) break;
                                                            ?>
                                                            <div class="menu-access-item" style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 8px; background: #f0f7ff; border: 1.5px solid #2196F3; transition: all 0.2s;">
                                                                <input
                                                                    class="form-check-input"
                                                                    type="checkbox"
                                                                    id="menu_<?php echo htmlspecialchars($menuKey); ?>"
                                                                    name="menu_keys[]"
                                                                    value="<?php echo htmlspecialchars($menuKey); ?>"
                                                                    style="margin: 0; cursor: pointer; width: 20px; height: 20px; flex-shrink: 0;"
                                                                    <?php echo !empty($selectedUserAllowedMap[$menuKey]) ? 'checked' : ''; ?>
                                                                >
                                                                <label class="form-check-label" for="menu_<?php echo htmlspecialchars($menuKey); ?>" style="margin: 0; cursor: pointer; flex-grow: 1; font-weight: 500;">
                                                                    <?php echo htmlspecialchars($menuMeta['label']); ?>
                                                                </label>
                                                            </div>
                                                            <?php $count++; ?>
                                                        <?php endforeach; ?>
                                                    </div>

                                                    <!-- Tombol Lihat Semua Menu (jika ada menu lebih dari 3) -->
                                                    <?php if ($totalMenus > $initialCount): ?>
                                                        <div class="mt-2 mb-3">
                                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#moreMenus" aria-expanded="false" aria-controls="moreMenus">
                                                                <i class="fas fa-plus"></i> Lihat Semua Menu (<?php echo $totalMenus - $initialCount; ?> lagi)
                                                            </button>
                                                        </div>

                                                        <!-- Menu Tambahan (Collapse) -->
                                                        <div class="collapse" id="moreMenus">
                                                            <div class="menu-access-grid menu-access-more" style="padding: 12px; background: #faf5ff; border-radius: 8px; border: 1.5px solid #9c27b0; margin-top: 10px; margin-bottom: 12px;">
                                                                <?php 
                                                                $count = 0;
                                                                foreach ($allMenus as $menuKey => $menuMeta):
                                                                    if ($count < $initialCount) {
                                                                        $count++;
                                                                        continue;
                                                                    }
                                                                    ?>
                                                                    <div class="menu-access-item" style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 8px; background: #fff0f5; border: 1.5px solid #e91e63; transition: all 0.2s;">
                                                                        <input
                                                                            class="form-check-input"
                                                                            type="checkbox"
                                                                            id="menu_<?php echo htmlspecialchars($menuKey); ?>"
                                                                            name="menu_keys[]"
                                                                            value="<?php echo htmlspecialchars($menuKey); ?>"
                                                                            style="margin: 0; cursor: pointer; width: 20px; height: 20px; flex-shrink: 0;"
                                                                            <?php echo !empty($selectedUserAllowedMap[$menuKey]) ? 'checked' : ''; ?>
                                                                        >
                                                                        <label class="form-check-label" for="menu_<?php echo htmlspecialchars($menuKey); ?>" style="margin: 0; cursor: pointer; flex-grow: 1;">
                                                                            <?php echo htmlspecialchars($menuMeta['label']); ?>
                                                                        </label>
                                                                    </div>
                                                                    <?php $count++; ?>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="mt-3 d-flex gap-2">
                                                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Akses Menu</button>
                                                        <a href="?tab=user&amp;target_user_id=<?php echo (int)$selectedUser['id']; ?>" class="btn btn-secondary"><i class="fas fa-sync"></i> Muat Ulang</a>
                                                    </div>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <!-- Tab: Transaksi Offline -->
                                <div class="tab-pane fade" id="offline-content" role="tabpanel" aria-labelledby="offline-tab">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                        <div>
                                            <h6 class="mb-1"><i class="fas fa-wifi text-warning"></i> Kebijakan Transaksi Offline (Kebijakan B + C)</h6>
                                            <small class="text-muted">Atur batas transaksi saat internet terputus, masa berlaku snapshot stok lokal, dan kebijakan konflik stok.</small>
                                        </div>
                                        <a href="offline_monitoring.php" class="btn btn-outline-primary btn-sm">
                                            <i class="fas fa-clipboard-list"></i> Monitoring &amp; Konflik Offline
                                        </a>
                                    </div>
                                    <?php if (!$isAdminPusatOffline): ?>
                                        <div class="alert alert-info py-2 small">
                                            <i class="fas fa-lock"></i> Mode Baca Saja: Hanya <strong>Admin Pusat</strong> yang dapat mengubah kebijakan transaksi offline.
                                        </div>
                                    <?php endif; ?>
                                    <form id="offlinePolicyForm" onsubmit="return saveOfflinePolicyForm(event);">
                                        <input type="hidden" name="action" value="save_policy">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="offPolicyEnabled" name="offline_enabled" value="1" <?php echo !empty($offlinePolicyData['offline_enabled']) ? 'checked' : ''; ?> <?php echo $isAdminPusatOffline ? '' : 'disabled'; ?>>
                                                    <label class="form-check-label fw-semibold" for="offPolicyEnabled">Aktifkan Transaksi Offline di Kasir</label>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small fw-semibold" for="offPolicyMaxTxAmount">Maksimal Nominal 1 Transaksi (Rp)</label>
                                                <input type="number" min="0" step="1000" class="form-control" id="offPolicyMaxTxAmount" name="max_tx_amount" value="<?php echo (float)($offlinePolicyData['max_tx_amount'] ?? 2000000); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small fw-semibold" for="offPolicyMaxTxCount">Maksimal Jumlah Transaksi / Perangkat</label>
                                                <input type="number" min="1" step="1" class="form-control" id="offPolicyMaxTxCount" name="max_tx_count" value="<?php echo (int)($offlinePolicyData['max_tx_count'] ?? 50); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small fw-semibold" for="offPolicyMaxTotalAmount">Maksimal Akumulasi Nominal / Perangkat (Rp)</label>
                                                <input type="number" min="0" step="1000" class="form-control" id="offPolicyMaxTotalAmount" name="max_total_amount" value="<?php echo (float)($offlinePolicyData['max_total_amount'] ?? 10000000); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-semibold" for="offPolicySnapTtl">Masa Berlaku Snapshot Stok (Jam)</label>
                                                <input type="number" min="1" step="1" class="form-control" id="offPolicySnapTtl" name="snapshot_ttl_hours" value="<?php echo (int)($offlinePolicyData['snapshot_ttl_hours'] ?? 24); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-semibold" for="offPolicyMaxHours">Batas Waktu Kerja Offline (Jam)</label>
                                                <input type="number" min="1" step="1" class="form-control" id="offPolicyMaxHours" name="max_offline_hours" value="<?php echo (int)($offlinePolicyData['max_offline_hours'] ?? 24); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-semibold" for="offPolicyWarnPct">Peringatan Kuota Hampir Habis (%)</label>
                                                <input type="number" min="10" max="100" step="1" class="form-control" id="offPolicyWarnPct" name="warn_threshold_percent" value="<?php echo (int)($offlinePolicyData['warn_threshold_percent'] ?? 80); ?>" <?php echo $isAdminPusatOffline ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-semibold" for="offPolicyConflict">Kebijakan Konflik Stok Server</label>
                                                <select class="form-select" id="offPolicyConflict" name="stock_conflict_policy" <?php echo $isAdminPusatOffline ? '' : 'disabled'; ?>>
                                                    <option value="allow_minus_and_flag" <?php echo (($offlinePolicyData['stock_conflict_policy'] ?? '') === 'allow_minus_and_flag') ? 'selected' : ''; ?>>Terima &amp; Tandai Stok Opname</option>
                                                    <option value="pending_review" <?php echo (($offlinePolicyData['stock_conflict_policy'] ?? '') === 'pending_review') ? 'selected' : ''; ?>>Simpan &amp; Tunggu Review Admin</option>
                                                </select>
                                            </div>
                                        </div>
                                        <?php if ($isAdminPusatOffline): ?>
                                        <div class="mt-3">
                                            <button type="submit" class="btn btn-primary" id="btnSaveOfflinePolicy">
                                                <i class="fas fa-save"></i> Simpan Kebijakan Offline
                                            </button>
                                        </div>
                                        <?php endif; ?>
                                    </form>
                                    <script>
                                    function saveOfflinePolicyForm(e) {
                                        e.preventDefault();
                                        const form = document.getElementById('offlinePolicyForm');
                                        const btn = document.getElementById('btnSaveOfflinePolicy');
                                        if (!form) return false;
                                        const fd = new FormData(form);
                                        if (!document.getElementById('offPolicyEnabled').checked) {
                                            fd.set('offline_enabled', '0');
                                        }
                                        if (btn) btn.disabled = true;
                                        fetch('../../api/offline-sync.php', {
                                            method: 'POST',
                                            body: fd,
                                            credentials: 'same-origin'
                                        })
                                        .then(r => r.json())
                                        .then(d => {
                                            if (d && d.success) {
                                                if (window.POSOfflineQueue && typeof window.POSOfflineQueue.savePolicy === 'function' && d.policy) {
                                                    window.POSOfflineQueue.savePolicy(d.policy);
                                                }
                                                if (typeof showAlertDialog === 'function') {
                                                    showAlertDialog({ title: 'Berhasil', message: 'Kebijakan transaksi offline berhasil disimpan.', tone: 'success' });
                                                } else {
                                                    alert('Kebijakan transaksi offline berhasil disimpan.');
                                                }
                                            } else {
                                                const msg = (d && d.message) ? d.message : 'Gagal menyimpan kebijakan.';
                                                if (typeof showAlertDialog === 'function') {
                                                    showAlertDialog({ title: 'Gagal', message: msg, tone: 'danger' });
                                                } else {
                                                    alert(msg);
                                                }
                                            }
                                        })
                                        .catch(() => {
                                            alert('Terjadi kesalahan koneksi saat menyimpan kebijakan.');
                                        })
                                        .finally(() => {
                                            if (btn) btn.disabled = false;
                                        });
                                        return false;
                                    }
                                    </script>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>

    <!-- Modal untuk Pemilihan Tipe Backup -->
    <div class="modal fade" id="backupTypeModal" tabindex="-1" aria-labelledby="backupTypeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title" id="backupTypeModalLabel">
                        <i class="fas fa-database text-primary"></i> Pilih Jenis Backup
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="d-grid gap-2">
                        <a href="../../process_backup.php?action=backup&backup_type=structure" class="btn btn-outline-primary text-start">
                            <div>
                                <strong><i class="fas fa-table"></i> Struktur Saja</strong>
                                <div class="small text-muted">CREATE TABLE, tanpa data</div>
                            </div>
                        </a>
                        <a href="../../process_backup.php?action=backup&backup_type=full" class="btn btn-primary text-start">
                            <div>
                                <strong><i class="fas fa-database"></i> Backup Lengkap</strong>
                                <div class="small">Struktur + Semua Data</div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal untuk Restore Database -->
    <div class="modal fade" id="restoreModal" tabindex="-1" aria-labelledby="restoreModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title" id="restoreModalLabel">
                        <i class="fas fa-upload text-warning"></i> Restore Database
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="alert alert-warning mb-3">
                        <i class="fas fa-exclamation-triangle"></i> <strong>Perhatian!</strong> Proses ini akan menghapus semua data saat ini dan menggantinya dengan data dari file backup.
                    </div>
                    <form method="post" action="../../process_backup.php" enctype="multipart/form-data" id="restoreForm">
                        <div class="mb-3">
                            <label for="backupFileRestore" class="form-label small"><strong>Pilih File Backup (.sql)</strong></label>
                            <input class="form-control form-control-sm" type="file" id="backupFileRestore" name="backupFile" accept=".sql" required>
                            <small class="text-muted d-block mt-2">
                                <i class="fas fa-info-circle"></i> Hanya file .sql yang dapat di-restore. Pastikan file backup dari toko ini.
                            </small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" form="restoreForm" class="btn btn-warning btn-sm">
                        <i class="fas fa-upload"></i> Restore Sekarang
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal Pairing Android Bluetooth Printer (Kode Sekali Pakai + QR) -->
    <div class="modal fade" id="androidBtPairingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 15px 35px rgba(0,0,0,0.2);">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);">
                    <h6 class="modal-title mb-0 fw-bold"><i class="fab fa-bluetooth-b me-2"></i> Hubungkan HP Android Printer</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center p-4">
                    <div id="androidBtPairingQrBox" class="d-flex justify-content-center mb-3"></div>
                    <div class="small text-muted mb-1">Kode Pairing Sekali Pakai (Berlaku: <strong id="androidBtPairingCountdown">10:00</strong>)</div>
                    <div class="p-2 rounded bg-light border mb-3">
                        <span id="androidBtPairingCodeText" class="fs-3 fw-bold font-monospace text-primary" style="letter-spacing: 4px;">--------</span>
                    </div>
                    <div class="mb-3 text-start">
                        <label class="form-label small fw-bold text-muted mb-1">Alamat Server POS</label>
                        <input type="text" class="form-control form-control-sm font-monospace bg-light" id="androidBtPairingServerUrl" readonly value="">
                    </div>
                    <div id="androidBtPairingStatusText" class="alert alert-info py-2 px-3 small mb-0">
                        Siapkan aplikasi <strong>POS Universal Bluetooth Printer</strong> di HP Android Anda.
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="AndroidBluetoothClient.startPairingFlow()">
                        <i class="fas fa-redo me-1"></i> Buat Ulang Kode
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap Bundle JS -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    
    <!-- Common JS -->
    <script src="../../assets/js/common.js"></script>

    <!-- POS Base URL & Tenant/Store Scope for JS -->
    <script>
        window.POS_BASE_URL = <?php echo json_encode($base_url ?? '/pos'); ?>;
        window.CSRF_TOKEN = <?php echo json_encode($csrfTokenValue ?? ''); ?>;
        window.POS_CURRENT_TENANT_ID = <?php echo (int)getCurrentTenantId(); ?>;
        window.POS_CURRENT_STORE_ID = <?php echo (int)getCurrentStoreId(); ?>;
        window.POS_TENANT_ID = window.POS_CURRENT_TENANT_ID;
        window.POS_STORE_ID = window.POS_CURRENT_STORE_ID;
        window.POS_CURRENT_STORE_NAME = <?php echo json_encode((string)($settings['nama_toko'] ?? ($_SESSION['active_store_name'] ?? ''))); ?>;
    </script>
    
    <!-- Settings Module JS (Modular Design) -->
    <script src="../../assets/js/modules/settings.js?v=<?php echo time(); ?>"></script>
    
    <!-- Printer Layout Preview JS - Live preview untuk setting ukran kertas & margin -->
    <script src="../../assets/js/printer-layout-preview.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <script src="../../assets/vendor/qz-tray/qz-tray-config.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/settings/windows-printer-agent.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/print-service-client.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/settings/printer-manager.js?v=<?php echo time(); ?>"></script>
    <script>
        function escapeSettingsHtml(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        async function checkLivePrinterStatus() {
            var panel = document.getElementById('livePrinterStatusPanel');
            var tbody = document.getElementById('recentPrintJobsBody');
            if (!panel || typeof PrintServiceClient === 'undefined') return;
            panel.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memeriksa status...';
            await PrintServiceClient.testConnection(function(ok, data) {
                if (!ok || !data) {
                    panel.innerHTML = '<span class="badge bg-danger me-1">Print Service Offline</span> Tidak dapat terhubung ke endpoint print service.';
                    return;
                }
                var prBadge = data.printer_installed
                    ? '<span class="badge bg-success me-2"><i class="fas fa-check-circle me-1"></i>Printer Windows: ' + escapeSettingsHtml(data.printer_name || '-') + '</span>'
                    : '<span class="badge bg-warning text-dark me-2"><i class="fas fa-triangle-exclamation me-1"></i>Printer Windows: ' + escapeSettingsHtml(data.printer_name || 'Belum dipilih') + '</span>';
                var lanBadge = data.lan_printer_ip
                    ? (data.lan_reachable
                        ? '<span class="badge bg-success me-2">LAN OK (' + escapeSettingsHtml(data.lan_printer_ip) + ')</span>'
                        : '<span class="badge bg-danger me-2">LAN Offline (' + escapeSettingsHtml(data.lan_printer_ip) + ')</span>')
                    : '';
                var btBadge = '';
                if (data.android_bluetooth_device) {
                    var btDev = data.android_bluetooth_device;
                    btBadge = btDev.is_online && btDev.connection_status === 'connected'
                        ? '<span class="badge bg-success me-2"><i class="fab fa-bluetooth-b me-1"></i>Android BT Aktif: ' + escapeSettingsHtml(btDev.printer_name || btDev.device_name) + '</span>'
                        : '<span class="badge bg-info text-dark me-2"><i class="fab fa-bluetooth-b me-1"></i>Android BT: ' + escapeSettingsHtml((btDev.device_name || '-') + ' (' + btDev.connection_status + ')') + '</span>';
                }
                panel.innerHTML = '<span class="badge bg-primary me-2">Print Service Aktif (' + escapeSettingsHtml(data.os) + ')</span>' + prBadge + lanBadge + btBadge;
                if (tbody && Array.isArray(data.recent_jobs)) {
                    if (!data.recent_jobs.length) {
                        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">Belum ada riwayat cetak.</td></tr>';
                    } else {
                        tbody.innerHTML = data.recent_jobs.map(function(j) {
                            var bCls = j.status === 'success'
                                ? 'bg-success'
                                : (j.status === 'failed' ? 'bg-danger' : (j.status === 'uncertain' ? 'bg-warning text-dark' : 'bg-info text-dark'));
                            var act = '-';
                            if (j.status === 'failed') {
                                act = '<button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="retryPrintJobFromSettings(\'' + escapeSettingsHtml(j.job_uid) + '\', false)">Retry</button>';
                            } else if (j.status === 'uncertain') {
                                act = '<button type="button" class="btn btn-outline-warning btn-sm py-0 px-2" onclick="retryPrintJobFromSettings(\'' + escapeSettingsHtml(j.job_uid) + '\', true)" title="' + escapeSettingsHtml(j.uncertain_reason || 'Status belum pasti') + '">Cetak Ulang Manual</button>';
                            }
                            return '<tr><td data-label="Struk / Tipe"><code>' + escapeSettingsHtml(j.nomor_struk || j.job_type) + '</code></td><td data-label="Target">' + escapeSettingsHtml(j.printer_name || j.target_mode) + '</td><td data-label="Status"><span class="badge ' + bCls + '">' + escapeSettingsHtml(j.status) + '</span></td><td data-label="Waktu">' + escapeSettingsHtml(j.created_at || '') + '</td><td data-label="Aksi">' + act + '</td></tr>';
                        }).join('');
                    }
                }
            });
            if (window.AndroidBluetoothClient) {
                window.AndroidBluetoothClient.refreshDevices();
            }
        }

        async function runSilentTestPrint() {
            var btn = document.getElementById('btnRunSilentTestPrint');
            if (btn) btn.disabled = true;
            try {
                var res = await PrintServiceClient.testPrint();
                if (res && res.success) {
                    alert(res.message || '✅ Tes cetak silent berhasil dikirim ke printer!');
                } else {
                    alert('❌ Tes cetak gagal: ' + ((res && res.error) || 'Printer offline / tidak ditemukan'));
                }
                checkLivePrinterStatus();
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function retryPrintJobFromSettings(jobUid, isUncertain) {
            if (isUncertain) {
                if (!confirm('Hasil cetak job ini belum pasti (koneksi terputus saat kirim). Pastikan kertas tidak tercetak sebelum Cetak Ulang Manual agar tidak tercetak ganda. Lanjutkan?')) {
                    return;
                }
            }
            var res = await PrintServiceClient.retryJob(jobUid, { confirmReprintUncertain: !!isUncertain });
            if (res && res.success) {
                alert(res.message || '✅ Cetak ulang job berhasil!');
            } else {
                alert('❌ Retry gagal: ' + ((res && res.error) || 'Error'));
            }
            checkLivePrinterStatus();
        }

        document.addEventListener('DOMContentLoaded', function() {
            if (window.AndroidBluetoothClient) {
                window.AndroidBluetoothClient.initSettingsPanel();
            }
            checkLivePrinterStatus();
        });
    </script>
    
    <!-- Initialize Settings Module -->
    <script>
        // Pass PHP values to JavaScript
        initSettings(
            <?php echo json_encode($settings['nama_printer_kecil'] ?? ($settings['nama_printer_penjualan'] ?? ($settings['nama_printer_besar'] ?? ''))); ?>
        );

        function openMobileSettingCategory(mainTab, subTabId, innerPillId, titleText) {
            var catList = document.getElementById('mobileSettingsCategoryList');
            var contentCol = document.getElementById('settingsContentCol');
            var backBar = document.getElementById('mobileSettingsBackBar');
            var titleEl = document.getElementById('mobileSettingsActiveTitle');

            if (subTabId) {
                var trigger = document.getElementById(subTabId);
                if (trigger && window.bootstrap && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(trigger).show();
                }
            }
            if (innerPillId) {
                var pillTrigger = document.getElementById(innerPillId);
                if (pillTrigger && window.bootstrap && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(pillTrigger).show();
                }
            }

            showTab(mainTab);

            var menuButtons = document.querySelectorAll('.settings-primary-nav .list-group-item');
            menuButtons.forEach(function(btn) {
                btn.classList.remove('active');
                if (btn.getAttribute('onclick') && btn.getAttribute('onclick').indexOf("showTab('" + mainTab + "'") !== -1) {
                    btn.classList.add('active');
                }
            });

            if (window.innerWidth < 768) {
                if (catList) catList.style.display = 'none';
                if (contentCol) contentCol.style.display = 'block';
                if (backBar) backBar.style.display = 'flex';
                if (titleEl && titleText) titleEl.textContent = titleText;
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        function backToMobileSettingsMenu() {
            var catList = document.getElementById('mobileSettingsCategoryList');
            var contentCol = document.getElementById('settingsContentCol');
            var backBar = document.getElementById('mobileSettingsBackBar');
            if (window.innerWidth < 768) {
                if (catList) catList.style.display = 'block';
                if (contentCol) contentCol.style.display = 'none';
                if (backBar) backBar.style.display = 'none';
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        (function() {
            var params = new URLSearchParams(window.location.search);
            var tab = params.get('tab');

            if (tab === 'user') {
                openMobileSettingCategory('aplikasi', 'user-tab', null, 'Hak Akses Pengguna');
            } else if (tab === 'poin') {
                openMobileSettingCategory('poin', null, null, 'Pengaturan Poin');
            } else if (tab === 'pajak') {
                openMobileSettingCategory('pajak', null, null, 'Pengaturan Pajak');
            } else if (tab === 'printer') {
                openMobileSettingCategory('aplikasi', 'printer-tab', 'printer-setup-tab', 'Printer & Bluetooth');
            } else if (tab === 'printer-layout') {
                openMobileSettingCategory('aplikasi', 'printer-tab', 'printer-layout-tab', 'Layout Printer Struk');
            } else if (tab === 'toko') {
                openMobileSettingCategory('aplikasi', 'toko-tab', null, 'Pengaturan Toko');
            } else if (tab === 'backup') {
                openMobileSettingCategory('aplikasi', 'backup-tab', null, 'Backup & Restore');
            } else if (tab === 'stok') {
                openMobileSettingCategory('stok', null, null, 'Pengaturan Stok');
            } else if (tab === 'keamanan') {
                openMobileSettingCategory('keamanan', null, null, 'Keamanan & Password');
            } else if (tab === 'offline') {
                openMobileSettingCategory('aplikasi', 'offline-tab', null, 'Transaksi Offline');
            } else {
                // Default mobile entry: show vertical category menu first so touching any section is 1-tap
                if (window.innerWidth < 768) {
                    backToMobileSettingsMenu();
                }
            }

            window.addEventListener('resize', function() {
                var contentCol = document.getElementById('settingsContentCol');
                var catList = document.getElementById('mobileSettingsCategoryList');
                if (window.innerWidth >= 768) {
                    if (contentCol) contentCol.style.display = 'block';
                } else if (catList && catList.style.display !== 'none') {
                    if (contentCol) contentCol.style.display = 'none';
                }
            });

            hitungSimulasiPoin();
            hitungSimulasiPajak();
        })();

        function hitungSimulasiPajak() {
            var out = document.getElementById('sim_pajak_output');
            if (!out) return;
            var modal = Math.max(0, window.POSRupiah ? window.POSRupiah.parse(document.getElementById('sim_modal_input')?.value || 0) : parseFloat(document.getElementById('sim_modal_input')?.value || 0));
            var buyActive = !!document.getElementById('pajak_pembelian_aktif')?.checked;
            var buyRate = buyActive ? Math.max(0, parseFloat(document.getElementById('pajak_pembelian_persen')?.value || 0)) : 0;
            var buyIncl = (document.getElementById('pajak_pembelian_inklusif')?.value === '1');

            var modalAfterTax = modal;
            var buyTax = 0;
            if (buyRate > 0) {
                if (buyIncl) {
                    var pre = modal / (1 + buyRate / 100);
                    buyTax = Math.round(modal - pre);
                    modalAfterTax = Math.round(modal);
                } else {
                    buyTax = Math.round(modal * (buyRate / 100));
                    modalAfterTax = Math.round(modal + buyTax);
                }
            }

            var sellActive = !!document.getElementById('pajak_penjualan_aktif')?.checked;
            var sellRate = sellActive ? Math.max(0, parseFloat(document.getElementById('pajak_penjualan_persen')?.value || 0)) : 0;
            var sellIncl = (document.getElementById('pajak_penjualan_inklusif')?.value === '1');

            var defaultSell = modalAfterTax;
            var dpp = defaultSell;
            var sellTax = 0;
            var totalBayar = defaultSell;
            if (sellRate > 0) {
                if (sellIncl) {
                    dpp = Math.round(defaultSell / (1 + sellRate / 100));
                    sellTax = Math.round(defaultSell - dpp);
                    totalBayar = defaultSell;
                } else {
                    dpp = defaultSell;
                    sellTax = Math.round(dpp * (sellRate / 100));
                    totalBayar = dpp + sellTax;
                }
            }

            out.innerHTML = 'Pajak Modal (' + buyRate + '%): <strong>Rp ' + buyTax.toLocaleString('id-ID') + '</strong> &rarr; Harga Jual Default: <strong class="text-primary">Rp ' + defaultSell.toLocaleString('id-ID') + '</strong><br>' +
                'DPP Penjualan: <strong>Rp ' + dpp.toLocaleString('id-ID') + '</strong> | Pajak Penjualan (' + sellRate + '% ' + (sellIncl ? 'Inclusive' : 'Exclusive') + '): <strong>Rp ' + sellTax.toLocaleString('id-ID') + '</strong> &rarr; Total Bayar: <strong class="text-success">Rp ' + totalBayar.toLocaleString('id-ID') + '</strong>';
        }

        function hitungSimulasiPoin() {
            var belanjaInput = document.getElementById('simulasi_belanja');
            var aktifInput = document.getElementById('poin_aktif');
            var kelipatanInput = document.getElementById('poin_kelipatan');
            var didapatInput = document.getElementById('poin_didapat');
            var minTransInput = document.getElementById('poin_min_transaksi');
            var nilaiRupiahInput = document.getElementById('poin_nilai_rupiah');

            if (!belanjaInput) return;

            var belanja = parseFloat(belanjaInput.value) || 0;
            var aktif = aktifInput ? aktifInput.checked : true;
            var kelipatan = Math.max(1, parseFloat(kelipatanInput ? kelipatanInput.value : 10000) || 10000);
            var rate = Math.max(1, parseFloat(didapatInput ? didapatInput.value : 1) || 1);
            var minTrans = Math.max(0, parseFloat(minTransInput ? minTransInput.value : 0) || 0);
            var rupiahRate = Math.max(1, parseFloat(nilaiRupiahInput ? nilaiRupiahInput.value : 100) || 100);

            var hasilPoinEl = document.getElementById('simulasi_hasil_poin');
            var hasilRupiahEl = document.getElementById('simulasi_hasil_rupiah');

            if (!aktif || belanja < minTrans) {
                if (hasilPoinEl) hasilPoinEl.textContent = '0 Poin' + (!aktif ? ' (Sistem Nonaktif)' : ' (Di Bawah Min. Belanja)');
                if (hasilRupiahEl) hasilRupiahEl.textContent = '0';
                return;
            }

            var poin = Math.floor(belanja / kelipatan) * rate;
            var rupiah = poin * rupiahRate;

            if (hasilPoinEl) hasilPoinEl.textContent = poin.toLocaleString('id-ID') + ' Poin';
            if (hasilRupiahEl) hasilRupiahEl.textContent = rupiah.toLocaleString('id-ID');
        }

        function generateKioskShortcuts() {
            var btn = document.getElementById('btnCreateKioskShortcut');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Membuat Shortcut...';
            }
            fetch('create_kiosk_shortcut.php')
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    if (data && data.success) {
                        alert(data.message || 'Shortcut berhasil dibuat di Desktop!');
                    } else {
                        alert('Gagal membuat shortcut: ' + (data.error || 'Terjadi kesalahan'));
                    }
                })
                .catch(function(err) {
                    alert('Gagal menghubungi server: ' + err.message);
                })
                .finally(function() {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-desktop me-1"></i> Buat Shortcut Kiosk di Desktop';
                    }
                });
        }

        document.addEventListener('DOMContentLoaded', function() {
            var btnCheck = document.getElementById('btnPosCheckUpdate');
            var btnApply = document.getElementById('btnPosApplyUpdate');
            var badge = document.getElementById('posAppUpdateBadge');
            var msgEl = document.getElementById('posAppUpdateMsg');
            var srvVerEl = document.getElementById('posServerVer');
            var relEl = document.getElementById('posReleaseDate');

            function renderUpdState(res) {
                if (!res) return;
                if (res.server) {
                    if (srvVerEl) srvVerEl.textContent = res.server.app_version + ' (' + res.server.build_id + ')';
                    if (relEl) relEl.textContent = res.server.release_date || '-';
                }
                if (badge) {
                    if (!res.success) {
                        badge.className = 'badge bg-danger text-white';
                        badge.textContent = 'Gagal memeriksa';
                    } else if (res.has_update) {
                        badge.className = 'badge bg-warning text-dark';
                        badge.textContent = 'Pembaruan tersedia';
                        if (msgEl) msgEl.textContent = 'Versi baru tersedia di server. Klik "Perbarui Aplikasi Sekarang" untuk menerapkan.';
                    } else {
                        badge.className = 'badge bg-success text-white';
                        badge.textContent = 'Aplikasi sudah terbaru';
                        if (msgEl) msgEl.textContent = 'Aplikasi sudah menggunakan versi terbaru.';
                    }
                }
            }

            if (btnCheck) {
                btnCheck.addEventListener('click', function() {
                    if (!window.POSAppUpdater) return;
                    btnCheck.disabled = true;
                    if (badge) { badge.className = 'badge bg-secondary text-white'; badge.textContent = 'Memeriksa...'; }
                    window.POSAppUpdater.checkForUpdate({ autoPrompt: false }).then(renderUpdState).finally(function() { btnCheck.disabled = false; });
                });
            }
            if (btnApply) {
                btnApply.addEventListener('click', function() {
                    if (!window.POSAppUpdater) return;
                    btnApply.disabled = true;
                    if (badge) { badge.className = 'badge bg-info text-dark'; badge.textContent = 'Memperbarui...'; }
                    window.POSAppUpdater.applyUpdateNow();
                });
            }

            var btnSaveSess = document.getElementById('btnSaveSessionConfig');
            var btnDiag = document.getElementById('btnLoadSessionDiag');
            var diagOut = document.getElementById('sessionDiagOutput');
            if (btnSaveSess) {
                btnSaveSess.addEventListener('click', function() {
                    var fd = new FormData();
                    fd.append('action', 'save_settings');
                    fd.append('csrf_token', window.CSRF_TOKEN || '');
                    fd.append('idle_timeout_minutes', document.getElementById('sessIdleMinutes')?.value || '480');
                    fd.append('absolute_timeout_hours', document.getElementById('sessAbsHours')?.value || '24');
                    fetch((window.POS_BASE_URL || '') + '/api/session.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd
                    }).then(function(r) { return r.json(); }).then(function(res) {
                        var msg = (res && res.message) ? res.message : 'Gagal menyimpan pengaturan sesi.';
                        if (typeof showAlertDialog === 'function') showAlertDialog(msg, { tone: (res && res.success) ? 'success' : 'error' });
                        else alert(msg);
                    });
                });
            }
            if (btnDiag && diagOut) {
                btnDiag.addEventListener('click', function() {
                    fetch((window.POS_BASE_URL || '') + '/api/session.php?action=diagnostics', { cache: 'no-store', credentials: 'same-origin' })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            diagOut.style.display = 'block';
                            diagOut.textContent = JSON.stringify(res, null, 2);
                        });
                });
            }
        });
    </script>
</body>
</html>
