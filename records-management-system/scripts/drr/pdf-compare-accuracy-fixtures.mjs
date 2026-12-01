#!/usr/bin/env node
/**
 * Document Review PDF compare — live-engine accuracy & precision/recall test suite.
 *
 * Directly imports the production diff engine (`resources/js/dcs/pdf-compare-engine.js`)
 * instead of testing copy-pasted helpers.
 *
 * Run: npm run test:drr-accuracy
 */

import {
    CACHE_VERSION,
    PAGE_SIMILARITY_SKIP,
    GLYPH_BAND_H,
    normalizeWord,
    tokensEqual,
    tokensSequenceEqual,
    splitPhraseBox,
    boxFromPdfItem,
    clusterTokensIntoLines,
    clusterTokensIntoBlocks,
    tagRepeatingBoilerplate,
    diffWords,
    diffPageTokens,
    alignPagesSmart,
    alignTableRowsByContent,
    pageSignature,
    pageSigSimilarity,
} from '../../resources/js/dcs/pdf-compare-engine.js';

/** Build realistic reading-order tokens across lines/paragraphs. */
function makeTokensFromParagraphs(paragraphs, { ocr = false, yStart = 0.15, lineStep = 0.022, paraGap = 0.045 } = {}) {
    const tokens = [];
    let y = yStart;
    for (const para of paragraphs) {
        const words = para.split(/\s+/).filter(Boolean);
        let x = 0.08;
        for (const raw of words) {
            const w = Math.max(0.025, Math.min(0.14, raw.length * 0.009));
            if (x + w > 0.92) {
                x = 0.08;
                y += lineStep;
            }
            const norm = normalizeWord(raw);
            if (norm) {
                tokens.push({
                    t: raw,
                    norm,
                    ocr,
                    box: { x, y, w, h: 0.014 },
                });
            }
            x += w + 0.01;
        }
        y += paraGap;
    }
    return tokens;
}

function makeLineTokens(words, { y = 0.2, ocr = false, xStart = 0.08, step = 0.08, h = 0.014 } = {}) {
    return words.map((raw, i) => ({
        t: raw,
        norm: normalizeWord(raw),
        ocr,
        box: { x: xStart + i * step, y, w: step * 0.72, h },
    })).filter((t) => t.norm);
}

let passed = 0;
let failed = 0;

function test(name, fn) {
    try {
        fn();
        passed++;
        console.log(`PASS  ${name}`);
    } catch (err) {
        failed++;
        console.error(`FAIL  ${name}: ${err?.message || err}`);
    }
}

function assert(cond, msg) {
    if (!cond) throw new Error(msg);
}

/* ==========================================================================
 * 1. Critical safety fixes (no missed edits)
 * ========================================================================== */

test('negation-shall-to-shall-not-highlighted', () => {
    const left = makeLineTokens(['The', 'committee', 'shall', 'approve', 'all', 'requests']);
    const right = makeLineTokens(['The', 'committee', 'shall', 'not', 'approve', 'all', 'requests']);
    const res = diffPageTokens(left, right);
    assert(res.ins === 1, `expected 1 insertion, got ${res.ins}`);
    assert(res.rightMarks.length === 1 && res.rightMarks[0].norm === 'not', 'must highlight inserted "not"');
});

test('boolean-and-quantifier-words-never-dropped', () => {
    const pairs = [
        [['any', 'member', 'may', 'vote'], ['all', 'member', 'may', 'vote']],
        [['fees', 'and', 'penalties'], ['fees', 'or', 'penalties']],
        [['no', 'exception', 'applies'], ['exception', 'applies']],
    ];
    for (const [lWords, rWords] of pairs) {
        const res = diffPageTokens(makeLineTokens(lWords), makeLineTokens(rWords));
        assert(
            res.del + res.ins + res.chg >= 1 && (res.leftMarks.length + res.rightMarks.length) >= 1,
            `missed edit between "${lWords.join(' ')}" and "${rWords.join(' ')}"`
        );
    }
});

