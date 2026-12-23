<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

require_once __DIR__ . '/../../helpers/layout_helper.php';

// Define BASE_URL dynamically if not already defined
if (!defined('BASE_URL')) {
    define('BASE_URL', getAppBasePath() . '/');
}

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

// Enforce menu access
enforceMenuAccess($conn, 'stock_adjustment');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Check if user has admin or manager role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager')) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// Check dan create tabel stok opname jika belum ada
$checkTable = $conn->query("SHOW TABLES LIKE 'stok_opname'");
if ($checkTable->num_rows == 0) {
    $migrateSQL = file_get_contents(__DIR__ . '/../../database/migration_stok_opname.sql');
    $statements = array_filter(array_map('trim', explode(';', $migrateSQL)));
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            try {
                $conn->multi_query($stmt);
                while ($conn->next_result()) {}
            } catch (Exception $e) {
                error_log("Migration error: " . $e->getMessage());
            }
        }
    }
}

// Get filters from GET
$filter_status = isset($_GET['filter_status']) ? trim($_GET['filter_status']) : '';
$filter_tanggal_mulai = isset($_GET['filter_tanggal_mulai']) ? trim($_GET['filter_tanggal_mulai']) : '';
$filter_tanggal_akhir = isset($_GET['filter_tanggal_akhir']) ? trim($_GET['filter_tanggal_akhir']) : '';

// Build query
$where = "WHERE so.tenant_id = ? AND so.store_id = ?";
$params = [$tenantId, $storeId];
$types = "ii";

if (!empty($filter_status)) {
    $where .= " AND so.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if (!empty($filter_tanggal_mulai)) {
    $where .= " AND DATE(so.tanggal_opname) >= ?";
    $params[] = $filter_tanggal_mulai;
    $types .= "s";
}

if (!empty($filter_tanggal_akhir)) {
    $where .= " AND DATE(so.tanggal_opname) <= ?";
    $params[] = $filter_tanggal_akhir;
    $types .= "s";
}

// Get total data
$count_sql = "SELECT COUNT(*) as total FROM stok_opname so $where";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_data = $count_result->fetch_assoc()['total'];

// Pagination
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$offset = ($page - 1) * $per_page;
$total_pages = ceil($total_data / $per_page);

// Get data
$sql = "SELECT so.id, so.nomor_opname, so.tanggal_opname, so.status, so.keterangan,
               COUNT(sod.id) as jumlah_produk,
               SUM(CASE WHEN sod.selisih != 0 THEN 1 ELSE 0 END) as produk_selisih,
               pg_buat.nama_pengguna as dibuat_oleh,
               so.tanggal_dibuat,
               so.tanggal_disetujui
        FROM stok_opname so
        LEFT JOIN stok_opname_detail sod ON so.id = sod.opname_id
        LEFT JOIN pengguna pg_buat ON so.dibuat_oleh = pg_buat.id
        $where
        GROUP BY so.id, so.nomor_opname, so.tanggal_opname, so.status, so.keterangan,
                 pg_buat.nama_pengguna, so.tanggal_dibuat, so.tanggal_disetujui
        ORDER BY so.tanggal_opname DESC
        LIMIT ?, ?";

