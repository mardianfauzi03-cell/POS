/* Slip Keuangan JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    window.printReportContent = function(options) {
        var safeOptions = options || {};
        var title = safeOptions.title || 'Laporan';

        console.log('[printReportContent] Function called', safeOptions);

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
            title,
            printConfig.cssUrl || '',
            printConfig.paperWidth || '210mm',
            printConfig.pageMargin || '10mm',
            printConfig.bodyFontSize || '12px',
            printConfig.tableFontSize || '11px',
            'report-print-window',
            reportContent.innerHTML
        );

        showBrowserPrintPreview(htmlContent, title);
    };

    document.addEventListener('DOMContentLoaded', function() {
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

        var configElement = document.getElementById('slip-keuangan-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak slip keuangan:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-slip-keuangan');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printReportContent({ title: 'Slip Keuangan' });
        });
    }

    function showBrowserPrintPreview(htmlContent, title) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, title || 'Slip Keuangan').then(function(success) {
                if (!success) {
                    alert('Gagal memproses cetak slip. Silakan coba lagi.');
                }
            });
            return;
        }

        // Create a temporary window for printing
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
