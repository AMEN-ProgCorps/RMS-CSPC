@php
    $initialFrom = (string) ($changeFromValue ?? '');
    $initialTo = (string) ($changeToValue ?? '');
    $initFromTitle = '';
    $initFromRev = '';
    $initFromEffDate = '';
    $initFromOthers = [];
    $initToTitle = '';
    $initToRev = '';
    $initToEffDate = '';
    $initToOthers = [];
    $chkTitle = false;
    $chkRev = false; // Checked automatically once a document to revise is selected
    $chkEffDate = false;
    $chkOthers = false;

    $parseEffToYmd = static function (string $raw): string {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    };

    if (trim($initialFrom) !== '') {
        foreach (preg_split('/\R/u', $initialFrom) ?: [] as $line) {
            if (preg_match('/^\s*Document\s+Title\s*:\s*(.*)$/i', $line, $m)) {
                $chkTitle = true;
                $initFromTitle = trim($m[1]);
            } elseif (preg_match('/^\s*Rev(?:\.|ision(?:\s+No\.?)?)?\s*:\s*(.*)$/i', $line, $m)) {
                $chkRev = true;
                $initFromRev = trim($m[1]);
            } elseif (preg_match('/^\s*Effectivity\s+Date\s*:\s*(.*)$/i', $line, $m)) {
                $chkEffDate = true;
                $initFromEffDate = $parseEffToYmd($m[1]);
            } elseif (preg_match('/^\s*Others\s*:\s*(.*)$/i', $line, $m)) {
                $chkOthers = true;
                if (trim($m[1]) !== '') {
                    $initFromOthers[] = trim($m[1]);
                }
            } elseif (trim($line) !== '') {
                $chkOthers = true;
                $initFromOthers[] = $line;
            }
        }
    }
    if (trim($initialTo) !== '') {
        foreach (preg_split('/\R/u', $initialTo) ?: [] as $line) {
            if (preg_match('/^\s*Document\s+Title\s*:\s*(.*)$/i', $line, $m)) {
                $chkTitle = true;
                $initToTitle = trim($m[1]);
            } elseif (preg_match('/^\s*Rev(?:\.|ision(?:\s+No\.?)?)?\s*:\s*(.*)$/i', $line, $m)) {
                $chkRev = true;
                $initToRev = trim($m[1]);
            } elseif (preg_match('/^\s*Effectivity\s+Date\s*:\s*(.*)$/i', $line, $m)) {
                $chkEffDate = true;
                $initToEffDate = $parseEffToYmd($m[1]);
            } elseif (preg_match('/^\s*Others\s*:\s*(.*)$/i', $line, $m)) {
                $chkOthers = true;
                if (trim($m[1]) !== '') {
                    $initToOthers[] = trim($m[1]);
                }
            } elseif (trim($line) !== '') {
                $chkOthers = true;
                $initToOthers[] = $line;
            }
        }
    }
    $initFromOthersStr = trim(implode("\n", $initFromOthers));
    $initToOthersStr = trim(implode("\n", $initToOthers));
@endphp

