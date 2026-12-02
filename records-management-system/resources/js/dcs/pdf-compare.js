/**
 * DCS ASSET: PDF side-by-side compare core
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
/** Cap structure overlay marks per page side (instead of dropping table del/ins). */
const MAX_OVERLAY_MARKS_PER_SIDE = 220;
const TOKEN_CAP = 4000;
/** When content alignment finds nothing but docs share vocabulary, pair by page index. */
const DOC_SIMILARITY_INDEX_FALLBACK = 0.18;
/** Bump whenever highlight algorithm changes so stale IndexedDB caches are discarded. */
const CACHE_VERSION = 64;
/** Max normalized height for a single painted glyph band (stops floating tall OCR boxes). */
const GLYPH_BAND_H = 0.016;
/**
 * Pixel diff below this ⇒ candidate for identical (must also pass text check).
 */
const VISUAL_UNCHANGED_THRESHOLD = 0.006;
/** Exact (or near-exact) token overlap required before suppressing highlights. */
const PAGE_SIMILARITY_SKIP = 0.992;
/** Max normalized distance to treat OCR words as the same cell/position (forms only). */
const SPATIAL_MATCH_RADIUS = 0.055;
/** Kept for identical-page scan only — never painted as highlights. */
const VISUAL_TILE_COLS = 16;
const VISUAL_TILE_ROWS = 22;
const VISUAL_TILE_DIFF = 0.12;
/** Common canvas size for visual compare (identical-page detection). */
const VISUAL_NORM_W = 64;
const VISUAL_NORM_H = 88;
const LARGE_DOC_PAGES = 12;
/** Line cluster Y tolerance (normalized page coords). */
const LINE_Y_TOL = 0.018;
/** Page content match threshold for content-based alignment (body vocab). */
const PAGE_CONTENT_MATCH = 0.34;
/** Stricter threshold for LCS page pairing (avoids false matches). */
const PAGE_ALIGN_MATCH = 0.40;
/** Fraction of same-index pairs that must be content-weak to switch to LCS align. */
const PAGE_ALIGN_WEAK_RATIO = 0.12;
/** Below this body similarity, never keep a same-index match (emit added+removed). */
const PAGE_FORCE_UNMATCH = 0.22;
/** Label heavily rewritten pages (still paint word underlines). */
const DENSE_REWRITE_RATIO = 0.55;
/** Sentences equal enough to leave completely unhighlighted. */
const LINE_MATCH_SAME = 0.88;
/** Sentences similar enough to treat as an UPDATE (word-level yellow). */
const LINE_MATCH_RELATED = 0.38;
/** Soft floor: still try word-level compare instead of full red/green replace. */
const LINE_MATCH_SOFT = 0.28;
/** Page vocab overlap above this → prefer frequency cancel over dense red/green. */
const PAGE_VOCAB_RESCUE = 0.22;
/** If this fraction of tokens are painted while vocab overlaps, rescue with frequency. */
const DENSE_PAINT_RESCUE = 0.22;
/** Near-position radius for promoting del+ins pairs into yellow edits. */
const SMART_CHG_RADIUS = 0.28;
/** Skip painting tiny function words — they add noise without helping review. */
const NOISE_DIFF_WORDS = new Set([
    'a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'by', 'as', 'at',
    'is', 'are', 'be', 'been', 'was', 'were', 'it', 'its', 'this', 'that', 'with',
    'from', 'into', 'than', 'then', 'also', 'such', 'any', 'all', 'not', 'no',
]);

const ROMAN_TO_ARABIC = {
    i: '1', ii: '2', iii: '3', iv: '4', v: '5', vi: '6', vii: '7', viii: '8', ix: '9', x: '10',
    xi: '11', xii: '12', xiii: '13', xiv: '14', xv: '15', xvi: '16', xvii: '17', xviii: '18',
    xix: '19', xx: '20',
};

/** Article / Section heading at start of a reading-order line. */
const HEADING_ARTICLE_RE = /^\s*articles?\s+([ivxlcdm]+|\d+)\b(?:\s*[-–—:.]+\s*|\s+)?(.*)$/i;
const HEADING_SECTION_RE = /^\s*sections?\s+(\d+)\b(?:\s*[-–—:.]+\s*|\s+)?(.*)$/i;

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function lcsOps(a, b, eqFn) {
    const equal = eqFn || ((x, y) => x === y);
    const n = a.length;
    const m = b.length;
    const dp = Array.from({ length: n + 1 }, () => new Uint16Array(m + 1));
    for (let i = 1; i <= n; i++) {
        for (let j = 1; j <= m; j++) {
            dp[i][j] = equal(a[i - 1], b[j - 1])
                ? dp[i - 1][j - 1] + 1
                : Math.max(dp[i - 1][j], dp[i][j - 1]);
        }
    }
    const ops = [];
    let i = n;
    let j = m;
    while (i > 0 || j > 0) {
        if (i > 0 && j > 0 && equal(a[i - 1], b[j - 1])) {
            ops.push({ k: 'eq', left: a[i - 1], right: b[j - 1], li: i - 1, ri: j - 1 });
            i--;
            j--;
        } else if (j > 0 && (i === 0 || dp[i][j - 1] >= dp[i - 1][j])) {
            ops.push({ k: 'ins', right: b[j - 1], ri: j - 1 });
            j--;
        } else {
            ops.push({ k: 'del', left: a[i - 1], li: i - 1 });
            i--;
        }
    }
    return ops.reverse();
}

