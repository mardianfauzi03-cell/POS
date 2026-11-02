/**
 * SHA256 Compatibility Wrapper
 * 
 * sha256.min.js defines `sha256` global function,
 * but QZ Tray expects `Sha256` object with `.hash()` method.
 * 
 * This wrapper provides compatibility.
 */

(function() {
    'use strict';
    
    // Check if sha256 is loaded
    if (typeof sha256 === 'undefined') {
        console.error('[QZ Compat] sha256 function not found. Make sure sha256.min.js is loaded before this script.');
        return;
    }
    
    // Create Sha256 compatibility object
    window.Sha256 = {
        hash: function(data) {
            return sha256(data);
        }
    };
    
    console.log('[QZ Compat] Sha256 compatibility wrapper initialized');
})();
