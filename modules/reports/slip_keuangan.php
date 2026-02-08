<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/log_helper.php';

if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// Fetch printer settings
$settings_query = "SELECT * FROM pengaturan WHERE id = 1";
$settings_result = $conn->query($settings_query);
$settings = $settings_result->fetch_assoc() ?? ['printer_laporan' => 'A4'];
$ukuran_kertas = $settings['printer_laporan'] ?? 'A4';

$is_reset = isset($_GET['reset']) && $_GET['reset'] === '1';
$start_date = $is_reset ? '' : (isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01'));
$end_date = $is_reset ? '' : (isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d'));

// Calculate totals
function getTotal($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ? (float)($row['total'] ?? 0) : 0;
}

$omzet = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(subtotal) AS total FROM transaksi_detail WHERE DATE(tanggal_transaksi) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

$keuntungan = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(keuntungan) AS total FROM transaksi_detail WHERE DATE(tanggal_transaksi) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

$piutang = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(sisa_jumlah) AS total FROM piutang WHERE DATE(dibuat_pada) BETWEEN ? AND ? AND status IN ('unpaid','partial')",
    'ss',
    [$start_date, $end_date]
);

$pembayaran_piutang = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(jumlah_pembayaran) AS total FROM pembayaran_piutang WHERE DATE(tanggal_pembayaran) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

$pengeluaran = $is_reset ? 0 : getTotal(
    $conn,
    "SELECT SUM(jumlah) AS total FROM pengeluaran WHERE DATE(tanggal_pengeluaran) BETWEEN ? AND ?",
    'ss',
    [$start_date, $end_date]
);

$saldo_bersih = $keuntungan - $pengeluaran - $piutang + $pembayaran_piutang;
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

    // Generate nomor_slip: SLK + YYYYMMDD + 4 digits
    $date_prefix = date('Ymd');
    $check = $conn->prepare("SELECT COUNT(*) AS count FROM slip_keuangan WHERE nomor_slip LIKE ?");
    $pattern = 'SLK' . $date_prefix . '%';
    $check->bind_param('s', $pattern);
    $check->execute();
    $res = $check->get_result();
    $row = $res ? $res->fetch_assoc() : ['count' => 0];
    $count = (int)($row['count'] ?? 0) + 1;
    $check->close();
    $nomor_slip = 'SLK' . $date_prefix . str_pad($count, 4, '0', STR_PAD_LEFT);

    $stmt = $conn->prepare("INSERT INTO slip_keuangan (nomor_slip, tanggal_awal, tanggal_akhir, omzet, keuntungan, piutang, pembayaran_piutang, pengeluaran, saldo_bersih, pengguna_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('sssddddddi', $nomor_slip, $tanggal_awal, $tanggal_akhir, $omzet, $keuntungan, $piutang, $pembayaran_piutang, $pengeluaran, $saldo_bersih, $user_id);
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Slip Pemasukan & Pengeluaran</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <link href="../../assets/css/modules/reports/slip-keuangan.css" rel="stylesheet">
    <style>
        @media print {
            @page {
                size: <?php echo $ukuran_kertas; ?>mm auto;
                margin: <?php echo $ukuran_kertas == '80' ? '5mm' : '3mm'; ?>;
            }
            body { width: <?php echo $ukuran_kertas; ?>mm; margin: 0 auto; }
        }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="main-content">
        <div class="filter-card" style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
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
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Filter
                        </button>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <a href="slip_keuangan.php?reset=1" class="btn btn-secondary w-100">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <div class="no-print d-flex justify-content-between align-items-center mb-4">
            <h2>Slip Pemasukan & Pengeluaran</h2>
            <div>
                <form method="POST" action="" class="d-inline">
                    <input type="hidden" name="action" value="save_slip">
                    <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                    <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                    <button type="submit" class="btn btn-success"><i class="fas fa-save me-2"></i>Simpan Slip</button>
                </form>
                <button class="btn btn-primary" onclick="printPage({title: 'Slip Keuangan'})"><i class="fas fa-print me-2"></i>Cetak Slip</button>
            </div>
        </div>

        <div class="print-container">
            <h2 style="text-align: center; margin-bottom: 20px;">Slip Pemasukan & Pengeluaran</h2>
            <p style="text-align: right; margin-bottom: 15px; color: #666;">Periode: <?php echo $is_reset ? '-' : date('d/m/Y', strtotime($start_date)); ?> - <?php echo $is_reset ? '-' : date('d/m/Y', strtotime($end_date)); ?></p>
            <table class="table table-bordered">
                <tbody>
                    <tr>
                        <th>Omset Penjualan</th>
                        <td style="text-align: right;"><?php echo formatAmount($omzet, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Keuntungan</th>
                        <td style="text-align: right;"><?php echo formatAmount($keuntungan, $is_reset); ?></td>
                    </tr>
                    <tr>
                        <th>Piutang (Belum Lunas)</th>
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
                        <th>Saldo Bersih (Keuntungan - Pengeluaran - Piutang + Pembayaran Piutang)</th>
                        <td style="text-align: right; font-weight: bold; color: <?php echo $saldo_bersih < 0 ? '#e74c3c' : '#27ae60'; ?>;"><?php echo $is_reset ? '-' : ('Rp ' . number_format($saldo_bersih, 0, ',', '.') . ' (' . $status_saldo . ')'); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- QZ Tray Dependencies -->
    <?php if (file_exists(__DIR__ . '/../../assets/vendor/qz-tray/qz-tray.js')): ?>
        <script src="../../assets/vendor/qz-tray/rsvp.min.js"></script>
        <script src="../../assets/vendor/qz-tray/sha256.min.js"></script>
        <script src="../../assets/vendor/qz-tray/qz-tray.js"></script>
    <?php endif; ?>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/qz-print-helper.js"></script>
    <?php
    $settings_query = "SELECT * FROM pengaturan WHERE id = 1";
    $settings_result = $conn->query($settings_query);
    $settings = $settings_result->fetch_assoc() ?? [];
    ?>
    <script>
        window.PRINTER_CONFIG = {printerName: <?php echo json_encode($settings['nama_printer_laporan'] ?? ''); ?>};
    </script>
</body>
</html>
