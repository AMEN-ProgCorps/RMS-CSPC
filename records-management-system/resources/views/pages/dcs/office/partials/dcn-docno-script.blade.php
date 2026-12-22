{{--
  DCS PARTIAL: Office Intake partial (dcn-docno-script.blade.php)
  FILE: resources/views/pages/dcs/office/partials/dcn-docno-script.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Looks up the DCN finder values and fills the change form when the latest revision matches.
--}}
<script>
(function () {
    const form = document.getElementById('ofiDcnForm');
    const searchInput = document.getElementById('dcnFinderSearch');
    const searchArea = document.getElementById('dcnFinderSearchArea');
    const finderNo = document.getElementById('dcnFinderDocumentNo');
    const finderTitle = document.getElementById('dcnFinderCurrentTitle');
    const finderOriginator = document.getElementById('dcnFinderOriginator');
    const finderMasterlistId = document.getElementById('dcnFinderMasterlistId');
    const findBtn = document.getElementById('dcnDocNoFind');
    const statusEl = document.getElementById('dcnDocNoFindStatus');
    const suggestEl = document.getElementById('dcnDocNoSuggestions');
    const storedNo = document.getElementById('dcnDocumentNo');
    const confirmed = document.getElementById('dcnDocNoConfirmed');
    const reviseInput = document.getElementById('dcnFinderReviseNo');
    const typeInput = document.getElementById('dcnFinderDocType');
    const selectedBox = document.getElementById('dcnSelectedDocument');
    const reselectBtn = document.getElementById('dcnDocNoReselect');
    const finderCard = form.querySelector('.ofi-dcn-finder-card');
    if (!form || !finderNo || !finderTitle || !finderOriginator || !storedNo || !confirmed) return;

    const searchUrl = @json(url('/dcs/api/office/revisable-documents'));
    const exceptDcnId = form.getAttribute('data-except-dcn') || '';
    let duplicateMessage = '';
    let duplicateRequestUrl = '';
    let duplicateRequestType = '';
    let searchTimer = null;
    let searchSeq = 0;

    /**
     * Sets the status value.
     *
     * @param {*} message
     * @param {*} ok
     */
    function setStatus(message, ok) {
        if (!statusEl) return;
        statusEl.hidden = false;
        statusEl.textContent = message;
        statusEl.dataset.state = ok ? 'ok' : 'bad';
    }

    /**
     * Clears and resets suggestions.
     */
    function clearSuggestions() {
        if (!suggestEl) return;
        suggestEl.hidden = true;
        suggestEl.innerHTML = '';
    }

    /**
     * Clears and resets field suggestions.
     */
    function clearFieldSuggestions() {
        ['dcnSuggestTitle', 'dcnSuggestOriginator', 'dcnSuggestApprovals'].forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.hidden = true;
            el.innerHTML = '';
        });
    }

    /**
     * Sets the field text value.
     *
     * @param {*} id
     * @param {*} value
     */
    function setFieldText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value || '—';
    }

    /**
     * Locks finder.
     *
     * @param {*} locked
     */
    function updateNonOriginReasonUi(isNonOrigin, origOffices) {
        const box = document.getElementById('dcnNonOriginReasonBox');
        const ta = document.getElementById('dcnNonOriginRevisionReason');
        const lbl = document.getElementById('dcnNonOriginOfficeLabel');
        const flagInput = document.getElementById('dcnFinderIsNonOriginating');
        const officesInput = document.getElementById('dcnFinderOriginalOffices');
        const active = !!isNonOrigin;
        if (flagInput) flagInput.value = active ? '1' : '';
        if (officesInput) officesInput.value = active ? String(origOffices || '') : '';
        if (lbl) lbl.textContent = (origOffices && String(origOffices).trim() !== '') ? String(origOffices).trim() : 'another office';
        if (box) box.hidden = !active;
        if (ta) {
            ta.required = active;
            if (!active) ta.value = '';
        }
    }

    function resetUnselectedFormState() {
        const fs = document.getElementById('ofiDcnFormFieldset');
        if (!fs) return;
        ['dcnChkTitle', 'dcnChkRev', 'dcnChkEffDate', 'dcnChkOthers', 'ofiConfirmData', 'ofiAlsoCreateDrf'].forEach(function (id) {
            const cb = document.getElementById(id);
            if (!cb) return;
            if (cb.checked) {
                cb.checked = false;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        fs.querySelectorAll('input[type="text"], input[type="date"], input[type="url"], textarea').forEach(function (el) {
            if (el.readOnly || el.hasAttribute('data-keep-value')) return;
            if (el.id === 'dcnDepartment' || el.name === 'department') return;
            el.value = '';
        });
    }

    function setFormLocked(isLocked) {
        const fs = document.getElementById('ofiDcnFormFieldset');
        const banner = document.getElementById('ofiDcnDocGateBanner');
        if (fs) {
            fs.disabled = !!isLocked;
            if (isLocked) {
                fs.setAttribute('inert', '');
            } else {
                fs.removeAttribute('inert');
            }
        }
        if (banner) {
            banner.hidden = !isLocked;
        }
    }

    function lockFinder(locked) {
        if (searchArea) searchArea.hidden = locked;
        if (findBtn) findBtn.hidden = locked;
        if (finderCard) finderCard.classList.toggle('is-selected', locked);
        if (selectedBox) selectedBox.hidden = !locked;
        if (locked) {
            const canUnlock = confirmed.value === '1' && !duplicateMessage;
            setFormLocked(!canUnlock);
        } else {
            setFormLocked(true);
            updateNonOriginReasonUi(false, '');
            window.dispatchEvent(new CustomEvent('dcn-doc-cleared'));
        }
    }

    /**
     * Displays the selected overlay or dialog.
     *
     * @param {*} data
     */
    function showSelected(data) {
        const docNo = (data.document_no || finderNo.value || '').trim();
        const title = (data.current_title || finderTitle.value || '').trim();
        const originator = (data.originator || finderOriginator.value || '').trim();
        // Prefer the match payload so reselect always refreshes Type (do not keep a stale hidden value).
        const type = (data.doc_type != null && String(data.doc_type).trim() !== '')
            ? String(data.doc_type).trim()
            : ((typeInput && typeInput.value) || '').trim();
        const rev = data.revise_no != null && data.revise_no !== ''
            ? String(data.revise_no)
            : (reviseInput ? reviseInput.value : '');
        setFieldText('dcnSelectedNo', docNo !== '' ? docNo : '—');
        setFieldText('dcnSelectedTitle', title);
        setFieldText('dcnSelectedOriginator', originator);
        setFieldText('dcnSelectedType', type !== '' ? type : '—');
        setFieldText('dcnSelectedRev', rev !== '' ? ('Rev ' + rev + ' · Latest') : 'Latest');
        setFieldText('dcnSelectedRevBadge', rev !== '' ? ('Rev ' + rev) : 'Latest');
        updateNonOriginReasonUi(!!data.is_non_originating && !data.open_request_message, data.original_office_names || '');
        lockFinder(true);
    }

    let applyingMatch = false;

    /**
     * Displays the office notice overlay or dialog.
     *
     * @param {*} message
     */
    function showOfficeNotice(message, opts) {
        opts = opts || {};
        var isPolicy = opts.variant === 'policy';
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        var existing = document.getElementById('ofiNotice');
        if (existing) existing.remove();

        var root = document.createElement('div');
        root.id = 'ofiNotice';
        root.style.cssText = 'position:fixed;inset:0;z-index:100060;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

        var accent = isPolicy ? '#dc2626' : '#0d2a7a';
        var iconBg = isPolicy ? (isDark ? 'rgba(220,38,38,0.16)' : '#fef2f2') : (isDark ? 'rgba(37,99,235,0.16)' : '#eff6ff');
        var iconBorder = isPolicy ? (isDark ? 'rgba(248,113,113,0.35)' : '#fecaca') : (isDark ? 'rgba(147,197,253,0.35)' : '#bfdbfe');
        var iconClass = isPolicy ? 'fa-shield-halved' : 'fa-circle-info';
        var pillBg = isPolicy ? (isDark ? 'rgba(220,38,38,0.2)' : '#fef2f2') : (isDark ? 'rgba(37,99,235,0.2)' : '#eff6ff');
        var pillColor = isPolicy ? (isDark ? '#fca5a5' : '#b91c1c') : (isDark ? '#93c5fd' : '#1d4ed8');
        var cardBg = isDark ? '#0f172a' : '#ffffff';
        var cardBorder = isDark ? '#1e293b' : '#e2e8f0';
        var titleColor = isDark ? '#f8fafc' : '#0f172a';
        var bodyColor = isDark ? '#cbd5e1' : '#475569';
        var footerBg = isDark ? '#111827' : '#f8fafc';
        var footerBorder = isDark ? '#1e293b' : '#f1f5f9';

        var card = document.createElement('div');
        card.setAttribute('role', 'alertdialog');
        card.setAttribute('aria-modal', 'true');
        card.setAttribute('aria-labelledby', 'ofiNoticeTitle');
        card.style.cssText = 'width:100%;max-width:460px;background:' + cardBg + ';border:1px solid ' + cardBorder + ';border-radius:14px;overflow:hidden;box-shadow:0 24px 50px -12px rgba(15,23,42,0.34);font-family:Inter,system-ui,sans-serif;';

        card.innerHTML = ''
            + '<div style="padding:22px 24px 18px;">'
            +   '<div style="display:flex;align-items:flex-start;gap:14px;">'
            +     '<div style="width:42px;height:42px;border-radius:11px;background:' + iconBg + ';border:1px solid ' + iconBorder + ';color:' + accent + ';display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">'
            +       '<i class="fa-solid ' + iconClass + '" aria-hidden="true"></i>'
            +     '</div>'
            +     '<div style="min-width:0;flex:1;">'
            +       '<span id="ofiNoticeKicker" style="display:inline-block;font-size:0.68rem;font-weight:800;letter-spacing:0.06em;text-transform:uppercase;padding:3px 8px;border-radius:999px;background:' + pillBg + ';color:' + pillColor + ';margin-bottom:8px;"></span>'
            +       '<h2 id="ofiNoticeTitle" style="margin:0 0 8px;font-size:1.05rem;font-weight:800;line-height:1.3;color:' + titleColor + ';letter-spacing:-0.01em;"></h2>'
            +       '<p id="ofiNoticeMessage" style="margin:0;font-size:0.86rem;line-height:1.55;color:' + bodyColor + ';"></p>'
            +     '</div>'
            +   '</div>'
            + '</div>'
            + '<div id="ofiNoticeFooter" style="padding:12px 24px;background:' + footerBg + ';border-top:1px solid ' + footerBorder + ';display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;">'
            +   '<button type="button" id="ofiNoticeOk" style="height:36px;padding:0 18px;border-radius:8px;border:none;background:#0d2a7a;color:#ffffff;font-size:0.82rem;font-weight:700;cursor:pointer;">Understood</button>'
            + '</div>';

        card.querySelector('#ofiNoticeKicker').textContent = opts.kicker || 'Already submitted';
        card.querySelector('#ofiNoticeTitle').textContent = opts.title || 'This document already has a request';
        card.querySelector('#ofiNoticeMessage').textContent = message;
        if (opts.actionUrl) {
            var footer = card.querySelector('#ofiNoticeFooter');
            var link = document.createElement('a');
            link.href = String(opts.actionUrl);
            link.textContent = opts.actionLabel || 'Open existing request';
            link.style.cssText = 'display:inline-flex;align-items:center;height:36px;padding:0 16px;border-radius:8px;border:1px solid ' + cardBorder + ';background:transparent;color:' + titleColor + ';font-size:0.82rem;font-weight:700;text-decoration:none;';
            footer.insertBefore(link, footer.firstChild);
        }

        root.appendChild(card);
        document.body.appendChild(root);

        function close() {
            document.removeEventListener('keydown', onKey);
            root.remove();
        }
        function onKey(e) {
            if (e.key === 'Escape') close();
        }
        document.addEventListener('keydown', onKey);
        root.addEventListener('click', function (event) {
            if (event.target === root) close();
        });
        card.querySelector('#ofiNoticeOk').addEventListener('click', close);
        card.querySelector('#ofiNoticeOk').focus();
    }

    /**
     * Displays the duplicate overlay or dialog.
     *
     * @param {*} message
     */
    function showDuplicate(message, url, reqType) {
        duplicateMessage = message || '';
        duplicateRequestUrl = url || '';
        duplicateRequestType = reqType || '';
        form.dataset.openRequestMessage = duplicateMessage;
        window.dispatchEvent(new CustomEvent('dcn-open-request-changed', {
            detail: { blocked: duplicateMessage !== '', message: duplicateMessage },
        }));
        if (selectedBox) selectedBox.classList.toggle('is-blocked', duplicateMessage !== '');
        if (duplicateMessage !== '') {
            setFormLocked(true);
        }
        const box = document.getElementById('dcnSelectedDuplicate');
        if (!box) return;
        box.hidden = duplicateMessage === '';
        if (duplicateMessage === '') return;

        const titleEl = document.getElementById('dcnSelectedDuplicateTitle');
        const pillEl = document.getElementById('dcnSelectedDuplicatePill');
        const textEl = document.getElementById('dcnSelectedDuplicateText');
        const linkEl = document.getElementById('dcnSelectedDuplicateLink');
        const linkLabelEl = document.getElementById('dcnSelectedDuplicateLinkLabel');

        if (pillEl) {
            pillEl.textContent = duplicateRequestType === 'non_origin_blocked'
                ? 'Restricted'
                : (duplicateRequestType === 'recurring_drf' ? 'Pending Recurring DRF' : 'Pending DCN');
        }
        if (titleEl) {
            titleEl.textContent = duplicateRequestType === 'non_origin_blocked'
                ? 'Revision not allowed for this document'
                : 'Cannot start a Document Change Notice';
        }
        if (textEl) {
            textEl.textContent = duplicateMessage;
        }
        if (linkEl) {
            if (duplicateRequestUrl) {
                linkEl.hidden = false;
                linkEl.href = duplicateRequestUrl;
                if (linkLabelEl) {
                    linkLabelEl.textContent = duplicateRequestType === 'recurring_drf' ? 'Open Recurring DRF' : 'Open DCN';
                }
            } else {
                linkEl.hidden = true;
                linkEl.removeAttribute('href');
            }
        }
    }

    /**
     * Clears and resets match.
     */
    function clearMatch() {
        if (applyingMatch) return;
        showDuplicate('');
        confirmed.value = '';
        storedNo.value = '';
        finderNo.value = '';
        finderTitle.value = '';
        finderOriginator.value = '';
        if (finderMasterlistId) finderMasterlistId.value = '';
        suggestTitle = '';
        suggestOriginator = '';
        suggestApprovals = [];
        if (reviseInput) reviseInput.value = '';
        if (typeInput) typeInput.value = '';
        setFieldText('dcnSelectedNo', '—');
        setFieldText('dcnSelectedTitle', '—');
        setFieldText('dcnSelectedOriginator', '—');
        setFieldText('dcnSelectedType', '—');
        setFieldText('dcnSelectedRev', 'Latest');
        clearSuggestions();
        clearFieldSuggestions();
        lockFinder(false);
        if (statusEl && statusEl.dataset.state === 'ok') {
            statusEl.hidden = true;
            statusEl.textContent = '';
        }
    }

    /**
     * Suggestions button.
     *
     * @param {*} label
     * @param {*} onClick
     */
    function suggestionButton(label, onClick) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ofi-suggest-btn';
        btn.textContent = label;
        btn.addEventListener('click', onClick);
        return btn;
    }

    /**
     * Populates approvals in the interface.
     *
     * @param {*} approvals
     * @param {boolean} [force]
     */
    function fillApprovals(approvals, force) {
        const list = document.getElementById('ofiApprovalsList');
        const addBtn = document.getElementById('ofiAddApproval');
        if (!list || !Array.isArray(approvals) || !approvals.length) return;
        let rows = Array.from(list.querySelectorAll('[data-approval-row]'));
        approvals.forEach(function (appr, index) {
            if (!rows[index] && addBtn) {
                addBtn.click();
                rows = Array.from(list.querySelectorAll('[data-approval-row]'));
            }
            const row = rows[index];
            if (!row) return;
            const position = row.querySelector('input[name="approvalPosition[]"]');
            const name = row.querySelector('input[name="approvalName[]"]');
            if (position && (force || position.value.trim() === '')) position.value = appr.position || '';
            if (name && (force || name.value.trim() === '')) name.value = appr.name || '';
            if (position) position.dispatchEvent(new Event('input', { bubbles: true }));
        });
        // Drop extra blank rows left from a previous document selection.
        if (force) {
            rows = Array.from(list.querySelectorAll('[data-approval-row]'));
            for (let i = rows.length - 1; i >= approvals.length && i > 0; i--) {
                const remove = rows[i].querySelector('[data-approval-remove]');
                if (remove) remove.click();
            }
        }
    }

    /**
     * Populates reviewers from Settings / finder payload.
     *
     * @param {*} reviewers
     * @param {boolean} [force]
     */
    function fillReviewers(reviewers, force) {
        const list = document.getElementById('ofiReviewersList');
        const addBtn = document.getElementById('ofiAddReviewer');
        if (!list || !Array.isArray(reviewers) || !reviewers.length) return;
        let rows = Array.from(list.querySelectorAll('[data-reviewer-row]'));
        reviewers.forEach(function (rev, index) {
            if (!rows[index] && addBtn) {
                addBtn.click();
                rows = Array.from(list.querySelectorAll('[data-reviewer-row]'));
            }
            const row = rows[index];
            if (!row) return;
            const name = row.querySelector('input[name="reviewedByName[]"]');
            const label = (rev && typeof rev === 'object') ? (rev.name || '') : String(rev || '');
            if (name && (force || name.value.trim() === '')) name.value = label;
            if (name) name.dispatchEvent(new Event('input', { bubbles: true }));
        });
        if (force) {
            rows = Array.from(list.querySelectorAll('[data-reviewer-row]'));
            for (let i = rows.length - 1; i >= reviewers.length && i > 0; i--) {
                const remove = rows[i].querySelector('[data-reviewer-remove]');
                if (remove) remove.click();
            }
        }
    }

    let suggestTitle = '';
    let suggestOriginator = '';
    let suggestApprovals = [];

    /**
     * Hints action.
     *
     * @param {*} box
     * @param {*} text
     */
    function hint(box, text) {
        if (!box) return;
        box.hidden = false;
        box.innerHTML = '';
        const label = document.createElement('p');
        label.className = 'ofi-suggest-label';
        label.textContent = text;
        box.appendChild(label);
    }

    /**
     * Binds and registers tab fill event listeners.
     *
     * @param {*} input
     * @param {*} read
     */
    function bindTabFill(input, read) {
        if (!input || input.dataset.tabFillBound === '1') return;
        input.dataset.tabFillBound = '1';
        input.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab' || e.shiftKey || input.value.trim() !== '') return;
            const value = read();
            if (!value) return;
            e.preventDefault();
            input.value = value;
            const end = input.value.length;
            try { input.setSelectionRange(end, end); } catch (_) { /* date inputs */ }
        });
    }

    /**
     * Displays the field suggestions overlay or dialog.
     *
     * @param {*} data
     */
    function showFieldSuggestions(data) {
        const titleBox = document.getElementById('dcnSuggestTitle');
        const titleInput = document.getElementById('dcnDocumentTitle');
        const originBox = document.getElementById('dcnSuggestOriginator');
        const originInput = document.getElementById('originatorName');
        const approvalBox = document.getElementById('dcnSuggestApprovals');
        clearFieldSuggestions();
        suggestTitle = (data.current_title || '').trim();
        suggestOriginator = (data.originator || '').trim();
        suggestApprovals = Array.isArray(data.approvals) ? data.approvals.filter(function (row) {
            return row && ((row.position || '').trim() !== '' || (row.name || '').trim() !== '');
        }) : [];

        if (titleInput) titleInput.placeholder = suggestTitle || 'New document title';
        if (originInput) originInput.placeholder = suggestOriginator || 'Enter originator name';
        if (titleBox && suggestTitle) hint(titleBox, 'Press Tab in the empty title to use the previous title.');
        if (originBox && suggestOriginator) hint(originBox, 'Press Tab in the empty originator to use the registered originator.');
        if (approvalBox && suggestApprovals.length) hint(approvalBox, 'Press Tab in an empty Position to use the previous approvals.');

        bindTabFill(titleInput, function () { return suggestTitle; });
        bindTabFill(originInput, function () { return suggestOriginator; });
    }

    /**
     * Applies match.
     *
     * @param {*} data
     */
    function applyMatch(data) {
        applyingMatch = true;
        const canonicalNo = (data.document_no || finderNo.value || '').trim();
        const blockedByPolicy = data.open_request_type === 'non_origin_blocked';
        confirmed.value = blockedByPolicy ? '' : '1';
        storedNo.value = blockedByPolicy ? '' : canonicalNo;
        if (!blockedByPolicy && !data.open_request_message) {
            setFormLocked(false);
        }
        if (reviseInput) reviseInput.value = data.revise_no != null && data.revise_no !== '' ? String(data.revise_no) : '';
        if (typeInput) typeInput.value = data.doc_type || '';
        finderNo.value = data.document_no ? String(data.document_no).trim() : '';
        finderTitle.value = data.current_title ? String(data.current_title).trim() : '';
        finderOriginator.value = data.originator ? String(data.originator).trim() : '';
        if (finderMasterlistId) finderMasterlistId.value = data.masterlist_id ? String(data.masterlist_id) : '';
        clearSuggestions();
        showDuplicate(
            data.open_request_message ? String(data.open_request_message) : '',
            data.open_request_url ? String(data.open_request_url) : '',
            data.open_request_type ? String(data.open_request_type) : ''
        );
        if (duplicateMessage) {
            setStatus(duplicateMessage, false);
            const noticeOpts = blockedByPolicy
                ? {
                    variant: 'policy',
                    kicker: 'Revision restricted',
                    title: 'Non-originating office revision not allowed',
                }
                : (data.open_request_type === 'recurring_drf'
                    ? {
                        variant: 'policy',
                        kicker: 'Unregistered DRF exists',
                        title: 'This document already has a pending Recurring DRF',
                        actionUrl: duplicateRequestUrl,
                        actionLabel: 'Open existing DRF',
                    }
                    : {
                        variant: 'policy',
                        kicker: 'Unregistered DCN exists',
                        title: 'This document already has a pending DCN',
                        actionUrl: duplicateRequestUrl,
                        actionLabel: 'Open existing DCN',
                    });
            showOfficeNotice(duplicateMessage, noticeOpts);
        } else {
            setStatus('Latest revision selected. Choose a different document if this is not the one to revise.', true);
        }
        if (blockedByPolicy) {
            applyingMatch = false;
            return;
        }
        showFieldSuggestions(data);
        showSelected(data);
        // Only reflect Admin-assigned DCN signatories from DCS Settings (no fallback to previous document signatories).
        const dcnSig = data.dcn_signatories && typeof data.dcn_signatories === 'object'
            ? data.dcn_signatories
            : null;
        const approvals = (dcnSig && Array.isArray(dcnSig.approvals) && dcnSig.approvals.length)
            ? dcnSig.approvals
            : [];
        const reviewers = (dcnSig && Array.isArray(dcnSig.reviewers) && dcnSig.reviewers.length)
            ? dcnSig.reviewers
            : [];
        fillApprovals(approvals, true);
        fillReviewers(reviewers, true);
        window.dispatchEvent(new CustomEvent('dcn-doc-selected', {
            detail: {
                title: (data.current_title || '').trim(),
                rev: data.revise_no != null && data.revise_no !== '' ? String(data.revise_no) : '',
                effectivity_date: (data.effectivity_date || '').trim(),
            },
        }));
        applyingMatch = false;
    }

    /**
     * Displays the match list overlay or dialog.
     *
     * @param {*} matches
     */
    function showMatchList(matches) {
        if (!suggestEl) return;
        suggestEl.hidden = false;
        suggestEl.innerHTML = '';
        const label = document.createElement('p');
        label.className = 'ofi-suggest-label';
        label.textContent = matches.length === 1
            ? '1 matching document — click to select and confirm:'
            : matches.length + ' matching documents — click one to select and confirm:';
        suggestEl.appendChild(label);
        matches.forEach(function (item) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-suggest-item ofi-finder-suggest-row';

            const top = document.createElement('div');
            top.className = 'ofi-finder-suggest-top';

            if (item.document_no) {
                const code = document.createElement('span');
                code.className = 'ofi-doc-no-code';
                code.textContent = item.document_no;
                top.appendChild(code);
            }

            const revBadge = document.createElement('span');
            revBadge.className = 'ofi-rev-badge';
            revBadge.textContent = item.revise_no != null && item.revise_no !== '' ? ('Rev ' + item.revise_no) : 'Rev 0';
            top.appendChild(revBadge);

            const titleSpan = document.createElement('span');
            titleSpan.className = 'ofi-finder-suggest-title';
            titleSpan.textContent = item.current_title || 'Untitled document';
            top.appendChild(titleSpan);

            if (item.open_request_message) {
                const dupBadge = document.createElement('span');
                dupBadge.style.cssText = 'margin-left:auto;font-size:0.68rem;font-weight:700;padding:2px 7px;border-radius:999px;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;white-space:nowrap;';
                dupBadge.textContent = item.open_request_type === 'non_origin_blocked'
                    ? 'Restricted'
                    : (item.open_request_type === 'recurring_drf' ? 'Pending DRF' : 'Pending DCN');
                top.appendChild(dupBadge);
            } else if (item.is_non_originating) {
                const nonOrigBadge = document.createElement('span');
                nonOrigBadge.style.cssText = 'margin-left:auto;font-size:0.68rem;font-weight:700;padding:2px 8px;border-radius:999px;background:#fffbeb;color:#b45309;border:1px solid #fde68a;white-space:nowrap;';
                nonOrigBadge.textContent = 'Non-originating';
                top.appendChild(nonOrigBadge);
            }

            btn.appendChild(top);

            const metaBits = [item.originator, (item.doc_type || '').trim()].filter(Boolean);
            if (metaBits.length) {
                const meta = document.createElement('div');
                meta.className = 'ofi-finder-suggest-meta';
                meta.textContent = metaBits.join(' · ');
                btn.appendChild(meta);
            }

            btn.addEventListener('click', function () {
                applyMatch(item);
            });
            suggestEl.appendChild(btn);
        });
    }

    function showEmptySuggestions(q, reason) {
        if (!suggestEl) return;
        suggestEl.hidden = false;
        suggestEl.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'ofi-finder-suggest-empty';
        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-magnifying-glass';
        icon.setAttribute('aria-hidden', 'true');
        const textWrap = document.createElement('div');
        const msg = document.createElement('strong');
        msg.textContent = 'No matching controlled document found for "' + q + '".';
        textWrap.appendChild(msg);
        if (reason) {
            const sub = document.createElement('p');
            sub.textContent = reason;
            textWrap.appendChild(sub);
        } else if (/syllab|tos|rubric/i.test(q)) {
            const sub = document.createElement('p');
            sub.textContent = 'Syllabi and TOS/Rubrics are updated through Recurring DRF, not DCN.';
            textWrap.appendChild(sub);
        }
        box.appendChild(icon);
        box.appendChild(textWrap);
        suggestEl.appendChild(box);
    }

    /**
     * Retrieves and returns matching documents by document number or title.
     */
    async function findDocument(isLive) {
        const q = searchInput ? searchInput.value.trim() : finderNo.value.trim();
        if (!q) {
            clearSuggestions();
            if (!isLive) {
                setStatus('Type a document number or document title to search.', false);
            } else if (statusEl) {
                statusEl.hidden = true;
            }
            return;
        }
        if (isLive && q.length < 2) {
            clearSuggestions();
            return;
        }
        const seq = ++searchSeq;
        if (!isLive && findBtn) findBtn.disabled = true;
        try {
            const params = new URLSearchParams({
                q: q,
                purpose: 'dcn',
            });
            if (exceptDcnId) params.set('exceptId', exceptDcnId);
            const res = await fetch(searchUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (seq !== searchSeq) return;
            if (searchInput && searchInput.value.trim() === '') {
                clearSuggestions();
                if (statusEl) statusEl.hidden = true;
                return;
            }
            if (!res.ok) {
                clearSuggestions();
                setStatus('Could not search documents (HTTP ' + res.status + '). Please refresh and try again.', false);
                return;
            }
            const data = await res.json();
            const matches = Array.isArray(data.matches) && data.matches.length
                ? data.matches.slice()
                : (Array.isArray(data.suggestions) ? data.suggestions.slice() : []);
            if (!matches.length && data && data.found === true && data.document_no) {
                matches.push(data);
            }
            if (matches.length) {
                if (statusEl) statusEl.hidden = true;
                showMatchList(matches);
            } else {
                if (statusEl) statusEl.hidden = true;
                showEmptySuggestions(q, typeof data.empty_reason === 'string' ? data.empty_reason : '');
            }
        } catch (err) {
            if (seq !== searchSeq) return;
            clearSuggestions();
            setStatus('Could not search documents. Try again.', false);
        } finally {
            if (!isLive && findBtn) findBtn.disabled = false;
        }
    }

    document.getElementById('ofiApprovalsList')?.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab' || e.shiftKey) return;
        const input = e.target;
        if (!input || !input.matches || !input.matches('input[name="approvalPosition[]"]')) return;
        if (input.value.trim() !== '' || !suggestApprovals.length) return;
        e.preventDefault();
        fillApprovals(suggestApprovals);
    });

    if (reselectBtn) {
        reselectBtn.addEventListener('click', function () {
            clearMatch();
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
            }
            setStatus('Search by document number or title to select a different document.', false);
        });
    }
    const hasSelectedDoc = storedNo.value.trim() !== ''
        || (finderMasterlistId && finderMasterlistId.value.trim() !== '')
        || finderTitle.value.trim() !== '';
    const navEntries = (window.performance && typeof window.performance.getEntriesByType === 'function')
        ? window.performance.getEntriesByType('navigation')
        : [];
    const isBackNav = !!(navEntries && navEntries[0] && navEntries[0].type === 'back_forward');
    if (isBackNav) {
        clearMatch();
        resetUnselectedFormState();
        if (searchInput) searchInput.value = '';
        setFormLocked(true);
    } else if (confirmed.value === '1' && hasSelectedDoc) {
        showSelected({
            document_no: storedNo.value,
            current_title: finderTitle.value,
            originator: finderOriginator.value,
            doc_type: typeInput ? typeInput.value : '',
            revise_no: reviseInput ? reviseInput.value : '',
        });
    } else {
        resetUnselectedFormState();
        setFormLocked(true);
    }

    window.addEventListener('pageshow', function (e) {
        const navs = (window.performance && typeof window.performance.getEntriesByType === 'function')
            ? window.performance.getEntriesByType('navigation')
            : [];
        const fromBack = !!(e.persisted || (navs && navs[0] && navs[0].type === 'back_forward'));
        if (fromBack) {
            clearMatch();
            resetUnselectedFormState();
            if (searchInput) searchInput.value = '';
            setFormLocked(true);
        }
    });

    if (findBtn) findBtn.addEventListener('click', function () { findDocument(false); });
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            const val = searchInput.value.trim();
            if (val.length < 2) {
                searchSeq++;
                clearSuggestions();
                if (statusEl) statusEl.hidden = true;
                return;
            }
            searchTimer = setTimeout(function () {
                findDocument(true);
            }, 220);
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                searchSeq++;
                clearSuggestions();
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchTimer);
                findDocument(false);
            }
        });
        document.addEventListener('click', function (e) {
            if (searchArea && !searchArea.contains(e.target)) {
                clearSuggestions();
            }
        });
    }
    document.addEventListener('submit', function (e) {
        if (e.target !== form) return;
        const submitter = e.submitter;
        if (submitter && submitter.hasAttribute('formnovalidate')) {
            return;
        }
        if (duplicateMessage) {
            e.preventDefault();
            e.stopPropagation();
            setStatus(duplicateMessage, false);
            showDuplicate(duplicateMessage, duplicateRequestUrl, duplicateRequestType);
            showOfficeNotice(duplicateMessage, {
                variant: 'policy',
                kicker: duplicateRequestType === 'recurring_drf' ? 'Unregistered DRF exists' : 'Unregistered DCN exists',
                title: duplicateRequestType === 'recurring_drf'
                    ? 'This document already has a pending Recurring DRF'
                    : 'This document already has a pending DCN',
                actionUrl: duplicateRequestUrl,
                actionLabel: duplicateRequestType === 'recurring_drf' ? 'Open existing DRF' : 'Open existing DCN',
            });
            return;
        }
        const hasSelected = storedNo.value.trim() !== ''
            || (finderMasterlistId && finderMasterlistId.value.trim() !== '')
            || finderTitle.value.trim() !== '';
        if (confirmed.value !== '1' || !hasSelected) {
            e.preventDefault();
            e.stopPropagation();
            setStatus('Find the registered document before saving.', false);
            if (searchInput) searchInput.focus();
        }
    }, true);
})();
</script>
