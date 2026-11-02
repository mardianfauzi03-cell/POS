/**
 * Print Service Client (Browser Mode)
 * Gunakan browser print dialog secara langsung (tanpa server-side headless print)
 */

const PrintServiceClient = {
    printViaBrowser: function(htmlContent) {
        const popup = window.open('', '_blank', 'width=900,height=700');
        if (!popup) {
            alert('❌ Popup diblokir browser. Izinkan popup untuk melanjutkan cetak.');
            return false;
        }

        popup.document.open();
        popup.document.write(htmlContent);
        popup.document.close();
        popup.focus();

        const doPrint = function() {
            try {
                popup.print();
            } catch (error) {
                console.error('❌ Browser print error:', error);
            }
        };

        if (popup.document.readyState === 'complete') {
            doPrint();
        } else {
            popup.onload = doPrint;
        }

        return true;
    },

    buildFriendlyErrorMessage: function(rawErrorMessage) {
        const message = String(rawErrorMessage || '').trim();
        const lower = message.toLowerCase();

        if (!message) {
            return '❌ Gagal mencetak. Penyebab tidak diketahui.';
        }

        if (lower.includes('microsoft edge tidak ditemukan')) {
            return '❌ Gagal mencetak: Microsoft Edge tidak ditemukan.\n\nSolusi: Install Microsoft Edge di komputer server, lalu coba lagi.';
        }

        if (lower.includes('printer target tidak ditemukan')) {
            return '❌ Gagal mencetak: printer yang dipilih tidak ditemukan di Windows.\n\nSolusi: cek nama printer di pengaturan, pastikan printer aktif, lalu tes ulang.';
        }

        if (lower.includes('non-json response')) {
            return '❌ Gagal mencetak: respons server tidak valid (bukan JSON).\n\nSolusi: cek konfigurasi web server/PHP lalu ulangi tes.';
        }

        if (lower.includes('invalid json response')) {
            return '❌ Gagal mencetak: format respons server tidak valid.\n\nSolusi: cek log aplikasi (`debug_print.log`) lalu ulangi tes.';
        }

        if (lower.includes('http 500')) {
            return '❌ Gagal mencetak: terjadi error internal pada server print.\n\nSolusi: cek log aplikasi (`debug_print.log`) untuk detail penyebab.';
        }

        if (lower.includes('failed to fetch') || lower.includes('networkerror')) {
            return '❌ Gagal terhubung ke server print.\n\nSolusi: pastikan aplikasi berjalan normal dan koneksi lokal tidak bermasalah.\nPastikan juga service cetak (start_print_service.bat atau file serupa) sudah dijalankan di mesin server.';
        }

        return '❌ Gagal mencetak: ' + message;
    },

    getBaseUrl: function() {
        if (window.POS_BASE_URL) {
            return window.POS_BASE_URL.replace(/\/$/, '');
        }

        const path = window.location.pathname;
        // Handle both encoded and unencoded old folder names and current /pos path.
        if (path.indexOf('/pos%20beras/') !== -1 || path.indexOf('/pos beras/') !== -1 || path.indexOf('/pos/') !== -1) {
            return window.location.origin + '/pos';
        }

        return window.location.origin;
    },

    /**
     * Send content to printer via server
     * @param {Object} options
     * @param {string} options.printerName - Target printer name
     * @param {string} options.htmlContent - HTML content to print
     * @param {string} options.printerType - 'small' (58mm) or 'large' (A4)
     * @param {Function} options.onSuccess - Callback on success
     * @param {Function} options.onError - Callback on error
     */
    sendToPrinter: async function(options) {
        const {
            printerName: directPrinterName,
            printer_name: legacyPrinterName,
            htmlContent: directHtmlContent,
            html_content: legacyHtmlContent,
            printerType: directPrinterType,
            printer_type: legacyPrinterType,
            onSuccess = null,
            onError = null,
            showSuccessAlert = false
        } = options;

        const printerName = directPrinterName || legacyPrinterName || '';
        const htmlContent = directHtmlContent || legacyHtmlContent || '';
        const printerType = directPrinterType || legacyPrinterType || 'large';

        if (!htmlContent) {
            const msg = 'Tidak ada konten untuk dicetak';
            console.error(msg);
            if (onError) onError(msg);
            alert(this.buildFriendlyErrorMessage(msg));
            return false;
        }

        console.log('🖨️ Browser print langsung:', {
            printer: printerName || '(default browser)',
            type: printerType,
            contentSize: htmlContent.length
        });

        const printed = this.printViaBrowser(htmlContent);
        if (printed) {
            if (onSuccess) onSuccess({ success: true, mode: 'browser' });
            if (showSuccessAlert) {
                alert('✅ Dialog cetak dibuka');
            }
            return true;
        }

        const err = new Error('Browser print dialog gagal dibuka');
        if (onError) onError(err);
        return false;
    },

    /**
     * Test connection to print service
     * @param {Function} callback - Callback with (isConnected) boolean
     */
    testConnection: async function(callback) {
        try {
            const baseUrl = this.getBaseUrl();
            const response = await fetch(baseUrl + '/api/printer-detector.php');
            const isConnected = response.ok;
            
            if (callback) callback(isConnected);
            return isConnected;
        } catch (error) {
            console.warn('Print Service not available:', error.message);
            if (callback) callback(false);
            return false;
        }
    },

    /**
     * Format HTML untuk thermal printer (58mm)
     * @param {string} content - Plain content
     * @returns {string} Formatted HTML
     */
    formatForSmallPrinter: function(content) {
        return `
<div style="width: 58mm; font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.4;">
    ${content}
</div>
        `;
    },

    /**
     * Format HTML untuk A4 printer
     * @param {string} content - Plain content
     * @returns {string} Formatted HTML
     */
    formatForLargePrinter: function(content) {
        return `
<div style="width: 210mm; font-family: Arial, sans-serif; font-size: 14px; max-width: 100%;">
    ${content}
</div>
        `;
    },

    /**
     * Create print button
     * @param {Object} options - Button options
     * @returns {HTMLElement}
     */
    createPrintButton: function(options) {
        const {
            text = 'Cetak',
            printerName = '',
            htmlContent = '',
            printerType = 'large',
            className = 'btn btn-primary'
        } = options;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.innerHTML = '<i class="fas fa-print"></i> ' + text;
        
        button.addEventListener('click', () => {
            this.sendToPrinter({
                printerName: printerName,
                htmlContent: htmlContent,
                printerType: printerType
            });
        });

        return button;
    }
};

// Global access
window.PrintServiceClient = PrintServiceClient;

console.log('✅ PrintServiceClient loaded (Browser print mode)');
