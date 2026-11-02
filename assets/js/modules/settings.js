/**
 * Settings Module JavaScript
 * Professional modular design - NO QZ Tray (using PrintHelper)
 */

// Store current printer value from PHP (will be set inline)
let currentPrinter = '';


// Initialize settings module
function initSettings(printerName) {
    currentPrinter = printerName || '';
    
    console.log('✅ Settings module initialized');
    console.log('   Printer:', currentPrinter);
}

// Load printer list when the printer tab is shown (not immediately)
document.addEventListener('DOMContentLoaded', function() {
    var printerTabEl = document.getElementById('printer-tab');
    if (printerTabEl) {
        printerTabEl.addEventListener('shown.bs.tab', function() {
            loadPrinterList();
        });
        // if the tab was already active (e.g. user reloaded while viewing), load immediately
        if (printerTabEl.classList.contains('active')) {
            loadPrinterList();
        }
    }
    // always attempt to fetch the printer list on load so dropdowns can be populated
    // even if user doesn't click the tab (this is cheap once cached in session)
    loadPrinterList();

});

let printersLoaded = false;

function loadPrinterList() {
    if (printersLoaded) return; // already fetched once

    // mark loaded only after attempt completes (success or failure)
    // so that if the first request hangs we can retry later

    // show loading placeholder on selects (but keep them enabled)
    const placeholderOptions = document.createElement('option');
    placeholderOptions.value = '';
    placeholderOptions.textContent = '-- Memuat daftar printer --';
    const printerSel = document.getElementById('nama_printer') || document.getElementById('nama_printer_input');
    if (printerSel) {
        if (printerSel.tagName.toLowerCase() === 'select') {
            printerSel.innerHTML = '';
            printerSel.appendChild(placeholderOptions.cloneNode(true));
        } else {
            printerSel.value = '';
            printerSel.placeholder = '-- Memuat daftar printer --';
        }
    }

    // fetch relative endpoint (same folder as settings.js)
    fetch('get_printers.php')
        .then(response => response.json())
        .then(data => {
            console.log('📥 Printer list response:', data);
            let printers;
            if (data.success && data.printers && data.printers.length > 0) {
                printers = data.printers;
                if (data.fallback) {
                    console.warn('Menggunakan daftar printer fallback (tidak bisa membaca dari sistem)');
                }
            } else {
                console.error('Gagal memuat daftar printer:', data.error || 'Unknown error');
                printers = [
                    'Microsoft Print to PDF',
                    'EPSON TM-T82',
                    'EPSON TM-U220',
                    'Brother',
                    'Canon PIXMA',
                    'HP LaserJet'
                ];
            }

            populatePrinterDropdown('nama_printer', printers, currentPrinter);
        })
        .catch(error => {
            console.error('Error loading printers:', error);
            const fallbackPrinters = [
                'Microsoft Print to PDF',
                'EPSON TM-T82',
                'EPSON TM-U220',
                'Brother',
                'Canon PIXMA',
                'HP LaserJet'
            ];
            populatePrinterDropdown('nama_printer', fallbackPrinters, currentPrinter);
        })
        .finally(() => {
            // leave selects enabled; just mark as loaded
            printersLoaded = true;
        });
}

/**
 * Populate either a <select> element or an <input> with attached <datalist>.
 * selectId should be the base name (e.g. 'nama_printer_kecil').
 * If an input exists with id `${selectId}_input` and a datalist with
 * id `printer-list-<suffix>` (suffix after last underscore), it will be
 * populated instead of a traditional select. This keeps the previous
 * behaviour for backwards compatibility while enabling faster type-ahead.
 */
function populatePrinterDropdown(selectId, printers, selectedValue) {
    // try select first
    let el = document.getElementById(selectId);
    let isSelect = true;
    if (!el) {
        // try input variant (datalist)
        el = document.getElementById(selectId + '_input');
        isSelect = false;
    }
    if (!el) return;

    if (isSelect) {
        // clear and build options
        el.innerHTML = '';
        const emptyOption = document.createElement('option');
        emptyOption.value = '';
        emptyOption.textContent = '-- Pilih Printer --';
        el.appendChild(emptyOption);
        printers.forEach(printer => {
            const option = document.createElement('option');
            option.value = printer;
            option.textContent = printer;
            if (printer === selectedValue) option.selected = true;
            el.appendChild(option);
        });
        if (selectedValue && !printers.includes(selectedValue)) {
            const customOption = document.createElement('option');
            customOption.value = selectedValue;
            customOption.textContent = selectedValue + ' (Custom)';
            customOption.selected = true;
            el.appendChild(customOption);
        }
        console.log(`🧾 Dropdown ${selectId} now has ${el.options.length} options`);
    } else {
        // input + datalist mode
        el.value = selectedValue || '';
        // find corresponding datalist
        const parts = selectId.split('_');
        const suffix = parts[parts.length - 1];
        const datalistId = 'printer-list-' + suffix;
        const list = document.getElementById(datalistId);
        if (!list) return;
        list.innerHTML = '';
        printers.forEach(printer => {
            const option = document.createElement('option');
            option.value = printer;
            list.appendChild(option);
        });
        // if selectedValue not in list, we still keep it in input value
    }
}

function showTab(tabName, clickedElement) {
    // Hide all tabs
    const tabs = document.querySelectorAll('.settings-tab');
    tabs.forEach(tab => tab.style.display = 'none');
    
    // Show selected tab
    const selectedTab = document.getElementById(tabName);
    if (selectedTab) {
        selectedTab.style.display = 'block';
    }
    
    // Update active button
    const buttons = document.querySelectorAll('.list-group-item');
    buttons.forEach(btn => btn.classList.remove('active'));
    if (clickedElement) {
        clickedElement.classList.add('active');
        // Scroll active item into view smoothly if horizontally scrolled
        if (typeof clickedElement.scrollIntoView === 'function') {
            clickedElement.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }
    } else if (typeof window !== 'undefined' && window.event && window.event.target) {
        window.event.target.classList.add('active');
        if (typeof window.event.target.scrollIntoView === 'function') {
            window.event.target.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }
    }

    // Trigger preview update if layout tab or printer tab becomes visible
    if (typeof updatePreview === 'function') {
        setTimeout(updatePreview, 100);
    }
}

// Ensure tab clicks also scroll horizontal containers on mobile
document.addEventListener('DOMContentLoaded', function() {
    // Subtab links
    const subtabLinks = document.querySelectorAll('.settings-subtabs-scroll .nav-link, .settings-subpills-scroll .nav-link');
    subtabLinks.forEach(link => {
        link.addEventListener('shown.bs.tab', function(e) {
            if (typeof e.target.scrollIntoView === 'function') {
                e.target.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
            if (e.target.id === 'printer-layout-tab' && typeof updatePreview === 'function') {
                setTimeout(updatePreview, 100);
            }
        });
    });
});

console.log('✅ Settings.js loaded (QZ Tray removed - using PrintHelper)');

