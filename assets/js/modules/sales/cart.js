/**
 * Sales Module - Specific JavaScript Functions
 */

// Pastikan variabel cart sudah ada dari halaman utama, jika belum inisialisasi kosong
if (typeof window.cart === 'undefined') {
    window.cart = [];
}

/**
 * Calculate cart total
 */
window.calculateTotal = function calculateTotal() {
    if (!window.cart || !Array.isArray(window.cart)) {
        console.warn('cart is not available or not an array');
        return 0;
    }
    
    console.log('=== CALCULATE TOTAL START ===');
    console.log('Cart length:', window.cart.length);
    console.log('Full cart:', JSON.stringify(window.cart, null, 2));
    
    const total = window.cart.reduce((sum, item) => {
        console.log('Processing item:', item.nama);
        console.log('  Raw harga:', item.harga, 'Type:', typeof item.harga);
        console.log('  Raw qty:', item.qty, 'Type:', typeof item.qty);
        
        // Handle harga - could be number or string
        let price = 0;
        if (typeof item.harga === 'number') {
            price = item.harga;
        } else if (typeof item.harga === 'string') {
            price = parseInt(item.harga.replace(/\D/g, '')) || 0;
        }
        
        const qty = parseInt(item.qty) || 0;
        const itemTotal = price * qty;
        
        console.log('  Parsed price:', price);
        console.log('  Parsed qty:', qty);
        console.log('  Item subtotal:', itemTotal);
        console.log('  Running total:', sum + itemTotal);
        
        return sum + itemTotal;
    }, 0);
    
    console.log('=== FINAL TOTAL:', total, '===');
    return total;
}

/**
 * Format number as Rupiah
 */
window.parseRupiahNumber = function parseRupiahNumber(value) {
    if (value === null || value === undefined) {
        return 0;
    }
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : 0;
    }
    if (typeof value === 'string') {
        const cleaned = value.replace(/[^0-9.-]/g, '');
        const parsed = Number(cleaned);
        return Number.isFinite(parsed) ? parsed : 0;
    }
    return 0;
};

window.formatRupiah = function formatRupiah(num) {
    const value = window.parseRupiahNumber(num);
    return 'Rp ' + parseInt(value, 10).toLocaleString('id-ID');
};

window.getRoundedTotal = function getRoundedTotal() {
    const total = window.calculateTotal();
    const pembagi = window.parseRupiahNumber ? window.parseRupiahNumber(window.PEMBULATAN_PEMBAGI) : (parseInt(window.PEMBULATAN_PEMBAGI) || 0);
    const rounded = pembagi > 0
        ? Math.ceil(total / pembagi) * pembagi
        : total;
    return { total, rounded };
};

/**
 * Add product to cart
 */
window.addProductToCart = function addProductToCart(product) {
    // Defensive programming: ensure cart is always an array
    if (!Array.isArray(window.cart)) {
        console.error('window.cart is not an array! Type:', typeof window.cart);
        console.error('Reinitializing cart as empty array');
        window.cart = [];
    }
    
    if (!product) {
        alert('Produk tidak valid');
        return;
    }
    
    console.log('Adding product to cart:', product.nama);
    console.log('Product object:', product);
    
    const productId = product.id;
    const selectedSatuan = (window.selectedSatuan && (window.selectedSatuan.nama_satuan || window.selectedSatuan.harga !== undefined))
        ? window.selectedSatuan
        : null;
    const selectedSatuanName = selectedSatuan ? (selectedSatuan.nama_satuan || '') : '';
    const existingItem = window.cart.find(item => item.id === productId && (item.satuan || '') === selectedSatuanName);
    
    if (existingItem) {
        existingItem.qty++;
        console.log('Updated qty for existing item:', existingItem.nama, '- qty:', existingItem.qty);
    } else {
        // Parse harga properly - remove any non-digit characters if string
        let hargaValue = 0;
        if (selectedSatuan && selectedSatuan.harga !== undefined) {
            hargaValue = window.parseRupiahNumber ? window.parseRupiahNumber(selectedSatuan.harga) : (parseInt(String(selectedSatuan.harga).replace(/\D/g, '')) || 0);
        } else {
            hargaValue = product.harga_jual || product.price || 0;
            if (typeof hargaValue === 'string') {
                hargaValue = parseInt(hargaValue.replace(/\D/g, '')) || 0;
            } else {
                hargaValue = parseInt(hargaValue) || 0;
            }
        }
        
        const newItem = {
            id: product.id,
            kode: product.kode || product.code || '',
            nama: product.nama || product.name || '',
            harga: hargaValue,
            qty: 1,
            stok: parseInt(product.stok || product.stock || 0) || 0,
            satuan: selectedSatuanName,
            satuan_id: selectedSatuan && selectedSatuan.satuan_id ? selectedSatuan.satuan_id : null,
            ps_id: selectedSatuan && selectedSatuan.ps_id ? selectedSatuan.ps_id : null,
            konversi: selectedSatuan && selectedSatuan.konversi ? selectedSatuan.konversi : 1,
            diskon: 0
        };
        window.cart.push(newItem);
        console.log('Added new item to cart:', newItem.nama, '| Price:', newItem.harga, '(type:', typeof newItem.harga, ') | Stock:', newItem.stok);
    }
    
    console.log('Cart now has', window.cart.length, 'items, total:', calculateTotal());
    
    renderCart();
    saveCartToStorage();

    if (selectedSatuan) {
        window.selectedSatuan = null;
        const satuanSelect = document.getElementById('satuan_select');
        if (satuanSelect) {
            satuanSelect.value = '';
        }
    }
}

