/**
 * Module untuk PO BARANG
 * Layout & UX selaras dengan Form Pembelian Baru
 * Mendukung Auto-suggest produk, keranjang interaktif, perhitungan otomatis, dan filter realtime
 */

var poCart = window.poCart || [];
var globalProdukList = window.globalProdukList || [];
var isPoSubmitting = false;
window.poCart = poCart;
window.globalProdukList = globalProdukList;
window.isPoSubmitting = isPoSubmitting;

function getPoDraftUserScope() {
    const tScope = (typeof window.POS_CURRENT_TENANT_ID !== 'undefined' && Number(window.POS_CURRENT_TENANT_ID) > 0)
        ? 't_' + String(window.POS_CURRENT_TENANT_ID)
        : 't_0';
    const sScope = (typeof window.POS_CURRENT_STORE_ID !== 'undefined' && Number(window.POS_CURRENT_STORE_ID) > 0)
        ? 's_' + String(window.POS_CURRENT_STORE_ID)
        : 's_0';
    let uScope = 'u_guest';
    if (typeof window.POS_CURRENT_USER_ID !== 'undefined' && Number(window.POS_CURRENT_USER_ID) > 0) {
        uScope = 'u_' + String(window.POS_CURRENT_USER_ID);
    } else if (typeof window.POS_CURRENT_USERNAME === 'string' && window.POS_CURRENT_USERNAME.trim() !== '') {
        uScope = 'u_' + window.POS_CURRENT_USERNAME.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '_');
    }
    return tScope + '_' + sScope + '_' + uScope;
}

const PO_DRAFT_STORAGE_KEY = 'pos_draft_po_' + getPoDraftUserScope();

function updatePoDraftBanner() {
    const banner = document.getElementById('poDraftBanner');
    const textEl = document.getElementById('poDraftBannerText');
    if (!banner) return;
    if (Array.isArray(poCart) && poCart.length > 0) {
        if (textEl) {
            textEl.textContent = `Draft PO barang belum diselesaikan (${poCart.length} item di keranjang).`;
        }
        banner.style.display = 'flex';
    } else {
        banner.style.display = 'none';
    }
}

function savePoDraftStorage() {
    try {
        if (!Array.isArray(poCart) || poCart.length === 0) {
            localStorage.removeItem(PO_DRAFT_STORAGE_KEY);
            updatePoDraftBanner();
            return;
        }
        const payload = {
            cart: poCart,
            supplier_id: ($('#supplier_id').val() || ''),
            tanggal_po: ($('#tanggal_po').val() || ''),
            keterangan: ($('#keterangan').val() || ''),
            biaya_sopir: String(parseNumber($('#biaya_sopir').val(), 0)),
            biaya_kuli: String(parseNumber($('#biaya_kuli').val(), 0)),
            dp: String(parseNumber($('#dp').val(), 0)),
            updatedAt: new Date().toISOString()
        };
        localStorage.setItem(PO_DRAFT_STORAGE_KEY, JSON.stringify(payload));
        updatePoDraftBanner();
    } catch (e) {
        console.warn('Gagal menyimpan draft PO:', e);
    }
}

function loadPoDraftStorage() {
    try {
        const raw = localStorage.getItem(PO_DRAFT_STORAGE_KEY);
        if (!raw) {
            updatePoDraftBanner();
            return;
        }
        const parsed = JSON.parse(raw);
        if (parsed && Array.isArray(parsed.cart) && parsed.cart.length > 0) {
            poCart = parsed.cart;
            window.poCart = poCart;
            if (parsed.supplier_id) $('#supplier_id').val(parsed.supplier_id);
            if (typeof parsed.tanggal_po === 'string' && parsed.tanggal_po !== '') $('#tanggal_po').val(parsed.tanggal_po);
            if (typeof parsed.keterangan === 'string' && parsed.keterangan !== '') $('#keterangan').val(parsed.keterangan);
            if (parsed.biaya_sopir !== undefined) {
                const el = document.getElementById('biaya_sopir');
                if (el && window.POSRupiah) window.POSRupiah.setValue(el, parsed.biaya_sopir);
                else $('#biaya_sopir').val(parsed.biaya_sopir);
            }
            if (parsed.biaya_kuli !== undefined) {
                const el = document.getElementById('biaya_kuli');
                if (el && window.POSRupiah) window.POSRupiah.setValue(el, parsed.biaya_kuli);
                else $('#biaya_kuli').val(parsed.biaya_kuli);
            }
            if (parsed.dp !== undefined) {
                const el = document.getElementById('dp');
                if (el && window.POSRupiah) window.POSRupiah.setValue(el, parsed.dp);
                else $('#dp').val(parsed.dp);
            }
            renderPoCart();
        }
        updatePoDraftBanner();
    } catch (e) {
        console.warn('Gagal memulihkan draft PO:', e);
        updatePoDraftBanner();
    }
}

function clearPoDraftStorage() {
    try {
        localStorage.removeItem(PO_DRAFT_STORAGE_KEY);
        updatePoDraftBanner();
    } catch (e) {
        console.warn('Gagal menghapus draft PO:', e);
    }
}

function discardPoDraft() {
    const doReset = function() {
        poCart = [];
        window.poCart = poCart;
        clearPoDraftStorage();
        renderPoCart();
        if ($('#po-form').length && $('#po-form')[0]) {
            $('#po-form')[0].reset();
        }
        $('#tanggal_po').val(new Date().toISOString().slice(0, 10));
        $('#entryPoSearchInput').val('').removeData('selected-id').removeData('selected-name');
        $('#entryPoProductSelect').val('');
        $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
        $('#entryPoPriceInfo').text('');
        $('#mobileSelectedPoBanner').hide();
        $('#mobileSelectedPoText').empty();
    };

    if (Array.isArray(poCart) && poCart.length > 0) {
        const ask = (message, options) => {
            if (typeof showConfirmDialog === 'function') {
                return showConfirmDialog(message, options);
            }
            return Promise.resolve(confirm(message));
        };
        ask(`Batalkan transaksi dan hapus draft PO (${poCart.length} item)?`, {
            title: 'Konfirmasi Batal Transaksi',
            confirmText: 'Ya, Hapus Draft',
            tone: 'danger'
        }).then(function(confirmed) {
            if (confirmed) doReset();
        });
    } else {
        doReset();
    }
}

window.savePoDraftStorage = savePoDraftStorage;
window.clearPoDraftStorage = clearPoDraftStorage;
window.discardPoDraft = discardPoDraft;

