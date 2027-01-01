<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
if (!isset($_SESSION['loggedin'])) {
    header('Location: ../../auth/login.php');
    exit;
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../helpers/menu_access_helper.php';
require_once __DIR__ . '/../../helpers/store_helper.php';
require_once __DIR__ . '/../../helpers/tenant_helper.php';
require_once __DIR__ . '/../../helpers/csrf_helper.php';
require_once __DIR__ . '/../../helpers/price_sync_helper.php';

if (!isAdminPusat($conn)) {
    http_response_code(403);
    die('Akses ditolak: Hanya Admin Pusat yang dapat mengakses halaman Sinkronisasi Harga Antar Toko.');
}

$tenantId = (int)requireValidTenantContext(false);
$activeStoreId = (int)getCurrentStoreId();
$tablesReady = price_sync_tables_ready($conn);
$categoryTableReady = price_sync_has_table($conn, 'price_sync_rule_categories');
$hasGrosirCol = price_sync_has_column($conn, 'produk', 'harga_grosir');
$stores = price_sync_get_active_stores($conn, $tenantId);
$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <title>Sinkronisasi Harga Antar Toko - Pengaturan POS</title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .ps-card { border: 1px solid #e2e8f0; border-radius: 14px; box-shadow: 0 2px 10px rgba(15,23,42,.04); background: #fff; }
        .ps-store-chip { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; cursor: pointer; user-select: none; font-size: 13px; }
        .ps-store-chip input:checked + span { font-weight: 700; color: #0f766e; }
        .ps-prod-list { max-height: 290px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 10px; }
        .ps-prod-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 12px; border-bottom: 1px solid #f1f5f9; cursor: pointer; }
        .ps-prod-row:hover { background: #f8fafc; }
        .ps-prod-row:last-child { border-bottom: 0; }
        .ps-tabs-scroll { overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; }
        .ps-tabs-scroll .nav-link { white-space: nowrap; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2><i class="fas fa-sync-alt me-2 text-success"></i>Sinkronisasi Harga Antar Toko</h2>
            <div class="top-info">
                <a href="settings.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Kembali ke Pengaturan</a>
            </div>
        </nav>

        <div class="container-fluid px-2 px-md-3 pb-5">
            <?php if (!$tablesReady || !$categoryTableReady): ?>
            <div class="alert alert-warning border-warning mb-3">
                <strong><i class="fas fa-database me-1"></i>Migrasi Database Diperlukan:</strong>
                <?php if (!$tablesReady): ?>
                Tabel sinkronisasi harga belum tersedia. Jalankan <code>database/migration_price_sync.sql</code> terlebih dahulu.
                <?php else: ?>
                Tabel kategori sinkronisasi harga belum tersedia. Jalankan <code>database/migration_price_sync_category.sql</code> terlebih dahulu.
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="alert alert-info py-2 px-3 small mb-3">
                <i class="fas fa-shield-alt me-1"></i>
                <strong>Perlindungan Data:</strong> Sinkronisasi hanya memperbarui jenis harga &amp; produk yang dipilih pada tenant yang sama, <strong>tidak membuat produk baru otomatis</strong> di toko tujuan, dan <strong>tidak menimpa</strong> Smart Pricing maupun Level Pelanggan lokal.
            </div>

            <ul class="nav nav-tabs ps-tabs-scroll mb-3" id="priceSyncMainTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabManualSync" type="button" role="tab">
                        <i class="fas fa-hand-pointer me-1"></i>Sinkronisasi Manual
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAutoRules" type="button" role="tab" id="btnTabAutoRules">
                        <i class="fas fa-bolt me-1"></i>Aturan Otomatis
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabConflicts" type="button" role="tab" id="btnTabConflicts">
                        <i class="fas fa-exclamation-triangle me-1 text-warning"></i>Konflik Harga <span class="badge bg-warning text-dark ms-1" id="conflictCountBadge" style="display:none;">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabHistory" type="button" role="tab" id="btnTabHistory">
                        <i class="fas fa-history me-1"></i>Riwayat Sinkronisasi
                    </button>
                </li>
            </ul>

            <div class="tab-content">
                <!-- TAB 1: SINKRONISASI MANUAL -->
                <div class="tab-pane fade show active" id="tabManualSync" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-12 col-lg-5">
                            <div class="ps-card p-3 mb-3">
                                <h6 class="fw-bold mb-3"><i class="fas fa-store me-1 text-success"></i>1. Toko Sumber &amp; Toko Tujuan</h6>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold" for="manualSourceStore">Toko Sumber Harga</label>
                                    <select class="form-select" id="manualSourceStore">
                                        <?php foreach ($stores as $st): ?>
                                        <option value="<?php echo (int)$st['id']; ?>" <?php echo (int)$st['id'] === $activeStoreId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($st['store_name']); ?><?php echo !empty($st['is_pusat']) ? ' (PUSAT)' : ''; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Toko Tujuan (Bisa Pilih Lebih dari Satu)</label>
                                    <div class="d-flex flex-wrap gap-2" id="manualTargetStoresWrap"></div>
                                </div>
                                <div>
                                    <label class="form-label small fw-bold">Jenis Harga yang Disinkronkan</label>
                                    <div class="d-flex flex-wrap gap-3 small">
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input manual-price-type" value="modal" checked> Harga Modal</label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input manual-price-type" value="jual" checked> Harga Jual</label>
                                        <label class="form-check-label d-flex align-items-center gap-1 <?php echo !$hasGrosirCol ? 'text-muted' : ''; ?>">
                                            <input type="checkbox" class="form-check-input manual-price-type" value="grosir" <?php echo !$hasGrosirCol ? 'disabled' : ''; ?>> Harga Grosir <?php echo !$hasGrosirCol ? '(N/A)' : ''; ?>
                                        </label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input manual-price-type" value="multisatuan"> Harga Multisatuan</label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input manual-price-type" value="promo"> Promo &amp; Periode</label>
                                    </div>
                                </div>
                            </div>

                            <div class="ps-card p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="fw-bold mb-0"><i class="fas fa-boxes me-1 text-primary"></i>2. Cakupan &amp; Produk</h6>
                                </div>
                                <div class="mb-2">
                                    <select class="form-select form-select-sm" id="manualProductScope">
                                        <option value="category">Berdasarkan Kategori (Satu / Beberapa)</option>
                                        <option value="selected">Produk Terpilih</option>
                                        <option value="all">Semua Produk di Toko Sumber</option>
                                    </select>
                                </div>
                                <div id="manualCategoryBox" class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="small text-muted">Kategori terpilih: <strong id="manualCatCount">0</strong></span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-primary" id="btnSelectAllManualCats">Pilih Semua</button>
                                    </div>
                                    <div class="ps-prod-list" id="manualCategoryList" style="max-height: 220px;">
                                        <div class="text-center text-muted small py-3">Memuat kategori...</div>
                                    </div>
                                </div>
                                <div id="manualSelectedProductsBox" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="small text-muted">Produk terpilih: <strong id="manualSelectedCount">0</strong></span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-danger" id="btnClearManualProducts">Bersihkan Pilihan</button>
                                    </div>
                                    <div class="input-group input-group-sm mb-2">
                                        <span class="input-group-text bg-white"><i class="fas fa-search"></i></span>
                                        <input type="text" class="form-control" id="manualProdSearch" placeholder="Cari nama, kode, atau barcode produk...">
                                    </div>
                                    <div class="ps-prod-list" id="manualProdList">
                                        <div class="text-center text-muted small py-3">Memuat produk...</div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnManualPrevPage" disabled>&lsaquo; Prev</button>
                                        <span class="small text-muted" id="manualProdPageInfo">Hal 1</span>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnManualNextPage" disabled>Next &rsaquo;</button>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-primary w-100 mt-3 fw-bold" id="btnPreviewManualSync" <?php echo !$tablesReady ? 'disabled' : ''; ?>>
                                    <i class="fas fa-eye me-1"></i>Pratinjau Perubahan Harga
                                </button>
                            </div>
                        </div>

                        <div class="col-12 col-lg-7">
                            <div class="ps-card p-3 h-100 d-flex flex-column">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <h6 class="fw-bold mb-0"><i class="fas fa-table me-1 text-info"></i>3. Pratinjau Perbandingan Harga</h6>
                                    <button type="button" class="btn btn-success btn-sm fw-bold" id="btnExecuteManualSync" disabled>
                                        <i class="fas fa-check-circle me-1"></i>Konfirmasi &amp; Sinkronkan
                                    </button>
                                </div>
                                <div class="table-responsive flex-grow-1" style="max-height: 520px; overflow-y: auto;">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light sticky-top">
                                            <tr>
                                                <th>Toko Tujuan</th>
                                                <th>Produk</th>
                                                <th>Kategori</th>
                                                <th>Jenis Harga</th>
                                                <th class="text-end">Harga Lama</th>
                                                <th class="text-end">Harga Baru</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody id="manualPreviewTbody">
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-5">
                                                    Pilih toko tujuan, cakupan produk/kategori, dan jenis harga lalu klik <strong>Pratinjau Perubahan Harga</strong>.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: ATURAN OTOMATIS -->
                <div class="tab-pane fade" id="tabAutoRules" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-12 col-lg-5">
                            <div class="ps-card p-3">
                                <h6 class="fw-bold mb-3"><i class="fas fa-plus-circle me-1 text-success"></i>Buat Aturan Sinkronisasi Otomatis</h6>
                                <div class="mb-2">
                                    <label class="form-label small fw-bold" for="autoRuleName">Nama Aturan</label>
                                    <input type="text" class="form-control form-control-sm" id="autoRuleName" placeholder="Contoh: Pusat ke Cabang Citeko (Modal & Jual)">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-bold" for="autoSourceStore">Toko Sumber</label>
                                    <select class="form-select form-select-sm" id="autoSourceStore">
                                        <?php foreach ($stores as $st): ?>
                                        <option value="<?php echo (int)$st['id']; ?>" <?php echo (int)$st['id'] === $activeStoreId ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($st['store_name']); ?><?php echo !empty($st['is_pusat']) ? ' (PUSAT)' : ''; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-bold">Toko Tujuan</label>
                                    <div class="d-flex flex-wrap gap-2" id="autoTargetStoresWrap"></div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-bold">Jenis Harga</label>
                                    <div class="d-flex flex-wrap gap-3 small">
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input auto-price-type" value="modal" checked> Modal</label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input auto-price-type" value="jual" checked> Jual</label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input auto-price-type" value="multisatuan"> Multisatuan</label>
                                        <label class="form-check-label d-flex align-items-center gap-1"><input type="checkbox" class="form-check-input auto-price-type" value="promo"> Promo</label>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-bold">Cakupan Produk</label>
                                    <select class="form-select form-select-sm" id="autoProductScope">
                                        <option value="category">Berdasarkan Kategori (Otomatis)</option>
                                        <option value="selected">Produk Terpilih Saja</option>
                                        <option value="all">Semua Produk dari Toko Sumber</option>
                                    </select>
                                </div>
                                <div id="autoCategoryBox" class="mb-2">
                                    <div class="small text-muted mb-1">Kategori terpilih: <strong id="autoCatCount">0</strong></div>
                                    <div class="ps-prod-list mb-2" id="autoCategoryList" style="max-height: 180px;"></div>
                                </div>
                                <div id="autoSelectedProductsBox" style="display:none;">
                                    <div class="input-group input-group-sm mb-2">
                                        <span class="input-group-text bg-white"><i class="fas fa-search"></i></span>
                                        <input type="text" class="form-control" id="autoProdSearch" placeholder="Cari produk untuk aturan...">
                                    </div>
                                    <div class="small text-muted mb-1">Terpilih: <strong id="autoSelectedCount">0</strong> produk</div>
                                    <div class="ps-prod-list mb-2" id="autoProdList" style="max-height: 200px;"></div>
                                </div>
                                <button type="button" class="btn btn-success btn-sm w-100 fw-bold mt-2" id="btnSaveAutoRule" <?php echo !$tablesReady ? 'disabled' : ''; ?>>
                                    <i class="fas fa-save me-1"></i>Simpan &amp; Aktifkan Aturan
                                </button>
                            </div>
                        </div>

                        <div class="col-12 col-lg-7">
                            <div class="ps-card p-3">
                                <h6 class="fw-bold mb-3"><i class="fas fa-list me-1 text-primary"></i>Daftar Aturan Otomatis</h6>
                                <div id="autoRulesListWrap">
                                    <div class="text-center text-muted small py-4">Memuat aturan...</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: KONFLIK HARGA -->
                <div class="tab-pane fade" id="tabConflicts" role="tabpanel">
                    <div class="ps-card p-3">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0"><i class="fas fa-exclamation-triangle me-1 text-warning"></i>Konflik Perubahan Harga Bersamaan</h6>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRefreshConflicts"><i class="fas fa-sync me-1"></i>Refresh</button>
                        </div>
                        <div id="conflictsListWrap">
                            <div class="text-center text-muted small py-4">Tidak ada konflik harga pending.</div>
                        </div>
                    </div>
                </div>

                <!-- TAB 4: RIWAYAT SINKRONISASI -->
                <div class="tab-pane fade" id="tabHistory" role="tabpanel">
                    <div class="ps-card p-3">
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-bold mb-1">Toko</label>
                                <select class="form-select form-select-sm" id="histFilterStore">
                                    <option value="0">Semua Toko</option>
                                    <?php foreach ($stores as $st): ?>
                                    <option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['store_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-bold mb-1">Metode</label>
                                <select class="form-select form-select-sm" id="histFilterMethod">
                                    <option value="">Semua</option>
                                    <option value="manual">Manual</option>
                                    <option value="auto">Otomatis</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-bold mb-1">Status</label>
                                <select class="form-select form-select-sm" id="histFilterStatus">
                                    <option value="">Semua</option>
                                    <option value="success">Berhasil</option>
                                    <option value="partial">Sebagian</option>
                                    <option value="failed">Gagal</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-bold mb-1">Tanggal</label>
                                <input type="date" class="form-control form-control-sm" id="histFilterDate">
                            </div>
                            <div class="col-12 col-md-3 d-flex gap-1">
                                <input type="text" class="form-control form-control-sm" id="histFilterProduct" placeholder="Cari produk...">
                                <button type="button" class="btn btn-sm btn-primary" id="btnFilterHistory"><i class="fas fa-search"></i></button>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>No. Sync</th>
                                        <th>Waktu</th>
                                        <th>Sumber &rarr; Tujuan</th>
                                        <th>Kategori</th>
                                        <th>Metode</th>
                                        <th>Petugas</th>
                                        <th>Ringkasan</th>
                                        <th>Status</th>
                                        <th>Detail</th>
                                    </tr>
                                </thead>
                                <tbody id="historyBatchesTbody">
                                    <tr><td colspan="9" class="text-center text-muted py-4">Memuat riwayat...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Detail Batch Riwayat -->
    <div class="modal fade" id="batchDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-list-alt me-2"></i>Detail Sinkronisasi Harga</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="batchDetailBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.PRICE_SYNC_BOOT = <?php echo json_encode([
            'csrfToken' => $csrfToken,
            'tablesReady' => $tablesReady,
            'activeStoreId' => $activeStoreId,
            'stores' => $stores
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.CSRF_TOKEN = window.PRICE_SYNC_BOOT.csrfToken;
    </script>
    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script src="../../assets/js/modules/settings/price_sync.js?v=<?php echo time(); ?>"></script>
</body>
</html>
