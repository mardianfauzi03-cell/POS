<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'receivables'
enforceMenuAccess($conn, 'receivables');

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Kelola Piutang - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/receivables/piutang.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-receivables.css?v=<?php echo time(); ?>" rel="stylesheet">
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
        <div class="row g-2 mb-3 summary-cards">
            <?php
            $piuTenantId = (int)getCurrentTenantId();
            $piuStoreId = (int)getCurrentStoreId();
            $total_piutang = $conn->query("SELECT SUM(sisa_jumlah) as total FROM piutang WHERE tenant_id = $piuTenantId AND store_id = $piuStoreId AND status != 'paid'")->fetch_assoc()['total'] ?? 0;
            $jatuh_tempo = $conn->query("SELECT COUNT(*) as total FROM piutang WHERE tenant_id = $piuTenantId AND store_id = $piuStoreId AND tanggal_jatuh_tempo < CURDATE() AND status != 'paid'")->fetch_assoc()['total'] ?? 0;
            $total_pelanggan = $conn->query("SELECT COUNT(*) as total FROM pelanggan WHERE tenant_id = $piuTenantId AND aktif = 1")->fetch_assoc()['total'] ?? 0;
            ?>
            <div class="col-md-4 col-12">
                <div class="card text-white bg-warning mobile-receivables-summary-banner">
                    <div class="card-body py-2 py-md-3">
                        <h6 class="card-title mb-1">Total Piutang Belum Lunas</h6>
                        <h4 class="mb-0 fw-bold">Rp <?php echo number_format($total_piutang, 0, ',', '.'); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-6">
                <div class="card text-white bg-danger mobile-receivables-summary-banner">
                    <div class="card-body py-2 py-md-3">
                        <h6 class="card-title mb-1">Jatuh Tempo</h6>
                        <h4 class="mb-0 fw-bold"><?php echo $jatuh_tempo; ?> Piutang</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-6">
                <div class="card text-white bg-info mobile-receivables-summary-banner">
                    <div class="card-body py-2 py-md-3">
                        <h6 class="card-title mb-1">Total Pelanggan</h6>
                        <h4 class="mb-0 fw-bold"><?php echo $total_pelanggan; ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#addPiutangModal">
                <i class="fas fa-plus me-1"></i> Tambah Piutang
            </button>
            <button class="btn btn-success fw-bold" data-bs-toggle="modal" data-bs-target="#addPelangganModal">
                <i class="fas fa-user-plus me-1"></i> Tambah Pelanggan
            </button>
            <button class="btn btn-outline-primary fw-bold" id="btnExportPiutang" onclick="exportDataPiutang()">
                <i class="fas fa-file-excel me-1 text-success"></i> Export XLS
            </button>
            <button class="btn btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#importPiutangModal">
                <i class="fas fa-file-import me-1"></i> Import XLS
            </button>
        </div>

        <!-- Filter & Search Toolbar -->
        <div class="card mb-3 border-0 shadow-sm" style="border-radius: 10px;">
            <div class="card-body p-3">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="text" id="searchPiutang" class="form-control border-start-0" placeholder="Cari No. Faktur, Pelanggan, No. Struk, Catatan..." oninput="filterPiutangTable()">
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <select id="filterStatusPiutang" class="form-select" onchange="filterPiutangTable()">
                            <option value="">-- Semua Status --</option>
                            <option value="unpaid">Belum Dibayar</option>
                            <option value="partial">Sebagian</option>
                            <option value="paid">Lunas</option>
                            <option value="overdue">Lewat Tempo</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-6">
                        <select id="filterJatuhTempoPiutang" class="form-select" onchange="filterPiutangTable()">
                            <option value="">-- Semua Waktu --</option>
                            <option value="today">Hari Ini</option>
                            <option value="week">Minggu Ini</option>
                            <option value="month">Bulan Ini</option>
                            <option value="overdue">Sudah Lewat</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select id="sortPiutang" class="form-select" onchange="sortPiutangTable()">
                            <option value="terbaru">Sortir: Faktur Terbaru</option>
                            <option value="terlama">Sortir: Faktur Terlama</option>
                            <option value="tempo_asc">Sortir: Jatuh Tempo Terdekat</option>
                            <option value="tempo_desc">Sortir: Jatuh Tempo Terjauh</option>
                            <option value="sisa_desc">Sortir: Sisa Piutang Terbesar</option>
                            <option value="sisa_asc">Sortir: Sisa Piutang Terkecil</option>
                            <option value="pelanggan_asc">Sortir: Nama Pelanggan (A - Z)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Piutang Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Daftar Piutang</h5>
                <span class="badge bg-primary" id="totalPiutangBadge">Memuat...</span>
            </div>
            <div class="card-body">
                <?php
                $sql = "SELECT p.*, pel.nama as nama_pelanggan 
                        FROM piutang p 
                        LEFT JOIN pelanggan pel ON p.pelanggan_id = pel.id AND pel.tenant_id = p.tenant_id
                        WHERE p.tenant_id = $piuTenantId AND p.store_id = $piuStoreId
                        ORDER BY p.dibuat_pada DESC";
                $result = $conn->query($sql);
                $piutangRows = [];
                if ($result) {
                    while ($r = $result->fetch_assoc()) {
                        $piutangRows[] = $r;
                    }
                }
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
                $pill_tone = [
                    'unpaid' => 'status-danger',
                    'partial' => 'status-warning',
                    'paid' => 'status-success',
                    'overdue' => 'status-muted'
                ];
                $avatar_tone = [
                    'unpaid' => 'tone-danger',
                    'partial' => 'tone-warning',
                    'paid' => 'tone-success',
                    'overdue' => 'tone-dark'
                ];
                $todayStrLocal = date('Y-m-d');
                ?>

                <!-- Mobile Card List (Compact Style Like Level Pelanggan) -->
                <div class="mobile-only-view">
                    <div class="mobile-crud-list" id="mobilePiutangList">
                        <?php foreach ($piutangRows as $row):
                            $st = $row['status'] ?? 'unpaid';
                            $stLabel = $status_label[$st] ?? $st;
                            $pTone = $pill_tone[$st] ?? 'status-muted';
                            $aTone = $avatar_tone[$st] ?? 'tone-danger';
                            $namaPelanggan = trim((string)($row['nama_pelanggan'] ?? '')) ?: 'Pelanggan Umum';
                            $initial = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $namaPelanggan), 0, 2) ?: 'PT');
                            $piutangPayload = [
                                'id' => (int)$row['id'],
                                'nomor_faktur' => (string)$row['nomor_faktur'],
                                'nomor_struk' => (string)($row['nomor_struk'] ?? ''),
                                'nama_pelanggan' => $namaPelanggan,
                                'total_jumlah' => (float)$row['total_jumlah'],
                                'jumlah_dibayar' => (float)$row['jumlah_dibayar'],
                                'sisa_jumlah' => (float)$row['sisa_jumlah'],
                                'tanggal_jatuh_tempo' => !empty($row['tanggal_jatuh_tempo']) ? date('d/m/Y', strtotime($row['tanggal_jatuh_tempo'])) : '-',
                                'status' => $st,
                                'status_label' => $stLabel,
                                'catatan' => (string)($row['catatan'] ?? '')
                            ];
                            $piutangJson = htmlspecialchars(json_encode($piutangPayload, JSON_UNESCAPED_UNICODE) ?: '{}', ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="mobile-crud-item"
                            data-faktur="<?php echo htmlspecialchars(strtolower($row['nomor_faktur'])); ?>"
                            data-pelanggan="<?php echo htmlspecialchars(strtolower($row['nama_pelanggan'] ?? '')); ?>"
                            data-struk="<?php echo htmlspecialchars(strtolower($row['nomor_struk'] ?? '')); ?>"
                            data-catatan="<?php echo htmlspecialchars(strtolower($row['catatan'] ?? '')); ?>"
                            data-total="<?php echo floatval($row['total_jumlah']); ?>"
                            data-dibayar="<?php echo floatval($row['jumlah_dibayar']); ?>"
                            data-sisa="<?php echo floatval($row['sisa_jumlah']); ?>"
                            data-tempo="<?php echo htmlspecialchars($row['tanggal_jatuh_tempo'] ?? ''); ?>"
                            data-status="<?php echo htmlspecialchars($st); ?>"
                            data-id="<?php echo (int)$row['id']; ?>"
                            data-piutang='<?php echo $piutangJson; ?>'
                            onclick="openPiutangMobileSheet(this)">
                            <div class="crud-avatar <?php echo $aTone; ?>"><?php echo htmlspecialchars($initial); ?></div>
                            <div class="crud-info">
                                <div class="crud-title"><?php echo htmlspecialchars($namaPelanggan); ?></div>
                                <div class="crud-badges">
                                    <span class="crud-pill-tag <?php echo $pTone; ?>"><?php echo htmlspecialchars($stLabel); ?></span>
                                </div>
                            </div>
                            <div class="crud-meta-right">
                                <div class="crud-metric-top <?php echo $st === 'paid' ? 'text-success' : 'text-danger'; ?>">
                                    Rp <?php echo number_format($row['sisa_jumlah'], 0, ',', '.'); ?>
                                </div>
                                <div class="crud-metric-bottom"><i class="fas fa-chevron-right"></i></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="mobilePiutangEmpty" class="mobile-crud-empty" style="display: <?php echo empty($piutangRows) ? 'block' : 'none'; ?>;">
                        <i class="fas fa-file-invoice-dollar"></i>
                        Tidak ada data piutang yang cocok.
                    </div>
                </div>

                <div class="desktop-table-hide-mobile">
                <div class="table-scroll-container mobile-untrap-scroll">
                <table class="table table-striped piutang-table" id="piutangTable">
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
                    <tbody id="piutangTableBody">
                        <?php foreach ($piutangRows as $row): ?>
                        <tr
                            data-faktur="<?php echo htmlspecialchars(strtolower($row['nomor_faktur'])); ?>"
                            data-pelanggan="<?php echo htmlspecialchars(strtolower($row['nama_pelanggan'] ?? '')); ?>"
                            data-struk="<?php echo htmlspecialchars(strtolower($row['nomor_struk'] ?? '')); ?>"
                            data-catatan="<?php echo htmlspecialchars(strtolower($row['catatan'] ?? '')); ?>"
                            data-total="<?php echo floatval($row['total_jumlah']); ?>"
                            data-dibayar="<?php echo floatval($row['jumlah_dibayar']); ?>"
                            data-sisa="<?php echo floatval($row['sisa_jumlah']); ?>"
                            data-tempo="<?php echo $row['tanggal_jatuh_tempo']; ?>"
                            data-status="<?php echo $row['status']; ?>"
                            data-id="<?php echo $row['id']; ?>"
                        >
                            <td data-label="No. Faktur"><strong><?php echo htmlspecialchars($row['nomor_faktur']); ?></strong></td>
                            <td data-label="Pelanggan"><?php echo htmlspecialchars($row['nama_pelanggan'] ?? '-'); ?></td>
                            <td data-label="Total">Rp <?php echo number_format($row['total_jumlah'], 0, ',', '.'); ?></td>
                            <td data-label="Dibayar">Rp <?php echo number_format($row['jumlah_dibayar'], 0, ',', '.'); ?></td>
                            <td data-label="Sisa" style="font-weight: 700; color: #dc2626;">Rp <?php echo number_format($row['sisa_jumlah'], 0, ',', '.'); ?></td>
                            <td data-label="Jatuh Tempo"><?php echo date('d/m/Y', strtotime($row['tanggal_jatuh_tempo'])); ?></td>
                            <td data-label="Status"><span class="badge bg-<?php echo $status_class[$row['status']]; ?>"><?php echo $status_label[$row['status']]; ?></span></td>
                            <td data-label="Aksi">
                                <div class="d-flex gap-1 w-100 justify-content-end">
                                    <?php if ($row['status'] != 'paid'): ?>
                                    <button class="btn btn-sm btn-success" onclick="bayarPiutang(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['nomor_faktur'], ENT_QUOTES); ?>', <?php echo $row['sisa_jumlah']; ?>)">
                                        <i class="fas fa-money-bill"></i> Bayar
                                    </button>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-info" onclick="lihatDetail(<?php echo $row['id']; ?>)">
                                        <i class="fas fa-eye"></i> Detail
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                </div>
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
                                $pel_result = $conn->query("SELECT id, nama, telepon FROM pelanggan WHERE tenant_id = $piuTenantId AND aktif = 1 ORDER BY nama");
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
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" name="total_jumlah" required>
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
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Tambah Pelanggan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_pelanggan.php">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">

                        <!-- Banner Akses Kontak HP -->
                        <div class="card border-0 mb-3" style="background: linear-gradient(135deg, rgba(37, 211, 102, 0.12) 0%, rgba(18, 140, 126, 0.12) 100%); border-radius: 12px; border: 1.5px dashed #25D366 !important;">
                            <div class="card-body p-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <div style="width: 38px; height: 38px; border-radius: 8px; background: #25D366; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px; flex-shrink: 0; box-shadow: 0 2px 6px rgba(37, 211, 102, 0.3);">
                                        <i class="fas fa-address-book"></i>
                                    </div>
                                    <div>
                                        <strong style="font-size: 13.5px; color: #1e293b;">Akses Kontak Smartphone</strong>
                                        <div class="text-muted" style="font-size: 11.5px;">Otomatis isi Nama & Nomor Telepon langsung dari kontak HP</div>
                                    </div>
                                </div>
                                <div class="d-flex gap-1 flex-wrap">
                                    <button type="button" class="btn btn-sm btn-success fw-bold px-3 py-2" id="btnAddFormContactPicker" onclick="pickContactForAddForm()">
                                        <i class="fas fa-mobile-alt me-1"></i> Buka Kontak HP
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-success" onclick="quickPasteContactForAddForm()" title="Tempel kontak dari Clipboard / WhatsApp">
                                        <i class="fas fa-paste me-1"></i> Tempel
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('addFormVcfInput').click()" title="Pilih File Kontak .vcf dari HP">
                                        <i class="fas fa-file-import me-1"></i> .vcf
                                    </button>
                                    <input type="file" id="addFormVcfInput" accept=".vcf,text/vcard,text/x-vcard" style="display:none;" onchange="handleSingleVcfForAddForm(event)">
                                </div>
                            </div>
                        </div>

                        <!-- Notifikasi Feedback Kontak -->
                        <div id="addFormContactAlert" class="alert alert-success py-2 px-3 mb-3" style="display:none; font-size: 13px;"></div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Pelanggan <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="text" class="form-control" name="nama" id="add_nama" placeholder="Masukkan nama pelanggan" required>
                                    <button type="button" class="btn btn-outline-success" onclick="pickContactForAddForm()" title="Ambil Nama & Nomor dari Kontak HP">
                                        <i class="fas fa-address-book me-1"></i> Kontak
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nomor Telepon / WhatsApp</label>
                                <div class="input-group">
                                    <span class="input-group-text" style="background-color: #e8f5e9; color: #25D366;"><i class="fab fa-whatsapp"></i></span>
                                    <input type="text" class="form-control" name="telepon" id="add_telepon" placeholder="Contoh: 08123456789">
                                    <button type="button" class="btn btn-outline-success" onclick="pickContactForAddForm()" title="Ambil Nomor dari Kontak HP">
                                        <i class="fas fa-address-book me-1"></i> Kontak
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="surel" id="add_surel">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kota</label>
                                <input type="text" class="form-control" name="kota" id="add_kota">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Alamat</label>
                                <textarea class="form-control" name="alamat" id="add_alamat" rows="3"></textarea>
                            </div>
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
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" name="jumlah_pembayaran" id="jumlah_pembayaran" required>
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

    <!-- Import Piutang Excel Modal -->
    <div class="modal fade" id="importPiutangModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i> Import Data Piutang (.xlsx / .csv)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 mb-3 rounded-3 border" style="background-color: #f0fdf4; border-color: #bbf7d0 !important;">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <strong class="text-success"><i class="fas fa-info-circle me-1"></i> Format Template Excel</strong>
                                <div class="small text-muted">Unduh template Excel resmi untuk import piutang pelanggan.</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="downloadTemplateImportPiutang()">
                                <i class="fas fa-download me-1"></i> Unduh Template Excel
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Pilih File Excel (.xlsx, .xls, .csv)</label>
                        <input type="file" id="importPiutangFile" class="form-control" accept=".xlsx, .xls, .csv" onchange="handlePiutangFileSelect(event)">
                        <div class="form-text">Kolom template: No. Faktur (opsional), Nama Pelanggan, No. Struk, Total Piutang, Sudah Dibayar, Jatuh Tempo (YYYY-MM-DD), Catatan.</div>
                    </div>

                    <!-- Preview Container -->
                    <div id="importPiutangPreviewContainer" style="display: none;">
                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-eye me-1"></i> Pratinjau Data (<span id="importPiutangRowCount">0</span> Baris Terdeteksi):</h6>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-bordered table-sm small" id="importPiutangPreviewTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>No</th>
                                        <th>No. Faktur</th>
                                        <th>Pelanggan</th>
                                        <th>Total Piutang</th>
                                        <th>Dibayar</th>
                                        <th>Sisa</th>
                                        <th>Jatuh Tempo</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success fw-bold" id="btnExecuteImportPiutang" onclick="executeImportPiutang()" disabled>
                        <i class="fas fa-upload me-1"></i> Proses Import Data
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include '../../templates/mobile_crud_detail_modal.php'; ?>
    <!-- SheetJS Excel Library -->
    <script src="../../assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/receivables/pelanggan.js"></script>
    <script src="../../assets/js/modules/receivables/piutang.js?v=<?php echo time(); ?>"></script>
</body>
</html>
