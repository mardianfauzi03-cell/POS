(function() {
    'use strict';

    const REPORT_PRINT_BASE_CSS = [
        'body.report-print-window {',
        'font-family: Arial, sans-serif;',
        'margin: 0;',
        'padding: 16px;',
        'background: #efefef;',
        'font-size: var(--report-body-font-size, 12px);',
        'color: #111;',
        '}',
        'body.report-print-window .report-sheet {',
        'width: 190mm;',
        'min-height: 277mm;',
        'margin: 0 auto;',
        'background: #fff;',
        'box-sizing: border-box;',
        'border: 1px solid #222;',
        'padding: 10mm;',
        '}',
        'body.report-print-window h2 {',
        'text-align: center;',
        'margin: 0 0 12px;',
        'font-size: 18px;',
        'font-weight: 700;',
        '}',
        'body.report-print-window p {',
        'text-align: right;',
        'margin: 0 0 12px;',
        'color: #333;',
        '}',
        'body.report-print-window table {',
        'width: 100%;',
        'border-collapse: collapse;',
        'margin-top: 8px;',
        'border: 1.5px solid #111;',
        'table-layout: auto;',
        '}',
        'body.report-print-window th, body.report-print-window td {',
        'border: 1px solid #111;',
        'padding: 6px 7px;',
        'text-align: left;',
        'font-size: var(--report-table-font-size, 12px);',
        'vertical-align: top;',
        'color: #111;',
        'word-break: break-word;',
        '}',
        'body.report-print-window th {',
        'background-color: #ececec;',
        'font-weight: 700;',
        '}',
        'body.report-print-window .badge {',
        'padding: 2px 6px;',
        'border-radius: 2px;',
        'border: 1px solid #111;',
        'background: #fff !important;',
        'color: #111 !important;',
        '}',
        'body.report-print-window .print-summary {',
        'margin-top: 12px;',
        'border-top: 1.5px solid #111;',
        'padding-top: 8px;',
        '}',
        'body.report-print-window .table-scroll-container {',
        'overflow: visible !important;',
        'max-height: none !important;',
        '}',
        'body.report-print-window .no-print {',
        'display: none !important;',
        '}',
        '@media print {',
        '@page {',
        'size: A4 portrait;',
        'margin: 10mm;',
        '}',
        'body.report-print-window {',
        'padding: 0;',
        'margin: 0;',
        'background: #fff;',
        '}',
        'body.report-print-window .report-sheet {',
        'width: 100%;',
        'min-height: auto;',
        'margin: 0;',
        'border: 0;',
        'padding: 0;',
        '}',
        '}'
    ].join('');

    function escHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function cleanupIframe(iframe) {
        try {
            if (iframe && iframe.parentNode) {
                iframe.parentNode.removeChild(iframe);
            }
        } catch (e) {
            console.warn('[report-kiosk-print] cleanup error:', e);
        }
    }

    function normalizeReportPaperWidth(paperWidth) {
        const raw = String(paperWidth || '').trim();
        const mmMatch = raw.match(/^(\d+(?:\.\d+)?)mm$/i);
        if (mmMatch) {
            const mmValue = parseFloat(mmMatch[1]);
            if (!Number.isNaN(mmValue) && mmValue > 0 && mmValue < 150) {
                return '210mm';
            }
        }
        return raw || '210mm';
    }

    function normalizeCssHref(cssHref) {
        const href = String(cssHref || '').trim();
        if (!href) {
            return '';
        }
        try {
            return new URL(href, window.location.href).href;
        } catch (e) {
            console.warn('[report-kiosk-print] Invalid cssHref:', href, e);
            return '';
        }
    }

    function printViaPopup(htmlContent, title, resolve) {
        const popup = window.open('', '_blank', 'width=1200,height=900');
        if (!popup) {
            return false;
        }

        try {
            popup.document.open();
            popup.document.write(htmlContent);
            popup.document.close();
            popup.focus();

            const doPrint = function() {
                try {
                    let autoClosed = false;
                    const closePopup = function() {
                        if (autoClosed) {
                            return;
                        }
                        autoClosed = true;
                        try {
                            popup.close();
                        } catch (e) {
                            console.warn('[report-kiosk-print] popup close error:', e);
                        }
                    };

                    popup.onafterprint = function() {
                        closePopup();
                        resolve(true);
                    };

                    setTimeout(function() {
                        closePopup();
                        resolve(true);
                    }, 3000);

                    popup.print();
                } catch (err) {
                    console.warn('[report-kiosk-print] popup print() error:', err);
                    try {
                        popup.close();
                    } catch (e) {}
                    resolve(false);
                }
            };

            // More reliable timing - wait for popup to be ready
            // Chrome needs extra time for CSS to load
            let printCalled = false;
            const attemptPrint = function() {
                if (printCalled) return;
                try {
                    if (popup.document && popup.document.body && popup.document.readyState) {
                        printCalled = true;
                        doPrint();
                    }
                } catch (e) {
                    // Popup might have been closed, ignore
                }
            };

            // Set up multiple attempts with increasing delays
            // This handles different timing scenarios in different browsers
            setTimeout(attemptPrint, 300);  // Initial attempt
            setTimeout(attemptPrint, 600);  // Second attempt
            setTimeout(attemptPrint, 1000); // Final attempt

            // Also set up load event as backup
            try {
                popup.onload = function() {
                    attemptPrint();
                };
            } catch (e) {}

            return true;
        } catch (err) {
            console.warn('[report-kiosk-print] popup write error:', err);
            try {
                popup.close();
            } catch (e) {}
            return false;
        }
    }

    function printViaIframe(htmlContent, resolve) {
        const iframe = document.createElement('iframe');
        iframe.style.position = 'fixed';
        iframe.style.right = '0';
        iframe.style.bottom = '0';
        iframe.style.width = '0';
        iframe.style.height = '0';
        iframe.style.border = '0';
        iframe.setAttribute('aria-hidden', 'true');
        document.body.appendChild(iframe);

        try {
            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(htmlContent);
            doc.close();

            iframe.contentWindow.onafterprint = function() {
                cleanupIframe(iframe);
                resolve(true);
            };

            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            } catch (err) {
                console.warn('[report-kiosk-print] iframe print() error:', err);
                cleanupIframe(iframe);
                resolve(false);
            }
        } catch (err) {
            console.warn('[report-kiosk-print] iframe write error:', err);
            cleanupIframe(iframe);
            resolve(false);
        }
    }

    window.printHtmlWithKiosk = function(htmlContent, titleText) {
        return new Promise(function(resolve) {
            if (!htmlContent || !String(htmlContent).trim()) {
                resolve(false);
                return;
            }

            const title = titleText || 'Cetak Laporan';
            const popupReady = printViaPopup(htmlContent, title, resolve);
            if (!popupReady) {
                printViaIframe(htmlContent, resolve);
            }
        });
    };

    window.buildReportPrintHtml = function(options) {
        const opts = options || {};
        const title = opts.title || 'Laporan';
        const cssHref = normalizeCssHref(opts.cssHref || '');
        const paperWidth = normalizeReportPaperWidth(opts.paperWidth || '210mm');
        const pageMargin = opts.pageMargin || '10mm';
        const bodyFontSize = opts.bodyFontSize || '12px';
        const tableFontSize = opts.tableFontSize || '12px';
        const bodyClass = opts.bodyClass || 'report-print-window';
        const contentHtml = opts.contentHtml || '';

        return [
            '<!DOCTYPE html>',
            '<html>',
            '<head>',
            '<meta charset="UTF-8">',
            '<title>' + escHtml(title) + '</title>',
            cssHref ? '<link rel="stylesheet" href="' + escHtml(cssHref) + '">' : '',
            '<style>',
            ':root {',
            '--paper-width: ' + paperWidth + ';',
            '--page-margin: ' + pageMargin + ';',
            '--report-body-font-size: ' + bodyFontSize + ';',
            '--report-table-font-size: ' + tableFontSize + ';',
            '}',
            REPORT_PRINT_BASE_CSS,
            '</style>',
            '</head>',
            '<body class="' + escHtml(bodyClass) + '">',
            '<div class="report-sheet">',
            contentHtml,
            '</div>',
            '</body>',
            '</html>'
        ].join('');
    };

    window.buildReportPrintHtmlSimple = function(title, cssHref, paperWidth, pageMargin, bodyFontSize, tableFontSize, bodyClass, contentHtml) {
        return window.buildReportPrintHtml({
            title: title,
            cssHref: cssHref,
            paperWidth: paperWidth,
            pageMargin: pageMargin,
            bodyFontSize: bodyFontSize,
            tableFontSize: tableFontSize,
            bodyClass: bodyClass,
            contentHtml: contentHtml
        });
    };
})();
