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
    pollJobCompletion: async function(jobUid, timeoutMs = 18000) {
        const baseUrl = this.getBaseUrl();
        const deadline = Date.now() + Math.max(4000, timeoutMs || 18000);
        while (Date.now() < deadline) {
            await new Promise(resolve => setTimeout(resolve, 900));
            try {
                const r = await fetch(baseUrl + '/api/print-jobs.php?action=job_status&job_uid=' + encodeURIComponent(jobUid), { cache: 'no-store' });
                if (!r.ok) continue;
                const d = await r.json();
                const st = (d && d.job) ? d.job : null;
                if (!st) continue;
                if (st.status === 'success') {
                    return {
                        success: true,
                        status: 'success',
                        mode: st.target_mode || 'android_bluetooth',
                        job_uid: jobUid,
                        printer_name: st.printer_name || '',
                        message: 'Berhasil dicetak' + (st.printer_name ? (' via ' + st.printer_name) : '.')
                    };
                }
                if (st.status === 'failed') {
                    return {
                        success: false,
                        status: 'failed',
                        mode: st.target_mode || 'android_bluetooth',
                        job_uid: jobUid,
                        error: st.error_message || 'Printer gagal mencetak dokumen.'
                    };
                }
                if (st.status === 'uncertain') {
                    return {
                        success: false,
                        status: 'uncertain',
                        uncertain: true,
                        mode: st.target_mode || 'android_bluetooth',
                        job_uid: jobUid,
                        error: st.uncertain_reason || 'Status cetak sebelumnya belum pasti (terputus saat kirim). Periksa hasil fisik sebelum cetak ulang.'
                    };
                }
            } catch (e) {
                // Retry silently while within deadline
            }
        }
        return {
            success: false,
            status: 'queued',
            pending: true,
            mode: 'android_bluetooth',
            job_uid: jobUid,
            error: 'Waktu tunggu cetak habis: HP Android belum mengonfirmasi hasil cetak.'
        };
    },

    getLiveStatus: async function() {
        const baseUrl = this.getBaseUrl();
        try {
            const r = await fetch(baseUrl + '/api/print-jobs.php?action=status', { cache: 'no-store' });
            if (!r.ok) return null;
            return await r.json();
        } catch (e) {
            return null;
        }
    },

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
                    doc_ref: options.docRef || nomorStruk || '',
                    doc_data: options.docData || undefined,
                    job_type: jobType,
                    client_device: clientDevice,
                    target_mode: options.targetMode || undefined,
                    device_uid: deviceUid || undefined,
                    terminal_key: terminalKey || undefined,
                    printer_name: options.printerName || undefined,
                    paper_width: options.paperWidth || undefined,
                    copies: options.copies || undefined,
                    confirm_reprint_uncertain: options.confirmReprintUncertain ? 1 : undefined
                })
            });

            const rawText = await resp.text();
            let data = null;
            try {
                data = rawText ? JSON.parse(rawText) : null;
            } catch (parseErr) {
                return {
                    success: false,
                    status: 'failed',
                    error: 'Respon server print tidak valid (HTTP ' + resp.status + ').'
                };
            }
            if (!data) {
                return {
                    success: false,
                    status: 'failed',
                    error: 'Server print mengembalikan respon kosong (HTTP ' + resp.status + ').'
                };
            }

            // Skenario Windows QZ Tray (Chrome / Firefox Windows -> QZ Tray -> Bluetooth / USB / LAN / Driver Windows)
            if (data && data.dispatch_to_qz_tray && window.WindowsQZAgent) {
                const qzAgent = window.WindowsQZAgent;
                const prefs = qzAgent.getPreferences();
                const useDriverHtml = (prefs.print_method === 'windows_driver' && options.htmlContent);
                let qzRes;
                try {
                    const targetPrinter = await qzAgent.resolvePrinterForJob(jobType, data.printer_name || options.printerName || '');
                    qzRes = useDriverHtml
                        ? await qzAgent.printHtmlDriver(targetPrinter, options.htmlContent, { paperWidth: data.paper_width, copies: data.copies })
                        : await qzAgent.printEscPosBase64(targetPrinter, data.escpos_base64, { copies: data.copies });
                } catch (qzErr) {
                    qzRes = { success: false, error: (qzErr && qzErr.message) ? qzErr.message : 'Gagal mencetak melalui QZ Tray.' };
                }

                await fetch(baseUrl + '/api/print-jobs.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'mark_client_result',
                        job_uid: data.job_uid,
                        success: !!qzRes.success,
                        uncertain: !!qzRes.uncertain,
                        printer_name: qzRes.printer_name || '',
                        error: qzRes.error || ''
                    })
                }).catch(() => {});

                if (qzRes.success) {
                    return {
                        success: true,
                        status: 'success',
                        mode: 'windows_qz',
                        job_uid: data.job_uid,
                        printer_name: qzRes.printer_name || '',
                        message: qzRes.message || 'Berhasil dicetak via QZ Tray.'
                    };
                }
                return {
                    success: false,
                    status: qzRes.uncertain ? 'uncertain' : 'failed',
                    uncertain: !!qzRes.uncertain,
                    mode: 'windows_qz',
                    job_uid: data.job_uid,
                    error: qzRes.error || 'Gagal mencetak melalui QZ Tray.'
                };
            }

            // Skenario Android Universal Bluetooth Printer (HTTPS queue -> companion app -> Bluetooth ESC/POS)
            if (data && data.queued_for_device && data.job_uid) {
                if (options.waitForCompletion !== false) {
                    if (btHelper && typeof btHelper.waitForJobCompletion === 'function') {
                        return await btHelper.waitForJobCompletion(data.job_uid, { timeoutMs: options.timeoutMs || 18000 });
                    }
                    return await this.pollJobCompletion(data.job_uid, options.timeoutMs || 18000);
                }
                return {
                    success: false,
                    status: 'queued',
                    pending: true,
                    mode: 'android_bluetooth',
                    job_uid: data.job_uid,
                    error: 'Job masuk antrean cetak dan menunggu konfirmasi.'
                };
            }

            // Skenario A: Android Print Bridge lokal di perangkat Android
            // Retry via Windows QZ Tray
            if (data && data.dispatch_to_qz_tray && window.WindowsQZAgent) {
                const qzAgent = window.WindowsQZAgent;
                let qzRes;
                try {
                    const targetPrinter = await qzAgent.resolvePrinterForJob('reprint', data.printer_name || '');
                    qzRes = await qzAgent.printEscPosBase64(targetPrinter, data.escpos_base64, { copies: data.copies });
                } catch (qzErr) {
                    qzRes = { success: false, error: (qzErr && qzErr.message) ? qzErr.message : 'Gagal retry via QZ Tray.' };
                }
                await fetch(baseUrl + '/api/print-jobs.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'mark_client_result',
                        job_uid: data.job_uid,
                        success: !!qzRes.success,
                        uncertain: !!qzRes.uncertain,
                        printer_name: qzRes.printer_name || '',
                        error: qzRes.error || ''
                    })
                }).catch(() => {});
                return qzRes;
            }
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
                uncertain: !!(data && data.uncertain),
                target_mode: data ? data.target_mode : null,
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
            const rawText = await resp.text();
            let data = null;
            try {
                data = rawText ? JSON.parse(rawText) : null;
            } catch (parseErr) {
                return {
                    success: false,
                    status: 'failed',
                    error: 'Respon server print tidak valid (HTTP ' + resp.status + ').'
                };
            }
            if (!data) {
                return {
                    success: false,
                    status: 'failed',
                    error: 'Server print mengembalikan respon kosong (HTTP ' + resp.status + ').'
                };
            }
            if (data && data.queued_for_device && data.job_uid && btHelper && typeof btHelper.waitForJobCompletion === 'function') {
                return await btHelper.waitForJobCompletion(data.job_uid);
            }
            // Retry via Windows QZ Tray
            if (data && data.dispatch_to_qz_tray && window.WindowsQZAgent) {
                const qzAgent = window.WindowsQZAgent;
                let qzRes;
                try {
                    const targetPrinter = await qzAgent.resolvePrinterForJob('reprint', data.printer_name || '');
                    qzRes = await qzAgent.printEscPosBase64(targetPrinter, data.escpos_base64, { copies: data.copies });
                } catch (qzErr) {
                    qzRes = { success: false, error: (qzErr && qzErr.message) ? qzErr.message : 'Gagal retry via QZ Tray.' };
                }
                await fetch(baseUrl + '/api/print-jobs.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'mark_client_result',
                        job_uid: data.job_uid,
                        success: !!qzRes.success,
                        uncertain: !!qzRes.uncertain,
                        printer_name: qzRes.printer_name || '',
                        error: qzRes.error || ''
                    })
                }).catch(() => {});
                return qzRes;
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

    printDocument: async function(options = {}) {
        const docType = options.docType || options.jobType || 'receipt';
        const docRef = options.docRef || options.nomorStruk || '';
        const docData = options.docData || null;
        const lockKey = options.lockKey || (docType + ':' + (docRef || 'default'));
        const triggerBtn = options.triggerButton || null;
        const confirmUncertain = options.confirmUncertain !== false;
        const allowBrowserFallback = !!options.allowBrowserFallback;
        const onSuccess = typeof options.onSuccess === 'function' ? options.onSuccess : null;
        const onError = typeof options.onError === 'function' ? options.onError : null;

        this._inFlightLocks = this._inFlightLocks || new Set();
        if (this._inFlightLocks.has(lockKey)) {
            const busyMsg = 'Permintaan cetak masih diproses. Harap tunggu hingga selesai.';
            return { success: false, duplicate_blocked: true, error: busyMsg };
        }
        this._inFlightLocks.add(lockKey);

        let origBtnHtml = null;
        let origBtnDisabled = false;
        if (triggerBtn) {
            origBtnDisabled = !!triggerBtn.disabled;
            origBtnHtml = triggerBtn.innerHTML;
            triggerBtn.disabled = true;
            triggerBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mencetak...';
        }

        try {
            const clientDevice = this.detectClientDevice();
            let liveStatus = null;
            if (options.preflight !== false) {
                liveStatus = await this.getLiveStatus();
            }

            // On pure desktop with browser print mode or zero thermal target configured, use HTML/browser print cleanly when allowed
            const hasHardwarePrinter = liveStatus ? (
                (clientDevice === 'android' && (liveStatus.android_print_strategy === 'android_bluetooth' || liveStatus.android_print_strategy === 'server_bridge')) ||
                (liveStatus.target_mode === 'android_bluetooth') ||
                (!!liveStatus.android_bluetooth_device) ||
                (!!liveStatus.lan_printer_ip) ||
                (!!liveStatus.printer_name && liveStatus.printer_installed !== false)
            ) : true;

            if (liveStatus && (liveStatus.print_mode === 'browser' || (!hasHardwarePrinter && allowBrowserFallback && !options.targetMode))) {
                if (options.htmlContent) {
                    const printed = this.printViaBrowser(options.htmlContent);
                    const resBrowser = printed
                        ? { success: true, mode: 'browser_print', message: 'Dialog cetak browser dibuka.' }
                        : { success: false, mode: 'browser_print', error: 'Popup cetak browser diblokir.' };
                    if (resBrowser.success && onSuccess) onSuccess(resBrowser);
                    if (!resBrowser.success && onError) onError(resBrowser.error, resBrowser);
                    return resBrowser;
                }
                if (options.browserPrintFn && typeof options.browserPrintFn === 'function') {
                    options.browserPrintFn();
                    const resFn = { success: true, mode: 'browser_print', message: 'Dialog cetak browser dibuka.' };
                    if (onSuccess) onSuccess(resFn);
                    return resFn;
                }
            }

            // Explicit Android Bluetooth readiness check before sending job
            if (liveStatus && (liveStatus.android_print_strategy === 'android_bluetooth' || options.targetMode === 'android_bluetooth')) {
                const dev = liveStatus.android_bluetooth_device;
                if (!dev) {
                    const msg = liveStatus.android_bluetooth_error || 'Printer Bluetooth Android belum terhubung. Buka Pengaturan -> Printer Android untuk pairing terlebih dahulu.';
                    if (onError) onError(msg, { success: false, status: 'failed', error: msg });
                    return { success: false, status: 'failed', error: msg };
                }
                if (!dev.is_online) {
                    const msg = 'Aplikasi Android Bluetooth Printer (' + (dev.device_name || dev.device_uid) + ') sedang offline. Pastikan aplikasi printer aktif di HP.';
                    if (onError) onError(msg, { success: false, status: 'failed', error: msg });
                    return { success: false, status: 'failed', error: msg };
                }
                if (dev.connection_status !== 'connected') {
                    const msg = 'Printer Bluetooth pada ' + (dev.device_name || dev.device_uid) + ' belum tersambung (' + dev.connection_status + '). Hubungkan printer terlebih dahulu.';
                    if (onError) onError(msg, { success: false, status: 'failed', error: msg });
                    return { success: false, status: 'failed', error: msg };
                }
            }

            // Pada Windows desktop dengan mode otomatis + QZ Tray diaktifkan, gunakan jalur QZ Tray lokal
            const qzAgent = window.WindowsQZAgent || null;
            const useWindowsQz = !!(
                clientDevice === 'desktop' &&
                qzAgent &&
                qzAgent.isWindowsDesktop() &&
                qzAgent.isEnabled() &&
                (!options.targetMode || options.targetMode === 'windows_qz') &&
                (!liveStatus || (liveStatus.print_mode !== 'browser' && liveStatus.android_print_strategy === 'server_bridge'))
            );

            let effectiveTargetMode = options.targetMode;
            let effectivePrinterName = options.printerName;
            let effectivePaperWidth = options.paperWidth;
            if (useWindowsQz) {
                try {
                    await qzAgent.ensureConnected({ timeoutMs: 3500 });
                    effectiveTargetMode = 'windows_qz';
                    effectivePrinterName = await qzAgent.resolvePrinterForJob(docType, options.printerName);
                    if (!effectivePaperWidth) {
                        effectivePaperWidth = qzAgent.getPreferences().paper_width || undefined;
                    }
                } catch (qzConnErr) {
                    const msg = (qzConnErr && qzConnErr.message)
                        ? qzConnErr.message
                        : 'QZ Tray tidak aktif di Windows. Jalankan QZ Tray dari Start Menu atau System Tray untuk cetak otomatis.';
                    if (onError) onError(msg, { success: false, status: 'failed', mode: 'windows_qz', error: msg });
                    return { success: false, status: 'failed', mode: 'windows_qz', error: msg };
                }
            }

            let res = await this.printReceiptJob(docRef, {
                jobType: docType,
                docRef: docRef,
                docData: docData,
                htmlContent: options.htmlContent,
                targetMode: effectiveTargetMode,
                deviceUid: options.deviceUid,
                printerName: effectivePrinterName,
                paperWidth: effectivePaperWidth,
                copies: options.copies,
                timeoutMs: options.timeoutMs || 20000,
                confirmReprintUncertain: !!options.confirmReprintUncertain
            });

            if (!res.success && res.uncertain && confirmUncertain) {
                const proceed = window.confirm(
                    (res.error || 'Hasil cetak sebelumnya belum pasti (koneksi terputus saat mencetak).') +
                    '\n\nPeriksa kertas struk fisik terlebih dahulu. Yakin ingin Cetak Ulang Manual?'
                );
                if (proceed) {
                    if (res.job_uid) {
                        res = await this.retryJob(res.job_uid, { confirmReprintUncertain: true, timeoutMs: options.timeoutMs || 20000 });
                    } else {
                        res = await this.printReceiptJob(docRef, {
                            jobType: docType,
                            docRef: docRef,
                            docData: docData,
                            targetMode: options.targetMode,
                            deviceUid: options.deviceUid,
                            printerName: options.printerName,
                            paperWidth: options.paperWidth,
                            copies: options.copies,
                            timeoutMs: options.timeoutMs || 20000,
                            confirmReprintUncertain: true
                        });
                    }
                }
            }

            if (res && res.success) {
                if (onSuccess) onSuccess(res);
                return res;
            }

            const errMsg = (res && res.error) || 'Cetak gagal.';
            if (onError) onError(errMsg, res);
            return res;
        } finally {
            this._inFlightLocks.delete(lockKey);
            if (triggerBtn) {
                triggerBtn.disabled = origBtnDisabled;
                if (origBtnHtml !== null) triggerBtn.innerHTML = origBtnHtml;
            }
        }
    },

    sendToPrinter: async function(options = {}) {
        const nomorStruk = options.nomorStruk || options.docRef || '';
        const htmlContent = options.htmlContent || options.html_content || '';
        const printerName = options.printerName || options.printer_name || '';
        const jobType = options.jobType || options.docType || (nomorStruk ? 'receipt' : 'report');
        const allowBrowserFallback = options.allowBrowserFallback !== false;

        if (nomorStruk || options.docData) {
            const res = await this.printDocument({
                docType: jobType,
                docRef: nomorStruk,
                docData: options.docData || null,
                printerName: printerName,
                htmlContent: htmlContent,
                allowBrowserFallback: !!options.allowBrowserFallback,
                onSuccess: options.onSuccess || null,
                onError: options.onError || null
            });
            return res;
        }
        if (allowBrowserFallback && htmlContent) {
            const ok = this.printViaBrowser(htmlContent);
            const result = ok ? { success: true, mode: 'browser_manual' } : { success: false, error: 'Gagal membuka dialog cetak' };
            if (ok && options.onSuccess) options.onSuccess(result);
            if (!ok && options.onError) options.onError(result.error);
            return result;
        }
        if (options.onError) options.onError('Nomor dokumen diperlukan untuk silent print.');
        return { success: false, error: 'Nomor dokumen diperlukan untuk silent print.' };
    }
};

window.PrintServiceClient = PrintServiceClient;
