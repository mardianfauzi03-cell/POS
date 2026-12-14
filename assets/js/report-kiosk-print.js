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
        'width: 100%;',
        'max-width: var(--paper-width, 210mm);',
        'min-height: auto;',
        'margin: 0 auto;',
        'background: #fff;',
        'box-sizing: border-box;',
        'border: 1px solid #222;',
        'padding: var(--page-margin, 10mm);',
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
        'body.report-print-window .no-print,',
        'body.report-print-window .hide-in-print,',
        'body.report-print-window .mobile-only-view,',
        'body.report-print-window .mobile-report-container,',
        'body.report-print-window .btn {',
        'display: none !important;',
        '}',
        'body.report-print-window .desktop-table-hide-mobile,',
        'body.report-print-window .desktop-report-table,',
        'body.report-print-window .hide-in-mobile {',
        'display: block !important;',
        '}',
        '@media print {',
        '@page {',
        'size: A4 portrait;',
        'margin: var(--page-margin, 10mm);',
        '}',
        'html, body.report-print-window {',
        'width: 100% !important;',
        'max-width: 100% !important;',
        'padding: 0 !important;',
        'margin: 0 !important;',
        'background: #fff;',
        '}',
        'body.report-print-window .report-sheet {',
        'width: 100% !important;',
        'max-width: 100% !important;',
        'min-height: auto;',
        'margin: 0 !important;',
        'border: 0;',
        'padding: 0 !important;',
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

            // Wait for images then print
            let printCalled = false;
            const attemptPrint = function() {
                if (printCalled) return;
                try {
                    if (popup.document && popup.document.body && popup.document.readyState) {
                        const imgs = Array.from(popup.document.querySelectorAll('img'));
                        const pending = imgs.filter(function(img) { return !img.complete; });
                        if (pending.length === 0) {
                            printCalled = true;
                            doPrint();
                            return;
                        }
                        let left = pending.length;
                        const safety = setTimeout(function() {
                            if (!printCalled) { printCalled = true; doPrint(); }
                        }, 2500);
                        const tick = function() {
                            left -= 1;
                            if (left <= 0 && !printCalled) {
                                clearTimeout(safety);
                                printCalled = true;
                                doPrint();
                            }
                        };
                        pending.forEach(function(img) {
                            img.addEventListener('load', tick, { once: true });
                            img.addEventListener('error', tick, { once: true });
                        });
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

    function isMobilePrintEnv() {
        var ua = navigator.userAgent || '';
        var isMobileUa = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(ua);
        var isStandalone = false;
        try {
            isStandalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches;
        } catch (e) {}
        return isMobileUa || isStandalone || (window.innerWidth > 0 && window.innerWidth <= 991.98);
    }

    function extractReportParts(htmlContent) {
        var styles = [];
        var sheetHtml = String(htmlContent || '');
        try {
            var parser = new DOMParser();
            var parsedDoc = parser.parseFromString(sheetHtml, 'text/html');
            if (parsedDoc && parsedDoc.head) {
                parsedDoc.head.querySelectorAll('style').forEach(function(st) {
                    styles.push(st.textContent || '');
                });
            }
            if (parsedDoc && parsedDoc.body) {
                var sheet = parsedDoc.body.querySelector('.report-sheet, .print-container');
                sheetHtml = sheet ? sheet.outerHTML : parsedDoc.body.innerHTML;
            }
        } catch (e) {
            console.warn('[report-kiosk-print] parse error:', e);
        }
        return {
            styles: styles.join('\n'),
            bodyHtml: sheetHtml
        };
    }

    function ensureDirectPrintStyle() {
        if (document.getElementById('posDirectReportPrintStyle')) return;
        var st = document.createElement('style');
        st.id = 'posDirectReportPrintStyle';
        st.textContent = [
            '#posDirectReportPrintRoot { display: none; }',
            '#posDirectReportPrintRoot .hide-in-print,',
            '#posDirectReportPrintRoot .mobile-only-view,',
            '#posDirectReportPrintRoot .mobile-report-container,',
            '#posDirectReportPrintRoot .no-print,',
            '#posDirectReportPrintRoot .btn { display: none !important; }',
            '#posDirectReportPrintRoot .desktop-table-hide-mobile,',
            '#posDirectReportPrintRoot .desktop-report-table,',
            '#posDirectReportPrintRoot .hide-in-mobile { display: block !important; }',
            '#posDirectReportPrintRoot .table-scroll-container { max-height: none !important; overflow: visible !important; }',
            '#posDirectReportPrintRoot table { width: 100% !important; border-collapse: collapse !important; margin-top: 8px; }',
            '#posDirectReportPrintRoot th, #posDirectReportPrintRoot td { border: 1px solid #222 !important; padding: 5px 6px !important; font-size: 11px !important; color: #111 !important; white-space: normal !important; word-break: break-word; }',
            '#posDirectReportPrintRoot th { background: #f1f5f9 !important; font-weight: 700 !important; }',
            '#posDirectReportPrintRoot h2 { text-align: center; font-size: 17px; font-weight: 700; margin: 0 0 10px; }',
            '#posMobileReportPrintOverlay { position: fixed; inset: 0; z-index: 2050; background: #f1f5f9; display: flex; flex-direction: column; }',
            '#posMobileReportPrintOverlay .mpr-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: calc(10px + env(safe-area-inset-top, 0px)) 12px 10px 12px; background: #1e293b; color: #fff; flex-shrink: 0; }',
            '#posMobileReportPrintOverlay .mpr-body { flex: 1 1 auto; min-height: 0; overflow: auto; padding: 10px; -webkit-overflow-scrolling: touch; }',
            '#posMobileReportPrintOverlay .mpr-paper { background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 12px; min-width: 100%; width: max-content; max-width: none; color: #111; }',
            '#posMobileReportPrintOverlay .mpr-paper .hide-in-print, #posMobileReportPrintOverlay .mpr-paper .mobile-only-view, #posMobileReportPrintOverlay .mpr-paper .mobile-report-container, #posMobileReportPrintOverlay .mpr-paper .no-print, #posMobileReportPrintOverlay .mpr-paper .btn { display: none !important; }',
            '#posMobileReportPrintOverlay .mpr-paper .desktop-table-hide-mobile, #posMobileReportPrintOverlay .mpr-paper .desktop-report-table, #posMobileReportPrintOverlay .mpr-paper .hide-in-mobile { display: block !important; }',
            '#posMobileReportPrintOverlay .mpr-paper .table-scroll-container { max-height: none !important; overflow: visible !important; }',
            '#posMobileReportPrintOverlay .mpr-paper table { width: 100%; border-collapse: collapse; font-size: 11.5px; }',
            '#posMobileReportPrintOverlay .mpr-paper th, #posMobileReportPrintOverlay .mpr-paper td { border: 1px solid #334155 !important; padding: 5px 7px !important; color: #111 !important; white-space: normal !important; display: table-cell !important; width: auto !important; text-align: left !important; }',
            '#posMobileReportPrintOverlay .mpr-paper table thead { display: table-header-group !important; }',
            '#posMobileReportPrintOverlay .mpr-paper table tbody { display: table-row-group !important; }',
            '#posMobileReportPrintOverlay .mpr-paper table tr { display: table-row !important; border: none !important; padding: 0 !important; margin: 0 !important; }',
            '#posMobileReportPrintOverlay .mpr-paper table td[data-label]::before { display: none !important; }',
            '#posMobileReportPrintOverlay .mpr-foot { display: flex; gap: 8px; padding: 10px 12px calc(12px + env(safe-area-inset-bottom, 0px)) 12px; background: #fff; border-top: 1px solid #cbd5e1; flex-shrink: 0; }',
            '@media print {',
            'html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }',
            'body > *:not(#posDirectReportPrintRoot) { display: none !important; visibility: hidden !important; }',
            '#posDirectReportPrintRoot { display: block !important; visibility: visible !important; width: 100% !important; max-width: 100% !important; background: #fff !important; margin: 0 !important; padding: 0 !important; }',
            '#posDirectReportPrintRoot .report-sheet, #posDirectReportPrintRoot .print-container { width: 100% !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; border: none !important; box-shadow: none !important; }',
            '#posDirectReportPrintRoot td[style*="text-align: right"], #posDirectReportPrintRoot td.text-end { text-align: right !important; }',
            '#posDirectReportPrintRoot * { visibility: visible !important; }',
            '#posDirectReportPrintRoot table { display: table !important; }',
            '#posDirectReportPrintRoot thead { display: table-header-group !important; }',
            '#posDirectReportPrintRoot tbody { display: table-row-group !important; }',
            '#posDirectReportPrintRoot tfoot { display: table-footer-group !important; }',
            '#posDirectReportPrintRoot tr { display: table-row !important; }',
            '#posDirectReportPrintRoot th, #posDirectReportPrintRoot td { display: table-cell !important; width: auto !important; }',
            '#posDirectReportPrintRoot td[data-label]::before { display: none !important; }',
            '}'
        ].join('\n');
        document.head.appendChild(st);
    }

    function printViaDirectTopDocument(parts, htmlContent) {
        ensureDirectPrintStyle();
        var oldRoot = document.getElementById('posDirectReportPrintRoot');
        if (oldRoot && oldRoot.parentNode) oldRoot.parentNode.removeChild(oldRoot);

        var root = document.createElement('div');
        root.id = 'posDirectReportPrintRoot';
        root.innerHTML = parts.bodyHtml;
        document.body.appendChild(root);

        var cleaned = false;
        var cleanup = function() {
            if (cleaned) return;
            cleaned = true;
            window.removeEventListener('afterprint', cleanup);
            if (root && root.parentNode) root.parentNode.removeChild(root);
        };
        window.addEventListener('afterprint', cleanup);
        setTimeout(cleanup, 20000);

        setTimeout(function() {
            try {
                window.print();
            } catch (err) {
                console.warn('[report-kiosk-print] window.print() error:', err);
                cleanup();
                printViaPopup(htmlContent, 'Cetak Laporan', function() {});
            }
        }, 150);
    }

    function showMobilePrintPreview(htmlContent, title, resolve) {
        ensureDirectPrintStyle();
        var existing = document.getElementById('posMobileReportPrintOverlay');
        if (existing && existing.parentNode) existing.parentNode.removeChild(existing);

        var parts = extractReportParts(htmlContent);
        var overlay = document.createElement('div');
        overlay.id = 'posMobileReportPrintOverlay';
        overlay.innerHTML = [
            '<div class="mpr-head">',
            '  <div class="fw-bold text-truncate" style="font-size:15px;"><i class="fas fa-print me-2"></i>' + escHtml(title) + '</div>',
            '  <button type="button" class="btn-close btn-close-white" id="mprCloseTop" aria-label="Tutup"></button>',
            '</div>',
            '<div class="mpr-body">',
            '  <div class="mpr-paper">' + parts.bodyHtml + '</div>',
            '</div>',
            '<div class="mpr-foot">',
            '  <button type="button" class="btn btn-outline-secondary flex-shrink-0" id="mprCloseBtn" style="min-height:44px;">Tutup</button>',
            (typeof window.PrintServiceClient !== 'undefined' && typeof window.PrintServiceClient.printDocument === 'function'
                ? '  <button type="button" class="btn btn-primary fw-bold flex-shrink-0" id="mprThermalBtn" style="min-height:44px;"><i class="fas fa-bluetooth me-1"></i> Thermal</button>'
                : ''),
            '  <button type="button" class="btn btn-success fw-bold flex-grow-1" id="mprPrintBtn" style="min-height:44px;"><i class="fas fa-print me-1"></i> Cetak / Simpan PDF</button>',
            '</div>'
        ].join('');

        document.body.appendChild(overlay);

        var closeOverlay = function(resultVal) {
            if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
            resolve(!!resultVal);
        };

        overlay.querySelector('#mprCloseTop').addEventListener('click', function() { closeOverlay(false); });
        overlay.querySelector('#mprCloseBtn').addEventListener('click', function() { closeOverlay(false); });
        var thermalBtn = overlay.querySelector('#mprThermalBtn');
        if (thermalBtn) {
            thermalBtn.addEventListener('click', function() {
                var rows = [];
                var subtitleParts = [];
                overlay.querySelectorAll('.mpr-paper .slip-header p, .mpr-paper .report-header p').forEach(function(p) {
                    var t = (p.textContent || '').replace(/\s+/g, ' ').trim();
                    if (t) subtitleParts.push(t);
                });
                overlay.querySelectorAll('.mpr-paper table tbody tr').forEach(function(tr) {
                    var cols = Array.from(tr.querySelectorAll('th, td')).map(function(cell) {
                        return (cell.textContent || '').replace(/\s+/g, ' ').trim();
                    }).filter(Boolean);
                    if (cols.length === 2) {
                        rows.push({ label: cols[0], value: cols[1] });
                    } else if (cols.length >= 3) {
                        rows.push({ label: cols[0] + ' ' + cols[1], value: cols[cols.length - 1] });
                    } else if (cols.length === 1) {
                        rows.push({ label: cols[0] });
                    }
                });
                window.PrintServiceClient.printDocument({
                    docType: 'report',
                    docRef: 'RPT-' + Date.now(),
                    docData: {
                        title: String(title || 'LAPORAN').toUpperCase(),
                        subtitle: subtitleParts.join(' | '),
                        rows: rows
                    },
                    triggerButton: thermalBtn,
                    allowBrowserFallback: false,
                    onSuccess: function(r) { alert((r && r.message) || 'Laporan berhasil dicetak ke printer thermal.'); },
                    onError: function(msg) { alert(msg || 'Gagal mencetak thermal.'); }
                });
            });
        }
        overlay.querySelector('#mprPrintBtn').addEventListener('click', function() {
            printViaDirectTopDocument(parts, htmlContent);
            resolve(true);
        });
    }

    function printViaIframe(htmlContent, resolve) {
        const iframe = document.createElement('iframe');
        iframe.style.position = 'fixed';
        iframe.style.left = '-9999px';
        iframe.style.top = '0';
        iframe.style.width = '210mm';
        iframe.style.height = '297mm';
        iframe.style.border = '0';
        iframe.style.opacity = '0';
        iframe.style.pointerEvents = 'none';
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
            setTimeout(function() {
                cleanupIframe(iframe);
            }, 60000);

            setTimeout(function() {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                } catch (err) {
                    console.warn('[report-kiosk-print] iframe print() error:', err);
                    cleanupIframe(iframe);
                    resolve(false);
                }
            }, 300);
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
            if (isMobilePrintEnv()) {
                showMobilePrintPreview(htmlContent, title, resolve);
                return;
            }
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