$params[] = $offset;
$params[] = $per_page;
$types .= "ii";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$opname_list = [];
while ($row = $result->fetch_assoc()) {
    $opname_list[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Stok Opname - POS Toko Beras</title>
    <link href="<?php echo BASE_URL; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/common.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/log_aktivitas/log_aktivitas.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .opname-card {
            border-left: 4px solid #28a745;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .opname-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .opname-card.draft { border-left-color: #ffc107; }
        .opname-card.proses { border-left-color: #0dcaf0; }
        .opname-card.selesai { border-left-color: #198754; }
        .opname-card.dibatalkan { border-left-color: #dc3545; }
        
        .status-badge {
            font-size: 0.85rem;
            padding: 0.35rem 0.65rem;
            border-radius: 12px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../templates/sidebar.php'; ?>
            
            <!-- Main Content -->
            <main class="main-content">
                <div class="page-header mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <h1 class="page-title mb-0">
                                    <i class="fas fa-clipboard-list"></i> Stok Opname
                                </h1>
                                <p class="text-muted mb-0">Verifikasi dan penyesuaian stok produk secara berkala</p>
                            </div>
                        </div>
                        <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/create_opname.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Buat Opname Baru
                        </a>
                    </div>
                </div>

                <!-- Filter Section -->
                <div class="card filter-section mb-4">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-filter"></i> Filter Pencarian</h6>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <select name="filter_status" class="form-select">
                                    <option value="">Semua Status</option>
                                    <option value="draft" <?php echo $filter_status === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                    <option value="proses" <?php echo $filter_status === 'proses' ? 'selected' : ''; ?>>Dalam Proses</option>
                                    <option value="selesai" <?php echo $filter_status === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                                    <option value="dibatalkan" <?php echo $filter_status === 'dibatalkan' ? 'selected' : ''; ?>>Dibatalkan</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Dari Tanggal</label>
                                <input type="date" name="filter_tanggal_mulai" class="form-control" 
                                       value="<?php echo htmlspecialchars($filter_tanggal_mulai); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sampai Tanggal</label>
                                <input type="date" name="filter_tanggal_akhir" class="form-control" 
                                       value="<?php echo htmlspecialchars($filter_tanggal_akhir); ?>">
                            </div>
                            <div class="col-md-3 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="penyesuaian_stok.php" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="row g-2 mb-4 mobile-admin-stats">
                    <div class="col-md-3 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-list"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Total Opname</h6>
                                <p class="stat-value"><?php echo number_format($total_data); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-warning">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Draft</h6>
                                <?php
                                $draft_sql = "SELECT COUNT(*) as total FROM stok_opname WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND status = 'draft'";
                                $draft_result = $conn->query($draft_sql);
                                $draft_total = $draft_result->fetch_assoc()['total'] ?? 0;
                                ?>
                                <p class="stat-value"><?php echo number_format($draft_total); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-info">
                                <i class="fas fa-cog"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Dalam Proses</h6>
                                <?php
                                $proses_sql = "SELECT COUNT(*) as total FROM stok_opname WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND status = 'proses'";
                                $proses_result = $conn->query($proses_sql);
                                $proses_total = $proses_result->fetch_assoc()['total'] ?? 0;
                                ?>
                                <p class="stat-value"><?php echo number_format($proses_total); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Selesai</h6>
                                <?php
                                $selesai_sql = "SELECT COUNT(*) as total FROM stok_opname WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND status = 'selesai'";
                                $selesai_result = $conn->query($selesai_sql);
                                $selesai_total = $selesai_result->fetch_assoc()['total'] ?? 0;
                                ?>
                                <p class="stat-value"><?php echo number_format($selesai_total); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Data List -->
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Daftar Stok Opname</h6>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($opname_list)): ?>
                        <div class="row g-3">
                            <?php
                            $no = $offset + 1;
                            foreach ($opname_list as $opname):
                                $id = $opname['id'];
                                $nomor = htmlspecialchars($opname['nomor_opname']);
                                $tanggal = date('d/m/Y H:i', strtotime($opname['tanggal_opname']));
                                $status = $opname['status'];
                                $keterangan = htmlspecialchars($opname['keterangan'] ?? '-');
                                $jumlah_produk = intval($opname['jumlah_produk'] ?? 0);
                                $produk_selisih = intval($opname['produk_selisih'] ?? 0);
                                $dibuat_oleh = htmlspecialchars($opname['dibuat_oleh'] ?? 'System');
                                $tanggal_dibuat = $opname['tanggal_dibuat'] ? date('d/m/Y', strtotime($opname['tanggal_dibuat'])) : '-';
                                
                                $status_badge = '<span class="badge status-badge bg-secondary">Unknown</span>';
                                switch ($status) {
                                    case 'draft':
                                        $status_badge = '<span class="badge status-badge bg-warning"><i class="fas fa-file"></i> Draft</span>';
                                        break;
                                    case 'proses':
                                        $status_badge = '<span class="badge status-badge bg-info"><i class="fas fa-spinner"></i> Proses</span>';
                                        break;
                                    case 'selesai':
                                        $status_badge = '<span class="badge status-badge bg-success"><i class="fas fa-check"></i> Selesai</span>';
                                        break;
                                    case 'dibatalkan':
                                        $status_badge = '<span class="badge status-badge bg-danger"><i class="fas fa-times"></i> Dibatalkan</span>';
                                        break;
                                }
                            ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="card opname-card <?php echo $status; ?> h-100">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div style="min-width:0;">
                                                <h6 class="card-title mb-0 fw-bold text-dark"><?php echo $nomor; ?></h6>
                                                <small class="text-muted"><?php echo $tanggal; ?></small>
                                            </div>
                                            <?php echo $status_badge; ?>
                                        </div>
                                        <p class="card-text small mb-2">
                                            <i class="fas fa-cube text-primary"></i> <strong><?php echo number_format($jumlah_produk); ?></strong> produk
                                            <?php if ($produk_selisih > 0): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border ms-1"><i class="fas fa-exclamation-circle"></i> <?php echo number_format($produk_selisih); ?> selisih</span>
                                            <?php endif; ?>
                                        </p>
                                        <small class="text-muted d-block">
                                            Oleh: <?php echo $dibuat_oleh; ?> • <?php echo $tanggal_dibuat; ?>
                                        </small>
                                        <?php if (!empty($keterangan) && $keterangan !== '-'): ?>
                                            <small class="text-muted d-block mt-1">Catatan: <?php echo substr($keterangan, 0, 60) . (strlen($keterangan) > 60 ? '...' : ''); ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-footer bg-light d-flex gap-2">
                                        <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/detail_opname.php?id=<?php echo $id; ?>" class="btn btn-primary btn-sm flex-fill d-inline-flex align-items-center justify-content-center" style="min-height: 40px;">
                                            <i class="fas fa-eye me-1"></i> Detail
                                        </a>
                                        <?php if ($status === 'draft'): ?>
                                        <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/edit_opname.php?id=<?php echo $id; ?>" class="btn btn-outline-warning btn-sm d-inline-flex align-items-center justify-content-center" style="min-height: 40px;">
                                            <i class="fas fa-edit me-1"></i> Edit
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation" class="mt-4">
                            <ul class="pagination mb-0 justify-content-center">
                                <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=1<?php echo buildQueryString($_GET, ['page']); ?>">
                                        <i class="fas fa-chevron-left"></i> Pertama
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo buildQueryString($_GET, ['page']); ?>">
                                        Sebelumnya
                                    </a>
                                </li>
                                <?php endif; ?>

                                <?php
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);

                                for ($i = $start_page; $i <= $end_page; $i++):
                                ?>
                                <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?><?php echo buildQueryString($_GET, ['page']); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                                <?php endfor; ?>

                                <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo buildQueryString($_GET, ['page']); ?>">
                                        Selanjutnya
                                    </a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $total_pages; ?><?php echo buildQueryString($_GET, ['page']); ?>">
                                        Terakhir <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="alert alert-info" role="alert">
                            <i class="fas fa-info-circle"></i>
                            <strong>Tidak ada data</strong> - Belum ada stok opname yang dibuat.
                            <a href="<?php echo BASE_URL; ?>modules/penyesuaian_stok/create_opname.php" class="alert-link">
                                Buat stok opname baru sekarang
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="<?php echo BASE_URL; ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/common.js"></script>
</body>
</html>

<?php
// Helper function to build query string
function buildQueryString($get_params, $exclude = []) {
    $params = [];
    foreach ($get_params as $key => $value) {
        if (!in_array($key, $exclude) && !empty($value)) {
            $params[] = urlencode($key) . '=' . urlencode($value);
        }
    }
    return !empty($params) ? '&' . implode('&', $params) : '';
}

$conn->close();
?>
