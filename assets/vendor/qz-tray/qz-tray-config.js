/**
 * QZ Tray Security & Connection Configuration
 * - Production / HTTPS domain: menggunakan sertifikat publik & backend signing (api/qz-sign.php)
 * - Development (localhost / 127.0.0.1): tetap mendukung koneksi lokal pengembangan
 * - TIDAK PERNAH menyimpan private key di JavaScript browser
 */
(function () {
    'use strict';

    if (typeof qz === 'undefined') {
        console.warn('[QZ Config] QZ Tray library not loaded yet');
        return;
    }

    function getQzSignUrl() {
        if (window.POS_BASE_URL) {
            return window.POS_BASE_URL.replace(/\/$/, '') + '/api/qz-sign.php';
        }
        const path = window.location.pathname || '';
        const m = path.match(/^(.*)\/(modules|app|api)\//);
        if (m && m[1]) {
            return window.location.origin + m[1] + '/api/qz-sign.php';
        }
        if (path.indexOf('/pos/') !== -1) {
            return window.location.origin + '/pos/api/qz-sign.php';
        }
        return window.location.origin + '/api/qz-sign.php';
    }

    const isLocalDev = (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');

    try {
        if (qz.security && typeof qz.security.setSignatureAlgorithm === 'function') {
            qz.security.setSignatureAlgorithm('SHA256');
        }

        if (qz.security && typeof qz.security.setCertificatePromise === 'function') {
            qz.security.setCertificatePromise(function (resolve, reject) {
                fetch(getQzSignUrl() + '?action=cert', {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store'
                })
                    .then(function (res) {
                        if (!res.ok) {
                            if (isLocalDev) {
                                // Pada localhost dev tanpa cert, izinkan fallback anonim lokal
                                resolve();
                                return null;
                            }
                            throw new Error('Sertifikat QZ Tray belum dikonfigurasi di server (HTTP ' + res.status + ').');
                        }
                        return res.text();
                    })
                    .then(function (certText) {
                        if (certText !== null) resolve(certText);
                    })
                    .catch(function (err) {
                        if (isLocalDev) resolve();
                        else reject(err);
                    });
            });
        }

        if (qz.security && typeof qz.security.setSignaturePromise === 'function') {
            qz.security.setSignaturePromise(function (toSign) {
                return function (resolve, reject) {
                    fetch(getQzSignUrl() + '?action=sign', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ toSign: toSign })
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            if (data && data.success && data.signature) {
                                resolve(data.signature);
                            } else if (isLocalDev) {
                                resolve();
                            } else {
                                reject(new Error((data && data.message) || 'Gagal signing QZ Tray'));
                            }
                        })
                        .catch(function (err) {
                            if (isLocalDev) resolve();
                            else reject(err);
                        });
                };
            });
        }

        if (qz.websocket && typeof qz.websocket.connect === 'function') {
            const originalConnect = qz.websocket.connect;
            qz.websocket.connect = function (options) {
                if (isLocalDev) {
                    return originalConnect.call(this, Object.assign({}, options || {}, { insecure: true }));
                }
                // Pada domain online/HTTPS, gunakan koneksi aman (wss) tanpa bypass sertifikat
                return originalConnect.call(this, options);
            };
        }
    } catch (err) {
        console.error('[QZ Config] Error configuring QZ Tray:', err);
    }
})();