function normalizeWord(w) {
    let s = String(w || '')
        .toLowerCase()
        // Fold common OCR confusions before stripping punctuation.
        .replace(/['’`]/g, '')
        // Join hyphenated line-break fragments: pertain-ing → pertaining
        .replace(/(\p{L})-(\p{L})/gu, '$1$2')
        .replace(/[^\p{L}\p{N}]+/gu, '');
    if (ROMAN_TO_ARABIC[s]) {
        s = ROMAN_TO_ARABIC[s];
    }
    // Light OCR cleanup: rn↔m is handled by edit distance; strip leading zeros on numbers.
    if (/^\d+$/.test(s)) {
        s = String(Number(s));
    }
    return s;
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
 * Estimate a word's visual width when OCR gives one box for a whole phrase.
 * Equal slices visibly shift highlights for short words beside long ones.
 */
function visualTextWidth(text) {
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
 * OCR often pads above the ink; bias slightly downward (0.62) so fills sit on text.
 */
function clampBoxToGlyphBand(box, maxNormH = GLYPH_BAND_H) {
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

/** Return proportional word boxes while reserving a small amount for spaces.
 * Gap/inset keep parity with scripts/ocr/paddle_ocr.py split_phrase_geometry.
 */
function splitPhraseBox(box, parts) {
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

/** Normalize PDF.js text item into OCR-style 0–1 top-left box. */
function boxFromPdfItem(item, pageWidth, pageHeight) {
    if (!item?.transform || !(pageWidth > 0) || !(pageHeight > 0)) return null;
    const e = Number(item.transform[4]) || 0;
    const f = Number(item.transform[5]) || 0;
    const scaleY = Math.hypot(Number(item.transform[1]) || 0, Number(item.transform[3]) || 0) || 0;
    const height = Math.abs(Number(item.height) || scaleY || 10);
    const width = Math.abs(Number(item.width) || 0);
    if (width < 0.4 && height < 0.4) return null;
    const x = e / pageWidth;
    // PDF user-space Y grows up; OCR/paint boxes use top-down 0–1.
    const y = (pageHeight - f - height * 0.2) / pageHeight;
    const w = width / pageWidth;
    const h = Math.max(height, scaleY * 0.85) / pageHeight;
    if (![x, y, w, h].every((n) => Number.isFinite(n))) return null;
    return {
        x: Math.max(0, Math.min(x, 0.999)),
        y: Math.max(0, Math.min(y, 0.999)),
        w: Math.max(0.001, Math.min(w, 1 - Math.max(0, x))),
        h: Math.max(0.001, Math.min(h, 1 - Math.max(0, y))),
    };
}

function tokensFromItems(items, pageWidth = 0, pageHeight = 0) {
    return (items || [])
        .map((item) => {
            const t = (item.str || '').trim();
            const norm = normalizeWord(item.str);
            const box = boxFromPdfItem(item, pageWidth, pageHeight);
            return { t, item, norm, box };
        })
        .filter((row) => row.t !== '' && row.norm !== '');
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

function tokensFromOcrPage(row) {
    const fromWords = tokensFromOcrWords(row?.words).slice(0, TOKEN_CAP);
        const fromLines = tokensFromOcrLines(row?.lines).slice(0, TOKEN_CAP);
    const wordPaint = fromWords.filter(tokenPaintable).length;
    // Prefer real word boxes so shared wording can cancel word-by-word.
    // Line tokens made "INTELLECTUAL PROPERTY" one unit and falsely highlighted
    // when the other side had the same words separately.
    if (wordPaint >= WORD_OCR_PAINT_MIN) return fromWords;
    if (fromWords.length >= fromLines.length && fromWords.length) return fromWords;
    if (fromLines.length) return fromLines;
    return fromWords;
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

/**
 * Split multi-word OCR detections into single words with sliced boxes.
 * Critical so "INTELLECTUAL PROPERTY" matches separate "INTELLECTUAL"+"PROPERTY".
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

/** Keep tokens for matching; always word-level so shared vocab cancels cleanly. */
function prepareTokensForDiff(tokens) {
    return joinHyphenatedTokens(
        explodePhraseTokenList(tokens || [])
            .map((t) => ({ ...t }))
            .filter((t) => t.norm)
    );
}

/** Merge OCR line-break hyphen fragments: "pertain-" + "ing" → "pertaining". */
function joinHyphenatedTokens(tokens) {
    const list = tokens || [];
    if (list.length < 2) return list;
    const out = [];
    const suffixLike = /^(ing|tion|sion|ment|ness|dent|tory|tive|ally|ies|ers|ed|ly)$/i;
    for (let i = 0; i < list.length; i++) {
        const cur = list[i];
        const next = list[i + 1];
        const raw = String(cur?.t || '');
        if (next && /-$/.test(raw) && /\p{L}/u.test(String(next.t || ''))) {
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
        // Soft join only when the next token looks like a hyphenation suffix (Presi + dent).
        if (
            next
            && cur.norm
            && next.norm
            && suffixLike.test(next.t || next.norm)
            && cur.norm.length >= 3
            && cur.norm.length <= 8
        ) {
            const dy = Math.abs(tokenSortY(cur) - tokenSortY(next));
            const dx = tokenSortX(next) - tokenSortX(cur);
            if (dy <= 0.012 && dx >= -0.01 && dx <= 0.14) {
                const mergedT = String(cur.t || '').replace(/-+$/, '') + String(next.t || '');
                const norm = normalizeWord(mergedT);
                if (norm && norm.length > cur.norm.length) {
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
        }
        out.push(cur);
    }
    return out;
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
            if (token?.norm || normalizeWord(token?.t)) {
            out.push({
                    ...token,
                    t: parts[0] || token.t,
                    norm: token.norm || normalizeWord(token.t),
                });
            }
            continue;
        }
        out.push(...explodePhraseToken(token));
    }
    return out;
}

function normalizeArticleNum(raw) {
    const s = String(raw || '').trim().toLowerCase();
    if (!s) return null;
    if (ROMAN_TO_ARABIC[s]) return ROMAN_TO_ARABIC[s];
    if (/^\d+$/.test(s)) return String(Number(s));
    return s;
}

function sectionTitleStem(title) {
    return normalizeWord(title).slice(0, 40);
}

/** Full key (article + section) — useful for debugging / UI later. */
function makeSectionKey(article, section, sectionTitle) {
    if (!article && !section) return 'preamble';
    const parts = [];
    if (article) parts.push(`article:${article}`);
    if (section) {
        const stem = sectionTitleStem(sectionTitle || '');
        parts.push(stem ? `section:${section}:${stem}` : `section:${section}`);
    }
    return parts.join('/');
}

/**
 * Matching identity: titled sections match by number+title even if they moved
 * to another Article (e.g. Art I §1 Purpose → Art II §1 Purpose).
 * Article bodies (no section) stay article-scoped.
 * Letterhead + pre-Article front matter share doc-front so shared banners cancel.
 */
function makeSectionSoftKey(article, section, sectionTitle, special = null) {
    if (special === 'running-header' || special === 'doc-front') return 'doc-front';
    if (special) return special;
    if (section) {
        const stem = sectionTitleStem(sectionTitle || '');
        return stem ? `section:${section}:${stem}` : `section:${section}`;
    }
    if (article) return `article:${article}`;
    return 'doc-front';
}

function parseHeadingFromRaw(raw) {
    const text = String(raw || '').trim();
    if (!text) return null;
    let m = text.match(HEADING_ARTICLE_RE);
    if (m) {
        const num = normalizeArticleNum(m[1]);
        if (!num) return null;
        return { kind: 'article', num, title: String(m[2] || '').trim(), consumeNext: false };
    }
    m = text.match(HEADING_SECTION_RE);
    if (m) {
        const num = String(Number(m[1]));
        if (!num || num === 'NaN') return null;
        return { kind: 'section', num, title: String(m[2] || '').trim(), consumeNext: false };
    }
    return null;
}

/** OCR often puts "Article" / "I" on separate lines — peek the next line. */
function parseHeadingWithPeek(line, nextLine) {
    const direct = parseHeadingFromRaw(line?.raw);
    if (direct) return direct;

    const words = String(line?.raw || '').trim();
    const nextRaw = String(nextLine?.raw || '').trim();
    if (!nextRaw) return null;

    if (/^articles?$/i.test(words)) {
        const m = nextRaw.match(/^([ivxlcdm]+|\d+)\b(?:\s*[-–—:.]+\s*|\s+)?(.*)$/i);
        if (m) {
            const num = normalizeArticleNum(m[1]);
            if (num) {
                return {
                    kind: 'article',
                    num,
                    title: String(m[2] || '').trim(),
                    consumeNext: true,
                };
            }
        }
    }
    if (/^sections?$/i.test(words)) {
        const m = nextRaw.match(/^(\d+)\b(?:\s*[-–—:.]+\s*|\s+)?(.*)$/i);
        if (m) {
            return {
                kind: 'section',
                num: String(Number(m[1])),
                title: String(m[2] || '').trim(),
                consumeNext: true,
            };
        }
    }
    return null;
}

function lineAvgY(line) {
    const tokens = line?.tokens || [];
    if (!tokens.length) return Number(line?.y) || 0;
    let sum = 0;
    let n = 0;
    for (const t of tokens) {
        if (t?.box && Number.isFinite(t.box.y)) {
            sum += t.box.y;
            n++;
        }
    }
    if (n) return sum / n;
    return Number(line?.y) || 0;
}

/**
 * Letterhead / org banner repeated at the top of scanned pages must not inherit
 * the previous page's Article/Section — that caused shared headers to highlight.
 * Do NOT treat resolution titles / body ALL-CAPS lines as headers.
 */
function looksLikeRunningHeader(line) {
    const y = lineAvgY(line);
    if (y > 0.18) return false;
    const raw = String(line?.raw || '').trim();
    if (!raw || raw.length > 100) return false;
    if (parseHeadingFromRaw(raw)) return false;
    // Body / resolution content — never a running header.
    if (/approving|whereas|governing|researches|innovations|faculty|students|therefore|resolved|certification|certify|guidelines\s+governing|intellectual\s+propert/i.test(raw)) {
        return false;
    }
    if (/^board of trustees$/i.test(raw)) return true;
    if (/camarines|polytechnic|colleges/i.test(raw) && raw.length <= 70) return true;
    if (/republic of the philippines|nabua/i.test(raw) && raw.length <= 80) return true;
    const letters = raw.replace(/[^a-zA-Z]/g, '');
    // Short all-caps banner only (not long title lines).
    if (letters.length >= 8 && letters === letters.toUpperCase() && raw.length <= 48 && y <= 0.14) {
        return true;
    }
    return false;
}

/** Reading-order lines for Article/Section tagging (preserves token refs). */
function linesForSectionTagging(tokens) {
    const list = (tokens || []).filter((t) => t && (t.norm || normalizeWord(t.t)));
    if (!list.length) return [];
    const hasGeom = list.some((t) => t.box || t.item);
    if (!hasGeom) {
        // Split before Article/Section tokens so multi-heading pages still group.
        const lines = [];
        let current = [];
    for (const t of list) {
            const word = String(t.t || '').trim();
            if (/^articles?$/i.test(word) || /^sections?$/i.test(word)) {
                if (current.length) {
                    lines.push({
                        tokens: current,
                        raw: current.map((x) => x.t).join(' '),
                    });
                }
                current = [t];
            } else {
                current.push(t);
            }
        }
        if (current.length) {
            lines.push({
                tokens: current,
                raw: current.map((x) => x.t).join(' '),
            });
        }
        return lines;
    }
    const lines = clusterTokensIntoLines(list);
    for (const line of lines) {
        line.raw = line.tokens.map((t) => t.t).join(' ');
    }
    return lines;
}

function applySectionTagsToTokens(tokens, article, section, sectionTitle, special, isHeading) {
    const sectionKey = special || makeSectionKey(article, section, sectionTitle);
    const sectionSoftKey = makeSectionSoftKey(article, section, sectionTitle, special);
    for (const t of tokens || []) {
        t.sectionKey = sectionKey;
        t.sectionSoftKey = sectionSoftKey;
        t.isHeading = !!isHeading;
    }
}

/**
 * Tag every token with sectionKey / sectionSoftKey from the nearest heading above
 * it. Heading state carries across page breaks; running headers stay isolated.
 */
function assignSectionKeysToPages(pages) {
    let article = null;
    let section = null;
    let sectionTitle = '';

    for (const page of pages || []) {
        const lines = linesForSectionTagging(page.tokens || []);
        if (!lines.length) {
            applySectionTagsToTokens(page.tokens || [], article, section, sectionTitle, null, false);
            continue;
        }

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i];

            if (looksLikeRunningHeader(line)) {
                applySectionTagsToTokens(line.tokens, null, null, '', 'running-header', false);
                continue;
            }

            const heading = parseHeadingWithPeek(line, lines[i + 1]);
            if (heading?.kind === 'article') {
                article = heading.num;
                section = null;
                sectionTitle = '';
                applySectionTagsToTokens(line.tokens, article, section, sectionTitle, null, true);
                if (heading.consumeNext && lines[i + 1]) {
                    i += 1;
                    applySectionTagsToTokens(lines[i].tokens, article, section, sectionTitle, null, true);
                }
                continue;
            }
            if (heading?.kind === 'section') {
                section = heading.num;
                sectionTitle = heading.title;
                applySectionTagsToTokens(line.tokens, article, section, sectionTitle, null, true);
                if (heading.consumeNext && lines[i + 1]) {
                    i += 1;
                    // Title may live on the peeked line — prefer its remainder as title.
                    if (!sectionTitle && lines[i].raw) {
                        const m = String(lines[i].raw).trim().match(
                            /^(\d+|[ivxlcdm]+)\b(?:\s*[-–—:.]+\s*|\s+)?(.*)$/i
                        );
                        if (m) sectionTitle = String(m[2] || '').trim();
                    }
                    applySectionTagsToTokens(lines[i].tokens, article, section, sectionTitle, null, true);
                }
                continue;
            }
            applySectionTagsToTokens(line.tokens, article, section, sectionTitle, null, false);
        }
    }
}

function tokenSectionMatchKey(token) {
    return token?.sectionSoftKey || token?.sectionKey || 'preamble';
}

function clearDiffAnnotations(pages) {
    for (const page of pages || []) {
        for (const t of page?.tokens || []) {
            if (t && '__diff' in t) delete t.__diff;
        }
    }
}

/** Reading-order paragraph blocks across the whole document (Draftable-style units). */
function collectAllSentences(pages) {
    const blocks = [];
    for (const page of pages || []) {
        if (page?.unchanged) continue;
        const headerToks = [];
        const bodyToks = [];
        for (const t of page.tokens || []) {
            if (!t?.norm) continue;
            if (t.sectionKey === 'running-header') headerToks.push(t);
            else bodyToks.push(t);
        }
        for (const group of [headerToks, bodyToks]) {
            if (!group.length) continue;
            for (const block of clusterTokensIntoBlocks(group)) {
                if (!block.tokens.length) continue;
                block.page = page.page || 0;
                block.sectionSoftKey = tokenSectionMatchKey(block.tokens[0]);
                blocks.push(block);
            }
        }
    }
    return blocks;
}

function significantWordSet(sentence) {
    const set = new Set();
    for (const w of String(sentence?.significant || sentence?.text || '').split(/\s+/)) {
        if (!w || w.length <= 3) continue;
        if (NOISE_DIFF_WORDS.has(w)) continue;
        set.add(w);
        // excerpt ↔ excerpts
        if (w.endsWith('s') && w.length > 5) set.add(w.slice(0, -1));
    }
    return set;
}

/** Related blocks can only be updates when they belong to the same section + title. */
function sectionKeysCompatible(left, right) {
    const leftKey = String(left?.sectionSoftKey || 'doc-front');
    const rightKey = String(right?.sectionSoftKey || 'doc-front');
    if (leftKey === rightKey) return true;

    // Same section number with different titles (Interpretation vs Legal Basis)
    // must NOT soft-pair — that caused yellow noise across unrelated bodies.
    const parse = (key) => {
        const m = String(key).match(/^section:(\d+)(?::(.*))?$/);
        return m ? { num: m[1], stem: m[2] || '' } : null;
    };
    const L = parse(leftKey);
    const R = parse(rightKey);
    if (L && R && L.num === R.num) {
        // Title OCR missed on one side — still allow number match.
        if (!L.stem || !R.stem) return true;
        return L.stem === R.stem;
    }
    return false;
}

/**
 * How alike two sentences are for "updated" pairing.
 * Bag overlap + significant-word Jaccard + same-role template boosts.
 * Different discourse roles (WHEREAS vs CERTIFY) never count as updates.
 */
function sentenceUpdateSimilarity(a, b) {
    if (!a || !b) return 0;
    if (a.significant && b.significant && a.significant === b.significant) return 1;
    if (a.text && b.text && a.text === b.text) return 1;

    const la = (a.tokens || []).length;
    const lb = (b.tokens || []).length;
    if (!la || !lb) return 0;
    const lengthRatio = Math.min(la, lb) / Math.max(la, lb);
    // Very different lengths are almost never the same sentence updated.
    if (lengthRatio < 0.40 && Math.max(la, lb) >= 10) {
        return 0;
    }

    const bag = pageTextSimilarity(a.tokens || [], b.tokens || []);
    const aSet = significantWordSet(a);
    const bSet = significantWordSet(b);
    let hit = 0;
    for (const w of aSet) {
        if (bSet.has(w)) hit++;
    }
    const union = aSet.size + bSet.size - hit;
    const jaccard = union > 0 ? hit / union : 0;
    let score = Math.max(bag, jaccard);

    const has = (set, ...words) => words.some((w) => set.has(w));
    const roleOf = (set) => {
        if (has(set, 'whereas')) return 'whereas';
        if (has(set, 'certify', 'certification', 'concern')) return 'certify';
        if (has(set, 'excerpt', 'excerpts') && has(set, 'minutes')) return 'excerpt';
        if (has(set, 'approving') || (has(set, 'resolution') && has(set, 'policy', 'guidelines', 'intellectual'))) {
            return 'resolution-title';
        }
        if (has(set, 'resolution') && set.size <= 8) return 'resolution-id';
        return 'other';
    };
    const roleA = roleOf(aSet);
    const roleB = roleOf(bSet);
    if (roleA !== 'other' && roleB !== 'other' && roleA !== roleB) {
        return 0;
    }

    if (roleA === 'excerpt' && roleB === 'excerpt') {
        score = Math.max(score, 0.70);
    }
    if (roleA === 'resolution-title' && roleB === 'resolution-title') {
        score = Math.max(score, 0.62);
    }
    if (roleA === 'resolution-id' && roleB === 'resolution-id') {
        score = Math.max(score, 0.72);
    }
    if (roleA === 'whereas' && roleB === 'whereas') {
        // Only pair WHEREAS clauses that actually share substance.
        score = jaccard >= 0.45 ? Math.max(score, jaccard) : Math.min(score, 0.35);
    }
    if ((a.sectionSoftKey || '') === (b.sectionSoftKey || '') && a.sectionSoftKey) {
        score = Math.min(1, score + 0.04);
    }
    // Prefer similar length updates.
    score *= 0.75 + 0.25 * lengthRatio;
    return score;
}

/**
 * Sentence-level diff (document-wide):
 * - same sentence → quiet
 * - related/updated sentence → line/word diff (yellow only where text actually differs)
 * - unmatched sentence → full red (old) or green (new)
 */
function annotateSectionLinesDiff(leftLines, rightLines) {
    const usedRight = new Set();
    const paired = [];

    const tryPair = (minScore) => {
        for (let li = 0; li < leftLines.length; li++) {
            if (paired.some((p) => p.left === leftLines[li])) continue;
            let best = -1;
            let bestScore = 0;
            for (let ri = 0; ri < rightLines.length; ri++) {
                if (usedRight.has(ri)) continue;
                if (!sectionKeysCompatible(leftLines[li], rightLines[ri])) continue;
                const raw = sentenceUpdateSimilarity(leftLines[li], rightLines[ri]);
                const pageGap = Math.abs((leftLines[li].page || 0) - (rightLines[ri].page || 0));
                // Prefer same/nearby pages — local side-by-side diff handles on-screen pairs;
                // document-wide pairing should not steal matches from distant pages.
                let score = raw - Math.min(pageGap, 12) * 0.04;
                if (pageGap === 0) score = Math.min(1, score + 0.08);
                if (score > bestScore) {
                    bestScore = score;
                    best = ri;
                }
            }
            if (best < 0 || bestScore < minScore) continue;

            const shortHeading = (leftLines[li].tokens.length <= 5)
                || (rightLines[best].tokens.length <= 5);
            if (shortHeading && bestScore < Math.max(minScore, 0.84)) {
                continue;
            }

            usedRight.add(best);
            paired.push({ left: leftLines[li], right: rightLines[best], score: bestScore });
        }
    };

    tryPair(LINE_MATCH_SAME);
    tryPair(LINE_MATCH_RELATED);

    const leftPaired = new Set(paired.map((p) => p.left));
    const rightPaired = new Set(paired.map((p) => p.right));

    for (const pair of paired) {
        if (pair.score >= LINE_MATCH_SAME) {
            continue; // identical / near-identical — no color
        }
        // Related blocks: only color lines/words that actually differ.
        annotateLineDiffWithinBlocks(pair.left, pair.right);
    }

    annotateTokensAsKind(
        leftLines.filter((l) => !leftPaired.has(l)).flatMap((l) => l.tokens),
        'del'
    );
    annotateTokensAsKind(
        rightLines.filter((l) => !rightPaired.has(l)).flatMap((l) => l.tokens),
        'ins'
    );
}

/**
 * Inside a related paragraph pair: keep matching lines clean, mark removed
 * lines red, added lines green, and only yellow where wording actually changed.
 */
function annotateLineDiffWithinBlocks(leftBlock, rightBlock) {
    const leftLines = clusterTokensIntoLines(leftBlock?.tokens || []);
    const rightLines = clusterTokensIntoLines(rightBlock?.tokens || []);
    if (!leftLines.length && !rightLines.length) return;
    if (!leftLines.length) {
        annotateTokensAsKind(rightBlock.tokens, 'ins');
        return;
    }
    if (!rightLines.length) {
        annotateTokensAsKind(leftBlock.tokens, 'del');
        return;
    }

    const lineEqual = (a, b) => {
        if (!a || !b) return false;
        const sim = lineTextSimilarity(a, b);
        return sim >= LINE_MATCH_SAME
            || (a.significant && b.significant && a.significant === b.significant);
    };

    const ops = lcsOps(leftLines, rightLines, lineEqual);
    for (let i = 0; i < ops.length; i++) {
        const op = ops[i];
        const next = ops[i + 1];
        if (op.k === 'eq') continue;

        if (op.k === 'del' && next && next.k === 'ins') {
            const sim = lineTextSimilarity(op.left, next.right);
            if (sim >= LINE_MATCH_SAME) {
                i++;
                continue;
            }
            if (sim >= LINE_MATCH_RELATED || sim >= LINE_MATCH_SOFT) {
                annotateWordDiffOnTokenLists(op.left.tokens, next.right.tokens);
                i++;
                continue;
            }
            // Not the same line — treat as remove + add.
            annotateTokensAsKind(op.left.tokens, 'del');
            annotateTokensAsKind(next.right.tokens, 'ins');
            i++;
            continue;
        }
        if (op.k === 'del') {
            annotateTokensAsKind(op.left.tokens, 'del');
        } else if (op.k === 'ins') {
            annotateTokensAsKind(op.right.tokens, 'ins');
        }
    }
}

/** Word LCS on original token refs — only mark true edits (yellow) / del / ins. */
function annotateWordDiffOnTokenLists(leftTokens, rightTokens) {
    const left = (leftTokens || []).filter((t) => t?.norm && !isUnreliableOcrToken(t));
    const right = (rightTokens || []).filter((t) => t?.norm && !isUnreliableOcrToken(t));
    if (!left.length && !right.length) return;
    if (!left.length) {
        annotateTokensAsKind(right, 'ins');
        return;
    }
    if (!right.length) {
        annotateTokensAsKind(left, 'del');
        return;
    }

    const ops = lcsOps(left, right, tokensEqual);
    for (let i = 0; i < ops.length; i++) {
        const op = ops[i];
        const next = ops[i + 1];
        if (op.k === 'eq') continue;

        if (op.k === 'del' && next && next.k === 'ins') {
            // Same position, different word → yellow on both.
            if (!isNoiseDiffToken(op.left)) op.left.__diff = 'chg';
            if (!isNoiseDiffToken(next.right)) next.right.__diff = 'chg';
            i++;
            continue;
        }
        if (op.k === 'del') {
            if (!isNoiseDiffToken(op.left)) op.left.__diff = 'del';
        } else if (op.k === 'ins') {
            if (!isNoiseDiffToken(op.right)) op.right.__diff = 'ins';
        }
    }
}

/**
 * One visual line → one highlight color when that line is mostly one kind.
 * Does NOT spread color across whole multi-line paragraphs (that painted
 * unchanged lines yellow/red incorrectly).
 */
function dominantDiffKind(tokens) {
    const counts = { del: 0, ins: 0, chg: 0, none: 0 };
    for (const t of tokens || []) {
        if (t.__diff === 'del' || t.__diff === 'ins' || t.__diff === 'chg') {
            counts[t.__diff]++;
        } else {
            counts.none++;
        }
    }
    const marked = counts.del + counts.ins + counts.chg;
    const total = (tokens || []).length || 1;
    // Require a clear majority of the line to be marked before filling gaps.
    if (marked === 0) return null;
    if (marked / total < 0.45) return null;

    let best = null;
    let bestN = -1;
    for (const k of ['del', 'ins', 'chg']) {
        if (counts[k] > bestN) {
            bestN = counts[k];
            best = k;
        }
    }
    // Prefer true remove/add over yellow when both appear.
    if (counts.del && counts.chg) {
        best = counts.del >= counts.chg ? 'del' : 'chg';
    } else if (counts.ins && counts.chg) {
        best = counts.ins >= counts.chg ? 'ins' : 'chg';
    } else if (counts.del && counts.ins) {
        best = counts.del >= counts.ins ? 'del' : 'ins';
    }
    return best;
}

function unifyLineDiffAnnotations(pages) {
    for (const page of pages || []) {
        const lines = clusterTokensIntoLines(page.tokens || []);
        for (const line of lines) {
            const toks = line.tokens || [];
            if (toks.length < 2) continue;
            const best = dominantDiffKind(toks);
            if (!best) continue;
            annotateTokensAsKind(toks, best);
        }
    }
}

/**
 * Draftable-style block compare:
 * yellow = updated wording, red = only in old, green = only in new.
 * Unchanged lines/paragraphs stay uncolored.
 */
/**
 * Document-wide group-graph pass: exact groupKey pairs cancel (moved paragraphs),
 * high-similarity same-section pairs get in-group word yellow, leftovers stay for
 * the sentence annotator.
 */
function annotateGroupGraphDiff(leftPages, rightPages) {
    const leftGroups = buildDocumentGroupGraph(leftPages).filter((g) => g.regionType === 'body');
    const rightGroups = buildDocumentGroupGraph(rightPages).filter((g) => g.regionType === 'body');
    if (!leftGroups.length || !rightGroups.length) return;

    const usedLeft = new Set();
    const usedRight = new Set();
    const rightByKey = new Map();
    for (let ri = 0; ri < rightGroups.length; ri++) {
        const key = rightGroups[ri].groupKey;
        if (!key) continue;
        if (!rightByKey.has(key)) rightByKey.set(key, []);
        rightByKey.get(key).push(ri);
    }
    for (let li = 0; li < leftGroups.length; li++) {
        const key = leftGroups[li].groupKey;
        if (!key || !rightByKey.has(key)) continue;
        const ri = rightByKey.get(key).find((idx) => !usedRight.has(idx));
        if (ri == null) continue;
        usedLeft.add(li);
        usedRight.add(ri);
        // Exact groupKey match (including cross-page moves) → leave quiet.
    }

    const scored = [];
    for (let li = 0; li < leftGroups.length; li++) {
        if (usedLeft.has(li)) continue;
        for (let ri = 0; ri < rightGroups.length; ri++) {
            if (usedRight.has(ri)) continue;
            if (!sectionKeysCompatible(
                { sectionSoftKey: leftGroups[li].sectionKey },
                { sectionSoftKey: rightGroups[ri].sectionKey }
            )) continue;
            const score = unitSimilarity(leftGroups[li], rightGroups[ri]);
            if (score < LINE_MATCH_RELATED) continue;
            scored.push({ li, ri, score });
        }
    }
    scored.sort((a, b) => b.score - a.score);
    for (const { li, ri, score } of scored) {
        if (usedLeft.has(li) || usedRight.has(ri)) continue;
        usedLeft.add(li);
        usedRight.add(ri);
        if (score >= LINE_MATCH_SAME) continue;
        annotateLineDiffWithinBlocks(leftGroups[li], rightGroups[ri]);
    }
}

function annotateSectionWordDiff(leftPages, rightPages) {
    clearDiffAnnotations(leftPages);
    clearDiffAnnotations(rightPages);
    // Group graph first — moved paragraphs pair by groupKey before page-local noise.
    annotateGroupGraphDiff(leftPages, rightPages);
    const leftLines = collectAllSentences(leftPages);
    const rightLines = collectAllSentences(rightPages);
    if (!leftLines.length && !rightLines.length) return;
    if (!leftLines.length) {
        annotateTokensAsKind(rightLines.flatMap((l) => l.tokens), 'ins');
        unifyLineDiffAnnotations(rightPages);
        return;
    }
    if (!rightLines.length) {
        annotateTokensAsKind(leftLines.flatMap((l) => l.tokens), 'del');
        unifyLineDiffAnnotations(leftPages);
        return;
    }
    annotateSectionLinesDiff(leftLines, rightLines);
    unifyLineDiffAnnotations(leftPages);
    unifyLineDiffAnnotations(rightPages);
}

/**
 * @deprecated Invented grids mislead reviewers. Kept only for matching when OCR
 * returns text with zero geometry — highlights then use visual approx fallback.
 */
function inferBoxesFromText(text) {
    return tokensFromPlainText(text).map((t) => ({ ...t, ocr: true, synthetic: true, box: null }));
}

/** Prefer real OCR/PDF geometry; never invent a fake highlight grid. */
function ensureHighlightTokens(tokens, rawText = '') {
    const list = prepareTokensForDiff(tokens);
    if (list.length) return list;
    if (rawText) return inferBoxesFromText(rawText);
    return [];
}

function countPaintablePages(pages) {
    return (pages || []).filter((p) => (p.tokens || []).some((t) => tokenPaintable(t))).length;
}

function emptyMarks(extra = {}) {
    return { leftMarks: [], rightMarks: [], del: 0, ins: 0, chg: 0, ...extra };
}

function countPaintableMarks(result) {
    if (!result) return 0;
    return (result.leftMarks || []).length + (result.rightMarks || []).length;
}

/**
 * Only used when a real diff exists but nothing is drawable.
 * NEVER repaint every word as "changed" — that falsely highlighted identical text.
 */
function ensureDiffVisible(result, leftTokens = [], rightTokens = []) {
    if (!result) return emptyMarks();
    if (countPaintableMarks(result) > 0) return result;

    const changed = (result.del || 0) + (result.ins || 0) + (result.chg || 0)
        + (result.pageAdded ? 1 : 0) + (result.pageRemoved ? 1 : 0);

    // Shared wording matched — leave the page clean even if layout/OCR looks "dense".
    if (!changed) {
        return { ...result, denseRewrite: false, leftMarks: [], rightMarks: [] };
    }

    if (result.pageRemoved) {
        return { ...result, leftMarks: [pageCoverMark('del')], rightMarks: [] };
    }
    if (result.pageAdded) {
        return { ...result, leftMarks: [], rightMarks: [pageCoverMark('ins')] };
    }

    // Real word changes without geometry: one light page cue, not per-word false chg.
    const leftMarks = (result.del || result.chg) ? [pageCoverMark(result.ins ? 'chg' : 'del')] : [];
    const rightMarks = (result.ins || result.chg) ? [pageCoverMark(result.del ? 'chg' : 'ins')] : [];
    if (!leftMarks.length && !rightMarks.length) {
        return { ...result, leftMarks: [pageCoverMark('chg')], rightMarks: [pageCoverMark('chg')] };
    }
    return { ...result, leftMarks, rightMarks };
}

function findFuzzyBucket(token, buckets) {
    for (const [norm, list] of buckets.entries()) {
        if (!list.length) continue;
        if (tokensEqual({ norm: token.norm }, { norm })) {
            return list;
        }
    }
    return null;
}

function documentWordSet(pages) {
    const set = new Set();
    for (const page of pages || []) {
        for (const token of page.tokens || []) {
            if (token.norm && token.norm.length >= 3) {
                set.add(token.norm);
            }
        }
    }
    return set;
}

/** Shared vocabulary ratio — detects same document even when page breaks differ. */
function documentSimilarity(leftPages, rightPages) {
    const left = documentWordSet(leftPages);
    const right = documentWordSet(rightPages);
    if (!left.size || !right.size) {
        return 0;
    }
    let hit = 0;
    for (const word of right) {
        if (left.has(word)) {
            hit++;
        }
    }
    return hit / Math.min(left.size, right.size);
}

function countAlignmentMatches(alignment) {
    return alignment.filter((slot) => slot.type === 'match').length;
}

function isBadCachedCompare(cached) {
    if (!cached) return true;
    const ver = Number(cached.version);
    // Missing/NaN version must invalidate — `NaN < 32` is false and used to keep stale caches.
    if (!Number.isFinite(ver) || ver < CACHE_VERSION) return true;
    const notes = `${cached.leftNote || ''} ${cached.rightNote || ''}`;
    if (/0 aligned|0 page pairs/.test(notes) && (cached.totalPages || 0) > 2) return true;
    const aligned = (cached.alignment || []).filter((s) => s.type === 'match').length;
    if (aligned === 0 && (cached.totalPages || 0) > 2) return true;
    // Old false-"identical" / highlight-less caches — always recompute.
    if (cached.hasHighlights !== true) return true;
    if ((cached.changeStats?.changed || 0) > 0 && (cached.wordMarks || cached.changeStats?.wordMarks || 0) === 0) {
        return true;
    }
    if (/look identical/i.test(notes) && (cached.changeStats?.changed || 0) === 0) {
        if ((cached.changeStats?.unchanged || 0) < (cached.totalPages || 0)) return true;
    }
    // "Added pages only" caches from old content-alignment — hide real page edits.
    if (
        (cached.changeStats?.added || 0) > 0
        && (cached.changeStats?.edited || 0) === 0
        && aligned >= 3
    ) {
        return true;
    }
    return false;
}

function editDistanceAtMost1(a, b) {
    if (a === b) return true;
    const n = a.length;
    const m = b.length;
    if (Math.abs(n - m) > 1) return false;
    let i = 0;
    let j = 0;
    let edits = 0;
    while (i < n && j < m) {
        if (a[i] === b[j]) {
            i++;
            j++;
            continue;
        }
        if (++edits > 1) return false;
        if (n > m) i++;
        else if (m > n) j++;
        else {
            i++;
            j++;
        }
    }
    return true;
}

function editDistanceAtMost(a, b, maxEdits) {
    if (a === b) return true;
    const n = a.length;
    const m = b.length;
    if (Math.abs(n - m) > maxEdits) return false;
    if (maxEdits === 1) {
        return editDistanceAtMost1(a, b);
    }

    const dp = Array.from({ length: n + 1 }, () => new Uint8Array(m + 1));
    for (let i = 0; i <= n; i++) dp[i][0] = i;
    for (let j = 0; j <= m; j++) dp[0][j] = j;

    for (let i = 1; i <= n; i++) {
        let rowMin = maxEdits + 1;
        for (let j = 1; j <= m; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            dp[i][j] = Math.min(
                dp[i - 1][j] + 1,
                dp[i][j - 1] + 1,
                dp[i - 1][j - 1] + cost
            );
            rowMin = Math.min(rowMin, dp[i][j]);
        }
        if (rowMin > maxEdits) return false;
    }
    return dp[n][m] <= maxEdits;
}

/** True when the token is numeric / date-like / ID-like — must match exactly. */
function isExactMatchToken(norm) {
    const s = String(norm || '');
    if (!s) return false;
    if (/^\d+$/.test(s)) return true;
    if (/^\d{1,4}(st|nd|rd|th)?$/.test(s)) return true;
    // Dates / doc numbers / rev codes with digits dominate.
    const digits = (s.match(/\d/g) || []).length;
    if (digits >= 2 && digits / s.length >= 0.4) return true;
    return false;
}

/** OCR-tolerant word equality for smarter in-page diffs. */
function tokensEqual(a, b) {
    if (!a || !b) return false;
    if (a.norm === b.norm) return true;
    const x = a.norm;
    const y = b.norm;
    if (!x || !y) return false;

    // Numbers, dates, and IDs stay exact — never fuzzy-merge real edits.
    if (isExactMatchToken(x) || isExactMatchToken(y)) return false;

    // Accept common scan substitutions only when at least one side was OCR.
    if ((a.ocr || b.ocr) && /\p{L}/u.test(x) && /\p{L}/u.test(y)) {
        const skeleton = (word) => word.replace(/[0158]/g, (char) => ({
            0: 'o',
            1: 'l',
            5: 's',
            8: 'b',
        }[char]));
        if (skeleton(x) === skeleton(y)) return true;
    }
    if (x.length < 4 || y.length < 4) return false;

    // Plural / stem: excerpt↔excerpts, guideline↔guidelines, minute↔minutes.
    if (x.length >= 5 && y.length >= 5) {
        const shorter = x.length <= y.length ? x : y;
        const longer = x.length <= y.length ? y : x;
        if (longer.startsWith(shorter) && shorter.length / longer.length >= 0.72) return true;
        if (longer === `${shorter}s` || longer === `${shorter}es`) return true;
    }

    const maxLen = Math.max(x.length, y.length);
    const maxEdits = maxLen >= 8 ? 2 : 1;
    return editDistanceAtMost(x, y, maxEdits);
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
    ctx.fillRect(x, top + height + 0.5, Math.max(width, 2), uh);
}

/** Soft word/sentence fill + thin underline for real changes only. */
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

        // Cap tall OCR boxes onto the glyph band. Bias down (0.62) — OCR boxes
        // often include padding above the ink, which made green fills float high.
        const lineH = Number.isFinite(Number(mark.lineHeightPx)) && Number(mark.lineHeightPx) > 4
            ? Number(mark.lineHeightPx)
            : (Number.isFinite(Number(mark.lineHeight)) ? Number(mark.lineHeight) * ch : NaN);
        const maxH = Number.isFinite(lineH) && lineH > 4
            ? Math.min(Math.max(lineH * 1.05, 9), ch * 0.022)
            : (mark.sentence
                ? Math.max(12, ch * 0.022)
                : Math.max(9, ch * 0.014));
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

        // Word/sentence highlight fill.
        ctx.fillStyle = color;
        ctx.fillRect(x, y, w, h);
        // Thin underline accent.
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

function markFromToken(k, token) {
    if (!token) return null;
    const meta = {
        norm: token.norm || null,
        sectionKey: token.sectionKey || token.sectionSoftKey || null,
    };
    if (token.box) {
        const box = clampBoxToGlyphBand(token.box);
        return { k, box, lineHeight: Math.min(box?.h || GLYPH_BAND_H, GLYPH_BAND_H), ...meta };
    }
    if (token.item) return { k, item: token.item, ...meta };
    return null;
}

function tokenPaintable(token) {
    return Boolean(token?.item || (token?.box && token.synthetic !== true));
}

function pageHasPaintableTokens(page) {
    return (page?.tokens || []).some(tokenPaintable);
}

const TABLE_HEADER_RE = /\b(doc(?:ument)?\s*no\.?|item\s*no\.?|originator|particulars|description|quantity|unit|amount|date\s*filed)\b/i;

/** Detect masterlist / grid pages that need OCR table structure even with rich embedded text. */
function pageLooksTabular(tokens) {
    const list = (tokens || []).filter((t) => t?.norm);
    if (list.length < 12) return false;
    const rawJoin = list.map((t) => String(t.t || '')).join(' ');
    if (TABLE_HEADER_RE.test(rawJoin)) return true;

    const lines = clusterTokensIntoLines(list);
    if (lines.length < 4) return false;
    const multiCol = lines.filter((ln) => (ln.tokens || []).length >= 3).length;
    if (multiCol < 3) return false;

    // Shared X bands across many rows ⇒ grid.
    const xs = [];
    for (const ln of lines) {
        for (const t of ln.tokens || []) {
            const x = tokenSortX(t);
            if (Number.isFinite(x)) xs.push(Math.round(x * 40) / 40);
        }
    }
    if (xs.length < 18) return multiCol >= Math.max(4, Math.floor(lines.length * 0.45));
    const freq = new Map();
    for (const x of xs) freq.set(x, (freq.get(x) || 0) + 1);
    const strongBands = [...freq.values()].filter((n) => n >= Math.max(3, Math.floor(lines.length * 0.25))).length;
    return strongBands >= 3 || multiCol >= Math.max(5, Math.floor(lines.length * 0.5));
}

/** Re-OCR when the other side uses OCR boxes but this page only has sparse/missing text. */
function pageNeedsOcrForCompare(page, partnerPage) {
    if (!page) return false;
    if (!page.tokens.length) return true;
    if (!pageHasPaintableTokens(page)) return true;
    if (page.ocrFailed) return true;
    // Table-like pages need word+table geometry once (even with rich embedded text).
    if (pageLooksTabular(page.tokens) && !(page.tables?.length) && !page.usedOcr) return true;
    if (partnerPage?.usedOcr && !page.usedOcr) return true;
    if (
        partnerPage?.usedOcr
        && partnerPage.tokens.length > 20
        && page.tokens.length < partnerPage.tokens.length * 0.45
    ) {
        return true;
    }
    // Force refresh when this side has far fewer paintables than the partner.
    const mine = (page.tokens || []).filter(tokenPaintable).length;
    const theirs = (partnerPage?.tokens || []).filter(tokenPaintable).length;
    if (theirs >= 40 && mine < theirs * 0.5) return true;
    return false;
}

async function applyOcrToPages(pages, pageNumbers, sideMeta, setStatus, warnings = [], doc = null) {
    const unique = [...new Set((pageNumbers || []).map(Number).filter((n) => n > 0))].sort((a, b) => a - b);
    if (!unique.length) {
        return;
    }

    let done = 0;
    const total = unique.length;
    let cursor = 0;
    const progressBase = typeof sideMeta.progressBase === 'number' ? sideMeta.progressBase : 20;
    const progressSpan = typeof sideMeta.progressSpan === 'number' ? sideMeta.progressSpan : 55;

    const reportProgress = (label) => {
        if (!setStatus) return;
        // Shared unit progress (both sides OCR in parallel) — avoids the bar jumping back.
        if (typeof sideMeta.onUnitProgress === 'function') {
            sideMeta.onUnitProgress(done, total, label);
            return;
        }
        const pct = Math.round(progressBase + (done / Math.max(total, 1)) * progressSpan);
        setStatus(label, 'loading', pct);
    };

    const applyOcrRow = async (pageNo, rowIn) => {
        let row = rowIn || { page: pageNo, text: '', words: [], used_ocr: true, ok: false };
        let tokens = tokensFromOcrPage(row).slice(0, TOKEN_CAP);

        // Image OCR only when storage OCR produced nothing usable — skip sparse
        // retries and high-res second passes (they multiplied compare time 2–3×).
        const needImageOcr = Boolean(doc) && (
            row?.ok === false
            || !tokens.some(tokenPaintable)
            || (!(row?.text) && !tokens.length)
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
                        const imgTokens = tokensFromOcrPage(imgRow).slice(0, TOKEN_CAP);
                        if (imgTokens.some(tokenPaintable)) {
                            row = { ...imgRow, page: pageNo };
                            tokens = imgTokens;
                        }
                    }
                }
            } catch (err) {
                // Keep going — may still have embedded PDF text below.
            }
        }

        if (!tokens.length && row?.text) {
            tokens = inferBoxesFromText(row.text).slice(0, TOKEN_CAP);
        }
        tokens = prepareTokensForDiff(tokens).slice(0, TOKEN_CAP);
        const idx = pageNo - 1;
        if (idx >= 0 && idx < pages.length) {
            const prev = pages[idx];
            const prevTokens = prev?.tokens || [];
            // Never wipe usable embedded/PDF text when OCR fails or returns empty.
            const ocrPaintable = tokens.some(tokenPaintable);
            const prevPaintable = prevTokens.some(tokenPaintable);
            if (!ocrPaintable && prevPaintable) {
                tokens = prevTokens;
            } else if (!tokens.length && prevTokens.length) {
                tokens = prevTokens;
            } else if (ocrPaintable && prevPaintable && tokens.filter(tokenPaintable).length < prevTokens.filter(tokenPaintable).length * 0.4) {
                // OCR returned much less than embedded text — keep richer source.
                tokens = prevTokens;
            }
            const finalPaintable = tokens.some(tokenPaintable);
            const finalHasText = tokens.length > 0 || String(row?.text || prev?.rawText || '').trim().length > 0;
            // Only warn when this page still has nothing usable after all retries.
            if (!finalPaintable && !finalHasText && row?.ok === false) {
                warnings.push(`OCR failed for ${sideMeta.label} page ${pageNo}.`);
            }
            const tables = Array.isArray(row?.tables) && row.tables.length
                ? row.tables
                : (prev?.tables?.length ? prev.tables : buildPseudoTablesFromTokens(tokens));
            pages[idx] = {
                page: pageNo,
                tokens,
                usedOcr: finalPaintable || Boolean(prev?.usedOcr) || Boolean(row?.used_ocr) || pageLooksTabular(tokens),
                hasText: tokens.length > 0,
                rawText: String(row?.text || prev?.rawText || ''),
                ocrFailed: !finalPaintable && !finalHasText && Boolean(row?.ok === false),
                blocks: Array.isArray(row?.blocks) && row.blocks.length ? row.blocks : (prev?.blocks || []),
                tables,
                signatures: Array.isArray(row?.signatures) && row.signatures.length ? row.signatures : (prev?.signatures || []),
                footers: Array.isArray(row?.footers) && row.footers.length ? row.footers : (prev?.footers || []),
                figures: Array.isArray(row?.figures) && row.figures.length ? row.figures : (prev?.figures || []),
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

/**
 * Harmonize only within an allowed page set (changed pages). Never expands OCR
 * to the whole document — that caused endless re-scanning.
 */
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
            // Re-run even if prior OCR was flagged failed / sparse vs partner.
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

function allTokenMarks(tokens, k) {
    return (tokens || [])
        .map((tok) => markFromToken(k, tok))
        .filter(Boolean);
}

async function pageTextLayer(doc, pageNumber) {
    if (!doc || pageNumber > doc.numPages) {
        return { items: [], pageWidth: 1, pageHeight: 1 };
    }
    const page = await doc.getPage(pageNumber);
    const content = await page.getTextContent();
    const viewport = page.getViewport({ scale: 1 });
    return {
        items: content.items || [],
        pageWidth: viewport.width || 1,
        pageHeight: viewport.height || 1,
    };
}

async function pageItems(doc, pageNumber) {
    return (await pageTextLayer(doc, pageNumber)).items;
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

    // Retries stay inside one queue slot so we never deadlock waiting on ourselves.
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
    /** Optional: only OCR these page numbers in this pass (progressive compare). */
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
            });
            continue;
        }

        const layer = await pageTextLayer(doc, p);
        const items = tokensFromItems(layer.items, layer.pageWidth, layer.pageHeight).slice(0, TOKEN_CAP);
        const paintCount = items.filter(tokenPaintable).length;
        const richText = items.length >= RICH_EMBEDDED_TEXT && paintCount >= SKIP_OCR_PAINTABLE;
        const tabular = pageLooksTabular(items);
        const inOcrWave = !ocrPageFilter || ocrPageFilter.has(p);
        pages.push({
            page: p,
            tokens: items,
            usedOcr: false,
            hasText: items.length > 0,
            unchanged: false,
            blocks: [],
            tables: tabular ? buildPseudoTablesFromTokens(items) : [],
            signatures: [],
            footers: [],
            figures: [],
        });

        // Skip OCR when embedded PDF text is dense + paintable (narrative speedup).
        // Table-like pages always OCR for word + table geometry.
        if (inOcrWave && (!richText || tabular)) {
            missing.push(p);
        }
    }

    await applyOcrToPages(pages, missing, sideMeta, setStatus, warnings, doc);

    pages.__ocrWarnings = warnings;
    return pages;
}

/** Running headers / footers / letterhead — excluded from page-body pairing. */
function isBoilerplateAlignToken(token) {
    if (!token?.norm) return true;
    if (token.sectionKey === 'running-header') return true;
    const y = Number.isFinite(token?.box?.y) ? token.box.y : tokenSortY(token);
    if (y < 0.055 || y > 0.915) return true;
    return false;
}

/**
 * Keep each page at its real PDF page number: old p.N ↔ new p.N side by side.
 * Never invent extra alignment slots — both sides must show the actual document pages.
 * Trailing pages only appear when one PDF is longer.
 */
function alignPagesByPosition(leftPages, rightPages, visualByPage = null) {
    const total = Math.max(leftPages.length, rightPages.length);
    const alignment = [];

    for (let i = 0; i < total; i++) {
        const left = leftPages[i] || null;
        const right = rightPages[i] || null;
        const pageKey = left?.page || right?.page || (i + 1);
        const visualMarks = visualByPage?.get?.(pageKey) || null;

        if (left && right) {
            const score = pageSigSimilarity(pageSignature(left), pageSignature(right));
            alignment.push({
                type: 'match',
                leftPage: left.page,
                rightPage: right.page,
                left,
                right,
                pairedBy: 'position',
                visualMarks,
                bodyScore: score,
            });
        } else if (left) {
            alignment.push({
                type: 'removed',
                leftPage: left.page,
                rightPage: null,
                left,
                right: null,
                pairedBy: 'position',
                visualMarks: null,
            });
        } else {
            alignment.push({
                type: 'added',
                leftPage: null,
                rightPage: right.page,
                left: null,
                right,
                pairedBy: 'position',
                visualMarks: null,
            });
        }
    }

    return alignment;
}

/** Body-vocabulary page signature — ignores repeated header/footer letterhead noise. */
function pageSignature(page) {
    const norms = (page?.tokens || [])
        .filter((t) => t?.norm && t.norm.length >= 3 && !isBoilerplateAlignToken(t))
        .map((t) => t.norm);
    // Fallback: if body strip emptied the page (sparse form), use all tokens.
    const use = norms.length >= 8
        ? norms
        : (page?.tokens || []).map((t) => t.norm).filter((n) => n && n.length >= 3);
    return {
        set: new Set(use),
        count: use.length,
        head: use.slice(0, 80).join(' '),
    };
}

/** Split weak content matches into removed+added so UX never invents a paired blank page. */
function refuseWeakPageMatches(alignment) {
    const out = [];
    for (const slot of alignment || []) {
        if (slot?.type !== 'match' || !slot.left || !slot.right) {
            out.push(slot);
            continue;
        }
        const score = Number.isFinite(slot.bodyScore)
            ? slot.bodyScore
            : pageSigSimilarity(pageSignature(slot.left), pageSignature(slot.right));
        if (score >= PAGE_FORCE_UNMATCH) {
            out.push(slot);
            continue;
        }
        out.push({
            type: 'removed',
            leftPage: slot.leftPage,
            rightPage: null,
            left: slot.left,
            right: null,
            pairedBy: `${slot.pairedBy || 'content'}-refused`,
            visualMarks: null,
        });
        out.push({
            type: 'added',
            leftPage: null,
            rightPage: slot.rightPage,
            left: null,
            right: slot.right,
            pairedBy: `${slot.pairedBy || 'content'}-refused`,
            visualMarks: null,
        });
    }
    return out;
}

function pageSigSimilarity(a, b) {
    if (!a?.count || !b?.count) return 0;
    let hit = 0;
    for (const w of a.set) {
        if (b.set.has(w)) hit++;
    }
    const jaccard = hit / Math.max(a.set.size, b.set.size, 1);

    // Opening words help pair the same section when page breaks shifted.
    const headA = (a.head || '').split(/\s+/).filter(Boolean).slice(0, 28);
    const headB = (b.head || '').split(/\s+/).filter(Boolean).slice(0, 28);
    if (headA.length >= 4 && headB.length >= 4) {
        const setB = new Set(headB);
        let headHit = 0;
        for (const w of headA) {
            if (setB.has(w)) headHit++;
        }
        const headScore = headHit / Math.max(headA.length, headB.length, 1);
        return Math.max(jaccard, (headScore * 0.7) + (jaccard * 0.3));
    }
    return jaccard;
}

/**
 * Content-based page pairing when page counts diverge (inserts/deletes).
 * Falls back cleanly when signatures are too weak.
 */
function alignPagesByContent(leftPages, rightPages, visualByPage = null) {
    const leftSigs = leftPages.map(pageSignature);
    const rightSigs = rightPages.map(pageSignature);
    const usedRight = new Set();
    const alignment = [];
    let matchCount = 0;

    const tryMatch = (li) => {
        let best = -1;
        let bestScore = 0;
        for (let ri = 0; ri < rightPages.length; ri++) {
            if (usedRight.has(ri)) continue;
            const score = pageSigSimilarity(leftSigs[li], rightSigs[ri]);
            // Prefer nearby page indexes when scores are close.
            const indexPenalty = Math.abs(li - ri) * 0.015;
            const adjusted = score - indexPenalty;
            if (adjusted > bestScore) {
                bestScore = adjusted;
                best = ri;
            }
        }
        if (best >= 0 && bestScore >= PAGE_CONTENT_MATCH) {
            return best;
        }
        return -1;
    };

    let li = 0;
    let ri = 0;
    while (li < leftPages.length || ri < rightPages.length) {
        if (li < leftPages.length && ri < rightPages.length && !usedRight.has(ri)) {
            const samePos = pageSigSimilarity(leftSigs[li], rightSigs[ri]);
            if (samePos >= PAGE_CONTENT_MATCH) {
                usedRight.add(ri);
                const pageKey = leftPages[li]?.page || rightPages[ri]?.page;
                alignment.push({
                    type: 'match',
                    leftPage: leftPages[li].page,
                    rightPage: rightPages[ri].page,
                    left: leftPages[li],
                    right: rightPages[ri],
                    pairedBy: 'content',
                    visualMarks: visualByPage?.get?.(pageKey) || null,
                });
                matchCount++;
                li++;
                ri++;
                continue;
            }
        }

        if (li < leftPages.length) {
            const matchedRi = tryMatch(li);
            if (matchedRi >= 0) {
                while (ri < matchedRi) {
                    if (!usedRight.has(ri)) {
                        alignment.push({
                            type: 'added',
                            leftPage: null,
                            rightPage: rightPages[ri].page,
                            left: null,
                            right: rightPages[ri],
                            pairedBy: 'content',
                            visualMarks: null,
                        });
                        usedRight.add(ri);
                    }
                    ri++;
                }
                usedRight.add(matchedRi);
                const pageKey = leftPages[li]?.page || rightPages[matchedRi]?.page;
                alignment.push({
                    type: 'match',
                    leftPage: leftPages[li].page,
                    rightPage: rightPages[matchedRi].page,
                    left: leftPages[li],
                    right: rightPages[matchedRi],
                    pairedBy: 'content',
                    visualMarks: visualByPage?.get?.(pageKey) || null,
                });
                matchCount++;
                li++;
                ri = matchedRi + 1;
                continue;
            }

            alignment.push({
                type: 'removed',
                leftPage: leftPages[li].page,
                rightPage: null,
                left: leftPages[li],
                right: null,
                pairedBy: 'content',
                visualMarks: null,
            });
            li++;
            continue;
        }

        if (ri < rightPages.length) {
            if (!usedRight.has(ri)) {
                alignment.push({
                    type: 'added',
                    leftPage: null,
                    rightPage: rightPages[ri].page,
                    left: null,
                    right: rightPages[ri],
                    pairedBy: 'content',
                    visualMarks: null,
                });
            }
            ri++;
        }
    }

    return { alignment, matchCount };
}

function alignPagesSmart(leftPages, rightPages, visualByPage = null) {
    const similarity = documentSimilarity(leftPages, rightPages);
    // Fast path: real PDF page indices side-by-side (p.N ↔ p.N).
    const positionAlign = alignPagesByPosition(leftPages, rightPages, visualByPage);

    let matched = 0;
    let weak = 0;
    let forceUnmatch = false;
    for (const slot of positionAlign) {
        if (slot?.type !== 'match' || !slot.left || !slot.right) continue;
        matched += 1;
        const score = pageSigSimilarity(pageSignature(slot.left), pageSignature(slot.right));
        slot.bodyScore = score;
        if (score < PAGE_CONTENT_MATCH) weak += 1;
        if (score < PAGE_FORCE_UNMATCH) forceUnmatch = true;
    }

    const multiPage = Math.max(leftPages.length, rightPages.length) > 1;
    const weakRatio = matched > 0 ? weak / matched : 0;
    const shouldLcs = multiPage && (
        weakRatio >= PAGE_ALIGN_WEAK_RATIO
        || forceUnmatch
        || (similarity >= DOC_SIMILARITY_INDEX_FALLBACK && weakRatio > 0)
    );

    if (shouldLcs) {
        const lcs = alignPagesByLcs(leftPages, rightPages, visualByPage);
        // Defensive: never blank the compare if LCS degenerates.
        if (lcs?.alignment?.length && lcs.matchCount > 0) {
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
        matchCount: countAlignmentMatches(positionAlign),
    };
}

/**
 * Order-preserving LCS page alignment — pairs corresponding content even when
 * inserts/deletes shift page numbers (prev p.3 ↔ new p.5).
 * Visual tile hashes only break near-ties in text body scores.
 */
function alignPagesByLcs(leftPages, rightPages, visualByPage = null) {
    const leftSigs = leftPages.map(pageSignature);
    const rightSigs = rightPages.map(pageSignature);
    const leftIdx = leftPages.map((_, i) => i);
    const rightIdx = rightPages.map((_, i) => i);

    const visualTieOk = (li, ri) => {
        const leftKey = leftPages[li]?.page;
        const rightKey = rightPages[ri]?.page;
        const lv = visualByPage?.get?.(leftKey);
        const rv = visualByPage?.get?.(rightKey);
        // visualByPage normally holds mark overlays; optional .hash for tie-break.
        if (!lv?.hash || !rv?.hash) return true;
        return visualHashDiff(lv.hash, rv.hash) <= 0.18;
    };

    const ops = lcsOps(leftIdx, rightIdx, (li, ri) => {
        const score = pageSigSimilarity(leftSigs[li], rightSigs[ri]);
        if (score >= PAGE_ALIGN_MATCH) return true;
        // Near-threshold: allow match only when visual tiles also agree.
        if (score >= PAGE_ALIGN_MATCH - 0.06 && visualTieOk(li, ri)) return true;
        return false;
    });

    const alignment = [];
    let matchCount = 0;
    for (const op of ops) {
        if (op.k === 'eq') {
            const li = op.left;
            const ri = op.right;
            const pageKey = leftPages[li]?.page || rightPages[ri]?.page;
            const bodyScore = pageSigSimilarity(leftSigs[li], rightSigs[ri]);
            alignment.push({
                type: 'match',
                leftPage: leftPages[li].page,
                rightPage: rightPages[ri].page,
                left: leftPages[li],
                right: rightPages[ri],
                pairedBy: 'content-lcs',
                visualMarks: visualByPage?.get?.(pageKey) || null,
                bodyScore,
            });
            matchCount++;
        } else if (op.k === 'del') {
            const li = op.left;
            alignment.push({
                type: 'removed',
                leftPage: leftPages[li].page,
                rightPage: null,
                left: leftPages[li],
                right: null,
                pairedBy: 'content-lcs',
                visualMarks: null,
            });
        } else if (op.k === 'ins') {
            const ri = op.right;
            alignment.push({
                type: 'added',
                leftPage: null,
                rightPage: rightPages[ri].page,
                left: null,
                right: rightPages[ri],
                pairedBy: 'content-lcs',
                visualMarks: null,
            });
        }
    }
    return { alignment, matchCount };
}

/**
 * Document + sentence aware matching.
 * 1) Pair identical/near-identical lines anywhere in either PDF (handles page shifts).
 * 2) Same sentences → no highlights.
 * 3) Related sentences → word highlight only where words differ.
 * 4) Unmatched lines → document word surplus (true adds/removes).
 */
function collectDocumentLines(pages) {
    const lines = [];
    for (const page of pages || []) {
        if (page?.unchanged) continue;
        for (const line of clusterTokensIntoLines(page?.tokens || [])) {
            if (!line.tokens.length) continue;
            line.page = page.page || 0;
            lines.push(line);
        }
    }
    return lines;
}

function lineTextSimilarity(a, b) {
    if (!a || !b) return 0;
    if (a.significant && b.significant && a.significant === b.significant) return 1;
    if (a.text && b.text && a.text === b.text) return 1;
    return pageTextSimilarity(a.tokens || [], b.tokens || []);
}

/** Mark every token in a sentence (including short words) for continuous bands. */
function annotateTokensAsKind(tokens, kind) {
    for (const t of tokens || []) {
        if (t?.norm && !isUnreliableOcrToken(t)) {
            t.__diff = kind;
        }
    }
}

/**
 * Merge same-kind tokens into continuous highlight bands (sentence look, not
 * per-word speckles).
 */
function markFromTokenGroup(kind, tokens) {
    const list = (tokens || []).filter(Boolean);
    if (!list.length) return null;
    const withBox = list.filter((t) => t.box && Number.isFinite(t.box.x));
    if (withBox.length) {
        let minX = Infinity;
        let minY = Infinity;
        let maxX = -Infinity;
        let maxY = -Infinity;
        for (const t of withBox) {
            minX = Math.min(minX, t.box.x);
            minY = Math.min(minY, t.box.y);
            maxX = Math.max(maxX, t.box.x + (Number(t.box.w) || 0));
            maxY = Math.max(maxY, t.box.y + (Number(t.box.h) || 0));
        }
        return {
            k: kind,
            box: {
                x: minX,
                y: minY,
                w: Math.max(maxX - minX, 0.01),
                h: Math.max(maxY - minY, 0.008),
            },
            sentence: true,
        };
    }
    return markFromToken(kind, list[0]);
}

/**
 * Draftable-style continuous bands: one highlight per visual line of a change.
 * Only paints tokens that carry the diff kind — never fills unmarked neighbors
 * (unchanged words stay clear).
 */
function sentenceMarksFromTokens(tokens, kind) {
    const marked = (tokens || []).filter((t) => t && t.__diff === kind);
    if (!marked.length) return [];

    const lineMap = new Map();
    const allLines = clusterTokensIntoLines(tokens || []);
    for (const line of allLines) {
        const lineMarked = (line.tokens || []).filter((t) => t.__diff === kind);
        if (!lineMarked.length) continue;
        // For remove/add lines that are mostly one kind, paint the whole line.
        // For yellow edits, only paint the changed words so identical text stays clear.
        const ratio = lineMarked.length / Math.max(line.tokens.length, 1);
        const paintToks = (kind !== 'chg' && ratio >= 0.45) ? line.tokens : lineMarked;
        const key = `${tokenSortY(paintToks[0]).toFixed(4)}`;
        if (!lineMap.has(key)) lineMap.set(key, []);
        lineMap.get(key).push(...paintToks);
    }

    if (!lineMap.size) {
        const sorted = marked.slice().sort((a, b) => {
            const dy = tokenSortY(a) - tokenSortY(b);
            if (Math.abs(dy) > LINE_Y_TOL) return dy;
            return tokenSortX(a) - tokenSortX(b);
        });
        const groups = [];
        let cur = [];
        for (const t of sorted) {
            if (!cur.length) {
                cur = [t];
                continue;
            }
            const prev = cur[cur.length - 1];
            const sameLine = Math.abs(tokenSortY(t) - tokenSortY(prev)) <= LINE_Y_TOL * 2;
            if (sameLine) cur.push(t);
            else {
                groups.push(cur);
                cur = [t];
            }
        }
        if (cur.length) groups.push(cur);
        return groups.map((g) => markFromTokenGroup(kind, g)).filter(Boolean);
    }

    return [...lineMap.values()]
        .map((g) => {
            const mark = markFromTokenGroup(kind, g);
            if (mark) mark.sentence = true;
            return mark;
        })
        .filter(Boolean);
}

function marksFromDocAnnotation(tokens, kind) {
    return sentenceMarksFromTokens(tokens, kind);
}

function wordDiffMarksFromDocAnnotation(leftTokens, rightTokens, slot = null) {
    if (slot?.left?.unchanged && slot?.right?.unchanged) {
        return emptyMarks();
    }
    const leftDel = marksFromDocAnnotation(leftTokens, 'del');
    const leftChg = marksFromDocAnnotation(leftTokens, 'chg');
    const rightIns = marksFromDocAnnotation(rightTokens, 'ins');
    const rightChg = marksFromDocAnnotation(rightTokens, 'chg');
    const leftMarks = leftDel.concat(leftChg);
    const rightMarks = rightIns.concat(rightChg);
    const del = leftDel.length;
    const ins = rightIns.length;
    const chg = Math.max(leftChg.length, rightChg.length);
    const result = { leftMarks, rightMarks, del, ins, chg };
    const denom = Math.max((leftTokens || []).length, (rightTokens || []).length, 1);
    if (denom >= 30 && (del + ins + chg) / denom >= DENSE_REWRITE_RATIO) {
        result.denseRewrite = true;
    }
    return ensureDiffVisible(result, leftTokens || [], rightTokens || []);
}

function annotateDocumentWordDiff(leftPages, rightPages) {
    for (const pages of [leftPages, rightPages]) {
        for (const page of pages || []) {
            for (const t of page?.tokens || []) {
                if (t && '__diff' in t) delete t.__diff;
            }
        }
    }

    const leftLines = collectDocumentLines(leftPages);
    const rightLines = collectDocumentLines(rightPages);
    const usedRight = new Set();
    const paired = [];

    const tryPair = (minScore) => {
        for (let li = 0; li < leftLines.length; li++) {
            if (paired.some((p) => p.left === leftLines[li])) continue;
            let best = -1;
            let bestScore = 0;
            for (let ri = 0; ri < rightLines.length; ri++) {
                if (usedRight.has(ri)) continue;
                const raw = lineTextSimilarity(leftLines[li], rightLines[ri]);
                // Prefer same/nearby pages so a new p.3 paragraph is not paired
                // with a loosely similar deleted line from p.20.
                const pageGap = Math.abs((leftLines[li].page || 0) - (rightLines[ri].page || 0));
                const score = raw - Math.min(pageGap, 8) * 0.025;
                if (score > bestScore) {
                    bestScore = score;
                    best = ri;
                }
            }
            if (best < 0 || bestScore < minScore) continue;

            // Short headings need a stronger match (Article I vs Article II).
            const shortHeading = (leftLines[li].tokens.length <= 6)
                || (rightLines[best].tokens.length <= 6);
            if (shortHeading && bestScore < Math.max(minScore, 0.88)) {
                continue;
            }

            usedRight.add(best);
            paired.push({ left: leftLines[li], right: rightLines[best], score: bestScore });
        }
    };

    // Exact/near-exact sentences first so short headings don't steal the wrong pair.
    tryPair(LINE_MATCH_SAME);
    tryPair(LINE_MATCH_RELATED);

    const leftPaired = new Set(paired.map((p) => p.left));
    const rightPaired = new Set(paired.map((p) => p.right));

    // Phase 2: identical sentences stay clean; near-matches get line/word diffs.
    for (const pair of paired) {
        if (pair.score >= LINE_MATCH_SAME) {
            continue; // exact/near-exact sentence — no highlights
        }
        annotateLineDiffWithinBlocks(pair.left, pair.right);
    }

    // Phase 3: unmatched lines are true inserts/deletes.
    // Do NOT frequency-match leftovers across the whole document — that cancels
    // new sentences that share common words with deleted sentences elsewhere.
    annotateTokensAsKind(
        leftLines.filter((l) => !leftPaired.has(l)).flatMap((l) => l.tokens),
        'del'
    );
    annotateTokensAsKind(
        rightLines.filter((l) => !rightPaired.has(l)).flatMap((l) => l.tokens),
        'ins'
    );
}

/** Count-based partition — shared words (incl. OCR fuzzy) drop out of the leftover lists. */
function frequencyPartition(leftTokens, rightTokens) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);

    const rightBuckets = new Map();
    for (const t of right) {
        if (!rightBuckets.has(t.norm)) rightBuckets.set(t.norm, []);
        rightBuckets.get(t.norm).push(t);
    }

    const leftUnmatched = [];
    for (const lt of left) {
        let bucket = rightBuckets.get(lt.norm);
        if (!bucket?.length) {
            bucket = findFuzzyBucket(lt, rightBuckets);
        }
        if (bucket?.length) {
            bucket.pop();
        } else {
            leftUnmatched.push(lt);
        }
    }

    const rightSurplus = [];
    for (const bucket of rightBuckets.values()) {
        while (bucket.length) {
            rightSurplus.push(bucket.pop());
        }
    }
    return { leftUnmatched, rightSurplus };
}

/** Count-based diff — shared words (incl. OCR fuzzy) stay unhighlighted. */
function wordDiffMarksFrequency(leftTokens, rightTokens) {
    const { leftUnmatched, rightSurplus } = frequencyPartition(leftTokens, rightTokens);
    return pairUnmatchedTokens(leftUnmatched, rightSurplus);
}

/**
 * Best body diff: cancel identical vocabulary, then LCS the leftovers so
 * substitutions (Director→Head, process→processes) paint yellow — not red+green.
 */
function wordDiffMarksHybrid(leftTokens, rightTokens) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);
    if (!left.length && !right.length) return emptyMarks();
    if (pageTextSimilarity(left, right) >= PAGE_SIMILARITY_SKIP) return emptyMarks();

    const { leftUnmatched, rightSurplus } = frequencyPartition(left, right);
    if (!leftUnmatched.length && !rightSurplus.length) return emptyMarks();

    // Ordered LCS on leftovers → del+ins pairs become yellow "changed".
    const lcs = wordLcsMarks(leftUnmatched, rightSurplus);
    // Also try spatial promotion in case LCS order is scrambled by OCR.
    const spatial = wordDiffMarksFrequencySmart(leftUnmatched, rightSurplus);

    const lcsChg = lcs.chg || 0;
    const spatChg = spatial.chg || 0;
    const lcsHarsh = (lcs.del || 0) + (lcs.ins || 0);
    const spatHarsh = (spatial.del || 0) + (spatial.ins || 0);

    // Prefer the result with more yellow and fewer harsh red/green.
    if (lcsChg > spatChg) return lcs;
    if (spatChg > lcsChg) return spatial;
    if (lcsHarsh <= spatHarsh) return lcs;
    return spatial;
}

/**
 * Frequency cancel + near-position substitutions as yellow.
 * Best for OCR pages where the same paragraph exists on both sides with small edits.
 */
function wordDiffMarksFrequencySmart(leftTokens, rightTokens) {
    const base = wordDiffMarksFrequency(leftTokens, rightTokens);
    // Promote adjacent del+ins that sit near each other into yellow "changed".
    const leftDel = (base.leftMarks || []).filter((m) => m.k === 'del' && m.box);
    const rightIns = (base.rightMarks || []).filter((m) => m.k === 'ins' && m.box);
    if (!leftDel.length || !rightIns.length) return base;

    const usedR = new Set();
    const leftMarks = [];
    const rightMarks = [];
    let del = 0;
    let ins = 0;
    let chg = 0;

    const otherLeft = (base.leftMarks || []).filter((m) => m.k !== 'del');
    const otherRight = (base.rightMarks || []).filter((m) => m.k !== 'ins');
    leftMarks.push(...otherLeft);
    rightMarks.push(...otherRight);
    chg += otherLeft.filter((m) => m.k === 'chg').length;

    for (const lm of leftDel) {
        let best = -1;
        let bestDist = Infinity;
        for (let ri = 0; ri < rightIns.length; ri++) {
            if (usedR.has(ri)) continue;
            const rm = rightIns[ri];
            const dx = (lm.box.x + lm.box.w / 2) - (rm.box.x + rm.box.w / 2);
            const dy = (lm.box.y + lm.box.h / 2) - (rm.box.y + rm.box.h / 2);
            // Prefer same row (small dy) even when columns shifted.
            const dist = Math.abs(dy) * 2.2 + Math.abs(dx) * 0.55;
            if (dist < bestDist) {
                bestDist = dist;
                best = ri;
            }
        }
        // Same band / nearby cell → treat as edit (yellow), not remove+add.
        if (best >= 0 && bestDist <= SMART_CHG_RADIUS) {
            usedR.add(best);
            leftMarks.push({ ...lm, k: 'chg' });
            rightMarks.push({ ...rightIns[best], k: 'chg' });
            chg++;
        } else {
            leftMarks.push(lm);
            del++;
        }
    }
    for (let ri = 0; ri < rightIns.length; ri++) {
        if (usedR.has(ri)) continue;
        rightMarks.push(rightIns[ri]);
        ins++;
    }
    return { leftMarks, rightMarks, del, ins, chg };
}

/** Low-confidence OCR is retained for matching but should not create a diff alone. */
function isUnreliableOcrToken(token) {
    if (!token?.ocr) return false;
    const confidence = ocrConfidence(token.conf);
    if (confidence === null) return false;
    const length = String(token.norm || '').length;
    return confidence < 30 || (confidence < 42 && length <= 3);
}

/** Tiny function words and unreliable OCR clutter highlights without helping reviewers. */
function isNoiseDiffToken(token) {
    const n = token?.norm || '';
    if (!n) return true;
    if (isUnreliableOcrToken(token)) return true;
    // Keep single digits (Rev. 0→1) and 2-char codes; only drop true function words.
    if (NOISE_DIFF_WORDS.has(n)) return true;
    if (n.length <= 2 && !/\d/.test(n) && !/^[a-z]{2}$/i.test(n)) return true;
    return false;
}

/** Pair leftover tokens as del/ins only. OCR-fuzzy equals stay unhighlighted. */
function pairUnmatchedTokens(leftUnmatched, rightSurplus) {
    const leftMarks = [];
    const rightMarks = [];
    const usedLeft = new Set();
    const usedRight = new Set();
    let del = 0;
    let ins = 0;

    // Second-chance fuzzy match (OCR variants) — same section soft-key only.
    for (let li = 0; li < leftUnmatched.length; li++) {
        const lt = leftUnmatched[li];
        const leftKey = tokenSectionMatchKey(lt);
        let bestIdx = -1;
        let bestScore = Infinity;
        for (let ri = 0; ri < rightSurplus.length; ri++) {
            if (usedRight.has(ri)) continue;
            const rt = rightSurplus[ri];
            if (tokenSectionMatchKey(rt) !== leftKey) continue;
            if (!tokensEqual(lt, rt)) continue;
            const score = tokenNearScore(lt, rt);
            const ranked = Number.isFinite(score) ? score : 0;
            if (ranked < bestScore) {
                bestScore = ranked;
                bestIdx = ri;
            }
        }
        if (bestIdx >= 0) {
            usedLeft.add(li);
            usedRight.add(bestIdx);
        }
    }

    for (let li = 0; li < leftUnmatched.length; li++) {
        if (usedLeft.has(li)) continue;
        const lt = leftUnmatched[li];
        if (isNoiseDiffToken(lt)) continue;
            const lm = markFromToken('del', lt);
            if (lm) leftMarks.push(lm);
            del++;
    }

    for (let ri = 0; ri < rightSurplus.length; ri++) {
        if (usedRight.has(ri)) continue;
        const rt = rightSurplus[ri];
        if (isNoiseDiffToken(rt)) continue;
        const rm = markFromToken('ins', rt);
        if (rm) rightMarks.push(rm);
        ins++;
    }

    return { leftMarks, rightMarks, del, ins, chg: 0 };
}

function tokenCenter(token) {
    const box = token?.box;
    if (!box || !Number.isFinite(box.x)) return null;
    return {
        x: box.x + (Number(box.w) || 0) / 2,
        y: box.y + (Number(box.h) || 0) / 2,
    };
}

function tokenNear(a, b, radius = SPATIAL_MATCH_RADIUS) {
    const ca = tokenCenter(a);
    const cb = tokenCenter(b);
    if (!ca || !cb) return false;
    const dx = ca.x - cb.x;
    const dy = ca.y - cb.y;
    return Math.hypot(dx, dy) <= radius;
}

function tokenNearScore(a, b) {
    const ca = tokenCenter(a);
    const cb = tokenCenter(b);
    if (!ca || !cb) return Infinity;
    return Math.hypot(ca.x - cb.x, ca.y - cb.y);
}

/**
 * Position-aware OCR diff for forms: same-cell value edits → yellow "changed".
 * Not used for narrative policy rewrites (those use line-aware LCS).
 */
function wordDiffMarksSpatial(leftTokens, rightTokens) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);
    const leftMarks = [];
    const rightMarks = [];
    const usedRight = new Set();
    const leftUnmatched = [];
    let del = 0;
    let ins = 0;
    let chg = 0;

    for (const lt of left) {
        let bestExact = -1;
        let bestExactScore = Infinity;
        let bestNear = -1;
        let bestNearScore = Infinity;

        for (let ri = 0; ri < right.length; ri++) {
            if (usedRight.has(ri)) continue;
            const rt = right[ri];
            const score = tokenNearScore(lt, rt);
            if (score === Infinity) continue;

            if (lt.norm === rt.norm || tokensEqual(lt, rt)) {
                if (score < bestExactScore) {
                    bestExactScore = score;
                    bestExact = ri;
                }
            } else if (score <= SPATIAL_MATCH_RADIUS && score < bestNearScore) {
                bestNearScore = score;
                bestNear = ri;
            }
        }

        if (bestExact >= 0 && bestExactScore <= SPATIAL_MATCH_RADIUS * 1.8) {
            usedRight.add(bestExact);
            continue;
        }

        if (bestNear >= 0) {
            const rt = right[bestNear];
            usedRight.add(bestNear);
            const lm = markFromToken('chg', lt);
            const rm = markFromToken('chg', rt);
            if (lm) leftMarks.push(lm);
            if (rm) rightMarks.push(rm);
            chg++;
            continue;
        }

        leftUnmatched.push(lt);
    }

    const rightSurplus = [];
    for (let ri = 0; ri < right.length; ri++) {
        if (!usedRight.has(ri)) rightSurplus.push(right[ri]);
    }

    const freq = pairUnmatchedTokens(leftUnmatched, rightSurplus);
    return {
        leftMarks: leftMarks.concat(freq.leftMarks),
        rightMarks: rightMarks.concat(freq.rightMarks),
        del: del + freq.del,
        ins: ins + freq.ins,
        chg: chg + freq.chg,
    };
}

