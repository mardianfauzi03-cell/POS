/**
 * Shared client-side pagination bar for POS tables & mobile card lists.
 * Compatible with existing search/status filters (uses .pos-page-hidden instead of inline display).
 */
(function (window, document) {
    'use strict';

    function ensureStyles() {
        if (document.getElementById('pos-pagination-inline-css')) return;
        const style = document.createElement('style');
        style.id = 'pos-pagination-inline-css';
        style.textContent = [
            '.pos-page-hidden{display:none!important}',
            '.pos-pagination-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-top:12px;padding:10px 14px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;color:#475569;box-shadow:0 1px 2px rgba(15,23,42,.04)}',
            '.pos-pagination-info{display:inline-flex;align-items:center;flex-wrap:wrap;gap:10px}',
            '.pos-per-page-select{width:auto!important;display:inline-block!important;min-width:86px;font-size:12.5px;padding:4px 28px 4px 10px;border-radius:6px;border:1px solid #cbd5e1;background-color:#f8fafc;color:#334155}',
            '.pos-pagination-btns{display:inline-flex;align-items:center;flex-wrap:wrap;gap:5px;margin-left:auto}',
            '.pos-pg-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:32px;padding:0 11px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#334155;font-size:12.5px;font-weight:600;cursor:pointer;transition:all .15s ease;line-height:1}',
            '.pos-pg-btn:hover:not(:disabled):not(.active){background:#f1f5f9;border-color:#94a3b8}',
            '.pos-pg-btn.active{background:#0d6efd;border-color:#0d6efd;color:#fff;box-shadow:0 2px 5px rgba(13,110,253,.25)}',
            '.pos-pg-btn:disabled{opacity:.45;cursor:not-allowed}',
            '.pos-pg-ellipsis{padding:0 6px;color:#64748b;font-weight:600}',
            '.pos-pagination-bar-mobile{display:none}',
            '@media(max-width:767.98px){.pos-pagination-bar-desktop{display:none!important}.pos-pagination-bar-mobile{display:flex!important}.pos-pagination-bar{padding:10px 12px}.pos-pagination-btns{margin-left:0}}',
            '@media(min-width:768px){.pos-pagination-bar-mobile{display:none!important}}',
            '@media print{.pos-page-hidden{display:table-row!important}.mobile-crud-card.pos-page-hidden{display:block!important}.pos-pagination-bar{display:none!important}}'
        ].join('');
        document.head.appendChild(style);
    }

    function isExcludedRow(el) {
        if (!el || el.nodeType !== 1) return true;
        if (el.tagName === 'TR') {
            if (el.dataset.paginationExclude === '1') return true;
            if (el.querySelector('td[colspan]')) return true;
        }
        return false;
    }

    function isVisibleByFilter(el) {
        return el.style.display !== 'none';
    }

    function buildPageNumbers(current, total) {
        if (total <= 7) {
            const arr = [];
            for (let i = 1; i <= total; i++) arr.push(i);
            return arr;
        }
        const pages = [1];
        if (current > 3) pages.push('...');
        const start = Math.max(2, current - 1);
        const end = Math.min(total - 1, current + 1);
        for (let i = start; i <= end; i++) pages.push(i);
        if (current < total - 2) pages.push('...');
        pages.push(total);
        return pages;
    }

    function init(cfg) {
        if (!cfg || !cfg.tableSelector) return null;
        ensureStyles();
        const tbody = document.querySelector(cfg.tableSelector);
        if (!tbody) return null;

        const mobileList = cfg.mobileSelector ? document.querySelector(cfg.mobileSelector) : null;
        const label = cfg.label || 'data';
        let perPage = Number(cfg.perPage) || 25;
        let currentPage = 1;

        // Place pagination bar right after the nearest scroll/table wrapper
        const anchor = cfg.insertAfterSelector
            ? document.querySelector(cfg.insertAfterSelector)
            : (tbody.closest('.desktop-table-hide-mobile') || tbody.closest('.table-scroll-container') || tbody.closest('.table-responsive') || tbody.closest('table'));

        if (!anchor || !anchor.parentNode) return null;

        const bar = document.createElement('div');
        bar.className = 'pos-pagination-bar no-print' + (mobileList ? ' pos-pagination-bar-desktop' : '');
        anchor.parentNode.insertBefore(bar, anchor.nextSibling);

        let mobileBar = null;
        if (mobileList && mobileList.parentNode) {
            mobileBar = document.createElement('div');
            mobileBar.className = 'pos-pagination-bar pos-pagination-bar-mobile no-print';
            mobileList.parentNode.insertBefore(mobileBar, mobileList.nextSibling);
        }

        function getRows() {
            return Array.from(tbody.children).filter(el => !isExcludedRow(el));
        }

        function getMobileCards() {
            if (!mobileList) return [];
            return Array.from(mobileList.children).filter(el => el.classList && el.classList.contains('mobile-crud-card'));
        }

        function renderBar(targetBar, page, totalPages, totalItems) {
            if (!targetBar) return;
            if (totalItems === 0) {
                targetBar.innerHTML = '';
                targetBar.classList.add('pos-page-hidden');
                return;
            }
            targetBar.classList.remove('pos-page-hidden');

            const formattedTotal = new Intl.NumberFormat('id-ID').format(totalItems);
            const infoHtml = `<div class="pos-pagination-info">
                <span>Halaman <strong>${page}</strong> dari <strong>${totalPages}</strong> (${formattedTotal} ${label})</span>
                <select class="form-select form-select-sm pos-per-page-select" aria-label="Jumlah per halaman">
                    ${[15, 25, 50, 100].map(n => `<option value="${n}" ${n === perPage ? 'selected' : ''}>${n} / hal</option>`).join('')}
                </select>
            </div>`;

            const pageNums = buildPageNumbers(page, totalPages);
            let btnsHtml = `<div class="pos-pagination-btns">`;
            btnsHtml += `<button type="button" class="pos-pg-btn" data-pg="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&lsaquo; Prev</button>`;
            pageNums.forEach(p => {
                if (p === '...') {
                    btnsHtml += `<span class="pos-pg-ellipsis">...</span>`;
                } else {
                    btnsHtml += `<button type="button" class="pos-pg-btn ${p === page ? 'active' : ''}" data-pg="${p}">${p}</button>`;
                }
            });
            btnsHtml += `<button type="button" class="pos-pg-btn" data-pg="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>Next &rsaquo;</button>`;
            btnsHtml += `</div>`;

            targetBar.innerHTML = infoHtml + btnsHtml;

            const sel = targetBar.querySelector('.pos-per-page-select');
            if (sel) {
                sel.addEventListener('change', function () {
                    perPage = Number(this.value) || 25;
                    currentPage = 1;
                    refresh(false);
                });
            }

            targetBar.querySelectorAll('.pos-pg-btn[data-pg]').forEach(btn => {
                btn.addEventListener('click', function () {
                    if (this.disabled) return;
                    const nextPg = Number(this.dataset.pg);
                    if (nextPg >= 1 && nextPg <= totalPages && nextPg !== currentPage) {
                        currentPage = nextPg;
                        refresh(false);
                        const scrollTarget = tbody.closest('.table-scroll-container');
                        if (scrollTarget) scrollTarget.scrollTop = 0;
                    }
                });
            });
        }

        let isInternalUpdate = false;
        function refresh(resetToFirst) {
            if (isInternalUpdate) return;
            isInternalUpdate = true;
            try {
                if (resetToFirst) currentPage = 1;

                const allRows = getRows();
                const visibleRows = allRows.filter(isVisibleByFilter);
                const allCards = getMobileCards();
                const visibleCards = allCards.filter(isVisibleByFilter);

                const totalItems = visibleRows.length > 0 ? visibleRows.length : visibleCards.length;
                const totalPages = Math.max(1, Math.ceil(totalItems / perPage));
                if (currentPage > totalPages) currentPage = totalPages;

                const startIdx = (currentPage - 1) * perPage;
                const endIdx = startIdx + perPage;

                allRows.forEach(r => r.classList.remove('pos-page-hidden'));
                visibleRows.forEach((r, idx) => {
                    if (idx < startIdx || idx >= endIdx) {
                        r.classList.add('pos-page-hidden');
                    }
                });

                allCards.forEach(c => c.classList.remove('pos-page-hidden'));
                visibleCards.forEach((c, idx) => {
                    if (idx < startIdx || idx >= endIdx) {
                        c.classList.add('pos-page-hidden');
                    }
                });

                renderBar(bar, currentPage, totalPages, totalItems);
                renderBar(mobileBar, currentPage, totalPages, totalItems);
            } finally {
                isInternalUpdate = false;
            }
        }

        // Watch filter-induced style.display changes on rows/cards
        let timer = null;
        const observer = new MutationObserver(() => {
            if (isInternalUpdate) return;
            clearTimeout(timer);
            timer = setTimeout(() => refresh(true), 25);
        });
        observer.observe(tbody, { attributes: true, attributeFilter: ['style'], subtree: true, childList: true });
        if (mobileList) {
            observer.observe(mobileList, { attributes: true, attributeFilter: ['style'], subtree: true, childList: true });
        }

        refresh(true);
        return { refresh };
    }

    window.POSTablePagination = { init };
})(window, document);
