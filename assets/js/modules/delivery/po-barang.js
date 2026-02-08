/**
 * Module untuk PO BARANG
 * Handling form, cart, dan perhitungan otomatis
 */

let poItems = [];
let itemCounter = 0;

$(document).ready(function() {
    console.log('PO Barang JS loaded');
    
    // Event untuk tambah barang
    $('#add-item-btn').on('click', function(e) {
        e.preventDefault();
        console.log('Add item clicked');
        addPoItem();
    });

    // Event untuk submit form
    $('#po-form').on('submit', function(e) {
        e.preventDefault();
        console.log('Form submit');
        submitPoForm();
    });

    // Event untuk delete button di list
    $(document).on('click', '.delete-po-btn', function(e) {
        e.preventDefault();
        const poId = $(this).data('id');
        if (confirm('Apakah Anda yakin ingin menghapus PO ini?')) {
            window.location.href = 'process_po_barang.php?action=delete&id=' + poId;
        }
    });
    
    // Auto add 1 item untuk memudahkan testing
    addPoItem();
});

function addPoItem() {
    itemCounter++;
    const itemId = 'po-item-' + itemCounter;
    
    const html = `
        <div class="po-item-row" data-item-id="${itemId}">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Produk</label>
                    <select class="form-select produk-select" data-item="${itemId}">
                        <option value="">-- Pilih Produk --</option>
                        <!-- Options akan diambil via AJAX -->
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Jumlah</label>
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
                    <label class="form-label">Harga Satuan</label>
                    <input type="number" class="form-control harga-satuan-input" data-item="${itemId}" step="0.01" min="0" placeholder="0">
                </div>
                <div class="col-md-1">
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
    
    $('#po-items-container').append(html);
    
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
                        $item.find('.harga-satuan-input').val(data.harga_modal);
                    }
                },
                error: function() {
                    console.error('Error loading produk details');
                }
            });
        }
    });
    
    // Ketika jumlah atau harga berubah
    $item.find('.jumlah-input, .harga-satuan-input').on('change keyup', function() {
        const jumlah = parseFloat($item.find('.jumlah-input').val()) || 0;
        const hargaSatuan = parseFloat($item.find('.harga-satuan-input').val()) || 0;
        const subtotal = jumlah * hargaSatuan;
        
        $item.find('.subtotal-input').val(formatCurrency(subtotal));
        calculateTotalHarga();
    });
    
    // Event untuk hapus item
    $item.find('.remove-item-btn').click(function() {
        $item.remove();
        calculateTotalHarga();
    });
}

function loadProdukOptions(selectElement) {
    console.log('Loading produk options...');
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
                        text: produk.nama + ' (' + produk.kode + ')'
                    })
                );
            });
            console.log('Loaded ' + data.length + ' products');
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

function calculateTotalHarga() {
    let total = 0;
    
    $('#po-items-container').find('.po-item-row').each(function() {
        const subtotalText = $(this).find('.subtotal-input').val();
        const subtotal = parseFloat(subtotalText.replace(/\./g, '').replace(',', '.')) || 0;
        total += subtotal;
    });
    
    $('#total_harga').val(formatCurrency(total));
}

function submitPoForm() {
    // Validasi minimal ada 1 item
    if ($('#po-items-container').find('.po-item-row').length === 0) {
        alert('Tambahkan minimal 1 produk ke dalam PO!');
        return;
    }
    
    // Kumpulkan data items
    const items = [];
    $('#po-items-container').find('.po-item-row').each(function() {
        const produkId = $(this).find('.produk-select').val();
        const jumlah = parseFloat($(this).find('.jumlah-input').val()) || 0;
        const satuan = $(this).find('.satuan-input').val();
        const hargaSatuan = parseFloat($(this).find('.harga-satuan-input').val()) || 0;
        
        if (produkId && jumlah > 0 && hargaSatuan > 0) {
            items.push({
                produk_id: produkId,
                jumlah: jumlah,
                satuan: satuan,
                harga_satuan: hargaSatuan,
                subtotal: jumlah * hargaSatuan
            });
        }
    });
    
    if (items.length === 0) {
        alert('Lengkapi data produk (produk, jumlah, dan harga satuan wajib diisi)!');
        return;
    }
    
    // Tambah hidden input untuk items
    $('#po-form').append(
        $('<input>', {
            type: 'hidden',
            name: 'items_json',
            value: JSON.stringify(items)
        })
    );
    
    // Submit form
    document.getElementById('po-form').submit();
}

function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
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
