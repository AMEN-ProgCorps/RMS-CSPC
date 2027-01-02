{{--
  DCS PARTIAL: Office Intake partial (drf-recur-script.blade.php)
  FILE: resources/views/pages/dcs/office/partials/drf-recur-script.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Looks up the DRF recurring finder values (same API as DCN) and seeds title / originator / type / distribution.
--}}
<script>
(function () {
    const form = document.getElementById('ofiDrfForm');
    const searchInput = document.getElementById('drfFinderSearch');
    const searchArea = document.getElementById('drfFinderSearchArea');
    const finderNo = document.getElementById('drfFinderDocumentNo');
    const finderTitle = document.getElementById('drfFinderCurrentTitle');
    const finderOriginator = document.getElementById('drfFinderOriginator');
    const findBtn = document.getElementById('drfDocNoFind');
    const statusEl = document.getElementById('drfDocNoFindStatus');
    const suggestEl = document.getElementById('drfDocNoSuggestions');
    const storedNo = document.getElementById('drfDocumentNo');
    const confirmed = document.getElementById('drfDocNoConfirmed');
    const reviseInput = document.getElementById('drfFinderReviseNo');
    const typeInput = document.getElementById('drfFinderDocType');
    const masterlistIdInput = document.getElementById('drfFinderMasterlistId');
    const requestIdInput = document.getElementById('drfFinderRequestId');
    const selectedBox = document.getElementById('drfSelectedDocument');
    const reselectBtn = document.getElementById('drfDocNoReselect');
    const finderCard = form && form.querySelector('.ofi-drf-recur-finder');
    if (!form || !finderNo || !finderTitle || !finderOriginator || !storedNo || !confirmed) return;
    if (finderCard && !finderCard.hasAttribute('tabindex')) {
        finderCard.setAttribute('tabindex', '-1');
    }

    const searchUrl = @json(url('/dcs/api/office/revisable-documents'));
    let duplicateMessage = '';
    let duplicateUrl = '';
    let duplicateId = 0;
    let duplicateType = '';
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
        ['drfSuggestTitle', 'drfSuggestOriginator'].forEach(function (id) {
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
    function setFormLocked(isLocked) {
        const fs = document.getElementById('ofiRecurFormFieldset');
        const banner = document.getElementById('ofiRecurDocGateBanner');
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
        const type = (data.doc_type || (typeInput && typeInput.value) || '').trim();
        const rev = data.revise_no != null && data.revise_no !== ''
            ? String(data.revise_no)
            : (reviseInput ? reviseInput.value : '');
        setFieldText('drfSelectedNo', docNo);
        setFieldText('drfSelectedTitle', title);
        setFieldText('drfSelectedOriginator', originator);
        setFieldText('drfSelectedType', type);
        setFieldText('drfSelectedRev', rev !== '' ? ('Rev ' + rev + ' · Latest') : 'Latest');
        setFieldText('drfSelectedRevBadge', rev !== '' ? ('Rev ' + rev) : 'Latest');
        lockFinder(true);
    }

    let applyingMatch = false;
    let suggestTitle = '';
    let suggestOriginator = '';

    /**
     * Displays the office notice overlay or dialog.
     *
     * @param {*} message
     * @param {*} options
     */
    function showOfficeNotice(message, options) {
        options = options || {};
        let root = document.getElementById('ofiNotice');
        if (!root) {
            root = document.createElement('div');
            root.id = 'ofiNotice';
            root.className = 'ofi-notice';
            root.hidden = true;
            root.innerHTML = ''
                + '<div class="ofi-notice-card" role="alertdialog" aria-modal="true" aria-labelledby="ofiNoticeTitle">'
                + '<p class="ofi-notice-kicker">Already submitted</p>'
                + '<h2 id="ofiNoticeTitle">Recurring DRF already open</h2>'
                + '<p id="ofiNoticeMessage"></p>'
                + '<div class="ofi-notice-actions">'
                + '<a class="ofi-notice-ok" id="ofiNoticeOpen" hidden href="#">Open Recurring DRF</a>'
                + '<button type="button" class="ofi-notice-secondary" id="ofiNoticeReselect">Select a different document</button>'
                + '<button type="button" class="ofi-notice-secondary" id="ofiNoticeOk">Close</button>'
                + '</div>'
                + '</div>';
            document.body.appendChild(root);
            root.addEventListener('click', function (event) {
                if (event.target === root) root.hidden = true;
            });
            root.querySelector('#ofiNoticeOk').addEventListener('click', function () {
                root.hidden = true;
            });
            root.querySelector('#ofiNoticeReselect').addEventListener('click', function () {
                root.hidden = true;
                if (reselectBtn) reselectBtn.click();
                else if (typeof clearMatch === 'function') clearMatch();
            });
        }
        const title = root.querySelector('#ofiNoticeTitle');
        if (title) title.textContent = options.title || 'Request already open';
        const text = root.querySelector('#ofiNoticeMessage');
        if (text) text.textContent = message;
        const openLink = root.querySelector('#ofiNoticeOpen');
        if (openLink) {
            if (options.url) {
                openLink.hidden = false;
                openLink.href = options.url;
                openLink.textContent = options.openLabel || 'Open request';
            } else {
                openLink.hidden = true;
                openLink.removeAttribute('href');
            }
        }
        root.hidden = false;
        (openLink && !openLink.hidden ? openLink : root.querySelector('#ofiNoticeOk'))?.focus();
    }

    /**
     * Displays the action label overlay or dialog.
     *
     * @param {*} type
     */
    function openActionLabel(type) {
        return type === 'dcn' ? 'Open DCN' : 'Open Recurring DRF';
    }

    /**
     * Blocked notice title.
     *
     * @param {*} type
     */
    function blockedNoticeTitle(type) {
        if (type === 'missing_school_year') return 'Next school year not configured';
        if (type === 'all_courses_completed') return 'All courses already completed';
        return type === 'dcn' ? 'Document Change Notice already open' : 'Recurring DRF already open';
    }

    /**
     * Blocked banner title.
     *
     * @param {*} type
     */
    function blockedBannerTitle(type) {
        if (type === 'missing_school_year') return 'Cannot start Recurring DRF yet';
        if (type === 'all_courses_completed') return 'Cannot recur this school year';
        return type === 'dcn'
            ? 'Cannot start a Recurring DRF'
            : 'Cannot start another Recurring DRF';
    }

    /**
     * Displays the duplicate overlay or dialog.
     *
     * @param {*} message
     * @param {*} meta
     */
    function showDuplicate(message, meta) {
        meta = meta || {};
        duplicateMessage = message || '';
        duplicateUrl = meta.url ? String(meta.url) : '';
        duplicateId = meta.id ? Number(meta.id) : 0;
        duplicateType = meta.type ? String(meta.type) : '';
        form.dataset.openRequestMessage = duplicateMessage;
        form.dataset.openRequestUrl = duplicateUrl;
        form.dataset.openRequestType = duplicateType;
        form.classList.toggle('is-recur-blocked', duplicateMessage !== '');
        if (selectedBox) selectedBox.classList.toggle('is-blocked', duplicateMessage !== '');
        if (duplicateMessage !== '') {
            setFormLocked(true);
        }
        const box = document.getElementById('drfSelectedDuplicate');
        const text = document.getElementById('drfSelectedDuplicateText');
        const link = document.getElementById('drfSelectedDuplicateLink');
        const linkLabel = document.getElementById('drfSelectedDuplicateLinkLabel');
        const pill = document.getElementById('drfSelectedDuplicatePill');
        const strong = box ? box.querySelector('.ofi-blocked-title, .ofi-alert-body strong') : null;
        if (!box) return;
        box.hidden = duplicateMessage === '';
        if (pill) {
            if (duplicateType === 'dcn') pill.textContent = 'Pending DCN';
            else if (duplicateType === 'missing_school_year') pill.textContent = 'Configuration Needed';
            else if (duplicateType === 'all_courses_completed') pill.textContent = 'Already Completed';
            else pill.textContent = 'Pending Recurring DRF';
        }
        if (strong) strong.textContent = blockedBannerTitle(duplicateType);
        if (text) text.textContent = duplicateMessage;
        else box.textContent = duplicateMessage;
        if (link) {
            if (duplicateUrl) {
                link.hidden = false;
                link.href = duplicateUrl;
                if (linkLabel) linkLabel.textContent = openActionLabel(duplicateType);
                else link.textContent = openActionLabel(duplicateType);
            } else {
                link.hidden = true;
                link.removeAttribute('href');
            }
        }
    }

    const sigFieldMap = {
        prepared_by_name: 'preparedByName',
        prepared_by_designation: 'preparedByDesignation',
        reviewed_by_name: 'reviewedByName',
        reviewed_by_designation: 'reviewedByDesignation',
        approved_by_name: 'approvedByName',
        approved_by_designation: 'approvedByDesignation',
    };
    let seededSignatoryKeys = [];

    /**
     * Clears and resets seeded signatories.
     */
    function clearSeededSignatories() {
        seededSignatoryKeys.forEach(function (key) {
            const input = document.getElementById(sigFieldMap[key])
                || form.querySelector('[data-sig-key="' + key + '"]');
            if (input) input.value = '';
        });
        seededSignatoryKeys = [];
    }

    /**
     * Seed signatories.
     *
     * @param {*} signatories
     */
    function seedSignatories(signatories) {
        clearSeededSignatories();
        if (!signatories || typeof signatories !== 'object') return;
        Object.keys(sigFieldMap).forEach(function (key) {
            const value = String(signatories[key] || '').trim();
            if (!value) return;
            const input = document.getElementById(sigFieldMap[key])
                || form.querySelector('[data-sig-key="' + key + '"]');
            if (!input) return;
            input.value = value;
            input.dataset.autoFilled = '1';
            seededSignatoryKeys.push(key);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    /**
     * Renders and synchronizes signatories after lock in the DOM.
     *
     * @param {*} signatories
     */
    function refreshSignatoriesAfterLock(signatories) {
        if (typeof window.__ofiRefreshDrfSignatories === 'function') {
            window.__ofiRefreshDrfSignatories();
        }
        // API payload wins (registered DRF or Settings assignment for the locked type).
        if (signatories) {
            seedSignatories(signatories);
        }
    }

    /**
     * Clears and resets seeded form fields.
     */
    function clearSeededFormFields() {
        const titleInput = document.getElementById('drfTitle');
        const originInput = document.getElementById('drfOriginatorName')
            || form.querySelector('input[name="originatorName"]');
        if (titleInput) {
            if (!titleInput.value.trim() || titleInput.value.trim() === suggestTitle) {
                titleInput.value = '';
            }
            titleInput.placeholder = 'Enter document title';
        }
        if (originInput) {
            if (!originInput.value.trim() || originInput.value.trim() === suggestOriginator) {
                originInput.value = '';
            }
            originInput.placeholder = 'Separate multiple originators with a comma';
        }
        clearDistributeOffices();
        clearSeededSignatories();
        unlockDocTypeKind();
        if (typeof window.__ofiClearRecurringSyllabiLock === 'function') {
            window.__ofiClearRecurringSyllabiLock();
        }
    }

    /**
     * Clears and resets distribute offices.
     */
    function clearDistributeOffices() {
        const widget = window.__sourceWidgets && window.__sourceWidgets.distribute;
        if (widget && typeof widget.clear === 'function') {
            widget.clear();
            return;
        }
        form.querySelectorAll('input[name="distributeToOffice[]"]').forEach(function (el) {
            el.remove();
        });
        const countEl = form.querySelector('[data-ofi-selected-count="distribute"]');
        if (countEl) countEl.textContent = '0';
        const search = document.getElementById('drfDistributeSearch');
        if (search) search.value = '';
    }

    /**
     * Clears and resets match.
     */
    function clearMatch() {
        if (applyingMatch) return;
        showDuplicate('');
        confirmed.value = '';
        storedNo.value = '';
        if (reviseInput) reviseInput.value = '';
        if (typeInput) typeInput.value = '';
        if (masterlistIdInput) masterlistIdInput.value = '';
        if (requestIdInput) requestIdInput.value = '';
        clearSuggestions();
        clearFieldSuggestions();
        clearSeededFormFields();
        suggestTitle = '';
        suggestOriginator = '';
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
        // Keep focus on the finder — a click would move focus into the button,
        // and removing it in clearSuggestions() jumps the caret to Distribute.
        btn.addEventListener('mousedown', function (e) {
            e.preventDefault();
        });
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            onClick();
        });
        return btn;
    }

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
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    /**
     * Ensures hidden.
     *
     * @param {*} name
     * @param {*} value
     */
    function ensureHidden(name, value) {
        let el = form.querySelector('input[type="hidden"][name="' + name + '"][data-drf-recur-lock="1"]');
        if (!el) {
            el = document.createElement('input');
            el.type = 'hidden';
            el.name = name;
            el.dataset.drfRecurLock = '1';
            form.appendChild(el);
        }
        el.value = value == null ? '' : String(value);
        return el;
    }

    /**
     * Locks doc type kind.
     *
     * @param {*} kind
     * @param {*} docTypeId
     * @param {*} subTypeId
     */
    function lockDocTypeKind(kind, docTypeId, subTypeId) {
        const value = kind === 'external' ? 'external' : 'internal';
        ensureHidden('docTypeKind', value);

        const radios = form.querySelectorAll('input[type="radio"][name="docTypeKind"]');
        radios.forEach(function (radio) {
            radio.checked = radio.value === value;
            radio.disabled = true;
        });
        // Rebuild parent list for this kind before selecting.
        radios.forEach(function (radio) {
            if (radio.value === value) {
                radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        const parentSelect = document.getElementById('drfDocTypeId');
        const subSelect = document.getElementById('drfSubTypeId');
        const parentId = docTypeId ? String(docTypeId) : '';
        const childId = subTypeId ? String(subTypeId) : '';

        if (parentSelect && parentSelect.tagName === 'SELECT') {
            if (parentId) parentSelect.value = parentId;
            parentSelect.disabled = true;
            parentSelect.removeAttribute('name');
            parentSelect.dispatchEvent(new Event('change', { bubbles: true }));
            ensureHidden('docTypeId', parentId);
            if (subSelect) {
                /**
                 * Applies sub.
                 */
                const applySub = function () {
                    if (childId && [].some.call(subSelect.options, function (o) { return o.value === childId; })) {
                        subSelect.value = childId;
                        subSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    } else if (childId) {
                        // Option may not exist yet after parent rebuild — force value then refresh.
                        subSelect.value = childId;
                    }
                    subSelect.disabled = true;
                    subSelect.removeAttribute('name');
                    ensureHidden('subTypeId', subSelect.value || childId || '');
                    if (typeof window.__ofiRefreshDrfSignatories === 'function') {
                        window.__ofiRefreshDrfSignatories();
                    }
                };
                applySub();
                setTimeout(applySub, 0);
            }
        }

        const hintEl = document.getElementById('drfRecurDocTypeHint');
        if (hintEl) hintEl.hidden = false;
    }

    /**
     * Unlocks doc type kind.
     */
    function unlockDocTypeKind() {
        const parentSelect = document.getElementById('drfDocTypeId');
        const subSelect = document.getElementById('drfSubTypeId');
        if (parentSelect && parentSelect.tagName === 'SELECT') {
            parentSelect.disabled = false;
            parentSelect.setAttribute('name', 'docTypeId');
        }
        if (subSelect && subSelect.tagName === 'SELECT') {
            subSelect.disabled = !parentSelect || !parentSelect.value;
            subSelect.setAttribute('name', 'subTypeId');
        }
        form.querySelectorAll('input[type="hidden"][data-drf-recur-lock="1"]').forEach(function (el) {
            el.remove();
        });
        const radios = form.querySelectorAll('input[type="radio"][name="docTypeKind"]');
        radios.forEach(function (radio) {
            radio.disabled = false;
        });
        const hintEl = document.getElementById('drfRecurDocTypeHint');
        if (hintEl) hintEl.hidden = true;
    }

    /**
     * Seed distribute offices.
     *
     * @param {*} ids
     */
    function seedDistributeOffices(ids) {
        const list = Array.isArray(ids)
            ? ids.map(Number).filter(function (id) { return id > 0; })
            : [];
        form.dataset.ofiSeedDistributeIds = list.join(',');
        const widget = window.__sourceWidgets && window.__sourceWidgets.distribute;
        if (!widget) return;
        if (typeof widget.seedQuiet === 'function') {
            widget.seedQuiet(list);
            if (typeof widget.syncHiddenInputs === 'function') {
                widget.syncHiddenInputs();
            }
            return;
        }
        if (typeof widget.clear === 'function') widget.clear();
        if (typeof widget.pick !== 'function') return;
        list.forEach(function (id) {
            widget.pick(id, { quiet: true });
        });
        if (typeof widget.syncHiddenInputs === 'function') {
            widget.syncHiddenInputs();
        }
    }

    /**
     * Displays the field suggestions overlay or dialog.
     *
     * @param {*} data
     */
    function showFieldSuggestions(data) {
        const titleBox = document.getElementById('drfSuggestTitle');
        const titleInput = document.getElementById('drfTitle');
        const originBox = document.getElementById('drfSuggestOriginator');
        const originInput = document.getElementById('drfOriginatorName')
            || form.querySelector('input[name="originatorName"]');
        clearFieldSuggestions();
        suggestTitle = (data.current_title || '').trim();
        suggestOriginator = (data.originator || '').trim();

        if (titleInput) titleInput.placeholder = suggestTitle || 'Enter document title';
        if (originInput) originInput.placeholder = suggestOriginator || 'Separate multiple originators with a comma';
        if (titleBox && suggestTitle) hint(titleBox, 'Press Tab in the empty title to use the registered title.');
        if (originBox && suggestOriginator) hint(originBox, 'Press Tab in the empty originator to use the registered originator.');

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
        if (!data.open_request_message) {
            setFormLocked(false);
        }
        const scrollY = window.scrollY || window.pageYOffset || 0;
        const html = document.documentElement;
        const body = document.body;
        const prevHtmlOverflow = html.style.overflow;
        const prevBodyOverflow = body ? body.style.overflow : '';
        const distSearch = document.getElementById('drfDistributeSearch');
        const distWidget = document.getElementById('drfDistributeWidget');
        const prevDistTab = distSearch ? distSearch.getAttribute('tabindex') : null;
        if (distSearch) distSearch.setAttribute('tabindex', '-1');
        if (distWidget) distWidget.setAttribute('inert', '');
        html.style.overflow = 'hidden';
        if (body) body.style.overflow = 'hidden';
        /**
         * Restores scroll.
         */
        const restoreScroll = function () {
            window.scrollTo(0, scrollY);
        };
        /**
         * Clears and resets freeze.
         */
        const releaseFreeze = function () {
            html.style.overflow = prevHtmlOverflow;
            if (body) body.style.overflow = prevBodyOverflow;
            if (distSearch) {
                if (prevDistTab === null) distSearch.removeAttribute('tabindex');
                else distSearch.setAttribute('tabindex', prevDistTab);
            }
            if (distWidget) distWidget.removeAttribute('inert');
            restoreScroll();
        };
        try {
            if (document.activeElement && typeof document.activeElement.blur === 'function') {
                document.activeElement.blur();
            }
            // Drop previous document’s seeded fields before applying the new match.
            const titleInput = document.getElementById('drfTitle');
            const originInput = document.getElementById('drfOriginatorName')
                || form.querySelector('input[name="originatorName"]');
            if (titleInput && (!titleInput.value.trim() || titleInput.value.trim() === suggestTitle)) {
                titleInput.value = '';
            }
            if (originInput && (!originInput.value.trim() || originInput.value.trim() === suggestOriginator)) {
                originInput.value = '';
            }
            clearDistributeOffices();
            unlockDocTypeKind();
            const canonicalNo = (data.document_no || finderNo.value || '').trim();
            const blockedMessage = data.open_request_message ? String(data.open_request_message) : '';
            const blockedUrl = data.open_request_url ? String(data.open_request_url) : '';
            const blockedId = data.open_request_id || data.open_drf_id || data.open_dcn_id || 0;
            const blockedType = data.open_request_type ? String(data.open_request_type) : '';
            if (data.document_no) finderNo.value = data.document_no;
            if (data.current_title) finderTitle.value = data.current_title;
            if (data.originator) finderOriginator.value = data.originator;
            clearSuggestions();
            showDuplicate(blockedMessage, { url: blockedUrl, id: blockedId, type: blockedType });
            if (blockedMessage) {
                // Show the matched document for context, but do not confirm it for save.
                confirmed.value = '';
                storedNo.value = '';
                if (reviseInput) reviseInput.value = data.revise_no != null && data.revise_no !== '' ? String(data.revise_no) : '';
                if (typeInput) typeInput.value = data.doc_type || '';
                if (masterlistIdInput) masterlistIdInput.value = '';
                if (requestIdInput) requestIdInput.value = '';
                setStatus(
                    (blockedType === 'missing_school_year' || blockedType === 'all_courses_completed')
                        ? blockedMessage
                        : (blockedType === 'dcn'
                            ? 'A Document Change Notice is already open for this document. Open it or select a different document.'
                            : 'A Recurring DRF is already open for this document. Open it or select a different document.'),
                    false
                );
                showSelected(data);
                if (finderCard && typeof finderCard.focus === 'function') {
                    finderCard.focus({ preventScroll: true });
                }
                restoreScroll();
                requestAnimationFrame(function () {
                    showOfficeNotice(blockedMessage, {
                        title: blockedNoticeTitle(blockedType),
                        url: blockedUrl,
                        openLabel: openActionLabel(blockedType),
                    });
                    restoreScroll();
                });
                return;
            }
            confirmed.value = '1';
            storedNo.value = canonicalNo;
            if (reviseInput) reviseInput.value = data.revise_no != null && data.revise_no !== '' ? String(data.revise_no) : '';
            if (typeInput) typeInput.value = data.doc_type || '';
            if (masterlistIdInput) {
                masterlistIdInput.value = data.masterlist_id ? String(data.masterlist_id) : '';
            }
            if (requestIdInput) {
                requestIdInput.value = data.request_id ? String(data.request_id) : '';
            }
            setStatus('Document selected. Choose a different document if this is not the one to recur.', true);
            showFieldSuggestions(data);
            if (data.doc_type_kind || data.doc_type_id || data.sub_type_id) {
                lockDocTypeKind(data.doc_type_kind, data.doc_type_id, data.sub_type_id);
            }
            if (data.recurring_syllabi && typeof window.__ofiApplyRecurringSyllabiLock === 'function') {
                window.__ofiApplyRecurringSyllabiLock(data.recurring_syllabi);
                setTimeout(function () {
                    if (typeof window.__ofiApplyRecurringSyllabiLock === 'function') {
                        window.__ofiApplyRecurringSyllabiLock(data.recurring_syllabi);
                    }
                }, 30);
            } else if (typeof window.__ofiClearRecurringSyllabiLock === 'function') {
                window.__ofiClearRecurringSyllabiLock();
            }
            refreshSignatoriesAfterLock(data.signatories || null);
            // Sub-type lock applies on the next tick — refresh again so disabled selects still resolve.
            setTimeout(function () {
                refreshSignatoriesAfterLock(data.signatories || null);
            }, 0);
            setTimeout(function () {
                refreshSignatoriesAfterLock(data.signatories || null);
            }, 60);
            showSelected(data);
            // Park focus on the finder card — never Distribute, never a removed suggestion btn.
            if (finderCard && typeof finderCard.focus === 'function') {
                finderCard.focus({ preventScroll: true });
            } else if (reselectBtn && typeof reselectBtn.focus === 'function') {
                reselectBtn.focus({ preventScroll: true });
            }
            restoreScroll();
            // Seed offices on the next frame so layout/focus settle first.
            const officeIds = data.distribute_office_ids || [];
            requestAnimationFrame(function () {
                seedDistributeOffices(officeIds);
                if (document.activeElement && document.activeElement.id === 'drfDistributeSearch') {
                    document.activeElement.blur();
                    if (finderCard) finderCard.focus({ preventScroll: true });
                }
                restoreScroll();
            });
        } finally {
            applyingMatch = false;
            restoreScroll();
            requestAnimationFrame(restoreScroll);
            setTimeout(restoreScroll, 50);
            setTimeout(restoreScroll, 150);
            setTimeout(releaseFreeze, 320);
        }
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

    /**
     * Clears and resets selection for new search.
     */
    function resetSelectionForNewSearch() {
        // Keep finder typed values; clear only the previous pick + seeded form fields.
        applyingMatch = false;
        showDuplicate('');
        confirmed.value = '';
        storedNo.value = '';
        if (reviseInput) reviseInput.value = '';
        if (typeInput) typeInput.value = '';
        if (masterlistIdInput) masterlistIdInput.value = '';
        if (requestIdInput) requestIdInput.value = '';
        clearSuggestions();
        clearFieldSuggestions();
        clearSeededFormFields();
        suggestTitle = '';
        suggestOriginator = '';
        lockFinder(false);
    }

    function showEmptySuggestions(q) {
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
                purpose: 'recur',
            });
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
                showEmptySuggestions(q);
            }
        } catch (err) {
            if (seq !== searchSeq) return;
            clearSuggestions();
            setStatus('Could not search documents. Try again.', false);
        } finally {
            if (!isLive && findBtn) findBtn.disabled = false;
        }
    }

    if (reselectBtn) {
        reselectBtn.addEventListener('click', function () {
            const scrollY = window.scrollY || window.pageYOffset || 0;
            clearMatch();
            // Always wipe form fields that came from the previous document.
            const titleInput = document.getElementById('drfTitle');
            const originInput = document.getElementById('drfOriginatorName')
                || form.querySelector('input[name="originatorName"]');
            if (titleInput) {
                titleInput.value = '';
                titleInput.placeholder = 'Enter document title';
            }
            if (originInput) {
                originInput.value = '';
                originInput.placeholder = 'Separate multiple originators with a comma';
            }
            clearSeededSignatories();
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus({ preventScroll: true });
            }
            setStatus('Search by document number or title to select a different document.', false);
            window.scrollTo(0, scrollY);
        });
    }
    if (confirmed.value === '1' && storedNo.value.trim() !== '') {
        showSelected({
            document_no: storedNo.value,
            current_title: finderTitle.value,
            originator: finderOriginator.value,
            doc_type: typeInput ? typeInput.value : '',
            revise_no: reviseInput ? reviseInput.value : '',
        });
    } else {
        // Auto-select registered document when redirected from New DRF "Switch to Recurring DRF".
        try {
            const params = new URLSearchParams(window.location.search || '');
            const preDocNo = (params.get('recur_doc_no') || '').trim();
            const preReqId = parseInt(params.get('recur_request_id') || '0', 10) || 0;
            const targetSyId = (params.get('target_sy_id') || '').trim();
            if (preDocNo !== '' || preReqId > 0) {
                const queryStr = preDocNo !== '' ? preDocNo : String(preReqId);
                if (searchInput && preDocNo !== '') searchInput.value = preDocNo;
                setStatus('Loading registered document for recurring request…', true);
                fetch(searchUrl + '?q=' + encodeURIComponent(queryStr) + '&purpose=recur', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (payload) {
                        const list = Array.isArray(payload && payload.matches) && payload.matches.length
                            ? payload.matches
                            : (Array.isArray(payload && payload.suggestions) && payload.suggestions.length
                                ? payload.suggestions
                                : (payload && payload.found === true && payload.document_no ? [payload] : []));
                        let picked = null;
                        if (preReqId > 0) {
                            picked = list.find(function (m) { return Number(m.request_id || 0) === preReqId; }) || null;
                        }
                        if (!picked && preDocNo !== '') {
                            const want = preDocNo.toLowerCase();
                            picked = list.find(function (m) { return String(m.document_no || '').trim().toLowerCase() === want; }) || null;
                        }
                        if (!picked && list.length === 1) {
                            picked = list[0];
                        }
                        if (picked) {
                            applyMatch(picked);
                            if (targetSyId !== '') {
                                setTimeout(function () {
                                    const sySel = document.getElementById('ofiDrfSchoolYearId');
                                    if (sySel && Array.from(sySel.options).some(function (o) { return String(o.value) === targetSyId; })) {
                                        sySel.value = targetSyId;
                                        sySel.dispatchEvent(new Event('change', { bubbles: true }));
                                    }
                                }, 80);
                            }
                        } else if (searchInput && preDocNo !== '') {
                            findDocument(false);
                        }
                    })
                    .catch(function () {});
            }
        } catch (_) {}
    }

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
            setStatus(
                duplicateType === 'dcn'
                    ? 'A Document Change Notice is already open for this document. Open it or select a different document.'
                    : 'A Recurring DRF is already open for this document. Open it or select a different document.',
                false
            );
            showDuplicate(duplicateMessage, { url: duplicateUrl, id: duplicateId, type: duplicateType });
            showOfficeNotice(duplicateMessage, {
                title: blockedNoticeTitle(duplicateType),
                url: duplicateUrl,
                openLabel: openActionLabel(duplicateType),
            });
            return;
        }
        if (confirmed.value !== '1' || storedNo.value.trim() === '') {
            e.preventDefault();
            e.stopPropagation();
            setStatus('Find the registered document before saving.', false);
            if (searchInput) searchInput.focus();
        }
    }, true);
})();
</script>