function parseNumber(value, fallback = 0) {
    if (typeof value === 'string') {
        const s = value.trim();
        if (s === '') return fallback;
        if (/^-?\d{1,3}(\.\d{3})+$/.test(s)) {
            const cleaned = parseFloat(s.replace(/\./g, ''));
            return Number.isFinite(cleaned) ? cleaned : fallback;
        }
    }
    const parsed = parseFloat(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(value);
}

function formatQty(value) {
    const formatted = Number(value).toFixed(2);
    return formatted.replace(/\.?0+$/, '');
}

function formatNumber(value) {
    return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    }).format(value);
}

function extractKgFromName(productName) {
    const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}

const poCatalogState = {
    items: [],
    q: '',
    limit: 25,
    offset: 0,
    total: 0,
    hasMore: false,
    isLoading: false,
    seq: 0
};
let poSearchTimer = null;
let poSearchController = null;

function upsertPoCatalogCache(p) {
    if (!p || !p.id) return;
    if (!Array.isArray(globalProdukList)) globalProdukList = [];
    const idx = globalProdukList.findIndex(x => Number(x.id) === Number(p.id));
    if (idx >= 0) globalProdukList[idx] = p;
    else globalProdukList.push(p);
    window.globalProdukList = globalProdukList;

    const $select = $('#entryPoProductSelect');
    if ($select.length > 0 && $select.find(`option[value="${p.id}"]`).length === 0) {
        $select.append(
            $('<option>', { value: p.id, text: p.nama + (p.kode ? ' (' + p.kode + ')' : '') })
                .attr('data-name', p.nama)
                .attr('data-kode', p.kode || '')
                .attr('data-modal', parseNumber(p.harga_modal, 0))
        );
    }
}

