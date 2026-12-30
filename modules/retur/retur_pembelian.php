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

// Enforce menu access untuk retur pembelian
enforceMenuAccess($conn, 'retur_pembelian');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Pastikan tabel retur_pembelian ada
$checkTable = $conn->query("SHOW TABLES LIKE 'retur_pembelian'");
if ($checkTable->num_rows == 0) {
    // Create table jika belum ada
    $createTableSQL = file_get_contents('../../database/migration_retur_tables.sql');
    if (!empty($createTableSQL)) {
        // Execute each statement
        $statements = array_filter(array_map('trim', explode(';', $createTableSQL)));
        foreach ($statements as $stmt) {
            if (!empty($stmt)) {
                try {
                    $conn->multi_query($stmt);
                    while ($conn->next_result()) {
                        // Clear result
                    }
                } catch (Exception $e) {
                    error_log($e->getMessage());
                }
            }
        }
    }
}

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? null;

// Get store settings (scoped to active store)
$settings = getStoreSettings($conn, $tenantId, $storeId);

// Get list of purchases for active store
$purchases_list = [];
$sqlPurchases = "SELECT id, nomor_pembelian, tanggal_pembelian, produk_id, jumlah, biaya, satuan_digunakan FROM pembelian WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY tanggal_pembelian DESC LIMIT 100";
$resultPurchases = $conn->query($sqlPurchases);
if ($resultPurchases) {
    while ($row = $resultPurchases->fetch_assoc()) {
        $purchases_list[] = $row;
    }
}

// Load existing return if editing
$retur = null;
if ($action === 'edit' && $id) {
    $stmt = $conn->prepare("SELECT * FROM retur_pembelian WHERE id = ? AND tenant_id = ? AND store_id = ?");
    $stmt->bind_param('iii', $id, $tenantId, $storeId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $retur = $result->fetch_assoc();
    }
    $stmt->close();
}

// Get filter parameters
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Get all returns with filters
$returns = [];
$sqlReturns = "SELECT r.*, u1.nama_pengguna as input_by, u2.nama_pengguna as approved_by 
               FROM retur_pembelian r 
               LEFT JOIN pengguna u1 ON r.diinput_oleh = u1.id 
               LEFT JOIN pengguna u2 ON r.disetujui_oleh = u2.id 
               WHERE r.tenant_id = ? AND r.store_id = ?";

$params = [$tenantId, $storeId];
$types = 'ii';

