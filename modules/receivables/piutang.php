<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS pelanggan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(50) UNIQUE,
    nama VARCHAR(255) NOT NULL,
    telepon VARCHAR(20),
    surel VARCHAR(255),
    alamat TEXT,
    kota VARCHAR(100),
    kode_pos VARCHAR(10),
    total_pembelian DECIMAL(10,2) DEFAULT 0,
    total_transaksi INT DEFAULT 0,
    tanggal_transaksi_terakhir TIMESTAMP NULL,
    catatan TEXT,
    aktif BOOLEAN DEFAULT TRUE,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_telepon (telepon)
)");

$conn->query("CREATE TABLE IF NOT EXISTS piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_faktur VARCHAR(20) UNIQUE,
    pelanggan_id INT,
    nomor_struk VARCHAR(20),
    total_jumlah DECIMAL(10,2) NOT NULL,
    jumlah_dibayar DECIMAL(10,2) DEFAULT 0,
    sisa_jumlah DECIMAL(10,2) NOT NULL,
    tanggal_jatuh_tempo DATE,
    status ENUM('unpaid', 'partial', 'paid', 'overdue') DEFAULT 'unpaid',
    catatan TEXT,
    dibuat_oleh INT,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(id) ON DELETE SET NULL,
    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
    INDEX idx_nomor_faktur (nomor_faktur),
    INDEX idx_status (status),
    INDEX idx_tanggal_jatuh_tempo (tanggal_jatuh_tempo)
)");

