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
    if (typeof window.POS_CURRENT_USER_ID !== 'undefined' && Number(window.POS_CURRENT_USER_ID) > 0) {
        return 'u_' + String(window.POS_CURRENT_USER_ID);
    }
    if (typeof window.POS_CURRENT_USERNAME === 'string' && window.POS_CURRENT_USERNAME.trim() !== '') {
        return 'u_' + window.POS_CURRENT_USERNAME.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '_');
    }
    return 'u_guest';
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

function saveDeliveryDraftStorage() {
    try {
        if (!Array.isArray(deliveryCart) || deliveryCart.length === 0) {
            localStorage.removeItem(DELIVERY_DRAFT_STORAGE_KEY);
            updateDeliveryDraftBanner();
            return;
        }
        const payload = {
            cart: deliveryCart,
            toko_asal: ($('#toko_asal').val() || ''),
            toko_tujuan: ($('#toko_tujuan').val() || ''),
            tanggal_pengiriman: ($('#tanggal_pengiriman').val() || ''),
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
        if (parsed && Array.isArray(parsed.cart) && parsed.cart.length > 0) {
            deliveryCart = parsed.cart;
            window.deliveryCart = deliveryCart;
            if (typeof parsed.toko_asal === 'string' && parsed.toko_asal !== '') $('#toko_asal').val(parsed.toko_asal);
            if (typeof parsed.toko_tujuan === 'string' && parsed.toko_tujuan !== '') $('#toko_tujuan').val(parsed.toko_tujuan);
            if (typeof parsed.tanggal_pengiriman === 'string' && parsed.tanggal_pengiriman !== '') $('#tanggal_pengiriman').val(parsed.tanggal_pengiriman);
            if (typeof parsed.keterangan === 'string' && parsed.keterangan !== '') $('#keterangan').val(parsed.keterangan);
            renderDeliveryCart();
        }
        updateDeliveryDraftBanner();
    } catch (e) {
        console.warn('Gagal memulihkan draft pengiriman:', e);
        updateDeliveryDraftBanner();
    }
}

function clearDeliveryDraftStorage() {
    try {
        localStorage.removeItem(DELIVERY_DRAFT_STORAGE_KEY);
        updateDeliveryDraftBanner();
    } catch (e) {
        console.warn('Gagal menghapus draft pengiriman:', e);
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
        $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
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
        doReset();
    }
}

window.saveDeliveryDraftStorage = saveDeliveryDraftStorage;
window.clearDeliveryDraftStorage = clearDeliveryDraftStorage;
window.discardDeliveryDraft = discardDeliveryDraft;

function getDeliveryDraftStorageKey() {
    const uKey = String(window.POS_CURRENT_USER_KEY || 'guest').replace(/[^a-zA-Z0-9_-]/g, '_');
    return 'pos_draft_pengiriman_u_' + uKey;
}

function updateDeliveryDraftNotice() {
    const notice = document.getElementById('deliveryDraftNotice');
    const countText = document.getElementById('deliveryDraftCountText');
    if (!notice) return;
    if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
        if (countText) countText.textContent = deliveryCart.length + ' item';
        notice.style.display = 'flex';
    } else {
        notice.style.display = 'none';
    }
}

function saveDeliveryDraftToStorage() {
    if (!deliveryDraftReady) return;
    try {
        const hasItems = Array.isArray(deliveryCart) && deliveryCart.length > 0;
        const asal = ($('#toko_asal').val() || '').trim();
        const tujuan = ($('#toko_tujuan').val() || '').trim();
        const ket = ($('#keterangan').val() || '').trim();
        if (!hasItems && !asal && !tujuan && !ket) {
            localStorage.removeItem(getDeliveryDraftStorageKey());
            updateDeliveryDraftNotice();
            return;
        }
        const payload = {
            userKey: String(window.POS_CURRENT_USER_KEY || 'guest'),
            updatedAt: new Date().toISOString(),
            header: {
                toko_asal: asal,
                toko_tujuan: tujuan,
                tanggal_pengiriman: $('#tanggal_pengiriman').val() || '',
                keterangan: ket
            },
            cart: deliveryCart
        };
        localStorage.setItem(getDeliveryDraftStorageKey(), JSON.stringify(payload));
        updateDeliveryDraftNotice();
    } catch (e) {
        console.warn('Gagal menyimpan draft pengiriman:', e);
    }
}

