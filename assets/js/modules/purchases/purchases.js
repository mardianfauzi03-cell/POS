/**
 * Purchases Module - Simplified & Clean JavaScript
 * Handles all purchases management functionality
 */

// Global cart array - ONLY contains: id, name, price, sell_price, qty
let cart = [];
let isSubmitting = false;
let purchaseUnitCache = {};
let currentProductUnitList = [];
let currentProductBaseCost = 0;
let currentProductBaseSell = 0;

function getPurchaseDraftUserScope() {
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

const PURCHASE_CART_STORAGE_KEY = 'pos_draft_pembelian_' + getPurchaseDraftUserScope();

function updatePurchaseDraftBanner() {
    const banner = document.getElementById('purchaseDraftBanner');
    const textEl = document.getElementById('purchaseDraftBannerText');
    if (!banner) return;
    if (Array.isArray(cart) && cart.length > 0) {
        if (textEl) {
            textEl.textContent = `Draft pembelian belum disimpan (${cart.length} item di keranjang).`;
        }
        banner.style.display = 'flex';
    } else {
        banner.style.display = 'none';
    }
}

function syncMobilePurchaseHeaderVisibility() {
    const noSjGroup = document.getElementById('purchaseNoSjGroup');
    const autoNoSj = document.getElementById('autoNoSJ');
    const noSjInput = document.getElementById('noSJ');
    if (noSjGroup) {
        const autoFilledNoSj = !!(autoNoSj && autoNoSj.checked && noSjInput && noSjInput.value.trim() !== '');
        noSjGroup.classList.toggle('mobile-auto-hidden', autoFilledNoSj);
    }

    const dateGroup = document.getElementById('purchaseDateGroup');
    const dateInput = document.getElementById('purchaseDate');
    if (dateGroup) {
        const autoFilledDate = !!(dateInput && dateInput.value.trim() !== '');
        dateGroup.classList.toggle('mobile-auto-hidden', autoFilledDate);
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function () {
    console.log('Page loaded, initializing purchases module');
    loadCartFromStorage(); // Load draft dari localStorage per user
    initializePurchaseForm();
    setupEventListeners();
    syncMobilePurchaseHeaderVisibility();
});

/**
 * Load draft (cart & header) from localStorage
 */
function loadCartFromStorage() {
    try {
        let rawDraft = localStorage.getItem(PURCHASE_CART_STORAGE_KEY);
        if (!rawDraft) {
            const legacyKey = 'purchase_cart_' + new Date().toISOString().split('T')[0];
            rawDraft = localStorage.getItem(legacyKey);
        }
        if (rawDraft) {
            const parsed = JSON.parse(rawDraft);
            const rawItems = Array.isArray(parsed) ? parsed : (Array.isArray(parsed?.cart) ? parsed.cart : []);
            cart = rawItems.map(item => ({
                ...item,
                konversi: item.konversi ?? 1,
                qty_konversi: item.qty_konversi ?? ((item.qty ?? 0) * (item.konversi ?? 1)),
                original_price: item.original_price ?? item.price,
                original_sell_price: item.original_sell_price ?? item.sell_price,
                ms_price: item.ms_price ?? item.sell_price
            }));
            if (parsed && !Array.isArray(parsed)) {
                const supplierEl = document.getElementById('supplierId');
                const payStatusEl = document.getElementById('paymentStatus');
                const notesEl = document.getElementById('notes');
                const sopirEl = document.getElementById('biayaSopir');
                const kuliEl = document.getElementById('biayaKuli');
                const dpEl = document.getElementById('dp');
                if (supplierEl && parsed.supplier_id) supplierEl.value = parsed.supplier_id;
                if (payStatusEl && parsed.payment_status) payStatusEl.value = parsed.payment_status;
                if (notesEl && typeof parsed.notes === 'string') notesEl.value = parsed.notes;
                if (sopirEl && parsed.biaya_sopir !== undefined) {
                    if (window.POSRupiah) window.POSRupiah.setValue(sopirEl, parsed.biaya_sopir);
                    else sopirEl.value = parsed.biaya_sopir;
                }
                if (kuliEl && parsed.biaya_kuli !== undefined) {
                    if (window.POSRupiah) window.POSRupiah.setValue(kuliEl, parsed.biaya_kuli);
                    else kuliEl.value = parsed.biaya_kuli;
                }
                if (dpEl && parsed.dp !== undefined) {
                    if (window.POSRupiah) window.POSRupiah.setValue(dpEl, parsed.dp);
                    else dpEl.value = parsed.dp;
                }
            }
            console.log('Purchase draft restored:', cart.length, 'items');
            updateCartDisplay();
        }
        updatePurchaseDraftBanner();
    } catch (e) {
        console.error('Failed to load purchase cart:', e);
        cart = [];
        updatePurchaseDraftBanner();
    }
}

/**
 * Save draft (cart & header) to localStorage
 */
function saveCartToStorage() {
    try {
        if (!Array.isArray(cart) || cart.length === 0) {
            localStorage.removeItem(PURCHASE_CART_STORAGE_KEY);
            updatePurchaseDraftBanner();
            return;
        }
        const draftPayload = {
            cart: cart,
            supplier_id: document.getElementById('supplierId')?.value || '',
            payment_status: document.getElementById('paymentStatus')?.value || 'paid',
            notes: document.getElementById('notes')?.value || '',
            biaya_sopir: String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('biayaSopir')?.value) : (document.getElementById('biayaSopir')?.value || '0')),
            biaya_kuli: String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('biayaKuli')?.value) : (document.getElementById('biayaKuli')?.value || '0')),
            dp: String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('dp')?.value) : (document.getElementById('dp')?.value || '0')),
            updatedAt: new Date().toISOString()
        };
        localStorage.setItem(PURCHASE_CART_STORAGE_KEY, JSON.stringify(draftPayload));
        updatePurchaseDraftBanner();
    } catch (e) {
        console.error('Failed to save purchase cart:', e);
    }
}

/**
 * Clear draft from localStorage
 */
function clearCartFromStorage() {
    try {
        localStorage.removeItem(PURCHASE_CART_STORAGE_KEY);
        const legacyKey = 'purchase_cart_' + new Date().toISOString().split('T')[0];
        localStorage.removeItem(legacyKey);
        updatePurchaseDraftBanner();
    } catch (e) {
        console.error('Failed to clear purchase cart:', e);
    }
}

function discardPurchaseDraft() {
    const doClear = () => {
        cart = [];
        clearCartFromStorage();
        updateCartDisplay();
        resetForm();
        const supplierEl = document.getElementById('supplierId');
        const payStatusEl = document.getElementById('paymentStatus');
        const notesEl = document.getElementById('notes');
        const sopirEl = document.getElementById('biayaSopir');
        const kuliEl = document.getElementById('biayaKuli');
        const dpEl = document.getElementById('dp');
        if (supplierEl) supplierEl.value = '';
        if (payStatusEl) payStatusEl.value = 'paid';
        if (notesEl) notesEl.value = '';
        if (sopirEl) sopirEl.value = '0';
        if (kuliEl) kuliEl.value = '0';
        if (dpEl) dpEl.value = '0';
        syncMobilePurchaseHeaderVisibility();
    };

    if (Array.isArray(cart) && cart.length > 0) {
        const ask = (msg, opts) => (typeof showConfirmDialog === 'function')
            ? showConfirmDialog(msg, opts)
            : Promise.resolve(confirm(msg));
        ask(`Batalkan transaksi dan hapus draft keranjang pembelian (${cart.length} item)?`, {
            title: 'Konfirmasi Hapus Draft',
            confirmText: 'Ya, Hapus Draft',
            tone: 'danger'
        }).then(ok => {
            if (ok) doClear();
        });
    } else {
        doClear();
    }
}

/**
 * Initialize purchase form
 */
function initializePurchaseForm() {
    // Don't clear cart on init - keep saved cart from localStorage
    console.log('Cart initialized with', cart.length, 'items');

    // Clear cart display if no items
    if (cart.length === 0) {
        const cartBody = document.getElementById('cartBody');
        if (cartBody) {
            cartBody.innerHTML = '<tr id="emptyCartRow"><td colspan="6" class="text-center text-muted">Keranjang masih kosong</td></tr>';
        }
    } else {
        updateCartDisplay();
    }

    // Set default datetime
    const dateInput = document.getElementById('purchaseDate');
    if (dateInput && !dateInput.value) {
        setPurchaseDateToNow(dateInput);
    }
    initializeAutoNoSj();
}

function initializeAutoNoSj() {
    const checkbox = document.getElementById('autoNoSJ');
    const noSjInput = document.getElementById('noSJ');
    if (!checkbox || !noSjInput) return;

    const generateLocalNoSj = function () {
        const now = new Date();
        const yyyy = String(now.getFullYear());
        const mm = String(now.getMonth() + 1).padStart(2, '0');
        const dd = String(now.getDate()).padStart(2, '0');
        const hh = String(now.getHours()).padStart(2, '0');
        const mi = String(now.getMinutes()).padStart(2, '0');
        const ss = String(now.getSeconds()).padStart(2, '0');
        return `SJ-${yyyy}${mm}${dd}-${hh}${mi}${ss}`;
    };

    const applyAutoNoSjState = function (shouldGenerate = false) {
        if (checkbox.checked) {
            noSjInput.readOnly = true;

            const hasValue = (noSjInput.value || '').trim() !== '';
            if (!shouldGenerate && hasValue) {
                syncMobilePurchaseHeaderVisibility();
                return;
            }

            fetch('../../modules/purchases/generate_no_sj.php')
                .then(resp => {
                    if (!resp.ok) {
                        throw new Error(`HTTP ${resp.status}`);
                    }
                    return resp.json();
                })
                .then(data => {
                    if (data.success && data.no_sj) {
                        noSjInput.value = data.no_sj;
                    } else {
                        const fallbackNoSj = generateLocalNoSj();
                        noSjInput.value = fallbackNoSj;
                        console.warn('Generate No SJ dari API gagal, pakai fallback lokal:', fallbackNoSj, data);
                    }
                    syncMobilePurchaseHeaderVisibility();
                })
                .catch(err => {
                    console.error('Auto No SJ error:', err);
                    const fallbackNoSj = generateLocalNoSj();
                    noSjInput.value = fallbackNoSj;
                    syncMobilePurchaseHeaderVisibility();
                    console.warn('Generate No SJ fallback lokal dipakai:', fallbackNoSj);
                });
        } else {
            noSjInput.readOnly = false;
            noSjInput.value = '';
            syncMobilePurchaseHeaderVisibility();
        }
    };

    checkbox.checked = true;
    applyAutoNoSjState(true);

    checkbox.addEventListener('change', function () {
        applyAutoNoSjState(true);
    });
    noSjInput.addEventListener('input', syncMobilePurchaseHeaderVisibility);
}
/**
 * Setup event listeners
 */
