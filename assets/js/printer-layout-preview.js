/**
 * PRINTER LAYOUT PREVIEW - JavaScript untuk Preview Struk
 * File: assets/js/printer-layout-preview.js
 * 
 * FUNGSI: Live preview struk penjualan saat setting ukran kertas & margin berubah
 * DIGUNAKAN DI: modules/settings/settings.php tab "Layout Printer Transaksi"
 * CATATAN: Preview menunjukkan representasi akurat dari hasil print thermal
 */

/**
 * Generate sample struk HTML untuk preview
 * FUNGSI: Membuat contoh struk untuk ditampilkan di preview area dengan ukuran font diperbesar
 * @returns {string} - HTML struk sample dengan font lebih besar untuk visibility
 */
function generateSampleReceipt() {
    const now = new Date();
    const date = now.toLocaleDateString('id-ID', { year: 'numeric', month: '2-digit', day: '2-digit' });
    const time = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    
    // Font size scaled up untuk preview sangat jelas (2.0x dari actual print size)
    const fontScaleFactor = 2.0;
    
    // Ambil font settings dari form inputs (dengan default fallback)
    const headFontSize = Math.round((parseFloat(document.getElementById('head_font_size')?.value || 9)) * fontScaleFactor);
    const headFontWeight = document.getElementById('head_font_weight')?.value || 'bold';
    const headFontFamily = document.getElementById('head_font_family')?.value || 'monospace';
    
    const infoFontSize = Math.round((parseFloat(document.getElementById('info_font_size')?.value || 6)) * fontScaleFactor);
    const infoFontWeight = document.getElementById('info_font_weight')?.value || 'normal';
    const infoFontFamily = document.getElementById('info_font_family')?.value || 'monospace';
    
    const productFontSize = Math.round((parseFloat(document.getElementById('product_font_size')?.value || 6)) * fontScaleFactor);
    const productFontWeight = document.getElementById('product_font_weight')?.value || 'normal';
    const productFontFamily = document.getElementById('product_font_family')?.value || 'monospace';
    
    const qtyFontSize = Math.round((parseFloat(document.getElementById('qty_font_size')?.value || 6)) * fontScaleFactor);
    const qtyFontWeight = document.getElementById('qty_font_weight')?.value || 'normal';
    const qtyFontFamily = document.getElementById('qty_font_family')?.value || 'monospace';
    
    const footerFontSize = Math.round((parseFloat(document.getElementById('footer_font_size')?.value || 6)) * fontScaleFactor);
    const footerFontWeight = document.getElementById('footer_font_weight')?.value || 'normal';
    const footerFontFamily = document.getElementById('footer_font_family')?.value || 'monospace';
    
    return `
        <div style="width: 100%; text-align: center; border-bottom: 1px dashed #000; margin-bottom: 4px; padding-bottom: 4px;">
            <div style="font-weight: ${headFontWeight}; font-size: ${headFontSize}px; font-family: ${headFontFamily}; margin-bottom: 2px;">TOKO BERAS SEJAHTERA</div>
            <div style="font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily}; margin-bottom: 1px;">Jl. Veteran III Tapos</div>
            <div style="font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily}; margin-bottom: 0.5px;">Telp: 08123456789</div>
        </div>
        
        <div style="margin-bottom: 3px; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily}; line-height: 1.2;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr style="margin: 0; padding: 0;">
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">No Struk</td>
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">: STR20260311001</td>
                </tr>
                <tr style="margin: 0; padding: 0;">
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">Tanggal</td>
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">: ${date} ${time}</td>
                </tr>
                <tr style="margin: 0; padding: 0;">
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">Kasir</td>
                    <td style="padding: 0 2px; line-height: 1.2; font-size: ${infoFontSize}px; font-weight: ${infoFontWeight}; font-family: ${infoFontFamily};">: Admin</td>
                </tr>
            </table>
        </div>
        
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 3px; font-size: ${productFontSize}px; padding: 0;">
            <tr style="margin: 0; padding: 0; border-bottom: 1px dashed #000;">
                <th style="border-bottom: 1px dashed #000; text-align: left; padding: 2px 0; font-size: ${productFontSize}px; font-weight: ${productFontWeight}; font-family: ${productFontFamily}; margin: 0; font-weight: bold; line-height: 1.1;">Produk</th>
                <th style="border-bottom: 1px dashed #000; text-align: right; padding: 2px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; font-weight: bold; line-height: 1.1;">Qty</th>
                <th style="border-bottom: 1px dashed #000; text-align: right; padding: 2px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; font-weight: bold; line-height: 1.1;">Subtotal</th>
            </tr>
            <tr style="margin: 0; padding: 0;">
                <td style="padding: 1px 0; font-size: ${productFontSize}px; font-weight: ${productFontWeight}; font-family: ${productFontFamily}; margin: 0; line-height: 1.1; word-wrap: break-word;">Beras Premium 5kg</td>
                <td style="padding: 1px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; line-height: 1.1; text-align: right;">2</td>
                <td style="padding: 1px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; line-height: 1.1; text-align: right;">180.000</td>
            </tr>
            <tr style="margin: 0; padding: 0;">
                <td style="padding: 1px 0; font-size: ${productFontSize}px; font-weight: ${productFontWeight}; font-family: ${productFontFamily}; margin: 0; line-height: 1.1; word-wrap: break-word;">Beras Putih 10kg</td>
                <td style="padding: 1px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; line-height: 1.1; text-align: right;">1</td>
                <td style="padding: 1px 0; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily}; margin: 0; line-height: 1.1; text-align: right;">350.000</td>
            </tr>
        </table>
        
        <div style="border-top: 1px dashed #000; padding-top: 3px; margin-bottom: 3px; font-weight: bold; font-size: ${qtyFontSize}px; font-family: ${qtyFontFamily}; line-height: 1.2;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; line-height: 1.1; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily};">
                <span>Subtotal:</span>
                <span>530.000</span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 2px; line-height: 1.1; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily};">
                <span>Diskon:</span>
                <span>-</span>
            </div>
            <div style="display: flex; justify-content: space-between; line-height: 1.1; font-size: ${qtyFontSize}px; font-weight: ${qtyFontWeight}; font-family: ${qtyFontFamily};">
                <span>TOTAL:</span>
                <span>530.000</span>
            </div>
        </div>
        
        <div style="text-align: center; margin-top: 3px; border-top: 1px dashed #000; padding-top: 2px; font-size: ${footerFontSize}px; font-weight: ${footerFontWeight}; font-family: ${footerFontFamily}; line-height: 1.2;">
            <div style="margin: 1px 0;">Terima Kasih Telah</div>
            <div style="margin: 1px 0;">Berbelanja Di Toko Kami</div>
        </div>
    `;
}

