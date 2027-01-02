/**
 * Sales Autocomplete Module
 * Menangani autocomplete untuk product search
 */

let dataBarang = [];
let lastSelectedItem = null;
let selectedProduct = null;
let suppressEnter = false;

/**
 * Load products from server
 */
function loadProducts() {
    console.log('=== LOADING PRODUCTS ===');
    $.ajax({
        url: 'get_products.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            console.log('✓ Products loaded:', data.length, 'items');
            if (data && data.length > 0) {
                console.log('First product:', data[0]);
                console.log('Product fields:', Object.keys(data[0]));
            }
            window.dataBarang = Array.isArray(data) ? data : [];
            dataBarang = window.dataBarang;
            initAutocomplete();
        },
        error: function(xhr, status, error) {
            console.error('✗ Failed to load products:', error);
            console.error('Status:', status);
            console.error('Response:', xhr.responseText);
            alert('Gagal memuat data produk. Silakan refresh halaman.');
        }
    });
}

/**
 * Initialize autocomplete on product search field
 */
function initAutocomplete() {
    console.log('=== INITIALIZING AUTOCOMPLETE ===');
    const searchInput = document.getElementById('product_search');
    
    if (!searchInput) {
        console.error('❌ Product search input not found');
        return;
    }
    
    console.log('✓ Search input found');
    console.log('Data items:', dataBarang.length);
    
    // Destroy existing autocomplete if any
    if ($(searchInput).data('ui-autocomplete')) {
        $(searchInput).autocomplete('destroy');
        console.log('Destroyed existing autocomplete');
    }
    
    // Initialize new autocomplete
    $(searchInput).autocomplete({
        minLength: 1,
        delay: 200,
        appendTo: 'body',
        source: function(request, response) {
            const term = String(request.term || '').toLowerCase().trim();
            console.log('🔍 Searching for:', term, 'in', dataBarang.length, 'items');
            
            if (!term) {
                response([]);
                return;
            }
            
            const results = [];
            
            for (let i = 0; i < dataBarang.length; i++) {
                const item = dataBarang[i];
                const nama = String(item.nama || '').toLowerCase();
                const kode = String(item.kode || '').toLowerCase();
                const kodeBar = String(item.kode_bar || '').toLowerCase();
                const satuanList = Array.isArray(item.satuan_list) ? item.satuan_list : [];
                const matchedSatuan = satuanList.find(s => String(s.barcode || '').toLowerCase().includes(term));

                if (nama.includes(term) || kode.includes(term) || kodeBar.includes(term) || matchedSatuan) {
                    const hargaJual = parseInt(matchedSatuan ? (matchedSatuan.satuan_harga || item.harga_jual || 0) : (item.harga_jual || 0));
                    const stok = parseInt(item.stok || 0);
                    const unitHint = matchedSatuan ? ` [${matchedSatuan.nama_satuan}]` : '';

                    results.push({
                        label: `${item.nama}${unitHint} (${item.kode}) - Rp ${hargaJual.toLocaleString('id-ID')} | Stok: ${stok}`,
                        value: item.nama,
                        kode: item.kode,
                        code: item.kode,
                        nama: item.nama,
                        name: item.nama,
                        price: hargaJual,
                        harga_jual: hargaJual,
                        stock: stok,
                        stok: stok,
                        id: item.id,
                        satuan_list: satuanList,
                        smallest_satuan: item.smallest_satuan || null,
                        matched_satuan: matchedSatuan || null
                    });

                    if (results.length >= 15) break;
                }
            }
            
            console.log(`Found ${results.length} results for "${term}"`);
            if (results.length > 0) {
                console.log('First result:', results[0]);
            }
            response(results);
        },
        select: function(event, ui) {
            console.log('✓ Selected:', ui.item.name);
            event.preventDefault();
            
            lastSelectedItem = ui.item;
            selectedProduct = ui.item;
            
            $(searchInput).val(ui.item.label);
            
            // Setup satuan select if available
            if (typeof setupSatuanSelect === 'function') {
                setupSatuanSelect(ui.item);
            }
            
            suppressEnter = true;
            setTimeout(() => {
                suppressEnter = false;
            }, 100);
            
            return false;
        },
        focus: function(event, ui) {
            event.preventDefault();
            lastSelectedItem = ui.item;
            $(searchInput).val(ui.item.label);
            return false;
        },
        open: function() {
            $(this).autocomplete('widget').css({
                'z-index': 9999,
                'max-height': '300px',
                'overflow-y': 'auto'
            });
            console.log('Dropdown opened');
        },
        close: function() {
            console.log('Dropdown closed');
        }
    });
    
    console.log('✓ Autocomplete initialized successfully');
}

