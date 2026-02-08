/* Profit Report JavaScript */
(function() {
    'use strict';
    
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Profit Report loaded');
        calculateTotals();
    });
    
    function calculateTotals() {
        // Can add dynamic calculation if needed
        const totalElement = document.querySelector('.print-summary .total-line');
        if (totalElement) {
            console.log('Total Keuntungan:', totalElement.textContent);
        }
    }
    
})();
