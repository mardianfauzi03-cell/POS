/**
 * QZ Tray Configuration & Certificate Bypass
 * 
 * Menghilangkan dialog certificate warning untuk localhost connections
 * Safe to use karena hanya berlaku untuk development environment (localhost)
 */

(function() {
    'use strict';
    
    // Wait untuk QZ Tray library ter-load
    if (typeof qz === 'undefined') {
        console.warn('[QZ Config] QZ Tray library not loaded yet');
        return;
    }
    
    // Configure QZ Tray untuk localhost (skip certificate validation)
    try {
        // Set signature algorithm sebagai string (SHA256, SHA512, etc)
        if (qz.security && typeof qz.security.setSignatureAlgorithm === 'function') {
            qz.security.setSignatureAlgorithm('SHA256');
            console.log('[QZ Config] Signature algorithm set to SHA256');
        }
        
        // Configure websocket untuk bypass cert check di localhost
        if (qz.websocket && typeof qz.websocket.connect === 'function') {
            const originalConnect = qz.websocket.connect;
            
            qz.websocket.connect = function(options) {
                // Untuk localhost, set untuk bypass certificate validation
                if (window.location.hostname === 'localhost' || 
                    window.location.hostname === '127.0.0.1') {
                    console.log('[QZ Config] Using insecure connection for localhost');
                    // Return connection dengan insecure flag
                    return originalConnect.call(this, Object.assign({}, options, { insecure: true }));
                }
                
                return originalConnect.call(this, options);
            };
        }
        
        // Improve websocket error handling
        if (qz && qz.websocket) {
            const originalOnClose = function(event) {
                try {
                    // Safe check untuk property existence
                    if (qz && 
                        qz.websocket && 
                        qz.websocket.connection && 
                        typeof qz.websocket.connection.promise === 'object') {
                        // Proceed dengan normal handler
                        console.log('QZ Websocket closed gracefully');
                    }
                } catch (err) {
                    console.warn('[QZ Config] Websocket close - safe ignore:', err.message);
                }
            };
            
            // Override if exists
            if (qz.websocket.connection && qz.websocket.connection.onclose) {
                const original = qz.websocket.connection.onclose;
                qz.websocket.connection.onclose = function(event) {
                    try {
                        if (qz && qz.websocket && qz.websocket.connection) {
                            original.call(this, event);
                        }
                    } catch (err) {
                        console.warn('[QZ Config] Websocket handler error (safe ignore):', err.message);
                    }
                };
            }
        }
        
        console.log('[QZ Config] QZ Tray configured for localhost certificate bypass');
    } catch (err) {
        console.error('[QZ Config] Error configuring QZ Tray:', err);
    }
})();