test('single-word-edit-on-500-word-page-never-skipped', () => {
    assert(PAGE_SIMILARITY_SKIP === 1.0, `expected PAGE_SIMILARITY_SKIP === 1.0, got ${PAGE_SIMILARITY_SKIP}`);
    const baseWords = Array.from({ length: 500 }, (_, i) => `word${i}`);
    const editedWords = baseWords.slice();
    editedWords[250] = 'CHANGED';
    const left = makeTokensFromParagraphs([baseWords.join(' ')], { lineStep: 0.012 });
    const right = makeTokensFromParagraphs([editedWords.join(' ')], { lineStep: 0.012 });
    const res = diffPageTokens(left, right);
    assert(res.chg === 1, `expected 1 changed word on 500-word page, got chg=${res.chg}, del=${res.del}, ins=${res.ins}`);
    assert(res.leftMarks.length === 1 && res.rightMarks.length === 1, 'expected exactly 1 mark on each side');
});

test('edit-after-word-28-in-long-paragraph-never-skipped', () => {
    const prefix = Array.from({ length: 35 }, (_, i) => `clause${i}`).join(' ');
    const left = makeTokensFromParagraphs([`${prefix} original ending amount`]);
    const right = makeTokensFromParagraphs([`${prefix} revised ending amount`]);
    const res = diffPageTokens(left, right);
    assert(res.chg === 1, `expected edit after word 28 to be detected, got chg=${res.chg}`);
    assert(res.leftMarks.some((m) => m.norm === 'original'), 'left mark must cover "original"');
    assert(res.rightMarks.some((m) => m.norm === 'revised'), 'right mark must cover "revised"');
});

test('pure-deletion-and-pure-insertion-never-score-to-empty', () => {
    const left = makeTokensFromParagraphs(['First paragraph stays intact.', 'This entire second paragraph was removed.']);
    const right = makeTokensFromParagraphs(['First paragraph stays intact.']);
    const res = diffPageTokens(left, right);
    assert(res.del === 6, `expected 6 deleted words, got ${res.del}`);
    assert(res.leftMarks.length > 0, 'deleted paragraph must be painted');
});

test('word-order-swap-detected-not-cancelled-by-bag', () => {
    const left = makeLineTokens(['Alpha', 'shall', 'pay', 'Beta']);
    const right = makeLineTokens(['Beta', 'shall', 'pay', 'Alpha']);
    const res = diffPageTokens(left, right);
    assert(res.chg + res.del + res.ins >= 2, 'reordered words must produce diff marks');
    assert(res.leftMarks.length >= 2 && res.rightMarks.length >= 2, 'both swapped words must highlight');
});

/* ==========================================================================
 * 2. Normalization & strict equality
 * ========================================================================== */

test('numeric-and-symbol-normalization-is-lossless', () => {
    assert(normalizeWord('2.5') === '2.5', `got ${normalizeWord('2.5')}`);
    assert(normalizeWord('2.5') !== normalizeWord('25'), '2.5 must not equal 25');
    assert(normalizeWord('007') === '007', `got ${normalizeWord('007')}`);
    assert(normalizeWord('007') !== normalizeWord('7'), '007 must not equal 7');
    assert(normalizeWord('$50') === '$50', `got ${normalizeWord('$50')}`);
    assert(normalizeWord('$50') !== normalizeWord('50'), '$50 must not equal 50');
    assert(normalizeWord('10%') === '10%', `got ${normalizeWord('10%')}`);
    assert(normalizeWord('10%') !== normalizeWord('10'), '10% must not equal 10');
    assert(normalizeWord('2.5.') === '2.5', 'trailing sentence period stripped');
    assert(normalizeWord('I') === 'i' && normalizeWord('I') !== normalizeWord('1'), 'Roman numeral I must not fold to 1');
});

test('exact-equality-default-rejects-edit-distance-1', () => {
    const mustDiffer = [
        ['than', 'then'],
        ['form', 'from'],
        ['approve', 'approved'],
        ['shall', 'shell'],
        ['2.5', '25'],
        ['007', '7'],
    ];
    for (const [a, b] of mustDiffer) {
        assert(
            !tokensEqual({ norm: normalizeWord(a), ocr: false }, { norm: normalizeWord(b), ocr: false }),
            `digital tokens "${a}" and "${b}" must NOT be equal`
        );
        assert(
            !tokensEqual({ norm: normalizeWord(a), ocr: true }, { norm: normalizeWord(b), ocr: true }),
            `OCR tokens "${a}" and "${b}" must NOT be equal`
        );
    }
});

