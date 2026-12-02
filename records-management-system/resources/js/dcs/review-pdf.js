/**
 * DCS ASSET: Review module PDF compare wiring
 * FILE: resources/js/dcs/review-pdf.js
 * DEBUG: RegisterQueryHelper::reviewCompare
 */

import { runPdfCompare, cancelPdfCompare, buildCompareCacheKey } from './pdf-compare.js';
import { hashFile, hashString } from './pdf-compare-cache.js';

/**
 * Cancel any in-flight PDF comparison on both the registered-document and ad-hoc modals.
 * @param {boolean} [silent=true]
 */
function stopAllActiveCompares(silent = true) {
    const mainRoot = document.getElementById('drr-pdf-compare');
    if (mainRoot) cancelPdfCompare(mainRoot, { silent });
    const adhocRoot = document.getElementById('drr-adhoc-pdf-compare');
    if (adhocRoot) cancelPdfCompare(adhocRoot, { silent });
}

/**
 * Render the pane header with a role label (e.g. Older / Newer) and optional filename tooltip.
 * @param {HTMLElement|null} el
 * @param {string} role
 * @param {string} [filename='']
 */
function setScanLabel(el, role, filename = '') {
    if (!el) return;
    el.replaceChildren();
    const roleEl = document.createElement('span');
    roleEl.className = 'drr-scan-role';
    roleEl.textContent = role;
    el.appendChild(roleEl);
    if (filename) {
        const fileEl = document.createElement('span');
        fileEl.className = 'drr-scan-file';
        fileEl.textContent = filename;
        fileEl.title = filename;
        el.appendChild(fileEl);
    }
}

/**
 * Strip transient query parameters (keeping `path`) so compare cache keys stay stable across Livewire updates.
 * @param {string} url
 * @returns {string}
 */
function stableUrlForHash(url) {
    try {
        const u = new URL(url, window.location.origin);
        const pathParam = u.searchParams.get('path');
        if (pathParam) {
            return `${u.origin}${u.pathname}?path=${pathParam}`;
        }
        return u.origin + u.pathname;
    } catch {
        return String(url || '');
    }
}

/**
 * Check whether either side of the compare container already has a rendered canvas or image.
 * @param {HTMLElement} root
 * @returns {boolean}
 */
function hasCompareContent(root) {
    return Boolean(
        root.querySelector(
            '[data-review-side="left"] canvas, [data-review-side="left"] img, '
            + '[data-review-side="right"] canvas, [data-review-side="right"] img'
        )
    );
}

/**
 * Launch or reuse the side-by-side PDF diff for the active Document Review pair.
 * Guards against redundant restarts or failure loops on Livewire commits.
 */
async function runReviewCompare() {
    const root = document.getElementById('drr-pdf-compare');
    if (!root) {
        return;
    }
    const leftUrl = root.dataset.leftUrl || '';
    const rightUrl = root.dataset.rightUrl || '';
    // Need both PDFs for smart compare; view-only single PDF is rendered by the blade alone.
    if (!leftUrl || !rightUrl) {
        return;
    }

    const cacheKey = await buildCompareCacheKey(
        await hashString(stableUrlForHash(leftUrl)),
        await hashString(stableUrlForHash(rightUrl))
    );
    root.dataset.cacheKey = cacheKey;

    // Already comparing this pair — do not restart (Livewire commits caused OCR loops).
    if (root.__drrRunning && root.dataset.activeCompareKey === cacheKey) {
        return;
    }

    // Hard OCR/compare failure for this pair — do not spin forever on Livewire commits.
    if (root.dataset.compareFailed === cacheKey) {
        return;
    }

    // Same pair already on screen — do not recompute.
    if (root.dataset.cacheRestored === cacheKey && hasCompareContent(root)) {
        return;
    }

    root.dataset.activeCompareKey = cacheKey;
    delete root.dataset.compareFailed;

    await runPdfCompare(root, { leftUrl, rightUrl, cacheKey });
    if (hasCompareContent(root)) {
        root.dataset.cacheRestored = cacheKey;
        delete root.dataset.compareFailed;
    } else if (root.dataset.compareFailed !== cacheKey) {
        // Soft fail without explicit flag — still avoid immediate relaunch loops.
        root.dataset.compareFailed = cacheKey;
    }
}

/**
 * Debounce starting the Document Review PDF comparison and display an inline error banner if startup throws.
 */
function scheduleCompare() {
    window.clearTimeout(scheduleCompare.timer);
    scheduleCompare.timer = window.setTimeout(() => {
        runReviewCompare().catch((err) => {
            console.error('DRR compare failed to start', err);
            const root = document.getElementById('drr-pdf-compare');
            if (!root) return;
            // Don't clobber an in-progress or finished compare with a start error.
            if (root.__drrRunning || hasCompareContent(root)) return;
            let host = root.parentElement?.querySelector('[data-review-status-host="1"]');
            if (!host) {
                host = document.createElement('div');
                host.setAttribute('data-review-status-host', '1');
                host.className = 'drr-compare-status-host';
                root.parentElement?.insertBefore(host, root);
            }
            host.innerHTML = '<div class="drr-compare-status is-error" role="alert">'
                + '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>'
                + '<span class="drr-compare-status-text">Could not start document comparison. Please refresh and try again.</span>'
                + '</div>';
            host.style.display = '';
        });
    }, 80);
}