$conn->query("CREATE TABLE IF NOT EXISTS pembayaran_piutang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    piutang_id INT NOT NULL,
    jumlah_pembayaran DECIMAL(10,2) NOT NULL,
    metode_pembayaran ENUM('cash', 'transfer', 'debit', 'credit') DEFAULT 'cash',
    tanggal_pembayaran TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    catatan TEXT,
    dibuat_oleh INT,
    FOREIGN KEY (piutang_id) REFERENCES piutang(id) ON DELETE CASCADE,
    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL
)");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Piutang - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/receivables/piutang.css" rel="stylesheet">
</head>
<body>
    <?php include '../../templates/sidebar.php'; ?>
    
    <div class="main-content">
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2>Kelola Piutang</h2>
            <div class="top-info">
                <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
            </div>
        </nav>

        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type']; ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo $_SESSION['alert']['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

        <!-- Summary Cards -->
        <div class="row mb-4 summary-cards">
            <?php
            $total_piutang = $conn->query("SELECT SUM(sisa_jumlah) as total FROM piutang WHERE status != 'paid'")->fetch_assoc()['total'] ?? 0;
            $jatuh_tempo = $conn->query("SELECT COUNT(*) as total FROM piutang WHERE tanggal_jatuh_tempo < CURDATE() AND status != 'paid'")->fetch_assoc()['total'] ?? 0;
            $total_pelanggan = $conn->query("SELECT COUNT(*) as total FROM pelanggan WHERE aktif = 1")->fetch_assoc()['total'] ?? 0;
            ?>
            <div class="col-md-4">
                <div class="card text-white bg-warning">
                    <div class="card-body">
                        <h5 class="card-title">Total Piutang</h5>
                        <h3>Rp <?php echo number_format($total_piutang, 0, ',', '.'); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-danger">
                    <div class="card-body">
                        <h5 class="card-title">Jatuh Tempo</h5>
                        <h3><?php echo $jatuh_tempo; ?> Piutang</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-info">
                    <div class="card-body">
                        <h5 class="card-title">Total Pelanggan</h5>
                        <h3><?php echo $total_pelanggan; ?> Pelanggan</h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="mb-3">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPiutangModal">
                <i class="fas fa-plus"></i> Tambah Piutang
            </button>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPelangganModal">
                <i class="fas fa-user-plus"></i> Tambah Pelanggan
            </button>
        </div>

        <!-- Piutang Table -->
        <div class="card">
            <div class="card-header">
                <h5>Daftar Piutang</h5>
            </div>
            <div class="card-body">
                <table class="table table-striped piutang-table">
                    <thead>
                        <tr>
                            <th>No. Faktur</th>
                            <th>Pelanggan</th>
                            <th>Total</th>
                            <th>Dibayar</th>
                            <th>Sisa</th>
                            <th>Jatuh Tempo</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "SELECT p.*, pel.nama as nama_pelanggan 
                                FROM piutang p 
                                LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id 
                                ORDER BY p.dibuat_pada DESC";
                        $result = $conn->query($sql);
                        while ($row = $result->fetch_assoc()):
                            $status_class = [
                                'unpaid' => 'danger',
                                'partial' => 'warning',
                                'paid' => 'success',
                                'overdue' => 'dark'
                            ];
                            $status_label = [
                                'unpaid' => 'Belum Dibayar',
                                'partial' => 'Sebagian',
                                'paid' => 'Lunas',
                                'overdue' => 'Lewat Tempo'
                            ];
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['nomor_faktur']); ?></td>
                            <td><?php echo htmlspecialchars($row['nama_pelanggan'] ?? '-'); ?></td>
                            <td>Rp <?php echo number_format($row['total_jumlah'], 0, ',', '.'); ?></td>
                            <td>Rp <?php echo number_format($row['jumlah_dibayar'], 0, ',', '.'); ?></td>
                            <td>Rp <?php echo number_format($row['sisa_jumlah'], 0, ',', '.'); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($row['tanggal_jatuh_tempo'])); ?></td>
                            <td><span class="badge bg-<?php echo $status_class[$row['status']]; ?>"><?php echo $status_label[$row['status']]; ?></span></td>
                            <td>
                                <?php if ($row['status'] != 'paid'): ?>
                                <button class="btn btn-sm btn-success" onclick="bayarPiutang(<?php echo $row['id']; ?>, '<?php echo $row['nomor_faktur']; ?>', <?php echo $row['sisa_jumlah']; ?>)">
                                    <i class="fas fa-money-bill"></i> Bayar
                                </button>
                                <?php endif; ?>
                                <button class="btn btn-sm btn-info" onclick="lihatDetail(<?php echo $row['id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Piutang Modal -->
    <div class="modal fade" id="addPiutangModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Tambah Piutang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_piutang.php">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="mb-3">
                            <label class="form-label">Pelanggan</label>
                            <select class="form-select" name="pelanggan_id" required>
                                <option value="">-- Pilih Pelanggan --</option>
                                <?php
                                $pel_result = $conn->query("SELECT id, nama, telepon FROM pelanggan WHERE aktif = 1 ORDER BY nama");
                                while ($pel = $pel_result->fetch_assoc()):
                                ?>
                                <option value="<?php echo $pel['id']; ?>"><?php echo htmlspecialchars($pel['nama']); ?> - <?php echo htmlspecialchars($pel['telepon'] ?? ''); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">No. Struk (Optional)</label>
                            <input type="text" class="form-control" name="nomor_struk">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Total Jumlah</label>
                            <input type="number" class="form-control" name="total_jumlah" step="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tanggal Jatuh Tempo</label>
                            <input type="date" class="form-control" name="tanggal_jatuh_tempo" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Catatan</label>
                            <textarea class="form-control" name="catatan" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Pelanggan Modal -->
    <div class="modal fade" id="addPelangganModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Tambah Pelanggan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_pelanggan.php">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="mb-3">
                            <label class="form-label">Nama</label>
                            <input type="text" class="form-control" name="nama" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Telepon</label>
                            <input type="text" class="form-control" name="telepon">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="surel">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Alamat</label>
                            <textarea class="form-control" name="alamat" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bayar Piutang Modal -->
    <div class="modal fade" id="bayarPiutangModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Pembayaran Piutang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_pembayaran.php">
                    <div class="modal-body">
                        <input type="hidden" name="piutang_id" id="bayar_piutang_id">
                        <div class="mb-3">
                            <label class="form-label">No. Faktur</label>
                            <input type="text" class="form-control" id="bayar_nomor_faktur" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sisa Piutang</label>
                            <input type="text" class="form-control" id="bayar_sisa_piutang" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Jumlah Pembayaran</label>
                            <input type="number" class="form-control" name="jumlah_pembayaran" id="jumlah_pembayaran" step="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Metode Pembayaran</label>
                            <select class="form-select" name="metode_pembayaran" required>
                                <option value="cash">Cash</option>
                                <option value="transfer">Transfer</option>
                                <option value="debit">Debit</option>
                                <option value="credit">Credit</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Catatan</label>
                            <textarea class="form-control" name="catatan" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Proses Pembayaran</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/receivables/piutang.js"></script>
</body>
</html>
