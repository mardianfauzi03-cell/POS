/**
 * Purchases Module - Simplified & Clean JavaScript
 * Handles all purchases management functionality
 */

// Global cart array - ONLY contains: id, name, price, sell_price, qty
let cart = [];
let isSubmitting = false;

const PURCHASE_CART_STORAGE_KEY = 'purchase_cart_' + new Date().toISOString().split('T')[0]; // Unique key per day

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('Page loaded, initializing purchases module');
    loadCartFromStorage(); // Load cart dari localStorage
    initializePurchaseForm();
    setupEventListeners();
});

/**
 * Load cart from localStorage
 */
function loadCartFromStorage() {
    try {
        const savedCart = localStorage.getItem(PURCHASE_CART_STORAGE_KEY);
        if (savedCart) {
            cart = JSON.parse(savedCart);
            console.log('Purchase cart restored from localStorage:', cart);
            updateCartDisplay();
        }
    } catch (e) {
        console.error('Failed to load purchase cart:', e);
        cart = [];
    }
}

/**
 * Save cart to localStorage
 */
function saveCartToStorage() {
    try {
        localStorage.setItem(PURCHASE_CART_STORAGE_KEY, JSON.stringify(cart));
        console.log('Purchase cart saved to localStorage');
    } catch (e) {
        console.error('Failed to save purchase cart:', e);
    }
}

/**
 * Clear cart from localStorage
 */
