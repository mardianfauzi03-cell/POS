/**
 * Module untuk PO BARANG
 * Layout & UX selaras dengan Form Pembelian Baru
 * Mendukung Auto-suggest produk, keranjang interaktif, perhitungan otomatis, dan filter realtime
 */

let poCart = [];
let globalProdukList = [];
let isPoSubmitting = false;

function parseNumber(value, fallback = 0) {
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

function extractKgFromName(productName) {
    const match = String(productName || '').match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}

function fetchProdukList() {
    if (globalProdukList.length > 0) return Promise.resolve(globalProdukList);
    return $.ajax({
        url: 'api/get_produk_list.php',
        type: 'GET',
        dataType: 'json'
    }).then(function(data) {
        globalProdukList = Array.isArray(data) ? data : [];
        return globalProdukList;
    });
}

$(document).ready(function() {
    console.log('PO Barang JS initialized');

    // Auto open list tab if url parameter tab=list
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'list') {
        const listTabBtn = document.getElementById('list-tab');
        if (listTabBtn) {
            const tab = new bootstrap.Tab(listTabBtn);
            tab.show();
        }
    }

    // Populate hidden entry select
    fetchProdukList().then(function(products) {
        const $select = $('#entryPoProductSelect');
        $select.find('option:not(:first)').remove();
        products.forEach(function(p) {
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
    });

    // Setup Typeahead Search for Add Product
    setupProductTypeahead();

    // Event Add to Cart
    $('#entryPoAddBtn').on('click', function(e) {
        e.preventDefault();
        addEntryToCart();
    });

    // Enter key in entry inputs
    $('#entryPoSearchInput, #entryPoQty, #entryPoPrice').on('keypress', function(e) {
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

    // Reset Form
    $('#reset-po-btn').on('click', function() {
        poCart = [];
        renderPoCart();
        $('#po-form')[0].reset();
        $('#tanggal_po').val(new Date().toISOString().slice(0, 10));
        $('#entryPoSearchInput').val('');
        $('#entryPoProductSelect').val('');
        $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
        $('#entryPoPriceInfo').text('');
    });

    // Delete button in list
    $(document).on('click', '.delete-po-btn', function(e) {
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
    $('#searchPoTable').on('input', function() {
        const q = $(this).val().toLowerCase().trim();
        $('#poMainTable tbody tr').each(function() {
            const text = $(this).text().toLowerCase();
            if (!q || text.indexOf(q) !== -1) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    $('#btnClearSearchPo').on('click', function() {
        $('#searchPoTable').val('').trigger('input');
    });

    // Recalculate summary on additional costs change
    $('#biaya_sopir, #biaya_kuli, #dp').on('input change', function() {
        calculatePoTotal();
    });
});

function setupProductTypeahead() {
    const $searchInput = $('#entryPoSearchInput');
    const $suggestions = $('#entryPoSuggestions');
    const $select = $('#entryPoProductSelect');

    function renderSuggestions(query) {
        const q = (query || '').toLowerCase().trim();
        fetchProdukList().then(function(products) {
            let matches = products.filter(function(p) {
                const name = (p.nama || '').toLowerCase();
                const kode = (p.kode || '').toLowerCase();
                return !q || name.includes(q) || kode.includes(q);
            });

            if (matches.length === 0) {
                $suggestions.html('<div class="list-group-item text-muted py-2 small">Produk tidak ditemukan</div>').show();
                return;
            }

            let html = '';
            matches.slice(0, 30).forEach(function(p) {
                const kode = p.kode ? `[${p.kode}] ` : '';
                const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
                html += `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small po-entry-sug-item" data-id="${p.id}" data-name="${p.nama}">
                    <div class="fw-bold text-dark">${kode}${p.nama}</div>
                    <small class="text-muted">${modal}</small>
                </a>`;
            });
            $suggestions.html(html).show();
        });
    }

    $searchInput.on('input', function() {
        renderSuggestions($(this).val());
    });

    $searchInput.on('focus click', function() {
        this.select();
        renderSuggestions($(this).val());
    });

    $searchInput.on('keydown', function(e) {
        if (e.key === 'Backspace' || e.key === 'Delete') {
            if ($(this).val()) {
                e.preventDefault();
                $(this).val('');
                $select.val('');
                $('#entryPoUnit').empty().append('<option value="">-- Satuan --</option>');
                $('#entryPoPrice').val('');
                $('#entryPoQty').val('');
                renderSuggestions('');
            }
        }
    });

    $suggestions.on('click', '.po-entry-sug-item', function(e) {
        e.preventDefault();
        const pId = $(this).data('id');
        const pName = $(this).data('name');
        $searchInput.val(pName);
        $suggestions.hide();
        $select.val(pId);
        loadUnitsForProduct(pId);
        $('#entryPoQty').focus();
    });

    $(document).on('click', function(e) {
        if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
            $suggestions.hide();
        }
    });

    // Satuan change
    $('#entryPoUnit').on('change', function() {
        const $opt = $(this).find('option:selected');
        const konversi = parseNumber($opt.data('konversi'), 1);
        const modalDasar = parseNumber($('#entryPoUnit').data('modal-dasar'), 0);
        if (modalDasar > 0) {
            const estimasiHarga = modalDasar * konversi;
            $('#entryPoPrice').val(estimasiHarga > 0 ? estimasiHarga : modalDasar);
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
        success: function(data) {
            const $unitSelect = $('#entryPoUnit');
            $unitSelect.empty();

            const unitList = Array.isArray(data.satuan_list) && data.satuan_list.length > 0
                ? data.satuan_list
                : [{
                    produk_satuan_id: null,
                    satuan_id: null,
                    nama_satuan: data.satuan || 'pcs',
                    konversi: parseNumber(data.berat_kg, 1),
                    is_default: true
                }];

            unitList.forEach(function(unit) {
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
            const hargaEstimasi = modalDasar * konversiDefault;
            $('#entryPoPrice').val(hargaEstimasi > 0 ? hargaEstimasi : modalDasar);

            // Info harga modal/kg
            const kg = extractKgFromName(data.nama);
            if (kg && kg > 0 && modalDasar > 0) {
                $('#entryPoPriceInfo').text(`Estimasi Modal: Rp ${formatCurrency(modalDasar / kg)} / kg`);
            } else {
                $('#entryPoPriceInfo').text('');
            }
        },
        error: function() {
            console.error('Gagal mengambil detail produk');
        }
    });
}

function addEntryToCart() {
    const produkId = parseInt($('#entryPoProductSelect').val(), 10);
    const produkName = $('#entryPoSearchInput').val().trim();
    const qty = parseNumber($('#entryPoQty').val(), 0);
    const $unitOpt = $('#entryPoUnit option:selected');
    const unitName = $unitOpt.val() || 'pcs';
    const unitId = $unitOpt.data('satuan-id') || null;
    const produkSatuanId = $unitOpt.data('produk-satuan-id') || null;
    const konversi = parseNumber($unitOpt.data('konversi'), 1);
    const price = parseNumber($('#entryPoPrice').val(), 0);

    if (!produkId || !produkName) {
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
    $('#entryPoSearchInput').val('').focus();
    $('#entryPoProductSelect').val('');
    $('#entryPoQty').val('');
    $('#entryPoPrice').val('');
    $('#entryPoPriceInfo').text('');
}

function renderPoCart() {
    const $tbody = $('#poCartBody');
    $tbody.empty();

    if (poCart.length === 0) {
        $tbody.html('<tr id="emptyPoCartRow"><td colspan="7" class="text-center text-muted py-3">Belum ada produk yang ditambahkan ke PO</td></tr>');
        $('#poCartCount').text('0 item');
        $('#total_harga').val('0');
        $('#poTotalSummary').text('Rp 0');
        return;
    }

    $('#poCartCount').text(poCart.length + ' item');

    poCart.forEach(function(item, index) {
        const modalKgText = item.modal_per_kg ? `Rp ${formatCurrency(item.modal_per_kg)} / kg` : '-';
        const tr = `
            <tr data-index="${index}">
                <td>
                    <div class="fw-bold text-dark">${item.nama_produk}</div>
                </td>
                <td class="text-center">
                    <input type="number" class="form-control form-control-sm text-center cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01" style="width: 85px; margin: 0 auto;">
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-dark border">${item.satuan}</span>
                </td>
                <td class="text-center text-muted small">
                    ${modalKgText}
                </td>
                <td class="text-end">
                    <input type="number" class="form-control form-control-sm text-end cart-price-input" data-index="${index}" value="${item.harga_satuan}" min="0" step="100" style="width: 110px; display: inline-block;">
                </td>
                <td class="text-end fw-bold text-primary">
                    Rp ${formatCurrency(item.subtotal)}
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-cart-item-btn" data-index="${index}" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $tbody.append(tr);
    });

    // Attach row events
    $('.cart-qty-input').on('change keyup', function() {
        const idx = parseInt($(this).data('index'), 10);
        const newQty = parseNumber($(this).val(), 0);
        if (newQty > 0 && poCart[idx]) {
            poCart[idx].jumlah = newQty;
            poCart[idx].jumlah_konversi = newQty * (poCart[idx].konversi_satuan || 1);
            poCart[idx].subtotal = newQty * poCart[idx].harga_satuan;
            renderPoCart();
        }
    });

    $('.cart-price-input').on('change keyup', function() {
        const idx = parseInt($(this).data('index'), 10);
        const newPrice = parseNumber($(this).val(), 0);
        if (newPrice >= 0 && poCart[idx]) {
            poCart[idx].harga_satuan = newPrice;
            poCart[idx].subtotal = poCart[idx].jumlah * newPrice;
            renderPoCart();
        }
    });

    $('.remove-cart-item-btn').on('click', function() {
        const idx = parseInt($(this).data('index'), 10);
        poCart.splice(idx, 1);
        renderPoCart();
    });

    calculatePoTotal();
}

function calculatePoTotal() {
    let subtotal = 0;
    poCart.forEach(function(item) {
        subtotal += item.subtotal;
    });

    $('#total_harga').val(formatCurrency(subtotal));
    $('#poTotalSummary').text('Rp ' + formatCurrency(subtotal));
}

function buildPoItemsFromForm() {
    return poCart.map(function(item) {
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