function tokenSortY(token) {
    if (token?.box && Number.isFinite(token.box.y)) return token.box.y;
    if (token?.item?.transform) return Number(token.item.transform[5]) || 0;
    return 0;
}

function tokenSortX(token) {
    if (token?.box && Number.isFinite(token.box.x)) return token.box.x;
    if (token?.item?.transform) return Number(token.item.transform[4]) || 0;
    return 0;
}

/** Cluster tokens into reading-order lines — keeps original token refs for annotation. */
function clusterTokensIntoLines(tokens, yTol = LINE_Y_TOL) {
    const sorted = (tokens || [])
        .filter((t) => t && t.norm)
        .slice()
        .sort((a, b) => {
            const dy = tokenSortY(a) - tokenSortY(b);
            if (Math.abs(dy) > yTol) return dy;
            return tokenSortX(a) - tokenSortX(b);
        });

    const lines = [];
    for (const t of sorted) {
        const y = tokenSortY(t);
        const last = lines[lines.length - 1];
        if (last && Math.abs(last.y - y) <= yTol) {
            last.tokens.push(t);
            last.y = (last.y * (last.tokens.length - 1) + y) / last.tokens.length;
        } else {
            lines.push({ y, tokens: [t], text: '' });
        }
    }
    for (const line of lines) {
        line.tokens.sort((a, b) => tokenSortX(a) - tokenSortX(b));
        line.text = line.tokens.map((t) => t.norm).join(' ');
        line.significant = line.tokens
            .filter((t) => !isNoiseDiffToken(t))
            .map((t) => t.norm)
            .join(' ');
    }
    return lines;
}

