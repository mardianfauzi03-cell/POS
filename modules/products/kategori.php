<?php 
session_start(); 
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once dirname(__DIR__, 2) . '/db.php'; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori - POS Toko Beras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <h2>Kelola Kategori</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>
        
        <!-- Add Category Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5>Tambah Kategori Baru</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_kategori.php">
                    <div class="row">
                        <div class="col-md-4">
                            <input type="text" class="form-control" name="nama_kategori" placeholder="Nama Kategori" required>
                        </div>
                        <div class="col-md-6">
                            <input type="text" class="form-control" name="deskripsi" placeholder="Deskripsi">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="action" value="add" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Categories Table -->
        <div class="card">
            <div class="card-header">
                <h5>Daftar Kategori</h5>
            </div>
            <div class="card-body">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Kategori</th>
                            <th>Deskripsi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "SELECT * FROM kategori ORDER BY id DESC";
                        $result = $conn->query($sql);
                        if ($result) {
                            while ($row = $result->fetch_assoc()) {
                                $statusValue = isset($row['status']) ? strtolower($row['status']) : null;
                                $activeFlag = $statusValue !== null ? ($statusValue === 'aktif') : (isset($row['is_active']) ? (int)$row['is_active'] === 1 : 1);
                                $status = $activeFlag ? 'Aktif' : 'Tidak Aktif';
                                $statusClass = $activeFlag ? 'success' : 'danger';
                                $namaKategori = isset($row['nama_kategori']) ? $row['nama_kategori'] : '';
                                echo "<tr>";
                                echo "<td>" . $row['id'] . "</td>";
                                echo "<td>" . htmlspecialchars($namaKategori) . "</td>";
                                echo "<td>" . htmlspecialchars($row['deskripsi'] ?: '-') . "</td>";
                                echo "<td><span class='badge bg-$statusClass'>$status</span></td>";
                                echo "<td>
                                        <button class='btn btn-sm btn-warning' onclick='editCategory(" . $row['id'] . ", \"" . htmlspecialchars($namaKategori, ENT_QUOTES) . "\", \"" . htmlspecialchars($row['deskripsi'] ?? '', ENT_QUOTES) . "\")'>Edit</button>
                                        <button class='btn btn-sm btn-danger' onclick='deleteCategory(" . $row['id'] . ")'>Hapus</button>
                                      </td>";
                                echo "</tr>";
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_kategori.php">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editId">
                        <div class="mb-3">
                            <label class="form-label">Nama Kategori</label>
                            <input type="text" class="form-control" name="nama_kategori" id="editNama" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <input type="text" class="form-control" name="deskripsi" id="editDeskripsi">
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

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/script.js"></script>
    <script>
        function editCategory(id, nama, deskripsi) {
            document.getElementById('editId').value = id;
            document.getElementById('editNama').value = nama;
            document.getElementById('editDeskripsi').value = deskripsi;
            new bootstrap.Modal(document.getElementById('editModal')).show();
        }

        function deleteCategory(id) {
            if (confirm('Apakah Anda yakin ingin menghapus kategori ini?')) {
                window.location = 'process_kategori.php?action=delete&id=' + id;
            }
        }
    </script>
</body>
</html>