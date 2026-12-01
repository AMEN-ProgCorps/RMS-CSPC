/**
 * DCS ASSET: Pure PDF diff engine (zero DOM / pdfjs-dist dependency)
 * FILE: resources/js/dcs/pdf-compare-engine.js
 *
 * Principles:
 *   1. Never hide a real edit — no stopword/noise dropping, no 0.992 page skip,
 *      no 28-word paragraph skip, no bag-of-words cancellation.
 *   2. Exact matching by default; OCR-only glyph confusion matching (0/o, 1/l, rn/m)
 *      never generic edit distance.
 *   3. Single ordered diff pipeline: reading-order tokens -> paragraph alignment ->
 *      Myers word diff -> adjacent same-kind run highlight boxes.
 *   4. Document-agnostic boilerplate detection via cross-page repetition.
 */

/** Bump whenever highlight algorithm changes so stale IndexedDB caches are discarded. */
export const CACHE_VERSION = 65;

/** Max tokens extracted per page; UI warns when a page hits this cap. */
export const TOKEN_CAP = 4000;

/** Max normalized height for a single painted glyph band. */
export const GLYPH_BAND_H = 0.016;

/** Exact token-sequence equality required to declare a page unchanged. */
export const PAGE_SIMILARITY_SKIP = 1.0;

/** Fallback line-cluster Y tolerance when median token height is unavailable. */
export const LINE_Y_TOL = 0.010;

/** Page alignment thresholds (used only for pairing pages, never for skipping diffs). */
export const PAGE_CONTENT_MATCH = 0.34;
export const PAGE_ALIGN_MATCH = 0.40;
export const PAGE_ALIGN_WEAK_RATIO = 0.12;
export const PAGE_FORCE_UNMATCH = 0.22;
export const DOC_SIMILARITY_INDEX_FALLBACK = 0.18;

/** Label heavily rewritten pages (still paints exact word highlights). */
export const DENSE_REWRITE_RATIO = 0.55;

/** Minimum similarity to pair two paragraphs as an updated version of each other. */
export const PARA_PAIR_MIN_SIM = 0.35;

/**
 * Lossless word normalization for diff comparison.
 * - Preserves digits, decimal points, leading zeros, currency symbols ($/₱/€/£), and %.
 * - Does NOT convert numbers through Number() (007 !== 7, 2.5 !== 25).
 * - Does NOT fold Roman numerals (I !== 1).
 * - Strips only surrounding sentence punctuation and joins intra-word hyphens.
 */
export function normalizeWord(w) {
    let s = String(w ?? '').trim().toLowerCase();
    if (!s) return '';

    // Normalize typographic quotes/dashes.
    s = s.replace(/[’‘`]/g, "'").replace(/[–—]/g, '-');

    // Join hyphenated letter breaks (e.g. "pertain-ing" -> "pertaining").
    s = s.replace(/(\p{L})-(\p{L})/gu, '$1$2');

    // If token contains any digit, preserve digits, leading zeros, decimal points,
    // currency prefixes, % suffixes, and internal code separators (- / . : ,).
    if (/\d/.test(s)) {
        // Strip surrounding brackets/quotes/sentence punctuation while keeping leading
        // currency/sign ($ ₱ € £ + -) and trailing %.
        s = s.replace(/^[^\p{L}\p{N}$₱€£+-]+/gu, '');
        s = s.replace(/[^\p{L}\p{N}%]+$/gu, '');
        // Remove internal spaces if any slipped in.
        s = s.replace(/\s+/g, '');
        return s;
    }

    // Pure non-numeric word: remove apostrophes and non-letter punctuation.
    s = s.replace(/'/g, '').replace(/[^\p{L}]+/gu, '');
    return s;
}

/**
 * True if token is numeric, currency, percentage, date, or alphanumeric code/ID.
 * These must ALWAYS match exactly (even under OCR).
 */
export function isExactMatchToken(norm) {
    const s = String(norm || '');
    if (!s) return false;
    if (/\d/.test(s)) return true;
    return false;
}

/**
 * OCR glyph-confusion skeleton for alphabetic words only.
 * Maps only well-known OCR confusions: rn->m, 0->o, 1->l, 5->s, 8->b.
 */
function ocrGlyphSkeleton(word) {
    return String(word || '')
        .replace(/rn/g, 'm')
        .replace(/[0158]/g, (ch) => ({ 0: 'o', 1: 'l', 5: 's', 8: 'b' }[ch]));
}

/**
 * Token equality for diffing.
 * - Default: exact `norm` equality.
 * - OCR tolerance: ONLY when at least one token came from OCR (`a.ocr || b.ocr`),
 *   both tokens contain letters, neither is a pure number/amount/code, and they
 *   differ only by known OCR glyph confusions (0/o, 1/l, rn/m, 5/s, 8/b).
 * - Never uses generic edit distance, prefix matching, or plural folding.
 */
export function tokensEqual(a, b) {
    if (!a || !b) return false;
    const x = a.norm;
    const y = b.norm;
    if (!x || !y) return false;
    if (x === y) return true;

    // Digital PDF text must match exactly.
    if (!a.ocr && !b.ocr) return false;

    // Numbers, currency, percentages, dates, and codes stay exact.
    if (isExactMatchToken(x) && isExactMatchToken(y)) return false;
    // Allow OCR letter+digit confusion only when the word is predominantly letters
    // (e.g. "m0dern" vs "modern", "l0cal" vs "local"), not codes like "DOC-001".
    const letterCount = (s) => (s.match(/\p{L}/gu) || []).length;
    const digitCount = (s) => (s.match(/\d/g) || []).length;
    if (letterCount(x) < 2 || letterCount(y) < 2) return false;
    if (digitCount(x) > 1 || digitCount(y) > 1) return false;
    if (/[$₱€£%.,/-]/.test(x) || /[$₱€£%.,/-]/.test(y)) return false;

    return ocrGlyphSkeleton(x) === ocrGlyphSkeleton(y);
}

/**
 * Exact ordered token-sequence equality (replaces 0.992 bag-of-words page skip).
 */
export function tokensSequenceEqual(leftTokens, rightTokens, eq = tokensEqual) {
    const a = (leftTokens || []).filter((t) => t?.norm);
    const b = (rightTokens || []).filter((t) => t?.norm);
    if (a.length !== b.length) return false;
    for (let i = 0; i < a.length; i++) {
        if (!eq(a[i], b[i])) return false;
    }
    return true;
}

/**
 * Estimate a word's visual width when OCR gives one box for a whole phrase.
 */
export function visualTextWidth(text) {
    let width = 0;
    for (const char of String(text || '')) {
        if (/[ilI1|!.,:;'`]/.test(char)) width += 0.48;
        else if (/[mwMW@%&]/.test(char)) width += 1.35;
        else if (/[A-Z0-9]/.test(char)) width += 1.08;
        else width += 0.95;
    }
    return Math.max(width, 0.5);
}

