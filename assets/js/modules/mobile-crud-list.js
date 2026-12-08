/**
 * Shared Mobile CRUD List & Bottom-Sheet Controller
 * Reusable client-side filtering (search + pill filters) & bottom-sheet helper
 * for Manajemen, Administrasi, Pengeluaran, and Piutang pages.
 * Strictly isolated from modules/sales/sales.php.
 */
(function(global) {
    'use strict';

    function esc(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function filterContainer(container) {
        if (!container) return;
        const searchInput = container.querySelector('[data-crud-search]');
        const clearBtn = container.querySelector('[data-crud-clear]');
        const emptyEl = container.querySelector('[data-crud-empty]');
        const items = container.querySelectorAll('.mobile-crud-item');

        const query = searchInput ? (searchInput.value || '').toLowerCase().trim() : '';
        const activeFilter = (container.getAttribute('data-active-filter') || 'all').toLowerCase().trim();

        if (clearBtn) {
            clearBtn.style.display = query.length > 0 ? 'inline-flex' : 'none';
        }

        let visibleCount = 0;
        items.forEach(function(item) {
            const hay = (item.getAttribute('data-search') || '').toLowerCase();
            const fVal = (item.getAttribute('data-filter') || '').toLowerCase();
            const matchQ = !query || hay.indexOf(query) !== -1;
            const matchF = activeFilter === 'all' || fVal === activeFilter || fVal.split(',').includes(activeFilter);
            if (matchQ && matchF) {
                item.style.display = 'flex';
                visibleCount++;
            } else {
                item.style.display = 'none';
            }
        });

        if (emptyEl) {
            emptyEl.style.display = visibleCount === 0 ? 'block' : 'none';
        }
        return visibleCount;
    }

    function initContainers() {
        document.querySelectorAll('[data-mobile-crud-container]').forEach(function(container) {
            if (container.dataset.crudInit === '1') return;
            container.dataset.crudInit = '1';

            const searchInput = container.querySelector('[data-crud-search]');
            const clearBtn = container.querySelector('[data-crud-clear]');
            const pills = container.querySelectorAll('.mobile-crud-pill');

            if (searchInput) {
                searchInput.addEventListener('input', function() { filterContainer(container); });
                searchInput.addEventListener('keyup', function(e) {
                    if (e.key === 'Escape') {
                        searchInput.value = '';
                        filterContainer(container);
                    }
                });
            }

            if (clearBtn && searchInput) {
                clearBtn.addEventListener('click', function() {
                    searchInput.value = '';
                    searchInput.focus();
                    filterContainer(container);
                });
            }

            pills.forEach(function(pill) {
                pill.addEventListener('click', function() {
                    pills.forEach(p => p.classList.remove('active'));
                    pill.classList.add('active');
                    container.setAttribute('data-active-filter', pill.getAttribute('data-filter-value') || 'all');
                    filterContainer(container);
                });
            });

            filterContainer(container);
        });
    }

    /**
     * Opens a responsive Bootstrap detail sheet if #mobileCrudDetailModal is present on page.
     */
    function openDetailSheet(config) {
        const modalEl = document.getElementById('mobileCrudDetailModal');
        if (!modalEl || typeof bootstrap === 'undefined') return;

        const titleEl = modalEl.querySelector('[data-sheet-title]');
        const subtitleEl = modalEl.querySelector('[data-sheet-subtitle]');
        const avatarEl = modalEl.querySelector('[data-sheet-avatar]');
        const badgeEl = modalEl.querySelector('[data-sheet-badge]');
        const bodyEl = modalEl.querySelector('[data-sheet-body]');
        const footerEl = modalEl.querySelector('[data-sheet-footer]');

        if (titleEl) titleEl.textContent = config.title || '-';
        if (subtitleEl) subtitleEl.textContent = config.subtitle || '';
        if (avatarEl) {
            avatarEl.textContent = config.avatar || '?';
            avatarEl.className = 'crud-avatar ' + (config.avatarTone || '');
        }
        if (badgeEl) {
            badgeEl.textContent = config.badgeText || '';
            badgeEl.className = 'crud-pill-tag ' + (config.badgeClass || 'status-muted');
            badgeEl.style.display = config.badgeText ? 'inline-block' : 'none';
        }

        if (bodyEl) {
            let html = '';
            if (Array.isArray(config.fields) && config.fields.length) {
                html += '<div class="mobile-crud-detail-grid mb-3">';
                config.fields.forEach(function(f) {
                    html += '<div class="mobile-crud-detail-field ' + (f.fullWidth ? 'full-width' : '') + '">' +
                        '<span class="field-label">' + esc(f.label) + '</span>' +
                        '<span class="field-value ' + esc(f.valueClass || '') + '">' + esc(f.value || '-') + '</span>' +
                        '</div>';
                });
                html += '</div>';
            }
            if (config.extraHtml) {
                html += config.extraHtml;
            }
            bodyEl.innerHTML = html;
        }

        if (footerEl) {
            footerEl.innerHTML = '';
            if (Array.isArray(config.actions)) {
                config.actions.forEach(function(act) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn ' + (act.btnClass || 'btn-outline-primary') + ' flex-fill';
                    btn.style.minHeight = '44px';
                    btn.innerHTML = (act.icon ? '<i class="' + esc(act.icon) + ' me-1"></i>' : '') + esc(act.label);
                    btn.addEventListener('click', function() {
                        const inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst && act.closeBefore !== false) inst.hide();
                        if (typeof act.onClick === 'function') act.onClick();
                    });
                    footerEl.appendChild(btn);
                });
            }
        }

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    document.addEventListener('DOMContentLoaded', initContainers);

    global.MobileCrudList = {
        esc: esc,
        filterContainer: filterContainer,
        initContainers: initContainers,
        openDetailSheet: openDetailSheet
    };
})(window);