function setupEventListeners() {
    const productSelect = document.getElementById('productSelect');
    const productUnit = document.getElementById('productUnit');
    const addToCartBtn = document.getElementById('addToCartBtn');
    const addPurchaseModal = document.getElementById('addPurchaseModal');
    const productCostInput = document.getElementById('productCost');
    const productSellInput = document.getElementById('productSell');

    // Server-side Product Search & Infinite Scroll Pagination
    const purchaseCatalogState = {
        items: [],
        q: '',
        limit: 25,
        offset: 0,
        total: 0,
        hasMore: false,
        isLoading: false,
        seq: 0
    };
    let purchaseSearchTimer = null;
    let purchaseSearchController = null;

    window.upsertPurchaseSelectOption = function (item) {
        if (!productSelect || !item || !item.id) return null;
        const val = String(item.id);
        let opt = null;
        for (let i = 0; i < productSelect.options.length; i++) {
            if (productSelect.options[i].value === val) {
                opt = productSelect.options[i];
                break;
            }
        }
        if (!opt) {
            opt = document.createElement('option');
            opt.value = val;
            productSelect.appendChild(opt);
        }
        const rawCost = (Number(item.harga_modal_sebelum_pajak || 0) > 0 && item.pajak_pembelian_mode !== 'exempt')
            ? item.harga_modal_sebelum_pajak
            : (item.harga_beli || 0);
        opt.textContent = item.nama || '';
        opt.setAttribute('data-kode', item.kode || '');
        opt.setAttribute('data-barcode', item.kode_bar || '');
        opt.setAttribute('data-name', item.nama || '');
        opt.setAttribute('data-cost', String(rawCost));
        opt.setAttribute('data-sell', String(item.harga_jual || 0));
        opt.setAttribute('data-unit', item.satuan_default || 'pcs');
        opt.setAttribute('data-pajak-mode', item.pajak_pembelian_mode || 'inherit');
        opt.setAttribute('data-pajak-persen', item.pajak_pembelian_persen != null ? String(item.pajak_pembelian_persen) : '');
        opt.setAttribute('data-pajak-incl', item.harga_beli_inklusif_pajak != null ? String(item.harga_beli_inklusif_pajak) : '');
        return opt;
    };

    window.fetchPurchaseCatalogPage = async function (opts) {
        const options = opts || {};
        const isReset = !!options.reset;
        if (options.q !== undefined) purchaseCatalogState.q = String(options.q || '').trim();

        if (!isReset && (!purchaseCatalogState.hasMore || purchaseCatalogState.isLoading)) {
            return null;
        }
        if (isReset) {
            purchaseCatalogState.offset = 0;
            purchaseCatalogState.items = [];
            purchaseCatalogState.hasMore = true;
            if (purchaseSearchController && typeof purchaseSearchController.abort === 'function') {
                purchaseSearchController.abort();
            }
        }

        purchaseCatalogState.isLoading = true;
        window._purchaseCatalogItemsRef = purchaseCatalogState.items;
        window._purchaseCatalogTotalRef = purchaseCatalogState.total;
        window._purchaseCatalogHasMoreRef = purchaseCatalogState.hasMore;
        window._purchaseCatalogLoadingRef = true;
        const reqSeq = ++purchaseCatalogState.seq;
        renderPurchaseDesktopSuggestions(true);
        if (typeof renderMobilePurchaseCatalog === 'function') renderMobilePurchaseCatalog();

        purchaseSearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const params = new URLSearchParams({
            mode: 'search',
            exclude_bundle: '1',
            limit: String(purchaseCatalogState.limit),
            offset: String(purchaseCatalogState.offset),
            q: purchaseCatalogState.q
        });

        try {
            const fetchOpts = { cache: 'no-store' };
            if (purchaseSearchController) fetchOpts.signal = purchaseSearchController.signal;
            const res = await fetch('../../api/get_produk_list.php?' + params.toString(), fetchOpts);
            const data = await res.json();
            if (reqSeq !== purchaseCatalogState.seq) return null;
            if (data && data.success && Array.isArray(data.items)) {
                const seen = new Set(purchaseCatalogState.items.map(x => String(x.id)));
                data.items.forEach(item => {
                    window.upsertPurchaseSelectOption(item);
                    if (!seen.has(String(item.id))) {
                        seen.add(String(item.id));
                        purchaseCatalogState.items.push(item);
                    }
                });
                purchaseCatalogState.offset = typeof data.next_offset === 'number' ? data.next_offset : purchaseCatalogState.items.length;
                purchaseCatalogState.total = typeof data.total === 'number' ? data.total : purchaseCatalogState.items.length;
                purchaseCatalogState.hasMore = !!data.has_more;
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return null;
        } finally {
            if (reqSeq === purchaseCatalogState.seq) {
                purchaseCatalogState.isLoading = false;
                window._purchaseCatalogItemsRef = purchaseCatalogState.items;
                window._purchaseCatalogTotalRef = purchaseCatalogState.total;
                window._purchaseCatalogHasMoreRef = purchaseCatalogState.hasMore;
                window._purchaseCatalogLoadingRef = false;
                renderPurchaseDesktopSuggestions(false);
                if (typeof renderMobilePurchaseCatalog === 'function') renderMobilePurchaseCatalog();
            }
        }
        return purchaseCatalogState.items;
    };

    function renderPurchaseDesktopSuggestions(keepOpen) {
        if (!productSuggestions) return;
        const isFocused = document.activeElement === productSearchInput;
        if (!keepOpen && !isFocused && !purchaseCatalogState.q) {
            return;
        }

        if (purchaseCatalogState.items.length === 0) {
            productSuggestions.innerHTML = purchaseCatalogState.isLoading
                ? '<div class="list-group-item text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat produk...</div>'
                : '<div class="list-group-item text-muted py-2 small">Tidak ada produk cocok</div>';
            productSuggestions.style.display = 'block';
            return;
        }

        let html = purchaseCatalogState.items.map(item => {
            const kode = item.kode ? `[${escapeHtml(item.kode)}] ` : '';
            const cost = parseFloat(item.harga_modal_sebelum_pajak || item.harga_beli || 0);
            const formattedCost = cost > 0 ? ` - Beli: Rp ${cost.toLocaleString('id-ID')}` : '';
            return `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small purchase-suggestion-item" data-val="${item.id}">
                <div class="fw-bold text-dark">${kode}${escapeHtml(item.nama)}</div>
                <small class="text-muted">${escapeHtml(item.satuan_default || 'pcs')}${formattedCost}</small>
            </a>`;
        }).join('');

        if (purchaseCatalogState.isLoading) {
            html += '<div class="list-group-item text-center text-muted py-2 small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
        } else if (purchaseCatalogState.hasMore) {
            html += '<button type="button" class="list-group-item list-group-item-action text-center text-primary fw-semibold py-2 small" id="btnPurchaseLoadMoreDesktop">Muat lebih banyak (' + purchaseCatalogState.items.length + '/' + purchaseCatalogState.total + ')</button>';
        }

        productSuggestions.innerHTML = html;
        productSuggestions.style.display = 'block';
    }

    const productSearchInput = document.getElementById('productSearchInput');
    const productSuggestions = document.getElementById('productSuggestions');

    if (productSearchInput && productSelect) {
        productSearchInput.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(purchaseSearchTimer);
            purchaseSearchTimer = setTimeout(() => {
                window.fetchPurchaseCatalogPage({ reset: true, q: q });
            }, 300);
        });

        productSearchInput.addEventListener('focus', function () {
            this.select();
            const q = this.value.trim();
            if (purchaseCatalogState.items.length === 0 || purchaseCatalogState.q !== q) {
                window.fetchPurchaseCatalogPage({ reset: true, q: q });
            } else {
                renderPurchaseDesktopSuggestions(true);
            }
        });

        productSearchInput.addEventListener('click', function () {
            this.select();
        });

        productSearchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Backspace' || e.key === 'Delete') {
                if (this.value) {
                    e.preventDefault();
                    this.value = '';
                    if (productSelect) {
                        productSelect.value = '';
                        productSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    window.fetchPurchaseCatalogPage({ reset: true, q: '' });
                }
            }
        });

        if (productSuggestions) {
            productSuggestions.addEventListener('scroll', function () {
                if (purchaseCatalogState.isLoading || !purchaseCatalogState.hasMore) return;
                if (this.scrollTop + this.clientHeight >= this.scrollHeight - 80) {
                    window.fetchPurchaseCatalogPage({ reset: false });
                }
            }, { passive: true });

            productSuggestions.addEventListener('click', function (e) {
                const loadMoreBtn = e.target.closest('#btnPurchaseLoadMoreDesktop');
                if (loadMoreBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.fetchPurchaseCatalogPage({ reset: false });
                    return;
                }
                e.preventDefault();
                const item = e.target.closest('.purchase-suggestion-item');
                if (item) {
                    const val = item.getAttribute('data-val');
                    productSelect.value = val;
                    const selectedOpt = productSelect.options[productSelect.selectedIndex];
                    productSearchInput.value = selectedOpt ? selectedOpt.getAttribute('data-name') || selectedOpt.textContent : '';
                    productSuggestions.style.display = 'none';
                    productSelect.dispatchEvent(new Event('change', { bubbles: true }));

                    const qtyInput = document.getElementById('productQty');
                    if (qtyInput) {
                        qtyInput.value = '';
                        qtyInput.focus();
                    }
                }
            });
        }

        document.addEventListener('click', function (e) {
            if (!productSearchInput.contains(e.target) && (!productSuggestions || !productSuggestions.contains(e.target))) {
                if (productSuggestions) productSuggestions.style.display = 'none';
            }
        });
    }

    // Product selection change event
    if (productSelect) {
        productSelect.addEventListener('change', function () {
            const selectedOpt = productSelect.options[productSelect.selectedIndex];
            if (productSearchInput) {
                productSearchInput.value = (selectedOpt && selectedOpt.value) ? (selectedOpt.getAttribute('data-name') || selectedOpt.textContent) : '';
            }
            updateProductFields();
        });
    }

    if (productUnit) {
        productUnit.addEventListener('change', function () {
            applySelectedUnitPricing();
        });
    }

    // Add to cart button
    if (addToCartBtn) {
        addToCartBtn.addEventListener('click', function (e) {
            e.preventDefault();
            addToCart();
        });
    }

    // Normalize harga inputs on blur to remove trailing zeros
    if (productCostInput) {
        productCostInput.addEventListener('input', function () {
            updatePurchaseTaxPreview();
        });
        productCostInput.addEventListener('blur', function () {
            this.value = formatInputNumber(this.value);
            updatePurchaseTaxPreview();
        });
    }
    const applySellChk = document.getElementById('purchaseApplyDefaultSellPrice');
    if (applySellChk) {
        applySellChk.addEventListener('change', function () {
            updatePurchaseTaxPreview();
        });
    }
    if (productSellInput) {
        productSellInput.addEventListener('blur', function () {
            this.value = formatInputNumber(this.value);
        });
    }

    // Reset form when modal is shown (but keep cart!)
    if (addPurchaseModal) {
        addPurchaseModal.addEventListener('shown.bs.modal', function () {
            console.log('Modal shown - restoring saved cart');
            // Restore cart from localStorage if it was cleared
            loadCartFromStorage();
            // Only reset form fields, don't clear cart
            resetForm();
            const dateInput = document.getElementById('purchaseDate');
            if (dateInput) {
                setPurchaseDateToNow(dateInput);
            }

            const autoNoSj = document.getElementById('autoNoSJ');
            if (autoNoSj) {
                autoNoSj.checked = true;
                autoNoSj.dispatchEvent(new Event('change'));
            }
            syncMobilePurchaseHeaderVisibility();
        });
    }

    ['supplierId', 'paymentStatus', 'notes', 'biayaSopir', 'biayaKuli', 'dp'].forEach(fieldId => {
        const el = document.getElementById(fieldId);
        if (el) {
            el.addEventListener('change', saveCartToStorage);
            if (el.tagName === 'TEXTAREA' || el.tagName === 'INPUT') {
                el.addEventListener('input', saveCartToStorage);
            }
        }
    });
}