/**
 * Collapse tall OCR/phrase boxes onto the printed glyph band.
 */
export function clampBoxToGlyphBand(box, maxNormH = GLYPH_BAND_H) {
    if (!box || !Number.isFinite(box.x) || !Number.isFinite(box.h)) return box || null;
    const maxH = Math.max(0.008, maxNormH);
    if (box.h <= maxH * 1.35) {
        return {
            x: box.x,
            y: box.y,
            w: Math.max(box.w, 0.002),
            h: Math.max(box.h, 0.006),
        };
    }
    const h = maxH;
    const y = box.y + (box.h - h) * 0.62;
    return {
        x: box.x,
        y: Math.max(0, Math.min(y, 0.995)),
        w: Math.max(box.w, 0.002),
        h,
    };
}

/**
 * Return proportional word boxes while reserving a small amount for spaces.
 */
export function splitPhraseBox(box, parts) {
    if (!box || !parts?.length) return [];
    const band = clampBoxToGlyphBand(box);
    const weights = parts.map(visualTextWidth);
    const gap = 0.38;
    const total = weights.reduce((sum, weight) => sum + weight, 0)
        + gap * Math.max(parts.length - 1, 0);
    if (!Number.isFinite(total) || total <= 0) return [];

    const unit = band.w / total;
    let cursor = band.x;
    return parts.map((part, index) => {
        const fullWidth = Math.max(unit * weights[index], 0.002);
        const inset = Math.min(fullWidth * 0.02, 0.0015);
        const wordBox = clampBoxToGlyphBand({
            x: cursor + inset,
            y: band.y,
            w: Math.max(fullWidth - inset * 2, 0.002),
            h: band.h,
        });
        cursor += fullWidth + (index < parts.length - 1 ? unit * gap : 0);
        return wordBox;
    });
}

/**
 * Convert a PDF.js text item into a normalized 0–1 top-left box.
 * Uses viewport.convertToViewportRectangle when available so page rotation
 * (90/180/270) and non-zero MediaBox/CropBox origins are handled accurately.
 *
 * Accepts either `(item, viewport)` or legacy `(item, pageWidth, pageHeight)`.
 */
export function boxFromPdfItem(item, viewportOrWidth, legacyHeight = 0) {
    if (!item?.transform) return null;

    const a = Number(item.transform[0]) || 0;
    const b = Number(item.transform[1]) || 0;
    const c = Number(item.transform[2]) || 0;
    const d = Number(item.transform[3]) || 0;
    const e = Number(item.transform[4]) || 0;
    const f = Number(item.transform[5]) || 0;

    const fontHeight = Math.abs(Number(item.height) || Math.hypot(b, d) || 10);
    const itemWidth = Math.abs(Number(item.width) || 0);
    if (itemWidth < 0.4 && fontHeight < 0.4) return null;

    const hasViewport = viewportOrWidth && typeof viewportOrWidth === 'object'
        && Number(viewportOrWidth.width) > 0 && Number(viewportOrWidth.height) > 0;

    if (hasViewport) {
        const vp = viewportOrWidth;
        const vw = Number(vp.width);
        const vh = Number(vp.height);

        // Build user-space rectangle [x1, y1, x2, y2].
        // Handle both horizontal and rotated text runs.
        const horiz = Math.abs(a) >= Math.abs(b);
        const rect = horiz
            ? [e, f - fontHeight * 0.2, e + itemWidth, f + fontHeight * 0.85]
            : [e - fontHeight * 0.85, f, e + fontHeight * 0.2, f + itemWidth];

        let vx1;
        let vy1;
        let vx2;
        let vy2;
        if (typeof vp.convertToViewportRectangle === 'function') {
            [vx1, vy1, vx2, vy2] = vp.convertToViewportRectangle(rect);
        } else if (Array.isArray(vp.transform) && vp.transform.length >= 6) {
            const m = vp.transform;
            const tx = (px, py) => m[0] * px + m[2] * py + m[4];
            const ty = (px, py) => m[1] * px + m[3] * py + m[5];
            const xs = [tx(rect[0], rect[1]), tx(rect[2], rect[1]), tx(rect[0], rect[3]), tx(rect[2], rect[3])];
            const ys = [ty(rect[0], rect[1]), ty(rect[2], rect[1]), ty(rect[0], rect[3]), ty(rect[2], rect[3])];
            vx1 = Math.min(...xs);
            vx2 = Math.max(...xs);
            vy1 = Math.min(...ys);
            vy2 = Math.max(...ys);
        } else {
            vx1 = rect[0];
            vx2 = rect[2];
            vy1 = vh - rect[3];
            vy2 = vh - rect[1];
        }

        const x = Math.min(vx1, vx2) / vw;
        const y = Math.min(vy1, vy2) / vh;
        const w = Math.abs(vx2 - vx1) / vw;
        const h = Math.abs(vy2 - vy1) / vh;
        if (![x, y, w, h].every(Number.isFinite)) return null;
        return {
            x: Math.max(0, Math.min(x, 0.999)),
            y: Math.max(0, Math.min(y, 0.999)),
            w: Math.max(0.001, Math.min(w, 1 - Math.max(0, x))),
            h: Math.max(0.001, Math.min(h, 1 - Math.max(0, y))),
        };
    }

    // Legacy fallback when only (pageWidth, pageHeight) are provided.
    const pageWidth = Number(viewportOrWidth) || 0;
    const pageHeight = Number(legacyHeight) || 0;
    if (!(pageWidth > 0) || !(pageHeight > 0)) return null;
    const x = e / pageWidth;
    const y = (pageHeight - f - fontHeight * 0.85) / pageHeight;
    const w = itemWidth / pageWidth;
    const h = fontHeight / pageHeight;
    if (![x, y, w, h].every(Number.isFinite)) return null;
    return {
        x: Math.max(0, Math.min(x, 0.999)),
        y: Math.max(0, Math.min(y, 0.999)),
        w: Math.max(0.001, Math.min(w, 1 - Math.max(0, x))),
        h: Math.max(0.001, Math.min(h, 1 - Math.max(0, y))),
    };
}

