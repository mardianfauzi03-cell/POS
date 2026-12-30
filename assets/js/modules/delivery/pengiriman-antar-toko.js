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
    const tenantId = (typeof window.POS_CURRENT_TENANT_ID !== 'undefined' && Number(window.POS_CURRENT_TENANT_ID) > 0)
        ? 't_' + String(window.POS_CURRENT_TENANT_ID)
        : 't_0';
    const storeId = (typeof window.POS_CURRENT_STORE_ID !== 'undefined' && Number(window.POS_CURRENT_STORE_ID) > 0)
        ? 's_' + String(window.POS_CURRENT_STORE_ID)
        : 's_0';
    let userPart = 'u_guest';
    if (typeof window.POS_CURRENT_USER_ID !== 'undefined' && Number(window.POS_CURRENT_USER_ID) > 0) {
        userPart = 'u_' + String(window.POS_CURRENT_USER_ID);
    } else if (typeof window.POS_CURRENT_USERNAME === 'string' && window.POS_CURRENT_USERNAME.trim() !== '') {
        userPart = 'u_' + window.POS_CURRENT_USERNAME.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '_');
    }
    return tenantId + '_' + storeId + '_' + userPart;
}

function formatQty(value) {
    return formatNumber(value);
}

function showDeliveryPopup(message, options) {
    const raw = String(message || '').trim();
    const cleaned = raw.replace(/^[✅❌⚠️]\s*/, '').replace(/^Error:\s*/i, '');
    const opts = Object.assign({}, options || {});
    if (!opts.tone) {
        if (raw.startsWith('✅')) opts.tone = 'success';
        else if (raw.startsWith('❌')) opts.tone = 'error';
        else if (raw.startsWith('⚠️')) opts.tone = 'warning';
    }
    if (typeof showAlertDialog === 'function') {
        return showAlertDialog(cleaned, opts);
    }
    alert(cleaned);
    return Promise.resolve(true);
}

function showDeliveryStockAlert(stokSatuan, unitName, requestedQty, rawStok) {
    const plainMsg = `Stok tidak mencukupi! Tersedia ${formatNumber(stokSatuan)} ${unitName} (${formatNumber(rawStok)} satuan dasar), dimasukkan ${formatNumber(requestedQty)} ${unitName}.`;
    const overlayId = 'deliveryStockAlertOverlay';
    const existing = document.getElementById(overlayId);
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.id = overlayId;
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.style.cssText = 'position:fixed;inset:0;z-index:1095;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

    overlay.innerHTML = `
        <div style="width:100%;max-width:360px;background:#ffffff;border-radius:16px;box-shadow:0 20px 40px rgba(15,23,42,0.25);overflow:hidden;border:1px solid #e2e8f0;">
            <div style="padding:20px 20px 14px;text-align:center;">
                <div style="width:52px;height:52px;margin:0 auto 12px;border-radius:50%;background:#fef2f2;color:#dc2626;display:flex;align-items:center;justify-content:center;font-size:22px;">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div style="font-size:16px;font-weight:700;color:#0f172a;margin-bottom:4px;">Stok Tidak Mencukupi</div>
                <div style="font-size:13px;color:#64748b;">Jumlah kirim melebihi stok yang tersedia di toko asal.</div>
                <div style="margin-top:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;text-align:left;font-size:13px;">
                    <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;">
                        <span style="color:#64748b;">Stok Tersedia</span>
                        <strong style="color:#15803d;">${escapeHtml(formatNumber(stokSatuan))} ${escapeHtml(unitName)}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;font-size:12px;">
                        <span style="color:#94a3b8;">Stok Dasar</span>
                        <span style="color:#475569;">${escapeHtml(formatNumber(rawStok))} satuan dasar</span>
                    </div>
                    <div style="border-top:1px dashed #cbd5e1;padding-top:6px;display:flex;justify-content:space-between;gap:8px;">
                        <span style="color:#64748b;">Jumlah Dimasukkan</span>
                        <strong style="color:#dc2626;">${escapeHtml(formatNumber(requestedQty))} ${escapeHtml(unitName)}</strong>
                    </div>
                </div>
            </div>
            <div style="padding:0 20px 18px;">
                <button type="button" id="btnCloseDeliveryStockAlert" class="btn btn-success w-100 fw-bold" style="border-radius:10px;height:40px;">Mengerti</button>
            </div>
        </div>
    `;

    document.body.appendChild(overlay);
    const closeAlert = () => {
        if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        document.removeEventListener('keydown', onEsc);
    };
    const onEsc = (ev) => {
        if (ev.key === 'Escape') closeAlert();
    };
    document.addEventListener('keydown', onEsc);
    overlay.addEventListener('click', (ev) => {
        if (ev.target === overlay) closeAlert();
    });
    const okBtn = document.getElementById('btnCloseDeliveryStockAlert');
    if (okBtn) {
        okBtn.addEventListener('click', closeAlert);
        setTimeout(() => okBtn.focus(), 30);
    }
    return plainMsg;
}

function escapeHtml(str) {
    return String(str == null ? '' : str).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
    });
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
            target_store_id: ($('#target_store_id').val() || ''),
            toko_tujuan: ($('#target_store_id option:selected').text() || $('#toko_tujuan').val() || ''),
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
        if (parsed) {
            if (parsed.metode_harga === 'harga_jual' || parsed.metode_harga === 'harga_modal') {
                $('input[name="metode_harga"][value="' + parsed.metode_harga + '"]').prop('checked', true);
                activeDeliveryPriceMethod = parsed.metode_harga;
            }
            if (parsed.ongkos_kirim !== undefined && parsed.ongkos_kirim !== null) {
                const okVal = Math.max(0, parseNumber(parsed.ongkos_kirim, 0));
                const okEl = document.getElementById('ongkos_kirim');
                if (okEl && window.POSRupiah) window.POSRupiah.setValue(okEl, okVal);
                else $('#ongkos_kirim').val(okVal);
            }
            if (parsed.target_store_id) $('#target_store_id').val(String(parsed.target_store_id));
            else if (typeof parsed.toko_tujuan === 'string' && parsed.toko_tujuan !== '') $('#toko_tujuan').val(parsed.toko_tujuan);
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
        doReset();
    }
}