window.convertCartItemSatuan = function convertCartItemSatuan(index, newSatuan) {
    const item = window.cart[index];
    if (!item || !newSatuan) return false;
    const oldQty = parseFloat(item.qty) || 1;
    const oldKonv = parseFloat(item.konversi || 1) || 1;
    const newKonv = parseFloat(newSatuan.konversi || 1) || 1;
    const rawQty = (oldQty * oldKonv) / newKonv;
    const roundedQty = Math.round(rawQty);
    if (Math.abs(rawQty - roundedQty) > 1e-6 || roundedQty < 1) {
        alert('Hasil konversi satuan (' + Number(rawQty.toFixed(4)) + ') tidak bulat. Ubah jumlah terlebih dahulu.');
        return false;
    }
    item.qty = roundedQty;
    item.konversi = newKonv;
    item.satuan = newSatuan.nama_satuan || '';
    item.satuan_id = newSatuan.satuan_id || null;
    item.ps_id = newSatuan.ps_id || null;
    item.harga = window.parseRupiahNumber ? window.parseRupiahNumber(newSatuan.satuan_harga || newSatuan.harga || item.harga) : (parseInt(newSatuan.satuan_harga || newSatuan.harga || item.harga, 10) || 0);
    if (typeof renderCart === 'function') renderCart();
    if (typeof saveCartToStorage === 'function') saveCartToStorage();
    return true;
};

/**
 * Remove product from cart
 */
window.removeFromCart = function removeFromCart(index) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Hapus item ini dari keranjang?', { title: 'Konfirmasi Hapus', confirmText: 'Ya, Hapus', tone: 'danger' }).then((confirmed) => {
        if (!confirmed) return;
        window.cart.splice(index, 1);
        renderCart();
        saveCartToStorage();
    });
}

/**
 * Update product quantity
 */
window.updateQty = function updateQty(index, change) {
    const item = window.cart[index];
    if (!item) return;
    
    const newQty = item.qty + change;
    
    if (newQty <= 0) {
        removeFromCart(index);
    } else if (newQty <= item.stok) {
        item.qty = newQty;
        renderCart();
        saveCartToStorage();
    } else {
        alert('Stok tidak cukup!');
    }
}

/**
 * Update quantity from input
 */
window.updateQtyFromInput = function updateQtyFromInput(index) {
    const inputEl = document.getElementById(`qty-${index}`);
    if (!inputEl) return;
    
    const newQty = parseInt(inputEl.value) || 0;
    const item = window.cart[index];
    
    if (newQty <= 0) {
        removeFromCart(index);
    } else if (newQty <= item.stok) {
        item.qty = newQty;
        renderCart();
        saveCartToStorage();
    } else {
        alert('Stok tidak cukup!');
        inputEl.value = item.qty;
    }
}

/**
 * Handle quantity keypress
 */
window.handleQtyKeypress = function handleQtyKeypress(event, index) {
    if (event.key === 'Enter') {
        updateQtyFromInput(index);
    }
}

/**
 * Remove item from cart
 */
window.removeItem = function removeItem(index) {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Hapus item ini?', { title: 'Konfirmasi Hapus', confirmText: 'Ya, Hapus', tone: 'danger' }).then((confirmed) => {
        if (!confirmed) return;
        window.cart.splice(index, 1);
        renderCart();
        saveCartToStorage();
    });
}

/**
 * Render cart table
 */