export function tokenSortY(token) {
    if (token?.box && Number.isFinite(token.box.y)) return token.box.y;
    if (token?.item?.transform) return -Number(token.item.transform[5]) || 0;
    return 0;
}

export function tokenSortX(token) {
    if (token?.box && Number.isFinite(token.box.x)) return token.box.x;
    if (token?.item?.transform) return Number(token.item.transform[4]) || 0;
    return 0;
}

/**
 * Compute an adaptive vertical tolerance for line clustering from median token height.
 */
export function adaptiveLineYTol(tokens, fallback = LINE_Y_TOL) {
    const heights = [];
    for (const t of tokens || []) {
        const h = Number(t?.box?.h);
        if (Number.isFinite(h) && h > 0.002 && h < 0.08) {
            heights.push(h);
        }
    }
    if (!heights.length) return fallback;
    heights.sort((a, b) => a - b);
    const medianH = heights[Math.floor(heights.length / 2)];
    return Math.max(0.005, Math.min(medianH * 0.65, 0.012));
}

/**
 * Cluster tokens into reading-order visual lines.
 * Uses a strict weak ordering (pure Y sort -> cluster -> pure X sort within each line).
 */
export function clusterTokensIntoLines(tokens, yTol = null) {
    const list = (tokens || []).filter((t) => t && t.norm);
    if (!list.length) return [];

    const tol = Number.isFinite(yTol) && yTol > 0 ? yTol : adaptiveLineYTol(list);

    // Strict weak ordering by Y only — never mix a tolerance into Array.prototype.sort.
    const byY = list.slice().sort((a, b) => {
        const dy = tokenSortY(a) - tokenSortY(b);
        return dy !== 0 ? dy : tokenSortX(a) - tokenSortX(b);
    });

    const lines = [];
    for (const t of byY) {
        const y = tokenSortY(t);
        const last = lines[lines.length - 1];
        if (last && Math.abs(last.y - y) <= tol) {
            last.tokens.push(t);
            last.y = (last.y * (last.tokens.length - 1) + y) / last.tokens.length;
        } else {
            lines.push({ y, tokens: [t], text: '', raw: '' });
        }
    }

    for (let li = 0; li < lines.length; li++) {
        const line = lines[li];
        line.tokens.sort((a, b) => tokenSortX(a) - tokenSortX(b));
        line.lineIndex = li;
        line.text = line.tokens.map((t) => t.norm).join(' ');
        line.raw = line.tokens.map((t) => String(t.t || t.norm || '').trim()).filter(Boolean).join(' ');
        line.minX = tokenSortX(line.tokens[0]);
        const lastTok = line.tokens[line.tokens.length - 1];
        line.maxX = tokenSortX(lastTok) + (Number(lastTok?.box?.w) || 0);
    }

    return lines;
}

function lineIsAllCaps(line) {
    const letters = String(line?.raw || '').replace(/[^a-zA-Z]/g, '');
    return letters.length >= 6 && letters === letters.toUpperCase();
}

/**
 * Cluster tokens into document-agnostic reading-order paragraph blocks.
 * Uses vertical spacing, heading/ALL-CAPS transitions, and generic list/section starts.
 */
