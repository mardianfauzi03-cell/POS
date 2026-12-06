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
    });

    window.reprintTransactionByNomorStruk = handleReprint;

    function setupReprintListeners() {
        document.querySelectorAll('.btn-reprint').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const nomorStruk = this.getAttribute('data-nomor-struk');
                if (nomorStruk) {
                    handleReprint(nomorStruk);
                }
            });
        });
    }

    function handleReprint(nomorStruk) {
        console.log('Reprint transaksi:', nomorStruk);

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
        console.log('Print report table called');
        const reportContent = document.querySelector('table');
        if (!reportContent) {
            alert('Laporan tidak ditemukan');
            return;
        }

        const htmlContent = `
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Laporan Transaksi</title>
                <link rel="stylesheet" href="../../assets/css/print-reports.css">
            </head>
            <body>
                ${reportContent.outerHTML}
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

        const printWindow = window.open('', 'PrintReport', 'width=1000,height=800');
        if (printWindow) {
            printWindow.document.write(htmlContent);
            printWindow.document.close();
            
            // Auto-close after print dialog completes
            printWindow.onafterprint = function() {
                printWindow.close();
            };
        } else {
            alert('Popup window blocked');
        }
    };

})();
