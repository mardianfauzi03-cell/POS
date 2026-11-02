/**
 * QZ Tray Status Checker & Auto-Connect
 * Detects QZ Tray status dan provide user-friendly interface
 */

/**
 * Check if QZ Tray is running
 * Returns promise with status
 */
function checkQZTrayStatus() {
    return new Promise((resolve) => {
        if (typeof qz === 'undefined' || !qz.websocket) {
            resolve({
                running: false,
                message: 'QZ Tray library tidak dimuat'
            });
            return;
        }

        // Try to connect with short timeout
        const timeoutId = setTimeout(() => {
            resolve({
                running: false,
                message: 'QZ Tray tidak merespons'
            });
        }, 2000);

        qz.websocket.connect()
            .then(() => {
                clearTimeout(timeoutId);
                resolve({
                    running: true,
                    message: 'QZ Tray aktif dan siap digunakan'
                });
                // Immediately disconnect
                qz.websocket.disconnect();
            })
            .catch(() => {
                clearTimeout(timeoutId);
                resolve({
                    running: false,
                    message: 'QZ Tray tidak berjalan'
                });
            });
    });
}

/**
 * Display QZ Tray status in dashboard
 * Shows colored badge with status
 */
function displayQZTrayStatus() {
    checkQZTrayStatus().then(status => {
        // Update main status element (if exists)
        const statusEl = document.getElementById('qzTrayStatus');
        if (statusEl) {
            const badgeColor = status.running ? 'bg-success' : 'bg-warning';
            const statusText = status.running ? '✓ QZ Tray Aktif' : '⚠ QZ Tray Tidak Aktif';
            const statusClass = status.running ? 'text-success' : 'text-warning';

            statusEl.innerHTML = `
                <span class="badge ${badgeColor} ${statusClass}" style="font-size: 12px; padding: 6px 10px;">
                    ${statusText}
                </span>
            `;
        }

        // Update sidebar status (if exists)
        const sidebarBadge = document.getElementById('qzStatusBadge');
        if (sidebarBadge) {
            const badgeColor = status.running ? 'bg-success' : 'bg-warning';
            const statusText = status.running ? 'QZ Tray Aktif' : 'QZ Tray Off';
            const icon = status.running ? '🖨️' : '⚠️';
            
            sidebarBadge.innerHTML = `
                <span class="badge ${badgeColor}" style="font-size: 11px;">
                    ${icon} ${statusText}
                </span>
                <button class="btn btn-xs btn-link" onclick="showQZTrayGuide()" style="padding: 0; font-size: 10px; color: #0d6efd;">
                    <i class="fas fa-question-circle" style="font-size: 10px;"></i>
                </button>
            `;
        }

        // Show notification if not running (only once per session)
        if (!status.running && !sessionStorage.getItem('qzTrayWarningShown')) {
            showQZTrayNotification(status);
            sessionStorage.setItem('qzTrayWarningShown', 'true');
        }
    });
}

/**
 * Show notification if QZ Tray is not running
 */
function showQZTrayNotification(status) {
    const notificationEl = document.getElementById('qzTrayNotification');
    if (!notificationEl) return;

    notificationEl.innerHTML = `
        <div class="alert alert-warning alert-dismissible fade show" role="alert" style="margin-bottom: 15px;">
            <strong><i class="fas fa-exclamation-triangle me-2"></i>QZ Tray Tidak Aktif</strong><br>
            <small>
                QZ Tray tidak sedang berjalan. Untuk print otomatis tanpa dialog, 
                silakan jalankan aplikasi QZ Tray dari Start Menu atau system tray.
            </small>
            <br><br>
            <button type="button" class="btn btn-sm btn-warning me-2" onclick="showQZTrayGuide()">
                <i class="fas fa-book me-1"></i> Panduan Setup
            </button>
            <button type="button" class="btn btn-sm btn-secondary me-2" onclick="retryQZTrayStatus()">
                <i class="fas fa-sync me-1"></i> Cek Ulang
            </button>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
}

/**
 * Retry checking QZ Tray status
 */
function retryQZTrayStatus() {
    const notificationEl = document.getElementById('qzTrayNotification');
    if (notificationEl) {
        notificationEl.innerHTML = '<div class="text-center"><small><i class="fas fa-spinner fa-spin"></i> Sedang mengecek QZ Tray...</small></div>';
    }

    setTimeout(() => {
        displayQZTrayStatus();
    }, 1000);
}

/**
 * Show QZ Tray setup guide modal
 */
function showQZTrayGuide() {
    const modalHtml = `
        <div class="modal fade" id="qzTrayGuideModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title"><i class="fas fa-book me-2"></i>Panduan Setup QZ Tray</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <h6>📥 Langkah 1: Download QZ Tray</h6>
                        <p>
                            Kunjungi: <a href="https://qz.io/download/" target="_blank" rel="noopener">https://qz.io/download/</a>
                            <br><small class="text-muted">Pilih sesuai sistem operasi Anda (Windows, Mac, atau Linux)</small>
                        </p>

                        <h6 class="mt-3">💾 Langkah 2: Install QZ Tray</h6>
                        <p>
                            1. Double-click file installer (.exe, .pkg, atau .run)<br>
                            2. Ikuti wizard instalasi (Next → Next → Install)<br>
                            3. Tunggu instalasi selesai<br>
                            <small class="text-muted">QZ Tray akan auto-start setelah instalasi selesai</small>
                        </p>

                        <h6 class="mt-3">🖨️ Langkah 3: Pastikan Printer Terpasang</h6>
                        <p>
                            1. Pastikan printer thermal sudah terhubung (USB/Network)<br>
                            2. Nyalakan printer<br>
                            3. Windows: Control Panel → Devices and Printers (cek nama printer)<br>
                            <small class="text-muted">Contoh nama: "POS-80", "Epson TM-T20", dll</small>
                        </p>

                        <h6 class="mt-3">⚙️ Langkah 4: Setup Printer di POS</h6>
                        <p>
                            1. Login ke POS Beras<br>
                            2. Menu <strong>Pengaturan</strong> → <strong>Pengaturan Umum</strong><br>
                            3. Scroll ke "Pengaturan Printer Laporan"<br>
                            4. Pilih nama printer dari dropdown<br>
                            5. Klik <strong>Simpan</strong><br>
                            <small class="text-muted">Setting ini akan berlaku untuk semua fitur cetak</small>
                        </p>

                        <h6 class="mt-3">✅ Langkah 5: Test Print</h6>
                        <p>
                            1. Buka menu <strong>Penjualan</strong><br>
                            2. Buat transaksi baru<br>
                            3. Isi pembayaran dan klik <strong>"Simpan & Cetak"</strong><br>
                            4. Jika printer bergerak, berarti setup berhasil! 🎉<br>
                            <small class="text-muted">Print akan langsung ke printer tanpa dialog</small>
                        </p>

                        <div class="alert alert-info mt-3">
                            <strong><i class="fas fa-lightbulb me-2"></i>Tips:</strong>
                            <ul class="mb-0 mt-2">
                                <li>QZ Tray harus tetap running di background (icon di system tray)</li>
                                <li>Jika print gagal, pastikan printer ON dan terpasang benar</li>
                                <li>Jika QZ Tray crash, restart aplikasinya</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-primary" onclick="openQZTrayWebsite()">
                            <i class="fas fa-external-link-alt me-1"></i> Buka Website
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;

    // Check if modal already exists
    let modalEl = document.getElementById('qzTrayGuideModal');
    if (!modalEl) {
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        modalEl = document.getElementById('qzTrayGuideModal');
    }

    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}

