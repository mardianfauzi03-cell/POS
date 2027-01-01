/**
 * Windows Print Agent (QZ Tray Integration)
 * Menghubungkan browser Chrome / Firefox Windows ke printer thermal Bluetooth, USB, LAN,
 * dan printer driver Windows tanpa dialog print browser.
 */
(function (window) {
    'use strict';

    function getPrefStorageKey() {
        const tid = window.POS_TENANT_ID || 't0';
        const sid = window.POS_STORE_ID || 's0';
        return 'pos_win_qz_prefs_' + tid + '_' + sid;
    }

    const WindowsQZAgent = {
        isWindowsDesktop: function () {
            const ua = (navigator.userAgent || '').toLowerCase();
            const plat = (navigator.platform || '').toLowerCase();
            if (ua.indexOf('android') !== -1 || /iphone|ipad|ipod/.test(ua)) {
                return false;
            }
            return plat.indexOf('win') !== -1 || ua.indexOf('windows') !== -1;
        },

        isQzLoaded: function () {
            return typeof window.qz !== 'undefined' && !!(window.qz && window.qz.websocket);
        },

        isConnected: function () {
            try {
                return this.isQzLoaded() && !!window.qz.websocket.isActive();
            } catch (e) {
                return false;
            }
        },

        getPreferences: function () {
            const defaults = {
                enabled: true,
                sales_printer: '',
                purchase_printer: '',
                report_printer: '',
                fallback_printer: '',
                print_method: 'escpos_raw', // 'escpos_raw' | 'windows_driver'
                paper_width: 58
            };
            try {
                const raw = localStorage.getItem(getPrefStorageKey());
                if (!raw) return defaults;
                const parsed = JSON.parse(raw);
                return Object.assign({}, defaults, parsed || {});
            } catch (e) {
                return defaults;
            }
        },

        savePreferences: function (prefs) {
            const merged = Object.assign({}, this.getPreferences(), prefs || {});
            try {
                localStorage.setItem(getPrefStorageKey(), JSON.stringify(merged));
            } catch (e) {
                console.warn('[WindowsQZAgent] Gagal menyimpan preferensi:', e);
            }
            return merged;
        },

        isEnabled: function () {
            return this.isWindowsDesktop() && this.isQzLoaded() && !!this.getPreferences().enabled;
        },

        ensureConnected: function (options) {
            const timeoutMs = (options && options.timeoutMs) || 3500;
            const self = this;
            return new Promise(function (resolve, reject) {
                if (!self.isQzLoaded()) {
                    reject(new Error('Library QZ Tray belum dimuat di halaman ini.'));
                    return;
                }
                if (self.isConnected()) {
                    resolve(true);
                    return;
                }
                let settled = false;
                const timer = setTimeout(function () {
                    if (settled) return;
                    settled = true;
                    reject(new Error('QZ Tray tidak merespons. Pastikan aplikasi QZ Tray sudah berjalan di Windows System Tray.'));
                }, timeoutMs);

                window.qz.websocket.connect({ retries: 1, delay: 1 })
                    .then(function () {
                        if (settled) return;
                        settled = true;
                        clearTimeout(timer);
                        resolve(true);
                    })
                    .catch(function (err) {
                        if (settled) return;
                        settled = true;
                        clearTimeout(timer);
                        reject(new Error((err && err.message) ? ('QZ Tray gagal terhubung: ' + err.message) : 'QZ Tray tidak aktif di komputer ini.'));
                    });
            });
        },

        reconnect: async function () {
            if (!this.isQzLoaded()) {
                throw new Error('Library QZ Tray belum dimuat.');
            }
            try {
                if (this.isConnected()) {
                    await window.qz.websocket.disconnect();
                }
            } catch (e) {}
            return await this.ensureConnected({ timeoutMs: 4000 });
        },

        listPrinters: async function () {
            await this.ensureConnected();
            const printers = await window.qz.printers.find();
            return Array.isArray(printers) ? printers : [];
        },

        getDefaultPrinter: async function () {
            await this.ensureConnected();
            try {
                return await window.qz.printers.getDefault();
            } catch (e) {
                return '';
            }
        },

        resolvePrinterForJob: async function (jobType, explicitPrinter) {
            if (explicitPrinter && String(explicitPrinter).trim() !== '') {
                return String(explicitPrinter).trim();
            }
            const prefs = this.getPreferences();
            let chosen = '';
            if (jobType === 'purchase' || jobType === 'po') {
                chosen = prefs.purchase_printer || prefs.sales_printer;
            } else if (jobType === 'report' || jobType === 'shift' || jobType === 'setoran' || jobType === 'label') {
                chosen = prefs.report_printer || prefs.sales_printer;
            } else {
                chosen = prefs.sales_printer;
            }
            if (!chosen) chosen = prefs.fallback_printer || '';
            if (!chosen) {
                chosen = await this.getDefaultPrinter();
            }
            return chosen || '';
        },

        findExactPrinter: async function (printerName) {
            const printers = await this.listPrinters();
            if (!printers.length) {
                throw new Error('Tidak ada printer Windows yang terdeteksi oleh QZ Tray.');
            }
            if (!printerName) {
                const def = await this.getDefaultPrinter();
                if (def) return def;
                return printers[0];
            }
            const lower = String(printerName).toLowerCase();
            const exact = printers.find((p) => String(p).toLowerCase() === lower);
            if (exact) return exact;
            const partial = printers.find((p) => String(p).toLowerCase().includes(lower));
            if (partial) return partial;
            throw new Error('Printer "' + printerName + '" tidak ditemukan di Windows. Pastikan printer Bluetooth/USB/LAN sudah terpasang dan aktif.');
        },

        printEscPosBase64: async function (printerName, escposBase64, options) {
            const opts = options || {};
            await this.ensureConnected();
            const targetPrinter = await this.findExactPrinter(printerName);
            const cfg = window.qz.configs.create(targetPrinter, {
                copies: Math.max(1, parseInt(opts.copies || 1, 10) || 1)
            });
            const payload = [{
                type: 'raw',
                format: 'base64',
                data: escposBase64
            }];
            try {
                await window.qz.print(cfg, payload);
                return {
                    success: true,
                    mode: 'windows_qz',
                    print_method: 'escpos_raw',
                    printer_name: targetPrinter,
                    message: 'Struk dikirim ke printer "' + targetPrinter + '" melalui QZ Tray (ESC/POS RAW).'
                };
            } catch (err) {
                const msg = (err && err.message) ? err.message : 'Gagal mengirim data ke printer.';
                const disconnected = !this.isConnected() || /socket|closed|disconnect|timeout/i.test(msg);
                return {
                    success: false,
                    uncertain: disconnected,
                    mode: 'windows_qz',
                    printer_name: targetPrinter,
                    error: disconnected
                        ? ('Koneksi QZ Tray terputus saat mencetak ke "' + targetPrinter + '". Periksa fisik struk sebelum mencetak ulang.')
                        : ('Gagal mencetak ke "' + targetPrinter + '": ' + msg)
                };
            }
        },

        printHtmlDriver: async function (printerName, htmlContent, options) {
            const opts = options || {};
            await this.ensureConnected();
            const targetPrinter = await this.findExactPrinter(printerName);
            const widthMm = parseInt(opts.paperWidth || this.getPreferences().paper_width || 58, 10) || 58;
            const cfg = window.qz.configs.create(targetPrinter, {
                scaleContent: false,
                margins: { top: 2, right: 2, bottom: 2, left: 2 },
                units: 'mm',
                size: { width: widthMm },
                copies: Math.max(1, parseInt(opts.copies || 1, 10) || 1)
            });
            const payload = [{
                type: 'html',
                format: 'plain',
                data: htmlContent
            }];
            try {
                await window.qz.print(cfg, payload);
                return {
                    success: true,
                    mode: 'windows_qz',
                    print_method: 'windows_driver',
                    printer_name: targetPrinter,
                    message: 'Dokumen dikirim ke printer "' + targetPrinter + '" melalui QZ Tray (Driver Windows).'
                };
            } catch (err) {
                const msg = (err && err.message) ? err.message : 'Gagal mencetak melalui driver Windows.';
                return {
                    success: false,
                    mode: 'windows_qz',
                    printer_name: targetPrinter,
                    error: 'Gagal mencetak ke "' + targetPrinter + '": ' + msg
                };
            }
        }
    };

    window.WindowsQZAgent = WindowsQZAgent;
})(window);
