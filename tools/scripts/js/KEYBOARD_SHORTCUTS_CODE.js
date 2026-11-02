/* 
   KEYBOARD SHORTCUTS & PAYMENT MODAL ENHANCEMENTS
   
   Insert this code di dalam $(document).ready) block, 
   sebelum baris closing: });
   
   Lokasi: modules/sales/sales.php, sekitar line 1115
   (setelah payment amount input event listener)
*/

// Global keyboard shortcuts
document.addEventListener('keydown', function(event) {
    // F1 - Focus on search input (Menu Pencarian)
    if (event.key === 'F1') {
        event.preventDefault();
        document.getElementById('product_search').focus();
    }
    // F2 - Open payment form (Buka form pembayaran)
    else if (event.key === 'F2') {
        event.preventDefault();
        bayar();
    }
});

// Setup Enter key navigation in payment modal
const modalCustomerNameInput = document.getElementById('modalCustomerName');
const modalPaymentAmountInput = document.getElementById('modalPaymentAmount');
const submitPaymentBtn = document.querySelector('button[onclick="submitPayment()"]');

if (modalCustomerNameInput) {
    modalCustomerNameInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            // Move to payment amount input (Enter pertama → Field Jumlah Bayar)
            modalPaymentAmountInput.focus();
            modalPaymentAmountInput.select();
        }
    });
}

if (modalPaymentAmountInput) {
    modalPaymentAmountInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            // Click submit payment button (Enter kedua → Submit Payment)
            if (submitPaymentBtn) {
                submitPaymentBtn.focus();
                submitPaymentBtn.click();
            }
        }
    });
}

if (submitPaymentBtn) {
    submitPaymentBtn.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            // Execute submit payment (Enter ketiga → Execute)
            submitPayment();
        }
    });
}