/**
 * Add product to cart - exported to global scope
 */
window.tambahBarang = function tambahBarang() {
    const inputEl = document.getElementById('product_search');
    if (!inputEl) {
        console.error('Product search input not found');
        return;
    }
    
    let inputVal = (inputEl.value || '').trim();
    let barang = null;
    let matchedSatuan = null;

    if (lastSelectedItem && lastSelectedItem.id) {
        barang = dataBarang.find(b => b.id === lastSelectedItem.id);
        matchedSatuan = lastSelectedItem.matched_satuan || null;
    } else if (inputVal) {
        const lowerVal = inputVal.toLowerCase();
        for (let i = 0; i < dataBarang.length; i++) {
            const b = dataBarang[i];
            const sList = Array.isArray(b.satuan_list) ? b.satuan_list : [];
            const sMatch = sList.find(s => String(s.barcode || '').trim().toLowerCase() === lowerVal);
            if (sMatch) {
                barang = b;
                matchedSatuan = sMatch;
                break;
            }
        }
        if (!barang) {
            barang = dataBarang.find(b =>
                b.kode === inputVal ||
                (b.kode || '').toLowerCase() === lowerVal ||
                (b.kode_bar || '').toLowerCase() === lowerVal ||
                (b.nama || '').toLowerCase().includes(lowerVal)
            );
        }
    }

    if (!barang) {
        alert('Produk tidak ditemukan. Silakan pilih dari daftar!');
        inputEl.focus();
        return;
    }

    if (matchedSatuan && window.POS_SALES_SCAN_MODE === 'auto_add') {
        window.selectedSatuan = {
            ps_id: matchedSatuan.ps_id || null,
            satuan_id: matchedSatuan.satuan_id || null,
            nama_satuan: matchedSatuan.nama_satuan || '',
            konversi: parseFloat(matchedSatuan.konversi || 1) || 1,
            harga: parseInt(matchedSatuan.satuan_harga || barang.harga_jual || 0)
        };
    }

    console.log('Adding to cart:', barang.nama);

    if (typeof window.addProductToCart === 'function') {
        window.addProductToCart(barang);
    } else {
        console.error('addProductToCart function not found');
    }

    lastSelectedItem = null;
    inputEl.value = '';
    inputEl.focus();
};

/**
 * Setup on document ready
 */
$(document).ready(function() {
    console.log('=== SALES PAGE LOADED ===');
    console.log('jQuery version:', $.fn.jquery);
    console.log('jQuery UI available:', typeof $.ui !== 'undefined');
    
    // Load products and setup autocomplete
    loadProducts();
    
    // Setup keyboard handler
    setTimeout(function() {
        const searchInput = document.getElementById('product_search');
        if (searchInput) {
            searchInput.addEventListener('keypress', function(event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    if (suppressEnter) return;
                    window.tambahBarang();
                }
            });
            searchInput.addEventListener('keydown', function(event) {
                if (event.key === 'Backspace' || event.key === 'Delete') {
                    event.preventDefault();
                    this.value = '';
                    lastSelectedItem = null;
                    selectedProduct = null;

                    const satuanSelect = document.getElementById('satuan_select');
                    if (satuanSelect) {
                        satuanSelect.value = '';
                    }
                    if (window.selectedSatuan) {
                        window.selectedSatuan = null;
                    }
                }
            });
            console.log('✓ Keyboard handler attached');
        }
    }, 500);
});
