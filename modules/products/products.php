<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: ../../index.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/db.php'; 
// Ensure necessary columns exist to avoid runtime errors
try {
    $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
    if (!$colKb || $colKb->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
    }
    $colKat = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
    if (!$colKat || $colKat->num_rows === 0) {
        $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL AFTER stok");
    }
} catch (Exception $e) {
    // silently ignore; page will still render
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produk - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/style.css" rel="stylesheet">
    <style>
        /* Pastikan tabel terlihat dengan baik */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .table {
            margin-bottom: 1rem;
            color: #212529;
            background-color: #fff;
        }
        .table td, .table th {
            padding: 0.75rem;
            vertical-align: middle;
            border-top: 1px solid #dee2e6;
        }
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        .text-nowrap {
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Manajemen Produk</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <div class="container mt-4">



            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2>Daftar Produk</h2>
                <div class="d-flex gap-2">
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalTambahProduk">
                        <i class="fa fa-plus"></i> Tambah Produk
                    </button>
                </div>
            </div>

            <!-- Pencarian Produk -->
            <form class="mb-3" method="get" action="">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" class="form-control" name="q" placeholder="Cari kode, barcode, atau nama barang..." value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="fa fa-search"></i> Cari</button>
                    </div>
                </div>
            </form>

            <?php
            $count = 0;
            $rc = $conn->query("SELECT COUNT(*) AS cnt FROM produk");
            if ($rc && ($rowc = $rc->fetch_assoc())) { $count = (int)$rowc['cnt']; }
            echo "<div class='mb-3'><span class='badge bg-info'>Jumlah Produk: $count</span></div>";
            ?>

            <div class="table-responsive">
                <table class="table table-striped table-hover" style="width: 100%; table-layout: auto;">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width: 80px;">Kode</th>
                            <th style="min-width: 120px;">Barcode</th>
                            <th style="min-width: 200px;">Nama</th>
                            <th style="min-width: 120px;">Harga Beli (Rp)</th>
                            <th style="min-width: 120px;">Harga Jual (Rp)</th>
                            <th style="min-width: 60px;">Stok</th>
                            <th style="min-width: 150px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $where = "";
                        if (isset($_GET['q']) && $_GET['q'] !== '') {
                            $q = $conn->real_escape_string($_GET['q']);
                            $where = "WHERE kode LIKE '%$q%' OR kode_bar LIKE '%$q%' OR nama LIKE '%$q%'";
                        }
                        $sql = "SELECT * FROM produk $where ORDER BY id DESC";
                        $result = $conn->query($sql);
                        if ($result === false) {
                            echo "<tr><td colspan='7' class='text-center text-danger'>Terjadi kesalahan query: " . htmlspecialchars($conn->error) . "</td></tr>";
                        } elseif ($result->num_rows > 0) {
                            while($row = $result->fetch_assoc()) {
                                $id = (int)$row['id'];
                                ?>
                                <tr id="row-<?php echo $id; ?>">
                                    <td><?php echo htmlspecialchars($row["kode"]); ?></td>
                                    <td><?php echo htmlspecialchars($row["kode_bar"] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row["nama"]); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_beli"], 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_jual"], 0, ',', '.'); ?></td>
                                    <td><?php echo $row["stok"]; ?></td>
                                    <td class="text-nowrap">
                                        <button type="button" class="btn btn-info btn-sm me-1" onclick="toggleEdit(<?php echo $id; ?>)">
                                            <i class="fa fa-edit"></i> Edit
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="hapusProduk(<?php echo $id; ?>)">
                                            <i class="fa fa-trash"></i> Hapus
                                        </button>
                                    </td>
                                </tr>
                                <tr id="edit-row-<?php echo $id; ?>" class="d-none">
                                    <td colspan="7" style="background-color: #f8f9fa; padding: 15px;">
                                        <form method="post" action="update_product_inline.php" class="row g-2">
                                            <input type="hidden" name="id" value="<?php echo $id; ?>">
                                            <div class="col-md-2">
                                                <label class="form-label small">Kode</label>
                                                <input type="text" class="form-control form-control-sm" name="kode" value="<?php echo htmlspecialchars($row['kode']); ?>" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small">Barcode</label>
                                                <input type="text" class="form-control form-control-sm" name="kode_bar" value="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small">Nama</label>
                                                <input type="text" class="form-control form-control-sm" name="nama" value="<?php echo htmlspecialchars($row['nama']); ?>" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small">Harga Beli</label>
                                                <input type="number" step="0.01" class="form-control form-control-sm" name="harga_beli" value="<?php echo $row['harga_beli']; ?>" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label small">Harga Jual</label>
                                                <input type="number" step="0.01" class="form-control form-control-sm" name="harga_jual" value="<?php echo $row['harga_jual']; ?>" required>
                                            </div>
                                            <div class="col-md-1">
                                                <label class="form-label small">Stok</label>
                                                <input type="number" class="form-control form-control-sm" name="stok" value="<?php echo $row['stok']; ?>" required>
                                            </div>
                                            <div class="col-12 mt-2">
                                                <button type="submit" class="btn btn-success btn-sm me-2">
                                                    <i class="fa fa-save"></i> Simpan
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleEdit(<?php echo $id; ?>)">
                                                    <i class="fa fa-times"></i> Batal
                                                </button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo "<tr><td colspan='7' class='text-center'>Tidak ada produk</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Produk -->
    <div class="modal fade" id="modalTambahProduk" tabindex="-1" aria-labelledby="modalTambahProdukLabel" aria-hidden="true">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="modalTambahProdukLabel">Tambah Produk</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form method="post" action="add_product.php">
          <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Kode Produk</label>
                    <input type="text" class="form-control" name="kode" placeholder="Contoh: BR001" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Barcode</label>
                    <input type="text" class="form-control" name="barcode" placeholder="Contoh: 1234567890">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Nama Produk</label>
                    <input type="text" class="form-control" name="nama" placeholder="Contoh: Beras Premium" required>
                </div>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-md-3">
                    <label class="form-label">Harga Beli</label>
                    <input type="number" class="form-control" name="harga_beli" placeholder="0" step="0.01" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Harga Jual</label>
                    <input type="number" class="form-control" name="harga_jual" placeholder="0" step="0.01" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Stok</label>
                    <input type="number" class="form-control" name="stok" placeholder="0" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Kategori</label>
                    <select class="form-control" name="kategori_id">
                        <option value="">-- Pilih Kategori --</option>
                        <?php
                        $res = $conn->query("SELECT id, nama_kategori FROM kategori WHERE status = 'aktif' ORDER BY nama_kategori");
                        if ($res) {
                            while ($k = $res->fetch_assoc()) {
                                echo "<option value='" . $k['id'] . "'>" . htmlspecialchars($k['nama_kategori']) . "</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-success">Tambah</button>
          </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Common JS -->
    <script src="../../assets/js/script.js"></script>
    <script>
    function hapusProduk(id) {
        console.log('Hapus produk ID:', id);
        if (confirm('Apakah Anda yakin ingin menghapus produk ini?')) {
            console.log('Redirecting to delete_product.php?id=' + id);
            window.location.href = 'delete_product.php?id=' + id;
        }
    }
    
    function toggleEdit(id) {
        console.log('Toggle edit for ID:', id);
        var displayRow = document.getElementById('row-' + id);
        var editRow = document.getElementById('edit-row-' + id);
        
        if (!editRow) {
            console.error('Edit row not found for id:', id);
            alert('Error: Form edit tidak ditemukan');
            return;
        }
        
        // Toggle visibility
        editRow.classList.toggle('d-none');
        
        // Log status
        var isVisible = !editRow.classList.contains('d-none');
        console.log('Edit form is now ' + (isVisible ? 'visible' : 'hidden'));
    }
    
    // Test saat halaman dimuat
    document.addEventListener('DOMContentLoaded', function() {
        console.log('=== Product Page Loaded ===');
        console.log('Bootstrap loaded:', typeof bootstrap !== 'undefined');
        console.log('Modal element:', document.getElementById('modalTambahProduk') ? 'Found' : 'NOT FOUND');
        
        // Count rows
        var rows = document.querySelectorAll('tbody tr:not(.d-none)');
        console.log('Total product rows:', rows.length / 2); // Dibagi 2 karena ada edit row
        
        // Test buttons
        var editButtons = document.querySelectorAll('.btn-info');
        var deleteButtons = document.querySelectorAll('.btn-danger');
        console.log('Edit buttons:', editButtons.length);
        console.log('Delete buttons:', deleteButtons.length);
    });
    </script>
</body>
</html>