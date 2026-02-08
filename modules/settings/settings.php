<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once __DIR__ . '/../../config/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/settings/settings.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Tab Content Optimization */
        .tab-content {
            min-height: 400px;
            background: transparent;
        }

        .tab-pane {
            padding: 1rem 0;
        }

        .tab-pane .card {
            border: 1px solid #dee2e6;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .tab-pane .card-body {
            padding: 1rem;
        }

        .card {
            margin-bottom: 1rem;
        }

        .mb-3 {
            margin-bottom: 1rem !important;
        }

        .nav-tabs {
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #dee2e6;
        }

        .nav-tabs .nav-link {
            color: #495057;
            border: none;
            border-bottom: 3px solid transparent;
            padding: 0.75rem 1.5rem;
        }

        .nav-tabs .nav-link:hover {
            border-color: transparent;
            background-color: #f8f9fa;
        }

        .nav-tabs .nav-link.active {
            color: #0d6efd;
            background-color: transparent;
            border-bottom-color: #0d6efd;
        }

        h6 {
            margin-bottom: 1rem;
            font-weight: 600;
            color: #495057;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #212529;
        }

        .form-text {
            display: block;
            margin-top: 0.25rem;
            font-size: 0.875rem;
            color: #6c757d;
        }

        .form-control,
        .form-select {
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            padding: 0.5rem 0.75rem;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }

        /* Card in tab panes */
        .tab-pane .row .card {
            height: 100%;
        }

        .tab-pane .card-title {
            font-size: 1rem;
            font-weight: 600;
            color: #212529;
        }

        hr {
            margin: 1.5rem 0;
            border-color: #dee2e6;
        }

        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transition: transform 0.3s ease;
            z-index: 1000;
            overflow-y: auto;
        }

        .sidebar.hidden {
            transform: translateX(-250px);
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h4 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }

        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li {
            position: relative;
        }

        .sidebar-menu a {
            display: block;
            padding: 15px 20px;
            color: white;
            text-decoration: none;
            transition: background 0.3s ease;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255,255,255,0.1);
        }

        .sidebar-menu .dropdown-toggle {
            cursor: pointer;
            position: relative;
        }

        .sidebar-menu .dropdown-toggle::after {
            content: '\f107';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            float: right;
            transition: transform 0.3s ease;
        }

        .sidebar-menu .dropdown.open .dropdown-toggle::after {
            transform: rotate(180deg);
        }

        .sidebar-menu .dropdown-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            background: #5568d3;
            display: none;
        }

        .sidebar-menu .dropdown.open .dropdown-menu {
            display: block;
            background: #4a5bc5;
        }

        .sidebar-menu .dropdown-menu li {
            position: relative;
        }

        .sidebar-menu .dropdown-menu a {
            padding: 10px 20px 10px 40px;
            font-size: 14px;
            border-bottom: none;
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }

        .user-info {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .user-info span {
            font-weight: 600;
        }

        .user-info a {
            color: white;
            text-decoration: none;
            margin-left: 10px;
            transition: color 0.3s ease;
        }

        .user-info a:hover {
            color: #ffc107;
        }

        /* Main Content */
        .main-content {
            margin-left: 250px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            background: #f8f9fa;
            padding: 20px;
        }

        .main-content.full-width {
            margin-left: 0;
        }

        /* Top Navbar */
        .top-navbar {
            background: white;
            padding: 15px 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .top-navbar h2 {
            margin: 0;
            font-size: 24px;
            color: #495057;
        }

        .top-info {
            font-size: 14px;
            color: #6c757d;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .top-navbar h2 {
                font-size: 18px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <h2>Pengaturan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <!-- Alert Messages -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="container mt-4">
                <div class="alert alert-<?php echo $_SESSION['alert']['type']; ?> alert-dismissible fade show" role="alert">
                    <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                    <?php echo $_SESSION['alert']['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

    <div class="container mt-4 mb-4">
        <div class="row">
            <div class="col-md-3">
                <!-- Menu Pengaturan (Sidebar Kiri) -->
                <div class="list-group">
                    <button type="button" class="list-group-item list-group-item-action active" data-bs-toggle="list" onclick="showTab('keamanan')">
                        <i class="fas fa-lock"></i> Keamanan
                    </button>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('stok')">
                        <i class="fas fa-boxes"></i> Pengaturan Stok
                    </button>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                    <button type="button" class="list-group-item list-group-item-action" data-bs-toggle="list" onclick="showTab('aplikasi')">
                        <i class="fas fa-cog"></i> Pengaturan Aplikasi
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-9">
                <!-- Konten Pengaturan -->
                
                <!-- Tab: Keamanan -->
                <div id="keamanan" class="settings-tab active">
                    <div class="card">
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

                <!-- Tab: Pengaturan Aplikasi (Admin Only) -->
                <?php if ($_SESSION['role'] === 'admin'): 
                    // Fetch current settings
                    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
                    $settings_result = $conn->query($settings_query);
                    $settings = $settings_result->fetch_assoc() ?? [
                        'nama_toko' => 'PJB PUSAT JAJANAN BOGOR',
                        'alamat_toko' => 'Jl. Veteran III Tapos Citapen . jembatan citapen',
                        'no_tlp_toko' => '',
                        'footer_struk' => 'Terima Kasih Atas Kunjungannya',
                        'gunakan_berat' => 0,
                        'mode_pembulatan' => 'none'
                    ];
                ?>
                <div id="aplikasi" class="settings-tab" style="display: none;">
                    <div class="card">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="fas fa-cog"></i> Pengaturan Aplikasi</h5>
                        </div>
                        <div class="card-body">
                            <!-- Tab Navigation -->
                            <ul class="nav nav-tabs mb-3" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="toko-tab" data-bs-toggle="tab" data-bs-target="#toko-content" type="button" role="tab" aria-controls="toko-content" aria-selected="true">
                                        <i class="fas fa-store"></i> Pengaturan Toko
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="printer-tab" data-bs-toggle="tab" data-bs-target="#printer-content" type="button" role="tab" aria-controls="printer-content" aria-selected="false">
                                        <i class="fas fa-print"></i> Pengaturan Printer
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup-content" type="button" role="tab" aria-controls="backup-content" aria-selected="false">
                                        <i class="fas fa-database"></i> Backup & Restore
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="user-tab" data-bs-toggle="tab" data-bs-target="#user-content" type="button" role="tab" aria-controls="user-content" aria-selected="false">
                                        <i class="fas fa-users"></i> Manajemen Pengguna
                                    </button>
                                </li>
                            </ul>

                            <!-- Tab Content -->
                            <div class="tab-content">
                                <!-- Tab: Pengaturan Toko -->
                                <div class="tab-pane fade show active" id="toko-content" role="tabpanel" aria-labelledby="toko-tab">
                                    <form method="post" action="../../process_app_settings.php">
                                    <h6 class="mb-3"><i class="fas fa-edit"></i> Edit Informasi Toko</h6>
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
                                <div class="tab-pane fade" id="printer-content" role="tabpanel" aria-labelledby="printer-tab">
                                    <h6 class="mb-3"><i class="fas fa-print"></i> Pengaturan Ukuran Kertas Printer</h6>
                                    <form method="post" action="../../process_app_settings.php">
                                        <div class="row">
                                            <!-- Kolom Kiri -->
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="nama_printer_penjualan" class="form-label">Nama Printer untuk Penjualan</label>
                                                    <select class="form-select" id="nama_printer_penjualan" name="nama_printer_penjualan">
                                                        <option value="">-- Memuat daftar printer --</option>
                                                    </select>
                                                    <div class="form-text">Pilih printer yang terinstall di komputer untuk struk penjualan</div>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="printer_penjualan" class="form-label">Ukuran Kertas Penjualan</label>
                                                    <select class="form-select" id="printer_penjualan" name="printer_penjualan">
                                                        <option value="58" <?php echo ($settings['printer_penjualan'] ?? '58') === '58' ? 'selected' : ''; ?>>58 mm (Thermal Printer Kecil)</option>
                                                        <option value="65" <?php echo ($settings['printer_penjualan'] ?? '58') === '65' ? 'selected' : ''; ?>>65 mm (Thermal Printer Medium)</option>
                                                        <option value="80" <?php echo ($settings['printer_penjualan'] ?? '58') === '80' ? 'selected' : ''; ?>>80 mm (Thermal Printer Besar)</option>
                                                    </select>
                                                    <div class="form-text">Ukuran kertas untuk struk penjualan</div>
                                                </div>
                                            </div>
                                            
                                            <!-- Kolom Kanan -->
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="nama_printer_laporan" class="form-label">Nama Printer untuk Laporan & Pembelian</label>
                                                    <select class="form-select" id="nama_printer_laporan" name="nama_printer_laporan">
                                                        <option value="">-- Memuat daftar printer --</option>
                                                    </select>
                                                    <div class="form-text">Pilih printer yang terinstall di komputer untuk laporan dan pembelian</div>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="printer_laporan" class="form-label">Ukuran Kertas Laporan</label>
                                                    <select class="form-select" id="printer_laporan" name="printer_laporan">
                                                        <option value="58" <?php echo ($settings['printer_laporan'] ?? 'A4') === '58' ? 'selected' : ''; ?>>58 mm (Thermal Printer)</option>
                                                        <option value="65" <?php echo ($settings['printer_laporan'] ?? 'A4') === '65' ? 'selected' : ''; ?>>65 mm (Thermal Printer Medium)</option>
                                                        <option value="80" <?php echo ($settings['printer_laporan'] ?? 'A4') === '80' ? 'selected' : ''; ?>>80 mm (Thermal Printer)</option>
                                                        <option value="A4" <?php echo ($settings['printer_laporan'] ?? 'A4') === 'A4' ? 'selected' : ''; ?>>A4 (Kertas Standar)</option>
                                                    </select>
                                                    <div class="form-text">Ukuran kertas untuk semua laporan dan struk pembelian</div>
                                                </div>
                                            </div>
                                        </div>
                                        <hr>
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-save"></i> Simpan Pengaturan Printer
                                            </button>
                                            <button type="reset" class="btn btn-secondary">
                                                <i class="fas fa-undo"></i> Reset
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                
                                <!-- Tab: Backup & Restore -->
                                <div class="tab-pane fade" id="backup-content" role="tabpanel" aria-labelledby="backup-tab">
                                    <h6 class="mb-2"><i class="fas fa-database"></i> Backup & Restore Database</h6>
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body p-3">
                                                    <h6 class="card-title mb-2"><i class="fas fa-download"></i> Backup Database</h6>
                                                    <p class="card-text text-muted small mb-2">Download backup database aplikasi ke komputer Anda</p>
                                                    <a href="../../backup.php" class="btn btn-sm btn-info">
                                                        <i class="fas fa-download"></i> Backup Database
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body p-3">
                                                    <h6 class="card-title mb-2"><i class="fas fa-upload"></i> Restore Database</h6>
                                                    <p class="card-text text-muted small mb-2">Kembalikan database dari file backup</p>
                                                    <p class="text-warning small mb-0"><i class="fas fa-exclamation-triangle"></i> Hati-hati: Proses ini akan menimpa data saat ini</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tab: Manajemen Pengguna -->
                                <div class="tab-pane fade" id="user-content" role="tabpanel" aria-labelledby="user-tab">
                                    <h6 class="mb-2"><i class="fas fa-users"></i> Kelola Pengguna Aplikasi</h6>
                                    <p class="text-muted small mb-2">Kelola pengguna dan izin akses aplikasi POS</p>
                                    <a href="../../users.php" class="btn btn-success">
                                        <i class="fas fa-users"></i> Kelola Pengguna
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>

    </div>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        // Store current printer values from PHP
        const currentPrinterPenjualan = <?php echo json_encode($settings['nama_printer_penjualan'] ?? ''); ?>;
        const currentPrinterLaporan = <?php echo json_encode($settings['nama_printer_laporan'] ?? ''); ?>;
        
        // Load printer list on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadPrinterList();
        });
        
        function loadPrinterList() {
            fetch('get_printers.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.printers && data.printers.length > 0) {
                        populatePrinterDropdown('nama_printer_penjualan', data.printers, currentPrinterPenjualan);
                        populatePrinterDropdown('nama_printer_laporan', data.printers, currentPrinterLaporan);
                        
                        if (data.fallback) {
                            console.warn('Menggunakan daftar printer fallback (tidak bisa membaca dari sistem)');
                        }
                    } else {
                        console.error('Gagal memuat daftar printer:', data.error || 'Unknown error');
                        // Use fallback options
                        const fallbackPrinters = [
                            'Microsoft Print to PDF',
                            'EPSON TM-T82',
                            'EPSON TM-U220',
                            'Brother',
                            'Canon PIXMA',
                            'HP LaserJet'
                        ];
                        populatePrinterDropdown('nama_printer_penjualan', fallbackPrinters, currentPrinterPenjualan);
                        populatePrinterDropdown('nama_printer_laporan', fallbackPrinters, currentPrinterLaporan);
                    }
                })
                .catch(error => {
                    console.error('Error loading printers:', error);
                    // Use fallback
                    const fallbackPrinters = [
                        'Microsoft Print to PDF',
                        'EPSON TM-T82',
                        'EPSON TM-U220',
                        'Brother',
                        'Canon PIXMA',
                        'HP LaserJet'
                    ];
                    populatePrinterDropdown('nama_printer_penjualan', fallbackPrinters, currentPrinterPenjualan);
                    populatePrinterDropdown('nama_printer_laporan', fallbackPrinters, currentPrinterLaporan);
                });
        }
        
        function populatePrinterDropdown(selectId, printers, selectedValue) {
            const select = document.getElementById(selectId);
            if (!select) return;
            
            // Clear existing options
            select.innerHTML = '';
            
            // Add empty option
            const emptyOption = document.createElement('option');
            emptyOption.value = '';
            emptyOption.textContent = '-- Pilih Printer --';
            select.appendChild(emptyOption);
            
            // Add printer options
            printers.forEach(printer => {
                const option = document.createElement('option');
                option.value = printer;
                option.textContent = printer;
                if (printer === selectedValue) {
                    option.selected = true;
                }
                select.appendChild(option);
            });
            
            // If current value not in list, add it as selected
            if (selectedValue && !printers.includes(selectedValue)) {
                const customOption = document.createElement('option');
                customOption.value = selectedValue;
                customOption.textContent = selectedValue + ' (Custom)';
                customOption.selected = true;
                select.appendChild(customOption);
            }
        }
        
        function showTab(tabName) {
            // Hide all tabs
            const tabs = document.querySelectorAll('.settings-tab');
            tabs.forEach(tab => tab.style.display = 'none');
            
            // Show selected tab
            const selectedTab = document.getElementById(tabName);
            if (selectedTab) {
                selectedTab.style.display = 'block';
            }
            
            // Update active button
            const buttons = document.querySelectorAll('.list-group-item');
            buttons.forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
        }
    </script>
    <script src="../../assets/js/common.js"></script>
    <!-- QZ Tray untuk printer thermal - dinonaktifkan untuk mode offline -->
    <!-- Jika ingin menggunakan printer thermal, download qz-tray.js ke assets/vendor/ -->
    <!-- <script src="https://cdn.jsdelivr.net/npm/qz-tray@2.1.0/qz-tray.js"></script> -->
    <script src="../../assets/js/modules/settings/printer-agent.js"></script>
    <script src="../../assets/js/modules/settings/settings.js"></script>
</body>
</html>