async function fetchPoCatalogPage(opts) {
    const options = opts || {};
    const isReset = !!options.reset;
    if (options.q !== undefined) poCatalogState.q = String(options.q || '').trim();

    if (!isReset && (!poCatalogState.hasMore || poCatalogState.isLoading)) {
        return poCatalogState.items;
    }
    if (isReset) {
        poCatalogState.offset = 0;
        poCatalogState.items = [];
        poCatalogState.hasMore = true;
        if (poSearchController && typeof poSearchController.abort === 'function') {
            poSearchController.abort();
        }
    }

    poCatalogState.isLoading = true;
    poCatalogState.error = '';
    const reqSeq = ++poCatalogState.seq;
    poSearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    const params = new URLSearchParams({
        mode: 'search',
        limit: String(poCatalogState.limit),
        offset: String(poCatalogState.offset),
        q: poCatalogState.q
    });

    try {
        const fetchOpts = { cache: 'no-store' };
        if (poSearchController) fetchOpts.signal = poSearchController.signal;
        const res = await fetch('api/get_produk_list.php?' + params.toString(), fetchOpts);
        if (reqSeq !== poCatalogState.seq) return poCatalogState.items;
        if (res.status === 401) {
            poCatalogState.error = 'Sesi login berakhir. Silakan muat ulang halaman dan login kembali.';
            return poCatalogState.items;
        }
        if (!res.ok) {
            poCatalogState.error = `Gagal memuat produk (HTTP ${res.status}).`;
            return poCatalogState.items;
        }
        let data = null;
        try {
            data = await res.json();
        } catch (jsonErr) {
            poCatalogState.error = 'Respons server tidak valid (bukan JSON).';
            return poCatalogState.items;
        }
        if (reqSeq !== poCatalogState.seq) return poCatalogState.items;
        if (data && data.success && Array.isArray(data.items)) {
            const seen = new Set(poCatalogState.items.map(x => String(x.id)));
            data.items.forEach(p => {
                upsertPoCatalogCache(p);
                if (!seen.has(String(p.id))) {
                    seen.add(String(p.id));
                    poCatalogState.items.push(p);
                }
            });
            poCatalogState.offset = typeof data.next_offset === 'number' ? data.next_offset : poCatalogState.items.length;
            poCatalogState.total = typeof data.total === 'number' ? data.total : poCatalogState.items.length;
            poCatalogState.hasMore = !!data.has_more;
        } else {
            poCatalogState.error = (data && data.error) ? String(data.error) : 'Gagal memuat daftar produk.';
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return poCatalogState.items;
        if (reqSeq === poCatalogState.seq) {
            poCatalogState.error = 'Koneksi ke server gagal saat memuat produk.';
        }
    } finally {
        if (reqSeq === poCatalogState.seq) {
            poCatalogState.isLoading = false;
            renderMobilePoCatalog();
        }
    }
    return poCatalogState.items;
}

function fetchProdukList() {
    if (poCatalogState.items.length > 0) {
        return Promise.resolve(poCatalogState.items);
    }
    return fetchPoCatalogPage({ reset: true, q: '' });
}

$(document).ready(function () {
    console.log('PO Barang JS initialized');

    // Pulihkan draft PO per akun jika tersedia
    loadPoDraftStorage();

    // Simpan perubahan header ke draft jika keranjang PO berisi
    $('#supplier_id, #tanggal_po, #keterangan, #biaya_sopir, #biaya_kuli, #dp').on('input change', function () {
        if (Array.isArray(poCart) && poCart.length > 0) {
            savePoDraftStorage();
        }
    });

    // Auto open list tab if url parameter tab=list
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'list') {
        const listTabBtn = document.getElementById('list-tab');
        if (listTabBtn) {
            const tab = new bootstrap.Tab(listTabBtn);
            tab.show();
        }
    }

    // Load initial 25 products (no full-table load)
    fetchPoCatalogPage({ reset: true, q: '' });

    // Setup Typeahead Search for Add Product
    setupProductTypeahead();

    // Event Add to Cart
    $('#entryPoAddBtn').on('click', function (e) {
        e.preventDefault();
        addEntryToCart();
    });

    // Enter key in entry inputs
    $('#entryPoSearchInput, #entryPoQty, #entryPoPrice').on('keypress', function (e) {
        if (e.which === 13) {
            e.preventDefault();
            if (this.id === 'entryPoSearchInput') {
                $('#entryPoQty').focus();
            } else if (this.id === 'entryPoQty') {
                $('#entryPoPrice').focus();
            } else {
                addEntryToCart();
            }
        }
    });

    // Reset Form (dengan konfirmasi jika draft berisi)
    $('#reset-po-btn').on('click', function () {
        discardPoDraft();
    });

    // Delete button in list
    $(document).on('click', '.delete-po-btn', function (e) {
        e.preventDefault();
        const poId = $(this).data('id');
        const ask = (message, options) => {
            if (typeof showConfirmDialog === 'function') {
                return showConfirmDialog(message, options);
            }
            return Promise.resolve(confirm(message));
        };

        ask('Apakah Anda yakin ingin menghapus PO ini?', {
            title: 'Konfirmasi Hapus',
            confirmText: 'Ya, Hapus',
            tone: 'danger'
        }).then((confirmed) => {
            if (!confirmed) return;
            window.location.href = 'process_po_barang.php?action=delete&id=' + poId;
        });
    });

    // Client-side quick filter on PO table
    $('#searchPoTable').on('input', function () {
        const q = $(this).val().toLowerCase().trim();
        $('#poMainTable tbody tr').each(function () {
            const text = $(this).text().toLowerCase();
            if (!q || text.indexOf(q) !== -1) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    $('#btnClearSearchPo').on('click', function () {
        $('#searchPoTable').val('').trigger('input');
    });

    // Recalculate summary on additional costs change
    $('#biaya_sopir, #biaya_kuli, #dp').on('input change', function () {
        calculatePoTotal();
    });
});

function setupProductTypeahead() {
    const $searchInput = $('#entryPoSearchInput');
    const $suggestions = $('#entryPoSuggestions');
    const $select = $('#entryPoProductSelect');

    function drawSuggestionsHtml() {
        const matches = poCatalogState.items || [];
        if (matches.length === 0) {
            const msg = poCatalogState.isLoading
                ? '<i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...'
                : 'Produk tidak ditemukan';
            $suggestions.html(`<div class="list-group-item text-muted py-2 small">${msg}</div>`).show();
            return;
        }

        let html = matches.map(function (p) {
            const kode = p.kode ? `[${p.kode}] ` : '';
            const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
            const safeName = $('<div>').text(p.nama || '').html();
            return `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small po-entry-sug-item" data-id="${p.id}" data-name="${safeName}">
                <div class="fw-bold text-dark">${kode}${safeName}</div>
                <small class="text-muted">${modal}</small>
            </a>`;
        }).join('');

        if (poCatalogState.isLoading) {
            html += '<div class="list-group-item text-center text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
        } else if (poCatalogState.hasMore) {
            html += `<button type="button" class="list-group-item list-group-item-action text-center text-primary fw-semibold py-2 small" id="btnPoLoadMoreDesktop">Muat lebih banyak (${matches.length}/${poCatalogState.total})</button>`;
        }
        $suggestions.html(html).show();
    }

    function renderSuggestions(query, forceFetch) {
        const q = (query || '').trim();
        if (!forceFetch && poCatalogState.q === q && poCatalogState.items.length > 0) {
            drawSuggestionsHtml();
            return;
        }
        $suggestions.html('<div class="list-group-item text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>').show();
        fetchPoCatalogPage({ reset: true, q: q }).then(drawSuggestionsHtml);
    }

    $searchInput.on('input', function () {
        const q = $(this).val().trim();
        clearTimeout(poSearchTimer);
        poSearchTimer = setTimeout(function () {
            renderSuggestions(q, true);
        }, 300);
    });

    $searchInput.on('focus click', function () {
        this.select();
        renderSuggestions($(this).val(), false);
    });

    $suggestions.on('scroll', function () {
        if (poCatalogState.isLoading || !poCatalogState.hasMore) return;
        if (this.scrollTop + this.clientHeight >= this.scrollHeight - 80) {
            fetchPoCatalogPage({ reset: false }).then(drawSuggestionsHtml);
        }
    });

    $suggestions.on('click', '#btnPoLoadMoreDesktop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        fetchPoCatalogPage({ reset: false }).then(drawSuggestionsHtml);
    });

    $searchInput.on('keydown', function (e) {
        if (e.key === 'Backspace' || e.key === 'Delete') {
            setTimeout(function () {
                if (!$searchInput.val().trim()) {
                    $searchInput.removeData('selected-id').removeData('selected-name');
                    $select.val('');
                    $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>').removeData('produk-id').removeData('modal-dasar');
                    $('#entryPoPrice').val('');
                    $('#entryPoQty').val('');
                    $('#entryPoPriceInfo').text('');
                    renderSuggestions('');
                }
            }, 10);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            const $firstSug = $suggestions.find('.po-entry-sug-item').first();
            if ($firstSug.length > 0 && $suggestions.is(':visible')) {
                $firstSug.trigger('click');
            } else {
                const term = $(this).val().trim().toLowerCase();
                if (term && Array.isArray(globalProdukList) && globalProdukList.length > 0) {
                    let match = globalProdukList.find(p =>
                        (p.nama && p.nama.toLowerCase() === term) ||
                        (p.kode && p.kode.toLowerCase() === term)
                    );
                    if (!match) {
                        match = globalProdukList.find(p =>
                            (p.nama && p.nama.toLowerCase().includes(term)) ||
                            (p.kode && p.kode.toLowerCase().includes(term))
                        );
                    }
                    if (match) {
                        $(this).val(match.nama);
                        $(this).data('selected-id', match.id);
                        $(this).data('selected-name', match.nama);
                        if ($select.find(`option[value="${match.id}"]`).length === 0) {
                            $select.append(new Option(match.nama, match.id, true, true));
                        }
                        $select.val(match.id);
                        $suggestions.hide();
                        loadUnitsForProduct(match.id);
                        $('#entryPoQty').focus();
                    }
                }
            }
        }
    });

    $suggestions.on('click', '.po-entry-sug-item', function (e) {
        e.preventDefault();
        const pId = parseInt($(this).data('id'), 10);
        const pName = $(this).data('name');
        $searchInput.val(pName);
        $searchInput.data('selected-id', pId);
        $searchInput.data('selected-name', pName);
        $suggestions.hide();
        if ($select.find(`option[value="${pId}"]`).length === 0) {
            $select.append(new Option(pName, pId, true, true));
        }
        $select.val(pId);
        loadUnitsForProduct(pId);
        $('#entryPoQty').focus();
    });

    $(document).on('click', function (e) {
        if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
            $suggestions.hide();
        }
    });

    // Satuan change
    $('#entryPoUnit').on('change', function () {
        const $opt = $(this).find('option:selected');
        const konversi = parseNumber($opt.data('konversi'), 1);
        const modalDasar = parseNumber($('#entryPoUnit').data('modal-dasar'), 0);
        if (modalDasar > 0) {
            const estimasiHarga = Math.round(modalDasar * konversi);
            const setValPoPrice = estimasiHarga > 0 ? estimasiHarga : Math.round(modalDasar);
    const poPriceEl = document.getElementById('entryPoPrice');
    if (poPriceEl && window.POSRupiah) window.POSRupiah.setValue(poPriceEl, setValPoPrice);
    else $('#entryPoPrice').val(setValPoPrice);
        }
    });
}

function loadUnitsForProduct(produkId) {
    if (!produkId) return;

    $.ajax({
        url: 'api/get_produk_detail.php',
        type: 'GET',
        data: { id: produkId },
        dataType: 'json',
        success: function (data) {
            const $unitSelect = $('#entryPoUnit');
            $unitSelect.empty();
            $unitSelect.data('produk-id', produkId);

            const unitList = Array.isArray(data.satuan_list) && data.satuan_list.length > 0
                ? data.satuan_list
                : [{
                    produk_satuan_id: null,
                    satuan_id: null,
                    nama_satuan: data.satuan || 'pcs',
                    konversi: parseNumber(data.berat_kg, 1),
                    is_default: true
                }];

            unitList.forEach(function (unit) {
                const konversi = parseNumber(unit.konversi, 1);
                const option = $('<option>', {
                    value: unit.nama_satuan,
                    text: unit.nama_satuan,
                    selected: !!unit.is_default
                })
                    .attr('data-satuan-id', unit.satuan_id ?? '')
                    .attr('data-produk-satuan-id', unit.produk_satuan_id ?? '')
                    .attr('data-konversi', konversi);

                $unitSelect.append(option);
            });

            if (!$unitSelect.val() && unitList.length > 0) {
                $unitSelect.val(unitList[0].nama_satuan);
            }

            const modalDasar = parseNumber(data.harga_modal, 0);
            $unitSelect.data('modal-dasar', modalDasar);

            const konversiDefault = parseNumber($unitSelect.find('option:selected').data('konversi'), 1);
            const hargaEstimasi = Math.round(modalDasar * konversiDefault);
            const setPoInit = hargaEstimasi > 0 ? hargaEstimasi : Math.round(modalDasar);
            const poInitEl = document.getElementById('entryPoPrice');
            if (poInitEl && window.POSRupiah) window.POSRupiah.setValue(poInitEl, setPoInit);
            else $('#entryPoPrice').val(setPoInit);

            // Info harga modal/kg
            const kg = extractKgFromName(data.nama);
            if (kg && kg > 0 && modalDasar > 0) {
                $('#entryPoPriceInfo').text(`Estimasi Modal: Rp ${formatCurrency(modalDasar / kg)} / kg`);
            } else {
                $('#entryPoPriceInfo').text('');
            }
        },
        error: function () {
            console.error('Gagal mengambil detail produk');
        }
    });
}

function addEntryToCart() {
    let produkId = parseInt($('#entryPoProductSelect').val(), 10);
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryPoSearchInput').data('selected-id'), 10);
    }
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryPoUnit').data('produk-id'), 10);
    }
    let produkName = ($('#entryPoSearchInput').val() || '').trim();

    // Fallback pencarian produk jika user mengetik nama/kode langsung
    if ((!produkId || isNaN(produkId)) && produkName && Array.isArray(globalProdukList) && globalProdukList.length > 0) {
        const term = produkName.toLowerCase();
        let found = globalProdukList.find(p =>
            (p.nama && p.nama.toLowerCase() === term) ||
            (p.kode && p.kode.toLowerCase() === term)
        );
        if (!found) {
            found = globalProdukList.find(p =>
                (p.nama && p.nama.toLowerCase().includes(term)) ||
                (p.kode && p.kode.toLowerCase().includes(term))
            );
        }
        if (!found) {
            found = globalProdukList.find(p =>
                (p.nama && term.includes(p.nama.toLowerCase()))
            );
        }
        if (found) {
            produkId = parseInt(found.id, 10);
            produkName = found.nama;
            $('#entryPoSearchInput').val(found.nama);
            if ($('#entryPoProductSelect').find(`option[value="${produkId}"]`).length === 0) {
                $('#entryPoProductSelect').append(new Option(found.nama, produkId, true, true));
            }
            $('#entryPoProductSelect').val(produkId);
            $('#entryPoSearchInput').data('selected-id', produkId);
            if ($('#entryPoUnit option').length <= 1) {
                loadUnitsForProduct(produkId);
            }
        }
    }

    const qty = parseNumber($('#entryPoQty').val(), 0);
    const $unitOpt = $('#entryPoUnit option:selected');
    const unitName = $unitOpt.val() || 'pcs';
    const unitId = $unitOpt.data('satuan-id') || null;
    const produkSatuanId = $unitOpt.data('produk-satuan-id') || null;
    const konversi = parseNumber($unitOpt.data('konversi'), 1);
    const price = parseNumber($('#entryPoPrice').val(), 0);

    if (!produkId || !produkName || isNaN(produkId)) {
        alert('Pilih produk terlebih dahulu dari pencarian!');
        $('#entryPoSearchInput').focus();
        return;
    }

    if (qty <= 0) {
        alert('Jumlah barang harus lebih dari 0!');
        $('#entryPoQty').focus();
        return;
    }

    if (price <= 0) {
        alert('Harga satuan wajib diisi dan lebih dari 0!');
        $('#entryPoPrice').focus();
        return;
    }

    // Ekstrak info modal/kg
    const kg = extractKgFromName(produkName);
    const modalPerKg = (kg && kg > 0 && price > 0) ? (price / kg) : null;

    // Check if item already exists in cart with same unit
    const existingIndex = poCart.findIndex(item => item.produk_id === produkId && item.satuan === unitName);
    if (existingIndex >= 0) {
        poCart[existingIndex].jumlah += qty;
        poCart[existingIndex].jumlah_konversi = poCart[existingIndex].jumlah * konversi;
        poCart[existingIndex].harga_satuan = price;
        poCart[existingIndex].subtotal = poCart[existingIndex].jumlah * price;
    } else {
        poCart.push({
            produk_id: produkId,
            nama_produk: produkName,
            jumlah: qty,
            satuan: unitName,
            satuan_id: unitId,
            produk_satuan_id: produkSatuanId,
            konversi_satuan: konversi,
            jumlah_konversi: qty * konversi,
            harga_satuan: price,
            modal_per_kg: modalPerKg,
            subtotal: qty * price
        });
    }

    renderPoCart();

    // Reset entry inputs
    $('#entryPoSearchInput').val('').removeData('selected-id').removeData('selected-name').focus();
    $('#entryPoProductSelect').val('');
    $('#entryPoQty').val('');
    $('#entryPoPrice').val('');
    $('#entryPoPriceInfo').text('');
    $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
    $('#mobileSelectedPoBanner').hide();
    $('#mobileSelectedPoText').empty();
}