test('ocr-only-known-glyph-confusions-allowed', () => {
    // Allowed when OCR is involved on alphabetic words:
    assert(tokensEqual({ norm: 'm0dern', ocr: true }, { norm: 'modern', ocr: false }), 'OCR 0/o should match');
    assert(tokensEqual({ norm: 'rnaster', ocr: true }, { norm: 'master', ocr: true }), 'OCR rn/m should match');
    assert(tokensEqual({ norm: '1ocal', ocr: true }, { norm: 'local', ocr: false }), 'OCR 1/l should match');
    // Disallowed when both are clean digital text:
    assert(!tokensEqual({ norm: 'm0dern', ocr: false }, { norm: 'modern', ocr: false }), 'digital 0/o must NOT match');
    assert(!tokensEqual({ norm: 'rnaster', ocr: false }, { norm: 'master', ocr: false }), 'digital rn/m must NOT match');
    // Disallowed on numeric/code tokens even with OCR:
    assert(!tokensEqual({ norm: 'doc-001', ocr: true }, { norm: 'doc-00l', ocr: true }), 'codes must stay exact');
});

/* ==========================================================================
 * 3. Highlight geometry, coordinates, and clustering
 * ========================================================================== */

test('non-adjacent-changes-on-same-line-never-cover-unchanged-words', () => {
    const left = makeLineTokens(['Alpha', 'unchanged1', 'unchanged2', 'Omega'], { y: 0.2, xStart: 0.1, step: 0.18 });
    const right = makeLineTokens(['Beta', 'unchanged1', 'unchanged2', 'Gamma'], { y: 0.2, xStart: 0.1, step: 0.18 });
    const res = diffPageTokens(left, right);
    assert(res.leftMarks.length === 2, `expected 2 separate boxes on left, got ${res.leftMarks.length}`);
    assert(res.rightMarks.length === 2, `expected 2 separate boxes on right, got ${res.rightMarks.length}`);
    // Verify the middle unchanged word x-range is NOT covered by either box.
    const midX = left[1].box.x + left[1].box.w / 2;
    for (const m of res.leftMarks) {
        assert(midX < m.box.x || midX > m.box.x + m.box.w, 'highlight box must not cover unchanged middle word');
    }
});

test('consecutive-changed-words-on-same-line-merge-cleanly', () => {
    const left = makeLineTokens(['Keep', 'old', 'phrase', 'here'], { y: 0.2, xStart: 0.1, step: 0.08 });
    const right = makeLineTokens(['Keep', 'new', 'wording', 'here'], { y: 0.2, xStart: 0.1, step: 0.08 });
    const res = diffPageTokens(left, right);
    assert(res.leftMarks.length === 1, `expected 1 merged run on left, got ${res.leftMarks.length}`);
    assert(res.rightMarks.length === 1, `expected 1 merged run on right, got ${res.rightMarks.length}`);
});

test('boxFromPdfItem-handles-nonzero-mediabox-and-rotation', () => {
    // Simulated PDF.js viewport with non-zero origin (50, 100) and 600x800 size.
    const vpOffset = {
        width: 600,
        height: 800,
        convertToViewportRectangle: ([x1, y1, x2, y2]) => [x1 - 50, 800 - (y2 - 100), x2 - 50, 800 - (y1 - 100)],
    };
    const item = { transform: [12, 0, 0, 12, 110, 700], width: 60, height: 12 };
    const box = boxFromPdfItem(item, vpOffset);
    assert(box && Math.abs(box.x - 0.1) < 0.01, `expected x≈0.1 with MediaBox offset, got ${box?.x}`);
    assert(box && Math.abs(box.w - 0.1) < 0.01, `expected w≈0.1, got ${box?.w}`);

    // Simulated 90-degree rotated viewport (width 800, height 600).
    const vpRot90 = {
        width: 800,
        height: 600,
        convertToViewportRectangle: ([x1, y1, x2, y2]) => [y1, x1, y2, x2],
    };
    const rbox = boxFromPdfItem({ transform: [12, 0, 0, 12, 120, 400], width: 60, height: 12 }, vpRot90);
    assert(rbox && rbox.x > 0.45 && rbox.x < 0.55, `expected rotated x≈0.5, got ${rbox?.x}`);
});

