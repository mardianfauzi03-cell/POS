/**
 * Cetak Label Harga Produk
 * - Read-only terhadap tabel produk (tidak mengubah harga/stok)
 * - Mendukung preset & custom ukuran label mm, margin, QR opsional, preview 1:1
 * - Mendukung cetak Label/Browser dan Printer Thermal Bluetooth
 */
(function (global) {
    'use strict';

    const CFG_STORAGE_KEY = 'pos_price_label_cfg_v1';

    const PRESETS = {
        small: { widthMm: 38, heightMm: 22, cols: 2, gapMm: 2, fontScale: 0.85, showStore: false, showQr: false, barcodeH: 20, marginTop: 2, marginRight: 2, marginBottom: 2, marginLeft: 2 },
        medium: { widthMm: 50, heightMm: 30, cols: 2, gapMm: 3, fontScale: 1.0, showStore: true, showQr: false, barcodeH: 26, marginTop: 2, marginRight: 2, marginBottom: 2, marginLeft: 2 },
        large: { widthMm: 70, heightMm: 40, cols: 1, gapMm: 4, fontScale: 1.25, showStore: true, showQr: true, barcodeH: 34, marginTop: 3, marginRight: 3, marginBottom: 3, marginLeft: 3 },
        thermal58: { widthMm: 52, heightMm: 32, cols: 1, gapMm: 2, fontScale: 1.0, showStore: true, showQr: false, barcodeH: 26, marginTop: 1, marginRight: 1, marginBottom: 1, marginLeft: 1 }
    };

    const products = Array.isArray(global.PRICE_LABEL_PRODUCTS) ? global.PRICE_LABEL_PRODUCTS : [];
    const storeName = String(global.PRICE_LABEL_STORE_NAME || 'POS Toko Beras');

    let selectedQueue = [];
    let cfg = loadConfig();
    let searchTerm = '';
    let categoryFilter = '';

    function loadConfig() {
        const base = Object.assign({ preset: 'medium', showBorderPrint: true, cutPerLabel: false }, PRESETS.medium);
        try {
            const raw = localStorage.getItem(CFG_STORAGE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') {
                    return Object.assign(base, parsed);
                }
            }
        } catch (e) {}
        return base;
    }

    function saveConfig() {
        try {
            localStorage.setItem(CFG_STORAGE_KEY, JSON.stringify(cfg));
        } catch (e) {}
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatRupiah(num) {
        return 'Rp ' + Math.round(Number(num) || 0).toLocaleString('id-ID');
    }

    function getSelectedProductIdsSet() {
        const s = new Set();
        selectedQueue.forEach(item => s.add(Number(item.produkId)));
        return s;
    }

    function findProductById(produkId) {
        return products.find(p => Number(p.id) === Number(produkId)) || null;
    }

    function addProductToQueue(produkId) {
        const prod = findProductById(produkId);
        if (!prod) return;
        const existing = selectedQueue.find(q => Number(q.produkId) === Number(produkId));
        if (existing) {
            existing.qty = Math.min(200, (Number(existing.qty) || 1) + 1);
            renderAll();
            return;
        }
        const units = Array.isArray(prod.units) && prod.units.length ? prod.units : [{
            nama_satuan: prod.satuan_default || 'pcs',
            konversi: 1,
            harga_jual: Number(prod.harga_jual) || 0,
            is_default: 1
        }];
        const defUnit = units.find(u => Number(u.is_default) === 1) || units[0];
        selectedQueue.push({
            produkId: Number(prod.id),
            selectedUnit: defUnit.nama_satuan,
            qty: 1
        });
        renderAll();
    }

    function toggleProductSelection(produkId) {
        const idx = selectedQueue.findIndex(q => Number(q.produkId) === Number(produkId));
        if (idx >= 0) {
            selectedQueue.splice(idx, 1);
            renderAll();
        } else {
            addProductToQueue(produkId);
        }
    }

    function resolveQueueItemDetails(qItem) {
        const prod = findProductById(qItem.produkId);
        if (!prod) return null;
        const units = Array.isArray(prod.units) ? prod.units : [];
        const unitObj = units.find(u => u.nama_satuan === qItem.selectedUnit) || units[0] || {
            nama_satuan: prod.satuan_default || 'pcs',
            konversi: 1,
            harga_jual: Number(prod.harga_jual) || 0
        };
        let price = Number(unitObj.harga_jual) || 0;
        if (price <= 0) {
            const konv = Number(unitObj.konversi) || 1;
            price = (Number(prod.harga_jual) || 0) * (konv > 0 ? konv : 1);
        }
        const codeVal = (prod.kode_bar && String(prod.kode_bar).trim()) ? String(prod.kode_bar).trim() : String(prod.kode || prod.id);
        return {
            produkId: Number(prod.id),
            nama: prod.nama,
            kode: prod.kode || '',
            barcode: codeVal,
            satuan: unitObj.nama_satuan || prod.satuan_default || 'pcs',
            harga: Math.round(price),
            qty: Math.max(1, Math.min(200, parseInt(qItem.qty, 10) || 1)),
            units: units
        };
    }

    function getFilteredProducts() {
        const term = searchTerm.trim().toLowerCase();
        return products.filter(p => {
            if (categoryFilter && String(p.kategori_id || '') !== String(categoryFilter)) {
                return false;
            }
            if (!term) return true;
            const hay = (String(p.nama || '') + ' ' + String(p.kode || '') + ' ' + String(p.kode_bar || '')).toLowerCase();
            return hay.includes(term);
        });
    }

    function renderCatalog() {
        const listEl = document.getElementById('plCatalogList');
        const countEl = document.getElementById('plCatalogCount');
        if (!listEl) return;

        const filtered = getFilteredProducts();
        const selectedIds = getSelectedProductIdsSet();
        if (countEl) countEl.textContent = filtered.length + ' produk';

        if (!filtered.length) {
            listEl.innerHTML = '<div class="p-3 text-center text-muted small">Produk tidak ditemukan.</div>';
            return;
        }

        const slice = filtered.slice(0, 120);
        listEl.innerHTML = slice.map(p => {
            const isSel = selectedIds.has(Number(p.id));
            const codeInfo = [p.kode, p.kode_bar].filter(Boolean).join(' • ');
            return (
                '<div class="pl-catalog-row ' + (isSel ? 'selected' : '') + '">' +
                    '<div class="pl-prod-meta">' +
                        '<div class="pl-prod-name">' + escapeHtml(p.nama) + '</div>' +
                        '<div class="pl-prod-sub">' + escapeHtml(codeInfo || '-') + ' • <strong>' + escapeHtml(formatRupiah(p.harga_jual)) + '</strong>/' + escapeHtml(p.satuan_default || 'pcs') + '</div>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm ' + (isSel ? 'btn-primary' : 'btn-outline-primary') + ' flex-shrink-0" data-pl-toggle="' + Number(p.id) + '" style="min-height:36px; min-width:86px;">' +
                        (isSel ? '<i class="fas fa-check me-1"></i>Dipilih' : '<i class="fas fa-plus me-1"></i>Pilih') +
                    '</button>' +
                '</div>'
            );
        }).join('') + (filtered.length > 120 ? '<div class="p-2 text-center text-muted small bg-light">Menampilkan 120 hasil pertama. Gunakan pencarian untuk menyaring lebih spesifik.</div>' : '');
    }

    function renderQueue() {
        const wrap = document.getElementById('plSelectedList');
        const badge = document.getElementById('plTotalLabelsBadge');
        if (!wrap) return;

        let totalLabels = 0;
        const resolvedList = selectedQueue.map(resolveQueueItemDetails).filter(Boolean);
        resolvedList.forEach(r => { totalLabels += r.qty; });
        if (badge) badge.textContent = resolvedList.length + ' produk (' + totalLabels + ' label)';

        if (!resolvedList.length) {
            wrap.innerHTML = '<div class="p-3 text-center text-muted small border rounded">Belum ada produk dipilih. Pilih produk dari daftar di atas/kiri.</div>';
            return;
        }

        wrap.innerHTML = resolvedList.map(item => {
            const unitOptions = (item.units.length ? item.units : [{ nama_satuan: item.satuan, konversi: 1, harga_jual: item.harga }]).map(u => {
                const uPrice = Number(u.harga_jual) > 0 ? Number(u.harga_jual) : item.harga;
                const sel = u.nama_satuan === item.satuan ? 'selected' : '';
                return '<option value="' + escapeHtml(u.nama_satuan) + '" ' + sel + '>' + escapeHtml(u.nama_satuan) + ' (' + formatRupiah(uPrice) + ')</option>';
            }).join('');

            return (
                '<div class="pl-queue-item" data-produk-id="' + item.produkId + '">' +
                    '<div class="pl-queue-top">' +
                        '<div class="min-w-0">' +
                            '<div class="fw-bold text-dark" style="font-size:13.5px;">' + escapeHtml(item.nama) + '</div>' +
                            '<div class="text-muted small">Barcode: ' + escapeHtml(item.barcode) + ' • Harga: <strong class="text-primary">' + escapeHtml(formatRupiah(item.harga)) + '</strong>/' + escapeHtml(item.satuan) + '</div>' +
                        '</div>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger flex-shrink-0" data-pl-remove="' + item.produkId + '" title="Hapus"><i class="fas fa-trash"></i></button>' +
                    '</div>' +
                    '<div class="pl-queue-controls">' +
                        '<div>' +
                            '<label class="form-label mb-1 small text-muted">Satuan Label</label>' +
                            '<select class="form-select form-select-sm" data-pl-unit="' + item.produkId + '">' + unitOptions + '</select>' +
                        '</div>' +
                        '<div>' +
                            '<label class="form-label mb-1 small text-muted">Jml Label</label>' +
                            '<input type="number" class="form-control form-control-sm text-center fw-bold" min="1" max="200" value="' + item.qty + '" data-pl-qty="' + item.produkId + '">' +
                        '</div>' +
                    '</div>' +
                '</div>'
            );
        }).join('');
    }

    function applyConfigToCssVars(targetEl) {
        if (!targetEl) return;
        targetEl.style.setProperty('--pl-width', Number(cfg.widthMm) + 'mm');
        targetEl.style.setProperty('--pl-height', Number(cfg.heightMm) + 'mm');
        targetEl.style.setProperty('--pl-cols', String(Math.max(1, Math.min(6, parseInt(cfg.cols, 10) || 1))));
        targetEl.style.setProperty('--pl-gap', Number(cfg.gapMm) + 'mm');
        targetEl.style.setProperty('--pl-margin-top', Number(cfg.marginTop) + 'mm');
        targetEl.style.setProperty('--pl-margin-right', Number(cfg.marginRight) + 'mm');
        targetEl.style.setProperty('--pl-margin-bottom', Number(cfg.marginBottom) + 'mm');
        targetEl.style.setProperty('--pl-margin-left', Number(cfg.marginLeft) + 'mm');
        targetEl.style.setProperty('--pl-font-scale', String(Number(cfg.fontScale) || 1));
    }

    function updateDynamicPrintPageStyle() {
        let styleEl = document.getElementById('dynamicLabelPageStyle');
        if (!styleEl) {
            styleEl = document.createElement('style');
            styleEl.id = 'dynamicLabelPageStyle';
            document.head.appendChild(styleEl);
        }
        const cols = Math.max(1, Math.min(6, parseInt(cfg.cols, 10) || 1));
        const pageW = (Number(cfg.widthMm) * cols) + (Number(cfg.gapMm) * (cols - 1)) + Number(cfg.marginLeft) + Number(cfg.marginRight) + 2;
        const pageH = Number(cfg.heightMm) + Number(cfg.marginTop) + Number(cfg.marginBottom) + 2;
        if (cols === 1) {
            styleEl.textContent = '@page { size: ' + pageW.toFixed(1) + 'mm ' + pageH.toFixed(1) + 'mm; margin: 0; }';
        } else {
            styleEl.textContent = '@page { size: auto; margin: 4mm; }';
        }
        document.body.classList.toggle('pl-hide-cut-borders', !cfg.showBorderPrint);
    }

    function buildSingleLabelHtml(item) {
        const barcodeWidthPx = Math.max(100, Math.round(Number(cfg.widthMm) * 3.1));
        const barcodeHtml = (global.POSBarcodeSvg && typeof global.POSBarcodeSvg.toSvg === 'function')
            ? global.POSBarcodeSvg.toSvg(item.barcode, {
                width: cfg.showQr ? Math.round(barcodeWidthPx * 0.72) : barcodeWidthPx,
                height: Number(cfg.barcodeH) || 24,
                showText: true,
                fontSize: Math.max(8, Math.round(9 * (Number(cfg.fontScale) || 1)))
            })
            : ('<div class="small fw-bold">' + escapeHtml(item.barcode) + '</div>');

        let qrHtml = '';
        if (cfg.showQr && global.POSQrGenerator && typeof global.POSQrGenerator.toSvg === 'function') {
            const qrPayload = item.barcode + '|' + item.nama.slice(0, 32) + '|' + item.harga;
            const qrPx = Math.max(26, Math.min(54, Math.round(Number(cfg.heightMm) * 1.15)));
            qrHtml = '<div class="pl-label-qr-wrap">' + global.POSQrGenerator.toSvg(qrPayload, qrPx) + '</div>';
        }

        return (
            '<div class="pl-label-box">' +
                (cfg.showStore ? '<div class="pl-label-store">' + escapeHtml(storeName) + '</div>' : '') +
                '<div class="pl-label-name">' + escapeHtml(item.nama) + '</div>' +
                '<div class="pl-label-price-row">' +
                    '<span class="pl-label-price">' + escapeHtml(formatRupiah(item.harga)) + '</span>' +
                    '<span class="pl-label-unit">/' + escapeHtml(item.satuan) + '</span>' +
                '</div>' +
                '<div class="pl-label-codes">' +
                    '<div class="pl-label-barcode-wrap">' + barcodeHtml + '</div>' +
                    qrHtml +
                '</div>' +
            '</div>'
        );
    }

    function buildPreviewGridHtml() {
        const resolvedList = selectedQueue.map(resolveQueueItemDetails).filter(Boolean);
        if (!resolvedList.length) return '';

        const boxes = [];
        let cap = 0;
        resolvedList.forEach(item => {
            for (let i = 0; i < item.qty; i++) {
                if (cap >= 300) break;
                boxes.push(buildSingleLabelHtml(item));
                cap++;
            }
        });
        return '<div class="pl-preview-grid">' + boxes.join('') + '</div>';
    }

    function renderPreview() {
        const stage = document.getElementById('plPreviewStage');
        if (!stage) return;
        updateDynamicPrintPageStyle();

        const html = buildPreviewGridHtml();
        if (!html) {
            stage.innerHTML = '<div class="text-center text-muted py-5 small"><i class="fas fa-tags fa-2x mb-2 d-block opacity-50"></i>Preview 1:1 label harga akan muncul di sini setelah Anda memilih produk.</div>';
            return;
        }
        stage.innerHTML = html;
        const gridEl = stage.querySelector('.pl-preview-grid');
        applyConfigToCssVars(gridEl);
    }

    function syncFormInputsFromConfig() {
        const map = {
            plPresetSelect: cfg.preset,
            plWidthMm: cfg.widthMm,
            plHeightMm: cfg.heightMm,
            plCols: cfg.cols,
            plGapMm: cfg.gapMm,
            plMarginTop: cfg.marginTop,
            plMarginRight: cfg.marginRight,
            plMarginBottom: cfg.marginBottom,
            plMarginLeft: cfg.marginLeft,
            plFontScale: cfg.fontScale
        };
        Object.keys(map).forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = map[id];
        });
        const chkStore = document.getElementById('plShowStore');
        const chkQr = document.getElementById('plShowQr');
        const chkBorder = document.getElementById('plShowBorderPrint');
        const chkCut = document.getElementById('plCutPerLabel');
        if (chkStore) chkStore.checked = !!cfg.showStore;
        if (chkQr) chkQr.checked = !!cfg.showQr;
        if (chkBorder) chkBorder.checked = !!cfg.showBorderPrint;
        if (chkCut) chkCut.checked = !!cfg.cutPerLabel;
    }

    function renderAll() {
        renderCatalog();
        renderQueue();
        renderPreview();
    }

    function printBrowserSheet() {
        const html = buildPreviewGridHtml();
        if (!html) {
            alert('Pilih minimal satu produk terlebih dahulu untuk dicetak.');
            return;
        }
        updateDynamicPrintPageStyle();
        let stage = document.getElementById('priceLabelPrintStage');
        if (!stage) {
            stage = document.createElement('div');
            stage.id = 'priceLabelPrintStage';
            stage.style.display = 'none';
            document.body.appendChild(stage);
        }
        stage.innerHTML = html;
        applyConfigToCssVars(stage.querySelector('.pl-preview-grid'));

        const cleanup = function () {
            stage.innerHTML = '';
            window.removeEventListener('afterprint', cleanup);
        };
        window.addEventListener('afterprint', cleanup);
        setTimeout(() => {
            window.print();
        }, 120);
    }

    async function printThermalBluetooth(btn) {
        const resolved = selectedQueue.map(resolveQueueItemDetails).filter(Boolean);
        if (!resolved.length) {
            alert('Pilih minimal satu produk terlebih dahulu untuk dicetak.');
            return;
        }
        if (typeof global.PrintServiceClient === 'undefined' || typeof global.PrintServiceClient.printDocument !== 'function') {
            alert('Print Service Client belum tersedia.');
            return;
        }

        const payloadItems = resolved.map(it => ({
            nama: it.nama,
            kode: it.kode,
            barcode: it.barcode,
            satuan: it.satuan,
            harga: it.harga,
            qty: it.qty
        }));

        await global.PrintServiceClient.printDocument({
            docType: 'label',
            docRef: 'LABELS-' + Date.now(),
            docData: {
                items: payloadItems,
                show_store_name: !!cfg.showStore,
                cut_per_label: !!cfg.cutPerLabel
            },
            triggerButton: btn || null,
            allowBrowserFallback: false,
            onSuccess: function (res) {
                alert((res && res.message) || 'Label harga berhasil dicetak ke printer thermal.');
            },
            onError: function (msg) {
                alert(msg || 'Gagal mencetak label harga ke printer Bluetooth/Thermal.');
            }
        });
    }

    function bindEvents() {
        const searchEl = document.getElementById('plSearchInput');
        if (searchEl) {
            searchEl.addEventListener('input', function () {
                searchTerm = this.value || '';
                renderCatalog();
            });
        }

        const catEl = document.getElementById('plCategoryFilter');
        if (catEl) {
            catEl.addEventListener('change', function () {
                categoryFilter = this.value || '';
                renderCatalog();
            });
        }

        const btnScan = document.getElementById('plBtnScanBarcode');
        if (btnScan && typeof global.openBarcodeScannerModal === 'function') {
            btnScan.addEventListener('click', function () {
                global.openBarcodeScannerModal(function (decodedCode) {
                    const code = String(decodedCode || '').trim();
                    if (!code) return false;
                    const match = products.find(p =>
                        String(p.kode_bar || '').trim().toLowerCase() === code.toLowerCase() ||
                        String(p.kode || '').trim().toLowerCase() === code.toLowerCase()
                    );
                    if (match) {
                        addProductToQueue(match.id);
                        if (searchEl) {
                            searchEl.value = '';
                            searchTerm = '';
                            renderCatalog();
                        }
                        return { found: true, keepOpen: true };
                    }
                    alert('Produk dengan barcode "' + code + '" tidak ditemukan.');
                    return { found: false };
                }, {
                    title: 'Scan Barcode Produk untuk Label',
                    defaultMode: 'continuous',
                    restoreFocusTo: '#plSearchInput',
                    onAfterClose: function () {
                        if (searchEl) {
                            searchEl.value = '';
                            searchTerm = '';
                            renderCatalog();
                        }
                    }
                });
            });
        }

        const catalogList = document.getElementById('plCatalogList');
        if (catalogList) {
            catalogList.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-pl-toggle]');
                if (!btn) return;
                toggleProductSelection(Number(btn.getAttribute('data-pl-toggle')));
            });
        }

        const selectedList = document.getElementById('plSelectedList');
        if (selectedList) {
            selectedList.addEventListener('click', function (e) {
                const rm = e.target.closest('[data-pl-remove]');
                if (!rm) return;
                const pid = Number(rm.getAttribute('data-pl-remove'));
                selectedQueue = selectedQueue.filter(q => Number(q.produkId) !== pid);
                renderAll();
            });
            selectedList.addEventListener('change', function (e) {
                const unitSel = e.target.closest('[data-pl-unit]');
                if (unitSel) {
                    const pid = Number(unitSel.getAttribute('data-pl-unit'));
                    const item = selectedQueue.find(q => Number(q.produkId) === pid);
                    if (item) {
                        item.selectedUnit = unitSel.value;
                        renderQueue();
                        renderPreview();
                    }
                    return;
                }
                const qtyInp = e.target.closest('[data-pl-qty]');
                if (qtyInp) {
                    const pid = Number(qtyInp.getAttribute('data-pl-qty'));
                    const item = selectedQueue.find(q => Number(q.produkId) === pid);
                    if (item) {
                        item.qty = Math.max(1, Math.min(200, parseInt(qtyInp.value, 10) || 1));
                        qtyInp.value = item.qty;
                        renderQueue();
                        renderPreview();
                    }
                }
            });
        }

        const btnSelectFiltered = document.getElementById('plBtnSelectFiltered');
        if (btnSelectFiltered) {
            btnSelectFiltered.addEventListener('click', function () {
                const filtered = getFilteredProducts().slice(0, 50);
                const existingSet = getSelectedProductIdsSet();
                filtered.forEach(p => {
                    if (!existingSet.has(Number(p.id))) {
                        const units = Array.isArray(p.units) && p.units.length ? p.units : [{
                            nama_satuan: p.satuan_default || 'pcs',
                            konversi: 1,
                            harga_jual: Number(p.harga_jual) || 0,
                            is_default: 1
                        }];
                        const defUnit = units.find(u => Number(u.is_default) === 1) || units[0];
                        selectedQueue.push({ produkId: Number(p.id), selectedUnit: defUnit.nama_satuan, qty: 1 });
                    }
                });
                renderAll();
            });
        }

        const btnClearAll = document.getElementById('plBtnClearQueue');
        if (btnClearAll) {
            btnClearAll.addEventListener('click', function () {
                if (!selectedQueue.length) return;
                if (confirm('Kosongkan semua produk dari daftar label?')) {
                    selectedQueue = [];
                    renderAll();
                }
            });
        }

        const presetSel = document.getElementById('plPresetSelect');
        if (presetSel) {
            presetSel.addEventListener('change', function () {
                const key = this.value;
                cfg.preset = key;
                if (PRESETS[key]) {
                    Object.assign(cfg, PRESETS[key]);
                    syncFormInputsFromConfig();
                }
                saveConfig();
                renderPreview();
            });
        }

        ['plWidthMm', 'plHeightMm', 'plCols', 'plGapMm', 'plMarginTop', 'plMarginRight', 'plMarginBottom', 'plMarginLeft', 'plFontScale'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', function () {
                const fieldMap = {
                    plWidthMm: 'widthMm',
                    plHeightMm: 'heightMm',
                    plCols: 'cols',
                    plGapMm: 'gapMm',
                    plMarginTop: 'marginTop',
                    plMarginRight: 'marginRight',
                    plMarginBottom: 'marginBottom',
                    plMarginLeft: 'marginLeft',
                    plFontScale: 'fontScale'
                };
                cfg[fieldMap[id]] = Math.max(0, parseFloat(this.value) || 0);
                if (id === 'plWidthMm' || id === 'plHeightMm') {
                    cfg.widthMm = Math.max(25, Math.min(120, cfg.widthMm));
                    cfg.heightMm = Math.max(15, Math.min(90, cfg.heightMm));
                }
                if (id === 'plCols') {
                    cfg.cols = Math.max(1, Math.min(6, Math.round(cfg.cols) || 1));
                }
                cfg.preset = 'custom';
                if (presetSel) presetSel.value = 'custom';
                saveConfig();
                renderPreview();
            });
        });

        [
            ['plShowStore', 'showStore'],
            ['plShowQr', 'showQr'],
            ['plShowBorderPrint', 'showBorderPrint'],
            ['plCutPerLabel', 'cutPerLabel']
        ].forEach(pair => {
            const el = document.getElementById(pair[0]);
            if (el) {
                el.addEventListener('change', function () {
                    cfg[pair[1]] = !!this.checked;
                    saveConfig();
                    renderPreview();
                });
            }
        });

        const btnPrintThermal = document.getElementById('plBtnPrintThermal');
        if (btnPrintThermal) {
            btnPrintThermal.addEventListener('click', function () {
                printThermalBluetooth(this);
            });
        }
        const btnPrintSheet = document.getElementById('plBtnPrintSheet');
        if (btnPrintSheet) {
            btnPrintSheet.addEventListener('click', printBrowserSheet);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        syncFormInputsFromConfig();
        bindEvents();
        renderAll();
    });
})(window);