export function clusterTokensIntoBlocks(tokens) {
    const lines = clusterTokensIntoLines(tokens);
    if (!lines.length) return [];

    // Estimate typical inter-line spacing from median positive Y gap.
    const gaps = [];
    for (let i = 1; i < lines.length; i++) {
        const g = lines[i].y - lines[i - 1].y;
        if (g > 0.004 && g < 0.06) gaps.push(g);
    }
    gaps.sort((a, b) => a - b);
    const typicalGap = gaps.length ? gaps[Math.floor(gaps.length / 2)] : 0.018;
    const paraBreakGap = Math.max(typicalGap * 1.65, 0.026);

    const blocks = [];
    let currentLines = [];
    let currentWasCaps = null;

    const finalize = () => {
        if (!currentLines.length) return;
        const blockTokens = currentLines.flatMap((l) => l.tokens);
        const y = currentLines[0].y;
        currentLines = [];
        currentWasCaps = null;
        if (!blockTokens.length) return;
        const text = blockTokens.map((t) => t.norm).join(' ');
        blocks.push({
            tokens: blockTokens,
            text,
            blockKey: text,
            y,
        });
    };

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const caps = lineIsAllCaps(line);
        const prev = currentLines[currentLines.length - 1];
        const gap = prev ? Math.abs(line.y - prev.y) : 0;

        if (currentLines.length) {
            const numberedStart = /^(\d+(\.\d+)*[.)]|[a-z][.)]|\([a-z0-9]+\)|[•▪●◦–—-])\s/i.test(line.raw);
            const headingTransition = (currentWasCaps === true && !caps && /[a-z]/.test(line.raw))
                || (currentWasCaps === false && caps && line.tokens.length <= 12);
            if (gap > paraBreakGap || headingTransition || numberedStart) {
                finalize();
            }
        }

        currentLines.push(line);
        if (currentWasCaps === null) currentWasCaps = caps;
        else currentWasCaps = currentWasCaps && caps;
    }
    finalize();
    return blocks;
}

/**
 * Repetition-based header/footer boilerplate detector (document-agnostic).
 * Lines appearing at the same top (y <= 0.14) or bottom (y >= 0.86) band on at
 * least 60% of pages (min 2 pages, for 3+ page docs) are tagged `isBoilerplate = true`.
 *
 * Used only to keep page-alignment similarity focused on body content — never to
 * suppress real diffs if a header or footer changed between revisions.
 */
export function tagRepeatingBoilerplate(pages) {
    const list = (pages || []).filter((p) => p && Array.isArray(p.tokens));
    for (const page of list) {
        for (const t of page.tokens) {
            if (t) t.isBoilerplate = false;
        }
    }
    if (list.length < 3) return;

    const minPages = Math.max(2, Math.ceil(list.length * 0.6));
    const sigPages = new Map();
    const pageLines = [];

    for (let pi = 0; pi < list.length; pi++) {
        const lines = clusterTokensIntoLines(list[pi].tokens);
        pageLines.push(lines);
        const seenOnPage = new Set();
        for (const line of lines) {
            if (line.y > 0.14 && line.y < 0.86) continue;
            const band = line.y <= 0.14 ? 'top' : 'bot';
            const yBucket = Math.round(line.y * 40);
            const tmpl = line.text.replace(/\d+/g, '#').trim();
            if (!tmpl) continue;
            const key = `${band}:${yBucket}:${tmpl}`;
            if (seenOnPage.has(key)) continue;
            seenOnPage.add(key);
            sigPages.set(key, (sigPages.get(key) || 0) + 1);
        }
    }

    const repeating = new Set();
    for (const [key, count] of sigPages.entries()) {
        if (count >= minPages) repeating.add(key);
    }
    if (!repeating.size) return;

    for (let pi = 0; pi < list.length; pi++) {
        for (const line of pageLines[pi]) {
            if (line.y > 0.14 && line.y < 0.86) continue;
            const band = line.y <= 0.14 ? 'top' : 'bot';
            const yBucket = Math.round(line.y * 40);
            const tmpl = line.text.replace(/\d+/g, '#').trim();
            const key = `${band}:${yBucket}:${tmpl}`;
            if (repeating.has(key)) {
                for (const t of line.tokens) {
                    t.isBoilerplate = true;
                }
            }
        }
    }
}

/**
 * Myers O(ND) shortest-edit-script diff.
 * Fast and memory-efficient even for large token lists; strictly preserves order.
 * Returns array of `{ k: 'eq' | 'del' | 'ins', left?, right?, li?, ri? }`.
 */
