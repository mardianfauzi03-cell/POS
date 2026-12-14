<?php 
session_start(); 
if (!isset($_SESSION['loggedin'])) { 
    header("Location: ../../auth/login.php"); 
    exit; 
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
// Enforce menu access - izinkan user jika memiliki akses ke menu 'products'
enforceMenuAccess($conn, 'products'); 
// Load DB config directly
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/price_calculator.php';
require_once __DIR__ . '/../../helpers/tax_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
$globalTaxSettings = getGlobalTaxSettings($conn);
$csrfToken = getCsrfToken();
// Ensure necessary columns exist (verified at most once per user session)
if (empty($_SESSION['__produk_schema_verified'])) {
    try {
        $colKb = $conn->query("SHOW COLUMNS FROM produk LIKE 'kode_bar'");
        if (!$colKb || $colKb->num_rows === 0) {
            $conn->query("ALTER TABLE produk ADD COLUMN kode_bar VARCHAR(100) UNIQUE AFTER kode");
        }
        $colKat = $conn->query("SHOW COLUMNS FROM produk LIKE 'kategori_id'");
        if (!$colKat || $colKat->num_rows === 0) {
            $conn->query("ALTER TABLE produk ADD COLUMN kategori_id INT NULL AFTER stok");
        }
        $colActive = $conn->query("SHOW COLUMNS FROM produk LIKE 'is_active'");
        if (!$colActive || $colActive->num_rows === 0) {
            $conn->query("ALTER TABLE produk ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER stok");
        }
        $_SESSION['__produk_schema_verified'] = true;
    } catch (Exception $e) {
        // silently ignore; page will still render
    }
}

if (!function_exists('getProductInitials')) {
    function getProductInitials($name) {
        $name = trim(strip_tags((string)$name));
        if (empty($name)) return 'Pr';
        $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $name);
        if (empty($clean)) return 'Pr';
        $first = mb_substr($clean, 0, 1, 'UTF-8');
        $second = mb_substr($clean, 1, 1, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . mb_strtolower($second, 'UTF-8');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Produk - POS Toko Beras</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
    <!-- Common CSS -->
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/barcode-scanner.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/products/products.css?v=<?php echo time(); ?>" rel="stylesheet">
    <link href="../../assets/css/modules/mobile-management.css?v=<?php echo time(); ?>" rel="stylesheet">
</head>
<body class="font-aria-readable">
    <!-- Sidebar -->
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <?php
        // Ambil kategori untuk filter desktop & pills mobile
        $categories_list = [];
        $res_kat_filter = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
        if ($res_kat_filter) {
            while ($k_filter = $res_kat_filter->fetch_assoc()) {
                $categories_list[] = $k_filter;
            }
        }
        $selected_kategori = isset($_GET['kategori_filter']) ? (string)$_GET['kategori_filter'] : '';

        // Siapkan kondisi pencarian & filter
        $whereConditions = array();
        if (isset($_GET['q']) && $_GET['q'] !== '') {
            $q = $conn->real_escape_string($_GET['q']);
            $whereConditions[] = "(p.kode LIKE '%$q%' OR p.kode_bar LIKE '%$q%' OR p.nama LIKE '%$q%' OR k.nama LIKE '%$q%')";
        }
        if ($selected_kategori !== '') {
            $kategori_id = (int)$selected_kategori;
            $whereConditions[] = "p.kategori_id = $kategori_id";
        }
        if (isset($_GET['status_filter']) && $_GET['status_filter'] !== '') {
            $st = (int)$_GET['status_filter'];
            $whereConditions[] = "p.is_active = $st";
        }

        $where = "";
        if (!empty($whereConditions)) {
            $where = "WHERE " . implode(" AND ", $whereConditions);
        }

        // Ordering berdasarkan parameter sort
        $orderBy = "p.id DESC"; // Default: terbaru
        $sort = isset($_GET['sort']) ? $_GET['sort'] : 'terbaru';
        if ($sort === 'nama') {
            $orderBy = "p.nama ASC";
        } elseif ($sort === 'nama_desc') {
            $orderBy = "p.nama DESC";
        } elseif ($sort === 'kategori') {
            $orderBy = "k.nama ASC, p.nama ASC";
        } elseif ($sort === 'stok_desc') {
            $orderBy = "p.stok DESC";
        } elseif ($sort === 'stok_asc') {
            $orderBy = "p.stok ASC";
        } elseif ($sort === 'harga_desc') {
            $orderBy = "p.harga_jual DESC";
        } elseif ($sort === 'harga_asc') {
            $orderBy = "p.harga_jual ASC";
        }

        $sql = "SELECT p.*, k.nama as kategori_nama FROM produk p LEFT JOIN kategori k ON p.kategori_id = k.id $where ORDER BY $orderBy";
        $result = $conn->query($sql);
        $products = [];
        if ($result && $result->num_rows > 0) {
            while ($r = $result->fetch_assoc()) {
                $products[] = $r;
            }
        }

        $count = 0;
        $rc = $conn->query("SELECT COUNT(*) AS cnt FROM produk");
        if ($rc && ($rowc = $rc->fetch_assoc())) { $count = (int)$rowc['cnt']; }

        $pageAlert = $_SESSION['alert'] ?? null;
        if ($pageAlert) {
            unset($_SESSION['alert']);
        }
        ?>

        <!-- ======================================================== -->
        <!-- TAMPILAN KHUSUS DESKTOP (Tabel Lengkap Tidak Berubah)    -->
        <!-- ======================================================== -->
        <div class="desktop-product-view d-none d-md-block">
            <!-- Top Navbar (Desktop Only) -->
            <nav class="desktop-top-navbar" id="desktopTopNavbar">
                <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h2>Manajemen Produk</h2>
                <div class="top-info">
                    <span>Selamat datang, <?php echo $_SESSION['username']; ?>!</span>
                </div>
            </nav>

            <div class="container mt-4">
                <!-- Alert Display -->
                <?php if ($pageAlert): ?>
                    <div class="alert alert-<?php echo $pageAlert['type'] === 'danger' ? 'danger' : ($pageAlert['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show" role="alert">
                        <i class="fas fa-<?php echo $pageAlert['type'] === 'danger' ? 'exclamation-circle' : ($pageAlert['type'] === 'success' ? 'check-circle' : 'info-circle'); ?>"></i>
                        <?php echo $pageAlert['message']; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <h2>Daftar Produk</h2>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-success" id="btnExportExcel" onclick="exportDataBarang()" title="Ekspor seluruh atau data hasil filter ke file Excel (.xlsx)">
                            <i class="fas fa-file-excel me-1"></i> Export Excel
                        </button>
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalImportExcel" title="Import data barang dari file Excel (.xlsx, .xls, .csv)">
                            <i class="fas fa-file-import me-1"></i> Import Excel
                        </button>
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalTambahProduk">
                            <i class="fa fa-plus me-1"></i> Tambah Produk
                        </button>
                        <a href="bundles.php" class="btn btn-warning text-dark fw-semibold">
                            <i class="fas fa-boxes-stacked me-1"></i> Paket Bundling
                        </a>
                        <a href="price_labels.php" class="btn btn-info text-white fw-semibold">
                            <i class="fas fa-tags me-1"></i> Label Harga
                        </a>
                    </div>
                </div>

                <!-- Pencarian Produk Desktop -->
                <form class="mb-3" method="get" action="">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-3">
                            <div class="input-group">
                                <input type="text" class="form-control" id="productSearchInput" name="q" placeholder="Cari kode, barcode, atau nama barang..." value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>">
                                <button type="button" class="btn btn-outline-primary btn-barcode-scan" id="btnScanProductSearch" data-barcode-target="#productSearchInput" data-barcode-autosubmit="true" title="Scan Barcode Kamera HP">
                                    <i class="fas fa-camera"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" name="kategori_filter" id="kategoriFilter">
                                <option value="">-- Semua Kategori --</option>
                                <?php
                                foreach ($categories_list as $k_filter) {
                                    $selected = ($k_filter['id'] == $selected_kategori) ? 'selected' : '';
                                    echo "<option value='" . $k_filter['id'] . "' $selected>" . htmlspecialchars($k_filter['nama']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" name="sort" id="sortProduk">
                                <option value="terbaru" <?php echo (!isset($_GET['sort']) || $_GET['sort'] === 'terbaru') ? 'selected' : ''; ?>>Terbaru</option>
                                <option value="nama" <?php echo isset($_GET['sort']) && $_GET['sort'] === 'nama' ? 'selected' : ''; ?>>Nama A-Z</option>
                                <option value="kategori" <?php echo isset($_GET['sort']) && $_GET['sort'] === 'kategori' ? 'selected' : ''; ?>>Kategori</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100"><i class="fa fa-search"></i> Cari</button>
                        </div>
                    </div>
                </form>

                <div class='mb-3'><span class='badge bg-info'>Jumlah Produk: <?php echo $count; ?></span></div>

                <div class="table-responsive" style="max-height: 600px; overflow-y: auto; position: relative; border-radius: 8px;">
                    <table class="table product-table" style="width: 100%; table-layout: auto; margin-bottom: 0;">
                        <thead style="position: sticky; top: 0; z-index: 10;">
                            <tr>
                                <th style="min-width: 80px;">Kode</th>
                                <th style="min-width: 120px;">Barcode</th>
                                <th style="min-width: 200px;">Nama</th>
                                <th style="min-width: 120px;">Kategori</th>
                                <th style="min-width: 80px;">Satuan</th>
                                <th style="min-width: 120px;">Harga Beli (Rp)</th>
                                <th style="min-width: 120px;">Harga Jual (Rp)</th>
                                <th style="min-width: 60px;">Stok</th>
                                <th style="min-width: 150px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if ($result === false) {
                                echo "<tr><td colspan='9' class='text-center text-danger'>Terjadi kesalahan query: " . htmlspecialchars($conn->error) . "</td></tr>";
                            } elseif (!empty($products)) {
                                foreach ($products as $row) {
                                    $id = (int)$row['id'];
                                    $is_active = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                                    ?>
                                    <tr id="row-<?php echo $id; ?>">
                                        <td><?php echo htmlspecialchars($row["kode"]); ?></td>
                                        <td><?php echo htmlspecialchars($row["kode_bar"] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($row["nama"]); ?></td>
                                        <td><?php echo htmlspecialchars($row["kategori_nama"] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row["satuan_default"] ?? '-'); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_beli"], 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($row["harga_jual"], 0, ',', '.'); ?></td>
                                    <td><?php echo $row["stok"]; ?></td>
                                    <td class="text-nowrap">
                                        <div class="btn-group mb-1">
                                            <a class="btn btn-warning btn-sm" href="edit_product.php?id=<?php echo $id; ?>" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button type="button" class="btn btn-danger btn-sm" onclick="hapusProduk(<?php echo $id; ?>)" title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                        <button
                                            type="button"
                                            class="btn btn-sm px-2 py-1 text-nowrap <?php echo $is_active ? 'btn-outline-success' : 'btn-outline-secondary'; ?>"
                                            style="font-size: 0.75rem;"
                                            onclick="toggleStatusProduk(<?php echo $id; ?>, <?php echo $is_active ? 0 : 1; ?>, '<?php echo htmlspecialchars(addslashes($row['nama'])); ?>')"
                                            title="<?php echo $is_active ? 'Nonaktifkan produk' : 'Aktifkan produk'; ?>"
                                        >
                                            <i class="fas <?php echo $is_active ? 'fa-toggle-on' : 'fa-toggle-off'; ?> me-1"></i>
                                            <?php echo $is_active ? 'Aktif' : 'Nonaktif'; ?>
                                        </button>
                                    </td>
                                </tr>
                                <tr id="edit-row-<?php echo $id; ?>" class="d-none">
                                    <td colspan="9" style="background-color: #f8f9fa; padding: 1rem;">
                                        <form method="post" action="update_product_inline.php" class="form-edit-produk" data-product-id="<?php echo $id; ?>">
                                            <input type="hidden" name="id" value="<?php echo $id; ?>">
                                            
                                            <h6 class="mb-2" style="font-size: 0.95rem;"><i class="fas fa-edit"></i> Edit Produk</h6>
                                            <div class="row g-2">
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kode</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="text" class="form-control form-control-sm" name="kode" value="<?php echo htmlspecialchars($row['kode']); ?>" required>
                                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoGenerateProductCode(this)" title="Buat kode otomatis">Auto</button>
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                                                    <input type="text" class="form-control form-control-sm" name="nama" value="<?php echo htmlspecialchars($row['nama']); ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                                                    <input type="text" class="form-control form-control-sm" name="kode_bar" value="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kategori</label>
                                                    <div class="input-group input-group-sm">
                                                        <select class="form-control form-control-sm" name="kategori_id" id="kategoriSelectEdit<?php echo $id; ?>">
                                                            <option value="">-- Pilih --</option>
                                                            <?php
                                                            $res_kat = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
                                                            if ($res_kat) {
                                                                while ($k = $res_kat->fetch_assoc()) {
                                                                    $selected = ($k['id'] == $row['kategori_id']) ? 'selected' : '';
                                                                    echo "<option value='" . $k['id'] . "' $selected>" . htmlspecialchars($k['nama']) . "</option>";
                                                                }
                                                            }
                                                            ?>
                                                        </select>
                                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openTambahKategoriModal('kategoriSelectEdit<?php echo $id; ?>')" title="Tambah kategori">
                                                            <i class="fas fa-plus"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row g-2 mt-1">
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Beli</label>
                                                    <input type="number" step="0.01" class="form-control form-control-sm harga-beli-input" name="harga_beli" value="<?php echo rtrim(rtrim(number_format($row['harga_beli'], 2, '.', ''), '0'), '.'); ?>" required data-product-id="<?php echo $id; ?>" onchange="updatePricePerKgDisplay(<?php echo $id; ?>)">
                                                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                                                    <small id="hargaPerKgEdit<?php echo $id; ?>" class="text-info d-block mt-1" style="font-style: italic; display: none;"></small>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Jual</label>
                                                    <input type="number" step="0.01" class="form-control form-control-sm harga-jual-input" name="harga_jual" value="<?php echo rtrim(rtrim(number_format($row['harga_jual'], 2, '.', ''), '0'), '.'); ?>" required data-product-id="<?php echo $id; ?>">
                                                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Stok</label>
                                                    <input type="number" class="form-control form-control-sm" name="stok" value="<?php echo $row['stok']; ?>" required>
                                                </div>
                                            </div>

                                            <script>
                                            // Initialize harga per kg display on page load
                                            document.addEventListener('DOMContentLoaded', function() {
                                                updatePricePerKgDisplay(<?php echo $id; ?>);
                                            });
                                            </script>
                                            
                                            <!-- Multi Satuan Section - Kasir Pintar Style -->
                                            <h6 class="border-bottom pb-1 mb-2 mt-2" style="font-size: 0.95rem;"><i class="fas fa-balance-scale"></i> Multi Satuan</h6>
                                            
                                            <!-- Satuan Terkecil -->
                                            <div class="card mb-2">
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box"></i> Satuan Terkecil</h6>
                                                    <div class="row g-2">
                                                        <div class="col-md-9">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan <span class="text-danger">*</span></label>
                                                            <select class="form-control form-control-sm satuanTerkecilSelectEdit" data-product-id="<?php echo $id; ?>" onchange="updateSatuanTerkecilDisplayEdit(<?php echo $id; ?>)">
                                                                <option value="">-- Pilih Satuan --</option>
                                                                <?php
                                                                $res_satuan = $conn->query("SELECT id, nama_satuan FROM satuan ORDER BY nama_satuan");
                                                                $current_satuan = $row['satuan_default'] ?? 'pcs';
                                                                if ($res_satuan) {
                                                                    while ($sat = $res_satuan->fetch_assoc()) {
                                                                        $selected = ($sat['nama_satuan'] === $current_satuan) ? 'selected' : '';
                                                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "' $selected>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                                                    }
                                                                }
                                                                ?>
                                                            </select>
                                                            <!-- Hidden input to capture selected satuan for form submission -->
                                                            <input type="hidden" name="satuan_default" class="hiddenSatuanDefaultEdit" data-product-id="<?php echo $id; ?>" value="<?php echo htmlspecialchars($current_satuan); ?>">
                                                            <small class="text-muted d-block" style="font-size: 0.75rem;">Unit dasar stok</small>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                                                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalTambahSatuan" style="font-size: 0.8rem;">
                                                                <i class="fas fa-plus"></i> Satuan Baru
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="row g-2 mt-2">
                                                        <div class="col-md-12">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode Satuan (Opsional)</label>
                                                            <input type="text" class="form-control form-control-sm satuanTerkecilBarcodeEdit" placeholder="Barcode untuk satuan terkecil" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                    </div>
                                                    <div class="alert alert-success mt-2 mb-0 py-2" style="font-size: 0.8rem;">
                                                        <i class="fas fa-check-circle"></i> Harga: <strong><span id="labelSatuanTerkecilEdit<?php echo $id; ?>">pcs</span></strong> = Harga Jual
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Form Tambah Satuan Konversi Inline -->
                                            <div class="card mb-2">
                                                <div class="card-header bg-light py-1">
                                                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-plus-circle"></i> Satuan Konversi</h6>
                                                </div>
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <div class="row g-2">
                                                        <div class="col-md-4">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                                                            <input type="text" class="form-control form-control-sm inputNamaSatuanEdit" placeholder="Dus, Karton" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                                                            <input type="text" class="form-control form-control-sm inputBarcodeSatuanEdit" placeholder="Scan" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Jml</label>
                                                            <input type="number" class="form-control form-control-sm inputJumlahKonversiEdit" placeholder="12" min="1" step="1" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga</label>
                                                            <input type="number" class="form-control form-control-sm inputHargaSatuanEdit" placeholder="Auto" step="0.01" data-product-id="<?php echo $id; ?>">
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                                                            <button type="button" class="btn btn-primary btn-sm w-100" onclick="simpanSatuanKonversiEdit(<?php echo $id; ?>)" style="font-size: 0.8rem;">
                                                                <i class="fas fa-plus"></i> Tambah
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Tabel Satuan -->
                                            <div class="card">
                                                <div class="card-header bg-light py-1">
                                                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-layer-group"></i> Daftar Satuan</h6>
                                                </div>
                                                <div class="card-body" style="padding: 0.75rem;">
                                                    <div class="table-responsive">
                                                        <table class="table table-sm product-table mb-0" id="tableSatuanEditKP<?php echo $id; ?>" style="font-size: 0.85rem; border: none;">
                                                            <thead class="table-light" style="background: #f8f9fa;">
                                                                <tr>
                                                                    <th width="25%">Satuan</th>
                                                                    <th width="12%">Jml</th>
                                                                    <th width="18%">Harga</th>
                                                                    <th width="18%">Barcode</th>
                                                                    <th width="12%">Default</th>
                                                                    <th width="15%">Aksi</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="tbodySatuanEditKP<?php echo $id; ?>">
                                                                <?php
                                                                $sql_ps = "SELECT ps.*, s.id as satuan_id, s.nama_satuan, s.konversi,
                                                                                  COALESCE(ps.konversi_override, s.konversi, 1) AS konversi_aktif
                                                                          FROM produk_satuan ps 
                                                                          JOIN satuan s ON ps.satuan_id = s.id 
                                                                          WHERE ps.produk_id = $id 
                                                                          ORDER BY ps.is_default DESC, COALESCE(ps.konversi_override, s.konversi, 1) ASC, s.nama_satuan";
                                                                $result_ps = $conn->query($sql_ps);
                                                                if ($result_ps && $result_ps->num_rows > 0) {
                                                                    while ($row_ps = $result_ps->fetch_assoc()) {
                                                                        $konvAktif = (float)($row_ps['konversi_aktif'] ?? 1);
                                                                        if ($konvAktif <= 0) $konvAktif = 1.0;
                                                                        $konvDisp = ($konvAktif == floor($konvAktif)) ? (string)intval($konvAktif) : rtrim(rtrim(number_format($konvAktif, 3, '.', ''), '0'), '.');
                                                                        echo "<tr>";
                                                                        echo "<td><strong>" . htmlspecialchars($row_ps['nama_satuan']) . "</strong></td>";
                                                                        echo "<td>" . $konvDisp . " pcs</td>";
                                                                        echo "<td>";
                                                                        if ($row_ps['is_default']) {
                                                                            echo "<input type='number' class='form-control form-control-sm' style='max-width:120px;' value='" . intval($row_ps['harga_jual']) . "' readonly>";
                                                                        } else {
                                                                            // Non-default: show price with edit button
                                                                            $hargaDisplay = number_format($row_ps['harga_jual'], 0, ',', '.');
                                                                            echo "<span style='display:flex; gap:6px; align-items:center;'>";
                                                                            echo "<span>Rp " . $hargaDisplay . "</span>";
                                                                            echo "<button type=\"button\" class=\"btn btn-sm btn-warning\" onclick=\"editHargaSatuanModal(" . $row_ps['id'] . ", " . $id . ", " . $row_ps['satuan_id'] . ", " . $row_ps['harga_jual'] . ", " . $konvAktif . ", '" . htmlspecialchars($row_ps['nama_satuan'], ENT_QUOTES, 'UTF-8') . "')\" title=\"Edit harga & konversi\"><i class=\"fas fa-edit\"></i></button>";
                                                                            echo "</span>";
                                                                        }
                                                                        echo "</td>";
                                                                        echo "<td><code>" . ($row_ps['barcode'] ? htmlspecialchars($row_ps['barcode']) : '-') . "</code></td>";
                                                                        echo "<td class='text-center'>";
                                                                        if ($row_ps['is_default']) {
                                                                            echo "<span class='badge bg-success'>✓ Default</span>";
                                                                        } else {
                                                                            echo "<button type='button' class='btn btn-sm btn-outline-secondary' onclick='setDefaultSatuanEditKP(" . $row_ps['id'] . ", " . $id . ")'>Set Default</button>";
                                                                        }
                                                                        echo "</td>";
                                                                        echo "<td class='text-center'><button type='button' class='btn btn-sm btn-danger' onclick='hapusSatuanEditKP(" . $row_ps['id'] . ", " . $id . ")'><i class='fas fa-trash'></i></button></td>";
                                                                        echo "</tr>";
                                                                    }
                                                                } else {
                                                                    echo "<tr><td colspan='6' class='text-center text-muted'><em style='font-size: 0.8rem;'>Kosong</em></td></tr>";
                                                                }
                                                                $result_ps->free();
                                                                ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mt-2 d-flex justify-content-end">
                                                <button type="submit" class="btn btn-success btn-sm" style="font-size: 0.85rem;">
                                                    <i class="fas fa-save"></i> Simpan Satuan
                                                </button>
                                            </div>

                                            <div class="mt-2">
                                                <button type="submit" class="btn btn-success btn-sm me-2 btn-submit-edit" data-product-id="<?php echo $id; ?>" style="font-size: 0.85rem;">
                                                    <i class="fa fa-save"></i> Simpan
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleEdit(<?php echo $id; ?>)" style="font-size: 0.85rem;">
                                                    <i class="fa fa-times"></i> Batal
                                                </button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo "<tr><td colspan='9' class='text-center'>Tidak ada produk</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
            </div> <!-- /.container -->
        </div> <!-- /.desktop-product-view -->

        <!-- ======================================================== -->
        <!-- TAMPILAN KHUSUS MOBILE (Kasir Pintar Style - POS Colors) -->
        <!-- ======================================================== -->
        <div class="mobile-product-layout d-block d-md-none" id="mobileProductLayout">
            <!-- Top Header (Mobile - Kasir Pintar Style) -->
            <header class="mobile-prod-header">
                <div class="mobile-head-left">
                    <a href="../../index.php" class="mobile-head-btn" title="Kembali ke Dashboard">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <button type="button" class="mobile-head-btn" onclick="toggleSidebarMenuMobile()" title="Buka Menu Sidebar" aria-label="Buka Menu Sidebar">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1 class="mobile-head-title">Barang</h1>
                </div>
                <div class="dropdown">
                    <button class="mobile-head-btn no-caret dropdown-toggle" type="button" id="mobileMenuMore" data-bs-toggle="dropdown" aria-expanded="false" title="Menu Lainnya">
                        <i class="fas fa-ellipsis-v"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="mobileMenuMore" style="border-radius: 10px; font-size: 14px;">
                        <li><a class="dropdown-item py-2" href="javascript:void(0)" onclick="toggleSidebarMenuMobile()"><i class="fas fa-bars me-2 text-primary"></i> Menu Utama (Sidebar)</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item py-2" href="price_labels.php"><i class="fas fa-tags me-2 text-info"></i> Cetak Label Harga</a></li>
                        <li><a class="dropdown-item py-2" href="javascript:void(0)" onclick="exportDataBarang()"><i class="fas fa-file-excel me-2 text-success"></i> Export Excel</a></li>
                        <li><a class="dropdown-item py-2" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#modalImportExcel"><i class="fas fa-file-import me-2 text-primary"></i> Import Excel</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item py-2" href="products.php"><i class="fas fa-sync-alt me-2 text-secondary"></i> Muat Ulang Halaman</a></li>
                    </ul>
                </div>
            </header>

            <!-- Alert Display Mobile -->
            <?php if ($pageAlert): ?>
                <div class="px-3 pt-2">
                    <div class="alert alert-<?php echo $pageAlert['type'] === 'danger' ? 'danger' : ($pageAlert['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show py-2 mb-0" role="alert" style="font-size: 13px;">
                        <i class="fas fa-<?php echo $pageAlert['type'] === 'danger' ? 'exclamation-circle' : ($pageAlert['type'] === 'success' ? 'check-circle' : 'info-circle'); ?> me-1"></i>
                        <?php echo $pageAlert['message']; ?>
                        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Toolbar: Filter, Urutkan, Pencarian, Barcode -->
            <div class="mobile-toolbar">
                <button type="button" class="btn-mobile-tool <?php echo (!empty($selected_kategori) || (isset($_GET['status_filter']) && $_GET['status_filter'] !== '')) ? 'active' : ''; ?>" data-bs-toggle="modal" data-bs-target="#modalMobileFilter" title="Filter Produk">
                    <i class="fas fa-filter"></i>
                    <?php if (!empty($selected_kategori) || (isset($_GET['status_filter']) && $_GET['status_filter'] !== '')): ?>
                        <span class="filter-active-dot"></span>
                    <?php endif; ?>
                </button>

                <button type="button" class="btn-mobile-tool <?php echo (isset($_GET['sort']) && $_GET['sort'] !== 'terbaru') ? 'active' : ''; ?>" data-bs-toggle="modal" data-bs-target="#modalMobileSort" title="Urutkan Produk">
                    <i class="fas fa-sort-amount-down-alt"></i>
                </button>

                <div class="mobile-search-input-wrapper">
                    <i class="fas fa-search mobile-search-icon"></i>
                    <input type="text" class="mobile-search-input" id="mobileProductSearch" placeholder="Cari nama atau kode barang" value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>" autocomplete="off">
                    <button type="button" class="mobile-search-clear" id="btnMobileSearchClear" title="Hapus"><i class="fas fa-times"></i></button>
                </div>

                <button type="button" class="btn-mobile-tool btn-mobile-barcode" id="btnMobileBarcodeScan" title="Scan Barcode Kamera">
                    <i class="fas fa-barcode"></i>
                </button>
            </div>

            <!-- Pills Kategori yang dapat digeser secara horizontal -->
            <div class="mobile-category-scroll" id="mobileCategoryScroll">
                <a href="javascript:void(0)" class="mobile-pill <?php echo empty($selected_kategori) ? 'active' : ''; ?>" data-kategori-id="" onclick="filterKategoriMobile('')">
                    Semua item
                </a>
                <?php foreach ($categories_list as $kat): ?>
                    <a href="javascript:void(0)" class="mobile-pill <?php echo ($selected_kategori == $kat['id']) ? 'active' : ''; ?>" data-kategori-id="<?php echo $kat['id']; ?>" onclick="filterKategoriMobile('<?php echo $kat['id']; ?>')">
                        <?php echo htmlspecialchars($kat['nama']); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Daftar Item Produk (Card / Row Layout) -->
            <div class="mobile-product-list" id="mobileProductList">
                <?php if (!empty($products)): ?>
                    <?php foreach ($products as $row): 
                        $id = (int)$row['id'];
                        $is_active = isset($row['is_active']) ? ((int)$row['is_active'] === 1) : true;
                        $initials = getProductInitials($row['nama']);
                        $stokVal = (float)$row['stok'];
                        $stock_class = '';
                        if ($stokVal <= 0) {
                            $stock_class = 'stock-empty';
                        } elseif ($stokVal <= 5) {
                            $stock_class = 'stock-warning';
                        }
                        $codeDisplay = !empty($row['kode_bar']) ? $row['kode_bar'] : $row['kode'];
                    ?>
                    <div class="mobile-prod-item"
                         id="mobile-item-<?php echo $id; ?>"
                         data-id="<?php echo $id; ?>"
                         data-nama="<?php echo htmlspecialchars($row['nama']); ?>"
                         data-kode="<?php echo htmlspecialchars($row['kode']); ?>"
                         data-barcode="<?php echo htmlspecialchars($row['kode_bar'] ?? ''); ?>"
                         data-kategori="<?php echo htmlspecialchars($row['kategori_nama'] ?? '-'); ?>"
                         data-kategori-id="<?php echo $row['kategori_id'] ?? ''; ?>"
                         data-satuan="<?php echo htmlspecialchars($row['satuan_default'] ?? 'pcs'); ?>"
                         data-stok="<?php echo $row['stok']; ?>"
                         data-harga-beli="<?php echo $row['harga_beli']; ?>"
                         data-harga-jual="<?php echo $row['harga_jual']; ?>"
                         data-is-active="<?php echo $is_active ? '1' : '0'; ?>"
                         onclick="openMobileActionSheet(this)">
                        <div class="prod-avatar"><?php echo htmlspecialchars($initials); ?></div>
                        <div class="prod-info">
                            <div class="prod-title"><?php echo htmlspecialchars($row['nama']); ?></div>
                            <div class="prod-code">
                                <?php echo htmlspecialchars($codeDisplay); ?>
                                <?php if (!empty($row['kategori_nama'])): ?> &bull; <?php echo htmlspecialchars($row['kategori_nama']); ?><?php endif; ?>
                            </div>
                            <div class="d-flex flex-wrap gap-1 align-items-center">
                                <span class="badge-hrg-dasar">Beli Rp <?php echo number_format($row['harga_beli'], 0, ',', '.'); ?></span>
                                <?php if (!$is_active): ?>
                                    <span class="badge bg-secondary" style="font-size: 10px;">Nonaktif</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="prod-meta-right">
                            <div class="prod-stock <?php echo $stock_class; ?>"><?php echo number_format($row['stok'], 0, ',', '.') . ' ' . htmlspecialchars($row['satuan_default'] ?? 'pcs'); ?></div>
                            <div class="prod-price">Rp <?php echo number_format($row['harga_jual'], 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="mobile-empty-state" id="mobileEmptyState" style="<?php echo empty($products) ? 'display:block;' : 'display:none;'; ?>">
                    <i class="fas fa-box-open"></i>
                    <h6>Tidak ada produk ditemukan</h6>
                    <p class="small text-muted">Coba ubah kata kunci pencarian atau pilih kategori lain.</p>
                </div>
            </div>

            <!-- Tombol Bawah Melayang (Tambah Barang) -->
            <div class="mobile-bottom-bar">
                <button type="button" class="btn-tambah-barang-mobile" data-bs-toggle="modal" data-bs-target="#modalTambahProduk">
                    <i class="fas fa-plus"></i> Tambah Barang
                </button>
            </div>
        </div> <!-- /.mobile-product-layout -->
    </div>

    <!-- Modal Tambah Kategori Global -->
    <div class="modal fade" id="modalTambahKategoriGlobal" tabindex="-1" aria-labelledby="modalTambahKategoriLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalTambahKategoriLabel">
                        <i class="fas fa-folder-plus"></i> Tambah Kategori Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formTambahKategori">
                        <div class="mb-3">
                            <label for="namaKategoriBaru" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="namaKategoriBaru" placeholder="Masukkan nama kategori" required>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsiKategoriBaru" class="form-label">Deskripsi (Opsional)</label>
                            <textarea class="form-control" id="deskripsiKategoriBaru" rows="2" placeholder="Deskripsi kategori"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="simpanKategoriBaru()">
                        <i class="fas fa-save"></i> Simpan Kategori
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Produk -->
        <div class="modal fade mobile-management-modal" id="modalTambahProduk" tabindex="-1" aria-labelledby="modalTambahProdukLabel" aria-hidden="true">
      <div class="modal-dialog modal-lg" style="max-width: 700px;">
                <div class="modal-content font-aria-readable">
          <div class="modal-header">
            <h5 class="modal-title" id="modalTambahProdukLabel">Tambah Produk</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form method="post" action="add_product.php" id="formTambahProduk">
          <div class="modal-body" style="padding: 1rem;">
            <h6 class="border-bottom pb-1 mb-2" style="font-size: 0.95rem;"><i class="fas fa-box"></i> Data Produk</h6>
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kode <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control form-control-sm" name="kode" id="kodeTambahProduk" placeholder="BR001" required>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoGenerateProductCode(this)" title="Buat kode otomatis">Auto</button>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama Produk <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="nama" placeholder="Beras Premium" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control form-control-sm" name="barcode" id="barcodeTambahProduk" placeholder="Barcode">
                        <button type="button" class="btn btn-outline-secondary btn-sm btn-barcode-scan" data-barcode-target="#barcodeTambahProduk" title="Scan Barcode Kamera"><i class="fas fa-camera"></i></button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoGenerateProductBarcode(this)" title="Buat barcode otomatis">Auto</button>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Kategori</label>
                    <div class="input-group input-group-sm">
                        <select class="form-control form-control-sm" name="kategori_id" id="kategoriSelectTambah">
                            <option value="">-- Pilih Kategori --</option>
                            <?php
                            $res = $conn->query("SELECT id, nama FROM kategori WHERE is_active = 1 ORDER BY nama");
                            if ($res) {
                                while ($k = $res->fetch_assoc()) {
                                    echo "<option value='" . $k['id'] . "'>" . htmlspecialchars($k['nama']) . "</option>";
                                }
                            }
                            ?>
                        </select>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openTambahKategoriModal('kategoriSelectTambah')" title="Tambah kategori">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Beli <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm" name="harga_beli" id="hargaBeliTambah" placeholder="0" step="0.01" required oninput="updateTambahProductTaxPreview()">
                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga Jual <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <input type="number" class="form-control form-control-sm" name="harga_jual" id="hargaJualTambah" placeholder="0" step="0.01" required>
                        <button type="button" class="btn btn-outline-success" onclick="applyTambahDefaultSellFromTax()" title="Gunakan Modal + Pajak">Modal+Pjk</button>
                    </div>
                    <small class="text-muted d-block" style="font-size: 0.75rem;">per pcs/kg</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Stok <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm" name="stok" placeholder="0" required>
                </div>
            </div>
            <div class="row g-2 mt-1 p-2 rounded border bg-light mx-0">
                <div class="col-md-4">
                    <label class="form-label small mb-1">Pajak Modal</label>
                    <select class="form-select form-select-sm" name="pajak_pembelian_mode" id="tambahPajakBeliMode" onchange="updateTambahProductTaxPreview()">
                        <option value="inherit">Ikut Global (<?php echo $globalTaxSettings['pajak_pembelian_aktif'] ? number_format((float)$globalTaxSettings['pajak_pembelian_persen'], 2) . '%' : 'Nonaktif'; ?>)</option>
                        <option value="custom">Khusus (%)</option>
                        <option value="exempt">Bebas Pajak</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Tarif Modal %</label>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="pajak_pembelian_persen" id="tambahPajakBeliPersen" placeholder="Global" oninput="updateTambahProductTaxPreview()">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Pajak Penjualan</label>
                    <select class="form-select form-select-sm" name="pajak_penjualan_mode" id="tambahPajakJualMode">
                        <option value="inherit">Ikut Kat/Global</option>
                        <option value="custom">Khusus (%)</option>
                        <option value="exempt">Bebas Pajak</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Tarif Jual %</label>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="pajak_penjualan_persen" placeholder="Global">
                </div>
                <div class="col-12">
                    <small class="text-muted" id="tambahProductTaxPreview"></small>
                </div>
            </div>
            <script>
            window.POS_GLOBAL_TAX_ADD = <?php echo json_encode($globalTaxSettings); ?>;
            function calcTambahModalAfterTax() {
                const inp = parseFloat(document.getElementById('hargaBeliTambah')?.value || 0) || 0;
                const mode = document.getElementById('tambahPajakBeliMode')?.value || 'inherit';
                const customPct = parseFloat(document.getElementById('tambahPajakBeliPersen')?.value || 0) || 0;
                const g = window.POS_GLOBAL_TAX_ADD || {};
                let rate = 0;
                if (mode === 'custom') rate = customPct;
                else if (mode === 'inherit' && Number(g.pajak_pembelian_aktif) === 1) rate = parseFloat(g.pajak_pembelian_persen || 0) || 0;
                const isIncl = Number(g.pajak_pembelian_inklusif) === 1;
                if (rate <= 0) return { tax: 0, post: inp, rate: 0 };
                if (isIncl) {
                    const pre = Math.round((inp / (1 + rate / 100)) * 100) / 100;
                    return { tax: Math.round((inp - pre) * 100) / 100, post: inp, rate: rate };
                }
                const tax = Math.round((inp * (rate / 100)) * 100) / 100;
                return { tax: tax, post: Math.round((inp + tax) * 100) / 100, rate: rate };
            }
            function updateTambahProductTaxPreview() {
                const el = document.getElementById('tambahProductTaxPreview');
                if (!el) return;
                const r = calcTambahModalAfterTax();
                el.innerHTML = 'Pajak Modal (' + r.rate + '%): <strong>Rp ' + r.tax.toLocaleString('id-ID') + '</strong> &bull; Modal Efektif / Harga Jual Default: <strong class="text-success">Rp ' + r.post.toLocaleString('id-ID') + '</strong>';
            }
            function applyTambahDefaultSellFromTax() {
                const r = calcTambahModalAfterTax();
                const el = document.getElementById('hargaJualTambah');
                if (el && r.post > 0) el.value = r.post;
            }
            </script>

            <!-- Multisatuan Section - Kasir Pintar Style -->
            <h6 class="border-bottom pb-1 mb-2 mt-2" style="font-size: 0.95rem;"><i class="fas fa-balance-scale"></i> Multi Satuan</h6>
            
            <!-- Satuan Terkecil -->
            <div class="card mb-2">
                <div class="card-body" style="padding: 0.75rem;">
                    <h6 class="mb-2" style="font-size: 0.9rem;"><i class="fas fa-box"></i> Satuan Terkecil</h6>
                    <div class="row g-2">
                        <div class="col-md-9">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Pilih Satuan <span class="text-danger">*</span></label>
                            <select class="form-control form-control-sm" id="satuanTerkecilSelect" name="satuan_terkecil_nama" onchange="updateSatuanTerkecilDisplay()">
                                <option value="">-- Pilih atau Ketik Satuan Baru --</option>
                                <?php
                                $res_satuan = $conn->query("SELECT id, nama_satuan FROM satuan ORDER BY nama_satuan");
                                if ($res_satuan) {
                                    while ($sat = $res_satuan->fetch_assoc()) {
                                        echo "<option value='" . htmlspecialchars($sat['nama_satuan']) . "'>" . htmlspecialchars($sat['nama_satuan']) . "</option>";
                                    }
                                }
                                ?>
                            </select>
                            <small class="text-muted d-block" style="font-size: 0.75rem;">Unit dasar stok</small>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                            <button type="button" class="btn btn-sm btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#modalTambahSatuan" style="font-size: 0.8rem;">
                                <i class="fas fa-plus"></i> Satuan Baru
                            </button>
                        </div>
                    </div>
                    <div class="row g-2 mt-2">
                        <div class="col-md-12">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode Satuan (Opsional)</label>
                            <input type="text" class="form-control form-control-sm" id="satuanTerkecilBarcode" placeholder="Barcode untuk satuan terkecil">
                        </div>
                    </div>
                    <div class="alert alert-success mt-2 mb-0 py-2" style="font-size: 0.8rem;">
                        <i class="fas fa-check-circle"></i> Harga: <strong><span id="labelSatuanTerkecil">pcs</span></strong> = Harga Jual
                    </div>
                </div>
            </div>

            <!-- Form Tambah Satuan Konversi Inline -->
            <div class="card mb-2">
                <div class="card-header bg-light py-1">
                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-plus-circle"></i> Satuan Konversi</h6>
                </div>
                <div class="card-body" style="padding: 0.75rem;">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Nama</label>
                            <input type="text" class="form-control form-control-sm" id="inputNamaSatuan" placeholder="Dus, Karton">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Barcode</label>
                            <input type="text" class="form-control form-control-sm" id="inputBarcodeSatuan" placeholder="Scan">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Jml</label>
                            <input type="number" class="form-control form-control-sm" id="inputJumlahKonversi" placeholder="12" min="1" step="1">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">Harga</label>
                            <input type="number" class="form-control form-control-sm" id="inputHargaSatuan" placeholder="Auto" step="0.01">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" style="font-size: 0.85rem; margin-bottom: 0.25rem;">&nbsp;</label>
                            <button type="button" class="btn btn-primary btn-sm w-100" onclick="simpanSatuanKonversi()" style="font-size: 0.8rem;">
                                <i class="fas fa-plus"></i> Tambah
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Satuan -->
            <div class="card">
                <div class="card-header bg-light py-1">
                    <h6 class="mb-0" style="font-size: 0.9rem;"><i class="fas fa-layer-group"></i> Daftar Satuan</h6>
                </div>
                <div class="card-body" style="padding: 0.75rem;">
                    <div class="table-responsive">
                        <table class="table table-sm product-table mb-0" id="tableSatuanTambah" style="font-size: 0.85rem; border: none;">
                            <thead class="table-light" style="background: #f8f9fa;">
                                <tr>
                                    <th width="25%">Satuan</th>
                                    <th width="12%">Jml</th>
                                    <th width="18%">Harga</th>
                                    <th width="18%">Barcode</th>
                                    <th width="12%">Default</th>
                                    <th width="15%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="text-center text-muted">
                                    <td colspan="6"><em style="font-size: 0.8rem;">Kosong</em></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Hidden input to store satuan data -->
                        <input type="hidden" name="satuan_data" id="satuanDataTambah" value="[]">
                        <input type="hidden" name="satuan_terkecil_nama" id="hiddenSatuanTerkecilNama">
                        <input type="hidden" name="satuan_terkecil_barcode" id="hiddenSatuanTerkecilBarcode">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success" onclick="return prepareFormSubmit()"><i class="fas fa-save"></i> Simpan Produk</button>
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
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus produk ini?</p>
                    <small class="text-muted">Catatan: Produk yang masih memiliki data satuan atau transaksi tidak dapat dihapus.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Price Validation Error Modal -->
    <div class="modal fade" id="priceErrorModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-times-circle"></i> Validasi Harga Gagal</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger mb-0" role="alert">
                        <strong>Harga jual tidak boleh lebih kecil dari harga modal!</strong>
                        <p class="mt-2 mb-0" id="priceErrorMessage"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Perbaiki Harga</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toggle Status Confirmation Modal -->
    <div class="modal fade" id="toggleStatusConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #4f46e5 0%, #312e81 100%);">
                    <h5 class="modal-title"><i class="fas fa-shield-alt me-2"></i>Konfirmasi Aksi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="toggleStatusMessage">Anda yakin ingin melanjutkan aksi ini?</p>
                    <small class="text-muted">Status produk akan diperbarui sesuai pilihan Anda.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="confirmToggleStatusBtn">Ya, Lanjutkan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Import Excel -->
    <div class="modal fade" id="modalImportExcel" tabindex="-1" aria-labelledby="modalImportExcelLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content font-aria-readable">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="modalImportExcelLabel">
                        <i class="fas fa-file-excel text-success me-2"></i> Import Data Barang dari Excel
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" onclick="resetImportPreview()"></button>
                </div>
                <div class="modal-body" style="padding: 1.25rem;">
                    <!-- Bagian 1: Download Template -->
                    <div class="card mb-3 border-0 bg-light">
                        <div class="card-body p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <h6 class="mb-1 fw-bold text-dark"><i class="fas fa-info-circle text-primary me-1"></i> Gunakan Template Resmi</h6>
                                <small class="text-muted">Unduh template Excel untuk memastikan format kolom sesuai dengan sistem POS.</small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success text-nowrap" onclick="downloadTemplateImport()">
                                <i class="fas fa-download me-1"></i> Unduh Template (.xlsx)
                            </button>
                        </div>
                    </div>

                    <!-- Bagian 2: Opsi Duplikasi & Stok -->
                    <div class="card mb-3">
                        <div class="card-header bg-white py-2">
                            <span class="fw-bold" style="font-size: 0.9rem;"><i class="fas fa-sliders-h me-1 text-secondary"></i> Pengaturan Import</span>
                        </div>
                        <div class="card-body p-3">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.85rem;">Jika Kode / Barcode sudah ada:</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="duplicate_action" id="dupUpdate" value="update" checked>
                                        <label class="form-check-label" for="dupUpdate" style="font-size: 0.85rem;">
                                            <strong>Perbarui data</strong> (Harga, Kategori, Satuan, Stok)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="duplicate_action" id="dupSkip" value="skip">
                                        <label class="form-check-label" for="dupSkip" style="font-size: 0.85rem;">
                                            <strong>Lewati</strong> (Hanya tambahkan barang baru)
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6 border-start-md">
                                    <label class="form-label fw-semibold" style="font-size: 0.85rem;">Metode Stok untuk data yang diperbarui:</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="stock_mode" id="stockReplace" value="replace" checked>
                                        <label class="form-check-label" for="stockReplace" style="font-size: 0.85rem;">
                                            <strong>Ganti stok</strong> dengan nilai dari Excel
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="stock_mode" id="stockAdd" value="add">
                                        <label class="form-check-label" for="stockAdd" style="font-size: 0.85rem;">
                                            <strong>Tambahkan ke stok lama</strong> (Akumulatif)
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bagian 3: Dropzone Upload File -->
                    <div class="excel-dropzone mb-3" id="excelDropzone" onclick="document.getElementById('excelFileInput').click()">
                        <input type="file" id="excelFileInput" accept=".xlsx,.xls,.csv" class="d-none">
                        <div class="py-2">
                            <i class="fas fa-cloud-upload-alt fa-3x text-primary mb-2"></i>
                            <h6 class="fw-bold mb-1">Tarik & Lepaskan file Excel di sini, atau klik untuk memilih file</h6>
                            <p class="text-muted small mb-0">Mendukung format Microsoft Excel (.xlsx, .xls) dan CSV (.csv)</p>
                        </div>
                    </div>

                    <!-- File terpilih info -->
                    <div id="excelFileInfo" class="alert alert-info d-flex justify-content-between align-items-center py-2 px-3 mb-3 d-none">
                        <div>
                            <i class="fas fa-file-excel me-2"></i>
                            <span id="excelFileName" class="fw-bold"></span>
                            <small class="text-muted ms-2" id="excelFileSize"></small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('excelFileInput').click()">
                            Ganti File
                        </button>
                    </div>

                    <!-- Bagian 4: Pratinjau & Validasi Data -->
                    <div id="excelPreviewContainer" class="d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold mb-0" style="font-size: 0.95rem;"><i class="fas fa-table me-1"></i> Pratinjau Data</h6>
                            <div class="d-flex gap-2">
                                <span class="badge bg-secondary">Total: <span id="previewBadgeTotal">0</span></span>
                                <span class="badge bg-success">Valid: <span id="previewBadgeValid">0</span></span>
                                <span class="badge bg-danger">Bermasalah: <span id="previewBadgeInvalid">0</span></span>
                            </div>
                        </div>

                        <div id="previewAlertBox" class="alert alert-warning py-2 small d-none"></div>

                        <div class="excel-preview-scroll mb-3">
                            <table class="table table-sm table-hover excel-preview-table mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 45px;">No</th>
                                        <th>Kode</th>
                                        <th>Barcode</th>
                                        <th>Nama Barang</th>
                                        <th>Kategori</th>
                                        <th>Satuan</th>
                                        <th>Modal</th>
                                        <th>Jual</th>
                                        <th class="text-center">Stok</th>
                                        <th class="text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="previewTableBody">
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Progress Spinner -->
                    <div id="importProgressContainer" class="text-center py-4 d-none">
                        <div class="spinner-border text-primary mb-2" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mb-0 text-muted fw-semibold">Sedang memproses dan menyimpan data barang ke database...</p>
                    </div>

                    <!-- Bagian 5: Ringkasan Hasil Impor -->
                    <div id="importResultContainer" class="d-none">
                        <div class="alert alert-success d-flex align-items-center mb-3 py-2">
                            <i class="fas fa-check-circle fa-2x me-3 text-success"></i>
                            <div>
                                <h6 class="alert-heading mb-0 fw-bold">Proses Import Berhasil Selesai!</h6>
                                <small>Data barang telah berhasil disinkronkan ke database.</small>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6 col-sm-3">
                                <div class="stat-card-mini bg-light border">
                                    <small class="text-muted d-block">Total Baris</small>
                                    <strong class="fs-5 text-dark" id="resTotalCount">0</strong>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="stat-card-mini bg-success bg-opacity-10 border-success">
                                    <small class="text-success d-block">Ditambahkan</small>
                                    <strong class="fs-5 text-success" id="resInsertedCount">0</strong>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="stat-card-mini bg-primary bg-opacity-10 border-primary">
                                    <small class="text-primary d-block">Diperbarui</small>
                                    <strong class="fs-5 text-primary" id="resUpdatedCount">0</strong>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="stat-card-mini bg-warning bg-opacity-10 border-warning">
                                    <small class="text-warning d-block">Dilewati</small>
                                    <strong class="fs-5 text-warning" id="resSkippedCount">0</strong>
                                </div>
                            </div>
                        </div>
                        <div id="resErrorBox" class="alert alert-danger d-none py-2">
                            <h6 class="fw-bold mb-1 small"><i class="fas fa-exclamation-circle me-1"></i> Catatan Error:</h6>
                            <ul id="resErrorList" class="mb-0 small ps-3"></ul>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="resetImportPreview()">Tutup</button>
                    <button type="button" class="btn btn-primary" id="btnSubmitImportExcel" onclick="submitImportData()" disabled>
                        <i class="fas fa-file-import me-1"></i> Mulai Import
                    </button>
                    <button type="button" class="btn btn-success d-none" id="btnReloadAfterImport" onclick="window.location.reload()">
                        <i class="fas fa-sync-alt me-1"></i> Selesai & Refresh Halaman
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL KHUSUS MOBILE (Action Sheet, Sort & Filter)        -->
    <!-- ======================================================== -->

    <!-- Modal Action Sheet Produk Mobile (Slide-up dari Bawah) -->
    <div class="modal fade mobile-action-sheet" id="modalMobileProductActionSheet" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content font-aria-readable">
                <div class="sheet-handle-bar"></div>
                <div class="sheet-header-info">
                    <div class="prod-avatar" id="sheetProdAvatar" style="width:44px; height:44px; min-width:44px; font-size:16px;">PR</div>
                    <div style="flex:1; min-width:0;">
                        <h6 class="mb-0 text-truncate" id="sheetProdTitle" style="font-weight:700; font-size:15px; color:#1e293b;">Nama Produk</h6>
                        <div class="small text-muted text-truncate" id="sheetProdSub">Kode: - | Stok: 0</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <!-- Rincian Lengkap Item Produk yang Dipilih -->
                <div class="p-3 mx-3 my-2 rounded-3 bg-light border" style="font-size: 13px;">
                    <div class="row g-2 text-start">
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Kode Barang:</span>
                            <strong class="text-dark" id="sheetDetailKode">-</strong>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Barcode:</span>
                            <span class="text-dark" id="sheetDetailBarcode">-</span>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Kategori:</span>
                            <span class="text-dark" id="sheetDetailKategori">-</span>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Satuan:</span>
                            <span class="text-dark" id="sheetDetailSatuan">-</span>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Harga Dasar (Beli):</span>
                            <span class="text-secondary fw-semibold" id="sheetDetailHargaBeli">Rp 0</span>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Harga Jual:</span>
                            <strong class="text-primary" id="sheetDetailHargaJual">Rp 0</strong>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Sisa Stok:</span>
                            <strong class="text-success fs-6" id="sheetDetailStok">0</strong>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block" style="font-size: 11px;">Status:</span>
                            <span class="badge bg-success" id="sheetDetailStatus">Aktif</span>
                        </div>
                    </div>
                </div>

                <div class="sheet-options-list">
                    <a href="#" class="sheet-option-btn" id="sheetBtnEdit">
                        <i class="fas fa-edit text-warning"></i>
                        <span>Edit Detail Produk</span>
                    </a>
                    <a href="#" class="sheet-option-btn" id="sheetBtnSatuan">
                        <i class="fas fa-balance-scale text-info"></i>
                        <span>Kelola Multi Satuan & Harga</span>
                    </a>
                    <button type="button" class="sheet-option-btn" id="sheetBtnToggleStatus">
                        <i class="fas fa-toggle-on text-success" id="sheetToggleIcon"></i>
                        <span id="sheetToggleText">Nonaktifkan Produk</span>
                    </button>
                    <button type="button" class="sheet-option-btn" id="sheetBtnDelete" style="color: #dc3545;">
                        <i class="fas fa-trash text-danger"></i>
                        <span>Hapus Produk</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Urutkan Mobile (Slide-up) -->
    <div class="modal fade mobile-action-sheet" id="modalMobileSort" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content font-aria-readable">
                <div class="sheet-handle-bar"></div>
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold" style="color: var(--pos-mobile-brand);"><i class="fas fa-sort-amount-down-alt me-2"></i>Urutkan Produk</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="p-2">
                    <a href="?sort=terbaru<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (!isset($_GET['sort']) || $_GET['sort'] === 'terbaru') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-clock"></i> <span>Terbaru (Default)</span>
                    </a>
                    <a href="?sort=nama<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'nama') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-sort-alpha-down"></i> <span>Nama A - Z</span>
                    </a>
                    <a href="?sort=nama_desc<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'nama_desc') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-sort-alpha-up"></i> <span>Nama Z - A</span>
                    </a>
                    <a href="?sort=stok_desc<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'stok_desc') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-boxes"></i> <span>Stok Terbanyak</span>
                    </a>
                    <a href="?sort=stok_asc<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'stok_asc') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-box"></i> <span>Stok Terendah</span>
                    </a>
                    <a href="?sort=harga_desc<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'harga_desc') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-tags"></i> <span>Harga Tertinggi</span>
                    </a>
                    <a href="?sort=harga_asc<?php echo !empty($selected_kategori) ? '&kategori_filter='.$selected_kategori : ''; ?><?php echo isset($_GET['q']) ? '&q='.urlencode($_GET['q']) : ''; ?>" class="sheet-option-btn <?php echo (isset($_GET['sort']) && $_GET['sort'] === 'harga_asc') ? 'fw-bold text-primary' : ''; ?>">
                        <i class="fas fa-tag"></i> <span>Harga Terendah</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Filter Mobile (Slide-up) -->
    <div class="modal fade mobile-action-sheet" id="modalMobileFilter" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content font-aria-readable">
                <div class="sheet-handle-bar"></div>
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold" style="color: var(--pos-mobile-brand);"><i class="fas fa-filter me-2"></i>Filter Produk</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="get" action="" class="p-3">
                    <?php if (isset($_GET['sort'])): ?>
                        <input type="hidden" name="sort" value="<?php echo htmlspecialchars($_GET['sort']); ?>">
                    <?php endif; ?>
                    <?php if (isset($_GET['q']) && $_GET['q'] !== ''): ?>
                        <input type="hidden" name="q" value="<?php echo htmlspecialchars($_GET['q']); ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-bold" style="font-size: 13px;">Kategori</label>
                        <select class="form-select form-select-sm" name="kategori_filter">
                            <option value="">-- Semua Kategori --</option>
                            <?php foreach ($categories_list as $kat): ?>
                                <option value="<?php echo $kat['id']; ?>" <?php echo ($selected_kategori == $kat['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($kat['nama']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" style="font-size: 13px;">Status Produk</label>
                        <select class="form-select form-select-sm" name="status_filter">
                            <option value="">-- Semua Status --</option>
                            <option value="1" <?php echo (isset($_GET['status_filter']) && $_GET['status_filter'] === '1') ? 'selected' : ''; ?>>Aktif Saja</option>
                            <option value="0" <?php echo (isset($_GET['status_filter']) && $_GET['status_filter'] === '0') ? 'selected' : ''; ?>>Nonaktif Saja</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2 pt-2">
                        <a href="products.php" class="btn btn-outline-secondary btn-sm flex-fill">Reset Filter</a>
                        <button type="submit" class="btn btn-primary btn-sm flex-fill">Terapkan Filter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL KHUSUS MOBILE: Kelola Multi Satuan & Harga         -->
    <!-- ======================================================== -->
    <div class="modal fade" id="modalMobileKelolaSatuan" tabindex="-1" aria-labelledby="modalMobileKelolaSatuanLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content font-aria-readable">
                <div class="modal-header py-2 px-3 bg-white border-bottom" style="position: sticky; top: 0; z-index: 1055;">
                    <div style="flex: 1; min-width: 0;">
                        <h6 class="modal-title fw-bold text-truncate mb-0" id="mobSatuanNamaProduk" style="font-size: 15px; color: #1e293b;">Kelola Satuan & Harga</h6>
                        <div class="text-muted small text-truncate" id="mobSatuanSubProduk" style="font-size: 12px;">Satuan Terkecil: -</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-3" style="background-color: #f8fafc;">
                    <!-- Card 1: Tambah Satuan Konversi (Satuan Lebih Besar) -->
                    <div class="mobile-satuan-card">
                        <div class="mobile-satuan-card-title">
                            <i class="fas fa-plus-circle me-2 text-dark"></i>
                            <span>Tambah Satuan Konversi (Satuan Lebih Besar)</span>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 14px; color: #1e293b;">Nama</label>
                            <input type="text" class="form-control" id="mobSatuanNama" placeholder="Dus, Karton" style="border-radius: 8px; font-size: 14.5px; padding: 9px 12px;">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 14px; color: #1e293b;">Barcode <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="mobSatuanBarcode" placeholder="WAJIB & berbeda" style="border-radius: 8px 0 0 8px; font-size: 14.5px; padding: 9px 12px;">
                                <button class="btn btn-outline-secondary px-3" type="button" data-barcode-target="#mobSatuanBarcode" title="Scan Barcode Kamera">
                                    <i class="fas fa-camera"></i>
                                </button>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 12px;">Harus berbeda</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 14px; color: #1e293b;">Isi</label>
                            <input type="number" class="form-control" id="mobSatuanIsi" placeholder="24" min="2" step="any" oninput="autoCalculateMobHarga()" style="border-radius: 8px; font-size: 14.5px; padding: 9px 12px;">
                            <div class="text-muted mt-1" style="font-size: 12px;">Per satuan besar</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 14px; color: #1e293b;">Harga</label>
                            <input type="number" class="form-control" id="mobSatuanHarga" placeholder="Auto" min="0" style="border-radius: 8px; font-size: 14.5px; padding: 9px 12px;">
                        </div>

                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold mt-2" id="btnTambahSatuanMob" onclick="simpanSatuanKonversiMobile()" style="border-radius: 8px; font-size: 15px; background: #1a73e8; border-color: #1a73e8;">
                            + Tambah
                        </button>
                    </div>

                    <!-- Card 2: Daftar Satuan -->
                    <div class="mobile-satuan-card mb-0">
                        <div class="mobile-satuan-card-title">
                            <i class="fas fa-layer-group me-2 text-dark"></i>
                            <span>Daftar Satuan</span>
                        </div>

                        <div class="table-responsive" style="border: 1px solid #e2e8f0; border-radius: 8px; overflow-x: auto; background: #ffffff;">
                            <table class="table table-bordered align-middle mb-0" style="font-size: 13.5px; min-width: 480px;">
                                <thead style="background: #fafbfc;">
                                    <tr>
                                        <th style="font-weight: 600; color: #475569; width: 22%;">Satuan</th>
                                        <th style="font-weight: 600; color: #475569; width: 22%;">Isi Per Unit</th>
                                        <th style="font-weight: 600; color: #475569; width: 24%;">Harga</th>
                                        <th style="font-weight: 600; color: #475569; width: 16%;">Barcode</th>
                                        <th style="font-weight: 600; color: #475569; width: 8%; text-align: center;">Status</th>
                                        <th style="font-weight: 600; color: #475569; width: 8%; text-align: center;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="mobileSatuanTbody">
                                    <tr><td colspan="6" class="text-center py-3 text-muted">Memuat satuan...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Bottom Bar: Simpan di bawah tengah -->
                <div class="mobile-satuan-footer">
                    <button type="button" class="btn btn-simpan-satuan-center" onclick="simpanDanTutupModalSatuanMobile()">
                        <i class="fas fa-check-circle me-2"></i>Simpan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Satuan Baru -->
    <div class="modal fade" id="modalTambahSatuan" tabindex="-1" aria-labelledby="modalTambahSatuanLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="modalTambahSatuanLabel">
                        <i class="fas fa-plus-circle"></i> Tambah Satuan Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formTambahSatuanBaru">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="namaSatuanBaru" class="form-label">Nama Satuan <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="namaSatuanBaru" placeholder="Contoh: pcs, kg, liter, dus, kotak" required>
                            <small class="text-muted">Contoh: pcs, kg, liter, dus, kotak, pak, bundle, dll</small>
                        </div>
                        <div class="mb-3">
                            <label for="konversiSatuanBaru" class="form-label">Konversi (dalam satuan terkecil) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control form-control-sm" id="konversiSatuanBaru" placeholder="Contoh: 1000" value="1" step="0.001" min="0.001" required>
                            <small class="text-muted">Nilai konversi satuan ini ke satuan terkecil (contoh: 1 karung = 50 kg, maka isi 50)</small>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsiSatuanBaru" class="form-label">Deskripsi (Opsional)</label>
                            <textarea class="form-control form-control-sm" id="deskripsiSatuanBaru" rows="2" placeholder="Keterangan satuan"></textarea>
                        </div>
                        <div class="alert alert-info alert-sm" role="alert">
                            <small><i class="fas fa-info-circle"></i> Satuan yang ditambahkan akan tersedia di dropdown pilihan satuan terkecil.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-check"></i> Simpan Satuan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script>
        window.POS_ACTIVE_KATEGORI_ID = <?php echo json_encode($selected_kategori); ?>;
        window.CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
    </script>
    <script src="../../assets/js/modules/products/products.js?v=<?php echo time(); ?>"></script>
    <!-- Barcode Scanner Dependencies & Implementation -->
    <script src="../../assets/vendor/html5-qrcode/html5-qrcode.min.js"></script>
    <script src="../../assets/js/barcode-scanner.js?v=20261214"></script>
    <!-- SheetJS Excel Library & Product Excel Handler -->
    <script src="../../assets/vendor/xlsx/xlsx.min.js"></script>
    <script src="../../assets/js/modules/products/product-excel-handler.js"></script>
</body>
</html>