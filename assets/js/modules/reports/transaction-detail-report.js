/* Transaction Detail Report JavaScript */
(function() {
    'use strict';
    
    let currentReceiptHTML = '';
    const storeSettings = {};

    document.addEventListener('DOMContentLoaded', function() {
        console.log('Transaction Detail Report loaded');
        initTransactionDetailReport();
    });
    
    function initTransactionDetailReport() {
        // Fetch store settings
        fetch('../../utils/get_store_settings.php')
            .then(r => r.json())
            .then(data => {
                Object.assign(storeSettings, data);
            })
            .catch(err => console.error('Error fetching store settings:', err));

        // Event listener untuk tombol reprint
        document.querySelectorAll('.btn-reprint').forEach(btn => {
            btn.addEventListener('click', function() {
                const nomorStruk = this.getAttribute('data-nomor-struk');
                loadReceiptPreview(nomorStruk);
            });
        });
    }

    function loadReceiptPreview(nomorStruk) {
        fetch(`../../utils/get_receipt_by_nomor_struk.php?nomor_struk=${encodeURIComponent(nomorStruk)}`)
            .then(r => r.json())
            .then(data => {
                if (data && data.error) {
                    alert(data.error);
                    return;
                }
                generateReceiptHTML(data);
                const modal = new bootstrap.Modal(document.getElementById('receiptPreviewModal'));
                modal.show();
            })
            .catch(err => {
                console.error('Error loading receipt:', err);
                alert('Gagal memuat struk penjualan');
            });
    }

    function generateReceiptHTML(receiptData) {
        const settings = storeSettings || {
            nama_toko: 'POS Toko Beras',
            alamat_toko: '',
            no_tlp_toko: '',
            footer_struk: 'Terima Kasih Atas Kunjungannya'
        };

        let itemsHTML = '';
        let totalAmount = 0;

        if (receiptData.items && Array.isArray(receiptData.items)) {
            receiptData.items.forEach(item => {
                const satuanDisplay = item.satuan_digunakan ? ` (${item.satuan_digunakan})` : '';
                itemsHTML += `
                    <div style="margin-bottom: 4px;">
                        <div style="margin-bottom: 1px; font-size: 11px;">${item.nama_produk.toUpperCase()}${satuanDisplay}</div>
                        <div style="display: flex; justify-content: space-between; font-size: 10px;">
                            <span>${item.jumlah} x Rp ${parseInt(item.harga_jual).toLocaleString('id-ID')}</span>
                            <span>Rp ${parseInt(item.subtotal).toLocaleString('id-ID')}</span>
                        </div>
                    </div>
                `;
                totalAmount += parseInt(item.subtotal);
            });
        }

        // Format alamat dengan line breaks
        let alamatHTML = '';
        if (settings.alamat_toko) {
            const alamatLines = settings.alamat_toko.split('\n');
            alamatHTML = alamatLines.map(line => line.trim() ? `${line.trim()}<br>` : '').join('');
        }

        const pembagi = settings.mode_pembulatan && !isNaN(parseInt(settings.mode_pembulatan, 10))
            ? parseInt(settings.mode_pembulatan, 10)
            : 0;
        const totalRounded = pembagi > 0 ? Math.ceil(totalAmount / pembagi) * pembagi : totalAmount;
        const roundingAmount = totalRounded - totalAmount;

        const roundingHTML = roundingAmount > 0 ? `
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; font-size: 10px;">
                <span>Pembulatan</span>
                <span>Rp ${roundingAmount.toLocaleString('id-ID')}</span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 11px; font-weight: bold;">
                <span>Total Akhir</span>
                <span>Rp ${totalRounded.toLocaleString('id-ID')}</span>
            </div>
        ` : '';

        currentReceiptHTML = `
            <div style="text-align: center; margin-bottom: 6px;">
                <div style="margin-bottom: 2px; font-size: 12px;">${settings.nama_toko.toUpperCase()}</div>
                ${alamatHTML ? `<div style="font-size: 10px; line-height: 1.3;">${alamatHTML}</div>` : ''}
                ${settings.no_tlp_toko ? `<div style="font-size: 10px; margin-top: 2px;">${settings.no_tlp_toko}</div>` : ''}
            </div>
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">================================</div>
            <div style="font-size: 10px; margin-bottom: 4px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 1px;">
                    <span>${receiptData.tanggal_transaksi ? new Date(receiptData.tanggal_transaksi).toLocaleDateString('id-ID', {day: '2-digit', month: '2-digit', year: 'numeric'}).replace(/\//g, '/') : ''}</span>
                    <span>Kasir: ${receiptData.nama_kasir || '-'}</span>
                </div>
                <div style="font-size: 10px;">Customer: ${receiptData.nama_pelanggan && receiptData.nama_pelanggan.trim() !== '' ? receiptData.nama_pelanggan : 'umum'}</div>
                <div style="font-size: 10px;">Status: ${receiptData.metode_pembayaran === 'piutang' ? 'piutang' : 'cash'}</div>
            </div>
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">================================</div>
            ${itemsHTML}
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">================================</div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; font-size: 11px;">
                <span>TOTAL</span>
                <span>Rp ${totalAmount.toLocaleString('id-ID')}</span>
            </div>
            ${roundingHTML}
            <div style="text-align: center; font-size: 10px; margin: 4px 0;">============================</div>
            <div style="text-align: center; font-size: 10px; line-height: 1.3;">
                <div style="margin-bottom: 2px;">${settings.footer_struk}</div>
                <div style="font-size: 9px;">Barang yang sudah dibeli tidak dapat dikembalikan</div>
            </div>
            <div style="text-align: center; font-size: 9px; margin-top: 4px;">No. Struk: ${receiptData.nomor_struk}</div>
        `;

        document.getElementById('receiptContent').innerHTML = currentReceiptHTML;
    }

    window.printReceipt = function() {
        const printWindow = window.open('', '', 'width=400,height=600');
        printWindow.document.write(`
            <html>
            <head>
                <title>Cetak Struk</title>
                <style>
                    @page { margin: 0; }
                    body { 
                        margin: 0; 
                        padding: 4px; 
                        font-family: Arial, sans-serif; 
                        font-size: 11px;
                        line-height: 1.4;
                    }
                    .receipt { width: 65mm; }
                </style>
            </head>
            <body>
                <div class="receipt">
                    ${currentReceiptHTML}
                </div>
                <script>
                    window.print();
                    window.onafterprint = function() { window.close(); };
                <\/script>
            </body>
            </html>
        `);
        printWindow.document.close();
    };
    
})();
