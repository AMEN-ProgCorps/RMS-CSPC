/**
 * Dynamic QR Code Print Modal Script
 * Handles the movable QR code arrangement, sizing, and printing functionality.
 */

// Track current page layout: 'portrait' or 'landscape'
var _qrPageLayout = 'portrait';
// Track current paper size: 'letter', 'a4', 'folio', or 'legal'
var _qrPaperSize = 'letter';
// Track current QR code size: 'small', 'medium', or 'big'
var _qrCodeSize = 'big';
// Track whether to include QR code text/digits below the QR image
var _includeQrCodeText = false;
// Calculated font size to ensure text fits in a single line
var _calculatedFontSize = '11px';

// Paper size definitions (at 96 DPI for preview canvas + exact CSS units for @page printing)
var PAPER_SIZES = {
    letter: {
        portraitW: 816,   // 8.5in
        portraitH: 1056,  // 11in
        cssW: '8.5in',
        cssH: '11in',
        pagePortrait: 'letter portrait',
        pageLandscape: 'letter landscape'
    },
    a4: {
        portraitW: 794,   // 210mm
        portraitH: 1123,  // 297mm
        cssW: '210mm',
        cssH: '297mm',
        pagePortrait: 'A4 portrait',
        pageLandscape: 'A4 landscape'
    },
    folio: {
        portraitW: 816,   // 8.5in
        portraitH: 1248,  // 13in (Long / Folio)
        cssW: '8.5in',
        cssH: '13in',
        pagePortrait: '8.5in 13in',
        pageLandscape: '13in 8.5in'
    },
    legal: {
        portraitW: 816,   // 8.5in
        portraitH: 1344,  // 14in
        cssW: '8.5in',
        cssH: '14in',
        pagePortrait: 'legal portrait',
        pageLandscape: 'legal landscape'
    }
};

function applyPaperDimensions() {
    var pc = document.getElementById('printPaperContainer');
    var dc = document.getElementById('draggableQrContainer');
    if (!pc) return;
    var spec = PAPER_SIZES[_qrPaperSize] || PAPER_SIZES.letter;
    var w = _qrPageLayout === 'portrait' ? spec.portraitW : spec.portraitH;
    var h = _qrPageLayout === 'portrait' ? spec.portraitH : spec.portraitW;
    pc.style.width = w + 'px';
    pc.style.height = h + 'px';

    if (dc) {
        var maxLeft = Math.max(0, pc.offsetWidth - dc.offsetWidth);
        var maxTop = Math.max(0, pc.offsetHeight - dc.offsetHeight);
        var curLeft = parseFloat(dc.style.left) || 0;
        var curTop = parseFloat(dc.style.top) || 0;
        dc.style.left = Math.max(0, Math.min(curLeft, maxLeft)) + 'px';
        dc.style.top = Math.max(0, Math.min(curTop, maxTop)) + 'px';
    }
}

window.changePaperSize = function(paperKey) {
    if (!PAPER_SIZES[paperKey]) return;
    _qrPaperSize = paperKey;
    var paperSelect = document.getElementById('qrPaperSizeSelect');
    if (paperSelect && paperSelect.value !== paperKey) {
        paperSelect.value = paperKey;
    }
    applyPaperDimensions();
};

// QR Code Sizing Configurations
var SIZE_CONFIGS = {
    small: {
        containerW: 80,
        imgW: 64,
        imgH: 64,
        fontSize: '8px',
        fontSizePt: '8pt',
        gap: '2px',
        padding: '6px'
    },
    medium: {
        containerW: 110,
        imgW: 90,
        imgH: 90,
        fontSize: '9px',
        fontSizePt: '9.5pt',
        gap: '3px',
        padding: '7px'
    },
    big: {
        containerW: 150,
        imgW: 130,
        imgH: 130,
        fontSize: '11px',
        fontSizePt: '11pt',
        gap: '4px',
        padding: '8px'
    }
};

