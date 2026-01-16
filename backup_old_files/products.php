<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: login.php"); 
    exit; 
} 
if ($_SESSION['role'] !== 'admin') { 
    header("Location: index.php"); 
    exit; 
} 
include 'db.php'; 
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
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include 'templates/sidebar.php'; ?>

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
                    <a href="seed_product.php" class="btn btn-outline-secondary">
                        <i class="fa fa-seedling"></i> Tambah Sample
                    </a>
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
            echo "<div class='mb-2'><span class='badge bg-info'>Jumlah Produk: $count</span></div>";
            ?>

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
                                $res = $conn->query("SELECT id, COALESCE(nama_kategori, nama) AS nama_kategori FROM kategori ORDER BY nama_kategori");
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

            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Kode</th>
                            <th>Barcode</th>
                            <th>Nama</th>
                            <th>Harga Beli (Rp)</th>
                            <th>Harga Jual (Rp)</th>
                            <th>Stok</th>
                            <th>Aksi</th>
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
                                echo "<tr id='row-$id'>";
                                echo "<td>" . htmlspecialchars($row["kode"]) . "</td>";
                                echo "<td>" . htmlspecialchars($row["kode_bar"] ?? '-') . "</td>";
                                echo "<td>" . htmlspecialchars($row["nama"]) . "</td>";
                                echo "<td>Rp " . number_format($row["harga_beli"], 0, ',', '.') . "</td>";
                                echo "<td>Rp " . number_format($row["harga_jual"], 0, ',', '.') . "</td>";
                                echo "<td>" . $row["stok"] . "</td>";
                                echo "<td>";
                                echo "<button type='button' class='btn btn-info btn-sm me-1' onclick='toggleEdit($id)'>Edit</button>";
                                echo "<a href='javascript:void(0)' onclick='hapusProduk(" . $row["id"] . ")' class='btn btn-danger btn-sm'>Hapus</a>";
                                echo "</td>";
                                echo "</tr>";

                                echo "<tr id='edit-row-$id' class='d-none'>";
                                echo "<td colspan='7'>";
                                echo "<form method='post' action='update_product_inline.php' class='row g-2'>";
                                echo "<input type='hidden' name='id' value='".$id."'>";
                                echo "<div class='col-md-2'><input type='text' class='form-control' name='kode' value='".htmlspecialchars($row['kode'])."' required></div>";
                                echo "<div class='col-md-2'><input type='text' class='form-control' name='kode_bar' value='".htmlspecialchars($row['kode_bar'] ?? '')."'></div>";
                                echo "<div class='col-md-3'><input type='text' class='form-control' name='nama' value='".htmlspecialchars($row['nama'])."' required></div>";
                                echo "<div class='col-md-2'><input type='number' step='0.01' class='form-control' name='harga_beli' value='".$row['harga_beli']."' required></div>";
                                echo "<div class='col-md-2'><input type='number' step='0.01' class='form-control' name='harga_jual' value='".$row['harga_jual']."' required></div>";
                                echo "<div class='col-md-1'><input type='number' class='form-control' name='stok' value='".$row['stok']."' required></div>";
                                echo "<div class='col-12 mt-2'>";
                                echo "<button type='submit' class='btn btn-success btn-sm me-2'>Simpan</button>";
                                echo "<button type='button' class='btn btn-secondary btn-sm' onclick='toggleEdit($id)'>Batal</button>";
                                echo "</div>";
                                echo "</form>";
                                echo "</td>";
                                echo "</tr>";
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

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Common JS -->
    <script src="assets/js/script.js"></script>
    <script>
    function hapusProduk(id) {
        if (confirm('Apakah Anda yakin ingin menghapus produk ini?')) {
            window.location.href = 'delete_product.php?id=' + id;
        }
    }
    function toggleEdit(id) {
        var editRow = document.getElementById('edit-row-' + id);
        if (!editRow) return;
        editRow.classList.toggle('d-none');
    }
    // Fallback to open modal programmatically if needed
    document.addEventListener('DOMContentLoaded', function() {
        var btn = document.querySelector('[data-bs-target="#modalTambahProduk"]');
        var modalEl = document.getElementById('modalTambahProduk');
        if (btn && modalEl && window.bootstrap) {
            btn.addEventListener('click', function(e) {
                try {
                    var m = new bootstrap.Modal(modalEl);
                    m.show();
                } catch (err) { /* ignore */ }
            });
        }
    });
    </script>
</body>
</html>