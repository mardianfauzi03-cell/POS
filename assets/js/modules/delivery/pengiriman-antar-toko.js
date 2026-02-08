/**
 * Module untuk PENGIRIMAN ANTAR TOKO
 * Handling form, cart dengan pengurangan stok otomatis
 */

let deliveryItems = [];
let itemCounter = 0;

$(document).ready(function() {
    console.log('Pengiriman Antar Toko JS loaded');
    
    // Event untuk tambah barang
    $('#add-item-btn').on('click', function(e) {
        e.preventDefault();
        console.log('Add delivery item clicked');
        addDeliveryItem();
    });

    // Event untuk submit form
    $('#pengiriman-form').on('submit', function(e) {
        e.preventDefault();
        console.log('Form submit');
        submitDeliveryForm();
    });

    // Event untuk delete button di list
    $(document).on('click', '.delete-pengiriman-btn', function(e) {
        e.preventDefault();
        const pengirimanId = $(this).data('id');
        if (confirm('Apakah Anda yakin ingin menghapus pengiriman ini?')) {
            window.location.href = 'process_pengiriman_antar_toko.php?action=delete&id=' + pengirimanId;
        }
    });

    // Validasi toko asal dan toko tujuan harus berbeda
    $('#toko_asal, #toko_tujuan').change(function() {
        const tokoAsal = $('#toko_asal').val();
        const tokoTujuan = $('#toko_tujuan').val();
        
        if (tokoAsal && tokoTujuan && tokoAsal === tokoTujuan) {
            alert('Toko asal dan toko tujuan harus berbeda!');
            $(this).val('');
        }
    });
    
    // Auto add 1 item untuk memudahkan testing
    addDeliveryItem();
});

function addDeliveryItem() {
    itemCounter++;
    const itemId = 'delivery-item-' + itemCounter;
    
    const html = `
        <div class="item-row" data-item-id="${itemId}">
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label">Produk (Stok akan dikurangi)</label>
                    <select class="form-select produk-select" data-item="${itemId}">
                        <option value="">-- Pilih Produk --</option>
                        <!-- Options akan diambil via AJAX -->
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label">Stok Tersedia</label>
                    <input type="text" class="form-control stok-tersedia-input" data-item="${itemId}" readonly style="background: #f0f0f0; font-size: 0.9rem;">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Jumlah Kirim</label>
                    <input type="number" class="form-control jumlah-input" data-item="${itemId}" step="0.01" min="0" placeholder="0">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Satuan</label>
                    <input type="text" class="form-control satuan-input" data-item="${itemId}" readonly style="font-size: 0.9rem;">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Harga Modal/kg</label>
                    <input type="text" class="form-control harga-modal-input" data-item="${itemId}" readonly style="background: #f0f0f0; font-size: 0.9rem;">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Harga/Unit</label>
                    <input type="number" class="form-control harga-unit-input" data-item="${itemId}" step="0.01" min="0" placeholder="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Subtotal</label>
                    <input type="text" class="form-control subtotal-input" data-item="${itemId}" readonly style="font-size: 0.9rem;">
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <button type="button" class="btn btn-sm btn-danger remove-item-btn" data-item="${itemId}">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
        </div>
    `;
    
    $('#items-container').append(html);
    
    // Load produk options via AJAX
    loadProdukOptions($('[data-item="' + itemId + '"].produk-select'));
    
    // Event listeners untuk item baru
    attachItemEventListeners(itemId);
}

function attachItemEventListeners(itemId) {
    const $item = $('[data-item-id="' + itemId + '"]');
    
    // Ketika produk dipilih
    $item.find('.produk-select').change(function() {
        const produkId = $(this).val();
        if (produkId) {
            // Get produk details via AJAX
            $.ajax({
                url: 'api/get_produk_detail.php',
                type: 'GET',
                data: { id: produkId },
                dataType: 'json',
                success: function(data) {
                    $item.find('.satuan-input').val(data.satuan || '');
                    $item.find('.stok-tersedia-input').val(formatNumber(data.stok) + ' ' + data.satuan);
                    
                    // Ekstrak kg dari nama produk (contoh: "ramos 5kg" -> 5)
                    const kg = extractKgFromName(data.nama);
                    const hargaModalInput = $item.find('.harga-modal-input');
                    
                    if (kg && kg > 0 && data.harga_modal > 0) {
                        // Hitung harga modal per 1kg
                        const hargaPerKg = data.harga_modal / kg;
                        hargaModalInput.val('Rp ' + formatCurrency(hargaPerKg) + ' / kg');
                    } else {
                        // Tidak ada info kg di nama produk
                        hargaModalInput.val('-');
                    }
                    
                    if (typeof data.harga_modal !== 'undefined') {
                        $item.find('.harga-unit-input').val(data.harga_modal);
                    }
                    
                    // Validasi jumlah tidak boleh melebihi stok
                    $item.find('.jumlah-input').attr('max', data.stok);
                },
                error: function() {
                    console.error('Error loading produk details');
                }
            });
        }
    });
    
    // Validasi jumlah tidak boleh melebihi stok
    $item.find('.jumlah-input').on('change', function() {
        const jumlah = parseFloat($(this).val()) || 0;
        const max = parseFloat($(this).attr('max')) || 0;
        
        if (jumlah > max) {
            alert('Jumlah pengiriman tidak boleh melebihi stok tersedia (' + max + ')!');
            $(this).val(max);
        }
        
        calculateTotalJumlah();
    });
    
    // Event untuk hapus item
    $item.find('.remove-item-btn').click(function() {
        $item.remove();
        calculateTotalJumlah();
    });
}