/**
 * Update preview struk sesuai setting
 * FUNGSI: Mengupdate styling preview container sesuai input margin, ukuran kertas, dan font
 * DIPANGGIL: Saat user mengubah nilai input atau page load
 * FITUR: Preview selalu di-regenerate saat ada perubahan, termasuk font changes
 */
function updatePreview() {
    const previewContainer = document.getElementById('printerLayoutPreview');
    if (!previewContainer) return;
    
    // Ambil nilai dari form
    const keratisWidth = parseFloat(document.getElementById('kertas_print_width')?.value || 58);
    const marginTop = parseFloat(document.getElementById('margin_print_top')?.value || 1.5);
    const marginBottom = parseFloat(document.getElementById('margin_print_bottom')?.value || 1.5);
    const marginLeft = parseFloat(document.getElementById('margin_print_left')?.value || 0);
    const marginRight = parseFloat(document.getElementById('margin_print_right')?.value || 0);
    
    // Kalkulasi ukuran preview (scale 5: 58mm jadi ~290px untuk tampilan sangat besar & jelas)
    const scale = 5;  // Diperbesar untuk preview sangat maksimal
    const previewWidth = keratisWidth * scale;
    const previewPaddingTop = marginTop * 3;  // Margin lebih terlihat
    const previewPaddingBottom = marginBottom * 3;
    const previewPaddingLeft = marginLeft * 3;
    const previewPaddingRight = marginRight * 3;
    
    // Terapkan style pada container
    previewContainer.style.width = previewWidth + 'px';
    previewContainer.style.padding = previewPaddingTop + 'px ' + previewPaddingRight + 'px ' + previewPaddingBottom + 'px ' + previewPaddingLeft + 'px';
    
    // ALWAYS regenerate content untuk ensure font changes terlihat
    // Ini memastikan bahwa setiap kali ada perubahan (size, weight, atau font family), preview terupdate
    previewContainer.innerHTML = generateSampleReceipt();
}

/**
 * Initialize preview on page load
 * FUNGSI: Setup preview saat halaman settings dimuat
 */
document.addEventListener('DOMContentLoaded', function() {
    // Cek apakah form layout printer ada di halaman
    const layoutForm = document.getElementById('printerLayoutForm');
    if (!layoutForm) return;
    
    // Initialize preview
    updatePreview();
    
    // Setup event listeners untuk update preview
    const inputFields = [
        'kertas_print_width', 'margin_print_top', 'margin_print_bottom', 'margin_print_left', 'margin_print_right',
        'head_font_size', 'head_font_weight', 'head_font_family',
        'footer_font_size', 'footer_font_weight', 'footer_font_family',
        'info_font_size', 'info_font_weight', 'info_font_family',
        'product_font_size', 'product_font_weight', 'product_font_family',
        'qty_font_size', 'qty_font_weight', 'qty_font_family'
    ];
    inputFields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            field.addEventListener('change', updatePreview);
            field.addEventListener('input', updatePreview);
        }
    });
});
