/**
 * Pelanggan Module - Specific JavaScript Functions
 */

function validatePhone(telepon) {
    const cleaned = String(telepon || '').trim();
    if (!cleaned) return true;
    return /^[+\d][\d\s().-]{5,20}$/.test(cleaned);
}

function validateEmail(email) {
    const cleaned = String(email || '').trim();
    if (!cleaned) return true;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleaned);
}

function openPelangganMobileSheet(elOrData) {
    let data = elOrData;
    if (elOrData && typeof elOrData.getAttribute === 'function') {
        try {
            data = JSON.parse(elOrData.getAttribute('data-plg') || '{}');
        } catch (e) {
            data = {};
        }
    }
    if (!data || !data.id) return;

    if (!window.MobileCrudList || typeof window.MobileCrudList.openDetailSheet !== 'function') {
        editPelanggan(data);
        return;
    }

    const totalBelanja = parseFloat(data.total_pembelian_real || 0) || 0;
    const poinVal = parseInt(data.poin || 0, 10) || 0;
    const isAktif = parseInt(data.aktif || 0, 10) === 1;

    const namaPlg = data.nama || 'Pelanggan';
    const initial = namaPlg.replace(/[^A-Za-z0-9]/g, '').slice(0, 2).toUpperCase() || 'PL';

    window.MobileCrudList.openDetailSheet({
        title: namaPlg,
        subtitle: (data.kode || '-') + ' • ' + (data.nama_level || 'Eceran'),
        avatar: initial,
        avatarTone: isAktif ? 'tone-primary' : 'tone-dark',
        badgeText: isAktif ? 'Aktif' : 'Nonaktif',
        badgeClass: isAktif ? 'status-success' : 'status-muted',
        fields: [
            { label: 'Kode Pelanggan', value: data.kode || '-' },
            { label: 'Level', value: data.nama_level || 'Eceran' },
            { label: 'Telepon', value: data.telepon || '-' },
            { label: 'Kota', value: data.kota || '-' },
            { label: 'Email', value: data.surel || '-', fullWidth: true },
            { label: 'Alamat', value: data.alamat || '-', fullWidth: true },
            { label: 'Total Belanja', value: 'Rp ' + totalBelanja.toLocaleString('id-ID'), valueClass: 'text-primary fw-bold' },
            { label: 'Total Poin', value: poinVal.toLocaleString('id-ID') + ' Poin', valueClass: 'text-warning-emphasis fw-bold' }
        ],
        actions: [
            {
                label: 'Edit Pelanggan',
                icon: 'fas fa-edit',
                btnClass: 'btn-primary',
                closeBefore: true,
                onClick: function() {
                    editPelanggan(data);
                }
            }
        ]
    });
}

/**
 * Populate edit modal with customer data
 * @param {Object} data - Customer data object
 */
function editPelanggan(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_kode').value = data.kode;
    document.getElementById('edit_nama').value = data.nama;
    if (document.getElementById('edit_level_id')) {
        document.getElementById('edit_level_id').value = data.level_id || '';
    }
    document.getElementById('edit_telepon').value = data.telepon || '';
    document.getElementById('edit_surel').value = data.surel || '';
    document.getElementById('edit_kota').value = data.kota || '';
    document.getElementById('edit_alamat').value = data.alamat || '';
    document.getElementById('edit_aktif').value = data.aktif;
    if (document.getElementById('edit_poin')) {
        document.getElementById('edit_poin').value = data.poin || 0;
    }
    
    const modal = new bootstrap.Modal(document.getElementById('editPelangganModal'));
    modal.show();
}

/**
 * Filter pelanggan table in real-time
 */
