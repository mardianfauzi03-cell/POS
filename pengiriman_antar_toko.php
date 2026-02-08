<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: auth/login.php");
    exit;
}
require_once 'config/db.php';

// Cek role (hanya admin yang bisa akses)
if ($_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$nama_toko = 'POS Toko Beras';
if (isset($conn)) {
    $nama_toko_query = "SELECT nama_toko FROM pengaturan WHERE id = 1 LIMIT 1";
    $result = $conn->query($nama_toko_query);
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if (isset($row['nama_toko']) && $row['nama_toko'] !== '') {
            $nama_toko = $row['nama_toko'];
        }
    }
}

// Helper untuk cek kolom/tabel (agar kompatibel jika struktur berbeda)
function table_exists($table_name) {
    global $conn;
    $query = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $table_name);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result && $result->num_rows > 0;
}

function column_exists($table_name, $column_name) {
    global $conn;
    $query = "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $table_name, $column_name);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result && $result->num_rows > 0;
}

// Get daftar toko (mengambil dari pengaturan atau hardcode)
$toko_list = array_filter(preg_split('/\s*,\s*/', get_app_setting('daftar_toko', 'Toko A,Toko B,Toko C')));

// Get produk untuk dropdown
$products = [];
$product_query = "SELECT id, nama, kode, stok FROM produk";
if (column_exists('produk', 'is_active')) {
    $product_query .= " WHERE is_active = 1";
}
$product_query .= " ORDER BY nama ASC";
$product_result = $conn->query($product_query);
if ($product_result) {
    while ($row = $product_result->fetch_assoc()) {
        $products[] = $row;
    }
}

// Get data pengiriman untuk ditampilkan
$pengiriman_list = [];
$pengiriman_query = "SELECT * FROM pengiriman_antar_toko 
                     ORDER BY tanggal_pengiriman DESC LIMIT 100";
$pengiriman_result = $conn->query($pengiriman_query);
if ($pengiriman_result) {
    while ($row = $pengiriman_result->fetch_assoc()) {
        $pengiriman_list[] = $row;
    }
}

// Helper function untuk mengambil setting aplikasi
function get_app_setting($key, $default = '') {
    global $conn;
    if (!table_exists('pengaturan_app')) {
        return $default;
    }
    $query = "SELECT value FROM pengaturan_app WHERE key_setting = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    return $row ? $row['value'] : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengiriman Antar Toko - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <style>
        .form-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .item-row {
            background: white;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid #28a745;
            border-radius: 4px;
        }
        .table-pengiriman {
            font-size: 0.9rem;
        }
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-draft { background: #e2e3e5; color: #383d41; }
        .status-dikirim { background: #cce5ff; color: #004085; }
        .status-diterima { background: #d4edda; color: #155724; }
        .status-dibatalkan { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h3 class="h4 mb-0">🚚 PENGIRIMAN ANTAR TOKO</h3>
            <div class="user-info d-flex align-items-center">
                <span class="me-3">Selamat datang, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </nav>

        <!-- Content -->
        <div class="container-fluid px-4">
            <!-- Tab Navigation -->
            <ul class="nav nav-tabs mb-4" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="form-tab" data-bs-toggle="tab" data-bs-target="#form-content" type="button" role="tab" aria-controls="form-content" aria-selected="true">
                        <i class="fas fa-plus-circle"></i> Buat Pengiriman Baru
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-content" type="button" role="tab" aria-controls="list-content" aria-selected="false">
                        <i class="fas fa-list"></i> Daftar Pengiriman
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Form Tab -->
                <div class="tab-pane fade show active" id="form-content" role="tabpanel" aria-labelledby="form-tab">
                    <div class="card">
                        <div class="card-body">
                            <form id="pengiriman-form" method="POST" action="process_pengiriman_antar_toko.php">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="toko_asal" class="form-label">Toko Asal <span class="text-danger">*</span></label>
                                        <select class="form-select" id="toko_asal" name="toko_asal" required>
                                            <option value="">-- Pilih Toko Asal --</option>
                                            <?php foreach ($toko_list as $toko): ?>
                                                <option value="<?php echo htmlspecialchars(trim($toko)); ?>">
                                                    <?php echo htmlspecialchars(trim($toko)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="toko_tujuan" class="form-label">Toko Tujuan <span class="text-danger">*</span></label>
                                        <select class="form-select" id="toko_tujuan" name="toko_tujuan" required>
                                            <option value="">-- Pilih Toko Tujuan --</option>
                                            <?php foreach ($toko_list as $toko): ?>
                                                <option value="<?php echo htmlspecialchars(trim($toko)); ?>">
                                                    <?php echo htmlspecialchars(trim($toko)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="tanggal_pengiriman" class="form-label">Tanggal Pengiriman <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control" id="tanggal_pengiriman" name="tanggal_pengiriman" value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>

                                <!-- Produk Items -->
                                <div class="form-section">
                                    <h5 class="mb-3">Daftar Barang (Stok akan dikurangi)</h5>
                                    <div id="items-container"></div>
                                    <button type="button" class="btn btn-sm btn-info" id="add-item-btn">
                                        <i class="fas fa-plus"></i> Tambah Barang
                                    </button>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="keterangan" class="form-label">Keterangan</label>
                                        <textarea class="form-control" id="keterangan" name="keterangan" rows="3" placeholder="Catatan pengiriman..."></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Total Jumlah Barang</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="total_jumlah" readonly>
                                            <span class="input-group-text">unit</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-success" id="simpan-pengiriman-btn">
                                            <i class="fas fa-save"></i> Simpan Pengiriman (Stok akan dikurangi)
                                        </button>
                                        <button type="reset" class="btn btn-secondary">
                                            <i class="fas fa-redo"></i> Reset
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- List Tab -->
                <div class="tab-pane fade" id="list-content" role="tabpanel" aria-labelledby="list-tab">
                    <div class="card">
                        <div class="card-body">
                            <table class="table table-hover table-pengiriman">
                                <thead class="table-light">
                                    <tr>
                                        <th>No Pengiriman</th>
                                        <th>Tanggal</th>
                                        <th>Dari Toko</th>
                                        <th>Ke Toko</th>
                                        <th>Status</th>
                                        <th>Total Barang</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($pengiriman_list)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Belum ada data pengiriman</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($pengiriman_list as $pengiriman): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($pengiriman['nomor_pengiriman']); ?></strong></td>
                                                <td><?php echo date('d/m/Y', strtotime($pengiriman['tanggal_pengiriman'])); ?></td>
                                                <td><?php echo htmlspecialchars($pengiriman['toko_asal']); ?></td>
                                                <td><?php echo htmlspecialchars($pengiriman['toko_tujuan']); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo str_replace(' ', '', strtolower($pengiriman['status'])); ?>">
                                                        <?php echo $pengiriman['status']; ?>
                                                    </span>
                                                </td>
                                                <td><?php echo number_format($pengiriman['total_jumlah'], 2, ',', '.'); ?> unit</td>
                                                <td>
                                                    <a href="view_pengiriman_antar_toko.php?id=<?php echo $pengiriman['id']; ?>" class="btn btn-sm btn-info" title="Lihat">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($pengiriman['status'] === 'Draft'): ?>
                                                        <a href="edit_pengiriman_antar_toko.php?id=<?php echo $pengiriman['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger delete-pengiriman-btn" data-id="<?php echo $pengiriman['id']; ?>" title="Hapus">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/common.js"></script>
    <script src="assets/js/modules/delivery/pengiriman-antar-toko.js"></script>
</body>
</html>
