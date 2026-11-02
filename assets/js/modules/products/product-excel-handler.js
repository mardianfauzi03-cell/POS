/**
 * Handler Fitur Export & Import Data Barang ke/dari Excel
 * Menggunakan SheetJS (xlsx.min.js) dan API Backend POS
 */

let parsedExcelData = [];
let validExcelRows = [];
let invalidExcelRows = [];

/**
 * Ekspor Data Barang ke Excel (.xlsx)
 */
async function exportDataBarang() {
    const btnExport = document.getElementById('btnExportExcel');
    const originalHtml = btnExport ? btnExport.innerHTML : '';
    
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum termuat. Silakan muat ulang halaman.');
        return;
    }

    try {
        if (btnExport) {
            btnExport.disabled = true;
            btnExport.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunduh...';
        }

        // Ambil filter saat ini dari input pencarian dan URL
        const urlParams = new URLSearchParams(window.location.search);
        const searchInput = document.getElementById('productSearchInput');
        const katFilter = document.getElementById('kategoriFilter');
        const sortFilter = document.getElementById('sortProduk');

        const params = new URLSearchParams();
        if (searchInput && searchInput.value.trim() !== '') {
            params.set('q', searchInput.value.trim());
        } else if (urlParams.has('q')) {
            params.set('q', urlParams.get('q'));
        }

        if (katFilter && katFilter.value !== '') {
            params.set('kategori_filter', katFilter.value);
        } else if (urlParams.has('kategori_filter')) {
            params.set('kategori_filter', urlParams.get('kategori_filter'));
        }

        if (sortFilter && sortFilter.value !== '') {
            params.set('sort', sortFilter.value);
        } else if (urlParams.has('sort')) {
            params.set('sort', urlParams.get('sort'));
        }

        // Fetch data dari export API
        const response = await fetch(`export_products_api.php?${params.toString()}`);
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: Gagal memuat data dari server.`);
        }

        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Gagal mengambil data produk.');
        }

        const products = result.data || [];
        if (products.length === 0) {
            alert('Tidak ada data barang yang dapat diekspor.');
            return;
        }

        // Siapkan header dan baris data untuk Excel
        const headers = [
            'No',
            'Kode Barang',
            'Barcode',
            'Nama Barang',
            'Kategori',
            'Satuan',
            'Harga Modal (Rp)',
            'Harga Jual (Rp)',
            'Stok',
            'Status'
        ];

        const rows = [headers];
        products.forEach((p, idx) => {
            rows.push([
                idx + 1,
                p.kode || '',
                p.kode_bar || '',
                p.nama || '',
                p.kategori || '',
                p.satuan || '',
                p.harga_beli || 0,
                p.harga_jual || 0,
                p.stok || 0,
                p.status || 'Aktif'
            ]);
        });

        // Buat Worksheet & Workbook SheetJS
        const ws = XLSX.utils.aoa_to_sheet(rows);

        // Atur lebar kolom agar rapi dan nyaman dibaca
        ws['!cols'] = [
            { wch: 6 },   // No
            { wch: 14 },  // Kode
            { wch: 18 },  // Barcode
            { wch: 32 },  // Nama
            { wch: 18 },  // Kategori
            { wch: 10 },  // Satuan
            { wch: 18 },  // Harga Modal
            { wch: 18 },  // Harga Jual
            { wch: 10 },  // Stok
            { wch: 12 }   // Status
        ];

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Data Barang');

        // Format tanggal hari ini
        const now = new Date();
        const dateStr = now.toISOString().slice(0, 10);
        const filename = `Data_Barang_${dateStr}.xlsx`;

        XLSX.writeFile(wb, filename);

    } catch (err) {
        console.error('Export Excel Error:', err);
        alert('Terjadi kesalahan saat ekspor data: ' + err.message);
    } finally {
        if (btnExport) {
            btnExport.disabled = false;
            btnExport.innerHTML = originalHtml;
        }
    }
}

/**
 * Unduh Template Excel Resmi untuk Import
 */
function downloadTemplateImport() {
    if (typeof XLSX === 'undefined') {
        alert('Library Excel (SheetJS) belum termuat. Silakan muat ulang halaman.');
        return;
    }

    try {
        const headers = [
            'Kode Barang',
            'Barcode',
            'Nama Barang',
            'Kategori',
            'Satuan',
            'Harga Modal',
            'Harga Jual',
            'Stok'
        ];

        // Baris contoh data yang representatif
        const sampleRows = [
            headers,
            ['BR001', 'BR0010001', 'Beras Pandan Wangi 5kg', 'Beras Premium', 'sak', 65000, 75000, 50],
            ['BR002', '', 'Beras Rojolele 10kg', 'Beras Medium', 'sak', 120000, 135000, 30],
            ['', '', 'Beras Ketan Putih 1kg', 'Beras Ketan', 'kg', 15000, 18000, 100]
        ];

        const ws = XLSX.utils.aoa_to_sheet(sampleRows);
        ws['!cols'] = [
            { wch: 15 }, // Kode
            { wch: 18 }, // Barcode
            { wch: 30 }, // Nama
            { wch: 18 }, // Kategori
            { wch: 12 }, // Satuan
            { wch: 16 }, // Harga Modal
            { wch: 16 }, // Harga Jual
            { wch: 10 }  // Stok
        ];

        // Lembar Petunjuk
        const guideRows = [
            ['PETUNJUK PENGISIAN TEMPLATE IMPORT BARANG'],
            [''],
            ['1. Kolom Kode Barang', 'Opsional. Jika dikosongkan, sistem akan otomatis membuat kode unik berturut-turut (misal: BR001, BR002).'],
            ['2. Kolom Barcode', 'Opsional. Kode barcode produk (angka/huruf).'],
            ['3. Kolom Nama Barang', 'WAJIB diisi. Nama atau merk produk yang jelas.'],
            ['4. Kolom Kategori', 'Opsional. Jika nama kategori belum ada di sistem, kategori baru akan otomatis dibuatkan.'],
            ['5. Kolom Satuan', 'Opsional. Default: pcs (contoh: pcs, sak, kg, bal, pack). Jika belum ada, akan otomatis didaftarkan.'],
            ['6. Kolom Harga Modal', 'WAJIB diisi berupa angka positif (lebih dari 0).'],
            ['7. Kolom Harga Jual', 'WAJIB diisi berupa angka. Harga jual HARUS lebih besar atau sama dengan Harga Modal.'],
            ['8. Kolom Stok', 'WAJIB diisi berupa angka non-negatif (0 atau lebih).']
        ];
        const wsGuide = XLSX.utils.aoa_to_sheet(guideRows);
        wsGuide['!cols'] = [{ wch: 25 }, { wch: 90 }];

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Template Barang');
        XLSX.utils.book_append_sheet(wb, wsGuide, 'Petunjuk Pengisian');

        XLSX.writeFile(wb, 'Template_Import_Barang.xlsx');

    } catch (err) {
        console.error('Template Download Error:', err);
        alert('Gagal membuat template Excel: ' + err.message);
    }
}

/**
 * Handle File Upload (Drag & Drop atau File Input)
 */
function setupExcelImportDropzone() {
    const dropzone = document.getElementById('excelDropzone');
    const fileInput = document.getElementById('excelFileInput');

    if (!dropzone || !fileInput) return;

    ['dragenter', 'dragover'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.add('dropzone-active');
        }, false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('dropzone-active');
        }, false);
    });

    dropzone.addEventListener('drop', (e) => {
        const dt = e.dataTransfer;
        const files = dt.files;
        if (files && files.length > 0) {
            handleSelectedExcelFile(files[0]);
        }
    });

    fileInput.addEventListener('change', (e) => {
        if (e.target.files && e.target.files.length > 0) {
            handleSelectedExcelFile(e.target.files[0]);
        }
    });
}

/**
 * Baca dan parsing file Excel yang dipilih
 */
function handleSelectedExcelFile(file) {
    if (!file) return;

    // Reset status & error UI
    resetImportPreview();

    const allowedExtensions = ['.xlsx', '.xls', '.csv'];
    const fileName = file.name;
    const fileExt = fileName.substring(fileName.lastIndexOf('.')).toLowerCase();

    if (!allowedExtensions.includes(fileExt)) {
        alert('Format file tidak didukung. Harap unggah file .xlsx, .xls, atau .csv');
        return;
    }

    // Tampilkan info file
    const fileInfo = document.getElementById('excelFileInfo');
    const fileNameEl = document.getElementById('excelFileName');
    const fileSizeEl = document.getElementById('excelFileSize');
    if (fileInfo && fileNameEl && fileSizeEl) {
        fileNameEl.textContent = fileName;
        fileSizeEl.textContent = (file.size / 1024).toFixed(1) + ' KB';
        fileInfo.classList.remove('d-none');
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        try {
            const data = new Uint8Array(e.target.result);
            const workbook = XLSX.read(data, { type: 'array' });

            // Ambil sheet pertama
            const firstSheetName = workbook.SheetNames[0];
            const worksheet = workbook.Sheets[firstSheetName];

            // Konversi ke array 2D
            const rawData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });
            if (!rawData || rawData.length === 0) {
                alert('File Excel kosong atau tidak memiliki data.');
                return;
            }

            parseAndValidateExcelRows(rawData);

        } catch (error) {
            console.error('Parse Excel Error:', error);
            alert('Gagal membaca file Excel: ' + error.message);
        }
    };

    reader.readAsArrayBuffer(file);
}

/**
 * Cocokkan nama kolom dan lakukan validasi data
 */
function parseAndValidateExcelRows(rawData) {
    if (rawData.length < 2) {
        alert('File Excel harus memiliki minimal baris header dan 1 baris data.');
        return;
    }

    // Cari baris header
    let headerRowIndex = -1;
    let colIndexMap = {
        kode: -1,
        barcode: -1,
        nama: -1,
        kategori: -1,
        satuan: -1,
        harga_beli: -1,
        harga_jual: -1,
        stok: -1
    };

    for (let i = 0; i < Math.min(rawData.length, 5); i++) {
        const row = rawData[i];
        if (!Array.isArray(row)) continue;

        let foundNama = false;
        row.forEach((cell, colIdx) => {
            if (typeof cell === 'string') {
                const text = cell.trim().toLowerCase();
                if (text.includes('kode') && !text.includes('barcode') && !text.includes('bar')) {
                    colIndexMap.kode = colIdx;
                } else if (text.includes('barcode') || text.includes('kode bar') || text.includes('kode_bar')) {
                    colIndexMap.barcode = colIdx;
                } else if (text.includes('nama') || text.includes('produk') || text.includes('barang')) {
                    colIndexMap.nama = colIdx;
                    foundNama = true;
                } else if (text.includes('kategori')) {
                    colIndexMap.kategori = colIdx;
                } else if (text.includes('satuan') || text.includes('unit')) {
                    colIndexMap.satuan = colIdx;
                } else if (text.includes('modal') || text.includes('beli') || text.includes('harga beli') || text.includes('harga modal')) {
                    colIndexMap.harga_beli = colIdx;
                } else if (text.includes('jual') || text.includes('harga jual') || (text.includes('harga') && colIndexMap.harga_beli !== -1 && colIndexMap.harga_jual === -1)) {
                    colIndexMap.harga_jual = colIdx;
                } else if (text.includes('stok') || text.includes('stock') || text.includes('qty') || text.includes('jumlah')) {
                    colIndexMap.stok = colIdx;
                }
            }
        });

        if (foundNama && (colIndexMap.harga_beli !== -1 || colIndexMap.harga_jual !== -1)) {
            headerRowIndex = i;
            break;
        }
    }

    if (headerRowIndex === -1 || colIndexMap.nama === -1) {
        alert('Format kolom Excel tidak sesuai template. Pastikan terdapat kolom "Nama Barang", "Harga Modal", dan "Harga Jual".');
        return;
    }

    validExcelRows = [];
    invalidExcelRows = [];

    // Parse baris demi baris
    for (let r = headerRowIndex + 1; r < rawData.length; r++) {
        const row = rawData[r];
        if (!row || row.length === 0) continue;

        // Cek apakah baris benar-benar kosong
        const isAllEmpty = row.every(val => val === null || val === undefined || String(val).trim() === '');
        if (isAllEmpty) continue;

        const rowNumber = r + 1;
        const kode = colIndexMap.kode !== -1 && row[colIndexMap.kode] !== undefined ? String(row[colIndexMap.kode]).trim() : '';
        const barcode = colIndexMap.barcode !== -1 && row[colIndexMap.barcode] !== undefined ? String(row[colIndexMap.barcode]).trim() : '';
        const nama = colIndexMap.nama !== -1 && row[colIndexMap.nama] !== undefined ? String(row[colIndexMap.nama]).trim() : '';
        const kategori = colIndexMap.kategori !== -1 && row[colIndexMap.kategori] !== undefined ? String(row[colIndexMap.kategori]).trim() : '';
        const satuan = colIndexMap.satuan !== -1 && row[colIndexMap.satuan] !== undefined ? String(row[colIndexMap.satuan]).trim() : 'pcs';

        // Bersihkan angka harga & stok dari format rupiah atau titik/koma
        const cleanNumber = (val) => {
            if (val === null || val === undefined || val === '') return 0;
            if (typeof val === 'number') return val;
            let str = String(val).replace(/Rp\s?/gi, '').replace(/\s+/g, '').replace(/,/g, '.');
            let num = parseFloat(str);
            return isNaN(num) ? 0 : num;
        };

        const harga_beli = colIndexMap.harga_beli !== -1 ? cleanNumber(row[colIndexMap.harga_beli]) : 0;
        const harga_jual = colIndexMap.harga_jual !== -1 ? cleanNumber(row[colIndexMap.harga_jual]) : 0;
        const stok = colIndexMap.stok !== -1 ? cleanNumber(row[colIndexMap.stok]) : 0;

        const errors = [];
        if (!nama) {
            errors.push('Nama barang kosong');
        }
        if (harga_beli <= 0) {
            errors.push('Harga modal harus > 0');
        }
        if (harga_jual <= 0) {
            errors.push('Harga jual harus > 0');
        }
        if (harga_beli > 0 && harga_jual > 0 && harga_jual < harga_beli) {
            errors.push(`Harga jual (Rp ${harga_jual.toLocaleString('id-ID')}) < modal (Rp ${harga_beli.toLocaleString('id-ID')})`);
        }
        if (stok < 0) {
            errors.push('Stok negatif');
        }

        const itemObj = {
            rowNumber,
            kode,
            barcode,
            nama,
            kategori,
            satuan: satuan || 'pcs',
            harga_beli,
            harga_jual,
            stok,
            isValid: errors.length === 0,
            errors
        };

        if (itemObj.isValid) {
            validExcelRows.push(itemObj);
        } else {
            invalidExcelRows.push(itemObj);
        }
    }

    renderImportPreview();
}

/**
 * Tampilkan pratinjau data impor pada modal
 */
function renderImportPreview() {
    const previewContainer = document.getElementById('excelPreviewContainer');
    const badgeTotal = document.getElementById('previewBadgeTotal');
    const badgeValid = document.getElementById('previewBadgeValid');
    const badgeInvalid = document.getElementById('previewBadgeInvalid');
    const previewTableBody = document.getElementById('previewTableBody');
    const btnSubmit = document.getElementById('btnSubmitImportExcel');
    const alertBox = document.getElementById('previewAlertBox');

    if (!previewContainer || !previewTableBody) return;

    previewContainer.classList.remove('d-none');

    const totalRows = validExcelRows.length + invalidExcelRows.length;
    if (badgeTotal) badgeTotal.textContent = totalRows;
    if (badgeValid) badgeValid.textContent = validExcelRows.length;
    if (badgeInvalid) badgeInvalid.textContent = invalidExcelRows.length;

    // Tampilkan alert ringkasan jika ada error
    if (alertBox) {
        if (invalidExcelRows.length > 0) {
            alertBox.classList.remove('d-none');
            alertBox.innerHTML = `
                <i class="fas fa-exclamation-triangle me-1"></i>
                Ditemukan <strong>${invalidExcelRows.length} baris bermasalah</strong> yang tidak memenuhi aturan validasi. 
                Hanya <strong>${validExcelRows.length} baris valid</strong> yang dapat diproses ke sistem.
            `;
        } else {
            alertBox.classList.add('d-none');
        }
    }

    // Render baris preview (gabungan valid dan invalid, tampilkan maks 15 baris pertama)
    const combinedRows = [...validExcelRows, ...invalidExcelRows];
    previewTableBody.innerHTML = '';

    const maxDisplay = 15;
    const displayRows = combinedRows.slice(0, maxDisplay);

    displayRows.forEach(item => {
        const tr = document.createElement('tr');
        if (!item.isValid) {
            tr.className = 'table-danger';
        }

        const statusBadge = item.isValid
            ? `<span class="badge bg-success"><i class="fas fa-check me-1"></i>Siap</span>`
            : `<span class="badge bg-danger" title="${item.errors.join(', ')}"><i class="fas fa-times me-1"></i>${item.errors[0]}</span>`;

        tr.innerHTML = `
            <td class="text-center">${item.rowNumber}</td>
            <td><code>${item.kode || '<span class="text-muted">(auto)</span>'}</code></td>
            <td><small>${item.barcode || '-'}</small></td>
            <td><strong>${escapeHtml(item.nama)}</strong></td>
            <td><span class="badge bg-light text-dark">${escapeHtml(item.kategori || 'Tanpa Kategori')}</span></td>
            <td>${escapeHtml(item.satuan)}</td>
            <td>Rp ${item.harga_beli.toLocaleString('id-ID')}</td>
            <td>Rp ${item.harga_jual.toLocaleString('id-ID')}</td>
            <td class="text-center font-monospace">${item.stok}</td>
            <td class="text-center">${statusBadge}</td>
        `;
        previewTableBody.appendChild(tr);
    });

    if (combinedRows.length > maxDisplay) {
        const trMore = document.createElement('tr');
        trMore.innerHTML = `
            <td colspan="10" class="text-center text-muted py-2 fst-italic">
                ... dan ${combinedRows.length - maxDisplay} baris lainnya siap diproses.
            </td>
        `;
        previewTableBody.appendChild(trMore);
    }

    // Atur tombol submit
    if (btnSubmit) {
        btnSubmit.disabled = (validExcelRows.length === 0);
        btnSubmit.innerHTML = `<i class="fas fa-file-import me-1"></i> Mulai Import (${validExcelRows.length} Barang)`;
    }
}

/**
 * Reset Pratinjau
 */
function resetImportPreview() {
    validExcelRows = [];
    invalidExcelRows = [];
    const previewContainer = document.getElementById('excelPreviewContainer');
    const previewTableBody = document.getElementById('previewTableBody');
    const btnSubmit = document.getElementById('btnSubmitImportExcel');
    const resultContainer = document.getElementById('importResultContainer');

    if (previewContainer) previewContainer.classList.add('d-none');
    if (resultContainer) resultContainer.classList.add('d-none');
    if (previewTableBody) previewTableBody.innerHTML = '';
    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-file-import me-1"></i> Mulai Import';
    }
}

/**
 * Submit data import ke backend
 */
async function submitImportData() {
    if (validExcelRows.length === 0) {
        alert('Tidak ada data valid yang dapat diimpor.');
        return;
    }

    const btnSubmit = document.getElementById('btnSubmitImportExcel');
    const originalText = btnSubmit ? btnSubmit.innerHTML : '';
    const progressContainer = document.getElementById('importProgressContainer');
    const resultContainer = document.getElementById('importResultContainer');

    // Ambil opsi duplikasi & stok
    const duplicateRadio = document.querySelector('input[name="duplicate_action"]:checked');
    const duplicateAction = duplicateRadio ? duplicateRadio.value : 'update';

    const stockRadio = document.querySelector('input[name="stock_mode"]:checked');
    const stockMode = stockRadio ? stockRadio.value : 'replace';

    try {
        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menyimpan...';
        }
        if (progressContainer) progressContainer.classList.remove('d-none');
        if (resultContainer) resultContainer.classList.add('d-none');

        const payload = {
            duplicate_action: duplicateAction,
            stock_mode: stockMode,
            items: validExcelRows
        };

        const response = await fetch('process_import_products.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });

        if (!response.ok) {
            throw new Error(`Server error: HTTP ${response.status}`);
        }

        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Gagal memproses import data.');
        }

        // Tampilkan hasil
        renderImportResults(result);

    } catch (err) {
        console.error('Import Submit Error:', err);
        alert('Terjadi kesalahan saat memproses import: ' + err.message);
    } finally {
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = originalText;
        }
        if (progressContainer) progressContainer.classList.add('d-none');
    }
}

/**
 * Tampilkan ringkasan hasil impor
 */
function renderImportResults(res) {
    const resultContainer = document.getElementById('importResultContainer');
    const resTotal = document.getElementById('resTotalCount');
    const resInserted = document.getElementById('resInsertedCount');
    const resUpdated = document.getElementById('resUpdatedCount');
    const resSkipped = document.getElementById('resSkippedCount');
    const resErrorBox = document.getElementById('resErrorBox');
    const resErrorList = document.getElementById('resErrorList');

    if (!resultContainer) return;

    if (resTotal) resTotal.textContent = res.total || 0;
    if (resInserted) resInserted.textContent = res.inserted || 0;
    if (resUpdated) resUpdated.textContent = res.updated || 0;
    if (resSkipped) resSkipped.textContent = res.skipped || 0;

    if (res.errors && res.errors.length > 0 && resErrorBox && resErrorList) {
        resErrorBox.classList.remove('d-none');
        resErrorList.innerHTML = res.errors.map(e => `<li>${escapeHtml(e)}</li>`).join('');
    } else if (resErrorBox) {
        resErrorBox.classList.add('d-none');
    }

    resultContainer.classList.remove('d-none');

    // Sembunyikan tombol import agar tidak dobel klik
    const btnSubmit = document.getElementById('btnSubmitImportExcel');
    if (btnSubmit) btnSubmit.classList.add('d-none');

    // Tombol reload
    const btnReload = document.getElementById('btnReloadAfterImport');
    if (btnReload) btnReload.classList.remove('d-none');
}

/**
 * Helper HTML escape
 */
function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Inisialisasi saat DOM siap
document.addEventListener('DOMContentLoaded', function() {
    setupExcelImportDropzone();
});