// Calculate and auto-fit font size for QR digits
window.updateQrTextFontSize = function() {
    var txt = document.getElementById('dynamicQrText');
    if (!txt) return;
    var config = SIZE_CONFIGS[_qrCodeSize] || SIZE_CONFIGS['big'];
    var paddingVal = parseFloat(config.padding) || 0;
    // Account for 2px dashed border on each side (4px) so the text fits cleanly inside the QR width
    var maxTextWidth = Math.min(config.containerW - (paddingVal * 2) - 4, config.imgW);
    var baseFontSize = parseFloat(config.fontSize) || 11;

    // Temporarily measure intrinsic text width as inline-block (width: auto) so width: 100% doesn't inflate scrollWidth
    var prevDisplay = txt.style.display;
    var prevVisibility = txt.style.visibility;
    var prevWidth = txt.style.width;
    txt.style.visibility = 'hidden';
    txt.style.display = 'inline-block';
    txt.style.width = 'auto';

    var size = baseFontSize;
    txt.style.fontSize = size + 'px';
    while (txt.offsetWidth > maxTextWidth && size > 4) {
        size = Math.round((size - 0.25) * 100) / 100;
        txt.style.fontSize = size + 'px';
    }
    _calculatedFontSize = txt.style.fontSize;

    // Restore layout state
    txt.style.width = prevWidth || '100%';
    txt.style.visibility = prevVisibility;
    txt.style.display = _includeQrCodeText ? 'block' : 'none';
};

// Toggle including QR code digits below the QR image
window.toggleIncludeQrDigits = function(checked) {
    _includeQrCodeText = !!checked;
    var txt = document.getElementById('dynamicQrText');
    var chk = document.getElementById('toggleQrCodeTextCheckbox');
    if (chk) chk.checked = _includeQrCodeText;
    if (txt) {
        txt.style.display = _includeQrCodeText ? 'block' : 'none';
        if (_includeQrCodeText) {
            window.updateQrTextFontSize();
        }
    }

    // Clamp QR position within paper bounds if container height changed
    var pc = document.getElementById('printPaperContainer');
    var dc = document.getElementById('draggableQrContainer');
    if (pc && dc) {
        var maxTop = pc.offsetHeight - dc.offsetHeight;
        var curTop = parseFloat(dc.style.top) || 0;
        dc.style.top = Math.max(0, Math.min(curTop, maxTop)) + 'px';
    }
};

window.openDynamicPrintModal = function(qrCodeValue) {
    console.log('openDynamicPrintModal called with value:', qrCodeValue);
    if (!qrCodeValue) {
        console.warn('QR code value is empty!');
        alert('Please generate a QR code first before printing.');
        return;
    }
    var qrModal = document.getElementById('dynamicQrPrintModal');
    var dragContainer = document.getElementById('draggableQrContainer');
    console.log('Found modal element:', qrModal);
    console.log('Found drag container:', dragContainer);
    if (!qrModal || !dragContainer) {
        console.error('Failed to find modal or drag container elements in the DOM.');
        return;
    }

    // Set display to flex FIRST so layout calculations and scrollWidth measurements work
    qrModal.style.display = 'flex';
    qrModal.style.zIndex = '99999';
    document.body.style.overflow = 'hidden';

    var qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' + encodeURIComponent(btoa(qrCodeValue));
    console.log('Generated QR URL:', qrUrl);
    document.getElementById('dynamicQrImage').src = qrUrl;
    // Read default include code setting from modal data-attribute or global variable
    var defaultInclude = false;
    if (qrModal && qrModal.getAttribute('data-default-include-code') === 'true') {
        defaultInclude = true;
    } else if (window.DTS_DEFAULT_INCLUDE_QR_CODE === true) {
        defaultInclude = true;
    }

    _includeQrCodeText = defaultInclude;
    var dynText = document.getElementById('dynamicQrText');
    if (dynText) {
        dynText.textContent = qrCodeValue;
        dynText.style.display = _includeQrCodeText ? 'block' : 'none';
    }

    // Sync checkbox state
    var chk = document.getElementById('toggleQrCodeTextCheckbox');
    if (chk) {
        chk.checked = _includeQrCodeText;
    }

    if (_includeQrCodeText) {
        window.updateQrTextFontSize();
    }

    // Reset to default paper size & portrait layout
    _qrPageLayout = 'portrait';
    _qrPaperSize = 'letter';
    var paperSelect = document.getElementById('qrPaperSizeSelect');
    if (paperSelect) paperSelect.value = 'letter';
    applyPaperDimensions();
    var label = document.getElementById('layoutLabel');
    if (label) label.textContent = 'Landscape';

    // Reset size dropdown and apply default 'big' sizing (with display set to flex, this works perfectly)
    var select = document.getElementById('qrSizeSelect');
    if (select) select.value = 'big';
    window.changeQrSize('big');

    // Reset position to top-right (respecting the size of the container)
    var activePaper = PAPER_SIZES[_qrPaperSize] || PAPER_SIZES.letter;
    dragContainer.style.top = '40px';
    dragContainer.style.right = '';
    dragContainer.style.left = (activePaper.portraitW - dragContainer.offsetWidth - 40) + 'px';

    console.log('Modal opened successfully');
};

