<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/shift_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

enforceMenuAccess($conn, 'setoran');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$username = $_SESSION['username'] ?? 'Kasir';
$role = strtolower($_SESSION['role'] ?? 'user');

$active_shift = getActiveShift($conn, $user_id);

// Filters (validated YYYY-MM-DD + prepared statements)
$start_date = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : date('Y-m-d');
$end_date = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : date('Y-m-d');
$filter_kasir = trim((string)($_GET['kasir'] ?? ''));
$filter_status = trim((string)($_GET['status'] ?? ''));

$where_clauses = ["s.tenant_id = ?", "s.store_id = ?", "DATE(s.tanggal_jam) BETWEEN ? AND ?"];
$types = "iiss";
$params = [$tenantId, $storeId, $start_date, $end_date];

if ($role !== 'admin') {
    $where_clauses[] = "s.user_id = ?";
    $types .= "i";
    $params[] = $user_id;
} elseif ($filter_kasir !== '') {
    $where_clauses[] = "s.nama_kasir LIKE ?";
    $types .= "s";
    $params[] = '%' . $filter_kasir . '%';
}
if ($filter_status !== '') {
    $where_clauses[] = "s.status = ?";
    $types .= "s";
    $params[] = $filter_status;
}

$where_sql = implode(' AND ', $where_clauses);

// Query Setoran (scoped tenant & store)
$query = "SELECT s.*, sk.shift_number 
          FROM setoran_kas s 
          LEFT JOIN shift_kasir sk ON s.shift_id = sk.id AND sk.tenant_id = s.tenant_id AND sk.store_id = s.store_id
          WHERE $where_sql 
          ORDER BY s.tanggal_jam DESC";
$stmtList = $conn->prepare($query);
$stmtList->bind_param($types, ...$params);
$stmtList->execute();
$result = $stmtList->get_result();

// Summary Rekap (scoped tenant & store)
$row_today = ['total_today' => 0, 'count_today' => 0];
if ($role === 'admin') {
    $stToday = $conn->prepare("SELECT COALESCE(SUM(nominal), 0) as total_today, COUNT(*) as count_today FROM setoran_kas WHERE tenant_id = ? AND store_id = ? AND DATE(tanggal_jam) = CURDATE() AND status = 'confirmed'");
    $stToday->bind_param("ii", $tenantId, $storeId);
} else {
    $stToday = $conn->prepare("SELECT COALESCE(SUM(nominal), 0) as total_today, COUNT(*) as count_today FROM setoran_kas WHERE tenant_id = ? AND store_id = ? AND DATE(tanggal_jam) = CURDATE() AND user_id = ? AND status = 'confirmed'");
    $stToday->bind_param("iii", $tenantId, $storeId, $user_id);
}
if ($stToday) {
    $stToday->execute();
    $rt = $stToday->get_result()->fetch_assoc();
    if ($rt) $row_today = $rt;
    $stToday->close();
}

