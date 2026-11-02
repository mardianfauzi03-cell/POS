/**
 * Print Helper - Native Browser Print
 * No external dependencies (QZ Tray removed)
 * Simple, clean, professional
 */

const PrintHelper = {
    /**
     * Print document dengan native browser print dialog
     * @param {Object} options - Print options
     * @param {string} options.title - Document title
     * @param {string} options.content - HTML content to print
     * @param {string} options.printerType - 'small' (58mm) or 'large' (A4)
     * @param {boolean} options.autoClose - Auto close window after print (default: true)
     */
    print: function(options) {
        const {
            title = 'Print Document',
            content = '',
            printerType = 'small',
            autoClose = true
        } = options;

        // Validate content
        if (!content) {
            console.error('PrintHelper: No content provided');
            alert('❌ Tidak ada konten untuk dicetak');
            return;
        }

        // Create print window
        const printWindow = window.open('', '_blank', 'width=800,height=600');
        
        if (!printWindow) {
            console.error('PrintHelper: Popup blocked');
            alert('⚠️ Pop-up diblokir! Silakan izinkan pop-up untuk mencetak.');
            return;
        }

        // Get printer size from type
        const paperWidth = printerType === 'small' ? '58mm' : '210mm'; // A4 width
        
        // Build print HTML
        const printHTML = `
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>${title}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Courier New', monospace;
            font-size: ${printerType === 'small' ? '12px' : '14px'};
            line-height: 1.4;
            padding: 10mm;
            background: #fff;
        }
        
        /* Print-specific styles */
        @media print {
            body {
                padding: 0;
            }
            
            @page {
                size: ${paperWidth} auto;
                margin: 5mm;
            }
            
            .no-print {
                display: none !important;
            }
        }
        
        /* Toolbar styles */
        .print-toolbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: #333;
            color: #fff;
            padding: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            z-index: 1000;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .print-toolbar button {
            padding: 10px 20px;
            margin: 0 5px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }
        
        .btn-print {
            background: #28a745;
            color: white;
        }
        
        .btn-print:hover {
            background: #218838;
        }
        
        .btn-close {
            background: #dc3545;
            color: white;
        }
        
        .btn-close:hover {
            background: #c82333;
        }
        
        /* Content area */
        .print-content {
            margin-top: 80px;
        }
        
        @media print {
            .print-content {
                margin-top: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Print Toolbar (hidden when printing) -->
    <div class="print-toolbar no-print">
        <div>
            <strong>📄 ${title}</strong>
            <span style="margin-left: 20px; opacity: 0.8;">
                Printer: ${printerType === 'small' ? '58mm (Thermal)' : 'A4 (Standar)'}
            </span>
        </div>
        <div>
            <button class="btn-print" onclick="window.print()">
                🖨️ Cetak
            </button>
            <button class="btn-close" onclick="window.close()">
                ❌ Tutup
            </button>
        </div>
    </div>
    
    <!-- Print Content -->
    <div class="print-content">
        ${content}
    </div>
    
    <script>
        // Auto-close after print (optional)
        ${autoClose ? `
        window.onafterprint = function() {
            setTimeout(function() {
                window.close();
            }, 100);
        };
        ` : ''}
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+P or Cmd+P - Print
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                window.print();
            }
            // Esc - Close
            if (e.key === 'Escape') {
                window.close();
            }
        });
    </script>
</body>
</html>
        `;
        
        // Write HTML to print window
        printWindow.document.write(printHTML);
        printWindow.document.close();
        
        // Focus the print window
        printWindow.focus();
        
        console.log('PrintHelper: Print window opened successfully');
    },
    
    /**
     * Create print button element
     * @param {Object} options - Button options
     * @returns {HTMLButtonElement}
     */
    createPrintButton: function(options) {
        const {
            text = 'Cetak',
            className = 'btn btn-primary',
            icon = 'fas fa-print',
            onClick = null
        } = options;
        
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.innerHTML = `<i class="${icon}"></i> ${text}`;
        
        if (onClick) {
            button.addEventListener('click', onClick);
        }
        
        return button;
    },
    
    /**
     * Format currency for Indonesia
     * @param {number} amount
     * @returns {string}
     */
    formatCurrency: function(amount) {
        return 'Rp ' + parseInt(amount).toLocaleString('id-ID');
    },
    
    /**
     * Format date for Indonesia
     * @param {Date|string} date
     * @returns {string}
     */
    formatDate: function(date) {
        const d = new Date(date);
        return d.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }
};

// Export untuk digunakan di module lain
if (typeof module !== 'undefined' && module.exports) {
    module.exports = PrintHelper;
}

// Global access
window.PrintHelper = PrintHelper;

console.log('✅ PrintHelper loaded (QZ Tray removed - using native browser print)');