export function myersDiff(a, b, eqFn = (x, y) => x === y) {
    const N = a.length;
    const M = b.length;
    if (N === 0 && M === 0) return [];

    // Fast common prefix / suffix trim.
    let prefix = 0;
    while (prefix < N && prefix < M && eqFn(a[prefix], b[prefix])) {
        prefix++;
    }
    let suffix = 0;
    while (
        suffix < (N - prefix)
        && suffix < (M - prefix)
        && eqFn(a[N - 1 - suffix], b[M - 1 - suffix])
    ) {
        suffix++;
    }

    const ops = [];
    for (let i = 0; i < prefix; i++) {
        ops.push({ k: 'eq', left: a[i], right: b[i], li: i, ri: i });
    }

    const aMidLen = N - prefix - suffix;
    const bMidLen = M - prefix - suffix;

    if (aMidLen === 0) {
        for (let j = 0; j < bMidLen; j++) {
            const ri = prefix + j;
            ops.push({ k: 'ins', right: b[ri], ri });
        }
    } else if (bMidLen === 0) {
        for (let i = 0; i < aMidLen; i++) {
            const li = prefix + i;
            ops.push({ k: 'del', left: a[li], li });
        }
    } else {
        const maxD = aMidLen + bMidLen;
        const offset = maxD;
        let v = new Int32Array(2 * maxD + 1);
        const trace = [];
        let foundD = -1;

        for (let d = 0; d <= maxD; d++) {
            trace.push(v.slice());
            for (let k = -d; k <= d; k += 2) {
                let x;
                if (k === -d || (k !== d && v[k - 1 + offset] < v[k + 1 + offset])) {
                    x = v[k + 1 + offset];
                } else {
                    x = v[k - 1 + offset] + 1;
                }
                let y = x - k;
                while (x < aMidLen && y < bMidLen && eqFn(a[prefix + x], b[prefix + y])) {
                    x++;
                    y++;
                }
                v[k + offset] = x;
                if (x >= aMidLen && y >= bMidLen) {
                    foundD = d;
                    break;
                }
            }
            if (foundD >= 0) break;
        }

        // Backtrack to reconstruct edit script.
        const midOps = [];
        let x = aMidLen;
        let y = bMidLen;
        for (let d = foundD; d > 0; d--) {
            const prevV = trace[d];
            const k = x - y;
            let prevK;
            if (k === -d || (k !== d && prevV[k - 1 + offset] < prevV[k + 1 + offset])) {
                prevK = k + 1;
            } else {
                prevK = k - 1;
            }
            const prevX = prevV[prevK + offset];
            const prevY = prevX - prevK;

            while (x > prevX && y > prevY) {
                x--;
                y--;
                midOps.push({ k: 'eq', left: a[prefix + x], right: b[prefix + y], li: prefix + x, ri: prefix + y });
            }
            if (x === prevX) {
                y--;
                midOps.push({ k: 'ins', right: b[prefix + y], ri: prefix + y });
            } else {
                x--;
                midOps.push({ k: 'del', left: a[prefix + x], li: prefix + x });
            }
        }
        while (x > 0 && y > 0) {
            x--;
            y--;
            midOps.push({ k: 'eq', left: a[prefix + x], right: b[prefix + y], li: prefix + x, ri: prefix + y });
        }
        for (let i = midOps.length - 1; i >= 0; i--) {
            ops.push(midOps[i]);
        }
    }

    for (let i = 0; i < suffix; i++) {
        const li = N - suffix + i;
        const ri = M - suffix + i;
        ops.push({ k: 'eq', left: a[li], right: b[ri], li, ri });
    }

    return ops;
}

/**
 * Single ordered word diff:
 * Runs Myers diff and merges adjacent del+ins runs into paired `chg` (substitution)
 * marks while preserving unmatched `del` and `ins`. Never drops any token.
 */
export function diffWords(left, right, eq = tokensEqual) {
    const ops = myersDiff(left || [], right || [], eq);
    const L = [];
    const R = [];

    let i = 0;
    while (i < ops.length) {
        if (ops[i].k === 'eq') {
            i++;
            continue;
        }
        // Collect a contiguous non-eq hunk of dels and ins.
        const dels = [];
        const ins = [];
        while (i < ops.length && ops[i].k !== 'eq') {
            if (ops[i].k === 'del') dels.push(ops[i].left);
            else ins.push(ops[i].right);
            i++;
        }
        const paired = Math.min(dels.length, ins.length);
        for (let p = 0; p < paired; p++) {
            L.push({ tok: dels[p], k: 'chg' });
            R.push({ tok: ins[p], k: 'chg' });
        }
        for (let p = paired; p < dels.length; p++) {
            L.push({ tok: dels[p], k: 'del' });
        }
        for (let p = paired; p < ins.length; p++) {
            R.push({ tok: ins[p], k: 'ins' });
        }
    }

    return { L, R };
}

/**
 * Similarity between two paragraph blocks (used ONLY for pairing paragraphs,
 * never for skipping diffs).
 */
function blockPairSimilarity(a, b) {
    const at = a?.tokens || [];
    const bt = b?.tokens || [];
    if (!at.length || !bt.length) return 0;

    const counts = new Map();
    for (const t of bt) {
        counts.set(t.norm, (counts.get(t.norm) || 0) + 1);
    }
    let overlap = 0;
    for (const t of at) {
        const c = counts.get(t.norm) || 0;
        if (c > 0) {
            overlap++;
            counts.set(t.norm, c - 1);
        }
    }
    return (2 * overlap) / (at.length + bt.length);
}

/**
 * Create a single-token paint mark.
 */
export function markFromToken(k, token) {
    if (!token) return null;
    const meta = {
        norm: token.norm || null,
        ord: Number.isFinite(token.__ord) ? token.__ord : -1,
        lineIdx: Number.isFinite(token.__lineIdx) ? token.__lineIdx : -1,
    };
    if (token.box && Number.isFinite(token.box.x)) {
        const box = clampBoxToGlyphBand(token.box);
        return { k, box, lineHeight: Math.min(box?.h || GLYPH_BAND_H, GLYPH_BAND_H), ...meta };
    }
    if (token.item) {
        return { k, item: token.item, ...meta };
    }
    return null;
}

/**
 * Merge ONLY consecutive changed tokens of the same kind (`del`/`ins`/`chg`) on
 * the same visual line with NO unchanged tokens in between.
 * Unchanged words between two changed words are NEVER covered.
 */
