/**
 * DCS ASSET: PDF side-by-side compare core (browser rendering + OCR + navigation)
 * FILE: resources/js/dcs/pdf-compare.js
 * DEBUG: PdfPageRenderer; review.css
 */

import * as pdfjsLib from 'pdfjs-dist';
import pdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import {
    getCompareCache,
    putCompareCache,
    hashString,
    peekMemoryCompareCache,
    deleteCompareCache,
    clearMemoryCompareCache,
} from './pdf-compare-cache.js';
import {
    CACHE_VERSION,
    TOKEN_CAP,
    GLYPH_BAND_H,
    normalizeWord,
    tokensEqual,
    tokensSequenceEqual,
    clampBoxToGlyphBand,
    splitPhraseBox,
    boxFromPdfItem,
    tokenSortX,
    tokenSortY,
    clusterTokensIntoLines,
    clusterTokensIntoBlocks,
    diffWords,
    diffPageTokens,
    emptyMarks,
    markFromToken,
    alignPagesSmart,
    alignTableRowsByContent,
    tagRepeatingBoilerplate,
} from './pdf-compare-engine.js';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorker;

const FILL = {
    del: 'rgba(239, 68, 68, 0.42)',
    ins: 'rgba(34, 197, 94, 0.42)',
    chg: 'rgba(234, 179, 8, 0.55)',
    approx: 'rgba(253, 230, 138, 0.28)',
};

const CHUNK_SIZE = 10;
/** Pages per OCR HTTP request (same storage_path). */
const OCR_BATCH = 3;
/** Parallel OCR requests — path-scoped server locks allow left/right in parallel. */
const OCR_CONCURRENCY = 2;
/** Prefer embedded PDF text when this many tokens exist; otherwise OCR. */
const RICH_EMBEDDED_TEXT = 20;
/** Skip OCR when embedded text already has this many paintable tokens. */
const SKIP_OCR_PAINTABLE = 28;
/** Prefer real word OCR boxes; line-split only when fewer paintable words exist. */
const WORD_OCR_PAINT_MIN = 8;

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

/**
 * Bounded OCR request pool — server locks per storage path, so left/right
 * (different paths) can run together up to OCR_CONCURRENCY.
 */
let __drrOcrActive = 0;
const __drrOcrWaiters = [];
function enqueueOcrRequest(task) {
    return new Promise((resolve, reject) => {
        const run = () => {
            __drrOcrActive += 1;
            Promise.resolve()
                .then(task)
                .then(resolve, reject)
                .finally(() => {
                    __drrOcrActive = Math.max(0, __drrOcrActive - 1);
                    const next = __drrOcrWaiters.shift();
                    if (next) next();
                });
        };
        if (__drrOcrActive < OCR_CONCURRENCY) run();
        else __drrOcrWaiters.push(run);
    });
}

/** Paddle has used both 0–1 and 0–100 confidence scales across releases. */
function ocrConfidence(value) {
    if (value === null || value === undefined || value === '') return null;
    const confidence = Number(value);
    if (!Number.isFinite(confidence) || confidence < 0) return null;
    return confidence <= 1 ? confidence * 100 : confidence;
}

/**
 * Extract normalized word tokens from PDF.js text items.
 * Uses viewport.convertToViewportRectangle (via boxFromPdfItem) so rotated
 * pages and non-zero MediaBox origins map accurately to 0–1 coordinates.
 * Splits multi-word PDF.js items into individual word tokens with proportional boxes.
 */
function tokensFromItems(items, viewport) {
    const raw = (items || [])
        .map((item) => {
            const t = (item.str || '').trim();
            if (!t) return null;
            const box = boxFromPdfItem(item, viewport);
            const norm = normalizeWord(t);
            return { t, item, norm, box, ocr: false };
        })
        .filter((row) => row && row.t !== '' && row.norm !== '');
    return prepareTokensForDiff(raw);
}

function tokensFromPlainText(text) {
    return String(text || '')
        .split(/\s+/)
        .map((t) => t.trim())
        .filter(Boolean)
        .map((t) => ({ t, item: null, norm: normalizeWord(t), ocr: true, box: null }))
        .filter((row) => row.norm !== '');
}

/** OCR words with normalized page boxes (0–1) for on-PDF highlighting. */
function isValidOcrWord(w) {
    const t = String(w?.t || '').trim();
    if (!t) return false;

    const conf = ocrConfidence(w?.conf);
    if (Number.isFinite(conf) && conf >= 0 && conf < 20) return false;

    const x = Number(w?.x);
    const y = Number(w?.y);
    const bw = Number(w?.w);
    const bh = Number(w?.h);
    if (![x, y, bw, bh].every((n) => Number.isFinite(n))) return false;
    if (x < -0.01 || y < -0.01 || x + bw > 1.02 || y + bh > 1.02) return false;
    if (bw < 0.0005 || bh < 0.0005) return false;
    if (bw > 0.82 && t.length < 30) return false;
    if (bh > 0.14 && t.length < 18) return false;

    return true;
}

/** Split OCR line boxes into word tokens when word-level boxes are sparse. */
function tokensFromOcrLines(lines) {
    const out = [];
    for (const line of (Array.isArray(lines) ? lines : [])) {
        const text = String(line?.t || '').trim();
        if (!text) continue;
        const x = Number(line.x);
        const y = Number(line.y);
        const lw = Number(line.w);
        const lh = Number(line.h);
        if (![x, y, lw, lh].every((n) => Number.isFinite(n))) continue;

        const words = text.split(/\s+/).filter(Boolean);
        if (!words.length) continue;

        const boxes = splitPhraseBox({ x, y, w: lw, h: lh }, words);
        words.forEach((t, idx) => {
            const norm = normalizeWord(t);
            if (!norm) return;
            out.push({
                t,
                norm,
                ocr: true,
                item: null,
                box: boxes[idx] || null,
            });
        });
    }
    return out;
}

function tokensFromOcrWords(words) {
    return (Array.isArray(words) ? words : [])
        .flatMap((w) => {
            const t = String(w?.t || '').trim();
            if (!t) return [];

            if (w?.synthetic === true) {
                return explodePhraseToken({
                    t,
                    norm: normalizeWord(t),
                    ocr: true,
                    synthetic: true,
                    item: null,
                    box: null,
                });
            }
            if (!isValidOcrWord(w)) return [];

            const x = Number(w.x);
            const y = Number(w.y);
            const bw = Number(w.w);
            const bh = Number(w.h);
            return explodePhraseToken({
                t,
                norm: normalizeWord(t),
                ocr: true,
                conf: ocrConfidence(w.conf),
                synthetic: false,
                item: null,
                box: clampBoxToGlyphBand({ x, y, w: bw, h: bh }),
            });
        });
}

function tokensFromOcrPage(row) {
    const fromWords = tokensFromOcrWords(row?.words);
    const fromLines = tokensFromOcrLines(row?.lines);
    const wordPaint = fromWords.filter(tokenPaintable).length;
    if (wordPaint >= WORD_OCR_PAINT_MIN) return fromWords;
    if (fromWords.length >= fromLines.length && fromWords.length) return fromWords;
    if (fromLines.length) return fromLines;
    return fromWords;
}

/**
 * Split multi-word PDF.js or OCR detections into single words with proportional boxes.
 */
