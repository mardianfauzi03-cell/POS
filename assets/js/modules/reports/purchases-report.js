/* Purchases Report JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    window.printPurchasesReport = function() {
        console.log('[printPurchasesReport] Function called');

        var reportContent = document.querySelector('.print-container');
        if (!reportContent) {
            alert('Konten laporan tidak ditemukan!');
            return;
        }

        if (typeof window.buildReportPrintHtmlSimple !== 'function') {
            alert('Fitur cetak belum siap. Silakan muat ulang halaman.');
            return;
        }

        var htmlContent = window.buildReportPrintHtmlSimple(
            'Laporan Pembelian',
            printConfig.cssUrl || '',
            printConfig.paperWidth || '210mm',
            printConfig.pageMargin || '10mm',
            printConfig.bodyFontSize || '12px',
            printConfig.tableFontSize || '11px',
            'report-print-window',
            reportContent.innerHTML
        );

        showBrowserPrintPreview(htmlContent);
    };
    
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Purchases Report loaded');
        bindPrintButton();
    });

    function getPrintConfig() {
        var defaultConfig = {
            settingKey: '',
            printerName: '',
            printerType: '',
            cssUrl: '',
            paperWidth: '210mm',
            pageMargin: '10mm',
            bodyFontSize: '12px',
            tableFontSize: '11px'
        };

        var configElement = document.getElementById('purchases-report-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak purchases report:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-purchases-report');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printPurchasesReport();
        });
    }

    function showBrowserPrintPreview(htmlContent) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Pembelian').then(function(success) {
                if (!success) {
                    // Fallback ke print window dengan auto-close
                    console.warn('[purchases-report] Popup/iframe print gagal, fallback ke window.print()');
                    printWithAutoClose(htmlContent);
                }
            });
            return;
        }

        // Fallback langsung jika printHtmlWithKiosk tidak tersedia
        console.warn('[purchases-report] printHtmlWithKiosk tidak tersedia, gunakan window.print()');
        printWithAutoClose(htmlContent);
    }

    function printWithAutoClose(htmlContent) {
        var printWindow = window.open('', 'report-print-window');
        if (!printWindow) {
            alert('Popup print window terblokir. Silakan izinkan popup di browser.');
            return;
        }

        printWindow.document.write(htmlContent);
        printWindow.document.close();

        // Auto-close after print dialog completes
        printWindow.onafterprint = function() {
            printWindow.close();
        };

        // Trigger print dialog
        setTimeout(function() {
            printWindow.focus();
            printWindow.print();
        }, 250);
    }
    
})();