// Total setoran shift aktif (scoped tenant & store)
$total_shift_aktif = 0;
if ($active_shift) {
    $ashId = (int)$active_shift['id'];
    $stShift = $conn->prepare("SELECT COALESCE(SUM(nominal), 0) as total_shift FROM setoran_kas WHERE tenant_id = ? AND store_id = ? AND shift_id = ? AND status = 'confirmed'");
    if ($stShift) {
        $stShift->bind_param("iii", $tenantId, $storeId, $ashId);
        $stShift->execute();
        $rs = $stShift->get_result()->fetch_assoc();
        if ($rs) $total_shift_aktif = (float)$rs['total_shift'];
        $stShift->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Setoran Kas - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <div class="main-content" id="main-content">
        <nav class="top-navbar mb-3">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2 class="mb-0"><i class="fas fa-hand-holding-usd me-2 text-primary"></i>Manajemen Setoran Kas</h2>
            <div class="top-info">
                <span>Kasir: <strong><?php echo htmlspecialchars($username); ?></strong></span>
            </div>
        </nav>

        <div class="container-fluid px-0">
            <!-- Rekap Summary Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-4 col-sm-6">
                    <div class="card border-0 shadow-sm p-3" style="border-radius: 12px; border-left: 4px solid #10b981 !important;">
                        <div class="text-muted small">Total Setoran Hari Ini</div>
                        <div class="fs-4 fw-bold text-success mt-1">
                            Rp <?php echo number_format($row_today['total_today'], 0, ',', '.'); ?>
                        </div>
                        <small class="text-muted"><?php echo $row_today['count_today']; ?> transaksi setoran</small>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6">
                    <div class="card border-0 shadow-sm p-3" style="border-radius: 12px; border-left: 4px solid #3b82f6 !important;">
                        <div class="text-muted small">Setoran Shift Aktif Anda</div>
                        <div class="fs-4 fw-bold text-primary mt-1">
                            Rp <?php echo number_format($total_shift_aktif, 0, ',', '.'); ?>
                        </div>
                        <small class="text-muted">
                            <?php echo $active_shift ? "Shift: " . htmlspecialchars($active_shift['shift_number']) : "Tidak ada shift aktif"; ?>
                        </small>
                    </div>
                </div>
                <div class="col-md-4 col-sm-12 d-flex align-items-center justify-content-md-end">
                    <button type="button" class="btn btn-success btn-lg px-4 shadow-sm w-100 w-md-auto" data-bs-toggle="modal" data-bs-target="#modalTambahSetoran">
                        <i class="fas fa-plus-circle me-2"></i> Tambah Setoran Kas
                    </button>
                </div>
            </div>

            <!-- Card Riwayat & Filter -->
            <div class="card border-0 shadow-sm" style="border-radius: 14px;">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-list me-2 text-primary"></i>Riwayat Setoran Kas</h5>
                </div>
                <div class="card-body p-3">
                    <!-- Filter form -->
                    <form method="GET" class="row g-2 mb-3">
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">Tanggal Mulai</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($start_date); ?>">
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">Tanggal Akhir</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($end_date); ?>">
                        </div>
                        <?php if ($role === 'admin'): ?>
                        <div class="col-md-2 col-sm-6">
                            <label class="form-label small fw-semibold">Kasir</label>
                            <input type="text" name="kasir" class="form-control form-control-sm" placeholder="Nama kasir..." value="<?php echo htmlspecialchars($filter_kasir); ?>">
                        </div>
                        <?php endif; ?>
                        <div class="col-md-2 col-sm-6">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="">-- Semua --</option>
                                <option value="confirmed" <?php echo ($filter_status === 'confirmed') ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="pending" <?php echo ($filter_status === 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="rejected" <?php echo ($filter_status === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Filter</button>
                        </div>
                    </form>

                    <?php
                    $setoranRows = [];
                    if ($result && $result->num_rows > 0) {
                        while ($r = $result->fetch_assoc()) {
                            $setoranRows[] = $r;
                        }
                    }
                    ?>

                    <!-- Mobile Setoran History Cards -->
                    <div class="mobile-only-view">
                        <div class="mobile-crud-list">
                            <?php if (!empty($setoranRows)): ?>
                                <?php foreach ($setoranRows as $row): ?>
                                <article class="mobile-crud-item">
                                    <div class="mobile-crud-card-top">
                                        <div class="mobile-crud-card-main">
                                            <div class="mobile-crud-card-title"><?php echo htmlspecialchars($row['nomor_setoran']); ?></div>
                                            <div class="mobile-crud-card-subtitle">
                                                <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($row['nama_kasir']); ?>
                                                <span>•</span>
                                                <span><?php echo htmlspecialchars($row['shift_number'] ?? 'Tanpa Shift'); ?></span>
                                            </div>
                                        </div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 text-uppercase">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </span>
                                    </div>

                                    <div class="mobile-crud-card-meta">
                                        <span><i class="far fa-clock me-1 text-muted"></i><?php echo date('d/m/Y H:i', strtotime($row['tanggal_jam'])); ?></span>
                                        <span class="text-uppercase"><i class="fas fa-wallet me-1 text-muted"></i><?php echo htmlspecialchars($row['metode_setoran']); ?></span>
                                    </div>

                                    <div class="mobile-crud-metric-row">
                                        <div>
                                            <div class="mobile-crud-metric-label">Nominal Setoran</div>
                                            <div class="mobile-crud-metric-value text-success">Rp <?php echo number_format($row['nominal'], 0, ',', '.'); ?></div>
                                        </div>
                                    </div>

                                    <?php if (!empty($row['keterangan'])): ?>
                                    <div class="small text-muted mb-2"><?php echo htmlspecialchars($row['keterangan']); ?></div>
                                    <?php endif; ?>

                                    <div class="mobile-crud-actions">
                                        <?php if (!empty($row['bukti_lampiran'])): ?>
                                        <a href="../../<?php echo htmlspecialchars($row['bukti_lampiran']); ?>" target="_blank" class="btn btn-outline-info btn-sm flex-fill">
                                            <i class="fas fa-paperclip me-1"></i>Lampiran
                                        </a>
                                        <?php endif; ?>
                                        <a href="print_setoran.php?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-outline-secondary btn-sm flex-fill">
                                            <i class="fas fa-print me-1"></i>Cetak Bukti
                                        </a>
                                    </div>
                                </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="mobile-crud-empty">
                                    <i class="fas fa-hand-holding-usd"></i>
                                    Belum ada data setoran kas pada periode ini.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="desktop-table-hide-mobile">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size: 13.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th>No. Setoran</th>
                                    <th>Waktu</th>
                                    <th>Kasir</th>
                                    <th>Shift</th>
                                    <th class="text-end">Nominal</th>
                                    <th>Metode</th>
                                    <th>Keterangan</th>
                                    <th class="text-center">Lampiran</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($setoranRows)): ?>
                                    <?php foreach ($setoranRows as $row): ?>
                                        <tr>
                                            <td data-label="No. Setoran"><strong><?php echo htmlspecialchars($row['nomor_setoran']); ?></strong></td>
                                            <td data-label="Waktu"><?php echo date('d/m/Y H:i', strtotime($row['tanggal_jam'])); ?></td>
                                            <td data-label="Kasir"><?php echo htmlspecialchars($row['nama_kasir']); ?></td>
                                            <td data-label="Shift"><?php echo htmlspecialchars($row['shift_number'] ?? '-'); ?></td>
                                            <td class="text-end fw-bold text-success" data-label="Nominal">Rp <?php echo number_format($row['nominal'], 0, ',', '.'); ?></td>
                                            <td class="text-uppercase" data-label="Metode"><?php echo htmlspecialchars($row['metode_setoran']); ?></td>
                                            <td data-label="Keterangan"><small class="text-muted"><?php echo htmlspecialchars($row['keterangan'] ?? '-'); ?></small></td>
                                            <td class="text-center" data-label="Lampiran">
                                                <?php if (!empty($row['bukti_lampiran'])): ?>
                                                    <a href="../../<?php echo htmlspecialchars($row['bukti_lampiran']); ?>" target="_blank" class="btn btn-sm btn-outline-info py-0 px-2">
                                                        <i class="fas fa-paperclip"></i>
                                                    </a>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center" data-label="Status">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 text-uppercase">
                                                    <?php echo htmlspecialchars($row['status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-center" data-label="Aksi">
                                                <a href="print_setoran.php?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak Bukti Setoran">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-4 text-muted">Belum ada data setoran kas pada periode ini.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Setoran -->
    <div class="modal fade" id="modalTambahSetoran" tabindex="-1" aria-labelledby="modalTambahSetoranLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="modalTambahSetoranLabel"><i class="fas fa-hand-holding-usd me-2"></i>Input Setoran Kas Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formSetoranKas" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create_setoran">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Kasir</label>
                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($username); ?>" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Shift Aktif</label>
                            <input type="text" class="form-control bg-light" value="<?php echo $active_shift ? htmlspecialchars($active_shift['shift_number']) : 'Tanpa Shift Aktif'; ?>" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Nominal Setoran (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-light fw-bold">Rp</span>
                                <input type="text" inputmode="numeric" data-rupiah="1" name="nominal" id="inputNominalSetoran" class="form-control fw-bold" placeholder="0" required>
                            </div>
                            <small class="text-muted">Nominal uang tunai dari laci kasir yang disetorkan ke brankas/owner.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Metode Setoran</label>
                            <select name="metode_setoran" class="form-select">
                                <option value="tunai" selected>Tunai (Cash)</option>
                                <option value="transfer">Transfer Bank</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Keterangan / Diserahkan Kepada</label>
                            <textarea name="keterangan" class="form-control" rows="2" placeholder="Contoh: Diserahkan kepada Bu Ani / Disimpan di brankas"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Bukti / Foto Lampiran (Opsional)</label>
                            <input type="file" name="bukti" class="form-control" accept="image/*,application/pdf">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success px-4" id="btnSubmitSetoran">
                            <i class="fas fa-save me-1"></i> Simpan Setoran
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script>
        document.getElementById('formSetoranKas').addEventListener('submit', function(e) {
            e.preventDefault();
            const nominal = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('inputNominalSetoran').value) : (parseFloat(document.getElementById('inputNominalSetoran').value) || 0);
            if (nominal <= 0) {
                alert('Nominal setoran harus lebih besar dari 0!');
                return;
            }

            const btn = document.getElementById('btnSubmitSetoran');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';

            const formData = new FormData(this);

            fetch('process_setoran.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Setoran berhasil disimpan dengan No: ' + data.nomor_setoran);
                    window.open('print_setoran.php?id=' + data.setoran_id, '_blank');
                    window.location.reload();
                } else {
                    alert('Gagal menyimpan setoran: ' + data.message);
                }
            })
            .catch(err => {
                console.error(err);
                alert('Terjadi kesalahan jaringan.');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan Setoran';
            });
        });
    </script>
</body>
</html>

