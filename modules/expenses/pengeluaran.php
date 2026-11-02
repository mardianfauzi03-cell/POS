<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';

// Enforce menu access - izinkan user jika memiliki akses ke menu 'expenses'
enforceMenuAccess($conn, 'expenses');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengeluaran - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="pengeluaran.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Manajemen Pengeluaran</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container-fluid mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2>Manajemen Pengeluaran</h2>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                    <i class="fas fa-plus"></i> Tambah Pengeluaran Baru
                </button>
            </div>

            <!-- Filter -->
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Awal</label>
                            <input type="date" id="filterDateStart" class="form-control" value="<?php echo date('Y-m-01'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Akhir</label>
                            <input type="date" id="filterDateEnd" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Kategori</label>
                            <select id="filterCategory" class="form-control">
                                <option value="">Semua Kategori</option>
                                <!-- Options will be loaded via JavaScript -->
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button class="btn btn-info w-100" onclick="filterExpenses()"><i class="fas fa-filter"></i> Filter</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Summary Card -->
            <div class="row mb-3">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 text-center">
                                    <h5>Total Pengeluaran</h5>
                                    <h3 class="text-danger">Rp <span id="totalExpenses">0</span></h3>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h5>Jumlah Transaksi</h5>
                                    <h3 class="text-info" id="transactionCount">0</h3>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h5>Rata-rata Pengeluaran</h5>
                                    <h3 class="text-warning">Rp <span id="averageExpense">0</span></h3>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h5>Pengeluaran Terbesar</h5>
                                    <h3 class="text-success">Rp <span id="maxExpense">0</span></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="table-scroll-container">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>No Pengeluaran</th>
                        <th>Tanggal</th>
                        <th>Kategori</th>
                        <th>Deskripsi</th>
                        <th>Jumlah</th>
                        <th>Metode Pembayaran</th>
                        <th>Pengguna</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody id="expenseTableBody">
                    <!-- Data will be loaded via AJAX -->
                </tbody>
            </table>
            </div>
        </div>
    </div>

    <!-- Add/Edit Expense Modal -->
    <div class="modal fade" id="addExpenseModal" tabindex="-1">
        <div class="modal-dialog modal-md">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Pengeluaran Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="expenseForm">
                        <input type="hidden" id="expenseId" value="">
                        
                        <div class="mb-3">
                            <label for="kategori" class="form-label">Kategori <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <select id="kategori" class="form-control" required>
                                    <option value="">Pilih Kategori</option>
                                    <!-- Options will be loaded via JavaScript -->
                                </select>
                                <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#addCategoryModal" title="Tambah Kategori Baru">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Deskripsi <span class="text-danger">*</span></label>
                            <textarea id="description" class="form-control" rows="3" placeholder="Masukkan deskripsi pengeluaran" required></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="jumlah" class="form-label">Jumlah <span class="text-danger">*</span></label>
                            <input type="number" id="jumlah" class="form-control" placeholder="Masukkan jumlah pengeluaran" step="0.01" required>
                        </div>

                        <div class="mb-3">
                            <label for="metodeP" class="form-label">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select id="metodeP" class="form-control" required>
                                <option value="">Pilih Metode</option>
                                <option value="cash">Tunai</option>
                                <option value="transfer">Transfer</option>
                                <option value="debit">Kartu Debit</option>
                                <option value="credit">Kartu Kredit</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="tanggal" class="form-label">Tanggal <span class="text-danger">*</span></label>
                            <input type="date" id="tanggal" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="notes" class="form-label">Catatan</label>
                            <textarea id="notes" class="form-control" rows="2" placeholder="Masukkan catatan (opsional)"></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="receiptFile" class="form-label">Upload Bukti (Opsional)</label>
                            <input type="file" id="receiptFile" class="form-control" accept="image/*,.pdf">
                            <small class="text-muted">Format: JPG, PNG, PDF (Max: 5MB)</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="saveExpense()">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Pengeluaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <!-- Detail akan ditampilkan di sini -->
                </div>
            </div>
        </div>
    </div>

    <!-- Add Category Modal -->
    <div class="modal fade" id="addCategoryModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Kategori Pengeluaran Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="categoryForm">
                        <div class="mb-3">
                            <label for="categoryName" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" id="categoryName" class="form-control" placeholder="Masukkan nama kategori" required>
                        </div>

                        <div class="mb-3">
                            <label for="categoryDesc" class="form-label">Deskripsi (Opsional)</label>
                            <textarea id="categoryDesc" class="form-control" rows="2" placeholder="Masukkan deskripsi kategori"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="saveCategory()">Simpan Kategori</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/fontawesome/js/all.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="pengeluaran.js"></script>
</body>
</html>
