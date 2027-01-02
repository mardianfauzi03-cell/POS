/**
 * Universal Camera Barcode Scanner - POS Toko Beras
 * High-performance, offline-ready barcode & QR scanner using Html5Qrcode
 * Compatible with all smartphone brands (Samsung, Xiaomi, Oppo, Vivo, Infinix, iPhone, realme, etc.)
 */

(function(window, document) {
    'use strict';

    let html5QrCode = null;
    let currentCameraId = null;
    let availableCameras = [];
    let currentCameraIndex = 0;
    let isTorchOn = false;
    let activeScannerConfig = null;
    let isScannerStarting = false;
    let isPausedForModal = false;
    let scannerSessionToken = 0;
    let scanMode = 'single'; // 'single' | 'continuous'
    let isScanLocked = false;
    let lastScannedCode = '';
    let lastScannedAt = 0;
    let lastSeenSameBarcodeAt = 0;
    let sameCodeClearedFromView = true;
    let continuousScanCount = 0;
    let pendingAutoCloseTimer = null;
    let pendingAfterCloseTasks = [];
    let pendingCooldownTimer = null;

    function escapeHtml(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function(ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[ch];
        });
    }

    function updateScannerModeUI() {
        const singleBtn = document.getElementById('btnScannerModeSingle');
        const contBtn = document.getElementById('btnScannerModeContinuous');
        const hintEl = document.getElementById('scannerModeHint');
        const wrapEl = document.getElementById('scannerModeSwitchWrap');
        const counterVal = document.getElementById('scannerCounterVal');
        const allowSwitch = !activeScannerConfig || activeScannerConfig.allowModeSwitch !== false;
        if (wrapEl) {
            wrapEl.style.display = allowSwitch ? 'flex' : 'none';
        }
        if (singleBtn && contBtn) {
            singleBtn.classList.toggle('active', scanMode === 'single');
            contBtn.classList.toggle('active', scanMode === 'continuous');
        }
        if (counterVal) {
            counterVal.textContent = String(continuousScanCount);
        }
        if (hintEl) {
            hintEl.textContent = scanMode === 'continuous'
                ? 'Kamera tetap menyala. Jauhkan barang sejenak sebelum scan barang yang sama lagi.'
                : 'Kamera otomatis berhenti setelah 1 barcode berhasil dipindai.';
        }
    }

    function setScannerLiveBadge(active) {
        const badge = document.getElementById('scannerLiveBadge');
        if (!badge) return;
        badge.style.display = active ? 'inline-flex' : 'none';
        const counterVal = document.getElementById('scannerCounterVal');
        if (counterVal) {
            counterVal.textContent = String(continuousScanCount);
        }
    }

    function setScanFeedback(type, htmlMessage, showRepeatBtn) {
        const statusBox = document.getElementById('scannerStatusBox');
        if (!statusBox) return;
        const cls = type === 'error' ? 'error' : (type === 'success' ? 'success' : 'scanning');
        statusBox.className = 'scanner-status-box ' + cls;
        let repeatHtml = '';
        if (showRepeatBtn && scanMode === 'continuous' && lastScannedCode) {
            repeatHtml = ' <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 ms-1 fw-bold" style="font-size:11px;" id="btnScannerRepeatLast">+1 Lagi</button>';
        }
        statusBox.innerHTML = htmlMessage + repeatHtml;
        const repBtn = document.getElementById('btnScannerRepeatLast');
        if (repBtn) {
            repBtn.addEventListener('click', function() {
                if (!lastScannedCode) return;
                sameCodeClearedFromView = true;
                isScanLocked = false;
                lastScannedAt = 0;
                onBarcodeScannedSuccess(lastScannedCode, { result: lastScannedCode, manualRepeat: true });
            });
        }
    }

    function runPendingAfterCloseTasks() {
        const tasks = pendingAfterCloseTasks.splice(0, pendingAfterCloseTasks.length);
        tasks.forEach(function(fn) {
            try { fn(); } catch (e) { console.warn('Scanner afterClose task error:', e); }
        });

        const cfg = activeScannerConfig || {};
        if (typeof cfg.onAfterClose === 'function') {
            try { cfg.onAfterClose(); } catch (e) { console.warn('onAfterClose error:', e); }
        }
        if (cfg.restoreFocusTo) {
            setTimeout(function() {
                const target = typeof cfg.restoreFocusTo === 'string'
                    ? document.querySelector(cfg.restoreFocusTo)
                    : (typeof cfg.restoreFocusTo === 'function' ? cfg.restoreFocusTo() : cfg.restoreFocusTo);
                if (target && typeof target.focus === 'function' && target.offsetParent !== null) {
                    target.focus();
                }
            }, 35);
        }
    }

    /**
     * Web Audio API synthesized beep for instant auditory feedback (no external network audio file)
     */
    function playScanBeep() {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            if (ctx.state === 'suspended') {
                ctx.resume();
            }
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(1400, ctx.currentTime);
            osc.frequency.exponentialRampToValueAtTime(1800, ctx.currentTime + 0.12);

            gain.gain.setValueAtTime(0.25, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.12);

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start();
            osc.stop(ctx.currentTime + 0.13);
        } catch (err) {
            console.log('Audio feedback error:', err);
        }
    }

    /**
     * Haptic feedback (Vibration)
     */
    function triggerVibrate() {
        if (navigator.vibrate) {
            try {
                navigator.vibrate([100]);
            } catch (e) {}
        }
    }

    /**
     * Ensure modal DOM exists in the document
     */
    function ensureModalDOM() {
        let modalEl = document.getElementById('cameraBarcodeScannerModal');
        if (modalEl) return modalEl;

        const modalHtml = `
        <div class="modal fade" id="cameraBarcodeScannerModal" tabindex="-1" aria-labelledby="cameraBarcodeScannerModalLabel" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-md">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white py-2 px-3">
                        <h5 class="modal-title fs-6 mb-0 d-flex align-items-center" id="cameraBarcodeScannerModalLabel">
                            <i class="fas fa-barcode me-2"></i> Scan Barcode Kamera
                        </h5>
                        <span id="scannerLiveBadge" class="badge bg-success ms-2 align-items-center" style="display:none; font-size:11px;">
                            <i class="fas fa-circle me-1" style="font-size:7px;"></i>Aktif &bull; <span id="scannerCounterVal" class="ms-1">0</span>
                        </span>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body p-3">
                        <!-- Hidden native camera and gallery file inputs (100% works on HTTP mobile) -->
                        <input type="file" id="barcodeNativeCameraInput" accept="image/*" capture="environment" style="display: none;">
                        <input type="file" id="barcodeGalleryInput" accept="image/*" style="display: none;">

                        <!-- HTTP Insecure Origin Notice for Mobile Phones -->
                        <div id="scannerHttpWarning" class="alert alert-warning py-2 px-3 mb-2 small text-start" style="display: none;">
                            <div class="d-flex align-items-center mb-1">
                                <i class="fas fa-shield-alt text-warning me-2 fs-5"></i>
                                <strong>Akses HTTP di Smartphone</strong>
                            </div>
                            <p class="mb-2" style="font-size: 12px; line-height: 1.4;">
                                Browser HP (Chrome/Android) membatasi video streaming kamera pada koneksi IP tanpa HTTPS.
                                Gunakan tombol di bawah untuk memindai langsung menggunakan <strong>Kamera HP</strong> Anda (100% berfungsi).
                            </p>
                            <button type="button" class="btn btn-primary btn-sm w-100 py-2 fw-bold" id="btnQuickSnapInsecure">
                                <i class="fas fa-camera me-1"></i> Buka Kamera HP Sekarang
                            </button>
                        </div>

                        <!-- Mode Switch: Sekali Scan vs Scan Berkelanjutan -->
                        <div class="scanner-mode-bar mb-2" id="scannerModeSwitchWrap">
                            <div class="btn-group btn-group-sm w-100" role="group" aria-label="Mode Scan Barcode">
                                <button type="button" class="btn btn-outline-primary active fw-semibold" id="btnScannerModeSingle">
                                    <i class="fas fa-bullseye me-1"></i> Sekali Scan
                                </button>
                                <button type="button" class="btn btn-outline-primary fw-semibold" id="btnScannerModeContinuous">
                                    <i class="fas fa-sync-alt me-1"></i> Berkelanjutan
                                </button>
                            </div>
                            <small class="text-muted d-block text-center mt-1" id="scannerModeHint" style="font-size: 11px;">
                                Kamera otomatis berhenti setelah 1 barcode berhasil dipindai.
                            </small>
                        </div>

                        <div class="barcode-scanner-wrapper" id="scannerWrapper">
                            <div id="barcode-scanner-viewport"></div>
                            <div class="scanner-overlay-guide" id="scannerOverlayGuide">
                                <span class="scanner-corner-tr"></span>
                                <span class="scanner-corner-bl"></span>
                                <div class="scanner-laser"></div>
                            </div>
                        </div>

                        <!-- Scanner Control Toolbar -->
                        <div class="scanner-toolbar d-flex flex-wrap gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-success fw-bold flex-grow-1" id="btnScannerSnapPhoto">
                                <i class="fas fa-camera me-1"></i> Foto Barcode (Kamera HP)
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnScannerPickGallery" title="Pilih foto dari galeri">
                                <i class="fas fa-image me-1"></i> Galeri
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnScannerSwitchCamera" style="display: none;">
                                <i class="fas fa-sync-alt me-1"></i> Ganti
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-warning" id="btnScannerTorch" style="display: none;">
                                <i class="fas fa-bolt me-1"></i> Flash
                            </button>
                        </div>

                        <!-- Status Message Box -->
                        <div class="scanner-status-box scanning mt-2" id="scannerStatusBox">
                            <i class="fas fa-camera me-1"></i> Membuka scanner...
                        </div>
                    </div>
                    <div class="modal-footer py-2 px-3 justify-content-between">
                        <small class="text-muted" style="font-size: 11px;">
                            <i class="fas fa-info-circle"></i> Pastikan barcode tampak jelas & cukup cahaya
                        </small>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>`;

        document.body.insertAdjacentHTML('beforeend', modalHtml);
        modalEl = document.getElementById('cameraBarcodeScannerModal');

        // Setup modal events
        modalEl.addEventListener('shown.bs.modal', function() {
            startScanner();
        });

        modalEl.addEventListener('hidden.bs.modal', function() {
            if (pendingAutoCloseTimer) {
                clearTimeout(pendingAutoCloseTimer);
                pendingAutoCloseTimer = null;
            }
            if (pendingCooldownTimer) {
                clearTimeout(pendingCooldownTimer);
                pendingCooldownTimer = null;
            }
            stopScanner();
            currentCameraIndex = 0;
            isScanLocked = false;
            lastScannedCode = '';
            lastScannedAt = 0;
            continuousScanCount = 0;
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
            runPendingAfterCloseTasks();
        });

        const modeSingleBtn = document.getElementById('btnScannerModeSingle');
        const modeContBtn = document.getElementById('btnScannerModeContinuous');
        if (modeSingleBtn) {
            modeSingleBtn.addEventListener('click', function() {
                scanMode = 'single';
                isScanLocked = false;
                sameCodeClearedFromView = true;
                if (activeScannerConfig && activeScannerConfig.storageKey) {
                    try { localStorage.setItem(activeScannerConfig.storageKey, 'single'); } catch (e) {}
                }
                updateScannerModeUI();
            });
        }
        if (modeContBtn) {
            modeContBtn.addEventListener('click', function() {
                scanMode = 'continuous';
                isScanLocked = false;
                lastScannedCode = '';
                lastScannedAt = 0;
                sameCodeClearedFromView = true;
                if (activeScannerConfig && activeScannerConfig.storageKey) {
                    try { localStorage.setItem(activeScannerConfig.storageKey, 'continuous'); } catch (e) {}
                }
                updateScannerModeUI();
            });
        }

        // Trigger native camera button
        const snapBtn = document.getElementById('btnScannerSnapPhoto');
        const quickSnapBtn = document.getElementById('btnQuickSnapInsecure');
        const nativeCamInput = document.getElementById('barcodeNativeCameraInput');
        
        if (snapBtn && nativeCamInput) {
            snapBtn.addEventListener('click', function() {
                nativeCamInput.click();
            });
        }
        if (quickSnapBtn && nativeCamInput) {
            quickSnapBtn.addEventListener('click', function() {
                nativeCamInput.click();
            });
        }

        // Trigger gallery button
        const galleryBtn = document.getElementById('btnScannerPickGallery');
        const galleryInput = document.getElementById('barcodeGalleryInput');
        if (galleryBtn && galleryInput) {
            galleryBtn.addEventListener('click', function() {
                galleryInput.click();
            });
        }

        // Handle file change
        if (nativeCamInput) {
            nativeCamInput.addEventListener('change', function(e) {
                if (e.target.files && e.target.files[0]) {
                    handleScannedImageFile(e.target.files[0]);
                }
            });
        }
        if (galleryInput) {
            galleryInput.addEventListener('change', function(e) {
                if (e.target.files && e.target.files[0]) {
                    handleScannedImageFile(e.target.files[0]);
                }
            });
        }

        const switchBtn = document.getElementById('btnScannerSwitchCamera');
        if (switchBtn) {
            switchBtn.addEventListener('click', switchCamera);
        }

        const torchBtn = document.getElementById('btnScannerTorch');
        if (torchBtn) {
            torchBtn.addEventListener('click', toggleTorch);
        }

        return modalEl;
    }

    /**
     * Memproses gambar barcode yang diambil dari kamera HP atau galeri
     */
    async function handleScannedImageFile(file) {
        if (!file) return;

        const statusBox = document.getElementById('scannerStatusBox');
        if (statusBox) {
            statusBox.className = 'scanner-status-box scanning';
            statusBox.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Membaca barcode dari foto...';
        }

        try {
            if (typeof Html5Qrcode === 'undefined') {
                throw new Error('Library Html5Qrcode belum dimuat.');
            }

            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("barcode-scanner-viewport");
            }

            // Hentikan live scan jika aktif
            if (html5QrCode.isScanning) {
                try {
                    await html5QrCode.stop();
                } catch (e) {}
            }

            // Sembunyikan laser guide saat menampilkan preview foto
            const overlayGuide = document.getElementById('scannerOverlayGuide');
            if (overlayGuide) {
                overlayGuide.style.display = 'none';
            }

            // Scan file gambar
            const decodedText = await html5QrCode.scanFile(file, true);

            if (decodedText) {
                isScanLocked = false;
                onBarcodeScannedSuccess(decodedText, { result: decodedText });
                const modalEl = document.getElementById('cameraBarcodeScannerModal');
                if (scanMode === 'continuous' && modalEl && modalEl.classList.contains('show')) {
                    setTimeout(() => {
                        if (modalEl.classList.contains('show')) startScanner();
                    }, 900);
                }
            } else {
                throw new Error('Barcode tidak terbaca');
            }

        } catch (err) {
            console.warn('Gagal membaca barcode dari foto:', err);
            if (statusBox) {
                statusBox.className = 'scanner-status-box error';
                statusBox.innerHTML = `
                    <div class="mb-1"><i class="fas fa-times-circle me-1"></i> Barcode tidak terdeteksi pada foto.</div>
                    <small class="d-block text-muted mb-2">Tips: Pastikan barcode fokus, tegak lurus, tidak buram, dan cukup cahaya.</small>
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="document.getElementById('barcodeNativeCameraInput').click()">
                        <i class="fas fa-redo me-1"></i> Ambil Foto Ulang
                    </button>
                `;
            }
        } finally {
            // Reset input file value agar dapat memilih file yang sama jika perlu
            const nativeCamInput = document.getElementById('barcodeNativeCameraInput');
            if (nativeCamInput) nativeCamInput.value = '';
            const galleryInput = document.getElementById('barcodeGalleryInput');
            if (galleryInput) galleryInput.value = '';
        }
    }

    /**
     * Memeriksa apakah kamera adalah kamera belakang (rear/environment/back)
     */
    function isRearCamera(camera) {
        if (!camera) return false;
        const label = (camera.label || '').toLowerCase();
        
        // Ciri kamera depan (pasti BUKAN kamera belakang)
        if (label.includes('front') || label.includes('depan') || label.includes('user') || 
            label.includes('selfie') || label.includes('facing front')) {
            return false;
        }
        
        // Ciri kamera belakang (hanya gunakan kata kunci yang jelas)
        if (label.includes('back') || label.includes('rear') || label.includes('belakang') || 
            label.includes('environment') || label.includes('facing back') ||
            label.includes('main') || label.includes('utama')) {
            return true;
        }
        
        return false;
    }

    /**
     * Mengurutkan kamera: Kamera Belakang Utama -> Kamera Lain -> Kamera Depan
     */
    function sortCamerasPreferringRear(cameras) {
        if (!Array.isArray(cameras) || cameras.length <= 1) return cameras || [];

        const backCameras = [];
        const otherCameras = [];
        const frontCameras = [];

        cameras.forEach(cam => {
            const label = (cam.label || '').toLowerCase();
            const isFront = label.includes('front') || label.includes('depan') || label.includes('user') || 
                            label.includes('selfie') || label.includes('facing front');

            if (isRearCamera(cam)) {
                backCameras.push(cam);
            } else if (isFront) {
                frontCameras.push(cam);
            } else {
                otherCameras.push(cam);
            }
        });

        return [...backCameras, ...otherCameras, ...frontCameras];
    }

    /**
     * Start the camera barcode scanner
     */
    async function startScanner() {
        const modalEl = document.getElementById('cameraBarcodeScannerModal');
        if (!modalEl || !modalEl.classList.contains('show')) return;
        if (isScannerStarting) return;
        if (html5QrCode && html5QrCode.isScanning) return;

        isScannerStarting = true;
        const mySession = ++scannerSessionToken;

        const statusBox = document.getElementById('scannerStatusBox');
        const httpWarning = document.getElementById('scannerHttpWarning');
        const overlayGuide = document.getElementById('scannerOverlayGuide');

        if (overlayGuide) {
            overlayGuide.style.display = '';
        }

        // Cek apakah konteks aman (HTTPS atau localhost)
        const isLocalhost = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
        const isHttps = window.location.protocol === 'https:';
        const isSecure = Boolean(window.isSecureContext) || isLocalhost || isHttps;
        const hasMediaDevices = Boolean(navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function');

        // Jika diakses via HTTP pada IP jaringan lokal (seperti 192.168.x.x di HP),
        // browser HP (Chrome/Safari) secara ketat memblokir live streaming kamera getUserMedia
        if (!isSecure || !hasMediaDevices) {
            isScannerStarting = false;
            if (httpWarning) {
                httpWarning.style.display = 'block';
            }
            if (overlayGuide) {
                overlayGuide.style.display = 'none';
            }
            if (statusBox) {
                statusBox.className = 'scanner-status-box';
                statusBox.innerHTML = '<i class="fas fa-camera text-primary me-1"></i> Gunakan tombol <strong>Foto Barcode</strong> untuk memindai menggunakan kamera HP.';
            }
            return;
        }

        if (httpWarning) {
            httpWarning.style.display = 'none';
        }

        if (statusBox) {
            statusBox.className = 'scanner-status-box scanning';
            statusBox.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menghubungkan kamera belakang...';
        }

        try {
            if (typeof Html5Qrcode === 'undefined') {
                throw new Error('Library Html5Qrcode belum dimuat. Pastikan html5-qrcode.min.js telah disertakan.');
            }

            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("barcode-scanner-viewport");
            }

            // Ambil daftar kamera jika belum ada
            if (availableCameras.length === 0) {
                try {
                    const devices = await Html5Qrcode.getCameras();
                    if (mySession !== scannerSessionToken || !modalEl.classList.contains('show')) {
                        isScannerStarting = false;
                        return;
                    }
                    if (devices && devices.length > 0) {
                        availableCameras = sortCamerasPreferringRear(devices);
                    }
                } catch (e) {
                    console.warn('Could not enumerate cameras, will fallback to facingMode environment:', e);
                }
            }

            const switchBtn = document.getElementById('btnScannerSwitchCamera');
            if (switchBtn) {
                switchBtn.style.display = (availableCameras.length > 1) ? 'inline-flex' : 'none';
            }

            const qrConfig = {
                fps: 15,
                qrbox: function(viewfinderWidth, viewfinderHeight) {
                    const minEdgePercentage = 0.85;
                    const width = Math.floor(viewfinderWidth * minEdgePercentage);
                    const height = Math.min(Math.floor(width * 0.5), 180);
                    return { width: width, height: height };
                },
                aspectRatio: 1.333334,
                videoConstraints: {
                    facingMode: { ideal: "environment" },
                    focusMode: { ideal: "continuous" }
                },
                experimentalFeatures: {
                    useBarCodeDetectorIfSupported: true
                }
            };

            let cameraChoice = { facingMode: "environment" };

            if (currentCameraIndex > 0 && availableCameras.length > 0) {
                if (currentCameraIndex >= availableCameras.length) {
                    currentCameraIndex = 0;
                }
                if (currentCameraIndex > 0 && availableCameras[currentCameraIndex]) {
                    cameraChoice = availableCameras[currentCameraIndex].id;
                }
            }

            try {
                await html5QrCode.start(
                    cameraChoice,
                    qrConfig,
                    onBarcodeScannedSuccess,
                    onBarcodeScanFailure
                );
            } catch (firstErr) {
                console.warn('Gagal dengan cameraChoice awal, mencoba fallback:', firstErr);
                if (typeof cameraChoice === 'string') {
                    cameraChoice = { facingMode: "environment" };
                    try {
                        await html5QrCode.start(
                            cameraChoice,
                            qrConfig,
                            onBarcodeScannedSuccess,
                            onBarcodeScanFailure
                        );
                    } catch (e2) {
                        await html5QrCode.start(
                            { facingMode: "user" },
                            qrConfig,
                            onBarcodeScannedSuccess,
                            onBarcodeScanFailure
                        );
                    }
                } else {
                    await html5QrCode.start(
                        { facingMode: "user" },
                        qrConfig,
                        onBarcodeScannedSuccess,
                        onBarcodeScanFailure
                    );
                }
            }

            if (mySession !== scannerSessionToken || !modalEl.classList.contains('show')) {
                isScannerStarting = false;
                await stopScanner();
                return;
            }

            try {
                const refreshedDevices = await Html5Qrcode.getCameras();
                if (refreshedDevices && refreshedDevices.length > 0) {
                    availableCameras = sortCamerasPreferringRear(refreshedDevices);
                    if (switchBtn) {
                        switchBtn.style.display = (availableCameras.length > 1) ? 'inline-flex' : 'none';
                    }
                }
            } catch (refreshErr) {
                console.warn('Could not refresh camera list:', refreshErr);
            }

            if (mySession !== scannerSessionToken || !modalEl.classList.contains('show')) {
                isScannerStarting = false;
                await stopScanner();
                return;
            }

            isScannerStarting = false;
            setScannerLiveBadge(true);
            if (statusBox) {
                statusBox.className = 'scanner-status-box scanning';
                let cameraNameText = 'Kamera Belakang';
                if (availableCameras.length > 0 && availableCameras[currentCameraIndex]) {
                    const currentCam = availableCameras[currentCameraIndex];
                    if (isRearCamera(currentCam)) {
                        cameraNameText = 'Kamera Belakang';
                    } else {
                        const lbl = (currentCam.label || '').toLowerCase();
                        if (lbl.includes('front') || lbl.includes('depan') || lbl.includes('user')) {
                            cameraNameText = 'Kamera Depan';
                        } else {
                            cameraNameText = currentCam.label || 'Kamera';
                        }
                    }
                }
                statusBox.innerHTML = `<i class="fas fa-barcode me-1"></i> Arahkan barcode ke dalam kotak pemindai (${escapeHtml(cameraNameText)})`;
            }

            checkTorchCapability();

        } catch (err) {
            isScannerStarting = false;
            console.error('Gagal membuka kamera live:', err);
            if (statusBox) {
                statusBox.className = 'scanner-status-box error';
                let message = 'Gagal mengakses live streaming kamera. ';
                if (err && err.name === 'NotAllowedError') {
                    message += 'Izin kamera ditolak oleh browser.';
                } else if (err && err.name === 'NotFoundError') {
                    message += 'Kamera tidak ditemukan pada perangkat ini.';
                } else {
                    message += (err.message || 'Periksa izin kamera atau coba muat ulang.');
                }
                statusBox.innerHTML = `
                    <div class="mb-2"><i class="fas fa-exclamation-triangle me-1"></i> ${escapeHtml(message)}</div>
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="document.getElementById('barcodeNativeCameraInput').click()">
                        <i class="fas fa-camera me-1"></i> Gunakan Kamera HP (Foto Barcode)
                    </button>
                `;
            }
        }
    }

    /**
     * Stop the camera barcode scanner
     */
    async function stopScanner() {
        scannerSessionToken++;
        isTorchOn = false;
        isPausedForModal = false;
        setScannerLiveBadge(false);
        const torchBtn = document.getElementById('btnScannerTorch');
        if (torchBtn) {
            torchBtn.style.display = 'none';
            torchBtn.classList.remove('btn-warning');
            torchBtn.classList.add('btn-outline-warning');
        }

        if (html5QrCode) {
            try {
                if (html5QrCode.isScanning) {
                    await html5QrCode.stop();
                }
            } catch (err) {
                console.warn('Error stopping scanner:', err);
            }
            try {
                await html5QrCode.clear();
            } catch (clearErr) {}
        }
        isScannerStarting = false;
    }

    /**
     * Switch camera (e.g. from back lens 1 to back lens 2 or front)
     */
    async function switchCamera() {
        if (availableCameras.length < 2) return;
        const statusBox = document.getElementById('scannerStatusBox');
        if (statusBox) {
            statusBox.className = 'scanner-status-box scanning';
            statusBox.innerHTML = '<i class="fas fa-sync-alt fa-spin me-1"></i> Mengganti kamera...';
        }
        await stopScanner();
        currentCameraIndex = (currentCameraIndex + 1) % availableCameras.length;
        await startScanner();
    }

    /**
     * Check torch / flashlight capability and show button if supported
     */
    function checkTorchCapability() {
        const torchBtn = document.getElementById('btnScannerTorch');
        if (!torchBtn || !html5QrCode) return;

        try {
            const capabilities = html5QrCode.getRunningTrackCapabilities();
            if (capabilities && capabilities.torch) {
                torchBtn.style.display = 'inline-flex';
            } else {
                torchBtn.style.display = 'none';
            }
        } catch (e) {
            torchBtn.style.display = 'none';
        }
    }

    /**
     * Toggle torch / flashlight
     */
    async function toggleTorch() {
        if (!html5QrCode) return;
        const torchBtn = document.getElementById('btnScannerTorch');
        try {
            isTorchOn = !isTorchOn;
            await html5QrCode.applyVideoConstraints({
                advanced: [{ torch: isTorchOn }]
            });
            if (torchBtn) {
                if (isTorchOn) {
                    torchBtn.classList.remove('btn-outline-warning');
                    torchBtn.classList.add('btn-warning');
                } else {
                    torchBtn.classList.remove('btn-warning');
                    torchBtn.classList.add('btn-outline-warning');
                }
            }
        } catch (e) {
            console.warn('Torch toggle failed:', e);
        }
    }

    /**
     * Scan failure callback (called frequently while searching)
     */
    function onBarcodeScanFailure(error) {
        if (scanMode === 'continuous' && lastScannedCode && !sameCodeClearedFromView) {
            const absenceGapMs = Math.max(300, Number((activeScannerConfig && activeScannerConfig.absenceGapMs) || 450));
            if ((Date.now() - lastSeenSameBarcodeAt) >= absenceGapMs) {
                sameCodeClearedFromView = true;
            }
        }
    }

    /**
     * Barcode scanned successfully!
     */
    function onBarcodeScannedSuccess(decodedText, decodedResult) {
        const cleanText = String(decodedText || '').trim();
        if (!cleanText || isPausedForModal) return;

        const config = activeScannerConfig || {};
        const isSingleMode = (scanMode === 'single');
        const now = Date.now();
        const sameCodeMinGapMs = Math.max(450, Number(config.sameCodeMinGapMs || 650));
        const otherCodeMinGapMs = Math.max(250, Number(config.otherCodeMinGapMs || 350));

        if (isScanLocked) return;

        if (!isSingleMode) {
            if (cleanText === lastScannedCode) {
                lastSeenSameBarcodeAt = now;
                // Jika objek yang sama masih berada di depan kamera (belum dijauhkan), abaikan
                if (!sameCodeClearedFromView) {
                    return;
                }
                if ((now - lastScannedAt) < sameCodeMinGapMs) {
                    return;
                }
            } else if ((now - lastScannedAt) < otherCodeMinGapMs) {
                return;
            }
        }

        isScanLocked = true;
        lastScannedCode = cleanText;
        lastScannedAt = now;
        lastSeenSameBarcodeAt = now;
        sameCodeClearedFromView = false;

        // Pada mode Sekali Scan, hentikan kamera seketika sebelum callback agar frame berikutnya tidak ikut terbaca
        if (isSingleMode) {
            stopScanner();
        }

        playScanBeep();
        triggerVibrate();

        if (!isSingleMode) {
            continuousScanCount += 1;
            updateScannerModeUI();
        }

        if (isSingleMode) {
            setScanFeedback('success', `<i class="fas fa-check-circle me-1"></i> Terbaca: <strong>${escapeHtml(cleanText)}</strong>`, false);
        } else {
            setScanFeedback('success', `<i class="fas fa-check-circle me-1"></i> Terbaca (#${continuousScanCount}): <strong>${escapeHtml(cleanText)}</strong> &bull; <small>Memproses...</small>`, false);
        }

        const hasOnScanCallback = (typeof config.onScan === 'function');
        const shouldSyncTargetInput = config.targetInput && (!hasOnScanCallback || config.syncTargetInput === true);

        if (shouldSyncTargetInput) {
            const targetEl = typeof config.targetInput === 'string'
                ? document.querySelector(config.targetInput)
                : config.targetInput;

            if (targetEl) {
                targetEl.value = cleanText;
                targetEl.dispatchEvent(new Event('input', { bubbles: true }));
                targetEl.dispatchEvent(new Event('change', { bubbles: true }));

                if (config.autoSubmit && targetEl.form) {
                    const submitTask = function() {
                        const notCanceled = targetEl.form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                        if (notCanceled) {
                            targetEl.form.submit();
                        }
                    };
                    if (isSingleMode) {
                        pendingAfterCloseTasks.push(submitTask);
                    } else {
                        setTimeout(submitTask, 120);
                    }
                }
            }
        }

        if (hasOnScanCallback) {
            try {
                config.onScan(cleanText, decodedResult, {
                    mode: scanMode,
                    scanCount: continuousScanCount,
                    runAfterClose: function(fn) {
                        if (typeof fn !== 'function') return;
                        if (isSingleMode) {
                            pendingAfterCloseTasks.push(fn);
                        } else {
                            fn();
                        }
                    }
                });
            } catch (err) {
                console.error('Error in onScan callback:', err);
            }
        }

        if (isSingleMode) {
            pendingAutoCloseTimer = setTimeout(() => {
                pendingAutoCloseTimer = null;
                const modalEl = document.getElementById('cameraBarcodeScannerModal');
                if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const bsModal = bootstrap.Modal.getInstance(modalEl);
                    if (bsModal) {
                        bsModal.hide();
                    }
                }
            }, 180);
        } else {
            // Lepas lock global setelah jeda singkat antar-scan
            setTimeout(() => {
                isScanLocked = false;
            }, otherCodeMinGapMs);

            if (pendingCooldownTimer) clearTimeout(pendingCooldownTimer);
            pendingCooldownTimer = setTimeout(() => {
                const mEl = document.getElementById('cameraBarcodeScannerModal');
                if (mEl && mEl.classList.contains('show') && scanMode === 'continuous' && !isPausedForModal) {
                    setScanFeedback('scanning', `<i class="fas fa-barcode me-1"></i> Scan Berkelanjutan aktif (${continuousScanCount} terpindai) &bull; Arahkan ke barcode berikutnya`, true);
                }
            }, 2200);
        }
    }

    /**
     * Public API: Open Camera Barcode Scanner
     * @param {Object} options
     * - targetInput: string selector or HTMLElement to set value
     * - onScan: function(decodedText, decodedResult, scanMeta)
     * - onAfterClose: function()
     * - restoreFocusTo: selector/Element/fn focused after modal hides
     * - mode: 'single' | 'continuous'
     * - closeOnScan: boolean (default true)
     * - allowModeSwitch: boolean (default true)
     * - cooldownMs: number (default 2000 for continuous mode)
     * - syncTargetInput: boolean (set true to also write targetInput + input/change when onScan exists)
     * - autoSubmit: boolean (default false)
     * - title: custom modal title
     */
    window.openCameraBarcodeScanner = function(options = {}) {
        activeScannerConfig = options || {};
        let savedLocalMode = '';
        if (activeScannerConfig.storageKey) {
            try { savedLocalMode = localStorage.getItem(activeScannerConfig.storageKey) || ''; } catch (e) {}
        }
        const preferredMode = activeScannerConfig.mode || savedLocalMode;
        scanMode = preferredMode
            ? (preferredMode === 'continuous' ? 'continuous' : 'single')
            : (activeScannerConfig.closeOnScan === false ? 'continuous' : 'single');
        isScanLocked = false;
        isPausedForModal = false;
        lastScannedCode = '';
        lastScannedAt = 0;
        lastSeenSameBarcodeAt = 0;
        sameCodeClearedFromView = true;
        continuousScanCount = 0;
        pendingAfterCloseTasks = [];
        currentCameraIndex = 0;

        if (pendingAutoCloseTimer) {
            clearTimeout(pendingAutoCloseTimer);
            pendingAutoCloseTimer = null;
        }
        if (pendingCooldownTimer) {
            clearTimeout(pendingCooldownTimer);
            pendingCooldownTimer = null;
        }

        const modalEl = ensureModalDOM();
        updateScannerModeUI();

        const titleEl = modalEl.querySelector('#cameraBarcodeScannerModalLabel');
        if (titleEl) {
            const customTitle = activeScannerConfig.title || 'Scan Barcode Kamera';
            titleEl.innerHTML = `<i class="fas fa-barcode me-2"></i> ${escapeHtml(customTitle)}`;
        }

        const statusBox = document.getElementById('scannerStatusBox');
        if (statusBox) {
            statusBox.className = 'scanner-status-box scanning';
            statusBox.innerHTML = '<i class="fas fa-camera me-1"></i> Membuka scanner...';
        }
        const httpWarning = document.getElementById('scannerHttpWarning');
        if (httpWarning) {
            httpWarning.style.display = 'none';
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            if (modalEl.classList.contains('show')) {
                startScanner();
            } else {
                bsModal.show();
            }
        } else {
            console.error('Bootstrap Modal is required for Camera Barcode Scanner.');
        }
    };

    window.addEventListener('pagehide', function() {
        stopScanner();
    });

    /**
     * Public API: BarcodeScannerModule compatibility object
     * Digunakan oleh modul Stok Opname (detail_opname.php, create_opname.php, edit_opname.php)
     */
    window.BarcodeScannerModule = {
        open: function(options = {}) {
            window.openCameraBarcodeScanner(options);
        },
        start: function(options = {}) {
            window.openCameraBarcodeScanner(options);
        },
        close: function() {
            stopScanner();
            const modalEl = document.getElementById('cameraBarcodeScannerModal');
            if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                const bsModal = bootstrap.Modal.getInstance(modalEl);
                if (bsModal) {
                    bsModal.hide();
                }
            }
        },
        stop: function() {
            stopScanner();
        },
        pause: function() {
            isPausedForModal = true;
            if (html5QrCode && html5QrCode.isScanning) {
                try {
                    html5QrCode.pause(true);
                } catch (e) {}
            }
        },
        resume: function() {
            isPausedForModal = false;
            isScanLocked = false;
            if (html5QrCode && html5QrCode.isScanning) {
                try {
                    html5QrCode.resume();
                } catch (e) {}
            } else {
                const modalEl = document.getElementById('cameraBarcodeScannerModal');
                if (modalEl && modalEl.classList.contains('show')) {
                    startScanner();
                }
            }
        },
        setFeedback: function(type, htmlMessage, showRepeatBtn) {
            setScanFeedback(type, htmlMessage, !!showRepeatBtn);
        },
        getMode: function() {
            return scanMode;
        }
    };

    /**
     * Auto-bind elements with [data-barcode-target]
     */
    document.addEventListener('DOMContentLoaded', function() {
        document.body.addEventListener('click', function(e) {
            const trigger = e.target.closest('[data-barcode-target]');
            if (trigger) {
                e.preventDefault();
                const targetSelector = trigger.getAttribute('data-barcode-target');
                const autoSubmit = trigger.getAttribute('data-barcode-autosubmit') === 'true';

                window.openCameraBarcodeScanner({
                    targetInput: targetSelector,
                    autoSubmit: autoSubmit
                });
            }
        });
    });

})(window, document);