export function buildMarksFromDiffEntries(entries) {
    if (!entries?.length) return [];

    // Sort by original reading order so consecutive runs are adjacent.
    const sorted = entries
        .filter((e) => e?.tok)
        .slice()
        .sort((a, b) => (a.tok.__ord ?? 0) - (b.tok.__ord ?? 0));

    const marks = [];
    let run = null;

    const flush = () => {
        if (!run) return;
        marks.push(run);
        run = null;
    };

    for (const entry of sorted) {
        const m = markFromToken(entry.k, entry.tok);
        if (!m) continue;

        if (
            run
            && run.k === m.k
            && run.box && m.box
            && run.lineIdx >= 0 && run.lineIdx === m.lineIdx
            && run.lastOrd >= 0 && m.ord === run.lastOrd + 1
            && (m.box.x - (run.box.x + run.box.w)) <= 0.04
            && (m.box.x - (run.box.x + run.box.w)) >= -0.01
        ) {
            const minX = Math.min(run.box.x, m.box.x);
            const minY = Math.min(run.box.y, m.box.y);
            const maxX = Math.max(run.box.x + run.box.w, m.box.x + m.box.w);
            const maxY = Math.max(run.box.y + run.box.h, m.box.y + m.box.h);
            run.box = {
                x: minX,
                y: minY,
                w: Math.max(maxX - minX, 0.002),
                h: Math.max(maxY - minY, 0.006),
            };
            run.lastOrd = m.ord;
        } else {
            flush();
            run = { ...m, lastOrd: m.ord };
        }
    }
    flush();

    return marks;
}

/**
 * Assign reading-order indices (`__ord`) and line indices (`__lineIdx`) to tokens.
 */
function indexReadingOrder(tokens) {
    const lines = clusterTokensIntoLines(tokens);
    const ordered = [];
    let ord = 0;
    for (let li = 0; li < lines.length; li++) {
        for (const t of lines[li].tokens) {
            t.__ord = ord++;
            t.__lineIdx = li;
            ordered.push(t);
        }
    }
    return ordered;
}

export function emptyMarks(extra = {}) {
    return { leftMarks: [], rightMarks: [], del: 0, ins: 0, chg: 0, ...extra };
}

/**
 * Diff two aligned pages using the single ordered paragraph + Myers word diff pipeline.
 *
 * Pipeline:
 *   1. Reading-order tokens with boxes.
 *   2. Exact token-sequence equality check (1.0 only — never skips pages with edits).
 *   3. Align paragraphs (blockKey for pairing only, then similarity pairing).
 *   4. Always run ordered `diffWords` on every paired paragraph (never skips after word 28).
 *   5. Unpaired paragraphs -> `del` / `ins`.
 *   6. Map diffed tokens to per-word / consecutive-run boxes (never paints over unchanged words).
 */
export function diffPageTokens(leftTokens, rightTokens, eq = tokensEqual) {
    const leftOrdered = indexReadingOrder((leftTokens || []).filter((t) => t?.norm));
    const rightOrdered = indexReadingOrder((rightTokens || []).filter((t) => t?.norm));

    if (!leftOrdered.length && !rightOrdered.length) return emptyMarks();
    if (!leftOrdered.length) {
        const rightEntries = rightOrdered.map((tok) => ({ tok, k: 'ins' }));
        const rightMarks = buildMarksFromDiffEntries(rightEntries);
        return { leftMarks: [], rightMarks, del: 0, ins: rightOrdered.length, chg: 0 };
    }
    if (!rightOrdered.length) {
        const leftEntries = leftOrdered.map((tok) => ({ tok, k: 'del' }));
        const leftMarks = buildMarksFromDiffEntries(leftEntries);
        return { leftMarks, rightMarks: [], del: leftOrdered.length, ins: 0, chg: 0 };
    }

    // Only skip if the exact ordered token sequence matches 100%.
    if (tokensSequenceEqual(leftOrdered, rightOrdered, eq)) {
        return emptyMarks();
    }

    const leftBlocks = clusterTokensIntoBlocks(leftOrdered);
    const rightBlocks = clusterTokensIntoBlocks(rightOrdered);

    // If either side has <= 1 block, diff directly at page token level.
    let leftEntries = [];
    let rightEntries = [];

    if (leftBlocks.length <= 1 || rightBlocks.length <= 1) {
        const d = diffWords(leftOrdered, rightOrdered, eq);
        leftEntries = d.L;
        rightEntries = d.R;
    } else {
        const usedLeft = new Set();
        const usedRight = new Set();
        const pairs = [];

        // Pass 1: exact blockKey pairing (pairing ONLY — still always diffed below).
        const rightByKey = new Map();
        for (let ri = 0; ri < rightBlocks.length; ri++) {
            const key = rightBlocks[ri].blockKey;
            if (!rightByKey.has(key)) rightByKey.set(key, []);
            rightByKey.get(key).push(ri);
        }
        for (let li = 0; li < leftBlocks.length; li++) {
            const key = leftBlocks[li].blockKey;
            const cands = rightByKey.get(key);
            if (!cands?.length) continue;
            const ri = cands.find((idx) => !usedRight.has(idx));
            if (ri == null) continue;
            usedLeft.add(li);
            usedRight.add(ri);
            pairs.push({ li, ri });
        }

        // Pass 2: similarity-based paragraph pairing for edited paragraphs.
        const scored = [];
        for (let li = 0; li < leftBlocks.length; li++) {
            if (usedLeft.has(li)) continue;
            for (let ri = 0; ri < rightBlocks.length; ri++) {
                if (usedRight.has(ri)) continue;
                const sim = blockPairSimilarity(leftBlocks[li], rightBlocks[ri]);
                if (sim < PARA_PAIR_MIN_SIM) continue;
                // Slight preference for nearby vertical position.
                const posPenalty = Math.abs(li / leftBlocks.length - ri / rightBlocks.length) * 0.08;
                scored.push({ li, ri, score: sim - posPenalty });
            }
        }
        scored.sort((a, b) => b.score - a.score);
        for (const row of scored) {
            if (usedLeft.has(row.li) || usedRight.has(row.ri)) continue;
            usedLeft.add(row.li);
            usedRight.add(row.ri);
            pairs.push({ li: row.li, ri: row.ri });
        }

        // Always diff the full text of every paired paragraph.
        for (const { li, ri } of pairs) {
            const d = diffWords(leftBlocks[li].tokens, rightBlocks[ri].tokens, eq);
            leftEntries.push(...d.L);
            rightEntries.push(...d.R);
        }

        // Unpaired paragraphs are full deletions / insertions.
        for (let li = 0; li < leftBlocks.length; li++) {
            if (usedLeft.has(li)) continue;
            for (const tok of leftBlocks[li].tokens) {
                leftEntries.push({ tok, k: 'del' });
            }
        }
        for (let ri = 0; ri < rightBlocks.length; ri++) {
            if (usedRight.has(ri)) continue;
            for (const tok of rightBlocks[ri].tokens) {
                rightEntries.push({ tok, k: 'ins' });
            }
        }
    }

    const leftMarks = buildMarksFromDiffEntries(leftEntries);
    const rightMarks = buildMarksFromDiffEntries(rightEntries);
    const del = leftEntries.filter((e) => e.k === 'del').length;
    const ins = rightEntries.filter((e) => e.k === 'ins').length;
    const chg = Math.max(
        leftEntries.filter((e) => e.k === 'chg').length,
        rightEntries.filter((e) => e.k === 'chg').length
    );

    const result = { leftMarks, rightMarks, del, ins, chg };
    const denom = Math.max(leftOrdered.length, rightOrdered.length, 1);
    if (denom >= 30 && (del + ins + chg) / denom >= DENSE_REWRITE_RATIO) {
        result.denseRewrite = true;
    }
    return result;
}