if (!empty($search)) {
    $sqlReturns .= " AND (r.nomor_retur LIKE ? OR r.nomor_pembelian LIKE ? OR r.nama_produk LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

if (!empty($status_filter)) {
    $sqlReturns .= " AND r.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($date_from)) {
    $sqlReturns .= " AND DATE(r.tanggal_retur) >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $sqlReturns .= " AND DATE(r.tanggal_retur) <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$sqlReturns .= " ORDER BY r.tanggal_retur DESC";

if ($params) {
    $stmt = $conn->prepare($sqlReturns);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $resultReturns = $stmt->get_result();
} else {
    $resultReturns = $conn->query($sqlReturns);
}

if ($resultReturns) {
    while ($row = $resultReturns->fetch_assoc()) {
        $returns[] = $row;
    }
}

// Calculate statistics
$total_retur = 0;
$total_pending = 0;
$total_approved = 0;
$total_rejected = 0;
$total_nilai = 0;

foreach ($returns as $item) {
    $total_retur++;
    $total_nilai += $item['total_retur'];
    if ($item['status'] === 'pending') $total_pending++;
    elseif ($item['status'] === 'approved') $total_approved++;
    elseif ($item['status'] === 'rejected') $total_rejected++;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Retur Pembelian - <?php echo htmlspecialchars($settings['nama_toko'] ?? (function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS')); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/retur/retur_pembelian.css" rel="stylesheet">
</head>
<body>
    <?php include '../../templates/sidebar.php'; ?>
    <div class="main-content">
                    <!-- Header -->
                    <div class="content-wrapper">
                    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                                <i class="fas fa-bars"></i>
                            </button>
                            <h1 class="h4 mb-0"><i class="fas fa-arrow-left"></i> Retur Pembelian</h1>
                        </div>
                        <button class="btn btn-tambah btn-primary" data-bs-toggle="modal" data-bs-target="#formModal" onclick="resetForm()">
                            <i class="fas fa-plus-circle"></i> Tambah Retur
                        </button>
                    </div>

                    <!-- Filter Section -->
                    <div style="background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h6 class="mb-3"><i class="fas fa-filter"></i> Filter Retur</h6>
                        <form method="GET" class="row g-2">
                            <div class="col-md-3">
                                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari No Retur/Pembelian/Produk..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2">
                                <select name="status" class="form-select form-select-sm">
                                    <option value="">-- Semua Status --</option>
                                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <input type="date" name="date_from" class="form-control form-control-sm" value="<?php echo htmlspecialchars($date_from); ?>">
                            </div>
                            <div class="col-md-2">
                                <input type="date" name="date_to" class="form-control form-control-sm" value="<?php echo htmlspecialchars($date_to); ?>">
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm btn-primary w-100">
                                    <i class="fas fa-filter"></i> Filter
                                </button>
                                <?php if (!empty($search) || !empty($status_filter) || !empty($date_from) || !empty($date_to)): ?>
                                <a href="retur_pembelian.php" class="btn btn-sm btn-secondary w-100 mt-1">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <!-- Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon" style="color: #0d6efd;">
                                <i class="fas fa-box-open"></i>
                            </div>
                            <div class="stat-value"><?php echo $total_retur; ?></div>
                            <div class="stat-label">Total Retur</div>
                        </div>
                        <div class="stat-card pending">
                            <div class="stat-icon" style="color: #ffc107;">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                            <div class="stat-value"><?php echo $total_pending; ?></div>
                            <div class="stat-label">Pending</div>
                        </div>
                        <div class="stat-card approved">
                            <div class="stat-icon" style="color: #198754;">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-value"><?php echo $total_approved; ?></div>
                            <div class="stat-label">Approved</div>
                        </div>
                        <div class="stat-card rejected">
                            <div class="stat-icon" style="color: #dc3545;">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <div class="stat-value"><?php echo $total_rejected; ?></div>
                            <div class="stat-label">Rejected</div>
                        </div>
                        <div class="stat-card nilai">
                            <div class="stat-icon" style="color: #0dcaf0;">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div class="stat-value">Rp <?php echo number_format($total_nilai, 0, ',', '.'); ?></div>
                            <div class="stat-label">Total Nilai</div>
                        </div>
                    </div>

                    <!-- Form Modal -->
                    <div class="modal fade" id="formModal" tabindex="-1">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="modalTitle">
                                        <i class="fas fa-plus-circle"></i> Tambah Retur Pembelian
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <form id="formRetur" method="POST" action="api/process_retur_pembelian.php">
                                        <input type="hidden" id="id" name="id" value="">
                                        <input type="hidden" id="selected_transaction_id" name="pembelian_id" value="">
                                        <input type="hidden" id="edit_mode" name="edit_mode" value="0">
                        
                                        <!-- Step 1: Pilih Tanggal -->
                                        <div class="mb-3">
                                            <label class="form-label"><i class="fas fa-calendar"></i> Pilih Tanggal Transaksi <span class="text-danger">*</span></label>
                                            <select id="tanggal_transaksi" class="form-select" required onchange="loadSJList()">
                                                <option value="">-- Pilih Tanggal --</option>
                                            </select>
                                        </div>

                                        <!-- Step 2: Pilih No PO / No Pembelian -->
                                        <div class="mb-3">
                                            <label class="form-label"><i class="fas fa-receipt"></i> Pilih No Pembelian/PO <span class="text-danger">*</span></label>
                                            <select id="nomor_sj" class="form-select" required onchange="loadItemsFromSJ()">
                                                <option value="">-- Pilih No Pembelian --</option>
                                            </select>
                                        </div>

                                        <!-- Step 3: Pilih Item -->
                                        <div class="mb-3">
                                            <label class="form-label"><i class="fas fa-box"></i> Pilih Item untuk Diretur <span class="text-danger">*</span></label>
                                            <div class="table-responsive" style="max-height: 350px; overflow-y: auto; border: 1px solid #ddd; border-radius: 4px;">
                                                <table class="table table-sm table-hover mb-0">
                                                    <thead class="table-light" style="position: sticky; top: 0;">
                                                        <tr>
                                                            <th style="width: 40px;">
                                                                <input type="checkbox" id="selectAllItems" onchange="toggleAllItems()">
                                                            </th>
                                                            <th>Kode</th>
                                                            <th>Nama Produk</th>
                                                            <th>Jumlah Asal</th>
                                                            <th>Satuan</th>
                                                            <th>Harga</th>
                                                            <th>SubTotal</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="itemsList">
                                                        <tr>
                                                            <td colspan="7" class="text-center text-muted py-3">Pilih tanggal dan no pembelian terlebih dahulu</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- Item Details for Each Selected Item -->
                                        <div id="itemDetailsContainer" class="mb-3">
                                            <!-- Details akan dimuat saat item dipilih -->
                                        </div>

                                        <hr>

                                        <div class="mb-3">
                                            <label class="form-label"><i class="fas fa-exclamation-triangle"></i> Alasan Retur <span class="text-danger">*</span></label>
                                            <select id="alasan_retur" name="alasan_retur" class="form-select" required>
                                                <option value="">-- Pilih Alasan --</option>
                                                <option value="Rusak">Rusak</option>
                                                <option value="Cacat/Tidak Sesuai">Cacat/Tidak Sesuai</option>
                                                <option value="Kadaluarsa">Kadaluarsa</option>
                                                <option value="Kesalahan Pengiriman">Kesalahan Pengiriman</option>
                                                <option value="Over Supply">Over Supply</option>
                                                <option value="Lainnya">Lainnya</option>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label"><i class="fas fa-sticky-note"></i> Keterangan</label>
                                            <textarea id="keterangan" name="keterangan" class="form-control" rows="3" placeholder="Masukkan keterangan tambahan..."></textarea>
                                        </div>

                                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-save"></i> Simpan Retur
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Data Table -->
                    <div class="card-container">
                        <div class="card-header-custom">
                            <i class="fas fa-list"></i> Daftar Retur Pembelian
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($returns)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-inbox"></i>
                                    <h5>Belum Ada Data Retur</h5>
                                    <p>Klik tombol "Tambah Retur" untuk membuat retur pembelian baru</p>
                                </div>
                            <?php else: ?>
                                <div class="table-scroll-container">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>No Retur</th>
                                                <th>No Pembelian</th>
                                                <th>Tanggal</th>
                                                <th>Produk</th>
                                                <th>Jumlah</th>
                                                <th>Total Retur</th>
                                                <th>Status</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($returns as $item): ?>
                                            <tr>
                                                <td data-label="No Retur"><strong><?php echo htmlspecialchars($item['nomor_retur']); ?></strong></td>
                                                <td data-label="No Pembelian"><?php echo htmlspecialchars($item['nomor_pembelian']); ?></td>
                                                <td data-label="Tanggal"><?php echo date('d/m/Y H:i', strtotime($item['tanggal_retur'])); ?></td>
                                                <td data-label="Produk"><strong><?php echo htmlspecialchars($item['nama_produk']); ?></strong></td>
                                                <td data-label="Jumlah"><?php echo $item['jumlah_retur']; ?> <?php echo htmlspecialchars($item['satuan_digunakan']); ?></td>
                                                <td data-label="Total Retur" style="color: #dc2626; font-weight: 700;"><strong>Rp <?php echo number_format($item['total_retur'], 0, ',', '.'); ?></strong></td>
                                                <td data-label="Status">
                                                    <?php 
                                                        $statusClass = 'badge-pending';
                                                        if ($item['status'] === 'approved') $statusClass = 'badge-approved';
                                                        elseif ($item['status'] === 'rejected') $statusClass = 'badge-rejected';
                                                    ?>
                                                    <span class="<?php echo $statusClass; ?>"><i class="fas fa-tag"></i> <?php echo ucfirst($item['status']); ?></span>
                                                </td>
                                                <td data-label="Aksi">
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <?php if ($item['status'] === 'pending'): ?>
                                                            <button class="btn btn-action btn-outline-success" onclick="approveRetur(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['nomor_retur']); ?>')" title="Setujui" data-bs-toggle="tooltip">
                                                                <i class="fas fa-check-circle"></i> Setujui
                                                            </button>
                                                            <button class="btn btn-action btn-outline-warning" onclick="rejectRetur(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['nomor_retur']); ?>')" title="Tolak" data-bs-toggle="tooltip">
                                                                <i class="fas fa-times-circle"></i> Tolak
                                                            </button>
                                                        <?php endif; ?>
                                                        <button class="btn btn-action btn-outline-primary" onclick="editRetur(<?php echo $item['id']; ?>)" title="Edit" data-bs-toggle="tooltip">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-action btn-outline-danger" onclick="deleteRetur(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['nomor_retur']); ?>')" title="Hapus" data-bs-toggle="tooltip">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    </div>

                    <!-- Approval Modal -->
                    <div class="modal fade" id="approvalModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="approvalTitle">Setujui Retur</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <input type="hidden" id="approvalReturId">
                                    <input type="hidden" id="approvalStatus">
                                    
                                    <div class="alert alert-info">
                                        <strong>No Retur:</strong> <span id="approvalReturNomor"></span>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Keterangan (Opsional)</label>
                                        <textarea id="approvalKeterangan" class="form-control" rows="3" placeholder="Masukkan keterangan persetujuan atau alasan penolakan..."></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                    <button type="button" class="btn btn-success" id="approvalBtn" onclick="submitApproval()">Setujui</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Delete Confirmation Modal -->
                    <div class="modal fade delete-premium-modal" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow-lg">
                                <div class="modal-header text-white">
                                    <h5 class="modal-title">
                                        <i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Hapus
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body py-4">
                                    <input type="hidden" id="deleteReturId">
                                    <div class="text-center mb-2 delete-icon-wrap">
                                        <i class="fas fa-trash-alt"></i>
                                    </div>
                                    <p class="text-center mb-1 delete-title">Hapus data retur ini?</p>
                                    <p class="text-center mb-3 text-muted">Data retur berikut akan dihapus permanen:</p>
                                    <p class="text-center fw-bold mb-3 delete-retur-number" id="deleteReturNomor">-</p>
                                    <p class="text-center text-muted small mb-0">Stok produk akan disesuaikan otomatis untuk menjaga data tetap akurat.</p>
                                </div>
                                <div class="modal-footer justify-content-center border-0 pt-0">
                                    <button type="button" class="btn btn-soft-cancel px-4" data-bs-dismiss="modal">Kembali</button>
                                    <button type="button" class="btn btn-danger-gradient px-4" onclick="confirmDeleteRetur()">
                                        <i class="fas fa-trash-alt me-1"></i> Ya, Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/retur/retur_pembelian.js"></script>
</body>
</html>
