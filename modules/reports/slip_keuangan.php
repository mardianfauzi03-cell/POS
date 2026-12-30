<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';
require_once dirname(__DIR__, 2) . '/config/printers/reports.php';
require_once dirname(__DIR__, 2) . '/helpers/store_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/cancel_transaction_helper.php';
ensureCancelTransactionSchema($conn);

if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// Enforce menu access - izinkan user jika memiliki akses ke menu 'slip_keuangan'
enforceMenuAccess($conn, 'slip_keuangan');

// Ambil setting printer slip keuangan dari helper terpusat (scoped to tenant & store).
$settings = getStoreSettings($conn);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));
$report_printer = getReportPrinterSettings($settings, 'slip_keuangan');
$ukuran_kertas = $report_printer['paper_size'];
$repTid = (int)getCurrentTenantId();
$repSid = (int)getCurrentStoreId();

$base_url = getAppBaseUrl();
$report_print_css_url = $base_url . '/assets/css/print/report-window.css';

$is_reset = isset($_GET['reset']) && $_GET['reset'] === '1';
$start_date = $is_reset ? '' : (isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01'));
$end_date = $is_reset ? '' : (isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d'));

// Auto-migrate: Ensure split payment columns exist in penjualan table
$columns_to_check = [
    'uang_tunai' => 'DECIMAL(15,2) DEFAULT 0',
    'uang_non_tunai' => 'DECIMAL(15,2) DEFAULT 0',
    'metode_non_tunai' => 'VARCHAR(50) DEFAULT NULL'
];
foreach ($columns_to_check as $col => $definition) {
    $col_check = $conn->query("SHOW COLUMNS FROM penjualan LIKE '$col'");
    if (!$col_check || $col_check->num_rows == 0) {
        $conn->query("ALTER TABLE penjualan ADD COLUMN $col $definition");
    }
}

// Ensure metode_pembayaran enum supports split payment
$metode_col = $conn->query("SHOW COLUMNS FROM penjualan LIKE 'metode_pembayaran'");
if ($metode_col && $metode_col->num_rows > 0) {
    $col_info = $metode_col->fetch_assoc();
    $type = $col_info['Type'] ?? '';
    if (strpos($type, "'split'") === false) {
        $conn->query("ALTER TABLE penjualan MODIFY COLUMN metode_pembayaran ENUM('cash','transfer','debit','credit','piutang','split') DEFAULT 'cash'");
    }
}

// Calculate totals with error handling
function getTotal($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        // Log prepared statement error
        error_log("Query preparation failed: " . $conn->error . " SQL: " . $sql);
        return 0;
    }
    if (!empty($types)) {
        if (!$stmt->bind_param($types, ...$params)) {
            // Log bind error
            error_log("Parameter binding failed: " . $stmt->error);
            $stmt->close();
            return 0;
        }
    }
    if (!$stmt->execute()) {
        // Log execution error
        error_log("Query execution failed: " . $stmt->error);
        $stmt->close();
        return 0;
    }
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ? (float)($row['total'] ?? 0) : 0;
}

$omzet = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(td.subtotal) AS total FROM transaksi_detail td WHERE td.tenant_id = $repTid AND td.store_id = $repSid AND DATE(td.tanggal_transaksi) BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')",
    'ss',
    [$start_date, $end_date]
);

$retur_penjualan = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(total_retur) AS total FROM retur_penjualan WHERE tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_retur) BETWEEN ? AND ? AND status = 'approved'",
    'ss',
    [$start_date, $end_date]
);

$net_sales = $omzet - $retur_penjualan;

$keuntungan_kotor = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(td.keuntungan) AS total FROM transaksi_detail td WHERE td.tenant_id = $repTid AND td.store_id = $repSid AND DATE(td.tanggal_transaksi) BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')",
    'ss',
    [$start_date, $end_date]
);

