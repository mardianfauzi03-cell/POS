/**
 * Offline Barcode (Code 128B) & QR Code (ISO/IEC 18004) SVG Generator - POS Toko Beras
 * Zero external network/CDN dependencies; produces crisp print-ready SVG output.
 */
(function(window) {
    'use strict';

    // Standard Code 128 symbol bar/space module widths (0..106)
    const CODE128_PATTERNS = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232','2331112'
    ];

    function escXml(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, function(ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' }[ch];
        });
    }

    function encodeCode128B(text) {
        const raw = String(text || '').replace(/[^\x20-\x7E]/g, '').trim();
        if (!raw) return null;

        const codes = [104]; // Start Code B
        let checksum = 104;
        for (let i = 0; i < raw.length; i++) {
            const val = raw.charCodeAt(i) - 32;
            codes.push(val);
            checksum += val * (i + 1);
        }
        codes.push(checksum % 103);
        codes.push(106); // Stop

        const bars = [];
        let cursor = 0;
        for (let c = 0; c < codes.length; c++) {
            const pat = CODE128_PATTERNS[codes[c]];
            for (let j = 0; j < pat.length; j++) {
                const w = parseInt(pat.charAt(j), 10);
                if (j % 2 === 0) {
                    bars.push({ x: cursor, w: w });
                }
                cursor += w;
            }
        }
        return { text: raw, bars: bars, modules: cursor };
    }

    const POSBarcodeSvg = {
        toSvg: function(text, options) {
            const opts = options || {};
            const encoded = encodeCode128B(text);
            if (!encoded) {
                return '<div style="font-size:10px;color:#64748b;text-align:center;">(Tanpa Barcode)</div>';
            }
            const quiet = typeof opts.quiet === 'number' ? opts.quiet : 6;
            const totalW = encoded.modules + quiet * 2;
            const barH = typeof opts.barHeight === 'number' ? opts.barHeight : 34;
            const showText = opts.showText !== false;
            const textH = showText ? 12 : 0;
            const totalH = barH + textH + 2;

            let rects = '';
            for (let i = 0; i < encoded.bars.length; i++) {
                const b = encoded.bars[i];
                rects += '<rect x="' + (b.x + quiet) + '" y="1" width="' + b.w + '" height="' + barH + '" fill="#000000"/>';
            }

            let textEl = '';
            if (showText) {
                const textY = barH + 10;
                textEl = '<text x="' + (totalW / 2) + '" y="' + textY + '" text-anchor="middle" font-family="monospace" font-size="9" font-weight="bold" fill="#000000">' + escXml(encoded.text) + '</text>';
            }

            const widthAttr = opts.width || '100%';
            const heightAttr = opts.height || '100%';
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + totalW + ' ' + totalH + '" width="' + escXml(widthAttr) + '" height="' + escXml(heightAttr) + '" preserveAspectRatio="xMidYMid meet" shape-rendering="crispEdges">' +
                '<rect width="' + totalW + '" height="' + totalH + '" fill="#ffffff"/>' +
                rects + textEl + '</svg>';
        }
    };

    // ISO/IEC 18004 Byte-mode QR Code SVG Generator (ECC Level L, V1..V10)
    const POSQrGenerator = (function() {
        const EXP = new Uint8Array(512);
        const LOG = new Uint8Array(256);
        (function initGf() {
            let x = 1;
            for (let i = 0; i < 255; i++) {
                EXP[i] = x;
                LOG[x] = i;
                x <<= 1;
                if (x & 0x100) x ^= 0x11d;
            }
            for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
        })();

        function gfMul(a, b) {
            return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]];
        }

        function rsGenerator(deg) {
            let poly = [1];
            for (let i = 0; i < deg; i++) {
                const next = new Array(poly.length + 1).fill(0);
                const factor = EXP[i];
                for (let j = 0; j < poly.length; j++) {
                    next[j] ^= poly[j];
                    next[j + 1] ^= gfMul(poly[j], factor);
                }
                poly = next;
            }
            return poly;
        }

        function rsEncode(data, ecLen) {
            const gen = rsGenerator(ecLen);
            const buf = new Array(data.length + ecLen).fill(0);
            for (let i = 0; i < data.length; i++) buf[i] = data[i];
            for (let i = 0; i < data.length; i++) {
                const coef = buf[i];
                if (coef !== 0) {
                    for (let j = 1; j < gen.length; j++) {
                        buf[i + j] ^= gfMul(gen[j], coef);
                    }
                }
            }
            return buf.slice(data.length);
        }

        const VER_TABLE = [
            null,
            { total: 26, data: 19, ec: 7, blocks: [19], align: [] },
            { total: 44, data: 34, ec: 10, blocks: [34], align: [6, 18] },
            { total: 70, data: 55, ec: 15, blocks: [55], align: [6, 22] },
            { total: 100, data: 80, ec: 20, blocks: [80], align: [6, 26] },
            { total: 134, data: 108, ec: 26, blocks: [108], align: [6, 30] },
            { total: 172, data: 136, ec: 18, blocks: [68, 68], align: [6, 34] },
            { total: 196, data: 156, ec: 20, blocks: [78, 78], align: [6, 22, 38] },
            { total: 242, data: 194, ec: 24, blocks: [97, 97], align: [6, 24, 42] },
            { total: 292, data: 232, ec: 30, blocks: [116, 116], align: [6, 26, 46] },
            { total: 346, data: 274, ec: 18, blocks: [68, 68, 69, 69], align: [6, 28, 50] }
        ];

        function utf8Bytes(str) {
            if (typeof TextEncoder !== 'undefined') return Array.from(new TextEncoder().encode(str));
            const out = [];
            for (let i = 0; i < str.length; i++) out.push(str.charCodeAt(i) & 0xff);
            return out;
        }

        function encode(text) {
            const bytes = utf8Bytes(String(text || ''));
            let ver = 1;
            for (; ver < VER_TABLE.length; ver++) {
                const cap = VER_TABLE[ver].data - (ver < 10 ? 2 : 3);
                if (bytes.length <= cap) break;
            }
            if (ver >= VER_TABLE.length) return null;

            const spec = VER_TABLE[ver];
            const bits = [];
            const pushBits = (val, len) => {
                for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
            };

            pushBits(0b0100, 4);
            pushBits(bytes.length, ver < 10 ? 8 : 16);
            for (const b of bytes) pushBits(b, 8);
            const maxBits = spec.data * 8;
            pushBits(0, Math.min(4, maxBits - bits.length));
            while (bits.length % 8 !== 0) bits.push(0);

            const codewords = [];
            for (let i = 0; i < bits.length; i += 8) {
                let cw = 0;
                for (let j = 0; j < 8; j++) cw = (cw << 1) | bits[i + j];
                codewords.push(cw);
            }
            const pad = [0xec, 0x11];
            let pIdx = 0;
            while (codewords.length < spec.data) {
                codewords.push(pad[pIdx % 2]);
                pIdx++;
            }

            const dataBlocks = [];
            const ecBlocks = [];
            let off = 0;
            for (const bLen of spec.blocks) {
                const blk = codewords.slice(off, off + bLen);
                off += bLen;
                dataBlocks.push(blk);
                ecBlocks.push(rsEncode(blk, spec.ec));
            }

            const finalBytes = [];
            const maxData = Math.max(...spec.blocks);
            for (let i = 0; i < maxData; i++) {
                for (const b of dataBlocks) if (i < b.length) finalBytes.push(b[i]);
            }
            for (let i = 0; i < spec.ec; i++) {
                for (const e of ecBlocks) if (i < e.length) finalBytes.push(e[i]);
            }

            const size = ver * 4 + 17;
            const mat = Array.from({ length: size }, () => new Array(size).fill(-1));
            const res = Array.from({ length: size }, () => new Array(size).fill(false));

            function setMod(r, c, v, isFunc) {
                if (r < 0 || r >= size || c < 0 || c >= size) return;
                mat[r][c] = v ? 1 : 0;
                if (isFunc) res[r][c] = true;
            }

            function drawFinder(r0, c0) {
                for (let dr = -1; dr <= 7; dr++) {
                    for (let dc = -1; dc <= 7; dc++) {
                        const r = r0 + dr, c = c0 + dc;
                        if (r < 0 || r >= size || c < 0 || c >= size) continue;
                        const on = (dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6) &&
                            (dr === 0 || dr === 6 || dc === 0 || dc === 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
                        setMod(r, c, on, true);
                    }
                }
            }
            drawFinder(0, 0);
            drawFinder(0, size - 7);
            drawFinder(size - 7, 0);

            const ap = spec.align;
            for (let i = 0; i < ap.length; i++) {
                for (let j = 0; j < ap.length; j++) {
                    const r0 = ap[i], c0 = ap[j];
                    if ((r0 === 6 && c0 === 6) || (r0 === 6 && c0 === size - 7) || (r0 === size - 7 && c0 === 6)) continue;
                    for (let dr = -2; dr <= 2; dr++) {
                        for (let dc = -2; dc <= 2; dc++) {
                            const on = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                            setMod(r0 + dr, c0 + dc, on, true);
                        }
                    }
                }
            }

            for (let i = 8; i < size - 8; i++) {
                if (!res[6][i]) setMod(6, i, i % 2 === 0, true);
                if (!res[i][6]) setMod(i, 6, i % 2 === 0, true);
            }
            setMod(size - 8, 8, true, true);

            for (let i = 0; i < 9; i++) {
                if (i !== 6) {
                    res[8][i] = true;
                    res[i][8] = true;
                }
            }
            for (let i = 0; i < 8; i++) {
                res[8][size - 1 - i] = true;
                if (size - 1 - i !== size - 8) res[size - 1 - i][8] = true;
            }

            const allBits = [];
            for (const b of finalBytes) {
                for (let k = 7; k >= 0; k--) allBits.push((b >> k) & 1);
            }
            let bIdx = 0;
            let up = true;
            for (let right = size - 1; right >= 1; right -= 2) {
                if (right === 6) right = 5;
                for (let vert = 0; vert < size; vert++) {
                    const r = up ? (size - 1 - vert) : vert;
                    for (let dx = 0; dx < 2; dx++) {
                        const c = right - dx;
                        if (!res[r][c]) {
                            const bit = bIdx < allBits.length ? allBits[bIdx++] : 0;
                            const mask = ((r + c) % 2 === 0) ? 1 : 0;
                            mat[r][c] = bit ^ mask;
                        }
                    }
                }
                up = !up;
            }

            const fmtVal = 0b111011111000100;
            for (let i = 0; i < 15; i++) {
                const bit = (fmtVal >> i) & 1;
                if (i < 6) mat[i][8] = bit;
                else if (i < 8) mat[i + 1][8] = bit;
                else mat[size - 15 + i][8] = bit;

                if (i < 8) mat[8][size - 1 - i] = bit;
                else if (i < 9) mat[8][7] = bit;
                else mat[8][14 - i] = bit;
            }

            return mat;
        }

        function toSvg(text, px) {
            const mat = encode(text);
            if (!mat) {
                return '<div class="text-muted small p-2 border rounded">QR terlalu panjang.</div>';
            }
            const n = mat.length;
            const quiet = 2;
            const total = n + quiet * 2;
            let paths = '';
            for (let r = 0; r < n; r++) {
                for (let c = 0; c < n; c++) {
                    if (mat[r][c] === 1) {
                        paths += 'M' + (c + quiet) + ',' + (r + quiet) + 'h1v1h-1z';
                    }
                }
            }
            const sz = px || 120;
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' ' + total + '" width="' + sz + '" height="' + sz + '" shape-rendering="crispEdges" style="background:#ffffff;">' +
                '<rect width="' + total + '" height="' + total + '" fill="#ffffff"/>' +
                '<path d="' + paths + '" fill="#0f172a"/>' +
                '</svg>';
        }

        return { toSvg: toSvg };
    })();

    window.POSBarcodeSvg = POSBarcodeSvg;
    window.POSQrGenerator = POSQrGenerator;
})(window);
