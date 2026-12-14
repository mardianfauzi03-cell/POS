/**
 * ============================================================================
 * REPRINT STRUK PENJUALAN - JAVASCRIPT LOGIC
 * File: assets/js/modules/reports/transaction-detail-report.js
 * Page: modules/reports/transaction_detail_report.php
 * 
 * ============================================================================
 * DOKUMENTASI LENGKAP UNTUK CUSTOMIZATION
 * ============================================================================
 * 
 * ARCHITECTURE:
 * - Menggunakan popup window (bukan modal)
 * - Direct fetch ke API: utils/get_receipt_by_nomor_struk.php
 * - Inject CSS: assets/css/print-transaction.css ke popup
 * - Reuse styling dengan main print menu (100% match)
 * 
 * ALUR KERJA:
 * 1. User klik tombol reprint (class="btn-reprint", data-nomor-struk="...")
 * 2. handleReprint() dipanggil dengan nomor struk
 * 3. Fetch receipt data dari API
 * 4. buildReceiptHTML() mengkonversi data menjadi HTML struk
 * 5. printReceipt() membuka popup window + inject CSS + print
 * 6. Browser print dialog muncul
 * 
 * ============================================================================
 * FUNCTIONS & CUSTOMIZATION
 * ============================================================================
 * 
 * FUNCTION: setupReprintListeners()
 *   Purpose: Attach event listener ke semua tombol reprint
 *   Lokasi: DOMContentLoaded event
 *   Selector: .btn-reprint
 *   Trigger: onclick → handleReprint(nomor_struk)
 *   CUSTOM: Jika tombol class berbeda, ubah selector di querySelectorAll()
 * 
 * FUNCTION: handleReprint(nomorStruk)
 *   Purpose: Handle reprint button click
 *   Action: 
 *     1. Fetch receipt data dari API
 *     2. Parse JSON response
 *     3. Pass ke printReceipt() jika sukses
 *   Error handling: Alert jika gagal
 *   CUSTOM: Ubah fetch URL jika API path berubah
 * 
 * FUNCTION: buildReceiptHTML(receiptData)
 *   Purpose: Build receipt HTML structure
 *   Input: receiptData object dari API
 *   Output: HTML string dengan receipt styling
 *   
 *   CUSTOM - STORE SETTINGS (Default values):
 *     nama_toko: 'POS Toko Beras'
 *     alamat_toko: ''
 *     no_tlp_toko: ''
 *     footer_struk: 'Terima Kasih Atas Kunjungannya'
 *   
 *   Source: Fetch dari utils/get_store_settings.php
 *   Fallback: Gunakan default jika fetch gagal
 *   
 *   CUSTOM - ITEM FORMAT:
 *     Row 1: Nama produk (uppercase) + satuan
 *     Row 2: Qty + Harga (Rp format)
 *     Separator: dashed line antar item
 *     EDIT: Ubah template di bagian itemsHTML forEach loop
 *   
 *   CUSTOM - PAYMENT STATUS:
 *     Kondisi: if metode_pembayaran === 'piutang'
 *     Display: 'piutang' atau 'cash'
 *     EDIT: Ubah condition jika ada payment method baru
 *   
 *   CUSTOM - ROUNDING CALCULATION:
 *     Sumber: settings.mode_pembulatan
 *     Formula: Math.ceil(totalAmount / pembagi) * pembagi
 *     EDIT: Ubah formula di bagian rounding calculation
 * 
 * FUNCTION: printReceipt(receiptData)
 *   Purpose: Open popup + write receipt HTML + trigger print
 *   Action:
 *     1. Build full HTML document dengan DOCTYPE
 *     2. Link print-transaction.css ke popup
 *     3. Inject receipt HTML
 *     4. Auto-trigger window.print() setelah 500ms load
 *     5. Popup window autoclose setelah print dialog ditutup
 *   
 *   CUSTOM - POPUP SIZE:
 *     window.open('', 'PrintReceipt', 'width=400,height=600')
 *     width: 400px (preview window width)
 *     height: 600px (preview window height)
 *     EDIT: Ubah nilai jika popup terlalu kecil/besar
 *   
 *   CUSTOM - AUTO PRINT DELAY:
 *     setTimeout(..., 500)
 *     500ms = delay sebelum print dialog muncul
 *     EDIT: Ubah jika print dialog terlalu cepat/lambat
 *     Tipis: 300ms, Normal: 500ms, Lambat: 1000ms
 *   
 *   CSS LINK:
 *     href="../../assets/css/print-transaction.css"
 *     PENTING: Path harus relative dari popup (baseURL = halaman laporannya)
 *     EDIT: Ubah path jika struktur folder berubah
 * 
 * ============================================================================
 * DATA FLOW & API INTEGRATION
 * ============================================================================
 * 
 * API ENDPOINT: utils/get_receipt_by_nomor_struk.php
 *   Method: GET
 *   Parameter: nomor_struk (URL encoded)
 *   Response: JSON object dengan:
 *     {
 *       nomor_struk: "STR202403110001",
 *       tanggal_transaksi: "2026-03-11 14:30:00",
 *       metode_pembayaran: "cash",
 *       nama_kasir: "Budi",
 *       nama_pelanggan: "Andi",
 *       items: [
 *         {
 *           nama_produk: "Beras Premium",
 *           satuan_digunakan: "kg",
 *           jumlah: 5,
 *           diskon: 0,
 *           subtotal: 50000,
 *           harga_jual: 10000
 *         }
 *       ],
 *       error: null (jika ada error, berisi pesan error)
 *     }
 *   CUSTOM: Jika API response berubah, update parsing di handleReprint()
 *   CUSTOM: Jika field baru ditambah, update di buildReceiptHTML()
 * 
 * STORE SETTINGS: utils/get_store_settings.php
 *   Method: GET
 *   Response: JSON object dengan store configuration
 *   Digunakan di: buildReceiptHTML() untuk nama toko, alamat, footer
 *   CUSTOM: Jika setting field baru ditambah, update di buildReceiptHTML()
 * 
 * ============================================================================
 * STYLING & CSS CUSTOMIZATION
 * ============================================================================
 * 
 * CSS CLASS STRUCTURE (generated by buildReceiptHTML):
 *   receipt-container     - Main wrapper (53mm thermal printer width)
 *   receipt-header        - Store info (nama, alamat, telp)
 *   receipt-info          - Transaction info (struk, tanggal, kasir, pelanggan, status)
 *   receipt-table         - Product items list
 *   receipt-total         - Total & rounding calculation
 *   receipt-footer        - Thank you message + timestamp
 * 
 * CSS untuk styling didefinisikan di: assets/css/print-transaction.css
 * 
 * SCREEN PREVIEW (di browser):
 *   - Selector: #receiptPreview (tanpa @media print)
 *   - Font: 8px (larger untuk preview)
 *   - Width: 230px (approximate 58mm thermal printer width)
 * 
 * PRINT OUTPUT (di printer thermal):
 *   - Selector: penggunaan @media print
 *   - Font: 7px (optimal untuk 58mm thermal)
 *   - Width: 58mm (atau 53mm jika terpotong)
 * 
 * UNTUK CUSTOMIZE:
 *   1. Font size → Edit @media print di print-transaction.css
 *   2. Paper width → Edit width property di print-transaction.css
 *   3. Item format → Edit itemsHTML template di buildReceiptHTML()
 *   4. Popup size → Edit window.open() di printReceipt()
 * 
 * ============================================================================
 * TROUBLESHOOTING
 * ============================================================================
 * 
 * MASALAH: Popup tidak buka
 *   SOLUSI: Popup blocked oleh browser
 *   FIX: Buka browser settings, allow popups untuk domain ini
 * 
 * MASALAH: Nama toko/alamat tidak terbaca
 *   SOLUSI: get_store_settings.php tidak return data
 *   FIX: Cek database pengaturan table, pastikan id=1
 *   DEBUG: Buka console (F12) → lihat error message
 * 
 * MASALAH: Struk terpotong saat cetak
 *   SOLUSI: Paper width terlalu besar untuk printer thermal
 *   FIX: Di print-transaction.css, ubah width: 58mm → 53mm
 * 
 * MASALAH: Font terlalu besar/kecil
 *   SOLUSI: Font size tidak match dengan printer
 *   FIX: Di print-transaction.css @media print, ubah font-size
 * 
 * MASALAH: Print dialog tidak muncul otomatis
 *   SOLUSI: Page load delay terlalu pendek
 *   FIX: Di printReceipt(), ubah setTimeout delay dari 500ms ke 1000ms
 * 
 * DEBUG TIP: Buka browser console (F12) → F10 untuk source debugging
 * 
 * ============================================================================
 * FILES TERKAIT
 * ============================================================================
 * 
 * - assets/css/print-transaction.css
 *   (Styling untuk receipt preview & print output)
 * 
 * - modules/reports/transaction_detail_report.php
 *   (HTML page yang meload JS ini, contains report table)
 * 
 * - utils/get_receipt_by_nomor_struk.php
 *   (API endpoint untuk fetch receipt data by nomor struk)
 * 
 * - utils/get_store_settings.php
 *   (API endpoint untuk fetch store settings)
 * 
 * - modules/sales/print_transaction.php
 *   (Reference: main print menu, uses same CSS structure)
 * 
 * ============================================================================
 */

