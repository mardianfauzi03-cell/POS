/**
 * Import & Export Excel Multisatuan (SheetJS)
 * - Sheet 1: Master Satuan (nama_satuan, konversi, deskripsi, status)
 * - Sheet 2 (opsional): Harga Multisatuan Produk (kode_produk, nama_produk, nama_satuan, konversi_override, harga_jual, is_default)
 */
(function (global) {
    'use strict';

    let pendingMasterRows = [];
    let pendingProductUnitRows = [];
    let lastPreviewData = null;

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function normalizeHeader(h) {
        return String(h || '')
            .trim()
            .toLowerCase()
            .replace(/\s+/g, '_');
    }

    function parseSheetRows(workbook, sheetName, mapper) {
        const sheet = workbook.Sheets[sheetName];
        if (!sheet) return [];
        const rawArr = global.XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '' });
        if (!rawArr || rawArr.length < 2) return [];
        const headers = rawArr[0].map(normalizeHeader);
        const rows = [];
        for (let i = 1; i < rawArr.length; i++) {
            const cells = rawArr[i];
            if (!cells || cells.every(c => String(c || '').trim() === '')) continue;
            const obj = { _row: i + 1 };
            headers.forEach((h, idx) => {
                if (h) obj[h] = cells[idx];
            });
            rows.push(mapper(obj));
        }
        return rows;
    }

    function mapMasterRow(obj) {
        return {
            _row: obj._row,
            nama_satuan: String(obj.nama_satuan || obj.nama || obj.satuan || '').trim(),
            konversi: obj.konversi !== undefined && obj.konversi !== '' ? obj.konversi : (obj.nilai_konversi !== undefined ? obj.nilai_konversi : (obj.faktor_konversi || '')),
            deskripsi: String(obj.deskripsi || obj.keterangan || '').trim(),
            status: String(obj.status || obj.aktif || 'Aktif').trim()
        };
    }

    function mapProductUnitRow(obj) {
        return {
            _row: obj._row,
            kode_produk: String(obj.kode_produk || obj.kode || '').trim(),
            nama_produk: String(obj.nama_produk || obj.produk || '').trim(),
            nama_satuan: String(obj.nama_satuan || obj.satuan || '').trim(),
            konversi_override: obj.konversi_override !== undefined ? obj.konversi_override : '',
            harga_jual: obj.harga_jual !== undefined ? obj.harga_jual : (obj.harga || 0),
            is_default: String(obj.is_default || obj.default || 'Tidak').trim()
        };
    }

    async function exportMultisatuanExcel(btn) {
        if (typeof global.XLSX === 'undefined') {
            alert('Pustaka Excel (SheetJS) belum dimuat.');
            return;
        }
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Export...';
        }
        try {
            const resp = await fetch('export_multisatuan_api.php', { cache: 'no-store' });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error((data && data.message) || 'Gagal mengambil data multisatuan');
            }

            const masterExport = (data.satuan || []).map(s => ({
                'Nama Satuan': s.nama_satuan,
                'Konversi': Number(s.konversi),
                'Deskripsi': s.deskripsi || '',
                'Status': s.is_active || 'Aktif',
                'Dipakai Produk': Number(s.used_in_products || 0),
                'Dipakai Transaksi': Number(s.used_in_transactions || 0)
            }));

            const puExport = (data.product_units || []).map(pu => ({
                'Kode Produk': pu.kode_produk,
                'Nama Produk': pu.nama_produk,
                'Nama Satuan': pu.nama_satuan,
                'Konversi Override': pu.konversi_override === '' ? '' : Number(pu.konversi_override),
                'Harga Jual': Number(pu.harga_jual || 0),
                'Is Default': pu.is_default
            }));

            const wb = global.XLSX.utils.book_new();
            const wsMaster = global.XLSX.utils.json_to_sheet(masterExport.length ? masterExport : [
                { 'Nama Satuan': '', 'Konversi': '', 'Deskripsi': '', 'Status': 'Aktif' }
            ]);
            wsMaster['!cols'] = [{ wch: 22 }, { wch: 14 }, { wch: 30 }, { wch: 12 }, { wch: 16 }, { wch: 18 }];
            global.XLSX.utils.book_append_sheet(wb, wsMaster, 'Master Satuan');

            const wsPu = global.XLSX.utils.json_to_sheet(puExport.length ? puExport : [
                { 'Kode Produk': '', 'Nama Produk': '', 'Nama Satuan': '', 'Konversi Override': '', 'Harga Jual': '', 'Is Default': 'Tidak' }
            ]);
            wsPu['!cols'] = [{ wch: 16 }, { wch: 30 }, { wch: 18 }, { wch: 18 }, { wch: 16 }, { wch: 12 }];
            global.XLSX.utils.book_append_sheet(wb, wsPu, 'Harga Multisatuan Produk');

            const dateStamp = new Date().toISOString().slice(0, 10);
            global.XLSX.writeFile(wb, 'Multisatuan_POS_' + dateStamp + '.xlsx');
        } catch (err) {
            alert(err.message || 'Gagal export Excel.');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    }

    function downloadMultisatuanTemplate() {
        if (typeof global.XLSX === 'undefined') {
            alert('Pustaka Excel (SheetJS) belum dimuat.');
            return;
        }
        const wb = global.XLSX.utils.book_new();

        const wsMaster = global.XLSX.utils.json_to_sheet([
            { 'Nama Satuan': 'pcs', 'Konversi': 1, 'Deskripsi': 'Satuan terkecil eceran', 'Status': 'Aktif' },
            { 'Nama Satuan': 'pack', 'Konversi': 12, 'Deskripsi': '1 pack isi 12 pcs', 'Status': 'Aktif' },
            { 'Nama Satuan': 'dus', 'Konversi': 40, 'Deskripsi': '1 dus isi 40 pcs', 'Status': 'Aktif' }
        ]);
        wsMaster['!cols'] = [{ wch: 22 }, { wch: 14 }, { wch: 32 }, { wch: 14 }];
        global.XLSX.utils.book_append_sheet(wb, wsMaster, 'Master Satuan');

        const wsPu = global.XLSX.utils.json_to_sheet([
            { 'Kode Produk': 'BR0001', 'Nama Produk': 'Contoh Produk (Opsional)', 'Nama Satuan': 'dus', 'Konversi Override': '', 'Harga Jual': 120000, 'Is Default': 'Tidak' }
        ]);
        wsPu['!cols'] = [{ wch: 16 }, { wch: 28 }, { wch: 18 }, { wch: 18 }, { wch: 15 }, { wch: 12 }];
        global.XLSX.utils.book_append_sheet(wb, wsPu, 'Harga Multisatuan Produk');

        global.XLSX.writeFile(wb, 'Template_Import_Multisatuan.xlsx');
    }

    function resetImportUi() {
        pendingMasterRows = [];
        pendingProductUnitRows = [];
        lastPreviewData = null;
        const fileInp = document.getElementById('msImportFileInput');
        if (fileInp) fileInp.value = '';
        const previewBox = document.getElementById('msPreviewContainer');
        const reportBox = document.getElementById('msResultContainer');
        const btnCommit = document.getElementById('msBtnCommitImport');
        if (previewBox) previewBox.style.display = 'none';
        if (reportBox) reportBox.style.display = 'none';
        if (btnCommit) btnCommit.disabled = true;
    }

    function renderPreview(data) {
        const container = document.getElementById('msPreviewContainer');
        const summaryEl = document.getElementById('msPreviewSummary');
        const tbody = document.getElementById('msPreviewTableBody');
        const conflictBox = document.getElementById('msConflictApprovalBox');
        const conflictChk = document.getElementById('msApproveTxConversionChk');
        const btnCommit = document.getElementById('msBtnCommitImport');
        if (!container || !tbody) return;

        lastPreviewData = data;
        const s = data.summary || {};
        summaryEl.innerHTML =
            '<span class="badge bg-secondary me-1">Total: ' + (s.total || 0) + '</span>' +
            '<span class="badge bg-success me-1">Valid: ' + (s.valid || 0) + '</span>' +
            '<span class="badge bg-warning text-dark me-1">Perlu Persetujuan: ' + (s.needs_approval || 0) + '</span>' +
            '<span class="badge bg-danger">Tidak Valid: ' + (s.invalid || 0) + '</span>';

        const rows = Array.isArray(data.rows) ? data.rows : [];
        tbody.innerHTML = rows.map(r => {
            let badge = '<span class="badge bg-success">Valid</span>';
            if (r.status === 'invalid') badge = '<span class="badge bg-danger">Gagal/Tidak Valid</span>';
            else if (r.status === 'needs_approval') badge = '<span class="badge bg-warning text-dark">Dipakai Transaksi</span>';
            else if (r.status === 'unchanged') badge = '<span class="badge bg-light text-dark border">Sama</span>';

            const label = r.sheet === 'Master Satuan'
                ? escapeHtml(r.nama_satuan) + ' (×' + escapeHtml(r.konversi) + ')'
                : escapeHtml(r.kode_produk || r.nama_produk) + ' • ' + escapeHtml(r.nama_satuan) + ' (Rp ' + Number(r.harga_jual || 0).toLocaleString('id-ID') + ')';
            const notes = [].concat(r.errors || [], r.warnings || []).join(' ') || (r.action === 'create' ? 'Tambah baru' : 'Siap diproses');

            return '<tr>' +
                '<td><small class="text-muted">' + escapeHtml(r.sheet) + ' #' + Number(r.row_num) + '</small></td>' +
                '<td><strong>' + label + '</strong></td>' +
                '<td>' + badge + '</td>' +
                '<td><small>' + escapeHtml(notes) + '</small></td>' +
            '</tr>';
        }).join('');

        if (conflictBox) {
            conflictBox.style.display = (s.needs_approval || 0) > 0 ? 'block' : 'none';
        }
        if (conflictChk) conflictChk.checked = false;

        const hasExecutable = (s.valid || 0) > 0 || (s.needs_approval || 0) > 0;
        if (btnCommit) btnCommit.disabled = !hasExecutable;

        container.style.display = 'block';
        const reportBox = document.getElementById('msResultContainer');
        if (reportBox) reportBox.style.display = 'none';
    }

    async function handleFileUpload(file) {
        if (!file) return;
        if (typeof global.XLSX === 'undefined') {
            alert('Pustaka Excel (SheetJS) belum dimuat.');
            return;
        }
        const reader = new FileReader();
        reader.onload = async function (e) {
            try {
                const wb = global.XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                const sheetNames = wb.SheetNames || [];
                if (!sheetNames.length) {
                    alert('File Excel kosong.');
                    return;
                }

                pendingMasterRows = [];
                pendingProductUnitRows = [];

                const masterSheet = sheetNames.find(n => n.toLowerCase().includes('master') || n.toLowerCase() === 'satuan') || sheetNames[0];
                const firstRaw = global.XLSX.utils.sheet_to_json(wb.Sheets[masterSheet], { header: 1, defval: '' });
                const firstHeaders = (firstRaw[0] || []).map(normalizeHeader);

                if (firstHeaders.includes('kode_produk') && !firstHeaders.includes('konversi')) {
                    pendingProductUnitRows = parseSheetRows(wb, masterSheet, mapProductUnitRow);
                } else {
                    pendingMasterRows = parseSheetRows(wb, masterSheet, mapMasterRow);
                }

                const puSheet = sheetNames.find(n => n !== masterSheet && (n.toLowerCase().includes('produk') || n.toLowerCase().includes('harga')));
                if (puSheet) {
                    pendingProductUnitRows = parseSheetRows(wb, puSheet, mapProductUnitRow);
                }

                const resp = await fetch('import_multisatuan_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        mode: 'preview',
                        master_rows: pendingMasterRows,
                        product_unit_rows: pendingProductUnitRows
                    })
                });
                const preview = await resp.json();
                if (!resp.ok || !preview.success) {
                    throw new Error((preview && preview.message) || 'Gagal memvalidasi file.');
                }
                renderPreview(preview);
            } catch (err) {
                alert(err.message || 'File Excel tidak dapat dibaca.');
            }
        };
        reader.readAsArrayBuffer(file);
    }

    async function commitImport(btn) {
        if (!lastPreviewData) return;
        const conflictChk = document.getElementById('msApproveTxConversionChk');
        const approvedKeys = [];
        if (conflictChk && conflictChk.checked && Array.isArray(lastPreviewData.rows)) {
            lastPreviewData.rows.forEach(r => {
                if (r.requires_approval && r.conflict_key) {
                    approvedKeys.push(r.conflict_key);
                }
            });
        }

        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengimpor...';
        }
        try {
            const resp = await fetch('import_multisatuan_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    mode: 'commit',
                    master_rows: pendingMasterRows,
                    product_unit_rows: pendingProductUnitRows,
                    approved_conflict_keys: approvedKeys
                })
            });
            const out = await resp.json();
            if (!resp.ok || !out.success) {
                throw new Error((out && out.message) || 'Proses import gagal.');
            }

            const res = out.results || {};
            const reportBox = document.getElementById('msResultContainer');
            const previewBox = document.getElementById('msPreviewContainer');
            if (previewBox) previewBox.style.display = 'none';
            if (reportBox) {
                const okList = (res.success_rows || []).map(x =>
                    '<li class="list-group-item py-1 px-2 small"><span class="badge bg-success me-1">#' + x.row_num + '</span><strong>' + escapeHtml(x.label) + '</strong> — ' + escapeHtml(x.detail) + '</li>'
                ).join('');
                const failList = (res.failed_rows || []).map(x =>
                    '<li class="list-group-item py-1 px-2 small list-group-item-danger"><span class="badge bg-danger me-1">#' + x.row_num + '</span><strong>' + escapeHtml(x.label) + '</strong> — ' + escapeHtml(x.reason) + '</li>'
                ).join('');

                reportBox.innerHTML =
                    '<div class="alert alert-' + ((res.failed_count || 0) > 0 ? 'warning' : 'success') + ' py-2 mb-2">' +
                        '<strong>Import Selesai:</strong> Berhasil <strong>' + (res.success_count || 0) + '</strong> baris, Dilewati (sama) <strong>' + (res.skipped_count || 0) + '</strong>, Gagal <strong>' + (res.failed_count || 0) + '</strong>.' +
                    '</div>' +
                    (failList ? '<div class="fw-bold small text-danger mb-1">Laporan Baris Gagal / Tidak Disetujui:</div><ul class="list-group mb-2" style="max-height:160px;overflow:auto;">' + failList + '</ul>' : '') +
                    (okList ? '<div class="fw-bold small text-success mb-1">Data Berhasil Diimpor:</div><ul class="list-group mb-2" style="max-height:160px;overflow:auto;">' + okList + '</ul>' : '') +
                    '<div class="text-end"><button type="button" class="btn btn-primary btn-sm" onclick="window.location.reload()"><i class="fas fa-sync me-1"></i> Muat Ulang Daftar Satuan</button></div>';
                reportBox.style.display = 'block';
            }
        } catch (err) {
            alert(err.message || 'Gagal menyimpan data import.');
        } finally {
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = origHtml;
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const fileInp = document.getElementById('msImportFileInput');
        if (fileInp) {
            fileInp.addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    handleFileUpload(this.files[0]);
                }
            });
        }
        const btnCommit = document.getElementById('msBtnCommitImport');
        if (btnCommit) {
            btnCommit.addEventListener('click', function () {
                commitImport(this);
            });
        }
        const modalEl = document.getElementById('modalImportMultisatuan');
        if (modalEl) {
            modalEl.addEventListener('hidden.bs.modal', resetImportUi);
        }
    });

    global.MultisatuanExcel = {
        exportExcel: exportMultisatuanExcel,
        downloadTemplate: downloadMultisatuanTemplate
    };
})(window);
