@props(['value' => ''])
<div
    x-data="{
        notes: (@js((string) $value)).split(/\s*;\s*/).map(s => s.trim()).filter(Boolean),
        draft: '',
        open: false,
        suggestions: ['not in use', 'Transferred to '],
        get matches() {
            const q = this.draft.trim().toLowerCase();
            if (!q) return [];
            return this.suggestions.filter(s => s.toLowerCase().includes(q) && !this.notes.includes(s.trim()));
        },
        highlight(text) {
            const q = this.draft.trim();
            const esc = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            if (!q) return esc;
            const safe = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            return esc.replace(new RegExp('(' + safe + ')', 'gi'), '<mark style=\'background:#fef08a;color:#0f172a;padding:0 2px;border-radius:3px;font-weight:700;\'>$1</mark>');
        },
        addChip(val) {
            const clean = (val !== undefined ? String(val) : this.draft).trim();
            if (!clean) return;
            if (!this.notes.includes(clean)) this.notes.push(clean);
            this.draft = '';
            this.open = false;
        },
        pickSuggestion(s) {
            if (s.endsWith(' ')) {
                this.draft = s;
                this.open = false;
                this.$nextTick(() => this.$refs.noteInput?.focus());
            } else {
                this.addChip(s);
            }
        },
        removeChip(i) {
            this.notes.splice(i, 1);
        },
        get serialized() {
            const all = [...this.notes];
            if (this.draft.trim()) all.push(this.draft.trim());
            return all.join('; ').slice(0, 255);
        }
    }"
    @click.outside="open = false"
    style="position:relative;"
>
    <input type="hidden" id="masterlistNote" name="masterlistNote" :value="serialized">
    <div
        style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:6px 10px;min-height:40px;border:1px solid #cbd5e1;border-radius:8px;background:var(--dcs-surface,#fff);"
        @click="$refs.noteInput?.focus()"
    >
        <template x-for="(chip, idx) in notes" :key="chip + '-' + idx">
            <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;">
                <span x-text="chip"></span>
                <button type="button" @click.stop="removeChip(idx)" style="background:none;border:none;color:inherit;cursor:pointer;font-size:13px;line-height:1;padding:0;" aria-label="Remove note">&times;</button>
            </span>
        </template>
        <input
            x-ref="noteInput"
            type="text"
            x-model="draft"
            @input="open = draft.trim().length > 0"
            @focus="open = draft.trim().length > 0"
            @keydown.enter.prevent="addChip()"
            @keydown.,.prevent="addChip()"
            @keydown.backspace="if (!draft && notes.length) notes.pop()"
            placeholder="Type note (optional) — press Enter or comma to add…"
            autocomplete="off"
            style="flex:1;min-width:160px;border:none;outline:none;background:transparent;font-size:13px;padding:2px 0;color:inherit;"
        >
    </div>
    <div x-show="open && matches.length > 0" x-cloak class="ccr-combo-list" style="margin-top:4px;padding:6px;">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:4px 8px 6px;border-bottom:1px solid rgba(148,163,184,0.2);margin-bottom:4px;">
            <span style="font-size:11px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;color:#64748b;">Suggested Notes</span>
            <span style="font-size:11px;font-weight:600;padding:1px 7px;border-radius:999px;background:#f1f5f9;color:#475569;" x-text="matches.length + (matches.length === 1 ? ' match' : ' matches')"></span>
        </div>
        <template x-for="s in matches" :key="s">
            <button type="button" class="ccr-combo-item" @click="pickSuggestion(s)">
                <span style="font-size:13px;" x-html="highlight(s)"></span>
            </button>
        </template>
    </div>
    <div style="font-size:11.5px;color:#64748b;margin-top:4px;">Press Enter or comma to add multiple notes. Click &times; to remove.</div>
</div>
