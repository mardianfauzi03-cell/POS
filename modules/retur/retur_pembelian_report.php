<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once '../../config/db.php';
require_once '../../helpers/menu_access_helper.php';
require_once '../../helpers/log_helper.php';
require_once '../../helpers/store_helper.php';

// Enforce menu access
enforceMenuAccess($conn, 'retur_pembelian');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Get parameters
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$status_filter = $_GET['status'] ?? '';
$alasan_filter = $_GET['alasan'] ?? '';

// Get store settings (scoped to active store)
$settings = getStoreSettings($conn, $tenantId, $storeId);
$nama_toko_report = trim((string)($settings['nama_toko'] ?? 'Toko'));
$alamat_toko_report = trim((string)($settings['alamat_toko'] ?? ''));

// Build query
$sql = "SELECT r.*, u1.nama_pengguna as input_by, u2.nama_pengguna as approved_by 
        FROM retur_pembelian r 
        LEFT JOIN pengguna u1 ON r.diinput_oleh = u1.id 
        LEFT JOIN pengguna u2 ON r.disetujui_oleh = u2.id 
        WHERE r.tenant_id = ? AND r.store_id = ? AND DATE(r.tanggal_retur) BETWEEN ? AND ?";

$params = [$tenantId, $storeId, $date_from, $date_to];
$types = 'iiss';

if (!empty($status_filter)) {
    $sql .= " AND r.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($alasan_filter)) {
    $sql .= " AND r.alasan_retur = ?";
    $params[] = $alasan_filter;
    $types .= 's';
}

$sql .= " ORDER BY r.tanggal_retur DESC";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$returns = [];
$total_retur = 0;
$total_nilai = 0;
$by_status = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
$by_reason = [];

while ($row = $result->fetch_assoc()) {
    $returns[] = $row;
    $total_retur++;
    $total_nilai += $row['total_retur'];
    $by_status[$row['status']]++;
    
    if (!isset($by_reason[$row['alasan_retur']])) {
        $by_reason[$row['alasan_retur']] = ['count' => 0, 'nilai' => 0];
    }
    $by_reason[$row['alasan_retur']]['count']++;
    $by_reason[$row['alasan_retur']]['nilai'] += $row['total_retur'];
}

$stmt->close();