window.closeDynamicPrintModal = function() {
    console.log('closeDynamicPrintModal called');
    var qrModal = document.getElementById('dynamicQrPrintModal');
    if (qrModal) qrModal.style.display = 'none';
    document.body.style.overflow = '';
};

// Dynamically change QR code sizing
window.changeQrSize = function(sizeValue) {
    _qrCodeSize = sizeValue;
    var dc = document.getElementById('draggableQrContainer');
    var img = document.getElementById('dynamicQrImage');
    var txt = document.getElementById('dynamicQrText');
    if (!dc || !img || !txt) return;

    var config = SIZE_CONFIGS[sizeValue];
    dc.style.width = config.containerW + 'px';
    dc.style.padding = config.padding;
    dc.style.gap = config.gap;
    
    img.style.width = config.imgW + 'px';
    img.style.height = config.imgH + 'px';
    
    txt.style.whiteSpace = 'nowrap';
    txt.style.width = '100%';
    txt.style.display = _includeQrCodeText ? 'block' : 'none';

    // Auto-adjust font size to fit container width
    window.updateQrTextFontSize();

    // Clamp position within current paper bounds so it doesn't overflow when changing size
    var pc = document.getElementById('printPaperContainer');
    if (pc) {
        var maxLeft = pc.offsetWidth - dc.offsetWidth;
        var maxTop = pc.offsetHeight - dc.offsetHeight;
        var curLeft = parseFloat(dc.style.left) || 0;
        var curTop = parseFloat(dc.style.top) || 0;
        dc.style.left = Math.max(0, Math.min(curLeft, maxLeft)) + 'px';
        dc.style.top = Math.max(0, Math.min(curTop, maxTop)) + 'px';
    }
    console.log('Size updated to:', sizeValue, 'Calculated font size:', _calculatedFontSize);
};

// Toggle between Portrait and Landscape layouts
window.togglePageLayout = function() {
    if (_qrPageLayout === 'portrait') {
        _qrPageLayout = 'landscape';
        var label = document.getElementById('layoutLabel');
        if (label) label.textContent = 'Portrait';
    } else {
        _qrPageLayout = 'portrait';
        var label = document.getElementById('layoutLabel');
        if (label) label.textContent = 'Landscape';
    }

    applyPaperDimensions();
};

// Reset QR position to top-right corner
window.resetQrPosition = function() {
    var pc = document.getElementById('printPaperContainer');
    var dc = document.getElementById('draggableQrContainer');
    if (!pc || !dc) return;
    dc.style.top = '40px';
    dc.style.left = (pc.offsetWidth - dc.offsetWidth - 40) + 'px';
};

