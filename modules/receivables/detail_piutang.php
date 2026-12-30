<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'receivables'
enforceMenuAccess($conn, 'receivables');
$tenantId = (int)requireValidTenantContext(false);
$storeId = (int)getCurrentStoreId();

$piutang_id = intval($_GET['id'] ?? 0);
$piutang = null;
$stmtPiutang = $conn->prepare("SELECT p.*, pel.nama as nama_pelanggan, pel.telepon, pel.alamat, u.nama_pengguna as dibuat_oleh_nama 
                         FROM piutang p 
                         LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id AND pel.tenant_id = p.tenant_id AND pel.store_id = p.store_id
                         LEFT JOIN pengguna u ON p.dibuat_oleh = u.id 
                         WHERE p.id = ? AND p.tenant_id = ? AND p.store_id = ?");
if ($stmtPiutang) {
    $stmtPiutang->bind_param('iii', $piutang_id, $tenantId, $storeId);
    $stmtPiutang->execute();
    $resPiutang = $stmtPiutang->get_result();
    $piutang = $resPiutang ? $resPiutang->fetch_assoc() : null;
    $stmtPiutang->close();
}

if (!$piutang) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Piutang tidak ditemukan'];
    header("Location: piutang.php");
    exit;
}

$pembayaran_rows = [];
$stmtPembayaran = $conn->prepare("SELECT pp.*, u.nama_pengguna as dibuat_oleh_nama 
                                 FROM pembayaran_piutang pp 
                                 LEFT JOIN pengguna u ON pp.dibuat_oleh = u.id 
                                 WHERE pp.piutang_id = ? AND pp.tenant_id = ? AND pp.store_id = ?
                                 ORDER BY pp.tanggal_pembayaran DESC");
if ($stmtPembayaran) {
    $stmtPembayaran->bind_param('iii', $piutang_id, $tenantId, $storeId);
    $stmtPembayaran->execute();
    $resPembayaran = $stmtPembayaran->get_result();
    while ($resPembayaran && $pr = $resPembayaran->fetch_assoc()) {
        $pembayaran_rows[] = $pr;
    }
    $stmtPembayaran->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Detail Piutang - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/receivables/detail_piutang.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-receivables.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <?php include '../../templates/sidebar.php'; ?>
    
    <div class="main-content">
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2>Detail Piutang</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <div class="mb-3 d-flex flex-wrap gap-2">
            <a href="piutang.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
            <button type="button" class="btn btn-primary" onclick="printPaymentHistory(this)">
                <i class="fas fa-print"></i> Cetak Piutang
            </button>
            <?php if ($piutang['status'] != 'paid'): ?>
            <button class="btn btn-success" onclick="bayarPiutang(<?php echo $piutang['id']; ?>, '<?php echo $piutang['nomor_faktur']; ?>', <?php echo $piutang['sisa_jumlah']; ?>)">
                <i class="fas fa-money-bill"></i> Bayar Piutang
            </button>
            <?php endif; ?>
        </div>

        <!-- Piutang Info -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5>Informasi Piutang</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-borderless mobile-receivables-kv-table">
                            <tr>
                                <th width="40%">No. Faktur:</th>
                                <td><?php echo htmlspecialchars($piutang['nomor_faktur']); ?></td>
                            </tr>
                            <tr>
                                <th>No. Struk:</th>
                                <td><?php echo htmlspecialchars($piutang['nomor_struk'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th>Pelanggan:</th>
                                <td><?php echo htmlspecialchars($piutang['nama_pelanggan'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th>Telepon:</th>
                                <td><?php echo htmlspecialchars($piutang['telepon'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th>Alamat:</th>
                                <td><?php echo htmlspecialchars($piutang['alamat'] ?? '-'); ?></td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless mobile-receivables-kv-table">
                            <tr>
                                <th width="40%">Total Jumlah:</th>
                                <td>Rp <?php echo number_format($piutang['total_jumlah'], 0, ',', '.'); ?></td>
                            </tr>
                            <tr>
                                <th>Jumlah Dibayar:</th>
                                <td>Rp <?php echo number_format($piutang['jumlah_dibayar'], 0, ',', '.'); ?></td>
                            </tr>
                            <tr>
                                <th>Sisa Jumlah:</th>
                                <td class="text-danger"><strong>Rp <?php echo number_format($piutang['sisa_jumlah'], 0, ',', '.'); ?></strong></td>
                            </tr>
                            <tr>
                                <th>Jatuh Tempo:</th>
                                <td><?php echo date('d F Y', strtotime($piutang['tanggal_jatuh_tempo'])); ?></td>
                            </tr>
                            <tr>
                                <th>Status:</th>
                                <td>
                                    <?php
                                    $status_class = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success', 'overdue' => 'dark'];
                                    $status_label = ['unpaid' => 'Belum Dibayar', 'partial' => 'Sebagian', 'paid' => 'Lunas', 'overdue' => 'Lewat Tempo'];
                                    ?>
                                    <span class="badge bg-<?php echo $status_class[$piutang['status']]; ?>">
                                        <?php echo $status_label[$piutang['status']]; ?>
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                <?php if ($piutang['catatan']): ?>
                <div class="mt-3">
                    <strong>Catatan:</strong>
                    <p><?php echo nl2br(htmlspecialchars($piutang['catatan'])); ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Riwayat Pembayaran -->
        <div class="card">
            <div class="card-header bg-success text-white">
                <h5>Riwayat Pembayaran</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($pembayaran_rows)): ?>
                <div class="mobile-only-view">
                    <div class="mobile-crud-list">
                        <?php foreach ($pembayaran_rows as $pembayaran):
                            $metode_label = ['cash' => 'Cash', 'transfer' => 'Transfer', 'debit' => 'Debit', 'credit' => 'Credit'];
                            $metodeTxt = $metode_label[$pembayaran['metode_pembayaran']] ?? strtoupper((string)$pembayaran['metode_pembayaran']);
                        ?>
                        <article class="mobile-crud-item">
                            <div class="mobile-crud-card-top">
                                <div class="mobile-crud-card-main">
                                    <div class="mobile-crud-card-title text-success">Rp <?php echo number_format($pembayaran['jumlah_pembayaran'], 0, ',', '.'); ?></div>
                                    <div class="mobile-crud-card-subtitle">
                                        <span><?php echo date('d/m/Y H:i', strtotime($pembayaran['tanggal_pembayaran'])); ?></span>
                                        <span>•</span>
                                        <span><?php echo htmlspecialchars($pembayaran['dibuat_oleh_nama'] ?? '-'); ?></span>
                                    </div>
                                </div>
                                <span class="badge bg-info-subtle text-info-emphasis border"><?php echo htmlspecialchars($metodeTxt); ?></span>
                            </div>
                            <?php if (!empty($pembayaran['catatan'])): ?>
                            <div class="small text-muted"><?php echo htmlspecialchars($pembayaran['catatan']); ?></div>
                            <?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="desktop-table-hide-mobile">
                <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jumlah</th>
                            <th>Metode</th>
                            <th>Catatan</th>
                            <th>Diproses Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pembayaran_rows as $pembayaran): ?>
                        <tr>
                            <td data-label="Tanggal"><?php echo date('d/m/Y H:i', strtotime($pembayaran['tanggal_pembayaran'])); ?></td>
                            <td data-label="Jumlah">Rp <?php echo number_format($pembayaran['jumlah_pembayaran'], 0, ',', '.'); ?></td>
                            <td data-label="Metode">
                                <?php
                                $metode_label = ['cash' => 'Cash', 'transfer' => 'Transfer', 'debit' => 'Debit', 'credit' => 'Credit'];
                                echo $metode_label[$pembayaran['metode_pembayaran']] ?? htmlspecialchars((string)$pembayaran['metode_pembayaran']);
                                ?>
                            </td>
                            <td data-label="Catatan"><?php echo htmlspecialchars($pembayaran['catatan'] ?? '-'); ?></td>
                            <td data-label="Diproses Oleh"><?php echo htmlspecialchars($pembayaran['dibuat_oleh_nama'] ?? '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                </div>
                <?php else: ?>
                <p class="text-muted mb-0">Belum ada pembayaran untuk piutang ini.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bayar Piutang Modal -->
    <div class="modal fade" id="bayarPiutangModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Pembayaran Piutang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_pembayaran.php">
                    <div class="modal-body">
                        <input type="hidden" name="piutang_id" id="bayar_piutang_id">
                        <input type="hidden" name="redirect_to" value="detail">
                        <div class="mb-3">
                            <label class="form-label">No. Faktur</label>
                            <input type="text" class="form-control" id="bayar_nomor_faktur" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sisa Piutang</label>
                            <input type="text" class="form-control" id="bayar_sisa_piutang" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Jumlah Pembayaran</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" name="jumlah_pembayaran" id="jumlah_pembayaran" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Metode Pembayaran</label>
                            <select class="form-select" name="metode_pembayaran" required>
                                <option value="cash">Cash</option>
                                <option value="transfer">Transfer</option>
                                <option value="debit">Debit</option>
                                <option value="credit">Credit</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Catatan</label>
                            <textarea class="form-control" name="catatan" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Proses Pembayaran</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/android-bluetooth-client.js?v=20261214"></script>
    <script src="../../assets/js/print-service-client.js?v=20261214"></script>
    <script>
        window.PIUTANG_PRINT_ID = <?php echo json_encode((string)$piutang['id']); ?>;
    </script>
    <script src="../../assets/js/modules/receivables/detail_piutang.js?v=20261214"></script>
</body>
</html>