function lineRawText(line) {
    return (line?.tokens || []).map((t) => String(t.t || '').trim()).filter(Boolean).join(' ');
}

function lineIsAllCaps(line) {
    const letters = lineRawText(line).replace(/[^a-zA-Z]/g, '');
    return letters.length >= 8 && letters === letters.toUpperCase();
}

function lineIsBlockStarter(line) {
    const toks = line?.tokens || [];
    if (!toks.length) return false;
    const first = String(toks[0].t || '').trim();
    const raw = lineRawText(line);
    if (/^(whereas|now|therefore|resolved|resolving|article|section|excerpt|excerpts|certification|approving)$/i.test(first)) {
        return true;
    }
    if (/^bot$/i.test(first) && /resolution/i.test(raw)) return true;
    if (/^resolution$/i.test(first)) return true;
    if (/^to$/i.test(first) && /whom/i.test(raw)) return true;
    if (/^this$/i.test(first) && /certify/i.test(raw)) return true;
    if (/^issued$/i.test(first)) return true;
    if (/^approved\.?$/i.test(first) && toks.length <= 3) return true;
    return false;
}

/**
 * Draftable-style paragraph blocks: discourse starters + vertical gaps +
 * ALL-CAPS title runs stay together until prose resumes.
 */
function clusterTokensIntoBlocks(tokens) {
    const lines = clusterTokensIntoLines(tokens);
    if (!lines.length) return [];

    const blocks = [];
    let currentLines = [];
    let currentWasCaps = null;

    const finalize = () => {
        if (!currentLines.length) return;
        const sentTokens = currentLines.flatMap((l) => l.tokens);
        currentLines = [];
        currentWasCaps = null;
        if (!sentTokens.length) return;
        blocks.push({
            tokens: sentTokens,
            text: sentTokens.map((t) => t.norm).join(' '),
            significant: sentTokens
                .filter((t) => !isNoiseDiffToken(t))
                .map((t) => t.norm)
                .join(' '),
            y: tokenSortY(sentTokens[0]),
        });
    };

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const caps = lineIsAllCaps(line);
        const starter = lineIsBlockStarter(line);
        const prev = currentLines[currentLines.length - 1];
        const gap = prev ? Math.abs(line.y - prev.y) : 0;

        if (currentLines.length) {
            if (starter) {
                finalize();
            } else if (gap > 0.038) {
                finalize();
            } else if (currentWasCaps === true && !caps) {
                // Leaving a title block into mixed-case body.
                const raw = lineRawText(line);
                if (/[a-z]/.test(raw) && raw.replace(/[^a-zA-Z]/g, '').length >= 12) {
                    finalize();
                }
            }
        }

        currentLines.push(line);
        if (currentWasCaps === null) currentWasCaps = caps;
        else currentWasCaps = currentWasCaps && caps;
    }
    finalize();
    return blocks.filter((b) => b.tokens.length);
}