/* ==========================================================================
 * Page alignment (position vs content-LCS)
 * ========================================================================== */

export function isBoilerplateAlignToken(token) {
    if (!token?.norm) return true;
    if (token.isBoilerplate) return true;
    const y = Number.isFinite(token?.box?.y) ? token.box.y : tokenSortY(token);
    if (y > 0 && (y < 0.055 || y > 0.915)) return true;
    return false;
}

export function pageSignature(page) {
    const norms = (page?.tokens || [])
        .filter((t) => t?.norm && t.norm.length >= 3 && !isBoilerplateAlignToken(t))
        .map((t) => t.norm);
    const use = norms.length >= 4
        ? norms
        : (page?.tokens || []).map((t) => t.norm).filter((n) => n && n.length >= 3);
    return { set: new Set(use), count: use.length, head: use.slice(0, 80).join(' ') };
}

export function pageSigSimilarity(a, b) {
    if (!a?.count || !b?.count) return 0;
    let hit = 0;
    for (const w of a.set) {
        if (b.set.has(w)) hit++;
    }
    return hit / Math.max(a.set.size, b.set.size, 1);
}

export function documentSimilarity(leftPages, rightPages) {
    const left = { set: new Set(), count: 0 };
    const right = { set: new Set(), count: 0 };
    for (const p of leftPages || []) {
        const sig = pageSignature(p);
        for (const w of sig.set) left.set.add(w);
        left.count += sig.count;
    }
    for (const p of rightPages || []) {
        const sig = pageSignature(p);
        for (const w of sig.set) right.set.add(w);
        right.count += sig.count;
    }
    return pageSigSimilarity(left, right);
}

export function alignPagesByPosition(leftPages, rightPages) {
    const total = Math.max((leftPages || []).length, (rightPages || []).length);
    const alignment = [];
    for (let i = 0; i < total; i++) {
        const left = leftPages[i] || null;
        const right = rightPages[i] || null;
        if (left && right) {
            alignment.push({
                type: 'match',
                left,
                right,
                leftPage: left.page,
                rightPage: right.page,
                pairedBy: 'position',
                bodyScore: pageSigSimilarity(pageSignature(left), pageSignature(right)),
            });
        } else if (left) {
            alignment.push({ type: 'removed', left, leftPage: left.page });
        } else if (right) {
            alignment.push({ type: 'added', right, rightPage: right.page });
        }
    }
    return alignment;
}

export function alignPagesByLcs(leftPages, rightPages) {
    const leftSigs = (leftPages || []).map(pageSignature);
    const rightSigs = (rightPages || []).map(pageSignature);
    const leftIdx = leftPages.map((_, i) => i);
    const rightIdx = rightPages.map((_, i) => i);
    const ops = myersDiff(leftIdx, rightIdx, (li, ri) => (
        pageSigSimilarity(leftSigs[li], rightSigs[ri]) >= PAGE_ALIGN_MATCH
    ));

    const alignment = [];
    let matchCount = 0;
    for (const op of ops) {
        if (op.k === 'eq') {
            alignment.push({
                type: 'match',
                left: leftPages[op.left],
                right: rightPages[op.right],
                leftPage: leftPages[op.left].page,
                rightPage: rightPages[op.right].page,
                pairedBy: 'content-lcs',
            });
            matchCount++;
        } else if (op.k === 'del') {
            alignment.push({ type: 'removed', left: leftPages[op.left], leftPage: leftPages[op.left].page });
        } else {
            alignment.push({ type: 'added', right: rightPages[op.right], rightPage: rightPages[op.right].page });
        }
    }
    return { alignment, matchCount };
}