/* ── Ad-hoc: compare two uploaded PDFs (no registration) ── */

let adhocLeftUrl = '';
let adhocRightUrl = '';

/**
 * Validate whether a File object is a PDF by MIME type or `.pdf` extension.
 * @param {File|null} file
 * @returns {boolean}
 */
function isPdfFile(file) {
    if (!file) return false;
    const name = String(file.name || '').toLowerCase();
    return file.type === 'application/pdf' || name.endsWith('.pdf');
}

/**
 * Show or clear the inline validation error message on the Quick Compare card.
 * @param {string} msg
 */
function setAdhocError(msg) {
    const el = document.getElementById('drrAdhocError');
    if (!el) return;
    if (!msg) {
        el.hidden = true;
        el.textContent = '';
        return;
    }
    el.hidden = false;
    el.textContent = msg;
}

/**
 * Sync Quick Compare dropzone labels, active styles, and Compare button enabled state with the file inputs.
 */
function refreshAdhocRunState() {
    const left = document.getElementById('drrAdhocLeftFile')?.files?.[0] || null;
    const right = document.getElementById('drrAdhocRightFile')?.files?.[0] || null;
    const btn = document.getElementById('drrAdhocRun');
    const leftName = document.getElementById('drrAdhocLeftName');
    const rightName = document.getElementById('drrAdhocRightName');
    const leftDrop = document.getElementById('drrAdhocLeftDrop');
    const rightDrop = document.getElementById('drrAdhocRightDrop');
    if (leftName) leftName.textContent = left ? left.name : 'No file chosen';
    if (rightName) rightName.textContent = right ? right.name : 'No file chosen';
    leftDrop?.classList.toggle('has-file', Boolean(left));
    rightDrop?.classList.toggle('has-file', Boolean(right));
    if (btn) btn.disabled = !(left && right);
}

/**
 * Programmatically assign a dropped File to a file `<input>` via DataTransfer and fire a `change` event.
 * @param {HTMLInputElement|null} input
 * @param {File|null} file
 */
function assignFileToInput(input, file) {
    if (!input || !file) return;
    try {
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    } catch (err) {
        console.warn('Could not assign dropped file', err);
    }
}

/**
 * Attach drag-and-drop listeners (idempotently) to a Quick Compare PDF dropzone.
 * @param {HTMLElement|null} dropEl
 * @param {HTMLInputElement|null} input
 */
function bindDropZone(dropEl, input) {
    if (!dropEl || !input || dropEl.dataset.dropBound === '1') return;
    dropEl.dataset.dropBound = '1';

    ['dragenter', 'dragover'].forEach((evt) => {
        dropEl.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropEl.classList.add('is-dragover');
        });
    });
    ['dragleave', 'drop'].forEach((evt) => {
        dropEl.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropEl.classList.remove('is-dragover');
        });
    });
    dropEl.addEventListener('drop', (e) => {
        const file = e.dataTransfer?.files?.[0] || null;
        if (!file) return;
        if (!isPdfFile(file)) {
            setAdhocError('Both files must be PDFs.');
            return;
        }
        setAdhocError('');
        assignFileToInput(input, file);
    });
}

/**
 * Revoke temporary object URLs allocated for ad-hoc Quick Compare PDFs.
 */
function revokeAdhocUrls() {
    if (adhocLeftUrl) {
        URL.revokeObjectURL(adhocLeftUrl);
        adhocLeftUrl = '';
    }
    if (adhocRightUrl) {
        URL.revokeObjectURL(adhocRightUrl);
        adhocRightUrl = '';
    }
}

/**
 * Open the ad-hoc Quick Compare modal and lock body scroll.
 */
