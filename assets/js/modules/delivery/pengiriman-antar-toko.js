/**
 * Module untuk PENGIRIMAN ANTAR TOKO
 * Layout & UX selaras dengan Form Pembelian Baru
 * Mendukung Auto-suggest produk, keranjang interaktif, pengurangan stok otomatis, dan filter realtime
 */

var deliveryCart = window.deliveryCart || [];
var globalDeliveryProdukList = window.globalDeliveryProdukList || [];
var isPengirimanSubmitting = false;
var deliveryDraftReady = false;
window.deliveryCart = deliveryCart;
window.globalDeliveryProdukList = globalDeliveryProdukList;
window.isPengirimanSubmitting = isPengirimanSubmitting;

function getDeliveryDraftUserScope() {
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

const DELIVERY_DRAFT_STORAGE_KEY = 'pos_draft_pengiriman_' + getDeliveryDraftUserScope();

function updateDeliveryDraftBanner() {
    const banner = document.getElementById('deliveryDraftBanner');
    const textEl = document.getElementById('deliveryDraftBannerText');
    if (!banner) return;
    if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
        if (textEl) {
            textEl.textContent = `Draft pengiriman antar toko belum diselesaikan (${deliveryCart.length} item di keranjang).`;
        }
        banner.style.display = 'flex';
    } else {
        banner.style.display = 'none';
    }
}

function getSelectedDeliveryPriceMethod() {
    const val = String($('input[name="metode_harga"]:checked').val() || 'harga_modal').trim();
    return val === 'harga_jual' ? 'harga_jual' : 'harga_modal';
}

function getDeliveryOngkosKirim() {
    const raw = parseNumber($('#ongkos_kirim').val(), 0);
    return raw > 0 ? raw : 0;
}

let activeDeliveryPriceMethod = 'harga_modal';

function saveDeliveryDraftStorage() {
    try {
        const ongkos = getDeliveryOngkosKirim();
        const metode = getSelectedDeliveryPriceMethod();
        if ((!Array.isArray(deliveryCart) || deliveryCart.length === 0) && ongkos <= 0 && metode === 'harga_modal') {
            localStorage.removeItem(DELIVERY_DRAFT_STORAGE_KEY);
            updateDeliveryDraftBanner();
            return;
        }
        const payload = {
            cart: deliveryCart,
            toko_asal: ($('#toko_asal').val() || ''),
            toko_tujuan: ($('#toko_tujuan').val() || ''),
            tanggal_pengiriman: ($('#tanggal_pengiriman').val() || ''),
            metode_harga: metode,
            ongkos_kirim: ongkos,
            keterangan: ($('#keterangan').val() || ''),
            updatedAt: new Date().toISOString()
        };
        localStorage.setItem(DELIVERY_DRAFT_STORAGE_KEY, JSON.stringify(payload));
        updateDeliveryDraftBanner();
    } catch (e) {
        console.warn('Gagal menyimpan draft pengiriman:', e);
    }
}

