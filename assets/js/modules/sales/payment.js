/**
 * Payment Modal Handler
 */

/**
 * Open payment modal
 */
window.bayar = function bayar() {
    console.log('bayar() called');
    console.log('cart:', window.cart);
    
    if (!window.cart || window.cart.length === 0) {
        alert('Keranjang kosong!');
        return;
    }
    
    console.log('Cart items:', window.cart.length);
    
    const totals = typeof window.getRoundedTotal === 'function'
        ? window.getRoundedTotal()
        : { total: window.calculateTotal(), rounded: Math.round(window.calculateTotal() / 1000) * 1000 };
    console.log('Total calculated:', totals.total);
    
    // Rounding to nearest 1000
    const roundedTotal = totals.rounded;
    console.log('Rounded total:', roundedTotal);
    
    const formatted = window.formatRupiah(roundedTotal);
    console.log('Formatted total:', formatted);
    
    const modalTotalAmount = document.getElementById('modalTotalAmount');
    const modalDisplayTotal = document.getElementById('modalDisplayTotal');
    
    console.log('Modal elements found:', !!modalTotalAmount, !!modalDisplayTotal);
    
    if (modalTotalAmount) {
        modalTotalAmount.value = formatted;
        modalTotalAmount.setAttribute('data-numeric', roundedTotal);
    }
    if (modalDisplayTotal) {
        modalDisplayTotal.innerText = formatted;
        modalDisplayTotal.setAttribute('data-numeric', roundedTotal);
    }
    
    document.getElementById('modalPaymentAmount').value = '';
    const modalChange = document.getElementById('modalChange');
    if (modalChange) {
        modalChange.innerText = window.formatRupiah(0);
    }
    
    // Reset to cash method
    document.getElementById('payment_method_cash').checked = true;
    togglePiutangFields();
    
    setupCustomerAutocomplete();
    
    const paymentModal = new bootstrap.Modal(document.getElementById('paymentModal'));
    paymentModal.show();
    
    console.log('Payment modal shown');
};

/**
 * Setup customer autocomplete
 */
window.setupCustomerAutocomplete = function setupCustomerAutocomplete() {
    if ($("#modalCustomerName").hasClass("ui-autocomplete-input")) {
        $("#modalCustomerName").autocomplete("destroy");
    }
    
    $("#modalCustomerName").autocomplete({
        source: function(request, response) {
            $.ajax({
                url: "get_customers.php",
                dataType: "json",
                data: { term: request.term },
                success: function(data) { response(data); },
                error: function() { response([]); }
            });
        },
        minLength: 2,
        select: function(event, ui) {
            $(this).val(ui.item.value);
            return false;
        }
    });
};

/**
 * Toggle piutang fields
 */
window.togglePiutangFields = function togglePiutangFields() {
    const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
    const cashFields = document.getElementById('cashPaymentFields');
    const piutangFields = document.getElementById('piutangFields');
    const modalChange = document.getElementById('modalChange');
    const modalPaymentAmount = document.getElementById('modalPaymentAmount');
    const modalTotalAmount = document.getElementById('modalTotalAmount');
    
    if (paymentMethod === 'piutang') {
        if (cashFields) cashFields.style.display = 'none';
        if (piutangFields) piutangFields.style.display = 'block';
        if (modalChange) {
            modalChange.innerHTML = 'Piutang';
            modalChange.style.color = '#ff9800';
        }
        if (modalPaymentAmount) modalPaymentAmount.value = '';
        setupCustomerAutocomplete();
    } else {
        if (cashFields) cashFields.style.display = 'block';
        if (piutangFields) piutangFields.style.display = 'none';
        
        const totals = typeof window.getRoundedTotal === 'function'
            ? window.getRoundedTotal()
            : { total: window.calculateTotal(), rounded: Math.round(window.calculateTotal() / 1000) * 1000 };
        const roundedTotal = totals.rounded;
        const paymentAmount = window.parseRupiahNumber ? window.parseRupiahNumber(modalPaymentAmount?.value) : (parseInt(modalPaymentAmount?.value) || 0);
        const change = paymentAmount - roundedTotal;
        
        if (modalChange) {
            modalChange.innerHTML = window.formatRupiah(Math.max(change, 0));
            modalChange.style.color = change < 0 ? '#dc3545' : '#28a745';
        }
    }
};

/**
 * Setup satuan select
 */
