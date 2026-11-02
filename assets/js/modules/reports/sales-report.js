/* Sales Report JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    window.printReport = function() {
        var printContent = document.querySelector('.print-container');
        if (!printContent) {
            alert('Konten laporan tidak ditemukan!');
            return;
        }

        if (typeof window.buildReportPrintHtmlSimple !== 'function') {
            alert('Fitur cetak belum siap. Silakan muat ulang halaman.');
            return;
        }

        var htmlContent = window.buildReportPrintHtmlSimple(
            'Laporan Penjualan',
            printConfig.cssUrl || '',
            printConfig.paperWidth || '210mm',
            printConfig.pageMargin || '10mm',
            printConfig.bodyFontSize || '12px',
            printConfig.tableFontSize || '11px',
            'report-print-window',
            printContent.innerHTML
        );

        showBrowserPrintPreview(htmlContent);
    };

    document.addEventListener('DOMContentLoaded', function() {
        console.log('Sales Report loaded');
        bindPrintButton();
        initSalesReportFilters();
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

        var configElement = document.getElementById('sales-report-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak sales report:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-sales-report');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printReport();
        });
    }

    function initSalesReportFilters() {
        var searchInput = document.getElementById('searchInput');
        if (!searchInput) {
            return;
        }

        searchInput.addEventListener('input', function() {
            var searchTerm = (searchInput.value || '').toLowerCase();
            var tableRows = document.querySelectorAll('.table tbody tr');

            tableRows.forEach(function(row) {
                var text = (row.textContent || '').toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }

    function showBrowserPrintPreview(htmlContent) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Penjualan').then(function(success) {
                if (!success) {
                    // Fallback ke print window dengan auto-close
                    console.warn('[sales-report] Popup/iframe print gagal, fallback ke window.print()');
                    printWithAutoClose(htmlContent);
                }
            });
            return;
        }

        // Fallback langsung jika printHtmlWithKiosk tidak tersedia
        console.warn('[sales-report] printHtmlWithKiosk tidak tersedia, gunakan window.print()');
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
