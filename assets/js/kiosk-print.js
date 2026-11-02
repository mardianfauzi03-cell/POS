/**
 * Kiosk Auto Print Function
 * Automatically prints receipt to default printer without dialog
 */
function kioskAutoPrint() {
    console.log('[kioskAutoPrint] Fetching receipt...');
    
    if (window.__kioskPrintLock === true) {
        console.log('[kioskAutoPrint] Skip duplicate (lock active)');
        return;
    }
    window.__kioskPrintLock = true;

    fetch('sales.php?get_receipt=1')
        .then(function(response) {
            if (!response.ok) {
                throw new Error('HTTP error! status: ' + response.status);
            }
            return response.text();
        })
        .then(function(html) {
            if (!html || html.trim() === '') {
                console.error('[kioskAutoPrint] Receipt HTML empty!');
                window.__kioskPrintLock = false;
                return;
            }

            console.log('[kioskAutoPrint] Creating print iframe...');
            
            // Get printer config from window object
            var paperWidth = window.KIOSK_PAPER_WIDTH || '58mm';
            var fontSize = window.KIOSK_FONT_SIZE || '9px';

            var printHTML = '<!DOCTYPE html><html><head>' +
                '<meta charset="UTF-8">' +
                '<title>Struk Penjualan</title>' +
                '<style>' +
                '* { margin: 0; padding: 0; box-sizing: border-box; }' +
                'body { font-family: "Courier New", Courier, monospace; font-size: ' + fontSize + '; }' +
                '@media print { @page { size: ' + paperWidth + ' auto; margin: 0; } }' +
                '</style>' +
                '</head><body>' + html + '</body></html>';

            var iframe = document.createElement('iframe');
            iframe.id = 'kioskPrintFrame';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            iframe.setAttribute('aria-hidden', 'true');
            document.body.appendChild(iframe);

            var iframeDoc = iframe.contentWindow.document;
            iframeDoc.open();
            iframeDoc.write(printHTML);
            iframeDoc.close();

            setTimeout(function() {
                console.log('[kioskAutoPrint] Triggering window.print()...');
                iframe.contentWindow.focus();

                // cleanup once printing is done. modern browsers fire an
                // 'afterprint' event when the print dialog closes (or the job is
                // sent). using this is more reliable than a fixed timeout which
                // can leave the dialog hanging open and the lock stuck.
                function finish() {
                    console.log('[kioskAutoPrint] afterprint event fired, cleaning up');
                    if (iframe.parentNode) {
                        iframe.parentNode.removeChild(iframe);
                    }
                    window.__kioskPrintLock = false;
                    iframe.contentWindow.removeEventListener('afterprint', finish);
                }
                iframe.contentWindow.addEventListener('afterprint', finish);

                iframe.contentWindow.print();

                // as a fallback in case afterprint isn't supported, also remove
                // after a short delay so kiosk doesn't get stuck forever
                setTimeout(function() {
                    if (iframe.parentNode) {
                        iframe.parentNode.removeChild(iframe);
                    }
                    window.__kioskPrintLock = false;
                }, 5000);
            }, 300);
        })
        .catch(function(error) {
            console.error('[kioskAutoPrint] Error:', error);
            alert('Gagal cetak otomatis: ' + error.message);
            window.__kioskPrintLock = false;
        });
}
