<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Define BASE_URL if not already defined
if (!defined('BASE_URL')) {
    define('BASE_URL', '/pos%20beras/');
}

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

// Check if user has admin or manager role
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'manager')) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// Get filters from GET
$filter_produk = isset($_GET['filter_produk']) ? trim($_GET['filter_produk']) : '';
$filter_tipe = isset($_GET['filter_tipe']) ? trim($_GET['filter_tipe']) : '';
$filter_tanggal_mulai = isset($_GET['filter_tanggal_mulai']) ? trim($_GET['filter_tanggal_mulai']) : '';
$filter_tanggal_akhir = isset($_GET['filter_tanggal_akhir']) ? trim($_GET['filter_tanggal_akhir']) : '';

// Build query
$where = "WHERE 1=1";
$params = [];
$types = "";

if (!empty($filter_produk)) {
    $where .= " AND (p.nama LIKE ? OR p.kode LIKE ?)";
    $params[] = "%$filter_produk%";
    $params[] = "%$filter_produk%";
    $types .= "ss";
}

if (!empty($filter_tipe)) {
    $where .= " AND ps.tipe_penyesuaian = ?";
    $params[] = $filter_tipe;
    $types .= "s";
}

if (!empty($filter_tanggal_mulai)) {
    $where .= " AND DATE(ps.tanggal_penyesuaian) >= ?";
    $params[] = $filter_tanggal_mulai;
    $types .= "s";
}

if (!empty($filter_tanggal_akhir)) {
    $where .= " AND DATE(ps.tanggal_penyesuaian) <= ?";
    $params[] = $filter_tanggal_akhir;
    $types .= "s";
}

