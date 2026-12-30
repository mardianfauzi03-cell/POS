<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
} 
require_once __DIR__ . '/../../config/db.php'; 
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
enforceMenuAccess($conn, 'products');
enforceTenantFeature($conn, 'multisatuan', false);
require_once __DIR__ . '/multisatuan_api.php';
$tenantId = (int)getCurrentTenantId();
$storeId = (int)getCurrentStoreId();

$msInitialData = queryPaginatedMultisatuan($conn, [
    'page' => max(1, intval($_GET['ms_page'] ?? $_GET['page'] ?? 1)),
    'per_page' => intval($_GET['ms_per_page'] ?? $_GET['per_page'] ?? 25),
    'q' => trim((string)($_GET['ms_q'] ?? $_GET['q'] ?? '')),
    'satuan_filter' => intval($_GET['ms_satuan'] ?? 0),
    'sort' => trim((string)($_GET['ms_sort'] ?? 'nama_asc'))
]);
$msInitialItems = $msInitialData['items'];
$msPagination = $msInitialData['pagination'];
$msInitialQ = trim((string)($_GET['ms_q'] ?? $_GET['q'] ?? ''));
$msInitialSatuan = intval($_GET['ms_satuan'] ?? 0);
$msInitialSort = trim((string)($_GET['ms_sort'] ?? 'nama_asc'));

