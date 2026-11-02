/**
 * Module untuk PENGIRIMAN ANTAR TOKO
 * Layout & UX selaras dengan Form Pembelian Baru
 * Mendukung Auto-suggest produk, keranjang interaktif, pengurangan stok otomatis, dan filter realtime
 */

let deliveryCart = [];
let globalDeliveryProdukList = [];
let isPengirimanSubmitting = false;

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

function fetchDeliveryProdukList() {
    if (globalDeliveryProdukList.length > 0) return Promise.resolve(globalDeliveryProdukList);
    return $.ajax({
        url: 'api/get_produk_list.php',
        type: 'GET',
        dataType: 'json'
    }).then(function(data) {
        globalDeliveryProdukList = Array.isArray(data) ? data : [];
        return globalDeliveryProdukList;
    });
}

$(document).ready(function() {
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

    // Setup autocomplete toko asal dan tujuan
    setupTokoAutocomplete();

    // Setup typeahead search for product entry
    setupProductTypeahead();

    // Event Add to Cart
    $('#entryDeliveryAddBtn').on('click', function(e) {
        e.preventDefault();
        addEntryToCart();
    });

    // Enter key shortcuts
    $('#entryDeliverySearchInput, #entryDeliveryQty, #entryDeliveryPrice').on('keypress', function(e) {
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

    // Reset Form
    $('#reset-pengiriman-btn').on('click', function() {
        deliveryCart = [];
        renderDeliveryCart();
        $('#pengiriman-form')[0].reset();
        $('#tanggal_pengiriman').val(new Date().toISOString().slice(0, 10));
        $('#entryDeliverySearchInput').val('');
        $('#entryDeliveryProductSelect').val('');
        $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
        $('#entryDeliveryStockInfo').text('');
        $('#entryDeliveryPriceInfo').text('');
    });

    // Delete button in list
    $(document).on('click', '.delete-pengiriman-btn', function(e) {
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
    $('#searchPengirimanTable').on('input', function() {
        const q = $(this).val().toLowerCase().trim();
        $('#pengirimanMainTable tbody tr').each(function() {
            const text = $(this).text().toLowerCase();
            if (!q || text.indexOf(q) !== -1) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    $('#btnClearSearchPengiriman').on('click', function() {
        $('#searchPengirimanTable').val('').trigger('input');
    });

    // Validasi toko asal & tujuan beda
    $('#toko_asal, #toko_tujuan').on('input change', function() {
        const tokoAsal = ($('#toko_asal').val() || '').trim();
        const tokoTujuan = ($('#toko_tujuan').val() || '').trim();
        
        if (tokoAsal && tokoTujuan && tokoAsal.toLowerCase() === tokoTujuan.toLowerCase()) {
            alert('Toko asal dan toko tujuan harus berbeda!');
            $(this).val('').focus();
        }
    });
});

function setupTokoAutocomplete() {
    if (typeof tokoList === 'undefined' || !Array.isArray(tokoList)) return;

    $('#toko_asal').autocomplete({
        source: function(request, response) {
            const term = request.term.toLowerCase();
            const matches = tokoList.filter(function(toko) {
                return toko.toLowerCase().indexOf(term) >= 0;
            });
            response(matches.length > 0 ? matches : [request.term]);
        },
        minLength: 0,
        select: function(event, ui) {
            $('#toko_asal').val(ui.item.value);
            return false;
        }
    });

    $('#toko_tujuan').autocomplete({
        source: function(request, response) {
            const term = request.term.toLowerCase();
            const matches = tokoList.filter(function(toko) {
                return toko.toLowerCase().indexOf(term) >= 0;
            });
            response(matches.length > 0 ? matches : [request.term]);
        },
        minLength: 0,
        select: function(event, ui) {
            $('#toko_tujuan').val(ui.item.value);
            return false;
        }
    });

    $('#toko_asal, #toko_tujuan').on('focus', function() {
        if ($(this).data('ui-autocomplete')) {
            $(this).autocomplete('search', $(this).val());
        }
    });
}

function setupProductTypeahead() {
    const $searchInput = $('#entryDeliverySearchInput');
    const $suggestions = $('#entryDeliverySuggestions');
    const $select = $('#entryDeliveryProductSelect');

    function renderSuggestions(query) {
        const q = (query || '').toLowerCase().trim();
        fetchDeliveryProdukList().then(function(products) {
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
                const stokText = typeof p.stok !== 'undefined' ? ` (Stok: ${formatNumber(p.stok)})` : '';
                const modal = p.harga_modal ? ` - Modal: Rp ${formatCurrency(p.harga_modal)}` : '';
                html += `<a href="#" class="list-group-item list-group-item-action py-2 px-3 small delivery-entry-sug-item" data-id="${p.id}" data-name="${p.nama}">
                    <div class="fw-bold text-dark">${kode}${p.nama}</div>
                    <small class="text-muted">${stokText}${modal}</small>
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
                $('#entryDeliveryUnit').empty().append('<option value="">-- Satuan --</option>');
                $('#entryDeliveryPrice').val('');
                $('#entryDeliveryQty').val('');
                renderSuggestions('');
            }
        }
    });

    $suggestions.on('click', '.delivery-entry-sug-item', function(e) {
        e.preventDefault();
        const pId = $(this).data('id');
        const pName = $(this).data('name');
        $searchInput.val(pName);
        $suggestions.hide();
        $select.val(pId);
        loadUnitsForDeliveryProduct(pId);
        $('#entryDeliveryQty').focus();
    });

    $(document).on('click', function(e) {
        if (!$searchInput.is(e.target) && !$suggestions.is(e.target) && $suggestions.has(e.target).length === 0) {
            $suggestions.hide();
        }
    });

    // Satuan change
    $('#entryDeliveryUnit').on('change', function() {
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
        success: function(data) {
            const $unitSelect = $('#entryDeliveryUnit');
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

            const rawStok = parseNumber(data.stok, 0);
            const modalDasar = parseNumber(data.harga_modal, 0);
            $unitSelect.data('raw-stok', rawStok);
            $unitSelect.data('modal-dasar', modalDasar);

            updateUnitStockAndPrice(data.nama);
        },
        error: function() {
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

    const unitName = $opt.val() || 'pcs';
    const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

    $('#entryDeliveryStockInfo').html(`✓ Stok Tersedia: <strong>${formatNumber(stokSatuan)} ${unitName}</strong> (Dasar: ${formatNumber(rawStok)})`);

    const estimasiHarga = modalDasar * konversi;
    $('#entryDeliveryPrice').val(estimasiHarga > 0 ? estimasiHarga : modalDasar);

    const name = productName || $('#entryDeliverySearchInput').val();
    const kg = extractKgFromName(name);
    if (kg && kg > 0 && modalDasar > 0) {
        $('#entryDeliveryPriceInfo').text(`Estimasi Modal: Rp ${formatCurrency(modalDasar / kg)} / kg`);
    } else {
        $('#entryDeliveryPriceInfo').text('');
    }
}

function addEntryToCart() {
    const produkId = parseInt($('#entryDeliveryProductSelect').val(), 10);
    const produkName = $('#entryDeliverySearchInput').val().trim();
    const qty = parseNumber($('#entryDeliveryQty').val(), 0);
    const $unitOpt = $('#entryDeliveryUnit option:selected');
    const unitName = $unitOpt.val() || 'pcs';
    const unitId = $unitOpt.data('satuan-id') || null;
    const produkSatuanId = $unitOpt.data('produk-satuan-id') || null;
    const konversi = parseNumber($unitOpt.data('konversi'), 1);
    const price = parseNumber($('#entryDeliveryPrice').val(), 0);
    const rawStok = parseNumber($('#entryDeliveryUnit').data('raw-stok'), 0);
    const stokSatuan = konversi > 0 ? (rawStok / konversi) : rawStok;

    if (!produkId || !produkName) {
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
    const kg = extractKgFromName(produkName);
    const modalPerKg = (kg && kg > 0 && price > 0) ? (price / kg) : null;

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

    renderDeliveryCart();

    // Reset entry inputs
    $('#entryDeliverySearchInput').val('').focus();
    $('#entryDeliveryProductSelect').val('');
    $('#entryDeliveryQty').val('');
    $('#entryDeliveryPrice').val('');
    $('#entryDeliveryStockInfo').text('');
    $('#entryDeliveryPriceInfo').text('');
}

function renderDeliveryCart() {
    const $tbody = $('#deliveryCartBody');
    $tbody.empty();

    if (deliveryCart.length === 0) {
        $tbody.html('<tr id="emptyDeliveryCartRow"><td colspan="8" class="text-center text-muted py-3">Belum ada barang yang dimasukkan ke pengiriman</td></tr>');
        $('#deliveryCartCount').text('0 item');
        $('#total_jumlah').val('0');
        $('#totalQtySummary').text('0');
        $('#totalCostSummary').text('Rp 0');
        return;
    }

    $('#deliveryCartCount').text(deliveryCart.length + ' item');

    deliveryCart.forEach(function(item, index) {
        const modalKgText = item.modal_per_kg ? `Rp ${formatCurrency(item.modal_per_kg)} / kg` : '-';
        const tr = `
            <tr data-index="${index}">
                <td>
                    <div class="fw-bold text-dark">${item.nama_produk}</div>
                </td>
                <td class="text-center">
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">${formatNumber(item.stok_satuan)} ${item.satuan}</span>
                </td>
                <td class="text-center">
                    <input type="number" class="form-control form-control-sm text-center delivery-cart-qty-input" data-index="${index}" value="${item.jumlah}" min="0.01" step="0.01" style="width: 85px; margin: 0 auto;">
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-dark border">${item.satuan}</span>
                </td>
                <td class="text-center text-muted small">
                    ${modalKgText}
                </td>
                <td class="text-end">
                    <input type="number" class="form-control form-control-sm text-end delivery-cart-price-input" data-index="${index}" value="${item.harga_per_unit}" min="0" step="100" style="width: 105px; display: inline-block;">
                </td>
                <td class="text-end fw-bold text-success">
                    Rp ${formatCurrency(item.subtotal)}
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-delivery-cart-btn" data-index="${index}" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        $tbody.append(tr);
    });

    // Attach row events
    $('.delivery-cart-qty-input').on('change keyup', function() {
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

    $('.delivery-cart-price-input').on('change keyup', function() {
        const idx = parseInt($(this).data('index'), 10);
        const newPrice = parseNumber($(this).val(), 0);
        if (newPrice >= 0 && deliveryCart[idx]) {
            deliveryCart[idx].harga_per_unit = newPrice;
            deliveryCart[idx].subtotal = deliveryCart[idx].jumlah * newPrice;
            renderDeliveryCart();
        }
    });

    $('.remove-delivery-cart-btn').on('click', function() {
        const idx = parseInt($(this).data('index'), 10);
        deliveryCart.splice(idx, 1);
        renderDeliveryCart();
    });

    calculateDeliveryTotal();
}

function calculateDeliveryTotal() {
    let totalQty = 0;
    let totalCost = 0;

    deliveryCart.forEach(function(item) {
        totalQty += item.jumlah;
        totalCost += item.subtotal;
    });

    $('#total_jumlah').val(formatNumber(totalQty));
    $('#totalQtySummary').text(formatNumber(totalQty));
    $('#totalCostSummary').text('Rp ' + formatCurrency(totalCost));
}

function buildPengirimanItemsFromForm() {
    return deliveryCart.map(function(item) {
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