/**
 * QZ Tray Print Helper - Universal Print Function
 * Digunakan untuk semua laporan dan receipt printing
 * Automatically handles QZ Tray connection with browser print fallback
 */

/**
 * Print content using QZ Tray (direct printer) or browser print dialog as fallback
 * 
 * @param {string} htmlContent - HTML content to print
 * @param {object} options - Print options
 * @param {string} options.title - Document title (default: 'Print Document')
 * @param {string} options.printerName - Printer name (optional, uses default printer if not provided)
 * @param {function} options.onSuccess - Callback when print succeeds
 * @param {function} options.onError - Callback when print fails
 * @param {boolean} options.silent - If true, don't show confirmation dialogs (default: false)
 */
function qzPrint(htmlContent, options = {}) {
    const {
        title = 'Print Document',
        printerName = window.PRINTER_CONFIG?.printerName || '',
        onSuccess = null,
        onError = null,
        silent = false
    } = options;

    // Try QZ Tray first for direct print
    if (typeof qz !== 'undefined' && qz.websocket) {
        qz.websocket.connect()
            .then(function() {
                console.log('QZ Tray connected successfully');
                return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
            })
            .then(function(printer) {
                console.log('Printing to:', printer);
                const config = qz.configs.create(printer, { scaleContent: false });
                const data = [{ type: 'html', format: 'plain', data: htmlContent }];
                return qz.print(config, data);
            })
            .then(function() {
                console.log('Print successful via QZ Tray');
                if (!silent) {
                    alert('Dokumen berhasil dicetak!');
                }
                if (onSuccess) onSuccess();
            })
            .catch(function(err) {
                console.error('QZ Tray error:', err);
                
                // Fallback to browser print
                if (!silent) {
                    if (confirm('QZ Tray tidak aktif.\n\nGunakan browser print dialog?\n\nTip: Jalankan QZ Tray untuk direct print otomatis.')) {
                        browserPrint(htmlContent, title);
                    } else {
                        if (onError) onError(err);
                    }
                } else {
                    // Silent mode - auto fallback
                    browserPrint(htmlContent, title);
                }
            });
    } else {
        // QZ Tray not available - use browser print
        console.log('QZ Tray not available, using browser print');
        
        if (!silent) {
            if (confirm('QZ Tray tidak tersedia.\n\nGunakan browser print dialog?')) {
                browserPrint(htmlContent, title);
            } else {
                if (onError) onError(new Error('Print cancelled by user'));
            }
        } else {
            // Silent mode - auto fallback
            browserPrint(htmlContent, title);
        }
    }
}

/**
 * Fallback browser print function
 * 
 * @param {string} htmlContent - HTML content to print
 * @param {string} title - Document title
 */
function browserPrint(htmlContent, title = 'Print') {
    const printWindow = window.open('', '', 'width=800,height=600');
    
    if (!printWindow) {
        alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
        return;
    }
    
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>${title}</title>
            <style>
                body { 
                    margin: 20px; 
                    font-family: Arial, sans-serif; 
                }
                @media print {
                    body { margin: 10px; }
                }
            </style>
        </head>
        <body>
            ${htmlContent}
        </body>
        </html>
    `);
    
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
    
    // Auto-close after print dialog
    setTimeout(function() {
        printWindow.close();
    }, 500);
}

/**
 * Print current page content (for reports)
 * Automatically finds .print-container or uses body content
 * 
 * @param {object} options - Print options
 */
function printPage(options = {}) {
    // Find printable content
    const printContainer = document.querySelector('.print-container');
    const contentToPrint = printContainer || document.body;
    
    if (!contentToPrint) {
        alert('Konten untuk dicetak tidak ditemukan!');
        return;
    }
    
    // Build HTML with styles
    const htmlContent = `
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>${options.title || 'Laporan'}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                h2 { text-align: center; margin-bottom: 10px; }
                p { margin-bottom: 15px; }
                table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                th { background-color: #f2f2f2; font-weight: bold; }
                tfoot td { font-weight: bold; background-color: #f9f9f9; }
                .text-center { text-align: center; }
                .text-right { text-align: right; }
                @media print {
                    body { margin: 10px; }
                    .no-print { display: none !important; }
                }
            </style>
        </head>
        <body>
            ${contentToPrint.innerHTML}
        </body>
        </html>
    `;
    
    qzPrint(htmlContent, options);
}

/**
 * Print receipt (thermal printer optimized)
 * 
 * @param {string} htmlContent - Receipt HTML content
 * @param {object} options - Print options
 */
function printReceipt(htmlContent, options = {}) {
    const receiptHtml = `
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>${options.title || 'Receipt'}</title>
            <style>
                body { 
                    margin: 0; 
                    padding: 5px; 
                    font-family: "Courier New", monospace; 
                    font-size: 12px;
                }
                @media print {
                    body { padding: 0; }
                }
            </style>
        </head>
        <body>
            ${htmlContent}
        </body>
        </html>
    `;
    
    qzPrint(receiptHtml, {
        ...options,
        silent: options.silent !== undefined ? options.silent : false
    });
}