function clearCartFromStorage() {
    try {
        localStorage.removeItem(PURCHASE_CART_STORAGE_KEY);
        console.log('Purchase cart cleared from localStorage');
    } catch (e) {
        console.error('Failed to clear purchase cart:', e);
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

    checkbox.checked = false;
    noSjInput.readOnly = false;

    checkbox.addEventListener('change', function() {
        if (this.checked) {
            noSjInput.readOnly = true;
            fetch('../../modules/purchases/generate_no_sj.php')
                .then(resp => resp.json())
                .then(data => {
                    if (data.success && data.no_sj) {
                        noSjInput.value = data.no_sj;
                    } else {
                        alert('Gagal membuat No SJ otomatis. Silakan isi manual.');
                        this.checked = false;
                        noSjInput.readOnly = false;
                    }
                })
                .catch(err => {
                    console.error('Auto No SJ error:', err);
                    alert('Gagal membuat No SJ otomatis. Silakan isi manual.');
                    this.checked = false;
                    noSjInput.readOnly = false;
                });
        } else {
            noSjInput.readOnly = false;
            noSjInput.value = '';
        }
    }, { once: true });
}
/**
 * Setup event listeners
 */
function setupEventListeners() {
    const productSelect = document.getElementById('productSelect');
    const addToCartBtn = document.getElementById('addToCartBtn');
    const addPurchaseModal = document.getElementById('addPurchaseModal');
    const productCostInput = document.getElementById('productCost');
    const productSellInput = document.getElementById('productSell');

    // Product selection change event
    if (productSelect) {
        productSelect.addEventListener('change', function() {
            updateProductFields();
        });
    }

    // Add to cart button
    if (addToCartBtn) {
        addToCartBtn.addEventListener('click', function(e) {
            e.preventDefault();
            addToCart();
        });
    }

    // Normalize harga inputs on blur to remove trailing zeros
    if (productCostInput) {
        productCostInput.addEventListener('blur', function() {
            this.value = formatInputNumber(this.value);
        });
    }
    if (productSellInput) {
        productSellInput.addEventListener('blur', function() {
            this.value = formatInputNumber(this.value);
        });
    }

    // Reset form when modal is shown (but keep cart!)
    if (addPurchaseModal) {
        addPurchaseModal.addEventListener('shown.bs.modal', function() {
            console.log('Modal shown - restoring saved cart');
            // Restore cart from localStorage if it was cleared
            loadCartFromStorage();
            // Only reset form fields, don't clear cart
            resetForm();
            const dateInput = document.getElementById('purchaseDate');
            if (dateInput) {
                setPurchaseDateToNow(dateInput);
            }
        });
    }
}

function setPurchaseDateToNow(dateInput) {
    const now = new Date();
    const tzOffset = now.getTimezoneOffset() * 60000;
    const localISO = new Date(now - tzOffset).toISOString().slice(0, 19);
    dateInput.value = localISO;
}

/**
 * Update product fields when product is selected
 */
function updateProductFields() {
    const productSelect = document.getElementById('productSelect');
    if (!productSelect || !productSelect.value) {
        clearProductFields();
        updatePricePerKgInfo('', 0);
        return;
    }

    const selectedOption = productSelect.options[productSelect.selectedIndex];
    const cost = selectedOption.getAttribute('data-cost') || '0';
    const sell = selectedOption.getAttribute('data-sell') || '0';
    const productName = selectedOption.getAttribute('data-name') || '';

    document.getElementById('productCost').value = formatInputNumber(cost);
    document.getElementById('productSell').value = formatInputNumber(sell);
    
    // Update harga per kg info
    updatePricePerKgInfo(productName, parseFloat(cost));
    
    console.log('Product updated - Cost:', cost, 'Sell:', sell);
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
            pricePerKg.toLocaleString('id-ID', {minimumFractionDigits: 0, maximumFractionDigits: 0}) + 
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
    updatePricePerKgInfo('', 0); // Clear harga per kg info
}

/**
 * Add product to cart
 */
function addToCart() {
    const productSelect = document.getElementById('productSelect');
    const qtyInput = document.getElementById('productQty');
    const costInput = document.getElementById('productCost');
    const sellInput = document.getElementById('productSell');

    // Validate product selected
    if (!productSelect || !productSelect.value) {
        if (productSelect) productSelect.focus();
        return;
    }

    // Get values
    const productId = productSelect.value;
    const productName = productSelect.options[productSelect.selectedIndex].text;
    const qty = parseInt(qtyInput.value) || 0;
    const price = parseFloat(costInput.value) || 0;
    const sell_price = parseFloat(sellInput.value) || 0;

    // Validate qty
    if (qty <= 0) {
        alert('Masukkan jumlah yang valid (> 0)!');
        qtyInput.focus();
        return;
    }

    // Validate price
    if (price <= 0) {
        alert('Harga beli harus lebih besar dari 0!');
        costInput.focus();
        return;
    }

    // Check if product already exists
    const existingIndex = cart.findIndex(item => item.id === String(productId));

    if (existingIndex !== -1) {
        // Update quantity if product exists
        cart[existingIndex].qty += qty;
        console.log('Updated existing product:', cart[existingIndex]);
    } else {
        // Add new product
        cart.push({
            id: String(productId),
            name: productName,
            price: price,
            sell_price: sell_price,
            qty: qty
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
    document.getElementById('productSelect').value = '';
    document.getElementById('productQty').value = '0';
    document.getElementById('productCost').value = '';
    document.getElementById('productSell').value = '';
}

/**
 * Update cart display
 */
function updateCartDisplay() {
    const cartBody = document.getElementById('cartBody');
    if (!cartBody) return;

    // Clear previous content
    cartBody.innerHTML = '';

    // If cart is empty
    if (cart.length === 0) {
        cartBody.innerHTML = '<tr id="emptyCartRow"><td colspan="6" class="text-center text-muted">Keranjang masih kosong</td></tr>';
        updateCartSummary(0, 0);
        return;
    }

    let totalQty = 0;
    let totalPrice = 0;

    // Render each cart item
    cart.forEach((item, index) => {
        const subtotal = item.price * item.qty;
        totalQty += item.qty;
        totalPrice += subtotal;

        const row = `
            <tr>
                <td>${escapeHtml(item.name)}</td>
                <td style="text-align: center;">
                    <input type="number" class="form-control form-control-sm qty-input" min="1" step="1"
                        value="${item.qty}" inputmode="numeric"
                        onchange="updateQtyDirect(${index}, this.value)">
                </td>
                <td style="text-align: right;">Rp ${formatNumber(item.price)}</td>
                <td style="text-align: right;">Rp ${formatNumber(item.sell_price)}</td>
                <td style="text-align: right;"><strong>Rp ${formatNumber(subtotal)}</strong></td>
                <td style="text-align: center;">
                    <button class="btn btn-sm btn-danger" type="button" onclick="removeFromCart(${index})" title="Hapus">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
        cartBody.innerHTML += row;
    });

    updateCartSummary(totalQty, totalPrice);
    console.log('Cart display updated. Items:', cart.length, 'Total Qty:', totalQty, 'Total Price:', totalPrice);
}

/**
 * Update cart summary (badge and total)
 */
function updateCartSummary(totalQty, totalPrice) {
    const cartCount = document.getElementById('cartCount');
    const totalCost = document.getElementById('totalCost');

    if (cartCount) {
        cartCount.textContent = `${cart.length} item`;
    }

    if (totalCost) {
        totalCost.textContent = `Rp ${formatNumber(totalPrice)}`;
    }
}

/**
 * Update quantity for cart item
 */
function updateQty(index, delta) {
    if (index < 0 || index >= cart.length) return;

    cart[index].qty += delta;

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
function updateQtyDirect(index, value) {
    if (index < 0 || index >= cart.length) return;

    const newQty = parseInt(value, 10);
    if (isNaN(newQty) || newQty <= 0) {
        cart[index].qty = 1;
    } else {
        cart[index].qty = newQty;
    }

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

    // Validation
    if (!noSJ) {
        alert('Masukkan No SJ!');
        return;
    }

    if (!supplierId) {
        alert('Pilih supplier!');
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
function viewPurchaseDetail(noSj) {
    const detailModalEl = document.getElementById('detailModal');
    const detailContent = document.getElementById('detailContent');
    if (!detailModalEl || !detailContent) return;

    detailContent.innerHTML = '<div class="text-center py-3"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    const modal = new bootstrap.Modal(detailModalEl);
    modal.show();

    fetch(`purchase_detail.php?no_sj=${encodeURIComponent(noSj)}`)
        .then(resp => resp.text())
        .then(html => {
            detailContent.innerHTML = html;
        })
        .catch(err => {
            detailContent.innerHTML = `<div class="alert alert-danger mb-0">Gagal memuat detail: ${escapeHtml(err.message)}</div>`;
        });
}

function printExisting(noSj) {
    fetch(`purchase_receipt.php?no_sj=${encodeURIComponent(noSj)}`)
        .then(resp => resp.text())
        .then(htmlContent => {
            const printerName = window.PRINTER_CONFIG_PURCHASE?.printerName || '';

            // Check if QZ Tray is available
            if (typeof qz !== 'undefined' && qz.websocket) {
                // Try to connect to QZ Tray
                qz.websocket.connect()
                    .then(function() {
                        console.log('QZ Tray connected successfully');
                        return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
                    })
                    .then(function(printer) {
                        console.log('Using printer:', printer);
                        const config = qz.configs.create(printer, { scaleContent: false });
                        const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                        return qz.print(config, data);
                    })
                    .then(function() {
                        console.log('Print job sent successfully');
                    })
                    .catch(function(err) {
                        console.error('QZ Tray error:', err);
                        // Fallback ke browser print
                        if (confirm('QZ Tray tidak aktif atau belum terinstall.\n\nIngin cetak menggunakan browser print?\n\n(Pastikan QZ Tray sudah running untuk direct print ke printer thermal)')) {
                            printWithBrowser(htmlContent, noSj);
                        }
                    });
                return;
            }

            // QZ Tray library tidak dimuat - fallback ke browser print
            if (confirm('QZ Tray tidak tersedia.\n\nIngin cetak menggunakan browser print?')) {
                printWithBrowser(htmlContent, noSj);
            }
        })
        .catch(err => {
            console.error('Gagal memuat struk:', err);
            alert('Gagal memuat struk pembelian.');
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
