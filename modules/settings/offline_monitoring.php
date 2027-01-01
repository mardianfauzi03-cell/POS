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
require_once __DIR__ . '/../../helpers/offline_policy_helper.php';

enforceMenuAccess($conn, 'settings');

$tenantId = (int)requireValidTenantContext(false);
$activeStoreId = (int)getCurrentStoreId();
$isAdminPusat = isAdminPusat($conn);
$csrfToken = getCsrfToken();

$stores = [];
if ($isAdminPusat) {
    $stQ = $conn->prepare("SELECT id, store_name FROM stores WHERE tenant_id = ? AND is_active = 1 AND is_archived = 0 ORDER BY is_pusat DESC, id ASC");
    if ($stQ) {
        $stQ->bind_param('i', $tenantId);
        $stQ->execute();
        $res = $stQ->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $stores[] = $row;
        }
        $stQ->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <title>Monitoring Transaksi Offline - <?php echo htmlspecialchars(function_exists('getAppBrandName') ? getAppBrandName() : 'Kasir POS', ENT_QUOTES, 'UTF-8'); ?></title>
    <link href="../../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/vendor/fontawesome/css/all.min.css">
    <link href="../../assets/css/common.css?v=<?php echo time(); ?>" rel="stylesheet">
    <style>
        .off-stat-card { border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; padding: 14px 16px; box-shadow: 0 2px 8px rgba(15,23,42,.04); }
        .off-stat-val { font-size: 1.4rem; font-weight: 700; line-height: 1.2; }
        .off-badge-conflict { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .off-badge-synced { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .off-badge-resolved { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/sidebar.php'; ?>

    <div class="main-content">
        <nav class="top-navbar">
            <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
            <h2><i class="fas fa-clipboard-list me-2 text-warning"></i>Monitoring Transaksi Offline</h2>
            <div class="top-info">
                <a href="settings.php?tab=offline" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Kembali ke Pengaturan</a>
            </div>
        </nav>

        <div class="container-fluid py-3">
            <!-- Summary Cards -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="off-stat-card">
                        <div class="small text-muted">Total Tersinkron</div>
                        <div class="off-stat-val text-primary" id="statTotalCount">0</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="off-stat-card">
                        <div class="small text-muted">Konflik Stok Aktif</div>
                        <div class="off-stat-val text-danger" id="statConflictCount">0</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="off-stat-card">
                        <div class="small text-muted">Konflik Selesai</div>
                        <div class="off-stat-val text-success" id="statResolvedCount">0</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="off-stat-card">
                        <div class="small text-muted">Total Nominal</div>
                        <div class="off-stat-val text-dark" id="statTotalNominal">Rp 0</div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <form id="offFilterForm" class="row g-2 align-items-end" onsubmit="event.preventDefault(); loadMonitoringData();">
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Dari Tanggal</label>
                            <input type="date" class="form-control form-control-sm" id="fltDateStart">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Sampai Tanggal</label>
                            <input type="date" class="form-control form-control-sm" id="fltDateEnd">
                        </div>
                        <?php if ($isAdminPusat): ?>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Toko / Cabang</label>
                            <select class="form-select form-select-sm" id="fltStoreId">
                                <option value="0">Semua Toko</option>
                                <?php foreach ($stores as $st): ?>
                                    <option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['store_name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Status</label>
                            <select class="form-select form-select-sm" id="fltStatus">
                                <option value="">Semua Status</option>
                                <option value="synced">Tersinkron Normal</option>
                                <option value="synced_stock_conflict">Konflik Stok</option>
                                <option value="pending_review">Perlu Review</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Kasir</label>
                            <input type="text" class="form-control form-control-sm" id="fltKasir" placeholder="Nama kasir...">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold">Perangkat</label>
                            <input type="text" class="form-control form-control-sm" id="fltDevice" placeholder="Device ID / Nama...">
                        </div>
                        <div class="col-12 d-flex gap-2 mt-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter me-1"></i>Terapkan Filter</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetFilters()"><i class="fas fa-undo me-1"></i>Reset</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- View 1: Daftar Tanggal (tgl/bln/thn) -->
            <div class="card border-0 shadow-sm" id="dateListView">
                <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-semibold small"><i class="far fa-calendar-alt text-primary me-1"></i>Pilih Tanggal (Tgl/Bln/Thn) untuk Melihat Rincian</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size: 13px;">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal (Tgl/Bln/Thn)</th>
                                    <th class="text-center">Jumlah Transaksi</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-end">Total Nominal</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="offDateListBody">
                                <tr><td colspan="5" class="text-center py-4 text-muted">Memuat daftar tanggal...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- View 2: Detail Transaksi pada Tanggal Terpilih -->
            <div class="card border-0 shadow-sm d-none" id="dateDetailView">
                <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="backToDateList()">
                            <i class="fas fa-arrow-left me-1"></i>Kembali ke Tanggal
                        </button>
                        <span class="fw-bold text-primary" id="selectedDateTitle">Tanggal: -</span>
                    </div>
                    <span class="small text-muted" id="selectedDateMeta"></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size: 13px;">
                            <thead class="table-light">
                                <tr>
                                    <th>Waktu Perangkat / Server</th>
                                    <th>Client TX ID</th>
                                    <th>Toko &amp; Kasir</th>
                                    <th>Perangkat</th>
                                    <th class="text-end">Total</th>
                                    <th>Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="offMonitoringBody">
                                <tr><td colspan="7" class="text-center py-4 text-muted">Pilih tanggal terlebih dahulu.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Resolve Conflict -->
    <div class="modal fade" id="resolveConflictModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title"><i class="fas fa-check-circle text-primary me-1"></i>Selesaikan Konflik Stok Offline</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="resolveSyncId">
                    <div class="mb-2 small text-muted" id="resolveTxSummary"></div>
                    <label class="form-label small fw-semibold" for="resolveNotes">Catatan Penyelesaian (Opsional)</label>
                    <textarea class="form-control form-control-sm" id="resolveNotes" rows="3" placeholder="Contoh: Sudah dilakukan stok opname penyesuaian..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-sm btn-primary" onclick="submitResolveConflict()">Tandai Selesai</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/common.js?v=<?php echo time(); ?>"></script>
    <script>
    const IS_ADMIN_PUSAT = <?php echo $isAdminPusat ? 'true' : 'false'; ?>;
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function escHtml(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    let groupedDates = [];
    let activeDateKey = null;

    function formatDateGroupKey(rawDate) {
        if (!rawDate) return { key: 'unknown', label: 'Tanpa Tanggal' };
        const str = String(rawDate).trim();
        const m = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (m) {
            return { key: m[1] + '-' + m[2] + '-' + m[3], label: m[3] + '/' + m[2] + '/' + m[1] };
        }
        const d = new Date(str);
        if (!isNaN(d.getTime())) {
            const dd = String(d.getDate()).padStart(2, '0');
            const mm = String(d.getMonth() + 1).padStart(2, '0');
            const yyyy = d.getFullYear();
            return { key: yyyy + '-' + mm + '-' + dd, label: dd + '/' + mm + '/' + yyyy };
        }
        return { key: 'unknown', label: 'Tanpa Tanggal' };
    }

    function openDateDetail(dateKey) {
        activeDateKey = dateKey;
        const g = groupedDates.find(x => x.key === dateKey);
        if (!g) return;

        document.getElementById('dateListView').classList.add('d-none');
        document.getElementById('dateDetailView').classList.remove('d-none');
        document.getElementById('selectedDateTitle').textContent = 'Tanggal: ' + g.label;
        document.getElementById('selectedDateMeta').textContent = g.items.length + ' transaksi — Total Rp ' + Number(g.totalNominal).toLocaleString('id-ID');

        const tbody = document.getElementById('offMonitoringBody');
        tbody.innerHTML = g.items.map(row => {
            const st = row.effective_status || row.sync_status || (Number(row.needs_stock_opname) === 1 ? 'synced_stock_conflict' : 'synced');
            const isResolved = Number(row.conflict_resolved) === 1;
            let badge = '<span class="badge off-badge-synced">Tersinkron</span>';
            if (st === 'synced_stock_conflict' || Number(row.needs_stock_opname) === 1) {
                badge = isResolved
                    ? '<span class="badge off-badge-resolved">Konflik Selesai</span>'
                    : '<span class="badge off-badge-conflict">Konflik Stok</span>';
            } else if (st === 'pending_review') {
                badge = '<span class="badge bg-warning text-dark">Perlu Review</span>';
            }

            let actionBtn = '<span class="text-muted small">-</span>';
            if (IS_ADMIN_PUSAT && (st === 'synced_stock_conflict' || Number(row.needs_stock_opname) === 1) && !isResolved) {
                actionBtn = '<button type="button" class="btn btn-xs btn-outline-primary py-1 px-2" style="font-size:12px;" onclick="openResolveModal(' + Number(row.id) + ', \'' + escHtml(row.client_tx_id) + '\')">Selesaikan</button>';
            } else if (isResolved && row.conflict_notes) {
                actionBtn = '<small class="text-muted" title="' + escHtml(row.conflict_notes) + '"><i class="fas fa-comment-dots"></i> Catatan</small>';
            }

            return '<tr>' +
                '<td><div>' + escHtml(row.offline_created_at || '-') + '</div><small class="text-muted">Sync: ' + escHtml(row.synced_at || row.created_at || '-') + '</small></td>' +
                '<td><code class="small">' + escHtml(row.client_tx_id) + '</code><div class="small text-muted">Penjualan #' + escHtml(row.penjualan_id || '-') + '</div></td>' +
                '<td><div>' + escHtml(row.store_name || '-') + '</div><small class="text-muted"><i class="fas fa-user me-1"></i>' + escHtml(row.kasir_username || row.user_nama || '-') + '</small></td>' +
                '<td><div>' + escHtml(row.device_name || '-') + '</div><small class="text-muted">' + escHtml(row.device_id || '-') + '</small></td>' +
                '<td class="text-end fw-semibold">Rp ' + Number(row.total || 0).toLocaleString('id-ID') + '</td>' +
                '<td>' + badge + '</td>' +
                '<td class="text-end">' + actionBtn + '</td>' +
            '</tr>';
        }).join('');
    }

    function backToDateList() {
        activeDateKey = null;
        document.getElementById('dateDetailView').classList.add('d-none');
        document.getElementById('dateListView').classList.remove('d-none');
    }

    function resetFilters() {
        activeDateKey = null;
        document.getElementById('offFilterForm').reset();
        backToDateList();
        loadMonitoringData();
    }

    function loadMonitoringData() {
        const params = new URLSearchParams({
            action: 'monitoring',
            date_start: document.getElementById('fltDateStart').value || '',
            date_end: document.getElementById('fltDateEnd').value || '',
            status: document.getElementById('fltStatus').value || '',
            kasir: document.getElementById('fltKasir').value || '',
            device: document.getElementById('fltDevice').value || ''
        });
        const storeSel = document.getElementById('fltStoreId');
        if (storeSel) params.set('store_id', storeSel.value || '0');

        const dateBody = document.getElementById('offDateListBody');
        dateBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Memuat daftar tanggal...</td></tr>';

        fetch('../../api/offline-sync.php?' + params.toString(), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d || !d.success) {
                    dateBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">' + escHtml((d && d.message) || 'Gagal memuat data.') + '</td></tr>';
                    return;
                }
                const sm = d.summary || {};
                document.getElementById('statTotalCount').textContent = Number(sm.total || 0).toLocaleString('id-ID');
                document.getElementById('statConflictCount').textContent = Number(sm.conflict || 0).toLocaleString('id-ID');
                document.getElementById('statResolvedCount').textContent = Number(sm.pending_review || 0).toLocaleString('id-ID');
                document.getElementById('statTotalNominal').textContent = 'Rp ' + Number(sm.total_nominal || 0).toLocaleString('id-ID');

                const rows = Array.isArray(d.rows) ? d.rows : [];
                groupedDates = [];
                if (!rows.length) {
                    backToDateList();
                    dateBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Belum ada transaksi offline sesuai filter.</td></tr>';
                    return;
                }

                const groupMap = {};
                rows.forEach(row => {
                    const dtInfo = formatDateGroupKey(row.offline_created_at || row.synced_at || row.created_at);
                    if (!groupMap[dtInfo.key]) {
                        groupMap[dtInfo.key] = {
                            key: dtInfo.key,
                            label: dtInfo.label,
                            items: [],
                            totalNominal: 0,
                            conflictCount: 0
                        };
                        groupedDates.push(groupMap[dtInfo.key]);
                    }
                    const g = groupMap[dtInfo.key];
                    g.items.push(row);
                    g.totalNominal += Number(row.total || 0);
                    const st = row.effective_status || row.sync_status || (Number(row.needs_stock_opname) === 1 ? 'synced_stock_conflict' : 'synced');
                    if ((st === 'synced_stock_conflict' || Number(row.needs_stock_opname) === 1) && Number(row.conflict_resolved) !== 1) {
                        g.conflictCount++;
                    }
                });

                dateBody.innerHTML = groupedDates.map(g => {
                    const statusBadge = g.conflictCount > 0
                        ? '<span class="badge off-badge-conflict">' + g.conflictCount + ' Konflik</span>'
                        : '<span class="badge off-badge-synced">Normal</span>';
                    return '<tr style="cursor:pointer;" onclick="openDateDetail(\'' + escHtml(g.key) + '\')">' +
                        '<td class="fw-bold text-primary"><i class="far fa-calendar-alt me-2"></i>' + escHtml(g.label) + '</td>' +
                        '<td class="text-center"><span class="badge bg-secondary-subtle text-dark">' + g.items.length + ' transaksi</span></td>' +
                        '<td class="text-center">' + statusBadge + '</td>' +
                        '<td class="text-end fw-semibold">Rp ' + Number(g.totalNominal).toLocaleString('id-ID') + '</td>' +
                        '<td class="text-end"><button type="button" class="btn btn-xs btn-outline-primary py-1 px-2" style="font-size:12px;">Lihat <i class="fas fa-chevron-right ms-1"></i></button></td>' +
                    '</tr>';
                }).join('');

                if (activeDateKey && groupMap[activeDateKey]) {
                    openDateDetail(activeDateKey);
                } else {
                    backToDateList();
                }
            })
            .catch(() => {
                dateBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Kesalahan koneksi saat memuat data monitoring.</td></tr>';
            });
    }

    function openResolveModal(id, clientTxId) {
        document.getElementById('resolveSyncId').value = id;
        document.getElementById('resolveTxSummary').textContent = 'Client TX ID: ' + clientTxId;
        document.getElementById('resolveNotes').value = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('resolveConflictModal')).show();
    }

    function submitResolveConflict() {
        const fd = new FormData();
        fd.set('action', 'resolve_conflict');
        fd.set('sync_id', document.getElementById('resolveSyncId').value);
        fd.set('conflict_notes', document.getElementById('resolveNotes').value);
        fd.set('csrf_token', CSRF_TOKEN);

        fetch('../../api/offline-sync.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(r => r.json())
        .then(d => {
            if (d && d.success) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('resolveConflictModal')).hide();
                loadMonitoringData();
            } else {
                alert((d && d.message) || 'Gagal menyelesaikan konflik.');
            }
        })
        .catch(() => alert('Kesalahan koneksi.'));
    }

    document.addEventListener('DOMContentLoaded', loadMonitoringData);
    </script>
</body>
</html>
