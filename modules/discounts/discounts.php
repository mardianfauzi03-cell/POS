<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';

// Pastikan migrasi & database discounts sudah siap
if (isset($conn)) {
    runDiscountsAndLogoMigration($conn);
}

// Enforce menu access
enforceMenuAccess($conn, 'discounts');
require_once __DIR__ . '/../../helpers/tenant_helper.php';
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$page_title = 'Pengaturan Diskon & Promo';
$current_page = 'discounts';

// Query semua promo/diskon beserta relasi kategori, produk, dan satuan
$query = "
    SELECT d.*, 
           k.nama as nama_kategori,
           p.nama as nama_barang,
           p.kode as kode_barang,
           s.nama_satuan
    FROM discounts d
    LEFT JOIN kategori k ON d.kategori_id = k.id
    LEFT JOIN produk p ON d.produk_id = p.id
    LEFT JOIN satuan s ON d.satuan_id = s.id
    WHERE d.tenant_id = {$tenantId} AND d.store_id = {$storeId}
    ORDER BY d.id DESC
";
$result_discounts = $conn->query($query);
$discounts = [];
if ($result_discounts) {
    while ($row = $result_discounts->fetch_assoc()) {
        $discounts[] = $row;
    }
}

// Query data kategori & produk untuk dropdown modal
$categories = [];
$res_cat = $conn->query("SELECT id, nama as nama_kategori FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama ASC");
if ($res_cat) {
    while ($row = $res_cat->fetch_assoc()) {
        $categories[] = $row;
    }
}

$products = [];
$res_prod = $conn->query("SELECT id as id_produk, kode as kode_barang, nama as nama_barang, harga_jual FROM produk WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama ASC");
if ($res_prod) {
    while ($row = $res_prod->fetch_assoc()) {
        $products[] = $row;
    }
}

// Hitung statistik
$today = date('Y-m-d');
$total_discounts = count($discounts);
$active_count = 0;
$upcoming_count = 0;
$expired_count = 0;
$inactive_count = 0;