window.saveDeliveryDraftStorage = saveDeliveryDraftStorage;
window.clearDeliveryDraftStorage = clearDeliveryDraftStorage;
window.discardDeliveryDraft = discardDeliveryDraft;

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
    error: '',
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
    }
}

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
        }
    }

    deliveryCatalogState.isLoading = true;
    deliveryCatalogState.error = '';
    const reqSeq = ++deliveryCatalogState.seq;
    deliverySearchController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    const params = new URLSearchParams({
        mode: 'search',
        limit: String(deliveryCatalogState.limit),
        offset: String(deliveryCatalogState.offset),
        q: deliveryCatalogState.q
    });

    try {
        const fetchOpts = { cache: 'no-store' };
        if (deliverySearchController) fetchOpts.signal = deliverySearchController.signal;
        const reqUrl = 'api/get_produk_list.php?' + params.toString();
        const res = await fetch(reqUrl, fetchOpts);
        if (res.status === 401) {
            if (reqSeq === deliveryCatalogState.seq) {
                deliveryCatalogState.error = 'Sesi login berakhir. Silakan login ulang.';
            }
            return deliveryCatalogState.items;
        }
        if (res.status === 404) {
            console.error('[Pengiriman] Endpoint pencarian produk tidak ditemukan (404):', reqUrl);
            if (reqSeq === deliveryCatalogState.seq) {
                deliveryCatalogState.error = 'Endpoint pencarian produk tidak ditemukan (HTTP 404).';
            }
            return deliveryCatalogState.items;
        }
        if (res.status >= 500) {
            console.error('[Pengiriman] Server bermasalah saat memuat produk (' + res.status + '):', reqUrl);
            if (reqSeq === deliveryCatalogState.seq) {
                deliveryCatalogState.error = `Server bermasalah saat memuat produk (HTTP ${res.status}).`;
            }
            return deliveryCatalogState.items;
        }
        if (!res.ok) {
            let errMsg = `Gagal memuat produk (HTTP ${res.status}).`;
            try {
                const errJson = await res.json();
                if (errJson && errJson.message) errMsg = errJson.message;
            } catch (_) {}
            if (reqSeq === deliveryCatalogState.seq) {
                deliveryCatalogState.error = errMsg;
            }
            return deliveryCatalogState.items;
        }
        let data = null;
        try {
            data = await res.json();
        } catch (jsonErr) {
            console.error('[Pengiriman] Respons pencarian produk bukan JSON valid:', reqUrl, jsonErr);
            if (reqSeq === deliveryCatalogState.seq) {
                deliveryCatalogState.error = 'Respons server tidak valid saat memuat produk.';
            }
            return deliveryCatalogState.items;
        }
        if (reqSeq !== deliveryCatalogState.seq) return deliveryCatalogState.items;
        if (!data || !data.success) {
            deliveryCatalogState.error = (data && data.message) ? data.message : 'Gagal memuat daftar produk.';
            return deliveryCatalogState.items;
        }
        if (Array.isArray(data.items)) {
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
        if (reqSeq === deliveryCatalogState.seq) {
            deliveryCatalogState.error = 'Gagal terhubung ke server saat memuat produk.';
        }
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

$(document).ready(function () {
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

    // Pulihkan draft pengiriman lokal per akun jika tersedia
    loadDeliveryDraftStorage();

    // Simpan perubahan header ke draft jika keranjang berisi
    $('#target_store_id, #tanggal_pengiriman, #keterangan').on('input change', function () {
        if (Array.isArray(deliveryCart) && deliveryCart.length > 0) {
            saveDeliveryDraftStorage();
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
            if ($('#entryDeliveryUnit').data('produk-id')) {
                updateUnitStockAndPrice();
            }
            renderMobileDeliveryCatalog();
            saveDeliveryDraftStorage();
        };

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

    // Load initial 25 products (no full-table load)
    fetchDeliveryCatalogPage({ reset: true, q: '' });

    // Setup autocomplete toko asal dan tujuan
    setupTokoAutocomplete();

    // Setup typeahead search for product entry
    setupProductTypeahead();

    // Event Add to Cart
    $('#entryDeliveryAddBtn').on('click', function (e) {
        e.preventDefault();
        addEntryToCart();
    });

    // Enter key shortcuts & immediate stock validation on desktop qty input
    $('#entryDeliveryQty').on('input', function () {
        const $unitOpt = $('#entryDeliveryUnit option:selected');
        if (!$unitOpt.length || !$unitOpt.val()) return;
        const qty = parseNumber($(this).val(), 0);
        if (qty <= 0) return;
        const konversi = parseNumber($unitOpt.data('konversi'), 1);
        const rawStok = parseNumber($('#entryDeliveryUnit').data('raw-stok'), 0);
        if ((qty * konversi) > rawStok) {
            const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;
            showDeliveryStockAlert(stokSatuan, $unitOpt.val(), qty, rawStok);
            const clamped = stokSatuan > 0 ? Number(stokSatuan.toFixed(3)) : 0;
            $(this).val(clamped > 0 ? String(clamped) : '');
        }
    });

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

        ask('Apakah Anda yakin ingin menghapus pengiriman ini?', {
            title: 'Konfirmasi Hapus',
            confirmText: 'Ya, Hapus',
            tone: 'danger'
        }).then((confirmed) => {
            if (!confirmed) return;
            window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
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
        });
    });

    $('#btnClearSearchPengiriman').on('click', function () {
        $('#searchPengirimanTable').val('').trigger('input');
    });

    // Validasi toko asal & tujuan beda
    $('#toko_asal, #toko_tujuan').on('input change', function () {
        const tokoAsal = ($('#toko_asal').val() || '').trim();
        const tokoTujuan = ($('#toko_tujuan').val() || '').trim();

        if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
            showDeliveryPopup('Toko asal dan toko tujuan harus berbeda!', { tone: 'warning', title: 'Toko Tidak Valid' });
            $(this).val('').focus();
        }
    });
});

const TOKO_HISTORY_STORAGE_KEY = 'pos_pengiriman_toko_history_' + getDeliveryDraftUserScope();

function loadRememberedTokoList() {
    if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return [];
    const dummy = new Set(['toko a', 'toko b', 'toko c']);
    const seen = new Set();
    const merged = [];

    function pushName(raw) {
        const val = String(raw || '').trim();
        if (!val) return;
        const low = val.toLowerCase();
        if (dummy.has(low) || seen.has(low)) return;
        seen.add(low);
        merged.push(val);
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

    if ($('#toko_asal').length && !$('#toko_asal').prop('readonly') && $.fn.autocomplete) {
        $('#toko_asal').autocomplete({
            source: buildSource('#toko_tujuan'),
            minLength: 0,
            select: function (event, ui) {
                $('#toko_asal').val(ui.item.value).trigger('change');
                rememberTokoName(ui.item.value);
                return false;
            }
        });
    }

    if ($('#toko_tujuan').length && $('#toko_tujuan').is('input') && $.fn.autocomplete) {
        $('#toko_tujuan').autocomplete({
            source: buildSource('#toko_asal'),
            minLength: 0,
            select: function (event, ui) {
                $('#toko_tujuan').val(ui.item.value).trigger('change');
                rememberTokoName(ui.item.value);
                return false;
            }
        });
    }

    $('#toko_asal, #toko_tujuan')
        .filter('input:not([readonly])')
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

    function drawSuggestionsHtml() {
        const matches = deliveryCatalogState.items || [];
        if (matches.length === 0) {
            let msg = 'Produk tidak ditemukan';
            if (deliveryCatalogState.isLoading) {
                msg = '<i class="fas fa-spinner fa-spin me-1"></i> Mencari produk...';
            } else if (deliveryCatalogState.error) {
                msg = `<span class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i> ${escapeHtml(deliveryCatalogState.error)}</span>`;
            }
            $suggestions.html(`<div class="list-group-item text-muted py-2 small">${msg}</div>`).show();
            return;
        }

        let html = matches.map(function (p) {
            const kode = p.kode ? `[${p.kode}] ` : '';
            const stokText = typeof p.stok !== 'undefined' ? ` (Stok: ${formatNumber(p.stok)})` : '';
            const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
            const safeName = $('<div>').text(p.nama || '').html();
            return `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small delivery-entry-sug-item" data-id="${p.id}" data-name="${safeName}">
                <div class="fw-bold text-dark">${kode}${safeName}</div>
                <small class="text-muted">${stokText}${modal}</small>
            </a>`;
        }).join('');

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
        if ($select.find(`option[value="${pId}"]`).length === 0) {
            $select.append(new Option(pName, pId, true, true));
        }
        $select.val(pId);
        loadUnitsForDeliveryProduct(pId);
        $('#entryDeliveryQty').focus();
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

            const unitList = Array.isArray(data.satuan_list) ? data.satuan_list : [];
            if (unitList.length === 0) {
                showDeliveryPopup('Data satuan produk tidak ditemukan atau gagal dimuat.', { tone: 'error' });
                return;
            }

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

    $('#entryDeliveryStockInfo').html(`✓ Stok Tersedia: <strong>${formatNumber(stokSatuan)} ${unitName}</strong> (Dasar: ${formatNumber(rawStok)})`);

    const estimasiModal = Math.round(modalDasar * konversi);
    const estimasiJual = unitJual > 0 ? Math.round(unitJual) : Math.round(jualDasar * konversi);
    const selectedPrice = method === 'harga_jual'
        ? (estimasiJual > 0 ? estimasiJual : Math.round(jualDasar))
        : (estimasiModal > 0 ? estimasiModal : Math.round(modalDasar));
    const epEl = document.getElementById('entryDeliveryPrice');
    if (epEl && window.POSRupiah) window.POSRupiah.setValue(epEl, selectedPrice);
    else $('#entryDeliveryPrice').val(selectedPrice);

    const name = productName || $('#entryDeliverySearchInput').val();
    const kg = extractKgFromName(name);
    if (method === 'harga_modal' && kg && kg > 0 && modalDasar > 0) {
        $('#entryDeliveryPriceInfo').text(`Estimasi Modal: Rp ${formatCurrency(modalDasar / kg)} / kg`);
    } else {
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
        showDeliveryPopup('Pilih produk terlebih dahulu dari pencarian!', { tone: 'warning' });
        $('#entryDeliverySearchInput').focus();
        return;
    }

    if (qty <= 0) {
        showDeliveryPopup('Jumlah kirim harus lebih dari 0!', { tone: 'warning' });
        $('#entryDeliveryQty').focus();
        return;
    }

    // Check stok tersedia
    const totalQtyNeeded = qty * konversi;
    if (totalQtyNeeded > rawStok) {
        showDeliveryStockAlert(stokSatuan, unitName, qty, rawStok);
        return;
    }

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
            showDeliveryStockAlert(stokSatuan, unitName, newTotalQty, rawStok);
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
        $('#mobileDeliveryCartHeaderCount').text('0 Item');
        $('#mobileDeliveryBottomTotal').text('Rp 0');
        $('#mobileDeliverySubmitBtn').prop('disabled', true);
        syncPengirimanItemsJson();
        saveDeliveryDraftStorage();
        return;
    }

    $('#deliveryCartCount').text(deliveryCart.length + ' item');
    $('#mobileDeliveryCartHeaderCount').text(deliveryCart.length + ' Item');
    $('#mobileDeliverySubmitBtn').prop('disabled', false);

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
                    <input type="text" inputmode="numeric" data-rupiah="1" class="form-control form-control-sm text-end delivery-cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_per_unit, 0))}" style="width: 105px; display: inline-block;">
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
            const card = `
                <div class="pos-txn-cart-card">
                    <div class="cart-card-top">
                        <div class="cart-card-info">
                            <div class="cart-card-title">${esc(item.nama_produk)}</div>
                            <div class="cart-card-sub">
                                <span class="badge bg-success-subtle text-success border border-success-subtle me-1">${esc(item.satuan)}</span>
                                Stok: ${formatQty(item.stok_satuan)} ${esc(item.satuan)} (1 = ${formatQty(item.konversi_satuan || 1)} dasar)
                            </div>
                        </div>
                        <div class="cart-card-right">
                            <span class="cart-card-subtotal theme-green">Rp ${formatCurrency(item.subtotal)}</span>
                            <button type="button" class="cart-card-del remove-delivery-cart-btn" data-index="${index}" aria-label="Hapus item">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="cart-fields-grid cols-qty-price">
                        <label class="cart-grid-field is-qty">
                            <span>Jumlah</span>
                            <input type="number" class="delivery-cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01" inputmode="decimal">
                        </label>
                        <label class="cart-grid-field">
                            <span>Harga / ${esc(item.satuan)}</span>
                            <input type="text" inputmode="numeric" data-rupiah="1" class="delivery-cart-price-input" data-index="${index}" value="${Math.round(parseNumber(item.harga_per_unit, 0))}">
                        </label>
                    </div>
                </div>
            `;
            $mobileList.append(card);
        }
    });

    // Attach row events
    $('.delivery-cart-qty-input').off('input change').on('input change', function (e) {
        const idx = parseInt($(this).data('index'), 10);
        const rawVal = $(this).val();
        if (rawVal === '' && e.type === 'input') return;
        const newQty = parseNumber(rawVal, 0);
        if (!deliveryCart[idx]) return;
        const konv = deliveryCart[idx].konversi_satuan || 1;
        if (newQty > 0 && (newQty * konv) > deliveryCart[idx].raw_stok) {
            showDeliveryStockAlert(deliveryCart[idx].stok_satuan, deliveryCart[idx].satuan, newQty, deliveryCart[idx].raw_stok);
            $(this).val(deliveryCart[idx].jumlah);
            return;
        }
        if (e.type === 'change' && newQty > 0) {
            deliveryCart[idx].jumlah = newQty;
            deliveryCart[idx].jumlah_konversi = newQty * konv;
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
    if (!deliveryCart[idx]) return;
    const next = Math.max(0, (parseNumber(deliveryCart[idx].jumlah, 0)) + delta);
    if (next <= 0) {
        deliveryCart.splice(idx, 1);
        renderDeliveryCart();
        return;
    }
    if ((next * (deliveryCart[idx].konversi_satuan || 1)) > deliveryCart[idx].raw_stok) {
        const k = deliveryCart[idx].konversi_satuan || 1;
        const availUnit = k > 0 ? (deliveryCart[idx].raw_stok / k) : deliveryCart[idx].raw_stok;
        showDeliveryStockAlert(availUnit, deliveryCart[idx].satuan, next, deliveryCart[idx].raw_stok);
        return;
    }
    deliveryCart[idx].jumlah = next;
    deliveryCart[idx].jumlah_konversi = next * (deliveryCart[idx].konversi_satuan || 1);
    deliveryCart[idx].subtotal = next * deliveryCart[idx].harga_per_unit;
    renderDeliveryCart();
}

function calculateDeliveryTotal() {
    let totalQty = 0;
    let totalBarang = 0;

    deliveryCart.forEach(function (item) {
        totalQty += item.jumlah;
        totalBarang += item.subtotal;
    });

    const ongkosKirim = getDeliveryOngkosKirim();
    const totalPengiriman = totalBarang + ongkosKirim;

    $('#total_jumlah').val(formatNumber(totalQty));
    $('#totalQtySummary').text(formatNumber(totalQty));
    $('#totalBarangSummary').text('Rp ' + formatCurrency(totalBarang));
    $('#ongkosKirimSummary').text('Rp ' + formatCurrency(ongkosKirim));
    $('#totalPengirimanSummary').text('Rp ' + formatCurrency(totalPengiriman));
    $('#totalCostSummary').text('Rp ' + formatCurrency(totalPengiriman));

    const itemCount = Array.isArray(deliveryCart) ? deliveryCart.length : 0;
    $('#mobileDeliveryBottomCount').text(itemCount);
    $('#mobileDeliveryChipCount').text(itemCount);
    $('#mobileDeliveryBottomTotal').text('Rp ' + formatCurrency(totalPengiriman));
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

        if (isPengirimanSubmitting) {
            return;
        }

        const items = buildPengirimanItemsFromForm();
        if (!items || items.length === 0) {
            showDeliveryPopup('Lengkapi data produk (tambahkan minimal 1 produk ke keranjang)!', { tone: 'warning' });
            $('#entryDeliverySearchInput').focus();
            return;
        }

        const tokoAsal = ($('#toko_asal').val() || '').trim();
        const targetStoreEl = document.getElementById('target_store_id');
        const targetStoreId = targetStoreEl ? String(targetStoreEl.value || '').trim() : '';
        const tokoTujuan = targetStoreEl
            ? (targetStoreEl.options[targetStoreEl.selectedIndex] ? targetStoreEl.options[targetStoreEl.selectedIndex].text.trim() : '')
            : ($('#toko_tujuan').val() || '').trim();
        if (!tokoAsal || (targetStoreEl ? !targetStoreId : !tokoTujuan)) {
            showDeliveryPopup('Toko asal dan toko tujuan wajib dipilih!', { tone: 'warning' });
            if (targetStoreEl) targetStoreEl.focus();
            return;
        }
        if (tokoAsal === tokoTujuan) {
            showDeliveryPopup('Toko asal dan toko tujuan harus berbeda!', { tone: 'warning' });
            return;
        }

        isPengirimanSubmitting = true;
        const $submitBtn = $('#simpan-pengiriman-btn, #simpan-draft-pengiriman-btn, #mobileDeliverySubmitBtn');
        $submitBtn.prop('disabled', true);

        syncPengirimanItemsJson();
        const formData = new FormData(this);
        formData.set('ongkos_kirim', String(Math.max(0, parseNumber($('#ongkos_kirim').val(), 0))));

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
                    showDeliveryPopup(response.message, { tone: 'success', title: 'Pengiriman Tersimpan' });
                } else {
                    showDeliveryPopup(response.message || 'Gagal menyimpan pengiriman.', { tone: 'error' });
                }
            },
            error: function (xhr) {
                let errorMsg = 'Terjadi kesalahan saat menyimpan pengiriman';
                try {
                    const response = JSON.parse(xhr.responseText);
                    errorMsg = response.message || errorMsg;
                } catch (e) { }
                showDeliveryPopup(errorMsg, { tone: 'error' });
            },
            complete: function () {
                isPengirimanSubmitting = false;
                $submitBtn.prop('disabled', false);
            }
        });
    });

    // Mobile view switchers (Katalog <-> Keranjang)
    $(document).on('click', '#btnOpenMobileDeliveryCart', function () {
        setMobileDeliveryView('cart');
    });
    $(document).on('click', '#btnBackToDeliveryCatalog, #btnMobileDeliveryCloseCart', function () {
        setMobileDeliveryView('catalog');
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

        openMobileDeliveryUnitModal(p);
    });

    // Camera Barcode Scanner handler for Pengiriman Antar Toko (mobile & desktop)
    $(document).on('click', '#btnScanDeliveryProduct, #btnMobileScanDeliveryProduct', function (e) {
        e.preventDefault();
        if (typeof window.openCameraBarcodeScanner !== 'function') {
            showDeliveryPopup('Fitur kamera scanner belum tersedia di halaman ini.', { tone: 'info' });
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
                    const mobCatalogVisible = document.getElementById('mobileDeliveryCatalogView') && document.getElementById('mobileDeliveryCatalogView').offsetParent !== null;
                    if (mobCatalogVisible) {
                        const runModal = () => openMobileDeliveryUnitModal(matched);
                        if (meta && typeof meta.runAfterClose === 'function') meta.runAfterClose(runModal);
                        else runModal();
                    } else {
                        selectDeliveryProductObj(matched);
                    }
                } else {
                    lastDeliveryScanMatched = false;
                    const warn = () => showDeliveryPopup('Produk dengan barcode "' + barcode + '" tidak ditemukan dalam daftar produk!', { tone: 'warning', title: 'Produk Tidak Ditemukan' });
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

function stepDeliveryEntryQty(delta) {
    const el = document.getElementById('entryDeliveryQty');
    if (!el) return;
    const cur = parseFloat(el.value || '0') || 0;
    const next = Math.max(1, cur + delta);
    el.value = String(next);
}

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
    deliveryMobileSearchTimer = setTimeout(function () {
        fetchDeliveryCatalogPage({ reset: true, q: q });
    }, q ? 300 : 150);
});

$(document).on('click', '#btnDeliveryLoadMoreMobile', function (e) {
    e.preventDefault();
    fetchDeliveryCatalogPage({ reset: false });
});

function setMobileDeliveryView(view) {
    const target = view === 'cart' ? 'cart' : 'catalog';
    const formPane = document.getElementById('form-content');
    if (formPane) {
        formPane.setAttribute('data-mobile-delivery-view', target);
    }
    if (target === 'catalog') {
        const mobSearch = document.getElementById('mobileDeliveryCatalogSearch');
        if (mobSearch) {
            setTimeout(() => mobSearch.focus(), 120);
        }
    } else {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

let activeMobileDeliveryModalState = null;

function updateMobileDeliveryModalSubtotal() {
    const qty = parseNumber($('#mobileDeliveryUnitQty').val(), 0);
    const price = parseNumber($('#mobileDeliveryUnitPrice').val(), 0);
    const sub = Math.max(0, qty * price);
    $('#mobileDeliveryUnitSubtotal').text('Rp ' + formatCurrency(sub));
}

async function openMobileDeliveryUnitModal(p) {
    if (!p || !p.id) return;
    const modalEl = document.getElementById('mobileDeliveryUnitModal');
    if (!modalEl || typeof bootstrap === 'undefined') {
        selectDeliveryProductObj(p);
        return;
    }

    const $errBox = $('#mobileDeliveryUnitErrorBox');
    const $unitList = $('#mobileDeliveryUnitList');
    const $stockInfo = $('#mobileDeliveryUnitStockInfo');
    $errBox.hide().text('');
    $unitList.html('<div class="text-center text-muted small py-3"><i class="fas fa-spinner fa-spin me-1"></i> Memuat satuan produk...</div>');
    $stockInfo.text('-');
    $('#mobileDeliveryUnitModalTitle').text(p.nama || 'Pilih Satuan Kirim');
    $('#mobileDeliveryUnitModalCode').text((p.kode_bar || p.kode || '-'));
    $('#mobileDeliveryUnitQty').val('1');
    $('#mobileDeliveryUnitPrice').val('0');
    $('#mobileDeliveryUnitSubtotal').text('Rp 0');
    $('#btnConfirmMobileDeliveryUnit').prop('disabled', true);

    activeMobileDeliveryModalState = null;
    const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
    modalInstance.show();

    try {
        const detailUrl = 'api/get_produk_detail.php?id=' + encodeURIComponent(p.id);
        const res = await fetch(detailUrl, { cache: 'no-store' });
        if (res.status === 401) {
            throw new Error('Sesi login berakhir. Silakan login ulang.');
        }
        if (res.status === 404) {
            console.error('[Pengiriman] Endpoint detail produk tidak ditemukan (404):', detailUrl);
            throw new Error('Data produk atau endpoint detail produk tidak ditemukan (HTTP 404).');
        }
        let data = null;
        try {
            data = await res.json();
        } catch (jsonErr) {
            console.error('[Pengiriman] Respons detail produk bukan JSON valid:', detailUrl, jsonErr);
            throw new Error('Respons server tidak valid saat memuat satuan produk.');
        }
        if (!res.ok) {
            throw new Error((data && (data.message || data.error)) ? (data.message || data.error) : `Gagal memuat data satuan (HTTP ${res.status}).`);
        }
        if (!data || data.success === false || data.error || !Array.isArray(data.satuan_list) || data.satuan_list.length === 0) {
            throw new Error((data && (data.message || data.error)) ? (data.message || data.error) : 'Data satuan produk tidak ditemukan.');
        }

        const rawStok = parseNumber(data.stok, 0);
        const modalDasar = parseNumber(data.harga_modal, 0);
        const jualDasar = parseNumber(data.harga, 0);
        const method = getSelectedDeliveryPriceMethod();
        $('#mobileDeliveryUnitPriceLabel').text(method === 'harga_jual' ? 'Harga Jual / Satuan' : 'Harga Modal / Satuan');

        const sortedUnits = [...data.satuan_list].sort((a, b) => parseNumber(a.konversi, 1) - parseNumber(b.konversi, 1));
        const smallestName = sortedUnits[0] ? sortedUnits[0].nama_satuan : 'pcs';
        activeMobileDeliveryModalState = {
            product: p,
            data: data,
            rawStok: rawStok,
            modalDasar: modalDasar,
            jualDasar: jualDasar,
            method: method,
            smallestName: smallestName,
            units: sortedUnits,
            selectedIndex: 0
        };

        const defaultIdx = sortedUnits.findIndex(u => !!u.is_default);
        activeMobileDeliveryModalState.selectedIndex = defaultIdx >= 0 ? defaultIdx : 0;

        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
        const cardsHtml = sortedUnits.map((u, idx) => {
            const konv = parseNumber(u.konversi, 1);
            const stokSat = konv > 0 ? (rawStok / konv) : rawStok;
            const estModal = Math.round(modalDasar * konv);
            const unitJual = parseNumber(u.harga_jual, 0);
            const estJual = unitJual > 0 ? Math.round(unitJual) : Math.round(jualDasar * konv);
            const refPrice = method === 'harga_jual' ? estJual : estModal;
            const isSelected = idx === activeMobileDeliveryModalState.selectedIndex;
            const konvDesc = (idx === 0 && konv === 1)
                ? `Satuan terkecil (dasar) • Stok: ${formatQty(stokSat)}`
                : `1 ${esc(u.nama_satuan)} = ${formatQty(konv)} ${esc(smallestName)} • Stok: ${formatQty(stokSat)}`;
            const priceHtml = refPrice > 0
                ? `<div class="fw-bold text-success small">Rp ${formatCurrency(refPrice)}</div>`
                : `<div class="fw-semibold text-warning small">Belum diatur</div>`;
            return `
                <div class="mobile-deliv-unit-card ${isSelected ? 'is-selected' : ''}" data-unit-idx="${idx}" role="button" tabindex="0">
                    <div>
                        <div class="fw-bold text-dark">${esc(u.nama_satuan)} ${u.is_default ? '<span class="badge bg-success-subtle text-success ms-1" style="font-size:10px;">Default</span>' : ''}</div>
                        <div class="small text-muted">${konvDesc}</div>
                    </div>
                    <div class="text-end">
                        ${priceHtml}
                        <div class="text-muted" style="font-size:11px;">per ${esc(u.nama_satuan)}</div>
                    </div>
                </div>
            `;
        }).join('');

        $unitList.html(cardsHtml);
        applyMobileDeliveryUnitSelection(activeMobileDeliveryModalState.selectedIndex);
        $('#btnConfirmMobileDeliveryUnit').prop('disabled', false);
        setTimeout(() => {
            const qtyEl = document.getElementById('mobileDeliveryUnitQty');
            if (qtyEl) {
                qtyEl.focus();
                qtyEl.select();
            }
        }, 180);
    } catch (err) {
        $unitList.empty();
        $errBox.text(err && err.message ? err.message : 'Gagal memuat satuan produk.').show();
    }
}

function applyMobileDeliveryUnitSelection(idx) {
    if (!activeMobileDeliveryModalState || !activeMobileDeliveryModalState.units[idx]) return;
    activeMobileDeliveryModalState.selectedIndex = idx;
    const state = activeMobileDeliveryModalState;
    const u = state.units[idx];
    const konv = parseNumber(u.konversi, 1);
    const stokSat = konv > 0 ? (state.rawStok / konv) : state.rawStok;

    $('#mobileDeliveryUnitList .mobile-deliv-unit-card').removeClass('is-selected');
    $(`#mobileDeliveryUnitList .mobile-deliv-unit-card[data-unit-idx="${idx}"]`).addClass('is-selected');

    const estModal = Math.round(state.modalDasar * konv);
    const unitJual = parseNumber(u.harga_jual, 0);
    const estJual = unitJual > 0 ? Math.round(unitJual) : Math.round(state.jualDasar * konv);
    const selectedPrice = state.method === 'harga_jual' ? estJual : estModal;

    const priceWarn = selectedPrice <= 0
        ? ` <span class="text-warning fw-normal">(Harga ${state.method === 'harga_jual' ? 'jual' : 'modal'} belum diatur)</span>`
        : '';
    $('#mobileDeliveryUnitStockInfo').html(`✓ Stok Tersedia: <strong>${formatQty(stokSat)} ${escapeHtml(u.nama_satuan)}</strong> (Dasar: ${formatQty(state.rawStok)})${priceWarn}`);

    const mpEl = document.getElementById('mobileDeliveryUnitPrice');
    if (mpEl && window.POSRupiah) window.POSRupiah.setValue(mpEl, selectedPrice);
    else $('#mobileDeliveryUnitPrice').val(selectedPrice);
    updateMobileDeliveryModalSubtotal();
}

$(document).on('click', '#mobileDeliveryUnitList .mobile-deliv-unit-card', function () {
    const idx = parseInt($(this).data('unit-idx'), 10);
    if (!isNaN(idx)) applyMobileDeliveryUnitSelection(idx);
});

$(document).on('input', '#mobileDeliveryUnitQty, #mobileDeliveryUnitPrice', function () {
    if (this.id === 'mobileDeliveryUnitQty' && activeMobileDeliveryModalState) {
        const state = activeMobileDeliveryModalState;
        const u = state.units[state.selectedIndex];
        if (u) {
            const qty = parseNumber($(this).val(), 0);
            const konv = parseNumber(u.konversi, 1);
            const stokSat = konv > 0 ? (state.rawStok / konv) : state.rawStok;
            const $errBox = $('#mobileDeliveryUnitErrorBox');
            if (qty > 0 && (qty * konv) > state.rawStok) {
                const msg = showDeliveryStockAlert(stokSat, u.nama_satuan, qty, state.rawStok);
                $errBox.text(msg).show();
                const clamped = stokSat > 0 ? Number(stokSat.toFixed(3)) : 0;
                $(this).val(clamped > 0 ? String(clamped) : '0');
            } else {
                $errBox.hide().text('');
            }
        }
    }
    updateMobileDeliveryModalSubtotal();
});

$(document).on('click', '#btnConfirmMobileDeliveryUnit', function () {
    if (!activeMobileDeliveryModalState) return;
    const state = activeMobileDeliveryModalState;
    const u = state.units[state.selectedIndex];
    if (!u) return;

    const qty = parseNumber($('#mobileDeliveryUnitQty').val(), 0);
    const price = parseNumber($('#mobileDeliveryUnitPrice').val(), 0);
    const $errBox = $('#mobileDeliveryUnitErrorBox');
    $errBox.hide().text('');

    if (qty <= 0) {
        $errBox.text('Jumlah kirim harus lebih dari 0.').show();
        return;
    }
    if (price < 0) {
        $errBox.text('Harga satuan tidak boleh negatif.').show();
        return;
    }

    const konv = parseNumber(u.konversi, 1);
    const stokSat = konv > 0 ? (state.rawStok / konv) : state.rawStok;
    const jumlahKonversi = qty * konv;

    if (jumlahKonversi > state.rawStok) {
        const msg = showDeliveryStockAlert(stokSat, u.nama_satuan, qty, state.rawStok);
        $errBox.text(msg).show();
        return;
    }

    const kg = extractKgFromName(state.data.nama || state.product.nama || '');
    const modalPerKg = (state.method === 'harga_modal' && kg && kg > 0 && state.modalDasar > 0)
        ? Math.round(state.modalDasar / kg)
        : 0;

    const existingIdx = deliveryCart.findIndex(it =>
        String(it.produk_id) === String(state.product.id) &&
        String(it.satuan).toLowerCase() === String(u.nama_satuan).toLowerCase()
    );

    if (existingIdx >= 0) {
        const nextQty = parseNumber(deliveryCart[existingIdx].jumlah, 0) + qty;
        const nextKonv = nextQty * konv;
        if (nextKonv > state.rawStok) {
            $errBox.text(`Total jumlah di keranjang melebihi stok tersedia (${formatQty(stokSat)} ${u.nama_satuan}).`).show();
            return;
        }
        deliveryCart[existingIdx].jumlah = nextQty;
        deliveryCart[existingIdx].jumlah_konversi = nextKonv;
        deliveryCart[existingIdx].harga_per_unit = price;
        deliveryCart[existingIdx].subtotal = nextQty * price;
    } else {
        deliveryCart.push({
            produk_id: state.product.id,
            nama_produk: state.data.nama || state.product.nama,
            satuan_id: u.satuan_id ?? null,
            produk_satuan_id: u.produk_satuan_id ?? null,
            satuan: u.nama_satuan,
            konversi_satuan: konv,
            jumlah: qty,
            jumlah_konversi: jumlahKonversi,
            harga_per_unit: price,
            subtotal: qty * price,
            raw_stok: state.rawStok,
            stok_satuan: stokSat,
            modal_per_kg: modalPerKg
        });
    }

    renderDeliveryCart();
    $('#mobileDeliveryCatalogSearch').val('');
    fetchDeliveryCatalogPage({ reset: true, q: '' });
    const modalEl = document.getElementById('mobileDeliveryUnitModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    }
    setMobileDeliveryView('catalog');
});

function renderMobileDeliveryCatalog() {
    const wrap = document.getElementById('mobileDeliveryCatalogWrap');
    const grid = document.getElementById('mobileDeliveryCatalogGrid');
    const countEl = document.getElementById('mobileDeliveryCatalogCount');
    if (!grid) return;

    const q = ($('#mobileDeliveryCatalogSearch').val() || '').trim();
    const selectedId = String($('#entryDeliveryProductSelect').val() || $('#entryDeliverySearchInput').data('selected-id') || '');

    if (wrap) wrap.style.display = 'block';

    const items = deliveryCatalogState.items || [];
    if (countEl) countEl.textContent = String(deliveryCatalogState.total || items.length);

    if (items.length === 0) {
        if (deliveryCatalogState.isLoading) {
            grid.innerHTML = '<div class="text-center text-muted small py-2"><i class="fas fa-spinner fa-spin me-1"></i> Memuat produk...</div>';
        } else if (deliveryCatalogState.error) {
            grid.innerHTML = `<div class="text-center text-danger small py-3"><i class="fas fa-exclamation-triangle me-1"></i> ${escapeHtml(deliveryCatalogState.error)}</div>`;
        } else {
            grid.innerHTML = q
                ? '<div class="text-center text-muted small py-3">Produk tidak ditemukan</div>'
                : '<div class="text-center text-muted small py-3">Belum ada produk tersedia</div>';
        }
        return;
    }

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    const activeMethod = getSelectedDeliveryPriceMethod();
    let html = items.map(p => {
        const isSel = String(p.id) === selectedId;
        const stok = parseNumber(p.stok, 0);
        const lowClass = stok <= 0 ? 'is-low' : '';
        const modal = parseNumber(p.harga_modal, 0);
        const jual = parseNumber(p.harga ?? p.harga_jual, 0);
        const dispPrice = activeMethod === 'harga_jual' ? jual : modal;
        const priceLabel = activeMethod === 'harga_jual' ? 'Jual -' : 'Modal -';
        const codeText = String(p.kode_bar || p.kode || '').trim();
        return `
            <button type="button" class="pos-txn-prod-card ${isSel ? 'is-selected' : ''}" data-id="${esc(p.id)}">
                <div class="pos-txn-prod-row">
                    <div class="pos-txn-prod-name">${esc(p.nama)}</div>
                    <span class="pos-txn-prod-price flex-shrink-0">${dispPrice > 0 ? 'Rp ' + formatCurrency(dispPrice) : priceLabel}</span>
                </div>
                <div class="pos-txn-prod-row" style="align-items:center;">
                    <span class="small text-muted text-truncate" style="font-size:11px;">${esc(codeText || '-')}</span>
                    <span class="pos-txn-prod-stock ${lowClass} flex-shrink-0">Stok ${formatQty(stok)}</span>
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

window.submitDeliveryWithMode = function (mode) {
    const modeInput = document.getElementById('delivery_save_mode');
    if (modeInput) {
        modeInput.value = (mode === 'draft') ? 'draft' : 'send';
    }
    const formEl = document.getElementById('pengiriman-form');
    if (formEl) {
        $(formEl).trigger('submit');
    }
};

function getDeliveryCsrfToken() {
    const el = document.querySelector('#pengiriman-form input[name="csrf_token"]') || document.querySelector('input[name="csrf_token"]');
    return el ? String(el.value || '') : '';
}

window.confirmDeliverySend = function (pengirimanId) {
    const id = parseInt(pengirimanId, 10) || 0;
    if (id <= 0) return;
    const askConfirm = (typeof showConfirmDialog === 'function')
        ? showConfirmDialog('Konfirmasi pengiriman ini sekarang? Stok toko pengirim akan dikurangi dan pengiriman masuk ke daftar toko tujuan.', {
            title: 'Konfirmasi Pengiriman',
            confirmText: 'Ya, Kirim Sekarang',
            cancelText: 'Batal',
            tone: 'primary'
        })
        : Promise.resolve(confirm('Konfirmasi pengiriman ini sekarang? Stok toko pengirim akan dikurangi dan pengiriman masuk ke daftar toko tujuan.'));

    askConfirm.then(function (confirmed) {
        if (!confirmed) return;
        $.ajax({
            url: 'process_pengiriman_antar_toko.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'confirm_send',
                id: id,
                csrf_token: getDeliveryCsrfToken()
            },
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function (res) {
                if (res && res.success) {
                    showDeliveryPopup(res.message || 'Pengiriman dikonfirmasi!', { tone: 'success', title: 'Pengiriman Dikonfirmasi' })
                        .then(function () { window.location.reload(); });
                } else {
                    showDeliveryPopup((res && res.message) || 'Gagal mengonfirmasi pengiriman.', { tone: 'error' });
                }
            },
            error: function (xhr) {
                let msg = 'Gagal mengonfirmasi pengiriman.';
                try { msg = JSON.parse(xhr.responseText).message || msg; } catch (e) { }
                showDeliveryPopup(msg, { tone: 'error' });
            }
        });
    });
};

let currentReceiveDeliveryId = 0;
let isSubmittingReceiveDelivery = false;

window.openReceiveDeliveryModal = function (pengirimanId) {
    const id = parseInt(pengirimanId, 10) || 0;
    if (id <= 0) return;
    currentReceiveDeliveryId = id;
    const bodyEl = document.getElementById('receiveDeliveryBody');
    const modalEl = document.getElementById('receiveDeliveryModal');
    const submitBtn = document.getElementById('btnSubmitReceiveDelivery');
    if (!bodyEl || !modalEl) return;

    if (submitBtn) submitBtn.disabled = true;
    bodyEl.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-2"></i>Memuat detail pengiriman...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    $.ajax({
        url: 'process_pengiriman_antar_toko.php',
        type: 'POST',
        dataType: 'json',
        data: {
            action: 'get_receive_detail',
            id: id,
            csrf_token: getDeliveryCsrfToken()
        },
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        success: function (res) {
            if (!res || !res.success || !res.pengiriman) {
                if (submitBtn) submitBtn.disabled = true;
                bodyEl.innerHTML = '<div class="alert alert-danger mb-0">' + ((res && res.message) || 'Gagal memuat detail pengiriman.') + '</div>';
                return;
            }
            const p = res.pengiriman;
            const items = Array.isArray(res.items) ? res.items : [];
            if (submitBtn) submitBtn.disabled = (items.length === 0);
            const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));

            let rowsHtml = items.map((it, idx) => {
                const sentQty = parseNumber(it.jumlah, 0);
                return `
                    <tr>
                        <td>${idx + 1}</td>
                        <td>
                            <div class="fw-semibold">${esc(it.nama_produk)}</div>
                            <div class="small text-muted">${esc(it.kode_produk || '-')}</div>
                        </td>
                        <td class="text-center">${formatQty(sentQty)} ${esc(it.satuan || 'PCS')}</td>
                        <td>
                            <input type="number" step="any" min="0" max="${sentQty}" class="form-control form-control-sm receive-qty-input"
                                data-detail-id="${esc(it.id)}" data-sent-qty="${sentQty}" value="${sentQty}">
                        </td>
                        <td class="text-center small receive-diff-cell" data-detail-id="${esc(it.id)}">0</td>
                    </tr>
                `;
            }).join('');

            bodyEl.innerHTML = `
                <div class="alert alert-light border mb-3">
                    <div class="row small g-2">
                        <div class="col-md-4"><strong>No. Pengiriman:</strong> ${esc(p.nomor_pengiriman || p.no_pengiriman || '-')}</div>
                        <div class="col-md-4"><strong>Dari Toko:</strong> ${esc(p.toko_asal)}</div>
                        <div class="col-md-4"><strong>Ke Toko:</strong> ${esc(p.toko_tujuan)}</div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-3">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px;">No</th>
                                <th>Produk</th>
                                <th class="text-center" style="width:120px;">Dikirim</th>
                                <th style="width:130px;">Diterima Aktual</th>
                                <th class="text-center" style="width:90px;">Selisih</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </div>
                <div>
                    <label class="form-label fw-semibold small" for="receiveDeliveryNotes">Catatan Penerimaan (Opsional)</label>
                    <textarea id="receiveDeliveryNotes" class="form-control form-control-sm" rows="2" placeholder="Catatan kondisi barang / selisih jika ada..."></textarea>
                </div>
            `;

            $(bodyEl).find('.receive-qty-input').on('input change', function () {
                const sent = parseNumber($(this).data('sent-qty'), 0);
                let rec = parseNumber($(this).val(), 0);
                if (rec < 0) rec = 0;
                if (rec > sent) rec = sent;
                const diff = Math.max(0, sent - rec);
                const detailId = $(this).data('detail-id');
                $(bodyEl).find(`.receive-diff-cell[data-detail-id="${detailId}"]`).html(
                    diff > 0 ? `<span class="text-danger fw-bold">-${formatQty(diff)}</span>` : '<span class="text-success">0</span>'
                );
            });
        },
        error: function (xhr) {
            let msg = 'Gagal memuat detail pengiriman.';
            try { msg = JSON.parse(xhr.responseText).message || msg; } catch (e) { }
            bodyEl.innerHTML = '<div class="alert alert-danger mb-0">' + msg + '</div>';
        }
    });
};

window.submitReceiveDelivery = function () {
    if (isSubmittingReceiveDelivery || currentReceiveDeliveryId <= 0) return;
    const bodyEl = document.getElementById('receiveDeliveryBody');
    if (!bodyEl) return;

    const receivedItems = [];
    let hasError = false;
    $(bodyEl).find('.receive-qty-input').each(function () {
        const detailId = parseInt($(this).data('detail-id'), 10) || 0;
        const sent = parseNumber($(this).data('sent-qty'), 0);
        const rec = parseNumber($(this).val(), -1);
        if (rec < 0 || rec > sent) {
            hasError = true;
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
            receivedItems.push({ detail_id: detailId, jumlah_diterima: rec });
        }
    });

    if (hasError || receivedItems.length === 0) {
        showDeliveryPopup('Jumlah diterima harus bernilai antara 0 sampai jumlah dikirim.', { tone: 'warning', title: 'Input Tidak Valid' });
        return;
    }

    isSubmittingReceiveDelivery = true;
    const btn = document.getElementById('btnSubmitReceiveDelivery');
    if (btn) btn.disabled = true;

    $.ajax({
        url: 'process_pengiriman_antar_toko.php',
        type: 'POST',
        dataType: 'json',
        data: {
            action: 'receive',
            id: currentReceiveDeliveryId,
            received_items_json: JSON.stringify(receivedItems),
            receive_notes: ($('#receiveDeliveryNotes').val() || '').trim(),
            csrf_token: getDeliveryCsrfToken()
        },
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        success: function (res) {
            if (res && res.success) {
                const modalEl = document.getElementById('receiveDeliveryModal');
                if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                showDeliveryPopup(res.message || 'Penerimaan barang berhasil disimpan!', { tone: 'success', title: 'Barang Diterima' })
                    .then(function () { window.location.reload(); });
            } else {
                showDeliveryPopup((res && res.message) || 'Gagal memproses penerimaan barang.', { tone: 'error' });
            }
        },
        error: function (xhr) {
            let msg = 'Gagal memproses penerimaan barang.';
            try { msg = JSON.parse(xhr.responseText).message || msg; } catch (e) { }
            showDeliveryPopup(msg, { tone: 'error' });
        },
        complete: function () {
            isSubmittingReceiveDelivery = false;
            if (btn) btn.disabled = false;
        }
    });
};