// Get total data
$count_sql = "SELECT COUNT(*) as total FROM penyesuaian_stok ps
              LEFT JOIN produk p ON ps.produk_id = p.id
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
$sql = "SELECT ps.id, ps.produk_id, ps.jumlah, ps.tipe_penyesuaian, ps.keterangan, 
               ps.tanggal_penyesuaian, p.nama, p.kode, p.stok,
               pg.nama_pengguna
        FROM penyesuaian_stok ps
        LEFT JOIN produk p ON ps.produk_id = p.id
        LEFT JOIN pengguna pg ON ps.pengguna_id = pg.id
        $where
        ORDER BY ps.tanggal_penyesuaian DESC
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penyesuaian Stok - POS Toko Beras</title>
    <link href="<?php echo BASE_URL; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/common.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/modules/penyesuaian_stok/penyesuaian_stok.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../templates/sidebar.php'; ?>
            
            <!-- Main Content -->
            <main class="col-md-10 ms-sm-auto px-md-4 main-content">
                <div class="page-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1 class="page-title">
                                <i class="fas fa-balance-scale"></i> Penyesuaian Stok
                            </h1>
                            <p class="text-muted">Kelola penyesuaian dan koreksi stok produk</p>
                        </div>
                        <button class="btn btn-success btn-lg" data-bs-toggle="modal" data-bs-target="#formModal">
                            <i class="fas fa-plus"></i> Tambah Penyesuaian
                        </button>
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
                                <label class="form-label">Cari Produk</label>
                                <input type="text" name="filter_produk" class="form-control" 
                                       placeholder="Nama atau kode produk" value="<?php echo htmlspecialchars($filter_produk); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Tipe Penyesuaian</label>
                                <select name="filter_tipe" class="form-select">
                                    <option value="">Semua</option>
                                    <option value="tambah" <?php echo $filter_tipe === 'tambah' ? 'selected' : ''; ?>>Tambah</option>
                                    <option value="kurang" <?php echo $filter_tipe === 'kurang' ? 'selected' : ''; ?>>Kurang</option>
                                </select>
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
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-list"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Total Penyesuaian</h6>
                                <p class="stat-value"><?php echo number_format($total_data); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-plus-circle"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Penambahan Stok</h6>
                                <?php
                                $add_sql = "SELECT SUM(jumlah) as total FROM penyesuaian_stok WHERE tipe_penyesuaian = 'tambah'";
                                $add_result = $conn->query($add_sql);
                                $add_total = $add_result->fetch_assoc()['total'] ?? 0;
                                ?>
                                <p class="stat-value"><?php echo number_format($add_total); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-icon bg-danger">
                                <i class="fas fa-minus-circle"></i>
                            </div>
                            <div class="stat-content">
                                <h6>Pengurangan Stok</h6>
                                <?php
                                $sub_sql = "SELECT SUM(jumlah) as total FROM penyesuaian_stok WHERE tipe_penyesuaian = 'kurang'";
                                $sub_result = $conn->query($sub_sql);
                                $sub_total = $sub_result->fetch_assoc()['total'] ?? 0;
                                ?>
                                <p class="stat-value"><?php echo number_format($sub_total); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Export Actions -->
                <div class="mb-3">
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

                <!-- Data Table -->
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="adjustmentTable">
                            <thead class="table-header">
                                <tr>
                                    <th style="width: 50px">No</th>
                                    <th>Tanggal</th>
                                    <th>Produk</th>
                                    <th>Tipe</th>
                                    <th>Jumlah</th>
                                    <th>Stok Terkini</th>
                                    <th>Pengguna</th>
                                    <th>Keterangan</th>
                                    <th class="no-print">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if ($result->num_rows > 0) {
                                    $no = $offset + 1;
                                    while ($row = $result->fetch_assoc()) {
                                        $id = htmlspecialchars($row['id']);
                                        $nama = htmlspecialchars($row['nama'] ?? 'Produk Dihapus');
                                        $kode = htmlspecialchars($row['kode'] ?? '-');
                                        $tipe = $row['tipe_penyesuaian'];
                                        $jumlah = intval($row['jumlah']);
                                        $stok = intval($row['stok'] ?? 0);
                                        $tanggal = date('d/m/Y H:i', strtotime($row['tanggal_penyesuaian']));
                                        $pengguna = htmlspecialchars($row['nama_pengguna'] ?? 'System');
                                        $keterangan = htmlspecialchars($row['keterangan'] ?? '-');
                                        
                                        $tipe_badge = $tipe === 'tambah' ? 
                                            '<span class="badge bg-success"><i class="fas fa-plus"></i> Tambah</span>' :
                                            '<span class="badge bg-danger"><i class="fas fa-minus"></i> Kurang</span>';
                                        ?>
                                        <tr>
                                            <td><strong><?php echo $no++; ?></strong></td>
                                            <td>
                                                <small class="text-muted"><?php echo $tanggal; ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo $nama; ?></strong><br>
                                                <small class="text-muted"><?php echo $kode; ?></small>
                                            </td>
                                            <td>
                                                <?php echo $tipe_badge; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo number_format($jumlah); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?php echo number_format($stok); ?></span>
                                            </td>
                                            <td>
                                                <small><?php echo $pengguna; ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo $keterangan; ?></small>
                                            </td>
                                            <td class="no-print">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editAdjustment(<?php echo $row['id']; ?>)"
                                                        title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteAdjustment(<?php echo $row['id']; ?>)"
                                                        title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                } else {
                                    ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox"></i><br>
                                            Tidak ada data penyesuaian stok
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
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

    <!-- Form Modal -->
    <div class="modal fade" id="formModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Penyesuaian Stok</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="adjustmentForm" onsubmit="submitAdjustment(event)">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="adjustmentId">
                        
                        <div class="mb-3 product-search-wrapper">
                            <label class="form-label">Produk <span class="text-danger">*</span></label>
                            <input type="text" id="productSearch" class="form-control" placeholder="Cari produk..." autocomplete="off">
                            <input type="hidden" name="produk_id" id="produkId" required>
                            <div id="productSuggestions" class="list-group mt-2" style="display: none;"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Tipe Penyesuaian <span class="text-danger">*</span></label>
                            <select name="tipe_penyesuaian" id="tipePenyesuaian" class="form-select" required onchange="updateTipeBadge()">
                                <option value="">Pilih Tipe</option>
                                <option value="tambah">Penambahan Stok</option>
                                <option value="kurang">Pengurangan Stok</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Jumlah <span class="text-danger">*</span></label>
                            <input type="number" name="jumlah" id="jumlah" class="form-control" min="1" required placeholder="Jumlah penyesuaian">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Keterangan</label>
                            <textarea name="keterangan" class="form-control" rows="3" placeholder="Alasan penyesuaian stok"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?php echo BASE_URL; ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- Export Excel dan PDF - library offline -->
    <script src="<?php echo BASE_URL; ?>assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/vendor/html2pdf/html2pdf.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/common.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/modules/penyesuaian_stok/penyesuaian_stok.js"></script>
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
