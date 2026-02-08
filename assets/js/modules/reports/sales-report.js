/* Sales Report JavaScript */
(function() {
    'use strict';
    
    // Initialize when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Sales Report loaded');
        
        // Add any sales-specific interactions here
        initSalesReportFilters();
    });
    
    function initSalesReportFilters() {
        // Placeholder for future filter functionality
        const printBtn = document.querySelector('.btn-print-sales');
        if (printBtn) {
            printBtn.addEventListener('click', function() {
                window.print();
            });
        }
    }
    
})();
