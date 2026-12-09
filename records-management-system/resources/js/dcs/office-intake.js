/**
 * DCS ASSET: Office intake forms (create/edit)
 * FILE: resources/js/dcs/office-intake.js
 * DEBUG: OfficeIntakeHelper store/update; print-unlock partials
 */

(function () {
    'use strict';

    /** Escape HTML special characters for safe string interpolation. */
    function escapeHtml(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    /** Strip angle brackets from user-entered text before form submission. */
    function stripTags(s) {
        return String(s ?? '').replace(/[<>]/g, '');
    }

    /** Normalize whitespace and strip tags from editable text inputs/textareas before submitting DRF/DCN forms. */
    function sanitizeFormFields(form) {
        if (!form) return;
        form.querySelectorAll('input, textarea').forEach(function (el) {
            var type = String(el.type || '').toLowerCase();
            if (el.disabled || typeof el.value !== 'string') return;
            if (['password', 'hidden', 'file', 'checkbox', 'radio', 'submit', 'button'].indexOf(type) !== -1) {
                return;
            }
            var next = el.tagName === 'TEXTAREA'
                ? stripTags(el.value).replace(/\r\n|\r/g, '\n').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim()
                : stripTags(el.value).replace(/\s+/g, ' ').trim();
            if (next !== el.value) el.value = next;
        });
    }

    // ── Source Unit (same behavior as Register createSourceUnitWidget) ──
    window.__sourceWidgets = window.__sourceWidgets || {};

    /** Format an office's short chip label using either office_code or office_name. */
    function officeChipLabel(o, labelFormat) {
        const code = String(o.office_code || '').trim();
        if (labelFormat === 'code') {
            return code || String(o.office_name || '').trim();
        }
        return String(o.office_name || '').trim();
    }

    /** Build the escaped HTML label shown for an office inside the search dropdown. */
    function officeDropdownLabel(o, labelFormat) {
        const code = String(o.office_code || '').trim();
        const name = String(o.office_name || '').trim();
        if (labelFormat === 'code' && code) {
            return escapeHtml(code) + (name ? ' — ' + escapeHtml(name) : '');
        }
        const extra = code ? ' (' + escapeHtml(code) + ')' : '';
        return escapeHtml(name) + extra;
    }

    /** Filter and rank offices by exact code, prefix code, prefix name, then alphabetical (capped at 40). */
    function filterOffices(list, q) {
        q = String(q || '').trim().toLowerCase();
        if (!q) return list.slice(0, 40);
        const matched = list.filter(
            (o) =>
                String(o.office_name || '').toLowerCase().includes(q) ||
                String(o.office_code || '').toLowerCase().includes(q)
        );
        matched.sort((a, b) => {
            const aCode = String(a.office_code || '').toLowerCase();
            const bCode = String(b.office_code || '').toLowerCase();
            const aName = String(a.office_name || '').toLowerCase();
            const bName = String(b.office_name || '').toLowerCase();
            const aExactCode = aCode === q ? 0 : 1;
            const bExactCode = bCode === q ? 0 : 1;
            if (aExactCode !== bExactCode) return aExactCode - bExactCode;
            const aStartsCode = aCode.startsWith(q) ? 0 : 1;
            const bStartsCode = bCode.startsWith(q) ? 0 : 1;
            if (aStartsCode !== bStartsCode) return aStartsCode - bStartsCode;
            const aStartsName = aName.startsWith(q) ? 0 : 1;
            const bStartsName = bName.startsWith(q) ? 0 : 1;
            if (aStartsName !== bStartsName) return aStartsName - bStartsName;
            return aName.localeCompare(bName);
        });
        return matched.slice(0, 40);
    }

    /** Render a removable office chip with code/name badge for inline-chip widgets. */
    function officeChipHtml(item, opts, offices) {
        const office = offices.find((o) => Number(o.office_id) === Number(item.id));
        const name = office ? String(office.office_name || '').trim() : '';
        const code = office ? String(office.office_code || '').trim() : '';
        const removeBtn =
            '<button type="button" class="ofi-office-chip-remove" title="Remove office" onclick="event.stopPropagation(); window.__sourceWidgets[\'' +
            opts.key +
            '\'].removeItem(\'office\',\'' +
            escapeHtml(String(item.id)) +
            '\')"><i class="fa-solid fa-xmark"></i></button>';

        if (opts.labelFormat === 'code' && name) {
            return (
                '<div class="ofi-office-chip" title="' +
                escapeHtml(name) +
                '">' +
                '<span class="ofi-office-chip-code">' +
                escapeHtml(item.label) +
                '</span>' +
                '<span class="ofi-office-chip-name">' +
                escapeHtml(name) +
                '</span>' +
                removeBtn +
                '</div>'
            );
        }

        if (name && code) {
            return (
                '<div class="ofi-office-chip" title="' +
                escapeHtml(code) +
                '">' +
                '<span class="ofi-office-chip-code">' +
                escapeHtml(name) +
                '</span>' +
                '<span class="ofi-office-chip-name">' +
                escapeHtml(code) +
                '</span>' +
                removeBtn +
                '</div>'
            );
        }

        return (
            '<div class="ofi-office-chip">' +
            '<span class="ofi-office-chip-code">' +
            escapeHtml(item.label) +
            '</span>' +
            removeBtn +
            '</div>'
        );
    }

    /**
     * Instantiate a multi-select office picker widget (searchable dropdown, chips, hidden form inputs)
     * and register its public API on `window.__sourceWidgets[opts.key]`.
     */
    function createOfficeSourceWidget(opts) {
        const offices = Array.isArray(window.__ofiOffices) ? window.__ofiOffices : [];
        let selected = [];
        let panelOpen = false;
        let scrollResizeHandler = null;

        /** Check whether an office ID is already in the selection list. */
        function isSelected(id) {
            return selected.some((i) => String(i.id) === String(id));
        }

        /** Sync the comma-separated text input with current selections (for non-inline-chip mode). */
        function syncInputText(options) {
            const quiet = !!(options && options.quiet);
            const inputEl = document.getElementById(opts.inputId);
            if (!inputEl || opts.inlineChips) return;
            if (selected.length === 0) {
                inputEl.value = '';
                return;
            }
            inputEl.value = selected.map((i) => i.label).join(', ') + ', ';
            // setSelectionRange scrolls the focused control into view — skip when seeding quietly.
            if (quiet || document.activeElement !== inputEl) return;
            const len = inputEl.value.length;
            try {
                inputEl.setSelectionRange(len, len);
            } catch (_) { /* ignore */ }
        }

        /** Render HTML markup for all currently selected office chips. */
        function renderChipList() {
            return selected
                .map(function (item) {
                    if (opts.inlineChips) {
                        return officeChipHtml(item, opts, offices);
                    }
                    return (
                        '<div class="reg-inline-chip">' +
                        '<span>' +
                        escapeHtml(item.label) +
                        '</span>' +
                        '<button type="button" onclick="event.stopPropagation(); window.__sourceWidgets[\'' +
                        opts.key +
                        '\'].removeItem(\'office\',\'' +
                        escapeHtml(String(item.id)) +
                        '\')"><i class="fa-solid fa-xmark"></i></button>' +
                        '</div>'
                    );
                })
                .join('');
        }

        /** Update all badge counters and panel headers displaying the selected office count. */
        function updateSelectedCount() {
            const n = selected.length;
            document.querySelectorAll('[data-ofi-selected-count="' + opts.key + '"]').forEach((countEl) => {
                countEl.textContent = String(n);
            });
            const arrowCount = document.querySelector('[data-ofi-arrow-count="' + opts.key + '"]');
            if (arrowCount) {
                arrowCount.textContent = String(n);
                arrowCount.hidden = n < 1;
            }
            const chipsEl = opts.chipsId ? document.getElementById(opts.chipsId) : null;
            if (chipsEl) {
                let header = chipsEl.querySelector('[data-ofi-panel-count]');
                if (!header) {
                    header = document.createElement('div');
                    header.className = 'ofi-selected-panel-header';
                    header.setAttribute('data-ofi-panel-count', '1');
                    chipsEl.insertBefore(header, chipsEl.firstChild);
                }
                header.textContent = n === 1 ? '1 office selected' : n + ' offices selected';
            }
        }

        /** Rebuild hidden `<input>` elements (plus distribute CSV backup) inside the form for submission. */
        function writeHiddenInputs() {
            const form = document.getElementById('ofiDrfForm') || document.getElementById('ofiDcnForm');
            const widget = document.getElementById(opts.widgetId);
            // Always write into the form so PHP receives distributeToOffice[] on submit.
            const host = form || widget;
            if (!host) return;
            host.querySelectorAll('input[data-source-hidden][data-ofi-key="' + opts.key + '"]').forEach((el) => el.remove());
            // Also clear legacy hiddens that lacked data-ofi-key (same field name under this widget).
            if (widget) {
                widget.querySelectorAll('input[data-source-hidden]').forEach((el) => {
                    if (el.name === opts.officeFieldName) el.remove();
                });
            }
            if (form && widget && form !== widget) {
                widget.querySelectorAll('input[data-source-hidden][data-ofi-key="' + opts.key + '"]').forEach((el) => el.remove());
            }
            selected.forEach((item) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.dataset.sourceHidden = 'true';
                input.dataset.ofiKey = opts.key;
                input.name = opts.officeFieldName;
                input.value = String(item.id);
                host.appendChild(input);
            });
            // Backup CSV so server validation can recover if array posts empty.
            if (form && opts.key === 'distribute') {
                let backup = form.querySelector('input[name="distributeToOfficeBackup"]');
                if (!backup) {
                    backup = document.createElement('input');
                    backup.type = 'hidden';
                    backup.name = 'distributeToOfficeBackup';
                    form.appendChild(backup);
                }
                backup.value = selected.map((item) => String(item.id)).join(',');
            }
        }

        /** Re-render chips, hidden inputs, and counters; notifies `onSelectionChange` unless `quiet` is set. */
        function render(options) {
            const quiet = !!(options && options.quiet);
            writeHiddenInputs();

            const inlineEl = opts.inlineChipsId ? document.getElementById(opts.inlineChipsId) : null;
            if (inlineEl) {
                inlineEl.innerHTML = selected.length === 0 ? '' : renderChipList();
                inlineEl.classList.toggle('is-empty', selected.length === 0);
            }

            const chipsEl = opts.chipsId ? document.getElementById(opts.chipsId) : null;
            if (chipsEl) {
                chipsEl.innerHTML =
                    selected.length === 0
                        ? '<div class="reg-reldocs-empty">Nothing selected yet</div>'
                        : renderChipList();
            }

            updateSelectedCount();
            if (!quiet) {
                window.__sourceWidgets[opts.key]?.onSelectionChange?.();
            }
        }

        /** Extract the active search token from the input (full text or substring after the last comma). */
        function getCurrentQuery(input) {
            if (opts.inlineChips) {
                return input.value.trim();
            }
            const raw = input.value;
            const lastComma = raw.lastIndexOf(',');
            return (lastComma === -1 ? raw : raw.slice(lastComma + 1)).trim();
        }

        /** Return the results dropdown element, hoisting it to `document.body` for fixed positioning when using inline chips. */
        function ensureResultsDropdown() {
            const dropdown = document.getElementById(opts.resultsId);
            if (!dropdown || !opts.inlineChips) {
                return dropdown;
            }
            if (dropdown.parentElement !== document.body) {
                document.body.appendChild(dropdown);
            }
            dropdown.classList.add('ofi-office-results-floating');
            return dropdown;
        }

        /** Return the active root CSS zoom scale (ui-viewport-scaler sets documentElement.style.zoom < 1 on laptop/zoomed viewports). */
        function getRootZoomScale() {
            const inlineZoom = parseFloat(document.documentElement.style.zoom);
            if (Number.isFinite(inlineZoom) && inlineZoom > 0) {
                return inlineZoom;
            }
            const computedZoom = parseFloat(window.getComputedStyle(document.documentElement).zoom);
            return Number.isFinite(computedZoom) && computedZoom > 0 ? computedZoom : 1;
        }

        /** Position the floating search dropdown directly beneath the input element. */
        function positionResultsDropdown(input, dropdown) {
            if (!opts.inlineChips || !input || !dropdown) {
                return;
            }
            const rect = input.getBoundingClientRect();
            const zoom = getRootZoomScale();
            dropdown.style.position = 'fixed';
            dropdown.style.left = rect.left / zoom + 'px';
            dropdown.style.top = rect.bottom / zoom + 4 + 'px';
            dropdown.style.width = Math.max(rect.width / zoom, 280) + 'px';
            dropdown.style.right = 'auto';
            dropdown.style.zIndex = '9999';
        }

        /** Keep the floating search dropdown aligned with the input on window scroll or resize. */
        function bindResultsScroll(input) {
            if (!opts.inlineChips) {
                return;
            }
            if (scrollResizeHandler) {
                window.removeEventListener('scroll', scrollResizeHandler, true);
                window.removeEventListener('resize', scrollResizeHandler);
            }
            const dropdown = document.getElementById(opts.resultsId);
            scrollResizeHandler = () => {
                if (dropdown && dropdown.style.display === 'block') {
                    positionResultsDropdown(input, dropdown);
                }
            };
            window.addEventListener('scroll', scrollResizeHandler, true);
            window.addEventListener('resize', scrollResizeHandler);
        }

        /** Filter unselected offices matching the current query and render the dropdown list. */
        function handleSearch(input) {
            const dropdown = ensureResultsDropdown() || document.getElementById(opts.resultsId);
            if (!dropdown) return;
            const q = getCurrentQuery(input);
            if (q.length < 1) {
                dropdown.style.display = 'none';
                return;
            }
            const filtered = filterOffices(offices, q).filter((o) => !isSelected(o.office_id));
            if (filtered.length === 0) {
                dropdown.innerHTML = '<div class="reg-reldocs-noresult">No matching offices found</div>';
                dropdown.style.display = 'block';
                if (opts.inlineChips) {
                    positionResultsDropdown(input, dropdown);
                    bindResultsScroll(input);
                }
                return;
            }
            dropdown.innerHTML = filtered
                .map((o) => {
                    return (
                        '<div onmousedown="window.__sourceWidgets[\'' +
                        opts.key +
                        "'].pick(" +
                        o.office_id +
                        ')">' +
                        officeDropdownLabel(o, opts.labelFormat) +
                        '</div>'
                    );
                })
                .join('');
            dropdown.style.display = 'block';
            if (opts.inlineChips) {
                positionResultsDropdown(input, dropdown);
                bindResultsScroll(input);
            }
        }

        /** Add an office by ID if it exists and is not already selected. */
        function addOffice(itemId) {
            const item = offices.find((o) => Number(o.office_id ?? o.id) === Number(itemId));
            if (!item || isSelected(itemId)) return;
            selected.push({
                type: 'office',
                id: item.office_id ?? item.id,
                label: officeChipLabel(item, opts.labelFormat),
            });
            render();
        }

        /** Select an office from the dropdown, clear inline query, hide results, and optionally keep focus. */
        function pick(itemId, pickOpts) {
            const quiet = !!(pickOpts && pickOpts.quiet);
            addOffice(itemId);
            const inputEl = document.getElementById(opts.inputId);
            if (inputEl && opts.inlineChips) {
                inputEl.value = '';
            }
            // Never focus during quiet seeding — focus scrolls the page to distribution.
            if (!quiet && inputEl) {
                inputEl.focus({ preventScroll: true });
            }
            syncInputText({ quiet: quiet });
            const results = document.getElementById(opts.resultsId);
            if (results) results.style.display = 'none';
        }

        /** Clear every selected office without focusing the search input. */
        function clear() {
            selected = [];
            render({ quiet: true });
            syncInputText({ quiet: true });
            const dropdown = document.getElementById(opts.resultsId);
            if (dropdown) dropdown.style.display = 'none';
            closePanel();
            window.__sourceWidgets[opts.key]?.onSelectionChange?.();
        }

        /**
         * Replace selection with the given office ids. Does not focus the search
         * input (avoids scrolling the page to the distribute widget).
         */
        function seedQuiet(ids) {
            const list = Array.isArray(ids) ? ids.map(Number).filter((id) => id > 0) : [];
            selected = [];
            list.forEach((itemId) => {
                const item = offices.find(
                    (o) =>
                        Number(o.office_id) === Number(itemId) ||
                        Number(o.id) === Number(itemId)
                );
                if (!item) return;
                const oid = item.office_id ?? item.id;
                if (selected.some((s) => String(s.id) === String(oid))) return;
                selected.push({
                    type: 'office',
                    id: oid,
                    label: officeChipLabel(item, opts.labelFormat),
                });
            });
            render({ quiet: true });
            // Show selected office names in the input (quiet: no focus / caret / scroll).
            const inputEl = document.getElementById(opts.inputId);
            if (inputEl) {
                inputEl.placeholder = 'Type to search offices...';
                if (selected.length === 0) {
                    inputEl.value = '';
                } else {
                    inputEl.value = selected.map((i) => i.label).join(', ') + ', ';
                }
            }
            const dropdown = document.getElementById(opts.resultsId);
            if (dropdown) dropdown.style.display = 'none';
            // Sync cluster chip labels without focusing the search input.
            const prevActive = document.activeElement;
            window.__sourceWidgets[opts.key]?.onSelectionChange?.();
            if (prevActive && document.activeElement !== prevActive && typeof prevActive.focus === 'function') {
                try {
                    prevActive.focus({ preventScroll: true });
                } catch (_) { /* ignore */ }
            }
            writeHiddenInputs();
        }

        /** Ensure hidden inputs match selected — call before submit validation. */
        function syncHiddenInputs() {
            writeHiddenInputs();
            updateSelectedCount();
            return selected.map((s) => s.id);
        }

        /** Remove a selected item by type and ID and re-render the widget. */
        function removeItem(type, id) {
            selected = selected.filter((i) => !(i.type === type && String(i.id) === String(id)));
            render();
            syncInputText();
        }

        /** Anchor the floating selected-offices panel directly below the widget container. */
        function positionPanel(panelEl, anchorEl) {
            const rect = anchorEl.getBoundingClientRect();
            const zoom = getRootZoomScale();
            panelEl.style.position = 'fixed';
            panelEl.style.top = rect.bottom / zoom + 6 + 'px';
            panelEl.style.left = rect.left / zoom + 'px';
            panelEl.style.width = rect.width / zoom + 'px';
            panelEl.style.zIndex = 9500;
        }

        /** Toggle visibility of the selected-offices popover panel. */
        function togglePanel(e) {
            if (e) e.stopPropagation();
            document.getElementById(opts.resultsId).style.display = 'none';
            panelOpen = !panelOpen;
            const chipsEl = document.getElementById(opts.chipsId);
            const widget = document.getElementById(opts.widgetId);
            if (!chipsEl || !widget) return;

            if (panelOpen) {
                document.body.appendChild(chipsEl);
                positionPanel(chipsEl, widget);
                chipsEl.style.display = 'block';
                scrollResizeHandler = () => positionPanel(chipsEl, widget);
                window.addEventListener('scroll', scrollResizeHandler, true);
                window.addEventListener('resize', scrollResizeHandler);
            } else {
                closePanel();
            }
        }

        /** Close the selected-offices popover panel and detach its scroll/resize listeners. */
        function closePanel() {
            panelOpen = false;
            const chipsEl = opts.chipsId ? document.getElementById(opts.chipsId) : null;
            if (chipsEl) chipsEl.style.display = 'none';
            if (scrollResizeHandler) {
                window.removeEventListener('scroll', scrollResizeHandler, true);
                window.removeEventListener('resize', scrollResizeHandler);
                scrollResizeHandler = null;
            }
        }

        const inputEl = document.getElementById(opts.inputId);
        const arrowEl = opts.arrowId ? document.getElementById(opts.arrowId) : null;
        if (!inputEl) return null;
        if (!opts.inlineChips && !arrowEl) return null;

        inputEl.addEventListener('input', function () {
            closePanel();
            handleSearch(this);
        });
        inputEl.addEventListener('keydown', function (e) {
            if (e.key === 'Backspace' && opts.inlineChips && this.value === '' && selected.length > 0) {
                const last = selected[selected.length - 1];
                removeItem('office', last.id);
                return;
            }
            if (e.key !== 'Enter' && e.key !== ',') return;
            e.preventDefault();
            const q = getCurrentQuery(this);
            if (!q) return;
            const exact = offices.find(
                (o) =>
                    !isSelected(o.office_id) &&
                    (String(o.office_name).toLowerCase() === q.toLowerCase() ||
                        String(o.office_code || '').toLowerCase() === q.toLowerCase())
            );
            if (exact) pick(exact.office_id);
        });
        /** Place the caret at the end of the comma-separated input when focused. */
        function jumpCaretToEnd() {
            if (opts.inlineChips) return;
            // Only move the caret when the user is actually in this field — otherwise
            // setSelectionRange can scroll the page down to the distribute widget.
            if (document.activeElement !== inputEl) return;
            setTimeout(() => {
                if (document.activeElement !== inputEl) return;
                const len = inputEl.value.length;
                try {
                    inputEl.setSelectionRange(len, len);
                } catch (_) { /* ignore */ }
            }, 0);
        }
        inputEl.addEventListener('focus', function () {
            if (opts.inlineChips && this.value.trim().length >= 1) {
                handleSearch(this);
                return;
            }
            jumpCaretToEnd();
        });
        inputEl.addEventListener('click', jumpCaretToEnd);
        if (arrowEl) {
            arrowEl.addEventListener('click', togglePanel);
        }

        document.addEventListener('click', function (e) {
            const widget = document.getElementById(opts.widgetId);
            const chipsEl = opts.chipsId ? document.getElementById(opts.chipsId) : null;
            const dropdown = document.getElementById(opts.resultsId);
            const insideWidget = widget && widget.contains(e.target);
            const insidePanel = chipsEl && chipsEl.contains(e.target);
            const insideDropdown = dropdown && dropdown.contains(e.target);
            if (!insideWidget && !insidePanel && !insideDropdown) {
                if (dropdown) dropdown.style.display = 'none';
                closePanel();
            }
        });

        ensureResultsDropdown();

        const api = {
            pick,
            removeItem,
            clear,
            seedQuiet,
            syncHiddenInputs,
            onSelectionChange: null,
            get selected() { return selected; },
        };
        window.__sourceWidgets[opts.key] = api;

        // Seed from old input / optional default office
        const oldIds = Array.isArray(opts.oldIds)
            ? opts.oldIds.map(Number)
            : Array.isArray(window.__ofiOldSource)
              ? window.__ofiOldSource.map(Number)
              : [];
        oldIds.forEach((id) => {
            const o = offices.find((x) => Number(x.office_id) === Number(id));
            if (o) {
                selected.push({
                    type: 'office',
                    id: o.office_id,
                    label: officeChipLabel(o, opts.labelFormat),
                });
            }
        });
        if (
            selected.length === 0 &&
            opts.seedDefaultOffice !== false &&
            window.__ofiDefaultOffice &&
            window.__ofiDefaultOffice.office_id
        ) {
            selected.push({
                type: 'office',
                id: window.__ofiDefaultOffice.office_id,
                label: officeChipLabel(
                    {
                        office_id: window.__ofiDefaultOffice.office_id,
                        office_name: window.__ofiDefaultOffice.office_name,
                        office_code: window.__ofiDefaultOffice.office_code || '',
                    },
                    opts.labelFormat
                ),
            });
        }
        render();
        syncInputText();
        return api;
    }

    /** Initialize all configured office source/distribution widgets and their quick-select cluster chips. */
    function initSourceWidgets() {
        const configs = Array.isArray(window.__ofiSourceConfigs) ? window.__ofiSourceConfigs : [];
        configs.forEach((cfg) => createOfficeSourceWidget(cfg));

        const clusters = Array.isArray(window.__ofiClusters) ? window.__ofiClusters : [];
        const offices = Array.isArray(window.__ofiOffices) ? window.__ofiOffices : [];
        document.querySelectorAll('[data-ofi-cluster-widget]').forEach((container) => {
            const widget = window.__sourceWidgets[container.dataset.ofiClusterWidget];
            if (!widget || clusters.length === 0) return;

            container.innerHTML = clusters.map((cluster) => (
                '<button type="button" class="reg-cluster-chip" data-cluster="' +
                escapeHtml(cluster.cluster_code) + '">Select all ' +
                escapeHtml(cluster.cluster_name) + '</button>'
            )).join('');

            const clusterOffices = (code) => offices.filter(
                (office) => String(office.cluster || '') === String(code)
            );
            const syncClusterButtons = () => {
                container.querySelectorAll('[data-cluster]').forEach((button) => {
                    const members = clusterOffices(button.dataset.cluster);
                    const isFullySelected = members.length > 0 && members.every((office) =>
                        widget.selected.some((selected) => String(selected.id) === String(office.office_id))
                    );
                    button.classList.toggle('is-active', isFullySelected);
                    button.setAttribute('aria-pressed', String(isFullySelected));
                    button.textContent = (isFullySelected ? 'Remove ' : 'Select all ') +
                        String(button.dataset.clusterName || 'cluster');
                });
            };

            container.querySelectorAll('[data-cluster]').forEach((button) => {
                const cluster = clusters.find((item) => String(item.cluster_code) === String(button.dataset.cluster));
                button.dataset.clusterName = cluster?.cluster_name || 'cluster';
                button.addEventListener('click', () => {
                    const code = String(button.dataset.cluster || '');
                    const members = clusterOffices(code);
                    const isFullySelected = members.length > 0 && members.every((office) =>
                        widget.selected.some((selected) => String(selected.id) === String(office.office_id))
                    );

                    members.forEach((office) => {
                        if (isFullySelected) {
                            widget.removeItem('office', office.office_id);
                        } else {
                            // Quiet pick — avoid focusing Distribute (scrolls the page).
                            widget.pick(office.office_id, { quiet: true });
                        }
                    });
                    if (typeof widget.syncHiddenInputs === 'function') {
                        widget.syncHiddenInputs();
                    }
                    syncClusterButtons();
                });
            });
            widget.onSelectionChange = syncClusterButtons;
            syncClusterButtons();
        });
    }

    // ── Revision document search (DCN) ─────────────────────────────────
    let revisionRowUidCounter = 0;
    const revSearchCache = {};
    const revSearchTimers = {};

    /** Build the `<td>` HTML template for a new DCN "Documents for Revision" table row. */
    function revisionRowCellsHTML() {
        return (
            '<td>' +
            '<input type="text" name="documentNo[]" placeholder="Search or enter document no." autocomplete="off">' +
            '<input type="hidden" name="revisionScannedPath[]" value="">' +
            '<input type="hidden" name="revisionMasterlistId[]" value="">' +
            '<input type="hidden" name="revisionLinked[]" value="0">' +
            '</td>' +
            '<td><input type="text" name="documentTitle[]" placeholder="Search or enter document title" autocomplete="off"></td>' +
            '<td><input type="date" name="effectiveDate[]" readonly class="reg-revrow-locked" tabindex="-1"></td>' +
            '<td><input type="number" name="revisionNo[]" placeholder="—" readonly class="reg-revrow-locked" tabindex="-1"></td>' +
            '<td class="reg-rev-scan-cell" style="text-align:center;color:#94a3b8;">—</td>' +
            '<td class="reg-rev-purpose-cell">' +
            '<input type="hidden" name="revisionPurpose[]" value="">' +
            '<span class="reg-rev-purpose-text">—</span>' +
            '</td>' +
            '<td><button type="button" class="reg-row-del" onclick="ofiRemoveRevisionRow(this)"><i class="fa-solid fa-trash-can"></i></button></td>'
        );
    }

    /** Return (or create on `document.body`) the fixed autocomplete dropdown for a revision search field. */
    function getOrCreateRevSearchDropdown(key) {
        let dd = document.getElementById('ofiRevSearch_' + key);
        if (!dd) {
            dd = document.createElement('div');
            dd.id = 'ofiRevSearch_' + key;
            dd.className = 'ofi-rev-dropdown';
            document.body.appendChild(dd);
        }
        return dd;
    }

    /** Position a fixed revision search dropdown directly below its target input. */
    function positionFixedDropdown(dd, input) {
        const r = input.getBoundingClientRect();
        dd.style.position = 'fixed';
        dd.style.left = r.left + 'px';
        dd.style.top = r.bottom + 4 + 'px';
        dd.style.minWidth = Math.max(r.width, 280) + 'px';
        dd.style.zIndex = '9999';
    }

    /** Hide a revision search dropdown by key. */
    function closeRevSearchDropdown(key) {
        const dd = document.getElementById('ofiRevSearch_' + key);
        if (dd) dd.style.display = 'none';
    }

    /** Remove a revision search dropdown element from the DOM. */
    function removeRevSearchDropdown(key) {
        const dd = document.getElementById('ofiRevSearch_' + key);
        if (dd) dd.remove();
    }

    /** Clean up both title and doc-no search dropdowns belonging to a removed table row. */
    function removeRevisionRowDropdowns(tr) {
        if (!tr.dataset.uid) return;
        removeRevSearchDropdown(tr.dataset.uid + '_title');
        removeRevSearchDropdown(tr.dataset.uid + '_no');
    }

    /** Mark a revision table row as linked to a masterlist document and lock its metadata inputs. */
    function lockRevisionRowFields(row) {
        row.dataset.linked = 'true';
        const linked = row.querySelector('input[name="revisionLinked[]"]');
        if (linked) linked.value = '1';
        row.querySelectorAll(
            'input[name="documentNo[]"], input[name="documentTitle[]"], input[name="effectiveDate[]"], input[name="revisionNo[]"]'
        ).forEach((el) => {
            el.readOnly = true;
            el.classList.add('reg-revrow-locked');
        });
    }

    /** Render either a PDF view button or a dash placeholder in the row's scanned-copy cell. */
    function lockRevisionScannedCopyCell(row, scannedCopyUrl) {
        const cell = row.querySelector('.reg-rev-scan-cell, .ofi-rev-scan');
        if (!cell) return;
        if (scannedCopyUrl) {
            cell.innerHTML =
                '<button type="button" class="reg-revrow-viewfile reg-revrow-viewfile-pdf" onclick="window.open(\'' +
                escapeHtml(scannedCopyUrl) +
                '\', \'_blank\')" title="View PDF"><i class="fa-solid fa-file-pdf"></i></button>';
        } else {
            cell.style.textAlign = 'center';
            cell.innerHTML = '<span style="color:#94a3b8;">—</span>';
        }
    }

    /** Fill a revision row's inputs from a masterlist document record and lock its fields. */
    function populateRevisionRowFromDoc(row, doc) {
        if (!row || !doc) return;
        const titleInput = row.querySelector('input[name="documentTitle[]"]');
        const noInput = row.querySelector('input[name="documentNo[]"]');
        const effField = row.querySelector('input[name="effectiveDate[]"]');
        const revField = row.querySelector('input[name="revisionNo[]"]');
        const pathInput = row.querySelector('input[name="revisionScannedPath[]"]');
        const mlInput = row.querySelector('input[name="revisionMasterlistId[]"]');
        const purposeField = row.querySelector('input[name="revisionPurpose[]"]');
        const purposeText = row.querySelector('.reg-rev-purpose-text, .ofi-rev-purpose-text');

        if (titleInput) titleInput.value = doc.doc_title || '';
        if (noInput) noInput.value = doc.doc_no || '';
        if (effField) effField.value = doc.effectivity_date || '';
        if (revField) revField.value = doc.revise_no != null ? doc.revise_no : '';
        if (pathInput) pathInput.value = doc.scanned_copy_path || '';
        if (mlInput) mlInput.value = doc.masterlist_id || '';

        // Rev 0 has no DCN → no Brief Purpose. Later revs use DCN justification only.
        const reviseNo = Number(doc.revise_no ?? 0);
        const purpose = reviseNo > 0 ? String(doc.brief_purpose || '').trim() : '';
        if (purposeField) purposeField.value = purpose;
        if (purposeText) {
            purposeText.textContent = purpose || '—';
            purposeText.classList.toggle('is-wrap', purpose.length > 42);
        }

        lockRevisionRowFields(row);
        lockRevisionScannedCopyCell(row, doc.scanned_copy_url);
    }

    /** Remove previously expanded history rows for `docNo` before repopulating from fresh revision data. */
    function clearLinkedRowsForDocument(tbody, docNo, exceptRow) {
        if (!tbody || !docNo) return;
        [...tbody.querySelectorAll('tr')].forEach((tr) => {
            if (tr === exceptRow) return;
            if ((tr.dataset.linkedDocNo || '') !== docNo) {
                return;
            }
            removeRevisionRowDropdowns(tr);
            tr.remove();
        });
    }

    /** Prevent deletion of auto-populated historical revision rows by removing their delete button. */
    function lockRevisionHistoryRow(tr) {
        if (!tr) return;
        tr.dataset.historyLocked = 'true';
        const btn = tr.querySelector('.reg-row-del');
        if (btn) btn.remove();
    }

    /** Populate the anchor row with the picked document and insert locked child rows for its revision history. */
    async function fillRevisionTableWithDocumentHistory(anchorRow, docs, options) {
        const tbody = document.getElementById('revisionTableBody');
        if (!tbody || !anchorRow || !docs.length) return;
        const pickedDocNo = String((options && options.docNo) || docs[0].doc_no || '')
            .trim()
            .toLowerCase();

        clearLinkedRowsForDocument(tbody, pickedDocNo, anchorRow);
        populateRevisionRowFromDoc(anchorRow, docs[0]);
        anchorRow.dataset.linked = 'true';
        anchorRow.dataset.linkedDocNo = pickedDocNo;

        let insertAfter = anchorRow;
        for (let i = 1; i < docs.length; i++) {
            const tr = document.createElement('tr');
            tr.innerHTML = revisionRowCellsHTML();
            insertAfter.after(tr);
            bindRevisionRowSearch(tr);
            populateRevisionRowFromDoc(tr, docs[i]);
            tr.dataset.linked = 'true';
            tr.dataset.linkedDocNo = pickedDocNo;
            lockRevisionHistoryRow(tr);
            insertAfter = tr;
        }
    }

    window.ofiPickRevisionDocument = async function (key, idx) {
        const doc = (revSearchCache[key] || [])[idx];
        if (!doc) return;
        closeRevSearchDropdown(key);

        if (key.startsWith('dcnSingle_')) {
            populateDcnDocumentFields(doc);
            return;
        }

        const uid = key.split('_')[0];
        const row = document.querySelector('#revisionTableBody tr[data-uid="' + uid + '"]');
        if (!row) return;

        let revisions = [];
        try {
            if (doc.request_id) {
                const params = new URLSearchParams({ request_id: String(doc.request_id) });
                if (doc.doc_no) params.set('doc_no', doc.doc_no);
                revisions = await fetch('/dcs/api/documents/revisions?' + params.toString()).then((r) => r.json());
            }
        } catch (e) {
            console.error('Failed to load document revisions:', e);
        }
        if (!Array.isArray(revisions) || revisions.length === 0) {
            revisions = [doc];
        }
        await fillRevisionTableWithDocumentHistory(row, revisions, {
            docNo: String(doc.doc_no || '').trim().toLowerCase(),
        });
    };

    /** Debounce `/dcs/api/documents/search` queries for DCN revision inputs, filtering out already-selected document numbers. */
    function handleRevisionSearchInput(input, key, field) {
        if (input.readOnly) return;
        clearTimeout(revSearchTimers[key]);
        const dd = getOrCreateRevSearchDropdown(key);
        const q = input.value.trim();
        if (q.length < 1) {
            dd.style.display = 'none';
            return;
        }

        dd.innerHTML = '<div class="ofi-source-empty">Searching…</div>';
        positionFixedDropdown(dd, input);
        dd.style.display = 'block';

        revSearchTimers[key] = setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    q,
                    field: field || '',
                    originator_self: window.__ofiOriginatorSelf ? '1' : '0',
                });
                const raw = await fetch('/dcs/api/documents/search?' + params.toString()).then((r) => r.json());
                const taken = new Set();
                document.querySelectorAll('input[name="documentNo[]"]').forEach(function (el) {
                    if (el === input) return;
                    const value = String(el.value || '').trim().toLowerCase();
                    if (value) taken.add(value);
                });
                const data = (Array.isArray(raw) ? raw : []).filter(function (doc) {
                    return !taken.has(String(doc.doc_no || '').trim().toLowerCase());
                });
                revSearchCache[key] = data;
                dd.innerHTML =
                    data.length === 0
                        ? '<div class="ofi-source-empty">' + (taken.size && Array.isArray(raw) && raw.length
                            ? 'That document is already in Documents for Revision.'
                            : 'No matching documents (originator must be you)') + '</div>'
                        : data
                              .map(
                                  (d, idx) =>
                                      '<div class="ofi-source-item" onmousedown="ofiPickRevisionDocument(\'' +
                                      key +
                                      "', " +
                                      idx +
                                      ')">' +
                                      escapeHtml(d.label) +
                                      '</div>'
                              )
                              .join('');
                positionFixedDropdown(dd, input);
                dd.style.display = 'block';
            } catch (e) {
                console.error('Revision doc search failed:', e);
            }
        }, 300);
    }

    /** Attach input/focus search listeners once to a revision document number or title field. */
    function bindRevisionSearchInput(input, uid, field) {
        if (!input || input.dataset.searchBound) return;
        input.dataset.searchBound = 'true';
        const key = uid + '_' + field;
        if (!input.id) input.id = 'ofiRevInput_' + key;
        input.addEventListener('input', () => handleRevisionSearchInput(input, key, field));
        input.addEventListener('focus', () => {
            if (!input.readOnly && input.value.trim().length >= 1) handleRevisionSearchInput(input, key, field);
        });
    }

    /** Assign a unique row ID and bind search autocomplete on both documentNo and documentTitle inputs. */
    function bindRevisionRowSearch(tr) {
        if (!tr.dataset.uid) tr.dataset.uid = String(++revisionRowUidCounter);
        const uid = tr.dataset.uid;
        bindRevisionSearchInput(tr.querySelector('input[name="documentNo[]"]'), uid, 'no');
        bindRevisionSearchInput(tr.querySelector('input[name="documentTitle[]"]'), uid, 'title');
        if (tr.dataset.linked === 'true') lockRevisionRowFields(tr);
    }

    window.ofiAddRevisionRow = function () {
        const tbody = document.getElementById('revisionTableBody');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.innerHTML = revisionRowCellsHTML();
        tbody.appendChild(tr);
        bindRevisionRowSearch(tr);
    };

    window.ofiRemoveRevisionRow = function (btn) {
        const tbody = document.getElementById('revisionTableBody');
        const tr = btn.closest('tr');
        if (!tbody || !tr) return;
        removeRevisionRowDropdowns(tr);
        if (tbody.querySelectorAll('tr').length <= 1) {
            tr.innerHTML = revisionRowCellsHTML();
            delete tr.dataset.linked;
            delete tr.dataset.linkedDocNo;
            delete tr.dataset.uid;
            bindRevisionRowSearch(tr);
            return;
        }
        tr.remove();
    };

    /** Bind autocomplete search on the initial row of the DCN revision table. */
    function initRevisionTable() {
        const tbody = document.getElementById('revisionTableBody');
        if (!tbody) return;
        const first = tbody.querySelector('tr');
        if (first) bindRevisionRowSearch(first);
    }

    /** Populate and lock single-document DCN fields when a masterlist document is picked. */
    function populateDcnDocumentFields(doc) {
        if (!doc) return;
        const noInput = document.getElementById('dcnDocumentNo');
        const titleInput = document.getElementById('dcnDocumentTitle');
        const linked = document.getElementById('dcnDocumentLinked');
        const mlId = document.getElementById('dcnMasterlistId');
        if (noInput) noInput.value = doc.doc_no || '';
        if (titleInput) {
            titleInput.value = doc.doc_title || '';
            titleInput.readOnly = true;
            titleInput.classList.add('reg-revrow-locked');
        }
        if (linked) linked.value = '1';
        if (mlId) mlId.value = doc.masterlist_id || '';
    }

    /** Bind autocomplete search on the standalone `#dcnDocumentNo` input if present. */
    function initDcnDocumentFields() {
        const noInput = document.getElementById('dcnDocumentNo');
        if (!noInput) return;
        bindRevisionSearchInput(noInput, 'dcnSingle', 'no');
    }

    document.addEventListener('DOMContentLoaded', () => {
        initSourceWidgets();
        initRevisionTable();
        initDcnDocumentFields();
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form && (form.id === 'ofiDrfForm' || form.id === 'ofiDcnForm')) {
            sanitizeFormFields(form);
        }
    }, true);
})();