window.executeDynamicPrint = function() {
    var dragContainer = document.getElementById('draggableQrContainer');
    if (!dragContainer) return;
    var topPx = parseFloat(dragContainer.style.top) || 40;
    var leftPx = parseFloat(dragContainer.style.left) || 40;
    var qrImgEl = document.getElementById('dynamicQrImage');
    var qrTextVal = document.getElementById('dynamicQrText') ? document.getElementById('dynamicQrText').textContent : '';

    // Prefer in-memory dataURL from the already-rendered QR image (instant, zero network latency)
    var qrImageSrc = '';
    if (qrImgEl) {
        try {
            var canvas = document.createElement('canvas');
            canvas.width = qrImgEl.naturalWidth || 150;
            canvas.height = qrImgEl.naturalHeight || 150;
            var ctx = canvas.getContext('2d');
            ctx.drawImage(qrImgEl, 0, 0);
            var dataUrl = canvas.toDataURL('image/png');
            if (dataUrl && dataUrl.length > 100) {
                qrImageSrc = dataUrl;
            }
        } catch (e) {
            console.warn('Canvas export failed, falling back to img.src:', e);
        }
        if (!qrImageSrc) {
            qrImageSrc = qrImgEl.src;
        }
    }

    var paperSpec = PAPER_SIZES[_qrPaperSize] || PAPER_SIZES.letter;
    var pageSize = _qrPageLayout === 'portrait' ? paperSpec.pagePortrait : paperSpec.pageLandscape;
    var bodyW = _qrPageLayout === 'portrait' ? paperSpec.cssW : paperSpec.cssH;
    var bodyH = _qrPageLayout === 'portrait' ? paperSpec.cssH : paperSpec.cssW;

    var config = SIZE_CONFIGS[_qrCodeSize] || SIZE_CONFIGS['big'];
    var fontSize = _calculatedFontSize || config.fontSize || '11px';
    var safeQrImageSrc = escapeHtml(qrImageSrc || '');

    var spanHtml = (_includeQrCodeText && qrTextVal) 
        ? '<span>' + escapeHtml(qrTextVal) + '</span>' 
        : '';

    var printWindow = window.open('', '_blank');
    if (!printWindow) {
        alert('Please allow popups to print the QR code.');
        return;
    }

    var html = '<!DOCTYPE html>'
        + '<html>'
        + '<head>'
        + '<meta charset="utf-8">'
        + '<title>Print QR Code</title>'
        + '<style>'
        + '* { box-sizing: border-box; margin: 0; padding: 0; }'
        + '@page { size: ' + pageSize + '; margin: 0; }'
        + 'body { margin: 0; padding: 0; width: ' + bodyW + '; height: ' + bodyH + '; position: relative; background: #ffffff; }'
        + '.qr-wrapper { position: absolute; top: ' + topPx + 'px; left: ' + leftPx + 'px; width: ' + config.containerW + 'px; display: flex; flex-direction: column; align-items: center; gap: ' + config.gap + '; padding: ' + config.padding + '; }'
        + '.qr-wrapper img { width: ' + config.imgW + 'px; height: ' + config.imgH + 'px; display: block; }'
        + '.qr-wrapper span { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-weight: bold; font-size: ' + fontSize + '; color: #000000; text-align: center; white-space: nowrap; width: 100%; display: block; line-height: 1.2; margin-top: 2px; }'
        + '</style>'
        + '</head>'
        + '<body>'
        + '<div class="qr-wrapper">'
        + '<img id="printQrImg" src="' + safeQrImageSrc + '" alt="QR">'
        + spanHtml
        + '</div>'
        + '<script>'
        + 'var hasPrinted = false;'
        + 'function runPrint() {'
        + '  if (hasPrinted) return;'
        + '  hasPrinted = true;'
        + '  window.focus();'
        + '  window.print();'
        + '  setTimeout(function() { window.close(); }, 500);'
        + '}'
        + 'var img = document.getElementById("printQrImg");'
        + 'if (img && !img.complete) {'
        + '  img.onload = function() { setTimeout(runPrint, 100); };'
        + '  img.onerror = function() { runPrint(); };'
        + '} else {'
        + '  setTimeout(runPrint, 100);'
        + '}'
        + 'window.onload = function() { setTimeout(runPrint, 100); };'
        + 'setTimeout(runPrint, 2500);'
        + '<\/script>'
        + '</body>'
        + '</html>';

    printWindow.document.open();
    printWindow.document.write(html);
    printWindow.document.close();
};

// Drag logic
(function() {
    var isDragging = false, startX, startY, initLeft, initTop;
    document.addEventListener('mousedown', function(e) {
        var dc = document.getElementById('draggableQrContainer');
        if (dc && dc.contains(e.target)) {
            isDragging = true;
            dc.style.cursor = 'grabbing';
            startX = e.clientX;
            startY = e.clientY;
            initLeft = dc.offsetLeft;
            initTop = dc.offsetTop;
            e.preventDefault();
        }
    });
    document.addEventListener('mousemove', function(e) {
        if (!isDragging) return;
        var dc = document.getElementById('draggableQrContainer');
        var pc = document.getElementById('printPaperContainer');
        if (!dc || !pc) return;
        var scale = parseFloat(document.documentElement.style.zoom) || 1;
        var nl = initLeft + ((e.clientX - startX) / scale);
        var nt = initTop + ((e.clientY - startY) / scale);
        var ml = pc.offsetWidth - dc.offsetWidth;
        var mt = pc.offsetHeight - dc.offsetHeight;
        dc.style.left = Math.max(0, Math.min(nl, ml)) + 'px';
        dc.style.top = Math.max(0, Math.min(nt, mt)) + 'px';
    });
    document.addEventListener('mouseup', function() {
        if (isDragging) {
            isDragging = false;
            var dc = document.getElementById('draggableQrContainer');
            if (dc) dc.style.cursor = 'grab';
        }
    });
})();