/**
 * Split paragraph/page tokens into sentence-sized units for precise edit analysis.
 * Breaks on . ! ? ; and on large vertical gaps / discourse starters.
 */
function clusterTokensIntoSentences(tokens) {
    const lines = clusterTokensIntoLines(tokens);
    if (!lines.length) return [];

    const sentences = [];
    let current = [];

    const flush = () => {
        if (!current.length) return;
        const sentTokens = current.flatMap((l) => l.tokens);
        current = [];
        if (!sentTokens.length) return;
        sentences.push({
            tokens: sentTokens,
            text: sentTokens.map((t) => t.norm).join(' '),
            significant: sentTokens
                .filter((t) => !isNoiseDiffToken(t))
                .map((t) => t.norm)
                .join(' '),
            y: tokenSortY(sentTokens[0]),
        });
    };

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        const starter = lineIsBlockStarter(line);
        const prev = current[current.length - 1];
        const gap = prev ? Math.abs(line.y - prev.y) : 0;

        if (current.length && (starter || gap > 0.032)) {
            flush();
        }

        // Split a single visual line into sentences on punctuation.
        const parts = [];
        let buf = [];
        for (const t of line.tokens) {
            buf.push(t);
            const raw = String(t.t || t.norm || '');
            if (/[.!?;:]$/.test(raw) && buf.length >= 3) {
                parts.push(buf);
                buf = [];
            }
        }
        if (buf.length) parts.push(buf);

        if (parts.length <= 1) {
            current.push(line);
        } else {
            for (const part of parts) {
                if (current.length) flush();
                current.push({
                    y: line.y,
                    tokens: part,
                    text: part.map((t) => t.norm).join(' '),
                });
                flush();
            }
        }
    }
    flush();
    return sentences.filter((s) => s.tokens.length);
}

/**
 * Sentence-aware page body diff:
 * identical sentences stay clear; related sentences get word-level yellow;
 * leftovers frequency+LCS so shared vocabulary never paints red/green.
 */
function wordDiffMarksSentenceAware(leftTokens, rightTokens) {
    const leftAll = prepareTokensForDiff(leftTokens);
    const rightAll = prepareTokensForDiff(rightTokens);
    if (!leftAll.length && !rightAll.length) return emptyMarks();
    if (!leftAll.length) {
        return wordDiffMarksHybrid([], rightAll);
    }
    if (!rightAll.length) {
        return wordDiffMarksHybrid(leftAll, []);
    }

    const leftSents = clusterTokensIntoSentences(leftAll);
    const rightSents = clusterTokensIntoSentences(rightAll);

    // Too sparse to sentence-pair — hybrid the whole page.
    if (leftSents.length < 2 || rightSents.length < 2) {
        return wordDiffMarksHybrid(leftAll, rightAll);
    }

    const scored = [];
    for (let li = 0; li < leftSents.length; li++) {
        for (let ri = 0; ri < rightSents.length; ri++) {
            const score = sentenceUpdateSimilarity(leftSents[li], rightSents[ri]);
            if (score < LINE_MATCH_SOFT) continue;
            const dy = Math.abs((leftSents[li].y || 0) - (rightSents[ri].y || 0));
            scored.push({ li, ri, score: score - Math.min(dy, 0.35) * 0.08 });
        }
    }
    scored.sort((a, b) => b.score - a.score);

    const usedL = new Set();
    const usedR = new Set();
    const paired = [];
    for (const row of scored) {
        if (usedL.has(row.li) || usedR.has(row.ri)) continue;
        usedL.add(row.li);
        usedR.add(row.ri);
        paired.push(row);
    }

    let result = emptyMarks();
    for (const { li, ri, score } of paired) {
        if (score >= LINE_MATCH_SAME) continue;
        const lt = leftSents[li].tokens;
        const rt = rightSents[ri].tokens;
        // Related sentence: hybrid → yellow on real substitutions.
        result = mergeMarkResults(result, wordDiffMarksHybrid(lt, rt));
    }

    const unpairedL = [];
    const unpairedR = [];
    for (let li = 0; li < leftSents.length; li++) {
        if (!usedL.has(li)) unpairedL.push(...leftSents[li].tokens);
    }
    for (let ri = 0; ri < rightSents.length; ri++) {
        if (!usedR.has(ri)) unpairedR.push(...rightSents[ri].tokens);
    }
    if (unpairedL.length || unpairedR.length) {
        result = mergeMarkResults(result, wordDiffMarksHybrid(unpairedL, unpairedR));
    }

    // Safety: dense harsh paint while vocab overlaps → pure hybrid on full page.
    const pageSim = pageTextSimilarity(leftAll, rightAll);
    const painted = countPaintableMarks(result);
    const denom = Math.max(leftAll.length, rightAll.length, 1);
    const harsh = (result.del || 0) + (result.ins || 0);
    if (pageSim >= PAGE_VOCAB_RESCUE && (painted / denom >= DENSE_PAINT_RESCUE || harsh > (result.chg || 0) * 3)) {
        return wordDiffMarksHybrid(leftAll, rightAll);
    }
    return result;
}

/** Forms keep labels in place; narrative rewrites do not. */
function pageLooksLikeForm(leftTokens, rightTokens) {
    const all = [...leftTokens, ...rightTokens];
    if (all.length < 24) return false;
    // Scanned policy PDFs are almost all OCR — never use spatial form matching
    // (it paints yellow "changed" on nearby different words and looks noisy).
    const ocrRatio = all.filter((t) => t.ocr).length / all.length;
    if (ocrRatio > 0.45) return false;
    const withBox = all.filter((t) => t.box).length;
    if (withBox / all.length < 0.85) return false;
    const avgLen = all.reduce((s, t) => s + (t.norm?.length || 0), 0) / all.length;
    const sim = pageTextSimilarity(leftTokens, rightTokens);
    return avgLen <= 8 && sim >= 0.45;
}

function approxVisualMarks() {
    // Region/tile boxes are intentionally disabled — reviewers need word highlights only.
    return emptyMarks();
}

function wordDiffMarks(leftTokens, rightTokens, slot = null) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);

    if (slot?.left?.unchanged && slot?.right?.unchanged) {
        return emptyMarks();
    }

    if (!left.length && !right.length) {
        return emptyMarks();
    }
    if (!left.length) {
        const rightMarks = right.map((t) => markFromToken('ins', t)).filter(Boolean);
        if (!rightMarks.length) {
            return { leftMarks: [], rightMarks: [pageCoverMark('ins')], del: 0, ins: 1, chg: 0 };
        }
        return { leftMarks: [], rightMarks, del: 0, ins: rightMarks.length, chg: 0 };
    }
    if (!right.length) {
        const leftMarks = left.map((t) => markFromToken('del', t)).filter(Boolean);
        if (!leftMarks.length) {
            return { leftMarks: [pageCoverMark('del')], rightMarks: [], del: 1, ins: 0, chg: 0 };
        }
        return { leftMarks, rightMarks: [], del: leftMarks.length, ins: 0, chg: 0 };
    }

    const similarity = pageTextSimilarity(left, right);
    if (similarity >= PAGE_SIMILARITY_SKIP) {
        return emptyMarks();
    }

    // Forms: spatial cell match. Narrative pages: hybrid yellow edits.
    const result = pageLooksLikeForm(left, right)
        ? wordDiffMarksSpatial(left, right)
        : wordDiffMarksHybrid(left, right);

    const changed = result.del + result.ins + result.chg;
    const denom = Math.max(left.length, right.length, 1);
    if (denom >= 30 && changed / denom >= DENSE_REWRITE_RATIO) {
        result.denseRewrite = true;
    }

    return ensureDiffVisible(result, left, right);
}

/** Word LCS → marks painted on both old and new PDF canvases. */
function wordDiffMarksSequential(leftTokens, rightTokens) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);
    const ops = lcsOps(left, right, tokensEqual);
    const leftMarks = [];
    const rightMarks = [];
    let del = 0;
    let ins = 0;
    let chg = 0;

    for (let i = 0; i < ops.length; i++) {
        const op = ops[i];
        const next = ops[i + 1];
        if (op.k === 'eq') continue;

        if (op.k === 'del' && next && next.k === 'ins') {
            const lm = markFromToken('chg', op.left);
            const rm = markFromToken('chg', next.right);
            if (lm) leftMarks.push(lm);
            if (rm) rightMarks.push(rm);
            chg++;
            i++;
            continue;
        }
        if (op.k === 'del') {
            const lm = markFromToken('del', op.left);
            if (lm) leftMarks.push(lm);
            del++;
        } else if (op.k === 'ins') {
            const rm = markFromToken('ins', op.right);
            if (rm) rightMarks.push(rm);
            ins++;
        }
    }

    return { leftMarks, rightMarks, del, ins, chg };
}

function pageTextSimilarity(leftTokens, rightTokens) {
    const left = prepareTokensForDiff(leftTokens);
    const right = prepareTokensForDiff(rightTokens);
    if (!left.length && !right.length) return 1;
    if (!left.length || !right.length) return 0;

    const rightBuckets = new Map();
    for (const t of right) {
        if (!rightBuckets.has(t.norm)) rightBuckets.set(t.norm, []);
        rightBuckets.get(t.norm).push(t);
    }

    let matched = 0;
    for (const t of left) {
        let bucket = rightBuckets.get(t.norm);
        if (!bucket?.length) {
            bucket = findFuzzyBucket(t, rightBuckets);
        }
        if (bucket?.length) {
            bucket.pop();
            matched++;
        }
    }
    return matched / Math.max(left.length, right.length, 1);
}

async function pageVisualHash(doc, pageNum, targetW = 48) {
    const page = await doc.getPage(pageNum);
    const base = page.getViewport({ scale: 1 });
    const scale = targetW / base.width;
    const viewport = page.getViewport({ scale });
    const w = Math.max(12, Math.floor(viewport.width));
    const h = Math.max(12, Math.floor(viewport.height));
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, w, h);
    await page.render({ canvasContext: ctx, viewport }).promise;
    const data = ctx.getImageData(0, 0, w, h).data;
    const bins = new Float32Array(w * h);
    for (let i = 0, p = 0; i < data.length; i += 4, p++) {
        bins[p] = (data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114) / 255;
    }
    return { bins, w, h };
}

function visualHashDiff(a, b) {
    if (!a?.bins || !b?.bins || a.bins.length !== b.bins.length) return 1;
    let diff = 0;
    for (let i = 0; i < a.bins.length; i++) {
        diff += Math.abs(a.bins[i] - b.bins[i]);
    }
    return diff / a.bins.length;
}

/** Resample page hashes to a shared grid so aspect-ratio differences still compare. */
function normalizeVisualHash(hash, tw = VISUAL_NORM_W, th = VISUAL_NORM_H) {
    if (!hash?.bins || !hash.w || !hash.h) return null;
    if (hash.w === tw && hash.h === th) return hash;
    const out = new Float32Array(tw * th);
    for (let y = 0; y < th; y++) {
        for (let x = 0; x < tw; x++) {
            const sx = Math.min(hash.w - 1, Math.floor((x * hash.w) / tw));
            const sy = Math.min(hash.h - 1, Math.floor((y * hash.h) / th));
            out[y * tw + x] = hash.bins[sy * hash.w + sx];
        }
    }
    return { bins: out, w: tw, h: th };
}

/** Region boxes where two page renders differ — last-resort approximate highlights. */
function visualRegionMarks(leftHash, rightHash) {
    const left = normalizeVisualHash(leftHash);
    const right = normalizeVisualHash(rightHash);
    if (!left?.bins || !right?.bins || left.w !== right.w || left.h !== right.h) {
        return null;
    }

    const { w, h } = left;
    const cols = Math.min(VISUAL_TILE_COLS, w);
    const rows = Math.min(VISUAL_TILE_ROWS, h);
    const tileW = Math.max(1, Math.floor(w / cols));
    const tileH = Math.max(1, Math.floor(h / rows));
    const hot = [];

    for (let ty = 0; ty < rows; ty++) {
        for (let tx = 0; tx < cols; tx++) {
            const x0 = tx * tileW;
            const y0 = ty * tileH;
            const x1 = tx === cols - 1 ? w : x0 + tileW;
            const y1 = ty === rows - 1 ? h : y0 + tileH;
            let sum = 0;
            let count = 0;
            for (let y = y0; y < y1; y++) {
                for (let x = x0; x < x1; x++) {
                    const i = y * w + x;
                    sum += Math.abs(left.bins[i] - right.bins[i]);
                    count++;
                }
            }
            const avg = count ? sum / count : 0;
            if (avg >= VISUAL_TILE_DIFF) {
                hot.push({
                    x: x0 / w,
                    y: y0 / h,
                    w: (x1 - x0) / w,
                    h: (y1 - y0) / h,
                });
            }
        }
    }

    if (!hot.length) return null;

    const merged = mergeRegionBoxes(hot);
    const leftMarks = merged.map((box) => ({ k: 'chg', box, approx: true }));
    const rightMarks = merged.map((box) => ({ k: 'chg', box: { ...box }, approx: true }));
    return {
        leftMarks,
        rightMarks,
        del: 0,
        ins: 0,
        chg: merged.length,
        approx: true,
    };
}

function mergeRegionBoxes(boxes) {
    if (!boxes.length) return [];
    const sorted = [...boxes].sort((a, b) => (a.y - b.y) || (a.x - b.x));
    const out = [];
    for (const box of sorted) {
        const last = out[out.length - 1];
        if (
            last
            && Math.abs(last.y - box.y) < 0.01
            && Math.abs((last.x + last.w) - box.x) < 0.02
            && Math.abs(last.h - box.h) < 0.02
        ) {
            const right = Math.max(last.x + last.w, box.x + box.w);
            last.w = right - last.x;
            continue;
        }
        if (
            last
            && Math.abs(last.x - box.x) < 0.01
            && Math.abs((last.y + last.h) - box.y) < 0.02
            && Math.abs(last.w - box.w) < 0.02
        ) {
            const bottom = Math.max(last.y + last.h, box.y + box.h);
            last.h = bottom - last.y;
            continue;
        }
        out.push({ ...box });
    }
    return out;
}

/**
 * Quick visual + text scan.
 * Only skip OCR when BOTH look identical AND rich embedded text agrees.
 * Sparse PDF text (forms, stamps, image-only lines) must always OCR — visual
 * hash at low res routinely missed small additions and falsely said "identical".
 */
async function findUnchangedPagePairs(leftDoc, rightDoc, onProgress) {
    const pairs = [];
    const changedPages = [];
    const visualByPage = new Map();
    const total = Math.min(leftDoc.numPages, rightDoc.numPages);
    const batch = 6;

    for (let start = 1; start <= total; start += batch) {
        const end = Math.min(start + batch - 1, total);
        if (onProgress) onProgress(end, total);

        const jobs = [];
        for (let p = start; p <= end; p++) {
            jobs.push(
                Promise.all([
                    pageVisualHash(leftDoc, p, 64),
                    pageVisualHash(rightDoc, p, 64),
                    pageTextLayer(leftDoc, p),
                    pageTextLayer(rightDoc, p),
                ]).then(([lh, rh, leftLayer, rightLayer]) => {
                    const leftNorm = normalizeVisualHash(lh);
                    const rightNorm = normalizeVisualHash(rh);
                    const visualDiff = visualHashDiff(leftNorm, rightNorm);

                    const lt = tokensFromItems(leftLayer.items, leftLayer.pageWidth, leftLayer.pageHeight);
                    const rt = tokensFromItems(rightLayer.items, rightLayer.pageWidth, rightLayer.pageHeight);
                    const eitherHasText = lt.length > 0 || rt.length > 0;
                    const sparse = lt.length < RICH_EMBEDDED_TEXT || rt.length < RICH_EMBEDDED_TEXT;
                    const textSim = eitherHasText ? pageTextSimilarity(lt, rt) : 1;
                    const textSame = eitherHasText && textSim >= PAGE_SIMILARITY_SKIP;
                    const textClearlyDiffers = eitherHasText && textSim < PAGE_SIMILARITY_SKIP;

                    if (textClearlyDiffers) {
                        changedPages.push(p);
                        return;
                    }

                    // Sparse / image-heavy pages: never skip — OCR must catch stamps & form edits.
                    if (sparse) {
                        changedPages.push(p);
                        return;
                    }

                    // Rich text on both sides + visual match + text agrees.
                    if (visualDiff <= VISUAL_UNCHANGED_THRESHOLD && textSame) {
                    pairs.push({ leftPage: p, rightPage: p });
                        return;
                    }

                    changedPages.push(p);
                })
            );
        }
        await Promise.all(jobs);
        await new Promise((r) => setTimeout(r, 0));
    }

    const maxPages = Math.max(leftDoc.numPages, rightDoc.numPages);
    for (let p = total + 1; p <= maxPages; p++) {
        changedPages.push(p);
    }

    return { pairs, changedPages, visualByPage };
}

/** Full-page wash when a page is only on one side and OCR has no word boxes yet. */
function pageCoverMark(k) {
    return { k, box: { x: 0.015, y: 0.015, w: 0.97, h: 0.97 }, pageCover: true };
}

function mergeMarkResults(...parts) {
    const out = { leftMarks: [], rightMarks: [], del: 0, ins: 0, chg: 0 };
    for (const p of parts) {
        if (!p) continue;
        out.leftMarks.push(...(p.leftMarks || []));
        out.rightMarks.push(...(p.rightMarks || []));
        out.del += p.del || 0;
        out.ins += p.ins || 0;
        out.chg += p.chg || 0;
    }
    return out;
}

function tokensFromStructureWords(words) {
    return (Array.isArray(words) ? words : [])
        .map((w) => {
            const t = String(w?.t || '').trim();
            if (!t) return null;
            const norm = normalizeWord(t);
            if (!norm) return null;
            const x = Number(w.x);
            const y = Number(w.y);
            const bw = Number(w.w);
            const bh = Number(w.h);
            const box = [x, y, bw, bh].every((n) => Number.isFinite(n))
                ? { x, y, w: bw, h: bh }
                : null;
            return { t, norm, ocr: true, item: null, box, conf: w.conf };
        })
        .filter(Boolean);
}

function markTokensKind(tokens, kind) {
    const marks = [];
    let n = 0;
    for (const t of tokens || []) {
        if (!t?.norm || isNoiseDiffToken(t)) continue;
        const m = markFromToken(kind, t);
        if (m) {
            marks.push(m);
            n++;
        }
    }
    return { marks, n };
}

/** Word LCS on two token lists → yellow on substitutions, red/green on true add/del. */
function wordLcsMarks(leftTokens, rightTokens) {
    const left = (leftTokens || []).filter((t) => t?.norm && !isUnreliableOcrToken(t));
    const right = (rightTokens || []).filter((t) => t?.norm && !isUnreliableOcrToken(t));
    const leftMarks = [];
    const rightMarks = [];
    let del = 0;
    let ins = 0;
    let chg = 0;
    if (!left.length && !right.length) return { leftMarks, rightMarks, del, ins, chg };
    if (!left.length) {
        const r = markTokensKind(right, 'ins');
        return { leftMarks: [], rightMarks: r.marks, del: 0, ins: r.n, chg: 0 };
    }
    if (!right.length) {
        const l = markTokensKind(left, 'del');
        return { leftMarks: l.marks, rightMarks: [], del: l.n, ins: 0, chg: 0 };
    }
    if (pageTextSimilarity(left, right) >= PAGE_SIMILARITY_SKIP) {
        return { leftMarks, rightMarks, del, ins, chg };
    }
    const ops = lcsOps(left, right, tokensEqual);
    for (let i = 0; i < ops.length; i++) {
        const op = ops[i];
        const next = ops[i + 1];
        if (op.k === 'eq') continue;
        if (op.k === 'del' && next && next.k === 'ins') {
            if (!isNoiseDiffToken(op.left)) {
                const lm = markFromToken('chg', op.left);
                if (lm) { leftMarks.push(lm); chg++; }
            }
            if (!isNoiseDiffToken(next.right)) {
                const rm = markFromToken('chg', next.right);
                if (rm) rightMarks.push(rm);
            }
            i++;
            continue;
        }
        if (op.k === 'del') {
            if (!isNoiseDiffToken(op.left)) {
                const lm = markFromToken('del', op.left);
                if (lm) { leftMarks.push(lm); del++; }
            }
        } else if (op.k === 'ins') {
            if (!isNoiseDiffToken(op.right)) {
                const rm = markFromToken('ins', op.right);
                if (rm) { rightMarks.push(rm); ins++; }
            }
        }
    }
    return { leftMarks, rightMarks, del, ins, chg };
}

