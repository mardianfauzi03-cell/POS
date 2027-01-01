/**
 * Printer Manager UI Controller (Pengaturan -> Setup Printer -> Windows Print Agent / QZ Tray)
 */
(function (window, document) {
    'use strict';

    function setBadge(el, state, text) {
        if (!el) return;
        el.className = 'win-qz-badge ' + (state === 'online' ? 'is-online' : (state === 'offline' ? 'is-offline' : 'is-checking'));
        const icon = state === 'online' ? 'fa-check-circle' : (state === 'offline' ? 'fa-times-circle' : 'fa-spinner fa-spin');
        el.innerHTML = `<i class="fas ${icon}"></i><span>${text}</span>`;
    }

    function populateSelect(selectEl, printers, selectedVal, defaultPrinter, emptyLabel) {
        if (!selectEl) return;
        const cur = selectedVal || selectEl.value || '';
        selectEl.innerHTML = '';
        const optEmpty = document.createElement('option');
        optEmpty.value = '';
        optEmpty.textContent = emptyLabel || '-- Gunakan Printer Default Windows --';
        selectEl.appendChild(optEmpty);

        (printers || []).forEach((name) => {
            const opt = document.createElement('option');
            opt.value = name;
            const isDef = defaultPrinter && String(name).toLowerCase() === String(defaultPrinter).toLowerCase();
            opt.textContent = name + (isDef ? ' (Default Windows)' : '');
            if (cur && String(cur).toLowerCase() === String(name).toLowerCase()) {
                opt.selected = true;
            }
            selectEl.appendChild(opt);
        });
    }

    async function refreshQzPanel(forceReconnect) {
        const agent = window.WindowsQZAgent;
        const qzBadge = document.getElementById('winQzStatusBadge');
        const prtBadge = document.getElementById('winQzPrinterBadge');
        const msgBox = document.getElementById('winQzMessage');
        const listEl = document.getElementById('winQzPrintersList');

        if (!agent) return;
        if (!agent.isWindowsDesktop()) {
            setBadge(qzBadge, 'offline', 'Bukan Perangkat Windows');
            setBadge(prtBadge, 'offline', 'Gunakan Pengaturan Android');
            if (msgBox) msgBox.innerHTML = '<small class="text-muted">Perangkat ini terdeteksi bukan laptop/PC Windows. Jalur QZ Tray hanya aktif pada Windows desktop.</small>';
            return;
        }

        setBadge(qzBadge, 'checking', 'Memeriksa QZ Tray...');
        setBadge(prtBadge, 'checking', 'Memuat printer...');

        try {
            if (forceReconnect) {
                await agent.reconnect();
            } else {
                await agent.ensureConnected({ timeoutMs: 3500 });
            }

            setBadge(qzBadge, 'online', 'QZ Tray Aktif');
            const [printers, defaultPrinter] = await Promise.all([
                agent.listPrinters(),
                agent.getDefaultPrinter()
            ]);

            if (printers.length === 0) {
                setBadge(prtBadge, 'offline', 'Tidak ada printer Windows');
                if (msgBox) msgBox.innerHTML = '<div class="alert alert-warning py-2 small mb-0">QZ Tray aktif, tetapi belum ada printer terpasang di Windows. Pasangkan printer Bluetooth/USB/LAN melalui Windows Settings terlebih dahulu.</div>';
            } else {
                setBadge(prtBadge, 'online', printers.length + ' Printer Terdeteksi');
                if (msgBox) msgBox.innerHTML = defaultPrinter
                    ? `<small class="text-success"><i class="fas fa-check me-1"></i>Printer default Windows: <strong>${defaultPrinter}</strong></small>`
                    : '<small class="text-muted">Pilih printer di bawah untuk terminal ini.</small>';
            }

            const prefs = agent.getPreferences();
            populateSelect(document.getElementById('qzSalesPrinter'), printers, prefs.sales_printer, defaultPrinter, '-- Default Windows / Control Panel --');
            populateSelect(document.getElementById('qzPurchasePrinter'), printers, prefs.purchase_printer, defaultPrinter, '-- Sama dengan Struk Penjualan --');
            populateSelect(document.getElementById('qzReportPrinter'), printers, prefs.report_printer, defaultPrinter, '-- Sama dengan Struk Penjualan --');
            populateSelect(document.getElementById('qzFallbackPrinter'), printers, prefs.fallback_printer, defaultPrinter, '-- Tidak Ada Printer Alternatif --');

            if (listEl) {
                listEl.innerHTML = printers.map((p) => {
                    const isDef = defaultPrinter && p.toLowerCase() === defaultPrinter.toLowerCase();
                    const isBt = /bluetooth|bt|pos-58|pos-80|xprinter|rpp|mpt|zjiang|eppos|panda|kassen|iware/i.test(p);
                    const badge = isBt ? '<span class="badge bg-info text-dark ms-1">Thermal / BT</span>' : '';
                    return `<li class="list-group-item py-1 px-2 small d-flex justify-content-between align-items-center"><span>${p}${badge}</span>${isDef ? '<span class="badge bg-success">Default</span>' : ''}</li>`;
                }).join('');
            }
        } catch (err) {
            setBadge(qzBadge, 'offline', 'QZ Tray Tidak Aktif');
            setBadge(prtBadge, 'offline', 'Belum Terhubung');
            if (msgBox) {
                msgBox.innerHTML = `<div class="alert alert-warning py-2 px-3 small mb-0">
                    <strong>QZ Tray belum berjalan.</strong> ${(err && err.message) ? err.message : ''}<br>
                    Pastikan <strong>QZ Tray</strong> sudah diinstal dan berjalan di Windows System Tray (pojok kanan bawah layar).
                </div>`;
            }
            if (listEl) listEl.innerHTML = '';
        }
    }

    function bindQzSettingsEvents() {
        const agent = window.WindowsQZAgent;
        if (!agent) return;

        const prefs = agent.getPreferences();
        const chkEnabled = document.getElementById('qzAgentEnabled');
        const selMethod = document.getElementById('qzPrintMethod');
        const selPaper = document.getElementById('qzPaperWidth');

        if (chkEnabled) chkEnabled.checked = !!prefs.enabled;
        if (selMethod) selMethod.value = prefs.print_method || 'escpos_raw';
        if (selPaper) selPaper.value = String(prefs.paper_width || 58);

        document.getElementById('btnQzRefreshPrinters')?.addEventListener('click', () => refreshQzPanel(false));
        document.getElementById('btnQzReconnect')?.addEventListener('click', () => refreshQzPanel(true));

        document.getElementById('btnQzSaveTerminalPrefs')?.addEventListener('click', function () {
            const saved = agent.savePreferences({
                enabled: chkEnabled ? chkEnabled.checked : true,
                sales_printer: document.getElementById('qzSalesPrinter')?.value || '',
                purchase_printer: document.getElementById('qzPurchasePrinter')?.value || '',
                report_printer: document.getElementById('qzReportPrinter')?.value || '',
                fallback_printer: document.getElementById('qzFallbackPrinter')?.value || '',
                print_method: selMethod ? selMethod.value : 'escpos_raw',
                paper_width: selPaper ? (parseInt(selPaper.value, 10) || 58) : 58
            });
            const msg = 'Pengaturan QZ Tray untuk terminal ini tersimpan' + (saved.sales_printer ? (' (' + saved.sales_printer + ')') : '.');
            if (typeof showAlertDialog === 'function') showAlertDialog(msg, { tone: 'success' });
            else alert(msg);
        });

        document.getElementById('btnQzTestPrint')?.addEventListener('click', async function () {
            const btn = this;
            if (!window.PrintServiceClient) return;
            const printer = document.getElementById('qzSalesPrinter')?.value || '';
            const paperW = parseInt(selPaper?.value || '58', 10) || 58;
            const res = await window.PrintServiceClient.printDocument({
                docType: 'test',
                docRef: 'TEST-QZ-' + Date.now(),
                targetMode: 'windows_qz',
                printerName: printer,
                paperWidth: paperW,
                triggerButton: btn
            });
            if (res && res.success) {
                if (typeof showAlertDialog === 'function') showAlertDialog(res.message || 'Tes cetak QZ Tray berhasil!', { tone: 'success' });
                else alert(res.message || 'Tes cetak QZ Tray berhasil!');
            } else {
                const err = (res && res.error) || 'Tes cetak QZ Tray gagal.';
                if (typeof showAlertDialog === 'function') showAlertDialog(err, { tone: 'error' });
                else alert(err);
            }
        });

        refreshQzPanel(false);
    }

    document.addEventListener('DOMContentLoaded', bindQzSettingsEvents);
})(window, document);
