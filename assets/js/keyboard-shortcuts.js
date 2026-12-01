/**
 * POS Toko Beras - Keyboard Shortcuts & Payment Modal Enhancements
 * File: keyboard-shortcuts.js
 * 
 * Fitur:
 * - F1: Focus ke menu pencarian
 * - F2: Buka form pembayaran
 * - Enter navigation di payment modal
 * - Pembulatan otomatis (sudah built-in di calculateTotals)
 */

(function() {
    'use strict';

    // Tunggu DOM siap
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initKeyboardShortcuts);
    } else {
        initKeyboardShortcuts();
    }

    function initKeyboardShortcuts() {
        console.log('✓ Keyboard shortcuts initialized');

        // Global keyboard shortcuts
        document.addEventListener('keydown', function(event) {
            // Cek jika modal payment sedang terbuka
            const paymentModal = document.getElementById('paymentModal');
            const isModalOpen = paymentModal && paymentModal.classList.contains('show');
            const targetTag = ((event.target && event.target.tagName) || '').toLowerCase();
            const isTypingField = ['input', 'textarea', 'select'].includes(targetTag) || (event.target && event.target.isContentEditable);

            // F1 - Buka / Toggle Overlay Pencarian Produk Luas
            if (event.key === 'F1') {
                event.preventDefault();
                if (typeof window.openSearchOverlay === 'function') {
                    window.openSearchOverlay();
                } else {
                    const searchInput = document.getElementById('product_search');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.select();
                        console.log('✓ F1: Focus to product search');
                    }
                }
            }
            // F2 - Submit Bayar Sekarang / Buka Pembayaran
            else if (event.key === 'F2') {
                event.preventDefault();
                if (typeof submitPaymentDirect === 'function') {
                    submitPaymentDirect();
                } else if (typeof bayar === 'function') {
                    bayar();
                    console.log('✓ F2: Payment form opened');
                }
            }
            // P - Focus pada customer name (hanya jika modal terbuka)
            else if ((event.key === 'p' || event.key === 'P') && isModalOpen) {
                if (isTypingField) {
                    return;
                }
                event.preventDefault();
                const customerInput = document.getElementById('modalCustomerName');
                if (customerInput) {
                    customerInput.focus();
                    customerInput.select();
                    console.log('✓ P: Focus to customer name');
                }
            }
            // B - Batal/tutup modal (hanya jika modal terbuka)
            else if ((event.key === 'b' || event.key === 'B') && isModalOpen) {
                if (isTypingField) {
                    return;
                }
                event.preventDefault();
                const closeBtn = paymentModal.querySelector('.btn-close');
                if (closeBtn) {
                    closeBtn.click();
                    console.log('✓ B: Modal closed (Batal)');
                }
            }
        });

        // Setup Enter key navigation in payment modal
        setupPaymentModalNavigation();

        // Display help message
        showKeyboardHelp();
    }

    function setupPaymentModalNavigation() {
        // Tunggu modal elements tersedia
        const checkElements = setInterval(function() {
            const customerInput = document.getElementById('modalCustomerName');
            const paymentInput = document.getElementById('modalPaymentAmount');
            const submitBtn = document.querySelector('button[onclick="submitPayment()"]');

            if (customerInput && paymentInput && submitBtn) {
                clearInterval(checkElements);
                setupEnterListeners(customerInput, paymentInput, submitBtn);
                console.log('✓ Payment modal navigation ready');
            }
        }, 100);

        // Timeout jika elements tidak ditemukan
        setTimeout(() => clearInterval(checkElements), 5000);
    }

    function setupEnterListeners(customerInput, paymentInput, submitBtn) {
        // Auto-focus ke customer name saat modal dibuka
        const paymentModal = document.getElementById('paymentModal');
        if (paymentModal) {
            paymentModal.addEventListener('shown.bs.modal', function() {
                setTimeout(function() {
                    customerInput.focus();
                    console.log('✓ Modal opened: Auto-focus to customer name');
                }, 100);
            });
        }

        // Enter di customer name → pindah ke payment amount
        customerInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                paymentInput.focus();
                paymentInput.select();
                console.log('✓ Enter: Moved to payment amount');
            }
        });

        // Enter di payment amount → fokus ke submit button
        paymentInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                submitBtn.focus();
                console.log('✓ Enter: Focused on submit button');
            }
        });

        // Enter di submit button → execute submission
        submitBtn.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (typeof submitPayment === 'function') {
                    submitPayment();
                    console.log('✓ Enter: Payment executed');
                }
            }
        });
    }

    function showKeyboardHelp() {
        // Log keyboard shortcuts info
        console.log('%c🎹 POS TOKO BERAS - KEYBOARD SHORTCUTS', 'color: #667eea; font-weight: bold; font-size: 14px;');
        console.log('%cF1 - Focus ke menu pencarian item', 'color: #28a745;');
        console.log('%cF2 - Buka form pembayaran', 'color: #28a745;');
        console.log('%cP - Focus ke kolom nama customer (di modal)', 'color: #28a745;');
        console.log('%cB - Batal/tutup modal pembayaran', 'color: #28a745;');
        console.log('%cENTER (di modal awal) - Auto-focus ke customer name', 'color: #28a745;');
        console.log('%cENTER (di customer name) - Pindah ke jumlah bayar', 'color: #28a745;');
        console.log('%cENTER (di jumlah bayar) - Focus ke tombol Selesai & Print', 'color: #28a745;');
        console.log('%cENTER (di tombol) - Execute pembayaran', 'color: #28a745;');
    }
})();
