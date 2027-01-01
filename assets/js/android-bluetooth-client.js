/**
 * POS Universal Android Bluetooth Printer - Browser Integration Client
 * Terpisah dari print-service-client.js agar modular & tidak mengganggu Windows/LAN/Bridge.
 * Menangani:
 *  - Identitas terminal browser (localStorage) untuk isolasi multi-HP kasir
 *  - Pembuatan sesi pairing (Kode sekali pakai + QR SVG offline)
 *  - Polling status cetak job (queued -> processing -> success / failed / uncertain)
 *  - Manajemen panel Android Bluetooth Printer di Pengaturan
 */
(function(global) {
    'use strict';

    function getTenantStoreScopeKey() {
        const tid = (typeof global.POS_CURRENT_TENANT_ID !== 'undefined' && Number(global.POS_CURRENT_TENANT_ID) > 0)
            ? String(Number(global.POS_CURRENT_TENANT_ID))
            : '0';
        const sid = (typeof global.POS_CURRENT_STORE_ID !== 'undefined' && Number(global.POS_CURRENT_STORE_ID) > 0)
            ? String(Number(global.POS_CURRENT_STORE_ID))
            : '0';
        return 't_' + tid + '_s_' + sid;
    }

    function getCsrfToken() {
        if (global.CSRF_TOKEN) return String(global.CSRF_TOKEN);
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? String(meta.getAttribute('content') || '') : '';
    }

    function getTerminalStorageKey() {
        return 'pos_android_terminal_key_v2_' + getTenantStoreScopeKey();
    }

    function getDeviceStorageKey() {
        return 'pos_android_bt_device_uid_v2_' + getTenantStoreScopeKey();
    }

    function getBaseUrl() {
        if (global.PrintServiceClient && typeof global.PrintServiceClient.getBaseUrl === 'function') {
            return global.PrintServiceClient.getBaseUrl();
        }
        if (global.POS_BASE_URL) {
            return String(global.POS_BASE_URL).replace(/\/$/, '');
        }
        const path = global.location.pathname || '';
        const m = path.match(/^(.*)\/(modules|app|api)\//);
        if (m && m[1]) {
            return global.location.origin + m[1];
        }
        return global.location.origin;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getTerminalKey() {
        try {
            const storageKey = getTerminalStorageKey();
            let key = global.localStorage.getItem(storageKey);
            if (!key) {
                const rand = (global.crypto && global.crypto.getRandomValues)
                    ? Array.from(global.crypto.getRandomValues(new Uint8Array(8))).map(b => b.toString(16).padStart(2, '0')).join('')
                    : (Date.now().toString(16) + Math.random().toString(16).slice(2, 10));
                key = 'term_' + rand;
                global.localStorage.setItem(storageKey, key);
            }
            return key;
        } catch (e) {
            return 'term_session';
        }
    }

    function getSelectedDeviceUid() {
        try {
            return global.localStorage.getItem(getDeviceStorageKey()) || '';
        } catch (e) {
            return '';
        }
    }

    function setSelectedDeviceUid(deviceUid) {
        try {
            const storageKey = getDeviceStorageKey();
            if (deviceUid) {
                global.localStorage.setItem(storageKey, String(deviceUid));
            } else {
                global.localStorage.removeItem(storageKey);
            }
        } catch (e) {}
    }

    function detectAndroidBrowser() {
        const ua = (navigator.userAgent || '').toLowerCase();
        if (ua.indexOf('android') === -1) return 'desktop';
        if (ua.indexOf('firefox') !== -1) return 'android_firefox';
        if (ua.indexOf('chrome') !== -1) return 'android_chrome';
        return 'android_other';
    }

    /**
     * Poll /api/print-jobs.php?action=job_status until Android companion confirms
     * success / failed / uncertain, or until timeoutMs elapses without blocking transaction.
     */
    async function waitForJobCompletion(jobUid, options = {}) {
        const baseUrl = getBaseUrl();
        const timeoutMs = Math.max(4000, Number(options.timeoutMs || 18000));
        const intervalMs = Math.max(400, Number(options.intervalMs || 700));
        const started = Date.now();

        while (Date.now() - started < timeoutMs) {
            await new Promise(r => setTimeout(r, intervalMs));
            try {
                const url = baseUrl + '/api/print-jobs.php?action=job_status&job_uid=' + encodeURIComponent(jobUid) + '&_t=' + Date.now();
                const resp = await fetch(url, { cache: 'no-store' });
                if (!resp.ok) continue;
                const st = await resp.json();
                if (!st || !st.success) continue;

                if (st.status === 'success') {
                    return {
                        success: true,
                        status: 'success',
                        mode: 'android_bluetooth',
                        job_uid: jobUid,
                        printer: st.printer_name || 'Android Bluetooth',
                        message: 'Struk berhasil dicetak di printer Bluetooth (' + (st.printer_name || 'Android') + ').'
                    };
                }
                if (st.status === 'failed') {
                    return {
                        success: false,
                        status: 'failed',
                        mode: 'android_bluetooth',
                        job_uid: jobUid,
                        error: st.error_message || 'Printer Bluetooth gagal mencetak. Pastikan printer menyala & terhubung.'
                    };
                }
                if (st.status === 'uncertain') {
                    return {
                        success: false,
                        status: 'uncertain',
                        uncertain: true,
                        mode: 'android_bluetooth',
                        job_uid: jobUid,
                        error: st.uncertain_reason || 'Koneksi Bluetooth terputus saat mencetak. Periksa kertas struk fisik sebelum Cetak Ulang Manual.'
                    };
                }
            } catch (e) {
                // Keep polling briefly on transient network hiccup
            }
        }

        return {
            success: false,
            status: 'queued',
            pending: true,
            mode: 'android_bluetooth',
            job_uid: jobUid,
            error: 'Waktu tunggu konfirmasi habis: HP Android belum menyelesaikan cetak. Periksa aplikasi printer & status Bluetooth sebelum mencetak ulang.'
        };
    }

    // =========================================================================
    // Minimal Offline ISO/IEC 18004 QR Code Generator (Byte mode, ECC Level L)
    // Used ONLY for displaying pairing JSON offline in POS Settings modal.
    // =========================================================================
    const QrSvg = (function() {
        const EXP = new Uint8Array(512);
        const LOG = new Uint8Array(256);
        (function initGf() {
            let x = 1;
            for (let i = 0; i < 255; i++) {
                EXP[i] = x;
                LOG[x] = i;
                x <<= 1;
                if (x & 0x100) x ^= 0x11d;
            }
            for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
        })();

        function gfMul(a, b) {
            return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]];
        }

        function rsGenPoly(ecLen) {
            let poly = [1];
            for (let i = 0; i < ecLen; i++) {
                const next = new Array(poly.length + 1).fill(0);
                const root = EXP[i];
                for (let j = 0; j < poly.length; j++) {
                    next[j] ^= poly[j];
                    next[j + 1] ^= gfMul(poly[j], root);
                }
                poly = next;
            }
            return poly;
        }

        function rsEncode(data, ecLen) {
            const gen = rsGenPoly(ecLen);
            const buf = data.concat(new Array(ecLen).fill(0));
            for (let i = 0; i < data.length; i++) {
                const coef = buf[i];
                if (coef !== 0) {
                    for (let j = 0; j < gen.length; j++) {
                        buf[i + j] ^= gfMul(gen[j], coef);
                    }
                }
            }
            return buf.slice(data.length);
        }

        // Version table for ECC-L (1..10): [totalCodewords, ecPerBlock, blocksG1, dataG1, blocksG2, dataG2, alignPos[]]
        const VERSIONS = [
            null,
            [26, 7, 1, 19, 0, 0, []],
            [44, 10, 1, 34, 0, 0, [6, 18]],
            [70, 15, 1, 55, 0, 0, [6, 22]],
            [100, 20, 1, 80, 0, 0, [6, 26]],
            [134, 26, 1, 108, 0, 0, [6, 30]],
            [172, 18, 2, 68, 0, 0, [6, 34]],
            [196, 20, 2, 78, 0, 0, [6, 22, 38]],
            [242, 24, 2, 97, 0, 0, [6, 24, 42]],
            [292, 30, 2, 116, 0, 0, [6, 26, 46]],
            [346, 18, 2, 68, 2, 69, [6, 28, 50]]
        ];

        function pickVersion(byteLen) {
            for (let v = 1; v < VERSIONS.length; v++) {
                const info = VERSIONS[v];
                const totalData = info[2] * info[3] + info[4] * info[5];
                const headerBits = 4 + (v <= 9 ? 8 : 16);
                if (headerBits + byteLen * 8 <= totalData * 8) return v;
            }
            return -1;
        }

        function encode(text) {
            const bytes = Array.from(new TextEncoder().encode(String(text || '')));
            const ver = pickVersion(bytes.length);
            if (ver < 0) return null;
            const info = VERSIONS[ver];
            const totalData = info[2] * info[3] + info[4] * info[5];

            const bits = [];
            function pushBits(val, len) {
                for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1);
            }
            pushBits(0b0100, 4); // Byte mode
            pushBits(bytes.length, ver <= 9 ? 8 : 16);
            bytes.forEach(b => pushBits(b, 8));
            const maxBits = totalData * 8;
            for (let i = 0; i < 4 && bits.length < maxBits; i++) bits.push(0);
            while (bits.length % 8 !== 0) bits.push(0);
            let padByte = 0xec;
            while (bits.length < maxBits) {
                pushBits(padByte, 8);
                padByte = (padByte === 0xec) ? 0x11 : 0xec;
            }

            const dataCw = [];
            for (let i = 0; i < bits.length; i += 8) {
                let v = 0;
                for (let b = 0; b < 8; b++) v = (v << 1) | bits[i + b];
                dataCw.push(v);
            }

            const dataBlocks = [];
            const ecBlocks = [];
            let offset = 0;
            for (let g = 0; g < info[2]; g++) {
                const blk = dataCw.slice(offset, offset + info[3]);
                offset += info[3];
                dataBlocks.push(blk);
                ecBlocks.push(rsEncode(blk, info[1]));
            }
            for (let g = 0; g < info[4]; g++) {
                const blk = dataCw.slice(offset, offset + info[5]);
                offset += info[5];
                dataBlocks.push(blk);
                ecBlocks.push(rsEncode(blk, info[1]));
            }

            const interleaved = [];
            const maxDataLen = Math.max(info[3], info[5]);
            for (let i = 0; i < maxDataLen; i++) {
                dataBlocks.forEach(b => { if (i < b.length) interleaved.push(b[i]); });
            }
            for (let i = 0; i < info[1]; i++) {
                ecBlocks.forEach(b => { if (i < b.length) interleaved.push(b[i]); });
            }

            const size = ver * 4 + 17;
            const mat = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
            const fnMask = Array.from({ length: size }, () => new Uint8Array(size));

            function setFn(r, c, val) {
                if (r >= 0 && r < size && c >= 0 && c < size) {
                    mat[r][c] = val ? 1 : 0;
                    fnMask[r][c] = 1;
                }
            }

            function drawFinder(top, left) {
                for (let dr = -1; dr <= 7; dr++) {
                    for (let dc = -1; dc <= 7; dc++) {
                        const r = top + dr, c = left + dc;
                        if (r < 0 || r >= size || c < 0 || c >= size) continue;
                        const on = (dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6) &&
                            (dr === 0 || dr === 6 || dc === 0 || dc === 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
                        setFn(r, c, on);
                    }
                }
            }

            function drawAlign(cr, cc) {
                for (let dr = -2; dr <= 2; dr++) {
                    for (let dc = -2; dc <= 2; dc++) {
                        const on = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                        setFn(cr + dr, cc + dc, on);
                    }
                }
            }

            drawFinder(0, 0);
            drawFinder(0, size - 7);
            drawFinder(size - 7, 0);
            for (let i = 8; i < size - 8; i++) {
                setFn(6, i, i % 2 === 0);
                setFn(i, 6, i % 2 === 0);
            }
            setFn(size - 8, 8, true);

            const align = info[6];
            for (let i = 0; i < align.length; i++) {
                for (let j = 0; j < align.length; j++) {
                    const r = align[i], c = align[j];
                    if (fnMask[r][c]) continue;
                    drawAlign(r, c);
                }
            }

            // Reserve format info cells
            for (let i = 0; i <= 8; i++) {
                if (i !== 6) {
                    fnMask[8][i] = 1;
                    fnMask[i][8] = 1;
                }
            }
            for (let i = 0; i < 8; i++) {
                fnMask[8][size - 1 - i] = 1;
                if (i < 7) fnMask[size - 1 - i][8] = 1;
            }

            // Place data bits (mask 0: (r+c)%2 === 0)
            const msgBits = [];
            interleaved.forEach(cw => {
                for (let b = 7; b >= 0; b--) msgBits.push((cw >>> b) & 1);
            });

            let bitIdx = 0;
            let up = true;
            for (let col = size - 1; col >= 1; col -= 2) {
                if (col === 6) col--;
                for (let i = 0; i < size; i++) {
                    const r = up ? (size - 1 - i) : i;
                    for (let dc = 0; dc < 2; dc++) {
                        const c = col - dc;
                        if (fnMask[r][c]) continue;
                        const rawBit = bitIdx < msgBits.length ? msgBits[bitIdx++] : 0;
                        const masked = rawBit ^ (((r + c) % 2 === 0) ? 1 : 0);
                        mat[r][c] = masked;
                    }
                }
                up = !up;
            }

            // Write format info for ECC-L (01) + Mask 0 (000) => 5-bit data 01000 => BCH + XOR 0x5412 => 0x77C4 (111011111000100)
            const fmtBits = 0b111011111000100;
            for (let i = 0; i < 15; i++) {
                const b = (fmtBits >>> i) & 1;
                if (i < 6) mat[8][i] = b;
                else if (i < 8) mat[8][i + 1] = b;
                else mat[8][size - 15 + i] = b;

                if (i < 8) mat[size - 1 - i][8] = b;
                else if (i < 9) mat[15 - i][8] = b;
                else mat[14 - i][8] = b;
            }
            mat[size - 8][8] = 1;

            return mat;
        }

        function toSvg(text, px) {
            const mat = encode(text);
            if (!mat) {
                return '<div class="text-muted small p-3 border rounded">QR terlalu panjang, gunakan kode pairing manual.</div>';
            }
            const n = mat.length;
            const quiet = 3;
            const total = n + quiet * 2;
            let paths = '';
            for (let r = 0; r < n; r++) {
                for (let c = 0; c < n; c++) {
                    if (mat[r][c] === 1) {
                        paths += 'M' + (c + quiet) + ',' + (r + quiet) + 'h1v1h-1z';
                    }
                }
            }
            const sz = px || 210;
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' ' + total + '" width="' + sz + '" height="' + sz + '" shape-rendering="crispEdges" style="background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;">' +
                '<rect width="' + total + '" height="' + total + '" fill="#ffffff"/>' +
                '<path d="' + paths + '" fill="#0f172a"/>' +
                '</svg>';
        }

        return { toSvg: toSvg };
    })();

    // =========================================================================
    // POS Settings UI Controller for Android Bluetooth Printer Card
    // =========================================================================
    let activePairingPollTimer = null;
    let activeCountdownTimer = null;

    function stopPairingTimers() {
        if (activePairingPollTimer) {
            clearInterval(activePairingPollTimer);
            activePairingPollTimer = null;
        }
        if (activeCountdownTimer) {
            clearInterval(activeCountdownTimer);
            activeCountdownTimer = null;
        }
    }

    function mapConnBadge(device) {
        if (!device) {
            return '<span class="badge bg-secondary">Belum Terhubung</span>';
        }
        if (!device.is_online) {
            return '<span class="badge bg-warning text-dark">Aplikasi Android Offline</span>';
        }
        const st = device.connection_status || 'disconnected';
        if (st === 'connected') return '<span class="badge bg-success"><i class="fas fa-bluetooth-b me-1"></i>Printer Terhubung</span>';
        if (st === 'connecting') return '<span class="badge bg-info text-dark">Menghubungkan...</span>';
        if (st === 'error') return '<span class="badge bg-danger">Error Printer</span>';
        return '<span class="badge bg-secondary">Printer Terputus</span>';
    }

    function renderSettingsDevicePanel(data) {
        const selectEl = document.getElementById('androidBtDeviceSelect');
        const infoEl = document.getElementById('androidBtDeviceInfoPanel');
        const btnTestConn = document.getElementById('btnAndroidBtTestConn');
        const btnTestPrint = document.getElementById('btnAndroidBtTestPrint');
        const btnDisconnect = document.getElementById('btnAndroidBtDisconnect');

        if (!infoEl) return;

        const devices = (data && Array.isArray(data.devices)) ? data.devices : [];
        const activeDev = data ? data.active_device : null;

        if (activeDev && activeDev.device_uid) {
            setSelectedDeviceUid(activeDev.device_uid);
        }

        if (selectEl) {
            if (!devices.length) {
                selectEl.innerHTML = '<option value="">-- Belum ada HP Android yang dipasangkan --</option>';
            } else {
                const curUid = activeDev ? activeDev.device_uid : getSelectedDeviceUid();
                selectEl.innerHTML = devices.map(d => {
                    const label = (d.device_name || d.device_uid) +
                        (d.printer_name ? (' -> ' + d.printer_name) : ' (Printer belum dipilih)') +
                        (d.is_online ? ' [Online]' : ' [Offline]');
                    return '<option value="' + escapeHtml(d.device_uid) + '"' + (d.device_uid === curUid ? ' selected' : '') + '>' + escapeHtml(label) + '</option>';
                }).join('');
            }
        }

        const hasActive = !!activeDev;
        if (btnTestConn) btnTestConn.disabled = !hasActive;
        if (btnTestPrint) btnTestPrint.disabled = !hasActive;
        if (btnDisconnect) btnDisconnect.disabled = !hasActive;

        if (!activeDev) {
            infoEl.innerHTML = '<div class="alert alert-warning border mb-0 py-2 px-3 small">' +
                '<i class="fas fa-bluetooth-b text-primary me-1"></i> ' +
                'HP ini belum terhubung dengan POS toko ini. Silakan tambahkan koneksi POS melalui aplikasi pendamping.' +
                (data && data.resolve_error ? '<div class="text-muted mt-1" style="font-size:11px;">' + escapeHtml(data.resolve_error) + '</div>' : '') +
                '</div>';
            return;
        }

        const appStatusBadge = activeDev.is_online
            ? '<span class="badge bg-success">Online' + (activeDev.app_version ? ' (v' + escapeHtml(activeDev.app_version) + ')' : '') + '</span>'
            : '<span class="badge bg-secondary">Offline / Menunggu Layanan HP</span>';
        const pairingBadge = activeDev.pairing_status === 'paired'
            ? '<span class="badge bg-primary">Terpasang ke Toko Aktif</span>'
            : '<span class="badge bg-warning text-dark">' + escapeHtml(activeDev.pairing_status) + '</span>';
        const protoLabel = activeDev.printer_protocol === 'ble' ? 'BLE GATT' : 'Classic SPP (RFCOMM)';
        const storeLabel = (global.POS_CURRENT_STORE_NAME || '').trim() || ('Toko #' + (global.POS_CURRENT_STORE_ID || '-'));

        infoEl.innerHTML = '<div class="row g-2 small">' +
            '<div class="col-md-6"><div class="p-2 rounded border bg-white h-100">' +
                '<div class="fw-bold text-dark mb-1"><i class="fas fa-server text-primary me-1"></i> Status Server POS</div>' +
                '<div class="d-flex flex-wrap gap-1 align-items-center mb-1">' + pairingBadge + ' ' + appStatusBadge + '</div>' +
                '<div class="text-muted" style="font-size:11px;">Perangkat HP: <strong>' + escapeHtml(activeDev.device_name || '-') + '</strong>' + (activeDev.device_model ? ' (' + escapeHtml(activeDev.device_model) + ')' : '') + '</div>' +
                '<div class="text-muted" style="font-size:11px;">Toko Terikat: <strong>' + escapeHtml(storeLabel) + '</strong> • Aktif terakhir: ' + escapeHtml(activeDev.last_seen_at || '-') + '</div>' +
            '</div></div>' +
            '<div class="col-md-6"><div class="p-2 rounded border bg-white h-100">' +
                '<div class="fw-bold text-dark mb-1"><i class="fab fa-bluetooth-b text-info me-1"></i> Status Bluetooth Printer Lokal (di HP)</div>' +
                '<div class="fw-semibold text-dark">' + escapeHtml(activeDev.printer_name || 'Printer lokal belum dipilih di aplikasi HP') + '</div>' +
                '<div class="mt-1 d-flex flex-wrap gap-1 align-items-center">' +
                    mapConnBadge(activeDev) +
                    '<span class="badge bg-light text-dark border">' + escapeHtml(activeDev.paper_width || 58) + ' mm</span>' +
                    '<span class="badge bg-light text-dark border">' + escapeHtml(protoLabel) + '</span>' +
                '</div>' +
                (activeDev.last_error ? '<div class="text-danger mt-1" style="font-size:11px;"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(activeDev.last_error) + '</div>' : '') +
            '</div></div>' +
        '</div>';
    }

    async function refreshDevices() {
        const baseUrl = getBaseUrl();
        try {
            const url = baseUrl + '/api/android-printer.php?action=list_devices&terminal_key=' +
                encodeURIComponent(getTerminalKey()) + '&device_uid=' + encodeURIComponent(getSelectedDeviceUid()) + '&_t=' + Date.now();
            const r = await fetch(url, { cache: 'no-store' });
            const data = await r.json();
            if (data && data.success) {
                renderSettingsDevicePanel(data);
            }
            return data;
        } catch (e) {
            return { success: false, error: e.message };
        }
    }

    async function bindDeviceToCurrentTerminal(deviceUid) {
        if (!deviceUid) return;
        setSelectedDeviceUid(deviceUid);
        const baseUrl = getBaseUrl();
        try {
            await fetch(baseUrl + '/api/android-printer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': getCsrfToken()
                },
                body: JSON.stringify({
                    action: 'bind_terminal',
                    device_uid: deviceUid,
                    terminal_key: getTerminalKey()
                })
            });
        } catch (e) {}
        await refreshDevices();
    }

    async function startPairingFlow() {
        stopPairingTimers();
        const modalEl = document.getElementById('androidBtPairingModal');
        const qrBox = document.getElementById('androidBtPairingQrBox');
        const codeEl = document.getElementById('androidBtPairingCodeText');
        const urlEl = document.getElementById('androidBtPairingServerUrl');
        const statusEl = document.getElementById('androidBtPairingStatusText');
        const timerEl = document.getElementById('androidBtPairingCountdown');

        if (qrBox) qrBox.innerHTML = '<div class="py-4 text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Membuat kode pairing...</div>';
        if (codeEl) codeEl.textContent = '--------';
        if (statusEl) {
            statusEl.className = 'alert alert-info py-2 px-3 small mb-0';
            statusEl.textContent = 'Buka aplikasi POS Universal Bluetooth Printer di HP Android lalu scan QR atau ketik kode di atas.';
        }

        if (modalEl && global.bootstrap && global.bootstrap.Modal) {
            global.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            modalEl.addEventListener('hidden.bs.modal', stopPairingTimers, { once: true });
        }

        const paperQuick = document.getElementById('paper_width_quick');
        const paperWidth = paperQuick ? parseInt(paperQuick.value || '58', 10) : 58;

        try {
            const resp = await fetch(getBaseUrl() + '/api/android-printer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': getCsrfToken()
                },
                body: JSON.stringify({
                    action: 'create_pairing',
                    terminal_key: getTerminalKey(),
                    paper_width: paperWidth
                })
            });
            const data = await resp.json();
            if (!data || !data.success) {
                if (statusEl) {
                    statusEl.className = 'alert alert-danger py-2 px-3 small mb-0';
                    statusEl.textContent = (data && data.error) || 'Gagal membuat sesi pairing.';
                }
                return;
            }

            if (codeEl) codeEl.textContent = data.pairing_code || '-';
            if (urlEl) urlEl.value = data.server_url || getBaseUrl();
            if (qrBox) qrBox.innerHTML = QrSvg.toSvg(data.qr_payload, 210);

            let remaining = Number(data.expires_in_seconds || 600);
            if (timerEl) timerEl.textContent = Math.floor(remaining / 60) + ':' + String(remaining % 60).padStart(2, '0');
            activeCountdownTimer = setInterval(() => {
                remaining--;
                if (remaining <= 0) {
                    stopPairingTimers();
                    if (timerEl) timerEl.textContent = 'Kedaluwarsa';
                    if (statusEl) {
                        statusEl.className = 'alert alert-warning py-2 px-3 small mb-0';
                        statusEl.textContent = 'Kode pairing kedaluwarsa. Klik Buat Ulang Kode untuk kode baru.';
                    }
                    return;
                }
                if (timerEl) timerEl.textContent = Math.floor(remaining / 60) + ':' + String(remaining % 60).padStart(2, '0');
            }, 1000);

            activePairingPollTimer = setInterval(async () => {
                try {
                    const pr = await fetch(getBaseUrl() + '/api/android-printer.php?action=pairing_status&pairing_id=' + encodeURIComponent(data.pairing_id) + '&_t=' + Date.now(), { cache: 'no-store' });
                    const pData = await pr.json();
                    if (pData && pData.success && pData.pairing_status === 'paired' && pData.device) {
                        stopPairingTimers();
                        setSelectedDeviceUid(pData.device.device_uid);
                        if (statusEl) {
                            statusEl.className = 'alert alert-success py-2 px-3 small mb-0';
                            statusEl.innerHTML = '<i class="fas fa-check-circle me-1"></i> Pairing berhasil dengan HP <strong>' + escapeHtml(pData.device.device_name || 'Android') + '</strong>!';
                        }
                        await refreshDevices();
                        if (typeof global.checkLivePrinterStatus === 'function') {
                            global.checkLivePrinterStatus();
                        }
                    }
                } catch (e) {}
            }, 2000);
        } catch (err) {
            if (statusEl) {
                statusEl.className = 'alert alert-danger py-2 px-3 small mb-0';
                statusEl.textContent = 'Gagal terhubung ke server POS: ' + err.message;
            }
        }
    }

    async function testConnection() {
        const data = await refreshDevices();
        if (!data || !data.success || !data.active_device) {
            alert('Belum ada perangkat Android Bluetooth yang terhubung ke browser ini.');
            return false;
        }
        const d = data.active_device;
        if (!d.is_online) {
            alert('Aplikasi Android "' + (d.device_name || d.device_uid) + '" sedang Offline / layanan latar belakang belum aktif.\nAktifkan layanan cetak di HP Android terlebih dahulu.');
            return false;
        }
        if (d.connection_status !== 'connected') {
            alert('HP Android online, namun printer Bluetooth belum terhubung (' + d.connection_status + '). Hubungkan printer di aplikasi HP Android.');
            return false;
        }
        alert('Koneksi OK!\nHP: ' + d.device_name + '\nPrinter: ' + (d.printer_name || '-') + '\nKertas: ' + d.paper_width + 'mm (' + d.printer_protocol + ')');
        return true;
    }

    async function testPrint() {
        const uid = getSelectedDeviceUid();
        if (!uid) {
            alert('Pilih atau hubungkan perangkat Android terlebih dahulu.');
            return;
        }
        const btn = document.getElementById('btnAndroidBtTestPrint');
        if (btn) {
            if (btn.disabled) return;
            btn.disabled = true;
        }
        try {
            await refreshDevices();
            const d = cachedDevices.find(x => x.device_uid === uid);
            if (!d) {
                alert('Perangkat Android tidak ditemukan.');
                return;
            }
            if (!d.is_online) {
                alert('Aplikasi Android "' + (d.device_name || d.device_uid) + '" sedang Offline. Buka aplikasi printer di HP Android terlebih dahulu.');
                return;
            }
            if (d.connection_status !== 'connected') {
                alert('HP Android online, namun printer Bluetooth belum terhubung (' + d.connection_status + '). Hubungkan printer di aplikasi HP Android.');
                return;
            }

            const res = await global.PrintServiceClient.printReceiptJob('', {
                jobType: 'test',
                targetMode: 'android_bluetooth',
                deviceUid: uid
            });
            if (res && res.success) {
                alert(res.message || 'Struk uji berhasil dicetak di printer Bluetooth Android!');
            } else {
                alert((res && res.error) || 'Tes cetak gagal.');
            }
            await refreshDevices();
            if (typeof global.checkLivePrinterStatus === 'function') {
                global.checkLivePrinterStatus();
            }
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function disconnectActiveDevice() {
        const uid = getSelectedDeviceUid();
        if (!uid) return;
        if (!confirm('Putuskan koneksi dan cabut token keamanan untuk perangkat Android ini?')) {
            return;
        }
        try {
            const resp = await fetch(getBaseUrl() + '/api/android-printer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': getCsrfToken()
                },
                body: JSON.stringify({
                    action: 'disconnect_device',
                    device_uid: uid
                })
            });
            const data = await resp.json();
            if (data && data.success) {
                setSelectedDeviceUid('');
                await refreshDevices();
                if (typeof global.checkLivePrinterStatus === 'function') {
                    global.checkLivePrinterStatus();
                }
                alert(data.message || 'Koneksi berhasil diputus.');
            } else {
                alert((data && data.error) || 'Gagal memutus koneksi.');
            }
        } catch (e) {
            alert('Gagal memutus koneksi: ' + e.message);
        }
    }

    function initSettingsPanel() {
        const selectEl = document.getElementById('androidBtDeviceSelect');
        if (selectEl) {
            selectEl.addEventListener('change', function() {
                bindDeviceToCurrentTerminal(this.value);
            });
        }
        const strategySelect = document.getElementById('android_print_strategy');
        const btCard = document.getElementById('androidBluetoothConfigCard');
        const winCard = document.getElementById('windowsPrinterSourceCard');
        const kioskCard = document.getElementById('windowsKioskModeCard');
        function togglePrinterSourceVisibility() {
            if (!strategySelect) return;
            const isBt = strategySelect.value === 'android_bluetooth';
            if (btCard) {
                btCard.classList.toggle('border-primary', isBt);
                btCard.classList.toggle('border-2', isBt);
                btCard.style.display = isBt ? '' : 'none';
            }
            if (winCard) {
                winCard.style.display = isBt ? 'none' : '';
            }
            if (kioskCard) {
                kioskCard.style.display = isBt ? 'none' : '';
            }
        }
        if (strategySelect) {
            strategySelect.addEventListener('change', togglePrinterSourceVisibility);
            togglePrinterSourceVisibility();
        }
        refreshDevices();
    }

    global.AndroidBluetoothClient = {
        getTerminalKey: getTerminalKey,
        getSelectedDeviceUid: getSelectedDeviceUid,
        setSelectedDeviceUid: setSelectedDeviceUid,
        detectAndroidBrowser: detectAndroidBrowser,
        waitForJobCompletion: waitForJobCompletion,
        refreshDevices: refreshDevices,
        bindDeviceToCurrentTerminal: bindDeviceToCurrentTerminal,
        startPairingFlow: startPairingFlow,
        testConnection: testConnection,
        testPrint: testPrint,
        disconnectActiveDevice: disconnectActiveDevice,
        initSettingsPanel: initSettingsPanel
    };
})(window);
