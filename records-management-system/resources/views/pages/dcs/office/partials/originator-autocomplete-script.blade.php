{{--
  DCS PARTIAL: Office Intake Originator Autocomplete (Admin dcs_originators catalog)
  FILE: resources/views/pages/dcs/office/partials/originator-autocomplete-script.blade.php
--}}
@php
    $ofiOriginatorCatalog = \App\Helpers\OfficeIntakeHelper::originatorCatalogForCurrentOffice();
@endphp
<script>
(function () {
    const catalog = @json($ofiOriginatorCatalog);
    if (!Array.isArray(catalog) || !catalog.length) return;
    const dismissUrl = @json(route('dcs.office.suggestions.dismiss', absolute: false));

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || document.querySelector('input[name="_token"]')?.value
            || '';
    }

    function persistDismissOriginator(name) {
        if (!dismissUrl || !name) return;
        fetch(dismissUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ kind: 'originator', value: name }),
            credentials: 'same-origin',
        }).catch(function () {});
    }

    function removeFromCatalog(name) {
        const target = String(name || '').trim().toLowerCase();
        for (let i = catalog.length - 1; i >= 0; i--) {
            if (String(catalog[i] || '').trim().toLowerCase() === target) {
                catalog.splice(i, 1);
            }
        }
        persistDismissOriginator(name);
    }

    function attachOriginatorAutocomplete(input) {
        if (!input || input.dataset.ofiOriginAcBound === '1') return;
        input.dataset.ofiOriginAcBound = '1';
        input.setAttribute('autocomplete', 'off');

        let wrap = input.parentElement;
        if (!wrap || !wrap.classList.contains('ofi-origin-ac-wrap')) {
            const wasFocused = document.activeElement === input;
            wrap = document.createElement('div');
            wrap.className = 'ofi-origin-ac-wrap';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);
            if (wasFocused) input.focus();
        }

        const list = document.createElement('div');
        list.className = 'ofi-origin-ac-menu';
        list.hidden = true;
        list.setAttribute('role', 'listbox');
        wrap.appendChild(list);

        let items = [];
        let activeIdx = -1;

        function closeMenu() {
            items = [];
            activeIdx = -1;
            list.hidden = true;
            list.innerHTML = '';
        }

        function activeTokenInfo() {
            const raw = input.value || '';
            const rawTrim = raw.trim();
            const rawLower = rawTrim.toLowerCase();

            // If the field currently ends with an already-complete catalog name (including ones
            // containing a comma like "Marisol B. Latagan, MPH"), wait until the user types a
            // trailing comma + next name instead of treating ", MPH" as a new search token.
            if (rawTrim !== '' && !raw.endsWith(',')) {
                for (let i = 0; i < catalog.length; i++) {
                    const low = catalog[i].toLowerCase();
                    if (rawLower === low || rawLower.endsWith(', ' + low) || rawLower.endsWith(',' + low)) {
                        return { prefix: rawTrim + ',', token: '', existing: [], rawLower: rawLower };
                    }
                }
            }

            const lastComma = raw.lastIndexOf(',');
            const prefix = lastComma === -1 ? '' : raw.slice(0, lastComma + 1);
            const token = (lastComma === -1 ? raw : raw.slice(lastComma + 1)).trim();
            const existing = lastComma === -1
                ? []
                : raw.slice(0, lastComma).split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean);
            return { prefix: prefix, token: token, existing: existing, rawLower: rawLower };
        }

        let suppressNextInput = false;

        function pickName(name) {
            const info = activeTokenInfo();
            const prefixClean = info.prefix.trimEnd();
            input.value = prefixClean ? (prefixClean + ' ' + name) : name;
            closeMenu();
            suppressNextInput = true;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            suppressNextInput = false;
            input.focus();
        }

        function highlightActive() {
            const buttons = list.querySelectorAll('.ofi-origin-ac-item');
            buttons.forEach(function (btn, idx) {
                btn.classList.toggle('is-active', idx === activeIdx);
            });
        }

        function render(names) {
            list.innerHTML = '';
            items = names;
            activeIdx = -1;
            if (!names.length) {
                list.hidden = true;
                return;
            }
            const head = document.createElement('div');
            head.className = 'ofi-origin-ac-head';
            head.textContent = 'Suggested originators';
            list.appendChild(head);

            names.forEach(function (name, idx) {
                const row = document.createElement('div');
                row.className = 'ofi-origin-ac-row';

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ofi-origin-ac-item';
                btn.setAttribute('role', 'option');
                btn.innerHTML = '<i class="fa-regular fa-user" aria-hidden="true"></i><span></span>';
                btn.querySelector('span').textContent = name;
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    pickName(name);
                });
                btn.addEventListener('mouseenter', function () {
                    activeIdx = idx;
                    highlightActive();
                });

                const rem = document.createElement('button');
                rem.type = 'button';
                rem.className = 'ofi-origin-ac-remove';
                rem.title = 'Remove suggestion';
                rem.setAttribute('aria-label', 'Remove suggestion ' + name);
                rem.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
                rem.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    removeFromCatalog(name);
                    updateSuggestions();
                    input.focus();
                });

                row.appendChild(btn);
                row.appendChild(rem);
                list.appendChild(row);
            });
            list.hidden = false;
        }

        function usedInSameCourse() {
            const used = new Set();
            const cid = String(input.dataset.ofiCourseId || '').trim();
            if (cid) {
                document.querySelectorAll('input[data-ofi-course-id="' + cid.replace(/"/g, '\\"') + '"]').forEach(function (other) {
                    if (other === input) return;
                    const val = String(other.value || '').trim().toLowerCase();
                    if (!val) return;
                    used.add(val);
                    for (let i = 0; i < catalog.length; i++) {
                        const low = catalog[i].toLowerCase();
                        if (val === low || val.includes(low)) {
                            used.add(low);
                        }
                    }
                });
            }
            const existingRaw = input.dataset.ofiExistingOriginators || '';
            if (existingRaw) {
                try {
                    const parsed = JSON.parse(existingRaw);
                    if (Array.isArray(parsed)) {
                        parsed.forEach(function (nm) {
                            const low = String(nm || '').trim().toLowerCase();
                            if (low) used.add(low);
                        });
                    }
                } catch (_) {}
            }
            return used;
        }

        function updateSuggestions() {
            if (suppressNextInput) return;
            const info = activeTokenInfo();
            const q = info.token.toLowerCase();
            if (q.length < 1) {
                closeMenu();
                return;
            }
            const sameCourseUsed = usedInSameCourse();
            const starts = [];
            const contains = [];
            for (let i = 0; i < catalog.length; i++) {
                const name = catalog[i];
                const low = name.toLowerCase();
                if (low === q || low === info.rawLower || info.existing.includes(low) || info.rawLower.includes(low) || sameCourseUsed.has(low)) continue;
                if (low.startsWith(q)) {
                    starts.push(name);
                } else if (low.includes(q)) {
                    contains.push(name);
                }
            }
            render(starts.concat(contains).slice(0, 12));
        }

        input.addEventListener('input', updateSuggestions);
        input.addEventListener('focus', updateSuggestions);

        input.addEventListener('keydown', function (e) {
            if (list.hidden || !items.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeIdx = (activeIdx + 1) % items.length;
                highlightActive();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIdx = activeIdx <= 0 ? (items.length - 1) : (activeIdx - 1);
                highlightActive();
            } else if (e.key === 'Enter' && activeIdx >= 0 && items[activeIdx]) {
                e.preventDefault();
                pickName(items[activeIdx]);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeMenu();
            }
        });

        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) {
                closeMenu();
            }
        });
    }

    const ORIGINATOR_SELECTOR = 'input[name="originatorName"], input[name$="[originatorName]"]';

    function initAll() {
        document.querySelectorAll(ORIGINATOR_SELECTOR).forEach(attachOriginatorAutocomplete);
    }

    window.ofiAttachOriginatorAutocomplete = attachOriginatorAutocomplete;

    document.addEventListener('focusin', function (e) {
        const target = e.target;
        if (target && target.matches && target.matches(ORIGINATOR_SELECTOR)) {
            attachOriginatorAutocomplete(target);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
    document.addEventListener('livewire:navigated', initAll);
})();
</script>