function explodePhraseToken(token) {
    if (!token) return [];
    const parts = String(token.t || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return [];
    if (parts.length === 1) {
        const norm = normalizeWord(parts[0]);
        return norm ? [{ ...token, t: parts[0], norm }] : [];
    }

    const box = token.box;
    if (box && Number.isFinite(box.x) && Number.isFinite(box.w)) {
        const boxes = splitPhraseBox(box, parts);
        return parts.map((part, idx) => {
            const norm = normalizeWord(part);
            if (!norm) return null;
            return {
                ...token,
                t: part,
                norm,
                item: null,
                box: boxes[idx] || clampBoxToGlyphBand(box),
            };
        }).filter(Boolean);
    }

    return parts.map((part) => {
        const norm = normalizeWord(part);
        if (!norm) return null;
        return { ...token, t: part, norm, item: null };
    }).filter(Boolean);
}

function mergeTokenBoxes(a, b) {
    if (!a && !b) return null;
    if (!a) return b;
    if (!b) return a;
    const x = Math.min(a.x, b.x);
    const y = Math.min(a.y, b.y);
    const x2 = Math.max(a.x + a.w, b.x + b.w);
    const y2 = Math.max(a.y + a.h, b.y + b.h);
    return { x, y, w: x2 - x, h: y2 - y };
}

function explodePhraseTokenList(tokens) {
    const out = [];
    for (const token of tokens || []) {
        const parts = String(token?.t || '').trim().split(/\s+/).filter(Boolean);
        if (parts.length <= 1) {
            const norm = token?.norm || normalizeWord(token?.t);
            if (norm) {
                out.push({
                    ...token,
                    t: parts[0] || token.t,
                    norm,
                });
            }
            continue;
        }
        out.push(...explodePhraseToken(token));
    }
    return out;
}

/** Merge explicit line-break hyphen fragments: "pertain-" + "ing" -> "pertaining". */
function joinHyphenatedTokens(tokens) {
    const list = tokens || [];
    if (list.length < 2) return list;
    const out = [];
    for (let i = 0; i < list.length; i++) {
        const cur = list[i];
        const next = list[i + 1];
        const raw = String(cur?.t || '');
        if (next && /\p{L}-$/u.test(raw) && /^\p{L}/u.test(String(next.t || ''))) {
            const mergedT = raw.replace(/-+$/, '') + String(next.t || '');
            const norm = normalizeWord(mergedT);
            if (norm) {
                out.push({
                    ...cur,
                    t: mergedT,
                    norm,
                    box: mergeTokenBoxes(cur.box, next.box) || cur.box || next.box,
                });
                i++;
                continue;
            }
        }
        out.push(cur);
    }
    return out;
}

function prepareTokensForDiff(tokens) {
    return joinHyphenatedTokens(
        explodePhraseTokenList(tokens || [])
            .map((t) => ({ ...t }))
            .filter((t) => t.norm)
    );
}

/** Cap a token array at TOKEN_CAP and return whether truncation occurred. */
function capPageTokens(tokens) {
    const list = tokens || [];
    if (list.length <= TOKEN_CAP) {
        return { tokens: list, truncated: false };
    }
    return { tokens: list.slice(0, TOKEN_CAP), truncated: true };
}

function inferBoxesFromText(text) {
    return tokensFromPlainText(text).map((t) => ({ ...t, ocr: true, synthetic: true, box: null }));
}

function countPaintablePages(pages) {
    return (pages || []).filter((p) => (p.tokens || []).some((t) => tokenPaintable(t))).length;
}

function countPaintableMarks(result) {
    if (!result) return 0;
    return (result.leftMarks || []).length + (result.rightMarks || []).length;
}

function pageCoverMark(k) {
    return { k, box: { x: 0.015, y: 0.015, w: 0.97, h: 0.97 }, pageCover: true };
}

function ensureDiffVisible(result) {
    if (!result) return emptyMarks();
    if (countPaintableMarks(result) > 0) return result;

    const changed = (result.del || 0) + (result.ins || 0) + (result.chg || 0)
        + (result.pageAdded ? 1 : 0) + (result.pageRemoved ? 1 : 0);

    if (!changed) {
        return { ...result, denseRewrite: false, leftMarks: [], rightMarks: [] };
    }
    if (result.pageRemoved) {
        return { ...result, leftMarks: [pageCoverMark('del')], rightMarks: [] };
    }
    if (result.pageAdded) {
        return { ...result, leftMarks: [], rightMarks: [pageCoverMark('ins')] };
    }

    const leftMarks = (result.del || result.chg) ? [pageCoverMark(result.ins ? 'chg' : 'del')] : [];
    const rightMarks = (result.ins || result.chg) ? [pageCoverMark(result.del ? 'chg' : 'ins')] : [];
    if (!leftMarks.length && !rightMarks.length) {
        return { ...result, leftMarks: [pageCoverMark('chg')], rightMarks: [pageCoverMark('chg')] };
    }
    return { ...result, leftMarks, rightMarks };
}

function countAlignmentMatches(alignment) {
    return alignment.filter((slot) => slot.type === 'match').length;
}

function isBadCachedCompare(cached) {
    if (!cached) return true;
    const ver = Number(cached.version);
    if (!Number.isFinite(ver) || ver < CACHE_VERSION) return true;
    const notes = `${cached.leftNote || ''} ${cached.rightNote || ''}`;
    if (/0 aligned|0 page pairs/.test(notes) && (cached.totalPages || 0) > 2) return true;
    const aligned = (cached.alignment || []).filter((s) => s.type === 'match').length;
    if (aligned === 0 && (cached.totalPages || 0) > 2) return true;
    if ((cached.changeStats?.changed || 0) > 0 && (cached.wordMarks || cached.changeStats?.wordMarks || 0) === 0) {
        return true;
    }
    return false;
}

function transform(m1, m2) {
    return [
        m1[0] * m2[0] + m1[2] * m2[1],
        m1[1] * m2[0] + m1[3] * m2[1],
        m1[0] * m2[2] + m1[2] * m2[3],
        m1[1] * m2[2] + m1[3] * m2[3],
        m1[0] * m2[4] + m1[2] * m2[5] + m1[4],
        m1[1] * m2[4] + m1[3] * m2[5] + m1[5],
    ];
}

function highlightItem(ctx, viewport, item, color, k = 'chg') {
    if (!item || !viewport) return;
    const tx = transform(viewport.transform, item.transform);
    const x = tx[4];
    const y = tx[5];
    const width = item.width * viewport.scale;
    const height = Math.abs(item.height * viewport.scale) || 10;
    const top = y - height;
    ctx.fillStyle = color;
    ctx.fillRect(x, top, Math.max(width, 2), Math.max(height, 2));
    const uh = 1;
    ctx.fillStyle = k === 'ins'
        ? 'rgba(22, 163, 74, 0.95)'
        : k === 'del'
            ? 'rgba(220, 38, 38, 0.95)'
            : 'rgba(217, 119, 6, 0.95)';
    ctx.fillRect(x, top + Math.max(height, 2), Math.max(width, 2), uh);
}

function paintMark(ctx, viewport, mark, color) {
    if (!mark) return;
    if (mark.box && Number.isFinite(mark.box.x)) {
        const cw = ctx.canvas.width;
        const ch = ctx.canvas.height;
        let x = mark.box.x * cw;
        let y = mark.box.y * ch;
        let w = mark.box.w * cw;
        let h = mark.box.h * ch;

        x = Math.max(0, Math.min(x, cw - 1));
        y = Math.max(0, Math.min(y, ch - 1));
        w = Math.min(w, cw - x);
        h = Math.min(h, ch - y);
        if (w < 1.5 || h < 1.5) return;

        const lineH = Number.isFinite(Number(mark.lineHeightPx)) && Number(mark.lineHeightPx) > 4
            ? Number(mark.lineHeightPx)
            : (Number.isFinite(Number(mark.lineHeight)) ? Number(mark.lineHeight) * ch : NaN);
        const maxH = Number.isFinite(lineH) && lineH > 4
            ? Math.min(Math.max(lineH * 1.15, 9), ch * 0.024)
            : Math.max(9, ch * 0.018);
        if (h > maxH) {
            y = y + (h - maxH) * 0.62;
            h = maxH;
        }

        if (mark.pageCover) {
            ctx.fillStyle = mark.k === 'ins'
                ? 'rgba(34, 197, 94, 0.22)'
                : mark.k === 'del'
                    ? 'rgba(239, 68, 68, 0.22)'
                    : 'rgba(245, 158, 11, 0.22)';
            ctx.fillRect(x, y, w, h);
            ctx.save();
            ctx.strokeStyle = mark.k === 'ins'
                ? 'rgba(22, 163, 74, 0.95)'
                : mark.k === 'del'
                    ? 'rgba(220, 38, 38, 0.95)'
                    : 'rgba(217, 119, 6, 0.95)';
            ctx.lineWidth = 3;
            ctx.strokeRect(x + 2, y + 2, Math.max(w - 4, 1), Math.max(h - 4, 1));
            ctx.restore();
            return;
        }

        ctx.fillStyle = color;
        ctx.fillRect(x, y, w, h);
        const uh = 1;
        const uy = Math.min(y + h + 0.5, ch - uh);
        ctx.fillStyle = mark.k === 'ins'
            ? 'rgba(22, 163, 74, 0.95)'
            : mark.k === 'del'
                ? 'rgba(220, 38, 38, 0.95)'
                : 'rgba(217, 119, 6, 0.95)';
        ctx.fillRect(x, uy, w, uh);
        return;
    }
    if (mark.item) {
        highlightItem(ctx, viewport, mark.item, color, mark.k);
    }
}

function tokenPaintable(token) {
    return Boolean(token?.item || (token?.box && token.synthetic !== true));
}

function pageHasPaintableTokens(page) {
    return (page?.tokens || []).some(tokenPaintable);
}

/** Re-OCR when a page has sparse/missing text compared to its partner. */
function pageNeedsOcrForCompare(page, partnerPage) {
    if (!page) return false;
    if (!page.tokens.length) return true;
    if (!pageHasPaintableTokens(page)) return true;
    if (page.ocrFailed) return true;
    if (partnerPage?.usedOcr && !page.usedOcr) return true;
    if (
        partnerPage?.usedOcr
        && partnerPage.tokens.length > 20
        && page.tokens.length < partnerPage.tokens.length * 0.45
    ) {
        return true;
    }
    const mine = (page.tokens || []).filter(tokenPaintable).length;
    const theirs = (partnerPage?.tokens || []).filter(tokenPaintable).length;
    if (theirs >= 40 && mine < theirs * 0.5) return true;
    return false;
}

async function applyOcrToPages(pages, pageNumbers, sideMeta, setStatus, warnings = [], doc = null) {
    const unique = [...new Set((pageNumbers || []).map(Number).filter((n) => n > 0))].sort((a, b) => a - b);
    if (!unique.length) return;

    let done = 0;
    const total = unique.length;
    let cursor = 0;
    const progressBase = typeof sideMeta.progressBase === 'number' ? sideMeta.progressBase : 20;
    const progressSpan = typeof sideMeta.progressSpan === 'number' ? sideMeta.progressSpan : 55;

    const reportProgress = (label) => {
        if (!setStatus) return;
        if (typeof sideMeta.onUnitProgress === 'function') {
            sideMeta.onUnitProgress(done, total, label);
            return;
        }
        const pct = Math.round(progressBase + (done / Math.max(total, 1)) * progressSpan);
        setStatus(label, 'loading', pct);
    };

    const applyOcrRow = async (pageNo, rowIn) => {
        let row = rowIn || { page: pageNo, text: '', words: [], used_ocr: true, ok: false };
        let rawTokens = tokensFromOcrPage(row);

        const needImageOcr = Boolean(doc) && (
            row?.ok === false
            || !rawTokens.some(tokenPaintable)
            || (!(row?.text) && !rawTokens.length)
        );
        if (needImageOcr) {
            if (sideMeta?.signal?.aborted) return;
            try {
                reportProgress(`OCR ${sideMeta.label}: re-reading page ${pageNo} from image…`);
                const blob = await renderPageJpegBlob(doc, pageNo, 1600);
                if (sideMeta?.signal?.aborted) return;
                if (blob) {
                    const imageFile = new File([blob], `drr-page-${pageNo}.jpg`, { type: 'image/jpeg' });
                    const imgResults = await ocrPageBatch({
                        file: imageFile,
                        storagePath: '',
                        pages: [1],
                        signal: sideMeta.signal || null,
                    });
                    const imgRow = imgResults[0] || null;
                    if (imgRow && (imgRow.ok !== false || (imgRow.words || []).length || imgRow.text)) {
                        const imgTokens = tokensFromOcrPage(imgRow);
                        if (imgTokens.some(tokenPaintable)) {
                            row = { ...imgRow, page: pageNo };
                            rawTokens = imgTokens;
                        }
                    }
                }
            } catch {
                // Keep going — may still have embedded PDF text below.
            }
        }

        if (!rawTokens.length && row?.text) {
            rawTokens = inferBoxesFromText(row.text);
        }
        const prepared = prepareTokensForDiff(rawTokens);
        const capped = capPageTokens(prepared);
        let tokens = capped.tokens;
        let truncated = capped.truncated;

        const idx = pageNo - 1;
        if (idx >= 0 && idx < pages.length) {
            const prev = pages[idx];
            const prevTokens = prev?.tokens || [];
            const ocrPaintable = tokens.some(tokenPaintable);
            const prevPaintable = prevTokens.some(tokenPaintable);
            if (!ocrPaintable && prevPaintable) {
                tokens = prevTokens;
                truncated = Boolean(prev?.truncated);
            } else if (!tokens.length && prevTokens.length) {
                tokens = prevTokens;
                truncated = Boolean(prev?.truncated);
            } else if (ocrPaintable && prevPaintable && tokens.filter(tokenPaintable).length < prevTokens.filter(tokenPaintable).length * 0.4) {
                tokens = prevTokens;
                truncated = Boolean(prev?.truncated);
            }
            const finalPaintable = tokens.some(tokenPaintable);
            const finalHasText = tokens.length > 0 || String(row?.text || prev?.rawText || '').trim().length > 0;
            if (!finalPaintable && !finalHasText && row?.ok === false) {
                warnings.push(`OCR failed for ${sideMeta.label} page ${pageNo}.`);
            }
            if (truncated) {
                warnings.push(`${sideMeta.label} page ${pageNo} exceeded ${TOKEN_CAP} words and was truncated.`);
            }
            pages[idx] = {
                page: pageNo,
                tokens,
                usedOcr: finalPaintable || Boolean(prev?.usedOcr) || Boolean(row?.used_ocr),
                hasText: tokens.length > 0,
                rawText: String(row?.text || prev?.rawText || ''),
                ocrFailed: !finalPaintable && !finalHasText && Boolean(row?.ok === false),
                truncated,
                blocks: Array.isArray(row?.blocks) && row.blocks.length ? row.blocks : (prev?.blocks || []),
                tables: Array.isArray(row?.tables) && row.tables.length ? row.tables : (prev?.tables || []),
            };
        }
        done++;
        reportProgress(`OCR ${sideMeta.label}: page ${pageNo} (${done}/${total})…`);
    };

    const ocrBatch = async (pageNos) => {
        const label = pageNos.length === 1
            ? `page ${pageNos[0]}`
            : `pages ${pageNos[0]}–${pageNos[pageNos.length - 1]}`;
        reportProgress(`OCR ${sideMeta.label}: ${label} (${done + 1}/${total})…`);

        if (sideMeta?.signal?.aborted) return;
        let results = [];
        try {
            results = await ocrPageBatch({
                file: sideMeta.file || null,
                storagePath: sideMeta.storagePath || '',
                pages: pageNos,
                signal: sideMeta.signal || null,
            });
        } catch (err) {
            if (err?.name === 'AbortError' || sideMeta?.signal?.aborted) {
                return;
            }
            results = pageNos.map((pageNo) => ({ page: pageNo, text: '', words: [], used_ocr: true, ok: false }));
        }

        for (const pageNo of pageNos) {
            if (sideMeta?.signal?.aborted) return;
            const row = results.find((r) => Number(r.page) === pageNo) || null;
            await applyOcrRow(pageNo, row);
        }
    };

    const batches = [];
    for (let i = 0; i < unique.length; i += OCR_BATCH) {
        batches.push(unique.slice(i, i + OCR_BATCH));
    }

    const workers = Array.from({ length: Math.min(OCR_CONCURRENCY, batches.length) }, async () => {
        while (cursor < batches.length) {
            if (sideMeta?.signal?.aborted) return;
            const batch = batches[cursor];
            cursor += 1;
            await ocrBatch(batch);
        }
    });
    await Promise.all(workers);
}

/** Render a PDF page to JPEG for OCR when storage-path OCR has no word boxes. */
async function renderPageJpegBlob(doc, pageNum, maxW = 1600) {
    if (!doc || !pageNum) return null;
    const page = await doc.getPage(pageNum);
    const base = page.getViewport({ scale: 1 });
    const scale = Math.min(2.2, maxW / base.width);
    const viewport = page.getViewport({ scale });
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.floor(viewport.width));
    canvas.height = Math.max(1, Math.floor(viewport.height));
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvasContext: ctx, viewport }).promise;
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), 'image/jpeg', 0.92);
    });
}