// Get unique reasons for filter (scoped to active store)
$reasons_result = $conn->query("SELECT DISTINCT alasan_retur FROM retur_pembelian WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY alasan_retur");
$reasons = [];
while ($row = $reasons_result->fetch_assoc()) {
    $reasons[] = $row['alasan_retur'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Retur Pembelian - <?php echo htmlspecialchars($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/print-reports.css" rel="stylesheet">
    <style>
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .stat-box {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #667eea;
            margin-bottom: 15px;
        }
        
        .stat-box.danger {
            border-left-color: #dc3545;
        }
        
        .stat-box h6 {
            color: #6c757d;
            font-size: 12px;
            margin-bottom: 5px;
            text-transform: uppercase;
        }
        
        .stat-box .value {
            font-size: 24px;
            font-weight: 700;
            color: #495057;
        }
        
        .table-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        /* Add padding to prevent content from being hidden behind fixed sidebar footer */
        .main-content {
            padding-bottom: 120px;
        }
    </style>
</head>
<body>
    <?php include '../../templates/sidebar.php'; ?>
    
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Laporan Retur Pembelian</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>!</span>
            </div>
        </nav>
        <div class="content-wrapper">
            <!-- Filter Section -->
            <div class="filter-section no-print">
                <h5 class="mb-3">Filter Laporan</h5>
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Dari Tanggal</label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sampai Tanggal</label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">-- Semua Status --</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Alasan</label>
                        <select name="alasan" class="form-select">
                            <option value="">-- Semua Alasan --</option>
                            <?php foreach ($reasons as $reason): ?>
                                <option value="<?php echo htmlspecialchars($reason); ?>" <?php echo $alasan_filter === $reason ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($reason); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-filter"></i> Filter
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Statistics -->
            <div class="row mb-4 no-print">
                <div class="col-md-3">
                    <div class="stat-box">
                        <h6>Total Retur</h6>
                        <div class="value"><?php echo $total_retur; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-box">
                        <h6>Total Nilai</h6>
                        <div class="value">Rp <?php echo number_format($total_nilai, 0, ',', '.'); ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-box">
                        <h6>Pending</h6>
                        <div class="value"><?php echo $by_status['pending']; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-box">
                        <h6>Approved</h6>
                        <div class="value" style="color: #28a745;"><?php echo $by_status['approved']; ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Reasons Analysis -->
            <?php if (!empty($by_reason)): ?>
            <div class="table-section mb-4 no-print">
                <h5 class="mb-3">Analisis Alasan Retur</h5>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Alasan</th>
                            <th>Jumlah</th>
                            <th>Total Nilai</th>
                            <th>Persentase</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($by_reason as $alasan => $data): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($alasan); ?></td>
                            <td><?php echo $data['count']; ?></td>
                            <td>Rp <?php echo number_format($data['nilai'], 0, ',', '.'); ?></td>
                            <td><?php echo $total_retur > 0 ? round(($data['count'] / $total_retur) * 100) : 0; ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            
            <!-- Print Button -->
            <div class="no-print mb-3 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" onclick="printReturPurchaseReport(this)">
                    <i class="fas fa-print"></i> Cetak
                </button>
            </div>
            
            <!-- Print Container -->
            <div class="print-container">
                <h2>Laporan Retur Pembelian</h2>
                <div style="text-align: center; margin-bottom: 12px;">
                    <div style="font-weight: 700;"><?php echo htmlspecialchars($nama_toko_report); ?></div>
                    <?php if ($alamat_toko_report !== ''): ?>
                        <div style="font-size: 0.9rem; color: #666;"><?php echo nl2br(htmlspecialchars($alamat_toko_report)); ?></div>
                    <?php endif; ?>
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>No Retur</th>
                            <th>Tanggal</th>
                            <th>No Pembelian</th>
                            <th>Produk</th>
                            <th>Supplier</th>
                            <th style="text-align: center;">Jumlah</th>
                            <th>Alasan</th>
                            <th style="text-align: right;">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($returns)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    Tidak ada data
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($returns as $item): ?>
                            <tr>
                                <td data-label="No Retur"><strong><?php echo htmlspecialchars($item['nomor_retur']); ?></strong></td>
                                <td data-label="Tanggal"><?php echo date('d/m/Y H:i', strtotime($item['tanggal_retur'])); ?></td>
                                <td data-label="No Pembelian"><?php echo htmlspecialchars($item['nomor_pembelian']); ?></td>
                                <td data-label="Produk"><strong><?php echo htmlspecialchars($item['nama_produk']); ?></strong></td>
                                <td data-label="Supplier"><?php echo htmlspecialchars($item['nama_suplier'] ?? '-'); ?></td>
                                <td data-label="Jumlah" style="text-align: center;"><?php echo $item['jumlah_retur'] . ' ' . htmlspecialchars($item['satuan_digunakan']); ?></td>
                                <td data-label="Alasan"><?php echo htmlspecialchars($item['alasan_retur']); ?></td>
                                <td data-label="Total Nilai" style="text-align: right; color: #dc2626; font-weight: 700;">Rp <?php echo number_format($item['total_retur'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script>
        function printReturPurchaseReport(btn) {
            if (typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function') {
                const rows = [];
                document.querySelectorAll('.print-container tbody tr').forEach(function(tr) {
                    const tds = tr.querySelectorAll('td');
                    if (tds.length >= 8) {
                        rows.push({
                            label: (tds[0].textContent || '').trim() + ' - ' + (tds[3].textContent || '').trim(),
                            detail: (tds[5].textContent || '').trim() + ' | ' + (tds[6].textContent || '').trim(),
                            value: (tds[7].textContent || '').trim()
                        });
                    }
                });
                window.PrintServiceClient.printDocument({
                    docType: 'report',
                    docRef: 'RETUR-BELI-' + <?php echo json_encode($date_from . '_' . $date_to); ?>,
                    docData: {
                        title: 'LAPORAN RETUR PEMBELIAN',
                        subtitle: <?php echo json_encode($date_from . ' s/d ' . $date_to); ?>,
                        meta: [
                            { label: 'Total Retur', value: String(<?php echo (int)$total_retur; ?>) }
                        ],
                        rows: rows.slice(0, 40),
                        totals: [
                            { label: 'TOTAL NILAI', value: 'Rp <?php echo number_format($total_nilai, 0, ',', '.'); ?>', bold: true }
                        ]
                    },
                    triggerButton: btn || null,
                    allowBrowserFallback: true,
                    browserPrintFn: function() { window.print(); },
                    onSuccess: function(res) {
                        if (res && res.mode !== 'browser_print') {
                            alert(res.message || 'Laporan retur dikirim ke printer.');
                        }
                    },
                    onError: function(errMsg) {
                        alert(errMsg || 'Gagal mencetak laporan retur.');
                    }
                });
                return;
            }
            window.print();
        }
        window.addEventListener('afterprint', () => {
            window.close();
        });
    </script>
</body>
</html>
