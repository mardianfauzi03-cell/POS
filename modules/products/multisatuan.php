<?php session_start(); if (!isset($_SESSION['loggedin'])) { header("Location: ../../auth/login.php"); exit; } require_once dirname(__DIR__, 2) . '/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Multisatuan - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transition: transform 0.3s ease;
            z-index: 1000;
            overflow-y: auto;
        }

        .sidebar.hidden {
            transform: translateX(-250px);
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li {
            position: relative;
        }

        .sidebar-menu a {
            display: block;
            padding: 12px 20px;
            color: white;
            text-decoration: none;
            transition: background 0.3s;
        }

        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar-menu .dropdown-toggle {
            cursor: pointer;
            position: relative;
        }

        .sidebar-menu .dropdown-toggle::after {
            content: '\f107';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            float: right;
            transition: transform 0.3s;
        }

        .sidebar-menu .dropdown.open .dropdown-toggle::after {
            transform: rotate(180deg);
        }

        .sidebar-menu .dropdown-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            background: #5568d3;
            display: none;
        }

        .sidebar-menu .dropdown.open .dropdown-menu {
            display: block;
            background: #4a5bc5;
        }

        .sidebar-menu .dropdown-menu a {
            padding: 10px 40px;
            font-size: 14px;
        }

        .sidebar-menu .dropdown-menu a:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .main-content {
            margin-left: 250px;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }

        .sidebar.hidden + .main-content {
            margin-left: 0;
        }

        .top-navbar {
            background: white;
            padding: 15px 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .menu-toggle {
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: #333;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-250px);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h4>POS Toko Beras</h4>
        </div>
        <ul class="sidebar-menu">
            <li><a href="../../index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-cogs"></i> Manajemen</a>
                <ul class="dropdown-menu">
                    <li><a href="../../products.php">Produk</a></li>
                    <li><a href="../../kategori.php">Kategori</a></li>
                    <li><a href="../../multisatuan.php" class="active">Multisatuan</a></li>
                    <li><a href="../../suppliers.php">Supplier</a></li>
                    <li><a href="../../purchases.php">Pembelian</a></li>
                </ul>
            </li>
            <li><a href="../../sales.php"><i class="fas fa-shopping-cart"></i> Penjualan</a></li>
            <li class="dropdown">
                <a href="#" class="dropdown-toggle"><i class="fas fa-chart-bar"></i> Laporan</a>
                <ul class="dropdown-menu">
                    <li><a href="../../sales_report.php">Laporan Penjualan</a></li>
                    <li><a href="../../purchases_report.php">Laporan Pembelian</a></li>
                    <li><a href="../../receivables_report.php">Laporan Piutang</a></li>
                    <li><a href="../../profit_report.php">Laporan Keuntungan</a></li>
                    <li><a href="../../stock_report.php">Laporan Stok</a></li>
                    <li><a href="transactions.php">Riwayat Transaksi</a></li>
                </ul>
            </li>
            <li><a href="../../backup.php"><i class="fas fa-database"></i> Backup Database</a></li>
        </ul>
        <div class="sidebar-footer">
            <div class="user-info">
                <span><?php echo $_SESSION['username']; ?></span>
                <a href="../../settings.php"><i class="fas fa-cog"></i></a>
                <a href="../../logout.php"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2>Kelola Satuan</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        <h2>Kelola Satuan</h2>
        
        <!-- Alert Display -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : ($_SESSION['alert']['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'exclamation-circle' : ($_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                <?php echo $_SESSION['alert']['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
        
        <!-- Add Unit Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Tambah Satuan Baru</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_satuan.php">
                    <div class="row">
                        <div class="col-md-3">
                            <input type="text" class="form-control" name="nama_satuan" placeholder="Nama Satuan" required>
                        </div>
                        <div class="col-md-2">
                            <input type="number" class="form-control" name="berat_kg" placeholder="Berat (kg)" step="0.001" required>
                        </div>
                        <div class="col-md-2">
                            <input type="number" class="form-control" name="konversi" placeholder="Konversi" step="0.001" value="1" required title="Faktor konversi ke satuan terkecil (1 satuan = X unit terkecil)">
                        </div>
                        <div class="col-md-2">
                            <input type="text" class="form-control" name="deskripsi" placeholder="Deskripsi">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="action" value="add" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Units Table -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Daftar Satuan</h5>
            </div>
            <div class="card-body">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Satuan</th>
                            <th>Berat (kg)</th>
                            <th>Konversi</th>
                            <th>Deskripsi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "SELECT * FROM satuan ORDER BY nama_satuan";
                        $result = $conn->query($sql);
                        while ($row = $result->fetch_assoc()) {
                            $status = $row['is_active'] ? 'Aktif' : 'Tidak Aktif';
                            $statusClass = $row['is_active'] ? 'success' : 'danger';
                            $beratDisplay = rtrim(rtrim(number_format((float)$row['berat_kg'], 3), '0'), '.');
                            $konversiDisplay = rtrim(rtrim(number_format((float)($row['konversi'] ?? 1), 3), '0'), '.');
                            echo "<tr>";
                            echo "<td>" . $row['id'] . "</td>";
                            echo "<td>" . $row['nama_satuan'] . "</td>";
                            echo "<td>" . $beratDisplay . "</td>";
                            echo "<td>" . $konversiDisplay . "</td>";
                            echo "<td>" . ($row['deskripsi'] ?: '-') . "</td>";
                            echo "<td><span class='badge bg-$statusClass'>$status</span></td>";
                            echo "<td>";
                            echo "<div class='btn-group'>";
                            echo "<button class='btn btn-sm btn-warning btn-edit-unit' title='Edit' data-unit='" . htmlspecialchars(json_encode($row), ENT_COMPAT) . "'><i class='fas fa-edit'></i></button>";
                            echo "<button class='btn btn-sm btn-danger btn-delete-unit' title='Hapus' data-id='" . intval($row['id']) . "'><i class='fas fa-trash'></i></button>";
                            echo "</div>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Product Units Management -->
        <div class="card">
            <div class="card-header">
                <h5>Kelola Harga Produk per Satuan</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_produk_satuan.php" id="productUnitForm">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Pilih Produk</label>
                            <select class="form-control" name="produk_id" id="produkSelect" required onchange="loadProductUnits()">
                                <option value="">-- Pilih Produk --</option>
                                <?php
                                $hasActiveProduk = false;
                                $colProduk = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
                                if ($colProduk && $colProduk->num_rows > 0) {
                                    $hasActiveProduk = true;
                                }
                                $whereProduk = $hasActiveProduk ? "WHERE is_active = 1" : "";
                                $sql = "SELECT id, nama FROM produk $whereProduk ORDER BY nama";
                                if ($result = $conn->query($sql)) {
                                    while ($row = $result->fetch_assoc()) {
                                        echo "<option value='" . $row['id'] . "'>" . $row['nama'] . "</option>";
                                    }
                                    $result->free();
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Pilih Satuan</label>
                            <select class="form-control" name="satuan_id" id="satuanSelect" required onchange="calculatePrice()">
                                <option value="">-- Pilih Satuan --</option>
                                <?php
                                $hasActiveSatuan = false;
                                $colSatuan = $conn->query("SHOW COLUMNS FROM satuan LIKE 'is_active'");
                                if ($colSatuan && $colSatuan->num_rows > 0) {
                                    $hasActiveSatuan = true;
                                }
                                $whereSatuan = $hasActiveSatuan ? "WHERE is_active = 1" : "";
                                $sql = "SELECT id, nama_satuan, berat_kg, konversi FROM satuan $whereSatuan ORDER BY nama_satuan";
                                if ($result = $conn->query($sql)) {
                                    while ($row = $result->fetch_assoc()) {
                                        $konversi_info = ($row['konversi'] != 1) ? " (×" . $row['konversi'] . ")" : "";
                                        $beratDisplay = rtrim(rtrim(number_format((float)$row['berat_kg'], 3), '0'), '.');
                                        echo "<option value='" . $row['id'] . "' data-berat='" . $row['berat_kg'] . "' data-konversi='" . $row['konversi'] . "'>" . $row['nama_satuan'] . $konversi_info . " (" . $beratDisplay . "kg)</option>";
                                    }
                                    $result->free();
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Harga Jual</label>
                            <input type="number" class="form-control" name="harga_jual" id="hargaJual" step="0.01" required>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" name="action" value="add" class="btn btn-success w-100">Tambah</button>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="autoCalculate" checked onchange="toggleAutoCalculate()">
                        <label class="form-check-label" for="autoCalculate">
                            Hitung otomatis berdasarkan harga per kg
                        </label>
                    </div>
                </form>

                <div id="productUnitsTable">
                    <!-- Product units will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Unit Modal -->
    <div class="modal fade" id="editUnitModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Satuan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_satuan.php">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editUnitId">
                        <div class="mb-3">
                            <label class="form-label">Nama Satuan</label>
                            <input type="text" class="form-control" name="nama_satuan" id="editNamaSatuan" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Berat (kg)</label>
                            <input type="number" class="form-control" name="berat_kg" id="editBeratKg" step="0.001" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Konversi (faktor ke satuan terkecil)</label>
                            <input type="number" class="form-control" name="konversi" id="editKonversi" step="0.001" value="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <input type="text" class="form-control" name="deskripsi" id="editUnitDeskripsi">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="action" value="edit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteConfirmModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Konfirmasi Hapus</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus satuan ini?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let basePricePerKg = 0;
        let autoCalculate = true;
        const deleteConfirmModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
        let pendingDeleteId = null;

        function editUnit(data) {
            document.getElementById('editUnitId').value = data.id;
            document.getElementById('editNamaSatuan').value = data.nama_satuan;
            document.getElementById('editBeratKg').value = data.berat_kg;
            document.getElementById('editUnitDeskripsi').value = data.deskripsi;
            document.getElementById('editKonversi').value = data.konversi || 1;
            new bootstrap.Modal(document.getElementById('editUnitModal')).show();
        }

        function showDeleteConfirm(id) {
            pendingDeleteId = id;
            deleteConfirmModal.show();
        }

        function confirmDelete() {
            if (pendingDeleteId) {
                window.location = 'process_satuan.php?action=delete&id=' + pendingDeleteId;
            }
        }
        
        // Event listeners for buttons
        document.addEventListener('DOMContentLoaded', function() {
            // Edit buttons
            document.querySelectorAll('.btn-edit-unit').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const data = JSON.parse(this.getAttribute('data-unit'));
                    editUnit(data);
                });
            });
            
            // Delete buttons
            document.querySelectorAll('.btn-delete-unit').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.getAttribute('data-id');
                    showDeleteConfirm(id);
                });
            });

            // Confirm delete button in modal
            document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
                confirmDelete();
            });
        });

        function loadProductUnits() {
            const produkId = document.getElementById('produkSelect').value;
            if (produkId) {
                fetch(`get_produk_satuan.php?produk_id=${produkId}`)
                    .then(response => response.text())
                    .then(data => {
                        document.getElementById('productUnitsTable').innerHTML = data;
                        
                        // Re-attach event listeners for dynamically loaded buttons
                        attachProductUnitListeners();
                        
                        // Get base price per kg
                        fetch(`get_produk_harga.php?id=${produkId}`)
                            .then(response => response.json())
                            .then(product => {
                                basePricePerKg = product.harga_jual / 1; // assuming 1kg base
                                calculatePrice();
                            });
                    });
            } else {
                document.getElementById('productUnitsTable').innerHTML = '';
            }
        }
        
        function attachProductUnitListeners() {
            // Set default buttons
            document.querySelectorAll('.btn-set-default').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    setDefault(id);
                });
            });
            
            // Delete product unit buttons
            document.querySelectorAll('.btn-delete-product-unit').forEach(btn => {
                btn.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    deleteProductUnit(id);
                });
            });
        }

        function calculatePrice() {
            if (!autoCalculate) return;

            const satuanSelect = document.getElementById('satuanSelect');
            const selectedOption = satuanSelect.options[satuanSelect.selectedIndex];
            const berat = selectedOption ? selectedOption.getAttribute('data-berat') : 0;
            
            if (berat && basePricePerKg) {
                const calculatedPrice = basePricePerKg * berat;
                document.getElementById('hargaJual').value = calculatedPrice.toFixed(2);
            }
        }

        function toggleAutoCalculate() {
            autoCalculate = document.getElementById('autoCalculate').checked;
            if (autoCalculate) {
                calculatePrice();
            }
        }

        function deleteProductUnit(id) {
            if (confirm('Apakah Anda yakin ingin menghapus harga satuan ini?')) {
                window.location = 'process_produk_satuan.php?action=delete&id=' + id;
            }
        }

        function setDefault(id) {
            if (confirm('Apakah Anda yakin ingin menjadikan satuan ini sebagai default?')) {
                window.location = 'process_produk_satuan.php?action=set_default&id=' + id;
            }
        }
    </script>
    <script src="../../assets/js/script.js"></script>
    </div> <!-- End main-content -->
</body>
</html>