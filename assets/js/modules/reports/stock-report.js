/* Stock Report JavaScript */
(function() {
    'use strict';
    
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Stock Report loaded');
        highlightLowStock();
    });
    
    function highlightLowStock() {
        // Highlight low stock items if needed
        const rows = document.querySelectorAll('.print-container tbody tr');
        rows.forEach(function(row) {
            const stockCell = row.cells[4]; // Stok column
            if (stockCell) {
                const stock = parseInt(stockCell.textContent);
                if (stock === 0) {
                    row.style.backgroundColor = '#ffe6e6';
                } else if (stock <= 10) {
                    row.style.backgroundColor = '#fff8e6';
                }
            }
        });
    }
    
})();
