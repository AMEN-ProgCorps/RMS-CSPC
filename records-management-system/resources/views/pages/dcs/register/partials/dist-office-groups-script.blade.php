{{--
  DCS PARTIAL: Register partial (dist-office-groups-script.blade.php)
  FILE: resources/views/pages/dcs/register/partials/dist-office-groups-script.blade.php
  DEBUG: RegisterPersistHelper / RegisterQueryHelper; register.css
--}}
{{--
DCS file: Saves and applies a named group of distribution offices on the register form.
--}}
<script>
(function () {
    const GROUP_INDEX_URL = @json(route('dcs.register.distributionOfficeGroups.index'));
    const GROUP_STORE_URL = @json(route('dcs.register.distributionOfficeGroups.store'));
    const GROUP_DESTROY_URL = @json(url('/dcs/register/distribution-office-groups'));
    const CSRF = () => document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;

    window.__distOfficeGroups = Array.isArray(window.__distOfficeGroups)
        ? window.__distOfficeGroups
        : ((window.__registerCatalog || {}).distributionOfficeGroups || []);

    /**
     * Dists total id.
     */
    function distTotalId() {
        return document.getElementById('totalDistCopies') ? 'totalDistCopies' : 'distTotal';
    }

    /**
     * Retrieves and returns dist rows.
     */
    function getDistRows() {
        return [...document.querySelectorAll('#distBody tr.reg-office-added')];
    }

    /**
     * Retrieves and returns selected dist rows.
     */
    function getSelectedDistRows() {
        return getDistRows().filter((tr) => tr.querySelector('.dist-office-check')?.checked);
    }

    /**
     * Renders and synchronizes dist select all state in the DOM.
     */
    function syncDistSelectAllState() {
        const rows = getDistRows();
        const selected = getSelectedDistRows();
        const btn = document.getElementById('distSelectAllBtn');
        if (btn) {
            btn.classList.toggle('is-active', rows.length > 0 && selected.length === rows.length);
            btn.innerHTML = (rows.length > 0 && selected.length === rows.length)
                ? '<i class="fa-solid fa-xmark"></i> Clear'
                : '<i class="fa-solid fa-check-double"></i> Select all';
        }
        rows.forEach((tr) => tr.classList.toggle('is-selected', !!tr.querySelector('.dist-office-check')?.checked));
        const header = document.getElementById('distSelectAllHeader');
        if (header) {
            header.checked = rows.length > 0 && selected.length === rows.length;
            header.indeterminate = selected.length > 0 && selected.length < rows.length;
        }
    }

    /**
     * Toggles or switches select all dist offices.
     */
    window.toggleSelectAllDistOffices = function () {
        const rows = getDistRows();
        const allSelected = rows.length > 0 && getSelectedDistRows().length === rows.length;
        rows.forEach((tr) => {
            const cb = tr.querySelector('.dist-office-check');
            if (cb) cb.checked = !allSelected;
        });
        syncDistSelectAllState();
    };

    /**
     * Handles dist office check change event or response.
     */
    window.onDistOfficeCheckChange = function () {
        syncDistSelectAllState();
    };

    /**
     * Moves selected dist offices.
     *
     * @param {*} direction
     */
    window.moveSelectedDistOffices = function (direction) {
        const selected = getSelectedDistRows();
        if (!selected.length) {
            alert('Select one or more offices first, then use Up / Down to reorder them.');
            return;
        }
        if (direction < 0) {
            selected.forEach((tr) => {
                const prev = tr.previousElementSibling;
                if (prev && prev.classList.contains('reg-office-added') && !prev.querySelector('.dist-office-check')?.checked) {
                    tr.parentNode.insertBefore(tr, prev);
                }
            });
        } else {
            [...selected].reverse().forEach((tr) => {
                const next = tr.nextElementSibling;
                if (next && next.classList.contains('reg-office-added') && !next.querySelector('.dist-office-check')?.checked) {
                    tr.parentNode.insertBefore(next, tr);
                }
            });
        }
        syncDistSelectAllState();
    };

    /** HTML for one distribution office row (checkbox + drag + copies). */
    window.buildDistOfficeRowHTML = function (officeId, officeName, copies, totalId) {
        const tid = totalId || distTotalId();
        return `
        <td class="reg-dist-check-cell">
            <input type="checkbox" class="dist-office-check" onchange="onDistOfficeCheckChange()" title="Select to reorder">
        </td>
        <td>
            <input type="hidden" name="distOffice[]" value="${officeId}">
            <div class="reg-office-name">
                <span class="reg-dist-drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>
                <div class="reg-office-icon"><i class="fa-solid fa-building"></i></div>
                <span class="reg-office-text">${escapeHtml(officeName)}</span>
            </div>
        </td>
        <td style="text-align: center;">
            <input type="number" name="distCopies[]" value="${copies}" min="1" oninput="updateTotal('${tid}', 'distBody')">
        </td>
        ${document.querySelector('#distBody')?.closest('table')?.querySelector('.reg-dist-receipt-head')
            ? '<td class="reg-dist-receipt-cell"><div class="reg-dist-receipt-status is-pending">Pending</div></td>'
            : ''}
        <td>
            <button type="button" class="btn-remove" onclick="removeOffice(this, '${tid}', 'distBody')">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </td>`;
    };

    /**
     * Ensures dist table header.
     */
    function ensureDistTableHeader() {
        const table = document.querySelector('#distBody')?.closest('table');
        if (!table) return;
        const headRow = table.querySelector('thead tr');
        if (!headRow || headRow.querySelector('.reg-dist-check-head')) return;
        const th = document.createElement('th');
        th.className = 'reg-dist-check-head';
        th.style.width = '36px';
        th.innerHTML = '<input type="checkbox" id="distSelectAllHeader" title="Select all" onchange="toggleSelectAllDistOffices()">';
        headRow.insertBefore(th, headRow.firstElementChild);
        const footRow = table.querySelector('tfoot tr');
        if (footRow && !footRow.querySelector('.reg-dist-check-foot')) {
            const td = document.createElement('td');
            td.className = 'reg-dist-check-foot';
            footRow.insertBefore(td, footRow.firstElementChild);
        }
        // Existing edit rows may lack checkbox cells — upgrade them.
        getDistRows().forEach((tr) => {
            if (tr.querySelector('.dist-office-check')) return;
            const first = tr.firstElementChild;
            if (!first) return;
            const checkTd = document.createElement('td');
            checkTd.className = 'reg-dist-check-cell';
            checkTd.innerHTML = '<input type="checkbox" class="dist-office-check" onchange="onDistOfficeCheckChange()" title="Select to reorder">';
            tr.insertBefore(checkTd, first);
            const nameWrap = tr.querySelector('.reg-office-name');
            if (nameWrap && !nameWrap.querySelector('.reg-dist-drag-handle')) {
                nameWrap.insertAdjacentHTML('afterbegin', '<span class="reg-dist-drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>');
            }
        });
        const empty = document.querySelector('#distBody tr.reg-empty-row td');
        if (empty) empty.colSpan = table.querySelector('.reg-dist-receipt-head') ? 5 : 4;
    }

    // Patch empty-row colspan for distBody.
    const _emptyOfficeRowHTML = window.emptyOfficeRowHTML;
    if (typeof _emptyOfficeRowHTML === 'function') {
        /**
         * Empties office row html.
         *
         * @param {*} bodyId
         */
        window.emptyOfficeRowHTML = function (bodyId) {
            if (bodyId === 'distBody') {
                const cols = document.querySelector('#distBody')?.closest('table')?.querySelector('.reg-dist-receipt-head') ? 5 : 4;
                return '<tr class="reg-empty-row"><td colspan="' + cols + '"><div class="reg-empty-state">' +
                    '<i class="fa-solid fa-building-circle-xmark"></i><span>No offices added yet</span></div></td></tr>';
            }
            return _emptyOfficeRowHTML(bodyId);
        };
    }

    /**
     * Renders and synchronizes dist office group chips in the DOM.
     */
    function renderDistOfficeGroupChips() {
        const wrap = document.getElementById('distOfficeGroupChips');
        if (!wrap) return;
        const groups = window.__distOfficeGroups || [];
        if (!groups.length) {
            wrap.innerHTML = '<span class="reg-dist-groups-empty">No saved groups yet</span>';
            return;
        }
        wrap.innerHTML = groups.map((g) => (
            '<span class="reg-dist-group-chip" data-group-id="' + Number(g.id) + '">' +
                '<button type="button" class="reg-dist-group-apply" title="Apply this group">' +
                    escapeHtml(g.name) +
                    ' <small>(' + (g.offices || []).length + ')</small>' +
                '</button>' +
                '<button type="button" class="reg-dist-group-delete" title="Delete group" aria-label="Delete group">' +
                    '<i class="fa-solid fa-xmark"></i>' +
                '</button>' +
            '</span>'
        )).join('');

        wrap.querySelectorAll('.reg-dist-group-chip').forEach((chip) => {
            const id = Number(chip.getAttribute('data-group-id'));
            chip.querySelector('.reg-dist-group-apply')?.addEventListener('click', () => applyDistOfficeGroup(id));
            chip.querySelector('.reg-dist-group-delete')?.addEventListener('click', () => deleteDistOfficeGroup(id));
        });
    }

    /**
     * Retrieves and returns group.
     *
     * @param {*} id
     */
    function findGroup(id) {
        return (window.__distOfficeGroups || []).find((g) => Number(g.id) === Number(id)) || null;
    }

    let pendingDeleteGroupId = null;

    /**
     * Applies dist office group.
     *
     * @param {*} groupId
     */
    function showDistConfirmModal(opts) {
        var existing = document.getElementById('dcsDistConfirmModal');
        if (existing) existing.remove();

        var isAlert = !!opts.alertOnly;
        var overlay = document.createElement('div');
        overlay.id = 'dcsDistConfirmModal';
        overlay.style.cssText = 'position:fixed;inset:0;z-index:100050;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        var cardBg = isDark ? '#0f172a' : '#ffffff';
        var cardBorder = isDark ? '#1e293b' : '#e2e8f0';
        var titleColor = isDark ? '#f8fafc' : '#0f172a';
        var bodyColor = isDark ? '#cbd5e1' : '#475569';
        var cancelBg = isDark ? '#1e293b' : '#ffffff';
        var cancelBorder = isDark ? '#334155' : '#cbd5e1';
        var cancelColor = isDark ? '#e2e8f0' : '#334155';

        var card = document.createElement('div');
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-modal', 'true');
        card.style.cssText = 'width:100%;max-width:420px;background:' + cardBg + ';border:1px solid ' + cardBorder + ';border-radius:14px;padding:22px 24px;box-shadow:0 24px 50px -12px rgba(15,23,42,0.32);font-family:Inter,system-ui,sans-serif;';

        var iconWrap = document.createElement('div');
        iconWrap.style.cssText = 'width:40px;height:40px;border-radius:10px;background:' + (isAlert ? '#fef2f2' : '#eff6ff') + ';color:' + (isAlert ? '#dc2626' : '#0d2a7a') + ';display:flex;align-items:center;justify-content:center;font-size:17px;margin-bottom:14px;border:1px solid ' + (isAlert ? '#fecaca' : '#dbe6f7') + ';';
        iconWrap.innerHTML = '<i class="fa-solid ' + (isAlert ? 'fa-circle-exclamation' : 'fa-layer-group') + '"></i>';

        var heading = document.createElement('h3');
        heading.textContent = opts.title || 'Confirm action';
        heading.style.cssText = 'margin:0 0 6px;font-size:1rem;font-weight:800;color:' + titleColor + ';letter-spacing:-0.01em;';

        var msg = document.createElement('p');
        msg.textContent = opts.message || '';
        msg.style.cssText = 'margin:0 0 20px;font-size:0.86rem;line-height:1.5;color:' + bodyColor + ';';

        var actions = document.createElement('div');
        actions.style.cssText = 'display:flex;align-items:center;justify-content:flex-end;gap:8px;';

        function close() {
            document.removeEventListener('keydown', onKey);
            overlay.remove();
        }
        function onKey(e) {
            if (e.key === 'Escape') close();
        }
        document.addEventListener('keydown', onKey);
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) close();
        });

        if (!isAlert) {
            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.textContent = opts.cancelLabel || 'Cancel';
            cancelBtn.style.cssText = 'height:36px;padding:0 14px;border-radius:8px;border:1px solid ' + cancelBorder + ';background:' + cancelBg + ';color:' + cancelColor + ';font-size:0.82rem;font-weight:600;cursor:pointer;';
            cancelBtn.addEventListener('click', close);
            actions.appendChild(cancelBtn);
        }

        var okBtn = document.createElement('button');
        okBtn.type = 'button';
        okBtn.textContent = opts.confirmLabel || (isAlert ? 'OK' : 'Replace offices');
        okBtn.style.cssText = 'height:36px;padding:0 16px;border-radius:8px;border:1px solid #0d2a7a;background:#0d2a7a;color:#ffffff;font-size:0.82rem;font-weight:700;cursor:pointer;';
        okBtn.addEventListener('click', function () {
            close();
            if (typeof opts.onConfirm === 'function') opts.onConfirm();
        });
        actions.appendChild(okBtn);

        card.appendChild(iconWrap);
        card.appendChild(heading);
        card.appendChild(msg);
        card.appendChild(actions);
        overlay.appendChild(card);
        document.body.appendChild(overlay);
        okBtn.focus();
    }

    function applyDistOfficeGroupConfirmed(group) {
        const tbody = document.getElementById('distBody');
        if (!tbody) return;
        // Clear current (preserve retrieval-linked cleanup when possible).
        getDistRows().forEach((tr) => {
            if (typeof maybeRestoreDistOfficeToRetrieval === 'function') {
                maybeRestoreDistOfficeToRetrieval(tr);
            }
            tr.remove();
        });
        tbody.innerHTML = '';

        const totalId = distTotalId();
        group.offices.forEach((o) => {
            if (typeof seedOfficeRow === 'function') {
                seedOfficeRow('distBody', totalId, o.office_id, o.office_name, o.copies || 1);
            } else if (typeof addOffice === 'function') {
                addOffice(o.office_id, o.office_name, 'distBody', totalId, 'distResults');
                const row = [...tbody.querySelectorAll('input[name="distOffice[]"]')]
                    .find((inp) => String(inp.value) === String(o.office_id))
                    ?.closest('tr');
                const copiesInp = row?.querySelector('input[name="distCopies[]"]');
                if (copiesInp) copiesInp.value = String(o.copies || 1);
            }
        });

        if (!getDistRows().length && typeof emptyOfficeRowHTML === 'function') {
            tbody.innerHTML = emptyOfficeRowHTML('distBody');
        }
        if (typeof updateTotal === 'function') updateTotal(totalId, 'distBody');
        if (typeof syncDistClusterChipState === 'function') syncDistClusterChipState();
        if (typeof refreshOfficeSeeMore === 'function') refreshOfficeSeeMore('distBody');
        ensureDistTableHeader();
        syncDistSelectAllState();
    }

    window.applyDistOfficeGroup = function (groupId) {
        if (typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
            showDistConfirmModal({
                alertOnly: true,
                title: 'Distribution offices locked',
                message: 'Distribution offices from the submitted DRF cannot be replaced.'
            });
            return;
        }
        const group = findGroup(groupId);
        if (!group || !Array.isArray(group.offices) || !group.offices.length) {
            showDistConfirmModal({
                alertOnly: true,
                title: 'Empty office group',
                message: 'That group has no active offices.'
            });
            return;
        }
        const existing = getDistRows().length;
        if (existing > 0) {
            showDistConfirmModal({
                title: 'Replace distribution offices?',
                message: 'Replace the ' + existing + ' current distribution ' + (existing === 1 ? 'office' : 'offices') + ' with "' + group.name + '" (' + group.offices.length + ' ' + (group.offices.length === 1 ? 'office' : 'offices') + ')?',
                confirmLabel: 'Replace offices',
                onConfirm: function () {
                    applyDistOfficeGroupConfirmed(group);
                }
            });
            return;
        }

        applyDistOfficeGroupConfirmed(group);
    };

    /**
     * Displays the save dist office group modal.
     */
    window.openSaveDistOfficeGroupModal = function () {
        if (!getDistRows().length) {
            showDistConfirmModal({
                alertOnly: true,
                title: 'No distribution offices yet',
                message: 'Add offices to the distribution list before saving a group.'
            });
            return;
        }
        const modal = document.getElementById('distOfficeGroupModal');
        const input = document.getElementById('distOfficeGroupName');
        const err = document.getElementById('distOfficeGroupModalError');
        if (err) { err.style.display = 'none'; err.textContent = ''; }
        if (input) input.value = '';
        if (modal) {
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            setTimeout(() => input?.focus(), 0);
        }
    };

    /**
     * Closes and hides the save dist office group modal.
     */
    window.closeSaveDistOfficeGroupModal = function () {
        const modal = document.getElementById('distOfficeGroupModal');
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }
    };

    /**
     * Submits and sends save dist office group request.
     *
     * @param {*} overwrite
     */
    window.submitSaveDistOfficeGroup = async function (overwrite) {
        const name = (document.getElementById('distOfficeGroupName')?.value || '').trim();
        const err = document.getElementById('distOfficeGroupModalError');
        const showErr = (msg) => {
            if (!err) { alert(msg); return; }
            err.style.display = 'block';
            err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(msg);
        };
        if (!name) {
            showErr('Enter a group name.');
            return;
        }
        const offices = getDistRows().map((tr) => {
            const id = tr.querySelector('input[name="distOffice[]"]')?.value;
            const copies = tr.querySelector('input[name="distCopies[]"]')?.value || 1;
            return { office_id: Number(id), copies: Number(copies) || 1 };
        }).filter((o) => o.office_id > 0);

        if (!offices.length) {
            showErr('Add at least one office.');
            return;
        }

        const btn = document.getElementById('distOfficeGroupSaveBtn');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(GROUP_STORE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF(),
                },
                body: JSON.stringify({ name, offices, overwrite: !!overwrite }),
            });
            const data = await res.json().catch(() => ({}));
            if (data.exists && !overwrite) {
                showDistConfirmModal({
                    title: 'Overwrite existing group?',
                    message: data.message || 'A distribution office group with that name already exists. Overwrite it?',
                    confirmLabel: 'Overwrite',
                    onConfirm: function () {
                        submitSaveDistOfficeGroup(true);
                    }
                });
                return;
            }
            if (!data.ok) {
                showErr(data.message || 'Could not save group.');
                return;
            }
            window.__distOfficeGroups = data.groups || [];
            renderDistOfficeGroupChips();
            closeSaveDistOfficeGroupModal();
        } catch (e) {
            showErr('Could not save group. Try again.');
            console.error(e);
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    /**
     * Removes specified dist office group.
     *
     * @param {*} groupId
     */
    window.deleteDistOfficeGroup = function (groupId) {
        const group = findGroup(groupId);
        if (!group) return;
        pendingDeleteGroupId = Number(groupId);
        const nameEl = document.getElementById('distOfficeGroupDeleteName');
        const err = document.getElementById('distOfficeGroupDeleteError');
        if (nameEl) nameEl.textContent = '"' + group.name + '"';
        if (err) { err.style.display = 'none'; err.textContent = ''; }
        const modal = document.getElementById('distOfficeGroupDeleteModal');
        if (modal) {
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            setTimeout(() => document.getElementById('distOfficeGroupDeleteConfirmBtn')?.focus(), 0);
        }
    };

    /**
     * Closes and hides the delete dist office group modal.
     */
    window.closeDeleteDistOfficeGroupModal = function () {
        pendingDeleteGroupId = null;
        const modal = document.getElementById('distOfficeGroupDeleteModal');
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }
    };

    /**
     * Confirms delete dist office group.
     */
    window.confirmDeleteDistOfficeGroup = async function () {
        const groupId = pendingDeleteGroupId;
        if (!groupId) return;
        const err = document.getElementById('distOfficeGroupDeleteError');
        const showErr = (msg) => {
            if (!err) { alert(msg); return; }
            err.style.display = 'block';
            err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(msg);
        };
        const btn = document.getElementById('distOfficeGroupDeleteConfirmBtn');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(GROUP_DESTROY_URL + '/' + encodeURIComponent(groupId), {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF(),
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!data.ok) {
                showErr(data.message || 'Could not delete group.');
                return;
            }
            window.__distOfficeGroups = data.groups || [];
            renderDistOfficeGroupChips();
            closeDeleteDistOfficeGroupModal();
        } catch (e) {
            showErr('Could not delete group.');
            console.error(e);
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    /** Multi-select aware drag reorder for #distBody. */
    window.bindDistBodyDrag = function () {
        const tbody = document.getElementById('distBody');
        if (!tbody || tbody.dataset.dragBound) return;
        tbody.dataset.dragBound = 'true';
        let dragRows = [];

        tbody.addEventListener('mousedown', (e) => {
            const tr = e.target.closest('tr.reg-office-added');
            if (!tr) return;
            // Don't start drag from interactive controls.
            tr.draggable = !e.target.closest('input, button, a, select, textarea');
        });

        tbody.addEventListener('dragstart', (e) => {
            const tr = e.target.closest('tr.reg-office-added');
            if (!tr) return;
            const selected = getSelectedDistRows();
            dragRows = (selected.length && selected.includes(tr)) ? selected : [tr];
            dragRows.forEach((r) => r.classList.add('is-dragging'));
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', 'dist-reorder'); } catch (_) {}
        });

        tbody.addEventListener('dragend', () => {
            dragRows.forEach((r) => r.classList.remove('is-dragging'));
            dragRows = [];
            syncDistSelectAllState();
        });

        tbody.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (!dragRows.length) return;
            const tr = e.target.closest('tr.reg-office-added');
            if (!tr || dragRows.includes(tr)) return;
            const rect = tr.getBoundingClientRect();
            const after = (e.clientY - rect.top) > (rect.height / 2);
            const ref = after ? tr.nextSibling : tr;
            // Keep relative order of the dragged block.
            dragRows.forEach((r) => {
                if (r.parentNode) r.parentNode.insertBefore(r, ref);
            });
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        window.__distOfficeGroups = (window.__registerCatalog || {}).distributionOfficeGroups || window.__distOfficeGroups || [];
        ensureDistTableHeader();
        renderDistOfficeGroupChips();
        syncDistSelectAllState();
        // Re-bind drag with multi-select support (clear prior flag if old binder ran first).
        const tbody = document.getElementById('distBody');
        if (tbody) {
            delete tbody.dataset.dragBound;
            bindDistBodyDrag();
        }
        const nameInput = document.getElementById('distOfficeGroupName');
        nameInput?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                submitSaveDistOfficeGroup(false);
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            const deleteModal = document.getElementById('distOfficeGroupDeleteModal');
            if (deleteModal?.classList.contains('is-open')) {
                closeDeleteDistOfficeGroupModal();
                return;
            }
            const saveModal = document.getElementById('distOfficeGroupModal');
            if (saveModal?.classList.contains('is-open')) {
                closeSaveDistOfficeGroupModal();
            }
        });
    });

    // After offices are added dynamically, keep header/checkbox in sync.
    const _addOffice = window.addOffice;
    // Patch later via MutationObserver — addOffice may be defined after this script.
    const observer = new MutationObserver(() => {
        ensureDistTableHeader();
        syncDistSelectAllState();
    });
    document.addEventListener('DOMContentLoaded', () => {
        const tbody = document.getElementById('distBody');
        if (tbody) observer.observe(tbody, { childList: true, subtree: false });
    });
})();
</script>