$potongan_profit_retur = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(
            CASE
                WHEN td.total_qty > 0 THEN r.jumlah_retur * (td.total_keuntungan / td.total_qty)
                ELSE 0
            END
        ), 0) AS total
     FROM retur_penjualan r
     LEFT JOIN (
        SELECT nomor_struk, produk_id,
               SUM(COALESCE(jumlah, 0)) AS total_qty,
               SUM(COALESCE(keuntungan, 0)) AS total_keuntungan
        FROM transaksi_detail
        WHERE tenant_id = $repTid AND store_id = $repSid
        GROUP BY nomor_struk, produk_id
     ) td ON td.nomor_struk = r.nomor_struk AND td.produk_id = r.produk_id
     WHERE r.tenant_id = $repTid AND r.store_id = $repSid
       AND DATE(r.tanggal_retur) BETWEEN ? AND ?
       AND r.status = 'approved'",
    'ss',
    [$start_date, $end_date]
);

$keuntungan_bersih = $keuntungan_kotor - $potongan_profit_retur;

$piutang = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(sisa_jumlah) AS total FROM piutang WHERE tenant_id = $repTid AND store_id = $repSid AND status IN ('unpaid','partial')",
    '',
    []
);

$pembayaran_piutang = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(jumlah_pembayaran) AS total FROM pembayaran_piutang WHERE tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_pembayaran) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

$pengeluaran = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(jumlah) AS total FROM pengeluaran WHERE tenant_id = $repTid AND store_id = $repSid AND DATE(tanggal_pengeluaran) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

// Hitung uang tunai dan non-tunai - langsung dari penjualan table untuk akurasi
// GROUP BY nomor_struk untuk menghindari duplikat item dalam 1 struk

// Cash payment
$uang_tunai_cash = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'cash' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Piutang payment
$uang_tunai_piutang = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'piutang' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Split payment cash portion - ambil tunai saja (tidak dari transaksi_detail)
$uang_tunai_split = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.uang_tunai), 0) AS total 
    FROM (
        SELECT DISTINCT nomor_struk, uang_tunai
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'split' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Total uang tunai = cash + piutang + split cash portion
$uang_tunai = $uang_tunai_cash + $uang_tunai_piutang + $uang_tunai_split;

// Transfer payment
$uang_non_tunai_transfer = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'transfer' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Debit payment
$uang_non_tunai_debit = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'debit' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Credit payment
$uang_non_tunai_credit = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'credit' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Split payment non-tunai portion - ambil non-tunai saja (tidak dari transaksi_detail)
$uang_non_tunai_split = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.uang_non_tunai), 0) AS total 
    FROM (
        SELECT DISTINCT nomor_struk, uang_non_tunai
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'split' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Total uang non-tunai = transfer + debit + credit + split non-tunai portion
$uang_non_tunai = $uang_non_tunai_transfer + $uang_non_tunai_debit + $uang_non_tunai_credit + $uang_non_tunai_split;

// Hitung split payment breakdown
$split_cash_only = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.total), 0) AS total 
    FROM (
        SELECT nomor_struk, SUM(total) AS total
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'cash' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY nomor_struk
    ) p",
    'ss',
    [$start_date, $end_date]
);

$split_payment_cash = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.uang_tunai), 0) AS total 
    FROM (
        SELECT DISTINCT nomor_struk, uang_tunai
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'split' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
    ) p",
    'ss',
    [$start_date, $end_date]
);

$split_payment_non_tunai = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT COALESCE(SUM(p.uang_non_tunai), 0) AS total 
    FROM (
        SELECT DISTINCT nomor_struk, uang_non_tunai
        FROM penjualan
        WHERE tenant_id = $repTid AND store_id = $repSid AND COALESCE(status, 'completed') != 'cancelled' AND metode_pembayaran = 'split' AND DATE(tanggal_penjualan) BETWEEN ? AND ?
    ) p",
    'ss',
    [$start_date, $end_date]
);

