/**
 * Common JavaScript - Global Functions & Event Handlers
 */

// Flag to prevent multiple DOMContentLoaded listeners
if (typeof window.dropdownListenersAttached === 'undefined') {
    window.dropdownListenersAttached = false;
}

// Dropdown toggle functionality
document.addEventListener('DOMContentLoaded', function() {
    // Prevent attaching listeners multiple times
    if (window.dropdownListenersAttached) return;
    window.dropdownListenersAttached = true;
    
    // Sidebar dropdown toggle
    const dropdownToggles = document.querySelectorAll('.sidebar-menu .dropdown-toggle');
    
    dropdownToggles.forEach((toggle) => {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const dropdown = this.closest('.dropdown');
            const isCurrentlyOpen = dropdown.classList.contains('open');
            
            // Close all dropdowns first
            const allDropdowns = document.querySelectorAll('.sidebar-menu .dropdown');
            allDropdowns.forEach(item => {
                item.classList.remove('open');
            });
            
            // If current dropdown was closed, open it
            if (!isCurrentlyOpen) {
                dropdown.classList.add('open');
            }
        });
    });

    // Close dropdowns when clicking outside sidebar
    // Use more specific selector to avoid interfering with dropdown menu clicks
    document.addEventListener('click', function(e) {
        // Don't close if clicking inside sidebar
        if (e.target.closest('.sidebar')) {
            return;
        }
        
        // Don't close if clicking inside dropdown menu
        if (e.target.closest('.dropdown-menu')) {
            return;
        }
        
        // Don't close if clicking inside modal or offcanvas
        if (e.target.closest('.modal') || e.target.closest('.offcanvas')) {
            return;
        }
        
        // Don't close if clicking on form controls (select, input, button, etc)
        if (e.target.closest('select, input, textarea, button:not(.dropdown-toggle), .btn:not(.dropdown-toggle)')) {
            return;
        }
        
        // Close all dropdowns
        const allDropdowns = document.querySelectorAll('.sidebar-menu .dropdown');
        allDropdowns.forEach(item => {
            item.classList.remove('open');
        });
    }, true); // Use capture phase for more reliable event handling

    // Menu toggle for mobile
    const sidebar = document.getElementById('sidebar');
    let overlay = document.querySelector('.sidebar-overlay');
    
    // Create overlay if not exists
    if (!overlay && sidebar) {
        overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';
        document.body.appendChild(overlay);
    }

    function toggleSidebar(forceState) {
        if (!sidebar) return;
        const willShow = forceState !== undefined ? forceState : !sidebar.classList.contains('show');
        if (willShow) {
            sidebar.classList.add('show');
            if (overlay) overlay.classList.add('show');
        } else {
            sidebar.classList.remove('show');
            if (overlay) overlay.classList.remove('show');
        }
    }

    // Auto-inject hamburger button if missing from current page
    if (sidebar && !document.getElementById('menuToggle')) {
        const topNav = document.querySelector('.top-navbar-left') || document.querySelector('.top-navbar') || document.querySelector('.navbar') || document.querySelector('.page-header');
        if (topNav) {
            const autoBtn = document.createElement('button');
            autoBtn.className = 'menu-toggle';
            autoBtn.id = 'menuToggle';
            autoBtn.type = 'button';
            autoBtn.setAttribute('aria-label', 'Toggle sidebar');
            autoBtn.innerHTML = '<i class="fas fa-bars"></i>';
            topNav.insertBefore(autoBtn, topNav.firstChild);
        } else {
            // Floating menu button fallback for pages without standard header
            const floatBtn = document.createElement('button');
            floatBtn.className = 'mobile-floating-menu-btn';
            floatBtn.id = 'floatingMenuToggle';
            floatBtn.type = 'button';
            floatBtn.setAttribute('aria-label', 'Toggle Menu');
            floatBtn.innerHTML = '<i class="fas fa-bars"></i>';
            document.body.appendChild(floatBtn);
            floatBtn.addEventListener('click', function(e) {
                e.preventDefault();
                toggleSidebar();
            });
        }
    }

    // Auto-inject mobile back button on subpages if not present
    const currentPath = window.location.pathname.toLowerCase();
    const isDashboard = currentPath === '/' || 
                        currentPath === '/pos/' || 
                        currentPath === '/pos' || 
                        currentPath.endsWith('/index.php');

    if (!isDashboard) {
        const headerContainer = document.querySelector('.top-navbar-left') || 
                                document.querySelector('.top-navbar') || 
                                document.querySelector('.navbar');

        if (headerContainer && !document.querySelector('.btn-mobile-back') && !document.querySelector('.mobile-head-btn')) {
            const backBtn = document.createElement('a');
            backBtn.className = 'btn-mobile-back';
            const fallbackBaseMatch = window.location.pathname.match(/^(.*?)\/(?:modules|app|auth)\//);
            const resolvedBase = window.POS_BASE_URL ? window.POS_BASE_URL.replace(/\/$/, '') : (fallbackBaseMatch ? fallbackBaseMatch[1] : '');
            backBtn.href = resolvedBase + '/index.php';
            backBtn.title = 'Kembali ke Dashboard';
            backBtn.setAttribute('aria-label', 'Kembali');
            backBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
            backBtn.addEventListener('click', function(e) {
                if (window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.host) !== -1) {
                    e.preventDefault();
                    window.history.back();
                }
            });

            const toggleBtn = headerContainer.querySelector('#menuToggle, .menu-toggle');
            if (toggleBtn) {
                toggleBtn.parentNode.insertBefore(backBtn, toggleBtn);
            } else {
                headerContainer.insertBefore(backBtn, headerContainer.firstChild);
            }
        }
    }

    // Attach delegated listener to all menu toggles (guarantees dynamic & static buttons always work)
    document.addEventListener('click', function(e) {
        const toggleBtn = e.target.closest('#menuToggle, .menu-toggle, .menu-toggle-mobile, [data-toggle="sidebar"]');
        if (toggleBtn) {
            e.preventDefault();
            toggleSidebar();
        }
    });

    // Close button inside sidebar header
    const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener('click', function(e) {
            e.preventDefault();
            toggleSidebar(false);
        });
    }
    
    // Close sidebar when clicking overlay
    if (overlay) {
        overlay.addEventListener('click', function() {
            toggleSidebar(false);
        });
    }

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('show')) {
            toggleSidebar(false);
        }
    });

    // Auto-dismiss alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }
        }, 5000);
    });
});