/**
 * Open QZ Tray website
 */
function openQZTrayWebsite() {
    window.open('https://qz.io/download/', '_blank', 'noopener,noreferrer');
}

/**
 * Auto-check QZ Tray status on page load
 * Run this on dashboard and print pages
 */
function initQZTrayCheck() {
    // Check on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', displayQZTrayStatus);
    } else {
        displayQZTrayStatus();
    }
}

/**
 * Create and inject QZ Tray status widget into page
 * Can be called from any page that needs QZ Tray
 */
function injectQZTrayWidget() {
    // Don't inject if disabled (e.g., on sales transaction page)
    if (window.DISABLE_QZ_WIDGET) {
        return;
    }
    
    // Check if element already exists
    if (document.getElementById('qzTrayWidgetContainer')) {
        return;
    }

    // Create widget container
    const widget = document.createElement('div');
    widget.id = 'qzTrayWidgetContainer';
    widget.style.cssText = 'padding: 10px; background: #f8f9fa; border-radius: 5px; margin-bottom: 15px; border-left: 4px solid #0d6efd;';
    widget.innerHTML = `
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <div>
                <strong>Status Printer</strong>
                <div id="qzTrayStatus" style="margin-top: 5px;">
                    <span class="badge bg-secondary">Mengecek...</span>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="showQZTrayGuide()">
                <i class="fas fa-question-circle me-1"></i> Setup
            </button>
        </div>
        <div id="qzTrayNotification" style="margin-top: 10px;"></div>
    `;

    // Insert at top of main content
    const mainContent = document.querySelector('.main-content');
    if (mainContent) {
        mainContent.insertAdjacentElement('afterbegin', widget);
        initQZTrayCheck();
    }
}

// Auto-init QZ Tray checker on all pages
document.addEventListener('DOMContentLoaded', function() {
    // Check if we're on sales/transaction page
    const pagePath = window.location.pathname;
    const isTransactionPage = /sales\.php/.test(pagePath) || 
                             document.querySelector('h2')?.textContent.includes('Transaksi Penjualan');
    
    if (isTransactionPage) {
        // Set flag to prevent widget injection on sales page
        window.DISABLE_QZ_WIDGET = true;
        
        // Remove widget if it exists
        const widget = document.getElementById('qzTrayWidgetContainer');
        if (widget) {
            widget.remove();
        }
        
        // Monitor and remove widget if it gets added later
        const observer = new MutationObserver(function(mutations) {
            const newWidget = document.getElementById('qzTrayWidgetContainer');
            if (newWidget) {
                newWidget.remove();
            }
        });
        
        const mainContent = document.querySelector('.main-content');
        if (mainContent) {
            observer.observe(mainContent, {
                childList: true,
                subtree: false
            });
        }
    } else {
        // Always check QZ Tray status (show in sidebar)
        initQZTrayCheck();
        
        // Inject widget on other pages (dashboard, report, purchase, print)
        const shouldInject = /dashboard|report|purchase|print/.test(pagePath);
        if (shouldInject) {
            injectQZTrayWidget();
        }
    }
});
