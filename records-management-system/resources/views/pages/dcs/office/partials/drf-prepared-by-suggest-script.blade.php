<script>
(function () {
    const data = window.__ofiPreparedBySuggestions || {};
    const entries = Array.isArray(data.entries) ? data.entries : [];
    const allDesignations = Array.isArray(data.designations) ? data.designations : [];
    if (!entries.length && !allDesignations.length) return;

    const nameInput = document.getElementById('preparedByName');
    const desigInput = document.getElementById('preparedByDesignation');
    const nameBox = document.getElementById('preparedByNameSuggest');
    const desigBox = document.getElementById('preparedByDesignationSuggest');
    if (!nameInput || !desigInput || !nameBox || !desigBox) return;

    const MAX_ITEMS = 6;
    const norm = (s) => String(s || '').trim().toLowerCase();

    function fireUpdate(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function hideBox(box) {
        box.hidden = true;
        box.innerHTML = '';
    }

    function renderNameSuggestions() {
        const q = norm(nameInput.value);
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
        const lbl = document.createElement('p');
        lbl.className = 'ofi-suggest-label';
        lbl.textContent = 'Previous Prepared by in your office — click to fill';
        nameBox.appendChild(lbl);

        visible.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-suggest-btn';
            btn.textContent = item.designation
                ? item.name + ' — ' + item.designation
                : item.name;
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
            nameBox.appendChild(btn);
        });

        nameBox.hidden = false;
    }

    function renderDesignationSuggestions() {
        const q = norm(desigInput.value);
        const curName = norm(nameInput.value);

        // Prioritize designations previously paired with the currently typed Prepared by name.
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
        const lbl = document.createElement('p');
        lbl.className = 'ofi-suggest-label';
        lbl.textContent = 'Previous designations in your office — click to fill';
        desigBox.appendChild(lbl);

        visible.forEach((desig) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-suggest-btn';
            btn.textContent = desig;
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                desigInput.value = desig;
                fireUpdate(desigInput);
                hideBox(desigBox);
            });
            desigBox.appendChild(btn);
        });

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
    nameInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') hideBox(nameBox);
    });

    desigInput.addEventListener('focus', () => {
        hideBox(nameBox);
        renderDesignationSuggestions();
    });
    desigInput.addEventListener('input', renderDesignationSuggestions);
    desigInput.addEventListener('blur', () => {
        setTimeout(() => hideBox(desigBox), 120);
    });
    desigInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') hideBox(desigBox);
    });
})();
</script>