test('tight-line-leading-stays-separate-lines', () => {
    // Two lines separated by 0.013 with token height 0.010 (old 0.018 LINE_Y_TOL merged these!).
    const l1 = makeLineTokens(['Line', 'one', 'words'], { y: 0.200, h: 0.010 });
    const l2 = makeLineTokens(['Line', 'two', 'words'], { y: 0.213, h: 0.010 });
    const lines = clusterTokensIntoLines([...l2, ...l1]);
    assert(lines.length === 2, `expected 2 separate lines for tight leading, got ${lines.length}`);
    assert(lines[0].text === 'line one words', `expected line 1 first, got "${lines[0].text}"`);
    assert(lines[1].text === 'line two words', `expected line 2 second, got "${lines[1].text}"`);
});

test('phrase-box-paint-band', () => {
    const boxes = splitPhraseBox({ x: 0.1, y: 0.3, w: 0.4, h: 0.06 }, ['Alpha', 'Beta', 'Gamma']);
    assert(boxes.length === 3, `expected 3 sliced boxes, got ${boxes.length}`);
    for (const b of boxes) {
        assert(b.h <= GLYPH_BAND_H * 1.35 + 1e-6, `box height ${b.h} exceeded glyph band`);
    }
    assert(boxes[0].x < boxes[1].x && boxes[1].x < boxes[2].x, 'boxes must be strictly left-to-right');
});

/* ==========================================================================
 * 4. Document-agnostic boilerplate & page/table alignment
 * ========================================================================== */

test('repetition-boilerplate-detection-is-document-agnostic', () => {
    const mkPage = (page, bodyWord) => ({
        page,
        tokens: [
            ...makeLineTokens(['Acme', 'Corp', 'Confidential'], { y: 0.04 }),
            ...makeLineTokens([bodyWord, 'content', 'unique', `p${page}`], { y: 0.30 }),
            ...makeLineTokens(['Page', String(page), 'of', '4'], { y: 0.94 }),
        ],
    });
    const pages = [mkPage(1, 'alpha'), mkPage(2, 'beta'), mkPage(3, 'gamma'), mkPage(4, 'delta')];
    tagRepeatingBoilerplate(pages);

    const headerTok = pages[0].tokens.find((t) => t.norm === 'acme');
    const footerTok = pages[0].tokens.find((t) => t.norm === 'page');
    const bodyTok = pages[0].tokens.find((t) => t.norm === 'alpha');
    assert(headerTok?.isBoilerplate === true, 'repeating top header should be tagged boilerplate');
    assert(footerTok?.isBoilerplate === true, 'repeating bottom page-number footer should be tagged boilerplate');
    assert(bodyTok?.isBoilerplate === false, 'body text must NOT be tagged boilerplate');
});

test('shared-letterhead-two-different-bodies-do-not-inflate-similarity', () => {
    const mk = (page, body) => ({
        page,
        tokens: [
            ...makeLineTokens(['Universal', 'Header', 'Banner', 'Text'], { y: 0.03 }),
            ...makeLineTokens(body, { y: 0.30 }),
        ],
    });
    const p1 = mk(1, ['budget', 'allocation', 'fiscal', 'quarter']);
    const p2 = mk(1, ['disciplinary', 'hearing', 'student', 'conduct']);
    const sim = pageSigSimilarity(pageSignature(p1), pageSignature(p2));
    assert(sim === 0, `expected 0 body similarity despite shared header, got ${sim}`);
});

test('position-when-strong', () => {
    const mk = (page, words) => ({ page, tokens: makeLineTokens(words, { y: 0.25 }) });
    const left = [mk(1, ['introduction', 'purpose', 'scope', 'policy']), mk(2, ['evaluation', 'criteria', 'rubric', 'scoring'])];
    const right = [mk(1, ['introduction', 'purpose', 'scope', 'policy']), mk(2, ['evaluation', 'criteria', 'rubric', 'scoring'])];
    const { alignment, mode } = alignPagesSmart(left, right);
    assert(mode === 'position', `expected position mode, got ${mode}`);
    assert(alignment.filter((s) => s.type === 'match').length === 2, 'expected 2 matches');
});

test('weak-index-escalates-lcs', () => {
    const mk = (page, words) => ({ page, tokens: makeLineTokens(words, { y: 0.25 }) });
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
    assert(mode === 'content-lcs', `expected content-lcs, got ${mode}`);
    const matches = alignment.filter((s) => s.type === 'match');
    assert(matches.some((m) => m.leftPage === 2 && m.rightPage === 2), 'page 2 must match via LCS');
    assert(!matches.some((m) => m.leftPage === 1 && m.rightPage === 1), 'weak page 1 must not stay matched');
});