<div class="ofi-dcn-box-section" id="ofiDcnChangeDescWrap">
    <label class="ofi-dcn-section-label">Detailed Description of Change: <span class="ofi-req">*</span></label>

    {{-- Hidden canonical fields submitted to backend & rendered on DCN print --}}
    <textarea id="changeFrom" name="changeFrom" hidden maxlength="5000">{{ $initialFrom }}</textarea>
    <textarea id="changeTo" name="changeTo" hidden maxlength="5000">{{ $initialTo }}</textarea>

    {{-- FROM section with checkboxes on the left --}}
    <div class="ofi-dcn-change-card">
        <div class="ofi-dcn-change-head">
            <span class="ofi-dcn-change-badge">From</span>
            <div class="ofi-dcn-change-checks" role="group" aria-label="Select fields to change">
                <label class="ofi-dcn-change-check">
                    <input type="checkbox" id="dcnChkTitle" data-dcn-chg-toggle="title" @checked($chkTitle)>
                    <span>Title</span>
                </label>
                <label class="ofi-dcn-change-check" title="Revision number is automatically checked once a document is selected">
                    <input type="checkbox" id="dcnChkRev" data-dcn-chg-toggle="rev" @checked($chkRev) onclick="return false;">
                    <span>Rev</span>
                </label>
                <label class="ofi-dcn-change-check">
                    <input type="checkbox" id="dcnChkEffDate" data-dcn-chg-toggle="effdate" @checked($chkEffDate)>
                    <span>Effectivity Date</span>
                </label>
                <label class="ofi-dcn-change-check">
                    <input type="checkbox" id="dcnChkOthers" data-dcn-chg-toggle="others" @checked($chkOthers)>
                    <span>Others</span>
                </label>
            </div>
        </div>

        <div class="ofi-dcn-change-fields">
            <div class="reg-field" id="dcnFromTitleWrap" @if(! $chkTitle) hidden style="display:none;" @endif>
                <label for="dcnFromTitle">Document Title <span class="ofi-req">*</span></label>
                <input
                    type="text"
                    id="dcnFromTitle"
                    value="{{ $initFromTitle }}"
                    maxlength="500"
                    placeholder="Previous document title (auto-fetched when document is selected)"
                    @if($chkTitle) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnFromRevWrap" @if(! $chkRev) hidden style="display:none;" @endif>
                <label for="dcnFromRev">Rev <span class="ofi-req">*</span></label>
                <input
                    type="text"
                    id="dcnFromRev"
                    value="{{ $initFromRev }}"
                    maxlength="60"
                    placeholder="Current revision no. (auto-fetched, e.g. 0)"
                    @if($chkRev) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnFromEffDateWrap" @if(! $chkEffDate) hidden style="display:none;" @endif>
                <label for="dcnFromEffDate">Effectivity Date <span class="ofi-req">*</span></label>
                <input
                    type="date"
                    id="dcnFromEffDate"
                    value="{{ $initFromEffDate }}"
                    @if($chkEffDate) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnFromOthersWrap" @if(! $chkOthers) hidden style="display:none;" @endif>
                <label for="dcnFromOthers">Others <span class="ofi-req">*</span></label>
                <textarea
                    id="dcnFromOthers"
                    rows="3"
                    maxlength="4000"
                    placeholder="Describe the current state / other details…"
                    @if($chkOthers) required @else disabled @endif
                >{{ $initFromOthersStr }}</textarea>
            </div>
        </div>
    </div>

    {{-- TO section: mirrors ONLY the checked items from FROM --}}
    <div class="ofi-dcn-change-card is-to">
        <div class="ofi-dcn-change-head">
            <span class="ofi-dcn-change-badge is-to">To</span>
            <span class="ofi-dcn-change-sub">Only the items checked in <strong>From</strong> are shown here.</span>
        </div>

        <div class="ofi-dcn-change-fields">
            <div class="reg-field" id="dcnToTitleWrap" @if(! $chkTitle) hidden style="display:none;" @endif>
                <label for="dcnToTitle">Document Title <span class="ofi-req">*</span></label>
                <input
                    type="text"
                    id="dcnToTitle"
                    value="{{ $initToTitle }}"
                    maxlength="500"
                    placeholder="Proposed new document title (mirrors to New document title below)"
                    @if($chkTitle) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnToRevWrap" @if(! $chkRev) hidden style="display:none;" @endif>
                <label for="dcnToRev">Rev <span class="ofi-req">*</span></label>
                <input
                    type="text"
                    id="dcnToRev"
                    value="{{ $initToRev }}"
                    maxlength="60"
                    placeholder="Next revision no. (auto-incremented, e.g. 1)"
                    @if($chkRev) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnToEffDateWrap" @if(! $chkEffDate) hidden style="display:none;" @endif>
                <label for="dcnToEffDate">Effectivity Date <span class="ofi-req">*</span></label>
                <input
                    type="date"
                    id="dcnToEffDate"
                    value="{{ $initToEffDate }}"
                    @if($chkEffDate) required @else disabled @endif
                >
            </div>

            <div class="reg-field" id="dcnToOthersWrap" @if(! $chkOthers) hidden style="display:none;" @endif>
                <label for="dcnToOthers">Others <span class="ofi-req">*</span></label>
                <textarea
                    id="dcnToOthers"
                    rows="3"
                    maxlength="4000"
                    placeholder="Describe the proposed change / other details…"
                    @if($chkOthers) required @else disabled @endif
                >{{ $initToOthersStr }}</textarea>
            </div>
        </div>
    </div>

    <div class="ofi-alert err" id="dcnChangeDescErr" hidden role="alert"></div>
</div>

