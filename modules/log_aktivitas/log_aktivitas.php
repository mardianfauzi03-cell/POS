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

// Enforce menu access - izinkan user jika memiliki akses ke menu 'activity_log'
enforceMenuAccess($conn, 'activity_log');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Check if user has admin or manager role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager')) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// Get filters from GET
$filter_pengguna = isset($_GET['filter_pengguna']) ? trim($_GET['filter_pengguna']) : '';
$filter_aktivitas = isset($_GET['filter_aktivitas']) ? trim($_GET['filter_aktivitas']) : '';
$filter_tanggal_mulai = isset($_GET['filter_tanggal_mulai']) ? trim($_GET['filter_tanggal_mulai']) : '';
$filter_tanggal_akhir = isset($_GET['filter_tanggal_akhir']) ? trim($_GET['filter_tanggal_akhir']) : '';

// Build query
$where = "WHERE la.tenant_id = ? AND la.store_id = ?";
$params = [$tenantId, $storeId];
$types = "ii";

if (!empty($filter_pengguna)) {
    $where .= " AND p.nama_pengguna LIKE ?";
    $params[] = "%$filter_pengguna%";
    $types .= "s";
}

if (!empty($filter_aktivitas)) {
    $where .= " AND la.deskripsi LIKE ?";
    $params[] = "%$filter_aktivitas%";
    $types .= "s";
}

if (!empty($filter_tanggal_mulai)) {
    $where .= " AND DATE(la.dibuat_pada) >= ?";
    $params[] = $filter_tanggal_mulai;
    $types .= "s";
}

if (!empty($filter_tanggal_akhir)) {
    $where .= " AND DATE(la.dibuat_pada) <= ?";
    $params[] = $filter_tanggal_akhir;
    $types .= "s";
}

