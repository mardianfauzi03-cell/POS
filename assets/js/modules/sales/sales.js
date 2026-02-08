/**
 * Sales Module - Legacy compatibility (avoid overriding current cart logic)
 */

// Update the modal to display the total transaction amount (uses current cart structure)
window.updatePaymentModal = function updatePaymentModal() {
    const totalElement = document.getElementById('modalTotalAmount');
    const displayTotalElement = document.getElementById('modalDisplayTotal');

    if (!totalElement || !displayTotalElement) return;
    if (typeof window.calculateTotal !== 'function' || typeof window.formatRupiah !== 'function') return;

    const totals = typeof window.getRoundedTotal === 'function'
        ? window.getRoundedTotal()
        : { total: window.calculateTotal(), rounded: Math.round(window.calculateTotal() / 1000) * 1000 };
    const roundedTotal = totals.rounded;

    totalElement.value = window.formatRupiah(roundedTotal);
    totalElement.setAttribute('data-numeric', roundedTotal);
    displayTotalElement.innerText = window.formatRupiah(roundedTotal);
    displayTotalElement.setAttribute('data-numeric', roundedTotal);
};

document.addEventListener('DOMContentLoaded', function() {
    const paymentModal = document.getElementById('paymentModal');
    if (paymentModal) {
        paymentModal.addEventListener('show.bs.modal', window.updatePaymentModal);
    }
});

