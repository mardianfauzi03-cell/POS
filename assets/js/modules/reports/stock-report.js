/* Stock Report JavaScript */
(function() {
    'use strict';

    var printConfig = getPrintConfig();

    window.PRINTER_CONFIG = {
        printerName: printConfig.printerName || '',
        printerType: printConfig.printerType || ''
    };

    // Helper format rupiah
    function formatRupiah(number) {
        return 'Rp ' + Number(number || 0).toLocaleString('id-ID');
    }

    // Modal Detail Produk Stok
    window.openStockDetailModal = function(element) {
        if (!element) return;

        var nama = element.getAttribute('data-nama') || '-';
        var kode = element.getAttribute('data-kode') || '-';
        var barcode = element.getAttribute('data-barcode') || '-';
        var kategori = element.getAttribute('data-kategori') || '-';
        var satuan = element.getAttribute('data-satuan') || 'pcs';
        var stok = parseFloat(element.getAttribute('data-stok') || '0');
        var hargaBeli = parseFloat(element.getAttribute('data-harga-beli') || '0');
        var hargaJual = parseFloat(element.getAttribute('data-harga-jual') || '0');
        var statusSlug = element.getAttribute('data-status') || 'tersedia';
        var statusLabel = element.getAttribute('data-status-label') || 'Tersedia';
        var pricePerKg = element.getAttribute('data-price-per-kg') || '-';

        // Hitung akumulasi & margin
        var marginUnit = hargaJual - hargaBeli;
        var marginPct = (hargaBeli > 0) ? ((marginUnit / hargaBeli) * 100).toFixed(1) : 0;
        var totalModal = stok * hargaBeli;
        var potensiOmset = stok * hargaJual;
        var potensiLaba = potensiOmset - totalModal;

        // Ambil inisial dari avatar elemen jika ada
        var avatarSource = element.querySelector('.prod-avatar');
        var initials = avatarSource ? avatarSource.textContent.trim() : (nama.length >= 2 ? nama.substring(0, 2) : 'PR');

        // Isi elemen modal
        var elAvatar = document.getElementById('stockModalAvatar');
        var elTitle = document.getElementById('stockModalTitle');
        var elStatus = document.getElementById('stockModalStatusBadge');
        var elSatuan = document.getElementById('stockModalSatuan');
        var elKode = document.getElementById('stockModalKode');
        var elBarcode = document.getElementById('stockModalBarcode');
        var elKategori = document.getElementById('stockModalKategori');
        var elPerKg = document.getElementById('stockModalPerKg');
        var elStok = document.getElementById('stockModalStok');
        var elStokSub = document.getElementById('stockModalStokSub');
        var elHargaJual = document.getElementById('stockModalHargaJual');
        var elHargaBeli = document.getElementById('stockModalHargaBeli');
        var elMargin = document.getElementById('stockModalMargin');
        var elTotalModal = document.getElementById('stockModalTotalModal');
        var elPotensiOmset = document.getElementById('stockModalPotensiOmset');
        var elPotensiLaba = document.getElementById('stockModalPotensiLaba');

        if (elAvatar) elAvatar.textContent = initials;
        if (elTitle) elTitle.textContent = nama;
        if (elSatuan) elSatuan.textContent = 'Satuan: ' + satuan;

        if (elStatus) {
            elStatus.textContent = statusLabel;
            elStatus.className = 'stock-badge-status badge-status-' + statusSlug;
        }

        if (elKode) elKode.textContent = kode;
        if (elBarcode) elBarcode.textContent = (barcode && barcode !== '-') ? barcode : '(Tidak ada barcode)';
        if (elKategori) elKategori.textContent = kategori;
        if (elPerKg) elPerKg.textContent = pricePerKg !== '' ? pricePerKg : '-';

        var stokMulti = (element.getAttribute('data-stok-multisatuan') || '').trim();
        var stokMultiSub = (element.getAttribute('data-stok-multisatuan-sub') || '').trim();
        var stokFormatted = stokMulti !== ''
            ? stokMulti
            : (Number(stok).toLocaleString('id-ID', { maximumFractionDigits: 3 }) + ' ' + satuan);
        if (elStok) elStok.textContent = stokFormatted;
        if (elStokSub) {
            if (stokMultiSub !== '') {
                elStokSub.textContent = stokMultiSub;
                elStokSub.style.display = 'block';
            } else {
                elStokSub.textContent = '';
                elStokSub.style.display = 'none';
            }
        }
        if (elHargaJual) elHargaJual.textContent = formatRupiah(hargaJual);
        if (elHargaBeli) elHargaBeli.textContent = formatRupiah(hargaBeli);

        if (elMargin) {
            var sign = marginUnit >= 0 ? '+' : '';
            elMargin.textContent = formatRupiah(marginUnit) + ' (' + sign + marginPct + '%)';
            elMargin.className = 'stat-highlight-value ' + (marginUnit >= 0 ? 'text-success' : 'text-danger');
        }

        if (elTotalModal) elTotalModal.textContent = formatRupiah(totalModal);
        if (elPotensiOmset) elPotensiOmset.textContent = formatRupiah(potensiOmset);
        if (elPotensiLaba) elPotensiLaba.textContent = formatRupiah(potensiLaba);

        // Buka modal via Bootstrap
        var modalEl = document.getElementById('modalStockDetail');
        if (modalEl && typeof bootstrap !== 'undefined') {
            var modalObj = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalObj.show();
        }
    };

    // Filter & Search Mobile Live
    window._currentStockSearch = '';
    window._currentStockFilter = 'all';

    window.handleStockSearch = function(query) {
        window._currentStockSearch = (query || '').toLowerCase().trim();
        window.applyStockFilter();
    };

    window.clearStockSearch = function() {
        var searchInput = document.getElementById('mobileStockSearch');
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        window._currentStockSearch = '';
        window.applyStockFilter();
    };

    window.handleStockFilter = function(filterVal, btnElement) {
        window._currentStockFilter = (filterVal || 'all').toLowerCase().trim();

        var pills = document.querySelectorAll('#mobileStockPills .mobile-pill');
        pills.forEach(function(pill) {
            pill.classList.remove('active');
        });
        if (btnElement) {
            btnElement.classList.add('active');
        }

        window.applyStockFilter();
    };

    window.applyStockFilter = function() {
        var searchLower = window._currentStockSearch || '';
        var filter = window._currentStockFilter || 'all';
        var items = document.querySelectorAll('#mobileStockList .mobile-prod-item');
        var emptyState = document.getElementById('mobileStockEmptyState');
        var btnClear = document.getElementById('btnClearStockSearch');

        if (btnClear) {
            btnClear.style.display = searchLower.length > 0 ? 'block' : 'none';
        }

        var visibleCount = 0;
        items.forEach(function(item) {
            var nama = (item.getAttribute('data-nama') || '').toLowerCase();
            var status = (item.getAttribute('data-status') || '').toLowerCase();

            var matchSearch = !searchLower || (nama.indexOf(searchLower) !== -1);
            var matchFilter = (filter === 'all') || (status === filter);

            if (matchSearch && matchFilter) {
                item.style.setProperty('display', 'flex', 'important');
                visibleCount++;
            } else {
                item.style.setProperty('display', 'none', 'important');
            }
        });

        if (emptyState) {
            emptyState.style.setProperty('display', (visibleCount === 0) ? 'block' : 'none', 'important');
        }
    };

    function initMobileStockFilter() {
        var searchInput = document.getElementById('mobileStockSearch');
        var btnClear = document.getElementById('btnClearStockSearch');
        var pills = document.querySelectorAll('#mobileStockPills .mobile-pill');

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                window.handleStockSearch(this.value);
            });
            searchInput.addEventListener('keyup', function(e) {
                if (e.key === 'Escape') {
                    window.clearStockSearch();
                }
            });
        }

        if (btnClear) {
            btnClear.addEventListener('click', function() {
                window.clearStockSearch();
            });
        }

        pills.forEach(function(pill) {
            pill.addEventListener('click', function() {
                var filterVal = this.getAttribute('data-filter') || 'all';
                window.handleStockFilter(filterVal, this);
            });
        });
    }

    // Expose globally because the page can trigger print from HTML/UI handlers.
    window.printStockReport = function() {
        console.log('[printStockReport] Function called');

        var reportContent = document.querySelector('.print-container');
        if (!reportContent) {
            alert('Konten laporan tidak ditemukan!');
            return;
        }

        if (typeof window.buildReportPrintHtmlSimple !== 'function') {
            alert('Fitur cetak belum siap. Silakan muat ulang halaman.');
            return;
        }

        var printContent = reportContent.cloneNode(true);
        var hiddenPrintColumns = printContent.querySelectorAll('.hide-in-print');
        hiddenPrintColumns.forEach(function(node) {
            node.remove();
        });

        var htmlContent = window.buildReportPrintHtmlSimple(
            'Laporan Stok',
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

    function initAll() {
        console.log('Stock Report loaded');
        highlightLowStock();
        bindPrintButton();
        initMobileStockFilter();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }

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

        var configElement = document.getElementById('stock-report-print-config');
        if (!configElement) {
            return defaultConfig;
        }

        try {
            var parsed = JSON.parse(configElement.textContent || '{}');
            return Object.assign(defaultConfig, parsed);
        } catch (error) {
            console.error('Gagal membaca konfigurasi cetak stock report:', error);
            return defaultConfig;
        }
    }

    function bindPrintButton() {
        var button = document.getElementById('btn-print-stock-report');
        if (!button) {
            return;
        }

        button.addEventListener('click', function() {
            window.printStockReport();
        });
    }

    function showBrowserPrintPreview(htmlContent) {
        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Stok').then(function(success) {
                if (!success) {
                    console.warn('[stock-report] Popup/iframe print gagal, fallback ke window.print()');
                    printWithAutoClose(htmlContent);
                }
            });
            return;
        }

        console.warn('[stock-report] printHtmlWithKiosk tidak tersedia, gunakan window.print()');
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

        printWindow.onafterprint = function() {
            printWindow.close();
        };

        setTimeout(function() {
            printWindow.focus();
            printWindow.print();
        }, 250);
    }
    
    function highlightLowStock() {
        const rows = document.querySelectorAll('.print-container tbody tr');
        rows.forEach(function(row) {
            const stockCell = row.cells[4];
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
