(function() {
    'use strict';

    function populateDatalist(datalistId, printers) {
        const list = document.getElementById(datalistId);
        if (!list) return;
        list.innerHTML = '';
        printers.forEach(name => {
            const option = document.createElement('option');
            option.value = name;
            list.appendChild(option);
        });
    }

    function ensureQzConnection() {
        if (!window.qz) {
            console.warn('QZ Tray tidak terdeteksi. Install dan jalankan QZ Tray untuk menampilkan daftar printer.');
            return Promise.reject(new Error('QZ Tray not available'));
        }

        if (qz.websocket.isActive()) {
            return Promise.resolve();
        }

        return qz.websocket.connect();
    }

    function loadPrinters() {
        ensureQzConnection()
            .then(() => qz.printers.find())
            .then(printers => {
                if (!Array.isArray(printers) || printers.length === 0) {
                    console.warn('Daftar printer kosong atau tidak ditemukan');
                    return;
                }
                populateDatalist('printer-list-penjualan', printers);
                populateDatalist('printer-list-laporan', printers);
            })
            .catch(err => {
                console.warn('Gagal memuat daftar printer:', err.message || err);
            });
    }

    document.addEventListener('DOMContentLoaded', function() {
        loadPrinters();
    });
})();