function setPurchaseDateToNow(dateInput) {
    const now = new Date();
    const tzOffset = now.getTimezoneOffset() * 60000;
    const localISO = new Date(now - tzOffset).toISOString().slice(0, 19);
    dateInput.value = localISO;
    syncMobilePurchaseHeaderVisibility();
}

/**
 * Update product fields when product is selected
 */
function resolveSelectedProductPurchaseTax() {
    const productSelect = document.getElementById('productSelect');
    const g = window.POS_PURCHASE_TAX_CONFIG || {};
    let mode = 'inherit';
    let customPct = 0;
    let inclVal = '';
    if (productSelect && productSelect.value) {
        const opt = productSelect.options[productSelect.selectedIndex];
        mode = opt?.getAttribute('data-pajak-mode') || 'inherit';
        customPct = parseFloat(opt?.getAttribute('data-pajak-persen') || '0') || 0;
        inclVal = opt?.getAttribute('data-pajak-incl') ?? '';
    }
    let rate = 0;
    if (mode === 'custom') rate = customPct;
    else if (mode === 'inherit' && Number(g.pajak_pembelian_aktif) === 1) rate = parseFloat(g.pajak_pembelian_persen || 0) || 0;
    const isIncl = (inclVal === '1') ? true : ((inclVal === '0') ? false : Number(g.pajak_pembelian_inklusif) === 1);
    return { rate, isIncl, mode };
}

function calcPurchaseTaxPreview(costInputVal, rate, isIncl) {
    const inp = Math.max(0, parseFloat(costInputVal) || 0);
    if (rate <= 0) return { pre: inp, tax: 0, post: inp, rate: 0, isIncl };
    if (isIncl) {
        const pre = Math.round((inp / (1 + rate / 100)) * 100) / 100;
        return { pre, tax: Math.round((inp - pre) * 100) / 100, post: inp, rate, isIncl };
    }
    const tax = Math.round((inp * (rate / 100)) * 100) / 100;
    return { pre: inp, tax, post: Math.round((inp + tax) * 100) / 100, rate, isIncl };
}

function updatePurchaseTaxPreview() {
    const infoEl = document.getElementById('purchaseTaxPreviewInfo');
    const costInput = document.getElementById('productCost');
    const sellInput = document.getElementById('productSell');
    const applyChk = document.getElementById('purchaseApplyDefaultSellPrice');
    if (!infoEl) return;

    const pol = resolveSelectedProductPurchaseTax();
    const res = calcPurchaseTaxPreview(costInput ? costInput.value : 0, pol.rate, pol.isIncl);

    if (res.rate > 0) {
        infoEl.textContent = `Pajak Modal ${res.rate}% (${res.isIncl ? 'Inklusif' : 'Eksklusif'}): +Rp ${formatNumber(res.tax)} → Modal Efektif: Rp ${formatNumber(res.post)}`;
    } else {
        infoEl.textContent = 'Pajak modal: 0% (tidak dikenakan / nonaktif)';
    }

    if (applyChk && applyChk.checked && sellInput && res.post > 0) {
        sellInput.value = formatInputNumber(res.post);
    }
}

async function updateProductFields() {
    const productSelect = document.getElementById('productSelect');
    if (!productSelect || !productSelect.value) {
        clearProductFields();
        updatePricePerKgInfo('', 0);
        updatePurchaseTaxPreview();
        return;
    }

    const selectedOption = productSelect.options[productSelect.selectedIndex];
    const productId = parseInt(productSelect.value, 10);
    const cost = parseFloat(selectedOption.getAttribute('data-cost') || '0') || 0;
    const sell = parseFloat(selectedOption.getAttribute('data-sell') || '0') || 0;
    const productName = selectedOption.getAttribute('data-name') || '';

    currentProductBaseCost = cost;
    currentProductBaseSell = sell;

    const unitRes = await loadProductUnits(productId);
    if (!unitRes || !unitRes.ok) {
        if (window.innerWidth >= 768) {
            alert((unitRes && unitRes.error) ? unitRes.error : 'Gagal memuat satuan produk dari server.');
        }
        return;
    }
    applySelectedUnitPricing();

    updatePricePerKgInfo(productName, (window.POSRupiah ? window.POSRupiah.parse(document.getElementById('productCost').value) : parseFloat(document.getElementById('productCost').value)) || cost);
    updatePurchaseTaxPreview();
    console.log('Product updated - Cost:', cost, 'Sell:', sell);
}

async function loadProductUnits(productId) {
    const unitSelect = document.getElementById('productUnit');
    if (!unitSelect) return;

    unitSelect.innerHTML = '<option value="">Memuat satuan...</option>';

    if (purchaseUnitCache[productId]) {
        currentProductUnitList = purchaseUnitCache[productId];
        populateProductUnitOptions(currentProductUnitList);
        return;
    }

    try {
        const resp = await fetch(`../../api/get_produk_detail.php?id=${encodeURIComponent(productId)}`, { cache: 'no-store' });
        if (!resp.ok) {
            throw new Error(`HTTP ${resp.status}`);
        }
        const data = await resp.json();
        if (data && data.error) {
            throw new Error(data.error);
        }
        const unitList = Array.isArray(data.satuan_list) ? data.satuan_list : [];
        if (unitList.length === 0) {
            throw new Error('Produk belum memiliki konfigurasi satuan.');
        }

        currentProductUnitList = unitList;
        purchaseUnitCache[productId] = currentProductUnitList;
        populateProductUnitOptions(currentProductUnitList);
        return { ok: true, units: currentProductUnitList, detail: data };
    } catch (err) {
        console.error('Gagal memuat satuan produk:', err);
        currentProductUnitList = [];
        if (unitSelect) {
            unitSelect.innerHTML = '<option value="">Gagal memuat satuan</option>';
        }
        return { ok: false, error: err && err.message ? err.message : 'Gagal memuat satuan produk dari server.' };
    }
}

function populateProductUnitOptions(unitList) {
    const unitSelect = document.getElementById('productUnit');
    if (!unitSelect) return;

    unitSelect.innerHTML = '';
    unitList.forEach(unit => {
        const konversi = parseFloat(unit.konversi || 1) || 1;
        const option = document.createElement('option');
        option.value = unit.nama_satuan;
        option.textContent = `${unit.nama_satuan} (x${formatInputNumber(konversi)})`;
        option.dataset.konversi = String(konversi);
        option.dataset.satuanId = unit.satuan_id ?? '';
        option.dataset.produkSatuanId = unit.produk_satuan_id ?? '';
        option.dataset.hargaJual = String(unit.harga_jual ?? 0);
        option.dataset.isDefault = unit.is_default ? '1' : '0';
        if (unit.is_default) option.selected = true;
        unitSelect.appendChild(option);
    });

    if (!unitSelect.value && unitSelect.options.length > 0) {
        unitSelect.selectedIndex = 0;
    }
}

function applySelectedUnitPricing() {
    const unitSelect = document.getElementById('productUnit');
    const productCost = document.getElementById('productCost');
    const productSell = document.getElementById('productSell');
    if (!unitSelect || !productCost || !productSell) return;

    const selected = unitSelect.options[unitSelect.selectedIndex];
    const konversi = selected ? (parseFloat(selected.dataset.konversi || '1') || 1) : 1;
    const unitHargaJual = selected ? (parseFloat(selected.dataset.hargaJual || '0') || 0) : 0;

    const costByUnit = currentProductBaseCost * konversi;
    const sellByUnit = unitHargaJual > 0 ? unitHargaJual : (currentProductBaseSell * konversi);

    if (window.POSRupiah) {
        window.POSRupiah.setValue(productCost, Math.round(costByUnit));
        window.POSRupiah.setValue(productSell, Math.round(sellByUnit));
    } else {
        productCost.value = formatInputNumber(costByUnit);
        productSell.value = formatInputNumber(sellByUnit);
    }
}

/**
 * Extract kg from product name
 * Example: "ramos 5kg" -> 5, "Beras Premium 10kg" -> 10
 */
function extractKgFromName(productName) {
    const match = productName.match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}

/**
 * Update price per kg information display
 */
function updatePricePerKgInfo(productName, modalPrice) {
    const infoEl = document.getElementById('pricePerKgInfo');
    if (!infoEl) return;

    const kg = extractKgFromName(productName);
    if (kg && kg > 0 && modalPrice > 0) {
        const pricePerKg = modalPrice / kg;
        infoEl.innerHTML = '<i class="fas fa-info-circle"></i> Harga modal per 1kg: <strong>Rp ' +
            pricePerKg.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 }) +
            '</strong>';
        infoEl.style.display = 'block';
    } else {
        infoEl.innerHTML = '';
        infoEl.style.display = 'none';
    }
}

/**
 * Clear product fields
 */
function clearProductFields() {
    document.getElementById('productQty').value = '0';
    document.getElementById('productCost').value = '';
    document.getElementById('productSell').value = '';
    const expEl = document.getElementById('productExpiredDate');
    if (expEl) expEl.value = '';
    const unitSelect = document.getElementById('productUnit');
    if (unitSelect) {
        unitSelect.innerHTML = '<option value="">-- Pilih Satuan --</option>';
    }
    updatePricePerKgInfo('', 0); // Clear harga per kg info
}

/**
 * Add product to cart
 */
