<?php
session_start();

if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'settings'
enforceMenuAccess($conn, 'settings');

require_once dirname(__DIR__, 2) . '/config/printers/transaction_layout.php';
require_once dirname(__DIR__, 2) . '/helpers/printer_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/feature_migration_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/csrf_helper.php';

ensureTaxBundlePrintSchema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie(false);
    $tenantId = requireValidTenantContext(false);
    $storeId = (int)getCurrentStoreId();
    if ($storeId <= 0) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Konteks toko aktif tidak valid. Silakan pilih toko yang benar.'
        ];
        header('Location: ../../modules/settings/settings.php');
        exit;
    }

    // Pastikan baris pengaturan untuk (tenant_id, store_id) aktif ada
    $activeSettingsId = 0;
    $chkSet = $conn->prepare("SELECT id FROM pengaturan WHERE tenant_id = ? AND store_id = ? ORDER BY id ASC LIMIT 1");
    if ($chkSet) {
        $chkSet->bind_param("ii", $tenantId, $storeId);
        $chkSet->execute();
        $resSet = $chkSet->get_result();
        if ($resSet && $rowSet = $resSet->fetch_assoc()) {
            $activeSettingsId = (int)$rowSet['id'];
        }
        $chkSet->close();
    }
    if ($activeSettingsId <= 0) {
        $insSet = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, footer_struk) VALUES (?, ?, 'Kasir POS', 'Terima Kasih Atas Kunjungannya')");
        if ($insSet) {
            $insSet->bind_param("ii", $tenantId, $storeId);
            if ($insSet->execute()) {
                $activeSettingsId = (int)$conn->insert_id;
            }
            $insSet->close();
        }
    }

    // BAGIAN: Handle Pengaturan Pajak (Pembelian/Modal & Penjualan) & Kebijakan Stok
    if (isset($_POST['save_tax_settings'])) {
        if (!hasSettingsPermission($conn, 'settings_view')) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Anda tidak memiliki izin mengubah pengaturan pajak & stok.'];
            header('Location: ../../modules/settings/settings.php');
            exit;
        }
        $pajak_pembelian_aktif = isset($_POST['pajak_pembelian_aktif']) ? 1 : 0;
        $pajak_pembelian_persen = max(0, min(100, (float)($_POST['pajak_pembelian_persen'] ?? 0)));
        $pajak_pembelian_inklusif = ((int)($_POST['pajak_pembelian_inklusif'] ?? 0) === 1) ? 1 : 0;

        $pajak_penjualan_aktif = isset($_POST['pajak_penjualan_aktif']) ? 1 : 0;
        $pajak_penjualan_persen = max(0, min(100, (float)($_POST['pajak_penjualan_persen'] ?? 11)));
        $pajak_penjualan_inklusif = ((int)($_POST['pajak_penjualan_inklusif'] ?? 0) === 1) ? 1 : 0;
        $allow_negative_stock = isset($_POST['allow_negative_stock']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE pengaturan SET
            pajak_pembelian_aktif = ?,
            pajak_pembelian_persen = ?,
            pajak_pembelian_inklusif = ?,
            pajak_penjualan_aktif = ?,
            pajak_penjualan_persen = ?,
            pajak_penjualan_inklusif = ?,
            allow_negative_stock = ?
            WHERE id = ? AND tenant_id = ? AND store_id = ?");

        if ($stmt) {
            $stmt->bind_param(
                'idiidiiiii',
                $pajak_pembelian_aktif,
                $pajak_pembelian_persen,
                $pajak_pembelian_inklusif,
                $pajak_penjualan_aktif,
                $pajak_penjualan_persen,
                $pajak_penjualan_inklusif,
                $allow_negative_stock,
                $activeSettingsId,
                $tenantId,
                $storeId
            );
            if ($stmt->execute()) {
                $_SESSION['alert'] = [
                    'type' => 'success',
                    'message' => 'Pengaturan pajak pembelian, pajak penjualan, dan kebijakan stok berhasil disimpan!'
                ];
            } else {
                $_SESSION['alert'] = [
                    'type' => 'danger',
                    'message' => 'Gagal menyimpan pengaturan pajak: ' . $stmt->error
                ];
            }
            $stmt->close();
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error prepare statement pajak: ' . $conn->error
            ];
        }

        header('Location: ../../modules/settings/settings.php?tab=pajak');
        exit;
    }

    // BAGIAN: Handle Pengaturan Poin Pelanggan (Loyalty Points)
    if (isset($_POST['save_point_settings'])) {
        require_once dirname(__DIR__, 2) . '/helpers/point_helper.php';
        ensurePointSchema($conn);

        $poin_aktif = isset($_POST['poin_aktif']) ? 1 : 0;
        $poin_kelipatan = max(1, (int)($_POST['poin_kelipatan'] ?? 10000));
        $poin_didapat = max(1, (int)($_POST['poin_didapat'] ?? 1));
        $poin_min_transaksi = max(0, (int)($_POST['poin_min_transaksi'] ?? 0));
        $poin_nilai_rupiah = max(1, (int)($_POST['poin_nilai_rupiah'] ?? 100));

        $stmt = $conn->prepare("UPDATE pengaturan SET 
            poin_aktif = ?, 
            poin_kelipatan = ?, 
            poin_didapat = ?, 
            poin_min_transaksi = ?, 
            poin_nilai_rupiah = ? 
            WHERE id = ? AND tenant_id = ? AND store_id = ?");

        if ($stmt) {
            $stmt->bind_param('iiiiiiii', $poin_aktif, $poin_kelipatan, $poin_didapat, $poin_min_transaksi, $poin_nilai_rupiah, $activeSettingsId, $tenantId, $storeId);
            if ($stmt->execute()) {
                $_SESSION['alert'] = [
                    'type' => 'success',
                    'message' => 'Pengaturan sistem poin pelanggan berhasil disimpan!'
                ];
            } else {
                $_SESSION['alert'] = [
                    'type' => 'danger',
                    'message' => 'Gagal menyimpan pengaturan poin: ' . $stmt->error
                ];
            }
            $stmt->close();
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error prepare statement: ' . $conn->error
            ];
        }

        header('Location: ../../modules/settings/settings.php?tab=poin');
        exit;
    }

    // BAGIAN: Handle Printer Layout Settings (Margin, Ukuran Kertas, Font)
    // FUNGSI: Update margin, ukuran kertas, font size & weight untuk printer transaksi
    // SINKRONISASI: Setting ini digunakan di reprint transaksi juga
    $is_printer_layout = isset($_POST['kertas_print_width']) || isset($_POST['margin_print_top']) || 
                         isset($_POST['margin_print_bottom']) || isset($_POST['margin_print_left']) || 
                         isset($_POST['margin_print_right']) || isset($_POST['head_font_size']) ||
                         isset($_POST['head_font_weight']) || isset($_POST['head_font_family']) ||
                         isset($_POST['footer_font_size']) || isset($_POST['footer_font_weight']) || isset($_POST['footer_font_family']) ||
                         isset($_POST['info_font_size']) || isset($_POST['info_font_weight']) || isset($_POST['info_font_family']) ||
                         isset($_POST['product_font_size']) || isset($_POST['product_font_weight']) || isset($_POST['product_font_family']) ||
                         isset($_POST['qty_font_size']) || isset($_POST['qty_font_weight']) || isset($_POST['qty_font_family']);
    
    if ($is_printer_layout && !isset($_POST['nama_toko'])) {
        if (!hasSettingsPermission($conn, 'settings_printer_layout')) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Anda tidak memiliki izin mengubah layout printer.'];
            header('Location: ../../modules/settings/settings.php?tab=aplikasi');
            exit;
        }
        // Ensure migration columns exist
        require_once dirname(__DIR__, 2) . '/app/root-php/migrate_add_printer_layout.php';
        
        // Ambil dan validasi input - Layout (margin & ukuran)
        $kertas_width = validatePaperWidth($_POST['kertas_print_width'] ?? 58);
        $margin_top = validateMargin($_POST['margin_print_top'] ?? 1.5);
        $margin_bottom = validateMargin($_POST['margin_print_bottom'] ?? 1.5);
        $margin_left = validateMargin($_POST['margin_print_left'] ?? 0);
        $margin_right = validateMargin($_POST['margin_print_right'] ?? 0);
        
        // Ambil dan validasi input - Font settings
        $head_font_size = validateFontSize($_POST['head_font_size'] ?? 9);
        $head_font_weight = validateFontWeight($_POST['head_font_weight'] ?? 'bold');
        $head_font_family = validateFontFamily($_POST['head_font_family'] ?? 'monospace');
        $footer_font_size = validateFontSize($_POST['footer_font_size'] ?? 6);
        $footer_font_weight = validateFontWeight($_POST['footer_font_weight'] ?? 'normal');
        $footer_font_family = validateFontFamily($_POST['footer_font_family'] ?? 'monospace');
        $info_font_size = validateFontSize($_POST['info_font_size'] ?? 6);
        $info_font_weight = validateFontWeight($_POST['info_font_weight'] ?? 'normal');
        $info_font_family = validateFontFamily($_POST['info_font_family'] ?? 'monospace');
        $product_font_size = validateFontSize($_POST['product_font_size'] ?? 6);
        $product_font_weight = validateFontWeight($_POST['product_font_weight'] ?? 'normal');
        $product_font_family = validateFontFamily($_POST['product_font_family'] ?? 'monospace');
        $qty_font_size = validateFontSize($_POST['qty_font_size'] ?? 6);
        $qty_font_weight = validateFontWeight($_POST['qty_font_weight'] ?? 'normal');
        $qty_font_family = validateFontFamily($_POST['qty_font_family'] ?? 'monospace');
        
        // Update ke database
        $stmt = $conn->prepare("UPDATE pengaturan SET 
            kertas_print_width = ?,
            margin_print_top = ?,
            margin_print_bottom = ?,
            margin_print_left = ?,
            margin_print_right = ?,
            head_font_size = ?,
            head_font_weight = ?,
            head_font_family = ?,
            footer_font_size = ?,
            footer_font_weight = ?,
            footer_font_family = ?,
            info_font_size = ?,
            info_font_weight = ?,
            info_font_family = ?,
            product_font_size = ?,
            product_font_weight = ?,
            product_font_family = ?,
            qty_font_size = ?,
            qty_font_weight = ?,
            qty_font_family = ?
            WHERE id = ? AND tenant_id = ? AND store_id = ?");
        
        if (!$stmt) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error preparing statement: ' . $conn->error
            ];
            header('Location: ../../modules/settings/settings.php?tab=printer-layout');
            exit;
        }
        
        // Tipe data masing-masing variabel:
        // kertas_width (i), margin_top-right (dddd)
        // head: size(i), weight(s), family(s)
        // footer: size(i), weight(s), family(s)
        // info: size(i), weight(s), family(s)
        // product: size(i), weight(s), family(s)
        // qty: size(i), weight(s), family(s)
        // Total: 1 + 4 + 3 + 3 + 3 + 3 + 3 = 20 parameters
        
        $stmt->bind_param(
            "i" .      // kertas_width
            "dddd" .   // margin_top, margin_bottom, margin_left, margin_right
            "iss" .    // head_font_size, head_font_weight, head_font_family
            "iss" .    // footer_font_size, footer_font_weight, footer_font_family
            "iss" .    // info_font_size, info_font_weight, info_font_family
            "iss" .    // product_font_size, product_font_weight, product_font_family
            "issiii",     // qty_font_size, qty_font_weight, qty_font_family + id, tenant_id, store_id
            $kertas_width, $margin_top, $margin_bottom, $margin_left, $margin_right,
            $head_font_size, $head_font_weight, $head_font_family,
            $footer_font_size, $footer_font_weight, $footer_font_family,
            $info_font_size, $info_font_weight, $info_font_family,
            $product_font_size, $product_font_weight, $product_font_family,
            $qty_font_size, $qty_font_weight, $qty_font_family,
            $activeSettingsId, $tenantId, $storeId
        );
        
        if ($stmt->execute()) {
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'Layout & font printer transaksi berhasil disimpan! Pengaturan otomatis disinkronisasi ke menu Penjualan & Reprint Transaksi.'
            ];
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Gagal menyimpan layout printer: ' . $conn->error
            ];
        }
        $stmt->close();
        header('Location: ../../modules/settings/settings.php?tab=printer-layout');
        exit;
    }
    
    // Pastikan kolom printer ada di tabel pengaturan
    $columns_to_check = [
        'printer_penjualan' => "VARCHAR(10) DEFAULT '58'",
        'printer_laporan' => "VARCHAR(10) DEFAULT 'A4'",
        'nama_printer_penjualan' => "VARCHAR(255) DEFAULT ''",
        'nama_printer_laporan' => "VARCHAR(255) DEFAULT ''",
        'auto_cut_thermal' => "TINYINT(1) DEFAULT 0"
    ];
    
    foreach ($columns_to_check as $column => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$column'");
        if ($check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN $column $definition");
        }
    }
    
    // Cek apakah ini request untuk pengaturan printer saja (checkbox baru)
    $is_printer_only = isset($_POST['printer_struk_type']) || isset($_POST['printer_pembelian_type']) || 
                       isset($_POST['printer_laporan_type']) || isset($_POST['printer_retur_type']) ||
                       isset($_POST['printer_hutang_type']) || isset($_POST['printer_pulang_type']) ||
                       isset($_POST['printer_stok_type']) || isset($_POST['printer_pembelian_report_type']) ||
                       isset($_POST['printer_slip_keuangan_type']) || isset($_POST['printer_piutang_type']) ||
                       isset($_POST['printer_pengiriman_type']) ||
                       isset($_POST['nama_printer']) || isset($_POST['nama_printer_kecil']) || isset($_POST['nama_printer_besar']) ||
                       isset($_POST['auto_cut_thermal']) || isset($_POST['print_mode']) || isset($_POST['android_print_strategy']);
    $is_toko_settings = isset($_POST['nama_toko']);
    
    if ($is_printer_only && !$is_toko_settings) {
        if (!hasSettingsPermission($conn, 'settings_printer_config')) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Anda tidak memiliki izin mengubah konfigurasi printer.'];
            header('Location: ../../modules/settings/settings.php?tab=aplikasi');
            exit;
        }
        // Proses pengaturan printer saja (field baru)
        $printer_struk_type = isset($_POST['printer_struk_type']) && $_POST['printer_struk_type'] === 'large' ? 'large' : 'small';
        $printer_pembelian_type = isset($_POST['printer_pembelian_type']) && $_POST['printer_pembelian_type'] === 'large' ? 'large' : 'small';
        $printer_laporan_type = isset($_POST['printer_laporan_type']) && $_POST['printer_laporan_type'] === 'small' ? 'small' : 'large';
        $printer_retur_type = isset($_POST['printer_retur_type']) && $_POST['printer_retur_type'] === 'large' ? 'large' : 'small';
        $printer_hutang_type = isset($_POST['printer_hutang_type']) && $_POST['printer_hutang_type'] === 'small' ? 'small' : 'large';
        $printer_pulang_type = isset($_POST['printer_pulang_type']) && $_POST['printer_pulang_type'] === 'small' ? 'small' : 'large';
        $printer_stok_type = isset($_POST['printer_stok_type']) && $_POST['printer_stok_type'] === 'small' ? 'small' : 'large';
        $printer_pembelian_report_type = isset($_POST['printer_pembelian_report_type']) && $_POST['printer_pembelian_report_type'] === 'small' ? 'small' : 'large';
        $printer_slip_keuangan_type = isset($_POST['printer_slip_keuangan_type']) && $_POST['printer_slip_keuangan_type'] === 'small' ? 'small' : 'large';
        $printer_piutang_type = isset($_POST['printer_piutang_type']) && $_POST['printer_piutang_type'] === 'small' ? 'small' : 'large';
        $printer_pengiriman_type = isset($_POST['printer_pengiriman_type']) && $_POST['printer_pengiriman_type'] === 'small' ? 'small' : 'large';
        $auto_cut_thermal = (isset($_POST['auto_cut_thermal']) && (string)$_POST['auto_cut_thermal'] === '1') ? 1 : 0;
        $nama_printer = trim($_POST['nama_printer'] ?? '');
        if ($nama_printer === '') {
            $nama_printer = trim($_POST['nama_printer_kecil'] ?? ($_POST['nama_printer_besar'] ?? ''));
        }
        $nama_printer_kecil = $nama_printer;
        $nama_printer_besar = $nama_printer;
        
        // Cek kolom ada atau tidak, jika belum ada, tambahkan
        $printer_type_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'printer_struk_type'");
        if ($printer_type_check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_struk_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_pembelian_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_laporan_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_retur_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_hutang_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_pulang_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_kecil VARCHAR(255) DEFAULT ''");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_besar VARCHAR(255) DEFAULT ''");
        }

        $extra_printer_cols = [
            'printer_stok_type' => 'large',
            'printer_pembelian_report_type' => 'large',
            'printer_slip_keuangan_type' => 'large',
            'printer_piutang_type' => 'large',
            'printer_pengiriman_type' => 'large',
            'auto_cut_thermal' => '0'
        ];
        foreach ($extra_printer_cols as $col => $default) {
            $col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$col'");
            if ($col_check->num_rows == 0) {
                if ($col === 'auto_cut_thermal') {
                    $conn->query("ALTER TABLE pengaturan ADD COLUMN auto_cut_thermal TINYINT(1) DEFAULT 0");
                } else {
                    $conn->query("ALTER TABLE pengaturan ADD COLUMN $col VARCHAR(10) DEFAULT '$default'");
                }
            }
        }
        
        // Update hanya pengaturan printer (scoped to activeSettingsId / tenant_id / store_id)
        if ($activeSettingsId > 0) {
            $stmt = $conn->prepare("UPDATE pengaturan SET 
                printer_struk_type = ?, 
                printer_pembelian_type = ?,
                printer_laporan_type = ?,
                printer_retur_type = ?,
                printer_hutang_type = ?,
                printer_pulang_type = ?,
                printer_stok_type = ?,
                printer_pembelian_report_type = ?,
                printer_slip_keuangan_type = ?,
                printer_piutang_type = ?,
                printer_pengiriman_type = ?,
                nama_printer_kecil = ?,
                nama_printer_besar = ?,
                auto_cut_thermal = ?,
                printer_penjualan = '58',
                nama_printer_penjualan = ?,
                nama_printer_laporan = ?
                WHERE id = ? AND tenant_id = ? AND store_id = ?");
            $stmt->bind_param("ssssssssssssisssiii", $printer_struk_type, $printer_pembelian_type, $printer_laporan_type, $printer_retur_type, $printer_hutang_type, $printer_pulang_type, $printer_stok_type, $printer_pembelian_report_type, $printer_slip_keuangan_type, $printer_piutang_type, $printer_pengiriman_type, $nama_printer_kecil, $nama_printer_besar, $auto_cut_thermal, $nama_printer_kecil, $nama_printer_kecil, $activeSettingsId, $tenantId, $storeId);
        } else {
            $stmt = $conn->prepare("INSERT INTO pengaturan (
                tenant_id, store_id, nama_toko, printer_struk_type, printer_pembelian_type, printer_laporan_type, printer_retur_type, printer_hutang_type, printer_pulang_type, printer_stok_type, printer_pembelian_report_type, printer_slip_keuangan_type, printer_piutang_type, printer_pengiriman_type, nama_printer_kecil, nama_printer_besar, auto_cut_thermal, printer_penjualan, nama_printer_penjualan, nama_printer_laporan
            ) VALUES (?, ?, 'Kasir POS', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '58', ?, ?)");
            $stmt->bind_param("iisssssssssssssiss", $tenantId, $storeId, $printer_struk_type, $printer_pembelian_type, $printer_laporan_type, $printer_retur_type, $printer_hutang_type, $printer_pulang_type, $printer_stok_type, $printer_pembelian_report_type, $printer_slip_keuangan_type, $printer_piutang_type, $printer_pengiriman_type, $nama_printer_kecil, $nama_printer_besar, $auto_cut_thermal, $nama_printer_kecil, $nama_printer_kecil);
        }
        
        if ($stmt->execute()) {
            // Simpan pengaturan cetak mobile & silent print tambahan
            $print_mode = (($_POST['print_mode'] ?? 'auto') === 'manual') ? 'manual' : 'auto';
            $print_copies = max(1, min(5, (int)($_POST['print_copies'] ?? 1)));
            $print_after_sale = isset($_POST['print_after_sale']) ? ((string)$_POST['print_after_sale'] === '1' ? 1 : 0) : 1;
            $android_strategy = in_array($_POST['android_print_strategy'] ?? 'server_bridge', ['server_bridge', 'android_bluetooth', 'android_bridge', 'lan_tcp', 'browser_fallback'], true)
                ? $_POST['android_print_strategy']
                : 'server_bridge';
            $android_bridge_url = trim((string)($_POST['android_bridge_url'] ?? 'http://127.0.0.1:9191/print'));
            $lan_printer_ip = trim((string)($_POST['lan_printer_ip'] ?? ''));
            $lan_printer_port = max(1, min(65535, (int)($_POST['lan_printer_port'] ?? 9100)));
            $paper_width = in_array((int)($_POST['paper_width_quick'] ?? 58), [58, 65, 80], true) ? (int)$_POST['paper_width_quick'] : 58;
            $pwStr = (string)$paper_width;

            $upMob = $conn->prepare("UPDATE pengaturan SET
                print_mode = ?,
                print_copies = ?,
                print_after_sale = ?,
                android_print_strategy = ?,
                android_bridge_url = ?,
                lan_printer_ip = ?,
                lan_printer_port = ?,
                printer_penjualan = ?,
                ukuran_kertas_struk = ?,
                kertas_print_width = ?
                WHERE id = ? AND tenant_id = ? AND store_id = ?");
            if ($upMob) {
                $upMob->bind_param('siisssissiiii', $print_mode, $print_copies, $print_after_sale, $android_strategy, $android_bridge_url, $lan_printer_ip, $lan_printer_port, $pwStr, $pwStr, $paper_width, $activeSettingsId, $tenantId, $storeId);
                $upMob->execute();
                $upMob->close();
            }

            if (!empty($_POST['regenerate_print_token'])) {
                $newTok = bin2hex(random_bytes(16));
                $upTok = $conn->prepare("UPDATE pengaturan SET print_api_token = ? WHERE id = ? AND tenant_id = ? AND store_id = ?");
                if ($upTok) {
                    $upTok->bind_param('siii', $newTok, $activeSettingsId, $tenantId, $storeId);
                    $upTok->execute();
                    $upTok->close();
                }
            }

            // Sinkronkan ke Windows Control Panel jika berjalan di Windows
            if (!empty($nama_printer)) {
                setWindowsDefaultPrinterName($nama_printer);
            }
            $_SESSION['printer_list'] = getWindowsInstalledPrintersList();
            $_SESSION['printer_list_ts'] = time();

            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'Pengaturan printer & cetak otomatis mobile berhasil disimpan! Printer "' . htmlspecialchars($nama_printer) . '" aktif (' . strtoupper($print_mode) . ', ' . $paper_width . 'mm).'
            ];
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Gagal menyimpan pengaturan printer: ' . $conn->error
            ];
        }
        $stmt->close();
        header('Location: ../../modules/settings/settings.php?tab=printer');
        exit;
    }
    
    // Proses pengaturan toko
    if (!hasSettingsPermission($conn, 'settings_store_edit')) {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Anda tidak memiliki izin mengubah informasi toko.'];
        header('Location: ../../modules/settings/settings.php?tab=aplikasi');
        exit;
    }
    $nama_toko = trim($_POST['nama_toko'] ?? '');
    $alamat_toko = trim($_POST['alamat_toko'] ?? '');
    $no_tlp_toko = trim($_POST['no_tlp_toko'] ?? '');
    $footer_struk = trim($_POST['footer_struk'] ?? '');
    $ukuran_kertas_struk = trim($_POST['ukuran_kertas_struk'] ?? '58');
    $mode_pembulatan = trim($_POST['mode_pembulatan'] ?? 'none');
    
    // Pengaturan Printer
    $print_penjualan_size = trim($_POST['print_penjualan_size'] ?? '58');
    $print_pembeli_size = trim($_POST['print_pembeli_size'] ?? '58');
    $sales_scan_mode = (isset($_POST['sales_scan_mode']) && $_POST['sales_scan_mode'] === 'auto_add') ? 'auto_add' : 'select_unit';
    $sales_camera_mode = (isset($_POST['sales_camera_mode']) && $_POST['sales_camera_mode'] === 'continuous') ? 'continuous' : 'single';
    $print_retur_size = trim($_POST['print_retur_size'] ?? '58');
    $print_hutang_size = trim($_POST['print_hutang_size'] ?? 'A4');
    $print_pulang_size = trim($_POST['print_pulang_size'] ?? 'A4');
    $print_laporan_size = trim($_POST['print_laporan_size'] ?? 'A4');
    
    // Printer type selection (small/large)
    $printer_struk_type = isset($_POST['printer_struk_type']) && $_POST['printer_struk_type'] === 'large' ? 'large' : 'small';
    $printer_pembelian_type = isset($_POST['printer_pembelian_type']) && $_POST['printer_pembelian_type'] === 'large' ? 'large' : 'small';
    $printer_laporan_type = isset($_POST['printer_laporan_type']) && $_POST['printer_laporan_type'] === 'small' ? 'small' : 'large';
    $printer_retur_type = isset($_POST['printer_retur_type']) && $_POST['printer_retur_type'] === 'large' ? 'large' : 'small';
    $printer_hutang_type = isset($_POST['printer_hutang_type']) && $_POST['printer_hutang_type'] === 'small' ? 'small' : 'large';
    $printer_pulang_type = isset($_POST['printer_pulang_type']) && $_POST['printer_pulang_type'] === 'small' ? 'small' : 'large';
    $printer_stok_type = isset($_POST['printer_stok_type']) && $_POST['printer_stok_type'] === 'small' ? 'small' : 'large';
    $printer_pembelian_report_type = isset($_POST['printer_pembelian_report_type']) && $_POST['printer_pembelian_report_type'] === 'small' ? 'small' : 'large';
    $printer_slip_keuangan_type = isset($_POST['printer_slip_keuangan_type']) && $_POST['printer_slip_keuangan_type'] === 'small' ? 'small' : 'large';
    $printer_piutang_type = isset($_POST['printer_piutang_type']) && $_POST['printer_piutang_type'] === 'small' ? 'small' : 'large';
    $printer_pengiriman_type = isset($_POST['printer_pengiriman_type']) && $_POST['printer_pengiriman_type'] === 'small' ? 'small' : 'large';
    
    // Nama printer tunggal (fallback ke data lama agar tidak terhapus saat simpan pengaturan toko)
    $current_printer_settings = [];
    $current_printer_result = $conn->query("SELECT nama_printer_kecil, nama_printer_besar, nama_printer_penjualan, nama_printer_laporan, auto_cut_thermal FROM pengaturan WHERE id = $activeSettingsId AND tenant_id = $tenantId AND store_id = $storeId LIMIT 1");
    if ($current_printer_result && $current_printer_result->num_rows > 0) {
        $current_printer_settings = $current_printer_result->fetch_assoc();
    }

    if (isset($_POST['auto_cut_thermal'])) {
        $auto_cut_thermal = ((string)$_POST['auto_cut_thermal'] === '1') ? 1 : 0;
    } else {
        $auto_cut_thermal = (int)($current_printer_settings['auto_cut_thermal'] ?? 0);
    }

    $nama_printer = trim($_POST['nama_printer'] ?? '');
    if ($nama_printer === '') {
        $nama_printer = trim($_POST['nama_printer_kecil'] ?? ($_POST['nama_printer_besar'] ?? ''));
    }
    if ($nama_printer === '') {
        $nama_printer = trim((string)($current_printer_settings['nama_printer_kecil'] ?? ($current_printer_settings['nama_printer_penjualan'] ?? ($current_printer_settings['nama_printer_besar'] ?? ($current_printer_settings['nama_printer_laporan'] ?? '')))));
    }

    $nama_printer_kecil = $nama_printer;
    $nama_printer_besar = $nama_printer;
    $nama_printer_penjualan = $nama_printer;
    $nama_printer_laporan = $nama_printer;

    // Fetch current logo from database
    $current_logo_query = $conn->query("SELECT logo_toko FROM pengaturan WHERE id = $activeSettingsId AND tenant_id = $tenantId AND store_id = $storeId LIMIT 1");
    $current_logo = ($current_logo_query && $current_logo_row = $current_logo_query->fetch_assoc()) ? ($current_logo_row['logo_toko'] ?? null) : null;
    $logo_toko = $current_logo;

    // Handle hapus logo
    if (isset($_POST['hapus_logo']) && (string)$_POST['hapus_logo'] === '1') {
        if (!empty($current_logo)) {
            $old_file = dirname(__DIR__, 2) . '/' . ltrim(str_replace('\\', '/', $current_logo), '/');
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
        }
        $logo_toko = null;
    }

    // Handle upload logo baru
    if (isset($_FILES['logo_toko']) && $_FILES['logo_toko']['error'] === UPLOAD_ERR_OK) {
        $allowed_exts = ['png', 'jpg', 'jpeg', 'webp'];
        $allowed_mimes = ['image/png', 'image/jpeg', 'image/webp'];
        $file_name = $_FILES['logo_toko']['name'];
        $file_tmp = $_FILES['logo_toko']['tmp_name'];
        $file_size = $_FILES['logo_toko']['size'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        $detectedMime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $detectedMime = (string)finfo_file($fi, $file_tmp);
                finfo_close($fi);
            }
        }
        $imgInfo = @getimagesize($file_tmp);

        if (!in_array($ext, $allowed_exts, true) || ($detectedMime !== '' && !in_array($detectedMime, $allowed_mimes, true)) || $imgInfo === false) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Format file logo tidak valid! Harap unggah file gambar PNG, JPG, JPEG, atau WebP yang sah.'
            ];
            header('Location: ../../modules/settings/settings.php');
            exit;
        }

        if ($file_size > 3 * 1024 * 1024) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Ukuran file logo terlalu besar! Maksimal 3MB.'
            ];
            header('Location: ../../modules/settings/settings.php');
            exit;
        }

        $relLogoDir = getTenantUploadRelDir('logo', $tenantId);
        $upload_dir = dirname(__DIR__, 2) . '/' . $relLogoDir;
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0755, true);
        }

        $new_filename = 'logo_' . time() . '_' . rand(100, 999) . '.' . $ext;
        $target_path = $upload_dir . '/' . $new_filename;

        if (move_uploaded_file($file_tmp, $target_path)) {
            if (!empty($current_logo)) {
                $old_file = dirname(__DIR__, 2) . '/' . ltrim(str_replace('\\', '/', $current_logo), '/');
                if (file_exists($old_file) && $old_file !== $target_path) {
                    @unlink($old_file);
                }
            }
            $logo_toko = $relLogoDir . '/' . $new_filename;
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Gagal mengunggah file logo.'
            ];
            header('Location: ../../modules/settings/settings.php');
            exit;
        }
    }

    // Validasi
    if (empty($nama_toko)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Nama toko tidak boleh kosong!'
        ];
        header('Location: ../../modules/settings/settings.php');
        exit;
    }

    // Cek apakah tabel pengaturan ada
    $table_check = $conn->query("SHOW TABLES LIKE 'pengaturan'");
    if ($table_check->num_rows == 0) {
        // Buat tabel jika tidak ada
        $create_table = "
            CREATE TABLE pengaturan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT NOT NULL,
                store_id INT NOT NULL,
                nama_toko VARCHAR(255) NOT NULL,
                alamat_toko TEXT,
                no_tlp_toko VARCHAR(20),
                footer_struk TEXT,
                ukuran_kertas_struk VARCHAR(10) DEFAULT '58',
                /* gunakan_berat removed from settings */
                mode_pembulatan VARCHAR(10) DEFAULT 'none',
                print_penjualan_size VARCHAR(10) DEFAULT '58',
                print_pembeli_size VARCHAR(10) DEFAULT '58',
                print_retur_size VARCHAR(10) DEFAULT '58',
                print_hutang_size VARCHAR(10) DEFAULT 'A4',
                print_pulang_size VARCHAR(10) DEFAULT 'A4',
                print_laporan_size VARCHAR(10) DEFAULT 'A4',
                printer_struk_type VARCHAR(10) DEFAULT 'small',
                printer_pembelian_type VARCHAR(10) DEFAULT 'small',
                printer_laporan_type VARCHAR(10) DEFAULT 'large',
                printer_retur_type VARCHAR(10) DEFAULT 'small',
                printer_hutang_type VARCHAR(10) DEFAULT 'large',
                printer_pulang_type VARCHAR(10) DEFAULT 'large',
                printer_stok_type VARCHAR(10) DEFAULT 'large',
                printer_pembelian_report_type VARCHAR(10) DEFAULT 'large',
                printer_slip_keuangan_type VARCHAR(10) DEFAULT 'large',
                printer_piutang_type VARCHAR(10) DEFAULT 'large',
                printer_pengiriman_type VARCHAR(10) DEFAULT 'large',
                auto_cut_thermal TINYINT(1) DEFAULT 0,
                nama_printer_kecil VARCHAR(255) DEFAULT '',
                nama_printer_besar VARCHAR(255) DEFAULT '',
                dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pengaturan_tenant_store (tenant_id, store_id)
            )
        ";
        if (!$conn->query($create_table)) {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error: Tidak dapat membuat tabel pengaturan. ' . $conn->error
            ];
            header('Location: ../../modules/settings/settings.php');
            exit;
        }
        
        // Insert default record scoped to active tenant & store (neutral values, no PJB copy)
        $defTid = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
        $defSid = function_exists('getCurrentStoreId') ? (int)getCurrentStoreId() : 0;
        if ($defTid > 0 && $defSid > 0) {
            $insert_default = $conn->prepare("INSERT INTO pengaturan (tenant_id, store_id, nama_toko, alamat_toko, no_tlp_toko, footer_struk, ukuran_kertas_struk, mode_pembulatan, print_penjualan_size, print_pembeli_size, print_retur_size, print_hutang_size, print_pulang_size, print_laporan_size, printer_struk_type, printer_pembelian_type, printer_laporan_type, printer_retur_type, printer_hutang_type, printer_pulang_type, printer_stok_type, printer_pembelian_report_type, printer_slip_keuangan_type, printer_piutang_type, printer_pengiriman_type, auto_cut_thermal) 
                VALUES (?, ?, 'Toko Baru', '', '', 'Terima Kasih Atas Kunjungannya', '58', 'none', '58', '58', '58', 'A4', 'A4', 'A4', 'small', 'small', 'large', 'small', 'large', 'large', 'large', 'large', 'large', 'large', 'large', 0)");
            if ($insert_default) {
                $insert_default->bind_param('ii', $defTid, $defSid);
                $insert_default->execute();
                $insert_default->close();
            }
        }
    } else {
        // Cek apakah kolom printer ada, jika tidak tambahkan
        $columns_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'print_penjualan_size'");
        if ($columns_check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_penjualan_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_pembeli_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_retur_size VARCHAR(10) DEFAULT '58'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_hutang_size VARCHAR(10) DEFAULT 'A4'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_pulang_size VARCHAR(10) DEFAULT 'A4'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN print_laporan_size VARCHAR(10) DEFAULT 'A4'");
        }
        
        // Cek dan tambahkan kolom printer type jika belum ada
        $printer_type_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'printer_struk_type'");
        if ($printer_type_check->num_rows == 0) {
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_struk_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_pembelian_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_laporan_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_retur_type VARCHAR(10) DEFAULT 'small'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_hutang_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN printer_pulang_type VARCHAR(10) DEFAULT 'large'");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_kecil VARCHAR(255) DEFAULT ''");
            $conn->query("ALTER TABLE pengaturan ADD COLUMN nama_printer_besar VARCHAR(255) DEFAULT ''");
        }

        $extra_printer_cols = [
            'printer_stok_type' => 'large',
            'printer_pembelian_report_type' => 'large',
            'printer_slip_keuangan_type' => 'large',
            'printer_piutang_type' => 'large',
            'printer_pengiriman_type' => 'large',
            'auto_cut_thermal' => '0'
        ];
        foreach ($extra_printer_cols as $col => $default) {
            $col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE '$col'");
            if ($col_check->num_rows == 0) {
                if ($col === 'auto_cut_thermal') {
                    $conn->query("ALTER TABLE pengaturan ADD COLUMN auto_cut_thermal TINYINT(1) DEFAULT 0");
                } else {
                    $conn->query("ALTER TABLE pengaturan ADD COLUMN $col VARCHAR(10) DEFAULT '$default'");
                }
            }
        }
    }

    // Update settings (hanya ada satu record dengan id = 1)
    // Pastikan kolom ukuran_kertas_struk ada di tabel (untuk menghindari error jika tabel lama)
    $size_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'ukuran_kertas_struk'");
    if ($size_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN ukuran_kertas_struk VARCHAR(10) DEFAULT '58'");
    }
    // Pastikan kolom mode_pembulatan ada
    $mode_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'mode_pembulatan'");
    if ($mode_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN mode_pembulatan VARCHAR(20) DEFAULT 'none'");
    }

    // Pastikan kolom logo_toko ada
    $logo_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'logo_toko'");
    if ($logo_col_check && $logo_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN logo_toko VARCHAR(255) NULL DEFAULT NULL AFTER nama_toko");
    }

    // Pastikan kolom sales_scan_mode ada
    $scan_mode_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'sales_scan_mode'");
    if ($scan_mode_col_check && $scan_mode_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN sales_scan_mode VARCHAR(20) NOT NULL DEFAULT 'select_unit'");
    }

    // Pastikan kolom sales_camera_mode ada
    $cam_mode_col_check = $conn->query("SHOW COLUMNS FROM pengaturan LIKE 'sales_camera_mode'");
    if ($cam_mode_col_check && $cam_mode_col_check->num_rows == 0) {
        $conn->query("ALTER TABLE pengaturan ADD COLUMN sales_camera_mode VARCHAR(20) NOT NULL DEFAULT 'single'");
    }

    $query = "UPDATE pengaturan SET
        nama_toko = ?,
        logo_toko = ?,
        alamat_toko = ?,
        no_tlp_toko = ?,
        footer_struk = ?,
        ukuran_kertas_struk = ?,
        mode_pembulatan = ?,
        sales_scan_mode = ?,
        sales_camera_mode = ?,
        print_penjualan_size = ?,
        print_pembeli_size = ?,
        print_retur_size = ?,
        print_hutang_size = ?,
        print_pulang_size = ?,
        print_laporan_size = ?,
        printer_struk_type = ?,
        printer_pembelian_type = ?,
        printer_laporan_type = ?,
        printer_retur_type = ?,
        printer_hutang_type = ?,
        printer_pulang_type = ?,
        printer_stok_type = ?,
        printer_pembelian_report_type = ?,
        printer_slip_keuangan_type = ?,
        printer_piutang_type = ?,
        printer_pengiriman_type = ?,
        nama_printer_kecil = ?,
        nama_printer_besar = ?,
        auto_cut_thermal = ?,
        nama_printer_penjualan = ?,
        nama_printer_laporan = ?
        WHERE id = ? AND tenant_id = ? AND store_id = ?";
    
    if (!$stmt = $conn->prepare($query)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error prepare: ' . $conn->error
        ];
        header('Location: ../../modules/settings/settings.php');
        exit;
    }
    
    if (!$stmt->bind_param('ssssssssssssssssssssssssssssissiii', $nama_toko, $logo_toko, $alamat_toko, $no_tlp_toko, $footer_struk, $ukuran_kertas_struk, $mode_pembulatan, $sales_scan_mode, $sales_camera_mode, $print_penjualan_size, $print_pembeli_size, $print_retur_size, $print_hutang_size, $print_pulang_size, $print_laporan_size, $printer_struk_type, $printer_pembelian_type, $printer_laporan_type, $printer_retur_type, $printer_hutang_type, $printer_pulang_type, $printer_stok_type, $printer_pembelian_report_type, $printer_slip_keuangan_type, $printer_piutang_type, $printer_pengiriman_type, $nama_printer_kecil, $nama_printer_besar, $auto_cut_thermal, $nama_printer_penjualan, $nama_printer_laporan, $activeSettingsId, $tenantId, $storeId)) {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error bind_param: ' . $stmt->error
        ];
        header('Location: ../../modules/settings/settings.php');
        exit;
    }

    if ($stmt->execute()) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Pengaturan aplikasi berhasil diperbarui!'
        ];
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error: ' . $stmt->error
        ];
    }

    $stmt->close();
    header('Location: ../../modules/settings/settings.php?tab=toko');
    exit;
}

$conn->close();
?>