function syncPoItemsJson() {
    const items = buildPoItemsFromForm();
    let $input = $('#po_items_json');
    if ($input.length === 0) {
        $input = $('<input>', {
            type: 'hidden',
            name: 'items_json',
            id: 'po_items_json'
        }).appendTo('#po-form');
    }
    $input.val(JSON.stringify(items));
}

function renderPoCart() {
    const $tbody = $('#poCartBody');
    const $mobileList = $('#mobilePoCartList');
    $tbody.empty();
    if ($mobileList.length) $mobileList.empty();

    const hasModalKg = poCart.some(it => Number(it.modal_per_kg || 0) > 0);
    $('#poCartTable thead th:nth-child(4)').toggle(hasModalKg);
    $('#poCartTable tfoot tr td').eq(0).attr('colspan', hasModalKg ? 5 : 4);

    if (poCart.length === 0) {
        $('#poCartTable thead th:nth-child(4)').hide();
        $('#poCartTable tfoot tr td').eq(0).attr('colspan', 4);
        $tbody.html('<tr id="emptyPoCartRow"><td colspan="6" class="text-center text-muted py-3">Belum ada produk yang ditambahkan ke PO</td></tr>');
        if ($mobileList.length) {
            $mobileList.html('<div class="text-center text-muted small py-3">Belum ada produk yang ditambahkan ke PO</div>');
        }
        $('#poCartCount').text('0 item');
        $('#total_harga').val('0');
        $('#poTotalSummary').text('Rp 0');
        $('#mobilePoBottomCount').text('0');
        $('#mobilePoChipCount').text('0');
        $('#mobilePoBottomTotal').text('Rp 0');
        $('#mobilePoCartHeaderCount').text('0 Item');
        $('#mobilePoSubmitBtn').prop('disabled', true);
        syncPoItemsJson();
        savePoDraftStorage();
        return;
    }

    $('#poCartCount').text(poCart.length + ' item');
    $('#mobilePoCartHeaderCount').text(poCart.length + ' Item');
    if (!isPoSubmitting) $('#mobilePoSubmitBtn').prop('disabled', false);

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

    poCart.forEach(function (item, index) {
        const modalKgText = item.modal_per_kg ? `Rp ${formatCurrency(item.modal_per_kg)} / kg` : '-';
        const tr = `
            <tr data-index="${index}">
                <td class="txn-cell-title">
                    <div class="fw-bold text-dark">${esc(item.nama_produk)}</div>
                </td>
                <td data-label="Jumlah" class="text-center">
                    <input type="number" class="form-control form-control-sm text-center cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01" style="width: 85px; margin: 0 auto;">
                </td>
                <td data-label="Satuan" class="text-center">
                    <span class="badge bg-light text-dark border">${esc(item.satuan)}</span>
                </td>
                ${hasModalKg ? `<td data-label="Harga Modal/kg" class="text-center text-muted small">${modalKgText}</td>` : ''}
                <td data-label="Harga Satuan" class="text-end">
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm text-end cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_satuan, 0))}" style="width: 110px; display: inline-block;">
                </td>
                <td data-label="Subtotal" class="text-end fw-bold text-primary">
                    Rp ${formatCurrency(item.subtotal)}
                </td>
                <td data-label="Aksi" class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-cart-item-btn" data-index="${index}" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $tbody.append(tr);

        if ($mobileList.length) {
            const konv = parseNumber(item.konversi_satuan, 1);
            const qtyKonv = parseNumber(item.jumlah_konversi, item.jumlah * konv);
            const card = `
                <div class="pos-txn-cart-card">
                    <div class="cart-card-top">
                        <div class="cart-card-info">
                            <div class="cart-card-title">${esc(item.nama_produk)}</div>
                            <div class="cart-card-sub">${item.kode ? 'Kode: ' + esc(item.kode) + ' • ' : ''}Satuan: <strong>${esc(item.satuan)}</strong> (1=${formatQty(konv)} dasar → ${formatQty(qtyKonv)} dasar)</div>
                            ${item.modal_per_kg ? `<div class="cart-card-sub">Modal/kg: Rp ${formatCurrency(item.modal_per_kg)}</div>` : ''}
                        </div>
                        <div class="cart-card-right">
                            <span class="cart-card-subtotal">Rp ${formatCurrency(item.subtotal)}</span>
                            <button type="button" class="cart-card-del remove-cart-item-btn" data-index="${index}" aria-label="Hapus item">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="cart-fields-grid cols-qty-price">
                        <div class="cart-grid-field is-qty">
                            <span>Jumlah</span>
                            <div class="pos-qty-stepper">
                                <button type="button" class="pos-qty-btn" onclick="stepPoCartQty(${index}, -1)" aria-label="Kurangi">-</button>
                                <input type="number" class="cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01">
                                <button type="button" class="pos-qty-btn" onclick="stepPoCartQty(${index}, 1)" aria-label="Tambah">+</button>
                            </div>
                        </div>
                        <label class="cart-grid-field">
                            <span>Harga Satuan PO</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_satuan, 0))}">
                        </label>
                    </div>
                </div>
            `;
            $mobileList.append(card);
        }
    });

    // Attach row events
    $('.cart-qty-input').off('change').on('change', function () {
        const idx = parseInt($(this).data('index'), 10);
        const newQty = parseNumber($(this).val(), 0);
        if (newQty > 0 && poCart[idx]) {
            poCart[idx].jumlah = newQty;
            poCart[idx].jumlah_konversi = newQty * (poCart[idx].konversi_satuan || 1);
            poCart[idx].subtotal = newQty * poCart[idx].harga_satuan;
            renderPoCart();
        }
    });

    $('.cart-price-input').off('change').on('change', function () {
        const idx = parseInt($(this).data('index'), 10);
        const newPrice = parseNumber($(this).val(), 0);
        if (newPrice >= 0 && poCart[idx]) {
            poCart[idx].harga_satuan = newPrice;
            poCart[idx].subtotal = poCart[idx].jumlah * newPrice;
            renderPoCart();
        }
    });

    $('.remove-cart-item-btn').off('click').on('click', function () {
        const idx = parseInt($(this).data('index'), 10);
        poCart.splice(idx, 1);
        renderPoCart();
    });

    calculatePoTotal();
    syncPoItemsJson();
    savePoDraftStorage();
}

function stepPoCartQty(idx, delta) {
    if (!poCart[idx]) return;
    const next = Math.max(0, (parseNumber(poCart[idx].jumlah, 0)) + delta);
    if (next <= 0) {
        poCart.splice(idx, 1);
        renderPoCart();
        return;
    }
    poCart[idx].jumlah = next;
    poCart[idx].jumlah_konversi = next * (poCart[idx].konversi_satuan || 1);
    poCart[idx].subtotal = next * poCart[idx].harga_satuan;
    renderPoCart();
}

function calculatePoTotal() {
    let subtotal = 0;
    poCart.forEach(function (item) {
        subtotal += item.subtotal;
    });

    $('#total_harga').val(formatCurrency(subtotal));
    $('#poTotalSummary').text('Rp ' + formatCurrency(subtotal));

    const itemCount = Array.isArray(poCart) ? poCart.length : 0;
    $('#mobilePoBottomCount').text(itemCount);
    $('#mobilePoChipCount').text(itemCount);
    $('#mobilePoBottomTotal').text('Rp ' + formatCurrency(subtotal));
}

function buildPoItemsFromForm() {
    // Jika keranjang kosong namun form input produk sudah diisi lengkap, otomatis masukkan ke keranjang
    if ((!poCart || poCart.length === 0)) {
        let pId = parseInt($('#entryPoProductSelect').val(), 10);
        if (!pId || isNaN(pId)) pId = parseInt($('#entryPoSearchInput').data('selected-id'), 10);
        if (!pId || isNaN(pId)) pId = parseInt($('#entryPoUnit').data('produk-id'), 10);
        const qty = parseNumber($('#entryPoQty').val(), 0);
        const price = parseNumber($('#entryPoPrice').val(), 0);
        if (pId > 0 && qty > 0 && price > 0) {
            addEntryToCart();
        }
    }

    return poCart.map(function (item) {
        return {
            produk_id: item.produk_id,
            nama_produk: item.nama_produk,
            jumlah: item.jumlah,
            satuan: item.satuan,
            satuan_id: item.satuan_id,
            produk_satuan_id: item.produk_satuan_id,
            konversi_satuan: item.konversi_satuan,
            jumlah_konversi: item.jumlah_konversi,
            harga_satuan: item.harga_satuan,
            subtotal: item.subtotal
        };
    });
}

// Form submission handler untuk PO Barang
$(function () {
    $('#po-form').off('submit.poSubmit').on('submit.poSubmit', function (e) {
        e.preventDefault();

        if (isPoSubmitting) {
            return;
        }

        const items = buildPoItemsFromForm();
        if (!items || items.length === 0) {
            alert('❌ Lengkapi data produk (tambahkan minimal 1 produk ke daftar PO)!');
            $('#entryPoSearchInput').focus();
            return;
        }

        const supplierId = parseInt($('#supplier_id').val(), 10);
        if (!supplierId || supplierId <= 0) {
            alert('❌ Pilih supplier terlebih dahulu!');
            $('#supplier_id').focus();
            return;
        }

        isPoSubmitting = true;
        const $submitBtn = $('#simpan-po-btn');
        $submitBtn.prop('disabled', true);

        syncPoItemsJson();
        const formData = new FormData(this);

        $.ajax({
            url: 'process_po_barang.php',
            type: 'POST',
            dataType: 'json',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function (response) {
                if (response.success) {
                    window.currentPoData = response;
                    clearPoDraftStorage();
                    if (typeof showPrintModal === 'function' && response.po && response.items) {
                        showPrintModal(response.po, response.items);
                    }
                    poCart = [];
                    window.poCart = poCart;
                    renderPoCart();
                    $('#po-form')[0].reset();
                    $('#tanggal_po').val(new Date().toISOString().slice(0, 10));
                    $('#entryPoSearchInput').val('').removeData('selected-id').removeData('selected-name');
                    $('#entryPoProductSelect').val('');
                    $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
                    $('#entryPoPriceInfo').text('');
                    $('#poTotalSummary').text('Rp 0');
                    $('#total_harga').val('0');

                    alert('✅ ' + response.message);
                } else {
                    alert('❌ Error: ' + response.message);
                }
            },
            error: function (xhr) {
                let errorMsg = 'Terjadi kesalahan saat menyimpan PO';
                try {
                    const response = JSON.parse(xhr.responseText);
                    errorMsg = response.message || errorMsg;
                } catch (e) { }
                alert('❌ ' + errorMsg);
            },
            complete: function () {
                isPoSubmitting = false;
                $submitBtn.prop('disabled', false);
            }
        });
    });

    // Mobile catalog bindings for PO Barang
    $(document).on('click', '#mobilePoCatalogGrid .mobile-po-prod-card', function () {
        const prodId = $(this).data('id');
        if (!prodId || !Array.isArray(globalProdukList)) return;
        const p = globalProdukList.find(x => String(x.id) === String(prodId));
        if (!p) return;

        openMobilePoUnitModal(p);
    });

    $(document).on('click', '#btnOpenMobilePoCart', function () {
        setMobilePoView('cart');
    });

    $(document).on('click', '#btnBackToPoCatalog', function () {
        setMobilePoView('catalog');
    });

    $(document).on('click', '#btnMobilePoCloseCart', function () {
        const listTab = document.getElementById('list-tab');
        if (listTab) listTab.click();
        else setMobilePoView('catalog');
    });

    if (window.innerWidth <= 767.98) {
        setMobilePoView('catalog');
        if (typeof fetchPoCatalogPage === 'function') {
            fetchPoCatalogPage({ reset: true, q: '' });
        }
    }

    // Camera Barcode Scanner handler for PO Barang (mobile & desktop)
    $(document).on('click', '#btnScanPoProduct, #btnMobileScanPoProduct', function (e) {
        e.preventDefault();
        if (typeof window.openCameraBarcodeScanner !== 'function') {
            alert('Fitur kamera scanner belum tersedia di halaman ini.');
            return;
        }
        let lastPoScanMatched = false;
        window.openCameraBarcodeScanner({
            title: 'Scan Barcode Produk (PO)',
            allowModeSwitch: true,
            restoreFocusTo: function () {
                if (lastPoScanMatched) return document.getElementById('entryPoQty');
                const mob = document.getElementById('mobilePoCatalogSearch');
                if (mob && mob.offsetParent !== null) return mob;
                return document.getElementById('entryPoSearchInput');
            },
            onScan: async function (barcode, _res, meta) {
                const cleanCode = (barcode || '').trim().toLowerCase();
                if (!cleanCode) return;
                let matched = (globalProdukList || []).find(function (p) {
                    const bCode = (p.kode_bar || '').toLowerCase();
                    const kCode = (p.kode || '').toLowerCase();
                    return bCode === cleanCode || kCode === cleanCode;
                });
                if (!matched) {
                    try {
                        const res = await fetch('api/get_produk_list.php?mode=search&limit=1&barcode=' + encodeURIComponent(barcode.trim()), { cache: 'no-store' });
                        const data = await res.json();
                        if (data && data.success && Array.isArray(data.items) && data.items.length > 0) {
                            matched = data.items[0];
                            upsertPoCatalogCache(matched);
                        }
                    } catch (e) {}
                }

                if (matched) {
                    lastPoScanMatched = true;
                    selectPoProductObj(matched);
                } else {
                    lastPoScanMatched = false;
                    const warn = () => alert('Produk dengan barcode "' + barcode + '" tidak ditemukan dalam daftar produk!');
                    if (meta && typeof meta.runAfterClose === 'function') meta.runAfterClose(warn);
                    else warn();
                }
            }
        });
    });
});

function selectPoProductObj(p) {
    if (!p) return;
    $('#entryPoSearchInput')
        .val(p.nama)
        .data('selected-id', p.id)
        .data('selected-name', p.nama);
    $('#mobileSelectedPoText').html(`<i class="fas fa-check-circle me-1"></i>${$('<div>').text(p.nama).html()}`);
    $('#mobileSelectedPoBanner').css('display', 'flex');
    const $select = $('#entryPoProductSelect');
    if ($select.find(`option[value="${p.id}"]`).length === 0) {
        $select.append(new Option(p.nama, p.id, true, true));
    }
    $select.val(p.id);
    $('#entryPoSuggestions').hide();

    if (typeof loadUnitsForProduct === 'function') {
        loadUnitsForProduct(p.id);
    }

    $('#entryPoQty').val('');
    $('#mobilePoCatalogSearch').val('');
    renderMobilePoCatalog();
    focusMobilePoEl('entryPoQty');
}

function stepPoEntryQty(delta) {
    const el = document.getElementById('entryPoQty');
    if (!el) return;
    const cur = parseFloat(el.value || '0') || 0;
    const next = Math.max(1, cur + delta);
    el.value = String(next);
}

function focusMobilePoEl(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (typeof el.focus === 'function' && (el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA')) {
        setTimeout(() => el.focus(), 200);
    }
}

let poMobileSearchTimer = null;
$(document).on('input', '#mobilePoCatalogSearch', function () {
    const rawVal = $(this).val();
    $('#entryPoSearchInput').val(rawVal);
    const q = rawVal.trim();
    clearTimeout(poMobileSearchTimer);
    poMobileSearchTimer = setTimeout(function () {
        fetchPoCatalogPage({ reset: true, q: q });
    }, 250);
});

$(document).on('click', '#btnPoLoadMoreMobile', function (e) {
    e.preventDefault();
    fetchPoCatalogPage({ reset: false });
});

function setMobilePoView(viewName) {
    const pane = document.getElementById('form-content');
    if (!pane) return;
    pane.setAttribute('data-mobile-po-view', viewName === 'cart' ? 'cart' : 'catalog');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

let activeMobilePoUnitState = null;

function openMobilePoUnitModal(p) {
    if (!p) return;
    const modalEl = document.getElementById('mobilePoUnitModal');
    const titleEl = document.getElementById('mobilePoUnitModalTitle');
    const codeEl = document.getElementById('mobilePoUnitModalCode');
    const errEl = document.getElementById('mobilePoUnitErrorBox');
    const listEl = document.getElementById('mobilePoUnitList');
    const qtyEl = document.getElementById('mobilePoUnitQty');
    const priceEl = document.getElementById('mobilePoUnitPrice');
    const subEl = document.getElementById('mobilePoUnitSubtotal');
    const okBtn = document.getElementById('btnConfirmMobilePoUnit');
    if (!modalEl || !listEl) return;

    if (titleEl) titleEl.textContent = p.nama || '-';
    if (codeEl) codeEl.textContent = (p.kode_bar || p.kode) ? `Kode: ${p.kode_bar || p.kode}` : 'Pilih satuan PO';
    if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
    if (qtyEl) qtyEl.value = '1';
    if (priceEl) priceEl.value = '0';
    if (subEl) subEl.textContent = 'Rp 0';
    if (okBtn) okBtn.disabled = true;
    listEl.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat satuan...</div>';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    $.ajax({
        url: 'api/get_produk_detail.php',
        type: 'GET',
        data: { id: p.id },
        dataType: 'json',
        success: function (data) {
            if (!data || data.error || !Array.isArray(data.satuan_list) || data.satuan_list.length === 0) {
                listEl.innerHTML = '';
                if (errEl) {
                    errEl.textContent = (data && data.error) ? data.error : 'Gagal memuat konfigurasi satuan produk dari server.';
                    errEl.style.display = 'block';
                }
                return;
            }

            const sortedUnits = [...data.satuan_list].sort((a, b) => parseNumber(a.konversi, 1) - parseNumber(b.konversi, 1));
            const smallestName = sortedUnits[0] ? sortedUnits[0].nama_satuan : 'pcs';
            const modalDasar = parseNumber(data.harga_modal, parseNumber(p.harga_modal, 0));
            let selIdx = sortedUnits.findIndex(u => !!u.is_default);
            if (selIdx < 0) selIdx = 0;

            activeMobilePoUnitState = {
                produkId: parseInt(p.id, 10),
                nama: data.nama || p.nama,
                kode: data.kode || p.kode || '',
                modalDasar: modalDasar,
                units: sortedUnits,
                selectedIdx: selIdx,
                smallestName: smallestName
            };

            const updateSub = () => {
                const q = parseNumber(qtyEl ? qtyEl.value : 0, 0);
                const pr = parseNumber(priceEl ? priceEl.value : 0, 0);
                if (subEl) subEl.textContent = 'Rp ' + formatCurrency(q * pr);
            };

            const selectIdx = (idx) => {
                if (!activeMobilePoUnitState) return;
                activeMobilePoUnitState.selectedIdx = idx;
                const u = activeMobilePoUnitState.units[idx];
                const konv = parseNumber(u.konversi, 1);
                const estPrice = Math.round(activeMobilePoUnitState.modalDasar * konv);
                if (priceEl) priceEl.value = String(estPrice > 0 ? estPrice : Math.round(activeMobilePoUnitState.modalDasar));
                listEl.querySelectorAll('.mobile-po-unit-card').forEach((c, cIdx) => c.classList.toggle('is-selected', cIdx === idx));
                updateSub();
            };

            const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
            listEl.innerHTML = sortedUnits.map((u, idx) => {
                const konv = parseNumber(u.konversi, 1);
                const estPrice = Math.round(modalDasar * konv);
                const konvDesc = (idx === 0 && konv === 1) ? 'Satuan terkecil (dasar)' : `1 ${esc(u.nama_satuan)} = ${formatQty(konv)} ${esc(smallestName)}`;
                return `
                    <div class="mobile-po-unit-card ${idx === selIdx ? 'is-selected' : ''}" data-unit-idx="${idx}">
                        <div>
                            <div class="fw-bold text-dark">${esc(u.nama_satuan)} ${u.is_default ? '<span class="badge bg-primary-subtle text-primary ms-1" style="font-size:10px;">Default</span>' : ''}</div>
                            <div class="small text-muted">${konvDesc}</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-primary small">Rp ${formatCurrency(estPrice)}</div>
                            <div class="text-muted" style="font-size:11px;">per ${esc(u.nama_satuan)}</div>
                        </div>
                    </div>
                `;
            }).join('');

            listEl.querySelectorAll('.mobile-po-unit-card').forEach(card => {
                card.addEventListener('click', function () {
                    const idx = parseInt(this.getAttribute('data-unit-idx'), 10);
                    if (!isNaN(idx)) selectIdx(idx);
                });
            });

            if (qtyEl) qtyEl.oninput = updateSub;
            if (priceEl) priceEl.oninput = updateSub;

            selectIdx(selIdx);
            if (okBtn) okBtn.disabled = false;
        },
        error: function () {
            listEl.innerHTML = '';
            if (errEl) {
                errEl.textContent = 'Gagal memuat satuan produk dari server. Periksa koneksi lalu coba lagi.';
                errEl.style.display = 'block';
            }
        }
    });
}

$(document).on('click', '#btnConfirmMobilePoUnit', function () {
    if (!activeMobilePoUnitState) return;
    const u = activeMobilePoUnitState.units[activeMobilePoUnitState.selectedIdx];
    const errEl = document.getElementById('mobilePoUnitErrorBox');
    const qtyEl = document.getElementById('mobilePoUnitQty');
    const priceEl = document.getElementById('mobilePoUnitPrice');

    const qty = parseNumber(qtyEl ? qtyEl.value : 0, 0);
    const price = parseNumber(priceEl ? priceEl.value : -1, -1);

    if (!u || !u.nama_satuan) {
        if (errEl) { errEl.textContent = 'Pilih satuan terlebih dahulu.'; errEl.style.display = 'block'; }
        return;
    }
    if (qty <= 0) {
        if (errEl) { errEl.textContent = 'Jumlah PO harus lebih dari 0.'; errEl.style.display = 'block'; }
        if (qtyEl) qtyEl.focus();
        return;
    }
    if (price < 0) {
        if (errEl) { errEl.textContent = 'Harga satuan PO tidak boleh negatif.'; errEl.style.display = 'block'; }
        if (priceEl) priceEl.focus();
        return;
    }

    const konv = parseNumber(u.konversi, 1);
    const satuan = u.nama_satuan;
    const satuanId = u.satuan_id ? parseInt(u.satuan_id, 10) : null;
    const psId = u.produk_satuan_id ? parseInt(u.produk_satuan_id, 10) : 0;

    const existingIndex = poCart.findIndex(item =>
        parseInt(item.produk_id, 10) === activeMobilePoUnitState.produkId &&
        String(item.satuan || '') === String(satuan)
    );

    if (existingIndex !== -1) {
        poCart[existingIndex].jumlah += qty;
        poCart[existingIndex].jumlah_konversi = poCart[existingIndex].jumlah * konv;
        poCart[existingIndex].harga_satuan = price;
        poCart[existingIndex].subtotal = poCart[existingIndex].jumlah * price;
    } else {
        const kg = extractKgFromName(activeMobilePoUnitState.nama);
        poCart.push({
            produk_id: activeMobilePoUnitState.produkId,
            nama_produk: activeMobilePoUnitState.nama,
            kode: activeMobilePoUnitState.kode,
            jumlah: qty,
            satuan: satuan,
            satuan_id: satuanId,
            produk_satuan_id: psId,
            konversi_satuan: konv,
            jumlah_konversi: qty * konv,
            harga_satuan: price,
            modal_per_kg: (kg && kg > 0) ? (activeMobilePoUnitState.modalDasar / kg) : 0,
            subtotal: qty * price
        });
    }

    renderPoCart();

    const modalEl = document.getElementById('mobilePoUnitModal');
    if (modalEl && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    }

    $('#mobilePoCatalogSearch').val('');
    $('#entryPoSearchInput').val('');
    if (typeof fetchPoCatalogPage === 'function') {
        fetchPoCatalogPage({ reset: true, q: '' });
    }
    setMobilePoView('catalog');
});

function renderMobilePoCatalog() {
    const wrap = document.getElementById('mobilePoCatalogWrap');
    const grid = document.getElementById('mobilePoCatalogGrid');
    const countEl = document.getElementById('mobilePoCatalogCount');
    if (!grid) return;

    if (wrap) wrap.style.display = 'block';

    const items = poCatalogState.items || [];
    if (countEl) countEl.textContent = String(poCatalogState.total || items.length);

    if (items.length === 0) {
        if (poCatalogState.isLoading) {
            grid.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat katalog produk...</div>';
        } else if (poCatalogState.error) {
            const safeErr = String(poCatalogState.error).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
            grid.innerHTML = `<div class="alert alert-danger py-2 px-3 small mb-0"><i class="fas fa-exclamation-triangle me-1"></i> ${safeErr}</div>`;
        } else {
            grid.innerHTML = '<div class="text-center text-muted small py-3">Produk tidak ditemukan</div>';
        }
        return;
    }

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    let html = items.map(p => {
        const modal = parseNumber(p.harga_modal, 0);
        const code = p.kode_bar || p.kode || '';
        const unit = p.satuan_default || 'pcs';
        return `
            <button type="button" class="mobile-po-prod-card" data-id="${esc(p.id)}">
                <div>
                    <div class="fw-semibold text-dark text-truncate">${esc(p.nama)}</div>
                    <div class="small text-muted">${code ? esc(code) + ' • ' : ''}Satuan: <strong>${esc(unit)}</strong></div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold text-primary small">${modal > 0 ? 'Rp ' + formatCurrency(modal) : 'Modal -'}</div>
                    <span class="badge bg-light text-secondary border mt-1"><i class="fas fa-plus me-1"></i>Pilih</span>
                </div>
            </button>
        `;
    }).join('');

    if (poCatalogState.isLoading) {
        html += '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
    } else if (poCatalogState.hasMore) {
        html += `<button type="button" class="btn btn-sm btn-outline-primary w-100 mt-1" id="btnPoLoadMoreMobile">Muat lebih banyak (${items.length}/${poCatalogState.total})</button>`;
    }

    grid.innerHTML = html;
}
