/**
 * Shared Document Preview Image Capture, Download, Web Share & WhatsApp Helper
 * Used by PO Barang and Pengiriman Antar Toko.
 */
(function (global) {
    'use strict';

    async function captureElementBlob(contentId) {
        const srcEl = document.getElementById(contentId || 'printPreviewContent');
        if (!srcEl || !srcEl.innerHTML.trim()) {
            throw new Error('Konten preview dokumen masih kosong.');
        }
        const h2c = global.__h2c_orig || global.html2canvas;
        if (typeof h2c !== 'function') {
            throw new Error('Pustaka html2canvas / html2pdf belum dimuat. Silakan muat ulang halaman.');
        }

        const targetWidth = 420;
        const wrapper = document.createElement('div');
        wrapper.style.cssText = 'position:fixed;left:0;top:0;width:' + targetWidth + 'px;max-width:' + targetWidth + 'px;min-width:' + targetWidth + 'px;background:#ffffff;padding:14px;box-sizing:border-box;z-index:-99999;opacity:1;visibility:visible;pointer-events:none;color:#000000;';
        wrapper.innerHTML = srcEl.innerHTML;
        wrapper.querySelectorAll('div, table').forEach(el => {
            if (el.style && el.style.width && el.style.width.indexOf('mm') !== -1) {
                el.style.width = '100%';
                el.style.maxWidth = '100%';
                el.style.boxSizing = 'border-box';
            }
        });
        document.body.appendChild(wrapper);

        try {
            const imgs = Array.from(wrapper.querySelectorAll('img'));
            await Promise.all(imgs.map(img => img.complete ? Promise.resolve() : new Promise(res => {
                img.onload = res;
                img.onerror = res;
            })));
            await new Promise(res => setTimeout(res, 60));

            const actualHeight = Math.max(wrapper.scrollHeight || 0, wrapper.offsetHeight || 0, 260);
            const canvas = await h2c(wrapper, {
                scale: 2,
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
            });
            if (!canvas || canvas.width === 0 || canvas.height === 0) {
                throw new Error('Canvas dokumen kosong.');
            }
            const dataUrl = canvas.toDataURL('image/png');
            let blob = await new Promise(resolve => {
                if (typeof canvas.toBlob === 'function') {
                    canvas.toBlob(resolve, 'image/png');
                } else {
                    resolve(null);
                }
            });
            if (!blob && dataUrl) {
                const resp = await fetch(dataUrl);
                blob = await resp.blob();
            }
            if (!blob) throw new Error('Gagal membuat gambar dokumen.');
            return { blob, dataUrl };
        } finally {
            if (wrapper.parentNode) wrapper.parentNode.removeChild(wrapper);
        }
    }

    async function downloadImage(contentId, fileNameBase, btn) {
        const orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>...';
        }
        try {
            const { blob } = await captureElementBlob(contentId);
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            const safeBase = String(fileNameBase || 'Dokumen').replace(/[^a-zA-Z0-9_-]/g, '_');
            a.href = url;
            a.download = safeBase + '.png';
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1500);
        } catch (err) {
            alert('Gagal mengunduh gambar: ' + (err && err.message ? err.message : err));
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        }
    }

    async function shareImage(contentId, fileNameBase, shareTitle, shareText, onFallback) {
        try {
            const { blob } = await captureElementBlob(contentId);
            const safeBase = String(fileNameBase || 'Dokumen').replace(/[^a-zA-Z0-9_-]/g, '_');
            const file = new File([blob], safeBase + '.png', { type: 'image/png' });
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                await navigator.share({
                    title: shareTitle || safeBase,
                    text: shareText || '',
                    files: [file]
                });
                return;
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
        }
        if (typeof onFallback === 'function') {
            onFallback();
        }
    }

    async function openWaModal(opts) {
        const modalEl = document.getElementById(opts.modalId || 'docWaModal');
        if (!modalEl) return;
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();

        const loadingEl = document.getElementById(opts.loadingId || 'docWaImageLoading');
        const wrapEl = document.getElementById(opts.wrapId || 'docWaImageWrap');
        const imgEl = document.getElementById(opts.imgId || 'docWaImagePreview');
        const textEl = document.getElementById(opts.textId || 'docWaTextPreview');
        const srcEl = document.getElementById(opts.contentId || 'printPreviewContent');

        if (textEl && srcEl) {
            textEl.value = (srcEl.innerText || '').replace(/\n{3,}/g, '\n\n').trim();
        }
        if (loadingEl) {
            loadingEl.innerHTML = '<i class="fas fa-spinner fa-spin fa-2x mb-2 text-success"></i><div>Membuat gambar dokumen...</div>';
            loadingEl.style.display = 'block';
        }
        if (wrapEl) wrapEl.style.display = 'none';

        try {
            const { dataUrl } = await captureElementBlob(opts.contentId || 'printPreviewContent');
            if (imgEl) imgEl.src = dataUrl;
            if (loadingEl) loadingEl.style.display = 'none';
            if (wrapEl) wrapEl.style.display = 'block';
        } catch (err) {
            console.error('[PosDocShare] Gagal membuat foto:', err);
            if (loadingEl) {
                loadingEl.innerHTML = '<span class="text-danger">Gagal membuat foto dokumen. Gunakan tab Teks.</span>';
            }
        }
    }

    function sendWa(phoneInputId, textId) {
        const phoneRaw = (document.getElementById(phoneInputId || 'docWaPhoneInput')?.value || '').replace(/[^0-9]/g, '');
        let phone = phoneRaw;
        if (phone.startsWith('0')) phone = '62' + phone.slice(1);
        const text = (document.getElementById(textId || 'docWaTextPreview')?.value || '').trim();
        const url = phone
            ? ('https://wa.me/' + phone + '?text=' + encodeURIComponent(text))
            : ('https://wa.me/?text=' + encodeURIComponent(text));
        global.open(url, '_blank');
    }

    async function downloadPdf(contentId, fileNameBase, btn) {
        const orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>...';
        }
        try {
            const srcEl = document.getElementById(contentId || 'printPreviewContent');
            if (!srcEl || !srcEl.innerHTML.trim()) {
                throw new Error('Konten preview dokumen masih kosong.');
            }
            const h2c = global.__h2c_orig || global.html2canvas;
            const JsPDFCtor = (global.jspdf && global.jspdf.jsPDF) ? global.jspdf.jsPDF : global.jsPDF;
            if (typeof h2c !== 'function' && typeof global.html2pdf !== 'function') {
                throw new Error('Pustaka html2pdf / html2canvas belum dimuat. Silakan muat ulang halaman.');
            }
            const safeBase = String(fileNameBase || 'Dokumen').replace(/[^a-zA-Z0-9_-]/g, '_');
            const targetWidth = 740;
            const wrapper = document.createElement('div');
            wrapper.style.cssText = 'position:fixed;left:0;top:0;width:' + targetWidth + 'px;max-width:' + targetWidth + 'px;min-width:' + targetWidth + 'px;background:#ffffff;color:#000000;padding:16px;box-sizing:border-box;z-index:-99999;opacity:1;visibility:visible;pointer-events:none;';
            wrapper.innerHTML = srcEl.innerHTML;
            wrapper.querySelectorAll('div, table').forEach(el => {
                if (el.style && el.style.width && el.style.width.indexOf('mm') !== -1) {
                    el.style.width = '100%';
                    el.style.maxWidth = '100%';
                    el.style.boxSizing = 'border-box';
                }
            });
            document.body.appendChild(wrapper);

            try {
                const imgs = Array.from(wrapper.querySelectorAll('img'));
                await Promise.all(imgs.map(img => img.complete ? Promise.resolve() : new Promise(res => {
                    img.onload = res;
                    img.onerror = res;
                })));
                await new Promise(res => setTimeout(res, 80));

                const actualHeight = Math.max(wrapper.scrollHeight || 0, wrapper.offsetHeight || 0, 300);

                if (typeof h2c === 'function' && typeof JsPDFCtor === 'function') {
                    const canvas = await h2c(wrapper, {
                        scale: 2,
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
                    });
                    if (!canvas || canvas.width === 0 || canvas.height === 0) {
                        throw new Error('Canvas PDF kosong.');
                    }
                    const imgData = canvas.toDataURL('image/jpeg', 0.96);
                    const pdf = new JsPDFCtor({ unit: 'mm', format: 'a4', orientation: 'portrait' });
                    const pageW = pdf.internal.pageSize.getWidth();
                    const pageH = pdf.internal.pageSize.getHeight();
                    const margin = 8;
                    const usableW = pageW - margin * 2;
                    const usableH = pageH - margin * 2;
                    const imgH = (canvas.height * usableW) / canvas.width;

                    let heightLeft = imgH;
                    let position = margin;
                    pdf.addImage(imgData, 'JPEG', margin, position, usableW, imgH);
                    heightLeft -= usableH;
                    while (heightLeft > 1) {
                        position = margin - (imgH - heightLeft);
                        pdf.addPage();
                        pdf.addImage(imgData, 'JPEG', margin, position, usableW, imgH);
                        heightLeft -= usableH;
                    }
                    pdf.save(safeBase + '.pdf');
                } else {
                    await global.html2pdf().set({
                        margin: [8, 8, 8, 8],
                        filename: safeBase + '.pdf',
                        image: { type: 'jpeg', quality: 0.96 },
                        html2canvas: {
                            scale: 2,
                            width: targetWidth,
                            height: actualHeight,
                            windowWidth: targetWidth,
                            windowHeight: actualHeight,
                            x: 0,
                            y: 0,
                            scrollX: 0,
                            scrollY: 0,
                            useCORS: true,
                            backgroundColor: '#ffffff',
                            logging: false
                        },
                        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
                    }).from(wrapper).save();
                }
            } finally {
                if (wrapper.parentNode) wrapper.parentNode.removeChild(wrapper);
            }
        } catch (err) {
            alert('Gagal mengunduh PDF: ' + (err && err.message ? err.message : err));
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        }
    }

    global.PosDocShare = {
        captureElementBlob,
        downloadImage,
        downloadPdf,
        shareImage,
        openWaModal,
        sendWa
    };
})(window);