function addToCart() {
    const productSelect = document.getElementById('productSelect');
    const qtyInput = document.getElementById('productQty');
    const unitSelect = document.getElementById('productUnit');
    const costInput = document.getElementById('productCost');
    const sellInput = document.getElementById('productSell');

    // Validate product selected
    if (!productSelect || !productSelect.value) {
        if (productSelect) productSelect.focus();
        return;
    }

    // Get values
    const productId = productSelect.value;
    const selectedProdOpt = productSelect.options[productSelect.selectedIndex];
    const productName = selectedProdOpt.text;
    const productCode = selectedProdOpt.getAttribute('data-kode') || selectedProdOpt.getAttribute('data-barcode') || '';
    const qty = parseFloat(qtyInput.value) || 0;
    const price = window.POSRupiah ? window.POSRupiah.parse(costInput.value) : (parseFloat(costInput.value) || 0);
    const sell_price = window.POSRupiah ? window.POSRupiah.parse(sellInput.value) : (parseFloat(sellInput.value) || 0);
    const selectedUnitOption = unitSelect ? unitSelect.options[unitSelect.selectedIndex] : null;
    const satuan = selectedUnitOption ? selectedUnitOption.value : '';
    const satuan_id = selectedUnitOption && selectedUnitOption.dataset.satuanId ? parseInt(selectedUnitOption.dataset.satuanId, 10) : null;
    const ps_id = selectedUnitOption && selectedUnitOption.dataset.produkSatuanId ? parseInt(selectedUnitOption.dataset.produkSatuanId, 10) : 0;
    const konversi = selectedUnitOption ? (parseFloat(selectedUnitOption.dataset.konversi || '1') || 1) : 1;

    if (!satuan) {
        alert('Pilih satuan terlebih dahulu!');
        if (unitSelect) unitSelect.focus();
        return;
    }

    // Validate qty
    if (qty <= 0) {
        alert('Masukkan jumlah yang valid (> 0)!');
        qtyInput.focus();
        return;
    }

    // Validate price
    if (price <= 0) {
        const costCol = document.getElementById('purchaseCostCol');
        if (costCol) costCol.classList.remove('pos-txn-desktop-only-field');
        alert('Harga beli harus lebih besar dari 0!');
        costInput.focus();
        return;
    }

    // Validate sell price
    if (sell_price <= 0) {
        const sellCol = document.getElementById('purchaseSellCol');
        if (sellCol) sellCol.classList.remove('pos-txn-desktop-only-field');
        alert('Harga jual harus lebih besar dari 0!');
        sellInput.focus();
        return;
    }

    const applyDefaultSell = !!(document.getElementById('purchaseApplyDefaultSellPrice')?.checked);
    const expiredDateInput = (document.getElementById('productExpiredDate')?.value || '').trim();
    const taxPol = resolveSelectedProductPurchaseTax();
    const taxPreview = calcPurchaseTaxPreview(price, taxPol.rate, taxPol.isIncl);

    // Check if product with same satuan AND same expired_date already exists
    const existingIndex = cart.findIndex(item => item.id === String(productId) && String(item.satuan || '') === String(satuan) && String(item.expired_date || '') === expiredDateInput);

    if (existingIndex !== -1) {
        // Update quantity and latest prices if product exists
        if (typeof cart[existingIndex].original_price === 'undefined') {
            cart[existingIndex].original_price = cart[existingIndex].price;
        }
        if (typeof cart[existingIndex].original_sell_price === 'undefined') {
            cart[existingIndex].original_sell_price = cart[existingIndex].sell_price;
        }
        cart[existingIndex].qty += qty;
        cart[existingIndex].price = price;
        cart[existingIndex].sell_price = sell_price;
        cart[existingIndex].konversi = konversi;
        cart[existingIndex].qty_konversi = cart[existingIndex].qty * konversi;
        cart[existingIndex].satuan = satuan;
        cart[existingIndex].satuan_id = satuan_id;
        cart[existingIndex].ps_id = ps_id;
        cart[existingIndex].ms_price = sell_price;
        cart[existingIndex].tax_rate = taxPreview.rate;
        cart[existingIndex].tax_is_incl = taxPol.isIncl ? 1 : 0;
        cart[existingIndex].tax_per_unit = taxPreview.tax;
        cart[existingIndex].post_tax_price = taxPreview.post;
        cart[existingIndex].apply_default_sell = applyDefaultSell;
        cart[existingIndex].sell_changed = hasPriceChanged(sell_price, cart[existingIndex].original_sell_price) || applyDefaultSell;
        console.log('Updated existing product:', cart[existingIndex]);
    } else {
        // Add new product
        cart.push({
            id: String(productId),
            kode: productCode,
            name: productName,
            price: price,
            sell_price: sell_price,
            qty: qty,
            satuan: satuan,
            satuan_id: satuan_id,
            ps_id: ps_id,
            konversi: konversi,
            qty_konversi: qty * konversi,
            ms_price: sell_price,
            original_price: price,
            original_sell_price: sell_price,
            tax_rate: taxPreview.rate,
            tax_is_incl: taxPol.isIncl ? 1 : 0,
            tax_per_unit: taxPreview.tax,
            post_tax_price: taxPreview.post,
            apply_default_sell: applyDefaultSell,
            sell_changed: applyDefaultSell,
            expired_date: expiredDateInput
        });
        console.log('Added new product to cart:', cart[cart.length - 1]);
    }

    // Update display and save cart
    updateCartDisplay();
    saveCartToStorage();
    resetForm();
}

/**
 * Reset form fields
 */
function resetForm() {
    const productSearchInput = document.getElementById('productSearchInput');
    const productSuggestions = document.getElementById('productSuggestions');
    if (productSearchInput) productSearchInput.value = '';
    if (productSuggestions) productSuggestions.style.display = 'none';

    document.getElementById('productSelect').value = '';
    document.getElementById('productQty').value = '';
    const unitSelect = document.getElementById('productUnit');
    if (unitSelect) {
        unitSelect.innerHTML = '<option value="">-- Pilih Satuan --</option>';
    }
    document.getElementById('productCost').value = '';
    document.getElementById('productSell').value = '';
    const expEl = document.getElementById('productExpiredDate');
    if (expEl) expEl.value = '';
    const mobileBanner = document.getElementById('mobileSelectedPurchaseBanner');
    if (mobileBanner) mobileBanner.style.display = 'none';
    const mobileText = document.getElementById('mobileSelectedPurchaseText');
    if (mobileText) mobileText.innerHTML = '';
}

/**
 * Update cart display
 */