window.setupSatuanSelect = function setupSatuanSelect(product) {
    const satuanSelect = document.getElementById('satuan_select');
    if (!satuanSelect) return;
    
    satuanSelect.innerHTML = '';
    
    if (product.satuan_list && product.satuan_list.length > 0) {
        let defaultSatuanValue = null;
        product.satuan_list.forEach(satuan => {
            const option = document.createElement('option');
            option.value = JSON.stringify({
                ps_id: satuan.ps_id,
                satuan_id: satuan.satuan_id,
                nama_satuan: satuan.nama_satuan,
                harga: satuan.satuan_harga,
                konversi: satuan.konversi
            });
            
            let konversi = parseFloat(satuan.konversi);
            let konversiDisplay = (konversi === Math.floor(konversi)) ? Math.floor(konversi).toString() : konversi.toFixed(3).replace(/\.?0+$/, '');
            let konversiText = konversi > 0 ? konversiDisplay : '';
            let konversiLabel = konversi > 0 ? ' (' + konversiText + ')' : '';
            
            option.textContent = satuan.nama_satuan + konversiLabel + ' - Rp ' + parseInt(satuan.satuan_harga).toLocaleString('id-ID');
            if (satuan.is_default || (!defaultSatuanValue && parseFloat(satuan.konversi) === 0)) {
                defaultSatuanValue = option.value;
            }
            satuanSelect.appendChild(option);
        });
        
        satuanSelect.style.display = 'block';
        satuanSelect.onchange = function() {
            if (this.value) {
                window.selectedSatuan = JSON.parse(this.value);
            }
        };

        if (!defaultSatuanValue && product.smallest_satuan) {
            defaultSatuanValue = JSON.stringify({
                ps_id: product.smallest_satuan.ps_id,
                satuan_id: product.smallest_satuan.satuan_id,
                nama_satuan: product.smallest_satuan.nama_satuan,
                harga: product.smallest_satuan.satuan_harga,
                konversi: product.smallest_satuan.konversi
            });
        }
        if (defaultSatuanValue) {
            satuanSelect.value = defaultSatuanValue;
            window.selectedSatuan = JSON.parse(defaultSatuanValue);
        }
    } else {
        satuanSelect.style.display = 'none';
        window.selectedSatuan = {
            nama_satuan: '',
            harga: product.harga_jual,
            konversi: 0
        };
    }
};

/**
 * Submit payment
 */
