<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/shift_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

enforceMenuAccess($conn, 'shift');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username = $_SESSION['username'] ?? 'Kasir';
$role = strtolower($_SESSION['role'] ?? 'user');

// Get active shift for current cashier
$active_shift = getActiveShift($conn, $user_id);
$active_summary = $active_shift ? calculateShiftSummary($conn, $active_shift['id']) : null;

// Filter for shift history (validated YYYY-MM-DD + prepared statement)
$filter_date_start = (isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['start_date'])) ? $_GET['start_date'] : date('Y-m-01');
$filter_date_end = (isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['end_date'])) ? $_GET['end_date'] : date('Y-m-d');
$filter_kasir = trim((string)($_GET['kasir'] ?? ''));
$filter_status = trim((string)($_GET['status'] ?? ''));

$where_clauses = ["tenant_id = ?", "store_id = ?", "DATE(waktu_buka) BETWEEN ? AND ?"];
$shTypes = "iiss";
$shParams = [$tenantId, $storeId, $filter_date_start, $filter_date_end];
if ($role !== 'admin') {
    $where_clauses[] = "user_id = ?";
    $shTypes .= "i";
    $shParams[] = (int)$user_id;
} elseif ($filter_kasir !== '') {
    $where_clauses[] = "nama_kasir LIKE ?";
    $shTypes .= "s";
    $shParams[] = '%' . $filter_kasir . '%';
}
if ($filter_status !== '') {
    $where_clauses[] = "status = ?";
    $shTypes .= "s";
    $shParams[] = $filter_status;
}

