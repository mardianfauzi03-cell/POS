/**
 * Common JavaScript - Global Functions & Event Handlers
 */

// Dropdown toggle functionality
document.addEventListener('DOMContentLoaded', function() {
    // Sidebar dropdown toggle
    const dropdownToggles = document.querySelectorAll('.sidebar-menu .dropdown-toggle');
    
    dropdownToggles.forEach((toggle) => {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const dropdown = this.closest('.dropdown');
            const isCurrentlyOpen = dropdown.classList.contains('open');
            
            // Close all dropdowns first
            const allDropdowns = document.querySelectorAll('.sidebar-menu .dropdown');
            allDropdowns.forEach(item => {
                item.classList.remove('open');
            });
            
            // If current dropdown was closed, open it
            if (!isCurrentlyOpen) {
                dropdown.classList.add('open');
            }
        });
    });

    // Close dropdowns when clicking outside sidebar
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.sidebar')) {
            const allDropdowns = document.querySelectorAll('.sidebar-menu .dropdown');
            allDropdowns.forEach(item => {
                item.classList.remove('open');
            });
        }
    });

    // Menu toggle for mobile
    const menuToggle = document.getElementById('menuToggle');
    let overlay = document.querySelector('.sidebar-overlay');
    
    // Create overlay if not exists
    if (!overlay && sidebar) {
        overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';
        document.body.appendChild(overlay);
    }
    
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('show');
            if (overlay) {
                overlay.classList.toggle('show');
            }
        });
    }
    
    // Close sidebar when clicking overlay
    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('show');
            this.classList.remove('show');
        });
    }

    // Auto-dismiss alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }
        }, 5000);
    });
});

/**
 * Format number to Indonesian Rupiah
 * @param {number} number - The number to format
 * @returns {string} - Formatted string
 */
function formatRupiah(number) {
    let value = number;
    if (value === null || value === undefined) {
        value = 0;
    } else if (typeof value === 'string') {
        const cleaned = value.replace(/[^0-9.-]/g, '');
        value = Number(cleaned);
    }
    if (!Number.isFinite(value)) {
        value = 0;
    }
    return 'Rp ' + parseInt(value, 10).toLocaleString('id-ID');
}

/**
 * Format date to Indonesian format
 * @param {string} dateString - The date string
 * @returns {string} - Formatted date string
 */
function formatDate(dateString) {
    const date = new Date(dateString);
    const options = { day: '2-digit', month: '2-digit', year: 'numeric' };
    return date.toLocaleDateString('id-ID', options);
}

/**
 * Show confirmation dialog
 * @param {string} message - Confirmation message
 * @returns {boolean} - User's choice
 */
function confirmAction(message) {
    return confirm(message);
}

/**
 * Validate required form fields
 * @param {HTMLFormElement} form - The form to validate
 * @returns {boolean} - Validation result
 */
function validateForm(form) {
    const requiredFields = form.querySelectorAll('[required]');
    let isValid = true;

    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            field.classList.add('is-invalid');
            isValid = false;
        } else {
            field.classList.remove('is-invalid');
        }
    });

    return isValid;
}

/**
 * Remove trailing zeros from decimal numbers
 * @param {number} num - The number to format
 * @param {number} decimals - Maximum decimal places
 * @returns {string} - Formatted number string
 */
function removeTrailingZeros(num, decimals = 3) {
    const formatted = parseFloat(num).toFixed(decimals);
    return formatted.replace(/\.?0+$/, '');
}
