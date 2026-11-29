/**
 * DCS ASSET: Register revision PDF compare wiring
 * FILE: resources/js/dcs/register-pdf-compare.js
 * DEBUG: Register pages + pdf-compare.js
 */

import { runPdfCompare, buildCompareCacheKey } from './pdf-compare.js';
import { hashFile, hashString } from './pdf-compare-cache.js';

/**
 * Strip transient query parameters (preserving `path`) to produce a stable URL string for cache hashing.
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
 * Trigger side-by-side PDF comparison inside the Document Registration modal,
 * hashing the previous PDF path and the newly uploaded file bytes for cache reuse.
 * @param {string} leftUrl
 * @param {string} rightUrl
 * @param {{ rightFile?: File|null, cacheKey?: string }} [options]
 */
window.runRegisterPdfCompare = async function runRegisterPdfCompare(leftUrl, rightUrl, options = {}) {
    const root = document.getElementById('registerPdfCompare');
    if (!root) {
        return;
    }
    root.dataset.leftUrl = leftUrl || '';
    root.dataset.rightUrl = rightUrl || '';

    const rightFile = options.rightFile || document.getElementById('uploadScannedCopy')?.files?.[0] || null;
    let cacheKey = options.cacheKey || '';
    if (!cacheKey) {
        // Key by previous PDF path + uploaded file bytes — NOT blob: URLs (those change every open).
        const leftPart = await hashString(stableUrlForHash(leftUrl || ''));
        const rightPart = rightFile ? await hashFile(rightFile) : await hashString(stableUrlForHash(rightUrl || ''));
        cacheKey = await buildCompareCacheKey(leftPart, rightPart);
    }
    root.dataset.cacheKey = cacheKey;

    return runPdfCompare(root, {
        leftUrl,
        rightUrl,
        rightFile,
        cacheKey,
    });
};