async function harmonizeCompareTokens(
    leftPages,
    rightPages,
    leftMeta,
    rightMeta,
    setStatus,
    leftDoc = null,
    rightDoc = null,
    allowedPages = null
) {
    const warnings = [];
    const leftOcr = new Set();
    const rightOcr = new Set();
    const allow = allowedPages instanceof Set ? allowedPages : null;
    const shared = Math.min(leftPages.length, rightPages.length);

    const allowed = (pageNo) => !allow || allow.has(pageNo);

    for (let i = 0; i < shared; i++) {
        if (leftPages[i]?.unchanged && rightPages[i]?.unchanged) continue;
        if (!allowed(leftPages[i]?.page) && !allowed(rightPages[i]?.page)) continue;

        if (allowed(leftPages[i]?.page) && pageNeedsOcrForCompare(leftPages[i], rightPages[i])) {
            leftOcr.add(leftPages[i].page);
        }
        if (allowed(rightPages[i]?.page) && pageNeedsOcrForCompare(rightPages[i], leftPages[i])) {
            rightOcr.add(rightPages[i].page);
        }
    }
    for (let i = shared; i < leftPages.length; i++) {
        if (leftPages[i]?.unchanged || !allowed(leftPages[i]?.page)) continue;
        if (!pageHasPaintableTokens(leftPages[i]) && !leftPages[i]?.usedOcr) {
            leftOcr.add(leftPages[i].page);
        }
    }
    for (let i = shared; i < rightPages.length; i++) {
        if (rightPages[i]?.unchanged || !allowed(rightPages[i]?.page)) continue;
        if (!pageHasPaintableTokens(rightPages[i]) && !rightPages[i]?.usedOcr) {
            rightOcr.add(rightPages[i].page);
        }
    }

    if (leftOcr.size || rightOcr.size) {
        await Promise.all([
            leftOcr.size
                ? applyOcrToPages(leftPages, [...leftOcr], leftMeta, setStatus, warnings, leftDoc)
                : Promise.resolve(),
            rightOcr.size
                ? applyOcrToPages(rightPages, [...rightOcr], rightMeta, setStatus, warnings, rightDoc)
                : Promise.resolve(),
        ]);
    }

    leftPages.__ocrWarnings = [...(leftPages.__ocrWarnings || []), ...warnings];
    rightPages.__ocrWarnings = [...(rightPages.__ocrWarnings || []), ...warnings];
}

async function pageTextLayer(doc, pageNumber) {
    if (!doc || pageNumber > doc.numPages) {
        return { items: [], viewport: null, pageWidth: 1, pageHeight: 1 };
    }
    const page = await doc.getPage(pageNumber);
    const content = await page.getTextContent();
    const viewport = page.getViewport({ scale: 1 });
    return {
        items: content.items || [],
        viewport,
        pageWidth: viewport.width || 1,
        pageHeight: viewport.height || 1,
    };
}

function storagePathFromUrl(url) {
    if (!url) return '';
    try {
        const u = new URL(url, window.location.origin);
        const pathParam = u.searchParams.get('path');
        if (pathParam) {
            return decodeURIComponent(pathParam.replace(/\+/g, ' '));
        }
        const m = u.pathname.match(/\/storage\/(.+)$/);
        return m ? decodeURIComponent(m[1]) : '';
    } catch {
        const q = String(url).match(/[?&]path=([^&]+)/);
        if (q) {
            return decodeURIComponent(q[1].replace(/\+/g, ' '));
        }
        const m = String(url).match(/\/storage\/(.+)$/);
        return m ? decodeURIComponent(m[1]) : '';
    }
}

function createCompareAbortError() {
    const err = new Error('Comparison cancelled.');
    err.name = 'AbortError';
    return err;
}

function waitAbortable(ms, signal) {
    if (!signal) {
        return new Promise((r) => setTimeout(r, ms));
    }
    if (signal.aborted) {
        return Promise.reject(createCompareAbortError());
    }
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            signal.removeEventListener('abort', onAbort);
            resolve();
        }, ms);
        const onAbort = () => {
            clearTimeout(timer);
            signal.removeEventListener('abort', onAbort);
            reject(createCompareAbortError());
        };
        signal.addEventListener('abort', onAbort, { once: true });
    });
}

async function ocrPageBatch({ file, storagePath, pages, signal = null }, attempt = 0) {
    if (!pages.length) return [];
    if (signal?.aborted) throw createCompareAbortError();

    return enqueueOcrRequest(async () => {
        for (let tryNo = attempt; tryNo <= 6; tryNo++) {
            if (signal?.aborted) throw createCompareAbortError();

            const body = new FormData();
            pages.forEach((p) => body.append('pages[]', String(p)));
            if (file) {
                body.append('file', file);
            } else if (storagePath) {
                body.append('storage_path', storagePath);
            } else {
                return pages.map((page) => ({ page, text: '', words: [], used_ocr: true, ok: false }));
            }

            const token = csrfToken();
            if (token) {
                body.append('_token', token);
            }

            let res;
            try {
                res = await fetch('/dcs/api/drr/ocr-pages', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                    body,
                    credentials: 'same-origin',
                    redirect: 'manual',
                    signal: signal || undefined,
                });
            } catch (err) {
                if (err?.name === 'AbortError' || signal?.aborted) {
                    throw createCompareAbortError();
                }
                if (tryNo < 6) {
                    await waitAbortable(600 * (tryNo + 1), signal);
                    continue;
                }
                const error = new Error(friendlyError(err, 'OCR request failed.'));
                error.cause = err;
                throw error;
            }

            if (signal?.aborted) throw createCompareAbortError();

            if (res.type === 'opaqueredirect' || (res.status >= 300 && res.status < 400)) {
                throw new Error(
                    `OCR blocked by redirect (${res.status || 'opaque'}) to another page (often /portal). ` +
                        'Stay signed in on desktop DCS and retry. If this continues, your session or DCS access was rejected.'
                );
            }

            let data = null;
            try {
                data = await res.json();
            } catch {
                data = null;
            }

            const reason = String(data?.reason || '');
            if (
                data
                && data.ok === false
                && (reason === 'ocr_busy' || reason === 'rate_limited')
                && tryNo < 6
            ) {
                const waitMs = Math.max(
                    900,
                    Number(data.retry_after || 0) * 1000,
                    700 * (tryNo + 1)
                );
                await waitAbortable(waitMs, signal);
                continue;
            }

            if (res.status === 504 && tryNo < 6) {
                await waitAbortable(800 * (tryNo + 1), signal);
                continue;
            }

            if (!res.ok) {
                const detail = data?.message || data?.reason || '';
                if (tryNo < 3) {
                    await waitAbortable(700 * (tryNo + 1), signal);
                    continue;
                }
                throw new Error(
                    detail
                        ? `OCR failed (${res.status}): ${detail}`
                        : `OCR failed with HTTP ${res.status}. Scanned pages may not highlight correctly.`
                );
            }

            if (data && data.ok === false) {
                if (tryNo < 3) {
                    await waitAbortable(700 * (tryNo + 1), signal);
                    continue;
                }
                throw new Error(data.message || data.reason || 'OCR could not process these pages.');
            }
            return Array.isArray(data?.pages) ? data.pages : [];
        }
        throw new Error('OCR could not process these pages after retries.');
    });
}

async function ensurePageTexts(doc, sideMeta, setStatus, options = {}) {
    const unchangedPages = options.unchangedPages || new Set();
    const ocrPageFilter = options.ocrPages instanceof Set ? options.ocrPages : null;
    const pages = [];
    const missing = [];
    const warnings = [];

    for (let p = 1; p <= doc.numPages; p++) {
        if (sideMeta?.signal?.aborted) break;
        const unchanged = unchangedPages.has(p);

        if (unchanged) {
            pages.push({
                page: p,
                tokens: [],
                usedOcr: false,
                hasText: false,
                unchanged: true,
                truncated: false,
            });
            continue;
        }

        const layer = await pageTextLayer(doc, p);
        const extracted = tokensFromItems(layer.items, layer.viewport);
        const { tokens: items, truncated } = capPageTokens(extracted);
        if (truncated) {
            warnings.push(`${sideMeta.label} page ${p} exceeded ${TOKEN_CAP} words and was truncated.`);
        }
        const paintCount = items.filter(tokenPaintable).length;
        const richText = items.length >= RICH_EMBEDDED_TEXT && paintCount >= SKIP_OCR_PAINTABLE;
        const inOcrWave = !ocrPageFilter || ocrPageFilter.has(p);

        pages.push({
            page: p,
            tokens: items,
            usedOcr: false,
            hasText: items.length > 0,
            unchanged: false,
            truncated,
            blocks: [],
            tables: [],
        });

        // Skip OCR when embedded PDF text is already dense and paintable.
        if (inOcrWave && !richText) {
            missing.push(p);
        }
    }

    await applyOcrToPages(pages, missing, sideMeta, setStatus, warnings, doc);

    pages.__ocrWarnings = warnings;
    return pages;
}