function openAdhocModal() {
    const modal = document.getElementById('drrAdhocModal');
    if (!modal) return;
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

/**
 * Cancel any active ad-hoc comparison, reset modal DOM/state, revoke blob URLs, and restore body scroll.
 */
function closeAdhocModal() {
    const modal = document.getElementById('drrAdhocModal');
    if (!modal) return;
    const root = document.getElementById('drr-adhoc-pdf-compare');
    if (root) {
        cancelPdfCompare(root, { silent: true });
        root.querySelectorAll('[data-review-side]').forEach((stage) => {
            stage.innerHTML = '';
        });
        root.querySelectorAll('[data-review-note]').forEach((note) => {
            note.textContent = '';
        });
        delete root.dataset.cacheKey;
        delete root.dataset.activeCompareKey;
        delete root.dataset.compareFailed;
        delete root.dataset.cacheRestored;
    }
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    revokeAdhocUrls();
    const runBtn = document.getElementById('drrAdhocRun');
    if (runBtn) {
        runBtn.disabled = false;
        runBtn.innerHTML = '<i class="fa-solid fa-code-compare"></i> Compare files';
        refreshAdhocRunState();
    }
}

/**
 * Validate the two locally chosen PDFs, create blob URLs, open the modal, and run the PDF diff.
 */
async function runAdhocCompare() {
    const leftFile = document.getElementById('drrAdhocLeftFile')?.files?.[0] || null;
    const rightFile = document.getElementById('drrAdhocRightFile')?.files?.[0] || null;
    const runBtn = document.getElementById('drrAdhocRun');
    setAdhocError('');

    if (!leftFile || !rightFile) {
        setAdhocError('Choose both PDF files to compare.');
        return;
    }
    if (!isPdfFile(leftFile) || !isPdfFile(rightFile)) {
        setAdhocError('Both files must be PDFs.');
        return;
    }

    revokeAdhocUrls();
    adhocLeftUrl = URL.createObjectURL(leftFile);
    adhocRightUrl = URL.createObjectURL(rightFile);

    const leftLabel = document.getElementById('drrAdhocLeftLabel');
    const rightLabel = document.getElementById('drrAdhocRightLabel');
    setScanLabel(leftLabel, 'Older / original', leftFile.name);
    setScanLabel(rightLabel, 'Newer / revised', rightFile.name);

    openAdhocModal();

    const root = document.getElementById('drr-adhoc-pdf-compare');
    if (!root) return;

    if (runBtn) {
        runBtn.disabled = true;
        runBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Comparing…';
    }

    try {
        const cacheKey = await buildCompareCacheKey(
            await hashFile(leftFile),
            await hashFile(rightFile)
        );
        root.dataset.cacheKey = cacheKey;
        root.dataset.activeCompareKey = cacheKey;
        delete root.dataset.compareFailed;
        delete root.dataset.cacheRestored;

        await runPdfCompare(root, {
            leftUrl: adhocLeftUrl,
            rightUrl: adhocRightUrl,
            leftFile,
            rightFile,
            cacheKey,
        });
    } catch (err) {
        console.error('Ad-hoc DRR compare failed', err);
        setAdhocError('Comparison failed. Please try again with different PDFs.');
        closeAdhocModal();
    } finally {
        if (runBtn) {
            runBtn.disabled = false;
            runBtn.innerHTML = '<i class="fa-solid fa-code-compare"></i> Compare files';
            refreshAdhocRunState();
        }
    }
}

/**
 * Bind Quick Compare file inputs, dropzones, run button, and modal close handlers (idempotent across Livewire navigations).
 */
function bindAdhocCompare() {
    const leftInput = document.getElementById('drrAdhocLeftFile');
    const rightInput = document.getElementById('drrAdhocRightFile');
    const runBtn = document.getElementById('drrAdhocRun');
    const closeBtn = document.getElementById('drrAdhocClose');
    const modal = document.getElementById('drrAdhocModal');
    const leftDrop = document.getElementById('drrAdhocLeftDrop');
    const rightDrop = document.getElementById('drrAdhocRightDrop');

    if (!leftInput || !rightInput || !runBtn) {
        return;
    }
    if (runBtn.dataset.adhocBound === '1') {
        refreshAdhocRunState();
        return;
    }
    runBtn.dataset.adhocBound = '1';

    bindDropZone(leftDrop, leftInput);
    bindDropZone(rightDrop, rightInput);

    leftInput.addEventListener('change', () => {
        setAdhocError('');
        refreshAdhocRunState();
    });
    rightInput.addEventListener('change', () => {
        setAdhocError('');
        refreshAdhocRunState();
    });
    runBtn.addEventListener('click', () => {
        runAdhocCompare().catch((err) => console.error(err));
    });

    closeBtn?.addEventListener('click', closeAdhocModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeAdhocModal();
    });

    refreshAdhocRunState();
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const modal = document.getElementById('drrAdhocModal');
        if (modal && !modal.hidden) {
            closeAdhocModal();
        }
    }
});


document.addEventListener('click', (e) => {
    if (e.target.closest('[data-drr-stop-all="1"]')) {
        stopAllActiveCompares(true);
    }
});

document.addEventListener('change', (e) => {
    if (e.target.closest('[data-drr-pair-control="1"]')) {
        const mainRoot = document.getElementById('drr-pdf-compare');
        if (mainRoot) cancelPdfCompare(mainRoot, { silent: true });
    }
});

document.addEventListener('livewire:navigating', () => {
    stopAllActiveCompares(true);
});

window.addEventListener('beforeunload', () => {
    stopAllActiveCompares(true);
});

document.addEventListener('DOMContentLoaded', () => {
    scheduleCompare();
    bindAdhocCompare();
});
document.addEventListener('livewire:init', () => {
    Livewire.hook('commit', ({ succeed }) => {
        succeed(() => {
            scheduleCompare();
            // Re-bind after Livewire morphs the list view DOM.
            bindAdhocCompare();
        });
    });
});
document.addEventListener('livewire:navigated', () => {
    scheduleCompare();
    bindAdhocCompare();
});