function loadDeliveryDraftStorage() {
    try {
        const raw = localStorage.getItem(DELIVERY_DRAFT_STORAGE_KEY);
        if (!raw) {
            updateDeliveryDraftBanner();
            return;
        }
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
            if (parsed.metode_harga === 'harga_jual' || parsed.metode_harga === 'harga_modal') {
                $('input[name="metode_harga"][value="' + parsed.metode_harga + '"]').prop('checked', true);
                activeDeliveryPriceMethod = parsed.metode_harga;
            }
            if (parsed.ongkos_kirim !== undefined && parsed.ongkos_kirim !== null) {
                const okVal = Math.max(0, parseNumber(parsed.ongkos_kirim, 0));
                $('#ongkos_kirim').val(okVal);
            }
            if (typeof parsed.toko_asal === 'string' && parsed.toko_asal !== '') $('#toko_asal').val(parsed.toko_asal);
            if (typeof parsed.toko_tujuan === 'string' && parsed.toko_tujuan !== '') $('#toko_tujuan').val(parsed.toko_tujuan);
            if (typeof parsed.tanggal_pengiriman === 'string' && parsed.tanggal_pengiriman !== '') $('#tanggal_pengiriman').val(parsed.tanggal_pengiriman);
            if (typeof parsed.keterangan === 'string' && parsed.keterangan !== '') $('#keterangan').val(parsed.keterangan);
            if (Array.isArray(parsed.cart) && parsed.cart.length > 0) {
                deliveryCart = parsed.cart;
                window.deliveryCart = deliveryCart;
                renderDeliveryCart();
            } else {
                calculateDeliveryTotal();
            }
        }
        updateDeliveryDraftBanner();
    } catch (e) {
        console.warn('Gagal memulihkan draft pengiriman:', e);
        updateDeliveryDraftBanner();
    }
}

                            function discardDeliveryDraft() {
                                const doReset = function () {
                                    deliveryCart = [];
                                    window.deliveryCart = deliveryCart;
                                    clearDeliveryDraftStorage();
                                    renderDeliveryCart();
                                    if ($('#pengiriman-form').length && $('#pengiriman-form')[0]) {
                                        $('#pengiriman-form')[0].reset();
                                    }
                                    if (typeof defaultTokoAsal === 'string' && defaultTokoAsal.trim() !== '') {
                                        $('#toko_asal').val(defaultTokoAsal);
                                    }
                                    $('#metode_harga_modal').prop('checked', true);
                                    activeDeliveryPriceMethod = 'harga_modal';
                                    $('#ongkos_kirim').val('0');
                                    $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
                                    calculateDeliveryTotal();
                                    $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name');
                                    $('#entryDeliveryProductSelect').val('');
                                    $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                                    $('#entryDeliveryStockInfo').text('');
                                    $('#entryDeliveryPriceInfo').text('');
                                    $('#mobileSelectedDeliveryBanner').hide();
                                    $('#mobileSelectedDeliveryText').empty();
                                };

                                if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                    const ask = (message, options) => {
                                        if (typeof showConfirmDialog === 'function') {
                                            return showConfirmDialog(message, options);
                                        }
                                        return Promise.resolve(confirm(message));
                                    };
                                    ask(`Batalkan pengiriman dan hapus draft keranjang (${deliveryCart.length} item)?`, {
                                        title: 'Konfirmasi Batal Transaksi',
                                        confirmText: 'Ya, Hapus Draft',
                                        tone: 'danger'
                                    }).then(function (confirmed) {
                                        if (confirmed) doReset();
                                    });
                                } else {
                                    calculateDeliveryTotal();
                                    doReset();
                                }
                            }
                            updateDeliveryDraftBanner();
                        } catch (e) {
                            console.warn('Gagal memulihkan draft pengiriman:', e);
                            updateDeliveryDraftBanner();

                            window.saveDeliveryDraftStorage = saveDeliveryDraftStorage;
                            window.clearDeliveryDraftStorage = clearDeliveryDraftStorage;
                            window.discardDeliveryDraft = discardDeliveryDraft;

                            function parseNumber(value, fallback = 0) {
                                const parsed = parseFloat(value);
                                return Number.isFinite(parsed) ? parsed : fallback;
                            }
                        }

                        function clearDeliveryDraftStorage() {
                            try {
                                localStorage.removeItem(DELIVERY_DRAFT_STORAGE_KEY);
                                updateDeliveryDraftBanner();
                            } catch (e) {
                                console.warn('Gagal menghapus draft pengiriman:', e);
                                function formatNumber(value) {
                                    return new Intl.NumberFormat('id-ID', {
                                        minimumFractionDigits: 0,
                                        maximumFractionDigits: 2
                                    }).format(value);
                                }
                            }

                            function discardDeliveryDraft() {
                                const doReset = function () {
                                    deliveryCart = [];
                                    window.deliveryCart = deliveryCart;
                                    clearDeliveryDraftStorage();
                                    renderDeliveryCart();
                                    if ($('#pengiriman-form').length && $('#pengiriman-form')[0]) {
                                        $('#pengiriman-form')[0].reset();
                                    }
                                    if (typeof defaultTokoAsal === 'string' && defaultTokoAsal.trim() !== '') {
                                        $('#toko_asal').val(defaultTokoAsal);
                                    }
                                    $('#metode_harga_modal').prop('checked', true);
                                    activeDeliveryPriceMethod = 'harga_modal';
                                    $('#ongkos_kirim').val('0');
                                    $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
                                    calculateDeliveryTotal();
                                    $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name');
                                    $('#entryDeliveryProductSelect').val('');
                                    $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                                    $('#entryDeliveryStockInfo').text('');
                                    $('#entryDeliveryPriceInfo').text('');
                                    $('#mobileSelectedDeliveryBanner').hide();
                                    $('#mobileSelectedDeliveryText').empty();
                                };
                                function formatCurrency(value) {
                                    return new Intl.NumberFormat('id-ID', {
                                        minimumFractionDigits: 0,
                                        maximumFractionDigits: 0
                                    }).format(value);
                                }

                                if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                    const ask = (message, options) => {
                                        if (typeof showConfirmDialog === 'function') {
                                            return showConfirmDialog(message, options);
                                        }
                                        return Promise.resolve(confirm(message));
                                    };
                                    ask(`Batalkan pengiriman dan hapus draft keranjang (${deliveryCart.length} item)?`, {
                                        title: 'Konfirmasi Batal Transaksi',
                                        confirmText: 'Ya, Hapus Draft',
                                        tone: 'danger'
                                    }).then(function (confirmed) {
                                        if (confirmed) doReset();
                                    });
                                } else {
                                    doReset();
                                    function extractKgFromName(productName) {
                                        const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
                                        return match ? parseFloat(match[1]) : null;
                                    }
                                }

                                window.saveDeliveryDraftStorage = saveDeliveryDraftStorage;
                                window.clearDeliveryDraftStorage = clearDeliveryDraftStorage;
                                window.discardDeliveryDraft = discardDeliveryDraft;
                                const deliveryCatalogState = {
                                    items: [],
                                    q: '',
                                    limit: 25,
                                    offset: 0,
                                    total: 0,
                                    hasMore: false,
                                    isLoading: false,
                                    seq: 0
                                };
                                let deliverySearchTimer = null;
                                let deliverySearchController = null;

                                function parseNumber(value, fallback = 0) {
                                    const parsed = parseFloat(value);
                                    return Number.isFinite(parsed) ? parsed : fallback;
                                }
                                function upsertDeliveryCatalogCache(p) {
                                    if (!p || !p.id) return;
                                    if (!Array.isArray(globalDeliveryProdukList)) globalDeliveryProdukList = [];
                                    const idx = globalDeliveryProdukList.findIndex(x => Number(x.id) === Number(p.id));
                                    if (idx >= 0) globalDeliveryProdukList[idx] = p;
                                    else globalDeliveryProdukList.push(p);
                                    window.globalDeliveryProdukList = globalDeliveryProdukList;

                                    function formatNumber(value) {
                                        return new Intl.NumberFormat('id-ID', {
                                            minimumFractionDigits: 0,
                                            maximumFractionDigits: 2
                                        }).format(value);
                                    }

                                    function formatCurrency(value) {
                                        return new Intl.NumberFormat('id-ID', {
                                            minimumFractionDigits: 0,
                                            maximumFractionDigits: 0
                                        }).format(value);
                                    }

                                    function extractKgFromName(productName) {
                                        const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
                                        return match ? parseFloat(match[1]) : null;
                                    }

                                    const deliveryCatalogState = {
                                        items: [],
                                        q: '',
                                        limit: 25,
                                        offset: 0,
                                        total: 0,
                                        hasMore: false,
                                        isLoading: false,
                                        seq: 0
                                    };
                                    let deliverySearchTimer = null;
                                    let deliverySearchController = null;

                                    function upsertDeliveryCatalogCache(p) {
                                        if (!p || !p.id) return;
                                        if (!Array.isArray(globalDeliveryProdukList)) globalDeliveryProdukList = [];
                                        const idx = globalDeliveryProdukList.findIndex(x => Number(x.id) === Number(p.id));
                                        if (idx >= 0) globalDeliveryProdukList[idx] = p;
                                        else globalDeliveryProdukList.push(p);
                                        window.globalDeliveryProdukList = globalDeliveryProdukList;

                                        const $select = $('#entryDeliveryProductSelect');
                                        if ($select.length > 0 && $select.find(`option[value="${p.id}"]`).length === 0) {
                                            $select.append(
                                                $('<option>', { value: p.id, text: p.nama + (p.kode ? ' (' + p.kode + ')' : '') })
                                                    .attr('data-name', p.nama)
                                                    .attr('data-kode', p.kode || '')
                                                    .attr('data-modal', parseNumber(p.harga_modal, 0))
                                            );
                                            const $select = $('#entryDeliveryProductSelect');
                                            if ($select.length > 0 && $select.find(`option[value="${p.id}"]`).length === 0) {
                                                $select.append(
                                                    $('<option>', { value: p.id, text: p.nama + (p.kode ? ' (' + p.kode + ')' : '') })
                                                        .attr('data-name', p.nama)
                                                        .attr('data-kode', p.kode || '')
                                                        .attr('data-modal', parseNumber(p.harga_modal, 0))
                                                );
                                            }
                                        }
                                    }

                                    async function fetchDeliveryCatalogPage(opts) {
                                        const options = opts || {};
                                        const isReset = !!options.reset;
                                        if (options.q !== undefined) deliveryCatalogState.q = String(options.q || '').trim();
                                        async function fetchDeliveryCatalogPage(opts) {
                                            const options = opts || {};
                                            const isReset = !!options.reset;
                                            if (options.q !== undefined) deliveryCatalogState.q = String(options.q || '').trim();

                                            if (!isReset && (!deliveryCatalogState.hasMore || deliveryCatalogState.isLoading)) {
                                                return deliveryCatalogState.items;
                                            }
                                            if (isReset) {
                                                deliveryCatalogState.offset = 0;
                                                deliveryCatalogState.items = [];
                                                deliveryCatalogState.hasMore = true;
                                                if (deliverySearchController && typeof deliverySearchController.abort === 'function') {
                                                    deliverySearchController.abort();
                                                    if (!isReset && (!deliveryCatalogState.hasMore || deliveryCatalogState.isLoading)) {
                                                        return deliveryCatalogState.items;
                                                    }
                                                }
                                                if (isReset) {
                                                    deliveryCatalogState.offset = 0;
                                                    deliveryCatalogState.items = [];
                                                    deliveryCatalogState.hasMore = true;
                                                    if (deliverySearchController && typeof deliverySearchController.abort === 'function') {
                                                        deliverySearchController.abort();
                                                    }
                                                }

                                                deliveryCatalogState.isLoading = true;
                                                const reqSeq = ++deliveryCatalogState.seq;
                                                deliverySearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;
                                                deliveryCatalogState.isLoading = true;
                                                const reqSeq = ++deliveryCatalogState.seq;
                                                deliverySearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;

                                                const params = new URLSearchParams({
                                                    mode: 'search',
                                                    limit: String(deliveryCatalogState.limit),
                                                    offset: String(deliveryCatalogState.offset),
                                                    q: deliveryCatalogState.q
                                                });
                                                const params = new URLSearchParams({
                                                    mode: 'search',
                                                    limit: String(deliveryCatalogState.limit),
                                                    offset: String(deliveryCatalogState.offset),
                                                    q: deliveryCatalogState.q
                                                });

                                                try {
                                                    const fetchOpts = { cache: 'no-store' };
                                                    if (deliverySearchController) fetchOpts.signal = deliverySearchController.signal;
                                                    const res = await fetch('api/get_produk_list.php?' + params.toString(), fetchOpts);
                                                    const data = await res.json();
                                                    if (reqSeq !== deliveryCatalogState.seq) return deliveryCatalogState.items;
                                                    if (data && data.success && Array.isArray(data.items)) {
                                                        const seen = new Set(deliveryCatalogState.items.map(x => String(x.id)));
                                                        data.items.forEach(p => {
                                                            upsertDeliveryCatalogCache(p);
                                                            if (!seen.has(String(p.id))) {
                                                                seen.add(String(p.id));
                                                                deliveryCatalogState.items.push(p);
                                                            }
                                                        });
                                                        deliveryCatalogState.offset = typeof data.next_offset === 'number' ? data.next_offset : deliveryCatalogState.items.length;
                                                        deliveryCatalogState.total = typeof data.total === 'number' ? data.total : deliveryCatalogState.items.length;
                                                        deliveryCatalogState.hasMore = !!data.has_more;
                                                        try {
                                                            const fetchOpts = { cache: 'no-store' };
                                                            if (deliverySearchController) fetchOpts.signal = deliverySearchController.signal;
                                                            const res = await fetch('api/get_produk_list.php?' + params.toString(), fetchOpts);
                                                            const data = await res.json();
                                                            if (reqSeq !== deliveryCatalogState.seq) return deliveryCatalogState.items;
                                                            if (data && data.success && Array.isArray(data.items)) {
                                                                const seen = new Set(deliveryCatalogState.items.map(x => String(x.id)));
                                                                data.items.forEach(p => {
                                                                    upsertDeliveryCatalogCache(p);
                                                                    if (!seen.has(String(p.id))) {
                                                                        seen.add(String(p.id));
                                                                        deliveryCatalogState.items.push(p);
                                                                    }
                                                                });
                                                                deliveryCatalogState.offset = typeof data.next_offset === 'number' ? data.next_offset : deliveryCatalogState.items.length;
                                                                deliveryCatalogState.total = typeof data.total === 'number' ? data.total : deliveryCatalogState.items.length;
                                                                deliveryCatalogState.hasMore = !!data.has_more;
                                                            }
                                                        } catch (err) {
                                                            if (err && err.name === 'AbortError') return deliveryCatalogState.items;
                                                        } finally {
                                                            if (reqSeq === deliveryCatalogState.seq) {
                                                                deliveryCatalogState.isLoading = false;
                                                                renderMobileDeliveryCatalog();
                                                            }
                                                        }
                                                    } catch (err) {
                                                        if (err && err.name === 'AbortError') return deliveryCatalogState.items;
                                                    } finally {
                                                        if (reqSeq === deliveryCatalogState.seq) {
                                                            deliveryCatalogState.isLoading = false;
                                                            renderMobileDeliveryCatalog();
                                                        }
                                                        return deliveryCatalogState.items;
                                                    }
                                                    return deliveryCatalogState.items;
                                                }

        function fetchDeliveryProdukList() {
                                                    if (deliveryCatalogState.items.length > 0) {
                                                        return Promise.resolve(deliveryCatalogState.items);
                                                    }
                                                    return fetchDeliveryCatalogPage({ reset: true, q: '' });
                                                }

                                                $(document).ready(function () {
                                                    console.log('Pengiriman Antar Toko JS loaded');

                                                    // Auto open list tab if url parameter tab=list
                                                    const urlParams = new URLSearchParams(window.location.search);
                                                    if (urlParams.get('tab') === 'list') {
                                                        const listTabBtn = document.getElementById('list-tab');
                                                        if (listTabBtn) {
                                                            const tab = new bootstrap.Tab(listTabBtn);
                                                            tab.show();
                                                            function fetchDeliveryProdukList() {
                                                                if (deliveryCatalogState.items.length > 0) {
                                                                    return Promise.resolve(deliveryCatalogState.items);
                                                                }
                                                                return fetchDeliveryCatalogPage({ reset: true, q: '' });
                                                            }

                                                            // Pulihkan draft pengiriman lokal per akun jika tersedia
                                                            loadDeliveryDraftStorage();
                                                            $(document).ready(function () {
                                                                console.log('Pengiriman Antar Toko JS loaded');

                                                                // Simpan perubahan header ke draft jika keranjang berisi
                                                                $('#toko_asal, #toko_tujuan, #tanggal_pengiriman, #keterangan').on('input change', function () {
                                                                    if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                                                        saveDeliveryDraftStorage();
                                                                        // Auto open list tab if url parameter tab=list
                                                                        const urlParams = new URLSearchParams(window.location.search);
                                                                        if (urlParams.get('tab') === 'list') {
                                                                            const listTabBtn = document.getElementById('list-tab');
                                                                            if (listTabBtn) {
                                                                                const tab = new bootstrap.Tab(listTabBtn);
                                                                                tab.show();
                                                                            }
                                                                        }
                                                                    });

                                                                // Ongkos kirim perubahan
                                                                $('#ongkos_kirim').on('input change', function () {
                                                                    const val = parseNumber($(this).val(), 0);
                                                                    if (val < 0) {
                                                                        $(this).val('0');
                                                                    }
                                                                    calculateDeliveryTotal();
                                                                    saveDeliveryDraftStorage();
                                                                });
                                                                // Pulihkan draft pengiriman lokal per akun jika tersedia
                                                                loadDeliveryDraftStorage();

                                                                // Pilihan metode harga (Harga Modal / Harga Jual)
                                                                $('input[name="metode_harga"]').on('change', function () {
                                                                    const nextMethod = getSelectedDeliveryPriceMethod();
                                                                    if (nextMethod === activeDeliveryPriceMethod) return;
                                                                    const prevMethod = activeDeliveryPriceMethod;

                                                                    const applyMethodChange = function () {
                                                                        activeDeliveryPriceMethod = nextMethod;
                                                                        // Simpan perubahan header ke draft jika keranjang berisi
                                                                        $('#toko_asal, #toko_tujuan, #tanggal_pengiriman, #keterangan').on('input change', function () {
                                                                            if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                                                                recalculateCartForPriceMethod(nextMethod);
                                                                                saveDeliveryDraftStorage();
                                                                            }
                                                                            if ($('#entryDeliveryUnit').data('produk-id')) {
                                                                                updateUnitStockAndPrice();
                                                                            });

                                                                        // Ongkos kirim perubahan
                                                                        $('#ongkos_kirim').on('input change', function () {
                                                                            const val = parseNumber($(this).val(), 0);
                                                                            if (val < 0) {
                                                                                $(this).val('0');
                                                                            }
                                                                            calculateDeliveryTotal();
                                                                            saveDeliveryDraftStorage();
                                                                        };
                                                                    });

                                                                if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                                                    const label = nextMethod === 'harga_jual' ? 'Harga Jual' : 'Harga Modal';
                                                                    const ask = (message, options) => {
                                                                        if (typeof showConfirmDialog === 'function') {
                                                                            return showConfirmDialog(message, options);
                                                                            // Pilihan metode harga (Harga Modal / Harga Jual)
                                                                            $('input[name="metode_harga"]').on('change', function () {
                                                                                const nextMethod = getSelectedDeliveryPriceMethod();
                                                                                if (nextMethod === activeDeliveryPriceMethod) return;
                                                                                const prevMethod = activeDeliveryPriceMethod;

                                                                                const applyMethodChange = function () {
                                                                                    activeDeliveryPriceMethod = nextMethod;
                                                                                    if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                                                                        recalculateCartForPriceMethod(nextMethod);
                                                                                    }
                                                                                    return Promise.resolve(confirm(message));
                                                                                    if ($('#entryDeliveryUnit').data('produk-id')) {
                                                                                        updateUnitStockAndPrice();
                                                                                    }
                                                                                    saveDeliveryDraftStorage();
                                                                                };
                                                                                ask(`Ganti metode harga menjadi ${label}? Harga seluruh item di keranjang akan dihitung ulang.`, {
                                                                                    title: 'Konfirmasi Ubah Metode Harga',
                                                                                    confirmText: 'Ya, Hitung Ulang',
                                                                                    tone: 'warning'
                                                                                }).then(function (confirmed) {
                                                                                    if (confirmed) {
                                                                                        applyMethodChange();
                                                                                    } else {
                                                                                        $('input[name="metode_harga"][value="' + prevMethod + '"]').prop('checked', true);
                                                                                    }
                                                                                });
                                                                            } else {
                                                                                applyMethodChange();
                                                                            }
            });

                                                            // Load initial 25 products (no full-table load)
                                                            fetchDeliveryCatalogPage({ reset: true, q: '' });
                                                            if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                                                                const label = nextMethod === 'harga_jual' ? 'Harga Jual' : 'Harga Modal';
                                                                const ask = (message, options) => {
                                                                    if (typeof showConfirmDialog === 'function') {
                                                                        return showConfirmDialog(message, options);
                                                                    }
                                                                    return Promise.resolve(confirm(message));
                                                                };
                                                                ask(`Ganti metode harga menjadi ${label}? Harga seluruh item di keranjang akan dihitung ulang.`, {
                                                                    title: 'Konfirmasi Ubah Metode Harga',
                                                                    confirmText: 'Ya, Hitung Ulang',
                                                                    tone: 'warning'
                                                                }).then(function (confirmed) {
                                                                    if (confirmed) {
                                                                        applyMethodChange();
                                                                    } else {
                                                                        $('input[name="metode_harga"][value="' + prevMethod + '"]').prop('checked', true);
                                                                    }
                                                                });
                                                            } else {
                                                                applyMethodChange();
                                                            }
                                                        });

                                                // Setup autocomplete toko asal dan tujuan
                                                setupTokoAutocomplete();
                                                // Load initial 25 products (no full-table load)
                                                fetchDeliveryCatalogPage({ reset: true, q: '' });

                                                // Setup typeahead search for product entry
                                                setupProductTypeahead();
                                                // Setup autocomplete toko asal dan tujuan
                                                setupTokoAutocomplete();

                                                // Event Add to Cart
                                                $('#entryDeliveryAddBtn').on('click', function (e) {
                                                    e.preventDefault();
                                                    addEntryToCart();
                                                });
                                                // Setup typeahead search for product entry
                                                setupProductTypeahead();

                                                // Enter key shortcuts
                                                $('#entryDeliverySearchInput, #entryDeliveryQty, #entryDeliveryPrice').on('keypress', function (e) {
                                                    if (e.which === 13) {
                                                        // Event Add to Cart
                                                        $('#entryDeliveryAddBtn').on('click', function (e) {
                                                            e.preventDefault();
                                                            if (this.id === 'entryDeliverySearchInput') {
                                                                $('#entryDeliveryQty').focus();
                                                            } else if (this.id === 'entryDeliveryQty') {
                                                                $('#entryDeliveryPrice').focus();
                                                            } else {
                                                                addEntryToCart();
                                                                addEntryToCart();
                                                            });

                                                        // Enter key shortcuts
                                                        $('#entryDeliverySearchInput, #entryDeliveryQty, #entryDeliveryPrice').on('keypress', function (e) {
                                                            if (e.which === 13) {
                                                                e.preventDefault();
                                                                if (this.id === 'entryDeliverySearchInput') {
                                                                    $('#entryDeliveryQty').focus();
                                                                } else if (this.id === 'entryDeliveryQty') {
                                                                    $('#entryDeliveryPrice').focus();
                                                                } else {
                                                                    addEntryToCart();
                                                                }
                                                            }
                                                        }
            });
                                            });

            const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history_' + getDeliveryDraftUserScope();

                                                    ask('Apakah Anda yakin ingin menghapus pengiriman ini?', {
                                                        title: 'Konfirmasi Hapus',
                                                        confirmText: 'Ya, Hapus',
                                                        tone: 'danger'
                                                    }).then((confirmed) => {
                                                        if (!confirmed) return;
                                                        window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
                                                        ask('Apakah Anda yakin ingin menghapus pengiriman ini?', {
                                                            title: 'Konfirmasi Hapus',
                                                            confirmText: 'Ya, Hapus',
                                                            tone: 'danger'
                                                        }).then((confirmed) => {
                                                            if (!confirmed) return;
                                                            window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
                                                        });
                                                    });
                                                });

                                                // Client-side quick filter on Pengiriman table
                                                $('#searchPengirimanTable').on('input', function () {
                                                    const q = $(this).val().toLowerCase().trim();
                                                    $('#pengirimanMainTable tbody tr').each(function () {
                                                        const text = $(this).text().toLowerCase();
                                                        if (!q || text.indexOf(q) !== -1) {
                                                            $(this).show();
                                                        } else {
                                                            $(this).hide();
                                                        }
                                                        // Client-side quick filter on Pengiriman table
                                                        $('#searchPengirimanTable').on('input', function () {
                                                            const q = $(this).val().toLowerCase().trim();
                                                            $('#pengirimanMainTable tbody tr').each(function () {
                                                                const text = $(this).text().toLowerCase();
                                                                if (!q || text.indexOf(q) !== -1) {
                                                                    $(this).show();
                                                                } else {
                                                                    $(this).hide();
                                                                }
                                                            });
                                                        });
                                                    });

                                                    $('#btnClearSearchPengiriman').on('click', function () {
                                                        $('#searchPengirimanTable').val('').trigger('input');
                                                    });
                                                    $('#btnClearSearchPengiriman').on('click', function () {
                                                        $('#searchPengirimanTable').val('').trigger('input');
                                                    });

                                                    // Validasi toko asal & tujuan beda
                                                    $('#toko_asal, #toko_tujuan').on('input change', function () {
                                                        const tokoAsal = ($('#toko_asal').val() || '').trim();
                                                        const tokoTujuan = ($('#toko_tujuan').val() || '').trim();
                                                        if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
                                                            alert('Toko asal dan toko tujuan harus berbeda!');
                                                            $(this).val('').focus();
                                                        }
                                                        // Validasi toko asal & tujuan beda
                                                        $('#toko_asal, #toko_tujuan').on('input change', function () {
                                                            const tokoAsal = ($('#toko_asal').val() || '').trim();
                                                            const tokoTujuan = ($('#toko_tujuan').val() || '').trim();
                                                            if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
                                                                alert('Toko asal dan toko tujuan harus berbeda!');
                                                                $(this).val('').focus();
                                                            }
                                                        });
                                                    });
                                                });

                                                const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history_' + getDeliveryDraftUserScope();
                                                const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history_' + getDeliveryDraftUserScope();
                                                const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history_' + getDeliveryDraftUserScope();

                                                function loadRememberedTokoList() {
                                                    if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return [];
                                                    const dummy = new Set(['toko a', 'toko b', 'toko c']);
                                                    const seen = new Set();
                                                    const merged = [];
                                                    const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history';

                                                    function pushName(raw) {
                                                        const val = String(raw || '').trim();
                                                        if (!val) return;
                                                        const low = val.toLowerCase();
                                                        if (dummy.has(low) || seen.has(low)) return;
                                                        seen.add(low);
                                                        merged.push(val);
                                                    }
                                                    function loadRememberedTokoList() {
                                                        if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return [];
                                                        const dummy = new Set(['toko a', 'toko b', 'toko c']);
                                                        const seen = new Set();
                                                        const merged = [];

                                                        tokoList.forEach(pushName);
                                                        try {
                                                            const saved = JSON.parse(localStorage.getItem(TOKO_HISTORY_STORAGE_KEY) || '[]');
                                                            if (Array.isArray(saved)) saved.forEach(pushName);
                                                        } catch (e) { }

                                                        merged.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
                                                        tokoList.length = 0;
                                                        merged.forEach(t => tokoList.push(t));
                                                        return tokoList;
                                                    }

                                                    function rememberTokoName(raw) {
                                                        function pushName(raw) {
                                                            const val = String(raw || '').trim();
                                                            if (!val) return;
                                                            const low = val.toLowerCase();
                                                            if (low === 'toko a' || low === 'toko b' || low === 'toko c') return;
                                                            if (dummy.has(low) || seen.has(low)) return;
                                                            seen.add(low);
                                                            merged.push(val);
                                                        }

                                                        if (typeof tokoList !== 'undefined' && Array.isArray(tokoList)) {
                                                            const exists = tokoList.some(t => String(t).trim().toLowerCase() === low);
                                                            if (!exists) {
                                                                tokoList.push(val);
                                                                tokoList.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
                                                            }
                                                            tokoList.forEach(pushName);
                                                            try {
                                                                const saved = JSON.parse(localStorage.getItem(TOKO_HISTORY_STORAGE_KEY) || '[]');
                                                                if (Array.isArray(saved)) saved.forEach(pushName);
                                                            } catch (e) { }

                                                            merged.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
                                                            tokoList.length = 0;
                                                            merged.forEach(t => tokoList.push(t));
                                                            return tokoList;
                                                        }

                                                        function rememberTokoName(raw) {
                                                            const val = String(raw || '').trim();
                                                            if (!val) return;
                                                            const low = val.toLowerCase();
                                                            if (low === 'toko a' || low === 'toko b' || low === 'toko c') return;

                                                            if (typeof tokoList !== 'undefined' && Array.isArray(tokoList)) {
                                                                const exists = tokoList.some(t => String(t).trim().toLowerCase() === low);
                                                                if (!exists) {
                                                                    tokoList.push(val);
                                                                    tokoList.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
                                                                }
                                                                try {
                                                                    const saved = JSON.parse(localStorage.getItem(TOKO_HISTORY_STORAGE_KEY) || '[]');
                                                                    const list = Array.isArray(saved) ? saved : [];
                                                                    if (!list.some(t => String(t).trim().toLowerCase() === low)) {
                                                                        list.push(val);
                                                                        localStorage.setItem(TOKO_HISTORY_STORAGE_KEY, JSON.stringify(list));
                                                                    }
                                                                } catch (e) { }
                                                            }
                                                            try {
                                                                const saved = JSON.parse(localStorage.getItem(TOKO_HISTORY_STORAGE_KEY) || '[]');
                                                                const list = Array.isArray(saved) ? saved : [];
                                                                if (!list.some(t => String(t).trim().toLowerCase() === low)) {
                                                                    list.push(val);
                                                                    localStorage.setItem(TOKO_HISTORY_STORAGE_KEY, JSON.stringify(list));
                                                                }
                                                            } catch (e) { }
                                                        }

                                                        function setupTokoAutocomplete() {
                                                            if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return;
                                                            loadRememberedTokoList();
                                                            function setupTokoAutocomplete() {
                                                                if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return;
                                                                loadRememberedTokoList();

                                                                function buildSource(excludeSelector) {
                                                                    return function (request, response) {
                                                                        const term = (request.term || '').trim().toLowerCase();
                                                                        const otherVal = excludeSelector ? ($(excludeSelector).val() || '').trim().toLowerCase() : '';
                                                                        const matches = tokoList.filter(function (toko) {
                                                                            const low = String(toko).toLowerCase();
                                                                            if (otherVal && low === otherVal) return false;
                                                                            return term === '' || low.indexOf(term) >= 0;
                                                                        });
                                                                        response(matches);
                                                                    };
                                                                    function buildSource(excludeSelector) {
                                                                        return function (request, response) {
                                                                            const term = (request.term || '').trim().toLowerCase();
                                                                            const otherVal = excludeSelector ? ($(excludeSelector).val() || '').trim().toLowerCase() : '';
                                                                            const matches = tokoList.filter(function (toko) {
                                                                                const low = String(toko).toLowerCase();
                                                                                if (otherVal && low === otherVal) return false;
                                                                                return term === '' || low.indexOf(term) >= 0;
                                                                            });
                                                                            response(matches);
                                                                        };
                                                                    }

                                                                    $('#toko_asal').autocomplete({
                                                                        source: buildSource('#toko_tujuan'),
                                                                        minLength: 0,
                                                                        select: function (event, ui) {
                                                                            $('#toko_asal').val(ui.item.value).trigger('change');
                                                                            rememberTokoName(ui.item.value);
                                                                            return false;
                                                                        }
                                                                    });

                                                                    $('#toko_asal').autocomplete({
                                                                        source: buildSource('#toko_tujuan'),
                                                                        minLength: 0,
                                                                        select: function (event, ui) {
                                                                            $('#toko_asal').val(ui.item.value).trigger('change');
                                                                            rememberTokoName(ui.item.value);
                                                                            return false;
                                                                        }
                                                                    });
                                                                    $('#toko_tujuan').autocomplete({
                                                                        source: buildSource('#toko_asal'),
                                                                        minLength: 0,
                                                                        select: function (event, ui) {
                                                                            $('#toko_tujuan').val(ui.item.value).trigger('change');
                                                                            rememberTokoName(ui.item.value);
                                                                            return false;
                                                                        }
                                                                    });

                                                                    $('#toko_tujuan').autocomplete({
                                                                        source: buildSource('#toko_asal'),
                                                                        minLength: 0,
                                                                        select: function (event, ui) {
                                                                            $('#toko_tujuan').val(ui.item.value).trigger('change');
                                                                            rememberTokoName(ui.item.value);
                                                                            return false;
                                                                            $('#toko_asal, #toko_tujuan')
                                                                                .on('focus', function () {
                                                                                    if ($(this).data('ui-autocomplete')) {
                                                                                        $(this).autocomplete('search', $(this).val());
                                                                                    }
                                                                                })
                                                                                .on('blur', function () {
                                                                                    rememberTokoName($(this).val());
                                                                                });
                                                                        }

                    $('#toko_asal, #toko_tujuan')
                        .on('focus', function () {
                                                                            if ($(this).data('ui-autocomplete')) {
                                                                                $(this).autocomplete('search', $(this).val());
                                                                            }
                                                                        })
                                                                            .on('blur', function () {
                                                                                rememberTokoName($(this).val());
                                                                            });
                                                                    }
            function setupProductTypeahead() {
                                                                            const $searchInput = $('#entryDeliverySearchInput');
                                                                            const $suggestions = $('#entryDeliverySuggestions');
                                                                            const $select = $('#entryDeliveryProductSelect');

                                                                            function setupProductTypeahead() {
                                                                                const $searchInput = $('#entryDeliverySearchInput');
                                                                                const $suggestions = $('#entryDeliverySuggestions');
                                                                                const $select = $('#entryDeliveryProductSelect');
                                                                                function drawSuggestionsHtml() {
                                                                                    const matches = deliveryCatalogState.items || [];
                                                                                    if (matches.length === 0) {
                                                                                        const msg = deliveryCatalogState.isLoading
                                                                                            ? '<i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...'
                                                                                            : 'Produk tidak ditemukan';
                                                                                        $suggestions.html(`<div class="list-group-item text-muted py-2 small">${msg}</div>`).show();
                                                                                        return;
                                                                                    }

                                                                                    function drawSuggestionsHtml() {
                                                                                        const matches = deliveryCatalogState.items || [];
                                                                                        if (matches.length === 0) {
                                                                                            const msg = deliveryCatalogState.isLoading
                                                                                                ? '<i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...'
                                                                                                : 'Produk tidak ditemukan';
                                                                                            $suggestions.html(`<div class="list-group-item text-muted py-2 small">${msg}</div>`).show();
                                                                                            return;
                                                                                        }

                                                                                        let html = matches.map(function (p) {
                                                                                            const kode = p.kode ? `[${p.kode}] ` : '';
                                                                                            const stokText = typeof p.stok !== 'undefined' ? ` (Stok: ${formatNumber(p.stok)})` : '';
                                                                                            const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
                                                                                            const safeName = $('<div>').text(p.nama || '').html();
                                                                                            return `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small delivery-entry-sug-item" data-id="${p.id}" data-name="${safeName}">
                    let html = matches.map(function (p) {
                        const kode = p.kode ? `[${ p.kode }]` : '';
                        const stokText = typeof p.stok !== 'undefined' ? ` (Stok: ${ formatNumber(p.stok)
                                                                                        })` : '';
                        const modal = p.harga_modal ? ` - Modal: Rp ${ formatCurrency(p.harga_modal)
                                                                                    } ` : '';
                        const safeName = $('<div>').text(p.nama || '').html();
                        return `< a href = "#" class="list-group-item list-group-item-action py-2 px-3 small delivery-entry-sug-item" data - id="${p.id}" data - name="${safeName}" >
                <div class="fw-bold text-dark">${kode}${safeName}</div>
                <small class="text-muted">${stokText}${modal}</small>
            </a > `;
                        }).join('');
                    }).join('');

                        if (deliveryCatalogState.isLoading) {
                            html += '<div class="list-group-item text-center text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
                        } else if (deliveryCatalogState.hasMore) {
                            html += `< button type = "button" class="list-group-item list-group-item-action text-center text-primary fw-semibold py-2 small" id = "btnDeliveryLoadMoreDesktop" > Muat lebih banyak(${ matches.length } / ${ deliveryCatalogState.total })</button > `;
                        }
                        $suggestions.html(html).show();
                    if (deliveryCatalogState.isLoading) {
                        html += '<div class="list-group-item text-center text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
                    } else if (deliveryCatalogState.hasMore) {
                        html += `< button type = "button" class="list-group-item list-group-item-action text-center text-primary fw-semibold py-2 small" id = "btnDeliveryLoadMoreDesktop" > Muat lebih banyak(${ matches.length } / ${ deliveryCatalogState.total })</button > `;
                    }
                    $suggestions.html(html).show();
                }

                    function renderSuggestions(query, forceFetch) {
                        const q = (query || '').trim();
                        if (!forceFetch && deliveryCatalogState.q === q && deliveryCatalogState.items.length > 0) {
                            drawSuggestionsHtml();
                            return;
                        }
                        $suggestions.html('<div class="list-group-item text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>').show();
                        fetchDeliveryCatalogPage({ reset: true, q: q }).then(drawSuggestionsHtml);
                function renderSuggestions(query, forceFetch) {
                    const q = (query || '').trim();
                    if (!forceFetch && deliveryCatalogState.q === q && deliveryCatalogState.items.length > 0) {
                        drawSuggestionsHtml();
                        return;
                    }
                    $suggestions.html('<div class="list-group-item text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>').show();
                    fetchDeliveryCatalogPage({ reset: true, q: q }).then(drawSuggestionsHtml);
                }

                    $searchInput.on('input', function () {
                        const q = $(this).val().trim();
                        clearTimeout(deliverySearchTimer);
                        deliverySearchTimer = setTimeout(function () {
                            renderSuggestions(q, true);
                        }, 300);
                    });
                $searchInput.on('input', function () {
                    const q = $(this).val().trim();
                    clearTimeout(deliverySearchTimer);
                    deliverySearchTimer = setTimeout(function () {
                        renderSuggestions(q, true);
                    }, 300);
                });

                    $searchInput.on('focus click', function () {
                        this.select();
                        renderSuggestions($(this).val(), false);
                    });
                $searchInput.on('focus click', function () {
                    this.select();
                    renderSuggestions($(this).val(), false);
                });

                    $suggestions.on('scroll', function () {
                        if (deliveryCatalogState.isLoading || !deliveryCatalogState.hasMore) return;
                        if (this.scrollTop + this.clientHeight >= this.scrollHeight - 80) {
                            fetchDeliveryCatalogPage({ reset: false }).then(drawSuggestionsHtml);
                        }
                    });
                $suggestions.on('scroll', function () {
                    if (deliveryCatalogState.isLoading || !deliveryCatalogState.hasMore) return;
                    if (this.scrollTop + this.clientHeight >= this.scrollHeight - 80) {
                        fetchDeliveryCatalogPage({ reset: false }).then(drawSuggestionsHtml);
                    }
                });

                    $suggestions.on('click', '#btnDeliveryLoadMoreDesktop', function (e) {
                $suggestions.on('click', '#btnDeliveryLoadMoreDesktop', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    fetchDeliveryCatalogPage({ reset: false }).then(drawSuggestionsHtml);
                });

                $searchInput.on('keydown', function (e) {
                    if (e.key === 'Backspace' || e.key === 'Delete') {
                        setTimeout(function () {
                            if (!$searchInput.val().trim()) {
                                $searchInput.removeData('selected-id').removeData('selected-name');
                                $select.val('');
                                $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>').removeData('produk-id').removeData('raw-stok').removeData('modal-dasar');
                                $('#entryDeliveryPrice').val('');
                                $('#entryDeliveryQty').val('');
                                $('#entryDeliveryStockInfo').text('');
                                $('#entryDeliveryPriceInfo').text('');
                                renderSuggestions('');
                            }
                        }, 10);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        e.stopPropagation();
                        fetchDeliveryCatalogPage({ reset: false }).then(drawSuggestionsHtml);
                    });

                    $searchInput.on('keydown', function (e) {
                        if (e.key === 'Backspace' || e.key === 'Delete') {
                            setTimeout(function () {
                                if (!$searchInput.val().trim()) {
                                    $searchInput.removeData('selected-id').removeData('selected-name');
                                    $select.val('');
                                    $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>').removeData('produk-id').removeData('raw-stok').removeData('modal-dasar');
                                    $('#entryDeliveryPrice').val('');
                                    $('#entryDeliveryQty').val('');
                                    $('#entryDeliveryStockInfo').text('');
                                    $('#entryDeliveryPriceInfo').text('');
                                    renderSuggestions('');
                        const $firstSug = $suggestions.find('.delivery-entry-sug-item').first();
                        if ($firstSug.length > 0 && $suggestions.is(':visible')) {
                            $firstSug.trigger('click');
                        } else {
                            const term = $(this).val().trim().toLowerCase();
                            if (term && Array.isArray(globalDeliveryProdukList) && globalDeliveryProdukList.length > 0) {
                                let match = globalDeliveryProdukList.find(p =>
                                    (p.nama && p.nama.toLowerCase() === term) ||
                                    (p.kode && p.kode.toLowerCase() === term)
                                );
                                if (!match) {
                                    match = globalDeliveryProdukList.find(p =>
                                        (p.nama && p.nama.toLowerCase().includes(term)) ||
                                        (p.kode && p.kode.toLowerCase().includes(term))
                                    );
                                }
                            }, 10);
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            const $firstSug = $suggestions.find('.delivery-entry-sug-item').first();
                            if ($firstSug.length > 0 && $suggestions.is(':visible')) {
                                $firstSug.trigger('click');
                            } else {
                                const term = $(this).val().trim().toLowerCase();
                                if (term && Array.isArray(globalDeliveryProdukList) && globalDeliveryProdukList.length > 0) {
                                    let match = globalDeliveryProdukList.find(p =>
                                        (p.nama && p.nama.toLowerCase() === term) ||
                                        (p.kode && p.kode.toLowerCase() === term)
                                    );
                                    if (!match) {
                                        match = globalDeliveryProdukList.find(p =>
                                            (p.nama && p.nama.toLowerCase().includes(term)) ||
                                            (p.kode && p.kode.toLowerCase().includes(term))
                                        );
                                if (match) {
                                    $(this).val(match.nama);
                                    $(this).data('selected-id', match.id);
                                    $(this).data('selected-name', match.nama);
                                    if ($select.find(`option[value = "${match.id}"]`).length === 0) {
                                        $select.append(new Option(match.nama, match.id, true, true));
                                    }
                                    if (match) {
                                        $(this).val(match.nama);
                                        $(this).data('selected-id', match.id);
                                        $(this).data('selected-name', match.nama);
                                        if ($select.find(`option[value = "${match.id}"]`).length === 0) {
                                            $select.append(new Option(match.nama, match.id, true, true));
                                        }
                                        $select.val(match.id);
                                        $suggestions.hide();
                                        loadUnitsForDeliveryProduct(match.id);
                                        $('#entryDeliveryQty').focus();
                                    }
                                    $select.val(match.id);
                                    $suggestions.hide();
                                    loadUnitsForDeliveryProduct(match.id);
                                    $('#entryDeliveryQty').focus();
                                }
                            }
                        }
                    });
                    }
                });

                    $suggestions.on('click', '.delivery-entry-sug-item', function (e) {
                        e.preventDefault();
                        const pId = parseInt($(this).data('id'), 10);
                        const pName = $(this).data('name');
                        $searchInput.val(pName);
                        $searchInput.data('selected-id', pId);
                        $searchInput.data('selected-name', pName);
                $suggestions.on('click', '.delivery-entry-sug-item', function (e) {
                    e.preventDefault();
                    const pId = parseInt($(this).data('id'), 10);
                    const pName = $(this).data('name');
                    $searchInput.val(pName);
                    $searchInput.data('selected-id', pId);
                    $searchInput.data('selected-name', pName);
                    $suggestions.hide();
                    if ($select.find(`option[value = "${pId}"]`).length === 0) {
                        $select.append(new Option(pName, pId, true, true));
                    }
                    $select.val(pId);
                    loadUnitsForDeliveryProduct(pId);
                    $('#entryDeliveryQty').focus();
                });

                $(document).on('click', function (e) {
                    if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
                        $suggestions.hide();
                        if ($select.find(`option[value = "${pId}"]`).length === 0) {
                            $select.append(new Option(pName, pId, true, true));
                        }
                        $select.val(pId);
                        loadUnitsForDeliveryProduct(pId);
                        $('#entryDeliveryQty').focus();
                    });
                    }
                });

                    $(document).on('click', function (e) {
                        if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
                            $suggestions.hide();
                        }
                    });
                // Satuan change
                $('#entryDeliveryUnit').on('change', function () {
                    updateUnitStockAndPrice();
                });
            }

                    // Satuan change
                    $('#entryDeliveryUnit').on('change', function () {
                        updateUnitStockAndPrice();
                    });
                }
            function loadUnitsForDeliveryProduct(produkId) {
                if (!produkId) return;

                function loadUnitsForDeliveryProduct(produkId) {
                    if (!produkId) return;
                $.ajax({
                    url: 'api/get_produk_detail.php',
                    type: 'GET',
                    data: { id: produkId },
                    dataType: 'json',
                    success: function (data) {
                        const $unitSelect = $('#entryDeliveryUnit');
                        $unitSelect.empty();
                        $unitSelect.data('produk-id', produkId);

                    $.ajax({
                        url: 'api/get_produk_detail.php',
                        type: 'GET',
                        data: { id: produkId },
                        dataType: 'json',
                        success: function (data) {
                            const $unitSelect = $('#entryDeliveryUnit');
                            $unitSelect.empty();
                            $unitSelect.data('produk-id', produkId);
                        const unitList = Array.isArray(data.satuan_list) ? data.satuan_list : [];
                        if (unitList.length === 0) {
                            alert('Gagal memuat konfigurasi satuan produk dari server.');
                            return;
                        }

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
                            const unitSell = parseNumber(unit.harga_jual, 0);
                            const option = $('<option>', {
                                value: unit.nama_satuan,
                                text: unit.nama_satuan,
                                selected: !!unit.is_default
                            })
                                .attr('data-satuan-id', unit.satuan_id ?? '')
                                .attr('data-produk-satuan-id', unit.produk_satuan_id ?? '')
                                .attr('data-konversi', konversi)
                                .attr('data-harga-jual', unitSell);

                    unitList.forEach(function (unit) {
                        const konversi = parseNumber(unit.konversi, 1);
                        const unitSell = parseNumber(unit.harga_jual, 0);
                        const option = $('<option>', {
                            value: unit.nama_satuan,
                            text: unit.nama_satuan,
                            selected: !!unit.is_default
                        })
                            .attr('data-satuan-id', unit.satuan_id ?? '')
                            .attr('data-produk-satuan-id', unit.produk_satuan_id ?? '')
                            .attr('data-konversi', konversi)
                            .attr('data-harga-jual', unitSell);

                            $unitSelect.append(option);
                        });

                    if (!$unitSelect.val() && unitList.length > 0) {
                        $unitSelect.val(unitList[0].nama_satuan);
                    }
                        if (!$unitSelect.val() && unitList.length > 0) {
                            $unitSelect.val(unitList[0].nama_satuan);
                        }

                    const rawStok = parseNumber(data.stok, 0);
                    const modalDasar = parseNumber(data.harga_modal, 0);
                    const jualDasar = parseNumber(data.harga, 0);
                    $unitSelect.data('raw-stok', rawStok);
                    $unitSelect.data('modal-dasar', modalDasar);
                    $unitSelect.data('jual-dasar', jualDasar);
                        const rawStok = parseNumber(data.stok, 0);
                        const modalDasar = parseNumber(data.harga_modal, 0);
                        const jualDasar = parseNumber(data.harga, 0);
                        $unitSelect.data('raw-stok', rawStok);
                        $unitSelect.data('modal-dasar', modalDasar);
                        $unitSelect.data('jual-dasar', jualDasar);

                    updateUnitStockAndPrice(data.nama);
                },
                error: function () {
                    console.error('Gagal mengambil detail produk pengiriman');
                }
            });
        }
                        updateUnitStockAndPrice(data.nama);
                    },
                    error: function () {
                        console.error('Gagal mengambil detail produk pengiriman');
                    }
                });
            }

function updateUnitStockAndPrice(productName = '') {
            function updateUnitStockAndPrice(productName = '') {
                const $unitSelect = $('#entryDeliveryUnit');
                const $opt = $unitSelect.find('option:selected');
                const konversi = parseNumber($opt.data('konversi'), 1);
                const rawStok = parseNumber($unitSelect.data('raw-stok'), 0);
                const modalDasar = parseNumber($unitSelect.data('modal-dasar'), 0);
                const jualDasar = parseNumber($unitSelect.data('jual-dasar'), 0);
                const unitJual = parseNumber($opt.data('harga-jual'), 0);
                const method = getSelectedDeliveryPriceMethod();

                const unitName = $opt.val() || 'pcs';
                const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

                $('#entryDeliveryStockInfo').html(`✓ Stok Tersedia: <strong>${formatNumber(stokSatuan)} ${unitName}</strong> (Dasar: ${ formatNumber(rawStok)
                                                                                })`);

                const estimasiHarga = Math.round(modalDasar * konversi);
                $('#entryDeliveryPrice').val(estimasiHarga > 0 ? estimasiHarga : Math.round(modalDasar));
                const estimasiModal = Math.round(modalDasar * konversi);
                const estimasiJual = unitJual > 0 ? Math.round(unitJual) : Math.round(jualDasar * konversi);
                const selectedPrice = method === 'harga_jual'
                    ? (estimasiJual > 0 ? estimasiJual : Math.round(jualDasar))
                    : (estimasiModal > 0 ? estimasiModal : Math.round(modalDasar));
                $('#entryDeliveryPrice').val(selectedPrice);

                const name = productName || $('#entryDeliverySearchInput').val();
                const kg = extractKgFromName(name);
                if (kg && kg > 0 && modalDasar > 0) {
                    if (method === 'harga_modal' && kg && kg > 0 && modalDasar > 0) {
                        $('#entryDeliveryPriceInfo').text(`Estimasi Modal: Rp ${ formatCurrency(modalDasar / kg) } / kg`);
                                        } else {
                                            $('#entryDeliveryPriceInfo').text('');
                                            $('#entryDeliveryPriceInfo').text(method === 'harga_jual' ? 'Metode aktif: Harga Jual' : 'Metode aktif: Harga Modal');
                                        }
                                    }

                                    async function recalculateCartForPriceMethod(method) {
                                        for (let i = 0; i < deliveryCart.length; i++) {
                                            const it = deliveryCart[i];
                                            let nextPrice = method === 'harga_jual'
                                                ? parseNumber(it.harga_jual_unit, 0)
                                                : parseNumber(it.harga_modal_unit, 0);

                                            if (nextPrice <= 0 && it.produk_id) {
                                                try {
                                                    const detail = await $.ajax({
                                                        url: 'api/get_produk_detail.php',
                                                        type: 'GET',
                                                        data: { id: it.produk_id },
                                                        dataType: 'json'
                                                    });
                                                    const konv = parseNumber(it.konversi_satuan, 1) || 1;
                                                    const modalD = parseNumber(detail.harga_modal, 0);
                                                    const jualD = parseNumber(detail.harga, 0);
                                                    let unitJ = 0;
                                                    if (Array.isArray(detail.satuan_list)) {
                                                        const matchedU = detail.satuan_list.find(u => String(u.nama_satuan || '').toLowerCase() === String(it.satuan || '').toLowerCase());
                                                        if (matchedU) unitJ = parseNumber(matchedU.harga_jual, 0);
                                                    }
                                                    it.harga_modal_unit = Math.round(modalD * konv);
                                                    it.harga_jual_unit = unitJ > 0 ? Math.round(unitJ) : Math.round(jualD * konv);
                                                    nextPrice = method === 'harga_jual' ? it.harga_jual_unit : it.harga_modal_unit;
                                                } catch (e) { }
                                            }

                                            if (nextPrice >= 0) {
                                                it.harga_per_unit = nextPrice;
                                                it.subtotal = it.jumlah * nextPrice;
                                                const kg = extractKgFromName(it.nama_produk);
                                                it.modal_per_kg = (kg && kg > 0 && nextPrice > 0) ? (nextPrice / kg) : null;
                                            }
                                        }
                                        renderDeliveryCart();
                                    }

                                    function addEntryToCart() {
                                        let produkId = parseInt($('#entryDeliveryProductSelect').val(), 10);
                                        if (!produkId || isNaN(produkId)) {
                                            produkId = parseInt($('#entryDeliverySearchInput').data('selected-id'), 10);
                                        }
                                        if (!produkId || isNaN(produkId)) {
                                            produkId = parseInt($('#entryDeliveryUnit').data('produk-id'), 10);
                                        }
                                        let produkName = ($('#entryDeliverySearchInput').val() || '').trim();

                                        // Fallback pencarian produk jika user mengetik nama/kode langsung
                                        if ((!produkId || isNaN(produkId)) && produkName && Array.isArray(globalDeliveryProdukList) && globalDeliveryProdukList.length > 0) {
                                            const term = produkName.toLowerCase();
                                            let found = globalDeliveryProdukList.find(p =>
                                                (p.nama && p.nama.toLowerCase() === term) ||
                                                (p.kode && p.kode.toLowerCase() === term)
                                            );
                                            if (!found) {
                                                found = globalDeliveryProdukList.find(p =>
                                                    (p.nama && p.nama.toLowerCase().includes(term)) ||
                                                    (p.kode && p.kode.toLowerCase().includes(term))
                                                );
                                            }
                                            if (!found) {
                                                found = globalDeliveryProdukList.find(p =>
                                                    (p.nama && term.includes(p.nama.toLowerCase()))
                                                );
                                            }
                                            if (found) {
                                                produkId = parseInt(found.id, 10);
                                                produkName = found.nama;
                                                $('#entryDeliverySearchInput').val(found.nama);
                                                if ($('#entryDeliveryProductSelect').find(`option[value="${produkId}"]`).length === 0) {
                                                    $('#entryDeliveryProductSelect').append(new Option(found.nama, produkId, true, true));
                                                }
                                                $('#entryDeliveryProductSelect').val(produkId);
                                                $('#entryDeliverySearchInput').data('selected-id', produkId);
                                                if ($('#entryDeliveryUnit option').length <= 1) {
                                                    loadUnitsForDeliveryProduct(produkId);
                                                }
                                            }
                                        }

                                        const qty = parseNumber($('#entryDeliveryQty').val(), 0);
                                        const $unitOpt = $('#entryDeliveryUnit option:selected');
                                        const unitName = $unitOpt.val() || 'pcs';
                                        const unitId = $unitOpt.data('satuan-id') || null;
                                        const produkSatuanId = $unitOpt.data('produk-satuan-id') || null;
                                        const konversi = parseNumber($unitOpt.data('konversi'), 1);
                                        const price = parseNumber($('#entryDeliveryPrice').val(), 0);
                                        const rawStok = parseNumber($('#entryDeliveryUnit').data('raw-stok'), 0);
                                        const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

                                        if (!produkId || !produkName || isNaN(produkId)) {
                                            alert('Pilih produk terlebih dahulu dari pencarian!');
                                            $('#entryDeliverySearchInput').focus();
                                            return;
                                        }

                                        if (qty <= 0) {
                                            alert('Jumlah kirim harus lebih dari 0!');
                                            $('#entryDeliveryQty').focus();
                                            return;
                                        }

                                        // Check stok tersedia
                                        const totalQtyNeeded = qty * konversi;
                                        if (totalQtyNeeded > rawStok) {
                                            alert(`❌ Stok produk tidak mencukupi! Tersedia ${formatNumber(stokSatuan)} ${unitName} (${formatNumber(rawStok)} satuan dasar), tetapi akan dikirim ${formatNumber(qty)} ${unitName}.`);
                                            return;
                                        }

                                        // Ekstrak info modal/kg
                                        // Ekstrak info modal/kg & snapshot kedua metode harga
                                        const kg = extractKgFromName(produkName);
                                        const modalPerKg = (kg && kg > 0 && price > 0) ? (price / kg) : null;
                                        const modalDasarUnit = parseNumber($('#entryDeliveryUnit').data('modal-dasar'), 0);
                                        const jualDasarUnit = parseNumber($('#entryDeliveryUnit').data('jual-dasar'), 0);
                                        const optJualUnit = parseNumber($unitOpt.data('harga-jual'), 0);
                                        const hargaModalUnit = Math.round(modalDasarUnit * konversi);
                                        const hargaJualUnit = optJualUnit > 0 ? Math.round(optJualUnit) : Math.round(jualDasarUnit * konversi);

                                        // Check if item already in cart
                                        const existingIndex = deliveryCart.findIndex(item => item.produk_id === produkId && item.satuan === unitName);
                                        if (existingIndex >= 0) {
                                            const newTotalQty = deliveryCart[existingIndex].jumlah + qty;
                                            if ((newTotalQty * konversi) > rawStok) {
                                                alert(`❌ Total jumlah kirim melebihi stok tersedia (${formatNumber(stokSatuan)} ${unitName})!`);
                                                return;
                                            }
                                            deliveryCart[existingIndex].jumlah = newTotalQty;
                                            deliveryCart[existingIndex].jumlah_konversi = newTotalQty * konversi;
                                            deliveryCart[existingIndex].harga_per_unit = price;
                                            deliveryCart[existingIndex].harga_modal_unit = hargaModalUnit;
                                            deliveryCart[existingIndex].harga_jual_unit = hargaJualUnit;
                                            deliveryCart[existingIndex].subtotal = newTotalQty * price;
                                        } else {
                                            deliveryCart.push({
                                                produk_id: produkId,
                                                nama_produk: produkName,
                                                stok_satuan: stokSatuan,
                                                raw_stok: rawStok,
                                                jumlah: qty,
                                                satuan: unitName,
                                                satuan_id: unitId,
                                                produk_satuan_id: produkSatuanId,
                                                konversi_satuan: konversi,
                                                jumlah_konversi: qty * konversi,
                                                harga_per_unit: price,
                                                harga_modal_unit: hargaModalUnit,
                                                harga_jual_unit: hargaJualUnit,
                                                modal_per_kg: modalPerKg,
                                                subtotal: qty * price
                                            });
                                        }

                                        renderDeliveryCart();

                                        // Reset entry inputs
                                        $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name').focus();
                                        $('#entryDeliveryProductSelect').val('');
                                        $('#entryDeliveryQty').val('');
                                        $('#entryDeliveryPrice').val('');
                                        $('#entryDeliveryStockInfo').text('');
                                        $('#entryDeliveryPriceInfo').text('');
                                        $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                                        $('#mobileSelectedDeliveryBanner').hide();
                                        $('#mobileSelectedDeliveryText').empty();
                                    }

                                    function syncPengirimanItemsJson() {
                                        const items = buildPengirimanItemsFromForm();
                                        let $input = $('#pengiriman_items_json');
                                        if ($input.length === 0) {
                                            $input = $('<input>', {
                                                type: 'hidden',
                                                name: 'items_json',
                                                id: 'pengiriman_items_json'
                                            }).appendTo('#pengiriman-form');
                                        }
                                        $input.val(JSON.stringify(items));
                                    }

                                    function renderDeliveryCart() {
                                        const $tbody = $('#deliveryCartBody');
                                        const $mobileList = $('#mobileDeliveryCartList');
                                        $tbody.empty();
                                        if ($mobileList.length) $mobileList.empty();

                                        const hasModalKg = deliveryCart.some(it => Number(it.modal_per_kg || 0) > 0);
                                        $('#deliveryCartTable thead th:nth-child(5)').toggle(hasModalKg);
                                        $('#deliveryCartTable tfoot tr td').eq(2).attr('colspan', hasModalKg ? 3 : 2);

                                        if (deliveryCart.length === 0) {
                                            $('#deliveryCartTable thead th:nth-child(5)').hide();
                                            $('#deliveryCartTable tfoot tr td').eq(2).attr('colspan', 2);
                                            $tbody.html('<tr id="emptyDeliveryCartRow"><td colspan="7" class="text-center text-muted py-3">Belum ada barang yang dimasukkan ke pengiriman</td></tr>');
                                            if ($mobileList.length) {
                                                $mobileList.html('<div class="text-center text-muted small py-3">Belum ada barang yang dimasukkan</div>');
                                            }
                                            $('#deliveryCartCount').text('0 item');
                                            $('#total_jumlah').val('0');
                                            $('#totalQtySummary').text('0');
                                            $('#totalCostSummary').text('Rp 0');
                                            $('#mobileDeliveryBottomCount').text('0');
                                            $('#mobileDeliveryChipCount').text('0');
                                            $('#mobileDeliveryBottomTotal').text('Rp 0');
                                            syncPengirimanItemsJson();
                                            saveDeliveryDraftStorage();
                                            return;
                                        }
                                        $('#deliveryCartCount').text('0 item');
                                        $('#total_jumlah').val('0');
                                        $('#totalQtySummary').text('0');
                                        $('#totalCostSummary').text('Rp 0');
                                        $('#mobileDeliveryBottomCount').text('0');
                                        $('#mobileDeliveryChipCount').text('0');
                                        $('#mobileDeliveryBottomTotal').text('Rp 0');
                                        $('#mobileDeliveryCartHeaderCount').text('0 Item');
                                        $('#mobileDeliverySubmitBtn').prop('disabled', true);
                                        syncPengirimanItemsJson();
                                        saveDeliveryDraftStorage();
                                        return;
                                    }

                                    $('#deliveryCartCount').text(deliveryCart.length + ' item');
                                    $('#mobileDeliveryCartHeaderCount').text(deliveryCart.length + ' Item');
                                    if (!isPengirimanSubmitting) $('#mobileDeliverySubmitBtn').prop('disabled', false);

                                    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

                                    deliveryCart.forEach(function (item, index) {
                                        const modalKgText = item.modal_per_kg ? `Rp ${formatCurrency(item.modal_per_kg)} / kg` : '-';
                                        const tr = `
            <tr data-index="${index}">
                <td class="txn-cell-title">
                    <div class="fw-bold text-dark">${esc(item.nama_produk)}</div>
                </td>
                <td data-label="Stok Tersedia" class="text-center">
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">${formatNumber(item.stok_satuan)} ${esc(item.satuan)}</span>
                </td>
                <td data-label="Jumlah Kirim" class="text-center">
                    <input type="number" class="form-control form-control-sm text-center delivery-cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01" style="width: 85px; margin: 0 auto;">
                </td>
                <td data-label="Satuan" class="text-center">
                    <span class="badge bg-light text-dark border">${esc(item.satuan)}</span>
                </td>
                ${hasModalKg ? `<td data-label="Harga Modal/kg" class="text-center text-muted small">${modalKgText}</td>` : ''}
                <td data-label="Harga/Unit" class="text-end">
                    <input type="number" class="form-control form-control-sm text-end delivery-cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_per_unit, 0))}" min="0" step="any" style="width: 105px; display: inline-block;">
                </td>
                <td data-label="Subtotal" class="text-end fw-bold text-success">
                    Rp ${formatCurrency(item.subtotal)}
                </td>
                <td data-label="Aksi" class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-delivery-cart-btn" data-index="${index}" title="Hapus">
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
                            <div class="cart-card-sub text-success">Stok tersedia: ${formatNumber(item.stok_satuan)} ${esc(item.satuan)}</div>
                        </div>
                        <div class="cart-card-right">
                            <span class="cart-card-subtotal theme-green">Rp ${formatCurrency(item.subtotal)}</span>
                            <button type="button" class="cart-card-del remove-delivery-cart-btn" data-index="${index}" aria-label="Hapus item">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="cart-fields-grid cols-3">
                        <label class="cart-grid-field is-qty">
                            <span>Jumlah</span>
                            <input type="number" class="delivery-cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01">
                        </label>
                        <div class="cart-grid-field">
                            <span>Satuan</span>
                            <div class="cart-unit-badge">${esc(item.satuan)}</div>
                        </div>
                        <label class="cart-grid-field">
                            <span>Harga / Unit</span>
                            <input type="number" class="delivery-cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_per_unit, 0))}" min="0" step="any">
                        </label>
                    </div>
                </div>
            `;
                                            $mobileList.append(card);
                                        }
                                    });

                                    // Attach row events
                                    $('.delivery-cart-qty-input').off('change').on('change', function () {
                                        const idx = parseInt($(this).data('index'), 10);
                                        const newQty = parseNumber($(this).val(), 0);
                                        if (newQty > 0 && deliveryCart[idx]) {
                                            if ((newQty * (deliveryCart[idx].konversi_satuan || 1)) > deliveryCart[idx].raw_stok) {
                                                alert(`❌ Jumlah kirim melebihi stok tersedia (${formatNumber(deliveryCart[idx].stok_satuan)} ${deliveryCart[idx].satuan})!`);
                                                $(this).val(deliveryCart[idx].jumlah);
                                                return;
                                            }
                                            deliveryCart[idx].jumlah = newQty;
                                            deliveryCart[idx].jumlah_konversi = newQty * (deliveryCart[idx].konversi_satuan || 1);
                                            deliveryCart[idx].subtotal = newQty * deliveryCart[idx].harga_per_unit;
                                            renderDeliveryCart();
                                        }
                                    });

                                    $('.delivery-cart-price-input').off('change').on('change', function () {
                                        const idx = parseInt($(this).data('index'), 10);
                                        const newPrice = parseNumber($(this).val(), 0);
                                        if (newPrice >= 0 && deliveryCart[idx]) {
                                            deliveryCart[idx].harga_per_unit = newPrice;
                                            deliveryCart[idx].subtotal = deliveryCart[idx].jumlah * newPrice;
                                            renderDeliveryCart();
                                        }
                                    });

                                    $('.remove-delivery-cart-btn').off('click').on('click', function () {
                                        const idx = parseInt($(this).data('index'), 10);
                                        deliveryCart.splice(idx, 1);
                                        renderDeliveryCart();
                                    });

                                    calculateDeliveryTotal();
                                    syncPengirimanItemsJson();
                                    saveDeliveryDraftStorage();
                                }

                                function stepDeliveryCartQty(idx, delta) {
                                    function stepDeliveryCartQty(idx, delta) {
                                        if (!deliveryCart[idx]) return;
                                        const next = Math.max(0, (parseNumber(deliveryCart[idx].jumlah, 0)) + delta);
                                        if (next <= 0) {
                                            deliveryCart.splice(idx, 1);
                                            renderDeliveryCart();
                                            return;
                                        }
                                        if ((next * (deliveryCart[idx].konversi_satuan || 1)) > deliveryCart[idx].raw_stok) {
                                            alert(`❌ Jumlah kirim melebihi stok tersedia (${formatNumber(deliveryCart[idx].stok_satuan)} ${deliveryCart[idx].satuan})!`);
                                            return;
                                        }
                                        deliveryCart[idx].jumlah = next;
                                        deliveryCart[idx].jumlah_konversi = next * (deliveryCart[idx].konversi_satuan || 1);
                                        deliveryCart[idx].subtotal = next * deliveryCart[idx].harga_per_unit;
                                        renderDeliveryCart();
                                    }

                                    function calculateDeliveryTotal() {
                                        function calculateDeliveryTotal() {
                                            let totalQty = 0;
                                            let totalCost = 0;
                                            let totalBarang = 0;

                                            deliveryCart.forEach(function (item) {
                                                totalQty += item.jumlah;
                                                totalCost += item.subtotal;
                                                totalBarang += item.subtotal;
                                            });

                                            const ongkosKirim = getDeliveryOngkosKirim();
                                            const totalPengiriman = totalBarang + ongkosKirim;

                                            $('#total_jumlah').val(formatNumber(totalQty));
                                            $('#totalQtySummary').text(formatNumber(totalQty));
                                            $('#totalCostSummary').text('Rp ' + formatCurrency(totalCost));
                                            $('#totalBarangSummary').text('Rp ' + formatCurrency(totalBarang));
                                            $('#ongkosKirimSummary').text('Rp ' + formatCurrency(ongkosKirim));
                                            $('#totalPengirimanSummary').text('Rp ' + formatCurrency(totalPengiriman));
                                            $('#totalCostSummary').text('Rp ' + formatCurrency(totalPengiriman));

                                            const itemCount = Array.isArray(deliveryCart) ? deliveryCart.length : 0;
                                            $('#mobileDeliveryBottomCount').text(itemCount);
                                            $('#mobileDeliveryChipCount').text(itemCount);
                                            $('#mobileDeliveryBottomTotal').text('Rp ' + formatCurrency(totalCost));
                                            $('#mobileDeliveryBottomTotal').text('Rp ' + formatCurrency(totalPengiriman));
                                        }

                                        function buildPengirimanItemsFromForm() {
                                            function buildPengirimanItemsFromForm() {
                                                // Jika keranjang kosong namun form input produk sudah diisi lengkap, otomatis masukkan ke keranjang
                                                if ((!deliveryCart || deliveryCart.length === 0)) {
                                                    let pId = parseInt($('#entryDeliveryProductSelect').val(), 10);
                                                    if (!pId || isNaN(pId)) pId = parseInt($('#entryDeliverySearchInput').data('selected-id'), 10);
                                                    if (!pId || isNaN(pId)) pId = parseInt($('#entryDeliveryUnit').data('produk-id'), 10);
                                                    const qty = parseNumber($('#entryDeliveryQty').val(), 0);
                                                    if (pId > 0 && qty > 0) {
                                                        addEntryToCart();
                                                    }
                                                }

                                                return deliveryCart.map(function (item) {
                                                    return {
                                                        produk_id: item.produk_id,
                                                        nama_produk: item.nama_produk,
                                                        jumlah: item.jumlah,
                                                        satuan: item.satuan,
                                                        satuan_id: item.satuan_id,
                                                        produk_satuan_id: item.produk_satuan_id,
                                                        konversi_satuan: item.konversi_satuan,
                                                        jumlah_konversi: item.jumlah_konversi,
                                                        harga_per_unit: item.harga_per_unit,
                                                        subtotal: item.subtotal
                                                    };
                                                });
                                            }

                                            // Form submission handler untuk pengiriman antar toko
                                            $(function () {
                                                // Form submission handler untuk pengiriman antar toko
                                                $(function () {
                                                    $('#pengiriman-form').off('submit.deliverySubmit').on('submit.deliverySubmit', function (e) {
                                                        e.preventDefault();

                                                        if (isPengirimanSubmitting) {
                                                            return;
                                                        }

                                                        const items = buildPengirimanItemsFromForm();
                                                        if (!items || items.length === 0) {
                                                            alert('❌ Lengkapi data produk (tambahkan minimal 1 produk ke keranjang)!');
                                                            $('#entryDeliverySearchInput').focus();
                                                            return;
                                                        }

                                                        const tokoAsal = ($('#toko_asal').val() || '').trim();
                                                        const tokoTujuan = ($('#toko_tujuan').val() || '').trim();
                                                        if (!tokoAsal || !tokoTujuan) {
                                                            alert('❌ Toko asal dan toko tujuan wajib diisi!');
                                                            return;
                                                        }
                                                        if (tokoAsal === tokoTujuan) {
                                                            alert('❌ Toko asal dan toko tujuan harus berbeda!');
                                                            return;
                                                        }

                                                        isPengirimanSubmitting = true;
                                                        const $submitBtn = $('#simpan-pengiriman-btn');
                                                        $submitBtn.prop('disabled', true);

                                                        syncPengirimanItemsJson();
                                                        const formData = new FormData(this);

                                                        $.ajax({
                                                            url: 'process_pengiriman_antar_toko.php',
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
                                                                    rememberTokoName(tokoAsal);
                                                                    rememberTokoName(tokoTujuan);
                                                                    window.currentPengirimanData = response;
                                                                    clearDeliveryDraftStorage();
                                                                    deliveryCart = [];
                                                                    window.deliveryCart = deliveryCart;
                                                                    if (typeof showPrintModal === 'function' && response.pengiriman && response.items) {
                                                                        showPrintModal(response.pengiriman, response.items);
                                                                    }
                                                                    if (typeof resetPengirimanFormAfterSuccess === 'function') {
                                                                        resetPengirimanFormAfterSuccess();
                                                                    } else {
                                                                        window.deliveryCart = deliveryCart;
                                                                        renderDeliveryCart();
                                                                        $('#pengiriman-form')[0].reset();
                                                                        if (typeof defaultTokoAsal === 'string' && defaultTokoAsal.trim() !== '') {
                                                                            $('#toko_asal').val(defaultTokoAsal);
                                                                        }
                                                                        $('#metode_harga_modal').prop('checked', true);
                                                                        activeDeliveryPriceMethod = 'harga_modal';
                                                                        $('#ongkos_kirim').val('0');
                                                                        $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
                                                                        calculateDeliveryTotal();
                                                                        $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name');
                                                                        $('#entryDeliveryProductSelect').val('');
                                                                        $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                                                                        $('#entryDeliveryStockInfo').text('');
                                                                        $('#entryDeliveryPriceInfo').text('');
                                                                        $('#mobileSelectedDeliveryBanner').hide();
                                                                        $('#mobileSelectedDeliveryText').empty();
                                                                    }
                                                                    alert('✅ ' + response.message);
                                                                } else {
                                                                    alert('❌ Error: ' + response.message);
                                                                }
                                                            },
                                                            error: function (xhr) {
                                                                let errorMsg = 'Terjadi kesalahan saat menyimpan pengiriman';
                                                                try {
                                                                    const response = JSON.parse(xhr.responseText);
                                                                    errorMsg = response.message || errorMsg;
                                                                } catch (e) { }
                                                                alert('❌ ' + errorMsg);
                                                            },
                                                            complete: function () {
                                                                isPengirimanSubmitting = false;
                                                                $submitBtn.prop('disabled', false);
                                                            }
                                                        });
                                                    });

                                                    // Mobile catalog bindings for Pengiriman Antar Toko (hanya 'input' agar tidak me-render ulang DOM saat blur di tap pertama)
                                                    $(document).on('input', '#mobileDeliveryCatalogSearch', function () {
                                                        $('#entryDeliverySearchInput').val($(this).val());
                                                        renderMobileDeliveryCatalog();
                                                    });

                                                    let lastMobileDeliveryTapTs = 0;
                                                    $(document).on('click', '#mobileDeliveryCatalogGrid .mobile-deliv-prod-card', function (e) {
                                                        e.preventDefault();
                                                        e.stopPropagation();
                                                        const nowTs = Date.now();
                                                        if (nowTs - lastMobileDeliveryTapTs < 150) return;
                                                        lastMobileDeliveryTapTs = nowTs;

                                                        const prodId = $(this).data('id');
                                                        if (!prodId || !Array.isArray(globalDeliveryProdukList)) return;
                                                        const p = globalDeliveryProdukList.find(x => String(x.id) === String(prodId));
                                                        if (!p) return;

                                                        openMobileDeliveryUnitModal(p);
                                                    });

                                                    $(document).on('click', '#btnOpenMobileDeliveryCart', function () {
                                                        setMobileDeliveryView('cart');
                                                    });

                                                    $(document).on('click', '#btnBackToDeliveryCatalog', function () {
                                                        setMobileDeliveryView('catalog');
                                                    });

                                                    $(document).on('click', '#btnMobileDeliveryCloseCart', function () {
                                                        const listTab = document.getElementById('list-tab');
                                                        if (listTab) listTab.click();
                                                        else setMobileDeliveryView('catalog');
                                                    });

                                                    if (window.innerWidth <= 767.98) {
                                                        setMobileDeliveryView('catalog');
                                                        if (typeof fetchDeliveryCatalogPage === 'function') {
                                                            fetchDeliveryCatalogPage({ reset: true, q: '' });
                                                        }
                                                    }

                                                    // Camera Barcode Scanner handler for Pengiriman Antar Toko (mobile & desktop)
                                                    $(document).on('click', '#btnScanDeliveryProduct, #btnMobileScanDeliveryProduct', function (e) {
                                                        e.preventDefault();
                                                        if (typeof window.openCameraBarcodeScanner !== 'function') {
                                                            alert('Fitur kamera scanner belum tersedia di halaman ini.');
                                                            return;
                                                        }
                                                        let lastDeliveryScanMatched = false;
                                                        window.openCameraBarcodeScanner({
                                                            title: 'Scan Barcode Produk (Pengiriman)',
                                                            allowModeSwitch: true,
                                                            restoreFocusTo: function () {
                                                                if (lastDeliveryScanMatched) return document.getElementById('entryDeliveryQty');
                                                                const mob = document.getElementById('mobileDeliveryCatalogSearch');
                                                                if (mob && mob.offsetParent !== null) return mob;
                                                                return document.getElementById('entryDeliverySearchInput');
                                                            },
                                                            onScan: async function (barcode, _res, meta) {
                                                                const cleanCode = (barcode || '').trim().toLowerCase();
                                                                if (!cleanCode) return;
                                                                let matched = (globalDeliveryProdukList || []).find(function (p) {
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
                                                                            upsertDeliveryCatalogCache(matched);
                                                                        }
                                                                    } catch (e) { }
                                                                }

                                                                if (matched) {
                                                                    lastDeliveryScanMatched = true;
                                                                    selectDeliveryProductObj(matched);
                                                                } else {
                                                                    lastDeliveryScanMatched = false;
                                                                    const warn = () => alert('Produk dengan barcode "' + barcode + '" tidak ditemukan dalam daftar produk!');
                                                                    if (meta && typeof meta.runAfterClose === 'function') meta.runAfterClose(warn);
                                                                    else warn();
                                                                }
                                                            },
                                                            focusAfterClose: '#entryDeliveryQty'
                                                        });
                                                    });
                                                });

                                                function selectDeliveryProductObj(p) {
                                                    if (!p) return;
                                                    $('#entryDeliverySearchInput')
                                                        .val(p.nama)
                                                        .data('selected-id', p.id)
                                                        .data('selected-name', p.nama);
                                                    $('#mobileSelectedDeliveryText').html(`<i class="fas fa-check-circle me-1"></i>${$('<div>').text(p.nama).html()}`);
                                                    $('#mobileSelectedDeliveryBanner').css('display', 'flex');
                                                    const $select = $('#entryDeliveryProductSelect');
                                                    if ($select.find(`option[value="${p.id}"]`).length === 0) {
                                                        $select.append(new Option(p.nama, p.id, true, true));
                                                        function selectDeliveryProductObj(p) {
                                                            if (!p) return;
                                                            $('#entryDeliverySearchInput')
                                                                .val(p.nama)
                                                                .data('selected-id', p.id)
                                                                .data('selected-name', p.nama);
                                                            $('#mobileSelectedDeliveryText').html(`<i class="fas fa-check-circle me-1"></i>${$('<div>').text(p.nama).html()}`);
                                                            $('#mobileSelectedDeliveryBanner').css('display', 'flex');
                                                            const $select = $('#entryDeliveryProductSelect');
                                                            if ($select.find(`option[value="${p.id}"]`).length === 0) {
                                                                $select.append(new Option(p.nama, p.id, true, true));
                                                            }
                                                            $select.val(p.id);
                                                            $('#entryDeliverySuggestions').hide();

                                                            if (typeof loadUnitsForDeliveryProduct === 'function') {
                                                                loadUnitsForDeliveryProduct(p.id);
                                                            }

                                                            $('#entryDeliveryQty').val('');
                                                            $('#mobileDeliveryCatalogSearch').val('');
                                                            renderMobileDeliveryCatalog();
                                                            focusMobileDeliveryEl('entryDeliveryQty');
                                                        }
                                                        $select.val(p.id);
                                                        $('#entryDeliverySuggestions').hide();

                                                        if (typeof loadUnitsForDeliveryProduct === 'function') {
                                                            loadUnitsForDeliveryProduct(p.id);
                                                            function stepDeliveryEntryQty(delta) {
                                                                const el = document.getElementById('entryDeliveryQty');
                                                                if (!el) return;
                                                                const cur = parseFloat(el.value || '0') || 0;
                                                                const next = Math.max(1, cur + delta);
                                                                el.value = String(next);
                                                            }

                                                            $('#entryDeliveryQty').val('');
                                                            $('#mobileDeliveryCatalogSearch').val('');
                                                            renderMobileDeliveryCatalog();
                                                            focusMobileDeliveryEl('entryDeliveryQty');
                                                        }
                                                        function setMobileDeliveryView(viewName) {
                                                            const pane = document.getElementById('form-content');
                                                            if (!pane) return;
                                                            pane.setAttribute('data-mobile-delivery-view', viewName === 'cart' ? 'cart' : 'catalog');
                                                            window.scrollTo({ top: 0, behavior: 'smooth' });
                                                        }

                                                        function stepDeliveryEntryQty(delta) {
                                                            const el = document.getElementById('entryDeliveryQty');
                                                            if (!el) return;
                                                            const cur = parseFloat(el.value || '0') || 0;
                                                            const next = Math.max(1, cur + delta);
                                                            el.value = String(next);
                                                        }
                                                        let activeMobileDeliveryUnitState = null;

                                                        function setMobileDeliveryView(viewName) {
                                                            const pane = document.getElementById('form-content');
                                                            if (!pane) return;
                                                            pane.setAttribute('data-mobile-delivery-view', viewName === 'cart' ? 'cart' : 'catalog');
                                                            window.scrollTo({ top: 0, behavior: 'smooth' });
                                                        }
                                                        function openMobileDeliveryUnitModal(p) {
                                                            if (!p) return;
                                                            const modalEl = document.getElementById('mobileDeliveryUnitModal');
                                                            const titleEl = document.getElementById('mobileDeliveryUnitModalTitle');
                                                            const codeEl = document.getElementById('mobileDeliveryUnitModalCode');
                                                            const errEl = document.getElementById('mobileDeliveryUnitErrorBox');
                                                            const stockEl = document.getElementById('mobileDeliveryUnitStockInfo');
                                                            const listEl = document.getElementById('mobileDeliveryUnitList');
                                                            const qtyEl = document.getElementById('mobileDeliveryUnitQty');
                                                            const priceEl = document.getElementById('mobileDeliveryUnitPrice');
                                                            const priceLblEl = document.getElementById('mobileDeliveryUnitPriceLabel');
                                                            const subEl = document.getElementById('mobileDeliveryUnitSubtotal');
                                                            const okBtn = document.getElementById('btnConfirmMobileDeliveryUnit');
                                                            if (!modalEl || !listEl) return;

                                                            let activeMobileDeliveryUnitState = null;
                                                            const metode = getSelectedDeliveryPriceMethod();
                                                            if (titleEl) titleEl.textContent = p.nama || '-';
                                                            if (codeEl) codeEl.textContent = (p.kode_bar || p.kode) ? `Kode: ${p.kode_bar || p.kode}` : 'Pilih satuan pengiriman';
                                                            if (priceLblEl) priceLblEl.textContent = metode === 'harga_jual' ? 'Harga Jual / Satuan' : 'Harga Modal / Satuan';
                                                            if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
                                                            if (stockEl) stockEl.textContent = 'Memeriksa stok...';
                                                            if (qtyEl) qtyEl.value = '1';
                                                            if (priceEl) priceEl.value = '0';
                                                            if (subEl) subEl.textContent = 'Rp 0';
                                                            if (okBtn) okBtn.disabled = true;
                                                            listEl.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat satuan...</div>';

                                                            function openMobileDeliveryUnitModal(p) {
                                                                if (!p) return;
                                                                const modalEl = document.getElementById('mobileDeliveryUnitModal');
                                                                const titleEl = document.getElementById('mobileDeliveryUnitModalTitle');
                                                                const codeEl = document.getElementById('mobileDeliveryUnitModalCode');
                                                                const errEl = document.getElementById('mobileDeliveryUnitErrorBox');
                                                                const stockEl = document.getElementById('mobileDeliveryUnitStockInfo');
                                                                const listEl = document.getElementById('mobileDeliveryUnitList');
                                                                const qtyEl = document.getElementById('mobileDeliveryUnitQty');
                                                                const priceEl = document.getElementById('mobileDeliveryUnitPrice');
                                                                const priceLblEl = document.getElementById('mobileDeliveryUnitPriceLabel');
                                                                const subEl = document.getElementById('mobileDeliveryUnitSubtotal');
                                                                const okBtn = document.getElementById('btnConfirmMobileDeliveryUnit');
                                                                if (!modalEl || !listEl) return;
                                                                if (window.bootstrap) {
                                                                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                                                                }

                                                                const metode = getSelectedDeliveryPriceMethod();
                                                                if (titleEl) titleEl.textContent = p.nama || '-';
                                                                if (codeEl) codeEl.textContent = (p.kode_bar || p.kode) ? `Kode: ${p.kode_bar || p.kode}` : 'Pilih satuan pengiriman';
                                                                if (priceLblEl) priceLblEl.textContent = metode === 'harga_jual' ? 'Harga Jual / Satuan' : 'Harga Modal / Satuan';
                                                                if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
                                                                if (stockEl) stockEl.textContent = 'Memeriksa stok...';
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
                                                                                        return;
                                                                                    }

                    const sortedUnits = [...data.satuan_list].sort((a, b) => parseNumber(a.konversi, 1) - parseNumber(b.konversi, 1));
                                                                                    const smallestName = sortedUnits[0] ? sortedUnits[0].nama_satuan : 'pcs';
                                                                                    const rawStok = parseNumber(data.stok, parseNumber(p.stok, 0));
                                                                                    const baseModal = parseNumber(data.harga_modal, parseNumber(p.harga_modal, 0));
                                                                                    const baseJual = parseNumber(data.harga, parseNumber(p.harga_jual, 0));
                                                                                    let selIdx = sortedUnits.findIndex(u => !!u.is_default);
                                                                                    if(selIdx < 0) selIdx = 0;
                                                                                    const sortedUnits = [...data.satuan_list].sort((a, b) => parseNumber(a.konversi, 1) - parseNumber(b.konversi, 1));
                                                                                    const smallestName = sortedUnits[0] ? sortedUnits[0].nama_satuan : 'pcs';
                                                                                    const rawStok = parseNumber(data.stok, parseNumber(p.stok, 0));
                                                                                    const baseModal = parseNumber(data.harga_modal, parseNumber(p.harga_modal, 0));
                                                                                    const baseJual = parseNumber(data.harga, parseNumber(p.harga_jual, 0));
                                                                                    let selIdx = sortedUnits.findIndex(u => !!u.is_default);
                                                                                    if(selIdx < 0) selIdx = 0;

                                                                                    activeMobileDeliveryUnitState = {
                                                                                        produkId: parseInt(p.id, 10),
                                                                                        nama: data.nama || p.nama,
                                                                                        kode: data.kode || p.kode || '',
                                                                                        rawStok: rawStok,
                                                                                        baseModal: baseModal,
                                                                                        baseJual: baseJual,
                                                                                        metode: metode,
                                                                                        units: sortedUnits,
                                                                                        selectedIdx: selIdx,
                                                                                        smallestName: smallestName
                                                                                    };
                                                                                    activeMobileDeliveryUnitState = {
                                                                                        produkId: parseInt(p.id, 10),
                                                                                        nama: data.nama || p.nama,
                                                                                        kode: data.kode || p.kode || '',
                                                                                        rawStok: rawStok,
                                                                                        baseModal: baseModal,
                                                                                        baseJual: baseJual,
                                                                                        metode: metode,
                                                                                        units: sortedUnits,
                                                                                        selectedIdx: selIdx,
                                                                                        smallestName: smallestName
                                                                                    };

                                                                                    const updateSub = () => {
                                                                                        const q = parseNumber(qtyEl ? qtyEl.value : 0, 0);
                                                                                        const pr = parseNumber(priceEl ? priceEl.value : 0, 0);
                                                                                        if (subEl) subEl.textContent = 'Rp ' + formatCurrency(q * pr);
                                                                                    };
                                                                                    const updateSub = () => {
                                                                                        const q = parseNumber(qtyEl ? qtyEl.value : 0, 0);
                                                                                        const pr = parseNumber(priceEl ? priceEl.value : 0, 0);
                                                                                        if (subEl) subEl.textContent = 'Rp ' + formatCurrency(q * pr);
                                                                                    };

                                                                                    const selectIdx = (idx) => {
                                                                                        if (!activeMobileDeliveryUnitState) return;
                                                                                        activeMobileDeliveryUnitState.selectedIdx = idx;
                                                                                        const u = activeMobileDeliveryUnitState.units[idx];
                                                                                        const konv = parseNumber(u.konversi, 1);
                                                                                        const stokSatuan = konv > 0 ? (rawStok / konv) : rawStok;
                                                                                        const unitJualOverride = parseNumber(u.harga_jual, 0);
                                                                                        const estPrice = metode === 'harga_jual'
                                                                                            ? (unitJualOverride > 0 ? Math.round(unitJualOverride) : Math.round(baseJual * konv))
                                                                                            : Math.round(baseModal * konv);
                                                                                        const selectIdx = (idx) => {
                                                                                            if (!activeMobileDeliveryUnitState) return;
                                                                                            activeMobileDeliveryUnitState.selectedIdx = idx;
                                                                                            const u = activeMobileDeliveryUnitState.units[idx];
                                                                                            const konv = parseNumber(u.konversi, 1);
                                                                                            const stokSatuan = konv > 0 ? (rawStok / konv) : rawStok;
                                                                                            const unitJualOverride = parseNumber(u.harga_jual, 0);
                                                                                            const estPrice = metode === 'harga_jual'
                                                                                                ? (unitJualOverride > 0 ? Math.round(unitJualOverride) : Math.round(baseJual * konv))
                                                                                                : Math.round(baseModal * konv);

                                                                                            if (priceEl) priceEl.value = String(estPrice);
                                                                                            if (stockEl) stockEl.textContent = `Stok tersedia: ${formatNumber(stokSatuan)} ${u.nama_satuan} (${formatNumber(rawStok)} ${smallestName})`;
                                                                                            listEl.querySelectorAll('.mobile-deliv-unit-card').forEach((c, cIdx) => c.classList.toggle('is-selected', cIdx === idx));
                                                                                            updateSub();
                                                                                        };
                                                                                        if (priceEl) priceEl.value = String(estPrice);
                                                                                        if (stockEl) stockEl.textContent = `Stok tersedia: ${formatNumber(stokSatuan)} ${u.nama_satuan} (${formatNumber(rawStok)} ${smallestName})`;
                                                                                        listEl.querySelectorAll('.mobile-deliv-unit-card').forEach((c, cIdx) => c.classList.toggle('is-selected', cIdx === idx));
                                                                                        updateSub();
                                                                                    };

                                                                                    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
                                                                                    listEl.innerHTML = sortedUnits.map((u, idx) => {
                                                                                        const konv = parseNumber(u.konversi, 1);
                                                                                        const unitJualOverride = parseNumber(u.harga_jual, 0);
                                                                                        const estPrice = metode === 'harga_jual'
                                                                                            ? (unitJualOverride > 0 ? Math.round(unitJualOverride) : Math.round(baseJual * konv))
                                                                                            : Math.round(baseModal * konv);
                                                                                        const konvDesc = (idx === 0 && konv === 1) ? 'Satuan terkecil (dasar)' : `1 ${esc(u.nama_satuan)} = ${formatQty(konv)} ${esc(smallestName)}`;
                                                                                        return `
                        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
                        listEl.innerHTML = sortedUnits.map((u, idx) => {
                            const konv = parseNumber(u.konversi, 1);
                            const unitJualOverride = parseNumber(u.harga_jual, 0);
                            const estPrice = metode === 'harga_jual'
                                ? (unitJualOverride > 0 ? Math.round(unitJualOverride) : Math.round(baseJual * konv))
                                : Math.round(baseModal * konv);
                            const konvDesc = (idx === 0 && konv === 1) ? 'Satuan terkecil (dasar)' : `1 ${ esc(u.nama_satuan) } = ${ formatQty(konv) } ${ esc(smallestName) } `;
                            return `
                                                                                            < div class="mobile-deliv-unit-card ${idx === selIdx ? 'is-selected' : ''}" data - unit - idx="${idx}" >
                        <div>
                            <div class="fw-bold text-dark">${esc(u.nama_satuan)} ${u.is_default ? '<span class="badge bg-success-subtle text-success ms-1" style="font-size:10px;">Default</span>' : ''}</div>
                            <div class="small text-muted">${konvDesc}</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-success small">Rp ${formatCurrency(estPrice)}</div>
                            <div class="text-muted" style="font-size:11px;">per ${esc(u.nama_satuan)}</div>
                        </div>
                    </div >
                                                                                            `;
                    }).join('');
                        }).join('');

                    listEl.querySelectorAll('.mobile-deliv-unit-card').forEach(card => {
                        card.addEventListener('click', function () {
                            const idx = parseInt(this.getAttribute('data-unit-idx'), 10);
                            if (!isNaN(idx)) selectIdx(idx);
                        listEl.querySelectorAll('.mobile-deliv-unit-card').forEach(card => {
                            card.addEventListener('click', function () {
                                const idx = parseInt(this.getAttribute('data-unit-idx'), 10);
                                if (!isNaN(idx)) selectIdx(idx);
                            });
                        });
                    });

                    if (qtyEl) qtyEl.oninput = updateSub;
                    if (priceEl) priceEl.oninput = updateSub;
                        if (qtyEl) qtyEl.oninput = updateSub;
                        if (priceEl) priceEl.oninput = updateSub;

                    selectIdx(selIdx);
                    if (okBtn) okBtn.disabled = false;
                },
                error: function () {
                    listEl.innerHTML = '';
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

            $(document).on('click', '#btnConfirmMobileDeliveryUnit', function () {
                if (!activeMobileDeliveryUnitState) return;
                const u = activeMobileDeliveryUnitState.units[activeMobileDeliveryUnitState.selectedIdx];
                const errEl = document.getElementById('mobileDeliveryUnitErrorBox');
                const qtyEl = document.getElementById('mobileDeliveryUnitQty');
                const priceEl = document.getElementById('mobileDeliveryUnitPrice');

                const qty = parseNumber(qtyEl ? qtyEl.value : 0, 0);
                const price = parseNumber(priceEl ? priceEl.value : -1, -1);

                if (!u || !u.nama_satuan) {
                    if (errEl) { errEl.textContent = 'Pilih satuan terlebih dahulu.'; errEl.style.display = 'block'; }
                    return;
                }
                if (qty <= 0) {
                    if (errEl) { errEl.textContent = 'Jumlah kirim harus lebih dari 0.'; errEl.style.display = 'block'; }
                    if (qtyEl) qtyEl.focus();
                    return;
                }
                if (price < 0) {
                    if (errEl) { errEl.textContent = 'Harga per satuan tidak boleh negatif.'; errEl.style.display = 'block'; }
                    if (priceEl) priceEl.focus();
                    return;
                }

                const konv = parseNumber(u.konversi, 1);
                const satuan = u.nama_satuan;
                const satuanId = u.satuan_id ? parseInt(u.satuan_id, 10) : null;
                const psId = u.produk_satuan_id ? parseInt(u.produk_satuan_id, 10) : 0;
                const reqKonv = qty * konv;

                // Hitung total kebutuhan stok untuk produk ini di keranjang
                const existingOtherKonv = deliveryCart.reduce((acc, it, idx) => {
                    if (parseInt(it.produk_id, 10) === activeMobileDeliveryUnitState.produkId && String(it.satuan || '') !== String(satuan)) {
                        return acc + parseNumber(it.jumlah_konversi, it.jumlah * (it.konversi_satuan || 1));
                    }
                    return acc;
                }, 0);

                const existingIndex = deliveryCart.findIndex(item =>
                    parseInt(item.produk_id, 10) === activeMobileDeliveryUnitState.produkId &&
                    String(item.satuan || '') === String(satuan)
                );
                const curSameKonv = existingIndex !== -1 ? parseNumber(deliveryCart[existingIndex].jumlah_konversi, 0) : 0;

                if ((existingOtherKonv + curSameKonv + reqKonv) > activeMobileDeliveryUnitState.rawStok + 0.0001) {
                    const maxQty = konv > 0 ? Math.max(0, (activeMobileDeliveryUnitState.rawStok - existingOtherKonv - curSameKonv) / konv) : 0;
                    if (errEl) {
                        errEl.textContent = 'Gagal memuat satuan produk dari server. Periksa koneksi lalu coba lagi.';
                        errEl.textContent = `Jumlah kirim melebihi stok tersedia(maksimal ${ formatNumber(maxQty) } ${ satuan }).`;
                        errEl.style.display = 'block';
                    }
                    if (qtyEl) qtyEl.focus();
                    return;
                }
            });
        }

        $(document).on('click', '#btnConfirmMobileDeliveryUnit', function () {
            if (!activeMobileDeliveryUnitState) return;
            const u = activeMobileDeliveryUnitState.units[activeMobileDeliveryUnitState.selectedIdx];
            const errEl = document.getElementById('mobileDeliveryUnitErrorBox');
            const qtyEl = document.getElementById('mobileDeliveryUnitQty');
            const priceEl = document.getElementById('mobileDeliveryUnitPrice');
                const stokSatuan = konv > 0 ? (activeMobileDeliveryUnitState.rawStok / konv) : activeMobileDeliveryUnitState.rawStok;

            const qty = parseNumber(qtyEl ? qtyEl.value : 0, 0);
            const price = parseNumber(priceEl ? priceEl.value : -1, -1);
                if (existingIndex !== -1) {
                    deliveryCart[existingIndex].jumlah += qty;
                    deliveryCart[existingIndex].jumlah_konversi = deliveryCart[existingIndex].jumlah * konv;
                    deliveryCart[existingIndex].harga_per_unit = price;
                    deliveryCart[existingIndex].subtotal = deliveryCart[existingIndex].jumlah * price;
                } else {
                    const kg = extractKgFromName(activeMobileDeliveryUnitState.nama);
                    deliveryCart.push({
                        produk_id: activeMobileDeliveryUnitState.produkId,
                        nama_produk: activeMobileDeliveryUnitState.nama,
                        kode: activeMobileDeliveryUnitState.kode,
                        jumlah: qty,
                        satuan: satuan,
                        satuan_id: satuanId,
                        produk_satuan_id: psId,
                        konversi_satuan: konv,
                        jumlah_konversi: reqKonv,
                        raw_stok: activeMobileDeliveryUnitState.rawStok,
                        stok_satuan: stokSatuan,
                        harga_per_unit: price,
                        modal_per_kg: (kg && kg > 0) ? (activeMobileDeliveryUnitState.baseModal / kg) : 0,
                        subtotal: qty * price
                    });
                }

            if (!u || !u.nama_satuan) {
                if (errEl) { errEl.textContent = 'Pilih satuan terlebih dahulu.'; errEl.style.display = 'block'; }
                return;
            }
            if (qty <= 0) {
                if (errEl) { errEl.textContent = 'Jumlah kirim harus lebih dari 0.'; errEl.style.display = 'block'; }
                if (qtyEl) qtyEl.focus();
                return;
            }
            if (price < 0) {
                if (errEl) { errEl.textContent = 'Harga per satuan tidak boleh negatif.'; errEl.style.display = 'block'; }
                if (priceEl) priceEl.focus();
                return;
            }
                renderDeliveryCart();

            const konv = parseNumber(u.konversi, 1);
            const satuan = u.nama_satuan;
            const satuanId = u.satuan_id ? parseInt(u.satuan_id, 10) : null;
            const psId = u.produk_satuan_id ? parseInt(u.produk_satuan_id, 10) : 0;
            const reqKonv = qty * konv;
                const modalEl = document.getElementById('mobileDeliveryUnitModal');
                if (modalEl && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }

            // Hitung total kebutuhan stok untuk produk ini di keranjang
            const existingOtherKonv = deliveryCart.reduce((acc, it, idx) => {
                if (parseInt(it.produk_id, 10) === activeMobileDeliveryUnitState.produkId && String(it.satuan || '') !== String(satuan)) {
                    return acc + parseNumber(it.jumlah_konversi, it.jumlah * (it.konversi_satuan || 1));
                $('#mobileDeliveryCatalogSearch').val('');
                $('#entryDeliverySearchInput').val('');
                if (typeof fetchDeliveryCatalogPage === 'function') {
                    fetchDeliveryCatalogPage({ reset: true, q: '' });
                }
                return acc;
            }, 0);
                setMobileDeliveryView('catalog');
            });

            const existingIndex = deliveryCart.findIndex(item =>
                parseInt(item.produk_id, 10) === activeMobileDeliveryUnitState.produkId &&
                String(item.satuan || '') === String(satuan)
            );
            const curSameKonv = existingIndex !== -1 ? parseNumber(deliveryCart[existingIndex].jumlah_konversi, 0) : 0;
            let deliveryMobileSearchTimer = null;
            $(document).on('input', '#mobileDeliveryCatalogSearch', function () {
                const q = $(this).val().trim();
                clearTimeout(deliveryMobileSearchTimer);
                deliveryMobileSearchTimer = setTimeout(function () {
                    fetchDeliveryCatalogPage({ reset: true, q: q });
                }, 250);
            });

            if ((existingOtherKonv + curSameKonv + reqKonv) > activeMobileDeliveryUnitState.rawStok + 0.0001) {
                const maxQty = konv > 0 ? Math.max(0, (activeMobileDeliveryUnitState.rawStok - existingOtherKonv - curSameKonv) / konv) : 0;
                if (errEl) {
                    errEl.textContent = `Jumlah kirim melebihi stok tersedia(maksimal ${ formatNumber(maxQty) } ${ satuan }).`;
                    errEl.style.display = 'block';
            const stokSatuan = konv > 0 ? (activeMobileDeliveryUnitState.rawStok / konv) : activeMobileDeliveryUnitState.rawStok;
            $(document).on('click', '#btnDeliveryLoadMoreMobile', function (e) {
                e.preventDefault();
                fetchDeliveryCatalogPage({ reset: false });
            });

            if (existingIndex !== -1) {
                deliveryCart[existingIndex].jumlah += qty;
                deliveryCart[existingIndex].jumlah_konversi = deliveryCart[existingIndex].jumlah * konv;
                deliveryCart[existingIndex].harga_per_unit = price;
                deliveryCart[existingIndex].subtotal = deliveryCart[existingIndex].jumlah * price;
            } else {
                const kg = extractKgFromName(activeMobileDeliveryUnitState.nama);
                deliveryCart.push({
                    produk_id: activeMobileDeliveryUnitState.produkId,
                    nama_produk: activeMobileDeliveryUnitState.nama,
                    kode: activeMobileDeliveryUnitState.kode,
                    jumlah: qty,
                    satuan: satuan,
                    satuan_id: satuanId,
                    produk_satuan_id: psId,
                    konversi_satuan: konv,
                    jumlah_konversi: reqKonv,
                    raw_stok: activeMobileDeliveryUnitState.rawStok,
                    stok_satuan: stokSatuan,
                    harga_per_unit: price,
                    modal_per_kg: (kg && kg > 0) ? (activeMobileDeliveryUnitState.baseModal / kg) : 0,
                    subtotal: qty * price
                });
            function renderMobileDeliveryCatalog() {
                const wrap = document.getElementById('mobileDeliveryCatalogWrap');
                const grid = document.getElementById('mobileDeliveryCatalogGrid');
                const countEl = document.getElementById('mobileDeliveryCatalogCount');
                if (!grid) return;

            renderDeliveryCart();
                if (wrap) wrap.style.display = 'block';

            const modalEl = document.getElementById('mobileDeliveryUnitModal');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                const items = deliveryCatalogState.items || [];
                if (countEl) countEl.textContent = String(deliveryCatalogState.total || items.length);

                if (items.length === 0) {
                    grid.innerHTML = deliveryCatalogState.isLoading
                        ? '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat katalog produk...</div>'
                        : '<div class="text-center text-muted small py-3">Produk tidak ditemukan</div>';
                    return;
                }

                const metode = getSelectedDeliveryPriceMethod();
                const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
                let html = items.map(p => {
                    const stok = parseNumber(p.stok, 0);
                    const lowClass = stok <= 0 ? 'text-danger' : 'text-success';
                    const refPrice = metode === 'harga_jual' ? parseNumber(p.harga_jual, 0) : parseNumber(p.harga_modal, 0);
                    const code = p.kode_bar || p.kode || '';
                    return `
                        <button type="button" class="mobile-deliv-prod-card" data-id="${esc(p.id)}">
                            <div>
                                <div class="fw-semibold text-dark text-truncate">${esc(p.nama)}</div>
                                <div class="small text-muted">${code ? esc(code) + ' • ' : ''}<span class="${lowClass} fw-semibold">Stok: ${formatNumber(stok)}</span></div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <div class="fw-bold text-success small">${refPrice > 0 ? 'Rp ' + formatCurrency(refPrice) : '-'}</div>
                                <span class="badge bg-light text-secondary border mt-1"><i class="fas fa-plus me-1"></i>Pilih</span>
                            </div>
                        </button>
                    `;
                }).join('');

                if (deliveryCatalogState.isLoading) {
                    html += '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
                } else if (deliveryCatalogState.hasMore) {
                    html += `<button type="button" class="btn btn-sm btn-outline-success w-100 mt-1" id="btnDeliveryLoadMoreMobile">Muat lebih banyak (${items.length}/${deliveryCatalogState.total})</button>`;
                }

                grid.innerHTML = html;
            }