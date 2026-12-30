<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once dirname(__DIR__, 2) . '/config/db.php';
require_once dirname(__DIR__, 2) . '/helpers/menu_access_helper.php';
require_once dirname(__DIR__, 2) . '/app/root-php/migrate_smart_pricing.php';

// Enforce menu access
enforceMenuAccess($conn, 'customer_levels');
require_once dirname(__DIR__, 2) . '/helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

// Query semua level beserta jumlah pelanggan terdaftar di toko aktif
$sql = "
    SELECT lp.*, COUNT(p.id) as total_pelanggan
    FROM level_pelanggan lp
    LEFT JOIN pelanggan p ON p.level_id = lp.id AND p.tenant_id = lp.tenant_id AND p.store_id = lp.store_id
    WHERE lp.tenant_id = {$tenantId} AND lp.store_id = {$storeId}
    GROUP BY lp.id
    ORDER BY lp.urutan ASC, lp.nama ASC
";
$result = $conn->query($sql);
$levels = [];
$totalLevels = 0;
$activeLevels = 0;
$totalCustomersWithLevels = 0;

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $levels[] = $row;
        $totalLevels++;
        if ($row['is_active'] == 1) {
            $activeLevels++;
        }
        $totalCustomersWithLevels += (int)$row['total_pelanggan'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Kelola Level Pelanggan - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/sticky-header-scroll-body.css" rel="stylesheet">
    <link href="customer_levels.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body class="font-aria-readable">
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Level Pelanggan (Customer Tier)</h2>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>!</span>
            </div>
        </nav>

        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type']; ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
                <?php echo htmlspecialchars($_SESSION['alert']['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

        <!-- Stat Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card level-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">TOTAL LEVEL TERSEDIA</div>
                            <h3 class="fw-bold mb-0 text-primary mt-1"><?php echo $totalLevels; ?> <span class="fs-6 fw-normal text-muted">Level</span></h3>
                        </div>
                        <div class="stat-icon-wrapper bg-primary bg-opacity-10 text-primary">
                            <i class="fas fa-layer-group"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card level-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">STATUS LEVEL AKTIF</div>
                            <h3 class="fw-bold mb-0 text-success mt-1"><?php echo $activeLevels; ?> <span class="fs-6 fw-normal text-muted">Aktif</span></h3>
                        </div>
                        <div class="stat-icon-wrapper bg-success bg-opacity-10 text-success">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card level-card-stat p-3 bg-white">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small fw-semibold">PELANGGAN TERIKAT</div>
                            <h3 class="fw-bold mb-0 text-indigo mt-1" style="color: #6366f1;"><?php echo $totalCustomersWithLevels; ?> <span class="fs-6 fw-normal text-muted">Pelanggan</span></h3>
                        </div>
                        <div class="stat-icon-wrapper text-white" style="background: #6366f1;">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Bar -->
        <div class="card border-0 shadow-sm mb-3" style="border-radius: 10px;">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <div class="d-flex flex-wrap gap-2 align-items-center flex-grow-1" style="max-width: 480px;">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="text" id="searchLevel" class="form-control border-start-0" placeholder="Cari kode, nama, atau deskripsi..." oninput="filterLevelTable()">
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-success fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addLevelModal">
                            <i class="fas fa-plus-circle me-1"></i> Tambah Level Baru
                        </button>
                        <a href="../smart_pricing/smart_pricing.php" class="btn btn-outline-primary fw-bold">
                            <i class="fas fa-tags me-1"></i> Atur Harga Bertingkat
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile Level Card List (< 768px) -->
        <div class="mobile-only-view mb-4">
            <div class="mobile-crud-container" id="mobileLevelsContainer" data-mobile-crud-container data-active-filter="all">
                <div class="mobile-crud-pills mb-2">
                    <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($levels); ?></span></button>
                    <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif</button>
                    <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif</button>
                </div>
                <div class="mobile-crud-list">
                    <?php foreach ($levels as $lvl):
                        $isAct = ((int)$lvl['is_active'] === 1);
                        $lvlJson = json_encode($lvl, JSON_UNESCAPED_UNICODE);
                    ?>
                    <div class="mobile-crud-item level-mobile-row"
                         data-filter="<?php echo $isAct ? 'active' : 'inactive'; ?>"
                         data-search="<?php echo htmlspecialchars(strtolower($lvl['kode'] . ' ' . $lvl['nama'] . ' ' . ($lvl['deskripsi'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                         data-lvl='<?php echo htmlspecialchars($lvlJson, ENT_QUOTES, 'UTF-8'); ?>'
                         onclick="openLevelMobileSheet(this)">
                        <div class="crud-avatar <?php echo $isAct ? 'tone-primary' : 'tone-dark'; ?>">#<?php echo (int)$lvl['urutan']; ?></div>
                        <div class="crud-info">
                            <div class="crud-title"><?php echo htmlspecialchars($lvl['nama']); ?></div>
                            <div class="crud-sub"><?php echo htmlspecialchars($lvl['kode']); ?> &bull; <?php echo htmlspecialchars($lvl['deskripsi'] ?: '-'); ?></div>
                            <div class="crud-badges">
                                <span class="crud-pill-tag <?php echo $isAct ? 'status-success' : 'status-muted'; ?>"><?php echo $isAct ? 'Aktif' : 'Nonaktif'; ?></span>
                                <?php if ((int)$lvl['is_default_umum'] === 1): ?><span class="crud-pill-tag status-primary">Default Umum</span><?php endif; ?>
                                <?php if ((int)$lvl['is_default_baru'] === 1): ?><span class="crud-pill-tag status-info">Default Baru</span><?php endif; ?>
                            </div>
                        </div>
                        <div class="crud-meta-right">
                            <div class="crud-metric-top"><?php echo number_format((int)$lvl['total_pelanggan'], 0, ',', '.'); ?> plg</div>
                            <div class="crud-metric-bottom"><i class="fas fa-chevron-right"></i></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($levels) ? 'display:block;' : 'display:none;'; ?>">
                        <i class="fas fa-layer-group"></i>
                        <div class="fw-bold text-dark">Belum ada level pelanggan</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Level Table (Desktop & Tablet >= 768px) -->
        <div class="card border-0 shadow-sm desktop-table-hide-mobile" style="border-radius: 10px;">
            <div class="table-responsive">
                <table class="table table-hover table-levels mb-0" id="levelsTable">
                    <thead>
                        <tr>
                            <th style="width: 70px;" class="text-center">Urutan</th>
                            <th style="width: 140px;">Kode Level</th>
                            <th>Nama Level</th>
                            <th>Deskripsi</th>
                            <th class="text-center">Konfigurasi Default</th>
                            <th class="text-center" style="width: 130px;">Jumlah Pelanggan</th>
                            <th class="text-center" style="width: 100px;">Status</th>
                            <th class="text-end" style="width: 160px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($levels)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="fas fa-inbox fa-3x mb-2 text-secondary" style="opacity: 0.3;"></i>
                                <div>Belum ada level pelanggan yang terdaftar.</div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($levels as $lvl): ?>
                        <tr class="level-row" data-search="<?php echo htmlspecialchars(strtolower($lvl['kode'] . ' ' . $lvl['nama'] . ' ' . ($lvl['deskripsi'] ?? ''))); ?>">
                            <td class="text-center fw-bold text-muted"><?php echo $lvl['urutan']; ?></td>
                            <td>
                                <span class="badge bg-light text-primary border fw-bold px-2 py-1" style="font-size: 13px;">
                                    <?php echo htmlspecialchars($lvl['kode']); ?>
                                </span>
                            </td>
                            <td>
                                <strong class="text-dark fs-6"><?php echo htmlspecialchars($lvl['nama']); ?></strong>
                            </td>
                            <td class="text-muted small">
                                <?php echo htmlspecialchars($lvl['deskripsi'] ?? '-'); ?>
                            </td>
                            <td class="text-center">
                                <?php if ($lvl['is_default_umum'] == 1): ?>
                                    <span class="badge-level-pill badge-level-default me-1" title="Digunakan secara otomatis untuk pelanggan umum / kasir walk-in">
                                        <i class="fas fa-store"></i> Default Umum
                                    </span>
                                <?php endif; ?>
                                <?php if ($lvl['is_default_baru'] == 1): ?>
                                    <span class="badge-level-pill badge-level-new" title="Diberikan otomatis untuk pendaftaran pelanggan baru">
                                        <i class="fas fa-user-plus"></i> Default Baru
                                    </span>
                                <?php endif; ?>
                                <?php if ($lvl['is_default_umum'] == 0 && $lvl['is_default_baru'] == 0): ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <a href="../receivables/pelanggan.php?level_id=<?php echo $lvl['id']; ?>" class="badge bg-indigo text-white text-decoration-none px-2 py-1" style="background-color: #6366f1; font-size: 13px;" title="Lihat daftar pelanggan level ini">
                                    <i class="fas fa-users me-1"></i> <?php echo number_format((int)$lvl['total_pelanggan'], 0, ',', '.'); ?>
                                </a>
                            </td>
                            <td class="text-center">
                                <?php if ($lvl['is_active'] == 1): ?>
                                    <span class="badge bg-success-subtle text-success border border-success px-2 py-1">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary px-2 py-1">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" onclick="editLevel(<?php echo htmlspecialchars(json_encode($lvl)); ?>)" title="Ubah Level">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="process_customer_level.php?action=toggle_status&id=<?php echo $lvl['id']; ?>">
                                                    <i class="fas fa-power-off me-2 text-warning"></i> <?php echo $lvl['is_active'] == 1 ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                                </a>
                                            </li>
                                            <?php if ($lvl['is_default_umum'] == 0): ?>
                                            <li>
                                                <form method="POST" action="process_customer_level.php" class="d-inline">
                                                    <input type="hidden" name="action" value="set_default">
                                                    <input type="hidden" name="id" value="<?php echo $lvl['id']; ?>">
                                                    <input type="hidden" name="type" value="umum">
                                                    <button type="submit" class="dropdown-item">
                                                        <i class="fas fa-store me-2 text-primary"></i> Set Default Umum
                                                    </button>
                                                </form>
                                            </li>
                                            <?php endif; ?>
                                            <?php if ($lvl['is_default_baru'] == 0): ?>
                                            <li>
                                                <form method="POST" action="process_customer_level.php" class="d-inline">
                                                    <input type="hidden" name="action" value="set_default">
                                                    <input type="hidden" name="id" value="<?php echo $lvl['id']; ?>">
                                                    <input type="hidden" name="type" value="baru">
                                                    <button type="submit" class="dropdown-item">
                                                        <i class="fas fa-user-plus me-2 text-success"></i> Set Default Baru
                                                    </button>
                                                </form>
                                            </li>
                                            <?php endif; ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <button type="button" class="dropdown-item text-danger" onclick="confirmDeleteLevel(<?php echo $lvl['id']; ?>, '<?php echo htmlspecialchars(addslashes($lvl['nama'])); ?>', <?php echo (int)$lvl['total_pelanggan']; ?>, <?php echo (int)($lvl['is_default_umum'] || $lvl['is_default_baru']); ?>)">
                                                    <i class="fas fa-trash-alt me-2"></i> Hapus Level
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Level Modal -->
    <div class="modal fade" id="addLevelModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Tambah Level Pelanggan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="process_customer_level.php">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Kode Level <span class="text-danger">*</span></label>
                            <input type="text" name="kode" class="form-control text-uppercase" placeholder="Contoh: VIP, MITRA_A" required>
                            <small class="text-muted">Kode unik tanpa spasi, otomatis huruf kapital.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Level <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control" placeholder="Contoh: Pelanggan VIP" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Deskripsi</label>
                            <textarea name="deskripsi" class="form-control" rows="2" placeholder="Catatan atau ketentuan level pelanggan ini..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nomor Urutan</label>
                            <input type="number" name="urutan" class="form-control" value="<?php echo $totalLevels + 1; ?>" min="1">
                            <small class="text-muted">Menentukan urutan tampilan level di daftar dan dropdown.</small>
                        </div>
                        <div class="border rounded p-3 bg-light mb-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="is_default_umum" id="addDefaultUmum" value="1">
                                <label class="form-check-label fw-semibold" for="addDefaultUmum">Jadikan Level Default untuk Pelanggan Umum</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="is_default_baru" id="addDefaultBaru" value="1">
                                <label class="form-check-label fw-semibold" for="addDefaultBaru">Jadikan Level Default untuk Pelanggan Baru</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="addActive" value="1" checked>
                                <label class="form-check-label fw-semibold" for="addActive">Status Aktif</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success fw-bold"><i class="fas fa-save me-1"></i> Simpan Level</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Level Modal -->
    <div class="modal fade" id="editLevelModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Ubah Level Pelanggan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="process_customer_level.php">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="editId">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Kode Level <span class="text-danger">*</span></label>
                            <input type="text" name="kode" id="editKode" class="form-control text-uppercase" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Level <span class="text-danger">*</span></label>
                            <input type="text" name="nama" id="editNama" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Deskripsi</label>
                            <textarea name="deskripsi" id="editDeskripsi" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nomor Urutan</label>
                            <input type="number" name="urutan" id="editUrutan" class="form-control" min="1">
                        </div>
                        <div class="border rounded p-3 bg-light mb-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="is_default_umum" id="editDefaultUmum" value="1">
                                <label class="form-check-label fw-semibold" for="editDefaultUmum">Jadikan Level Default untuk Pelanggan Umum</label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="is_default_baru" id="editDefaultBaru" value="1">
                                <label class="form-check-label fw-semibold" for="editDefaultBaru">Jadikan Level Default untuk Pelanggan Baru</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="editActive" value="1">
                                <label class="form-check-label fw-semibold" for="editActive">Status Aktif</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary fw-bold"><i class="fas fa-save me-1"></i> Perbarui Level</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirm Modal -->
    <div class="modal fade" id="deleteLevelModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-trash-alt me-2"></i>Konfirmasi Hapus Level</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="process_customer_level.php">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" id="deleteId">
                    <div class="modal-body p-4 text-center">
                        <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                        <h5 class="fw-bold" id="deleteLevelTitle">Yakin ingin menghapus level ini?</h5>
                        <p class="text-muted mb-3" id="deleteLevelDesc">Perhatian: menghapus level akan menghapus seluruh aturan harga bertingkat untuk level ini.</p>
                        <div id="deleteLevelWarning" class="alert alert-warning py-2 small d-none"></div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger fw-bold"><i class="fas fa-trash-alt me-1"></i> Hapus Sekarang</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include dirname(__DIR__, 2) . '/templates/mobile_crud_detail_modal.php'; ?>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script>
        function filterLevelTable() {
            const query = (document.getElementById('searchLevel').value || '').toLowerCase().trim();
            document.querySelectorAll('.level-row').forEach(function(row) {
                const searchData = row.getAttribute('data-search') || '';
                row.style.display = (!query || searchData.includes(query)) ? '' : 'none';
            });
            document.querySelectorAll('.level-mobile-row').forEach(function(row) {
                const searchData = row.getAttribute('data-search') || '';
                row.style.display = (!query || searchData.includes(query)) ? 'flex' : 'none';
            });
        }

        function postLevelAction(actionName, id, typeVal) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'process_customer_level.php';
            [['action', actionName], ['id', id], ['type', typeVal || '']].forEach(function(pair) {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = pair[0];
                inp.value = pair[1];
                form.appendChild(inp);
            });
            document.body.appendChild(form);
            form.submit();
        }

        function openLevelMobileSheet(el) {
            if (!window.MobileCrudList) return;
            const lvl = JSON.parse(el.getAttribute('data-lvl') || '{}');
            const isAct = parseInt(lvl.is_active || '0', 10) === 1;
            const actions = [
                { label: 'Edit', icon: 'fas fa-edit', btnClass: 'btn-warning', onClick: function() { editLevel(lvl); } },
                { label: isAct ? 'Nonaktifkan' : 'Aktifkan', icon: 'fas fa-power-off', btnClass: 'btn-outline-secondary', onClick: function() { window.location.href = 'process_customer_level.php?action=toggle_status&id=' + lvl.id; } }
            ];
            if (parseInt(lvl.is_default_umum || '0', 10) === 0) {
                actions.push({ label: 'Set Umum', icon: 'fas fa-store', btnClass: 'btn-outline-primary', onClick: function() { postLevelAction('set_default', lvl.id, 'umum'); } });
            }
            if (parseInt(lvl.is_default_baru || '0', 10) === 0) {
                actions.push({ label: 'Set Baru', icon: 'fas fa-user-plus', btnClass: 'btn-outline-success', onClick: function() { postLevelAction('set_default', lvl.id, 'baru'); } });
            }
            actions.push({ label: 'Hapus', icon: 'fas fa-trash', btnClass: 'btn-danger', onClick: function() { confirmDeleteLevel(lvl.id, lvl.nama, parseInt(lvl.total_pelanggan || '0', 10), parseInt(lvl.is_default_umum || '0', 10) || parseInt(lvl.is_default_baru || '0', 10)); } });

            MobileCrudList.openDetailSheet({
                title: lvl.nama,
                subtitle: 'Kode: ' + lvl.kode + ' • Urutan #' + lvl.urutan,
                avatar: '#' + lvl.urutan,
                avatarTone: isAct ? 'tone-primary' : 'tone-dark',
                badgeText: isAct ? 'Aktif' : 'Nonaktif',
                badgeClass: isAct ? 'status-success' : 'status-muted',
                fields: [
                    { label: 'Jumlah Pelanggan', value: (lvl.total_pelanggan || 0) + ' pelanggan' },
                    { label: 'Default Umum / Baru', value: ((parseInt(lvl.is_default_umum, 10) === 1 ? 'Ya' : 'Tidak') + ' / ' + (parseInt(lvl.is_default_baru, 10) === 1 ? 'Ya' : 'Tidak')) },
                    { label: 'Deskripsi', value: lvl.deskripsi || '-', fullWidth: true }
                ],
                actions: actions
            });
        }

        function editLevel(lvl) {
            document.getElementById('editId').value = lvl.id;
            document.getElementById('editKode').value = lvl.kode;
            document.getElementById('editNama').value = lvl.nama;
            document.getElementById('editDeskripsi').value = lvl.deskripsi || '';
            document.getElementById('editUrutan').value = lvl.urutan;
            document.getElementById('editDefaultUmum').checked = parseInt(lvl.is_default_umum) === 1;
            document.getElementById('editDefaultBaru').checked = parseInt(lvl.is_default_baru) === 1;
            document.getElementById('editActive').checked = parseInt(lvl.is_active) === 1;

            const modal = new bootstrap.Modal(document.getElementById('editLevelModal'));
            modal.show();
        }

        function confirmDeleteLevel(id, nama, customerCount, isDefault) {
            if (isDefault) {
                alert('Level default tidak dapat dihapus. Silakan tetapkan level default lain terlebih dahulu.');
                return;
            }

            document.getElementById('deleteId').value = id;
            document.getElementById('deleteLevelTitle').innerText = 'Hapus Level Pelanggan "' + nama + '"?';
            const warningEl = document.getElementById('deleteLevelWarning');
            if (customerCount > 0) {
                warningEl.classList.remove('d-none');
                warningEl.innerHTML = '<i class="fas fa-info-circle me-1"></i> Terdapat <strong>' + customerCount + ' pelanggan</strong> yang terikat ke level ini. Pelanggan tersebut akan otomatis dialihkan ke level default.';
            } else {
                warningEl.classList.add('d-none');
            }

            const modal = new bootstrap.Modal(document.getElementById('deleteLevelModal'));
            modal.show();
        }
    </script>
</body>
</html>