$where_sql = implode(' AND ', $where_clauses);
$history_query = "SELECT * FROM shift_kasir WHERE $where_sql ORDER BY waktu_buka DESC LIMIT 100";
$stmtHist = $conn->prepare($history_query);
$stmtHist->bind_param($shTypes, ...$shParams);
$stmtHist->execute();
$history_result = $stmtHist->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Shift Kasir - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .shift-kpi-card {
            border-radius: 12px;
            padding: 16px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 6px rgba(0,0,0,0.03);
            transition: all 0.2s ease;
        }
        .shift-kpi-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .shift-badge-open {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .shift-badge-closed {
            background-color: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <div class="main-content" id="main-content">
        <nav class="top-navbar mb-3">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2 class="mb-0"><i class="fas fa-user-clock me-2 text-primary"></i>Manajemen Shift Kasir</h2>
            <div class="top-info">
                <span>Kasir: <strong><?php echo htmlspecialchars($username); ?></strong> (<?php echo strtoupper($role); ?>)</span>
            </div>
        </nav>

        <div class="container-fluid px-0">
            <!-- Active Shift Section -->
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 14px;">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="fas fa-cash-register me-2 text-success"></i>Status Shift Kasir Anda
                    </h5>
                    <?php if ($active_shift): ?>
                        <span class="badge shift-badge-open px-3 py-2 fs-6 rounded-pill">
                            <i class="fas fa-circle text-success me-1"></i> Shift Aktif: <?php echo htmlspecialchars($active_shift['shift_number']); ?>
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary px-3 py-2 fs-6 rounded-pill">
                            <i class="fas fa-lock me-1"></i> Tidak Ada Shift Aktif
                        </span>
                    <?php endif; ?>
                </div>
                <div class="card-body p-4">
                    <?php if ($active_shift && $active_summary): ?>
                        <div class="row g-3">
                            <div class="col-md-3 col-sm-6">
                                <div class="shift-kpi-card border-start border-primary border-4">
                                    <div class="text-muted small">Waktu Buka Shift</div>
                                    <div class="fw-bold fs-6 text-dark mt-1">
                                        <?php echo date('d/m/Y H:i', strtotime($active_shift['waktu_buka'])); ?>
                                    </div>
                                    <small class="text-muted">Kasir: <?php echo htmlspecialchars($active_shift['nama_kasir']); ?></small>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="shift-kpi-card border-start border-secondary border-4">
                                    <div class="text-muted small">Modal Awal Kas</div>
                                    <div class="fw-bold fs-5 text-dark mt-1">
                                        Rp <?php echo number_format($active_summary['modal_awal'], 0, ',', '.'); ?>
                                    </div>
                                    <small class="text-muted">Uang laci saat buka</small>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="shift-kpi-card border-start border-success border-4">
                                    <div class="text-muted small">Penjualan Tunai (Cash)</div>
                                    <div class="fw-bold fs-5 text-success mt-1">
                                        Rp <?php echo number_format($active_summary['total_penjualan_tunai'], 0, ',', '.'); ?>
                                    </div>
                                    <small class="text-muted">Non-Tunai: Rp <?php echo number_format($active_summary['total_penjualan_transfer'], 0, ',', '.'); ?></small>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="shift-kpi-card border-start border-info border-4">
                                    <div class="text-muted small">Estimasi Kas di Laci</div>
                                    <div class="fw-bold fs-5 text-info mt-1">
                                        Rp <?php echo number_format($active_summary['kas_seharusnya'], 0, ',', '.'); ?>
                                    </div>
                                    <small class="text-muted">Modal + Tunai - Keluar - Setor</small>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-top d-flex flex-wrap gap-2 justify-content-end mobile-admin-actions-bar">
                            <a href="../setoran/index.php" class="btn btn-outline-primary">
                                <i class="fas fa-hand-holding-usd me-1"></i> Tambah Setoran Kas
                            </a>
                            <button type="button" class="btn btn-outline-secondary" onclick="previewShiftSummary(<?php echo $active_shift['id']; ?>)">
                                <i class="fas fa-eye me-1"></i> Rincian Berjalan
                            </button>
                            <button type="button" class="btn btn-danger" onclick="openTutupShiftModal(<?php echo $active_shift['id']; ?>, <?php echo $active_summary['kas_seharusnya']; ?>)">
                                <i class="fas fa-door-closed me-1"></i> Tutup Shift Sekarang
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-cash-register fa-4x text-muted mb-3"></i>
                            <h5 class="fw-bold text-dark">Shift Kasir Belum Dibuka</h5>
                            <p class="text-muted mb-4" style="max-width: 500px; margin: 0 auto;">
                                Anda belum memiliki shift kasir yang aktif. Buka shift sekarang dengan menginput modal awal kas di laci untuk memulai transaksi penjualan.
                            </p>
                            <button type="button" class="btn btn-success btn-lg px-4" data-bs-toggle="modal" data-bs-target="#modalBukaShift">
                                <i class="fas fa-door-open me-2"></i> Buka Shift Kasir Baru
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- History Section -->
            <div class="card border-0 shadow-sm" style="border-radius: 14px;">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-history me-2 text-primary"></i>Riwayat Shift Kasir</h5>
                </div>
                <div class="card-body p-3">
                    <!-- Filter form -->
                    <form method="GET" class="row g-2 mb-3">
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">Tanggal Mulai</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filter_date_start); ?>">
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">Tanggal Akhir</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filter_date_end); ?>">
                        </div>
                        <?php if ($role === 'admin'): ?>
                        <div class="col-md-2 col-sm-6">
                            <label class="form-label small fw-semibold">Nama Kasir</label>
                            <input type="text" name="kasir" class="form-control form-control-sm" placeholder="Cari kasir..." value="<?php echo htmlspecialchars($filter_kasir); ?>">
                        </div>
                        <?php endif; ?>
                        <div class="col-md-2 col-sm-6">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="">-- Semua Status --</option>
                                <option value="open" <?php echo ($filter_status === 'open') ? 'selected' : ''; ?>>Aktif (Open)</option>
                                <option value="closed" <?php echo ($filter_status === 'closed') ? 'selected' : ''; ?>>Ditutup (Closed)</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Filter</button>
                        </div>
                    </form>

                    <?php
                    $shiftRows = [];
                    if ($history_result && $history_result->num_rows > 0) {
                        while ($r = $history_result->fetch_assoc()) {
                            $shiftRows[] = $r;
                        }
                    }
                    ?>

                    <!-- Mobile Shift History Cards -->
                    <div class="mobile-only-view">
                        <div class="mobile-crud-list">
                            <?php if (!empty($shiftRows)): ?>
                                <?php foreach ($shiftRows as $row):
                                    $selisih = (float)$row['selisih'];
                                    $selisih_color = ($selisih == 0) ? 'text-success' : (($selisih > 0) ? 'text-primary' : 'text-danger');
                                ?>
                                <article class="mobile-crud-item">
                                    <div class="mobile-crud-card-top">
                                        <div class="mobile-crud-card-main">
                                            <div class="mobile-crud-card-title"><?php echo htmlspecialchars($row['shift_number']); ?></div>
                                            <div class="mobile-crud-card-subtitle">
                                                <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($row['nama_kasir']); ?>
                                            </div>
                                        </div>
                                        <?php if ($row['status'] === 'open'): ?>
                                            <span class="badge shift-badge-open px-2 py-1">OPEN</span>
                                        <?php else: ?>
                                            <span class="badge shift-badge-closed px-2 py-1">CLOSED</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="mobile-crud-card-meta">
                                        <span>Buka: <?php echo date('d/m/y H:i', strtotime($row['waktu_buka'])); ?></span>
                                        <span>•</span>
                                        <span>Tutup: <?php echo $row['waktu_tutup'] ? date('d/m/y H:i', strtotime($row['waktu_tutup'])) : 'Aktif'; ?></span>
                                    </div>

                                    <div class="mobile-crud-metric-row">
                                        <div>
                                            <div class="mobile-crud-metric-label">Penjualan Tunai</div>
                                            <div class="mobile-crud-metric-value text-success">Rp <?php echo number_format($row['total_penjualan_tunai'], 0, ',', '.'); ?></div>
                                        </div>
                                        <div class="text-end">
                                            <div class="mobile-crud-metric-label">Kas Seharusnya</div>
                                            <div class="mobile-crud-metric-value text-dark">Rp <?php echo number_format($row['kas_seharusnya'], 0, ',', '.'); ?></div>
                                        </div>
                                    </div>

                                    <?php if ($row['kas_aktual'] !== null): ?>
                                    <div class="d-flex justify-content-between small mb-2 px-1">
                                        <span class="text-muted">Kas Aktual: <strong>Rp <?php echo number_format($row['kas_aktual'], 0, ',', '.'); ?></strong></span>
                                        <span class="fw-bold <?php echo $selisih_color; ?>">Selisih: Rp <?php echo number_format($selisih, 0, ',', '.'); ?></span>
                                    </div>
                                    <?php endif; ?>

                                    <div class="mobile-crud-actions">
                                        <button type="button" class="btn btn-outline-primary btn-sm flex-fill" onclick="previewShiftSummary(<?php echo $row['id']; ?>)">
                                            <i class="fas fa-eye me-1"></i>Rincian
                                        </button>
                                        <a href="print_shift.php?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-outline-secondary btn-sm flex-fill">
                                            <i class="fas fa-print me-1"></i>Cetak
                                        </a>
                                        <?php if ($role === 'admin' && $row['status'] === 'closed'): ?>
                                        <button type="button" class="btn btn-outline-warning btn-sm" onclick="openKoreksiModal(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['shift_number'], ENT_QUOTES); ?>', <?php echo (float)$row['kas_aktual']; ?>, <?php echo (float)$row['kas_seharusnya']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="mobile-crud-empty">
                                    <i class="fas fa-user-clock"></i>
                                    Belum ada riwayat shift pada periode ini.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="desktop-table-hide-mobile">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size: 13.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th>No. Shift</th>
                                    <th>Kasir</th>
                                    <th>Waktu Buka</th>
                                    <th>Waktu Tutup</th>
                                    <th class="text-end">Modal Awal</th>
                                    <th class="text-end">Penjualan Tunai</th>
                                    <th class="text-end">Kas Seharusnya</th>
                                    <th class="text-end">Kas Fisik</th>
                                    <th class="text-end">Selisih</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($shiftRows)): ?>
                                    <?php foreach ($shiftRows as $row): ?>
                                        <?php
                                        $selisih = (float)$row['selisih'];
                                        $selisih_color = ($selisih == 0) ? 'text-success' : (($selisih > 0) ? 'text-primary' : 'text-danger');
                                        ?>
                                        <tr>
                                            <td data-label="No. Shift"><strong><?php echo htmlspecialchars($row['shift_number']); ?></strong></td>
                                            <td data-label="Kasir"><?php echo htmlspecialchars($row['nama_kasir']); ?></td>
                                            <td data-label="Buka"><?php echo date('d/m/Y H:i', strtotime($row['waktu_buka'])); ?></td>
                                            <td data-label="Tutup"><?php echo $row['waktu_tutup'] ? date('d/m/Y H:i', strtotime($row['waktu_tutup'])) : '<span class="text-success"><i class="fas fa-spinner fa-spin me-1"></i>Aktif</span>'; ?></td>
                                            <td class="text-end" data-label="Modal Awal">Rp <?php echo number_format($row['modal_awal'], 0, ',', '.'); ?></td>
                                            <td class="text-end text-success fw-bold" data-label="Penjualan Tunai">Rp <?php echo number_format($row['total_penjualan_tunai'], 0, ',', '.'); ?></td>
                                            <td class="text-end fw-bold" data-label="Kas Seharusnya">Rp <?php echo number_format($row['kas_seharusnya'], 0, ',', '.'); ?></td>
                                            <td class="text-end" data-label="Kas Aktual"><?php echo ($row['kas_aktual'] !== null) ? 'Rp ' . number_format($row['kas_aktual'], 0, ',', '.') : '-'; ?></td>
                                            <td class="text-end fw-bold <?php echo $selisih_color; ?>" data-label="Selisih">
                                                <?php echo ($row['kas_aktual'] !== null) ? 'Rp ' . number_format($selisih, 0, ',', '.') : '-'; ?>
                                            </td>
                                            <td class="text-center" data-label="Status">
                                                <?php if ($row['status'] === 'open'): ?>
                                                    <span class="badge shift-badge-open px-2 py-1">OPEN</span>
                                                <?php else: ?>
                                                    <span class="badge shift-badge-closed px-2 py-1">CLOSED</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center" data-label="Aksi">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary" onclick="previewShiftSummary(<?php echo $row['id']; ?>)" title="Rincian Shift">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="print_shift.php?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-outline-secondary" title="Cetak Laporan Shift">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <?php if ($role === 'admin' && $row['status'] === 'closed'): ?>
                                                        <button type="button" class="btn btn-outline-warning" title="Koreksi Shift (Admin)" onclick="openKoreksiModal(<?php echo $row['id']; ?>, '<?php echo $row['shift_number']; ?>', <?php echo (float)$row['kas_aktual']; ?>, <?php echo (float)$row['kas_seharusnya']; ?>)">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="text-center py-4 text-muted">Belum ada riwayat shift pada periode ini.</td>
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

    <!-- Modal Buka Shift -->
    <div class="modal fade" id="modalBukaShift" tabindex="-1" aria-labelledby="modalBukaShiftLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="modalBukaShiftLabel"><i class="fas fa-door-open me-2"></i>Buka Shift Kasir</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Kasir</label>
                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($username); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Modal Awal Kas (Uang di Laci) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light fw-bold">Rp</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" id="inputModalAwal" class="form-control fw-bold" placeholder="0" required>
                        </div>
                        <small class="text-muted">Masukkan uang modal receh/kas awal yang ada di laci kasir.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan Pembukaan (Opsional)</label>
                        <textarea id="catatanBukaShift" class="form-control" rows="2" placeholder="Catatan shift pagi/siang atau info lainnya"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success px-4" id="btnSubmitBukaShift" onclick="submitBukaShift()">
                        <i class="fas fa-check me-1"></i> Buka Shift
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tutup Shift -->
    <div class="modal fade" id="modalTutupShift" tabindex="-1" aria-labelledby="modalTutupShiftLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="modalTutupShiftLabel"><i class="fas fa-door-closed me-2"></i>Tutup Shift Kasir</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" id="tutupShiftId">
                    <div class="alert alert-info py-2 px-3 mb-3 small">
                        Hitung seluruh uang tunai fisik yang ada di laci saat ini dan masukkan jumlahnya di bawah.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Kas Seharusnya (Tercatat Sistem)</label>
                        <div class="fs-4 fw-bold text-primary" id="displayKasSeharusnya">Rp 0</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Uang Fisik Kasir (Hasil Hitung Fisik) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light fw-bold">Rp</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" id="inputKasAktual" class="form-control fw-bold" placeholder="0" required oninput="calculateSelisihTutup()">
                        </div>
                    </div>
                    <div class="mb-3 p-3 rounded" id="selisihBox" style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">Selisih Kas:</span>
                            <span class="fs-5 fw-bold" id="displaySelisih">Rp 0</span>
                        </div>
                        <small class="text-muted d-block mt-1" id="keteranganSelisih">Seimbang</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan Penutupan Shift</label>
                        <textarea id="catatanTutupShift" class="form-control" rows="2" placeholder="Catatan selisih atau keterangan tutup shift"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger px-4" id="btnSubmitTutupShift" onclick="submitTutupShift()">
                        <i class="fas fa-lock me-1"></i> Tutup Shift &amp; Cetak
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($role === 'admin'): ?>
    <!-- Modal Koreksi Shift Admin -->
    <div class="modal fade" id="modalKoreksiShift" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Koreksi Shift Kasir (Admin)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" id="koreksiShiftId">
                    <div class="mb-2">
                        <label class="form-label small">Shift Number</label>
                        <input type="text" id="koreksiShiftNumber" class="form-control form-control-sm bg-light" readonly>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Kas Seharusnya</label>
                        <div class="fw-bold" id="koreksiKasSeharusnya">Rp 0</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Kas Aktual Baru (Uang Fisik)</label>
                        <input type="text" inputmode="numeric" data-rupiah="1" id="koreksiKasAktualBaru" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-danger">Alasan Koreksi <span class="text-danger">*</span></label>
                        <textarea id="koreksiAlasan" class="form-control" rows="2" placeholder="Alasan dilakukan koreksi oleh admin..." required></textarea>
                        <small class="text-muted">Aksi koreksi ini akan dicatat ke dalam Log Aktivitas Administrasi.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-warning" onclick="submitKoreksiShift()">Simpan Koreksi</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script>
        let currentKasSeharusnya = 0;

        function submitBukaShift() {
            const modalAwal = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('inputModalAwal').value) : (parseFloat(document.getElementById('inputModalAwal').value) || 0);
            const catatan = document.getElementById('catatanBukaShift').value.trim();
            const btn = document.getElementById('btnSubmitBukaShift');

            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memproses...';

            const formData = new FormData();
            formData.append('action', 'open_shift');
            formData.append('modal_awal', modalAwal);
            formData.append('catatan', catatan);

            fetch('process_shift.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Shift berhasil dibuka! Anda dapat memulai transaksi penjualan.');
                    window.location.reload();
                } else {
                    alert('Gagal membuka shift: ' + data.message);
                }
            })
            .catch(err => {
                console.error(err);
                alert('Terjadi kesalahan jaringan.');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check me-1"></i> Buka Shift';
            });
        }

        function openTutupShiftModal(shiftId, kasSeharusnya) {
            document.getElementById('tutupShiftId').value = shiftId;
            currentKasSeharusnya = parseFloat(kasSeharusnya) || 0;
            document.getElementById('displayKasSeharusnya').textContent = 'Rp ' + parseInt(currentKasSeharusnya).toLocaleString('id-ID');
            document.getElementById('inputKasAktual').value = '';
            calculateSelisihTutup();

            const modal = new bootstrap.Modal(document.getElementById('modalTutupShift'));
            modal.show();
        }

        function calculateSelisihTutup() {
            const kasAktual = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('inputKasAktual').value) : (parseFloat(document.getElementById('inputKasAktual').value) || 0);
            const selisih = kasAktual - currentKasSeharusnya;
            const displayEl = document.getElementById('displaySelisih');
            const ketEl = document.getElementById('keteranganSelisih');

            displayEl.textContent = 'Rp ' + parseInt(selisih).toLocaleString('id-ID');

            if (selisih === 0) {
                displayEl.className = 'fs-5 fw-bold text-success';
                ketEl.textContent = 'Uang fisik sesuai dengan catatan sistem (Seimbang).';
            } else if (selisih > 0) {
                displayEl.className = 'fs-5 fw-bold text-primary';
                ketEl.textContent = 'Surplus (Uang fisik lebih Rp ' + parseInt(selisih).toLocaleString('id-ID') + ').';
            } else {
                displayEl.className = 'fs-5 fw-bold text-danger';
                ketEl.textContent = 'Defisit / Minus (Kurang Rp ' + parseInt(Math.abs(selisih)).toLocaleString('id-ID') + ').';
            }
        }

        function submitTutupShift() {
            const shiftId = document.getElementById('tutupShiftId').value;
            const kasAktualRaw = document.getElementById('inputKasAktual').value;
            const kasAktual = window.POSRupiah ? window.POSRupiah.parse(kasAktualRaw) : parseFloat(kasAktualRaw);
            const catatan = document.getElementById('catatanTutupShift').value.trim();

            if (kasAktualRaw.trim() === '' || isNaN(kasAktual)) {
                alert('Silakan masukkan jumlah uang fisik di laci kasir.');
                return;
            }

            if (!confirm('Yakin ingin menutup shift ini? Setelah ditutup, transaksi baru membutuhkan pembukaan shift berikutnya.')) {
                return;
            }

            const btn = document.getElementById('btnSubmitTutupShift');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menutup Shift...';

            const formData = new FormData();
            formData.append('action', 'close_shift');
            formData.append('shift_id', shiftId);
            formData.append('kas_aktual', kasAktual);
            formData.append('catatan', catatan);

            fetch('process_shift.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Shift berhasil ditutup.');
                    window.open('print_shift.php?id=' + shiftId, '_blank');
                    window.location.reload();
                } else {
                    alert('Gagal menutup shift: ' + data.message);
                }
            })
            .catch(err => {
                console.error(err);
                alert('Terjadi kesalahan jaringan.');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-lock me-1"></i> Tutup Shift &amp; Cetak';
            });
        }

        function openKoreksiModal(id, number, aktual, seharusnya) {
            document.getElementById('koreksiShiftId').value = id;
            document.getElementById('koreksiShiftNumber').value = number;
            document.getElementById('koreksiKasSeharusnya').textContent = 'Rp ' + parseInt(seharusnya).toLocaleString('id-ID');
            const koreksiEl = document.getElementById('koreksiKasAktualBaru');
            if (koreksiEl) {
                if (window.POSRupiah) window.POSRupiah.setValue(koreksiEl, aktual);
                else koreksiEl.value = aktual;
            }
            document.getElementById('koreksiAlasan').value = '';

            const modal = new bootstrap.Modal(document.getElementById('modalKoreksiShift'));
            modal.show();
        }

        function submitKoreksiShift() {
            const id = document.getElementById('koreksiShiftId').value;
            const aktual = window.POSRupiah ? window.POSRupiah.parse(document.getElementById('koreksiKasAktualBaru').value) : document.getElementById('koreksiKasAktualBaru').value;
            const alasan = document.getElementById('koreksiAlasan').value.trim();

            if (!alasan) {
                alert('Alasan koreksi wajib diisi!');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'correct_shift');
            formData.append('shift_id', id);
            formData.append('kas_aktual', aktual);
            formData.append('alasan_koreksi', alasan);

            fetch('process_shift.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Gagal koreksi: ' + data.message);
                }
            })
            .catch(err => {
                console.error(err);
                alert('Terjadi kesalahan jaringan.');
            });
        }

        function previewShiftSummary(shiftId) {
            let modalEl = document.getElementById('modalShiftSummaryPreview');
            if (!modalEl) {
                modalEl = document.createElement('div');
                modalEl.id = 'modalShiftSummaryPreview';
                modalEl.className = 'modal fade';
                modalEl.tabIndex = -1;
                modalEl.innerHTML = `
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title"><i class="fas fa-receipt me-2"></i>Rincian Shift Kasir</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body" id="shiftSummaryPreviewBody">
                                <div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>
                            </div>
                            <div class="modal-footer">
                                <a href="#" id="shiftSummaryPrintLink" target="_blank" class="btn btn-outline-secondary">
                                    <i class="fas fa-print me-1"></i> Cetak Laporan Shift
                                </a>
                                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
                            </div>
                        </div>
                    </div>
                `;
                document.body.appendChild(modalEl);
            }

            const bodyEl = document.getElementById('shiftSummaryPreviewBody');
            const printEl = document.getElementById('shiftSummaryPrintLink');
            if (bodyEl) bodyEl.innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>';
            if (printEl) printEl.href = 'print_shift.php?id=' + encodeURIComponent(shiftId);

            const modal = new bootstrap.Modal(modalEl);
            modal.show();

            const fmtRp = (v) => 'Rp ' + Math.round(Number(v || 0)).toLocaleString('id-ID');

            fetch('process_shift.php?action=get_summary&shift_id=' + encodeURIComponent(shiftId))
                .then(res => res.json())
                .then(res => {
                    if (!res.success || !res.data) {
                        throw new Error(res.message || 'Data shift tidak tersedia.');
                    }
                    const d = res.data;
                    const s = d.shift || d;
                    const rows = [
                        ['No. Shift', s.shift_number || ('#' + shiftId)],
                        ['Kasir', s.nama_kasir || '-'],
                        ['Status', String(s.status || '').toUpperCase() || '-'],
                        ['Modal Awal', fmtRp(d.modal_awal ?? s.modal_awal)],
                        ['Penjualan Tunai', fmtRp(d.total_penjualan_tunai ?? s.total_penjualan_tunai)],
                        ['Penjualan Non-Tunai', fmtRp(d.total_penjualan_transfer ?? s.total_penjualan_transfer)],
                        ['Pengeluaran Kas', fmtRp(d.total_pengeluaran ?? 0)],
                        ['Total Setoran', fmtRp(d.total_setoran ?? 0)],
                        ['Estimasi Kas di Laci', fmtRp(d.kas_seharusnya ?? s.kas_seharusnya)]
                    ];
                    if (s.kas_aktual !== null && s.kas_aktual !== undefined) {
                        rows.push(['Kas Aktual', fmtRp(s.kas_aktual)]);
                        rows.push(['Selisih', fmtRp(s.selisih ?? (Number(s.kas_aktual) - Number(d.kas_seharusnya ?? s.kas_seharusnya ?? 0)))]);
                    }
                    if (bodyEl) {
                        bodyEl.innerHTML = '<div class="list-group list-group-flush">' + rows.map(([k, v]) =>
                            `<div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span class="text-muted small">${k}</span>
                                <strong class="text-dark">${v}</strong>
                            </div>`
                        ).join('') + '</div>';
                    }
                })
                .catch(err => {
                    if (bodyEl) {
                        bodyEl.innerHTML = `<div class="alert alert-danger mb-0">${err.message || 'Gagal memuat rincian shift.'}</div>`;
                    }
                });
        }
    </script>
</body>
</html>