/**
 * Format number to Indonesian Rupiah
 * @param {number} number - The number to format
 * @returns {string} - Formatted string
 */
function formatRupiah(number) {
    let value = number;
    if (value === null || value === undefined) {
        value = 0;
    } else if (typeof value === 'string') {
        const cleaned = value.replace(/[^0-9.-]/g, '');
        value = Number(cleaned);
    }
    if (!Number.isFinite(value)) {
        value = 0;
    }
    return 'Rp ' + parseInt(value, 10).toLocaleString('id-ID');
}

/**
 * Format date to Indonesian format
 * @param {string} dateString - The date string
 * @returns {string} - Formatted date string
 */
function formatDate(dateString) {
    const date = new Date(dateString);
    const options = { day: '2-digit', month: '2-digit', year: 'numeric' };
    return date.toLocaleDateString('id-ID', options);
}

/**
 * Show confirmation dialog
 * @param {string} message - Confirmation message
 * @returns {boolean} - User's choice
 */
function confirmAction(message) {
    return confirm(message);
}

/**
 * Premium async confirmation modal.
 * @param {string} message
 * @param {{title?: string, confirmText?: string, cancelText?: string, tone?: string}} options
 * @returns {Promise<boolean>}
 */
function showConfirmDialog(message, options) {
    const opts = options || {};
    const title = opts.title || 'Konfirmasi';
    const confirmText = opts.confirmText || 'Ya, Lanjutkan';
    const cancelText = opts.cancelText || 'Batal';
    const tone = opts.tone || 'primary';

    if (typeof Swal !== 'undefined') {
        const toneMap = {
            primary: { icon: 'question', confirmBtn: 'btn btn-primary px-4 py-2 rounded-3 fw-semibold' },
            danger: { icon: 'warning', confirmBtn: 'btn btn-danger px-4 py-2 rounded-3 fw-semibold' },
            warning: { icon: 'warning', confirmBtn: 'btn btn-warning px-4 py-2 rounded-3 fw-semibold text-dark' },
            info: { icon: 'info', confirmBtn: 'btn btn-info px-4 py-2 rounded-3 fw-semibold text-white' },
            success: { icon: 'success', confirmBtn: 'btn btn-success px-4 py-2 rounded-3 fw-semibold' }
        };
        const cfg = toneMap[tone] || toneMap.primary;

        return Swal.fire({
            title: title,
            html: (message || '').replace(/\n/g, '<br>'),
            icon: cfg.icon,
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: cancelText,
            reverseButtons: true,
            focusConfirm: true,
            customClass: {
                popup: 'pos-swal-popup rounded-4 shadow-lg border-0',
                title: 'pos-swal-title fw-bold fs-5',
                htmlContainer: 'pos-swal-html text-secondary fs-6',
                confirmButton: cfg.confirmBtn,
                cancelButton: 'btn btn-light border px-4 py-2 rounded-3 fw-semibold me-2'
            },
            buttonsStyling: false
        }).then((result) => result.isConfirmed);
    }

    const toneMap = {
        primary: { header: 'linear-gradient(135deg, #4f46e5 0%, #312e81 100%)', btn: 'btn-primary', icon: 'fa-shield-alt' },
        danger: { header: 'linear-gradient(135deg, #e2455b 0%, #b81f39 100%)', btn: 'btn-danger', icon: 'fa-triangle-exclamation' },
        warning: { header: 'linear-gradient(135deg, #f59e0b 0%, #b45309 100%)', btn: 'btn-warning', icon: 'fa-circle-exclamation' }
    };

    const style = toneMap[tone] || toneMap.primary;

    return new Promise((resolve) => {
        const modalId = 'globalConfirmModal';
        let modalEl = document.getElementById(modalId);

        if (!modalEl) {
            modalEl = document.createElement('div');
            modalEl.id = modalId;
            modalEl.className = 'modal fade';
            modalEl.tabIndex = -1;
            modalEl.setAttribute('aria-hidden', 'true');
            modalEl.innerHTML = `
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header text-white" id="globalConfirmHeader">
                            <h5 class="modal-title" id="globalConfirmTitle"></h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-0" id="globalConfirmMessage"></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" id="globalConfirmCancel"></button>
                            <button type="button" class="btn" id="globalConfirmOk"></button>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modalEl);
        }

        const headerEl = document.getElementById('globalConfirmHeader');
        const titleEl = document.getElementById('globalConfirmTitle');
        const messageEl = document.getElementById('globalConfirmMessage');
        const okBtn = document.getElementById('globalConfirmOk');
        const cancelBtn = document.getElementById('globalConfirmCancel');

        if (headerEl) headerEl.style.background = style.header;
        if (titleEl) titleEl.innerHTML = '<i class="fas ' + style.icon + ' me-2"></i>' + title;
        if (messageEl) messageEl.textContent = message || 'Apakah Anda yakin ingin melanjutkan?';
        if (okBtn) {
            okBtn.className = 'btn ' + style.btn;
            okBtn.textContent = confirmText;
        }
        if (cancelBtn) {
            cancelBtn.textContent = cancelText;
            cancelBtn.setAttribute('data-bs-dismiss', 'modal');
        }

        const modal = new bootstrap.Modal(modalEl);
        let resolved = false;

        const cleanup = () => {
            modalEl.removeEventListener('hidden.bs.modal', onHidden);
            if (okBtn) okBtn.removeEventListener('click', onOk);
            if (cancelBtn) cancelBtn.removeEventListener('click', onCancel);
        };

        const onOk = () => {
            if (resolved) return;
            resolved = true;
            cleanup();
            modal.hide();
            resolve(true);
        };

        const onCancel = () => {
            if (resolved) return;
            resolved = true;
            cleanup();
            resolve(false);
        };

        const onHidden = () => {
            if (resolved) return;
            resolved = true;
            cleanup();
            resolve(false);
        };

        if (okBtn) okBtn.addEventListener('click', onOk);
        if (cancelBtn) cancelBtn.addEventListener('click', onCancel);
        modalEl.addEventListener('hidden.bs.modal', onHidden);
        modal.show();
    });
}

/**
 * Modern Alert Dialog using SweetAlert2
 * @param {string} message
 * @param {{title?: string, tone?: 'info'|'warning'|'error'|'danger'|'success', confirmText?: string}} options
 * @returns {Promise<any>}
 */
function showAlertDialog(message, options) {
    const opts = options || {};
    let tone = opts.tone;
    let title = opts.title;
    const confirmText = opts.confirmText || 'Mengerti';
    const msg = String(message || '');

    if (!tone) {
        const lower = msg.toLowerCase();
        if (msg.includes('⚠️') || lower.includes('perhatian') || lower.includes('tidak mencukupi') || lower.includes('kurang') || lower.includes('kosong') || lower.includes('melebihi') || lower.includes('tidak boleh') || lower.includes('wajib')) {
            tone = 'warning';
            title = title || 'Peringatan';
        } else if (lower.includes('gagal') || lower.includes('error') || lower.includes('salah') || lower.includes('tidak ditemukan')) {
            tone = 'error';
            title = title || 'Terjadi Kesalahan';
        } else if (lower.includes('berhasil') || lower.includes('sukses')) {
            tone = 'success';
            title = title || 'Berhasil';
        } else {
            tone = 'info';
            title = title || 'Informasi';
        }
    } else if (!title) {
        const titleMap = { success: 'Berhasil', warning: 'Peringatan', error: 'Terjadi Kesalahan', danger: 'Terjadi Kesalahan', info: 'Informasi' };
        title = titleMap[tone] || 'Informasi';
    }

    if (typeof Swal !== 'undefined') {
        const toneMap = {
            success: { icon: 'success', btn: 'btn btn-success px-4 py-2 rounded-3 fw-semibold' },
            warning: { icon: 'warning', btn: 'btn btn-warning px-4 py-2 rounded-3 fw-semibold text-dark' },
            error: { icon: 'error', btn: 'btn btn-danger px-4 py-2 rounded-3 fw-semibold' },
            danger: { icon: 'error', btn: 'btn btn-danger px-4 py-2 rounded-3 fw-semibold' },
            info: { icon: 'info', btn: 'btn btn-primary px-4 py-2 rounded-3 fw-semibold' }
        };
        const cfg = toneMap[tone] || toneMap.info;

        return Swal.fire({
            title: title,
            html: msg.replace(/\n/g, '<br>'),
            icon: cfg.icon,
            confirmButtonText: confirmText,
            customClass: {
                popup: 'pos-swal-popup rounded-4 shadow-lg border-0',
                title: 'pos-swal-title fw-bold fs-5',
                htmlContainer: 'pos-swal-html text-secondary fs-6',
                confirmButton: cfg.btn
            },
            buttonsStyling: false
        });
    }

    alert(message);
}

/**
 * Toast notification for non-blocking feedback
 */
function showPosToast(message, type = 'success') {
    if (typeof Swal !== 'undefined') {
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });
        return Toast.fire({
            icon: type,
            title: message
        });
    }
}

// Global override for window.alert to automatically use SweetAlert2
if (typeof window !== 'undefined') {
    const _nativeAlert = window.alert;
    window.alert = function(msg) {
        if (typeof Swal !== 'undefined') {
            return showAlertDialog(msg);
        }
        _nativeAlert(msg);
    };
}

/**
 * Validate required form fields
 * @param {HTMLFormElement} form - The form to validate
 * @returns {boolean} - Validation result
 */
function validateForm(form) {
    const requiredFields = form.querySelectorAll('[required]');
    let isValid = true;

    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            field.classList.add('is-invalid');
            isValid = false;
        } else {
            field.classList.remove('is-invalid');
        }
    });

    return isValid;
}

/**
 * Remove trailing zeros from decimal numbers
 * @param {number} num - The number to format
 * @param {number} decimals - Maximum decimal places
 * @returns {string} - Formatted number string
 */
function removeTrailingZeros(num, decimals = 3) {
    const formatted = parseFloat(num).toFixed(decimals);
    return formatted.replace(/\.?0+$/, '');
}

/**
 * Real-time clock updater for elements with .pos-live-clock or #posLiveClock
 */
function initPosLiveClock() {
    function updateClock() {
        const now = new Date();
        const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        const dayName = days[now.getDay()];
        const day = String(now.getDate()).padStart(2, '0');
        const monthName = months[now.getMonth()];
        const year = now.getFullYear();

        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');

        const dateStr = `${dayName}, ${day} ${monthName} ${year}`;
        const timeStr = `${hours}:${minutes}:${seconds}`;

        document.querySelectorAll('.pos-live-clock').forEach(el => {
            const dateEl = el.querySelector('.clock-date');
            const timeEl = el.querySelector('.clock-time');
            if (dateEl && timeEl) {
                dateEl.textContent = dateStr;
                timeEl.textContent = timeStr;
            } else {
                el.innerHTML = `<span class="clock-date">${dateStr}</span> <span class="clock-time font-monospace fw-bold">${timeStr}</span>`;
            }
        });
    }

    updateClock();
    setInterval(updateClock, 1000);
}

document.addEventListener('DOMContentLoaded', initPosLiveClock);
