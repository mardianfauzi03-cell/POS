/* Stock Report JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    // Helper format rupiah
    function formatRupiah(number) {
        return 'Rp ' + Number(number || 0).toLocaleString('id-ID');
    }

    // Modal Detail Produk Stok
    window.openStockDetailModal = function(element) {
        if (!element) return;

        var nama = element.getAttribute('data-nama') || '-';
        var kode = element.getAttribute('data-kode') || '-';
        var barcode = element.getAttribute('data-barcode') || '-';
        var kategori = element.getAttribute('data-kategori') || '-';
        var satuan = element.getAttribute('data-satuan') || 'pcs';
        var stok = parseFloat(element.getAttribute('data-stok') || '0');
        var hargaBeli = parseFloat(element.getAttribute('data-harga-beli') || '0');
        var hargaJual = parseFloat(element.getAttribute('data-harga-jual') || '0');
        var statusSlug = element.getAttribute('data-status') || 'tersedia';
        var statusLabel = element.getAttribute('data-status-label') || 'Tersedia';
        var pricePerKg = element.getAttribute('data-price-per-kg') || '-';

        // Hitung akumulasi & margin
        var marginUnit = hargaJual - hargaBeli;
        var marginPct = (hargaBeli > 0) ? ((marginUnit / hargaBeli) * 100).toFixed(1) : 0;
        var totalModal = stok * hargaBeli;
        var potensiOmset = stok * hargaJual;
        var potensiLaba = potensiOmset - totalModal;

        // Ambil inisial dari avatar elemen jika ada
        var avatarSource = element.querySelector('.prod-avatar');
        var initials = avatarSource ? avatarSource.textContent.trim() : (nama.length >= 2 ? nama.substring(0, 2) : 'PR');

        // Isi elemen modal
        var elAvatar = document.getElementById('stockModalAvatar');
        var elTitle = document.getElementById('stockModalTitle');
        var elStatus = document.getElementById('stockModalStatusBadge');
        var elSatuan = document.getElementById('stockModalSatuan');
        var elKode = document.getElementById('stockModalKode');
        var elBarcode = document.getElementById('stockModalBarcode');
        var elKategori = document.getElementById('stockModalKategori');
        var elPerKg = document.getElementById('stockModalPerKg');
        var elStok = document.getElementById('stockModalStok');
        var elStokSub = document.getElementById('stockModalStokSub');
        var elHargaJual = document.getElementById('stockModalHargaJual');
        var elHargaBeli = document.getElementById('stockModalHargaBeli');
        var elMargin = document.getElementById('stockModalMargin');
        var elTotalModal = document.getElementById('stockModalTotalModal');
        var elPotensiOmset = document.getElementById('stockModalPotensiOmset');
        var elPotensiLaba = document.getElementById('stockModalPotensiLaba');

        if (elAvatar) elAvatar.textContent = initials;
        if (elTitle) elTitle.textContent = nama;
        if (elSatuan) elSatuan.textContent = 'Satuan: ' + satuan;

        if (elStatus) {
            elStatus.textContent = statusLabel;
            elStatus.className = 'stock-badge-status badge-status-' + statusSlug;
        }

        if (elKode) elKode.textContent = kode;
        if (elBarcode) elBarcode.textContent = (barcode && barcode !== '-') ? barcode : '(Tidak ada barcode)';
        if (elKategori) elKategori.textContent = kategori;
        if (elPerKg) elPerKg.textContent = pricePerKg !== '' ? pricePerKg : '-';

        var stokMulti = (element.getAttribute('data-stok-multisatuan') || '').trim();
        var stokMultiSub = (element.getAttribute('data-stok-multisatuan-sub') || '').trim();
        var stokFormatted = stokMulti !== ''
            ? stokMulti
            : (Number(stok).toLocaleString('id-ID', { maximumFractionDigits: 3 }) + ' ' + satuan);
        if (elStok) elStok.textContent = stokFormatted;
        if (elStokSub) {
            if (stokMultiSub !== '') {
                elStokSub.textContent = stokMultiSub;
                elStokSub.style.display = 'block';
            } else {
                elStokSub.textContent = '';
                elStokSub.style.display = 'none';
            }
        }
        if (elHargaJual) elHargaJual.textContent = formatRupiah(hargaJual);
        if (elHargaBeli) elHargaBeli.textContent = formatRupiah(hargaBeli);

        if (elMargin) {
            var sign = marginUnit >= 0 ? '+' : '';
            elMargin.textContent = formatRupiah(marginUnit) + ' (' + sign + marginPct + '%)';
            elMargin.className = 'stat-highlight-value ' + (marginUnit >= 0 ? 'text-success' : 'text-danger');
        }

        if (elTotalModal) elTotalModal.textContent = formatRupiah(totalModal);
        if (elPotensiOmset) elPotensiOmset.textContent = formatRupiah(potensiOmset);
        if (elPotensiLaba) elPotensiLaba.textContent = formatRupiah(potensiLaba);

        var expSec = document.getElementById('stockModalExpirySection');
        var expListEl = document.getElementById('stockModalExpiryList');
        if (expSec && expListEl) {
            var batches = [];
            try {
                batches = JSON.parse(element.getAttribute('data-expiry-batches') || '[]');
            } catch (e) { batches = []; }
            if (Array.isArray(batches) && batches.length > 0) {
                expListEl.innerHTML = batches.map(function(b) {
                    var cls = b.status_slug === 'expired' ? 'bg-danger' : (b.status_slug === 'near_expiry' ? 'bg-warning text-dark' : 'bg-success');
                    var dParts = String(b.expired_date || '').split('-');
                    var dFmt = dParts.length === 3 ? (dParts[2] + '/' + dParts[1] + '/' + dParts[0]) : b.expired_date;
                    return '<div class="d-flex justify-content-between align-items-center py-1 border-bottom">'
                        + '<div><strong>' + dFmt + '</strong> <span class="badge ' + cls + ' ms-1">' + (b.status_label || '') + '</span></div>'
                        + '<div class="text-muted">Sisa: <strong>' + Number(b.qty_sisa_base || 0).toLocaleString('id-ID', { maximumFractionDigits: 3 }) + '</strong> ' + satuan + '</div>'
                        + '</div>';
                }).join('');
                expSec.style.display = 'block';
            } else {
                expListEl.innerHTML = '';
                expSec.style.display = 'none';
            }
        }

        // Buka modal via Bootstrap
        var modalEl = document.getElementById('modalStockDetail');
        if (modalEl && typeof bootstrap !== 'undefined') {
            var modalObj = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalObj.show();
        }
    };

    // Server-side Filter, Search & Pagination State
    var state = Object.assign({
        q: '',
        kategori_filter: 0,
        status_filter: 'all',
        sort: 'nama_asc',
        per_page: 25,
        page: 1,
        total_pages: 1,
        total_items: 0
    }, window.POS_STOCK_STATE || {});

    var activeFetchController = null;
    var searchDebounceTimer = null;

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatIdInt(num) {
        var n = Math.round(Number(num) || 0);
        return n.toLocaleString('id-ID');
    }

    function formatIdQty(num) {
        var n = Number(num) || 0;
        var s = n.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
        return s;
    }

    function buildQueryParams(overrides, mode) {
        var params = new URLSearchParams();
        var merged = Object.assign({}, state, overrides || {});
        if (merged.q) params.set('q', merged.q);
        if (Number(merged.kategori_filter) > 0) params.set('kategori_filter', String(merged.kategori_filter));
        if (merged.status_filter && merged.status_filter !== 'all') params.set('status_filter', merged.status_filter);
        if (merged.sort && merged.sort !== 'nama_asc') params.set('sort', merged.sort);
        params.set('per_page', String(merged.per_page || 25));
        params.set('page', String(merged.page || 1));
        if (mode) params.set('mode', mode);
        return params;
    }

    function syncFilterInputs() {
        var mobSearch = document.getElementById('mobileStockSearch');
        var deskSearch = document.getElementById('desktopStockSearch');
        var btnClearMob = document.getElementById('btnClearStockSearch');
        var btnClearDesk = document.getElementById('btnClearDesktopSearch');
        var katSel = document.getElementById('stockCategoryFilter');
        var statSel = document.getElementById('stockStatusFilter');
        var sortSel = document.getElementById('stockSortFilter');
        var perPageSel = document.getElementById('stockPerPageFilter');

        if (mobSearch && mobSearch.value !== state.q) mobSearch.value = state.q;
        if (deskSearch && deskSearch.value !== state.q) deskSearch.value = state.q;
        if (btnClearMob) btnClearMob.style.display = state.q ? 'block' : 'none';
        if (btnClearDesk) btnClearDesk.style.display = state.q ? 'inline-block' : 'none';
        if (katSel) katSel.value = String(state.kategori_filter || 0);
        if (statSel) statSel.value = state.status_filter || 'all';
        if (sortSel) sortSel.value = state.sort || 'nama_asc';
        if (perPageSel) perPageSel.value = String(state.per_page || 25);

        document.querySelectorAll('#mobileStockPills .mobile-pill').forEach(function(pill) {
            var f = pill.getAttribute('data-filter') || 'all';
            pill.classList.toggle('active', f === (state.status_filter || 'all'));
        });
    }

    function renderDataAttributes(row) {
        return ''
            + ' data-id="' + escapeHtml(row.id) + '"'
            + ' data-nama="' + escapeHtml(row.nama) + '"'
            + ' data-kode="' + escapeHtml(row.kode) + '"'
            + ' data-barcode="' + escapeHtml(row.kode_bar || '') + '"'
            + ' data-kategori="' + escapeHtml(row.kategori_nama || '-') + '"'
            + ' data-satuan="' + escapeHtml(row.satuan_dasar_efektif || row.satuan_default || 'pcs') + '"'
            + ' data-harga-beli="' + escapeHtml(row.harga_beli) + '"'
            + ' data-harga-jual="' + escapeHtml(row.harga_jual) + '"'
            + ' data-stok="' + escapeHtml(row.stok) + '"'
            + ' data-stok-multisatuan="' + escapeHtml(row.stok_multisatuan || '') + '"'
            + ' data-stok-multisatuan-sub="' + escapeHtml(row.stok_multisatuan_sub || '') + '"'
            + ' data-jumlah-rupiah="' + escapeHtml(row.jumlah_rupiah) + '"'
            + ' data-potensi-omset="' + escapeHtml(row.potensi_omset) + '"'
            + ' data-potensi-laba="' + escapeHtml(row.potensi_laba) + '"'
            + ' data-margin-unit="' + escapeHtml(row.margin_unit) + '"'
            + ' data-margin-pct="' + escapeHtml(row.margin_pct) + '"'
            + ' data-status="' + escapeHtml(row.status_slug) + '"'
            + ' data-status-label="' + escapeHtml(row.status_stok) + '"'
            + ' data-price-per-kg="' + escapeHtml(row.price_per_kg || '') + '"'
            + ' data-expiry-batches="' + escapeHtml(JSON.stringify(row.expiry_batches || [])) + '"';
    }

    function renderMobileItems(items) {
        var listEl = document.getElementById('mobileStockList');
        var emptyEl = document.getElementById('mobileStockEmptyState');
        if (!listEl) return;

        listEl.querySelectorAll('.mobile-prod-item').forEach(function(el) {
            el.remove();
        });

        if (!items || items.length === 0) {
            if (emptyEl) emptyEl.style.display = 'block';
            return;
        }
        if (emptyEl) emptyEl.style.display = 'none';

        var frag = document.createDocumentFragment();
        items.forEach(function(row) {
            var stokVal = Number(row.stok) || 0;
            var stockClass = '';
            if (stokVal <= 0) stockClass = 'stock-empty';
            else if (stokVal <= 10) stockClass = 'stock-warning';

            var div = document.createElement('div');
            div.className = 'mobile-prod-item';
            div.setAttribute('data-id', row.id || '');
            div.setAttribute('data-nama', row.nama || '');
            div.setAttribute('data-kode', row.kode || '');
            div.setAttribute('data-barcode', row.kode_bar || '');
            div.setAttribute('data-kategori', row.kategori_nama || '-');
            div.setAttribute('data-satuan', row.satuan_dasar_efektif || row.satuan_default || 'pcs');
            div.setAttribute('data-harga-beli', row.harga_beli);
            div.setAttribute('data-harga-jual', row.harga_jual);
            div.setAttribute('data-stok', row.stok);
            div.setAttribute('data-stok-multisatuan', row.stok_multisatuan || '');
            div.setAttribute('data-stok-multisatuan-sub', row.stok_multisatuan_sub || '');
            div.setAttribute('data-jumlah-rupiah', row.jumlah_rupiah);
            div.setAttribute('data-potensi-omset', row.potensi_omset);
            div.setAttribute('data-potensi-laba', row.potensi_laba);
            div.setAttribute('data-margin-unit', row.margin_unit);
            div.setAttribute('data-margin-pct', row.margin_pct);
            div.setAttribute('data-status', row.status_slug);
            div.setAttribute('data-status-label', row.status_stok);
            div.setAttribute('data-price-per-kg', row.price_per_kg || '');
            div.setAttribute('data-expiry-batches', JSON.stringify(row.expiry_batches || []));
            div.onclick = function() { window.openStockDetailModal(this); };

            var edMobHtml = '';
            if (row.expiry_nearest_date) {
                var edCls = row.expiry_status_slug === 'expired' ? 'text-danger fw-bold' : (row.expiry_status_slug === 'near_expiry' ? 'text-warning fw-bold' : 'text-muted');
                var dp = String(row.expiry_nearest_date).split('-');
                var dStr = dp.length === 3 ? (dp[2] + '/' + dp[1] + '/' + dp[0]) : row.expiry_nearest_date;
                edMobHtml = ' <span class="' + edCls + '" style="font-size:10.5px;">• ED ' + dStr + '</span>';
            }

            div.innerHTML = ''
                + '<div class="prod-avatar">' + escapeHtml(row.initials || 'Pr') + '</div>'
                + '<div class="prod-info">'
                + '  <div class="prod-title">' + escapeHtml(row.nama) + '</div>'
                + '  <div class="badge-hrg-dasar">Hrg Dasar Rp ' + formatIdInt(row.harga_beli) + edMobHtml + '</div>'
                + '</div>'
                + '<div class="prod-meta-right">'
                + '  <div class="prod-stock ' + stockClass + '">' + formatIdQty(stokVal) + '</div>'
                + '  <div class="prod-price">Rp ' + formatIdInt(row.harga_jual) + '</div>'
                + '</div>';

            frag.appendChild(div);
        });

        if (emptyEl) {
            listEl.insertBefore(frag, emptyEl);
        } else {
            listEl.appendChild(frag);
        }
    }

    function renderDesktopRows(items, tbodyEl, includeActions) {
        if (!tbodyEl) return;
        if (!items || items.length === 0) {
            tbodyEl.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada produk ditemukan.</td></tr>';
            return;
        }

        var html = items.map(function(row) {
            var statusSlug = row.status_slug || 'tersedia';
            var perKgHtml = row.price_per_kg
                ? '<small class="stock-desktop-perkg" style="font-style: italic; color: #666;">(' + escapeHtml(row.price_per_kg) + ')</small>'
                : '';
            var edDeskHtml = '';
            if (row.expiry_nearest_date) {
                var edBadge = row.expiry_status_slug === 'expired' ? 'bg-danger' : (row.expiry_status_slug === 'near_expiry' ? 'bg-warning text-dark' : 'bg-light text-muted border');
                var dp2 = String(row.expiry_nearest_date).split('-');
                var dStr2 = dp2.length === 3 ? (dp2[2] + '/' + dp2[1] + '/' + dp2[0]) : row.expiry_nearest_date;
                edDeskHtml = '<div class="mt-1"><span class="badge ' + edBadge + '" style="font-size:10px;">ED: ' + dStr2 + ' (' + escapeHtml(row.expiry_status_label || '') + ')</span></div>';
            }

            return '<tr class="stock-item-row" style="cursor: pointer;"'
                + (includeActions ? renderDataAttributes(row) + ' onclick="openStockDetailModal(this)"' : '')
                + '>'
                + '<td class="hide-in-print col-kode">' + escapeHtml(row.kode) + '</td>'
                + '<td class="col-nama"><div class="prod-card-header-inner">'
                + '  <div class="stock-prod-title fw-semibold">' + escapeHtml(row.nama) + '</div>'
                + perKgHtml + edDeskHtml
                + '</div></td>'
                + '<td class="col-harga-beli text-end"><span class="val-beli">Rp ' + formatIdInt(row.harga_beli) + '</span></td>'
                + '<td class="col-harga-jual text-end"><span class="val-jual fw-semibold text-primary">Rp ' + formatIdInt(row.harga_jual) + '</span></td>'
                + '<td class="col-stok text-center"><span class="badge-stok-' + escapeHtml(statusSlug) + ' fw-bold">' + formatIdQty(row.stok) + '</span></td>'
                + '<td class="col-jumlah text-end"><span class="val-jumlah">Rp ' + formatIdInt(row.jumlah_rupiah) + '</span></td>'
                + '<td class="hide-in-print col-status"><span class="stock-badge-status badge-status-' + escapeHtml(statusSlug) + '">' + escapeHtml(row.status_stok) + '</span></td>'
                + '</tr>';
        }).join('');

        tbodyEl.innerHTML = html;
    }

    function renderPaginationBar(containerId, pagination) {
        var el = document.getElementById(containerId);
        if (!el) return;

        var page = Number(pagination.page) || 1;
        var totalPages = Number(pagination.total_pages) || 1;
        var totalItems = Number(pagination.total_items) || 0;

        if (totalItems === 0) {
            el.innerHTML = '<div class="stock-pagination-info">0 produk</div>';
            return;
        }

        var infoHtml = '<div class="stock-pagination-info">Halaman <strong>' + page + '</strong> dari <strong>' + totalPages + '</strong> (' + formatIdInt(totalItems) + ' produk)</div>';

        var pages = [];
        var startP = Math.max(1, page - 2);
        var endP = Math.min(totalPages, page + 2);
        if (startP > 1) pages.push(1);
        if (startP > 2) pages.push('...');
        for (var p = startP; p <= endP; p++) pages.push(p);
        if (endP < totalPages - 1) pages.push('...');
        if (endP < totalPages) pages.push(totalPages);

        var btnsHtml = '<div class="stock-pagination-controls">';
        btnsHtml += '<button type="button" class="stock-page-btn" data-page="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>&lsaquo; Prev</button>';
        pages.forEach(function(item) {
            if (item === '...') {
                btnsHtml += '<span class="px-1 text-muted">...</span>';
            } else {
                btnsHtml += '<button type="button" class="stock-page-btn ' + (item === page ? 'active' : '') + '" data-page="' + item + '">' + item + '</button>';
            }
        });
        btnsHtml += '<button type="button" class="stock-page-btn" data-page="' + (page + 1) + '"' + (page >= totalPages ? ' disabled' : '') + '>Next &rsaquo;</button>';
        btnsHtml += '</div>';

        el.innerHTML = infoHtml + btnsHtml;

        el.querySelectorAll('.stock-page-btn[data-page]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                if (this.disabled) return;
                var targetPage = parseInt(this.getAttribute('data-page'), 10);
                if (!isNaN(targetPage) && targetPage >= 1) {
                    window.fetchStockPage({ page: targetPage }, true);
                }
            });
        });
    }

    function updateSummaryUI(summary, pagination) {
        if (!summary) return;
        var elProd = document.getElementById('summaryTotalProduk');
        var elStok = document.getElementById('summaryTotalStok');
        var elModal = document.getElementById('summaryTotalModal');
        var elMeta = document.getElementById('stockResultMeta');
        var elDeskProd = document.getElementById('desktopTotalProdukText');
        var elDeskStok = document.getElementById('desktopTotalStokVal');
        var elDeskModal = document.getElementById('desktopTotalModalVal');

        if (elProd) elProd.textContent = formatIdInt(summary.total_produk);
        if (elStok) elStok.textContent = formatIdQty(summary.total_stok);
        if (elModal) elModal.textContent = 'Rp ' + formatIdInt(summary.total_modal);
        if (elDeskProd) elDeskProd.textContent = formatIdInt(summary.total_produk);
        if (elDeskStok) elDeskStok.textContent = formatIdQty(summary.total_stok);
        if (elDeskModal) elDeskModal.textContent = 'Rp ' + formatIdInt(summary.total_modal);

        if (elMeta && pagination) {
            elMeta.textContent = 'Menampilkan halaman ' + pagination.page + ' dari ' + pagination.total_pages + ' (' + formatIdInt(pagination.total_items) + ' produk)';
        }

        var cAll = document.getElementById('pillCountAll');
        var cTer = document.getElementById('pillCountTersedia');
        var cSed = document.getElementById('pillCountSedikit');
        var cHab = document.getElementById('pillCountHabis');
        if (cAll) cAll.textContent = summary.count_all;
        if (cTer) cTer.textContent = summary.count_tersedia;
        if (cSed) cSed.textContent = summary.count_sedikit;
        if (cHab) cHab.textContent = summary.count_habis;
    }

    window.fetchStockPage = function(overrides, scrollToTop) {
        state = Object.assign({}, state, overrides || {});
        syncFilterInputs();

        if (activeFetchController && typeof activeFetchController.abort === 'function') {
            activeFetchController.abort();
        }
        activeFetchController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        var params = buildQueryParams({}, 'paged');
        var url = 'stock_report_api.php?' + params.toString();

        // Update browser URL cleanly without page reload
        if (window.history && typeof window.history.replaceState === 'function') {
            var cleanParams = buildQueryParams({}, null);
            var cleanStr = cleanParams.toString();
            window.history.replaceState(null, '', window.location.pathname + (cleanStr ? '?' + cleanStr : ''));
        }

        var fetchOpts = activeFetchController ? { signal: activeFetchController.signal } : {};
        return fetch(url, fetchOpts)
            .then(function(res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function(data) {
                if (!data || !data.success) throw new Error(data && data.message ? data.message : 'Gagal memuat stok');
                state.page = data.pagination.page;
                state.total_pages = data.pagination.total_pages;
                state.total_items = data.pagination.total_items;

                updateSummaryUI(data.summary, data.pagination);
                renderMobileItems(data.items);
                renderDesktopRows(data.items, document.getElementById('desktopStockTbody'), true);
                renderPaginationBar('mobileStockPagination', data.pagination);
                renderPaginationBar('desktopStockPagination', data.pagination);
                highlightLowStock();

                if (scrollToTop) {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
                return data;
            })
            .catch(function(err) {
                if (err && err.name === 'AbortError') return null;
                console.error('[stock-report] Gagal memuat data:', err);
                return null;
            });
    };

    window.handleStockSearch = function(query) {
        var nextQ = (query || '').trim();
        state.q = nextQ;
        syncFilterInputs();
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(function() {
            window.fetchStockPage({ q: nextQ, page: 1 }, false);
        }, 300);
    };

    window.clearStockSearch = function() {
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
        window.fetchStockPage({ q: '', page: 1 }, false);
    };

    window.handleStockFilter = function(filterVal) {
        var nextStatus = (filterVal || 'all').toLowerCase().trim();
        window.fetchStockPage({ status_filter: nextStatus, page: 1 }, false);
    };

    function bindFilters() {
        var mobSearch = document.getElementById('mobileStockSearch');
        var deskSearch = document.getElementById('desktopStockSearch');
        var btnClearMob = document.getElementById('btnClearStockSearch');
        var btnClearDesk = document.getElementById('btnClearDesktopSearch');
        var katSel = document.getElementById('stockCategoryFilter');
        var statSel = document.getElementById('stockStatusFilter');
        var sortSel = document.getElementById('stockSortFilter');
        var perPageSel = document.getElementById('stockPerPageFilter');
        var btnReset = document.getElementById('btnResetStockFilter');
        var filterForm = document.getElementById('stockReportFilterForm');

        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                window.fetchStockPage({ page: 1 }, false);
            });
        }

        [mobSearch, deskSearch].forEach(function(inp) {
            if (!inp) return;
            inp.addEventListener('input', function() {
                window.handleStockSearch(this.value);
            });
            inp.addEventListener('keyup', function(e) {
                if (e.key === 'Escape') window.clearStockSearch();
            });
        });

        [btnClearMob, btnClearDesk].forEach(function(btn) {
            if (!btn) return;
            btn.addEventListener('click', function() {
                window.clearStockSearch();
            });
        });

        if (katSel) {
            katSel.addEventListener('change', function() {
                window.fetchStockPage({ kategori_filter: parseInt(this.value, 10) || 0, page: 1 }, false);
            });
        }
        if (statSel) {
            statSel.addEventListener('change', function() {
                window.fetchStockPage({ status_filter: this.value || 'all', page: 1 }, false);
            });
        }
        if (sortSel) {
            sortSel.addEventListener('change', function() {
                window.fetchStockPage({ sort: this.value || 'nama_asc', page: 1 }, false);
            });
        }
        if (perPageSel) {
            perPageSel.addEventListener('change', function() {
                window.fetchStockPage({ per_page: parseInt(this.value, 10) || 25, page: 1 }, false);
            });
        }
        if (btnReset) {
            btnReset.addEventListener('click', function() {
                window.fetchStockPage({
                    q: '',
                    kategori_filter: 0,
                    status_filter: 'all',
                    sort: 'nama_asc',
                    per_page: 25,
                    page: 1
                }, false);
            });
        }

        document.querySelectorAll('#mobileStockPills .mobile-pill').forEach(function(pill) {
            pill.addEventListener('click', function() {
                var filterVal = this.getAttribute('data-filter') || 'all';
                window.handleStockFilter(filterVal);
            });
        });
    }

    function fetchAllFilteredStock() {
        var params = buildQueryParams({}, 'all');
        return fetch('stock_report_api.php?' + params.toString())
            .then(function(res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            });
    }

    // Expose globally because the page can trigger print from HTML/UI handlers.
    window.printStockReport = function() {
        var reportContent = document.querySelector('.print-container');
        if (!reportContent) {
            alert('Konten laporan tidak ditemukan!');
            return;
        }
        if (typeof window.buildReportPrintHtmlSimple !== 'function') {
            alert('Fitur cetak belum siap. Silakan muat ulang halaman.');
            return;
        }

        var btn = document.getElementById('btn-print-stock-report');
        if (btn && btn.disabled) return;
        if (btn) btn.disabled = true;

        fetchAllFilteredStock()
            .then(function(data) {
                if (!data || !data.success) throw new Error('Gagal memuat seluruh data untuk dicetak.');

                var printContent = reportContent.cloneNode(true);
                var tbody = printContent.querySelector('tbody');
                if (tbody) {
                    renderDesktopRows(data.items, tbody, false);
                }
                var prodSpan = printContent.querySelector('#desktopTotalProdukText');
                var stokSpan = printContent.querySelector('#desktopTotalStokVal');
                var modalSpan = printContent.querySelector('#desktopTotalModalVal');
                if (prodSpan && data.summary) prodSpan.textContent = formatIdInt(data.summary.total_produk);
                if (stokSpan && data.summary) stokSpan.textContent = formatIdQty(data.summary.total_stok);
                if (modalSpan && data.summary) modalSpan.textContent = 'Rp ' + formatIdInt(data.summary.total_modal);

                printContent.querySelectorAll('.hide-in-print').forEach(function(node) {
                    node.remove();
                });

                var htmlContent = window.buildReportPrintHtmlSimple(
                    'Laporan Stok',
                    printConfig.cssUrl || '',
                    printConfig.paperWidth || '210mm',
                    printConfig.pageMargin || '10mm',
                    printConfig.bodyFontSize || '12px',
                    printConfig.tableFontSize || '11px',
                    'report-print-window',
                    printContent.innerHTML
                );

                showBrowserPrintPreview(htmlContent);
            })
            .catch(function(err) {
                alert('Gagal mencetak laporan: ' + (err && err.message ? err.message : err));
            })
            .finally(function() {
                if (btn) btn.disabled = false;
            });
    };

    function exportStockExcel() {
        if (typeof XLSX === 'undefined') {
            alert('Library Excel belum dimuat.');
            return;
        }
        var btn = document.getElementById('btn-export-stock-excel');
        if (btn && btn.disabled) return;
        if (btn) btn.disabled = true;

        fetchAllFilteredStock()
            .then(function(data) {
                if (!data || !data.success) throw new Error('Gagal memuat seluruh data untuk export.');

                var rows = (data.items || []).map(function(row, idx) {
                    return {
                        'No': idx + 1,
                        'Kode': row.kode || '',
                        'Barcode': row.kode_bar || '',
                        'Nama Produk': row.nama || '',
                        'Kategori': row.kategori_nama || '-',
                        'Satuan': row.satuan_dasar_efektif || row.satuan_default || 'pcs',
                        'Stok': Number(row.stok) || 0,
                        'Stok Multisatuan': row.stok_multisatuan || '',
                        'Harga Beli': Number(row.harga_beli) || 0,
                        'Harga Jual': Number(row.harga_jual) || 0,
                        'Jumlah Modal (Rp)': Number(row.jumlah_rupiah) || 0,
                        'Status': row.status_stok || ''
                    };
                });

                var ws = XLSX.utils.json_to_sheet(rows);
                var wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Laporan Stok');
                var today = new Date().toISOString().slice(0, 10);
                XLSX.writeFile(wb, 'Laporan_Stok_' + today + '.xlsx');
            })
            .catch(function(err) {
                alert('Gagal export Excel: ' + (err && err.message ? err.message : err));
            })
            .finally(function() {
                if (btn) btn.disabled = false;
            });
    }

    function initAll() {
        highlightLowStock();
        bindPrintButton();
        var btnExport = document.getElementById('btn-export-stock-excel');
        if (btnExport) {
            btnExport.addEventListener('click', exportStockExcel);
        }
        bindFilters();
        renderPaginationBar('mobileStockPagination', {
            page: state.page,
            total_pages: state.total_pages,
            total_items: state.total_items
        });
        renderPaginationBar('desktopStockPagination', {
            page: state.page,
            total_pages: state.total_pages,
            total_items: state.total_items
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }

    function getPrintConfig() {
        var defaultConfig = {
            settingKey: '',
            printerName: '',
            printerType: '',
            cssUrl: '',
            paperWidth: '210mm',
            pageMargin: '10mm',
            bodyFontSize: '12px',
            tableFontSize: '11px'
        };

        var configElement = document.getElementById('stock-report-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak stock report:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-stock-report');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printStockReport();
        });
    }

    function showBrowserPrintPreview(htmlContent) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Stok').then(function(success) {
                if (!success) {
                    console.warn('[stock-report] Popup/iframe print gagal, fallback ke window.print()');
                    printWithAutoClose(htmlContent);
                }
            });
            return;
        }

        console.warn('[stock-report] printHtmlWithKiosk tidak tersedia, gunakan window.print()');
        printWithAutoClose(htmlContent);
    }

    function printWithAutoClose(htmlContent) {
        var printWindow = window.open('', 'report-print-window');
        if (!printWindow) {
            alert('Popup print window terblokir. Silakan izinkan popup di browser.');
            return;
        }

        printWindow.document.write(htmlContent);
        printWindow.document.close();

        printWindow.onafterprint = function() {
            printWindow.close();
        };

        setTimeout(function() {
            printWindow.focus();
            printWindow.print();
        }, 250);
    }

    function highlightLowStock() {
        var rows = document.querySelectorAll('.print-container tbody tr');
        rows.forEach(function(row) {
            var stockCell = row.cells[4];
            if (stockCell) {
                var stock = parseFloat(String(stockCell.textContent || '').replace(/\./g, '').replace(',', '.'));
                if (stock <= 0) {
                    row.style.backgroundColor = '#ffe6e6';
                } else if (stock <= 10) {
                    row.style.backgroundColor = '#fff8e6';
                }
            }
        });
    }

})();