// Global helper for opening the DTS QR View Modal
window.currentQrCodeValue = '';

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

window._isQrViewModalOpen = false;

window.openQrViewModal = function(qrCode) {
    window.currentQrCodeValue = qrCode || '';
    window._isQrViewModalOpen = true;
    var modal = document.getElementById('dts-qr-view-modal');
    var img = document.getElementById('dts-qr-image');
    var loading = document.getElementById('dts-qr-loading');
    var text = document.getElementById('dts-qr-code-text');

    if (!modal || !img || !loading || !text) return;

    text.innerText = qrCode;
    modal.style.display = 'flex';

    // Base64 encode the QR Code string
    var qrData = btoa(qrCode);
    var qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' + encodeURIComponent(qrData);

    // If this image was already loaded for this QR code, show immediately
    if (img.getAttribute('data-loaded-qr') === qrCode && img.naturalWidth > 0) {
        loading.style.display = 'none';
        img.style.display = 'block';
        return;
    }

    img.style.display = 'none';
    loading.innerText = 'Generating...';
    loading.style.cursor = 'default';
    loading.onclick = null;
    loading.style.display = 'block';

    img.onload = function() {
        img.setAttribute('data-loaded-qr', qrCode);
        loading.style.display = 'none';
        img.style.display = 'block';
    };

    img.onerror = function() {
        loading.innerText = 'Failed to load QR image. Click to retry.';
        loading.style.cursor = 'pointer';
        loading.onclick = function() {
            loading.innerText = 'Generating...';
            loading.style.cursor = 'default';
            img.src = qrUrl + '&_r=' + Date.now();
        };
    };

    img.src = qrUrl;
};

window.closeQrViewModal = function() {
    window._isQrViewModalOpen = false;
    var modal = document.getElementById('dts-qr-view-modal');
    if (modal) {
        modal.style.display = 'none';
    }
};

window.printQrCodeFromModal = function() {
    var code = window.currentQrCodeValue || (document.getElementById('dts-qr-code-text') ? document.getElementById('dts-qr-code-text').innerText : '');
    if (!code) return;
    if (window.openDynamicPrintModal) {
        window.closeQrViewModal();
        window.openDynamicPrintModal(code);
    } else {
        var printWin = window.open('', '_blank', 'width=600,height=600');
        var qrData = btoa(code);
        var qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' + encodeURIComponent(qrData);
        var safeCode = escapeHtml(code);
        printWin.document.write('<html><head><title>Print QR Code - ' + safeCode + '</title>'
            + '<style>body{font-family:Roboto,sans-serif;display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:90vh;margin:0;}'
            + '.print-box{border:2px solid #000;padding:24px;border-radius:12px;display:inline-flex;flex-direction:column;align-items:center;gap:12px;}'
            + '.print-box img{width:200px;height:200px;}.print-box span{font-family:monospace;font-weight:bold;font-size:15px;}'
            + '@media print{body{min-height:auto;}}</style></head><body>'
            + '<div class="print-box"><img src="' + qrUrl + '" alt="QR Code"><span>' + safeCode + '</span></div>'
            + '</body></html>');
        printWin.document.close();
        printWin.focus();
        setTimeout(function() { printWin.print(); printWin.close(); }, 500);
    }
};

function openQrViewModal(qrCode) { return window.openQrViewModal(qrCode); }
function closeQrViewModal() { return window.closeQrViewModal(); }
function printQrCodeFromModal() { return window.printQrCodeFromModal(); }

// Keep modal open across Livewire morph/refresh cycles
if (typeof document !== 'undefined') {
    var maintainModalState = function() {
        if (window._isQrViewModalOpen && window.currentQrCodeValue) {
            var modal = document.getElementById('dts-qr-view-modal');
            if (modal && modal.style.display !== 'flex') {
                modal.style.display = 'flex';
            }
        }
    };

    document.addEventListener('livewire:initialized', function() {
        if (typeof Livewire !== 'undefined' && Livewire.hook) {
            Livewire.hook('morph.updated', function() {
                maintainModalState();
            });
            Livewire.hook('commit', function() {
                maintainModalState();
            });
        }
    });
}