function updateCartDisplay() {
    const cartBody = document.getElementById('cartBody');
    const mobileList = document.getElementById('mobilePurchaseCartList');
    if (!cartBody) return;

    // Clear previous content
    cartBody.innerHTML = '';
    if (mobileList) mobileList.innerHTML = '';

    // If cart is empty
    if (cart.length === 0) {
        cartBody.innerHTML = '<tr id="emptyCartRow"><td colspan="6" class="text-center text-muted">Keranjang masih kosong</td></tr>';
        if (mobileList) {
            mobileList.innerHTML = '<div class="text-center text-muted small py-3">Keranjang masih kosong</div>';
        }
        updateCartSummary(0, 0);
        return;
    }

    let totalQty = 0;
    let totalPrice = 0;
    let totalTax = 0;
    let mobileHtml = '';

    // Render each cart item
    cart.forEach((item, index) => {
        const effectiveUnit = Number(item.post_tax_price || 0) > 0 ? Number(item.post_tax_price) : Number(item.price || 0);
        const subtotal = effectiveUnit * item.qty;
        const lineTax = (Number(item.tax_per_unit || 0) * item.qty);
        const buyChanged = hasPriceChanged(item.price, item.original_price ?? item.price);
        const sellChanged = hasPriceChanged(item.sell_price, item.original_sell_price ?? item.sell_price);
        let changeIndicator = '';
        if (buyChanged || sellChanged) {
            const labels = [];
            if (buyChanged) labels.push('Harga Beli diubah');
            if (sellChanged) labels.push('Harga Jual diubah');
            changeIndicator = `<small class="text-warning d-block mt-1"><i class="fas fa-edit"></i> ${labels.join(' • ')}</small>`;
        }
        const taxNote = Number(item.tax_rate || 0) > 0
            ? `<small class="text-success d-block">Pajak ${item.tax_rate}%: +Rp ${formatNumber(lineTax)}</small>`
            : '';
        totalQty += item.qty;
        totalPrice += subtotal;
        totalTax += lineTax;

        const unitLabel = item.satuan ? `<small class="text-muted d-block">Satuan: ${escapeHtml(item.satuan)}</small>` : '';
        const row = `
            <tr>
                <td class="txn-cell-title" data-label="Produk">
                    ${escapeHtml(item.name)}${unitLabel}${taxNote}${changeIndicator}
                    <div class="mt-1">
                        <small class="text-muted">ED:</small>
                        <input type="date" class="form-control form-control-sm d-inline-block" style="width: 138px; padding: 1px 6px; font-size: 0.75rem;" value="${escapeHtml(item.expired_date || '')}" onchange="updateExpiryDirect(${index}, this.value)" title="Tanggal kedaluwarsa (opsional)">
                    </div>
                </td>
                <td data-label="Jumlah" style="text-align: center;">
                    <input type="number" class="form-control form-control-sm qty-input" min="0.001" step="any"
                        value="${item.qty}" inputmode="decimal"
                        onchange="updateQtyDirect(${index}, this.value)">
                </td>
                <td data-label="Harga Beli" style="text-align: right;">
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm"
                        value="${formatInputNumber(item.price)}"
                        onchange="updatePriceDirect(${index}, this.value)">
                </td>
                <td data-label="Harga Jual" style="text-align: right;">
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm"
                        value="${formatInputNumber(item.sell_price)}"
                        onchange="updateSellPriceDirect(${index}, this.value)">
                </td>
                <td data-label="Subtotal" style="text-align: right;"><strong>Rp ${formatNumber(subtotal)}</strong></td>
                <td data-label="Aksi" style="text-align: center;">
                    <button class="btn btn-sm btn-danger" type="button" onclick="removeFromCart(${index})" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        cartBody.innerHTML += row;

        if (mobileList) {
            const unitText = item.satuan ? escapeHtml(item.satuan) : '-';
            const konvVal = parseFloat(item.konversi || 1) || 1;
            const qtyKonvVal = parseFloat(item.qty_konversi || (item.qty * konvVal)) || 0;
            const codeBadge = item.kode ? `<div class="cart-card-sub text-muted">Kode: ${escapeHtml(item.kode)}</div>` : '';
            const konvBadge = `<div class="cart-card-sub text-muted">Konversi: 1 ${unitText} = ${formatInputNumber(konvVal)} dasar (${formatInputNumber(qtyKonvVal)} dasar)</div>`;
            const taxText = Number(item.tax_rate || 0) > 0
                ? `<div class="cart-card-sub text-success">Pajak ${item.tax_rate}%: +Rp ${formatNumber(lineTax)}</div>`
                : '';
            const mobileChangeNote = changeIndicator
                ? `<div class="cart-card-sub">${changeIndicator.replace(/<small[^>]*>|<\/small>/gi, '')}</div>`
                : '';
            mobileHtml += `
                <div class="pos-txn-cart-card">
                    <div class="cart-card-top">
                        <div class="cart-card-info">
                            <div class="cart-card-title">${escapeHtml(item.name)}</div>
                            ${codeBadge}
                            ${konvBadge}
                            ${taxText}
                            ${mobileChangeNote}
                        </div>
                        <div class="cart-card-right">
                            <span class="cart-card-subtotal">Rp ${formatNumber(subtotal)}</span>
                            <button type="button" class="cart-card-del" onclick="removeFromCart(${index})" aria-label="Hapus item">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="cart-fields-grid cols-2-2">
                        <label class="cart-grid-field is-qty">
                            <span>Jumlah</span>
                            <input type="number" min="0.001" step="any" inputmode="decimal" value="${item.qty}" onchange="updateQtyDirect(${index}, this.value)">
                        </label>
                        <div class="cart-grid-field">
                            <span>Satuan</span>
                            <div class="cart-unit-badge">${unitText}</div>
                        </div>
                        <label class="cart-grid-field">
                            <span>Harga Beli</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" value="${formatInputNumber(item.price)}" onchange="updatePriceDirect(${index}, this.value)">
                        </label>
                        <label class="cart-grid-field">
                            <span>Harga Jual</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" value="${formatInputNumber(item.sell_price)}" onchange="updateSellPriceDirect(${index}, this.value)">
                        </label>
                        <label class="cart-grid-field" style="grid-column: 1 / -1;">
                            <span>Tgl Expiry (Opsional)</span>
                            <input type="date" value="${escapeHtml(item.expired_date || '')}" onchange="updateExpiryDirect(${index}, this.value)">
                        </label>
                    </div>
                </div>
            `;
        }
    });

    if (mobileList) {
        mobileList.innerHTML = mobileHtml;
    }

    updateCartSummary(totalQty, totalPrice, totalTax);
    console.log('Cart display updated. Items:', cart.length, 'Total Qty:', totalQty, 'Total Price:', totalPrice);
}

/**
 * Update cart summary (badge and total)
 */
function updateCartSummary(totalQty, totalPrice, totalTax = 0) {
    const cartCount = document.getElementById('cartCount');
    const totalCost = document.getElementById('totalCost');
    const totalTaxEl = document.getElementById('totalPurchaseTax');

    if (cartCount) {
        cartCount.textContent = `${cart.length} item`;
    }

    if (totalTaxEl) {
        totalTaxEl.textContent = `Rp ${formatNumber(totalTax || 0)}`;
    }

    if (totalCost) {
        totalCost.textContent = `Rp ${formatNumber(totalPrice)}`;
    }

    const mobileCartBadge = document.getElementById('mobilePurchaseCartBadge');
    const mobileCartHeaderCount = document.getElementById('mobileCartHeaderCount');
    const mobileTotalCost = document.getElementById('mobilePurchaseTotalCost');
    const mobileChipCount = document.getElementById('mobilePurchaseChipCount');
    const mobileInlineTotal = document.getElementById('mobilePurchaseInlineTotal');
    const mobileTaxTotal = document.getElementById('mobilePurchaseTaxTotal');
    const btnSubmit = document.getElementById('btnSubmitPurchase');
    if (mobileCartBadge) {
        mobileCartBadge.textContent = `${cart.length} Item`;
    }
    if (mobileCartHeaderCount) {
        mobileCartHeaderCount.textContent = `${cart.length} Item`;
    }
    if (mobileTotalCost) {
        mobileTotalCost.textContent = `Rp ${formatNumber(totalPrice)}`;
    }
    if (mobileInlineTotal) {
        mobileInlineTotal.textContent = `Rp ${formatNumber(totalPrice)}`;
    }
    if (mobileTaxTotal) {
        mobileTaxTotal.textContent = `Rp ${formatNumber(totalTax || 0)}`;
    }
    if (mobileChipCount) {
        mobileChipCount.textContent = String(cart.length);
    }
    if (btnSubmit && !isSubmitting) {
        btnSubmit.disabled = (cart.length === 0);
    }
}

/**
 * Update quantity for cart item
 */
function updateQty(index, delta) {
    if (index < 0 || index >= cart.length) return;

    cart[index].qty += delta;
    cart[index].qty_konversi = cart[index].qty * (parseFloat(cart[index].konversi || 1) || 1);

    if (cart[index].qty <= 0) {
        removeFromCart(index);
    } else {
        updateCartDisplay();
        saveCartToStorage();
    }
}

/**
 * Update quantity directly from input
 */
function updateExpiryDirect(index, value) {
    if (!cart[index]) return;
    cart[index].expired_date = String(value || '').trim();
    saveCartToStorage();
}

function updateQtyDirect(index, value) {
    if (index < 0 || index >= cart.length) return;

    const newQty = parseFloat(value);
    if (isNaN(newQty) || newQty <= 0) {
        cart[index].qty = 1;
    } else {
        cart[index].qty = Math.round(newQty * 1000) / 1000;
    }
    cart[index].qty_konversi = Math.round(cart[index].qty * (parseFloat(cart[index].konversi || 1) || 1) * 1000) / 1000;

    updateCartDisplay();
    saveCartToStorage();
}

/**
 * Update buy price directly from input
 */
function updatePriceDirect(index, value) {
    if (index < 0 || index >= cart.length) return;

    const newPrice = window.POSRupiah ? window.POSRupiah.parse(value) : parseFloat(value);
    if (isNaN(newPrice) || newPrice <= 0) {
        alert('Harga beli harus lebih besar dari 0!');
        updateCartDisplay();
        return;
    }

    const item = cart[index];
    item.price = newPrice;
    const rate = parseFloat(item.tax_rate || 0) || 0;
    const isIncl = Number(item.tax_is_incl || 0) === 1;
    const taxPreview = calcPurchaseTaxPreview(newPrice, rate, isIncl);
    item.tax_per_unit = taxPreview.tax;
    item.post_tax_price = taxPreview.post;

    updateCartDisplay();
    saveCartToStorage();
}

/**
 * Update sell price directly from input
 */
function updateSellPriceDirect(index, value) {
    if (index < 0 || index >= cart.length) return;

    const newSellPrice = window.POSRupiah ? window.POSRupiah.parse(value) : parseFloat(value);
    if (isNaN(newSellPrice) || newSellPrice <= 0) {
        alert('Harga jual harus lebih besar dari 0!');
        updateCartDisplay();
        return;
    }

    cart[index].sell_price = newSellPrice;
    cart[index].ms_price = newSellPrice;
    cart[index].sell_changed = true;
    updateCartDisplay();
    saveCartToStorage();
}

/**
 * Remove item from cart
 */
function removeFromCart(index) {
    if (index < 0 || index >= cart.length) return;

    const itemName = cart[index].name;
    cart.splice(index, 1);
    console.log('Removed:', itemName);

    updateCartDisplay();
    saveCartToStorage();
}

/**
 * Submit purchase form
 */
function submitPurchase() {
    if (isSubmitting) {
        console.log('Submit already in progress');
        return;
    }

    const noSJ = document.getElementById('noSJ').value.trim();
    const supplierId = document.getElementById('supplierId').value;
    const purchaseDate = document.getElementById('purchaseDate').value;
    const paymentStatus = document.getElementById('paymentStatus').value;
    const notes = document.getElementById('notes').value;
    const biayaSopir = String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('biayaSopir')?.value) : (document.getElementById('biayaSopir')?.value || '0'));
    const biayaKuli = String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('biayaKuli')?.value) : (document.getElementById('biayaKuli')?.value || '0'));
    const dp = String(window.POSRupiah ? window.POSRupiah.parse(document.getElementById('dp')?.value) : (document.getElementById('dp')?.value || '0'));

    // Validation
    const openMobileHeaderIfNeeded = function () {
        const hdrCol = document.getElementById('purchaseHeaderCollapse');
        if (hdrCol && !hdrCol.classList.contains('show') && window.bootstrap) {
            bootstrap.Collapse.getOrCreateInstance(hdrCol, { toggle: false }).show();
        }
    };

    if (!noSJ) {
        openMobileHeaderIfNeeded();
        alert('Masukkan No SJ!');
        document.getElementById('noSJ')?.focus();
        return;
    }

    if (!supplierId) {
        openMobileHeaderIfNeeded();
        alert('Pilih supplier!');
        document.getElementById('supplierId')?.focus();
        return;
    }

    if (cart.length === 0) {
        alert('Keranjang masih kosong! Tambahkan produk terlebih dahulu.');
        return;
    }

    isSubmitting = true;
    const btnSubmit = document.getElementById('btnSubmitPurchase');
    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
    }

    // Prepare data
    const formData = new FormData();
    formData.append('no_sj', noSJ);
    formData.append('supplier_id', supplierId);
    formData.append('purchase_date', purchaseDate);
    formData.append('payment_status', paymentStatus);
    formData.append('notes', notes);
    formData.append('cart', JSON.stringify(cart));
    formData.append('biaya_sopir', biayaSopir);
    formData.append('biaya_kuli', biayaKuli);
    formData.append('dp', dp);

    console.log('Submitting purchase:', {
        no_sj: noSJ,
        supplier_id: supplierId,
        cart_items: cart.length,
        total_qty: cart.reduce((sum, item) => sum + item.qty, 0)
    });

    // Submit via AJAX
    fetch('../../modules/purchases/process_purchase.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(data => {
            console.log('Response:', data);

            if (data.success) {
                // Clear cart and storage
                cart = [];
                clearCartFromStorage();

                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('addPurchaseModal'));
                if (modal) modal.hide();

                // Redirect to print preview modal (no PDF)
                window.location.href = 'purchases.php?show_print=1';
            } else {
                alert('Error: ' + (data.message || 'Gagal menyimpan pembelian'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error: ' + error.message);
        })
        .finally(() => {
            isSubmitting = false;
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<i class="fas fa-save"></i> Simpan Pembelian';
            }
        });
}

/**
 * Utility: Format number to Indonesian format
 */
function formatNumber(num) {
    return Math.round(num).toLocaleString('id-ID');
}

/**
 * Utility: format number for input (remove trailing zeros)
 */
function formatInputNumber(value) {
    const num = parseFloat(value);
    if (isNaN(num)) return '';
    return Number.isInteger(num) ? String(num) : String(num).replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
}

function hasPriceChanged(currentValue, originalValue) {
    const current = parseFloat(currentValue);
    const original = parseFloat(originalValue);
    if (isNaN(current) || isNaN(original)) return false;
    return Math.abs(current - original) > 0.0001;
}

/**
 * Utility: Escape HTML special characters
 */
function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}

// ---------- Detail & Print ----------
function findPurchaseMeta(noSj) {
    const groups = Array.isArray(window.PURCHASE_DATE_GROUPS) ? window.PURCHASE_DATE_GROUPS : [];
    for (const g of groups) {
        const hit = (g.invoices || []).find(inv => inv.no_sj === noSj);
        if (hit) return hit;
    }
    return null;
}

function viewPurchaseDetail(noSj) {
    window.CURRENT_DETAIL_NO_SJ = noSj;
    const detailModalEl = document.getElementById('detailModal');
    const detailContent = document.getElementById('detailContent');
    if (!detailModalEl || !detailContent) return;

    const meta = findPurchaseMeta(noSj);
    const isCancelled = !!(meta && meta.is_cancelled);
    const cancelBtn = document.getElementById('btnCancelPurchaseModal');
    if (cancelBtn) {
        const isAdmin = String(window.POS_CURRENT_ROLE || '').toLowerCase() === 'admin';
        cancelBtn.style.display = (isAdmin && !isCancelled) ? '' : 'none';
        cancelBtn.onclick = function() {
            if (typeof window.POSCancelTx === 'undefined') return;
            window.POSCancelTx.prompt({
                endpoint: 'cancel_purchase.php',
                payload: { nomor_pembelian: noSj },
                docLabel: 'Pembelian #' + noSj,
                title: 'Batalkan Transaksi Pembelian'
            });
        };
    }

    detailContent.innerHTML = '<div class="text-center py-3"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    const modal = new bootstrap.Modal(detailModalEl);
    modal.show();

    fetch(`purchase_detail.php?no_sj=${encodeURIComponent(noSj)}`)
        .then(resp => resp.text())
        .then(html => {
            const banner = isCancelled
                ? `<div class="alert alert-danger small mb-3"><strong><i class="fas fa-ban me-1"></i>PEMBELIAN DIBATALKAN</strong>${meta.cancelled_by_name ? ' oleh ' + escapeHtml(meta.cancelled_by_name) : ''}${meta.cancelled_at ? ' (' + escapeHtml(meta.cancelled_at) + ')' : ''}${meta.cancel_reason ? '<br>Alasan: ' + escapeHtml(meta.cancel_reason) : ''}</div>`
                : '';
            detailContent.innerHTML = banner + html;
        })
        .catch(err => {
            detailContent.innerHTML = `<div class="alert alert-danger mb-0">Gagal memuat detail: ${escapeHtml(err.message)}</div>`;
        });
}

window.printPurchaseHtmlSafe = async function (htmlContent, noSj, redirectAfter = false, triggerBtn = null) {
    const cleanTitle = noSj ? `Struk Pembelian - ${noSj}` : 'Struk Pembelian';
    const fullDocHtml = `
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>${escapeHtml(cleanTitle)}</title>
            <style>
                body { font-family: "Courier New", Courier, monospace; margin: 12px; color: #000; background: #fff; }
                @media print { body { margin: 0; } }
            </style>
        </head>
        <body>${htmlContent}</body>
        </html>
    `;

    if (noSj && typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function') {
        const res = await window.PrintServiceClient.printDocument({
            docType: 'purchase',
            docRef: noSj,
            triggerButton: triggerBtn || document.getElementById('btnPrintFromDetailModal') || null,
            allowBrowserFallback: false,
            htmlContent: fullDocHtml
        });
        if (res && res.duplicate_blocked) return false;
        if (res && res.success && res.mode !== 'browser_print') {
            alert(res.message || ('Bukti pembelian ' + noSj + ' berhasil dicetak.'));
            if (redirectAfter) {
                setTimeout(() => { window.location.href = 'purchases.php'; }, 800);
            }
            return true;
        }
        // Only fall back to browser print preview when NOT explicitly a Bluetooth failure or on desktop browser mode
        const statusInfo = await window.PrintServiceClient.getLiveStatus();
        const isBtMode = statusInfo && statusInfo.android_print_strategy === 'android_bluetooth';
        if (isBtMode) {
            alert((res && res.error) || 'Printer Bluetooth gagal mencetak bukti pembelian.');
            return false;
        }
    }

    if (typeof window.printHtmlWithKiosk === 'function') {
        window.printHtmlWithKiosk(fullDocHtml, { title: cleanTitle });
        if (redirectAfter) {
            setTimeout(() => { window.location.href = 'purchases.php'; }, 800);
        }
        return true;
    }

    if (typeof PrintServiceClient !== 'undefined' && typeof PrintServiceClient.printViaBrowser === 'function') {
        const ok = PrintServiceClient.printViaBrowser(fullDocHtml);
        if (redirectAfter && ok) {
            setTimeout(() => { window.location.href = 'purchases.php'; }, 800);
        }
        return ok;
    }

    printWithBrowser(htmlContent, noSj);
    return true;
};

function openPurchasePreviewModal(noSj) {
    if (!noSj) {
        alert('Nomor SJ pembelian tidak ditemukan.');
        return;
    }
    window.CURRENT_PREVIEW_PURCHASE_NO_SJ = noSj;
    const detailModalEl = document.getElementById('detailModal');
    if (detailModalEl) {
        const inst = bootstrap.Modal.getInstance(detailModalEl);
        if (inst) inst.hide();
    }

    const previewContent = document.getElementById('printPreviewContent');
    const modalEl = document.getElementById('printPreviewModal');
    if (!previewContent || !modalEl) return;

    previewContent.innerHTML = '<div class="text-center py-4 text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat preview pembelian...</div>';
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();

    fetch(`purchase_receipt.php?no_sj=${encodeURIComponent(noSj)}`)
        .then(resp => {
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            return resp.text();
        })
        .then(html => {
            previewContent.innerHTML = html;
        })
        .catch(err => {
            previewContent.innerHTML = `<div class="alert alert-danger mb-0">Gagal memuat preview: ${escapeHtml(err.message)}</div>`;
        });
}

function printCurrentPurchasePreview() {
    const noSj = window.CURRENT_PREVIEW_PURCHASE_NO_SJ || '';
    const previewContent = document.getElementById('printPreviewContent');
    const htmlContent = previewContent ? previewContent.innerHTML : '';
    if (!htmlContent.trim()) {
        if (typeof printPurchaseReceipt === 'function') printPurchaseReceipt();
        return;
    }
    const btn = document.getElementById('btnPrintFromPreviewModal');
    if (typeof window.printPurchaseHtmlSafe === 'function') {
        window.printPurchaseHtmlSafe(htmlContent, noSj, false, btn);
    } else if (typeof printPurchaseReceipt === 'function') {
        printPurchaseReceipt();
    }
}

async function capturePurchasePreviewBlob() {
    const srcEl = document.getElementById('printPreviewContent');
    if (!srcEl || !srcEl.innerHTML.trim()) {
        throw new Error('Konten preview pembelian kosong.');
    }
    const h2c = window.__h2c_orig || window.html2canvas;
    if (typeof h2c !== 'function') {
        throw new Error('Pustaka html2canvas belum dimuat.');
    }

    const targetWidth = 380;
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'position:fixed;left:0;top:0;width:' + targetWidth + 'px;max-width:' + targetWidth + 'px;min-width:' + targetWidth + 'px;background:#ffffff;padding:12px;box-sizing:border-box;z-index:-99999;opacity:1;visibility:visible;pointer-events:none;color:#000000;';
    wrapper.innerHTML = srcEl.innerHTML;
    wrapper.querySelectorAll('div').forEach(el => {
        if (el.style && el.style.width && el.style.width.indexOf('mm') !== -1) {
            el.style.width = '100%';
            el.style.maxWidth = '100%';
            el.style.boxSizing = 'border-box';
        }
    });
    document.body.appendChild(wrapper);

    try {
        const imgs = Array.from(wrapper.querySelectorAll('img'));
        await Promise.all(imgs.map(img => img.complete ? Promise.resolve() : new Promise(res => {
            img.onload = res;
            img.onerror = res;
        })));
        await new Promise(res => setTimeout(res, 60));

        const actualHeight = Math.max(wrapper.scrollHeight || 0, wrapper.offsetHeight || 0, 260);
        const canvas = await h2c(wrapper, {
            scale: 2,
            width: targetWidth,
            height: actualHeight,
            windowWidth: targetWidth,
            windowHeight: actualHeight,
            x: 0,
            y: 0,
            scrollX: 0,
            scrollY: 0,
            backgroundColor: '#ffffff',
            useCORS: true,
            logging: false
        });
        if (!canvas || canvas.width === 0 || canvas.height === 0) {
            throw new Error('Canvas struk kosong.');
        }
        const dataUrl = canvas.toDataURL('image/png');
        let blob = await new Promise(resolve => {
            if (typeof canvas.toBlob === 'function') {
                canvas.toBlob(resolve, 'image/png');
            } else {
                resolve(null);
            }
        });
        if (!blob && dataUrl) {
            const resp = await fetch(dataUrl);
            blob = await resp.blob();
        }
        if (!blob) throw new Error('Gagal membuat gambar struk.');
        return { blob, dataUrl };
    } finally {
        if (wrapper.parentNode) wrapper.parentNode.removeChild(wrapper);
    }
}

async function downloadPurchasePreviewImage() {
    const btn = document.getElementById('btnDownloadPurchasePhoto');
    const orig = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>...'; }
    try {
        const { blob } = await capturePurchasePreviewBlob();
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const noSj = (window.CURRENT_PREVIEW_PURCHASE_NO_SJ || 'Pembelian').replace(/[^a-zA-Z0-9_-]/g, '_');
        a.href = url;
        a.download = `Struk_Pembelian_${noSj}.png`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
    } catch (err) {
        alert('Gagal mengunduh gambar: ' + (err.message || err));
    } finally {
        if (btn) { btn.disabled = false; btn.innerHTML = orig; }
    }
}

async function sharePurchasePreviewImage() {
    const btn = document.getElementById('btnSharePurchasePhoto');
    const orig = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>...'; }
    try {
        const { blob } = await capturePurchasePreviewBlob();
        const noSj = (window.CURRENT_PREVIEW_PURCHASE_NO_SJ || 'Pembelian').replace(/[^a-zA-Z0-9_-]/g, '_');
        const fileName = `Struk_Pembelian_${noSj}.png`;
        const file = new File([blob], fileName, { type: 'image/png' });
        if (navigator.canShare && navigator.canShare({ files: [file] }) && navigator.share) {
            await navigator.share({
                files: [file],
                title: `Bukti Pembelian ${window.CURRENT_PREVIEW_PURCHASE_NO_SJ || ''}`
            });
        } else {
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = fileName;
            document.body.appendChild(a);
            a.click();
            setTimeout(() => {
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            }, 200);
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        alert('Gagal membagikan gambar preview pembelian.');
    } finally {
        if (btn) { btn.disabled = false; btn.innerHTML = orig; }
    }
}

async function openPurchaseWaModal() {
    const modalEl = document.getElementById('purchaseWaModal');
    if (!modalEl) return;
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();

    const loadingEl = document.getElementById('purchaseWaImageLoading');
    const wrapEl = document.getElementById('purchaseWaImageWrap');
    const imgEl = document.getElementById('purchaseWaImagePreview');
    const textEl = document.getElementById('purchaseWaTextPreview');
    const previewContent = document.getElementById('printPreviewContent');

    if (textEl && previewContent) {
        textEl.value = (previewContent.innerText || '').replace(/\n{3,}/g, '\n\n').trim();
    }
    if (loadingEl) {
        loadingEl.innerHTML = '<i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i><div>Membuat gambar foto struk...</div>';
        loadingEl.style.display = 'block';
    }
    if (wrapEl) wrapEl.style.display = 'none';

    try {
        const { dataUrl } = await capturePurchasePreviewBlob();
        if (imgEl) imgEl.src = dataUrl;
        if (loadingEl) loadingEl.style.display = 'none';
        if (wrapEl) wrapEl.style.display = 'block';
    } catch (err) {
        console.error('[purchaseWaModal] Gagal membuat foto struk:', err);
        if (loadingEl) loadingEl.innerHTML = '<span class="text-danger">Gagal membuat foto struk. Gunakan tab Teks Struk.</span>';
    }
}

function sendPurchaseWa() {
    const phoneRaw = (document.getElementById('purchaseWaPhoneInput')?.value || '').replace(/[^0-9]/g, '');
    let phone = phoneRaw;
    if (phone.startsWith('0')) phone = '62' + phone.slice(1);
    const text = (document.getElementById('purchaseWaTextPreview')?.value || '').trim();
    const url = phone
        ? `https://wa.me/${phone}?text=${encodeURIComponent(text)}`
        : `https://wa.me/?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
}

window.openPurchasePreviewModal = openPurchasePreviewModal;
window.printCurrentPurchasePreview = printCurrentPurchasePreview;
window.downloadPurchasePreviewImage = downloadPurchasePreviewImage;
window.sharePurchasePreviewImage = sharePurchasePreviewImage;
window.openPurchaseWaModal = openPurchaseWaModal;
window.sendPurchaseWa = sendPurchaseWa;

function printExisting(noSj) {
    if (!noSj) {
        alert('Nomor SJ pembelian tidak ditemukan.');
        return;
    }
    const btn = document.getElementById('btnPrintFromDetailModal');
    if (btn) btn.disabled = true;

    fetch(`purchase_receipt.php?no_sj=${encodeURIComponent(noSj)}`)
        .then(resp => {
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            return resp.text();
        })
        .then(htmlContent => {
            if (!htmlContent || !htmlContent.trim()) {
                throw new Error('Konten struk pembelian kosong.');
            }
            window.printPurchaseHtmlSafe(htmlContent, noSj, false, btn);
        })
        .catch(err => {
            console.error('Gagal memuat struk:', err);
            alert('Gagal mencetak struk pembelian: ' + (err.message || 'kesalahan server'));
        })
        .finally(() => {
            if (btn) btn.disabled = false;
        });
}

/**
 * Fallback print menggunakan browser print dialog
 */
function printWithBrowser(htmlContent, noSj) {
    // Buat window baru untuk print
    const printWindow = window.open('', '_blank', 'width=800,height=600');
    if (!printWindow) {
        alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
        return;
    }

    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Struk Pembelian - ${noSj}</title>
            <style>
                body { font-family: monospace; margin: 20px; }
                @media print {
                    body { margin: 0; }
                }
            </style>
        </head>
        <body>
            ${htmlContent}
            <script>
                window.onload = function() {
                    window.print();
                    // Close after print dialog (optional)
                    // setTimeout(function() { window.close(); }, 100);
                };
            </script>
        </body>
        </html>
    `);
    printWindow.document.close();
}

// ============================================================
// MOBILE KASIR-STYLE CATALOG & STEPPER HELPERS (PEMBELIAN)
// ============================================================
function stepPurchaseEntryQty(delta) {
    const qtyInput = document.getElementById('productQty');
    if (!qtyInput) return;
    const current = parseInt(qtyInput.value || '0', 10) || 0;
    const next = Math.max(1, current + delta);
    qtyInput.value = next;
    qtyInput.dispatchEvent(new Event('input', { bubbles: true }));
}

function focusMobilePurchaseEl(elId) {
    const el = document.getElementById(elId);
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (typeof el.focus === 'function' && (el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA')) {
        setTimeout(() => el.focus(), 220);
    }
}

function setMobilePurchaseView(viewName) {
    const modalEl = document.getElementById('addPurchaseModal');
    if (!modalEl) return;
    const target = viewName === 'cart' ? 'cart' : 'catalog';
    modalEl.setAttribute('data-mobile-view', target);
    const body = modalEl.querySelector('.modal-body');
    if (body) body.scrollTop = 0;
}

function renderMobilePurchaseCatalog() {
    const wrap = document.getElementById('mobilePurchaseCatalogWrap');
    const grid = document.getElementById('mobilePurchaseCatalogGrid');
    const countBadge = document.getElementById('mobilePurchaseCatalogCount');
    if (!grid) return;

    if (wrap) wrap.style.display = 'block';

    const items = (window._purchaseCatalogItemsRef || []);
    if (countBadge) {
        countBadge.textContent = String(window._purchaseCatalogTotalRef || items.length);
    }

    if (items.length === 0) {
        grid.innerHTML = window._purchaseCatalogLoadingRef
            ? '<div class="text-center text-muted small py-4"><i class="fas fa-spinner fa-spin me-1"></i> Memuat katalog produk...</div>'
            : '<div class="text-center text-muted small py-4">Produk tidak ditemukan</div>';
        return;
    }

    let html = items.map(item => {
        const id = String(item.id);
        const name = item.nama || '-';
        const code = item.kode_bar || item.kode || '';
        const cost = parseFloat(item.harga_modal_sebelum_pajak || item.harga_beli || '0') || 0;
        const unit = item.satuan_default || 'pcs';
        return `
            <button type="button" class="mobile-purchase-prod-card" data-prod-id="${escapeHtml(id)}">
                <div class="min-width-0">
                    <div class="fw-semibold text-dark text-truncate">${escapeHtml(name)}</div>
                    <div class="small text-muted">${code ? escapeHtml(code) + ' • ' : ''}Satuan: <strong>${escapeHtml(unit)}</strong></div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold text-primary small">${cost > 0 ? 'Rp ' + formatNumber(cost) : 'Modal belum diisi'}</div>
                    <span class="badge bg-light text-secondary border mt-1"><i class="fas fa-plus me-1"></i>Pilih</span>
                </div>
            </button>
        `;
    }).join('');

    if (window._purchaseCatalogLoadingRef) {
        html += '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Memuat...</div>';
    } else if (window._purchaseCatalogHasMoreRef) {
        html += '<button type="button" class="btn btn-sm btn-outline-primary w-100 mt-1" id="btnPurchaseLoadMoreMobile">Muat lebih banyak (' + items.length + '/' + (window._purchaseCatalogTotalRef || items.length) + ')</button>';
    }

    grid.innerHTML = html;
}

let activeMobileUnitState = null;

async function openMobilePurchaseUnitModal(prodItem) {
    const unitModalEl = document.getElementById('mobilePurchaseUnitModal');
    const titleEl = document.getElementById('mobilePurchaseUnitModalLabel');
    const codeEl = document.getElementById('mobileUnitProductCode');
    const errEl = document.getElementById('mobileUnitErrorBox');
    const listEl = document.getElementById('mobileUnitOptionsList');
    const qtyEl = document.getElementById('mobileUnitQty');
    const costEl = document.getElementById('mobileUnitCost');
    const sellEl = document.getElementById('mobileUnitSell');
    const expEl = document.getElementById('mobileUnitExpiry');
    const refEl = document.getElementById('mobileUnitBaseRef');
    const taxEl = document.getElementById('mobileUnitTaxPreview');
    const applyDefEl = document.getElementById('mobileUnitApplyDefaultSell');
    const okBtn = document.getElementById('btnConfirmMobileUnit');
    if (!unitModalEl || !listEl) return;

    const prodId = String(prodItem.id);
    const prodName = prodItem.nama || '-';
    const prodCode = prodItem.kode_bar || prodItem.kode || '-';
    const rawCost = (Number(prodItem.harga_modal_sebelum_pajak || 0) > 0 && prodItem.pajak_pembelian_mode !== 'exempt')
        ? Number(prodItem.harga_modal_sebelum_pajak)
        : (Number(prodItem.harga_beli || 0) || 0);
    const rawSell = Number(prodItem.harga_jual || 0) || 0;

    if (typeof window.upsertPurchaseSelectOption === 'function') {
        window.upsertPurchaseSelectOption(prodItem);
    }
    const selectEl = document.getElementById('productSelect');
    if (selectEl) selectEl.value = prodId;

    currentProductBaseCost = rawCost;
    currentProductBaseSell = rawSell;

    if (titleEl) titleEl.textContent = prodName;
    if (codeEl) codeEl.textContent = prodCode !== '-' ? `Kode/Barcode: ${prodCode}` : 'Pilih satuan pembelian';
    if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
    if (qtyEl) qtyEl.value = '1';
    if (costEl) costEl.value = '0';
    if (sellEl) sellEl.value = '0';
    if (expEl) expEl.value = '';
    if (applyDefEl) applyDefEl.checked = false;
    if (okBtn) okBtn.disabled = true;
    listEl.innerHTML = '<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat satuan produk...</div>';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(unitModalEl).show();
    }

    const res = await loadProductUnits(prodId);
    if (!res || !res.ok || !Array.isArray(res.units) || res.units.length === 0) {
        listEl.innerHTML = '';
        if (errEl) {
            errEl.textContent = (res && res.error) ? res.error : 'Gagal memuat satuan produk dari server. Tidak dapat menambahkan ke keranjang.';
            errEl.style.display = 'block';
        }
        if (okBtn) okBtn.disabled = true;
        return;
    }

    const detail = res.detail || {};
    const detailBaseCost = Number(detail.harga_modal ?? rawCost) || rawCost;
    const detailBaseSell = Number(detail.harga ?? rawSell) || rawSell;
    currentProductBaseCost = detailBaseCost > 0 ? detailBaseCost : rawCost;
    currentProductBaseSell = detailBaseSell > 0 ? detailBaseSell : rawSell;

    // Urutkan dari satuan terkecil ke terbesar berdasarkan faktor konversi
    const sortedUnits = [...res.units].sort((a, b) => (parseFloat(a.konversi || 1) || 1) - (parseFloat(b.konversi || 1) || 1));
    const smallestUnit = sortedUnits[0];
    const smallestName = smallestUnit ? smallestUnit.nama_satuan : 'pcs';

    let selectedIdx = sortedUnits.findIndex(u => !!u.is_default);
    if (selectedIdx < 0) selectedIdx = 0;

    activeMobileUnitState = {
        prodId,
        prodName,
        prodCode: prodCode === '-' ? '' : prodCode,
        units: sortedUnits,
        selectedIdx,
        smallestName
    };

    const updateUnitModalPreview = () => {
        if (!activeMobileUnitState) return;
        const pol = resolveSelectedProductPurchaseTax();
        const prev = calcPurchaseTaxPreview(costEl ? costEl.value : 0, pol.rate, pol.isIncl);
        if (taxEl) {
            taxEl.textContent = prev.rate > 0
                ? `Pajak Modal ${prev.rate}% (${prev.isIncl ? 'Inklusif' : 'Eksklusif'}): +Rp ${formatNumber(prev.tax)} → Modal Efektif: Rp ${formatNumber(prev.post)}`
                : 'Pajak modal: 0%';
        }
        if (applyDefEl && applyDefEl.checked && sellEl && prev.post > 0) {
            sellEl.value = formatInputNumber(prev.post);
        }
    };

    const selectUnitIdx = (idx) => {
        if (!activeMobileUnitState) return;
        activeMobileUnitState.selectedIdx = idx;
        const u = activeMobileUnitState.units[idx];
        const konv = parseFloat(u.konversi || 1) || 1;
        const unitSell = parseFloat(u.harga_jual || 0) || 0;
        const calcCost = currentProductBaseCost * konv;
        const calcSell = unitSell > 0 ? unitSell : (currentProductBaseSell * konv);

        if (costEl) {
            if (window.POSRupiah) window.POSRupiah.setValue(costEl, Math.round(calcCost));
            else costEl.value = formatInputNumber(calcCost);
        }
        if (sellEl) {
            if (window.POSRupiah) window.POSRupiah.setValue(sellEl, Math.round(calcSell));
            else sellEl.value = formatInputNumber(calcSell);
        }
        if (refEl) {
            refEl.textContent = `Referensi modal satuan terkecil (${smallestName}): Rp ${formatNumber(currentProductBaseCost)} | Faktor: 1 ${u.nama_satuan} = ${formatInputNumber(konv)} ${smallestName}`;
        }

        listEl.querySelectorAll('.mobile-unit-option-card').forEach((card, cIdx) => {
            card.classList.toggle('is-selected', cIdx === idx);
        });
        updateUnitModalPreview();
    };

    listEl.innerHTML = sortedUnits.map((u, idx) => {
        const konv = parseFloat(u.konversi || 1) || 1;
        const estCost = currentProductBaseCost * konv;
        const konvLabel = idx === 0 && konv === 1
            ? 'Satuan terkecil (dasar)'
            : `1 ${escapeHtml(u.nama_satuan)} = ${formatInputNumber(konv)} ${escapeHtml(smallestName)}`;
        return `
            <div class="mobile-unit-option-card ${idx === selectedIdx ? 'is-selected' : ''}" data-unit-idx="${idx}">
                <div>
                    <div class="fw-bold text-dark">${escapeHtml(u.nama_satuan)} ${u.is_default ? '<span class="badge bg-primary-subtle text-primary ms-1" style="font-size:10px;">Default</span>' : ''}</div>
                    <div class="small text-muted">${konvLabel}</div>
                </div>
                <div class="text-end">
                    <div class="fw-bold text-primary small">Rp ${formatNumber(estCost)}</div>
                    <div class="text-muted" style="font-size:11px;">per ${escapeHtml(u.nama_satuan)}</div>
                </div>
            </div>
        `;
    }).join('');

    listEl.querySelectorAll('.mobile-unit-option-card').forEach(card => {
        card.addEventListener('click', function () {
            const idx = parseInt(this.getAttribute('data-unit-idx'), 10);
            if (!isNaN(idx)) selectUnitIdx(idx);
        });
    });

    if (costEl) costEl.oninput = updateUnitModalPreview;
    if (applyDefEl) applyDefEl.onchange = updateUnitModalPreview;

    selectUnitIdx(selectedIdx);
    if (okBtn) okBtn.disabled = false;
}

document.addEventListener('DOMContentLoaded', function () {
    const searchEl = document.getElementById('mobilePurchaseCatalogSearch');
    const gridEl = document.getElementById('mobilePurchaseCatalogGrid');
    const modalEl = document.getElementById('addPurchaseModal');
    const btnOpenCart = document.getElementById('btnOpenMobilePurchaseCart');
    const btnBackCatalog = document.getElementById('btnBackToPurchaseCatalog');
    const btnConfirmUnit = document.getElementById('btnConfirmMobileUnit');
    let mobSearchTimer = null;

    if (btnOpenCart) {
        btnOpenCart.addEventListener('click', function () {
            setMobilePurchaseView('cart');
        });
    }

    if (btnBackCatalog) {
        btnBackCatalog.addEventListener('click', function () {
            setMobilePurchaseView('catalog');
        });
    }

    if (btnConfirmUnit) {
        btnConfirmUnit.addEventListener('click', function () {
            if (!activeMobileUnitState) return;
            const u = activeMobileUnitState.units[activeMobileUnitState.selectedIdx];
            const errEl = document.getElementById('mobileUnitErrorBox');
            const qtyEl = document.getElementById('mobileUnitQty');
            const costEl = document.getElementById('mobileUnitCost');
            const sellEl = document.getElementById('mobileUnitSell');
            const expEl = document.getElementById('mobileUnitExpiry');
            const applyDefEl = document.getElementById('mobileUnitApplyDefaultSell');

            const qty = parseFloat(qtyEl ? qtyEl.value : '0') || 0;
            const price = window.POSRupiah ? window.POSRupiah.parse(costEl ? costEl.value : '0') : (parseFloat(costEl ? costEl.value : '0') || 0);
            const sellPrice = window.POSRupiah ? window.POSRupiah.parse(sellEl ? sellEl.value : '0') : (parseFloat(sellEl ? sellEl.value : '0') || 0);
            const expiry = (expEl ? expEl.value : '').trim();

            if (!u || !u.nama_satuan) {
                if (errEl) { errEl.textContent = 'Satuan belum dipilih.'; errEl.style.display = 'block'; }
                return;
            }
            if (qty <= 0) {
                if (errEl) { errEl.textContent = 'Jumlah pembelian harus lebih dari 0.'; errEl.style.display = 'block'; }
                if (qtyEl) qtyEl.focus();
                return;
            }
            if (price <= 0) {
                if (errEl) { errEl.textContent = 'Harga modal per satuan harus lebih dari 0.'; errEl.style.display = 'block'; }
                if (costEl) costEl.focus();
                return;
            }
            if (sellPrice <= 0) {
                if (errEl) { errEl.textContent = 'Harga jual harus lebih dari 0.'; errEl.style.display = 'block'; }
                if (sellEl) sellEl.focus();
                return;
            }

            const konversi = parseFloat(u.konversi || 1) || 1;
            const satuan = u.nama_satuan;
            const satuan_id = u.satuan_id ? parseInt(u.satuan_id, 10) : null;
            const ps_id = u.produk_satuan_id ? parseInt(u.produk_satuan_id, 10) : 0;
            const applyDefaultSell = !!(applyDefEl && applyDefEl.checked);
            const taxPol = resolveSelectedProductPurchaseTax();
            const taxPreview = calcPurchaseTaxPreview(price, taxPol.rate, taxPol.isIncl);

            const existingIndex = cart.findIndex(item =>
                item.id === String(activeMobileUnitState.prodId) &&
                String(item.satuan || '') === String(satuan) &&
                String(item.expired_date || '') === expiry
            );

            if (existingIndex !== -1) {
                if (typeof cart[existingIndex].original_price === 'undefined') cart[existingIndex].original_price = cart[existingIndex].price;
                if (typeof cart[existingIndex].original_sell_price === 'undefined') cart[existingIndex].original_sell_price = cart[existingIndex].sell_price;
                cart[existingIndex].qty = Math.round((cart[existingIndex].qty + qty) * 1000) / 1000;
                cart[existingIndex].price = price;
                cart[existingIndex].sell_price = sellPrice;
                cart[existingIndex].konversi = konversi;
                cart[existingIndex].qty_konversi = Math.round(cart[existingIndex].qty * konversi * 1000) / 1000;
                cart[existingIndex].satuan = satuan;
                cart[existingIndex].satuan_id = satuan_id;
                cart[existingIndex].ps_id = ps_id;
                cart[existingIndex].ms_price = sellPrice;
                cart[existingIndex].tax_rate = taxPreview.rate;
                cart[existingIndex].tax_is_incl = taxPol.isIncl ? 1 : 0;
                cart[existingIndex].tax_per_unit = taxPreview.tax;
                cart[existingIndex].post_tax_price = taxPreview.post;
                cart[existingIndex].apply_default_sell = applyDefaultSell;
                cart[existingIndex].sell_changed = hasPriceChanged(sellPrice, cart[existingIndex].original_sell_price) || applyDefaultSell;
            } else {
                cart.push({
                    id: String(activeMobileUnitState.prodId),
                    kode: activeMobileUnitState.prodCode,
                    name: activeMobileUnitState.prodName,
                    price: price,
                    sell_price: sellPrice,
                    qty: qty,
                    satuan: satuan,
                    satuan_id: satuan_id,
                    ps_id: ps_id,
                    konversi: konversi,
                    qty_konversi: Math.round(qty * konversi * 1000) / 1000,
                    ms_price: sellPrice,
                    original_price: price,
                    original_sell_price: sellPrice,
                    tax_rate: taxPreview.rate,
                    tax_is_incl: taxPol.isIncl ? 1 : 0,
                    tax_per_unit: taxPreview.tax,
                    post_tax_price: taxPreview.post,
                    apply_default_sell: applyDefaultSell,
                    sell_changed: applyDefaultSell,
                    expired_date: expiry
                });
            }

            updateCartDisplay();
            saveCartToStorage();

            const unitModalEl = document.getElementById('mobilePurchaseUnitModal');
            if (unitModalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(unitModalEl).hide();
            }

            // Bersihkan kolom pencarian & kembalikan katalog ke tampilan awal yang bersih
            const mobSearch = document.getElementById('mobilePurchaseCatalogSearch');
            const deskSearch = document.getElementById('productSearchInput');
            if (mobSearch) mobSearch.value = '';
            if (deskSearch) deskSearch.value = '';
            if (typeof window.fetchPurchaseCatalogPage === 'function') {
                window.fetchPurchaseCatalogPage({ reset: true, q: '' });
            }
            setMobilePurchaseView('catalog');
        });
    }

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            const pSearch = document.getElementById('productSearchInput');
            if (pSearch) pSearch.value = searchEl.value;
            const q = searchEl.value.trim();
            clearTimeout(mobSearchTimer);
            mobSearchTimer = setTimeout(() => {
                if (typeof window.fetchPurchaseCatalogPage === 'function') {
                    window.fetchPurchaseCatalogPage({ reset: true, q: q });
                }
            }, 250);
        });
    }

    if (gridEl) {
        gridEl.addEventListener('click', function (e) {
            const loadMoreBtn = e.target.closest('#btnPurchaseLoadMoreMobile');
            if (loadMoreBtn) {
                e.preventDefault();
                if (typeof window.fetchPurchaseCatalogPage === 'function') {
                    window.fetchPurchaseCatalogPage({ reset: false });
                }
                return;
            }
            const card = e.target.closest('.mobile-purchase-prod-card');
            if (!card) return;
            const prodId = card.getAttribute('data-prod-id');
            if (!prodId) return;
            const items = window._purchaseCatalogItemsRef || [];
            const prodItem = items.find(x => String(x.id) === String(prodId));
            if (prodItem) {
                openMobilePurchaseUnitModal(prodItem);
            }
        });
    }

    if (modalEl) {
        modalEl.addEventListener('shown.bs.modal', function () {
            if (window.innerWidth <= 767.98) {
                setMobilePurchaseView('catalog');
                if (typeof window.fetchPurchaseCatalogPage === 'function' && (!window._purchaseCatalogItemsRef || window._purchaseCatalogItemsRef.length === 0)) {
                    window.fetchPurchaseCatalogPage({ reset: true, q: (searchEl?.value || '').trim() });
                } else {
                    renderMobilePurchaseCatalog();
                }
            }
        });
    }
});