/**
 * Compute diff marks for one aligned slot using the single ordered paragraph +
 * Myers word diff pipeline from pdf-compare-engine.js.
 */
function computeSlotDiff(slot) {
    if (slot.type === 'match') {
        const leftTok = slot.left?.tokens || [];
        const rightTok = slot.right?.tokens || [];
        if (slot?.left?.unchanged && slot?.right?.unchanged) {
            return emptyMarks();
        }
        return ensureDiffVisible(diffPageTokens(leftTok, rightTok));
    }
    if (slot.type === 'removed') {
        const leftTok = slot.left?.tokens || [];
        const res = diffPageTokens(leftTok, []);
        return ensureDiffVisible({ ...res, pageRemoved: true });
    }
    if (slot.type === 'added') {
        const rightTok = slot.right?.tokens || [];
        const res = diffPageTokens([], rightTok);
        return ensureDiffVisible({ ...res, pageAdded: true });
    }
    return emptyMarks();
}

function slotHasChanges(slot, stats) {
    if (slot.type === 'removed' || slot.type === 'added') {
        return (stats?.del || 0) + (stats?.ins || 0) + (stats?.chg || 0) > 0
            || stats?.pageRemoved
            || stats?.pageAdded;
    }
    if (!stats) return false;
    return (stats.del + stats.ins + stats.chg) > 0;
}

function analyzeAlignmentChanges(alignment, leftPages = null, rightPages = null) {
    if (leftPages) tagRepeatingBoilerplate(leftPages);
    if (rightPages) tagRepeatingBoilerplate(rightPages);

    const changedRows = [];
    const rowStats = [];
    let edited = 0;
    let added = 0;
    let removed = 0;
    let approxPages = 0;
    let wordMarks = 0;

    for (let i = 0; i < alignment.length; i++) {
        const slot = alignment[i];
        const stats = computeSlotDiff(slot);
        rowStats[i] = stats;
        if (stats.approx) approxPages++;
        wordMarks += countPaintableMarks(stats);
        if (slot.type === 'added' || slot.type === 'removed') {
            if (slotHasChanges(slot, stats)) {
                if (slot.type === 'added') added++;
                else removed++;
                changedRows.push(i);
            }
        } else if (slotHasChanges(slot, stats)) {
            edited++;
            changedRows.push(i);
        }
    }

    return {
        changedRows,
        rowStats,
        stats: {
            edited,
            added,
            removed,
            unchanged: alignment.length - changedRows.length,
            total: alignment.length,
            changed: changedRows.length,
            approxPages,
            wordMarks,
        },
    };
}

function scrollToChangeRow(leftStage, rightStage, rowIndex) {
    const sel = `[data-compare-row="${rowIndex}"]`;
    const leftEl = leftStage?.querySelector(sel);
    const rightEl = rightStage?.querySelector(sel);
    // Scroll each pane to its own row element so free-scroll panes still land
    // on the paired change (placeholders vs real pages can have different heights).
    if (leftEl && leftStage) {
        leftStage.scrollTop = Math.max(0, leftEl.offsetTop - leftStage.offsetTop - 8);
    }
    if (rightEl && rightStage) {
        rightStage.scrollTop = Math.max(0, rightEl.offsetTop - rightStage.offsetTop - 8);
    }
}

function applyChangedOnlyFilter(root, leftStage, rightStage, showChangedOnly) {
    root.classList.toggle('drr-show-changed-only', showChangedOnly);
    const rows = new Set(root.__drrChangedRows || []);
    [leftStage, rightStage].forEach((stage) => {
        if (!stage) return;
        stage.querySelectorAll('[data-compare-row]').forEach((el) => {
            const row = Number(el.dataset.compareRow);
            const changed = rows.has(row);
            el.classList.toggle('drr-page-unchanged', !changed);
            el.style.display = showChangedOnly && !changed ? 'none' : '';
        });
    });
}

function setupChangeNavigator(root, analysis, alignment, leftStage, rightStage, fullyRendered = false) {
    const section = root.closest('.drr-section') || root.parentElement;
    if (!section) return;

    let nav = section.querySelector('[data-drr-change-nav]');
    if (!nav) {
        nav = document.createElement('div');
        nav.className = 'drr-change-nav';
        nav.dataset.drrChangeNav = '1';
        section.insertBefore(nav, root);
    }

    root.__drrChangedRows = analysis.changedRows;
    root.__drrChangeStats = analysis.stats;

    const { changedRows, stats } = analysis;
    if (stats.total < 4 || changedRows.length === 0) {
        nav.style.display = 'none';
        return;
    }

    nav.style.display = '';
    // Never auto-hide unchanged pages — reviewers need to browse freely first.
    const defaultHide = false;
    let cursor = 0;
    let showChangedOnly = root.__drrShowChangedOnly ?? defaultHide;

    const summaryParts = [];
    if (stats.edited) summaryParts.push(`${stats.edited} edited`);
    if (stats.added) summaryParts.push(`${stats.added} new page${stats.added > 1 ? 's' : ''}`);
    if (stats.removed) summaryParts.push(`${stats.removed} removed`);
    const summaryText = summaryParts.length
        ? summaryParts.join(' · ')
        : `${stats.changed} page${stats.changed > 1 ? 's' : ''} with changes`;

    nav.innerHTML = '';

    const summary = document.createElement('div');
    summary.className = 'drr-change-nav-summary';
    summary.innerHTML = `<strong>${stats.changed}</strong> of ${stats.total} pages differ`
        + `<span class="drr-change-nav-detail">${summaryText}</span>`;

    const controls = document.createElement('div');
    controls.className = 'drr-change-nav-controls';

    const toggleLabel = document.createElement('label');
    toggleLabel.className = 'drr-change-nav-toggle';
    const toggle = document.createElement('input');
    toggle.type = 'checkbox';
    toggle.checked = showChangedOnly;
    toggleLabel.appendChild(toggle);
    toggleLabel.append(' Show changed pages only');

    const syncLabel = document.createElement('label');
    syncLabel.className = 'drr-change-nav-toggle';
    const syncToggle = document.createElement('input');
    syncToggle.type = 'checkbox';
    syncToggle.checked = root.__drrSyncScroll === true;
    syncLabel.appendChild(syncToggle);
    syncLabel.append(' Sync scroll');

    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'drr-change-nav-btn';
    prevBtn.innerHTML = '<i class="fa-solid fa-chevron-up"></i> Prev change';

    const jump = document.createElement('select');
    jump.className = 'drr-change-nav-jump';
    changedRows.forEach((rowIdx) => {
        const slot = alignment[rowIdx];
        const opt = document.createElement('option');
        opt.value = String(rowIdx);
        const kind = slot?.type === 'added'
            ? ' (new)'
            : slot?.type === 'removed'
                ? ' (removed)'
                : ' (edited)';
        // Show which pages are paired so reviewers know what is being compared.
        opt.textContent = `${captionForSlot(slot || {})}${kind}`;
        jump.appendChild(opt);
    });

    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'drr-change-nav-btn';
    nextBtn.innerHTML = 'Next change <i class="fa-solid fa-chevron-down"></i>';

    controls.appendChild(toggleLabel);
    controls.appendChild(syncLabel);
    controls.appendChild(prevBtn);
    controls.appendChild(jump);
    controls.appendChild(nextBtn);

    nav.appendChild(summary);
    nav.appendChild(controls);

    const goTo = (index) => {
        if (!changedRows.length) return;
        cursor = ((index % changedRows.length) + changedRows.length) % changedRows.length;
        const row = changedRows[cursor];
        jump.value = String(row);
        const rendered = leftStage?.querySelector(`[data-compare-row="${row}"]`);
        if (!rendered) return;
        scrollToChangeRow(leftStage, rightStage, row);
    };

    toggle.addEventListener('change', () => {
        showChangedOnly = toggle.checked;
        root.__drrShowChangedOnly = showChangedOnly;
        applyChangedOnlyFilter(root, leftStage, rightStage, showChangedOnly);
    });

    syncToggle.addEventListener('change', () => {
        root.__drrSyncScroll = syncToggle.checked;
        setupCompareScrollSync(leftStage, rightStage, syncToggle.checked);
    });
    setupCompareScrollSync(leftStage, rightStage, root.__drrSyncScroll === true);

    prevBtn.addEventListener('click', () => goTo(cursor - 1));
    nextBtn.addEventListener('click', () => goTo(cursor + 1));
    jump.addEventListener('change', () => {
        const idx = changedRows.indexOf(Number(jump.value));
        if (idx >= 0) goTo(idx);
    });

    applyChangedOnlyFilter(root, leftStage, rightStage, showChangedOnly);

    // Do not auto-jump to the first change (often a trailing "new" page).
    // Start at the top so reviewers see page-1 content diffs first.
    if (fullyRendered) {
        requestAnimationFrame(() => scrollToCompareStart(leftStage, rightStage));
    }
}

function scrollToCompareStart(leftStage, rightStage) {
    if (leftStage) leftStage.scrollTop = 0;
    if (rightStage) rightStage.scrollTop = 0;
}

function pageCaptionForRow(cached, rowIndex) {
    const slot = (cached?.alignment || [])[rowIndex];
    if (!slot) return `Page ${rowIndex + 1}`;
    return captionForSlot(slot);
}

function appendPageCaption(wrap, text) {
    const cap = document.createElement('div');
    cap.className = 'drr-page-caption';
    cap.textContent = text;
    wrap.prepend(cap);
}

function balanceCompareRow(leftWrap, rightWrap) {
    // Never stretch compact gap banners to full page height — that created the
    // huge blank "fake page" opposite a real PDF page.
    const leftGap = leftWrap?.classList?.contains('is-compact-gap');
    const rightGap = rightWrap?.classList?.contains('is-compact-gap');
    if (leftGap || rightGap) {
        if (leftGap && leftWrap) leftWrap.style.minHeight = '';
        if (rightGap && rightWrap) rightWrap.style.minHeight = '';
        return;
    }
    const minRow = 140;
    const h = Math.max(leftWrap?.offsetHeight || 0, rightWrap?.offsetHeight || 0, minRow);
    if (leftWrap) leftWrap.style.minHeight = `${h}px`;
    if (rightWrap) rightWrap.style.minHeight = `${h}px`;
}