window.renderCart = function renderCart() {
    const tbody = document.querySelector('table tbody');
    if (!tbody) return;
    
    tbody.innerHTML = '';
    
    if (!window.cart || window.cart.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-5">Keranjang kosong</td></tr>';
    } else {
        let subtotal = 0;
        
        window.cart.forEach((item, index) => {
            const sub = item.harga * item.qty;
            subtotal += sub;
            
            let satuanInfo = '';
            if (item.satuan) {
                satuanInfo = ` <span style="color:#6c757d; font-size:12px;">(${item.satuan})</span>`;
            }
            
            let lowStockBadge = '';
            if (item.stok !== undefined && item.stok <= 5) {
                lowStockBadge = ` <span style="background-color:#ffc107; color:#000; padding: 2px 6px; border-radius: 3px; font-size: 11px; font-weight: bold;">Stok Rendah</span>`;
            }
            
            tbody.innerHTML += `
                <tr>
                    <td>${item.kode}</td>
                    <td>${item.nama}${satuanInfo} ${lowStockBadge}</td>
                    <td>Rp ${item.harga.toLocaleString('id-ID')}</td>
                    <td>
                        <div class="quantity-controls">
                            <button onclick="updateQty(${index}, -1)" style="padding: 2px 6px; font-size: 12px;">-</button>
                            <input type="number" id="qty-${index}" value="${item.qty}" min="1" max="${item.stok || 999}" 
                                style="width: 60px; text-align: center; padding: 4px; border: 1px solid #ddd; border-radius: 4px;"
                                onchange="updateQtyFromInput(${index})"
                                onkeypress="handleQtyKeypress(event, ${index})">
                            <button onclick="updateQty(${index}, 1)" style="padding: 2px 6px; font-size: 12px;" ${item.stok !== undefined && item.qty >= item.stok ? 'disabled' : ''}>+</button>
                        </div>
                    </td>
                    <td>Rp ${item.diskon.toLocaleString('id-ID')}</td>
                    <td>Rp ${sub.toLocaleString('id-ID')}</td>
                    <td><button onclick="removeItem(${index})" class="danger" style="padding: 4px 8px; font-size: 12px;">Hapus</button></td>
                </tr>
            `;
        });
    }
    
    // Update totals
    const totals = typeof window.getRoundedTotal === 'function'
        ? window.getRoundedTotal()
        : { total: calculateTotal(), rounded: calculateTotal() };
    const total = totals.total;
    const roundedTotal = totals.rounded;
    const subtotalEl = document.getElementById('subtotal');
    const totalEl = document.getElementById('total');
    
    if (subtotalEl) {
        subtotalEl.innerHTML = 'Rp ' + total.toLocaleString('id-ID');
    }
    if (totalEl) {
        totalEl.innerHTML = 'Rp ' + roundedTotal.toLocaleString('id-ID');
    }
}

/**
 * Clear cart
 */
window.clearCart = function clearCart() {
    if (!window.cart || window.cart.length === 0) {
        // Jika cart kosong, reset input fields saja
        resetInputFields();
        return;
    }
    
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Kosongkan keranjang dan reset input?', { title: 'Kosongkan Keranjang', confirmText: 'Ya, Kosongkan', tone: 'warning' }).then((confirmed) => {
        if (!confirmed) return;
        window.cart = [];
        renderCart();
        clearCartFromStorage();
        resetInputFields();
    });
}

/**
 * Reset input fields
 */
window.resetInputFields = function resetInputFields() {
    const productSearch = document.getElementById('product_search');
    const satuanSelect = document.getElementById('satuan_select');
    
    console.log('resetInputFields called');
    console.log('productSearch:', productSearch);
    console.log('satuanSelect:', satuanSelect);
    
    if (productSearch) {
        productSearch.value = '';
        productSearch.focus();
        console.log('Product search cleared');
    }
    
    if (satuanSelect) {
        satuanSelect.value = '';
        satuanSelect.style.display = 'none';
        console.log('Satuan select reset');
    }
}

/**
 * Save cart to localStorage
 */
window.saveCartToStorage = function saveCartToStorage() {
    try {
        const date = new Date().toISOString().split('T')[0];
        localStorage.setItem('sales_cart_' + date, JSON.stringify(window.cart));
        console.log('Cart saved to localStorage');
    } catch (e) {
        console.error('Failed to save cart:', e);
    }
}

/**
 * Load cart from localStorage
 */
window.loadCartFromStorage = function loadCartFromStorage() {
    try {
        const date = new Date().toISOString().split('T')[0];
        const saved = localStorage.getItem('sales_cart_' + date);
        if (saved) {
            window.cart = JSON.parse(saved);
            renderCart();
            console.log('Cart loaded from localStorage:', window.cart.length, 'items');
        }
    } catch (e) {
        console.error('Failed to load cart:', e);
    }
}

/**
 * Clear cart from localStorage
 */
window.clearCartFromStorage = function clearCartFromStorage() {
    try {
        const date = new Date().toISOString().split('T')[0];
        localStorage.removeItem('sales_cart_' + date);
        console.log('Cart cleared from localStorage');
    } catch (e) {
        console.error('Failed to clear cart:', e);
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    loadCartFromStorage();
    
    // Initialize cart display after modules loaded
    console.log('Cart.js loaded. Rendering cart with', window.cart.length, 'items');
    if (window.cart.length > 0) {
        renderCart();
    }
});