function loadDeliveryDraftFromStorage() {
    try {
        const raw = localStorage.getItem(getDeliveryDraftStorageKey());
        if (!raw) {
            deliveryDraftReady = true;
            updateDeliveryDraftNotice();
            return;
        }
        const parsed = JSON.parse(raw);
        const savedCart = Array.isArray(parsed.cart) ? parsed.cart : [];
        if (parsed.header) {
            if (parsed.header.toko_asal) $('#toko_asal').val(parsed.header.toko_asal);
            if (parsed.header.toko_tujuan) $('#toko_tujuan').val(parsed.header.toko_tujuan);
            if (parsed.header.tanggal_pengiriman) $('#tanggal_pengiriman').val(parsed.header.tanggal_pengiriman);
            if (parsed.header.keterangan) $('#keterangan').val(parsed.header.keterangan);
        }
        deliveryCart = savedCart.map(item => ({
            ...item,
            jumlah: parseNumber(item.jumlah, 1),
            konversi_satuan: parseNumber(item.konversi_satuan, 1) || 1,
            jumlah_konversi: parseNumber(item.jumlah_konversi, parseNumber(item.jumlah, 1) * (parseNumber(item.konversi_satuan, 1) || 1)),
            harga_per_unit: parseNumber(item.harga_per_unit, 0),
            subtotal: parseNumber(item.subtotal, parseNumber(item.jumlah, 1) * parseNumber(item.harga_per_unit, 0))
        }));
        window.deliveryCart = deliveryCart;
        deliveryDraftReady = true;
        renderDeliveryCart();
        updateDeliveryDraftNotice();
    } catch (e) {
        console.warn('Gagal memulihkan draft pengiriman:', e);
        deliveryDraftReady = true;
    }
}

function clearDeliveryDraftFromStorage() {
    try {
        localStorage.removeItem(getDeliveryDraftStorageKey());
    } catch (e) { }
    updateDeliveryDraftNotice();
}

window.discardDeliveryDraft = function () {
    $('#reset-pengiriman-btn').trigger('click');
};

function parseNumber(value, fallback = 0) {
    const parsed = parseFloat(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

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
                }
            }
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

async function fetchDeliveryCatalogPage(opts) {
                    const options = opts || {};
                    const isReset = !!options.reset;
                    if (options.q !== undefined) deliveryCatalogState.q = String(options.q || '').trim();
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
                        }
                    }
                    if (!isReset && (!deliveryCatalogState.hasMore || deliveryCatalogState.isLoading)) {
                        return deliveryCatalogState.items;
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
                                    return deliveryCatalogState.items;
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
                    return deliveryCatalogState.items;
                }