/** Independent scrolling by default — panes do not drag each other. */
function setupCompareScrollSync(leftStage, rightStage, enabled = false) {
    if (!leftStage || !rightStage) return;
    // Tear down any prior sync listeners by cloning nodes without scroll handlers.
    if (leftStage.__drrScrollSync) {
        leftStage.removeEventListener('scroll', leftStage.__drrScrollSync);
        delete leftStage.__drrScrollSync;
    }
    if (rightStage.__drrScrollSync) {
        rightStage.removeEventListener('scroll', rightStage.__drrScrollSync);
        delete rightStage.__drrScrollSync;
    }
    delete leftStage.dataset.scrollSync;
    delete rightStage.dataset.scrollSync;
    if (!enabled) return;

    leftStage.dataset.scrollSync = '1';
    rightStage.dataset.scrollSync = '1';

    let lock = false;
    const syncFrom = (source, target) => {
        if (lock) return;
        lock = true;
        const maxSource = source.scrollHeight - source.clientHeight;
        const maxTarget = target.scrollHeight - target.clientHeight;
        const ratio = maxSource > 0 ? source.scrollTop / maxSource : 0;
        target.scrollTop = ratio * Math.max(0, maxTarget);
        requestAnimationFrame(() => {
            lock = false;
        });
    };

    const leftHandler = () => syncFrom(leftStage, rightStage);
    const rightHandler = () => syncFrom(rightStage, leftStage);
    leftStage.__drrScrollSync = leftHandler;
    rightStage.__drrScrollSync = rightHandler;
    leftStage.addEventListener('scroll', leftHandler, { passive: true });
    rightStage.addEventListener('scroll', rightHandler, { passive: true });
}

async function renderPdfPage(doc, pageNumber, width, marks, frameClass) {
    const wrap = document.createElement('div');
    wrap.className = ('drr-page-wrap ' + (frameClass || '')).trim();
    if (!doc || !pageNumber) {
        wrap.innerHTML = '<div class="drr-page-empty">No page</div>';
        return wrap;
    }
    const page = await doc.getPage(pageNumber);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: width / base.width });
        const canvas = document.createElement('canvas');
        canvas.className = 'drr-pdf-canvas reg-compare-pdf-canvas';
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        const ctx = canvas.getContext('2d');
        await page.render({ canvasContext: ctx, viewport }).promise;

    const list = marks || [];
    if (list.length) {
        list.forEach((mark) => paintMark(ctx, viewport, mark, FILL[mark.k] || FILL.chg));
    }

    wrap.appendChild(canvas);
    return wrap;
}

function emptyPagePlaceholder(label, frameClass = '') {
    const wrap = document.createElement('div');
    const gap = /is-added-gap|is-removed-gap/.test(frameClass || '');
    wrap.className = (
        'drr-page-wrap is-empty '
        + (gap ? 'is-compact-gap ' : '')
        + (frameClass || '')
    ).trim();
    wrap.innerHTML = `<div class="drr-page-empty${gap ? ' is-gap-banner' : ''}">${escapeAttr(label)}</div>`;
    return wrap;
}

function gapLabelForSlot(slot, side) {
    if (side === 'left' && slot.type === 'added') {
        return `No match on previous · Current p.${slot.rightPage} is new`;
    }
    if (side === 'right' && slot.type === 'removed') {
        return `No match on current · Previous p.${slot.leftPage} was removed`;
    }
    if (side === 'left') return 'No page in previous revision';
    return 'No page in current revision';
}

function captionForSlot(slot) {
    if (slot.type === 'match') {
        const left = slot.leftPage;
        const right = slot.rightPage;
        if (left && right && left !== right) {
            return `Prev p.${left} ↔ Current p.${right}`;
        }
        return `Page ${left || right}`;
    }
    if (slot.type === 'removed') {
        return `Removed · previous page ${slot.leftPage}`;
    }
    return `New page · current page ${slot.rightPage}`;
}

function summaryForSlot(slot, stats, side = 'both') {
    const bits = [];
    if (slot.type === 'removed') bits.push('Only in previous revision');
    if (slot.type === 'added') bits.push('Only in current revision (new)');
    if (stats?.denseRewrite) bits.push('page heavily rewritten');
    if (stats) {
        if (side === 'left' || side === 'both') {
            if (stats.pageRemoved) bits.push('page removed');
            else if (stats.del) bits.push(`${stats.del} words removed`);
            if (stats.chg) bits.push(`${stats.chg} words changed`);
        }
        if (side === 'right' || side === 'both') {
            if (stats.pageAdded) bits.push('page added');
            else if (stats.ins) bits.push(`${stats.ins} words added`);
            if (side === 'right' && stats.chg) bits.push(`${stats.chg} words changed`);
        }
    }
    if (slot.left?.usedOcr || slot.right?.usedOcr) bits.push('OCR used');
    return bits.join(' · ');
}

function frameClassForSlot(slot, side, stats = null) {
    if (stats?.denseRewrite) return 'is-rewrite';
    if (slot.type === 'added' && side === 'right') return 'is-added';
    if (slot.type === 'removed' && side === 'left') return 'is-removed';
    if (slot.type === 'added' && side === 'left') return 'is-added-gap';
    if (slot.type === 'removed' && side === 'right') return 'is-removed-gap';
    return '';
}

function ensureCompareLegend(root) {
    const parent = root?.parentElement;
    if (!parent) return null;

    // Prefer a page-level legend (rev bar / register modal) so we never inject a duplicate
    // under the Masterlist heading.
    const pageLegend = document.querySelector(
        '.drr-rev-bar [data-drr-compare-legend="1"], .drr-rev-bar .drr-legend, [data-drr-compare-legend="1"]'
    );
    let legend = parent.querySelector('[data-drr-compare-legend="1"]')
        || parent.querySelector('.reg-compare-legend, .drr-compare-legend, .drr-legend, .drr-adhoc-legend')
        || pageLegend;

    // If the only legend lives in the rev bar (outside this section), reuse it — do not clone.
    if (legend && !parent.contains(legend)) {
        if (!legend.querySelector('.drr-legend-label')) {
            const label = document.createElement('span');
            label.className = 'drr-legend-label';
            label.textContent = 'Legend:';
            legend.insertBefore(label, legend.firstChild);
        }
        legend.dataset.drrCompareLegend = '1';
        legend.setAttribute('aria-label', 'Highlight legend');
        legend.style.display = '';
        return legend;
    }

    if (!legend) {
        legend = document.createElement('div');
        legend.className = 'drr-compare-legend reg-compare-legend';
        parent.insertBefore(legend, root);
        legend.innerHTML = ''
            + '<span class="drr-legend-label">Legend:</span>'
            + '<span class="drr-leg drr-leg-del reg-compare-leg reg-compare-leg-del">'
            + '<i class="drr-leg-swatch is-del" aria-hidden="true"></i>Removed</span>'
            + '<span class="drr-leg drr-leg-ins reg-compare-leg reg-compare-leg-ins">'
            + '<i class="drr-leg-swatch is-ins" aria-hidden="true"></i>Added</span>'
            + '<span class="drr-leg drr-leg-chg reg-compare-leg reg-compare-leg-chg">'
            + '<i class="drr-leg-swatch is-chg" aria-hidden="true"></i>Changed</span>';
    } else if (!legend.querySelector('.drr-legend-label')) {
        const label = document.createElement('span');
        label.className = 'drr-legend-label';
        label.textContent = 'Legend:';
        legend.insertBefore(label, legend.firstChild);
    }
    legend.dataset.drrCompareLegend = '1';
    legend.setAttribute('aria-label', 'Highlight legend');
    legend.style.display = '';

    // Keep in-section legends above the progress/status strip (register / ad-hoc only).
    const host = parent.querySelector('[data-review-status-host="1"]');
    if (host && legend.nextElementSibling !== host) {
        parent.insertBefore(legend, host);
    } else if (!host && legend.nextElementSibling !== root) {
        parent.insertBefore(legend, root);
    }
    return legend;
}

function setStatus(root, text, type = 'loading', progress = null) {
    ensureCompareLegend(root);

    let host = root.parentElement?.querySelector('[data-review-status-host="1"]');
    if (!host) {
        host = document.createElement('div');
        host.setAttribute('data-review-status-host', '1');
        host.className = 'drr-compare-status-host';
        const legend = root.parentElement?.querySelector('[data-drr-compare-legend="1"]');
        if (legend) {
            legend.after(host);
        } else {
            root.parentElement?.insertBefore(host, root);
        }
    }

    let el = host.querySelector('[data-review-status]');
    if (!el) {
        el = document.createElement('div');
        el.className = 'drr-compare-status reg-compare-status';
        el.setAttribute('data-review-status', '1');
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        host.appendChild(el);
    }

    if (!text) {
        el.innerHTML = '';
        host.style.display = 'none';
        root.classList.remove('is-comparing', 'has-compare-error');
        root.__drrProgressPct = null;
        return;
    }

    const kind = type === 'error' || type === 'success' || type === 'info' ? type : 'loading';
    el.dataset.state = kind;
    el.classList.toggle('is-error', kind === 'error');
    el.classList.toggle('is-success', kind === 'success');
    el.classList.toggle('is-loading', kind === 'loading');

    root.classList.toggle('is-comparing', kind === 'loading');
    root.classList.toggle('has-compare-error', kind === 'error');

    let pct = null;
    if (kind === 'loading') {
        if (typeof progress === 'number' && Number.isFinite(progress)) {
            const next = Math.max(0, Math.min(100, Math.round(progress)));
            const prev = typeof root.__drrProgressPct === 'number' ? root.__drrProgressPct : 0;
            // Progress only moves forward within a run (reset flag set when a compare starts).
            pct = root.__drrAllowProgressReset ? next : Math.max(prev, next);
            root.__drrAllowProgressReset = false;
            root.__drrProgressPct = pct;
        } else if (typeof root.__drrProgressPct === 'number') {
            pct = root.__drrProgressPct;
        } else {
            pct = 0;
            root.__drrProgressPct = 0;
        }
    } else if (kind === 'success' || kind === 'info') {
        if (typeof progress === 'number' && Number.isFinite(progress)) {
            pct = Math.max(0, Math.min(100, Math.round(progress)));
        } else if (kind === 'success') {
            pct = 100;
        } else if (typeof root.__drrProgressPct === 'number') {
            pct = root.__drrProgressPct;
        }
        if (typeof pct === 'number') root.__drrProgressPct = pct;
    } else {
        root.__drrProgressPct = null;
    }

    const progressHtml = (kind === 'loading' || kind === 'success' || (kind === 'info' && typeof pct === 'number'))
        ? buildCompareProgressHtml(pct ?? 0, kind === 'success' || kind === 'info')
        : '';

    if (kind === 'loading') {
        el.innerHTML = '<span class="drr-compare-spinner" aria-hidden="true"></span>'
            + `<span class="drr-compare-status-text">${escapeAttr(text)}</span>`
            + progressHtml;
    } else if (kind === 'error') {
        el.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>'
            + `<span class="drr-compare-status-text">${escapeAttr(text)}</span>`;
    } else if (kind === 'success') {
        el.innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i>'
            + `<span class="drr-compare-status-text">${escapeAttr(text)}</span>`
            + progressHtml;
    } else {
        el.innerHTML = `<span class="drr-compare-status-text">${escapeAttr(text)}</span>`
            + progressHtml;
    }
    host.style.display = '';
    syncStageProgressBars(root, pct, kind === 'loading');
}

/**
 * Combine left+right OCR unit counters into one monotonic % for a phase range.
 */