<script>
(function () {
    const wrap = document.getElementById('ofiDcnChangeDescWrap');
    if (!wrap) return;

    const changeFromEl = document.getElementById('changeFrom');
    const changeToEl = document.getElementById('changeTo');
    const chkTitle = document.getElementById('dcnChkTitle');
    const chkRev = document.getElementById('dcnChkRev');
    const chkEffDate = document.getElementById('dcnChkEffDate');
    const chkOthers = document.getElementById('dcnChkOthers');

    const fromTitleWrap = document.getElementById('dcnFromTitleWrap');
    const fromRevWrap = document.getElementById('dcnFromRevWrap');
    const fromEffDateWrap = document.getElementById('dcnFromEffDateWrap');
    const fromOthersWrap = document.getElementById('dcnFromOthersWrap');
    const toTitleWrap = document.getElementById('dcnToTitleWrap');
    const toRevWrap = document.getElementById('dcnToRevWrap');
    const toEffDateWrap = document.getElementById('dcnToEffDateWrap');
    const toOthersWrap = document.getElementById('dcnToOthersWrap');

    const fromTitle = document.getElementById('dcnFromTitle');
    const fromRev = document.getElementById('dcnFromRev');
    const fromEffDate = document.getElementById('dcnFromEffDate');
    const fromOthers = document.getElementById('dcnFromOthers');
    const toTitle = document.getElementById('dcnToTitle');
    const toRev = document.getElementById('dcnToRev');
    const toEffDate = document.getElementById('dcnToEffDate');
    const toOthers = document.getElementById('dcnToOthers');
    const errBox = document.getElementById('dcnChangeDescErr');

    let selectedEffDate = '';
    const getDocTitleInput = () => document.getElementById('dcnDocumentTitle');

    function fetchedPrevTitle() {
        const finderTitle = document.getElementById('dcnFinderCurrentTitle');
        const selTitle = document.getElementById('dcnSelectedTitle');
        const v1 = finderTitle ? String(finderTitle.value || '').trim() : '';
        if (v1 !== '') return v1;
        const v2 = selTitle ? String(selTitle.textContent || '').trim() : '';
        return v2 && v2 !== '—' ? v2 : '';
    }

    function fetchedPrevRev() {
        const revInput = document.getElementById('dcnFinderReviseNo');
        const v = revInput ? String(revInput.value || '').trim() : '';
        return v;
    }

    function formatEffDateLabel(ymd) {
        const raw = String(ymd || '').trim();
        if (!raw) return '';
        const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return raw;
        const months = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        const monthName = months[parseInt(m[2], 10) - 1];
        if (!monthName) return raw;
        return monthName + ' ' + m[3] + ', ' + m[1];
    }

    function setRowState(wrapEl, inputEl, enabled) {
        if (wrapEl) {
            wrapEl.hidden = !enabled;
            wrapEl.style.display = enabled ? '' : 'none';
        }
        if (!inputEl) return;
        inputEl.disabled = !enabled;
        inputEl.required = !!enabled;
    }

    function mirrorToDocumentTitle() {
        const docTitleInput = getDocTitleInput();
        if (!docTitleInput) return;
        if (chkTitle && chkTitle.checked) {
            const nextVal = String(toTitle ? toTitle.value : '').trim();
            docTitleInput.value = nextVal;
            docTitleInput.dispatchEvent(new Event('input', { bubbles: true }));
        } else {
            const pt = fetchedPrevTitle();
            if (pt !== '') {
                docTitleInput.value = pt;
                docTitleInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
    }

    function autofillFromSelected(force) {
        if (chkTitle && chkTitle.checked) {
            const pt = fetchedPrevTitle();
            if (pt !== '' && fromTitle && (force || fromTitle.value.trim() === '')) {
                fromTitle.value = pt;
            }
            // "To" Document Title is the NEW title — never prefill it with the old title.
            if (toTitle && pt !== '' && toTitle.value.trim().toLowerCase() === pt.toLowerCase()) {
                toTitle.value = '';
            }
        }
        if (chkEffDate && chkEffDate.checked && selectedEffDate !== '' && fromEffDate && (force || fromEffDate.value.trim() === '')) {
            fromEffDate.value = selectedEffDate;
        }
        if (chkRev && chkRev.checked) {
            const pr = fetchedPrevRev();
            if (pr !== '' && fromRev && (force || fromRev.value.trim() === '')) {
                fromRev.value = pr;
            }
            if (toRev && (force || toRev.value.trim() === '') && fromRev && /^\d+$/.test(fromRev.value.trim())) {
                toRev.value = String(parseInt(fromRev.value.trim(), 10) + 1);
            }
        }
    }

    function syncHiddenOutputs() {
        const fromLines = [];
        const toLines = [];
        if (chkTitle && chkTitle.checked) {
            fromLines.push('Document Title: ' + String(fromTitle ? fromTitle.value : '').trim());
            toLines.push('Document Title: ' + String(toTitle ? toTitle.value : '').trim());
        }
        if (chkRev && chkRev.checked) {
            fromLines.push('Rev: ' + String(fromRev ? fromRev.value : '').trim());
            toLines.push('Rev: ' + String(toRev ? toRev.value : '').trim());
        }

        if (chkEffDate && chkEffDate.checked) {
            const fe = formatEffDateLabel(fromEffDate ? fromEffDate.value : '');
            const te = formatEffDateLabel(toEffDate ? toEffDate.value : '');
            fromLines.push('Effectivity Date: ' + fe);
            toLines.push('Effectivity Date: ' + te);
        }

        if (chkOthers && chkOthers.checked) {
            const fo = String(fromOthers ? fromOthers.value : '').trim();
            const to = String(toOthers ? toOthers.value : '').trim();
            if (fo !== '') fromLines.push('Others: ' + fo);
            if (to !== '') toLines.push('Others: ' + to);
        }
        if (changeFromEl) changeFromEl.value = fromLines.join('\n');
        if (changeToEl) changeToEl.value = toLines.join('\n');
    }

    function syncVisibility() {
        const hasTitle = !!(chkTitle && chkTitle.checked);
        const hasRev = !!(chkRev && chkRev.checked);
        const hasEffDate = !!(chkEffDate && chkEffDate.checked);
        const hasOthers = !!(chkOthers && chkOthers.checked);

        setRowState(fromTitleWrap, fromTitle, hasTitle);
        setRowState(toTitleWrap, toTitle, hasTitle);
        setRowState(fromRevWrap, fromRev, hasRev);
        setRowState(toRevWrap, toRev, hasRev);
        setRowState(fromEffDateWrap, fromEffDate, hasEffDate);
        setRowState(toEffDateWrap, toEffDate, hasEffDate);
        setRowState(fromOthersWrap, fromOthers, hasOthers);
        setRowState(toOthersWrap, toOthers, hasOthers);

        if (errBox) errBox.hidden = true;

        autofillFromSelected(false);
        mirrorToDocumentTitle();
        syncHiddenOutputs();
    }

    [chkTitle, chkEffDate, chkOthers].forEach((cb) => {
        if (cb) cb.addEventListener('change', syncVisibility);
    });
    [fromTitle, fromRev, fromEffDate, fromOthers, toTitle, toRev, toEffDate, toOthers].forEach((el) => {
        if (el) el.addEventListener('input', syncHiddenOutputs);
        if (el) el.addEventListener('change', syncHiddenOutputs);
    });

    if (toTitle) {
        toTitle.addEventListener('input', () => {
            mirrorToDocumentTitle();
            syncHiddenOutputs();
        });
    }

    if (fromRev && toRev) {
        fromRev.addEventListener('input', () => {
            if (/^\d+$/.test(fromRev.value.trim()) && toRev.dataset.userEdited !== '1') {
                toRev.value = String(parseInt(fromRev.value.trim(), 10) + 1);
                syncHiddenOutputs();
            }
        });
        toRev.addEventListener('input', () => {
            toRev.dataset.userEdited = '1';
        });
    }

    window.addEventListener('dcn-doc-selected', (e) => {
        const detail = (e && e.detail) || {};
        const prevTitle = String(detail.title || '').trim();
        const prevRev = (detail.rev !== undefined && detail.rev !== null && String(detail.rev).trim() !== '')
            ? String(detail.rev).trim()
            : '0';
        selectedEffDate = String(detail.effectivity_date || '').trim();

        if (prevTitle !== '' && fromTitle) {
            fromTitle.value = prevTitle;
        }
        if (fromEffDate) {
            fromEffDate.value = selectedEffDate;
        }
        if (chkRev) chkRev.checked = true;
        if (fromRev) {
            fromRev.value = prevRev;
            if (toRev && /^\d+$/.test(prevRev)) {
                toRev.value = String(parseInt(prevRev, 10) + 1);
                toRev.dataset.userEdited = '0';
            }
        }
        // If Title checkbox is NOT checked, prefill New document title with the current document title.
        const docTitleInput = getDocTitleInput();
        if (docTitleInput && !(chkTitle && chkTitle.checked) && prevTitle !== '') {
            docTitleInput.value = prevTitle;
            docTitleInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        syncVisibility();
    });

    window.addEventListener('dcn-doc-cleared', () => {
        selectedEffDate = '';
        if (chkRev) chkRev.checked = false;
        if (fromRev) fromRev.value = '';
        if (toRev) {
            toRev.value = '';
            toRev.dataset.userEdited = '0';
        }
        syncVisibility();
    });

    const form = wrap.closest('form');
    if (form) {
        form.addEventListener('submit', () => {
            if (chkTitle && chkTitle.checked) {
                mirrorToDocumentTitle();
            }
            syncHiddenOutputs();
        }, true);
    }

    syncVisibility();
})();
</script>