// Pastikan kolom konversi tersedia di tabel satuan
try {
    $colKonv = $conn->query("SHOW COLUMNS FROM satuan LIKE 'konversi'");
    if (!$colKonv || $colKonv->num_rows === 0) {
        $conn->query("ALTER TABLE satuan ADD COLUMN konversi DECIMAL(10,3) NOT NULL DEFAULT 1.000 AFTER nama_satuan");
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Multisatuan - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <link href="../../assets/css/common.css" rel="stylesheet">
    <link href="../../assets/css/modules/products/multisatuan.css" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-crud-list.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">

</head>
<body>
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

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
        
        <!-- Alert Display -->
        <?php if (isset($_SESSION['alert'])): ?>
            <div class="alert alert-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'danger' : ($_SESSION['alert']['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-<?php echo $_SESSION['alert']['type'] === 'danger' ? 'exclamation-circle' : ($_SESSION['alert']['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                <?php echo $_SESSION['alert']['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>
        
        <!-- Excel Export / Import Multisatuan Toolbar -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-outline-success btn-sm" onclick="MultisatuanExcel.exportExcel(this)">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="MultisatuanExcel.downloadTemplate()">
                <i class="fas fa-download me-1"></i> Template Excel
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportMultisatuan">
                <i class="fas fa-file-import me-1"></i> Import Excel
            </button>
        </div>

        <?php if (false): // Hidden per UI preference: Tambah Satuan Baru & Daftar Satuan ?>
        <!-- Add Unit Form (hidden per UI preference) -->
        <div class="card mb-4 d-none" aria-hidden="true">
            <div class="card-header">
                <h5>Tambah Satuan Baru</h5>
            </div>
            <div class="card-body">
                <form method="post" action="process_satuan.php">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <input type="text" class="form-control" name="nama_satuan" placeholder="Nama Satuan (cth: Dus, Pack, Karung)" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" class="form-control" name="konversi" placeholder="Konversi (cth: 12)" step="0.001" value="1" required title="Faktor konversi ke satuan terkecil (1 satuan = X unit terkecil)">
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control" name="deskripsi" placeholder="Deskripsi (Opsional)">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="action" value="add" class="btn btn-primary w-100">Tambah</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php
        $satuanRows = [];
        $tenantId = (int)getCurrentTenantId();
        $storeId = (int)getCurrentStoreId();
        $sql = "SELECT * FROM satuan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama_satuan";
        $result = $conn->query($sql);
        if ($result) {
            while ($r = $result->fetch_assoc()) {
                $satuanRows[] = $r;
            }
        }
        ?>

        <!-- Mobile Units Card List (< 768px) (hidden per UI preference) -->
        <div class="mobile-only-view mb-4 d-none" aria-hidden="true">
            <div class="mobile-crud-container" data-mobile-crud-container data-active-filter="all">
                <div class="mobile-crud-toolbar">
                    <div class="mobile-crud-search-wrap">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control" data-crud-search placeholder="Cari nama satuan...">
                        <button type="button" class="btn-clear-search" data-crud-clear style="display:none;"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="mobile-crud-pills">
                        <button type="button" class="mobile-crud-pill active" data-filter-value="all">Semua <span class="pill-count"><?php echo count($satuanRows); ?></span></button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="active">Aktif</button>
                        <button type="button" class="mobile-crud-pill" data-filter-value="inactive">Nonaktif</button>
                    </div>
                </div>
                <div class="mobile-crud-list">
                    <?php foreach ($satuanRows as $row):
                        $isActive = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                        $konversi = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                        $konversiDisplay = ($konversi == floor($konversi)) ? (string)intval($konversi) : rtrim(rtrim(number_format($konversi, 3, '.', ''), '0'), '.');
                        $initials = strtoupper(substr(trim($row['nama_satuan']) ?: 'ST', 0, 2));
                    ?>
                    <div class="mobile-crud-item"
                         data-filter="<?php echo $isActive ? 'active' : 'inactive'; ?>"
                         data-search="<?php echo htmlspecialchars(strtolower($row['nama_satuan'] . ' ' . ($row['deskripsi'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="crud-avatar <?php echo $isActive ? 'tone-primary' : 'tone-dark'; ?>"><?php echo htmlspecialchars($initials); ?></div>
                        <div class="crud-info">
                            <div class="crud-title"><?php echo htmlspecialchars($row['nama_satuan']); ?></div>
                            <div class="crud-sub"><?php echo htmlspecialchars($row['deskripsi'] ?: 'Konversi: ' . $konversiDisplay); ?></div>
                            <div class="crud-badges">
                                <span class="crud-pill-tag <?php echo $isActive ? 'status-success' : 'status-danger'; ?>"><?php echo $isActive ? 'Aktif' : 'Nonaktif'; ?></span>
                                <span class="crud-pill-tag status-info">×<?php echo $konversiDisplay; ?></span>
                            </div>
                            <div class="crud-inline-actions">
                                <button type="button" class="btn btn-warning btn-edit-unit" data-unit='<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>'>
                                    <i class="fas fa-edit me-1"></i> Edit
                                </button>
                                <button type="button" class="btn btn-danger btn-delete-unit" data-id="<?php echo intval($row['id']); ?>">
                                    <i class="fas fa-trash me-1"></i> Hapus
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="mobile-crud-empty" data-crud-empty style="<?php echo empty($satuanRows) ? 'display:block;' : 'display:none;'; ?>">
                        <i class="fas fa-balance-scale"></i>
                        <div class="fw-bold text-dark">Belum ada satuan</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Units Table (Desktop >= 768px) (hidden per UI preference) -->
        <div class="card mb-4 desktop-table-hide-mobile d-none" aria-hidden="true">
            <div class="card-header">
                <h5>Daftar Satuan</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nama Satuan</th>
                            <th>Konversi</th>
                            <th>Deskripsi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($satuanRows as $row) {
                            $isActive = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                            $status = $isActive ? 'Aktif' : 'Tidak Aktif';
                            $statusClass = $isActive ? 'success' : 'danger';
                            $konversi = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                            $konversiDisplay = ($konversi == floor($konversi)) ? (string)intval($konversi) : rtrim(rtrim(number_format($konversi, 3, '.', ''), '0'), '.');
                            echo "<tr>";
                            echo "<td data-label='Nama Satuan'><strong>" . htmlspecialchars($row['nama_satuan']) . "</strong></td>";
                            echo "<td data-label='Konversi'>" . $konversiDisplay . "</td>";
                            echo "<td data-label='Deskripsi'>" . htmlspecialchars($row['deskripsi'] ?: '-') . "</td>";
                            echo "<td data-label='Status'><span class='badge bg-$statusClass'>$status</span></td>";
                            echo "<td data-label='Aksi'>";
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
        </div>
        <?php endif; ?>

        <!-- Product Units Management -->
        <div class="card">
            <div class="card-header">
                <h5>Kelola Harga Produk per Satuan</h5>
            </div>
            <div class="card-body" style="overflow: visible;">
                <form method="post" action="process_produk_satuan.php" id="productUnitForm">
                    <div class="row g-2 mb-3">
                        <div class="col-md-3 position-relative">
                            <label class="form-label">Pilih Produk</label>
                            <input type="text" class="form-control" id="multisatuanProductSearch" placeholder="Ketik nama / kode / barcode produk..." autocomplete="off">
                            <div id="multisatuanProductSuggestions" class="list-group position-absolute w-100 shadow" style="display: none; z-index: 1080; max-height: 260px; overflow-y: auto; top: 100%; left: 0; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px;"></div>
                            <input type="hidden" name="produk_id" id="produkSelect" required>
                        </div>
                        <div class="col-md-3 position-relative">
                            <label class="form-label">Pilih Satuan</label>
                            <input type="text" class="form-control" id="multisatuanUnitSearch" placeholder="Ketik nama satuan..." autocomplete="off">
                            <div id="multisatuanUnitSuggestions" class="list-group position-absolute w-100 shadow" style="display: none; z-index: 1080; max-height: 240px; overflow-y: auto; top: 100%; left: 0; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px;"></div>
                            <input type="hidden" name="satuan_id" id="satuanSelect" required>
                            <?php
                            $hasActiveSatuan = false;
                            $colSatuan = $conn->query("SHOW COLUMNS FROM satuan LIKE 'is_active'");
                            if ($colSatuan && $colSatuan->num_rows > 0) {
                                $hasActiveSatuan = true;
                            }
                            $tenantId = isset($tenantId) ? (int)$tenantId : (int)getCurrentTenantId();
                            $storeId = isset($storeId) ? (int)$storeId : (int)getCurrentStoreId();
                            $whereSatuan = $hasActiveSatuan ? "WHERE tenant_id = {$tenantId} AND store_id = {$storeId} AND is_active = 1" : "WHERE tenant_id = {$tenantId} AND store_id = {$storeId}";
                            $sql = "SELECT * FROM satuan $whereSatuan ORDER BY nama_satuan";
                            $satuanOptionsJs = [];
                            if ($result = $conn->query($sql)) {
                                while ($row = $result->fetch_assoc()) {
                                    $konversi_val = (float)($row['konversi'] ?? (isset($row['berat_kg']) ? $row['berat_kg'] : 1));
                                    $konversi_info = ($konversi_val != 1) ? " (×" . (($konversi_val == floor($konversi_val)) ? (string)intval($konversi_val) : rtrim(rtrim(number_format($konversi_val, 3, '.', ''), '0'), '.')) . ")" : "";
                                    $satuanOptionsJs[] = [
                                        'id' => (int)$row['id'],
                                        'nama_satuan' => (string)$row['nama_satuan'],
                                        'konversi' => $konversi_val,
                                        'label' => (string)$row['nama_satuan'] . $konversi_info
                                    ];
                                }
                                $result->free();
                            }
                            ?>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Isi / Konversi</label>
                            <input type="number" class="form-control" name="konversi_override" id="konversiOverrideInput" step="0.001" min="0.001" placeholder="Otomatis">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Harga Jual</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" name="harga_jual" id="hargaJual" required>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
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

        <?php if (false): // Hidden per UI preference: Daftar Harga & Konversi Multisatuan Produk ?>
        <!-- Daftar Harga & Konversi Multisatuan Produk (Server-Side Pagination) -->
        <div class="card mt-4" id="multisatuanListCard">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0"><i class="fas fa-list-alt me-2 text-primary"></i>Daftar Harga &amp; Konversi Multisatuan Produk</h5>
                <span class="badge bg-primary rounded-pill" id="msListCountBadge">Total: <?php echo number_format((int)$msPagination['total_all'], 0, ',', '.'); ?> data</span>
            </div>
            <div class="card-body">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold mb-1">Cari Produk / Satuan / Barcode</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" class="form-control" id="msListSearch" placeholder="Ketik nama produk, kode, barcode, atau satuan..." value="<?php echo htmlspecialchars($msInitialQ); ?>" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary" id="msBtnClearSearch" style="<?php echo $msInitialQ !== '' ? '' : 'display:none;'; ?>" title="Hapus"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Filter Satuan</label>
                        <select class="form-select form-select-sm" id="msListSatuanFilter">
                            <option value="0">Semua Satuan</option>
                            <?php
                            $satFilterRes = $conn->query("SELECT id, nama_satuan FROM satuan WHERE tenant_id = {$tenantId} AND store_id = {$storeId} ORDER BY nama_satuan ASC");
                            if ($satFilterRes) {
                                while ($sf = $satFilterRes->fetch_assoc()) {
                                    $sel = ($msInitialSatuan === (int)$sf['id']) ? 'selected' : '';
                                    echo '<option value="' . (int)$sf['id'] . '" ' . $sel . '>' . htmlspecialchars($sf['nama_satuan']) . '</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Urutkan</label>
                        <select class="form-select form-select-sm" id="msListSortFilter">
                            <option value="nama_asc" <?php echo $msInitialSort === 'nama_asc' ? 'selected' : ''; ?>>Nama (A - Z)</option>
                            <option value="nama_desc" <?php echo $msInitialSort === 'nama_desc' ? 'selected' : ''; ?>>Nama (Z - A)</option>
                            <option value="harga_desc" <?php echo $msInitialSort === 'harga_desc' ? 'selected' : ''; ?>>Harga Tertinggi</option>
                            <option value="harga_asc" <?php echo $msInitialSort === 'harga_asc' ? 'selected' : ''; ?>>Harga Terendah</option>
                            <option value="konversi_desc" <?php echo $msInitialSort === 'konversi_desc' ? 'selected' : ''; ?>>Konversi Terbesar</option>
                            <option value="terbaru" <?php echo $msInitialSort === 'terbaru' ? 'selected' : ''; ?>>Terbaru</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Tampil</label>
                        <select class="form-select form-select-sm" id="msListPerPage">
                            <option value="25" <?php echo (int)$msPagination['per_page'] === 25 ? 'selected' : ''; ?>>25 / hal</option>
                            <option value="50" <?php echo (int)$msPagination['per_page'] === 50 ? 'selected' : ''; ?>>50 / hal</option>
                            <option value="100" <?php echo (int)$msPagination['per_page'] === 100 ? 'selected' : ''; ?>>100 / hal</option>
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
                    <span id="msListRangeInfo">
                        Menampilkan <?php echo (int)$msPagination['from']; ?>–<?php echo (int)$msPagination['to']; ?> dari <?php echo number_format((int)$msPagination['total'], 0, ',', '.'); ?> data
                    </span>
                </div>

                <!-- Desktop Table -->
                <div class="d-none d-md-block">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped table-hover align-middle mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th>Produk</th>
                                    <th>Satuan</th>
                                    <th class="text-center">Konversi</th>
                                    <th class="text-end">Harga Jual</th>
                                    <th>Barcode</th>
                                    <th class="text-center">Default</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="msDesktopTableBody">
                                <?php if (empty($msInitialItems)): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data multisatuan produk.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($msInitialItems as $it):
                                        $konvFmt = ($it['konversi_aktif'] == floor($it['konversi_aktif']))
                                            ? (string)intval($it['konversi_aktif'])
                                            : rtrim(rtrim(number_format($it['konversi_aktif'], 3, '.', ''), '0'), '.');
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo htmlspecialchars($it['produk_nama']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($it['produk_kode']); ?></small>
                                        </td>
                                        <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($it['nama_satuan']); ?></span></td>
                                        <td class="text-center">
                                            1 <?php echo htmlspecialchars($it['nama_satuan']); ?> = <?php echo $konvFmt; ?> <?php echo htmlspecialchars($it['satuan_default']); ?>
                                            <?php if ($it['konversi_override'] !== null): ?>
                                                <span class="badge bg-info text-dark ms-1">Khusus</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-semibold text-primary">Rp <?php echo number_format($it['harga_jual'], 0, ',', '.'); ?></td>
                                        <td><code><?php echo htmlspecialchars($it['barcode'] !== '' ? $it['barcode'] : '-'); ?></code></td>
                                        <td class="text-center">
                                            <?php if ($it['is_default']): ?>
                                                <span class="badge bg-success">Default</span>
                                            <?php else: ?>
                                                <a href="process_produk_satuan.php?action=set_default&id=<?php echo (int)$it['id']; ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:0.75rem;">Jadikan Default</a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-warning btn-sm py-0 px-2" onclick='openEditProductUnitModal(<?php echo (int)$it["id"]; ?>, <?php echo (int)$it["produk_id"]; ?>, <?php echo json_encode($it["nama_satuan"]); ?>, <?php echo json_encode($konvFmt); ?>, <?php echo (float)$it["harga_jual"]; ?>, <?php echo json_encode($it["barcode"]); ?>)' title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="process_produk_satuan.php?action=delete&id=<?php echo (int)$it['id']; ?>" class="btn btn-danger btn-sm py-0 px-2" onclick="return confirm('Hapus satuan produk ini?');" title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2" id="msDesktopPaginationBar">
                        <span class="small text-muted" id="msDesktopPageSummary">Halaman <?php echo (int)$msPagination['page']; ?> dari <?php echo (int)$msPagination['total_pages']; ?></span>
                        <ul class="pagination pagination-sm mb-0" id="msDesktopPaginationList"></ul>
                    </div>
                </div>

                <!-- Mobile Card List -->
                <div class="d-block d-md-none">
                    <div id="msMobileList" class="d-flex flex-column gap-2">
                        <?php if (empty($msInitialItems)): ?>
                            <div class="text-center text-muted py-4">Belum ada data multisatuan produk.</div>
                        <?php else: ?>
                            <?php foreach ($msInitialItems as $it):
                                $konvFmt = ($it['konversi_aktif'] == floor($it['konversi_aktif']))
                                    ? (string)intval($it['konversi_aktif'])
                                    : rtrim(rtrim(number_format($it['konversi_aktif'], 3, '.', ''), '0'), '.');
                            ?>
                            <div class="border rounded-3 p-2 bg-white shadow-sm">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-truncate"><?php echo htmlspecialchars($it['produk_nama']); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($it['produk_kode']); ?> &bull; <?php echo htmlspecialchars($it['nama_satuan']); ?> (×<?php echo $konvFmt; ?> <?php echo htmlspecialchars($it['satuan_default']); ?>)</div>
                                        <?php if ($it['barcode'] !== ''): ?>
                                            <div class="small text-muted">Barcode: <code><?php echo htmlspecialchars($it['barcode']); ?></code></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-end flex-shrink-0">
                                        <div class="fw-bold text-primary">Rp <?php echo number_format($it['harga_jual'], 0, ',', '.'); ?></div>
                                        <?php if ($it['is_default']): ?><span class="badge bg-success">Default</span><?php endif; ?>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-2 pt-2 border-top justify-content-end">
                                    <?php if (!$it['is_default']): ?>
                                        <a href="process_produk_satuan.php?action=set_default&id=<?php echo (int)$it['id']; ?>" class="btn btn-outline-secondary btn-sm flex-fill">Default</a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-warning btn-sm flex-fill" onclick='openEditProductUnitModal(<?php echo (int)$it["id"]; ?>, <?php echo (int)$it["produk_id"]; ?>, <?php echo json_encode($it["nama_satuan"]); ?>, <?php echo json_encode($konvFmt); ?>, <?php echo (float)$it["harga_jual"]; ?>, <?php echo json_encode($it["barcode"]); ?>)'><i class="fas fa-edit me-1"></i>Edit</button>
                                    <a href="process_produk_satuan.php?action=delete&id=<?php echo (int)$it['id']; ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus satuan produk ini?');"><i class="fas fa-trash"></i></a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3" id="msMobilePaginationBar">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="msMobilePrevBtn" <?php echo (int)$msPagination['page'] <= 1 ? 'disabled' : ''; ?>>&laquo; Prev</button>
                        <span class="small fw-semibold text-muted" id="msMobilePageSummary">Hal <?php echo (int)$msPagination['page']; ?>/<?php echo (int)$msPagination['total_pages']; ?> (<?php echo (int)$msPagination['total']; ?>)</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="msMobileNextBtn" <?php echo (int)$msPagination['page'] >= (int)$msPagination['total_pages'] ? 'disabled' : ''; ?>>Next &raquo;</button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    </div> <!-- End main-content -->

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

    <!-- Delete Product Unit Confirmation Modal -->
    <div class="modal fade" id="deleteUnitModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content" style="border: 2px solid #dc3545; border-radius: 15px;">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white; border-radius: 13px 13px 0 0;">
                    <h5 class="modal-title">
                        <i class="fas fa-trash-alt"></i> Hapus Harga Satuan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div style="font-size: 50px; color: #dc3545; margin-bottom: 15px;">
                        <i class="fas fa-balance-scale"></i>
                    </div>
                    <h6 class="mb-3">Hapus harga satuan ini?</h6>
                    <p class="text-muted mb-0" style="font-size: 12px;">
                        <i class="fas fa-info-circle"></i> Data harga satuan akan dihapus permanen
                    </p>
                </div>
                <div class="modal-footer justify-content-center" style="border-top: none;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteUnitBtn">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Set Default Confirmation Modal -->
    <div class="modal fade" id="setDefaultModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content" style="border: 2px solid #28a745; border-radius: 15px;">
                <div class="modal-header" style="background: linear-gradient(135deg, #28a745 0%, #218838 100%); color: white; border-radius: 13px 13px 0 0;">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle"></i> Satuan Default
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div style="font-size: 50px; color: #28a745; margin-bottom: 15px;">
                        <i class="fas fa-star"></i>
                    </div>
                    <h6 class="mb-3">Jadikan satuan ini sebagai default?</h6>
                    <p class="text-muted mb-0" style="font-size: 12px;">
                        <i class="fas fa-info-circle"></i> Satuan ini akan menjadi pilihan utama
                    </p>
                </div>
                <div class="modal-footer justify-content-center" style="border-top: none;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="confirmSetDefaultBtn">
                        <i class="fas fa-check"></i> Ya, Jadikan Default
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Product Unit Modal (sinkron dengan Edit Produk) -->
    <div class="modal fade" id="editProductUnitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-1"></i> Edit Satuan Produk: <span id="epuSatuanTitle"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editProductUnitForm">
                    <div class="modal-body">
                        <input type="hidden" id="epuPsId">
                        <input type="hidden" id="epuProdukId">
                        <div class="mb-3">
                            <label class="form-label">Isi / Konversi Khusus Produk Ini</label>
                            <input type="number" class="form-control" id="epuKonversi" step="0.001" min="0.001" required>
                            <small class="text-muted">Perubahan hanya berlaku untuk produk ini dan tidak mengubah produk lain.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Harga Jual (Rp)</label>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="form-control" id="epuHargaJual" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Barcode Satuan (Opsional)</label>
                            <input type="text" class="form-control" id="epuBarcode" placeholder="Kosongkan jika tidak diubah">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="epuSaveBtn">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel Multisatuan (dengan Preview & Persetujuan Konflik) -->
    <div class="modal fade mobile-management-modal" id="modalImportMultisatuan" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import Excel Multisatuan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>Unduh template resmi agar format kolom <strong>kode_barang, nama_barang, tipe_satuan, harga, jumlah_per_satuan, satuan_terkecil</strong> sesuai.</span>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="MultisatuanExcel.downloadTemplate()">
                                <i class="fas fa-download me-1"></i> Unduh Template (.xlsx)
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="msImportFileInput">Pilih File Excel (.xlsx, .xls, .csv)</label>
                        <input type="file" class="form-control" id="msImportFileInput" accept=".xlsx,.xls,.csv">
                    </div>

                    <div id="msPreviewContainer" style="display: none;">
                        <div class="mb-2" id="msPreviewSummary"></div>
                        <div class="table-responsive border rounded mb-2" style="max-height: 260px;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Baris</th>
                                        <th>Data</th>
                                        <th>Status</th>
                                        <th>Keterangan Validasi</th>
                                    </tr>
                                </thead>
                                <tbody id="msPreviewTableBody"></tbody>
                            </table>
                        </div>
                        <div class="alert alert-warning py-2 small" id="msConflictApprovalBox" style="display: none;">
                            <div class="fw-bold mb-1"><i class="fas fa-exclamation-triangle me-1"></i> Peringatan Satuan Sudah Digunakan dalam Transaksi</div>
                            <label class="form-check-label d-flex align-items-start gap-2">
                                <input type="checkbox" class="form-check-input mt-1 flex-shrink-0" id="msApproveTxConversionChk">
                                <span>Saya menyetujui perubahan nilai konversi pada satuan yang sudah pernah digunakan dalam transaksi (jika tidak dicentang, baris konflik akan dilewati/ditolak demi keamanan data).</span>
                            </label>
                        </div>
                    </div>

                    <div id="msResultContainer" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-primary fw-bold" id="msBtnCommitImport" disabled>
                        <i class="fas fa-check me-1"></i> Proses Import Data Valid
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/mobile-crud-list.js?v=<?php echo time(); ?>"></script>
    <script>
        window.POS_SATUAN_OPTIONS = <?php echo json_encode($satuanOptionsJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.POS_MULTISATUAN_STATE = <?php echo json_encode([
            'page' => (int)$msPagination['page'],
            'per_page' => (int)$msPagination['per_page'],
            'total' => (int)$msPagination['total'],
            'total_all' => (int)$msPagination['total_all'],
            'total_pages' => (int)$msPagination['total_pages'],
            'from' => (int)$msPagination['from'],
            'to' => (int)$msPagination['to'],
            'q' => $msInitialQ,
            'satuan_filter' => $msInitialSatuan,
            'sort' => $msInitialSort
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="../../assets/js/modules/products/multisatuan.js?v=20261230b"></script>
    <script src="../../assets/js/modules/products/multisatuan-excel.js?v=20261214b"></script>
</body>
</html>