function createSharedUnitProgress(setStatus, phaseBase, phaseSpan, expectedLeft = 0, expectedRight = 0) {
    const state = {
        left: { done: 0, total: Math.max(0, expectedLeft) },
        right: { done: 0, total: Math.max(0, expectedRight) },
    };

    const report = (side) => (done, total, label) => {
        state[side].done = Math.max(0, done);
        if (typeof total === 'number' && total > 0) {
            state[side].total = total;
        }
        const allDone = state.left.done + state.right.done;
        const allTotal = Math.max(1, state.left.total + state.right.total);
        const pct = Math.round(phaseBase + (allDone / allTotal) * phaseSpan);
        setStatus(label, 'loading', pct);
    };

    return { left: report('left'), right: report('right') };
}

function buildCompareProgressHtml(pct, complete = false) {
    // Always determinate — never the sliding indeterminate animation.
    const value = typeof pct === 'number' && Number.isFinite(pct)
        ? Math.max(0, Math.min(100, Math.round(pct)))
        : 0;
    return `<div class="drr-compare-progress-wrap">`
        + `<div class="drr-compare-progress${complete ? ' is-complete' : ''}"`
        + ` role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${value}">`
        + `<div class="drr-compare-progress-fill" style="width:${value}%"></div>`
        + `</div>`
        + `<span class="drr-compare-progress-pct">${value}%</span>`
        + `</div>`;
}

function syncStageProgressBars(root, pct, loading) {
    if (!root) return;
    root.querySelectorAll('.drr-compare-placeholder').forEach((ph) => {
        let bar = ph.querySelector('.drr-compare-progress-wrap');
        if (!loading) {
            bar?.remove();
            return;
        }
        const html = buildCompareProgressHtml(typeof pct === 'number' ? pct : 0);
        if (bar) {
            bar.outerHTML = html;
        } else {
            ph.insertAdjacentHTML('beforeend', html);
        }
    });
}

function escapeAttr(s) {
    return String(s || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function showStagePlaceholder(stage, message) {
    if (!stage) return;
    stage.innerHTML = '';
    const ph = document.createElement('div');
    ph.className = 'drr-page-empty drr-compare-placeholder';
    const root = stage.closest('#registerPdfCompare, #drr-pdf-compare, #drr-adhoc-pdf-compare, .drr-scans')
        || stage.closest('[id]');
    const pct = typeof root?.__drrProgressPct === 'number' ? root.__drrProgressPct : null;
    ph.innerHTML = '<span class="drr-compare-spinner" aria-hidden="true"></span>'
        + `<span>${escapeAttr(message || 'Loading…')}</span>`
        + buildCompareProgressHtml(pct);
    stage.appendChild(ph);
}

function friendlyError(err, fallback) {
    const msg = String(err?.message || err || '').trim();
    if (!msg) return fallback || 'Something went wrong while comparing.';
    if (/Failed to fetch|NetworkError|network/i.test(msg)) {
        return 'Network error while comparing. Check your connection and try again.';
    }
    if (/timeout/i.test(msg)) {
        return 'Comparison timed out. Try again with a smaller PDF or fewer pages.';
    }
    if (/Invalid PDF|Missing PDF|pdf/i.test(msg)) {
        return 'Could not read one of the PDF files. Re-upload the scanned masterlist and try again.';
    }
    return fallback || msg;
}

async function canvasToBlob(canvas) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), 'image/png', 0.85);
    });
}

async function paintCached(root, cached, cacheKey = '') {
    const leftStage = root.querySelector('[data-review-side="left"]');
    const rightStage = root.querySelector('[data-review-side="right"]');
    const leftNote = root.querySelector('[data-review-note="left"]');
    const rightNote = root.querySelector('[data-review-note="right"]');

    if (!leftStage || !rightStage) return false;
    if (!(cached.leftPages?.length) && !(cached.rightPages?.length)) return false;

    const key = cacheKey || cached.key || root.dataset.cacheKey || '';
    if (isBadCachedCompare(cached)) {
        if (key) {
            clearMemoryCompareCache(key);
            deleteCompareCache(key).catch(() => {});
        }
        return false;
    }

    leftStage.innerHTML = '';
    rightStage.innerHTML = '';

    const leftList = cached.leftPages || [];
    const rightList = cached.rightPages || [];
    const rows = Math.max(leftList.length, rightList.length);
    const changedSet = new Set(cached.changedRows || []);
    const alignment = cached.alignment || [];

    for (let i = 0; i < rows; i++) {
        const leftBlob = leftList[i];
        const rightBlob = rightList[i];
        const slot = alignment[i] || {};
        const isChanged = changedSet.has(i);
        let frameExtra = '';
        if (slot.type === 'added') frameExtra = 'is-added';
        else if (slot.type === 'removed') frameExtra = 'is-removed';
        let leftWrap = null;
        let rightWrap = null;

        if (leftBlob) {
            leftWrap = document.createElement('div');
            leftWrap.className = ('drr-page-wrap ' + frameExtra).trim();
            leftWrap.classList.toggle('drr-page-changed', isChanged);
            leftWrap.classList.toggle('drr-page-unchanged', !isChanged);
            leftWrap.dataset.compareRow = String(i);
            appendPageCaption(leftWrap, pageCaptionForRow(cached, i));
            const img = document.createElement('img');
            img.className = 'drr-pdf-canvas reg-compare-pdf-canvas';
            img.src = URL.createObjectURL(leftBlob);
            leftWrap.appendChild(img);
            leftStage.appendChild(leftWrap);
        } else {
            const leftGapClass = slot.type === 'added' ? 'is-added-gap' : frameExtra;
            leftWrap = emptyPagePlaceholder(gapLabelForSlot(slot, 'left'), leftGapClass);
            leftWrap.classList.toggle('drr-page-changed', isChanged);
            leftWrap.classList.toggle('drr-page-unchanged', !isChanged);
            leftWrap.dataset.compareRow = String(i);
            appendPageCaption(leftWrap, pageCaptionForRow(cached, i));
            leftStage.appendChild(leftWrap);
        }

        if (rightBlob) {
            rightWrap = document.createElement('div');
            rightWrap.className = ('drr-page-wrap ' + frameExtra).trim();
            rightWrap.classList.toggle('drr-page-changed', isChanged);
            rightWrap.classList.toggle('drr-page-unchanged', !isChanged);
            rightWrap.dataset.compareRow = String(i);
            appendPageCaption(rightWrap, pageCaptionForRow(cached, i));
            const img = document.createElement('img');
            img.className = 'drr-pdf-canvas reg-compare-pdf-canvas';
            img.src = URL.createObjectURL(rightBlob);
            rightWrap.appendChild(img);
            rightStage.appendChild(rightWrap);
        } else {
            const rightGapClass = slot.type === 'removed' ? 'is-removed-gap' : frameExtra;
            rightWrap = emptyPagePlaceholder(gapLabelForSlot(slot, 'right'), rightGapClass);
            rightWrap.classList.toggle('drr-page-changed', isChanged);
            rightWrap.classList.toggle('drr-page-unchanged', !isChanged);
            rightWrap.dataset.compareRow = String(i);
            appendPageCaption(rightWrap, pageCaptionForRow(cached, i));
            rightStage.appendChild(rightWrap);
        }

        balanceCompareRow(leftWrap, rightWrap);
    }

    setupCompareScrollSync(leftStage, rightStage, false);
    scrollToCompareStart(leftStage, rightStage);

    if (leftNote) leftNote.textContent = cached.leftNote || '';
    if (rightNote) rightNote.textContent = cached.rightNote || '';

    if (cached.changedRows?.length && cached.alignment?.length) {
        const analysis = {
            changedRows: cached.changedRows,
            stats: cached.changeStats || {
                changed: cached.changedRows.length,
                total: cached.alignment.length,
            },
        };
        setupChangeNavigator(root, analysis, cached.alignment, leftStage, rightStage, true);
    }

    return true;
}


/**
 * PDF comparison:
 * - one OCR pass on changed pages only (no re-scan loop)
 * - per-page: added = green, removed = red, matched = word underlines
 * - dense rewrites use a light tint so PDF text stays readable
 * - IndexedDB cache + chunked render
 */
export function cancelPdfCompare(root, { silent = false } = {}) {
    if (!root) return;
    const wasRunning = Boolean(root.__drrRunning);
    root.__drrAbort = true;
    root.__drrRunning = false;
    root.__drrRunToken = (root.__drrRunToken || 0) + 1;

    try {
        root.__drrAbortController?.abort();
    } catch {}
    root.__drrAbortController = null;

    const tasks = Array.isArray(root.__drrLoadingTasks) ? root.__drrLoadingTasks : [];
    root.__drrLoadingTasks = [];
    for (const task of tasks) {
        try {
            task?.destroy?.();
        } catch {}
    }

    root.classList.remove('is-comparing');

    if (silent) {
        setStatus(root, '', 'info');
        return;
    }

    if (wasRunning) {
        const leftStage = root.querySelector('[data-review-side="left"]');
        const rightStage = root.querySelector('[data-review-side="right"]');
        if (leftStage && !leftStage.querySelector('canvas, img')) {
            showStagePlaceholder(leftStage, 'Comparison stopped');
            leftStage.querySelector('.drr-compare-spinner')?.remove();
        }
        if (rightStage && !rightStage.querySelector('canvas, img')) {
            showStagePlaceholder(rightStage, 'Comparison stopped');
            rightStage.querySelector('.drr-compare-spinner')?.remove();
        }
        setStatus(root, 'Comparison stopped.', 'info');
    }
}

