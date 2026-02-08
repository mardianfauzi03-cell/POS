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

// Get suppliers untuk dropdown
$suppliers = [];
$supplier_query = "SELECT id, nama FROM pemasok";
if (column_exists('pemasok', 'is_active')) {
    $supplier_query .= " WHERE is_active = 1";
}
$supplier_query .= " ORDER BY nama ASC";
$supplier_result = $conn->query($supplier_query);
if ($supplier_result) {
    while ($row = $supplier_result->fetch_assoc()) {
        $suppliers[] = $row;
    }
}

// Get data PO untuk ditampilkan
$po_list = [];
$po_query = "SELECT p.*, pm.nama as nama_supplier FROM po_barang p 
             LEFT JOIN pemasok pm ON p.supplier_id = pm.id 
             ORDER BY p.tanggal_po DESC LIMIT 100";
$po_result = $conn->query($po_query);
if ($po_result) {
    while ($row = $po_result->fetch_assoc()) {
        $po_list[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PO BARANG - <?php echo htmlspecialchars($nama_toko); ?></title>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="assets/css/common.css" rel="stylesheet">
    <style>
        .po-form-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .po-item-row {
            background: white;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid #007bff;
            border-radius: 4px;
        }
        .table-po {
            font-size: 0.9rem;
        }
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-draft { background: #e2e3e5; color: #383d41; }
        .status-sent { background: #cce5ff; color: #004085; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-received { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <!-- Sidebar Template -->
    <?php include 'templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <nav class="navbar navbar-light bg-white shadow-sm mb-4 px-4 sticky-top">
            <h3 class="h4 mb-0">📦 PO BARANG</h3>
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
                        <i class="fas fa-plus-circle"></i> Buat PO Baru
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-content" type="button" role="tab" aria-controls="list-content" aria-selected="false">
                        <i class="fas fa-list"></i> Daftar PO
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Form Tab -->
                <div class="tab-pane fade show active" id="form-content" role="tabpanel" aria-labelledby="form-tab">
                    <div class="card">
                        <div class="card-body">
                            <form id="po-form" method="POST" action="process_po_barang.php">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="supplier_id" class="form-label">Supplier <span class="text-danger">*</span></label>
                                        <select class="form-select" id="supplier_id" name="supplier_id" required>
                                            <option value="">-- Pilih Supplier --</option>
                                            <?php foreach ($suppliers as $supplier): ?>
                                                <option value="<?php echo $supplier['id']; ?>">
                                                    <?php echo htmlspecialchars($supplier['nama']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="tanggal_po" class="form-label">Tanggal PO <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control" id="tanggal_po" name="tanggal_po" value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>

                                <!-- Produk Items -->
                                <div class="po-form-section">
                                    <h5 class="mb-3">Daftar Barang</h5>
                                    <div id="po-items-container"></div>
                                    <button type="button" class="btn btn-sm btn-info" id="add-item-btn">
                                        <i class="fas fa-plus"></i> Tambah Barang
                                    </button>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="keterangan" class="form-label">Keterangan</label>
                                        <textarea class="form-control" id="keterangan" name="keterangan" rows="3" placeholder="Catatan atau keterangan PO..."></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Total Harga</label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="text" class="form-control" id="total_harga" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-primary" id="simpan-po-btn">
                                            <i class="fas fa-save"></i> Simpan PO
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
                            <table class="table table-hover table-po">
                                <thead class="table-light">
                                    <tr>
                                        <th>No PO</th>
                                        <th>Tanggal</th>
                                        <th>Supplier</th>
                                        <th>Status</th>
                                        <th>Total Harga</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($po_list)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">Belum ada data PO</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($po_list as $po): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($po['nomor_po']); ?></strong></td>
                                                <td><?php echo date('d/m/Y', strtotime($po['tanggal_po'])); ?></td>
                                                <td><?php echo htmlspecialchars($po['nama_supplier'] ?? '-'); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo strtolower($po['status']); ?>">
                                                        <?php echo $po['status']; ?>
                                                    </span>
                                                </td>
                                                <td>Rp <?php echo number_format($po['total_harga'], 0, ',', '.'); ?></td>
                                                <td>
                                                    <a href="view_po_barang.php?id=<?php echo $po['id']; ?>" class="btn btn-sm btn-info" title="Lihat">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($po['status'] === 'Draft'): ?>
                                                        <a href="edit_po_barang.php?id=<?php echo $po['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger delete-po-btn" data-id="<?php echo $po['id']; ?>" title="Hapus">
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
    <script src="assets/js/modules/delivery/po-barang.js"></script>
</body>
</html>