// Hitung total pembeli (jumlah struk unik)
function getTotalBuyers($conn, $start_date, $end_date) {
    $tid = (int)getCurrentTenantId();
    $sid = (int)getCurrentStoreId();
    $stmt = $conn->prepare("SELECT COUNT(DISTINCT td.nomor_struk) AS total FROM transaksi_detail td WHERE td.tenant_id = $tid AND td.store_id = $sid AND DATE(td.tanggal_transaksi) BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM penjualan pj_c WHERE pj_c.nomor_struk = td.nomor_struk AND pj_c.tenant_id = td.tenant_id AND pj_c.store_id = td.store_id AND pj_c.status = 'cancelled')");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('ss', $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ? (int)($row['total'] ?? 0) : 0;
}

$total_pembeli = $is_reset ? 0 : getTotalBuyers($conn, $start_date, $end_date);

$saldo_bersih = $keuntungan_bersih - $pengeluaran - $piutang + $pembayaran_piutang;
$status_saldo = $saldo_bersih < 0 ? 'MINUS' : 'PLUS';

function formatAmount($value, $is_reset) {
    if ($is_reset) {
        return '-';
    }
    return 'Rp ' . number_format($value, 0, ',', '.');
}

// Save slip if requested
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_slip') {
    $user_id = $_SESSION['user_id'] ?? null;
    $tanggal_awal = $_POST['start_date'] ?? $start_date;
    $tanggal_akhir = $_POST['end_date'] ?? $end_date;

    // Ensure slip_keuangan table has new columns
    $columns_to_add = [
        'uang_tunai' => 'DECIMAL(15,2) DEFAULT 0',
        'uang_non_tunai' => 'DECIMAL(15,2) DEFAULT 0',
        'total_pembeli' => 'INT DEFAULT 0',
        'split_cash_only' => 'DECIMAL(15,2) DEFAULT 0',
        'split_non_tunai_only' => 'DECIMAL(15,2) DEFAULT 0',
        'split_payment_cash' => 'DECIMAL(15,2) DEFAULT 0',
        'split_payment_non_tunai' => 'DECIMAL(15,2) DEFAULT 0'
    ];
    foreach ($columns_to_add as $col => $definition) {
        $col_check = $conn->query("SHOW COLUMNS FROM slip_keuangan LIKE '$col'");
        if (!$col_check || $col_check->num_rows == 0) {
            $conn->query("ALTER TABLE slip_keuangan ADD COLUMN $col $definition");
        }
    }

    // Generate nomor_slip: SLK + YYYYMMDD + 4 digits
    $date_prefix = date('Ymd');
    $check = $conn->prepare("SELECT COUNT(*) AS count FROM slip_keuangan WHERE tenant_id = ? AND store_id = ? AND nomor_slip LIKE ?");
    $pattern = 'SLK' . $date_prefix . '%';
    $check->bind_param('iis', $repTid, $repSid, $pattern);
    $check->execute();
    $res = $check->get_result();
    $row = $res ? $res->fetch_assoc() : ['count' => 0];
    $count = (int)($row['count'] ?? 0) + 1;
    $check->close();
    $nomor_slip = 'SLK' . $date_prefix . str_pad($count, 4, '0', STR_PAD_LEFT);

    $stmt = $conn->prepare("INSERT INTO slip_keuangan (tenant_id, store_id, nomor_slip, tanggal_awal, tanggal_akhir, omzet, keuntungan, piutang, pembayaran_piutang, pengeluaran, uang_tunai, uang_non_tunai, total_pembeli, saldo_bersih, pengguna_id, split_cash_only, split_non_tunai_only, split_payment_cash, split_payment_non_tunai) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('iisssdddddddiiddddd', $repTid, $repSid, $nomor_slip, $tanggal_awal, $tanggal_akhir, $omzet, $keuntungan_bersih, $piutang, $pembayaran_piutang, $pengeluaran, $uang_tunai, $uang_non_tunai, $total_pembeli, $saldo_bersih, $user_id, $split_cash_only, $split_non_tunai_only, $split_payment_cash, $split_payment_non_tunai);
        $stmt->execute();
        $stmt->close();

        if ($user_id) {
            logActivity($conn, $user_id, 'Cetak slip keuangan - ' . $nomor_slip, 'slip_keuangan', null);
        }
    }

    header("Location: slip_keuangan.php?start_date=" . urlencode($tanggal_awal) . "&end_date=" . urlencode($tanggal_akhir));
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Cetak Slip Pemasukan & Pengeluaran</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/print-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/common-reports.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/reports/slip-keuangan.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        /* Paksa tampilan slip keuangan di mobile tetap horizontal (nama kiri, rupiah kanan) */
        @media screen and (max-width: 767.98px) {
            .table-scroll-container,
            .table-scroll-container.keep-desktop-table {
                overflow-x: auto !important;
                border: none !important;
                background: transparent !important;
                box-shadow: none !important;
                margin-bottom: 0 !important;
            }
            .print-container table.table-slip-keuangan,
            table.table-slip-keuangan {
                display: table !important;
                width: 100% !important;
                border-collapse: collapse !important;
                border: 1px solid #dee2e6 !important;
                background: #ffffff !important;
                border-radius: 8px !important;
                box-shadow: none !important;
                margin-bottom: 0 !important;
            }
            .print-container table.table-slip-keuangan tbody,
            table.table-slip-keuangan tbody {
                display: table-row-group !important;
                border: none !important;
                gap: 0 !important;
            }
            .print-container table.table-slip-keuangan tbody tr,
            table.table-slip-keuangan tbody tr {
                display: table-row !important;
                border: none !important;
                border-bottom: 1px solid #dee2e6 !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                gap: 0 !important;
                background: transparent !important;
            }
            .print-container table.table-slip-keuangan tr:nth-child(even),
            table.table-slip-keuangan tr:nth-child(even) {
                background-color: #f8fafc !important;
            }
            .print-container table.table-slip-keuangan tbody tr th,
            table.table-slip-keuangan tbody tr th {
                display: table-cell !important;
                text-align: left !important;
                padding: 10px 12px !important;
                font-size: 13px !important;
                font-weight: 600 !important;
                color: #334155 !important;
                border: 1px solid #dee2e6 !important;
                vertical-align: middle !important;
                width: auto !important;
                line-height: 1.35 !important;
                white-space: normal !important;
                word-break: break-word !important;
                box-shadow: none !important;
                background: inherit !important;
            }
            .print-container table.table-slip-keuangan tbody tr td,
            table.table-slip-keuangan tbody tr td {
                display: table-cell !important;
                text-align: right !important;
                padding: 10px 12px !important;
                font-size: 13px !important;
                font-weight: 700 !important;
                border: 1px solid #dee2e6 !important;
                vertical-align: middle !important;
                width: 1% !important;
                white-space: nowrap !important;
                box-shadow: none !important;
                background: inherit !important;
            }
            table.table-slip-keuangan tr td[data-label]::before,
            table.table-slip-keuangan tr th[data-label]::before {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Slip Keuangan (Pemasukan &amp; Pengeluaran)</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>!</span>
            </div>
        </nav>
        <?php include dirname(__DIR__, 2) . '/templates/report_nav.php'; ?>

        <div class="filter-card">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Mulai</label>
                        <input type="date" class="form-control" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Akhir</label>
                        <input type="date" class="form-control" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="filter-btn-group w-100">
                            <button type="submit" class="btn btn-primary flex-fill">
                                <i class="fas fa-search"></i> Filter
                            </button>
                            <a href="slip_keuangan.php?reset=1" class="btn btn-secondary flex-fill">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="no-print d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <h2 class="mb-0">Slip Pemasukan &amp; Pengeluaran</h2>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <form method="POST" action="" class="d-inline">
                    <input type="hidden" name="action" value="save_slip">
                    <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                    <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                    <button type="submit" class="btn btn-success"><i class="fas fa-save me-2"></i>Simpan Slip</button>
                </form>
                <button id="btn-print-slip-keuangan" class="btn btn-primary" type="button"><i class="fas fa-print me-2"></i>Cetak Slip</button>
                <button id="btn-print-slip-thermal" class="btn btn-info" type="button"><i class="fas fa-receipt me-2"></i>Cetak Struk (Thermal)</button>
            </div>
        </div>

        <div class="print-container">
            <?php if (!empty($settings['logo_toko'])): ?>
                <?php echo renderStoreLogoReportHtml($settings['logo_toko']); ?>
            <?php endif; ?>
            <h2 style="text-align: center; margin-bottom: 20px;">Slip Pemasukan & Pengeluaran</h2>
            <div style="text-align: center; margin-bottom: 12px;">
                <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                <?php if ($alamat_toko_report !== ''): ?>
                    <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                <?php endif; ?>
            </div>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo $is_reset ? '-' : date('d/m/Y', strtotime($start_date)); ?> - <?php echo $is_reset ? '-' : date('d/m/Y', strtotime($end_date)); ?></p>
            <div class="table-scroll-container keep-desktop-table">
                <table class="table table-bordered table-slip-keuangan keep-desktop-table">
                <tbody>
                    <tr>
                        <th>Omset Penjualan (Kotor)</th>
                        <td style="text-align: right;"><?php echo formatAmount($omzet, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Retur Penjualan</th>
                        <td style="text-align: right;"><?php echo formatAmount($retur_penjualan, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Net Sales (Omset - Retur)</th>
                        <td style="text-align: right; font-weight: bold; color: #0d6efd;"><?php echo formatAmount($net_sales, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Keuntungan Kotor</th>
                        <td style="text-align: right;"><?php echo formatAmount($keuntungan_kotor, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Potongan Profit Retur (Disetujui)</th>
                        <td style="text-align: right; color: #dc3545;"><?php echo formatAmount($potongan_profit_retur, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Keuntungan Bersih (Final)</th>
                        <td style="text-align: right; font-weight: bold; color: #0d6efd;"><?php echo formatAmount($keuntungan_bersih, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Piutang Belum Lunas (Total Saat Ini)</th>
                        <td style="text-align: right;"><?php echo formatAmount($piutang, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Pembayaran Piutang</th>
                        <td style="text-align: right;"><?php echo formatAmount($pembayaran_piutang, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Pengeluaran</th>
                        <td style="text-align: right;"><?php echo formatAmount($pengeluaran, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Uang Tunai</th>
                        <td style="text-align: right;"><?php echo formatAmount($uang_tunai, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Uang Non-Tunai</th>
                        <td style="text-align: right;"><?php echo formatAmount($uang_non_tunai, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Total Pembeli</th>
                        <td style="text-align: right;"><?php echo $is_reset ? '-' : $total_pembeli . ' pembeli'; ?></td>
                    </tr>
                    <tr>
                        <th>Saldo Bersih (Keuntungan Bersih - Pengeluaran - Piutang Belum Lunas (Total Saat Ini) + Pembayaran Piutang)</th>
                        <td style="text-align: right; font-weight: bold; color: <?php echo $saldo_bersih < 0 ? '#e74c3c' : '#27ae60'; ?>;"><?php echo $is_reset ? '-' : ('Rp ' . number_format($saldo_bersih, 0, ',', '.') . ' (' . $status_saldo . ')'); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        </div>

        <?php
        $thermal_paper_mm = 58;
        if (!empty($report_printer['paper_width']) && preg_match('/^(\d+)/', (string)$report_printer['paper_width'], $mPaper)) {
            $parsedMm = (int)$mPaper[1];
            if ($parsedMm >= 48 && $parsedMm <= 120) {
                $thermal_paper_mm = $parsedMm;
            }
        }
        $thermal_printable_mm = ($thermal_paper_mm >= 75) ? 72 : 48;
        $thermal_logo_html = !empty($settings['logo_toko'])
            ? renderStoreLogoReceiptHtml($settings['logo_toko'], '42px', '130px')
            : '';
        $thermal_periode_text = ($is_reset ? '-' : date('d/m/Y', strtotime($start_date))) . ' - ' . ($is_reset ? '-' : date('d/m/Y', strtotime($end_date)));
        ?>
        <!-- Thermal Printer Container (58mm/80mm) - Hidden by default -->
        <div id="slip-thermal-container" data-paper-width-mm="<?php echo $thermal_paper_mm; ?>" data-printable-mm="<?php echo $thermal_printable_mm; ?>" data-periode="<?php echo htmlspecialchars($thermal_periode_text, ENT_QUOTES, 'UTF-8'); ?>" style="display: none; width: <?php echo $thermal_printable_mm; ?>mm; max-width: 100%; margin: 0 auto; font-family: 'Courier New', monospace; font-size: 10px; line-height: 1.35; padding: 1mm 2mm; background: white;">
            <div style="text-align: center; border-bottom: 1px dashed #000; padding-bottom: 8px; margin-bottom: 10px;">
                <?php if ($thermal_logo_html !== ''): ?>
                    <?php echo $thermal_logo_html; ?>
                <?php endif; ?>
                <div style="font-weight: bold; font-size: 12px;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                <?php if ($alamat_toko_report !== ''): ?>
                    <div style="font-size: 9px; color: #333;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                <?php endif; ?>
                <div style="font-size: 9px; margin-top: 3px;">================================</div>
            </div>

            <div style="text-align: center; margin-bottom: 10px;">
                <div style="font-weight: bold;">SLIP PEMASUKAN &amp; PENGELUARAN</div>
                <div style="font-size: 9px;">Periode: <?php echo htmlspecialchars($thermal_periode_text); ?></div>
                <div style="font-size: 9px; margin-top: 3px;"><?php echo date('d/m/Y H:i'); ?></div>
            </div>

            <div style="border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 8px 0; margin: 10px 0; text-align: left; font-size: 10px;">
                <?php
                $thermal_rows = [
                    ['label' => 'Omset Penjualan', 'value' => formatAmount($omzet, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Retur Penjualan', 'value' => formatAmount($retur_penjualan, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Net Sales', 'value' => formatAmount($net_sales, $is_reset), 'bold' => true, 'style' => 'font-weight: bold;'],
                    ['label' => 'Keuntungan Kotor', 'value' => formatAmount($keuntungan_kotor, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Potongan Profit Retur', 'value' => formatAmount($potongan_profit_retur, $is_reset), 'bold' => false, 'style' => 'color: #dc3545;'],
                    ['label' => 'Keuntungan Bersih', 'value' => formatAmount($keuntungan_bersih, $is_reset), 'bold' => true, 'style' => 'font-weight: bold; color: #0d6efd;'],
                    ['label' => 'Piutang Belum Lunas', 'value' => formatAmount($piutang, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Pembayaran Piutang', 'value' => formatAmount($pembayaran_piutang, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Pengeluaran', 'value' => formatAmount($pengeluaran, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Uang Tunai', 'value' => formatAmount($uang_tunai, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Uang Non-Tunai', 'value' => formatAmount($uang_non_tunai, $is_reset), 'bold' => false, 'style' => ''],
                    ['label' => 'Total Pembeli', 'value' => $is_reset ? '-' : number_format($total_pembeli, 0, ',', '.'), 'bold' => false, 'style' => ''],
                ];
                foreach ($thermal_rows as $trItem):
                ?>
                <div data-thermal-row="1"
                     data-label="<?php echo htmlspecialchars($trItem['label'], ENT_QUOTES, 'UTF-8'); ?>"
                     data-value="<?php echo htmlspecialchars($trItem['value'], ENT_QUOTES, 'UTF-8'); ?>"
                     data-bold="<?php echo $trItem['bold'] ? '1' : '0'; ?>"
                     style="display: flex; justify-content: space-between; gap: 6px; margin-bottom: 4px; <?php echo $trItem['style']; ?>">
                    <span><?php echo htmlspecialchars($trItem['label']); ?>:</span>
                    <span style="text-align: right; white-space: nowrap;"><?php echo htmlspecialchars($trItem['value']); ?></span>
                </div>
                <?php endforeach; ?>
                <?php
                $saldo_val_text = $is_reset ? '-' : ('Rp ' . number_format($saldo_bersih, 0, ',', '.') . ' (' . $status_saldo . ')');
                ?>
                <div data-thermal-row="1"
                     data-label="Saldo Bersih"
                     data-value="<?php echo htmlspecialchars($saldo_val_text, ENT_QUOTES, 'UTF-8'); ?>"
                     data-bold="1"
                     style="display: flex; justify-content: space-between; gap: 6px; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #000; font-weight: bold;">
                    <span>Saldo Bersih:</span>
                    <span style="text-align: right; white-space: nowrap; color: <?php echo $saldo_bersih < 0 ? '#e74c3c' : '#27ae60'; ?>;"><?php echo htmlspecialchars($saldo_val_text); ?></span>
                </div>
            </div>

            <div style="text-align: center; font-size: 9px; margin-top: 10px;">
                <div>Terima kasih</div>
                <div style="margin-top: 3px;">================================</div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/report-kiosk-print.js"></script>
    <script id="slip-keuangan-print-config" type="application/json"><?php
        echo json_encode([
            'settingKey' => (string)($report_printer['setting_key'] ?? ''),
            'printerName' => (string)($report_printer['printer_name'] ?? ''),
            'printerType' => (string)($report_printer['printer_type'] ?? ''),
            'cssUrl' => (string)$report_print_css_url,
            'paperWidth' => (string)($report_printer['paper_width'] ?? '210mm'),
            'pageMargin' => (string)($report_printer['page_margin'] ?? '10mm'),
            'bodyFontSize' => (string)($report_printer['body_font_size'] ?? '12px'),
            'tableFontSize' => (string)($report_printer['table_font_size'] ?? '11px')
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?></script>
    <!-- Print Service Client for server-side printer support -->
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script src="../../assets/js/modules/reports/slip-keuangan.js"></script>
    
    <!-- Thermal Printer Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const btnPrintThermal = document.getElementById('btn-print-slip-thermal');
            if (btnPrintThermal) {
                btnPrintThermal.addEventListener('click', function() {
                    printThermalSlip();
                });
            }
        });

        function printThermalSlip() {
            const thermalContainer = document.getElementById('slip-thermal-container');
            if (!thermalContainer) {
                alert('Konten struk tidak ditemukan!');
                return;
            }

            // Get printer settings from config
            const configElement = document.getElementById('slip-keuangan-print-config');
            let thermalPrinterName = 'POS58';
            if (configElement) {
                try {
                    const config = JSON.parse(configElement.textContent || '{}');
                    thermalPrinterName = config.printerName || 'POS58';
                } catch (e) {
                    console.warn('Gagal parse config printer:', e);
                }
            }

            // Get thermal content
            const thermalContent = thermalContainer.innerHTML;

            const paperWidthMm = parseInt(thermalContainer.getAttribute('data-paper-width-mm') || '58', 10) || 58;
            const printableMm = parseInt(thermalContainer.getAttribute('data-printable-mm') || String(paperWidthMm >= 75 ? 72 : 48), 10) || 48;
            const periodeText = thermalContainer.getAttribute('data-periode') || '';

            // Wrap dengan CSS untuk thermal printer sesuai lebar kertas
            const wrappedHtml = `
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Cetak Struk Thermal</title>
    <style>
        @page {
            size: ${paperWidthMm}mm auto;
            margin: 0;
        }
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Courier New', monospace;
            width: ${printableMm}mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 0;
            background: white;
            color: #000;
        }
        
        .receipt-logo-wrapper {
            text-align: center;
            margin-bottom: 4px;
        }
        .receipt-logo {
            max-width: 100%;
            height: auto;
            object-fit: contain;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        @media print {
            html, body {
                width: ${printableMm}mm;
                max-width: 100%;
                margin: 0;
                padding: 1mm 2mm;
            }
        }
    </style>
</head>
<body>
    ${thermalContent}
</body>
</html>
            `;

            const btnPrintThermal = document.getElementById('btn-print-slip-thermal');
            if (typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function') {
                const structuredRows = [];
                thermalContainer.querySelectorAll('[data-thermal-row="1"]').forEach(function(el) {
                    const lbl = (el.getAttribute('data-label') || '').trim();
                    const val = (el.getAttribute('data-value') || '').trim();
                    const isBold = el.getAttribute('data-bold') === '1';
                    if (lbl !== '' || val !== '') {
                        structuredRows.push({ label: lbl, value: val, bold: isBold });
                    }
                });
                window.PrintServiceClient.printDocument({
                    docType: 'report',
                    docRef: 'SLIP-KEUANGAN-' + new Date().toISOString().slice(0, 10),
                    docData: {
                        title: 'SLIP PEMASUKAN & PENGELUARAN',
                        subtitle: periodeText ? ('Periode: ' + periodeText) : 'Ringkasan Slip Thermal',
                        rows: structuredRows
                    },
                    paperWidth: paperWidthMm,
                    printerName: thermalPrinterName,
                    triggerButton: btnPrintThermal,
                    allowBrowserFallback: true,
                    browserPrintFn: function() { printThermalWithFallback(wrappedHtml); },
                    onSuccess: function(res) {
                        if (res && res.mode !== 'browser_print') {
                            alert(res.message || 'Slip keuangan berhasil dicetak.');
                        }
                    },
                    onError: function(errMsg) {
                        alert(errMsg || 'Gagal mencetak slip thermal.');
                    }
                });
            } else {
                printThermalWithFallback(wrappedHtml);
            }
        }

        function printThermalWithFallback(htmlContent) {
            const printWindow = window.open('', 'thermal-print-window');
            if (!printWindow) {
                alert('Popup print window terblokir. Silakan izinkan popup di browser.');
                return;
            }

            printWindow.document.open();
            printWindow.document.write(htmlContent);
            printWindow.document.close();
            printWindow.focus();

            let printed = false;
            function triggerPrintOnce() {
                if (printed || printWindow.closed) return;
                printed = true;
                try {
                    printWindow.focus();
                    printWindow.print();
                } catch (e) {}
                setTimeout(function() {
                    try {
                        if (!printWindow.closed) printWindow.close();
                    } catch (e) {}
                }, 1200);
            }

            const imgs = Array.from(printWindow.document.querySelectorAll('img'));
            const pending = imgs.filter(function(img) { return !img.complete; });
            if (pending.length === 0) {
                setTimeout(triggerPrintOnce, 180);
            } else {
                let left = pending.length;
                const safety = setTimeout(triggerPrintOnce, 2500);
                const done = function() {
                    left -= 1;
                    if (left <= 0) {
                        clearTimeout(safety);
                        setTimeout(triggerPrintOnce, 150);
                    }
                };
                pending.forEach(function(img) {
                    img.addEventListener('load', done, { once: true });
                    img.addEventListener('error', done, { once: true });
                });
            }
        }
    </script>
</body>
</html>