export async function runPdfCompare(root, options = {}) {
    if (!root) return;

    // Prevent Livewire/re-entry from restarting OCR mid-run (endless loop).
    if (root.__drrRunning) {
        return;
    }
    const runToken = (root.__drrRunToken || 0) + 1;
    root.__drrRunToken = runToken;
    const abortController = new AbortController();
    root.__drrAbortController = abortController;
    root.__drrLoadingTasks = [];
    root.__drrRunning = true;
    root.__drrAbort = false;

    const isAborted = () => Boolean(
        root.__drrAbort
        || abortController.signal.aborted
        || root.__drrRunToken !== runToken
        || !root.isConnected
    );

    const leftUrl = options.leftUrl || root.dataset.leftUrl || '';
    const rightUrl = options.rightUrl || root.dataset.rightUrl || '';
    const leftFile = options.leftFile || null;
    const rightFile = options.rightFile || null;
    const cacheKey = options.cacheKey || root.dataset.cacheKey || '';

    const leftStage = root.querySelector('[data-review-side="left"]');
    const rightStage = root.querySelector('[data-review-side="right"]');
    const leftNote = root.querySelector('[data-review-note="left"]');
    const rightNote = root.querySelector('[data-review-note="right"]');

    if (leftStage) {
        leftStage.innerHTML = '';
        delete leftStage.dataset.scrollSync;
    }
    if (rightStage) {
        rightStage.innerHTML = '';
        delete rightStage.dataset.scrollSync;
    }
    if (leftNote) leftNote.textContent = '';
    if (rightNote) rightNote.textContent = '';

    showStagePlaceholder(leftStage, 'Preparing comparison…');
    showStagePlaceholder(rightStage, 'Preparing comparison…');
    root.__drrAllowProgressReset = true;
    root.__drrProgressPct = 0;
    ensureCompareLegend(root);
    setStatus(root, 'Starting document comparison…', 'loading', 2);
    // Reset filter so a prior "changed only" session does not stick.
    root.__drrShowChangedOnly = false;

    try {
        if (cacheKey) {
            try {
                setStatus(root, 'Checking local compare cache…', 'loading', 6);
                const memHit = peekMemoryCompareCache(cacheKey);
                if (memHit) {
                    setStatus(root, 'Restoring comparison from this session…', 'loading', 12);
                    const ok = await paintCached(root, memHit, cacheKey);
                    if (ok) {
                        setStatus(root, 'Comparison restored from local cache.', 'success', 100);
                        root.dataset.cacheRestored = cacheKey;
                        return;
                    }
                }

                setStatus(root, 'Reading saved compare cache…', 'loading', 10);
                const cached = await getCompareCache(cacheKey);
                if (cached) {
                    setStatus(root, 'Restoring comparison from local cache…', 'loading', 14);
                    const ok = await paintCached(root, cached, cacheKey);
                    if (ok) {
                        setStatus(root, 'Comparison restored from local cache.', 'success', 100);
                        root.dataset.cacheRestored = cacheKey;
                        return;
                    }
                }
            } catch (err) {
                console.warn('DRR cache restore failed; recomputing.', err);
            }
        }

        if (!leftUrl || !rightUrl) {
            if (leftStage) leftStage.innerHTML = '';
            if (rightStage) rightStage.innerHTML = '';
            setStatus(root, 'Both revisions need a masterlist PDF to compare.', 'error');
            return;
        }

        setStatus(root, 'Loading PDFs…', 'loading', 16);
        showStagePlaceholder(leftStage, 'Loading previous PDF…');
        showStagePlaceholder(rightStage, 'Loading latest PDF…');

    let leftDoc = null;
    let rightDoc = null;
        let leftLoadError = null;
        let rightLoadError = null;

    try {
            const leftTask = pdfjsLib.getDocument({ url: leftUrl });
            root.__drrLoadingTasks.push(leftTask);
            leftDoc = await leftTask.promise;
        } catch (err) {
            leftLoadError = err;
        }
        if (isAborted()) return;
        try {
            const rightTask = pdfjsLib.getDocument({ url: rightUrl });
            root.__drrLoadingTasks.push(rightTask);
            rightDoc = await rightTask.promise;
        } catch (err) {
            rightLoadError = err;
        }
        if (isAborted()) return;

        if (!leftDoc || !rightDoc) {
            if (leftStage) {
                leftStage.innerHTML = '';
                const ph = document.createElement('div');
                ph.className = 'drr-page-empty';
                ph.textContent = leftLoadError ? 'Could not load previous PDF.' : '—';
                leftStage.appendChild(ph);
            }
            if (rightStage) {
                rightStage.innerHTML = '';
                const ph = document.createElement('div');
                ph.className = 'drr-page-empty';
                ph.textContent = rightLoadError ? 'Could not load latest PDF.' : '—';
                rightStage.appendChild(ph);
            }
            setStatus(
                root,
                friendlyError(leftLoadError || rightLoadError, 'Could not load one or both PDF files for comparison.'),
                'error'
            );
            return;
        }

        const leftMeta = {
            label: 'previous',
            file: leftFile,
            storagePath: storagePathFromUrl(leftUrl),
            progressBase: 20,
            progressSpan: 28,
            signal: abortController.signal,
        };
        const rightMeta = {
            label: 'new',
            file: rightFile,
            storagePath: storagePathFromUrl(rightUrl),
            progressBase: 48,
            progressSpan: 28,
            signal: abortController.signal,
        };

        if (!leftMeta.storagePath && !leftMeta.file) {
            setStatus(root, 'Could not resolve the previous PDF path for OCR. Try refreshing the page.', 'error');
            return;
        }
        if (!rightMeta.storagePath && !rightMeta.file) {
            setStatus(root, 'Could not resolve the current PDF path for OCR. Try refreshing the page.', 'error');
            return;
        }

        setStatus(root, 'Preparing page-by-page content compare…', 'loading', 20);
        // Never treat overlapping pages as "unchanged" / skip OCR. That was why
        // only trailing "new" pages got highlights while Page 2 diffs stayed blank.
        const visualByPage = new Map();
        const skipLeft = new Set();
        const skipRight = new Set();
        const skipCount = 0;
        const maxPageNo = Math.max(leftDoc.numPages, rightDoc.numPages);
        const changedPages = Array.from({ length: maxPageNo }, (_, i) => i + 1);
        const ocrPageSet = new Set(changedPages);

        setStatus(
            root,
            `Reading words on all ${maxPageNo} page${maxPageNo === 1 ? '' : 's'} (full content compare)…`,
            'loading',
            22
        );
        showStagePlaceholder(leftStage, 'Reading previous PDF…');
        showStagePlaceholder(rightStage, 'Reading latest PDF…');

        const statusFn = (t, kind = 'loading', progress = null) => {
            if (!root.__drrRunning || root.__drrAbort) return;
            setStatus(root, t, kind, progress);
        };

        // Shared OCR progress across both sides so the bar never jumps backward.
        const ocrShared = createSharedUnitProgress(
            statusFn,
            22,
            54,
            leftDoc.numPages,
            rightDoc.numPages
        );
        leftMeta.onUnitProgress = ocrShared.left;
        rightMeta.onUnitProgress = ocrShared.right;

        // Extract both PDFs in parallel — OCR skip for rich text is the big win;
        // remaining OCR calls serialize on the server lock.
        const [leftPages, rightPages] = await Promise.all([
            ensurePageTexts(leftDoc, leftMeta, statusFn, {
                unchangedPages: skipLeft,
                ocrPages: ocrPageSet,
            }),
            ensurePageTexts(rightDoc, rightMeta, statusFn, {
                unchangedPages: skipRight,
                ocrPages: ocrPageSet,
            }),
        ]);
        if (root.__drrAbort) {
            setStatus(root, 'Comparison cancelled.', 'info');
            return;
        }

        setStatus(root, 'Aligning pages…', 'loading', 78);
        // Harmonize only when a side is still unreadable vs its partner (skip full re-OCR).
        const needsHarmonize = leftPages.some((p, i) => (
            pageNeedsOcrForCompare(p, rightPages[i]) || pageNeedsOcrForCompare(rightPages[i], p)
        ));
        if (needsHarmonize) {
            const harmShared = createSharedUnitProgress(statusFn, 78, 6, 1, 1);
            leftMeta.onUnitProgress = harmShared.left;
            rightMeta.onUnitProgress = harmShared.right;
            await harmonizeCompareTokens(
                leftPages,
                rightPages,
                leftMeta,
                rightMeta,
                statusFn,
                leftDoc,
                rightDoc,
                ocrPageSet
            );
        }
        if (root.__drrAbort) {
            setStatus(root, 'Comparison cancelled.', 'info');
            return;
        }

        const leftReadable = countPaintablePages(leftPages);
        const rightReadable = countPaintablePages(rightPages);
        if (!leftReadable && !rightReadable) {
            if (cacheKey) {
                root.dataset.compareFailed = cacheKey;
            }
            if (leftStage) {
                leftStage.innerHTML = '<div class="drr-page-empty">OCR could not read this PDF.</div>';
            }
            if (rightStage) {
                rightStage.innerHTML = '<div class="drr-page-empty">OCR could not read this PDF.</div>';
            }
            setStatus(
                root,
                'Could not read words from either PDF. Word highlights need OCR (PaddleOCR). Check the server OCR setup, then hard-refresh and compare again.',
                'error'
            );
            return;
        }
        delete root.dataset.compareFailed;

        setStatus(root, 'Rendering comparison…', 'loading', 85);
        if (leftStage) {
            leftStage.innerHTML = '';
            delete leftStage.dataset.scrollSync;
        }
        if (rightStage) {
            rightStage.innerHTML = '';
            delete rightStage.dataset.scrollSync;
        }

        const { alignment, mode: alignMode, similarity: docSimilarity } = alignPagesSmart(
            leftPages,
            rightPages,
            visualByPage
        );
        setStatus(root, 'Comparing page-by-page and highlighting differences…', 'loading', 88);
        const changeAnalysis = analyzeAlignmentChanges(alignment, leftPages, rightPages);
        const width = Math.max(leftStage?.clientWidth || rightStage?.clientWidth || 480, 280);

        const leftBlobs = [];
        const rightBlobs = [];
        let ocrUsed = false;
        const removedCount = changeAnalysis.stats.removed;
        const addedCount = changeAnalysis.stats.added;
        let renderErrors = 0;
        const highlightRows = changeAnalysis.stats.changed;
        const changedRowSet = new Set(changeAnalysis.changedRows);
        const matchCount = countAlignmentMatches(alignment);
        const total = alignment.length;
        let offset = 0;

        if (!total) {
            setStatus(root, 'No pages found to compare in either PDF.', 'error');
            return;
        }

        async function renderChunk(limit = CHUNK_SIZE) {
            const end = Math.min(offset + limit, total);
            const renderPct = Math.round(88 + ((end / Math.max(total, 1)) * 10));
            setStatus(root, `Rendering pages ${offset + 1}–${end} of ${total}…`, 'loading', renderPct);

            for (let i = offset; i < end; i++) {
                if (root.__drrAbort) return;
                const slot = alignment[i];
                const stats = changeAnalysis.rowStats[i];
                const leftMarks = stats?.leftMarks || [];
                const rightMarks = stats?.rightMarks || [];
                const isChanged = changedRowSet.has(i);

                if (slot.left?.usedOcr || slot.right?.usedOcr) ocrUsed = true;

                let leftWrap = null;
                let rightWrap = null;
                try {
                    if (slot.leftPage) {
                        leftWrap = await renderPdfPage(
                            leftDoc,
                            slot.leftPage,
                            width,
                            leftMarks,
                            frameClassForSlot(slot, 'left', stats)
                        );
                    }
                    if (slot.rightPage) {
                        rightWrap = await renderPdfPage(
                            rightDoc,
                            slot.rightPage,
                            width,
                            rightMarks,
                            frameClassForSlot(slot, 'right', stats)
                        );
                    }
                } catch (err) {
                    renderErrors++;
                    console.warn('DRR page render failed', err);
                    if (slot.leftPage && !leftWrap) {
                        leftWrap = document.createElement('div');
                        leftWrap.className = ('drr-page-wrap ' + frameClassForSlot(slot, 'left', stats)).trim();
                        leftWrap.innerHTML = '<div class="drr-page-empty">Could not render this page.</div>';
                    }
                    if (slot.rightPage && !rightWrap) {
                        rightWrap = document.createElement('div');
                        rightWrap.className = ('drr-page-wrap ' + frameClassForSlot(slot, 'right', stats)).trim();
                        rightWrap.innerHTML = '<div class="drr-page-empty">Could not render this page.</div>';
                    }
                }

                const cap = document.createElement('div');
                cap.className = 'drr-page-caption';
                if (slot.type === 'added') cap.classList.add('is-added');
                if (slot.type === 'removed') cap.classList.add('is-removed');
                if (stats?.denseRewrite) cap.classList.add('is-rewrite');
                cap.textContent = captionForSlot(slot) + (stats?.denseRewrite ? ' · heavily rewritten' : '');

                const sumLeft = document.createElement('div');
                sumLeft.className = 'drr-page-summary';
                sumLeft.textContent = summaryForSlot(slot, stats, 'left');
                const sumRight = document.createElement('div');
                sumRight.className = 'drr-page-summary';
                sumRight.textContent = summaryForSlot(slot, stats, 'right');

                let leftRowWrap = null;
                let rightRowWrap = null;

                if (leftStage) {
                    if (leftWrap && slot.leftPage) {
                        leftWrap.classList.toggle('drr-page-changed', isChanged);
                        leftWrap.classList.toggle('drr-page-unchanged', !isChanged);
                        leftWrap.prepend(cap.cloneNode(true));
                        if (sumLeft.textContent) leftWrap.appendChild(sumLeft);
                        leftWrap.dataset.compareRow = String(i);
                        leftWrap.dataset.pageKind = slot.type;
                        leftStage.appendChild(leftWrap);
                        leftRowWrap = leftWrap;
                        const canvas = leftWrap.querySelector('canvas');
                        leftBlobs.push(canvas ? await canvasToBlob(canvas) : null);
                    } else {
                        const ph = emptyPagePlaceholder(
                            gapLabelForSlot(slot, 'left'),
                            frameClassForSlot(slot, 'left', stats)
                        );
                        ph.prepend(cap.cloneNode(true));
                        ph.dataset.compareRow = String(i);
                        ph.dataset.pageKind = slot.type;
                        leftStage.appendChild(ph);
                        leftRowWrap = ph;
                        leftBlobs.push(null);
                    }
                }

                if (rightStage) {
                    if (rightWrap && slot.rightPage) {
                        rightWrap.classList.toggle('drr-page-changed', isChanged);
                        rightWrap.classList.toggle('drr-page-unchanged', !isChanged);
                        rightWrap.prepend(cap);
                        if (sumRight.textContent) rightWrap.appendChild(sumRight);
                        rightWrap.dataset.compareRow = String(i);
                        rightWrap.dataset.pageKind = slot.type;
                        rightStage.appendChild(rightWrap);
                        rightRowWrap = rightWrap;
                        const canvas = rightWrap.querySelector('canvas');
                        rightBlobs.push(canvas ? await canvasToBlob(canvas) : null);
                    } else {
                        const ph = emptyPagePlaceholder(
                            gapLabelForSlot(slot, 'right'),
                            frameClassForSlot(slot, 'right', stats)
                        );
                        ph.prepend(cap.cloneNode(true));
                        ph.dataset.compareRow = String(i);
                        ph.dataset.pageKind = slot.type;
                        rightStage.appendChild(ph);
                        rightRowWrap = ph;
                        rightBlobs.push(null);
                    }
                }

                balanceCompareRow(leftRowWrap, rightRowWrap);
            }

            setupCompareScrollSync(leftStage, rightStage, root.__drrSyncScroll === true);
            if (offset === 0) scrollToCompareStart(leftStage, rightStage);
            offset = end;
                setupChangeNavigator(root, changeAnalysis, alignment, leftStage, rightStage, offset >= total);
                root.__drrNavReady = true;
            }

        while (offset < total) {
            if (root.__drrAbort) return;
            await renderChunk(CHUNK_SIZE);
        }

            const ocrWarnings = [
                ...(leftPages.__ocrWarnings || []),
                ...(rightPages.__ocrWarnings || []),
            ];

            const leftMsg = [
                `${changeAnalysis.stats.changed} page${changeAnalysis.stats.changed === 1 ? '' : 's'} with changes`,
            skipCount ? `${skipCount} identical (skipped)` : '',
                removedCount ? `${removedCount} previous-only` : '',
            ocrUsed ? 'OCR used' : '',
            ].filter(Boolean).join(' · ');
            const rightMsg = [
                `${changeAnalysis.stats.changed} page${changeAnalysis.stats.changed === 1 ? '' : 's'} with changes`,
            skipCount ? `${skipCount} identical (skipped)` : '',
                addedCount ? `${addedCount} current-only` : '',
            ocrUsed ? 'OCR used' : '',
            ].filter(Boolean).join(' · ');
            if (leftNote) leftNote.textContent = leftMsg;
            if (rightNote) rightNote.textContent = rightMsg;

                scrollToCompareStart(leftStage, rightStage);
        root.dataset.cacheRestored = cacheKey;

        if (highlightRows === 0) {
            const bothReadable = leftReadable > 0 && rightReadable > 0;
            const warnSuffix = ocrWarnings.length ? ` (${ocrWarnings[0]})` : '';
            setStatus(
                root,
                bothReadable
                    ? `Comparison complete — no text differences found.${warnSuffix}`
                    : 'Comparison finished but no readable text could be extracted to diff. Try refreshing if text should differ.',
                bothReadable && !ocrWarnings.length ? 'success' : 'info',
                100
            );
            return;
        }

        if (cacheKey && matchCount > 0) {
            try {
                await putCompareCache({
                        key: cacheKey,
                        leftUrl: String(leftUrl || '').startsWith('blob:') ? '' : leftUrl,
                        rightUrl: String(rightUrl || '').startsWith('blob:') ? '' : rightUrl,
                        leftPages: leftBlobs,
                        rightPages: rightBlobs,
                        leftNote: leftMsg,
                        rightNote: rightMsg,
                        alignment: alignment.map((s) => ({
                            type: s.type,
                            leftPage: s.leftPage,
                            rightPage: s.rightPage,
                            pairedBy: s.pairedBy || 'content',
                        })),
                        alignMode,
                        docSimilarity,
                        pageOffset: offset,
                        totalPages: total,
                        version: CACHE_VERSION,
                    hasHighlights: (changeAnalysis.stats.wordMarks || 0) > 0,
                    wordMarks: changeAnalysis.stats.wordMarks || 0,
                        changedRows: changeAnalysis.changedRows,
                        changeStats: changeAnalysis.stats,
                    });
                } catch (err) {
                    console.warn('DRR cache save error', err);
                }
            }

            const warnBits = [];
            if (ocrWarnings.length) warnBits.push(ocrWarnings[0]);
            if (renderErrors) warnBits.push(`${renderErrors} page(s) failed to render.`);

                setStatus(
                    root,
            warnBits.length
                ? `Comparison complete with warnings: ${warnBits.join(' ')}`
                : `Comparison complete · ${changeAnalysis.stats.changed} page${changeAnalysis.stats.changed === 1 ? '' : 's'} differ`
                    + (skipCount ? ` · ${skipCount} identical skipped` : '')
                    + (addedCount ? ` · ${addedCount} new` : '')
                    + (removedCount ? ` · ${removedCount} removed` : '')
                    + '.',
            warnBits.length ? 'info' : 'success',
            100
        );
    } catch (err) {
        if (isAborted() || err?.name === 'AbortError') {
            return;
        }
        console.error('DRR compare failed', err);
        if (leftStage && !leftStage.querySelector('canvas, img')) {
            showStagePlaceholder(leftStage, 'Comparison failed');
            leftStage.querySelector('.drr-compare-spinner')?.remove();
        }
        if (rightStage && !rightStage.querySelector('canvas, img')) {
            showStagePlaceholder(rightStage, 'Comparison failed');
            rightStage.querySelector('.drr-compare-spinner')?.remove();
        }
        setStatus(root, friendlyError(err, 'Document comparison failed. Please try again.'), 'error');
    } finally {
        if (root.__drrRunToken === runToken) {
            root.__drrRunning = false;
            if (root.__drrAbortController === abortController) {
                root.__drrAbortController = null;
            }
            root.__drrLoadingTasks = [];
        }
    }
}

