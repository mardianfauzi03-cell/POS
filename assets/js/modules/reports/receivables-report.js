/* Receivables Report JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    window.printReceivablesReport = function() {
        console.log('[printReceivablesReport] Function called');

        var reportContent = document.querySelector('.print-container');
        if (!reportContent) {
            alert('Konten laporan tidak ditemukan!');
            return;
        }

        if (typeof window.buildReportPrintHtmlSimple !== 'function') {
            alert('Fitur cetak belum siap. Silakan muat ulang halaman.');
            return;
        }

        var printableClone = reportContent.cloneNode(true);
        printableClone.querySelectorAll('.no-print').forEach(function(el) {
            el.remove();
        });

        var htmlContent = window.buildReportPrintHtmlSimple(
            'Laporan Piutang',
            printConfig.cssUrl || '',
            printConfig.paperWidth || '210mm',
            printConfig.pageMargin || '10mm',
            printConfig.bodyFontSize || '12px',
            printConfig.tableFontSize || '11px',
            'report-print-window',
            printableClone.innerHTML
        );

        showBrowserPrintPreview(htmlContent);
    };

    document.addEventListener('DOMContentLoaded', function() {
        bindPrintButton();
        bindFilterCardClickStop();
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

        var configElement = document.getElementById('receivables-report-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak receivables report:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-receivables-report');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printReceivablesReport();
        });
    }

    function bindFilterCardClickStop() {
        var filterCard = document.querySelector('.filter-card');
        if (!filterCard) {
            return;
        }

        filterCard.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    }

    function showBrowserPrintPreview(htmlContent) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Piutang').then(function(success) {
                if (!success) {
                    alert('Gagal memproses cetak laporan. Silakan coba lagi.');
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

        // Fallback: Listen for when print dialog is about to close
        setTimeout(function() {
            printWindow.focus();
            printWindow.print();
        }, 250);
    }
})();
