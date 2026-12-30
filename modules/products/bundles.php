<?php
session_start();
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/bundle_helper.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';

ensureTaxBundlePrintSchema($conn);
enforceMenuAccess($conn, 'bundles');
$tenantId = requireValidTenantContext(false);
$storeId = getCurrentStoreId();

$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = $_GET['status'] ?? '';

// Fetch regular active products for component selector (single batch query for units, zero N+1)
$unitsByProduct = [];
$uAllRes = $conn->query("
    SELECT ps.produk_id, ps.satuan_id, s.nama_satuan,
           COALESCE(ps.konversi_override, s.konversi, 1) AS konversi,
           ps.harga_jual
    FROM produk_satuan ps
    JOIN satuan s ON s.id = ps.satuan_id AND s.tenant_id = ps.tenant_id AND s.store_id = ps.store_id
    WHERE ps.tenant_id = {$tenantId} AND ps.store_id = {$storeId}
    ORDER BY ps.produk_id ASC, ps.is_default DESC, konversi ASC
");
if ($uAllRes) {
    while ($u = $uAllRes->fetch_assoc()) {
        $upid = (int)$u['produk_id'];
        if (!isset($unitsByProduct[$upid])) {
            $unitsByProduct[$upid] = [];
        }
        $unitsByProduct[$upid][] = [
            'satuan_id' => (int)$u['satuan_id'],
            'nama_satuan' => $u['nama_satuan'],
            'konversi' => (float)$u['konversi'],
            'harga_jual' => (float)$u['harga_jual'],
        ];
    }
    $uAllRes->free();
}

$regularProducts = [];
$regSql = "
    SELECT p.id, p.kode, p.kode_bar, p.nama, p.harga_beli, p.harga_jual, p.stok, p.satuan_default
    FROM produk p
    WHERE p.tenant_id = {$tenantId} AND p.store_id = {$storeId} AND (p.is_bundle = 0 OR p.is_bundle IS NULL) AND p.is_active = 1
    ORDER BY p.nama ASC
";
$regRes = $conn->query($regSql);
if ($regRes) {
    while ($p = $regRes->fetch_assoc()) {
        $pid = (int)$p['id'];
        $units = $unitsByProduct[$pid] ?? [];
        if (empty($units)) {
            $units[] = [
                'satuan_id' => null,
                'nama_satuan' => $p['satuan_default'] ?: 'pcs',
                'konversi' => 1.0,
                'harga_jual' => (float)$p['harga_jual'],
            ];
        }
        $p['units'] = $units;
        $regularProducts[] = $p;
    }
    $regRes->free();
}

$categories = [];
$catRes = $conn->query("SELECT id, nama FROM kategori WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1 ORDER BY nama ASC");
if ($catRes) {
    while ($c = $catRes->fetch_assoc()) {
        $categories[] = $c;
    }
}

// Fetch bundles
$where = "WHERE p.tenant_id = {$tenantId} AND p.store_id = {$storeId} AND p.is_bundle = 1";
$params = [];
$types = '';
if ($q !== '') {
    $where .= " AND (p.nama LIKE ? OR p.kode LIKE ? OR p.kode_bar LIKE ?)";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}
if ($statusFilter === '1' || $statusFilter === '0') {
    $where .= " AND p.is_active = ?";
    $params[] = (int)$statusFilter;
    $types .= 'i';
}

$bundles = [];
$bSql = "SELECT p.*, k.nama AS kategori_nama,
                COALESCE((SELECT SUM(td.jumlah) FROM transaksi_detail td WHERE td.produk_id = p.id AND td.tenant_id = p.tenant_id AND td.store_id = p.store_id AND td.is_bundle = 1), 0) AS total_terjual
         FROM produk p
         LEFT JOIN kategori k ON k.id = p.kategori_id AND k.tenant_id = p.tenant_id AND k.store_id = p.store_id
         {$where}
         ORDER BY p.id DESC";
$bStmt = $conn->prepare($bSql);
if ($bStmt) {
    if ($types !== '') {
        $bStmt->bind_param($types, ...$params);
    }
    $bStmt->execute();
    $bRes = $bStmt->get_result();
    while ($row = $bRes->fetch_assoc()) {
        $full = getBundleWithComponents($conn, (int)$row['id']);
        if ($full) {
            $row['components'] = $full['components'];
            $row['available_bundle_stock'] = $full['available_bundle_stock'];
            $row['promo_active_now'] = $full['promo_active_now'];
        }
        $bundles[] = $row;
    }
    $bStmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Paket Bundling Produk - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .bundle-thumb { width: 46px; height: 46px; border-radius: 8px; object-fit: cover; border: 1px solid #e2e8f0; background: #f8fafc; }
        .bundle-badge-promo { background: linear-gradient(135deg, #f59e0b, #ea580c); color: #fff; font-weight: 700; font-size: 0.7rem; }
        .comp-search-dropdown { position: absolute; left: 0; right: 0; top: 100%; z-index: 1055; max-height: 240px; overflow-y: auto; display: none; }
        .btn-touch-sm { min-height: 38px; min-width: 38px; }
    </style>
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <div class="main-content" id="main-content">
        <nav class="top-navbar">
            <div class="top-navbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>
                <h2 class="h5 mb-0"><i class="fas fa-boxes-stacked text-warning me-2"></i>Paket Bundling (Paket Promo)</h2>
            </div>
            <div class="top-info d-none d-md-block">
                <span>Selamat datang, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</span>
            </div>
        </nav>

        <div class="p-3">
            <!-- Header Filter & Actions -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-bold">Cari Paket</label>
                            <input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Kode, barcode, atau nama paket...">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold">Status</label>
                            <select class="form-select" name="status">
                                <option value="">-- Semua Status --</option>
                                <option value="1" <?php echo $statusFilter === '1' ? 'selected' : ''; ?>>Aktif</option>
                                <option value="0" <?php echo $statusFilter === '0' ? 'selected' : ''; ?>>Nonaktif</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-search me-1"></i> Filter</button>
                        </div>
                        <div class="col-12 col-md-3 d-flex gap-2 justify-content-md-end">
                            <button type="button" class="btn btn-success flex-grow-1 flex-md-grow-0" onclick="openBundleFormModal()">
                                <i class="fas fa-plus me-1"></i> Tambah Paket
                            </button>
                            <a href="../reports/bundle_report.php" class="btn btn-outline-dark" title="Laporan Penjualan Bundling">
                                <i class="fas fa-chart-pie"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Mobile Card List View (< 768px) -->
            <div class="mobile-only-view">
                <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                    <div class="mobile-crud-toolbar">
                        <div class="mobile-crud-search-wrap">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="form-control" data-crud-search placeholder="Cari nama, kode, atau barcode paket...">
                            <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="mobile-crud-pills">
                            <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($bundles); ?></span></button>
                            <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif</button>
                            <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif</button>
                        </div>
                    </div>
                    <div class="mobile-crud-list">
                        <?php foreach ($bundles as $b):
                            $bid = (int)$b['id'];
                            $avail = (int)($b['available_bundle_stock'] ?? 0);
                            $normal = (float)($b['bundle_harga_normal'] ?? 0);
                            $promo = (float)($b['harga_jual'] ?? 0);
                            $modal = (float)($b['harga_beli'] ?? 0);
                            $hemat = max(0, $normal - $promo);
                            $laba = $promo - $modal;
                            $isAct = ((int)$b['is_active'] === 1);
                            $compCount = count($b['components'] ?? []);
                            $detailPayload = json_encode([
                                'id' => $bid,
                                'nama' => (string)$b['nama'],
                                'kode' => (string)$b['kode'],
                                'barcode' => (string)($b['kode_bar'] ?: '-'),
                                'komposisi' => $compCount . ' produk penyusun',
                                'normal' => 'Rp ' . number_format($normal, 0, ',', '.'),
                                'promo' => 'Rp ' . number_format($promo, 0, ',', '.'),
                                'hemat' => 'Rp ' . number_format($hemat, 0, ',', '.'),
                                'laba' => 'Rp ' . number_format($laba, 0, ',', '.'),
                                'modal' => 'Rp ' . number_format($modal, 0, ',', '.'),
                                'stok' => $avail . ' paket',
                                'terjual' => (int)$b['total_terjual'] . ' paket',
                                'is_active' => $isAct ? 1 : 0,
                            ], JSON_UNESCAPED_UNICODE);
                        ?>
                            <div class="mobile-crud-item"
                                 data-filter="<?php echo $isAct ? 'active' : 'inactive'; ?>"
                                 data-search="<?php echo htmlspecialchars(strtolower($b['nama'] . ' ' . $b['kode'] . ' ' . ($b['kode_bar'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                                 data-bundle='<?php echo htmlspecialchars($detailPayload, ENT_QUOTES, 'UTF-8'); ?>'
                                 onclick="openBundleMobileSheet(this)">
                                <div class="crud-avatar <?php echo $avail > 0 ? 'tone-warning' : 'tone-danger'; ?>">PK</div>
                                <div class="crud-info">
                                    <div class="crud-title"><?php echo htmlspecialchars($b['nama']); ?></div>
                                    <div class="crud-sub"><?php echo htmlspecialchars($b['kode']); ?> &bull; <?php echo $compCount; ?> produk</div>
                                    <div class="crud-badges">
                                        <span class="crud-pill-tag <?php echo $isAct ? 'status-success' : 'status-muted'; ?>"><?php echo $isAct ? 'Aktif' : 'Nonaktif'; ?></span>
                                        <span class="crud-pill-tag <?php echo $avail > 0 ? 'status-info' : 'status-danger'; ?>">Stok: <?php echo $avail; ?></span>
                                        <?php if ($hemat > 0): ?><span class="crud-pill-tag status-warning">Hemat Rp <?php echo number_format($hemat, 0, ',', '.'); ?></span><?php endif; ?>
                                    </div>
                                </div>
                                <div class="crud-meta-right">
                                    <div class="crud-metric-top text-primary">Rp <?php echo number_format($promo, 0, ',', '.'); ?></div>
                                    <div class="crud-metric-bottom text-success">Terjual: <?php echo (int)$b['total_terjual']; ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($bundles) ? 'display:block;' : 'display:none;'; ?>">
                            <i class="fas fa-boxes-stacked"></i>
                            <div class="fw-bold text-dark">Belum ada paket bundling</div>
                            <div class="small">Ubah filter atau tekan Tambah Paket di atas.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bundle List Table (Desktop & Tablet >= 768px) -->
            <div class="card border-0 shadow-sm desktop-table-hide-mobile">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center mobile-management-wrap-header">
                    <h6 class="mb-0 fw-bold">Daftar Paket Bundling (<?php echo count($bundles); ?>)</h6>
                    <span class="badge bg-info-subtle text-dark border">Stok paket dihitung otomatis dari stok komponen terkecil</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama Paket</th>
                                    <th>Kode / Barcode</th>
                                    <th>Komposisi</th>
                                    <th class="text-end">Harga Normal</th>
                                    <th class="text-end">Harga Promo</th>
                                    <th class="text-end">Est. Laba</th>
                                    <th class="text-center">Stok Bisa Dijual</th>
                                    <th class="text-center">Terjual</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($bundles)): ?>
                                    <tr><td colspan="10" class="text-center py-5 text-muted">Belum ada paket bundling. Klik <strong>Tambah Paket</strong> untuk membuat paket promo pertama.</td></tr>
                                <?php else: foreach ($bundles as $b):
                                    $avail = (int)($b['available_bundle_stock'] ?? 0);
                                    $normal = (float)($b['bundle_harga_normal'] ?? 0);
                                    $promo = (float)($b['harga_jual'] ?? 0);
                                    $modal = (float)($b['harga_beli'] ?? 0);
                                    $hemat = max(0, $normal - $promo);
                                    $laba = $promo - $modal;
                                    $fotoSrc = !empty($b['bundle_foto']) ? ('../../' . $b['bundle_foto']) : '';
                                ?>
                                    <tr>
                                        <td data-label="Nama Paket">
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($fotoSrc): ?>
                                                    <img src="<?php echo htmlspecialchars($fotoSrc); ?>" class="bundle-thumb" alt="Foto">
                                                <?php else: ?>
                                                    <div class="bundle-thumb d-flex align-items-center justify-content-center text-warning"><i class="fas fa-gift"></i></div>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="fw-bold"><?php echo htmlspecialchars($b['nama']); ?></div>
                                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                                        <span class="badge bundle-badge-promo">PAKET PROMO</span>
                                                        <?php if ($hemat > 0): ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle">HEMAT Rp <?php echo number_format($hemat, 0, ',', '.'); ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Kode">
                                            <div><code><?php echo htmlspecialchars($b['kode']); ?></code></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($b['kode_bar'] ?: '-'); ?></small>
                                        </td>
                                        <td data-label="Komposisi">
                                            <small class="text-secondary d-block"><?php echo count($b['components'] ?? []); ?> produk penyusun</small>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="viewBundleDetail(<?php echo (int)$b['id']; ?>)">Lihat detail isi</button>
                                        </td>
                                        <td data-label="Harga Normal" class="text-end text-muted text-decoration-line-through">Rp <?php echo number_format($normal, 0, ',', '.'); ?></td>
                                        <td data-label="Harga Promo" class="text-end fw-bold text-primary">Rp <?php echo number_format($promo, 0, ',', '.'); ?></td>
                                        <td data-label="Est. Laba" class="text-end <?php echo $laba >= 0 ? 'text-success' : 'text-danger'; ?> fw-semibold">
                                            Rp <?php echo number_format($laba, 0, ',', '.'); ?>
                                            <small class="d-block text-muted fw-normal">Modal Rp <?php echo number_format($modal, 0, ',', '.'); ?></small>
                                        </td>
                                        <td data-label="Stok Tersedia" class="text-center">
                                            <span class="badge <?php echo $avail > 0 ? 'bg-success' : 'bg-danger'; ?> fs-6"><?php echo $avail; ?> paket</span>
                                        </td>
                                        <td data-label="Terjual" class="text-center fw-bold"><?php echo (int)$b['total_terjual']; ?></td>
                                        <td data-label="Status" class="text-center">
                                            <button type="button" class="btn btn-sm <?php echo (int)$b['is_active'] === 1 ? 'btn-success' : 'btn-secondary'; ?>" onclick="toggleBundleStatus(<?php echo (int)$b['id']; ?>)">
                                                <?php echo (int)$b['is_active'] === 1 ? 'Aktif' : 'Nonaktif'; ?>
                                            </button>
                                        </td>
                                        <td data-label="Aksi" class="text-center">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-info btn-touch-sm" onclick="viewBundleHistory(<?php echo (int)$b['id']; ?>, '<?php echo htmlspecialchars(addslashes($b['nama'])); ?>')" title="Riwayat Penjualan"><i class="fas fa-history"></i></button>
                                                <button type="button" class="btn btn-outline-warning btn-touch-sm" onclick="editBundle(<?php echo (int)$b['id']; ?>)" title="Edit"><i class="fas fa-edit"></i></button>
                                                <button type="button" class="btn btn-outline-primary btn-touch-sm" onclick="duplicateBundle(<?php echo (int)$b['id']; ?>)" title="Duplikasi"><i class="fas fa-copy"></i></button>
                                                <button type="button" class="btn btn-outline-danger btn-touch-sm" onclick="deleteBundle(<?php echo (int)$b['id']; ?>, '<?php echo htmlspecialchars(addslashes($b['nama'])); ?>')" title="Hapus"><i class="fas fa-trash"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Form Tambah/Edit Paket Bundling -->
    <div class="modal fade mobile-management-modal" id="bundleFormModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-warning-subtle">
                    <h5 class="modal-title fw-bold" id="bundleFormTitle"><i class="fas fa-boxes-stacked me-2"></i>Buat Paket Bundling</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="bundleForm" enctype="multipart/form-data" style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; overflow: hidden;">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" id="bundleId" value="0">
                    <input type="hidden" name="existing_foto" id="bundleExistingFoto" value="">
                    <input type="hidden" name="components_json" id="bundleComponentsJson" value="[]">
                    <div class="modal-body" style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Kode Paket</label>
                                <input type="text" class="form-control form-control-sm" name="kode" id="bundleKode" placeholder="Otomatis jika kosong">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Barcode Paket</label>
                                <input type="text" class="form-control form-control-sm" name="kode_bar" id="bundleBarcode" placeholder="Opsional">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Nama Paket <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="nama" id="bundleNama" placeholder="Contoh: Paket Hemat Dapur" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Kategori</label>
                                <select class="form-select form-select-sm" name="kategori_id" id="bundleKategori">
                                    <option value="">-- Tanpa Kategori --</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo (int)$cat['id']; ?>"><?php echo htmlspecialchars($cat['nama']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Pajak Penjualan Paket</label>
                                <div class="input-group input-group-sm">
                                    <select class="form-select form-select-sm" name="pajak_penjualan_mode" id="bundleTaxMode">
                                        <option value="inherit">Ikut Kat/Global</option>
                                        <option value="custom">Khusus (%)</option>
                                        <option value="exempt">Bebas Pajak</option>
                                    </select>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="pajak_penjualan_persen" id="bundleTaxPersen" placeholder="%">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Foto Paket (Opsional)</label>
                                <input type="file" class="form-control form-control-sm" name="bundle_foto" accept="image/png,image/jpeg,image/webp">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Mulai Promo</label>
                                <input type="date" class="form-control form-control-sm" name="bundle_tgl_mulai" id="bundleTglMulai">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Berakhir Promo</label>
                                <input type="date" class="form-control form-control-sm" name="bundle_tgl_berakhir" id="bundleTglBerakhir">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Deskripsi</label>
                                <input type="text" class="form-control form-control-sm" name="deskripsi" id="bundleDeskripsi" placeholder="Keterangan promo">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Status</label>
                                <select class="form-select form-select-sm" name="is_active" id="bundleIsActive">
                                    <option value="1">Aktif</option>
                                    <option value="0">Nonaktif</option>
                                </select>
                            </div>
                        </div>

                        <hr class="my-3">

                        <!-- Tambah Komponen Produk dari Master Produk -->
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-12 col-md-5 position-relative">
                                <label class="form-label small fw-bold">Cari Produk Penyusun (dari Master Produk)</label>
                                <input type="text" class="form-control form-control-sm" id="compProductSearch" placeholder="Ketik nama atau kode produk reguler..." autocomplete="off">
                                <div class="list-group shadow comp-search-dropdown" id="compSearchDropdown"></div>
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label small fw-bold">Jumlah</label>
                                <input type="number" step="0.001" min="0.001" class="form-control form-control-sm" id="compQtyInput" value="1">
                            </div>
                            <div class="col-5 col-md-3">
                                <label class="form-label small fw-bold">Satuan</label>
                                <select class="form-select form-select-sm" id="compUnitSelect"></select>
                            </div>
                            <div class="col-3 col-md-2 d-grid">
                                <button type="button" class="btn btn-primary btn-sm" onclick="addSelectedComponentRow()"><i class="fas fa-plus"></i> Tambah</button>
                            </div>
                        </div>

                        <!-- Daftar Komponen -->
                        <div class="table-responsive border rounded mb-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk Penyusun</th>
                                        <th class="text-center" style="width:110px;">Qty</th>
                                        <th style="width:130px;">Satuan</th>
                                        <th class="text-end">Modal</th>
                                        <th class="text-end">Harga Normal</th>
                                        <th class="text-center" style="width:70px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="bundleCompTableBody">
                                    <tr><td colspan="6" class="text-center text-muted py-3">Belum ada produk penyusun dipilih.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Kalkulator Harga & Laba Paket -->
                        <div class="row g-2 p-2 rounded border bg-light mx-0 align-items-center">
                            <div class="col-6 col-md-2">
                                <small class="text-muted d-block">Total Harga Normal</small>
                                <strong id="calcNormalTotal">Rp 0</strong>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-bold mb-1">Harga Promo Paket (Rp) <span class="text-danger">*</span></label>
                                <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm fw-bold text-primary" name="harga_jual" id="bundlePromoPrice" required oninput="recalcBundleSummary()">
                            </div>
                            <div class="col-6 col-md-2">
                                <small class="text-muted d-block">Penghematan</small>
                                <strong class="text-success" id="calcSavings">Rp 0 (0%)</strong>
                            </div>
                            <div class="col-6 col-md-2">
                                <small class="text-muted d-block">Est. Modal Paket</small>
                                <strong id="calcModalTotal">Rp 0</strong>
                            </div>
                            <div class="col-12 col-md-3">
                                <small class="text-muted d-block">Est. Laba Kotor &amp; Stok Paket</small>
                                <strong id="calcGrossProfit" class="text-success">Rp 0</strong>
                                <span class="badge bg-dark ms-1" id="calcAvailStock">0 paket</span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="flex-shrink: 0;">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success fw-bold" id="btnSaveBundle"><i class="fas fa-save me-1"></i> Simpan Paket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Detail Komposisi & Riwayat -->
    <div class="modal fade" id="bundleInfoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fs-6" id="bundleInfoTitle">Detail Paket</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="bundleInfoBody"></div>
            </div>
        </div>
    </div>

    <?php include dirname(__DIR__, 2) . '/templates/mobile_crud_detail_modal.php'; ?>
    <script>
        window.POS_REGULAR_PRODUCTS = <?php echo json_encode($regularProducts, JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/products/bundles.js?v=<?php echo time(); ?>"></script>
    <script>
        function openBundleMobileSheet(el) {
            if (!window.MobileCrudList) return;
            var d = JSON.parse(el.getAttribute('data-bundle') || '{}');
            MobileCrudList.openDetailSheet({
                title: d.nama,
                subtitle: 'Kode: ' + d.kode + ' • Barcode: ' + d.barcode,
                avatar: 'PK',
                avatarTone: 'tone-warning',
                badgeText: d.is_active ? 'Aktif' : 'Nonaktif',
                badgeClass: d.is_active ? 'status-success' : 'status-muted',
                fields: [
                    { label: 'Harga Promo', value: d.promo, valueClass: 'text-primary' },
                    { label: 'Harga Normal', value: d.normal },
                    { label: 'Est. Laba / Modal', value: d.laba + ' / ' + d.modal, valueClass: 'text-success' },
                    { label: 'Penghematan', value: d.hemat },
                    { label: 'Stok Tersedia', value: d.stok },
                    { label: 'Terjual & Komposisi', value: d.terjual + ' (' + d.komposisi + ')' }
                ],
                actions: [
                    { label: 'Isi Paket', icon: 'fas fa-list', btnClass: 'btn-outline-primary', onClick: function() { viewBundleDetail(d.id); } },
                    { label: 'Riwayat', icon: 'fas fa-history', btnClass: 'btn-outline-info', onClick: function() { viewBundleHistory(d.id, d.nama); } },
                    { label: 'Edit', icon: 'fas fa-edit', btnClass: 'btn-warning', onClick: function() { editBundle(d.id); } },
                    { label: d.is_active ? 'Nonaktifkan' : 'Aktifkan', icon: 'fas fa-power-off', btnClass: 'btn-outline-secondary', onClick: function() { toggleBundleStatus(d.id); } },
                    { label: 'Duplikasi', icon: 'fas fa-copy', btnClass: 'btn-outline-dark', onClick: function() { duplicateBundle(d.id); } },
                    { label: 'Hapus', icon: 'fas fa-trash', btnClass: 'btn-danger', onClick: function() { deleteBundle(d.id, d.nama); } }
                ]
            });
        }
    </script>
</body>
</html>
