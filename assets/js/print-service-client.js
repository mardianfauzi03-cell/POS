/**
 * Print Service Client (Silent Auto-Print + Mobile Android Bridge + Manual Fallback)
 * Mode Otomatis mengirim pekerjaan cetak langsung ke server (/api/print-jobs.php) atau
 * Android Print Bridge tanpa memanggil window.print() / dialog cetak.
 */

const PrintServiceClient = {
    detectClientDevice: function() {
        const ua = (navigator.userAgent || '').toLowerCase();
        if (ua.indexOf('android') !== -1) return 'android';
        if (/iphone|ipad|ipod/.test(ua)) return 'ios';
        return 'desktop';
    },

    getBaseUrl: function() {
        if (window.POS_BASE_URL) {
            return window.POS_BASE_URL.replace(/\/$/, '');
        }
        const path = window.location.pathname;
        if (path.indexOf('/pos/') !== -1) {
            return window.location.origin + '/pos';
        }
        const m = path.match(/^(.*)\/(modules|app|api)\//);
        if (m && m[1]) {
            return window.location.origin + m[1];
        }
        return window.location.origin;
    },

    buildFriendlyErrorMessage: function(rawErrorMessage) {
        const message = String(rawErrorMessage || '').trim();
        const lower = message.toLowerCase();
        if (!message) return 'Gagal mencetak. Penyebab tidak diketahui.';
        if (lower.includes('printer target tidak ditemukan') || lower.includes('openprinter failed')) {
            return 'Printer tidak ditemukan / belum aktif di Windows: ' + message;
        }
        if (lower.includes('failed to fetch') || lower.includes('networkerror')) {
            return 'Gagal terhubung ke Print Service server. Pastikan koneksi Wi-Fi / server aktif.';
        }
        return 'Gagal mencetak: ' + message;
    },

    /**
     * Explicit Manual Browser Print (ONLY used when user chooses manual mode/button).
     */
    printViaBrowser: function(htmlContent) {
        const popup = window.open('', '_blank', 'width=900,height=700');
        if (!popup) {
            alert('Popup diblokir browser. Izinkan popup untuk cetak manual.');
            return false;
        }
        popup.document.open();
        popup.document.write(htmlContent);
        popup.document.close();
        popup.focus();
        const doPrint = function() {
            try { popup.print(); } catch (e) { console.error(e); }
        };
        if (popup.document.readyState === 'complete') doPrint();
        else popup.onload = doPrint;
        return true;
    },

    /**
     * Enqueue and execute silent print job (Desktop Windows Spooler, LAN TCP 9100, or Android Print Bridge).
     * Never opens window.print() dialog in auto mode.
     */
    printReceiptJob: async function(nomorStruk, options = {}) {
        const baseUrl = this.getBaseUrl();
        const jobType = options.jobType || 'receipt';
        const clientDevice = this.detectClientDevice();
        const btHelper = window.AndroidBluetoothClient || null;
        const deviceUid = options.deviceUid || (btHelper ? btHelper.getSelectedDeviceUid() : '');
        const terminalKey = options.terminalKey || (btHelper ? btHelper.getTerminalKey() : '');

        try {
            const resp = await fetch(baseUrl + '/api/print-jobs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'enqueue_and_print',
                    nomor_struk: nomorStruk || '',
                    job_type: jobType,
                    client_device: clientDevice,
                    target_mode: options.targetMode || undefined,
                    device_uid: deviceUid || undefined,
                    terminal_key: terminalKey || undefined,
                    printer_name: options.printerName || undefined,
                    paper_width: options.paperWidth || undefined,
                    copies: options.copies || undefined
                })
            });

            const data = await resp.json();

            // Skenario Android Universal Bluetooth Printer (HTTPS queue -> companion app -> Bluetooth ESC/POS)
            if (data && data.queued_for_device && data.job_uid) {
                if (btHelper && typeof btHelper.waitForJobCompletion === 'function' && options.waitForCompletion !== false) {
                    return await btHelper.waitForJobCompletion(data.job_uid, { timeoutMs: options.timeoutMs || 18000 });
                }
                return data;
            }

            // Skenario A: Android Print Bridge lokal di perangkat Android
            if (data && data.dispatch_to_client_bridge && data.escpos_base64) {
                const bridgeUrl = data.bridge_url || 'http://127.0.0.1:9191/print';
                try {
                    const bResp = await fetch(bridgeUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            job_uid: data.job_uid,
                            escpos_base64: data.escpos_base64,
                            paper_width: data.paper_width,
                            copies: data.copies
                        })
                    });
                    if (!bResp.ok) {
                        throw new Error('Android Print Bridge mengembalikan HTTP ' + bResp.status);
                    }
                    await fetch(baseUrl + '/api/print-jobs.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'mark_client_result', job_uid: data.job_uid, success: true })
                    });
                    return { success: true, status: 'success', mode: 'android_bridge', job_uid: data.job_uid, message: 'Struk dicetak melalui Android Print Bridge.' };
                } catch (bridgeErr) {
                    await fetch(baseUrl + '/api/print-jobs.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'mark_client_result', job_uid: data.job_uid, success: false, error: bridgeErr.message })
                    }).catch(() => {});
                    return { success: false, status: 'failed', mode: 'android_bridge', job_uid: data.job_uid, error: 'Android Print Bridge tidak aktif (' + bridgeErr.message + '). Pastikan aplikasi bridge berjalan atau gunakan Cetak Ulang.' };
                }
            }

            if (resp.ok && data && data.success) {
                return data;
            }
            return {
                success: false,
                status: (data && data.status) || 'failed',
                job_uid: data ? data.job_uid : null,
                error: (data && (data.error || data.message)) || ('HTTP ' + resp.status)
            };
        } catch (err) {
            return {
                success: false,
                status: 'failed',
                error: this.buildFriendlyErrorMessage(err.message)
            };
        }
    },

    retryJob: async function(jobUid, options = {}) {
        const baseUrl = this.getBaseUrl();
        const btHelper = window.AndroidBluetoothClient || null;
        try {
            const resp = await fetch(baseUrl + '/api/print-jobs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'retry_job',
                    job_uid: jobUid,
                    confirm_reprint_uncertain: !!options.confirmReprintUncertain,
                    device_uid: options.deviceUid || (btHelper ? btHelper.getSelectedDeviceUid() : undefined),
                    terminal_key: btHelper ? btHelper.getTerminalKey() : undefined
                })
            });
            const data = await resp.json();
            if (data && data.queued_for_device && data.job_uid && btHelper && typeof btHelper.waitForJobCompletion === 'function') {
                return await btHelper.waitForJobCompletion(data.job_uid);
            }
            if (data && data.dispatch_to_client_bridge && data.escpos_base64) {
                const bridgeUrl = data.bridge_url || 'http://127.0.0.1:9191/print';
                const bResp = await fetch(bridgeUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        job_uid: data.job_uid,
                        escpos_base64: data.escpos_base64,
                        paper_width: data.paper_width,
                        copies: data.copies
                    })
                });
                const ok = bResp.ok;
                await fetch(baseUrl + '/api/print-jobs.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_client_result', job_uid: data.job_uid, success: ok, error: ok ? '' : ('HTTP ' + bResp.status) })
                }).catch(() => {});
                return ok ? { success: true, status: 'success', message: 'Retry via Android Bridge berhasil!' } : { success: false, error: 'Android Bridge HTTP ' + bResp.status };
            }
            return data;
        } catch (err) {
            return { success: false, error: this.buildFriendlyErrorMessage(err.message) };
        }
    },

    testConnection: async function(callback) {
        try {
            const baseUrl = this.getBaseUrl();
            const btHelper = window.AndroidBluetoothClient || null;
            let url = baseUrl + '/api/print-jobs.php?action=status&_t=' + Date.now();
            if (btHelper) {
                url += '&device_uid=' + encodeURIComponent(btHelper.getSelectedDeviceUid() || '') +
                       '&terminal_key=' + encodeURIComponent(btHelper.getTerminalKey() || '');
            }
            const response = await fetch(url, { cache: 'no-store' });
            if (!response.ok) {
                if (callback) callback(false, null);
                return false;
            }
            const data = await response.json();
            const ok = !!(data && data.success);
            if (callback) callback(ok, data);
            return ok;
        } catch (error) {
            if (callback) callback(false, null);
            return false;
        }
    },

    testPrint: async function() {
        return this.printReceiptJob('', { jobType: 'test' });
    },

    sendToPrinter: async function(options = {}) {
        const { nomorStruk, htmlContent, onSuccess = null, onError = null, allowBrowserFallback = false } = options;
        if (nomorStruk) {
            const res = await this.printReceiptJob(nomorStruk, options);
            if (res.success) {
                if (onSuccess) onSuccess(res);
                return true;
            }
            if (allowBrowserFallback && htmlContent) {
                const printed = this.printViaBrowser(htmlContent);
                if (printed && onSuccess) onSuccess({ success: true, mode: 'browser_manual' });
                return printed;
            }
            if (onError) onError(res.error || 'Gagal mencetak');
            return false;
        }
        if (allowBrowserFallback && htmlContent) {
            return this.printViaBrowser(htmlContent);
        }
        if (onError) onError('Nomor struk diperlukan untuk silent print.');
        return false;
    }
};

window.PrintServiceClient = PrintServiceClient;