export async function buildCompareCacheKey(leftId, rightId) {
    // Include CACHE_VERSION so algorithm changes never restore old paint blobs.
    return `drr-v${CACHE_VERSION}:` + await hashString(String(leftId) + '||' + String(rightId));
}


/**
 * Browser/console accuracy self-check for Document Review PDF compare.
 * Uses the live pdf-compare-engine.js functions.
 */
export function runPdfCompareAccuracyFixtures() {
    const results = [];
    const check = (name, fn) => {
        try {
            fn();
            results.push({ name, ok: true });
        } catch (err) {
            results.push({ name, ok: false, error: err?.message || String(err) });
        }
    };

    check("negation-not-dropped", () => {
        const mk = (words) => words.map((w, i) => ({
            t: w, norm: normalizeWord(w), ocr: false, box: { x: 0.1 + i * 0.08, y: 0.2, w: 0.06, h: 0.014 },
        }));
        const res = diffPageTokens(mk(["The", "board", "shall", "approve"]), mk(["The", "board", "shall", "not", "approve"]));
        if (res.ins < 1 || !res.rightMarks.some((m) => m.norm === "not")) {
            throw new Error("expected \"not\" insertion to be highlighted");
        }
    });

    check("numeric-precision-preserved", () => {
        if (normalizeWord("2.5") === normalizeWord("25")) throw new Error("2.5 collapsed into 25");
        if (normalizeWord("007") === normalizeWord("7")) throw new Error("007 collapsed into 7");
        if (normalizeWord("$50") === normalizeWord("50")) throw new Error("$50 collapsed into 50");
        if (normalizeWord("10%") === normalizeWord("10")) throw new Error("10% collapsed into 10");
    });

    check("exact-equality-default", () => {
        if (tokensEqual({ norm: "than", ocr: false }, { norm: "then", ocr: false })) {
            throw new Error("than/then must not be equal");
        }
        if (tokensEqual({ norm: "approve", ocr: false }, { norm: "approved", ocr: false })) {
            throw new Error("approve/approved must not be equal");
        }
    });

    check("position-when-strong", () => {
        const mk = (page, words) => ({
            page,
            tokens: words.map((norm, i) => ({
                norm, t: norm, box: { x: 0.1, y: 0.2 + i * 0.03, w: 0.08, h: 0.014 },
            })),
        });
        const left = [mk(1, ["introduction", "purpose", "scope", "policy"]), mk(2, ["evaluation", "criteria", "rubric", "scoring"])];
        const right = [mk(1, ["introduction", "purpose", "scope", "policy"]), mk(2, ["evaluation", "criteria", "rubric", "scoring"])];
        const { alignment, mode } = alignPagesSmart(left, right);
        if (mode !== "position" || alignment.filter((s) => s.type === "match").length !== 2) {
            throw new Error("expected 2 position-aligned matches");
        }
    });

    check("masterlist-row-insert", () => {
        const mkTable = (rows) => ({
            cells: rows.flatMap((row, r) => row.map((text, c) => ({ r, c, text, raw: text }))),
        });
        const left = mkTable([["DOC-001", "Alpha", "2024-01-01"], ["DOC-002", "Beta", "2024-02-01"]]);
        const right = mkTable([["DOC-000", "New", "2024-01-15"], ["DOC-001", "Alpha", "2024-01-01"], ["DOC-002", "Beta", "2024-02-01"]]);
        const aligned = alignTableRowsByContent(left, right);
        if (aligned.pairs.length !== 2 || aligned.rightOnly.length !== 1 || aligned.rightOnly[0] !== 0) {
            throw new Error("expected 2 paired rows and 1 inserted row at index 0");
        }
    });

    return { ok: results.every((r) => r.ok), results };
}