// Get total data
$count_sql = "SELECT COUNT(*) as total FROM log_aktivitas la 
              LEFT JOIN pengguna p ON la.pengguna_id = p.id 
              $where";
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
$sql = "SELECT la.id, la.deskripsi, la.tabel, la.tabel_id, la.dibuat_pada, 
               p.nama_pengguna, p.peran
        FROM log_aktivitas la 
        LEFT JOIN pengguna p ON la.pengguna_id = p.id 
        $where
        ORDER BY la.dibuat_pada DESC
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Log Aktivitas - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="<?php echo BASE_URL; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/common.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/log_aktivitas/log_aktivitas.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/mobile-admin.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../templates/sidebar.php'; ?>
            
            <!-- Main Content -->
            <main class="main-content">
                <div class="page-header d-flex align-items-center gap-2 mb-3">
                    <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="page-title mb-0">
                            <i class="fas fa-history"></i> Log Aktivitas Sistem
                        </h1>
                        <p class="text-muted mb-0">Pantau semua aktivitas pengguna dalam sistem</p>
                    </div>
                </div>

                <!-- Filter Section -->
                <div class="card filter-section mb-4">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-filter"></i> Filter Data</h6>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Pencarian Pengguna</label>
                                    <input type="text" name="filter_pengguna" class="form-control" 
                                        placeholder="Nama pengguna" value="<?php echo htmlspecialchars($filter_pengguna); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Pencarian Aktivitas</label>
                                <input type="text" name="filter_aktivitas" class="form-control" 
                                       placeholder="Deskripsi aktivitas" value="<?php echo htmlspecialchars($filter_aktivitas); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Dari Tanggal</label>
                                <input type="date" name="filter_tanggal_mulai" class="form-control" 
                                       value="<?php echo htmlspecialchars($filter_tanggal_mulai); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Sampai Tanggal</label>
                                <input type="date" name="filter_tanggal_akhir" class="form-control" 
                                       value="<?php echo htmlspecialchars($filter_tanggal_akhir); ?>">
                            </div>
                            <div class="col-md-2 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="log_aktivitas.php" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="row g-2 mb-4 mobile-admin-stats">
                    <div class="col-md-4 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-info">
                                <i class="fas fa-list"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Total Aktivitas</h6>
                                <p class="stat-value"><?php echo number_format($total_data); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 col-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Hari Ini</h6>
                                <?php
                                $today_sql = "SELECT COUNT(*) as count FROM log_aktivitas WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND DATE(dibuat_pada) = CURDATE()";
                                $today_result = $conn->query($today_sql);
                                $today_count = $today_result->fetch_assoc()['count'];
                                ?>
                                <p class="stat-value"><?php echo number_format($today_count); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 col-12">
                        <div class="stat-card">
                            <div class="stat-icon bg-warning">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Pengguna Aktif</h6>
                                <?php
                                $active_sql = "SELECT COUNT(DISTINCT pengguna_id) as count FROM log_aktivitas WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND DATE(dibuat_pada) = CURDATE()";
                                $active_result = $conn->query($active_sql);
                                $active_count = $active_result->fetch_assoc()['count'];
                                ?>
                                <p class="stat-value"><?php echo number_format($active_count); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Export Actions -->
                <div class="mb-3 mobile-admin-actions-bar">
                    <button class="btn btn-success btn-sm" onclick="exportToExcel()">
                        <i class="fas fa-file-excel"></i> Export Excel
                    </button>
                    <button class="btn btn-danger btn-sm" onclick="exportToPDF()">
                        <i class="fas fa-file-pdf"></i> Export PDF
                    </button>
                    <button class="btn btn-primary btn-sm" onclick="printData()">
                        <i class="fas fa-print"></i> Cetak
                    </button>
                </div>

                <?php
                $logRows = [];
                if ($result && $result->num_rows > 0) {
                    while ($r = $result->fetch_assoc()) {
                        $logRows[] = $r;
                    }
                }
                ?>

                <!-- Mobile Card List -->
                <div class="mobile-only-view mb-3">
                    <div class="mobile-crud-list" id="mobileLogList">
                        <?php if (!empty($logRows)): ?>
                            <?php foreach ($logRows as $row):
                                $id = (int)$row['id'];
                                $nama_pengguna = htmlspecialchars($row['nama_pengguna'] ?? 'System');
                                $peran = htmlspecialchars($row['peran'] ?? '-');
                                $deskripsi = htmlspecialchars($row['deskripsi']);
                                $tabel = htmlspecialchars($row['tabel']);
                                $dibuat_pada = date('d/m/y H:i', strtotime($row['dibuat_pada']));
                                $time_ago = getTimeAgo($row['dibuat_pada']);
                                $color = 'secondary';
                                $descLower = strtolower($row['deskripsi'] ?? '');
                                if (strpos($descLower, 'tambah') !== false) {
                                    $color = 'success';
                                } elseif (strpos($descLower, 'hapus') !== false) {
                                    $color = 'danger';
                                } elseif (strpos($descLower, 'edit') !== false || strpos($descLower, 'ubah') !== false) {
                                    $color = 'warning';
                                } elseif (strpos($descLower, 'lihat') !== false || strpos($descLower, 'akses') !== false) {
                                    $color = 'info';
                                }
                            ?>
                            <article class="mobile-crud-item">
                                <div class="mobile-crud-card-top">
                                    <div class="mobile-crud-card-main">
                                        <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                            <span class="badge bg-<?php echo $color; ?> mobile-admin-desc-wrap text-start"><?php echo $deskripsi; ?></span>
                                        </div>
                                        <div class="mobile-crud-card-subtitle">
                                            <span><i class="fas fa-user-circle text-primary me-1"></i><strong><?php echo $nama_pengguna; ?></strong> (<?php echo $peran; ?>)</span>
                                        </div>
                                    </div>
                                    <span class="badge bg-light text-dark border"><?php echo $tabel; ?></span>
                                </div>
                                <div class="mobile-crud-card-meta">
                                    <span><i class="far fa-clock me-1 text-muted"></i><?php echo $dibuat_pada; ?> (<?php echo $time_ago; ?>)</span>
                                </div>
                                <div class="mobile-crud-actions">
                                    <button type="button" class="btn btn-outline-primary btn-sm w-100" onclick="showDetail(<?php echo $id; ?>)">
                                        <i class="fas fa-eye me-1"></i>Lihat Detail
                                    </button>
                                </div>
                            </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="mobile-crud-empty">
                                <i class="fas fa-inbox"></i>
                                Tidak ada data aktivitas.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Data Table -->
                <div class="card">
                    <div class="desktop-table-hide-mobile">
                    <div class="table-scroll-container mobile-untrap-scroll">
                        <table class="table table-hover mb-0" id="logTable">
                            <thead class="table-header">
                                <tr>
                                    <th style="width: 50px">No</th>
                                    <th>Waktu</th>
                                    <th>Pengguna</th>
                                    <th>Aktivitas</th>
                                    <th>Tabel</th>
                                    <th class="no-print">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if (!empty($logRows)) {
                                    $no = $offset + 1;
                                    foreach ($logRows as $row) {
                                        $id = htmlspecialchars($row['id']);
                                        $nama_pengguna = htmlspecialchars($row['nama_pengguna'] ?? 'System');
                                        $peran = htmlspecialchars($row['peran'] ?? '-');
                                        $deskripsi = htmlspecialchars($row['deskripsi']);
                                        $tabel = htmlspecialchars($row['tabel']);
                                        // Format: dd/mm/yy jam:menit (contoh: 14/03/26 10:30)
                                        $dibuat_pada = date('d/m/y H:i', strtotime($row['dibuat_pada']));
                                        $time_ago = getTimeAgo($row['dibuat_pada']);
                                        ?>
                                        <tr>
                                            <td data-label="No"><strong>#<?php echo $no++; ?></strong></td>
                                            <td data-label="Waktu">
                                                <small class="text-muted" title="<?php echo $time_ago; ?>">
                                                    <?php echo $dibuat_pada; ?>
                                                </small>
                                            </td>
                                            <td data-label="Pengguna">
                                                <div>
                                                    <i class="fas fa-user-circle text-primary me-1"></i>
                                                    <strong><?php echo $nama_pengguna; ?></strong>
                                                    <small class="text-muted ms-1">(<?php echo $peran; ?>)</small>
                                                </div>
                                            </td>
                                            <td data-label="Aktivitas">
                                                <?php
                                                // Get activity type and color
                                                $color = 'secondary';
                                                if (strpos(strtolower($deskripsi), 'tambah') !== false) {
                                                    $color = 'success';
                                                } elseif (strpos(strtolower($deskripsi), 'hapus') !== false) {
                                                    $color = 'danger';
                                                } elseif (strpos(strtolower($deskripsi), 'edit') !== false || strpos(strtolower($deskripsi), 'ubah') !== false) {
                                                    $color = 'warning';
                                                } elseif (strpos(strtolower($deskripsi), 'lihat') !== false || strpos(strtolower($deskripsi), 'akses') !== false) {
                                                    $color = 'info';
                                                }
                                                ?>
                                                <span class="badge bg-<?php echo $color; ?>"><?php echo $deskripsi; ?></span>
                                            </td>
                                            <td data-label="Tabel">
                                                <span class="badge bg-light text-dark border"><?php echo $tabel; ?></span>
                                            </td>
                                            <td data-label="Aksi" class="no-print">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="showDetail(<?php echo $id; ?>)"
                                                        title="Lihat Detail">
                                                    <i class="fas fa-eye"></i> Detail
                                                </button>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                } else {
                                    ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox"></i><br>
                                            Tidak ada data aktivitas
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation" class="p-3">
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
                </div>
            </main>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Aktivitas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <p class="text-center"><i class="fas fa-spinner fa-spin"></i> Memuat...</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo BASE_URL; ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- Export Excel dan PDF - library offline -->
    <script src="<?php echo BASE_URL; ?>assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/common.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/modules/log_aktivitas/log_aktivitas.js"></script>
</body>
</html>

<?php
// Helper function to get time ago
function getTimeAgo($datetime) {
    $now = new DateTime();
    $past = new DateTime($datetime);
    $diff = $now->diff($past);

    if ($diff->d > 0) {
        return $diff->d . " hari lalu";
    } elseif ($diff->h > 0) {
        return $diff->h . " jam lalu";
    } elseif ($diff->i > 0) {
        return $diff->i . " menit lalu";
    } else {
        return "Baru saja";
    }
}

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