function filterPelangganTable() {
    const searchInput = document.getElementById('searchPelanggan');
    const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const statusFilter = document.getElementById('filterStatusPelanggan') ? document.getElementById('filterStatusPelanggan').value : '';
    const poinFilter = document.getElementById('filterPoinPelanggan') ? document.getElementById('filterPoinPelanggan').value : '';
    const levelFilter = document.getElementById('filterLevelPelanggan') ? document.getElementById('filterLevelPelanggan').value : '';

    const rows = document.querySelectorAll('#pelangganTableBody tr');
    const mobileCards = document.querySelectorAll('#mobilePelangganList .mobile-crud-item');
    let visibleCount = 0;

    const matchItem = (el) => {
        const nama = el.getAttribute('data-nama') || '';
        const telepon = el.getAttribute('data-telepon') || '';
        const email = el.getAttribute('data-email') || '';
        const kota = el.getAttribute('data-kota') || '';
        const kode = el.getAttribute('data-kode') || '';
        const status = el.getAttribute('data-status') || '';
        const level = el.getAttribute('data-level') || '';
        const poin = parseInt(el.getAttribute('data-poin')) || 0;

        const matchQuery = !query || 
            nama.includes(query) || 
            telepon.includes(query) || 
            email.includes(query) || 
            kota.includes(query) || 
            kode.includes(query);

        const matchStatus = !statusFilter || status === statusFilter;
        const matchLevel = !levelFilter || level === levelFilter;

        let matchPoin = true;
        if (poinFilter === 'has_points') {
            matchPoin = poin > 0;
        } else if (poinFilter === 'no_points') {
            matchPoin = poin === 0;
        }

        return matchQuery && matchStatus && matchPoin && matchLevel;
    };

    rows.forEach(row => {
        if (matchItem(row)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    let mobileVisible = 0;
    mobileCards.forEach(card => {
        if (matchItem(card)) {
            card.style.display = '';
            mobileVisible++;
        } else {
            card.style.display = 'none';
        }
    });

    const emptyMobile = document.getElementById('mobilePelangganEmpty');
    if (emptyMobile) {
        emptyMobile.style.display = mobileVisible === 0 ? 'block' : 'none';
    }

    updatePelangganBadge(visibleCount, rows.length);
}

/**
 * Sort pelanggan table dynamically
 */
function sortPelangganTable() {
    const sortSelect = document.getElementById('sortPelanggan');
    if (!sortSelect) return;
    const sortVal = sortSelect.value;
    const tbody = document.getElementById('pelangganTableBody');
    const mobileList = document.getElementById('mobilePelangganList');

    const sortComparator = (a, b) => {
        const namaA = a.getAttribute('data-nama') || '';
        const namaB = b.getAttribute('data-nama') || '';
        const poinA = parseInt(a.getAttribute('data-poin')) || 0;
        const poinB = parseInt(b.getAttribute('data-poin')) || 0;
        const belanjaA = parseFloat(a.getAttribute('data-belanja')) || 0;
        const belanjaB = parseFloat(b.getAttribute('data-belanja')) || 0;
        const idA = parseInt(a.getAttribute('data-id')) || 0;
        const idB = parseInt(b.getAttribute('data-id')) || 0;

        switch (sortVal) {
            case 'nama_asc':
                return namaA.localeCompare(namaB);
            case 'nama_desc':
                return namaB.localeCompare(namaA);
            case 'poin_desc':
                return poinB - poinA;
            case 'poin_asc':
                return poinA - poinB;
            case 'belanja_desc':
                return belanjaB - belanjaA;
            case 'belanja_asc':
                return belanjaA - belanjaB;
            case 'terbaru':
                return idB - idA;
            default:
                return namaA.localeCompare(namaB);
        }
    };

    if (tbody) {
        const rows = Array.from(tbody.querySelectorAll('tr'));
        rows.sort(sortComparator);
        rows.forEach(r => tbody.appendChild(r));
    }

    if (mobileList) {
        const cards = Array.from(mobileList.querySelectorAll('.mobile-crud-item'));
        cards.sort(sortComparator);
        cards.forEach(c => mobileList.appendChild(c));
    }
}

function updatePelangganBadge(visible, total) {
    const badge = document.getElementById('totalPelangganBadge');
    if (!badge) return;
    if (visible === total) {
        badge.textContent = `Total: ${total} Pelanggan`;
    } else {
        badge.textContent = `Menampilkan ${visible} dari ${total} Pelanggan`;
    }
}

/**
 * Export pelanggan data to Excel (.xlsx) using SheetJS
 */
function exportDataPelanggan() {
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const btn = document.getElementById('btnExportPelanggan');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunduh...';
    }

    try {
        const rows = document.querySelectorAll('#pelangganTableBody tr');
        const headers = [
            'No',
            'Kode Pelanggan',
            'Nama Pelanggan',
            'Level Pelanggan',
            'Nomor Telepon',
            'Email',
            'Kota',
            'Total Pembelian (Rp)',
            'Poin Reward',
            'Status'
        ];

        const exportRows = [headers];
        let index = 1;

        rows.forEach(row => {
            if (row.style.display !== 'none') {
                const kode = row.cells[0].textContent.trim();
                const nama = row.cells[1].textContent.trim();
                const level = row.cells[2].textContent.trim();
                const telepon = row.cells[3].textContent.trim();
                const email = row.cells[4].textContent.trim();
                const kota = row.cells[5].textContent.trim();
                const belanja = parseFloat(row.getAttribute('data-belanja')) || 0;
                const poin = parseInt(row.getAttribute('data-poin')) || 0;
                const status = row.getAttribute('data-status') === 'aktif' ? 'Aktif' : 'Nonaktif';

                exportRows.push([
                    index++,
                    kode,
                    nama,
                    level,
                    telepon,
                    email,
                    kota,
                    belanja,
                    poin,
                    status
                ]);
            }
        });

        const ws = XLSX.utils.aoa_to_sheet(exportRows);
        ws['!cols'] = [
            { wch: 6 },
            { wch: 15 },
            { wch: 28 },
            { wch: 16 },
            { wch: 18 },
            { wch: 24 },
            { wch: 16 },
            { wch: 22 },
            { wch: 14 },
            { wch: 12 }
        ];

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Data Pelanggan');

        const now = new Date();
        const dateStr = now.toISOString().slice(0, 10);
        XLSX.writeFile(wb, `Data_Pelanggan_${dateStr}.xlsx`);
    } catch (e) {
        console.error('Export Error:', e);
        alert('Gagal mengekspor data: ' + e.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}

/**
 * Download official Excel template for importing customers
 */
function downloadTemplateImportPelanggan() {
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const headers = ['Kode', 'Nama', 'Telepon', 'Email', 'Kota', 'Alamat', 'Poin', 'Status'];
    const sampleRows = [
        headers,
        ['', 'Budi Santoso', '081234567890', 'budi@example.com', 'Bogor', 'Jl. Veteran No. 12', 50, 'Aktif'],
        ['', 'Toko Beras Makmur', '085711223344', 'makmur@gmail.com', 'Jakarta', 'Pasar Induk Cipinang', 120, 'Aktif'],
        ['', 'Siti Rahma', '081987654321', '', 'Depok', 'Jl. Margonda Raya', 0, 'Aktif']
    ];

    const guideRows = [
        ['PETUNJUK PENGISIAN TEMPLATE IMPORT PELANGGAN'],
        [''],
        ['1. Kolom Kode', 'Opsional. Jika kosong, sistem otomatis membuatkan kode unik PLGxxxx.'],
        ['2. Kolom Nama', 'WAJIB diisi. Nama pelanggan atau toko.'],
        ['3. Kolom Telepon', 'Opsional / Disarankan. Nomor HP/WhatsApp aktif.'],
        ['4. Kolom Email', 'Opsional. Alamat email pelanggan.'],
        ['5. Kolom Kota', 'Opsional. Kota tempat tinggal/toko.'],
        ['6. Kolom Alamat', 'Opsional. Alamat lengkap pelanggan.'],
        ['7. Kolom Poin', 'Opsional. Saldo poin awal (angka bulat, default 0).'],
        ['8. Kolom Status', 'Opsional. Aktif atau Nonaktif (default Aktif).']
    ];

    const ws = XLSX.utils.aoa_to_sheet(sampleRows);
    ws['!cols'] = [
        { wch: 12 },
        { wch: 25 },
        { wch: 18 },
        { wch: 22 },
        { wch: 15 },
        { wch: 30 },
        { wch: 10 },
        { wch: 10 }
    ];

    const wsGuide = XLSX.utils.aoa_to_sheet(guideRows);
    wsGuide['!cols'] = [{ wch: 25 }, { wch: 80 }];

    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template Pelanggan');
    XLSX.utils.book_append_sheet(wb, wsGuide, 'Petunjuk Pengisian');

    XLSX.writeFile(wb, 'Template_Import_Pelanggan.xlsx');
}

let parsedPelangganRows = [];

function handlePelangganFileSelect(event) {
    const file = event.target.files[0];
    if (!file) return;

    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum siap. Silakan muat ulang halaman.');
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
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
                const nama = item['nama'] || item['nama pelanggan'] || item['nama_pelanggan'] || '';
                if (!nama) continue;

                rows.push({
                    kode: item['kode'] || item['kode pelanggan'] || item['kode_pelanggan'] || '',
                    nama: nama,
                    telepon: item['telepon'] || item['no telepon'] || item['no. telepon'] || item['hp'] || item['whatsapp'] || '',
                    surel: item['email'] || item['surel'] || '',
                    kota: item['kota'] || '',
                    alamat: item['alamat'] || '',
                    poin: parseInt(item['poin'] || item['poin reward'] || 0) || 0,
                    aktif: item['status'] || 'Aktif'
                });
            }

            parsedPelangganRows = rows;
            renderPelangganImportPreview(rows);
        } catch (err) {
            console.error('File parsing error:', err);
            alert('Gagal membaca file Excel: ' + err.message);
        }
    };
    reader.readAsArrayBuffer(file);
}

function renderPelangganImportPreview(rows) {
    const previewContainer = document.getElementById('importPelangganPreviewContainer');
    const tbody = document.querySelector('#importPelangganPreviewTable tbody');
    const rowCountEl = document.getElementById('importPelangganRowCount');
    const btnExecute = document.getElementById('btnExecuteImportPelanggan');

    if (!previewContainer || !tbody) return;

    tbody.innerHTML = '';
    rowCountEl.textContent = rows.length;

    if (rows.length === 0) {
        previewContainer.style.display = 'none';
        btnExecute.disabled = true;
        alert('Tidak ada baris data pelanggan valid yang terdeteksi.');
        return;
    }

    const previewLimit = Math.min(rows.length, 10);
    for (let i = 0; i < previewLimit; i++) {
        const r = rows[i];
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${i + 1}</td>
            <td><span class="badge bg-light text-dark">${r.kode || '(Otomatis)'}</span></td>
            <td><strong>${r.nama}</strong></td>
            <td>${r.telepon || '-'}</td>
            <td>${r.kota || '-'}</td>
            <td><span class="badge bg-warning text-dark">${r.poin} Poin</span></td>
        `;
        tbody.appendChild(tr);
    }

    if (rows.length > 10) {
        const trMore = document.createElement('tr');
        trMore.innerHTML = `<td colspan="6" class="text-center text-muted font-italic">... dan ${rows.length - 10} baris lainnya</td>`;
        tbody.appendChild(trMore);
    }

    previewContainer.style.display = 'block';
    btnExecute.disabled = false;
}

function executeImportPelanggan() {
    if (!parsedPelangganRows || parsedPelangganRows.length === 0) {
        alert('Tidak ada data untuk diimpor.');
        return;
    }

    const btn = document.getElementById('btnExecuteImportPelanggan');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
    }

    const formData = new FormData();
    formData.append('action', 'import_rows');
    formData.append('rows', JSON.stringify(parsedPelangganRows));

    fetch('process_import_pelanggan.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            alert(data.message || 'Import pelanggan berhasil!');
            window.location.reload();
        } else {
            alert('Gagal import data: ' + (data.message || 'Terjadi kesalahan'));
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

document.addEventListener('DOMContentLoaded', function() {
    // Validate add pelanggan form
    const addForm = document.querySelector('#addPelangganModal form');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            const telepon = this.querySelector('[name="telepon"]').value.trim();
            const surel = this.querySelector('[name="surel"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama pelanggan minimal 3 karakter');
                return false;
            }
            
            if (telepon && !validatePhone(telepon)) {
                e.preventDefault();
                alert('Format nomor telepon tidak valid');
                return false;
            }
            
            if (surel && !validateEmail(surel)) {
                e.preventDefault();
                alert('Format email tidak valid');
                return false;
            }
            
            return true;
        });
    }
    
    // Validate edit pelanggan form
    const editForm = document.querySelector('#editPelangganModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            const nama = this.querySelector('[name="nama"]').value.trim();
            const telepon = this.querySelector('[name="telepon"]').value.trim();
            const surel = this.querySelector('[name="surel"]').value.trim();
            
            if (nama.length < 3) {
                e.preventDefault();
                alert('Nama pelanggan minimal 3 karakter');
                return false;
            }
            
            if (telepon && !validatePhone(telepon)) {
                e.preventDefault();
                alert('Format nomor telepon tidak valid');
                return false;
            }
            
            if (surel && !validateEmail(surel)) {
                e.preventDefault();
                alert('Format email tidak valid');
                return false;
            }
            
            return confirmAction('Apakah Anda yakin ingin mengupdate data pelanggan ini?');
        });
    }

    // Update count badge and table status
    filterPelangganTable();
});

/// ============================================================
// FITUR SINKRONISASI & AMBIL KONTAK DARI HP (Contact Picker API & Fallback)
// ============================================================
window.__detectedContacts = [];
let cachedContactProperties = ['name', 'tel'];

// Deteksi apakah browser & platform mendukung Contact Picker API
function isContactPickerAvailable() {
    return (
        'contacts' in navigator &&
        navigator.contacts !== null &&
        navigator.contacts !== undefined &&
        typeof navigator.contacts.select === 'function'
    );
}

// Inisialisasi awal property yang didukung platform
if (isContactPickerAvailable() && typeof navigator.contacts.getProperties === 'function') {
    navigator.contacts.getProperties()
        .then(function(props) {
            if (Array.isArray(props) && props.length > 0) {
                cachedContactProperties = props;
            }
        })
        .catch(function(err) {
            console.warn('Gagal membaca properties kontak:', err);
        });
}

function getSafeContactProperties() {
    const desired = ['name', 'tel'].filter(function(p) {
        return cachedContactProperties.includes(p);
    });
    return (desired.length > 0) ? desired : ['name', 'tel'];
}

// Bersihkan format nomor telepon (misal: +62 812-3456-7890 -> 081234567890)
function cleanPhoneNumber(raw) {
    if (!raw) return '';
    let cleaned = String(raw).replace(/[\s\-\(\)\.]/g, '').trim();
    if (cleaned.startsWith('+62')) {
        cleaned = '0' + cleaned.substring(3);
    } else if (cleaned.startsWith('62')) {
        cleaned = '0' + cleaned.substring(2);
    }
    return cleaned.replace(/[^0-9]/g, '');
}

// Tampilkan notifikasi alert pada Form Tambah Pelanggan
function showAddFormContactAlert(message, type) {
    type = type || 'success';
    const alertBox = document.getElementById('addFormContactAlert');
    if (!alertBox) return;
    alertBox.className = 'alert alert-' + type + ' py-2 px-3 mb-3';
    alertBox.innerHTML = message;
    alertBox.style.display = 'block';
}

// Terapkan kontak yang dipilih ke input field Form Tambah Pelanggan
function applyContactToAddForm(c) {
    const name = (c.name && c.name[0]) ? c.name[0].trim() : (c.nama ? String(c.nama).trim() : '');
    let tel = (c.tel && c.tel[0]) ? c.tel[0].trim() : (c.telepon ? String(c.telepon).trim() : '');
    let email = (c.email && c.email[0]) ? c.email[0].trim() : (c.surel ? String(c.surel).trim() : '');
    let address = (c.alamat ? String(c.alamat).trim() : '');
    
    if (c.address && c.address[0]) {
        const addrObj = c.address[0];
        if (typeof addrObj === 'string') {
            address = addrObj;
        } else if (typeof addrObj === 'object') {
            address = [addrObj.addressLine, addrObj.city, addrObj.region].filter(Boolean).join(', ');
        }
    }

    const cleanTel = cleanPhoneNumber(tel);

    const namaInput = document.getElementById('add_nama');
    if (namaInput && name) {
        namaInput.value = name;
        namaInput.dispatchEvent(new Event('input', { bubbles: true }));
    }

    const telInput = document.getElementById('add_telepon');
    if (telInput && (cleanTel || tel)) {
        telInput.value = cleanTel || tel;
        telInput.dispatchEvent(new Event('input', { bubbles: true }));
    }

    const emailInput = document.getElementById('add_surel');
    if (emailInput && email && !emailInput.value) {
        emailInput.value = email;
    }

    const alamatInput = document.getElementById('add_alamat');
    if (alamatInput && address && !alamatInput.value) {
        alamatInput.value = address;
    }

    showAddFormContactAlert('<i class="fas fa-check-circle me-1"></i> Kontak berhasil diambil: <strong>' + escapeHtml(name || 'Pelanggan') + '</strong> (' + escapeHtml(cleanTel || tel || 'Tanpa nomor') + ')', 'success');
}

// Ambil single contact langsung dari HP untuk modal Tambah Pelanggan
function pickContactForAddForm() {
    const alertBox = document.getElementById('addFormContactAlert');
    if (alertBox) alertBox.style.display = 'none';

    if (isContactPickerAvailable()) {
        const props = getSafeContactProperties();
        // Langsung panggil tanpa await agar transient user activation tidak kedaluwarsa
        navigator.contacts.select(props, { multiple: false })
            .then(function(contacts) {
                if (contacts && contacts.length > 0) {
                    applyContactToAddForm(contacts[0]);
                }
            })
            .catch(function(err) {
                if (err.name === 'AbortError') {
                    // Pengguna membatalkan pemilihan kontak
                    return;
                }
                console.error('Contact picker error:', err);
                showAddFormContactAlert('<i class="fas fa-exclamation-circle me-1"></i> Gagal mengakses kontak: ' + (err.message || 'Izin ditolak atau dibatalkan.'), 'danger');
            });
    } else {
        // Fallback jika API tidak aktif (misal koneksi HTTP non-localhost atau browser PC)
        handleContactPickerFallbackForAddForm();
    }
}

// Fallback jika Contact Picker API tidak aktif di sesi saat ini
function handleContactPickerFallbackForAddForm() {
    const isLocal = (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');
    const isHttps = (window.location.protocol === 'https:');
    
    let tipMsg = '';
    if (!isHttps && !isLocal) {
        tipMsg = '<div class="mt-1 small text-muted"><i class="fas fa-shield-alt me-1"></i> Android Chrome mewajibkan koneksi aman (HTTPS / Localhost) untuk membaca buku kontak secara langsung.</div>';
    }

    showAddFormContactAlert(
        '<div class="d-flex flex-column gap-2">' +
            '<div><i class="fas fa-info-circle me-1"></i> <strong>Akses Kontak Alternatif:</strong> Silakan pilih file kontak (.vcf) yang diekspor dari kontak HP Anda, atau gunakan fitur tempel kontak.</div>' +
            tipMsg +
            '<div class="d-flex gap-2 mt-1">' +
                '<button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById(\'addFormVcfInput\').click()"><i class="fas fa-file-import me-1"></i> Pilih File Kontak (.vcf)</button>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="quickPasteContactForAddForm()"><i class="fas fa-paste me-1"></i> Tempel Teks Kontak</button>' +
            '</div>' +
        '</div>',
        'warning'
    );

    // Otomatis picu input file .vcf agar pengguna langsung disodori file picker HP
    const vcfInput = document.getElementById('addFormVcfInput');
    if (vcfInput) {
        vcfInput.click();
    }
}

// Handle pembacaan file .vcf untuk satu kontak di Form Tambah Pelanggan
function handleSingleVcfForAddForm(event) {
    const file = event.target.files && event.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
        const text = e.target.result;
        const contacts = parseVcfTextToContacts(text);
        if (contacts.length === 0) {
            showAddFormContactAlert('<i class="fas fa-exclamation-triangle me-1"></i> Tidak ada data kontak valid yang terbaca dari file .vcf ini.', 'danger');
            return;
        }

        if (contacts.length === 1) {
            applyContactToAddForm(contacts[0]);
        } else {
            // Jika file berisi banyak kontak (misal seluruh kontak diekspor)
            applyContactToAddForm(contacts[0]);
            showAddFormContactAlert(
                '<i class="fas fa-check-circle me-1"></i> Kontak pertama <strong>' + escapeHtml(contacts[0].nama) + '</strong> berhasil diisi! ' +
                '<span class="text-muted">(Ditemukan total ' + contacts.length + ' kontak di file .vcf. Gunakan tombol "Ambil dari Kontak HP" di halaman utama untuk mengimpor semuanya).</span>',
                'info'
            );
        }
    };
    reader.onerror = function() {
        showAddFormContactAlert('<i class="fas fa-exclamation-triangle me-1"></i> Gagal membaca file kontak.', 'danger');
    };
    reader.readAsText(file);
    // Reset file input agar bisa dipilih ulang
    event.target.value = '';
}

// Tempel kontak cepat dari clipboard atau dialog input
function quickPasteContactForAddForm() {
    if (navigator.clipboard && typeof navigator.clipboard.readText === 'function') {
        navigator.clipboard.readText()
            .then(function(text) {
                if (text && text.trim()) {
                    processPastedContactText(text.trim());
                } else {
                    promptPasteContactText();
                }
            })
            .catch(function() {
                promptPasteContactText();
            });
    } else {
        promptPasteContactText();
    }
}

function promptPasteContactText() {
    const text = prompt('Tempel teks kontak dari WhatsApp / Catatan (contoh: "Budi Santoso 08123456789"):');
    if (text && text.trim()) {
        processPastedContactText(text.trim());
    }
}

function processPastedContactText(text) {
    // Cari pola nomor telepon Indonesia: 08xxx, +628xxx, 628xxx
    const phoneMatch = text.match(/(?:\+62|62|0)8[0-9\-\s]{7,15}/);
    let extractedPhone = '';
    let extractedName = text;

    if (phoneMatch) {
        extractedPhone = cleanPhoneNumber(phoneMatch[0]);
        extractedName = text.replace(phoneMatch[0], '')
            .replace(/[\:\-\–\|\,\;]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    if (!extractedName && extractedPhone) {
        extractedName = 'Pelanggan ' + extractedPhone.slice(-4);
    }

    if (extractedName || extractedPhone) {
        applyContactToAddForm({
            nama: extractedName,
            telepon: extractedPhone
        });
    } else {
        showAddFormContactAlert('<i class="fas fa-exclamation-triangle me-1"></i> Tidak dapat mengekstrak nama atau nomor telepon dari teks yang ditempel.', 'warning');
    }
}

// Handler utama tombol "Ambil dari Kontak HP" di halaman utama Pelanggan
function handleDirectContactSync() {
    if (isContactPickerAvailable()) {
        const props = getSafeContactProperties();
        navigator.contacts.select(props, { multiple: true })
            .then(function(contacts) {
                if (!contacts || contacts.length === 0) {
                    return;
                }

                const parsed = [];
                contacts.forEach(function(c) {
                    const nama = (c.name && c.name[0]) ? c.name[0].trim() : '';
                    const rawTel = (c.tel && c.tel[0]) ? c.tel[0].trim() : '';
                    const cleanTel = cleanPhoneNumber(rawTel);
                    const email = (c.email && c.email[0]) ? c.email[0].trim() : '';
                    
                    if (nama) {
                        parsed.push({
                            nama: nama,
                            telepon: cleanTel || rawTel,
                            surel: email
                        });
                    }
                });

                if (parsed.length === 0) {
                    alert('Tidak ada kontak dengan nama yang valid.');
                    return;
                }

                window.__detectedContacts = parsed;
                openSyncKontakModalDirect();
                renderContactsPreview();
            })
            .catch(function(err) {
                if (err.name === 'AbortError') {
                    return; // Pengguna membatalkan
                }
                console.error('Contact picker error:', err);
                openSyncKontakModal();
            });
    } else {
        openSyncKontakModal();
    }
}

// Buka modal sync tanpa me-reset data yang baru diambil langsung dari buku telepon
function openSyncKontakModalDirect() {
    const fileInput = document.getElementById('vcfFileInput');
    if (fileInput) fileInput.value = '';
    
    const resultAlert = document.getElementById('syncResultAlert');
    if (resultAlert) resultAlert.style.display = 'none';

    updateSyncModalNotices();

    const modalEl = document.getElementById('syncKontakModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}

function openSyncKontakModal() {
    window.__detectedContacts = [];
    
    const fileInput = document.getElementById('vcfFileInput');
    if (fileInput) fileInput.value = '';
    
    const previewSection = document.getElementById('contactsPreviewSection');
    if (previewSection) previewSection.style.display = 'none';
    
    const saveBtn = document.getElementById('btnSaveSyncedContacts');
    if (saveBtn) saveBtn.style.display = 'none';
    
    const resultAlert = document.getElementById('syncResultAlert');
    if (resultAlert) resultAlert.style.display = 'none';

    updateSyncModalNotices();

    const modalEl = document.getElementById('syncKontakModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}

function updateSyncModalNotices() {
    const noticeEl = document.getElementById('nativePickerNotice');
    const isSupported = isContactPickerAvailable();

    if (noticeEl) {
        if (isSupported) {
            noticeEl.innerHTML = '<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Perangkat mendukung akses langsung kontak buku telepon HP.</span>';
        } else {
            const isLocal = (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');
            const isHttps = (window.location.protocol === 'https:');
            let info = 'Gunakan import file <b>.vcf</b> dari HP Anda atau tempel teks kontak.';
            if (!isHttps && !isLocal) {
                info += '<br><small class="text-warning"><i class="fas fa-shield-alt me-1"></i> Browser Android mewajibkan HTTPS atau Localhost untuk akses kontak langsung tanpa file.</small>';
            }
            noticeEl.innerHTML = '<span class="text-muted"><i class="fas fa-info-circle me-1"></i> ' + info + '</span>';
        }
    }
}

// Ambil multiple contact via Contact Picker API dari dalam modal Sync
function pickContactsFromPhone() {
    if (!isContactPickerAvailable()) {
        const isLocal = (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');
        const isHttps = (window.location.protocol === 'https:');
        let msg = 'Browser Anda saat ini belum mendukung Contact Picker API langsung.';
        if (!isHttps && !isLocal) {
            msg += '\n\nAkses kontak langsung dari Chrome Android membutuhkan protokol aman (HTTPS atau Localhost).';
        }
        msg += '\n\nSilakan pilih opsi "Import File Kontak (.vcf / vCard)" di samping atau Tempel Kontak Teks.';
        alert(msg);
        
        const fileInput = document.getElementById('vcfFileInput');
        if (fileInput) fileInput.click();
        return;
    }

    const props = getSafeContactProperties();
    navigator.contacts.select(props, { multiple: true })
        .then(function(contacts) {
            if (!contacts || contacts.length === 0) {
                return;
            }

            const parsed = [];
            contacts.forEach(function(c) {
                const nama = (c.name && c.name[0]) ? c.name[0].trim() : '';
                const rawTel = (c.tel && c.tel[0]) ? c.tel[0].trim() : '';
                const cleanTel = cleanPhoneNumber(rawTel);
                const email = (c.email && c.email[0]) ? c.email[0].trim() : '';

                if (nama) {
                    parsed.push({
                        nama: nama,
                        telepon: cleanTel || rawTel,
                        surel: email
                    });
                }
            });

            if (parsed.length === 0) {
                alert('Tidak ada kontak dengan nama yang valid.');
                return;
            }

            window.__detectedContacts = parsed;
            renderContactsPreview();
        })
        .catch(function(err) {
            if (err.name === 'AbortError') {
                return;
            }
            console.error('Contact picker error:', err);
            alert('Gagal membaca kontak: ' + (err.message || 'Izin dibatalkan.'));
        });
}

// Handle pembacaan file .vcf / vCard dari HP
function handleVcfFileUpload(event) {
    const file = event.target.files && event.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
        const text = e.target.result;
        const contacts = parseVcfTextToContacts(text);
        if (contacts.length === 0) {
            alert('File tidak valid atau tidak ada data kontak yang ditemukan di dalam file .vcf ini.');
            return;
        }
        window.__detectedContacts = contacts;
        renderContactsPreview();
    };
    reader.onerror = function() {
        alert('Gagal membaca file kontak.');
    };
    reader.readAsText(file);
}

// Parser serbaguna untuk file format vCard (.vcf)
function parseVcfTextToContacts(vcfText) {
    if (!vcfText || !vcfText.includes('BEGIN:VCARD')) {
        return [];
    }

    const cards = vcfText.split(/BEGIN:VCARD/i);
    const contacts = [];

    cards.forEach(function(card) {
        if (!card.trim()) return;

        let name = '';
        let phone = '';
        let email = '';

        const lines = card.split(/\r\n|\r|\n/);
        for (let i = 0; i < lines.length; i++) {
            let line = lines[i].trim();

            // Decode Quoted-Printable jika ada
            if (/ENCODING=QUOTED-PRINTABLE/i.test(line)) {
                line = line.replace(/;ENCODING=QUOTED-PRINTABLE/i, '');
                // Handle sambungan baris dengan tanda '=' di ujung
                while (line.endsWith('=') && i + 1 < lines.length) {
                    i++;
                    line = line.slice(0, -1) + lines[i].trim();
                }
                line = decodeQuotedPrintable(line);
            }

            // Handle FN: (Full Name)
            if (/^FN(;[^:]*)?:/i.test(line)) {
                name = line.replace(/^FN(;[^:]*)?:/i, '').trim();
            }

            // Handle N: (Name fallback jika FN kosong)
            if (!name && /^N(;[^:]*)?:/i.test(line)) {
                const parts = line.replace(/^N(;[^:]*)?:/i, '').split(';');
                const cleanParts = parts.filter(function(p) { return p.trim() !== ''; });
                if (cleanParts.length > 0) {
                    name = cleanParts.reverse().join(' ').trim();
                }
            }

            // Handle TEL:
            if (/^TEL(;[^:]*)?:/i.test(line)) {
                const telVal = line.replace(/^TEL(;[^:]*)?:/i, '').trim();
                if (!phone) {
                    phone = telVal;
                }
            }

            // Handle EMAIL:
            if (/^EMAIL(;[^:]*)?:/i.test(line)) {
                const emailVal = line.replace(/^EMAIL(;[^:]*)?:/i, '').trim();
                if (!email) {
                    email = emailVal;
                }
            }
        }

        // Hapus escape character
        name = name.replace(/\\,/g, ',').replace(/\\;/g, ';').trim();
        const cleanTel = cleanPhoneNumber(phone);

        if (name) {
            contacts.push({
                nama: name,
                telepon: cleanTel || phone,
                surel: email
            });
        }
    });

    return contacts;
}

function decodeQuotedPrintable(str) {
    if (!str || !str.includes('=')) return str;
    try {
        return str.replace(/=([0-9A-F]{2})/gi, function(match, hex) {
            return String.fromCharCode(parseInt(hex, 16));
        });
    } catch (e) {
        return str;
    }
}

// Toggle tampilan area tempel teks kontak pada modal sync
function togglePasteContactsArea() {
    const area = document.getElementById('pasteContactsArea');
    const label = document.getElementById('pasteToggleLabel');
    const icon = document.getElementById('pasteToggleIcon');
    if (!area) return;

    if (area.style.display === 'none' || !area.style.display) {
        area.style.display = 'block';
        if (label) label.textContent = 'Tutup Tempel Teks';
        if (icon) icon.className = 'fas fa-chevron-up ms-1';
        const ta = document.getElementById('pasteContactsTextarea');
        if (ta) ta.focus();
    } else {
        area.style.display = 'none';
        if (label) label.textContent = 'Buka Tempel Teks';
        if (icon) icon.className = 'fas fa-chevron-down ms-1';
    }
}

// Ekstrak kontak dari textarea modal sync
function parsePastedContactsInModal() {
    const textarea = document.getElementById('pasteContactsTextarea');
    if (!textarea || !textarea.value.trim()) {
        alert('Silakan tempel teks kontak terlebih dahulu.');
        return;
    }

    const text = textarea.value.trim();
    const lines = text.split(/\r\n|\r|\n/);
    const parsed = [];

    lines.forEach(function(line) {
        const trimmed = line.trim();
        if (!trimmed) return;

        // Cari nomor telepon
        const phoneMatch = trimmed.match(/(?:\+62|62|0)8[0-9\-\s]{7,15}/);
        let phone = '';
        let name = trimmed;

        if (phoneMatch) {
            phone = cleanPhoneNumber(phoneMatch[0]);
            name = trimmed.replace(phoneMatch[0], '')
                .replace(/[\:\-\–\|\,\;]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        if (!name && phone) {
            name = 'Pelanggan ' + phone.slice(-4);
        }

        if (name) {
            parsed.push({
                nama: name,
                telepon: phone
            });
        }
    });

    if (parsed.length === 0) {
        alert('Tidak ada kontak yang berhasil diekstrak dari teks yang ditempel.');
        return;
    }

    window.__detectedContacts = (window.__detectedContacts || []).concat(parsed);
    renderContactsPreview();
    textarea.value = '';
}

// Render tabel daftar kontak yang terdeteksi
function renderContactsPreview() {
    const contacts = window.__detectedContacts || [];
    const previewSection = document.getElementById('contactsPreviewSection');
    const tableBody = document.getElementById('contactsPreviewBody');
    const badge = document.getElementById('contactCountBadge');
    const saveBtn = document.getElementById('btnSaveSyncedContacts');
    const saveCount = document.getElementById('btnSaveCount');

    if (!previewSection || !tableBody) return;

    if (contacts.length === 0) {
        previewSection.style.display = 'none';
        if (saveBtn) saveBtn.style.display = 'none';
        return;
    }

    let html = '';
    contacts.forEach(function(c, idx) {
        html += '<tr>' +
            '<td style="text-align: center;">' +
                '<input type="checkbox" class="chk-contact-row" data-idx="' + idx + '" checked onchange="updateSelectedContactCount()">' +
            '</td>' +
            '<td class="fw-semibold">' + escapeHtml(c.nama) + '</td>' +
            '<td>' + (c.telepon ? ('<span class="text-success font-monospace">' + escapeHtml(c.telepon) + '</span>') : '<span class="text-muted fst-italic">Tanpa Nomor</span>') + '</td>' +
        '</tr>';
    });

    tableBody.innerHTML = html;
    if (badge) badge.innerText = contacts.length;
    if (saveCount) saveCount.innerText = contacts.length;
    previewSection.style.display = 'block';
    if (saveBtn) saveBtn.style.display = 'inline-block';

    const chkAll = document.getElementById('chkSelectAllContacts');
    if (chkAll) chkAll.checked = true;

    // Scroll ke bagian preview
    previewSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function toggleSelectAllContacts(checked) {
    const checkboxes = document.querySelectorAll('.chk-contact-row');
    checkboxes.forEach(function(cb) {
        cb.checked = checked;
    });
    updateSelectedContactCount();
}

function updateSelectedContactCount() {
    const checkboxes = document.querySelectorAll('.chk-contact-row:checked');
    const saveCount = document.getElementById('btnSaveCount');
    if (saveCount) saveCount.innerText = checkboxes.length;

    const saveBtn = document.getElementById('btnSaveSyncedContacts');
    if (saveBtn) {
        saveBtn.disabled = (checkboxes.length === 0);
    }
}

// Simpan data kontak terpilih ke database via AJAX
function saveSyncedContacts() {
    const checkboxes = document.querySelectorAll('.chk-contact-row:checked');
    if (checkboxes.length === 0) {
        alert('Pilih setidaknya 1 kontak untuk disimpan.');
        return;
    }

    const selected = [];
    checkboxes.forEach(function(cb) {
        const idx = parseInt(cb.getAttribute('data-idx'));
        if (window.__detectedContacts && window.__detectedContacts[idx]) {
            selected.push(window.__detectedContacts[idx]);
        }
    });

    const saveBtn = document.getElementById('btnSaveSyncedContacts');
    const resultAlert = document.getElementById('syncResultAlert');

    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
    }

    if (resultAlert) resultAlert.style.display = 'none';

    fetch('process_pelanggan.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'action=sync_contacts_ajax&contacts=' + encodeURIComponent(JSON.stringify(selected))
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan ke Database (' + selected.length + ')';
        }

        if (resultAlert) {
            resultAlert.className = 'alert alert-' + (data.success ? 'success' : 'danger') + ' py-2 px-3 mt-3 mb-0';
            resultAlert.innerHTML = '<i class="fas fa-' + (data.success ? 'check-circle' : 'exclamation-circle') + ' me-1"></i> ' + (data.message || 'Selesai');
            resultAlert.style.display = 'block';
        }

        if (data.success) {
            setTimeout(function() {
                window.location.reload();
            }, 1800);
        }
    })
    .catch(function(err) {
        console.error('Error saving contacts:', err);
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="fas fa-save me-1"></i> Simpan ke Database (' + selected.length + ')';
        }
        if (resultAlert) {
            resultAlert.className = 'alert alert-danger py-2 px-3 mt-3 mb-0';
            resultAlert.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i> Terjadi kesalahan jaringan saat menyimpan kontak.';
            resultAlert.style.display = 'block';
        }
    });
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