window.submitPayment = function submitPayment() {
    const totals = typeof window.getRoundedTotal === 'function'
        ? window.getRoundedTotal()
        : { total: window.calculateTotal(), rounded: Math.round(window.calculateTotal() / 1000) * 1000 };
    const roundedTotal = totals.rounded;
    const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
    const customerName = document.getElementById('modalCustomerName').value.trim();
    
    console.log('submitPayment() called');
    console.log('Total:', total, '| Rounded:', roundedTotal, '| Method:', paymentMethod);
    
    if (paymentMethod === 'piutang' && !customerName) {
        alert("⚠️ Nama customer WAJIB diisi untuk metode piutang!");
        return;
    }
    
    let paymentAmount = window.parseRupiahNumber
        ? window.parseRupiahNumber(document.getElementById('modalPaymentAmount').value)
        : (parseInt(document.getElementById('modalPaymentAmount').value) || 0);
    
    if (paymentMethod === 'cash') {
        if (paymentAmount === 0) {
            alert("Silakan masukkan jumlah pembayaran!");
            return;
        }
        if (paymentAmount < roundedTotal) {
            alert("Pembayaran tidak cukup! Kurang Rp " + window.formatRupiah(roundedTotal - paymentAmount));
            return;
        }
    } else if (paymentMethod === 'piutang') {
        paymentAmount = roundedTotal;
    }
    
    // Close modal
    const paymentModal = bootstrap.Modal.getInstance(document.getElementById('paymentModal'));
    if (paymentModal) paymentModal.hide();
    
    // Populate hidden form
    const cartInputs = document.getElementById('cartInputs');
    if (cartInputs) {
        cartInputs.innerHTML = '';
        
        window.cart.forEach((item) => {
            const product = window.dataBarang.find(p => p.kode === item.kode);
            if (product) {
                const cartItem = {
                    id: product.id,
                    quantity: item.qty,
                    name: item.nama,
                    price: item.harga,
                    satuan: item.satuan || '',
                    konversi: item.konversi || 0
                };
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'cart[]';
                input.value = JSON.stringify(cartItem);
                cartInputs.appendChild(input);
            }
        });
    }
    
    document.getElementById('customerNameInput').value = customerName;
    document.getElementById('paymentMethodInput').value = paymentMethod;
    document.getElementById('paymentInput').value = paymentAmount;
    document.getElementById('changeInput').value = paymentMethod === 'cash' ? (paymentAmount - roundedTotal) : 0;
    
    if (paymentMethod === 'piutang') {
        document.getElementById('termOfPaymentInput').value = document.getElementById('modalTermOfPayment').value || 7;
        document.getElementById('piutangNotesInput').value = document.getElementById('modalPiutangNotes').value || '';
    }
    
    // Submit form
    const form = document.getElementById('paymentForm');
    if (form) {
        const formData = new FormData(form);
        
        fetch('process_sale.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success === true) {
                window.clearCartFromStorage();
                
                // Close payment modal
                const paymentModalEl = document.getElementById('paymentModal');
                if (paymentModalEl) {
                    const paymentModal = bootstrap.Modal.getInstance(paymentModalEl);
                    if (paymentModal) {
                        paymentModal.hide();
                    }
                }
                
                // Show kembalian modal for cash payments
                if (data.payment_method === 'cash') {
                    showKembalianModal(data);
                } else {
                    // For piutang, redirect directly
                    setTimeout(() => {
                        window.location.href = 'sales.php?autoprint=1';
                    }, 500);
                }
            } else {
                alert('Error: ' + (data.message || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan: ' + error.message);
        });
    }
};

/**
 * Print receipt
 */
window.printReceipt = function printReceipt() {
    window.print();
};

/**
 * Close and clear receipt
 */
window.closeAndClearReceipt = function closeAndClearReceipt() {
    window.location.href = 'sales.php';
};

/**
 * Confirm delete
 */
window.confirmDelete = function confirmDelete() {
    const ask = (message, options) => {
        if (typeof showConfirmDialog === 'function') {
            return showConfirmDialog(message, options);
        }
        return Promise.resolve(confirm(message));
    };

    ask('Yakin ingin membatalkan transaksi?', { title: 'Batalkan Transaksi', confirmText: 'Ya, Batalkan', tone: 'warning' }).then((confirmed) => {
        if (!confirmed) return;
        window.location.href = 'sales.php';
    });
};

// Initialize payment amount input listener
document.addEventListener('DOMContentLoaded', function() {
    const paymentAmountInput = document.getElementById('modalPaymentAmount');
    if (paymentAmountInput) {
        paymentAmountInput.addEventListener('input', function() {
            const totals = typeof window.getRoundedTotal === 'function'
                ? window.getRoundedTotal()
                : { total: window.calculateTotal(), rounded: Math.round(window.calculateTotal() / 1000) * 1000 };
            const roundedTotal = totals.rounded;
            const paymentAmount = window.parseRupiahNumber ? window.parseRupiahNumber(this.value) : (parseInt(this.value) || 0);
            const change = paymentAmount - roundedTotal;
            const modalChange = document.getElementById('modalChange');
            
            if (modalChange) {
                modalChange.innerHTML = window.formatRupiah(Math.max(change, 0));
                modalChange.style.color = change < 0 ? '#dc3545' : '#28a745';
            }
        });
    }

    document.addEventListener('keydown', function(event) {
        const key = event.key;
        const paymentModalEl = document.getElementById('paymentModal');
        const isModalOpen = paymentModalEl?.classList.contains('show');
        const targetTag = (event.target && event.target.tagName || '').toLowerCase();
        const isTypingField = ['input', 'textarea', 'select'].includes(targetTag);

        if (key === 'F1') {
            event.preventDefault();
            if (!isModalOpen) {
                if (typeof window.openSearchOverlay === 'function') {
                    window.openSearchOverlay();
                } else {
                    const searchInput = document.getElementById('product_search');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.select();
                    }
                }
            }
            return;
        }

        if (key === 'F2') {
            if (!isModalOpen && Array.isArray(window.cart) && window.cart.length > 0) {
                event.preventDefault();
                if (typeof window.bayar === 'function') {
                    window.bayar();
                }
            }
            return;
        }

        if (isModalOpen) {
            if ((key === 'p' || key === 'P') && (!isTypingField || event.target.id !== 'modalCustomerName')) {
                event.preventDefault();
                const customerInput = document.getElementById('modalCustomerName');
                if (customerInput) {
                    customerInput.focus();
                    customerInput.select();
                }
                return;
            }

            if (key === 'End') {
                event.preventDefault();
                if (paymentAmountInput) {
                    paymentAmountInput.focus();
                    paymentAmountInput.select();
                }
            }
        }
    });
});

/**
 * Format number to Indonesian Rupiah currency
 */
function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(value);
}

/**
 * Show kembalian modal
 */
window.showKembalianModal = function showKembalianModal(transactionData) {
    // Update modal content with transaction data
    if (transactionData.receipt_number) {
        document.getElementById('modalReceiptNumber').textContent = transactionData.receipt_number;
    }
    
    if (transactionData.total !== undefined) {
        document.getElementById('modalTotalDisplay').textContent = formatCurrency(transactionData.total);
    }
    
    if (transactionData.payment !== undefined) {
        document.getElementById('modalPaymentDisplay').textContent = formatCurrency(transactionData.payment);
    }
    
    if (transactionData.change !== undefined) {
        document.getElementById('modalKembalianAmount').textContent = formatCurrency(transactionData.change);
    }
    
    // Show the modal
    const kembalianModal = new bootstrap.Modal(document.getElementById('kembalianModal'), {
        backdrop: 'static',
        keyboard: false
    });
    kembalianModal.show();
    
    // Auto-close after 8 seconds and trigger autoprint
    setTimeout(() => {
        window.closeKembalianModal();
    }, 8000);
};

/**
 * Close kembalian modal
 */
window.closeKembalianModal = function closeKembalianModal() {
    const kembalianModalEl = document.getElementById('kembalianModal');
    if (kembalianModalEl) {
        const kembalianModal = bootstrap.Modal.getInstance(kembalianModalEl);
        if (kembalianModal) {
            kembalianModal.hide();
        }
    }
    
    // Redirect to autoprint
    window.location.href = 'sales.php?autoprint=1';
};