function unitText(unit) {
    return String(unit?.text || unit?.significant || '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

function unitSimilarity(a, b) {
    const ta = unitText(a);
    const tb = unitText(b);
    if (!ta || !tb) return 0;
    if (ta === tb) return 1;
    const left = prepareTokensForDiff(a.tokens || tokensFromStructureWords(a.words));
    const right = prepareTokensForDiff(b.tokens || tokensFromStructureWords(b.words));
    if (left.length && right.length) {
        const bag = pageTextSimilarity(left, right);
        const sent = sentenceUpdateSimilarity(
            {
                tokens: left,
                text: ta,
                significant: left.filter((t) => !isNoiseDiffToken(t)).map((t) => t.norm).join(' '),
            },
            {
                tokens: right,
                text: tb,
                significant: right.filter((t) => !isNoiseDiffToken(t)).map((t) => t.norm).join(' '),
            }
        );
        return Math.max(bag, sent);
    }
    // Fallback character Jaccard on words
    const sa = new Set(ta.split(/\s+/).filter((w) => w.length > 2));
    const sb = new Set(tb.split(/\s+/).filter((w) => w.length > 2));
    if (!sa.size || !sb.size) return 0;
    let hit = 0;
    for (const w of sa) if (sb.has(w)) hit++;
    return hit / Math.max(sa.size, sb.size);
}

function resolveUnitTokens(unit, fallbackTokens) {
    if (unit?.tokens?.length) {
        return unit.tokens.map((t) => (
            t?.box ? { ...t, box: clampBoxToGlyphBand(t.box) } : t
        ));
    }
    const plain = String(unit?.text || unit?.raw || '').trim();
    // Blank cells must not harvest neighboring OCR tokens (caused false header chg).
    if (!plain && !unit?.words?.length) return [];

    const fromWords = tokensFromStructureWords(unit?.words);
    if (fromWords.length) {
        return fromWords.map((t) => (
            t?.box ? { ...t, box: clampBoxToGlyphBand(t.box) } : t
        ));
    }
    // Map unit box onto page tokens — tight band only (reject tall harvested boxes).
    const box = unit?.box || (
        [unit?.x, unit?.y, unit?.w, unit?.h].every((n) => Number.isFinite(Number(n)))
            ? { x: Number(unit.x), y: Number(unit.y), w: Number(unit.w), h: Number(unit.h) }
            : null
    );
    if (box && fallbackTokens?.length) {
        const band = clampBoxToGlyphBand(box, Math.min(0.028, Math.max(box.h || GLYPH_BAND_H, GLYPH_BAND_H)));
        const padX = 0.008;
        const padY = 0.006;
        const hits = fallbackTokens.filter((t) => {
            if (!t?.box) return false;
            const cx = t.box.x + t.box.w / 2;
            const cy = t.box.y + t.box.h / 2;
            return cx >= band.x - padX && cx <= band.x + band.w + padX
                && cy >= band.y - padY && cy <= band.y + band.h + padY;
        });
        if (hits.length) return hits;
        // Fall back to text match when geometry miss (still blank-safe via plain check).
        if (plain) {
            const norms = new Set(
                plain.split(/\s+/).map((w) => normalizeWord(w)).filter(Boolean)
            );
            return fallbackTokens.filter((t) => t?.norm && norms.has(t.norm)).slice(0, 24);
        }
    }
    return [];
}

function cellPlainText(cell) {
    return String(cell?.text || cell?.raw || '').replace(/\s+/g, ' ').trim();
}

function cellCompareKey(cell) {
    return cellPlainText(cell).toLowerCase().replace(/[^a-z0-9]+/g, '');
}

function cellIsBlank(cell) {
    return !cellCompareKey(cell);
}

/**
 * Pair units by groupKey first, then section-scoped similarity, so moved
 * paragraphs stay yellow in-group instead of full red/green on each page.
 *
 * Unmatched groups paint as whole-block del/ins. Move cancel stays section-scoped.
 */
function pairAndDiffUnits(leftUnits, rightUnits, pageLeftTok, pageRightTok) {
    const paired = [];
    const usedLeft = new Set();
    const usedRight = new Set();

    // Pass 1: exact groupKey matches (moved / reflowed identical wording).
    const rightByKey = new Map();
    for (let ri = 0; ri < rightUnits.length; ri++) {
        const key = rightUnits[ri]?.groupKey;
        if (!key) continue;
        if (!rightByKey.has(key)) rightByKey.set(key, []);
        rightByKey.get(key).push(ri);
    }
    for (let li = 0; li < leftUnits.length; li++) {
        const key = leftUnits[li]?.groupKey;
        if (!key || !rightByKey.has(key)) continue;
        const candidates = rightByKey.get(key);
        const ri = candidates.find((idx) => !usedRight.has(idx));
        if (ri == null) continue;
        usedLeft.add(li);
        usedRight.add(ri);
        paired.push({ li, ri, score: 1, byGroupKey: true });
    }

    // Pass 2: high similarity within the same sectionKey / compatible section.
    // Require RELATED floor (not soft) so unrelated paragraphs stay whole-block.
    const scored = [];
    for (let li = 0; li < leftUnits.length; li++) {
        if (usedLeft.has(li)) continue;
        for (let ri = 0; ri < rightUnits.length; ri++) {
            if (usedRight.has(ri)) continue;
            const lu = leftUnits[li];
            const ru = rightUnits[ri];
            if ((lu.regionType || 'body') !== (ru.regionType || 'body')) continue;
            const leftSec = {
                sectionSoftKey: lu.sectionKey
                    || tokenSectionMatchKey(lu.tokens?.[0]),
            };
            const rightSec = {
                sectionSoftKey: ru.sectionKey
                    || tokenSectionMatchKey(ru.tokens?.[0]),
            };
            if (!sectionKeysCompatible(leftSec, rightSec)) continue;
            const score = unitSimilarity(lu, ru);
            if (score < LINE_MATCH_RELATED) continue;
            // Heading units only pair when nearly identical (avoids yellow title noise).
            const leftHead = (lu.tokens || []).some((t) => t.isHeading);
            const rightHead = (ru.tokens || []).some((t) => t.isHeading);
            if ((leftHead || rightHead) && score < LINE_MATCH_SAME) continue;
            scored.push({ li, ri, score });
        }
    }
    scored.sort((a, b) => b.score - a.score);
    for (const row of scored) {
        if (usedLeft.has(row.li) || usedRight.has(row.ri)) continue;
        usedLeft.add(row.li);
        usedRight.add(row.ri);
        paired.push(row);
    }

    let result = emptyMarks();
    for (const { li, ri, score, byGroupKey } of paired) {
        const lt = resolveUnitTokens(leftUnits[li], pageLeftTok);
        const rt = resolveUnitTokens(rightUnits[ri], pageRightTok);
        if (byGroupKey || score >= LINE_MATCH_SAME) continue;
        // Inside a related paragraph: hybrid (yellow substitutions).
        result = mergeMarkResults(result, wordDiffMarksHybrid(lt, rt));
    }

    // Unmatched groups: whole-block del/ins (clean), then section-scoped move cancel.
    for (let li = 0; li < leftUnits.length; li++) {
        if (usedLeft.has(li)) continue;
        const lt = resolveUnitTokens(leftUnits[li], pageLeftTok);
        const painted = markTokensKind(lt, 'del');
        result = mergeMarkResults(result, {
            leftMarks: painted.marks,
            rightMarks: [],
            del: painted.n,
            ins: 0,
            chg: 0,
        });
    }
    for (let ri = 0; ri < rightUnits.length; ri++) {
        if (usedRight.has(ri)) continue;
        const rt = resolveUnitTokens(rightUnits[ri], pageRightTok);
        const painted = markTokensKind(rt, 'ins');
        result = mergeMarkResults(result, {
            leftMarks: [],
            rightMarks: painted.marks,
            del: 0,
            ins: painted.n,
            chg: 0,
        });
    }

    // Section-scoped frequency cancel for moved blocks that segmented differently.
    return cancelMarksWithinSection(result, pageLeftTok, pageRightTok);
}

/** Drop del/ins pairs whose norms still exist in the same section on the other side. */
function cancelMarksWithinSection(marks, leftTok, rightTok) {
    const rightBySection = new Map();
    const leftBySection = new Map();
    const add = (map, token) => {
        if (!token?.norm || isNoiseDiffToken(token)) return;
        const key = tokenSectionMatchKey(token);
        if (!map.has(key)) map.set(key, new Map());
        const bag = map.get(key);
        bag.set(token.norm, (bag.get(token.norm) || 0) + 1);
    };
    for (const t of leftTok || []) add(leftBySection, t);
    for (const t of rightTok || []) add(rightBySection, t);

    const filter = (list, kind, bagFor) => {
        const out = [];
        for (const m of list || []) {
            if (m.k !== kind) {
                out.push(m);
                continue;
            }
            const norm = m.norm || findNormNearMark(m, kind === 'del' ? leftTok : rightTok);
            if (!norm) {
                out.push(m);
                continue;
            }
            // Prefer mark's section if present; else nearest token section.
            let section = m.sectionKey;
            if (!section) {
                const near = (kind === 'del' ? leftTok : rightTok || []).find((t) => t.norm === norm);
                section = tokenSectionMatchKey(near);
            }
            const bag = bagFor.get(section);
            if (bag && (bag.get(norm) || 0) > 0) {
                bag.set(norm, bag.get(norm) - 1);
                continue;
            }
            out.push(m);
        }
        return out;
    };

    const leftMarks = filter(marks.leftMarks, 'del', rightBySection);
    const rightMarks = filter(marks.rightMarks, 'ins', leftBySection);
    return {
        leftMarks,
        rightMarks,
        del: leftMarks.filter((m) => m.k === 'del').length,
        ins: rightMarks.filter((m) => m.k === 'ins').length,
        chg: leftMarks.filter((m) => m.k === 'chg').length
            + rightMarks.filter((m) => m.k === 'chg').length,
    };
}

function diffSignatureFields(leftSigs, rightSigs, leftTok, rightTok) {
    const byRole = (list) => {
        const map = new Map();
        for (const s of list || []) {
            const role = String(s.role || 'unknown');
            if (!map.has(role)) map.set(role, []);
            map.get(role).push(s);
        }
        for (const arr of map.values()) {
            arr.sort((a, b) => Number(a.x || a.box?.x || 0) - Number(b.x || b.box?.x || 0));
        }
        return map;
    };
    const leftMap = byRole(leftSigs);
    const rightMap = byRole(rightSigs);
    const roles = new Set([...leftMap.keys(), ...rightMap.keys()]);
    let result = emptyMarks();

    for (const role of roles) {
        const L = leftMap.get(role) || [];
        const R = rightMap.get(role) || [];
        const n = Math.max(L.length, R.length);
        for (let i = 0; i < n; i++) {
            const ls = L[i];
            const rs = R[i];
            if (ls && rs) {
                const leftFields = ls.fields || [];
                const rightFields = rs.fields || [];
                const fieldKeys = new Set([
                    ...leftFields.map((f) => f.key),
                    ...rightFields.map((f) => f.key),
                ]);
                for (const key of fieldKeys) {
                    const lf = leftFields.find((f) => f.key === key);
                    const rf = rightFields.find((f) => f.key === key);
                    const lt = resolveUnitTokens(lf || {}, leftTok);
                    const rt = resolveUnitTokens(rf || {}, rightTok);
                    if (lf && rf) {
                        result = mergeMarkResults(result, wordDiffMarksHybrid(lt, rt));
                    } else if (lf) {
                        const p = markTokensKind(lt, 'del');
                        result = mergeMarkResults(result, {
                            leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                        });
                    } else if (rf) {
                        const p = markTokensKind(rt, 'ins');
                        result = mergeMarkResults(result, {
                            leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                        });
                    }
                }
            } else if (ls) {
                const lt = resolveUnitTokens(ls, leftTok);
                const p = markTokensKind(lt, 'del');
                result = mergeMarkResults(result, {
                    leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                });
            } else if (rs) {
                const rt = resolveUnitTokens(rs, rightTok);
                const p = markTokensKind(rt, 'ins');
                result = mergeMarkResults(result, {
                    leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                });
            }
        }
    }
    return result;
}

function diffFooterFields(leftFooters, rightFooters, leftTok, rightTok) {
    const flatten = (footers) => {
        const map = new Map();
        for (const f of footers || []) {
            for (const field of f.fields || []) {
                map.set(String(field.key || 'footer'), field);
            }
        }
        return map;
    };
    const L = flatten(leftFooters);
    const R = flatten(rightFooters);
    const keys = new Set([...L.keys(), ...R.keys()]);
    let result = emptyMarks();
    for (const key of keys) {
        const lf = L.get(key);
        const rf = R.get(key);
        const lt = resolveUnitTokens(lf || {}, leftTok);
        const rt = resolveUnitTokens(rf || {}, rightTok);
        if (lf && rf) {
            result = mergeMarkResults(result, wordDiffMarksHybrid(lt, rt));
        } else if (lf) {
            const p = markTokensKind(lt, 'del');
            result = mergeMarkResults(result, {
                leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
            });
        } else if (rf) {
            const p = markTokensKind(rt, 'ins');
            result = mergeMarkResults(result, {
                leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
            });
        }
    }
    return result;
}

function tableRowIndexes(table) {
    return [...new Set((table?.cells || []).map((c) => Number(c.r)))]
        .filter((r) => Number.isFinite(r))
        .sort((a, b) => a - b);
}

function tableRowSignature(table, rowIndex) {
    return (table?.cells || [])
        .filter((c) => Number(c.r) === rowIndex)
        .sort((a, b) => Number(a.c) - Number(b.c))
        .map((c) => normalizeWord(c.text || c.raw || ''))
        .filter(Boolean)
        .join('|');
}

function tableRowCellsByCol(table, rowIndex) {
    const m = new Map();
    for (const c of table?.cells || []) {
        if (Number(c.r) !== rowIndex) continue;
        m.set(Number(c.c), c);
    }
    return m;
}

const TABLE_HEADER_CELL_RE = /^(doc(?:ument)?no|item(?:no)?|code|ref|no|originator|title|date|particulars|description|amount|qty|quantity|unit|approvals?|position|names?|signature)$/i;
const CODE_LIKE_CELL_RE = /^[A-Z]{1,8}[-/._]?\d[\w./-]{0,24}$/i;

/** True when a table row looks like column headers, not data. */
function isTableHeaderRow(table, rowIndex) {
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

/** Stable row identity: Doc No / code → title stem → full-row signature. */
function tableRowStableKey(table, rowIndex) {
    const cells = [...tableRowCellsByCol(table, rowIndex).entries()]
        .sort((a, b) => a[0] - b[0])
        .map(([, c]) => String(c.text || c.raw || '').trim())
        .filter(Boolean);
    if (!cells.length) return '';

    for (const c of cells) {
        const n = normalizeWord(c);
        if (!n || TABLE_HEADER_CELL_RE.test(n)) continue;
        if (CODE_LIKE_CELL_RE.test(c) || (/[A-Za-z]/.test(c) && /\d{2,}/.test(c) && c.length <= 40)) {
            return `code:${n}`;
        }
    }

    const first = cells[0];
    const firstNorm = normalizeWord(first);
    if (first && first.length <= 36 && /\d/.test(first) && firstNorm && !TABLE_HEADER_CELL_RE.test(firstNorm)) {
        return `code:${firstNorm}`;
    }

    const title = cells.find((c) => String(c).length > 8 && !CODE_LIKE_CELL_RE.test(c)) || cells[1] || cells[0];
    const stem = normalizeWord(title).slice(0, 48);
    if (stem.length >= 4) return `title:${stem}`;
    return `sig:${tableRowSignature(table, rowIndex)}`;
}

function tableContentSignature(table) {
    const rows = tableRowIndexes(table).slice(0, 12);
    return rows.map((r) => tableRowStableKey(table, r) || tableRowSignature(table, r)).filter(Boolean).join('||');
}

function tableSimilarity(a, b) {
    if (!a || !b) return 0;
    const as = new Set(tableContentSignature(a).split('||').filter(Boolean));
    const bs = new Set(tableContentSignature(b).split('||').filter(Boolean));
    if (!as.size || !bs.size) {
        const ar = tableRowIndexes(a).length;
        const br = tableRowIndexes(b).length;
        if (!ar || !br) return 0;
        return Math.min(ar, br) / Math.max(ar, br);
    }
    let hit = 0;
    for (const k of as) if (bs.has(k)) hit++;
    return hit / Math.max(as.size, bs.size, 1);
}

/** Pair tables by content when indexes diverge (inserted tables / OCR split). */
function pairTablesByContent(leftTables, rightTables) {
    const left = Array.isArray(leftTables) ? leftTables : [];
    const right = Array.isArray(rightTables) ? rightTables : [];
    const usedRight = new Set();
    const pairs = [];

    for (let li = 0; li < left.length; li++) {
        let best = -1;
        let bestScore = 0;
        for (let ri = 0; ri < right.length; ri++) {
            if (usedRight.has(ri)) continue;
            const score = tableSimilarity(left[li], right[ri]);
            const indexBonus = li === ri ? 0.05 : 0;
            const adjusted = score + indexBonus;
            if (adjusted > bestScore) {
                bestScore = adjusted;
                best = ri;
            }
        }
        if (best >= 0 && bestScore >= 0.28) {
            usedRight.add(best);
            pairs.push({ left: left[li], right: right[best] });
        } else {
            pairs.push({ left: left[li], right: null });
        }
    }
    for (let ri = 0; ri < right.length; ri++) {
        if (usedRight.has(ri)) continue;
        pairs.push({ left: null, right: right[ri] });
    }
    return pairs;
}

/**
 * Client pseudo-table when OCR tables are empty — cluster tokens into rows/cols.
 */
function buildPseudoTablesFromTokens(tokens) {
    const list = (tokens || []).filter((t) => t?.norm && tokenPaintable(t));
    if (list.length < 12) return [];
    const lines = clusterTokensIntoLines(list).filter((ln) => (ln.tokens || []).length >= 2);
    if (lines.length < 3) return [];

    const multiCol = lines.filter((ln) => ln.tokens.length >= 3);
    if (multiCol.length < 3 && !TABLE_HEADER_RE.test(lines.map((l) => lineRawText(l)).join(' '))) {
        return [];
    }

    const xs = [];
    for (const ln of multiCol.length >= 3 ? multiCol : lines) {
        for (const t of ln.tokens) {
            const x = tokenSortX(t);
            if (Number.isFinite(x)) xs.push(x);
        }
    }
    xs.sort((a, b) => a - b);
    const bands = [];
    for (const x of xs) {
        const last = bands[bands.length - 1];
        if (last && Math.abs(last - x) <= 0.045) continue;
        bands.push(x);
    }
    if (bands.length < 2) return [];

    const colOf = (x) => {
        let best = 0;
        let bestD = Infinity;
        for (let i = 0; i < bands.length; i++) {
            const d = Math.abs(bands[i] - x);
            if (d < bestD) {
                bestD = d;
                best = i;
            }
        }
        return best;
    };

    const cells = [];
    const useLines = multiCol.length >= 3 ? multiCol : lines;
    useLines.forEach((ln, r) => {
        for (const t of ln.tokens) {
            const x = tokenSortX(t);
            const y = tokenSortY(t);
            const c = colOf(x);
            const existing = cells.find((cell) => cell.r === r && cell.c === c);
            if (existing) {
                existing.text = `${existing.text} ${t.t}`.trim();
                existing.raw = existing.text;
                continue;
            }
            const bx = Number.isFinite(t.box?.x) ? t.box.x : x;
            const by = Number.isFinite(t.box?.y) ? t.box.y : y;
            const bw = Number.isFinite(t.box?.w) ? t.box.w : 0.06;
            const bh = Number.isFinite(t.box?.h) ? t.box.h : 0.02;
            cells.push({
                r,
                c,
                text: String(t.t || ''),
                raw: String(t.t || ''),
                x: bx,
                y: by,
                w: bw,
                h: bh,
                box: { x: bx, y: by, w: bw, h: bh },
                tokens: [t],
            });
        }
    });

    if (cells.length < 6) return [];
    return [{
        rows: useLines.length,
        cols: bands.length,
        cells,
        pseudo: true,
    }];
}

/**
 * Align table rows by stable Doc No/title keys first, then LCS on residuals
 * so inserting a masterlist row does not paint every shifted cell as delete+insert.
 */
function alignTableRowsByContent(lt, rt) {
    const leftRows = tableRowIndexes(lt);
    const rightRows = tableRowIndexes(rt);
    if (!leftRows.length || !rightRows.length) {
        return {
            pairs: [],
            leftOnly: leftRows,
            rightOnly: rightRows,
        };
    }

    const leftKeys = leftRows.map((r) => tableRowStableKey(lt, r));
    const rightKeys = rightRows.map((r) => tableRowStableKey(rt, r));
    const leftIsHeader = leftRows.map((r) => isTableHeaderRow(lt, r));
    const rightIsHeader = rightRows.map((r) => isTableHeaderRow(rt, r));

    const pairedLeft = new Set();
    const pairedRight = new Set();
    const pairs = [];

    // Force-pair header rows so "Approvals: Position" never soft-matches a data row.
    const leftHeaders = leftRows.map((r, i) => i).filter((i) => leftIsHeader[i]);
    const rightHeaders = rightRows.map((r, i) => i).filter((i) => rightIsHeader[i]);
    const headerPairs = Math.min(leftHeaders.length, rightHeaders.length);
    for (let h = 0; h < headerPairs; h++) {
        pairedLeft.add(leftHeaders[h]);
        pairedRight.add(rightHeaders[h]);
        pairs.push({ left: leftRows[leftHeaders[h]], right: rightRows[rightHeaders[h]] });
    }

    const rightByKey = new Map();
    rightKeys.forEach((key, idx) => {
        if (pairedRight.has(idx)) return;
        if (!key || key.startsWith('sig:')) return;
        if (!rightByKey.has(key)) rightByKey.set(key, []);
        rightByKey.get(key).push(idx);
    });

    leftKeys.forEach((key, li) => {
        if (pairedLeft.has(li)) return;
        if (!key || key.startsWith('sig:')) return;
        const candidates = rightByKey.get(key);
        if (!candidates?.length) return;
        const ri = candidates.shift();
        if (ri == null || pairedRight.has(ri)) return;
        pairedLeft.add(li);
        pairedRight.add(ri);
        pairs.push({ left: leftRows[li], right: rightRows[ri] });
    });

    const leftRemainIdx = leftRows.map((_, i) => i).filter((i) => !pairedLeft.has(i));
    const rightRemainIdx = rightRows.map((_, i) => i).filter((i) => !pairedRight.has(i));
    const leftSig = leftRemainIdx.map((i) => leftKeys[i] || tableRowSignature(lt, leftRows[i]));
    const rightSig = rightRemainIdx.map((i) => rightKeys[i] || tableRowSignature(rt, rightRows[i]));
    const ops = lcsOps(leftSig, rightSig, (a, b, li, ri) => {
        // lcsOps only passes (a,b) — header guard applied via signature tags below.
        if (a === b) return true;
        if (!a || !b) return false;
        if (a.startsWith('code:') || b.startsWith('code:')) return a === b;
        const as = new Set(String(a).replace(/^(title|sig|hdr):/, '').split('|').filter(Boolean));
        const bs = new Set(String(b).replace(/^(title|sig|hdr):/, '').split('|').filter(Boolean));
        if (!as.size || !bs.size) return false;
        let hit = 0;
        for (const t of as) if (bs.has(t)) hit++;
        return hit / Math.max(as.size, bs.size) >= 0.55;
    });

    // Prevent residual soft-pairs between leftover header and data rows.
    const leftOnly = [];
    const rightOnly = [];
    for (const op of ops) {
        if (op.k === 'eq') {
            const li = leftRemainIdx[op.li];
            const ri = rightRemainIdx[op.ri];
            if (leftIsHeader[li] !== rightIsHeader[ri]) {
                leftOnly.push(leftRows[li]);
                rightOnly.push(rightRows[ri]);
                continue;
            }
            pairs.push({
                left: leftRows[li],
                right: rightRows[ri],
            });
        } else if (op.k === 'del') {
            leftOnly.push(leftRows[leftRemainIdx[op.li]]);
        } else if (op.k === 'ins') {
            rightOnly.push(rightRows[rightRemainIdx[op.ri]]);
        }
    }
    return { pairs, leftOnly, rightOnly };
}

function capOverlayMarks(result, maxPerSide = MAX_OVERLAY_MARKS_PER_SIDE) {
    if (!result) return emptyMarks();
    const trim = (marks) => {
        const list = marks || [];
        if (list.length <= maxPerSide) return list;
        // Prefer del/ins (row adds/removes) over chg when capping.
        const ranked = list.slice().sort((a, b) => {
            const rank = (m) => (m?.k === 'del' || m?.k === 'ins' ? 0 : 1);
            return rank(a) - rank(b);
        });
        return ranked.slice(0, maxPerSide);
    };
    return {
        leftMarks: trim(result.leftMarks),
        rightMarks: trim(result.rightMarks),
        del: result.del || 0,
        ins: result.ins || 0,
        chg: result.chg || 0,
    };
}

function diffTableCells(leftTables, rightTables, leftTok, rightTok) {
    let result = emptyMarks();
    const paired = pairTablesByContent(leftTables, rightTables);
    for (const { left: lt, right: rt } of paired) {
        if (!lt && rt) {
            for (const cell of rt.cells || []) {
                const toks = resolveUnitTokens(cell, rightTok);
                const p = markTokensKind(toks, 'ins');
                result = mergeMarkResults(result, {
                    leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                });
            }
            continue;
        }
        if (lt && !rt) {
            for (const cell of lt.cells || []) {
                const toks = resolveUnitTokens(cell, leftTok);
                const p = markTokensKind(toks, 'del');
                result = mergeMarkResults(result, {
                    leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                });
            }
            continue;
        }
        if (!lt || !rt) continue;

        const aligned = alignTableRowsByContent(lt, rt);
        for (const row of aligned.leftOnly) {
            for (const cell of tableRowCellsByCol(lt, row).values()) {
                const toks = resolveUnitTokens(cell, leftTok);
                const p = markTokensKind(toks, 'del');
                result = mergeMarkResults(result, {
                    leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                });
            }
        }
        for (const row of aligned.rightOnly) {
            for (const cell of tableRowCellsByCol(rt, row).values()) {
                const toks = resolveUnitTokens(cell, rightTok);
                const p = markTokensKind(toks, 'ins');
                result = mergeMarkResults(result, {
                    leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                });
            }
        }
        for (const pair of aligned.pairs) {
            const LM = tableRowCellsByCol(lt, pair.left);
            const RM = tableRowCellsByCol(rt, pair.right);
            const cols = new Set([...LM.keys(), ...RM.keys()]);
            for (const col of cols) {
                const lc = LM.get(col);
                const rc = RM.get(col);
                // Identical header/label cells must stay clean (no false yellow).
                if (lc && rc && cellCompareKey(lc) && cellCompareKey(lc) === cellCompareKey(rc)) {
                    continue;
                }
                if (lc && rc && cellIsBlank(lc) && !cellIsBlank(rc)) {
                    const rtoks = resolveUnitTokens(rc, rightTok);
                    const p = markTokensKind(rtoks, 'ins');
                    result = mergeMarkResults(result, {
                        leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                    });
                    continue;
                }
                if (lc && rc && !cellIsBlank(lc) && cellIsBlank(rc)) {
                    const ltoks = resolveUnitTokens(lc, leftTok);
                    const p = markTokensKind(ltoks, 'del');
                    result = mergeMarkResults(result, {
                        leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                    });
                    continue;
                }
                if (lc && rc && cellIsBlank(lc) && cellIsBlank(rc)) continue;

                const ltoks = resolveUnitTokens(lc || {}, leftTok);
                const rtoks = resolveUnitTokens(rc || {}, rightTok);
                if (lc && rc) {
                    result = mergeMarkResults(result, wordDiffMarksHybrid(ltoks, rtoks));
                } else if (lc) {
                    const p = markTokensKind(ltoks, 'del');
                    result = mergeMarkResults(result, {
                        leftMarks: p.marks, rightMarks: [], del: p.n, ins: 0, chg: 0,
                    });
                } else if (rc) {
                    const p = markTokensKind(rtoks, 'ins');
                    result = mergeMarkResults(result, {
                        leftMarks: [], rightMarks: p.marks, del: 0, ins: p.n, chg: 0,
                    });
                }
            }
        }
    }
    return capOverlayMarks(result);
}

function diffFlowFigures(leftFigs, rightFigs, leftTok, rightTok) {
    const leftNodes = (leftFigs || []).flatMap((f) => f.nodes || []);
    const rightNodes = (rightFigs || []).flatMap((f) => f.nodes || []);
    if (!leftNodes.length && !rightNodes.length) return emptyMarks();
    return pairAndDiffUnits(
        leftNodes.map((n) => ({ ...n, tokens: resolveUnitTokens(n, leftTok) })),
        rightNodes.map((n) => ({ ...n, tokens: resolveUnitTokens(n, rightTok) })),
        leftTok,
        rightTok
    );
}

/** Client-side signature/footer detection when OCR structure is empty. */
function detectSignaturesFromTokens(tokens) {
    const lines = clusterTokensIntoLines(tokens || []);
    const sigRe = /^(prepared|reviewed|approved)\s+by\b/i;
    const out = [];
    for (let i = 0; i < lines.length; i++) {
        const raw = lineRawText(lines[i]);
        const m = raw.match(sigRe);
        if (!m) continue;
        const role = m[1].toLowerCase();
        const fields = [{
            key: 'label',
            text: raw,
            tokens: lines[i].tokens,
            box: null,
        }];
        let nameLine = null;
        let roleLine = null;
        for (let j = i + 1; j < Math.min(i + 5, lines.length); j++) {
            const t = lineRawText(lines[j]);
            if (sigRe.test(t)) break;
            if (!nameLine && t.length >= 3) {
                nameLine = lines[j];
                continue;
            }
            if (nameLine && !roleLine) {
                roleLine = lines[j];
                break;
            }
        }
        if (nameLine) {
            fields.push({ key: 'name', text: lineRawText(nameLine), tokens: nameLine.tokens });
        }
        if (roleLine) {
            fields.push({ key: 'role', text: lineRawText(roleLine), tokens: roleLine.tokens });
        }
        const x = tokenSortX(lines[i].tokens[0] || {});
        out.push({ role, fields, x, text: fields.map((f) => f.text).join(' / ') });
    }
    return out;
}

function detectFootersFromTokens(tokens) {
    const lines = clusterTokensIntoLines(tokens || []);
    const fields = [];
    for (const line of lines) {
        const y = tokenSortY(line.tokens[0] || {});
        const raw = lineRawText(line);
        if (y < 0.88 && !/effectivity|^\s*rev\.?\b|page\s*[:.]?\s*\d/i.test(raw)) continue;
        let key = 'footer';
        if (/effectivity/i.test(raw)) key = 'effectivity';
        else if (/\brev\.?\b/i.test(raw)) key = 'rev';
        else if (/page\s*[:.]?\s*\d/i.test(raw)) key = 'page';
        fields.push({ key, text: raw, tokens: line.tokens });
    }
    if (!fields.length) return [];
    return [{ type: 'footer', fields, text: fields.map((f) => f.text).join(' | ') }];
}

function significantFingerprint(tokensOrText) {
    let words;
    if (Array.isArray(tokensOrText)) {
        words = tokensOrText
            .filter((t) => t?.norm && !isNoiseDiffToken(t))
            .map((t) => t.norm);
    } else {
        words = String(tokensOrText || '')
            .toLowerCase()
            .split(/\s+/)
            .filter((w) => w && w.length > 2 && !NOISE_DIFF_WORDS.has(w));
    }
    return words.slice(0, 28).join('|');
}

function makeGroupKey(sectionKey, tokensOrText) {
    const fp = significantFingerprint(tokensOrText);
    return `${sectionKey || 'body'}::${fp || 'empty'}`;
}

/** Classify a unit so headers/tables/signatures never bleed into body paragraph matching. */
function classifyRegionType(unit, page = null) {
    const explicit = String(unit?.regionType || unit?.type || '').toLowerCase();
    if (['header', 'footer', 'table', 'signature', 'figure', 'body'].includes(explicit)) {
        return explicit === 'figure' ? 'table' : explicit;
    }
    const toks = unit?.tokens || [];
    const y = toks.length ? tokenSortY(toks[0]) : Number(unit?.box?.y || 0.5);
    const head = String(unit?.text || unit?.significant || toks.map((t) => t.norm).join(' ')).trim();
    if (toks.some((t) => t.sectionKey === 'running-header') || y < 0.055) return 'header';
    if (y >= 0.88 || /\bpage\s+\d+\b/i.test(head)) return 'footer';
    if (/^(prepared|reviewed|approved)\s+by\b/i.test(head)) return 'signature';
    if (page?.tables?.length && unit?.box) {
        for (const table of page.tables) {
            const tb = table.box || table;
            if (!tb || !Number.isFinite(tb.x)) continue;
            const cx = (unit.box.x || 0) + (unit.box.w || 0) / 2;
            const cy = (unit.box.y || 0) + (unit.box.h || 0) / 2;
            if (
                cx >= tb.x - 0.01 && cx <= tb.x + (tb.w || 0) + 0.01
                && cy >= tb.y - 0.01 && cy <= tb.y + (tb.h || 0) + 0.01
            ) {
                return 'table';
            }
        }
    }
    return 'body';
}

/**
 * Build compare units (group graph nodes) from OCR blocks when present,
 * else JS token clusters. Each unit carries sectionKey + groupKey + regionType.
 */
function buildPageGroupUnits(page, tokens = null) {
    const pageTok = tokens || page?.tokens || [];
    const units = [];
    const blocks = page?.blocks || [];

    if (blocks.length) {
        for (const b of blocks) {
            const type = String(b.type || 'paragraph');
            if (!['paragraph', 'title', 'flow_title', 'header', 'footer'].includes(type)) continue;
            const resolved = resolveUnitTokens(b, pageTok);
            if (!resolved.length) continue;
            const sectionKey = tokenSectionMatchKey(resolved[0]) || 'body';
            const significant = resolved
                .filter((t) => !isNoiseDiffToken(t) && !t.isHeading)
                .map((t) => t.norm)
                .join(' ');
            const regionType = classifyRegionType({
                type: type === 'header' || type === 'footer' ? type : 'body',
                text: b.text || significant,
                tokens: resolved,
                box: b.box,
            }, page);
            // Headings fingerprint by title only so body edits don't break the key.
            const keyTokens = resolved.some((t) => t.isHeading)
                ? resolved.filter((t) => t.isHeading)
                : resolved;
            units.push({
                text: b.text || significant,
                significant,
                words: b.words,
                box: b.box,
                tokens: resolved,
                sectionKey,
                groupKey: makeGroupKey(sectionKey, keyTokens.length ? keyTokens : resolved),
                regionType,
            });
        }
    }

    if (!units.length) {
        const sigRe = /^(prepared|reviewed|approved)\s+by\b/i;
        for (const b of clusterTokensIntoBlocks(pageTok)) {
            const head = String(b.text || '').trim();
            if (sigRe.test(head)) continue;
            const y = tokenSortY(b.tokens?.[0] || {});
            if (y >= 0.88) continue;
            const sectionKey = tokenSectionMatchKey(b.tokens?.[0]) || 'body';
            const regionType = classifyRegionType({
                text: b.text,
                significant: b.significant,
                tokens: b.tokens,
            }, page);
            const keyTokens = (b.tokens || []).some((t) => t.isHeading)
                ? b.tokens.filter((t) => t.isHeading)
                : b.tokens;
            units.push({
                text: b.text,
                significant: b.significant,
                tokens: b.tokens,
                sectionKey,
                groupKey: makeGroupKey(sectionKey, keyTokens),
                regionType,
            });
        }
    }

    return units;
}

/** Document-wide group graph: reading-order index across all pages. */
function buildDocumentGroupGraph(pages) {
    const groups = [];
    let readingOrder = 0;
    for (const page of pages || []) {
        if (page?.unchanged) continue;
        for (const unit of buildPageGroupUnits(page)) {
            unit.page = page.page || 0;
            unit.readingOrder = readingOrder++;
            groups.push(unit);
        }
    }
    return groups;
}

function paragraphUnitsFromPage(page, tokens) {
    return buildPageGroupUnits(page, tokens)
        .filter((u) => u.regionType === 'body');
}

/**
 * Structured page-vs-page compare: paragraphs, tables, flows, signatures, footers.
 * Body text uses sentence-aware + frequency cancel so identical prose stays clear
 * and only real word edits paint yellow. Structure overlays refine signatures/tables.
 */
function wordDiffMarksStructuredPage(leftPage, rightPage) {
    const leftAll = (leftPage?.tokens || []).filter((t) => t?.norm);
    const rightAll = (rightPage?.tokens || []).filter((t) => t?.norm);

    if (!leftAll.length && !rightAll.length) return emptyMarks();
    if (!leftAll.length) {
        const rightMarks = markTokensKind(rightAll, 'ins');
        return ensureDiffVisible(
            { leftMarks: [], rightMarks: rightMarks.marks, del: 0, ins: Math.max(rightMarks.n, 1), chg: 0 },
            leftAll,
            rightAll
        );
    }
    if (!rightAll.length) {
        const leftMarks = markTokensKind(leftAll, 'del');
        return ensureDiffVisible(
            { leftMarks: leftMarks.marks, rightMarks: [], del: Math.max(leftMarks.n, 1), ins: 0, chg: 0 },
            leftAll,
            rightAll
        );
    }

    const pageSim = pageTextSimilarity(leftAll, rightAll);
    if (pageSim >= PAGE_SIMILARITY_SKIP) {
        return emptyMarks();
    }

    // Typed regions stay out of body paragraph matching.
    const leftGroups = buildPageGroupUnits(leftPage, leftAll);
    const rightGroups = buildPageGroupUnits(rightPage, rightAll);
    const leftBody = leftGroups.filter((u) => u.regionType === 'body');
    const rightBody = rightGroups.filter((u) => u.regionType === 'body');
    const bodyTokens = (groups, fallback) => {
        const toks = groups.flatMap((u) => u.tokens || []);
        return toks.length ? toks : fallback.filter((t) => !isBoilerplateAlignToken(t));
    };
    const leftBodyTok = bodyTokens(leftBody, leftAll);
    const rightBodyTok = bodyTokens(rightBody, rightAll);

    // Primary: group-graph pair/diff on body units only.
    const paraResult = pairAndDiffUnits(leftBody, rightBody, leftBodyTok, rightBodyTok);
    const bodyResult = wordDiffMarksSentenceAware(leftBodyTok, rightBodyTok);
    const fullHybrid = wordDiffMarksHybrid(leftBodyTok, rightBodyTok);

    const leftSigs = (leftPage?.signatures?.length
        ? leftPage.signatures
        : detectSignaturesFromTokens(leftAll));
    const rightSigs = (rightPage?.signatures?.length
        ? rightPage.signatures
        : detectSignaturesFromTokens(rightAll));
    const leftFeet = (leftPage?.footers?.length
        ? leftPage.footers
        : detectFootersFromTokens(leftAll));
    const rightFeet = (rightPage?.footers?.length
        ? rightPage.footers
        : detectFootersFromTokens(rightAll));

    const sigResult = diffSignatureFields(leftSigs, rightSigs, leftAll, rightAll);
    const footResult = diffFooterFields(leftFeet, rightFeet, leftAll, rightAll);
    const leftTables = (leftPage?.tables?.length
        ? leftPage.tables
        : buildPseudoTablesFromTokens(leftAll));
    const rightTables = (rightPage?.tables?.length
        ? rightPage.tables
        : buildPseudoTablesFromTokens(rightAll));
    const tableResult = diffTableCells(leftTables, rightTables, leftAll, rightAll);
    const flowResult = diffFlowFigures(leftPage?.figures || [], rightPage?.figures || [], leftAll, rightAll);

    const scoreBody = (r) => {
        const chg = r?.chg || 0;
        const harsh = (r?.del || 0) + (r?.ins || 0);
        const paint = countPaintableMarks(r);
        return chg * 3 - harsh - paint * 0.05;
    };
    // Prefer group-first result; fall back when groups are too sparse.
    let body = leftBody.length >= 1 && rightBody.length >= 1
        ? [paraResult, bodyResult, fullHybrid].sort((a, b) => scoreBody(b) - scoreBody(a))[0]
        : [bodyResult, fullHybrid].sort((a, b) => scoreBody(b) - scoreBody(a))[0];

    // When vocabulary largely overlaps, never keep a dense red/green body.
    const bodyPaint = countPaintableMarks(body);
    const denom = Math.max(leftBodyTok.length, rightBodyTok.length, 1);
    const bodyHarsh = (body.del || 0) + (body.ins || 0);
    if (pageSim >= PAGE_VOCAB_RESCUE && (bodyPaint / denom >= DENSE_PAINT_RESCUE || bodyHarsh > (body.chg || 0) * 2.5)) {
        body = fullHybrid;
    }

    // When table structure produced real row edits, prefer it over dense body rewrite paint.
    const tablePaint = countPaintableMarks(tableResult);
    if (tablePaint > 0 && (leftTables.length || rightTables.length)) {
        const tableHarsh = (tableResult.del || 0) + (tableResult.ins || 0);
        if (tableHarsh > 0 || tablePaint < bodyPaint * 0.85) {
            body = emptyMarks();
        }
    }

    const overlays = mergeMarkResults(sigResult, footResult, tableResult, flowResult);
    const overlayPaint = countPaintableMarks(overlays);

    let structured = body;
    // Always keep table/signature overlays (capped). Never drop unmatched-row del/ins.
    if (overlayPaint > 0 && overlayPaint / denom < 0.28) {
        structured = mergeMarkResults(body, overlays);
    } else if (overlayPaint > 0) {
        const tableKeep = capOverlayMarks(tableResult);
        const sparseSigFoot = mergeMarkResults(sigResult, footResult);
        const flowChgOnly = {
            leftMarks: (flowResult.leftMarks || []).filter((m) => m.k === 'chg'),
            rightMarks: (flowResult.rightMarks || []).filter((m) => m.k === 'chg'),
            del: 0,
            ins: 0,
            chg: flowResult.chg || 0,
        };
        structured = mergeMarkResults(body, sparseSigFoot, tableKeep, flowChgOnly);
    }

    if (countPaintableMarks(structured) === 0 && pageSim < PAGE_SIMILARITY_SKIP) {
        return ensureDiffVisible(
            wordDiffMarksHybrid(leftAll, rightAll),
            leftAll,
            rightAll
        );
    }
    return ensureDiffVisible(structured, leftAll, rightAll);
}

/** Legacy line LCS — used only when no structure units produce marks. */
function wordDiffMarksLocalPagesLegacy(leftTokens, rightTokens) {
    const leftAll = (leftTokens || []).filter((t) => t?.norm);
    const rightAll = (rightTokens || []).filter((t) => t?.norm);
    const pageSim = pageTextSimilarity(leftAll, rightAll);
    if (pageSim >= PAGE_SIMILARITY_SKIP) return emptyMarks();

    // Prefer hybrid (yellow substitutions) whenever pages share vocabulary.
    if (pageSim >= PAGE_VOCAB_RESCUE) {
        return ensureDiffVisible(
            wordDiffMarksHybrid(leftAll, rightAll),
            leftAll,
            rightAll
        );
    }

    const leftUnits = clusterTokensIntoBlocks(leftAll).map((b) => ({
        text: b.text,
        significant: b.significant,
        tokens: b.tokens,
    }));
    const rightUnits = clusterTokensIntoBlocks(rightAll).map((b) => ({
        text: b.text,
        significant: b.significant,
        tokens: b.tokens,
    }));
    if (leftUnits.length >= 2 && rightUnits.length >= 2) {
        const paired = pairAndDiffUnits(leftUnits, rightUnits, leftAll, rightAll);
        const painted = countPaintableMarks(paired);
        const denom = Math.max(leftAll.length, rightAll.length, 1);
        if (painted / denom >= DENSE_PAINT_RESCUE) {
            return ensureDiffVisible(
                wordDiffMarksHybrid(leftAll, rightAll),
                leftAll,
                rightAll
            );
        }
        return ensureDiffVisible(paired, leftAll, rightAll);
    }
    return ensureDiffVisible(wordDiffMarksHybrid(leftAll, rightAll), leftAll, rightAll);
}

/**
 * Local page-vs-page paragraph/line/word diff for the two pages shown side-by-side.
 */
function wordDiffMarksLocalPages(leftTokens, rightTokens) {
    // Token-only entry (compat); prefer structured page objects via computeSlotDiff.
    return wordDiffMarksLocalPagesLegacy(leftTokens, rightTokens);
}

function allDocTokens(pages) {
    const out = [];
    for (const page of pages || []) {
        for (const t of page?.tokens || []) {
            if (t?.norm) out.push(t);
        }
    }
    return out;
}

function computeSlotDiff(slot, ctx = {}) {
    const allLeft = ctx.allLeftTokens || [];
    const allRight = ctx.allRightTokens || [];

    if (slot.type === 'match') {
        const leftTok = slot.left?.tokens || [];
        const rightTok = slot.right?.tokens || [];
        if (slot?.left?.unchanged && slot?.right?.unchanged) {
            return emptyMarks();
        }
        if (pageTextSimilarity(leftTok, rightTok) >= PAGE_SIMILARITY_SKIP) {
            return emptyMarks();
        }
        // Forms keep cell-aware spatial diff.
        if (pageLooksLikeForm(leftTok, rightTok)) {
            return wordDiffMarks(leftTok, rightTok, slot);
        }
        // Primary: structured paragraph / table / flow / signature / footer compare.
        let local = wordDiffMarksStructuredPage(slot.left, slot.right);

        // Weak page pair (shifted content): cancel against the whole other document
        // so moved signatures/headers are not painted red+green.
        const pageSim = pageTextSimilarity(leftTok, rightTok);
        const harsh = (local.del || 0) + (local.ins || 0);
        if (pageSim < PAGE_CONTENT_MATCH || harsh > (local.chg || 0) * 2) {
            const cross = wordDiffMarksHybrid(leftTok, rightTok);
            // Also drop marks whose words still exist elsewhere in the other doc.
            local = preferCrossDocCancel(local, cross, leftTok, rightTok, allLeft, allRight);
        }

        if (countPaintableMarks(local) > 0) {
            return local;
        }
        return wordDiffMarksFromDocAnnotation(leftTok, rightTok, slot);
    }
    if (slot.type === 'removed') {
        // Previous-only page: cancel words that still exist anywhere in the new doc.
        const leftTok = slot.left?.tokens || [];
        const hybrid = allRight.length
            ? wordDiffMarksHybrid(leftTok, allRight)
            : null;
        let leftMarks = (hybrid?.leftMarks || [])
            .filter((m) => m.k === 'del' || m.k === 'chg');
        if (!leftMarks.length) {
            leftMarks = leftTok
                .filter((t) => t?.norm && !isNoiseDiffToken(t))
                .map((t) => markFromToken('del', t))
                .filter(Boolean);
        }
        // If almost everything cancelled, this page was moved — light cue only.
        const remain = leftMarks.length;
        const denom = Math.max(leftTok.filter((t) => t?.norm && !isNoiseDiffToken(t)).length, 1);
        if (remain / denom < 0.12) {
            return emptyMarks({ pageRemoved: false });
        }
        if (!leftMarks.length) {
            leftMarks = [pageCoverMark('del')];
        }
        return {
            leftMarks,
            rightMarks: [],
            del: leftMarks.filter((m) => m.k === 'del').length || remain,
            ins: 0,
            chg: leftMarks.filter((m) => m.k === 'chg').length,
            pageRemoved: true,
        };
    }
    // Current-only page: cancel words that already existed in the previous doc.
    const rightTok = slot.right?.tokens || [];
    const hybrid = allLeft.length
        ? wordDiffMarksHybrid(allLeft, rightTok)
        : null;
    let rightMarks = (hybrid?.rightMarks || [])
        .filter((m) => m.k === 'ins' || m.k === 'chg');
    if (!rightMarks.length) {
        rightMarks = rightTok
            .filter((t) => t?.norm && !isNoiseDiffToken(t))
            .map((t) => markFromToken('ins', t))
            .filter(Boolean);
    }
    const remain = rightMarks.length;
    const denom = Math.max(rightTok.filter((t) => t?.norm && !isNoiseDiffToken(t)).length, 1);
    if (remain / denom < 0.12) {
        return emptyMarks({ pageAdded: false });
    }
    if (!rightMarks.length) {
        rightMarks = [pageCoverMark('ins')];
    }
    return {
        leftMarks: [],
        rightMarks,
        del: 0,
        ins: rightMarks.filter((m) => m.k === 'ins').length || remain,
        chg: rightMarks.filter((m) => m.k === 'chg').length,
        pageAdded: true,
    };
}

/**
 * Prefer hybrid marks, then drop del/ins whose norms still appear elsewhere
 * in the opposite document (moved text across page breaks).
 */
function preferCrossDocCancel(local, hybrid, leftTok, rightTok, allLeft, allRight) {
    let base = hybrid && scoreDiffQuality(hybrid) >= scoreDiffQuality(local) ? hybrid : local;
    // Move cancel only within the same sectionKey (never cancel across sections).
    const buildSectionBags = (tokens) => {
        const bySection = new Map();
        for (const t of tokens || []) {
            if (!t?.norm || isNoiseDiffToken(t)) continue;
            const key = tokenSectionMatchKey(t);
            if (!bySection.has(key)) bySection.set(key, new Map());
            const bag = bySection.get(key);
            bag.set(t.norm, (bag.get(t.norm) || 0) + 1);
        }
        return bySection;
    };
    const rightBags = buildSectionBags(allRight.length ? allRight : rightTok);
    const leftBags = buildSectionBags(allLeft.length ? allLeft : leftTok);

    const filterSide = (marks, bags, keepKinds, localTok) => {
        const out = [];
        for (const m of marks || []) {
            if (!keepKinds.has(m.k)) {
                out.push(m);
                continue;
            }
            const norm = m.norm || findNormNearMark(m, localTok);
            if (!norm) {
                out.push(m);
                continue;
            }
            let section = m.sectionKey;
            if (!section) {
                const near = (localTok || []).find((t) => t.norm === norm);
                section = tokenSectionMatchKey(near);
            }
            const bag = bags.get(section);
            if (bag && (bag.get(norm) || 0) > 0) {
                bag.set(norm, bag.get(norm) - 1);
                continue; // cancel — exists in same section elsewhere
            }
            out.push(m);
        }
        return out;
    };

    const leftMarks = filterSide(base.leftMarks, rightBags, new Set(['del']), leftTok);
    const rightMarks = filterSide(base.rightMarks, leftBags, new Set(['ins']), rightTok);
    return {
        leftMarks,
        rightMarks,
        del: leftMarks.filter((m) => m.k === 'del').length,
        ins: rightMarks.filter((m) => m.k === 'ins').length,
        chg: leftMarks.filter((m) => m.k === 'chg').length
            + rightMarks.filter((m) => m.k === 'chg').length,
    };
}

function scoreDiffQuality(r) {
    if (!r) return -Infinity;
    return (r.chg || 0) * 3 - ((r.del || 0) + (r.ins || 0)) - countPaintableMarks(r) * 0.05;
}

function buildNormBag(tokens) {
    const bag = new Map();
    for (const t of tokens || []) {
        if (!t?.norm || isNoiseDiffToken(t)) continue;
        bag.set(t.norm, (bag.get(t.norm) || 0) + 1);
    }
    return bag;
}

function findNormNearMark(mark, tokens) {
    if (mark?.norm) return mark.norm;
    if (!mark?.box || !tokens?.length) return null;
    let best = null;
    let bestDist = Infinity;
    const mx = mark.box.x + mark.box.w / 2;
    const my = mark.box.y + mark.box.h / 2;
    for (const t of tokens) {
        if (!t?.box || !t.norm) continue;
        const dx = (t.box.x + t.box.w / 2) - mx;
        const dy = (t.box.y + t.box.h / 2) - my;
        const dist = Math.hypot(dx, dy);
        if (dist < bestDist) {
            bestDist = dist;
            best = t.norm;
        }
    }
    return bestDist <= 0.04 ? best : null;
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
    if (leftPages) assignSectionKeysToPages(leftPages);
    if (rightPages) assignSectionKeysToPages(rightPages);
    if (leftPages && rightPages) {
        annotateSectionWordDiff(leftPages, rightPages);
    }

    // Group graph is the primary compare unit across pages (sectionKey + groupKey).
    const leftGroups = buildDocumentGroupGraph(leftPages);
    const rightGroups = buildDocumentGroupGraph(rightPages);
    if (leftPages) leftPages.__groupGraph = leftGroups;
    if (rightPages) rightPages.__groupGraph = rightGroups;

    const ctx = {
        allLeftTokens: allDocTokens(leftPages),
        allRightTokens: allDocTokens(rightPages),
        leftGroups,
        rightGroups,
    };

    const changedRows = [];
    const rowStats = [];
    let edited = 0;
    let added = 0;
    let removed = 0;
    let approxPages = 0;
    let wordMarks = 0;

    for (let i = 0; i < alignment.length; i++) {
        const slot = alignment[i];
        const stats = computeSlotDiff(slot, ctx);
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
            + progressHtml
            + '<button type="button" class="drr-compare-stop-btn" data-drr-stop-compare="1" title="Stop comparison">'
            + '<i class="fa-solid fa-stop" aria-hidden="true"></i><span>Stop</span></button>';
        if (!el.__drrStopBound) {
            el.__drrStopBound = true;
            el.addEventListener('click', (e) => {
                if (!e.target.closest('[data-drr-stop-compare="1"]')) return;
                e.preventDefault();
                cancelPdfCompare(root, { silent: false });
            });
        }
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
            // Never call pages "identical" unless every page was verified unchanged.
            const trulyIdentical = skipCount === total && changedPages.length === 0;
                    setStatus(
                        root,
                trulyIdentical
                    ? 'Comparison complete — these revisions look identical.'
                    : 'Comparison finished but no word highlights could be painted. Hard-refresh and try again if text should differ.',
                trulyIdentical ? 'success' : 'info',
                trulyIdentical ? 100 : null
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
 * Browser/console accuracy gate for Document Review PDF compare.
 * Mirrors scripts/drr/pdf-compare-accuracy-fixtures.mjs using live helpers.
 * Usage: (await import(...)).runPdfCompareAccuracyFixtures()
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

    check('position-when-strong', () => {
        const mk = (page, words) => ({
            page,
            tokens: words.map((norm, i) => ({
                norm, t: norm, box: { x: 0.1, y: 0.2 + i * 0.03, w: 0.08, h: 0.02 },
            })),
        });
        const left = [
            mk(1, ['introduction', 'purpose', 'scope', 'policy']),
            mk(2, ['evaluation', 'criteria', 'rubric', 'scoring']),
        ];
        const right = [
            mk(1, ['introduction', 'purpose', 'scope', 'policy']),
            mk(2, ['evaluation', 'criteria', 'rubric', 'scoring']),
        ];
        const { alignment, mode } = alignPagesSmart(left, right);
        const matches = alignment.filter((s) => s.type === 'match');
        if (mode !== 'position') throw new Error(`expected position mode, got ${mode}`);
        if (matches.length !== 2) throw new Error(`expected 2 matches, got ${matches.length}`);
        if (matches[0].leftPage !== 1 || matches[0].rightPage !== 1) {
            throw new Error('page 1 must stay paired with page 1');
        }
    });

    check('weak-index-escalates-lcs', () => {
        const mk = (page, words) => ({
            page,
            tokens: words.map((norm, i) => ({
                norm, t: norm, box: { x: 0.1, y: 0.2 + i * 0.03, w: 0.08, h: 0.02 },
            })),
        });
        const left = [
            mk(1, ['introduction', 'purpose', 'scope', 'policy']),
            mk(2, ['evaluation', 'criteria', 'rubric', 'scoring']),
        ];
        const right = [
            mk(1, ['brand', 'new', 'rewritten', 'cover', 'content', 'extra']),
            mk(2, ['evaluation', 'criteria', 'rubric', 'scoring']),
            mk(3, ['appendix', 'extra', 'trailing', 'page']),
        ];
        const { alignment, mode } = alignPagesSmart(left, right);
        if (mode !== 'content-lcs') throw new Error(`expected content-lcs, got ${mode}`);
        const matches = alignment.filter((s) => s.type === 'match');
        if (!matches.some((m) => m.leftPage === 2 && m.rightPage === 2)) {
            throw new Error('LCS must rematch evaluation page across index shift');
        }
        if (matches.some((m) => m.leftPage === 1 && m.rightPage === 1)) {
            throw new Error('weak same-index cover must not stay forced as a match');
        }
    });

    check('masterlist-row-insert-keys', () => {
        const mkTable = (rows) => ({
            cells: rows.flatMap((row, r) => row.map((text, c) => ({ r, c, text, raw: text }))),
        });
        const left = mkTable([
            ['DOC-001', 'Alpha title', '2024-01-01'],
            ['DOC-002', 'Beta title', '2024-02-01'],
        ]);
        const right = mkTable([
            ['DOC-000', 'New insert', '2024-01-15'],
            ['DOC-001', 'Alpha title', '2024-01-01'],
            ['DOC-002', 'Beta title', '2024-02-01'],
        ]);
        const aligned = alignTableRowsByContent(left, right);
        if (aligned.pairs.length !== 2) throw new Error(`expected 2 paired rows, got ${aligned.pairs.length}`);
        if (aligned.rightOnly.length !== 1 || aligned.rightOnly[0] !== 0) {
            throw new Error('only the inserted top row should be right-only');
        }
        if (aligned.leftOnly.length !== 0) throw new Error('moved Doc Nos must not be left-only deletes');
        const pairedLeft = aligned.pairs.map((p) => p.left).sort();
        if (pairedLeft.join(',') !== '0,1') throw new Error('existing Doc Nos must stay paired');
    });

    check('phrase-box-paint-band', () => {
        const boxes = splitPhraseBox({ x: 0.10, y: 0.20, w: 0.40, h: 0.08 }, ['INTELLECTUAL', 'PROPERTY']);
        if (boxes.length !== 2) throw new Error('phrase must split into 2 word boxes');
        const mid0 = boxes[0].x + boxes[0].w / 2;
        const mid1 = boxes[1].x + boxes[1].w / 2;
        if (!(mid0 < mid1)) throw new Error('word boxes must stay left-to-right');
        if (!(boxes[0].h <= GLYPH_BAND_H * 1.35)) throw new Error('phrase must clamp tall OCR height');
        if (!(boxes[0].y > 0.20)) throw new Error('phrase clamp must bias downward onto ink');
        if (boxes[1].x <= boxes[0].x + boxes[0].w) {
            throw new Error('phrase gap must separate adjacent word boxes');
        }
    });

    check('form-field-edit-only', () => {
        if (tokensEqual({ norm: '2025' }, { norm: '2026' })) {
            throw new Error('years must stay exact');
        }
        if (!tokensEqual({ norm: 'policy' }, { norm: 'policy' })) {
            throw new Error('labels must still match');
        }
    });

    check('move-paragraph-groupKey', () => {
        const words = ['objective', 'students', 'demonstrate', 'mastery'];
        const tokens = words.map((norm) => ({ norm, t: norm }));
        const a = makeGroupKey('section:2', tokens);
        const b = makeGroupKey('section:2', tokens);
        if (a !== b) throw new Error('groupKey unstable');
    });

    check('shared-letterhead-keep-page', () => {
        const header = ['camarin', 'polytechnic', 'college'];
        const left = {
            page: 1,
            tokens: [
                ...header.map((norm, i) => ({ norm, t: norm, box: { x: 0.1, y: 0.02 + i * 0.005, w: 0.1, h: 0.02 } })),
                ...['syllabus', 'objectives', 'assessment', 'grading'].map((norm, i) => ({
                    norm, t: norm, box: { x: 0.1, y: 0.3 + i * 0.03, w: 0.1, h: 0.02 },
                })),
            ],
        };
        const right = {
            page: 1,
            tokens: [
                ...header.map((norm, i) => ({ norm, t: norm, box: { x: 0.1, y: 0.02 + i * 0.005, w: 0.1, h: 0.02 } })),
                ...['minutes', 'attendance', 'motion', 'adjourned'].map((norm, i) => ({
                    norm, t: norm, box: { x: 0.1, y: 0.3 + i * 0.03, w: 0.1, h: 0.02 },
                })),
            ],
        };
        const { alignment } = alignPagesSmart([left], [right]);
        if (alignment.length !== 1 || alignment[0].type !== 'match') {
            throw new Error('letterhead pages must stay as real p.1↔p.1');
        }
        const score = pageSigSimilarity(pageSignature(left), pageSignature(right));
        if (score >= PAGE_FORCE_UNMATCH) {
            throw new Error('letterhead must not inflate body similarity');
        }
    });

    check('approvals-header-no-false-chg', () => {
        const cellOf = (text, r, c, y) => {
            const words = String(text || '').split(/\s+/).filter(Boolean);
            const tokens = words.map((w, i) => ({
                t: w,
                norm: normalizeWord(w),
                box: { x: 0.1 + c * 0.2 + i * 0.04, y, w: 0.035, h: 0.014 },
            }));
            return { r, c, text, raw: text, tokens, box: tokens[0]?.box || null };
        };
        const left = {
            cells: [
                cellOf('Approvals: Position', 0, 0, 0.4),
                cellOf('Names', 0, 1, 0.4),
                cellOf('Signature', 0, 2, 0.4),
                cellOf('Date', 0, 3, 0.4),
            ],
        };
        const right = {
            cells: [
                cellOf('Approvals: Position', 0, 0, 0.4),
                cellOf('Names', 0, 1, 0.4),
                cellOf('Signature', 0, 2, 0.4),
                cellOf('Date', 0, 3, 0.4),
                cellOf('ISO Chairperson', 1, 0, 0.48),
                cellOf('ESTELITO R. CLEMENTE, PhD', 1, 1, 0.48),
            ],
        };
        const aligned = alignTableRowsByContent(left, right);
        if (!aligned.pairs.some((p) => p.left === 0 && p.right === 0)) {
            throw new Error('header rows must force-pair');
        }
        if (aligned.rightOnly.length !== 1 || aligned.rightOnly[0] !== 1) {
            throw new Error('new approval data row must be right-only insert');
        }
        const diff = diffTableCells([left], [right], [], []);
        const headerChg = [...(diff.leftMarks || []), ...(diff.rightMarks || [])]
            .filter((m) => m.k === 'chg' && /approvals|position|names|signature|date/.test(String(m.norm || '')));
        if (headerChg.length) throw new Error('identical Approvals header must not paint as changed');
        if ((diff.ins || 0) < 1) throw new Error('new approval row must count as inserts');
    });

    check('rev-digit-not-noise', () => {
        if (isNoiseDiffToken({ norm: '0' })) throw new Error('rev digit 0 must not be noise');
        if (isNoiseDiffToken({ norm: '1' })) throw new Error('rev digit 1 must not be noise');
        if (!isNoiseDiffToken({ norm: 'the' })) throw new Error('function words stay noise');
    });

    check('glyph-band-clamp', () => {
        const tall = clampBoxToGlyphBand({ x: 0.2, y: 0.3, w: 0.2, h: 0.08 });
        if (!(tall.h <= GLYPH_BAND_H * 1.35)) throw new Error('tall OCR box must clamp to glyph band');
        if (!(tall.y > 0.3)) throw new Error('clamp must bias downward onto ink');
    });

    check('cache-version', () => {
        if (CACHE_VERSION < 64) throw new Error(`CACHE_VERSION ${CACHE_VERSION} < 64`);
    });

    const failed = results.filter((r) => !r.ok);
    return {
        ok: failed.length === 0,
        cacheVersion: CACHE_VERSION,
        results,
        failed,
    };
}
