<script>
(function () {
    const data = window.__ofiPreparedBySuggestions || {};
    const entries = Array.isArray(data.entries) ? data.entries : [];
    const allDesignations = Array.isArray(data.designations) ? data.designations : [];
    if (!entries.length && !allDesignations.length) return;
    const dismissUrl = @json(route('dcs.office.suggestions.dismiss', absolute: false));

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || document.querySelector('input[name="_token"]')?.value
            || '';
    }

    function persistDismiss(kind, value) {
        if (!dismissUrl || !value) return;
        fetch(dismissUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ kind: kind, value: value }),
            credentials: 'same-origin',
        }).catch(() => {});
    }

    const nameInput = document.getElementById('preparedByName');
    const desigInput = document.getElementById('preparedByDesignation');
    const nameBox = document.getElementById('preparedByNameSuggest');
    const desigBox = document.getElementById('preparedByDesignationSuggest');
    if (!nameInput || !desigInput || !nameBox || !desigBox) return;

    nameBox.className = 'ofi-prep-dd';
    desigBox.className = 'ofi-prep-dd';
    if (nameBox.parentElement) nameBox.parentElement.classList.add('ofi-prep-dd-host');
    if (desigBox.parentElement) desigBox.parentElement.classList.add('ofi-prep-dd-host');

    const MAX_ITEMS = 6;
    const norm = (s) => String(s || '').trim().toLowerCase();
    const escHtml = (s) => String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    const escRe = (s) => String(s || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    function highlight(text, q) {
        const raw = String(text || '');
        const query = String(q || '').trim();
        if (!query) return escHtml(raw);
        const re = new RegExp('(' + escRe(query) + ')', 'ig');
        return raw.split(re).map((part, idx) => (
            idx % 2 === 1
                ? '<mark class="ofi-dist-dd-mark">' + escHtml(part) + '</mark>'
                : escHtml(part)
        )).join('');
    }

    function fireUpdate(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function hideBox(box) {
        box.hidden = true;
        box.innerHTML = '';
        box.dataset.activeIndex = '-1';
    }

    function setActive(box, idx) {
        const items = box.querySelectorAll('.ofi-prep-dd-item');
        if (!items.length) return;
        const next = ((idx % items.length) + items.length) % items.length;
        box.dataset.activeIndex = String(next);
        items.forEach((el, i) => el.classList.toggle('is-active', i === next));
        if (items[next] && typeof items[next].scrollIntoView === 'function') {
            items[next].scrollIntoView({ block: 'nearest' });
        }
    }

    function handleKeyNav(e, box) {
        if (box.hidden) return;
        const items = box.querySelectorAll('.ofi-prep-dd-item');
        if (!items.length) return;
        const cur = parseInt(box.dataset.activeIndex || '-1', 10);
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive(box, cur + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive(box, cur <= 0 ? items.length - 1 : cur - 1);
        } else if (e.key === 'Enter' && cur >= 0 && items[cur]) {
            e.preventDefault();
            items[cur].dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        } else if (e.key === 'Escape') {
            hideBox(box);
        }
    }

    function renderNameSuggestions() {
        const rawQ = String(nameInput.value || '').trim();
        const q = norm(rawQ);
        const curDesig = norm(desigInput.value);

        const matches = entries.filter((item) => {
            const n = norm(item.name);
            const d = norm(item.designation);
            if (!n) return false;
            if (q === '') return true;
            return n.includes(q) || d.includes(q);
        });

        matches.sort((a, b) => {
            if (!q) return 0;
            const aStarts = norm(a.name).startsWith(q) ? 0 : 1;
            const bStarts = norm(b.name).startsWith(q) ? 0 : 1;
            return aStarts - bStarts;
        });

        const visible = matches.filter((item) => {
            if (!q) return true;
            return !(norm(item.name) === q && (!item.designation || norm(item.designation) === curDesig));
        }).slice(0, MAX_ITEMS);

        if (!visible.length) {
            hideBox(nameBox);
            return;
        }

        nameBox.innerHTML = '';
        nameBox.dataset.activeIndex = '-1';

        const head = document.createElement('div');
        head.className = 'ofi-prep-dd-head';
        head.innerHTML = '<span>Previous Prepared by</span><span class="ofi-prep-dd-hint">Click to fill</span>';
        nameBox.appendChild(head);

        const list = document.createElement('div');
        list.className = 'ofi-prep-dd-list';
        list.setAttribute('role', 'listbox');

        visible.forEach((item) => {
            const row = document.createElement('div');
            row.className = 'ofi-prep-dd-row';

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-prep-dd-item';
            btn.setAttribute('role', 'option');
            btn.innerHTML =
                '<span class="ofi-prep-dd-name">' + highlight(item.name, rawQ) + '</span>' +
                (item.designation
                    ? '<span class="ofi-prep-dd-desig">' + highlight(item.designation, rawQ) + '</span>'
                    : '');
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                nameInput.value = item.name;
                fireUpdate(nameInput);
                if (item.designation) {
                    desigInput.value = item.designation;
                    fireUpdate(desigInput);
                }
                hideBox(nameBox);
                hideBox(desigBox);
            });

            const rem = document.createElement('button');
            rem.type = 'button';
            rem.className = 'ofi-prep-dd-remove';
            rem.title = 'Remove suggestion';
            rem.setAttribute('aria-label', 'Remove suggested signatory ' + item.name);
            rem.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
            rem.addEventListener('mousedown', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const targetKey = norm(item.name) + '|' + norm(item.designation);
                for (let i = entries.length - 1; i >= 0; i--) {
                    if ((norm(entries[i].name) + '|' + norm(entries[i].designation)) === targetKey) {
                        entries.splice(i, 1);
                    }
                }
                persistDismiss('prepared_by_entry', String(item.name || '') + '|' + String(item.designation || ''));
                renderNameSuggestions();
                nameInput.focus();
            });

            row.appendChild(btn);
            row.appendChild(rem);
            list.appendChild(row);
        });

        nameBox.appendChild(list);
        nameBox.hidden = false;
    }

    function renderDesignationSuggestions() {
        const rawQ = String(desigInput.value || '').trim();
        const q = norm(rawQ);
        const curName = norm(nameInput.value);

        const ordered = [];
        const seen = new Set();
        const pushUnique = (d) => {
            const clean = String(d || '').trim();
            const key = norm(clean);
            if (!key || seen.has(key)) return;
            seen.add(key);
            ordered.push(clean);
        };

        if (curName) {
            entries.forEach((item) => {
                if (norm(item.name) === curName && item.designation) {
                    pushUnique(item.designation);
                }
            });
        }
        allDesignations.forEach(pushUnique);

        const matches = ordered.filter((d) => {
            const dl = norm(d);
            if (q === '') return true;
            return dl.includes(q) && dl !== q;
        });

        matches.sort((a, b) => {
            if (!q) return 0;
            const aStarts = norm(a).startsWith(q) ? 0 : 1;
            const bStarts = norm(b).startsWith(q) ? 0 : 1;
            return aStarts - bStarts;
        });

        const visible = matches.slice(0, MAX_ITEMS);
        if (!visible.length) {
            hideBox(desigBox);
            return;
        }

        desigBox.innerHTML = '';
        desigBox.dataset.activeIndex = '-1';

        const head = document.createElement('div');
        head.className = 'ofi-prep-dd-head';
        head.innerHTML = '<span>Previous designations</span><span class="ofi-prep-dd-hint">Click to fill</span>';
        desigBox.appendChild(head);

        const list = document.createElement('div');
        list.className = 'ofi-prep-dd-list';
        list.setAttribute('role', 'listbox');

        visible.forEach((desig) => {
            const row = document.createElement('div');
            row.className = 'ofi-prep-dd-row';

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-prep-dd-item';
            btn.setAttribute('role', 'option');
            btn.innerHTML = '<span class="ofi-prep-dd-name">' + highlight(desig, rawQ) + '</span>';
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                desigInput.value = desig;
                fireUpdate(desigInput);
                hideBox(desigBox);
            });

            const rem = document.createElement('button');
            rem.type = 'button';
            rem.className = 'ofi-prep-dd-remove';
            rem.title = 'Remove suggestion';
            rem.setAttribute('aria-label', 'Remove suggested designation ' + desig);
            rem.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
            rem.addEventListener('mousedown', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const target = norm(desig);
                for (let i = allDesignations.length - 1; i >= 0; i--) {
                    if (norm(allDesignations[i]) === target) {
                        allDesignations.splice(i, 1);
                    }
                }
                entries.forEach((entry) => {
                    if (norm(entry.designation) === target) {
                        entry.designation = '';
                    }
                });
                persistDismiss('prepared_by_designation', desig);
                renderDesignationSuggestions();
                desigInput.focus();
            });

            row.appendChild(btn);
            row.appendChild(rem);
            list.appendChild(row);
        });

        desigBox.appendChild(list);
        desigBox.hidden = false;
    }

    nameInput.addEventListener('focus', () => {
        hideBox(desigBox);
        renderNameSuggestions();
    });
    nameInput.addEventListener('input', renderNameSuggestions);
    nameInput.addEventListener('blur', () => {
        setTimeout(() => hideBox(nameBox), 120);
    });
    nameInput.addEventListener('keydown', (e) => handleKeyNav(e, nameBox));

    desigInput.addEventListener('focus', () => {
        hideBox(nameBox);
        renderDesignationSuggestions();
    });
    desigInput.addEventListener('input', renderDesignationSuggestions);
    desigInput.addEventListener('blur', () => {
        setTimeout(() => hideBox(desigBox), 120);
    });
    desigInput.addEventListener('keydown', (e) => handleKeyNav(e, desigBox));
})();
</script>