(function() {
    'use strict';
    
    let storeSettings = {};

    document.addEventListener('DOMContentLoaded', function() {
        // Load store settings
        fetch('../../utils/get_store_settings.php')
            .then(r => r.json())
            .then(data => {
                storeSettings = data || {};
            })
            .catch(err => console.error('Error fetching store settings:', err));

        // Setup reprint button listeners
        setupReprintListeners();

        // Setup 3-level mobile drilldown (Tanggal -> No Struk -> Preview Struk & Share WA)
        setupMobileDrilldown();
    });

    window.reprintTransactionByNomorStruk = handleReprint;

    function setupReprintListeners() {
        document.querySelectorAll('.btn-reprint').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const nomorStruk = this.getAttribute('data-nomor-struk');
                if (nomorStruk) {
                    handleReprint(nomorStruk, this);
                }
            });
        });
    }

    function showReprintToast(message, tone) {
        const box = document.getElementById('tdReprintStatusBox');
        if (!box) {
            alert(message);
            return;
        }
        box.className = 'alert alert-' + (tone || 'info') + ' shadow-sm mb-0 py-2 px-3 small fw-semibold';
        box.textContent = message;
        box.style.display = 'block';
        clearTimeout(window.__tdReprintToastTimer);
        window.__tdReprintToastTimer = setTimeout(() => {
            box.style.display = 'none';
        }, 4500);
    }

    function handleReprint(nomorStruk, triggerBtn) {
        console.log('Reprint transaksi:', nomorStruk);
        const printCfg = window.TD_PRINT_CONFIG || { print_mode: 'auto', android_print_strategy: 'server_bridge' };

        // Cetak langsung tanpa dialog print lewat PrintServiceClient (sama seperti Transaksi Penjualan)
        if (typeof window.PrintServiceClient !== 'undefined' &&
            !(printCfg.print_mode === 'manual' && printCfg.android_print_strategy === 'browser_fallback')) {
            showReprintToast('Mengirim struk ' + nomorStruk + ' ke printer...', 'info');

            const printFn = (typeof window.PrintServiceClient.printDocument === 'function')
                ? () => window.PrintServiceClient.printDocument({
                    docType: 'reprint',
                    docRef: nomorStruk,
                    triggerButton: triggerBtn || null,
                    confirmUncertain: true
                })
                : () => window.PrintServiceClient.printReceiptJob(nomorStruk, { jobType: 'reprint' });

            printFn().then(res => {
                if (res && res.duplicate_blocked) return;
                if (res && res.success) {
                    showReprintToast(res.message || ('Struk ' + nomorStruk + ' berhasil dicetak.'), 'success');
                } else if (res && (res.uncertain || res.status === 'uncertain')) {
                    showReprintToast('⚠️ Status cetak belum pasti: ' + (res.error || 'Periksa struk fisik sebelum mengulang cetak.'), 'warning');
                } else {
                    const errTxt = (res && res.error) ? res.error : 'Printer sedang offline atau tidak ditemukan.';
                    showReprintToast('Gagal cetak: ' + errTxt, 'danger');
                }
            }).catch(err => {
                showReprintToast('Gagal cetak: ' + (err && err.message ? err.message : 'Koneksi printer bermasalah'), 'danger');
            });
            return;
        }

        // Fallback dialog browser hanya bila mode manual + browser_fallback eksplisit dipilih di Pengaturan
        fetch(`../../modules/sales/sales.php?get_receipt=1&nomor_struk=${encodeURIComponent(nomorStruk)}`)
            .then(r => {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }
                return r.text();
            })
            .then(receiptHTML => {
                if (!receiptHTML || receiptHTML.indexOf('Struk tidak ditemukan!') !== -1 || receiptHTML.indexOf('receipt-paper-box') === -1) {
                    alert('Struk tidak ditemukan!');
                    return;
                }
                printSalesReceiptHtml(receiptHTML, nomorStruk);
            })
            .catch(err => {
                console.error('Error:', err);
                alert('Gagal memuat data struk');
            });
    }

    function printSalesReceiptHtml(receiptHTML, nomorStruk) {
        const cfg = window.SALES_PRINTER_CONFIG || {};
        const cssHref = cfg.salesPrintCssUrl || '../../assets/css/print/sales-print.css';
        const paperWidth = cfg.paperWidth || ((cfg.paperSize || '58') + 'mm');
        const dynamicPrinterCss = cfg.dynamicPrinterCss || '';
        const dynamicFontCss = cfg.dynamicFontCss || '';

        const fullHTML = `
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Reprint Struk - ${String(nomorStruk || '')}</title>
                <link rel="stylesheet" href="${cssHref}">
                <style>
                    :root { --paper-width: ${paperWidth}; }
                    ${dynamicPrinterCss}
                    ${dynamicFontCss}
                </style>
            </head>
            <body class="sales-print-preview">
                <button class="close-btn" onclick="window.close()">✕ Tutup</button>
                <button class="print-btn" onclick="window.print();">🖨 Cetak</button>
                <div class="receipt-container">
                    ${receiptHTML}
                </div>
                <script>
                    window.addEventListener('load', function() {
                        setTimeout(function() {
                            window.focus();
                            window.print();
                        }, 350);
                    });
                    window.onafterprint = function() {
                        try { window.close(); } catch (e) {}
                    };
                <\/script>
            </body>
            </html>
        `;

        const printWindow = window.open('', 'PrintReceipt', 'width=450,height=650');
        if (printWindow) {
            printWindow.document.open();
            printWindow.document.write(fullHTML);
            printWindow.document.close();
            printWindow.focus();
        } else {
            alert('Popup window blocked. Please allow popups in browser settings.');
        }
    }

    function buildReceiptHTML(receiptData) {
        const settings = storeSettings || {
            nama_toko: 'POS Toko Beras',
            alamat_toko: '',
            no_tlp_toko: '',
            footer_struk: 'Terima Kasih Atas Kunjungannya'
        };

        // Build items
        let itemsHTML = '';
        let totalAmount = 0;
        let totalDiscount = 0;

        if (receiptData.items && Array.isArray(receiptData.items)) {
            receiptData.items.forEach(item => {
                const satuanDisplay = item.satuan_digunakan ? ` (${item.satuan_digunakan})` : '';
                const itemDiscount = parseFloat(item.diskon || 0);
                const itemSubtotal = parseFloat(item.subtotal || 0);
                const itemGross = itemSubtotal + itemDiscount;
                
                itemsHTML += `
                    <tr>
                        <td colspan="3" style="font-weight:bold; border-bottom:1px dashed #000; padding-top:4px; padding-bottom:4px;">${item.nama_produk.toUpperCase()}${satuanDisplay}</td>
                    </tr>
                    <tr>
                        <td style="width:60%; padding-top:2px; padding-bottom:6px;">Qty: ${item.jumlah}</td>
                        <td style="width:40%; text-align:right; font-weight:bold; padding-top:2px; padding-bottom:6px;">Rp ${parseInt(itemGross).toLocaleString('id-ID')}</td>
                    </tr>
                `;
                
                totalAmount += parseInt(itemSubtotal);
                totalDiscount += parseInt(itemDiscount);
            });
        }

        // Format date
        const date = new Date(receiptData.tanggal_transaksi || new Date());
        const formattedDate = date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
        const statusPembayaran = (receiptData.metode_pembayaran || '').toLowerCase() === 'piutang' ? 'piutang' : 'cash';

        // Get biaya ongkir
        const biayaOngkir = parseInt(receiptData.biaya_ongkir || 0);
        
        // Rounding calculation
        const pembagi = settings.mode_pembulatan && !isNaN(parseInt(settings.mode_pembulatan, 10))
            ? parseInt(settings.mode_pembulatan, 10)
            : 0;
        const totalBeforeRounding = totalAmount + biayaOngkir;
        const totalRounded = pembagi > 0 ? Math.ceil(totalBeforeRounding / pembagi) * pembagi : totalBeforeRounding;
        const roundingAmount = totalRounded - totalBeforeRounding;

        const ongkirHTML = biayaOngkir > 0 ? `
                    <div style="display:flex; justify-content:space-between; margin-top:3px; padding-top:2px;">
                        <span>Ongkos Kirim</span>
                        <span>+ Rp ${biayaOngkir.toLocaleString('id-ID')}</span>
                    </div>
        ` : '';
        
        const roundingHTML = roundingAmount > 0 ? `
                    <div style="display:flex; justify-content:space-between; margin-top:3px; padding-top:2px;">
                        <span>Pembulatan</span>
                        <span>Rp ${roundingAmount.toLocaleString('id-ID')}</span>
                    </div>
        ` : '';
        
        const totalAkhirHTML = `
                    <div style="display:flex; justify-content:space-between; margin-top:3px; padding-top:3px; border-top:1px dashed #000; font-weight:bold;">
                        <span>Total Akhir</span>
                        <span>Rp ${totalRounded.toLocaleString('id-ID')}</span>
                    </div>
        `;

        // Build receipt HTML
        return `<div class="receipt-container">
                    <div class="receipt-header">
                        <h5>${settings.nama_toko}</h5>
                        <p>${settings.alamat_toko}</p>
                        ${settings.no_tlp_toko ? `<p>Tel: ${settings.no_tlp_toko}</p>` : ''}
                    </div>
                    <div class="receipt-info">
                        <table style="width:100%; font-size:inherit;">
                            <tr><td>No Struk</td><td style="text-align:right">${receiptData.nomor_struk}</td></tr>
                            <tr><td>Tanggal</td><td style="text-align:right">${formattedDate}</td></tr>
                            <tr><td>Kasir</td><td style="text-align:right">${receiptData.nama_kasir || 'Admin'}</td></tr>
                            <tr><td>Pelanggan</td><td style="text-align:right">${receiptData.nama_pelanggan && receiptData.nama_pelanggan.trim() ? receiptData.nama_pelanggan : 'umum'}</td></tr>
                            <tr><td>Status</td><td style="text-align:right; font-weight:bold;">${statusPembayaran}</td></tr>
                        </table>
                    </div>
                    <table class="receipt-table">
                        <tbody>
                            ${itemsHTML}
                        </tbody>
                    </table>
                    <div class="receipt-total">
                        <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
                            <span>TOTAL</span>
                            <span>Rp ${totalAmount.toLocaleString('id-ID')}</span>
                        </div>
                        ${ongkirHTML}
                        ${roundingHTML}
                        ${totalAkhirHTML}
                    </div>
                    <div class="receipt-footer">
                        <p>${settings.footer_struk || 'Terima Kasih'}</p>
                        <p style="font-size: 7px;">Reprint: ${new Date().toLocaleString('id-ID')}</p>
                    </div>
                    <div class="receipt-cutter-feed" style="height: 45mm; min-height: 45mm; line-height: 11mm; font-size: 8px; color: #ffffff; background: #ffffff; text-align: center; clear: both; overflow: hidden; user-select: none;">.<br>.<br>.<br>.</div>
                </div>`;
    }

    function printReceipt(receiptData) {
        const receiptHTML = buildReceiptHTML(receiptData);
        
        const pageStyles = Array.from(document.querySelectorAll('style')).map(s => s.innerHTML).join('\n');
        
        const fullHTML = `
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Cetak Struk</title>
                <link rel="stylesheet" href="../../assets/css/print-transaction.css">
                <style>
                    body {
                        margin: 0;
                        padding: 10px;
                        font-family: 'Courier New', monospace;
                    }
                    #printArea {
                        margin: 0;
                        padding: 0;
                    }
                    @media print {
                        @page {
                            size: auto;
                            margin: 0 !important;
                        }
                        body {
                            margin: 0 !important;
                            padding: 0 !important;
                        }
                        .receipt-cutter-feed {
                            display: block !important;
                            height: 45mm !important;
                            min-height: 45mm !important;
                            line-height: 11mm !important;
                            font-size: 8px !important;
                            color: #ffffff !important;
                            background: #ffffff !important;
                            clear: both !important;
                            overflow: hidden !important;
                            user-select: none !important;
                        }
                    }
                    ${pageStyles}
                </style>
            </head>
            <body>
                <div id="printArea">
                    ${receiptHTML}
                </div>
                <script>
                    window.addEventListener('load', function() {
                        setTimeout(function() {
                            window.print();
                        }, 500);
                    });
                </script>
            </body>
            </html>
        `;

        // Open popup window
        const printWindow = window.open('', 'PrintReceipt', 'width=400,height=600');
        if (printWindow) {
            printWindow.document.write(fullHTML);
            printWindow.document.close();
        } else {
            alert('Popup window blocked. Please allow popups in browser settings.');
        }
    }

    window.printReportTable = function() {
        const origTable = document.getElementById('tdReportPrintTable') || document.querySelector('table');
        if (!origTable) {
            alert('Laporan tidak ditemukan');
            return;
        }

        const clonedTable = origTable.cloneNode(true);
        // Hapus kolom terakhir ("Aksi" / tombol Cetak Ulang) dari hasil cetak laporan
        const thList = clonedTable.querySelectorAll('thead tr th');
        let actionColIdx = -1;
        thList.forEach((th, idx) => {
            if ((th.textContent || '').trim().toLowerCase() === 'aksi') {
                actionColIdx = idx;
            }
        });
        if (actionColIdx !== -1) {
            clonedTable.querySelectorAll('tr').forEach(tr => {
                const cells = tr.children;
                if (cells && cells.length > actionColIdx) {
                    const cell = cells[actionColIdx];
                    if (cell.hasAttribute('colspan')) {
                        const cs = parseInt(cell.getAttribute('colspan'), 10);
                        if (cs > 1) cell.setAttribute('colspan', String(cs - 1));
                    } else {
                        cell.remove();
                    }
                } else if (cells && cells.length === 1 && cells[0].hasAttribute('colspan')) {
                    const cs = parseInt(cells[0].getAttribute('colspan'), 10);
                    if (cs > 1) cells[0].setAttribute('colspan', String(cs - 1));
                }
            });
        }

        const storeName = escStr(window.TD_STORE_NAME || 'POS');
        const storeAddr = escStr(window.TD_STORE_ADDRESS || '');
        const periode = escStr(window.TD_PERIODE_LABEL || '');

        const htmlContent = `
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Laporan Detail Transaksi</title>
                <link rel="stylesheet" href="../../assets/css/print-reports.css">
                <style>
                    body { font-family: Arial, sans-serif; color: #111; margin: 16px; }
                    .td-print-head { text-align: center; margin-bottom: 14px; }
                    .td-print-head h2 { margin: 0 0 4px 0; font-size: 18px; }
                    .td-print-head .store { font-weight: 700; font-size: 14px; }
                    .td-print-head .addr { font-size: 11px; color: #555; }
                    .td-print-period { text-align: right; font-size: 11px; color: #444; margin-bottom: 8px; }
                    table { width: 100%; border-collapse: collapse; font-size: 11px; }
                    th, td { border: 1px solid #222; padding: 5px 6px; }
                    th { background: #f1f5f9; }
                </style>
            </head>
            <body>
                <div class="print-container">
                    <div class="td-print-head">
                        <h2>Laporan Detail Transaksi</h2>
                        <div class="store">${storeName}</div>
                        ${storeAddr ? `<div class="addr">${storeAddr}</div>` : ''}
                    </div>
                    ${periode ? `<div class="td-print-period">Periode: ${periode}</div>` : ''}
                    ${clonedTable.outerHTML}
                </div>
                <script>
                    window.addEventListener('load', function() {
                        setTimeout(function() {
                            window.print();
                        }, 300);
                    });
                </script>
            </body>
            </html>
        `;

        if (typeof window.printHtmlWithKiosk === 'function') {
            window.printHtmlWithKiosk(htmlContent, 'Laporan Detail Transaksi');
            return;
        }

        const printWindow = window.open('', 'PrintReport', 'width=1000,height=800');
        if (printWindow) {
            printWindow.document.open();
            printWindow.document.write(htmlContent);
            printWindow.document.close();

            printWindow.onafterprint = function() {
                printWindow.close();
            };
        } else {
            alert('Popup window blocked');
        }
    };

    // =========================================================================
    // 3-LEVEL DRILLDOWN (DESKTOP & MOBILE): TANGGAL -> NO STRUK -> PREVIEW STRUK + WA SHARE
    // =========================================================================
    let activeReceiptNumber = '';
    let activeReceiptHtml = '';
    let activeWaBlob = null;

    function escStr(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function fmtRp(val) {
        return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
    }

    function setupMobileDrilldown() {
        const container = document.getElementById('tdMobileDrilldown');
        if (!container) return;

        const viewDates = document.getElementById('tdViewDates');
        const viewReceipts = document.getElementById('tdViewReceipts');
        const searchDates = document.getElementById('tdSearchDates');
        const clearDates = document.getElementById('tdClearDates');
        const datesEmpty = document.getElementById('tdDatesEmpty');
        const dateRows = Array.from(container.querySelectorAll('.td-date-row'));

        const btnBack = document.getElementById('tdBtnBackToDates');
        const selectedDateLabel = document.getElementById('tdSelectedDateLabel');
        const receiptsList = document.getElementById('tdReceiptsList');
        const receiptsEmpty = document.getElementById('tdReceiptsEmpty');
        const searchReceipts = document.getElementById('tdSearchReceipts');
        const clearReceipts = document.getElementById('tdClearReceipts');

        function filterDates() {
            const q = (searchDates ? searchDates.value : '').toLowerCase().trim();
            if (clearDates) clearDates.style.display = q ? 'block' : 'none';
            let visible = 0;
            dateRows.forEach(row => {
                const hay = (row.getAttribute('data-search') || '').toLowerCase();
                const ok = !q || hay.indexOf(q) !== -1;
                row.style.setProperty('display', ok ? 'flex' : 'none', 'important');
                if (ok) visible++;
            });
            if (datesEmpty) datesEmpty.style.setProperty('display', visible === 0 ? 'block' : 'none', 'important');
        }

        if (searchDates) searchDates.addEventListener('input', filterDates);
        if (clearDates && searchDates) {
            clearDates.addEventListener('click', function() {
                searchDates.value = '';
                searchDates.focus();
                filterDates();
            });
        }

        function filterReceipts() {
            if (!receiptsList) return;
            const q = (searchReceipts ? searchReceipts.value : '').toLowerCase().trim();
            if (clearReceipts) clearReceipts.style.display = q ? 'block' : 'none';
            const rows = Array.from(receiptsList.querySelectorAll('.td-receipt-row'));
            let visible = 0;
            rows.forEach(row => {
                const hay = (row.getAttribute('data-search') || '').toLowerCase();
                const ok = !q || hay.indexOf(q) !== -1;
                row.style.setProperty('display', ok ? 'flex' : 'none', 'important');
                if (ok) visible++;
            });
            if (receiptsEmpty) receiptsEmpty.style.setProperty('display', visible === 0 ? 'block' : 'none', 'important');
        }

        if (searchReceipts) searchReceipts.addEventListener('input', filterReceipts);
        if (clearReceipts && searchReceipts) {
            clearReceipts.addEventListener('click', function() {
                searchReceipts.value = '';
                searchReceipts.focus();
                filterReceipts();
            });
        }

        function openDateReceipts(dateKey) {
            const groups = window.TD_MOBILE_GROUPS || {};
            const group = groups[dateKey];
            if (!group || !receiptsList) return;

            if (selectedDateLabel) {
                selectedDateLabel.textContent = group.dateLabel + ' (' + group.trxCount + ' struk)';
            }

            let html = '';
            (group.receipts || []).forEach(rec => {
                const isCancelled = rec.status === 'cancelled';
                const profTone = isCancelled ? '#94a3b8' : (Number(rec.profit || 0) >= 0 ? '#059669' : '#dc2626');
                const cancelTag = isCancelled ? '<span class="badge bg-danger ms-1" style="font-size:10px;">DIBATALKAN</span>' : '';
                html += `
                    <div class="mobile-report-item td-receipt-row ${isCancelled ? 'opacity-75' : ''}"
                         data-nomor-struk="${escStr(rec.nomor_struk)}"
                         data-search="${escStr(rec.search)}">
                        <div class="report-avatar" style="font-size:12px;">${escStr(rec.timeLabel)}</div>
                        <div class="report-info">
                            <div class="report-title">${escStr(rec.nomor_struk)}${cancelTag}</div>
                            <div class="report-sub-badge">${escStr(rec.kasir)} &bull; ${Number(rec.itemCount || 0)} item${isCancelled && rec.cancel_reason ? ' &bull; ' + escStr(rec.cancel_reason) : ''}</div>
                        </div>
                        <div class="report-meta-right">
                            <div class="report-metric-top" style="color:${isCancelled ? '#64748b' : '#4f46e5'};${isCancelled ? 'text-decoration:line-through;' : ''}">${fmtRp(rec.total)}</div>
                            <div class="report-metric-bottom" style="font-size:11.5px; color:${profTone};">${isCancelled ? 'Dibatalkan' : ('Laba ' + fmtRp(rec.profit))} <i class="fas fa-chevron-right ms-1"></i></div>
                        </div>
                    </div>
                `;
            });

            receiptsList.innerHTML = html;
            if (searchReceipts) searchReceipts.value = '';
            filterReceipts();

            if (viewDates) viewDates.style.display = 'none';
            if (viewReceipts) viewReceipts.style.display = 'block';
        }

        dateRows.forEach(row => {
            row.addEventListener('click', function() {
                openDateReceipts(this.getAttribute('data-date-key') || '');
            });
        });

        if (btnBack) {
            btnBack.addEventListener('click', function() {
                if (viewReceipts) viewReceipts.style.display = 'none';
                if (viewDates) viewDates.style.display = 'block';
            });
        }

        if (receiptsList) {
            receiptsList.addEventListener('click', function(e) {
                const item = e.target.closest('.td-receipt-row');
                if (!item) return;
                const noStruk = item.getAttribute('data-nomor-struk');
                if (noStruk) openPreviewModal(noStruk);
            });
        }

        setupPreviewModalButtons();

        // Jika filter Nomor Struk diisi dan hasilnya mengerucut ke 1 tanggal, langsung tampilkan daftar No. Struk
        const initFilterStruk = String(window.TD_INITIAL_FILTER_NOMOR_STRUK || '').trim();
        const groupKeys = Object.keys(window.TD_MOBILE_GROUPS || {});
        if (initFilterStruk && groupKeys.length === 1) {
            openDateReceipts(groupKeys[0]);
        }
    }

    function findReceiptRecord(nomorStruk) {
        const groups = window.TD_MOBILE_GROUPS || {};
        for (const k of Object.keys(groups)) {
            const found = (groups[k].receipts || []).find(r => r.nomor_struk === nomorStruk);
            if (found) return found;
        }
        return null;
    }

    function openPreviewModal(nomorStruk) {
        activeReceiptNumber = nomorStruk;
        activeReceiptHtml = '';
        activeWaBlob = null;

        const recMeta = findReceiptRecord(nomorStruk);
        const isCancelled = recMeta && recMeta.status === 'cancelled';
        const bannerEl = document.getElementById('tdCancelStatusBanner');
        if (bannerEl) {
            if (isCancelled) {
                bannerEl.style.display = 'block';
                bannerEl.innerHTML = '<strong><i class="fas fa-ban me-1"></i>TRANSAKSI DIBATALKAN</strong>' +
                    (recMeta.cancelled_by_name ? ' oleh ' + escStr(recMeta.cancelled_by_name) : '') +
                    (recMeta.cancelled_at ? ' (' + escStr(recMeta.cancelled_at) + ')' : '') +
                    (recMeta.cancel_reason ? '<br>Alasan: ' + escStr(recMeta.cancel_reason) : '');
            } else {
                bannerEl.style.display = 'none';
                bannerEl.innerHTML = '';
            }
        }
        const btnCancel = document.getElementById('tdBtnCancelSaleModal');
        if (btnCancel) {
            const isAdmin = String(window.POS_CURRENT_ROLE || '').toLowerCase() === 'admin';
            btnCancel.style.display = (isAdmin && !isCancelled) ? '' : 'none';
        }

        const contentEl = document.getElementById('tdPreviewReceiptContent');
        if (contentEl) {
            contentEl.innerHTML = '<div class="text-center py-4 text-muted small"><i class="fas fa-spinner fa-spin me-1"></i> Memuat struk ' + escStr(nomorStruk) + '...</div>';
        }

        const modalEl = document.getElementById('tdPreviewReceiptModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        fetch(`../../modules/sales/sales.php?get_receipt=1&nomor_struk=${encodeURIComponent(nomorStruk)}`)
            .then(r => r.text())
            .then(html => {
                if (!html || html.indexOf('receipt-paper-box') === -1) {
                    if (contentEl) {
                        contentEl.innerHTML = '<div class="alert alert-warning mb-0 small">Data struk tidak ditemukan.</div>';
                    }
                    return;
                }
                activeReceiptHtml = html;
                if (contentEl) {
                    contentEl.innerHTML = html;
                    const cutter = contentEl.querySelector('.receipt-cutter-feed');
                    if (cutter) cutter.style.display = 'none';
                }
            })
            .catch(() => {
                if (contentEl) {
                    contentEl.innerHTML = '<div class="alert alert-danger mb-0 small">Gagal memuat preview struk.</div>';
                }
            });
    }

    function renderReceiptCanvas(htmlStr) {
        return new Promise((resolve, reject) => {
            const h2c = window.__h2c_orig || window.html2canvas;
            const targetWidth = 360;
            const wrapper = document.createElement('div');
            wrapper.style.cssText = 'position:fixed;left:0;top:0;width:' + targetWidth + 'px;max-width:' + targetWidth + 'px;min-width:' + targetWidth + 'px;background:#ffffff;padding:12px;box-sizing:border-box;z-index:-99999;opacity:1;visibility:visible;pointer-events:none;color:#000000;';
            wrapper.innerHTML = htmlStr;
            wrapper.querySelectorAll('*').forEach(el => {
                el.style.visibility = 'visible';
            });
            wrapper.querySelectorAll('.receipt-paper-box, .receipt-container').forEach(el => {
                el.style.cssText = 'width:100% !important;max-width:100% !important;box-sizing:border-box !important;padding:0 !important;margin:0 auto !important;background:#ffffff !important;border:none !important;box-shadow:none !important;color:#000000 !important;visibility:visible !important;display:block !important;';
            });
            wrapper.querySelectorAll('.receipt-cutter-feed').forEach(el => {
                el.style.cssText = 'display:none !important;height:0 !important;min-height:0 !important;line-height:0 !important;margin:0 !important;padding:0 !important;';
            });
            wrapper.querySelectorAll('table').forEach(tbl => {
                tbl.style.cssText = 'width:100% !important;max-width:100% !important;border-collapse:collapse !important;box-sizing:border-box !important;background:transparent !important;margin:0 !important;color:#000000 !important;visibility:visible !important;display:table !important;';
            });
            document.body.appendChild(wrapper);

            function cleanup() {
                try { wrapper.remove(); } catch (e) {}
            }

            setTimeout(() => {
                const actualHeight = Math.max(wrapper.scrollHeight || 0, wrapper.offsetHeight || 0, 300);

                if (typeof h2c === 'function') {
                    h2c(wrapper, {
                        scale: 2.5,
                        width: targetWidth,
                        height: actualHeight,
                        windowWidth: targetWidth,
                        windowHeight: actualHeight,
                        x: 0,
                        y: 0,
                        scrollX: 0,
                        scrollY: 0,
                        backgroundColor: '#ffffff',
                        useCORS: true,
                        logging: false
                    }).then(canvas => {
                        cleanup();
                        if (!canvas || canvas.width === 0 || canvas.height === 0) {
                            reject(new Error('Canvas struk kosong.'));
                        } else {
                            resolve(canvas);
                        }
                    }).catch(err => {
                        cleanup();
                        reject(err);
                    });
                    return;
                }

                if (typeof window.html2pdf === 'function') {
                    try {
                        const worker = window.html2pdf().set({
                            margin: 0,
                            jsPDF: { unit: 'pt', format: [targetWidth, actualHeight], orientation: 'portrait' },
                            html2canvas: {
                                scale: 2.5,
                                width: targetWidth,
                                height: actualHeight,
                                backgroundColor: '#ffffff',
                                useCORS: true,
                                logging: false
                            }
                        }).from(wrapper).toCanvas();

                        if (worker && typeof worker.get === 'function') {
                            worker.get('canvas').then(canvas => {
                                cleanup();
                                resolve(canvas);
                            }).catch(err => {
                                cleanup();
                                reject(err);
                            });
                            return;
                        }
                    } catch (err) {
                        cleanup();
                        reject(err);
                        return;
                    }
                }

                cleanup();
                reject(new Error('Pustaka gambar struk belum dimuat.'));
            }, 80);
        });
    }

    function canvasToPngBlob(canvas) {
        return new Promise(resolve => {
            if (typeof canvas.toBlob === 'function') {
                canvas.toBlob(blob => resolve(blob), 'image/png');
            } else {
                const parts = canvas.toDataURL('image/png').split(',');
                const bin = atob(parts[1]);
                const arr = new Uint8Array(bin.length);
                for (let i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
                resolve(new Blob([arr], { type: 'image/png' }));
            }
        });
    }

    function setupPreviewModalButtons() {
        const btnReprint = document.getElementById('tdBtnModalReprint');
        const btnDownload = document.getElementById('tdBtnDownloadReceipt');
        const btnShare = document.getElementById('tdBtnShareLinkOrImage');
        const btnOpenWa = document.getElementById('tdBtnOpenWaModal');
        const btnWaDownload = document.getElementById('tdBtnWaDownload');
        const btnSendWa = document.getElementById('tdBtnSendWa');

        if (btnReprint) {
            btnReprint.addEventListener('click', function() {
                if (activeReceiptNumber) handleReprint(activeReceiptNumber, this);
            });
        }
        const btnCancelSale = document.getElementById('tdBtnCancelSaleModal');
        if (btnCancelSale) {
            btnCancelSale.addEventListener('click', function() {
                if (!activeReceiptNumber || typeof window.POSCancelTx === 'undefined') return;
                window.POSCancelTx.prompt({
                    endpoint: '../../modules/sales/cancel_sale.php',
                    payload: { nomor_struk: activeReceiptNumber },
                    docLabel: 'Transaksi Penjualan #' + activeReceiptNumber,
                    title: 'Batalkan Transaksi Penjualan'
                });
            });
        }

        async function triggerDownloadPng(triggerBtn) {
            if (!activeReceiptHtml) return alert('Struk masih dimuat.');
            const orig = triggerBtn ? triggerBtn.innerHTML : '';
            if (triggerBtn) {
                triggerBtn.disabled = true;
                triggerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }
            try {
                const blob = activeWaBlob || await canvasToPngBlob(await renderReceiptCanvas(activeReceiptHtml));
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'Struk-' + (activeReceiptNumber || Date.now()) + '.png';
                document.body.appendChild(a);
                a.click();
                setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 300);
            } catch (e) {
                alert('Gagal mengunduh gambar struk: ' + (e.message || 'Error'));
            } finally {
                if (triggerBtn) {
                    triggerBtn.disabled = false;
                    triggerBtn.innerHTML = orig;
                }
            }
        }

        if (btnDownload) {
            btnDownload.addEventListener('click', function() {
                triggerDownloadPng(btnDownload);
            });
        }

        if (btnWaDownload) {
            btnWaDownload.addEventListener('click', function() {
                triggerDownloadPng(btnWaDownload);
            });
        }

        if (btnShare) {
            btnShare.addEventListener('click', async function() {
                if (!activeReceiptNumber || !activeReceiptHtml) {
                    return alert('Konten struk masih dimuat.');
                }
                const orig = btnShare.innerHTML;
                btnShare.disabled = true;
                btnShare.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                try {
                    const canvas = await renderReceiptCanvas(activeReceiptHtml);
                    const blob = await canvasToPngBlob(canvas);
                    const fileName = 'Struk-' + activeReceiptNumber + '.png';
                    const file = new File([blob], fileName, { type: 'image/png' });

                    // Bagikan foto struk saja tanpa menyertakan link / URL
                    if (navigator.canShare && navigator.canShare({ files: [file] })) {
                        try {
                            await navigator.share({
                                title: 'Struk ' + activeReceiptNumber,
                                files: [file]
                            });
                            return;
                        } catch (shareErr) {
                            if (shareErr && shareErr.name === 'AbortError') return;
                        }
                    }

                    // Fallback desktop: salin gambar & unduh tanpa link
                    let copied = false;
                    if (navigator.clipboard && window.ClipboardItem) {
                        try {
                            await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                            copied = true;
                        } catch (e) {}
                    }
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = fileName;
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 300);
                    alert(copied
                        ? 'Foto struk disalin ke clipboard & diunduh! Silakan Paste (Ctrl+V) di WhatsApp.'
                        : 'Foto struk berhasil diunduh: ' + fileName);
                } catch (err) {
                    alert('Gagal membagikan foto struk: ' + (err && err.message ? err.message : 'Error'));
                } finally {
                    btnShare.disabled = false;
                    btnShare.innerHTML = orig;
                }
            });
        }

        if (btnOpenWa) {
            btnOpenWa.addEventListener('click', function() {
                if (!activeReceiptNumber) return;
                openWaModalForReceipt(activeReceiptNumber);
            });
        }

        if (btnSendWa) {
            btnSendWa.addEventListener('click', function() {
                sendTdWhatsApp();
            });
        }
    }

    function showTdWaAlert(msg) {
        const el = document.getElementById('tdWaAlert');
        if (!el) return;
        el.textContent = msg;
        el.style.display = 'block';
        setTimeout(() => { el.style.display = 'none'; }, 5000);
    }

    function openWaModalForReceipt(nomorStruk) {
        const waModalEl = document.getElementById('tdWaReceiptModal');
        const textPreview = document.getElementById('tdWaTextPreview');
        const imgLoading = document.getElementById('tdWaImageLoading');
        const imgWrap = document.getElementById('tdWaImageWrap');
        const imgPreview = document.getElementById('tdWaImagePreview');
        const phoneInput = document.getElementById('tdWaPhoneInput');

        activeWaBlob = null;
        if (textPreview) textPreview.value = 'Memuat format teks struk...';
        if (imgLoading) imgLoading.style.display = 'block';
        if (imgWrap) imgWrap.style.display = 'none';
        if (phoneInput) phoneInput.value = '';

        if (waModalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(waModalEl).show();
        }

        fetch(`../../modules/sales/sales.php?get_receipt_wa=1&nomor_struk=${encodeURIComponent(nomorStruk)}`)
            .then(r => r.json())
            .then(data => {
                if (data && data.success) {
                    if (textPreview) textPreview.value = data.message || '';
                    if (phoneInput && data.phone) phoneInput.value = data.phone;
                }
            })
            .catch(() => {});

        if (activeReceiptHtml) {
            renderReceiptCanvas(activeReceiptHtml).then(async canvas => {
                const blob = await canvasToPngBlob(canvas);
                activeWaBlob = blob;
                if (imgPreview) imgPreview.src = canvas.toDataURL('image/png');
                if (imgLoading) imgLoading.style.display = 'none';
                if (imgWrap) imgWrap.style.display = 'block';
            }).catch(() => {
                if (imgLoading) imgLoading.innerHTML = '<div class="text-danger small">Gagal membuat gambar struk. Gunakan tab Teks Struk.</div>';
            });
        }
    }

    function sendTdWhatsApp() {
        const photoTab = document.getElementById('td-wa-photo-tab');
        const isPhoto = photoTab && photoTab.classList.contains('active');
        const phoneRaw = (document.getElementById('tdWaPhoneInput')?.value || '').trim();
        let phone = phoneRaw.replace(/[^0-9]/g, '');
        if (phone.startsWith('0')) phone = '62' + phone.substring(1);
        else if (phone.startsWith('8')) phone = '62' + phone;

        if (isPhoto && activeWaBlob) {
            const file = new File([activeWaBlob], 'Struk-' + (activeReceiptNumber || 'POS') + '.png', { type: 'image/png' });
            // Kirim foto struk saja tanpa link / teks URL
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                navigator.share({
                    files: [file],
                    title: 'Struk ' + activeReceiptNumber
                }).catch(() => {});
                return;
            }
            if (navigator.clipboard && window.ClipboardItem) {
                navigator.clipboard.write([new ClipboardItem({ 'image/png': activeWaBlob })]).catch(() => {});
            }
            const url = URL.createObjectURL(activeWaBlob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Struk-' + (activeReceiptNumber || Date.now()) + '.png';
            document.body.appendChild(a);
            a.click();
            setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 300);

            const waUrl = phone ? ('https://web.whatsapp.com/send?phone=' + phone) : 'https://web.whatsapp.com/';
            showTdWaAlert('Gambar struk diunduh & disalin — silakan lampirkan / paste di chat WhatsApp.');
            window.open(waUrl, '_blank');
            return;
        }

        const msg = document.getElementById('tdWaTextPreview')?.value || '';
        const encoded = encodeURIComponent(msg);
        const waTextUrl = phone
            ? ('https://wa.me/' + phone + '?text=' + encoded)
            : ('https://api.whatsapp.com/send?text=' + encoded);
        window.open(waTextUrl, '_blank');
    }

})();
