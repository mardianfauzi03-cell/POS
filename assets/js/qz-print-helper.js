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
function qzPrint(htmlContent, options) {
    if (!options) options = {};
    
    if (!htmlContent) {
        console.error('qzPrint: No HTML content provided');
        alert('Tidak ada konten untuk dicetak');
        return;
    }
    
    var title = options.title || 'Print Document';
    var printerName = options.printerName || (window.PRINTER_CONFIG ? window.PRINTER_CONFIG.printerName : '');
    var onSuccess = options.onSuccess || null;
    var onError = options.onError || null;
    var silent = options.silent || false;

    // Try QZ Tray first for direct print
    if (typeof qz !== 'undefined' && qz.websocket) {
        qz.websocket.connect()
            .then(function() {
                console.log('QZ Tray connected successfully');
                return printerName ? qz.printers.find(printerName) : qz.printers.getDefault();
            })
            .then(function(printer) {
                console.log('Printing to:', printer);
                var config = qz.configs.create(printer, { scaleContent: false });
                var printData = [{ 
                    type: 'html', 
                    format: 'plain', 
                    data: htmlContent 
                }];
                return qz.print(config, printData);
            })
            .then(function() {
                console.log('Print successful via QZ Tray');
                if (!silent) {
                    alert('Dokumen berhasil dicetak!');
                }
                if (onSuccess && typeof onSuccess === 'function') {
                    onSuccess();
                }
            })
            .catch(function(err) {
                console.error('QZ Tray error:', err);
                
                // Fallback to browser print
                if (!silent) {
                    const ask = (message, options) => {
                        if (typeof showConfirmDialog === 'function') {
                            return showConfirmDialog(message, options);
                        }
                        return Promise.resolve(confirm(message));
                    };

                    ask('QZ Tray tidak aktif. Gunakan browser print dialog?', {
                        title: 'Konfirmasi Cetak',
                        confirmText: 'Ya, Cetak',
                        tone: 'warning'
                    }).then((confirmed) => {
                        if (confirmed) {
                            browserPrint(htmlContent, title);
                            return;
                        }
                        if (onError && typeof onError === 'function') {
                            onError(err);
                        }
                    });
                } else {
                    // Silent mode - auto fallback
                    browserPrint(htmlContent, title);
                }
            });
    } else {
        // QZ Tray not available - use browser print
        console.log('QZ Tray not available, using browser print');
        
        if (!silent) {
            const ask = (message, options) => {
                if (typeof showConfirmDialog === 'function') {
                    return showConfirmDialog(message, options);
                }
                return Promise.resolve(confirm(message));
            };

            ask('QZ Tray tidak tersedia. Gunakan browser print dialog?', {
                title: 'Konfirmasi Cetak',
                confirmText: 'Ya, Cetak',
                tone: 'warning'
            }).then((confirmed) => {
                if (confirmed) {
                    browserPrint(htmlContent, title);
                    return;
                }
                if (onError && typeof onError === 'function') {
                    onError(new Error('Print cancelled by user'));
                }
            });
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
function browserPrint(htmlContent, title) {
    if (!title) {
        title = 'Print';
    }
    
    if (!htmlContent) {
        console.error('browserPrint: No HTML content provided');
        alert('Tidak ada konten untuk dicetak');
        return;
    }
    
    var printWindow = window.open('', '', 'width=800,height=600');
    
    if (!printWindow) {
        alert('Popup diblokir. Mohon izinkan popup untuk mencetak.');
        return;
    }
    
    var htmlDoc = '<!DOCTYPE html>' +
        '<html>' +
        '<head>' +
        '<meta charset="UTF-8">' +
        '<title>' + title + '</title>' +
        '<style>' +
        'body { margin: 20px; font-family: Arial, sans-serif; }' +
        '@media print { body { margin: 10px; } }' +
        '</style>' +
        '</head>' +
        '<body>' +
        htmlContent +
        '</body>' +
        '</html>';
    
    printWindow.document.write(htmlDoc);
    printWindow.document.close();
    
    if (printWindow.focus) {
        printWindow.focus();
    }
    
    if (printWindow.print) {
        printWindow.print();
    }
    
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
function printPage(options) {
    if (!options) options = {};
    
    // Find printable content
    var printContainer = document.querySelector('.print-container');
    var contentToPrint = printContainer || document.body;
    
    if (!contentToPrint) {
        alert('Konten untuk dicetak tidak ditemukan!');
        return;
    }
    
    // Build HTML with styles
    var htmlContent = '<!DOCTYPE html>' +
        '<html>' +
        '<head>' +
        '<meta charset="UTF-8">' +
        '<title>' + (options.title || 'Laporan') + '</title>' +
        '<style>' +
        'body { font-family: Arial, sans-serif; margin: 20px; }' +
        'h2 { text-align: center; margin-bottom: 10px; }' +
        'p { margin-bottom: 15px; }' +
        'table { width: 100%; border-collapse: collapse; margin-top: 10px; }' +
        'th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }' +
        'th { background-color: #f2f2f2; font-weight: bold; }' +
        'tfoot td { font-weight: bold; background-color: #f9f9f9; }' +
        '.text-center { text-align: center; }' +
        '.text-right { text-align: right; }' +
        '@media print { body { margin: 10px; } .no-print { display: none !important; } }' +
        '</style>' +
        '</head>' +
        '<body>' +
        contentToPrint.innerHTML +
        '</body>' +
        '</html>';
    
    var printerConfig = window.PRINTER_CONFIG || {};
    var printerName = options.printerName || printerConfig.printerName || '';
    var printerType = printerConfig.printerType || 'large';

    if (typeof PrintServiceClient !== 'undefined' && (options.docRef || options.nomorStruk || options.docData)) {
        PrintServiceClient.printDocument({
            docType: options.docType || 'receipt',
            docRef: options.docRef || options.nomorStruk || '',
            docData: options.docData || null,
            printerName: printerName,
            htmlContent: htmlContent,
            allowBrowserFallback: options.allowBrowserFallback !== false
        })
        .then(function(response) {
            if (response && (response.success || response.status === 'success')) {
                if (!options.silent) {
                    alert(response.message || 'Dokumen berhasil dicetak!');
                }
                if (typeof options.onSuccess === 'function') {
                    options.onSuccess(response);
                }
            } else if (!options.strictBluetooth) {
                qzPrint(htmlContent, options);
            } else {
                alert((response && response.error) || 'Gagal mencetak dokumen.');
            }
        })
        .catch(function() {
            qzPrint(htmlContent, options);
        });
    } else if (typeof PrintServiceClient !== 'undefined' && printerName && htmlContent) {
        PrintServiceClient.sendToPrinter({
            printerName: printerName,
            htmlContent: htmlContent,
            printerType: printerType,
            allowBrowserFallback: true
        }).then(function(response) {
            if (response && (response.success || response.status === 'success')) {
                if (typeof options.onSuccess === 'function') options.onSuccess(response);
            } else {
                qzPrint(htmlContent, options);
            }
        }).catch(function() {
            qzPrint(htmlContent, options);
        });
    } else {
        qzPrint(htmlContent, options);
    }
}

/**
 * Print receipt (thermal printer optimized)
 * 
 * @param {string} htmlContent - Receipt HTML content
 * @param {object} options - Print options
 */
function printReceipt(htmlContent, options) {
    if (!options) options = {};
    
    var receiptHtml = '<!DOCTYPE html>' +
        '<html>' +
        '<head>' +
        '<meta charset="UTF-8">' +
        '<title>' + (options.title || 'Receipt') + '</title>' +
        '<style>' +
        'body { margin: 0; padding: 5px; font-family: "Courier New", monospace; font-size: 12px; }' +
        '@media print { body { padding: 0; } }' +
        '</style>' +
        '</head>' +
        '<body>' +
        htmlContent +
        '</body>' +
        '</html>';
    
    var printOptions = {};
    for (var key in options) {
        printOptions[key] = options[key];
    }
    if (printOptions.silent === undefined) {
        printOptions.silent = false;
    }
    
    qzPrint(receiptHtml, printOptions);
}