test('masterlist-row-insert', () => {
    const mkTable = (rows) => ({
        cells: rows.flatMap((row, r) => row.map((text, c) => ({ r, c, text, raw: text }))),
    });
    const left = mkTable([
        ['Doc No', 'Title', 'Date'],
        ['DOC-001', 'Alpha title', '2024-01-01'],
        ['DOC-002', 'Beta title', '2024-02-01'],
    ]);
    const right = mkTable([
        ['Doc No', 'Title', 'Date'],
        ['DOC-000', 'New insert', '2024-01-15'],
        ['DOC-001', 'Alpha title', '2024-01-01'],
        ['DOC-002', 'Beta title', '2024-02-01'],
    ]);
    const aligned = alignTableRowsByContent(left, right);
    assert(aligned.pairs.length === 3, `expected 3 paired rows (header + 2 data), got ${aligned.pairs.length}`);
    assert(aligned.rightOnly.length === 1 && aligned.rightOnly[0] === 1, `expected rightOnly=[1], got ${JSON.stringify(aligned.rightOnly)}`);
});

test('cache-version>=65', () => {
    assert(CACHE_VERSION >= 65, `expected CACHE_VERSION >= 65, got ${CACHE_VERSION}`);
});

/* ==========================================================================
 * 5. Precision & Recall benchmark across diverse edit scenarios
 * ========================================================================== */

test('precision-and-recall-benchmark', () => {
    const cases = [
        {
            name: 'negation-added',
            left: ['All employees shall comply with the policy.'],
            right: ['All employees shall not comply with the policy.'],
            expectedLeft: [],
            expectedRight: ['not'],
        },
        {
            name: 'decimal-number-change',
            left: ['The interest rate is 2.5% per annum.'],
            right: ['The interest rate is 25% per annum.'],
            expectedLeft: ['2.5%'],
            expectedRight: ['25%'],
        },
        {
            name: 'currency-and-leading-zero',
            left: ['Reference 007 totals $50 for materials.'],
            right: ['Reference 7 totals $55 for materials.'],
            expectedLeft: ['007', '$50'],
            expectedRight: ['7', '$55'],
        },
        {
            name: 'subtle-spelling-edit',
            left: ['Better than expected to approve the form.'],
            right: ['Better then expected to approved the from.'],
            expectedLeft: ['than', 'approve', 'form'],
            expectedRight: ['then', 'approved', 'from'],
        },
        {
            name: 'paragraph-inserted',
            left: ['Section one details.', 'Section three details.'],
            right: ['Section one details.', 'Section two inserted.', 'Section three details.'],
            expectedLeft: [],
            expectedRight: ['section', 'two', 'inserted'],
        },
        {
            name: 'identical-document',
            left: ['No edits were made to this resolution.'],
            right: ['No edits were made to this resolution.'],
            expectedLeft: [],
            expectedRight: [],
        },
    ];

    let tp = 0;
    let fp = 0;
    let fn = 0;

    for (const c of cases) {
        const lt = makeTokensFromParagraphs(c.left);
        const rt = makeTokensFromParagraphs(c.right);
        const d = diffWords(lt, rt);
        const gotL = d.L.map((x) => x.tok.norm);
        const gotR = d.R.map((x) => x.tok.norm);
        const expL = c.expectedLeft.map(normalizeWord);
        const expR = c.expectedRight.map(normalizeWord);

        const scoreSide = (got, exp) => {
            const expCopy = exp.slice();
            for (const g of got) {
                const idx = expCopy.indexOf(g);
                if (idx >= 0) {
                    tp++;
                    expCopy.splice(idx, 1);
                } else {
                    fp++;
                }
            }
            fn += expCopy.length;
        };
        scoreSide(gotL, expL);
        scoreSide(gotR, expR);
    }

    const precision = tp + fp > 0 ? tp / (tp + fp) : 1;
    const recall = tp + fn > 0 ? tp / (tp + fn) : 1;
    assert(precision === 1.0 && recall === 1.0, `benchmark precision=${precision.toFixed(3)}, recall=${recall.toFixed(3)} (tp=${tp}, fp=${fp}, fn=${fn})`);
});

console.log(`\n${passed} passed, ${failed} failed`);
if (failed > 0) {
    process.exit(1);
}
console.log('All DRR PDF compare engine accuracy tests passed.');
