/**
 * Piutang Module - Specific JavaScript Functions
 */

/**
 * Show payment modal for piutang
 * @param {number} id - Piutang ID
 * @param {string} nomor - Nomor Faktur
 * @param {number} sisa - Sisa Piutang
 */
function escapeHtmlPiutang(val) {
    return String(val === null || val === undefined ? '' : val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatLocalYmd(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function openPiutangMobileSheet(el) {
    let data = null;
    try {
        data = JSON.parse(el.getAttribute('data-piutang') || '{}');
    } catch (e) {
        data = {};
    }
    if (!data || !data.id) return;

    if (!window.MobileCrudList || typeof window.MobileCrudList.openDetailSheet !== 'function') {
        lihatDetail(data.id);
        return;
    }

    const isPaid = data.status === 'paid';
    const actions = [
        {
            label: 'Lihat Detail Lengkap',
            icon: 'fas fa-eye',
            btnClass: 'btn-outline-info',
            closeBefore: true,
            onClick: function() {
                lihatDetail(data.id);
            }
        }
    ];
    if (!isPaid) {
        actions.unshift({
            label: 'Bayar Piutang',
            icon: 'fas fa-money-bill',
            btnClass: 'btn-success',
            closeBefore: true,
            onClick: function() {
                bayarPiutang(data.id, data.nomor_faktur, data.sisa_jumlah);
            }
        });
    }

    const namaPlg = data.nama_pelanggan || 'Pelanggan Umum';
    const initial = namaPlg.replace(/[^A-Za-z0-9]/g, '').slice(0, 2).toUpperCase() || 'PT';
    const avatarTone = isPaid ? 'tone-success' : (data.status === 'partial' ? 'tone-warning' : 'tone-danger');

    window.MobileCrudList.openDetailSheet({
        title: namaPlg,
        subtitle: data.nomor_faktur + (data.nomor_struk ? ' • Struk: ' + data.nomor_struk : ''),
        avatar: initial,
        avatarTone: avatarTone,
        badgeText: data.status_label || data.status,
        badgeClass: isPaid ? 'status-success' : (data.status === 'partial' ? 'status-warning' : 'status-danger'),
        fields: [
            { label: 'No. Faktur', value: data.nomor_faktur || '-' },
            { label: 'Jatuh Tempo', value: data.tanggal_jatuh_tempo || '-' },
            { label: 'Total Piutang', value: 'Rp ' + Number(data.total_jumlah || 0).toLocaleString('id-ID') },
            { label: 'Sudah Dibayar', value: 'Rp ' + Number(data.jumlah_dibayar || 0).toLocaleString('id-ID') },
            { label: 'Sisa Piutang', value: 'Rp ' + Number(data.sisa_jumlah || 0).toLocaleString('id-ID'), valueClass: isPaid ? 'text-success fw-bold' : 'text-danger fw-bold', fullWidth: true },
            { label: 'Catatan', value: data.catatan || '-', fullWidth: true }
        ],
        actions: actions
    });
}

function bayarPiutang(id, nomor, sisa) {
    document.getElementById('bayar_piutang_id').value = id;
    document.getElementById('bayar_nomor_faktur').value = nomor;
    document.getElementById('bayar_sisa_piutang').value = formatRupiah(sisa);

    const jumlahInput = document.getElementById('jumlah_pembayaran');
    jumlahInput.value = sisa;
    jumlahInput.max = sisa;

    // Validate payment amount on input (assign single handler without stacking)
    jumlahInput.oninput = function () {
        const value = parseFloat(this.value);
        if (value > sisa) {
            this.value = sisa;
        }
        if (value < 0) {
            this.value = 0;
        }
    };

    const modal = new bootstrap.Modal(document.getElementById('bayarPiutangModal'));
    modal.show();
}

/**
 * Navigate to piutang detail page
 * @param {number} id - Piutang ID
 */
function lihatDetail(id) {
    window.location.href = 'detail_piutang.php?id=' + id;
}

/**
 * Real-time filter for Piutang table
 */
function filterPiutangTable() {
    const searchInput = document.getElementById('searchPiutang');
    const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const statusFilter = document.getElementById('filterStatusPiutang') ? document.getElementById('filterStatusPiutang').value : '';
    const tempoFilter = document.getElementById('filterJatuhTempoPiutang') ? document.getElementById('filterJatuhTempoPiutang').value : '';

    const rows = document.querySelectorAll('#piutangTableBody tr');
    const mobileCards = document.querySelectorAll('#mobilePiutangList .mobile-crud-item');
    let visibleCount = 0;

    const now = new Date();
    const todayStr = formatLocalYmd(now);
    const startOfWeek = new Date(now);
    startOfWeek.setDate(now.getDate() - now.getDay());
    const endOfWeek = new Date(now);
    endOfWeek.setDate(now.getDate() + (6 - now.getDay()));
    const startOfWeekStr = formatLocalYmd(startOfWeek);
    const endOfWeekStr = formatLocalYmd(endOfWeek);

    const yearMonth = todayStr.slice(0, 7);

    const matchPiutangItem = (el) => {
        const faktur = el.getAttribute('data-faktur') || '';
        const pelanggan = el.getAttribute('data-pelanggan') || '';
        const struk = el.getAttribute('data-struk') || '';
        const catatan = el.getAttribute('data-catatan') || '';
        const status = el.getAttribute('data-status') || '';
        const tempo = el.getAttribute('data-tempo') || '';

        const matchQuery = !query ||
            faktur.includes(query) ||
            pelanggan.includes(query) ||
            struk.includes(query) ||
            catatan.includes(query);

        const matchStatus = !statusFilter || status === statusFilter;

        let matchTempo = true;
        if (tempoFilter === 'today') {
            matchTempo = (tempo === todayStr);
        } else if (tempoFilter === 'week') {
            matchTempo = (tempo >= startOfWeekStr && tempo <= endOfWeekStr);
        } else if (tempoFilter === 'month') {
            matchTempo = tempo.startsWith(yearMonth);
        } else if (tempoFilter === 'overdue') {
            matchTempo = (tempo < todayStr && status !== 'paid');
        }

        return matchQuery && matchStatus && matchTempo;
    };

    rows.forEach(row => {
        if (matchPiutangItem(row)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    let mobileVisible = 0;
    mobileCards.forEach(card => {
        if (matchPiutangItem(card)) {
            card.style.display = '';
            mobileVisible++;
        } else {
            card.style.display = 'none';
        }
    });

    const mobileEmpty = document.getElementById('mobilePiutangEmpty');
    if (mobileEmpty) {
        mobileEmpty.style.display = mobileVisible === 0 ? 'block' : 'none';
    }

    updatePiutangBadge(visibleCount, rows.length);
}

/**
 * Sort Piutang table dynamically
 */
function sortPiutangTable() {
    const sortSelect = document.getElementById('sortPiutang');
    if (!sortSelect) return;
    const sortVal = sortSelect.value;
    const tbody = document.getElementById('piutangTableBody');
    const mobileList = document.getElementById('mobilePiutangList');

    const sortPiutangComparator = (a, b) => {
        const idA = parseInt(a.getAttribute('data-id')) || 0;
        const idB = parseInt(b.getAttribute('data-id')) || 0;
        const sisaA = parseFloat(a.getAttribute('data-sisa')) || 0;
        const sisaB = parseFloat(b.getAttribute('data-sisa')) || 0;
        const tempoA = a.getAttribute('data-tempo') || '';
        const tempoB = b.getAttribute('data-tempo') || '';
        const pelA = a.getAttribute('data-pelanggan') || '';
        const pelB = b.getAttribute('data-pelanggan') || '';

        switch (sortVal) {
            case 'terbaru':
                return idB - idA;
            case 'terlama':
                return idA - idB;
            case 'tempo_asc':
                return tempoA.localeCompare(tempoB);
            case 'tempo_desc':
                return tempoB.localeCompare(tempoA);
            case 'sisa_desc':
                return sisaB - sisaA;
            case 'sisa_asc':
                return sisaA - sisaB;
            case 'pelanggan_asc':
                return pelA.localeCompare(pelB);
            default:
                return idB - idA;
        }
    };

    if (tbody) {
        const rows = Array.from(tbody.querySelectorAll('tr'));
        rows.sort(sortPiutangComparator);
        rows.forEach(r => tbody.appendChild(r));
    }

    if (mobileList) {
        const cards = Array.from(mobileList.querySelectorAll('.mobile-crud-item'));
        cards.sort(sortPiutangComparator);
        cards.forEach(c => mobileList.appendChild(c));
    }
}

function updatePiutangBadge(visible, total) {
    const badge = document.getElementById('totalPiutangBadge');
    if (!badge) return;
    if (visible === total) {
        badge.textContent = `Total: ${total} Piutang`;
    } else {
        badge.textContent = `Menampilkan ${visible} dari ${total} Piutang`;
    }
}

/**
 * Export Piutang Data to Excel (.xlsx) using SheetJS
 */
function exportDataPiutang() {
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const btn = document.getElementById('btnExportPiutang');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunduh...';
    }

    try {
        const rows = document.querySelectorAll('#piutangTableBody tr');
        const headers = [
            'No',
            'No. Faktur',
            'Nama Pelanggan',
            'Total Piutang (Rp)',
            'Jumlah Dibayar (Rp)',
            'Sisa Piutang (Rp)',
            'Tanggal Jatuh Tempo',
            'Status'
        ];

        const exportRows = [headers];
        let index = 1;

        rows.forEach(row => {
            if (row.style.display !== 'none') {
                const faktur = row.cells[0].textContent.trim();
                const pelanggan = row.cells[1].textContent.trim();
                const total = parseFloat(row.getAttribute('data-total')) || 0;
                const dibayar = parseFloat(row.getAttribute('data-dibayar')) || 0;
                const sisa = parseFloat(row.getAttribute('data-sisa')) || 0;
                const tempo = row.cells[5].textContent.trim();
                const status = row.cells[6].textContent.trim();

                exportRows.push([
                    index++,
                    faktur,
                    pelanggan,
                    total,
                    dibayar,
                    sisa,
                    tempo,
                    status
                ]);
            }
        });

        const ws = XLSX.utils.aoa_to_sheet(exportRows);
        ws['!cols'] = [
            { wch: 6 },
            { wch: 22 },
            { wch: 28 },
            { wch: 20 },
            { wch: 20 },
            { wch: 20 },
            { wch: 18 },
            { wch: 16 }
        ];

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Data Piutang');

        const now = new Date();
        const dateStr = now.toISOString().slice(0, 10);
        XLSX.writeFile(wb, `Data_Piutang_${dateStr}.xlsx`);
    } catch (e) {
        console.error('Export Error:', e);
        alert('Gagal mengekspor data piutang: ' + e.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}

/**
 * Download official Excel template for importing piutang
 */
function downloadTemplateImportPiutang() {
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const headers = [
        'No. Faktur',
        'Nama Pelanggan',
        'No. Struk',
        'Total Piutang',
        'Sudah Dibayar',
        'Tanggal Jatuh Tempo',
        'Catatan'
    ];

    const todayStr = new Date().toISOString().slice(0, 10);
    const sampleRows = [
        headers,
        ['', 'Budi Santoso', 'STR202610180001', 500000, 100000, todayStr, 'Piutang beras pandan wangi'],
        ['', 'Toko Beras Makmur', '', 1250000, 0, todayStr, 'Pengiriman 10 karung'],
        ['', 'Siti Rahma', '', 350000, 0, todayStr, 'Belanja toko']
    ];

    const guideRows = [
        ['PETUNJUK PENGISIAN TEMPLATE IMPORT PIUTANG'],
        [''],
        ['1. Kolom No. Faktur', 'Opsional. Jika dikosongkan, sistem akan otomatis membuat nomor faktur unik (PIUYYYYMMDDxxxx).'],
        ['2. Kolom Nama Pelanggan', 'WAJIB diisi. Jika nama pelanggan belum terdaftar, sistem akan otomatis mendaftarkannya.'],
        ['3. Kolom No. Struk', 'Opsional. Nomor struk transaksi penjualan terkait (jika ada).'],
        ['4. Kolom Total Piutang', 'WAJIB diisi berupa angka positif (lebih dari 0).'],
        ['5. Kolom Sudah Dibayar', 'Opsional. Jumlah nominal yang sudah dicicil/dibayar sebelumnya (default 0).'],
        ['6. Kolom Tanggal Jatuh Tempo', 'WAJIB diisi dengan format YYYY-MM-DD (Contoh: 2026-11-20).'],
        ['7. Kolom Catatan', 'Opsional. Keterangan atau catatan tambahan piutang.']
    ];

    const ws = XLSX.utils.aoa_to_sheet(sampleRows);
    ws['!cols'] = [
        { wch: 18 },
        { wch: 25 },
        { wch: 20 },
        { wch: 16 },
        { wch: 16 },
        { wch: 22 },
        { wch: 30 }
    ];

    const wsGuide = XLSX.utils.aoa_to_sheet(guideRows);
    wsGuide['!cols'] = [{ wch: 25 }, { wch: 80 }];

    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template Piutang');
    XLSX.utils.book_append_sheet(wb, wsGuide, 'Petunjuk Pengisian');

    XLSX.writeFile(wb, 'Template_Import_Piutang.xlsx');
}

let parsedPiutangRows = [];

function handlePiutangFileSelect(event) {
    const file = event.target.files[0];
    if (!file) return;

    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const reader = new FileReader();
    reader.onload = function (e) {
        try {
            const data = new Uint8Array(e.target.result);
            const workbook = XLSX.read(data, { type: 'array' });
            const firstSheetName = workbook.SheetNames[0];
            const worksheet = workbook.Sheets[firstSheetName];
            const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });

            if (jsonData.length <= 1) {
                alert('File Excel kosong atau hanya berisi judul.');
                return;
            }

            const headerRow = jsonData[0].map(h => String(h || '').trim().toLowerCase());
            const rows = [];

            for (let i = 1; i < jsonData.length; i++) {
                const row = jsonData[i];
                if (!row || row.length === 0 || !row.some(cell => String(cell || '').trim() !== '')) {
                    continue;
                }

                const item = {};
                headerRow.forEach((colName, cIdx) => {
                    item[colName] = row[cIdx] !== undefined ? String(row[cIdx]).trim() : '';
                });

                // Normalisasi kolom
                const nama = item['nama pelanggan'] || item['pelanggan'] || item['nama_pelanggan'] || item['nama'] || '';
                const total = parseFloat(item['total piutang'] || item['total'] || item['total_jumlah'] || 0) || 0;
                if (!nama || total <= 0) continue;

                const dibayar = parseFloat(item['sudah dibayar'] || item['dibayar'] || item['jumlah_dibayar'] || 0) || 0;
                const sisa = Math.max(0, total - dibayar);

                rows.push({
                    nomor_faktur: item['no. faktur'] || item['no faktur'] || item['nomor_faktur'] || item['faktur'] || '',
                    nama_pelanggan: nama,
                    nomor_struk: item['no. struk'] || item['no struk'] || item['nomor_struk'] || item['struk'] || '',
                    total_jumlah: total,
                    jumlah_dibayar: dibayar,
                    sisa_jumlah: sisa,
                    tanggal_jatuh_tempo: item['tanggal jatuh tempo'] || item['jatuh tempo'] || item['tanggal_jatuh_tempo'] || '',
                    catatan: item['catatan'] || item['keterangan'] || ''
                });
            }

            parsedPiutangRows = rows;
            renderPiutangImportPreview(rows);
        } catch (err) {
            console.error('File parsing error:', err);
            alert('Gagal membaca file Excel: ' + err.message);
        }
    };
    reader.readAsArrayBuffer(file);
}

function renderPiutangImportPreview(rows) {
    const previewContainer = document.getElementById('importPiutangPreviewContainer');
    const tbody = document.querySelector('#importPiutangPreviewTable tbody');
    const rowCountEl = document.getElementById('importPiutangRowCount');
    const btnExecute = document.getElementById('btnExecuteImportPiutang');

    if (!previewContainer || !tbody) return;

    tbody.innerHTML = '';
    rowCountEl.textContent = rows.length;

    if (rows.length === 0) {
        previewContainer.style.display = 'none';
        btnExecute.disabled = true;
        alert('Tidak ada baris data piutang valid yang terdeteksi.');
        return;
    }

    const previewLimit = Math.min(rows.length, 10);
    for (let i = 0; i < previewLimit; i++) {
        const r = rows[i];
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${i + 1}</td>
            <td><span class="badge bg-light text-dark">${escapeHtmlPiutang(r.nomor_faktur) || '(Otomatis)'}</span></td>
            <td><strong>${escapeHtmlPiutang(r.nama_pelanggan)}</strong></td>
            <td>Rp ${r.total_jumlah.toLocaleString('id-ID')}</td>
            <td>Rp ${r.jumlah_dibayar.toLocaleString('id-ID')}</td>
            <td style="color: #dc2626; font-weight: bold;">Rp ${r.sisa_jumlah.toLocaleString('id-ID')}</td>
            <td>${escapeHtmlPiutang(r.tanggal_jatuh_tempo) || '-'}</td>
        `;
        tbody.appendChild(tr);
    }

    if (rows.length > 10) {
        const trMore = document.createElement('tr');
        trMore.innerHTML = `<td colspan="7" class="text-center text-muted font-italic">... dan ${rows.length - 10} baris lainnya</td>`;
        tbody.appendChild(trMore);
    }

    previewContainer.style.display = 'block';
    btnExecute.disabled = false;
}

function executeImportPiutang() {
    if (!parsedPiutangRows || parsedPiutangRows.length === 0) {
        alert('Tidak ada data piutang untuk diimpor.');
        return;
    }

    const btn = document.getElementById('btnExecuteImportPiutang');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
    }

    const formData = new FormData();
    formData.append('action', 'import_rows');
    formData.append('rows', JSON.stringify(parsedPiutangRows));

    fetch('process_import_piutang.php', {
        method: 'POST',
        body: formData
    })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert(data.message || 'Import data piutang berhasil!');
                window.location.reload();
            } else {
                alert('Gagal import data piutang: ' + (data.message || 'Terjadi kesalahan'));
            }
        })
        .catch(err => {
            console.error('Import error:', err);
            alert('Gagal menghubungi server: ' + err.message);
        })
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
}

// Initialize piutang page
document.addEventListener('DOMContentLoaded', function () {
    // Initial table count and filter
    filterPiutangTable();

    // Validate payment form before submit
    const paymentForm = document.querySelector('#bayarPiutangModal form');
    if (paymentForm) {
        paymentForm.addEventListener('submit', function (e) {
            const jumlah = parseFloat(document.getElementById('jumlah_pembayaran').value);
            const sisa = parseFloat(document.getElementById('jumlah_pembayaran').max);

            if (jumlah <= 0) {
                e.preventDefault();
                alert('Jumlah pembayaran harus lebih dari 0');
                return false;
            }

            if (jumlah > sisa) {
                e.preventDefault();
                alert('Jumlah pembayaran melebihi sisa piutang');
                return false;
            }

            return confirmAction('Apakah Anda yakin ingin memproses pembayaran ini?');
        });
    }
});
