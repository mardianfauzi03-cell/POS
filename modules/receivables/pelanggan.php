<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/helpers/point_helper.php';

// Enforce menu access - izinkan jika memiliki akses ke menu 'customers'
enforceMenuAccess($conn, 'customers');
ensurePointSchema($conn);

// Query level pelanggan aktif
$customerLevelsList = [];
$resLevels = $conn->query("SELECT id, kode, nama, is_default_baru FROM level_pelanggan WHERE is_active = 1 ORDER BY urutan ASC, nama ASC");
if ($resLevels) {
    while ($lvlRow = $resLevels->fetch_assoc()) {
        $customerLevelsList[] = $lvlRow;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pelanggan - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="../../assets/css/modules/receivables/pelanggan.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body>
    <?php include '../../templates/sidebar.php'; ?>
    
    <div class="main-content">
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2>Kelola Pelanggan</h2>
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

        <div class="mb-3 d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button class="btn btn-success fw-bold" data-bs-toggle="modal" data-bs-target="#addPelangganModal">
                    <i class="fas fa-user-plus me-1"></i> Tambah Pelanggan
                </button>
                <button class="btn btn-outline-primary fw-bold" id="btnExportPelanggan" onclick="exportDataPelanggan()">
                    <i class="fas fa-file-excel me-1 text-success"></i> Export XLS
                </button>
                <button class="btn btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#importPelangganModal">
                    <i class="fas fa-file-import me-1"></i> Import XLS
                </button>
                <button class="btn btn-outline-secondary fw-bold" onclick="handleDirectContactSync()" title="Akses langsung kontak buku telepon HP Anda">
                    <i class="fas fa-mobile-alt me-1"></i> <i class="fas fa-address-book me-1"></i> Ambil dari Kontak HP
                </button>
            </div>
            <div class="d-flex gap-2">
                <a href="../customer_levels/customer_levels.php" class="btn btn-outline-primary fw-bold" title="Pengaturan Level Pelanggan">
                    <i class="fas fa-users-cog me-1"></i> Level Pelanggan
                </a>
                <a href="../settings/settings.php?tab=poin" class="btn btn-outline-warning fw-bold text-dark" title="Pengaturan Mekanisme Poin Pelanggan">
                    <i class="fas fa-coins text-warning me-1"></i> Setting Poin
                </a>
            </div>
        </div>

        <!-- Filter & Search Toolbar -->
        <div class="card mb-3 border-0 shadow-sm" style="border-radius: 10px;">
            <div class="card-body p-3">
                <div class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="text" id="searchPelanggan" class="form-control border-start-0" placeholder="Cari nama, telepon, email, kota, kode..." oninput="filterPelangganTable()">
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <select id="filterLevelPelanggan" class="form-select" onchange="filterPelangganTable()">
                            <option value="">-- Semua Level --</option>
                            <?php foreach ($customerLevelsList as $lvl): ?>
                                <option value="<?php echo $lvl['id']; ?>" <?php echo (isset($_GET['level_id']) && (int)$_GET['level_id'] === (int)$lvl['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lvl['nama']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 col-6">
                        <select id="filterStatusPelanggan" class="form-select" onchange="filterPelangganTable()">
                            <option value="">-- Semua Status --</option>
                            <option value="aktif">Status: Aktif</option>
                            <option value="nonaktif">Status: Nonaktif</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-6">
                        <select id="filterPoinPelanggan" class="form-select" onchange="filterPelangganTable()">
                            <option value="">-- Semua Poin --</option>
                            <option value="has_points">Punya Poin (> 0)</option>
                            <option value="no_points">Poin Nol (0)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select id="sortPelanggan" class="form-select" onchange="sortPelangganTable()">
                            <option value="nama_asc">Sortir: Nama (A - Z)</option>
                            <option value="nama_desc">Sortir: Nama (Z - A)</option>
                            <option value="poin_desc">Sortir: Poin Tertinggi</option>
                            <option value="poin_asc">Sortir: Poin Terendah</option>
                            <option value="belanja_desc">Sortir: Total Belanja Tertinggi</option>
                            <option value="belanja_asc">Sortir: Total Belanja Terendah</option>
                            <option value="terbaru">Sortir: Terdaftar Terbaru</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Daftar Pelanggan</h5>
                <span class="badge bg-primary" id="totalPelangganBadge">Memuat...</span>
            </div>
            <div class="card-body">
                <?php
                $query = "SELECT p.*, 
                          COALESCE(lp.nama, 'Eceran') as nama_level,
                          COALESCE(lp.kode, 'ECERAN') as kode_level,
                          COALESCE(SUM(pj.total), 0) as total_pembelian_real
                          FROM pelanggan p
                          LEFT JOIN level_pelanggan lp ON p.level_id = lp.id
                          LEFT JOIN penjualan pj ON LOWER(TRIM(pj.nama_pelanggan)) = LOWER(TRIM(p.nama))
                          GROUP BY p.id
                          ORDER BY p.nama";
                $result = $conn->query($query);
                $pelangganRows = [];
                if ($result) {
                    while ($r = $result->fetch_assoc()) {
                        $pelangganRows[] = $r;
                    }
                }
                ?>

                <!-- Mobile Card List View -->
                <div class="mobile-only-view">
                    <div class="mobile-crud-list" id="mobilePelangganList">
                        <?php foreach ($pelangganRows as $row):
                            $total_pembelian = floatval($row['total_pembelian_real'] ?? 0);
                            $poin_val = intval($row['poin'] ?? 0);
                            $isAktif = !empty($row['aktif']);
                            $payloadJson = htmlspecialchars(json_encode($row) ?: '{}', ENT_QUOTES, 'UTF-8');
                        ?>
                        <article class="mobile-crud-item"
                            data-nama="<?php echo htmlspecialchars(strtolower($row['nama'] ?? '')); ?>"
                            data-telepon="<?php echo htmlspecialchars($row['telepon'] ?? ''); ?>"
                            data-email="<?php echo htmlspecialchars(strtolower($row['surel'] ?? '')); ?>"
                            data-kota="<?php echo htmlspecialchars(strtolower($row['kota'] ?? '')); ?>"
                            data-kode="<?php echo htmlspecialchars(strtolower($row['kode'] ?? '')); ?>"
                            data-status="<?php echo $isAktif ? 'aktif' : 'nonaktif'; ?>"
                            data-level="<?php echo (int)($row['level_id'] ?? 0); ?>"
                            data-poin="<?php echo $poin_val; ?>"
                            data-belanja="<?php echo $total_pembelian; ?>"
                            data-id="<?php echo (int)$row['id']; ?>">
                            <div class="mobile-crud-card-top">
                                <div class="mobile-crud-card-main">
                                    <div class="mobile-crud-card-title"><?php echo htmlspecialchars($row['nama'] ?? ''); ?></div>
                                    <div class="mobile-crud-card-subtitle">
                                        <span><?php echo htmlspecialchars($row['kode'] ?? '-'); ?></span>
                                        <span>•</span>
                                        <span class="text-primary fw-semibold"><?php echo htmlspecialchars($row['nama_level']); ?></span>
                                    </div>
                                </div>
                                <span class="badge bg-<?php echo $isAktif ? 'success' : 'secondary'; ?>">
                                    <?php echo $isAktif ? 'Aktif' : 'Nonaktif'; ?>
                                </span>
                            </div>

                            <div class="mobile-crud-card-meta">
                                <span><i class="fas fa-phone-alt me-1 text-muted"></i><?php echo htmlspecialchars($row['telepon'] ?: '-'); ?></span>
                                <?php if (!empty($row['kota'])): ?>
                                    <span><i class="fas fa-map-marker-alt me-1 text-muted"></i><?php echo htmlspecialchars($row['kota']); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="mobile-crud-metric-row">
                                <div>
                                    <div class="mobile-crud-metric-label">Total Belanja</div>
                                    <div class="mobile-crud-metric-value text-primary">Rp <?php echo number_format($total_pembelian, 0, ',', '.'); ?></div>
                                </div>
                                <div class="text-end">
                                    <div class="mobile-crud-metric-label">Poin Reward</div>
                                    <span class="badge bg-warning text-dark fw-bold px-2 py-1">
                                        <i class="fas fa-coins me-1"></i><?php echo number_format($poin_val, 0, ',', '.'); ?> Poin
                                    </span>
                                </div>
                            </div>

                            <div class="mobile-crud-actions">
                                <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="openPelangganMobileSheet(<?php echo $payloadJson; ?>)">
                                    <i class="fas fa-eye me-1"></i>Detail
                                </button>
                                <button type="button" class="btn btn-primary btn-sm flex-fill" onclick="editPelanggan(<?php echo $payloadJson; ?>)">
                                    <i class="fas fa-edit me-1"></i>Edit
                                </button>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                    <div id="mobilePelangganEmpty" class="mobile-crud-empty" style="display: <?php echo empty($pelangganRows) ? 'block' : 'none'; ?>;">
                        <i class="fas fa-users"></i>
                        Tidak ada pelanggan yang cocok dengan filter.
                    </div>
                </div>

                <div class="desktop-table-hide-mobile">
                <div class="table-scroll-container mobile-untrap-scroll">
                <table class="table table-striped pelanggan-table" id="pelangganTable">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama</th>
                            <th>Level</th>
                            <th>Telepon</th>
                            <th>Email</th>
                            <th>Kota</th>
                            <th>Total Pembelian</th>
                            <th>Poin</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="pelangganTableBody">
                        <?php foreach ($pelangganRows as $row):
                            $total_pembelian = $row['total_pembelian_real'];
                            $poin_val = intval($row['poin'] ?? 0);
                        ?>
                        <tr 
                            data-nama="<?php echo htmlspecialchars(strtolower($row['nama'] ?? '')); ?>"
                            data-telepon="<?php echo htmlspecialchars($row['telepon'] ?? ''); ?>"
                            data-email="<?php echo htmlspecialchars(strtolower($row['surel'] ?? '')); ?>"
                            data-kota="<?php echo htmlspecialchars(strtolower($row['kota'] ?? '')); ?>"
                            data-kode="<?php echo htmlspecialchars(strtolower($row['kode'] ?? '')); ?>"
                            data-status="<?php echo $row['aktif'] ? 'aktif' : 'nonaktif'; ?>"
                            data-level="<?php echo (int)($row['level_id'] ?? 0); ?>"
                            data-poin="<?php echo $poin_val; ?>"
                            data-belanja="<?php echo floatval($total_pembelian); ?>"
                            data-id="<?php echo $row['id']; ?>"
                        >
                            <td data-label="Kode"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($row['kode'] ?? '-'); ?></span></td>
                            <td data-label="Nama Pelanggan"><strong><?php echo htmlspecialchars($row['nama'] ?? ''); ?></strong></td>
                            <td data-label="Level"><span class="badge bg-light text-primary border" style="font-size: 12px;"><i class="fas fa-layer-group me-1"></i> <?php echo htmlspecialchars($row['nama_level']); ?></span></td>
                            <td data-label="Telepon"><?php echo htmlspecialchars($row['telepon'] ?? '-'); ?></td>
                            <td data-label="Email"><?php echo htmlspecialchars($row['surel'] ?? '-'); ?></td>
                            <td data-label="Kota"><?php echo htmlspecialchars($row['kota'] ?? '-'); ?></td>
                            <td data-label="Total Pembelian" style="font-weight: 700; color: #4f46e5;">Rp <?php echo number_format($total_pembelian, 0, ',', '.'); ?></td>
                            <td data-label="Poin">
                                <span class="badge bg-warning text-dark fw-bold px-2 py-1" style="font-size: 12.5px;">
                                    <i class="fas fa-coins me-1 text-dark"></i> <?php echo number_format($poin_val, 0, ',', '.'); ?> Poin
                                </span>
                            </td>
                            <td data-label="Status">
                                <span class="badge bg-<?php echo $row['aktif'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $row['aktif'] ? 'Aktif' : 'Nonaktif'; ?>
                                </span>
                            </td>
                            <td data-label="Aksi">
                                <button class="btn btn-sm btn-primary" onclick="editPelanggan(<?php echo htmlspecialchars(json_encode($row) ?: '{}'); ?>)">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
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

    <!-- Add Pelanggan Modal -->
    <div class="modal fade mobile-management-modal" id="addPelangganModal" tabindex="-1">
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
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Level Pelanggan <span class="text-danger">*</span></label>
                                <select class="form-select" name="level_id" id="add_level_id" required>
                                    <?php foreach ($customerLevelsList as $lvl): ?>
                                        <option value="<?php echo $lvl['id']; ?>" <?php echo $lvl['is_default_baru'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($lvl['nama']); ?> <?php echo $lvl['is_default_baru'] ? '(Default)' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><i class="fas fa-coins text-warning me-1"></i> Saldo Poin Awal</label>
                                <input type="number" min="0" class="form-control" name="poin" id="add_poin" value="0">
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

    <!-- Sync / Import Kontak HP Modal -->
    <div class="modal fade" id="syncKontakModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius: 14px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
                <div class="modal-header bg-success text-white" style="border-radius: 14px 14px 0 0;">
                    <h5 class="modal-title font-weight-bold">
                        <i class="fas fa-mobile-alt me-2"></i> Singkronkan Kontak dari HP
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <!-- Option 1: Native Mobile Contact Picker -->
                        <div class="col-md-6">
                            <div class="card h-100 border-2 border-success bg-light text-center p-3" style="border-radius: 10px;">
                                <i class="fas fa-address-book text-success fa-3x mb-2"></i>
                                <h6 class="fw-bold text-success mb-1">Pilih dari Buku Kontak HP</h6>
                                <p class="text-muted small mb-3" style="font-size: 12px;">Buka daftar kontak langsung dari smartphone Anda dan pilih beberapa kontak sekaligus.</p>
                                <button type="button" class="btn btn-success fw-bold mt-auto py-2" id="btnNativeContactPicker" onclick="pickContactsFromPhone()">
                                    <i class="fas fa-user-check me-1"></i> Buka Kontak HP
                                </button>
                                <div id="nativePickerNotice" class="text-muted mt-2" style="font-size: 11px;">
                                    <i class="fas fa-info-circle me-1"></i> Fitur langsung aktif di browser Android Chrome.
                                </div>
                            </div>
                        </div>

                        <!-- Option 2: File Import .vcf / vCard -->
                        <div class="col-md-6">
                            <div class="card h-100 border-2 border-primary bg-light text-center p-3" style="border-radius: 10px;">
                                <i class="fas fa-file-import text-primary fa-3x mb-2"></i>
                                <h6 class="fw-bold text-primary mb-1">Import File Kontak (.vcf / vCard)</h6>
                                <p class="text-muted small mb-2" style="font-size: 12px;">Buka aplikasi Kontak HP > Pengaturan / Bagikan > Ekspor ke file <b>.vcf</b>, lalu upload di sini.</p>
                                <div class="mt-auto">
                                    <input type="file" id="vcfFileInput" class="form-control form-control-sm" accept=".vcf,text/vcard" onchange="handleVcfFileUpload(event)">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Option 3: Quick Paste Contacts -->
                    <div class="card border-0 mb-3" style="background-color: #f8fafc; border-radius: 10px; border: 1px solid #e2e8f0;">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold text-dark" style="font-size: 13px;">
                                    <i class="fas fa-paste text-warning me-1"></i> Tempel Kontak dari WhatsApp / Chat Teks
                                </span>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 12px;" onclick="togglePasteContactsArea()">
                                    <span id="pasteToggleLabel">Buka Tempel Teks</span> <i class="fas fa-chevron-down ms-1" id="pasteToggleIcon"></i>
                                </button>
                            </div>
                            <div id="pasteContactsArea" style="display: none;" class="mt-2">
                                <textarea id="pasteContactsTextarea" class="form-control form-control-sm mb-2" rows="3" placeholder="Tempel teks di sini, contoh:
Budi Santoso 081234567890
Agus Beras +62 857-1122-3344
Siti 081987654321"></textarea>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.getElementById('pasteContactsTextarea').value=''">Bersihkan</button>
                                    <button type="button" class="btn btn-sm btn-success fw-bold" onclick="parsePastedContactsInModal()">
                                        <i class="fas fa-check me-1"></i> Ekstrak & Masukkan ke Daftar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selected Contacts Preview Area -->
                    <div id="contactsPreviewSection" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                            <div class="fw-bold text-dark">
                                <i class="fas fa-users text-primary me-1"></i> Kontak Terdeteksi: <span id="contactCountBadge" class="badge bg-primary">0</span>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleSelectAllContacts(true)">Pilih Semua</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleSelectAllContacts(false)">Hapus Semua</button>
                            </div>
                        </div>
                        <div class="table-responsive" style="max-height: 260px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 8px;">
                            <table class="table table-sm table-striped table-hover mb-0" id="previewContactsTable">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th style="width: 40px; text-align: center;">
                                            <input type="checkbox" id="chkSelectAllContacts" checked onchange="toggleSelectAllContacts(this.checked)">
                                        </th>
                                        <th>Nama Kontak</th>
                                        <th>No. Telepon / WhatsApp</th>
                                    </tr>
                                </thead>
                                <tbody id="contactsPreviewBody">
                                    <!-- Dynamic rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div id="syncResultAlert" class="alert py-2 px-3 mt-3 mb-0" style="display: none; font-size: 13px;"></div>
                </div>
                <div class="modal-footer justify-content-between bg-light" style="border-radius: 0 0 14px 14px;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success fw-bold px-4" id="btnSaveSyncedContacts" onclick="saveSyncedContacts()" style="display: none;">
                        <i class="fas fa-save me-1"></i> Simpan ke Database (<span id="btnSaveCount">0</span>)
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Pelanggan Modal -->
    <div class="modal fade" id="editPelangganModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Edit Pelanggan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="process_pelanggan.php">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="edit_id">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kode</label>
                                <input type="text" class="form-control" id="edit_kode" readonly>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nama" id="edit_nama" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Telepon</label>
                                <input type="text" class="form-control" name="telepon" id="edit_telepon">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="surel" id="edit_surel">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kota</label>
                                <input type="text" class="form-control" name="kota" id="edit_kota">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="aktif" id="edit_aktif">
                                    <option value="1">Aktif</option>
                                    <option value="0">Nonaktif</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Level Pelanggan <span class="text-danger">*</span></label>
                                <select class="form-select" name="level_id" id="edit_level_id" required>
                                    <?php foreach ($customerLevelsList as $lvl): ?>
                                        <option value="<?php echo $lvl['id']; ?>">
                                            <?php echo htmlspecialchars($lvl['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><i class="fas fa-coins text-warning me-1"></i> Saldo Poin Pelanggan</label>
                                <input type="number" min="0" class="form-control" name="poin" id="edit_poin" value="0">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Alamat</label>
                                <textarea class="form-control" name="alamat" id="edit_alamat" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Import Pelanggan Excel Modal -->
    <div class="modal fade" id="importPelangganModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i> Import Data Pelanggan (.xlsx / .csv)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 mb-3 rounded-3 border" style="background-color: #f0fdf4; border-color: #bbf7d0 !important;">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <strong class="text-success"><i class="fas fa-info-circle me-1"></i> Format Template Excel</strong>
                                <div class="small text-muted">Unduh template Excel resmi untuk memastikan nama kolom sesuai dan valid.</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="downloadTemplateImportPelanggan()">
                                <i class="fas fa-download me-1"></i> Unduh Template Excel
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Pilih File Excel (.xlsx, .xls, .csv)</label>
                        <input type="file" id="importPelangganFile" class="form-control" accept=".xlsx, .xls, .csv" onchange="handlePelangganFileSelect(event)">
                        <div class="form-text">Pastikan file berisi kolom: Nama, Telepon, Email, Kota, Alamat, Poin (opsional).</div>
                    </div>

                    <!-- Preview Container -->
                    <div id="importPelangganPreviewContainer" style="display: none;">
                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-eye me-1"></i> Pratinjau Data (<span id="importPelangganRowCount">0</span> Baris Terdeteksi):</h6>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-bordered table-sm small" id="importPelangganPreviewTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>No</th>
                                        <th>Kode</th>
                                        <th>Nama</th>
                                        <th>Telepon</th>
                                        <th>Kota</th>
                                        <th>Poin</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success fw-bold" id="btnExecuteImportPelanggan" onclick="executeImportPelanggan()" disabled>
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
    <script src="../../assets/js/modules/receivables/pelanggan.js?v=<?php echo time(); ?>"></script>
</body>
</html>