function fetchDeliveryProdukList() {
                    if (deliveryCatalogState.items.length > 0) {
                        return Promise.resolve(deliveryCatalogState.items);
                    }
                    return fetchDeliveryCatalogPage({ reset: true, q: '' });
                }
                    if (deliveryCatalogState.items.length > 0) {
                return Promise.resolve(deliveryCatalogState.items);
            }
            return fetchDeliveryCatalogPage({ reset: true, q: '' });
        }

        $(document).ready(function () {
            console.log('Pengiriman Antar Toko JS loaded');
            console.log('Pengiriman Antar Toko JS loaded');

            // Auto open list tab if url parameter tab=list
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('tab') === 'list') {
                const listTabBtn = document.getElementById('list-tab');
                if (listTabBtn) {
                    const tab = new bootstrap.Tab(listTabBtn);
                    tab.show();
                }
            }
            // Auto open list tab if url parameter tab=list
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('tab') === 'list') {
                const listTabBtn = document.getElementById('list-tab');
                if (listTabBtn) {
                    const tab = new bootstrap.Tab(listTabBtn);
                    tab.show();
                }
            }

            // Pulihkan draft pengiriman lokal per akun jika tersedia
            loadDeliveryDraftStorage();
            // Pulihkan draft pengiriman lokal per akun jika tersedia
            loadDeliveryDraftStorage();

            // Simpan perubahan header ke draft jika keranjang berisi
            $('#toko_asal, #toko_tujuan, #tanggal_pengiriman, #keterangan').on('input change', function () {
                if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                    saveDeliveryDraftStorage();
                }
            });
            // Simpan perubahan header ke draft jika keranjang berisi
            $('#toko_asal, #toko_tujuan, #tanggal_pengiriman, #keterangan').on('input change', function () {
                if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
                    saveDeliveryDraftStorage();
                }
            });

            // Load initial 25 products (no full-table load)
            fetchDeliveryCatalogPage({ reset: true, q: '' });
            // Populate hidden entry select with products
            fetchDeliveryProdukList().then(function (products) {
                const $select = $('#entryDeliveryProductSelect');
                $select.find('option:not(:first)').remove();
                products.forEach(function (p) {
                    $select.append(
                        $('<option>', {
                            value: p.id,
                            text: p.nama + (p.kode ? ' (' + p.kode + ')' : '')
                        })
                            .attr('data-name', p.nama)
                            .attr('data-kode', p.kode || '')
                            .attr('data-modal', parseNumber(p.harga_modal, 0))
                    );
                });
                renderMobileDeliveryCatalog();
            });
            // Load initial 25 products (no full-table load)
            fetchDeliveryCatalogPage({ reset: true, q: '' });

            // Setup autocomplete toko asal dan tujuan
            setupTokoAutocomplete();
            // Setup autocomplete toko asal dan tujuan
            setupTokoAutocomplete();

            // Setup typeahead search for product entry
            setupProductTypeahead();
            // Setup typeahead search for product entry
            setupProductTypeahead();

            // Event Add to Cart
            $('#entryDeliveryAddBtn').on('click', function (e) {
                e.preventDefault();
                addEntryToCart();
            });
            // Event Add to Cart
            $('#entryDeliveryAddBtn').on('click', function (e) {
                e.preventDefault();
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
            });

            // Reset Form (dengan konfirmasi jika draft berisi)
            $('#reset-pengiriman-btn').on('click', function () {
                discardDeliveryDraft();
            });
            // Reset Form (dengan konfirmasi jika draft berisi)
            $('#reset-pengiriman-btn').on('click', function () {
                discardDeliveryDraft();
            });

            // Delete button in list
            $(document).on('click', '.delete-pengiriman-btn', function (e) {
                e.preventDefault();
                const pengirimanId = $(this).data('id');
                const ask = (message, options) => {
                    if (typeof showConfirmDialog === 'function') {
                        return showConfirmDialog(message, options);
                    }
                    return Promise.resolve(confirm(message));
                };
                // Reset Form (dengan konfirmasi sebelum menghapus draft)
                $('#reset-pengiriman-btn').on('click', function () {
                    const hasDraft = (Array.isArray(deliveryCart) && deliveryCart.length > 0) || ($('#toko_asal').val() || '').trim() !== '' || ($('#toko_tujuan').val() || '').trim() !== '';
                    const performReset = function () {
                        deliveryCart = [];
                        window.deliveryCart = deliveryCart;
                        clearDeliveryDraftFromStorage();
                        renderDeliveryCart();
                        $('#pengiriman-form')[0].reset();
                        $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
                        $('#entryDeliverySearchInput').val('').removeData('selected-id').removeData('selected-name');
                        $('#entryDeliveryProductSelect').val('');
                        $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                        $('#entryDeliveryStockInfo').text('');
                        $('#entryDeliveryPriceInfo').text('');
                        $('#mobileSelectedDeliveryBanner').hide();
                        $('#mobileSelectedDeliveryText').empty();
                    };
                    if (!hasDraft) {
                        performReset();
                        return;
                    }
                    const ask = (message, options) => (typeof showConfirmDialog === 'function')
                        ? showConfirmDialog(message, options)
                        : Promise.resolve(confirm(message));
                    ask('Yakin ingin membatalkan & menghapus draft pengiriman yang ada di keranjang?', {
                        title: 'Konfirmasi Batal Draft Pengiriman',
                        confirmText: 'Ya, Hapus Draft',
                        tone: 'warning'
                    }).then((confirmed) => {
                        if (confirmed) performReset();
                    });
                });

                ask('Apakah Anda yakin ingin menghapus pengiriman ini?', {
                    title: 'Konfirmasi Hapus',
                    confirmText: 'Ya, Hapus',
                    tone: 'danger'
                }).then((confirmed) => {
                    if (!confirmed) return;
                    window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
                });
            });
            // Delete button in list
            $(document).on('click', '.delete-pengiriman-btn', function (e) {
                e.preventDefault();
                const pengirimanId = $(this).data('id');
                const ask = (message, options) => {
                    if (typeof showConfirmDialog === 'function') {
                        return showConfirmDialog(message, options);
                    }
                    return Promise.resolve(confirm(message));
                };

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
                ask('Apakah Anda yakin ingin menghapus pengiriman ini?', {
                    title: 'Konfirmasi Hapus',
                    confirmText: 'Ya, Hapus',
                    tone: 'danger'
                }).then((confirmed) => {
                    if (!confirmed) return;
                    window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
                });
            });

            $('#btnClearSearchPengiriman').on('click', function () {
                $('#searchPengirimanTable').val('').trigger('input');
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
                });
            });

            // Validasi toko asal & tujuan beda
            $('#toko_asal, #toko_tujuan').on('input change', function () {
                const tokoAsal = ($('#toko_asal').val() || '').trim();
                const tokoTujuan = ($('#toko_tujuan').val() || '').trim();
                $('#btnClearSearchPengiriman').on('click', function () {
                    $('#searchPengirimanTable').val('').trigger('input');
                });

                if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
                    alert('Toko asal dan toko tujuan harus berbeda!');
                    $(this).val('').focus();
                }
            });
        });
        // Validasi toko asal & tujuan beda
        $('#toko_asal, #toko_tujuan').on('input change', function () {
            const tokoAsal = ($('#toko_asal').val() || '').trim();
            const tokoTujuan = ($('#toko_tujuan').val() || '').trim();

            const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history';
            if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
                alert('Toko asal dan toko tujuan harus berbeda!');
                $(this).val('').focus();
            }
        });
    });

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
            function pushName(raw) {
                const val = String(raw || '').trim();
                if (!val) return;
                const low = val.toLowerCase();
                if (dummy.has(low) || seen.has(low)) return;
                seen.add(low);
                merged.push(val);
            }

            merged.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
            tokoList.length = 0;
            merged.forEach(t => tokoList.push(t));
            return tokoList;
        }
        tokoList.forEach(pushName);
        try {
            const saved = JSON.parse(localStorage.getItem(TOKO_HISTORY_STORAGE_KEY) || '[]');
            if (Array.isArray(saved)) saved.forEach(pushName);
        } catch (e) { }

        function rememberTokoName(raw) {
            const val = String(raw || '').trim();
            if (!val) return;
            const low = val.toLowerCase();
            if (low === 'toko a' || low === 'toko b' || low === 'toko c') return;
            merged.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
            tokoList.length = 0;
            merged.forEach(t => tokoList.push(t));
            return tokoList;
        }

        if (typeof tokoList !== 'undefined' && Array.isArray(tokoList)) {
            const exists = tokoList.some(t => String(t).trim().toLowerCase() === low);
            if (!exists) {
                tokoList.push(val);
                tokoList.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
            }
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
    function rememberTokoName(raw) {
        const val = String(raw || '').trim();
        if (!val) return;
        const low = val.toLowerCase();
        if (low === 'toko a' || low === 'toko b' || low === 'toko c') return;

        function setupTokoAutocomplete() {
            if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return;
            loadRememberedTokoList();
            if (typeof tokoList !== 'undefined' && Array.isArray(tokoList)) {
                const exists = tokoList.some(t => String(t).trim().toLowerCase() === low);
                if (!exists) {
                    tokoList.push(val);
                    tokoList.sort((a, b) => a.localeCompare(b, 'id', { sensitivity: 'base' }));
                }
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

    if (typeof $.fn.autocomplete !== 'function') return;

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
                        source: function (request, response) {
                            const term = request.term.toLowerCase();
                            const matches = tokoList.filter(function (toko) {
                                return toko.toLowerCase().indexOf(term) >= 0;
                            });
                            response(matches.length > 0 ? matches : [request.term]);
                        },
                        source: buildSource('#toko_asal'),
                        minLength: 0,
                        select: function (event, ui) {
                            $('#toko_tujuan').val(ui.item.value);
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
        }
    });

    $('#toko_asal, #toko_tujuan')
                    $('#toko_asal, #toko_tujuan').on('focus', function () {
                        if ($(this).data('ui-autocomplete')) {
                            $(this).autocomplete('search', $(this).val());
                        }
                    });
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
                        if($(this).data('ui-autocomplete')) {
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
            const kode = p.kode ? `[${p.kode}] ` : '';
            const stokText = typeof p.stok !== 'undefined' ? ` (Stok: ${formatNumber(p.stok)})` : '';
            const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
            const safeName = $('<div>').text(p.nama || '').html();
            return `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small delivery-entry-sug-item" data-id="${p.id}" data-name="${safeName}">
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
    }
        if (deliveryCatalogState.isLoading) {
            html += '<div class="list-group-item text-center text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
        } else if (deliveryCatalogState.hasMore) {
            html += `<button type="button" class="list-group-item list-group-item-action text-center text-primary fw-semibold py-2 small" id="btnDeliveryLoadMoreDesktop">Muat lebih banyak (${matches.length}/${deliveryCatalogState.total})</button>`;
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
    }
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
        e.preventDefault();
        e.stopPropagation();
        fetchDeliveryCatalogPage({ reset: false }).then(drawSuggestionsHtml);
    });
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
                    if (match) {
                        $(this).val(match.nama);
                        $(this).data('selected-id', match.id);
                        $(this).data('selected-name', match.nama);
                        if ($select.find(`option[value = "${match.id}"]`).length === 0) {
                            $select.append(new Option(match.nama, match.id, true, true));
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
                    if (match) {
                        $(this).val(match.nama);
                        $(this).data('selected-id', match.id);
                        $(this).data('selected-name', match.nama);
                        if ($select.find(`option[value="${match.id}"]`).length === 0) {
                            $select.append(new Option(match.nama, match.id, true, true));
                        }
                        $select.val(match.id);
                        $suggestions.hide();
                        loadUnitsForDeliveryProduct(match.id);
                        $('#entryDeliveryQty').focus();
                    }
                }
            }
        }
    });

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
                                loadUnitsForDeliveryProduct(match.id);
                                $('#entryDeliveryQty').focus();
                            }
                        }
                        });

                        // Satuan change
                        $('#entryDeliveryUnit').on('change', function () {
                            updateUnitStockAndPrice();
                        });
                    }
                }
            });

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
                    function loadUnitsForDeliveryProduct(produkId) {
                        if (!produkId) return;

            $(document).on('click', function (e) {
                if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
                    $suggestions.hide();
                }
            });
                        $.ajax({
                            url: 'api/get_produk_detail.php',
                            type: 'GET',
                            data: { id: produkId },
                            dataType: 'json',
                            success: function (data) {
                                const $unitSelect = $('#entryDeliveryUnit');
                                $unitSelect.empty();
                                $unitSelect.data('produk-id', produkId);

            // Satuan change
            $('#entryDeliveryUnit').on('change', function () {
                updateUnitStockAndPrice();
            });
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

function loadUnitsForDeliveryProduct(produkId) {
            if (!produkId) return;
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

            $.ajax({
                url: 'api/get_produk_detail.php',
                type: 'GET',
                data: { id: produkId },
                dataType: 'json',
                success: function (data) {
                    const $unitSelect = $('#entryDeliveryUnit');
                    $unitSelect.empty();
                    $unitSelect.data('produk-id', produkId);
                                    $unitSelect.append(option);
                                });

                    const unitList = Array.isArray(data.satuan_list) && data.satuan_list.length > 0
                        ? data.satuan_list
                        : [{
                            produk_satuan_id: null,
                            satuan_id: null,
                            nama_satuan: data.satuan || 'pcs',
                            konversi: parseNumber(data.berat_kg, 1),
                            is_default: true
                        }];
                                if (!$unitSelect.val() && unitList.length > 0) {
                                    $unitSelect.val(unitList[0].nama_satuan);
                                }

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
                                const rawStok = parseNumber(data.stok, 0);
                                const modalDasar = parseNumber(data.harga_modal, 0);
                                $unitSelect.data('raw-stok', rawStok);
                                $unitSelect.data('modal-dasar', modalDasar);

                        $unitSelect.append(option);
                    });

                    if (!$unitSelect.val() && unitList.length > 0) {
                        $unitSelect.val(unitList[0].nama_satuan);
                                updateUnitStockAndPrice(data.nama);
                            },
                            error: function () {
                                console.error('Gagal mengambil detail produk pengiriman');
                            }
                        });
                    }

                    const rawStok = parseNumber(data.stok, 0);
                    const modalDasar = parseNumber(data.harga_modal, 0);
                    $unitSelect.data('raw-stok', rawStok);
                    $unitSelect.data('modal-dasar', modalDasar);
                    function updateUnitStockAndPrice(productName = '') {
                        const $unitSelect = $('#entryDeliveryUnit');
                        const $opt = $unitSelect.find('option:selected');
                        const konversi = parseNumber($opt.data('konversi'), 1);
                        const rawStok = parseNumber($unitSelect.data('raw-stok'), 0);
                        const modalDasar = parseNumber($unitSelect.data('modal-dasar'), 0);

                    updateUnitStockAndPrice(data.nama);
                },
                error: function () {
                    console.error('Gagal mengambil detail produk pengiriman');
                }
            });
        }
                        const unitName = $opt.val() || 'pcs';
                        const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

function updateUnitStockAndPrice(productName = '') {
            const $unitSelect = $('#entryDeliveryUnit');
            const $opt = $unitSelect.find('option:selected');
            const konversi = parseNumber($opt.data('konversi'), 1);
            const rawStok = parseNumber($unitSelect.data('raw-stok'), 0);
            const modalDasar = parseNumber($unitSelect.data('modal-dasar'), 0);
                        $('#entryDeliveryStockInfo').html(`✓ Stok Tersedia: <strong>${formatNumber(stokSatuan)} ${unitName}</strong> (Dasar: ${ formatNumber(rawStok)
            })`);

            const unitName = $opt.val() || 'pcs';
            const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;
                        const estimasiHarga = modalDasar * konversi;
                        $('#entryDeliveryPrice').val(estimasiHarga > 0 ? estimasiHarga : modalDasar);

            $('#entryDeliveryStockInfo').html(`✓ Stok Tersedia: <strong>${formatNumber(stokSatuan)} ${unitName}</strong> (Dasar: ${ formatNumber(rawStok)
        })`);
                        const name = productName || $('#entryDeliverySearchInput').val();
                        const kg = extractKgFromName(name);
                        if (kg && kg > 0 && modalDasar > 0) {
                            $('#entryDeliveryPriceInfo').text(`Estimasi Modal: Rp ${ formatCurrency(modalDasar / kg) } / kg`);
    } else {
        $('#entryDeliveryPriceInfo').text('');
    }
}

const estimasiHarga = modalDasar * konversi;
$('#entryDeliveryPrice').val(estimasiHarga > 0 ? estimasiHarga : modalDasar);
function addEntryToCart() {
    let produkId = parseInt($('#entryDeliveryProductSelect').val(), 10);
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryDeliverySearchInput').data('selected-id'), 10);
    }
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryDeliveryUnit').data('produk-id'), 10);
    }
    let produkName = ($('#entryDeliverySearchInput').val() || '').trim();

    const name = productName || $('#entryDeliverySearchInput').val();
    const kg = extractKgFromName(name);
    if (kg && kg > 0 && modalDasar > 0) {
        $('#entryDeliveryPriceInfo').text(`Estimasi Modal: Rp ${formatCurrency(modalDasar / kg)} / kg`);
    } else {
        $('#entryDeliveryPriceInfo').text('');
    }
}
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

function addEntryToCart() {
    let produkId = parseInt($('#entryDeliveryProductSelect').val(), 10);
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryDeliverySearchInput').data('selected-id'), 10);
    }
    if (!produkId || isNaN(produkId)) {
        produkId = parseInt($('#entryDeliveryUnit').data('produk-id'), 10);
    }
    let produkName = ($('#entryDeliverySearchInput').val() || '').trim();
    const qty = parseNumber($('#entryDeliveryQty').val(), 0);
    const $unitOpt = $('#entryDeliveryUnit option:selected');
    const unitName = $unitOpt.val() || 'pcs';
    const unitId = $unitOpt.data('satuan-id') || null;
    const produkSatuanId = $unitOpt.data('produk-satuan-id') || null;
    const konversi = parseNumber($unitOpt.data('konversi'), 1);
    const price = parseNumber($('#entryDeliveryPrice').val(), 0);
    const rawStok = parseNumber($('#entryDeliveryUnit').data('raw-stok'), 0);
    const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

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
    if (!produkId || !produkName || isNaN(produkId)) {
        alert('Pilih produk terlebih dahulu dari pencarian!');
        $('#entryDeliverySearchInput').focus();
        return;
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
    if (qty <= 0) {
        alert('Jumlah kirim harus lebih dari 0!');
        $('#entryDeliveryQty').focus();
        return;
    }

    if (!produkId || !produkName || isNaN(produkId)) {
        alert('Pilih produk terlebih dahulu dari pencarian!');
        $('#entryDeliverySearchInput').focus();
        return;
    }
    // Check stok tersedia
    const totalQtyNeeded = qty * konversi;
    if (totalQtyNeeded > rawStok) {
        alert(`❌ Stok produk tidak mencukupi! Tersedia ${formatNumber(stokSatuan)} ${unitName} (${formatNumber(rawStok)} satuan dasar), tetapi akan dikirim ${formatNumber(qty)} ${unitName}.`);
        return;
    }

    if (qty <= 0) {
        alert('Jumlah kirim harus lebih dari 0!');
        $('#entryDeliveryQty').focus();
        return;
    }
    // Ekstrak info modal/kg
    const kg = extractKgFromName(produkName);
    const modalPerKg = (kg && kg > 0 && price > 0) ? (price / kg) : null;

    // Check stok tersedia
    const totalQtyNeeded = qty * konversi;
    if (totalQtyNeeded > rawStok) {
        alert(`❌ Stok produk tidak mencukupi! Tersedia ${formatNumber(stokSatuan)} ${unitName} (${formatNumber(rawStok)} satuan dasar), tetapi akan dikirim ${formatNumber(qty)} ${unitName}.`);
        return;
    }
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
            modal_per_kg: modalPerKg,
            subtotal: qty * price
        });
    }

    // Ekstrak info modal/kg
    const kg = extractKgFromName(produkName);
    const modalPerKg = (kg && kg > 0 && price > 0) ? (price / kg) : null;
    renderDeliveryCart();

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
            modal_per_kg: modalPerKg,
            subtotal: qty * price
        });
    }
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

renderDeliveryCart();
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
function renderDeliveryCart() {
    const $tbody = $('#deliveryCartBody');
    const $mobileList = $('#mobileDeliveryCartList');
    $tbody.empty();
    if ($mobileList.length) $mobileList.empty();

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
    if (deliveryCart.length === 0) {
        $tbody.html('<tr id="emptyDeliveryCartRow"><td colspan="8" class="text-center text-muted py-3">Belum ada barang yang dimasukkan ke pengiriman</td></tr>');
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

    function renderDeliveryCart() {
        const $tbody = $('#deliveryCartBody');
        const $mobileList = $('#mobileDeliveryCartList');
        $tbody.empty();
        if ($mobileList.length) $mobileList.empty();
        $('#deliveryCartCount').text(deliveryCart.length + ' item');

        if (deliveryCart.length === 0) {
            $tbody.html('<tr id="emptyDeliveryCartRow"><td colspan="8" class="text-center text-muted py-3">Belum ada barang yang dimasukkan ke pengiriman</td></tr>');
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
        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

        $('#deliveryCartCount').text(deliveryCart.length + ' item');

        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

        deliveryCart.forEach(function (item, index) {
            const modalKgText = item.modal_per_kg ? `Rp ${formatCurrency(item.modal_per_kg)} / kg` : '-';
            const tr = `
                        deliveryCart.forEach(function (item, index) {
                            const modalKgText = item.modal_per_kg ? `Rp ${ formatCurrency(item.modal_per_kg)
        } / kg` : '-';
                            const tr = `
            < tr data - index="${index}" >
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
                <td data-label="Harga Modal/kg" class="text-center text-muted small">
                    ${modalKgText}
                </td>
                <td data-label="Harga/Unit" class="text-end">
                    <input type="number" class="form-control form-control-sm text-end delivery-cart-price-input" data-index="${index}" value="${item.harga_per_unit}" min="0" step="100" style="width: 105px; display: inline-block;">
                </td>
                <td data-label="Subtotal" class="text-end fw-bold text-success">
                    Rp ${formatCurrency(item.subtotal)}
                </td>
                <td data-label="Aksi" class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-delivery-cart-btn" data-index="${index}" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr >
            `;
                $tbody.append(tr);
                            $tbody.append(tr);

                if ($mobileList.length) {
                    const card = `
                            if ($mobileList.length) {
            const card = `
                <div class="pos-txn-cart-card">
                    <div class="cart-card-top">
                        <div class="cart-card-info">
                            <div class="cart-card-title">${esc(item.nama_produk)}</div>
                            <div class="cart-card-sub">Stok tersedia: ${formatNumber(item.stok_satuan)} ${esc(item.satuan)}</div>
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
                            <input type="number" class="delivery-cart-price-input" data-index="${index}" value="${item.harga_per_unit}" min="0" step="100">
                        </label>
                    </div>
                </div>
            `;
            $mobileList.append(card);
        }
    });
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
    let totalQty = 0;
    let totalCost = 0;
    let totalQty = 0;
    let totalCost = 0;

    deliveryCart.forEach(function (item) {
        totalQty += item.jumlah;
        totalCost += item.subtotal;
    });
    deliveryCart.forEach(function (item) {
        totalQty += item.jumlah;
        totalCost += item.subtotal;
    });

    $('#total_jumlah').val(formatNumber(totalQty));
    $('#totalQtySummary').text(formatNumber(totalQty));
    $('#totalCostSummary').text('Rp ' + formatCurrency(totalCost));
    $('#total_jumlah').val(formatNumber(totalQty));
    $('#totalQtySummary').text(formatNumber(totalQty));
    $('#totalCostSummary').text('Rp ' + formatCurrency(totalCost));

    const itemCount = Array.isArray(deliveryCart) ? deliveryCart.length : 0;
    $('#mobileDeliveryBottomCount').text(itemCount);
    $('#mobileDeliveryChipCount').text(itemCount);
    $('#mobileDeliveryBottomTotal').text('Rp ' + formatCurrency(totalCost));
}
const itemCount = Array.isArray(deliveryCart) ? deliveryCart.length : 0;
$('#mobileDeliveryBottomCount').text(itemCount);
$('#mobileDeliveryChipCount').text(itemCount);
$('#mobileDeliveryBottomTotal').text('Rp ' + formatCurrency(totalCost));
                    }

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
    $('#pengiriman-form').off('submit.deliverySubmit').on('submit.deliverySubmit', function (e) {
        e.preventDefault();
        $('#pengiriman-form').off('submit.deliverySubmit').on('submit.deliverySubmit', function (e) {
            e.preventDefault();

            if (isPengirimanSubmitting) {
                return;
            }
            if (isPengirimanSubmitting) {
                return;
            }

            const items = buildPengirimanItemsFromForm();
            if (!items || items.length === 0) {
                alert('❌ Lengkapi data produk (tambahkan minimal 1 produk ke keranjang)!');
                $('#entryDeliverySearchInput').focus();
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
            isPengirimanSubmitting = true;
            const $submitBtn = $('#simpan-pengiriman-btn');
            $submitBtn.prop('disabled', true);

            syncPengirimanItemsJson();
            const formData = new FormData(this);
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
                                        window.currentPengirimanData = response;
                                        if (typeof showPrintModal === 'function' && response.pengiriman && response.items) {
                                            showPrintModal(response.pengiriman, response.items);
                                        }
                                        deliveryCart = [];
                                        window.deliveryCart = deliveryCart;
                                        clearDeliveryDraftFromStorage();
                                        if (typeof resetPengirimanFormAfterSuccess === 'function') {
                                            resetPengirimanFormAfterSuccess();
                                        } else {
                                            window.deliveryCart = deliveryCart;
                                            renderDeliveryCart();
                                            $('#pengiriman-form')[0].reset();
                                            $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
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

let lastMobileDeliveryTapTs = 0;
$(document).on('click', '#mobileDeliveryCatalogGrid .pos-txn-prod-card', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const nowTs = Date.now();
    if (nowTs - lastMobileDeliveryTapTs < 150) return;
    lastMobileDeliveryTapTs = nowTs;

    const prodId = $(this).data('id');
    if (!prodId || !Array.isArray(globalDeliveryProdukList)) return;
    const p = globalDeliveryProdukList.find(x => String(x.id) === String(prodId));
    if (!p) return;

    selectDeliveryProductObj(p);
});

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
                } catch (err) { }
            }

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
            if (matched) {
                lastDeliveryScanMatched = true;
                selectDeliveryProductObj(matched);
            } else {
                lastDeliveryScanMatched = false;
                const warn = () => alert('Produk dengan barcode "' + barcode + '" tidak ditemukan dalam daftar produk!');
                if (meta && typeof meta.runAfterClose === 'function') meta.runAfterClose(warn);
                else warn();
            }
        }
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
    }
    $select.val(p.id);
    $('#entryDeliverySuggestions').hide();
                if (typeof loadUnitsForDeliveryProduct === 'function') {
                    loadUnitsForDeliveryProduct(p.id);
                }

    if (typeof loadUnitsForDeliveryProduct === 'function') {
        loadUnitsForDeliveryProduct(p.id);
    }
            $('#entryDeliveryQty').val('');
            $('#mobileDeliveryCatalogSearch').val('');
            renderMobileDeliveryCatalog();
            focusMobileDeliveryEl('entryDeliveryQty');
        }

    $('#entryDeliveryQty').val('');
    $('#mobileDeliveryCatalogSearch').val('');
    renderMobileDeliveryCatalog();
    focusMobileDeliveryEl('entryDeliveryQty');
}

function stepDeliveryEntryQty(delta) {
    const el = document.getElementById('entryDeliveryQty');
    if (!el) return;
    const cur = parseFloat(el.value || '0') || 0;
    const next = Math.max(1, cur + delta);
    el.value = String(next);
}
        }
        function focusMobileDeliveryEl(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (typeof el.focus === 'function' && (el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA')) {
                setTimeout(() => el.focus(), 200);
            }
        }

        function renderMobileDeliveryCatalog() {
            const wrap = document.getElementById('mobileDeliveryCatalogWrap');
            const grid = document.getElementById('mobileDeliveryCatalogGrid');
            const countEl = document.getElementById('mobileDeliveryCatalogCount');
            if (!grid) return;
function focusMobileDeliveryEl(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (typeof el.focus === 'function' && (el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA')) {
        setTimeout(() => el.focus(), 200);
    }
}

let deliveryMobileSearchTimer = null;
$(document).on('input', '#mobileDeliveryCatalogSearch', function () {
    const q = $(this).val().trim();
    clearTimeout(deliveryMobileSearchTimer);
    if (!q) {
        renderMobileDeliveryCatalog();
        return;
    }
    deliveryMobileSearchTimer = setTimeout(function () {
        fetchDeliveryCatalogPage({ reset: true, q: q });
    }, 300);
});
                const q = ($('#mobileDeliveryCatalogSearch').val() || '').toLowerCase().trim();
                const selectedId = String($('#entryDeliveryProductSelect').val() || $('#entryDeliverySearchInput').data('selected-id') || '');

$(document).on('click', '#btnDeliveryLoadMoreMobile', function (e) {
    e.preventDefault();
    fetchDeliveryCatalogPage({ reset: false });
});
                let deliveryMobileSearchTimer = null;
                $(document).on('input', '#mobileDeliveryCatalogSearch', function () {
                    const q = $(this).val().trim();
                    clearTimeout(deliveryMobileSearchTimer);
                    if (!q) {
                        renderMobileDeliveryCatalog();
                        return;
                    }
                    deliveryMobileSearchTimer = setTimeout(function () {
                        fetchDeliveryCatalogPage({ reset: true, q: q });
                    }, 300);
                });

function renderMobileDeliveryCatalog() {
    const wrap = document.getElementById('mobileDeliveryCatalogWrap');
    const grid = document.getElementById('mobileDeliveryCatalogGrid');
    const countEl = document.getElementById('mobileDeliveryCatalogCount');
    if (!grid) return;
                $(document).on('click', '#btnDeliveryLoadMoreMobile', function (e) {
                    e.preventDefault();
                    fetchDeliveryCatalogPage({ reset: false });
                });

    const q = ($('#mobileDeliveryCatalogSearch').val() || '').trim();
    const selectedId = String($('#entryDeliveryProductSelect').val() || $('#entryDeliverySearchInput').data('selected-id') || '');
                if (!q) {
                    if (wrap) wrap.style.display = 'none';
                    if (countEl) countEl.textContent = '0';
                    grid.innerHTML = '';
                    return;
                }

                const q = ($('#mobileDeliveryCatalogSearch').val() || '').trim();
                const selectedId = String($('#entryDeliveryProductSelect').val() || $('#entryDeliverySearchInput').data('selected-id') || '');
    if (!q) {
        if (wrap) wrap.style.display = 'none';
        if (countEl) countEl.textContent = '0';
        grid.innerHTML = '';
        return;
    }

    if (wrap) wrap.style.display = 'block';
                if (!Array.isArray(globalDeliveryProdukList) || globalDeliveryProdukList.length === 0) {
                    grid.innerHTML = '<div class="text-center text-muted small py-2">Memuat daftar produk...</div>';
                    fetchDeliveryProdukList().then(function () {
                        renderMobileDeliveryCatalog();
                    }).catch(function () {
                        grid.innerHTML = '<div class="text-center text-danger small py-2">Gagal memuat daftar produk</div>';
                    });
                    return;
                }

                if (wrap) wrap.style.display = 'block';
    const items = deliveryCatalogState.items || [];
    if (countEl) countEl.textContent = String(deliveryCatalogState.total || items.length);

                const items = deliveryCatalogState.items || [];
                if (countEl) countEl.textContent = String(deliveryCatalogState.total || items.length);
    if (items.length === 0) {
        grid.innerHTML = deliveryCatalogState.isLoading
            ? '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>'
            : '<div class="text-center text-muted small py-3">Produk tidak ditemukan</div>';
        return;
    }

                if (items.length === 0) {
                    grid.innerHTML = deliveryCatalogState.isLoading
                        ? '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...</div>'
                        : '<div class="text-center text-muted small py-3">Produk tidak ditemukan</div>';
                    return;
                }
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    let html = items.map(p => {
        const isSel = String(p.id) === selectedId;
        const stok = parseNumber(p.stok, 0);
        const lowClass = stok <= 0 ? 'is-low' : '';
        const modal = parseNumber(p.harga_modal, 0);
        return `
            <button type="button" class="pos-txn-prod-card ${isSel ? 'is-selected' : ''}" data-id="${esc(p.id)}">
                            < button type="button" class="pos-txn-prod-card ${isSel ? 'is-selected' : ''}" data - id="${esc(p.id)}" >
                <div class="pos-txn-prod-name">${esc(p.nama)}</div>
                <div class="pos-txn-prod-meta">
                    <span class="pos-txn-prod-price">${modal > 0 ? 'Rp ' + formatCurrency(modal) : 'Modal -'}</span>
                    <span class="pos-txn-prod-stock ${lowClass}">Stok ${formatNumber(stok)}</span>
                </div>
            </button>
        `;
    }).join('');

    if (deliveryCatalogState.isLoading) {
        html += '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
    } else if (deliveryCatalogState.hasMore) {
        html += `<button type="button" class="btn btn-sm btn-outline-primary w-100 mt-1" id="btnDeliveryLoadMoreMobile">Muat lebih banyak (${items.length}/${deliveryCatalogState.total})</button>`;
    }

    grid.innerHTML = html;
}