foreach ($discounts as $d) {
    if ($d['is_active'] == 0) {
        $inactive_count++;
    } elseif ($today < $d['start_date']) {
        $upcoming_count++;
    } elseif ($today > $d['end_date']) {
        $expired_count++;
    } else {
        $active_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Pengaturan Diskon & Promo - POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link rel="stylesheet" href="discounts.css?v=<?php echo time(); ?>">
</head>
<body class="font-aria-readable">
    <!-- Sidebar Template -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <nav class="top-navbar mb-3">
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2>Pengaturan Diskon & Promo</h2>
            <div class="top-info">
                <span><i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
            </div>
        </nav>

        <div class="container-fluid discount-page-container px-3 px-md-4">
            <!-- Header Page Action -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <div>
                    <h1 class="h3 mb-1 text-gray-800 fw-bold mobile-hide-dup-title">
                        <i class="fas fa-tags text-primary me-2"></i>Pengaturan Diskon & Promo
                    </h1>
                    <p class="text-muted small mb-0">Kelola aturan promo, diskon otomatis, dan masa berlaku potongan harga untuk kasir.</p>
                </div>
                <div class="mt-2 mt-sm-0">
                    <button type="button" class="btn btn-primary shadow-sm w-100 w-sm-auto" onclick="openAddDiscountModal()">
                        <i class="fas fa-plus-circle me-1"></i> Tambah Promo Baru
                    </button>
                </div>
            </div>

            <!-- Alert Container -->
            <div id="alertContainer"></div>

            <!-- Stats Cards Row -->
            <div class="row g-2 g-md-3 mb-4">
                <div class="col-xl-3 col-6">
                    <div class="discount-stat-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="stat-title text-primary">Total Promo</div>
                                <div class="stat-number"><?= $total_discounts ?></div>
                            </div>
                            <div class="stat-icon text-primary"><i class="fas fa-percent"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-6">
                    <div class="discount-stat-card stat-active">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="stat-title text-success">Sedang Aktif</div>
                                <div class="stat-number text-success"><?= $active_count ?></div>
                            </div>
                            <div class="stat-icon text-success"><i class="fas fa-check-circle"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-6">
                    <div class="discount-stat-card stat-upcoming">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="stat-title text-info">Akan Datang</div>
                                <div class="stat-number text-info"><?= $upcoming_count ?></div>
                            </div>
                            <div class="stat-icon text-info"><i class="fas fa-calendar-alt"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-6">
                    <div class="discount-stat-card stat-expired">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="stat-title text-danger">Kadaluarsa / Berakhir</div>
                                <div class="stat-number text-danger"><?= $expired_count ?></div>
                            </div>
                            <div class="stat-icon text-danger"><i class="fas fa-history"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile Card List View -->
            <div class="mobile-only-view mobile-crud-container mb-4" data-mobile-crud-container>
                <div class="mobile-crud-toolbar mb-3">
                    <div class="mobile-crud-search-wrap">
                        <i class="fas fa-search mobile-crud-search-icon"></i>
                        <input type="text" class="form-control mobile-crud-search" data-crud-search placeholder="Cari nama promo, kategori, produk...">
                        <button type="button" class="mobile-crud-clear" data-crud-clear aria-label="Hapus pencarian" style="display:none;">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="mobile-crud-pills">
                        <button type="button" class="mobile-crud-pill active" data-filter-value="">Semua (<?= $total_discounts ?>)</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif (<?= $active_count ?>)</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="upcoming">Akan Datang (<?= $upcoming_count ?>)</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="expired">Berakhir (<?= $expired_count ?>)</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif (<?= $inactive_count ?>)</button>
                    </div>
                </div>

                <div class="mobile-crud-list">
                    <?php if (empty($discounts)): ?>
                        <div class="mobile-crud-empty">
                            <i class="fas fa-tags"></i>
                            Belum ada aturan diskon yang dibuat.
                        </div>
                    <?php else: ?>
                        <?php foreach ($discounts as $d):
                            if ($d['is_active'] == 0) {
                                $statusKey = 'inactive';
                                $statusBadgeMobile = '<span class="badge-status status-inactive"><i class="fas fa-minus-circle"></i> Nonaktif</span>';
                            } elseif ($today < $d['start_date']) {
                                $statusKey = 'upcoming';
                                $statusBadgeMobile = '<span class="badge-status status-upcoming"><i class="fas fa-hourglass-half"></i> Akan Datang</span>';
                            } elseif ($today > $d['end_date']) {
                                $statusKey = 'expired';
                                $statusBadgeMobile = '<span class="badge-status status-expired"><i class="fas fa-times-circle"></i> Berakhir</span>';
                            } else {
                                $statusKey = 'active';
                                $statusBadgeMobile = '<span class="badge-status status-active"><i class="fas fa-check-circle"></i> Aktif</span>';
                            }

                            $nilaiLabel = ($d['jenis_metode'] === 'persen')
                                ? ((float)$d['nilai_diskon'] . '%')
                                : ('Rp ' . number_format($d['nilai_diskon'], 0, ',', '.'));

                            if ($d['cakupan'] === 'semua') {
                                $scopeText = 'Semua Produk';
                            } elseif ($d['cakupan'] === 'kategori') {
                                $scopeText = 'Kategori: ' . ($d['nama_kategori'] ?? 'Tidak Diketahui');
                            } else {
                                $scopeText = ($d['nama_barang'] ?? 'Produk') . (!empty($d['nama_satuan']) ? ' (' . $d['nama_satuan'] . ')' : ' (Semua Satuan)');
                            }

                            $searchStr = strtolower(($d['nama_promo'] ?? '') . ' ' . $scopeText . ' ' . ($d['keterangan'] ?? ''));
                        ?>
                        <article class="mobile-crud-item"
                            data-filter="<?= $statusKey ?>"
                            data-search="<?= htmlspecialchars($searchStr) ?>">
                            <div class="mobile-crud-card-top">
                                <div class="mobile-crud-card-main">
                                    <div class="mobile-crud-card-title"><?= htmlspecialchars($d['nama_promo']) ?></div>
                                    <div class="mobile-crud-card-subtitle"><?= htmlspecialchars($scopeText) ?></div>
                                </div>
                                <?= $statusBadgeMobile ?>
                            </div>

                            <div class="mobile-crud-metric-row">
                                <div>
                                    <div class="mobile-crud-metric-label">Potongan</div>
                                    <div class="mobile-crud-metric-value text-primary"><?= htmlspecialchars($nilaiLabel) ?></div>
                                </div>
                                <div class="text-end">
                                    <div class="mobile-crud-metric-label">Periode</div>
                                    <div class="small fw-semibold text-dark">
                                        <?= date('d/m/y', strtotime($d['start_date'])) ?> - <?= date('d/m/y', strtotime($d['end_date'])) ?>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($d['keterangan'])): ?>
                                <div class="small text-muted mb-2"><?= htmlspecialchars($d['keterangan']) ?></div>
                            <?php endif; ?>

                            <div class="mobile-crud-actions align-items-center">
                                <div class="d-flex align-items-center gap-2 me-auto">
                                    <label class="custom-switch-ios mb-0" title="Aktifkan / nonaktifkan">
                                        <input type="checkbox" onchange="toggleDiscountStatus(<?= $d['id'] ?>)" <?= $d['is_active'] == 1 ? 'checked' : '' ?>>
                                        <span class="slider-ios"></span>
                                    </label>
                                    <span class="small fw-semibold text-muted"><?= $d['is_active'] == 1 ? 'Aktif' : 'Off' ?></span>
                                </div>
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="editDiscount(<?= $d['id'] ?>)">
                                    <i class="fas fa-edit me-1"></i>Edit
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="deleteDiscount(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['nama_promo'])) ?>')">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="mobile-crud-empty" data-crud-empty style="display:none;">
                    <i class="fas fa-search"></i>
                    Tidak ada promo yang cocok dengan pencarian.
                </div>
            </div>

            <!-- Table Card -->
            <div class="card card-discount-table shadow mb-4 desktop-table-hide-mobile">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-list-ul me-1"></i> Daftar Aturan Diskon & Promo
                    </h6>
                    <div class="badge bg-light text-dark border">
                        Hari Ini: <span class="fw-bold"><?= date('d/m/Y') ?></span>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="discountTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="width: 50px;">No</th>
                                    <th>Nama Promo</th>
                                    <th>Besaran Diskon</th>
                                    <th>Cakupan Promo</th>
                                    <th>Periode Berlaku</th>
                                    <th class="text-center">Status Masa Aktif</th>
                                    <th class="text-center">Aktifkan</th>
                                    <th class="text-center pe-3" style="width: 120px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($discounts)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-muted">
                                            <i class="fas fa-inbox fs-1 d-block mb-2 text-secondary"></i>
                                            Belum ada aturan diskon yang dibuat.<br>
                                            <button class="btn btn-sm btn-outline-primary mt-2" onclick="openAddDiscountModal()">
                                                <i class="fas fa-plus me-1"></i> Buat Diskon Pertama
                                            </button>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                    $no = 1; 
                                    foreach ($discounts as $d): 
                                        // Kalkulasi status masa aktif
                                        $status_badge = '';
                                        if ($d['is_active'] == 0) {
                                            $status_badge = '<span class="badge-status status-inactive"><i class="fas fa-minus-circle"></i> Nonaktif</span>';
                                        } elseif ($today < $d['start_date']) {
                                            $status_badge = '<span class="badge-status status-upcoming"><i class="fas fa-hourglass-half"></i> Akan Datang</span>';
                                        } elseif ($today > $d['end_date']) {
                                            $status_badge = '<span class="badge-status status-expired"><i class="fas fa-times-circle"></i> Berakhir</span>';
                                        } else {
                                            $status_badge = '<span class="badge-status status-active"><i class="fas fa-check-circle"></i> Aktif</span>';
                                        }

                                        // Cakupan label
                                        $cakupan_badge = '';
                                        if ($d['cakupan'] === 'semua') {
                                            $cakupan_badge = '<span class="badge-scope scope-all"><i class="fas fa-th me-1"></i>Semua Produk</span>';
                                        } elseif ($d['cakupan'] === 'kategori') {
                                            $cakupan_badge = '<span class="badge-scope scope-category"><i class="fas fa-tag me-1"></i>Kategori: ' . htmlspecialchars($d['nama_kategori'] ?? 'Tidak Diketahui') . '</span>';
                                        } elseif ($d['cakupan'] === 'produk') {
                                            $satuan_info = !empty($d['nama_satuan']) ? ' <span class="badge bg-primary ms-1" style="font-size: 11px;"><i class="fas fa-box me-1"></i>Satuan: ' . htmlspecialchars($d['nama_satuan']) . '</span>' : ' <span class="badge bg-secondary ms-1" style="font-size: 10px;">Semua Satuan</span>';
                                            $cakupan_badge = '<span class="badge-scope scope-product"><i class="fas fa-box-open me-1"></i>' . htmlspecialchars($d['nama_barang'] ?? 'Produk') . '</span>' . $satuan_info;
                                        }
                                    ?>
                                        <tr id="row-discount-<?= $d['id'] ?>">
                                            <td class="ps-3 fw-bold text-muted"><?= $no++ ?></td>
                                            <td>
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($d['nama_promo']) ?></div>
                                                <?php if (!empty($d['keterangan'])): ?>
                                                    <small class="text-muted d-block"><?= htmlspecialchars($d['keterangan']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge-val">
                                                    <?= ($d['jenis_metode'] === 'persen') ? (float)$d['nilai_diskon'] . '%' : 'Rp ' . number_format($d['nilai_diskon'], 0, ',', '.') ?>
                                                </span>
                                            </td>
                                            <td><?= $cakupan_badge ?></td>
                                            <td>
                                                <div class="small">
                                                    <span class="text-muted">Mulai:</span> <strong class="text-dark"><?= date('d M Y', strtotime($d['start_date'])) ?></strong>
                                                </div>
                                                <div class="small">
                                                    <span class="text-muted">Sampai:</span> <strong class="text-dark"><?= date('d M Y', strtotime($d['end_date'])) ?></strong>
                                                </div>
                                            </td>
                                            <td class="text-center" id="status-col-<?= $d['id'] ?>">
                                                <?= $status_badge ?>
                                            </td>
                                            <td class="text-center">
                                                <label class="custom-switch-ios" title="Klik untuk mengaktifkan / menonaktifkan">
                                                    <input type="checkbox" onchange="toggleDiscountStatus(<?= $d['id'] ?>)" <?= $d['is_active'] == 1 ? 'checked' : '' ?>>
                                                    <span class="slider-ios"></span>
                                                </label>
                                            </td>
                                            <td class="text-center pe-3">
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <button type="button" class="btn btn-outline-primary" onclick="editDiscount(<?= $d['id'] ?>)" title="Edit Diskon">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-danger" onclick="deleteDiscount(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['nama_promo'])) ?>')" title="Hapus Diskon">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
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
        </div>
    </div>

    <!-- Modal Tambah / Edit Promo Diskon -->
    <div class="modal fade mobile-management-modal" id="discountModal" tabindex="-1" aria-labelledby="discountModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="discountForm" onsubmit="saveDiscount(event)">
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="id" id="discountId" value="">

                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="discountModalTitle">
                            <i class="fas fa-tag text-primary me-2"></i>Tambah Promo Diskon
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Nama Promo -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Promo / Diskon <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_promo" id="nama_promo" placeholder="Contoh: Promo Akhir Pekan, Member VIP" required>
                        </div>

                        <!-- Jenis Metode & Nilai -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Metode Diskon <span class="text-danger">*</span></label>
                                <select class="form-select" name="jenis_metode" id="jenis_metode" onchange="handleMethodChange()" required>
                                    <option value="persen">Persentase (%)</option>
                                    <option value="nominal">Nominal Tetap (Rp)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" id="nilaiLabel">Besar Potongan (%) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text" id="methodPrefix">%</span>
                                    <input type="number" step="any" min="0.01" class="form-control" name="nilai_diskon" id="nilai_diskon" placeholder="Contoh: 10" required>
                                </div>
                            </div>
                        </div>

                        <!-- Cakupan Diskon -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Cakupan Diskon <span class="text-danger">*</span></label>
                            <select class="form-select" name="cakupan" id="cakupan" onchange="handleScopeChange()" required>
                                <option value="semua">Semua Produk</option>
                                <option value="kategori">Kategori Tertentu</option>
                                <option value="produk">Produk Tertentu</option>
                            </select>
                        </div>

                        <!-- Dropdown Kategori (Conditional) -->
                        <div class="mb-3 d-none" id="kategoriContainer">
                            <label class="form-label fw-semibold">Pilih Kategori <span class="text-danger">*</span></label>
                            <select class="form-select" name="kategori_id" id="kategori_id">
                                <option value="">-- Pilih Kategori Produk --</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Dropdown Produk (Conditional) -->
                        <div class="mb-3 d-none" id="produkContainer">
                            <label class="form-label fw-semibold">Pilih Produk <span class="text-danger">*</span></label>
                            <select class="form-select" name="produk_id" id="produk_id" onchange="handleProductChange()">
                                <option value="">-- Pilih Produk Spesifik --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= $p['id_produk'] ?>">
                                        [<?= htmlspecialchars($p['kode_barang']) ?>] <?= htmlspecialchars($p['nama_barang']) ?> - Rp <?= number_format($p['harga_jual'], 0, ',', '.') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Dropdown Multisatuan Produk (Conditional) -->
                        <div class="mb-3 d-none" id="satuanContainer">
                            <label class="form-label fw-semibold">Pilih Satuan Produk (Multisatuan)</label>
                            <select class="form-select" name="satuan_id" id="satuan_id">
                                <option value="">-- Berlaku untuk Semua Satuan --</option>
                            </select>
                            <small class="text-muted">Pilih satuan tertentu jika promo hanya berlaku pada satuan khusus (misal: hanya berlaku untuk Dus, Sak, atau Karung).</small>
                        </div>

                        <!-- Rentang Tanggal Berlaku -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Tanggal Mulai (Start Date) <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="start_date" id="start_date" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Tanggal Berakhir (End Date) <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="end_date" id="end_date" required>
                            </div>
                        </div>

                        <!-- Keterangan Tambahan -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Catatan / Keterangan (Opsional)</label>
                            <textarea class="form-control" name="keterangan" id="keterangan" rows="2" placeholder="Catatan syarat & ketentuan promo..."></textarea>
                        </div>

                        <!-- Status Toggle -->
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1" checked>
                            <label class="form-check-label fw-semibold" for="is_active">Aktifkan promo ini sekarang</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="btnSubmitDiscount">
                            <i class="fas fa-save me-1"></i> Simpan Promo
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="discounts.js?v=<?php echo time(); ?>"></script>
</body>
</html>