export function alignPagesSmart(leftPages, rightPages) {
    tagRepeatingBoilerplate(leftPages);
    tagRepeatingBoilerplate(rightPages);

    const similarity = documentSimilarity(leftPages, rightPages);
    const positionAlign = alignPagesByPosition(leftPages, rightPages);

    let matched = 0;
    let weak = 0;
    let forceUnmatch = false;
    for (const slot of positionAlign) {
        if (slot.type !== 'match') continue;
        matched += 1;
        if (slot.bodyScore < PAGE_CONTENT_MATCH) weak += 1;
        if (slot.bodyScore < PAGE_FORCE_UNMATCH) forceUnmatch = true;
    }

    const multiPage = Math.max((leftPages || []).length, (rightPages || []).length) > 1;
    const weakRatio = matched > 0 ? weak / matched : 0;
    const shouldLcs = multiPage && (
        weakRatio >= PAGE_ALIGN_WEAK_RATIO
        || forceUnmatch
        || (similarity >= DOC_SIMILARITY_INDEX_FALLBACK && weakRatio > 0)
    );

    if (shouldLcs) {
        const lcs = alignPagesByLcs(leftPages, rightPages);
        if (lcs.alignment.length && lcs.matchCount > 0) {
            return {
                alignment: lcs.alignment,
                mode: 'content-lcs',
                similarity,
                matchCount: lcs.matchCount,
            };
        }
    }

    return {
        alignment: positionAlign,
        mode: 'position',
        similarity,
        matchCount: matched,
    };
}

/* ==========================================================================
 * Table row alignment (for structured masterlists / tables)
 * ========================================================================== */

const TABLE_HEADER_CELL_RE = /^(doc(?:ument)?no|item(?:no)?|code|ref|no|originator|title|date|particulars|description|amount|qty|quantity|unit|approvals?|position|names?|signature)$/i;
const CODE_LIKE_CELL_RE = /^[A-Z]{1,8}[-/._]?\d[\w./-]{0,24}$/i;

export function tableRowIndexes(table) {
    return [...new Set((table?.cells || []).map((c) => Number(c.r)))]
        .filter(Number.isFinite)
        .sort((a, b) => a - b);
}

export function tableRowCellsByCol(table, rowIndex) {
    const m = new Map();
    for (const c of table?.cells || []) {
        if (Number(c.r) !== rowIndex) continue;
        m.set(Number(c.c), c);
    }
    return m;
}

export function isTableHeaderRow(table, rowIndex) {
    const raw = (table?.cells || [])
        .filter((c) => Number(c.r) === rowIndex)
        .map((c) => String(c.text || c.raw || ''))
        .join(' ')
        .toLowerCase();
    if (!raw.trim()) return false;
    const headerHits = (raw.match(/\b(approvals?|position|names?|signature|title|description|originator|item|date|doc(?:ument)?\s*no|particulars|amount|qty|quantity|unit|code|ref)\b/g) || []).length;
    const dataHits = (raw.match(/\b(phd|president|chairperson|vice-?chair|january|february|march|april|may|june|july|august|september|october|november|december|iso)\b/g) || []).length;
    return headerHits >= 2 && dataHits === 0;
}

export function tableRowStableKey(table, rowIndex) {
    const cells = [...tableRowCellsByCol(table, rowIndex).entries()]
        .sort((a, b) => a[0] - b[0])
        .map(([, cell]) => String(cell?.text || cell?.raw || '').trim())
        .filter(Boolean);
    if (!cells.length) return '';

    for (const text of cells) {
        if (CODE_LIKE_CELL_RE.test(text)) {
            return `code:${normalizeWord(text)}`;
        }
    }

    const first = cells[0];
    const firstNorm = normalizeWord(first);
    if (firstNorm && !TABLE_HEADER_CELL_RE.test(firstNorm)) {
        return `lead:${firstNorm.slice(0, 48)}`;
    }
    return '';
}

export function alignTableRowsByContent(lt, rt) {
    const leftRows = tableRowIndexes(lt);
    const rightRows = tableRowIndexes(rt);
    const leftKeys = leftRows.map((r) => tableRowStableKey(lt, r));
    const rightKeys = rightRows.map((r) => tableRowStableKey(rt, r));
    const leftHeader = leftRows.map((r) => isTableHeaderRow(lt, r));
    const rightHeader = rightRows.map((r) => isTableHeaderRow(rt, r));

    const usedLeft = new Set();
    const usedRight = new Set();
    const pairs = [];

    // Pair header rows with header rows only.
    for (let li = 0; li < leftRows.length; li++) {
        if (!leftHeader[li]) continue;
        for (let ri = 0; ri < rightRows.length; ri++) {
            if (usedRight.has(ri) || !rightHeader[ri]) continue;
            usedLeft.add(li);
            usedRight.add(ri);
            pairs.push({ lr: leftRows[li], rr: rightRows[ri] });
            break;
        }
    }

    // Pair data rows by stable key (e.g. DOC-001).
    const rightByKey = new Map();
    for (let ri = 0; ri < rightRows.length; ri++) {
        if (usedRight.has(ri) || rightHeader[ri]) continue;
        const k = rightKeys[ri];
        if (!k) continue;
        if (!rightByKey.has(k)) rightByKey.set(k, []);
        rightByKey.get(k).push(ri);
    }
    for (let li = 0; li < leftRows.length; li++) {
        if (usedLeft.has(li) || leftHeader[li]) continue;
        const k = leftKeys[li];
        if (!k || !rightByKey.has(k)) continue;
        const ri = rightByKey.get(k).find((idx) => !usedRight.has(idx));
        if (ri == null) continue;
        usedLeft.add(li);
        usedRight.add(ri);
        pairs.push({ lr: leftRows[li], rr: rightRows[ri] });
    }

    const leftOnly = leftRows.filter((_, li) => !usedLeft.has(li));
    const rightOnly = rightRows.filter((_, ri) => !usedRight.has(ri));
    return { pairs, leftOnly, rightOnly };
}