function loadProdukOptions(selectElement) {
    console.log('Loading produk options for delivery...');
    $.ajax({
        url: 'api/get_produk_list.php',
        type: 'GET',
        dataType: 'json',
        success: function(data) {
            console.log('Produk data received:', data);
            selectElement.find('option:not(:first)').remove();
            
            if (!data || data.length === 0) {
                console.warn('No products found');
                selectElement.append(
                    $('<option>', {
                        value: '',
                        text: '-- Tidak ada produk --',
                        disabled: true
                    })
                );
                return;
            }
            
            data.forEach(function(produk) {
                selectElement.append(
                    $('<option>', {
                        value: produk.id,
                        text: produk.nama + ' (' + produk.kode + ') - Stok: ' + formatNumber(produk.stok),
                        'data-stok': produk.stok
                    })
                );
            });
            console.log('Loaded ' + data.length + ' products for delivery');
        },
        error: function(xhr, status, error) {
            console.error('Error loading produk list:', status, error);
            console.error('Response:', xhr.responseText);
            selectElement.append(
                $('<option>', {
                    value: '',
                    text: '-- Error loading products --',
                    disabled: true
                })
            );
        }
    });
}

function calculateTotalJumlah() {
    let total = 0;
    
    $('#items-container').find('.item-row').each(function() {
        const jumlah = parseFloat($(this).find('.jumlah-input').val()) || 0;
        total += jumlah;
    });
    
    $('#total_jumlah').val(formatNumber(total));
}

function submitDeliveryForm() {
    // Validasi form dasar
    if (!$('#toko_asal').val() || !$('#toko_tujuan').val()) {
        alert('Toko asal dan toko tujuan wajib dipilih!');
        return;
    }
    
    if ($('#toko_asal').val() === $('#toko_tujuan').val()) {
        alert('Toko asal dan toko tujuan harus berbeda!');
        return;
    }
    
    // Validasi minimal ada 1 item
    if ($('#items-container').find('.item-row').length === 0) {
        alert('Tambahkan minimal 1 produk ke dalam pengiriman!');
        return;
    }
    
    // Kumpulkan data items
    const items = [];
    $('#items-container').find('.item-row').each(function() {
        const produkId = $(this).find('.produk-select').val();
        const jumlah = parseFloat($(this).find('.jumlah-input').val()) || 0;
        const satuan = $(this).find('.satuan-input').val();
        const hargaPerUnit = parseFloat($(this).find('.harga-unit-input').val()) || 0;
        
        if (produkId && jumlah > 0) {
            items.push({
                produk_id: produkId,
                jumlah: jumlah,
                satuan: satuan,
                harga_per_unit: hargaPerUnit,
                subtotal: jumlah * hargaPerUnit
            });
        }
    });
    
    if (items.length === 0) {
        alert('Lengkapi data produk (produk dan jumlah wajib diisi)!');
        return;
    }
    
    // Warning konfirmasi
    const confirmed = confirm(
        '⚠️ PERHATIAN!\n\n' +
        'Stok produk akan dikurangi sebagai berikut:\n' +
        items.map((item, i) => (i + 1) + '. ' + item.jumlah + ' ' + item.satuan).join('\n') +
        '\n\nApakah Anda yakin?'
    );
    
    if (!confirmed) {
        return;
    }
    
    // Tambah hidden input untuk items
    $('#pengiriman-form').append(
        $('<input>', {
            type: 'hidden',
            name: 'items_json',
            value: JSON.stringify(items)
        })
    );
    
    // Submit form
    document.getElementById('pengiriman-form').submit();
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

/**
 * Extract kg from product name
 * Example: "ramos 5kg" -> 5, "Beras Premium 10kg" -> 10
 */
function extractKgFromName(productName) {
    const match = productName.match(/(\d+(?:\.\d+)?)\s*kg/i);
    return match ? parseFloat(match[1]) : null;
}
