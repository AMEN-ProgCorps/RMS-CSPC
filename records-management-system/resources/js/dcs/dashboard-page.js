/** DCS dashboard Alpine components (clock, search, calendar, admin attention). */
(() => {
    const SERVER_TZ = (typeof window.__RMS_SERVER_TZ === 'string' && window.__RMS_SERVER_TZ)
        ? window.__RMS_SERVER_TZ
        : 'Asia/Manila';

    const rmsNow = () => {
        if (typeof window.__RMS_SERVER_NOW_MS === 'number' && typeof window.__RMS_PERF_ANCHOR === 'number') {
            return new Date(window.__RMS_SERVER_NOW_MS + (performance.now() - window.__RMS_PERF_ANCHOR));
        }
        return new Date();
    };

    const rmsDateParts = (d = rmsNow()) => {
        try {
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: SERVER_TZ,
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
            }).formatToParts(d);
            const map = {};
            for (const p of parts) map[p.type] = p.value;
            return {
                year: Number(map.year),
                month: Number(map.month) - 1,
                day: Number(map.day),
            };
        } catch (e) {
            return { year: d.getFullYear(), month: d.getMonth(), day: d.getDate() };
        }
    };

    const register = () => {
    Alpine.data('ofiDashboardClock', (seed = {}) => ({
        nowClock: seed.headerTime || '',
        attentionUrl: seed.attentionUrl || '',
        attentionTotal: Number(seed.attentionTotal || 0),
        attentionItems: Array.isArray(seed.attentionItems) ? seed.attentionItems : [],
        _timer: null,
        _attentionTimer: null,
        _attentionBusy: false,
        tick() {
            const now = rmsNow();
            try {
                this.nowClock = now.toLocaleTimeString('en-US', {
                    timeZone: SERVER_TZ,
                    hour: 'numeric',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: true,
                });
            } catch (e) {
                this.nowClock = now.toLocaleTimeString();
            }
        },
        attentionKindClass(kind) {
            if (kind === 'incoming_receive' || kind === 'incoming_appraise') return 'incoming';
            return kind || 'incoming';
        },
        attentionIcon(kind) {
            if (kind === 'correction') return 'fa-solid fa-pen-to-square';
            if (kind === 'print_ready') return 'fa-solid fa-print';
            if (kind === 'incoming_appraise') return 'fa-solid fa-clipboard-check';
            return 'fa-solid fa-inbox';
        },
        attentionKindLabel(item) {
            const kind = item && item.kind ? item.kind : '';
            let label = 'Incoming';
            if (kind === 'correction') label = 'Needs correction';
            else if (kind === 'print_ready') label = 'Ready to print';
            else if (kind === 'incoming_receive') label = 'Needs to be received';
            else if (kind === 'incoming_appraise') label = 'Needs to be appraised';
            const type = item && item.type ? String(item.type).toLowerCase() : '';
            if (type === 'drf' || type === 'dcn') label += ' · ' + type.toUpperCase();
            return label;
        },
        async refreshAttention() {
            if (!this.attentionUrl || this._attentionBusy) return;
            if (typeof document !== 'undefined' && document.hidden) return;
            this._attentionBusy = true;
            try {
                const res = await fetch(this.attentionUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                this.attentionTotal = Number(data.total || 0);
                this.attentionItems = Array.isArray(data.items) ? data.items : [];
                const incoming = Number(data.incoming_total || 0);
                document.querySelectorAll('[data-ofi-incoming-stat]').forEach((el) => {
                    el.textContent = String(incoming);
                });
            } catch (e) {
                // Keep last known list when polling fails.
            } finally {
                this._attentionBusy = false;
            }
        },
        init() {
            this.tick();
            this._timer = setInterval(() => this.tick(), 1000);
            if (this.attentionUrl) {
                const attentionMs = 30000 + Math.floor(Math.random() * 5000);
                this._attentionTimer = setInterval(() => this.refreshAttention(), attentionMs);
                this._attentionVisibility = () => {
                    if (!document.hidden) this.refreshAttention();
                };
                document.addEventListener('visibilitychange', this._attentionVisibility);
            }
        },
        destroy() {
            if (this._timer) clearInterval(this._timer);
            if (this._attentionTimer) clearInterval(this._attentionTimer);
            if (this._attentionVisibility) {
                document.removeEventListener('visibilitychange', this._attentionVisibility);
            }
        },
    }));

    
    Alpine.data('dcsDashAttention', (seed = {}) => ({
        attentionUrl: seed.attentionUrl || '',
        attentionTotal: Number(seed.attentionTotal || 0),
        attentionItems: Array.isArray(seed.attentionItems) ? seed.attentionItems : [],
        _timer: null,
        _busy: false,
        _onVis: null,
        async refresh() {
            if (!this.attentionUrl || this._busy) return;
            if (typeof document !== 'undefined' && document.hidden) return;
            this._busy = true;
            try {
                const url = this.attentionUrl + (this.attentionUrl.includes('?') ? '&' : '?') + 'fresh=1';
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                this.attentionTotal = Number(data.total || 0);
                this.attentionItems = Array.isArray(data.items) ? data.items : [];
            } catch (e) {
                // keep last known
            } finally {
                this._busy = false;
            }
        },
        init() {
            if (!this.attentionUrl) return;
            this.refresh();
            this._timer = setInterval(() => this.refresh(), 20000);
            this._onVis = () => { if (!document.hidden) this.refresh(); };
            document.addEventListener('visibilitychange', this._onVis);
            window.addEventListener('focus', this._onVis);
        },
        destroy() {
            if (this._timer) clearInterval(this._timer);
            if (this._onVis) {
                document.removeEventListener('visibilitychange', this._onVis);
                window.removeEventListener('focus', this._onVis);
            }
        },
    }));

    Alpine.data('dcsDashboardSearch', () => ({
        query: '',
        results: [],
        loading: false,
        searchError: false,
        open: false,
        timer: null,
        abortController: null,
        searchSeq: 0,
        lastQuery: '',
        searchCache: new Map(),
        detailModal: false,
        detailDoc: null,
        detailDocLabel: '',
        revisions: [],
        revisionsLoading: false,
        checklistLoading: false,
        checklistPreview: null,
        officeListExpanded: {},
        checklistEditUrl: '',
        checklistStampUrl: '',
        checklistInventoryUrl: '',
        activeChecklistKey: '',
        activeRequestId: null,
        fileVerifyLoading: false,
        fileVerifyState: '',
        fileVerifyMessage: '',
        checklistOptions: [
            { key: 'drf', label: 'DRF' },
            { key: 'dcn', label: 'DCN' },
            { key: 'masterlist', label: 'Masterlist' },
            { key: 'approval', label: 'Approving Body' },
            { key: 'distribution', label: 'Distribution' },
            { key: 'retrieval', label: 'Retrieval' },
            { key: 'file', label: 'Documented Information' },
        ],
        activeChecklists: null,
        onFocus() {
            const q = this.query.trim();
            if (q.length > 0) {
                this.open = true;
            }
        },
        getCachedSearch(key) {
            const entry = this.searchCache.get(key);
            if (!entry) return null;
            if (Date.now() - entry.at > 60000) {
                this.searchCache.delete(key);
                return null;
            }
            return entry.data;
        },
        setCachedSearch(key, data) {
            if (this.searchCache.size >= 50) {
                const oldest = this.searchCache.keys().next().value;
                if (oldest !== undefined) this.searchCache.delete(oldest);
            }
            this.searchCache.set(key, { at: Date.now(), data });
        },
        filterLocalResults(q) {
            if (!this.results.length || !this.lastQuery) return;
            const lower = q.toLowerCase();
            if (!lower.startsWith(this.lastQuery.toLowerCase())) {
                this.results = [];
                return;
            }
            const tokens = lower.split(/\s+/).filter(Boolean);
            this.results = this.results.filter((doc) => {
                const hay = [
                    doc.doc_no || '',
                    doc.doc_title || '',
                    doc.keywords || '',
                    doc.type_name || '',
                    doc.sub_type_name || '',
                ].join(' ').toLowerCase();
                return tokens.every((t) => hay.includes(t));
            });
        },
        search(force = false) {
            clearTimeout(this.timer);
            if (this.abortController) {
                try { this.abortController.abort(); } catch (e) {}
                this.abortController = null;
            }

            const q = this.query.trim();
            if (q.length < 2) {
                this.results = [];
                this.lastQuery = '';
                this.open = q.length > 0;
                this.loading = false;
                this.searchError = false;
                return;
            }

            const cacheKey = q.toLowerCase();
            if (!force) {
                const cached = this.getCachedSearch(cacheKey);
                if (cached !== null) {
                    this.results = cached;
                    this.lastQuery = q;
                    this.open = true;
                    this.loading = false;
                    this.searchError = false;
                    return;
                }
            }

            // Instantly narrow already-loaded results when refining a prefix; otherwise clear stale hits.
            if (!force) {
                this.filterLocalResults(q);
            }
            this.loading = true;
            this.searchError = false;
            this.open = true;

            const seq = ++this.searchSeq;
            const requested = q;
            const delay = force ? 0 : 220;
            this.timer = setTimeout(async () => {
                if (seq !== this.searchSeq || requested !== this.query.trim()) {
                    return;
                }

                const abort = new AbortController();
                this.abortController = abort;
                let timedOut = false;
                const timeoutId = setTimeout(() => {
                    timedOut = true;
                    try { abort.abort(); } catch (e) {}
                }, 10000);

                try {
                    const res = await fetch(
                        '/dcs/api/documents/search?q=' + encodeURIComponent(requested) + '&dashboard=1',
                        { signal: abort.signal, headers: { 'Accept': 'application/json' } }
                    );
                    if (seq !== this.searchSeq || requested !== this.query.trim()) {
                        return;
                    }
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    const payload = await res.json();
                    if (seq !== this.searchSeq || requested !== this.query.trim()) {
                        return;
                    }
                    const rows = Array.isArray(payload) ? payload : [];
                    this.results = rows;
                    this.lastQuery = requested;
                    this.searchError = false;
                    this.setCachedSearch(cacheKey, rows);
                } catch (e) {
                    if (e && e.name === 'AbortError' && !timedOut) {
                        return;
                    }
                    if (seq === this.searchSeq && requested === this.query.trim()) {
                        this.results = [];
                        this.searchError = true;
                    }
                } finally {
                    clearTimeout(timeoutId);
                    if (seq === this.searchSeq && requested === this.query.trim()) {
                        this.loading = false;
                    }
                    if (this.abortController === abort) {
                        this.abortController = null;
                    }
                }
            }, delay);
        },
        clear() {
            clearTimeout(this.timer);
            if (this.abortController) {
                try { this.abortController.abort(); } catch (e) {}
                this.abortController = null;
            }
            this.searchSeq++;
            this.query = '';
            this.lastQuery = '';
            this.results = [];
            this.open = false;
            this.loading = false;
            this.searchError = false;
            this.closeDetailModal();
        },
        close() {
            this.open = false;
        },
        detailChecklistOptions() {
            const flags = this.activeChecklists || this.detailDoc?.checklists;
            if (!flags) return [];
            // Only tabs for checklists that were actually saved on this revision
            return this.checklistOptions.filter((cl) => !!flags[cl.key]);
        },
        resolveMatchedRevision(doc, revisions) {
            const targetId = doc.match_request_id || doc.request_id;
            if (!targetId) return null;
            const fromList = (revisions || []).find((r) => r.request_id === targetId);
            if (fromList) return fromList;
            if (targetId === doc.request_id) {
                return {
                    request_id: doc.request_id,
                    doc_no: doc.doc_no,
                    revise_no: doc.revise_no ?? 0,
                    checklists: doc.checklists || null,
                };
            }
            if (doc.match_request_id && doc.match_revise_no != null) {
                return {
                    request_id: doc.match_request_id,
                    doc_no: doc.doc_no,
                    revise_no: doc.match_revise_no,
                    checklists: null,
                };
            }
            return null;
        },
        applyActiveRevision(rev) {
            if (!rev?.request_id) return;
            this.activeRequestId = rev.request_id;
            this.detailDocLabel = (rev.doc_no || this.detailDoc?.doc_no || 'No number')
                + ' — Rev ' + (rev.revise_no ?? 0);
            this.checklistEditUrl = '/dcs/register/' + rev.request_id + '/edit';
            // Prefer per-revision checklist presence (excludes unchecked sections like DCN/Retrieval on first register)
            if (rev.checklists) {
                this.activeChecklists = rev.checklists;
            } else if (this.detailDoc?.request_id === rev.request_id && this.detailDoc?.checklists) {
                this.activeChecklists = this.detailDoc.checklists;
            } else {
                this.activeChecklists = { masterlist: true, file: true };
            }
        },
        scrollActiveRevisionIntoView() {
            this.$nextTick(() => {
                const el = document.querySelector('.dash-detail-rev-btn.is-active');
                el?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });
        },
        async openDetail(doc) {
            this.detailDoc = doc;
            this.detailModal = true;
            this.revisions = [];
            this.checklistPreview = null;
            this.activeChecklistKey = '';
            this.activeChecklists = doc.checklists || null;
            this.checklistStampUrl = doc.stamp_url || '';
            this.checklistInventoryUrl = doc.inventory_url || '';
            document.body.classList.add('dash-cl-open');

            // Show matched revision + first checklist immediately; revisions load in parallel.
            this.applyActiveRevision(doc);
            const checklistPromise = this.loadFirstAvailableChecklist();

            this.revisionsLoading = true;
            try {
                const lineageId = doc.lineage_request_id || doc.request_id;
                const res = await fetch('/dcs/api/documents/revisions?request_id=' + lineageId);
                this.revisions = res.ok ? await res.json() : [];
            } catch (e) {
                this.revisions = [];
            } finally {
                this.revisionsLoading = false;
            }

            const matched = this.resolveMatchedRevision(doc, this.revisions);
            if (matched && matched.request_id && matched.request_id !== this.activeRequestId) {
                this.applyActiveRevision(matched);
                this.scrollActiveRevisionIntoView();
                await this.loadFirstAvailableChecklist();
            } else if (matched) {
                this.applyActiveRevision(matched);
            }

            await checklistPromise;
        },
        async selectRevision(rev) {
            if (!rev || rev.request_id === this.activeRequestId) return;
            this.applyActiveRevision(rev);
            await this.loadFirstAvailableChecklist();
        },
        async loadFirstAvailableChecklist() {
            const options = this.detailChecklistOptions();
            if (!options.length) {
                this.activeChecklistKey = '';
                this.checklistPreview = null;
                return;
            }

            // Keep current tab if it still exists on this revision; otherwise first available
            const current = this.activeChecklistKey;
            const preferred = options.find((cl) => cl.key === current) || options[0];
            await this.loadChecklist(preferred.key);
        },
        visibleSectionOffices(section) {
            const list = Array.isArray(section?.offices) ? section.offices : [];
            const heading = String(section?.heading || '');
            if (!/retrieval/i.test(heading) || this.officeListExpanded[heading]) return list;
            return list.slice(0, 4);
        },
        sectionOfficesNeedMore(section) {
            const list = Array.isArray(section?.offices) ? section.offices : [];
            return /retrieval/i.test(String(section?.heading || '')) && list.length > 4;
        },
        toggleSectionOffices(section) {
            const heading = String(section?.heading || '');
            this.officeListExpanded = {
                ...this.officeListExpanded,
                [heading]: !this.officeListExpanded[heading],
            };
        },
        resetFileVerify() {
            this.fileVerifyLoading = false;
            this.fileVerifyState = '';
            this.fileVerifyMessage = '';
        },
        async loadChecklist(type) {
            this.activeChecklistKey = type;
            this.checklistLoading = true;
            this.checklistPreview = null;
            this.officeListExpanded = {};
            this.resetFileVerify();
            try {
                const res = await fetch('/dcs/api/documents/' + this.activeRequestId + '/checklist/' + type);
                if (!res.ok) throw new Error('not found');
                this.checklistPreview = await res.json();
                this.resetFileVerify();
            } catch (e) {
                this.checklistPreview = {
                    title: type === 'file' ? 'Documented Information' : 'Checklist unavailable',
                    fields: [{ label: 'Message', value: type === 'file'
                        ? 'Documented information could not be loaded for this registration.'
                        : 'Could not load this checklist.' }],
                    sections: [],
                    has_file: false,
                    can_verify: false,
                };
            } finally {
                this.checklistLoading = false;
            }
        },
        async verifyFileChecksum() {
            if (!this.activeRequestId || this.fileVerifyLoading) return;
            this.fileVerifyLoading = true;
            this.fileVerifyMessage = '';
            this.fileVerifyState = '';
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch('/dcs/api/documents/' + this.activeRequestId + '/verify-checksum', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.fileVerifyState = 'missing';
                    this.fileVerifyMessage = data.message || 'Could not verify checksum.';
                    return;
                }
                if (data.match === true) {
                    this.fileVerifyState = 'match';
                } else if (data.match === false) {
                    this.fileVerifyState = 'mismatch';
                } else {
                    this.fileVerifyState = 'missing';
                }
                this.fileVerifyMessage = data.message || (
                    this.fileVerifyState === 'match'
                        ? 'Checksum matches the stored scan.'
                        : (this.fileVerifyState === 'mismatch'
                            ? 'Checksum does not match the stored scan.'
                            : 'Checksum could not be verified.')
                );
            } catch (e) {
                this.fileVerifyState = 'missing';
                this.fileVerifyMessage = 'Could not verify checksum.';
            } finally {
                this.fileVerifyLoading = false;
            }
        },
        closeDetailModal() {
            this.detailModal = false;
            this.detailDoc = null;
            this.revisions = [];
            this.checklistLoading = false;
            this.checklistPreview = null;
            this.detailDocLabel = '';
            this.checklistEditUrl = '';
            this.checklistStampUrl = '';
            this.checklistInventoryUrl = '';
            this.activeChecklistKey = '';
            this.activeRequestId = null;
            this.activeChecklists = null;
            this.resetFileVerify();
            document.body.classList.remove('dash-cl-open');
        },
    }));

    Alpine.store('dcsCal', {
        open: false,
        nowClock: '',
        headerDate: '',
        toggle() {
            window.dispatchEvent(new CustomEvent('dcs-calendar-toggle'));
        },
        openPanel() {
            window.dispatchEvent(new CustomEvent('dcs-calendar-open'));
        },
        closePanel() {
            window.dispatchEvent(new CustomEvent('dcs-calendar-close'));
        },
    });

    Alpine.data('dcsDashboardCalendar', (seed = {}) => ({
        months: ['January','February','March','April','May','June','July','August','September','October','November','December'],
        holidays: Array.isArray(seed.holidays) ? seed.holidays : (window.__DCS_DASH_BOOT && window.__DCS_DASH_BOOT.holidays) || [],
        dashboardUrl: seed.dashboardUrl || window.__DCS_DASH_URL || '/dcs',
        defaultStartTime: seed.workStart || '08:00',
        defaultEndTime: seed.workEnd || '17:00',
        calendarOpen: false,
        calendarReady: false,
        calendarPersistKey: 'dcs.dashboard.calendarOpen',
        eventsPersistKey: 'dcs.dashboard.calendarEventsOpen',
        floatPersistKey: 'dcs.dashboard.calendarFloat',
        eventsOpen: false,
        jumpOpen: false,
        eventCategoryFilter: '',
        nowClock: '',
        headerDateLabel: '',
        _clockTimer: null,
        floatX: null,
        floatY: null,
        floatDragging: false,
        _dragOffsetX: 0,
        _dragOffsetY: 0,
        _onFloatMove: null,
        _onFloatUp: null,
        year: rmsDateParts().year,
        month: rmsDateParts().month,
        events: [],
        categories: [],
        modal: null,
        activeIso: '',
        editingId: null,
        pendingDeleteId: null,
        pendingDeleteTitle: '',
        saving: false,
        addingCategory: false,
        newCategory: '',
        newCategoryColor: '#0369a1',
        form: { title: '', category_id: '', date: '', startTime: seed.workStart || '08:00', endTime: seed.workEnd || '17:00', description: '', excludeFromWorkingDays: false },
        get floatPanelStyle() {
            if (this.floatX == null || this.floatY == null) {
                return 'top: 86px; right: 24px; left: auto; bottom: auto;';
            }
            return 'left:' + this.floatX + 'px;top:' + this.floatY + 'px;right:auto;bottom:auto;';
        },
        csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        },
        headers(json) {
            const h = { 'X-CSRF-TOKEN': this.csrf(), 'Accept': 'application/json' };
            if (json) h['Content-Type'] = 'application/json';
            return h;
        },
        syncStore() {
            try {
                const store = Alpine.store('dcsCal');
                if (!store) return;
                store.open = !!this.calendarOpen;
                store.nowClock = this.nowClock || '';
                store.headerDate = this.headerDateLabel || '';
            } catch (e) {}
        },
        tickClock() {
            const now = rmsNow();
            try {
                this.nowClock = now.toLocaleTimeString('en-US', {
                    timeZone: SERVER_TZ,
                    hour: 'numeric',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: true,
                });
            } catch (e) {
                this.nowClock = now.toTimeString().slice(0, 8);
            }
            try {
                this.headerDateLabel = now.toLocaleDateString('en-US', {
                    timeZone: SERVER_TZ,
                    weekday: 'long',
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                });
            } catch (e) {
                this.headerDateLabel = now.toDateString();
            }
            this.syncStore();
        },
        loadFloatPos() {
            try {
                const raw = localStorage.getItem(this.floatPersistKey);
                if (!raw) return;
                const pos = JSON.parse(raw);
                if (typeof pos?.x === 'number' && typeof pos?.y === 'number') {
                    this.floatX = pos.x;
                    this.floatY = pos.y;
                }
            } catch (e) {}
        },
        saveFloatPos() {
            try {
                if (this.floatX == null || this.floatY == null) return;
                localStorage.setItem(this.floatPersistKey, JSON.stringify({ x: this.floatX, y: this.floatY }));
            } catch (e) {}
        },
        getFloatScale(el) {
            if (el && el.offsetWidth > 0) {
                const rect = el.getBoundingClientRect();
                if (rect && rect.width > 0) {
                    const measured = rect.width / el.offsetWidth;
                    if (Number.isFinite(measured) && measured > 0.1 && measured < 4) {
                        return measured;
                    }
                }
            }
            const raw = parseFloat(document.documentElement.style.zoom || getComputedStyle(document.documentElement).zoom);
            return Number.isFinite(raw) && raw > 0 ? raw : 1;
        },
        getFloatViewport(el) {
            const scale = this.getFloatScale(el);
            const docEl = document.documentElement;
            let vw = docEl?.clientWidth || window.innerWidth || 1280;
            let vh = docEl?.clientHeight || window.innerHeight || 720;
            if (scale < 0.999) {
                if (vw <= window.innerWidth + 2) vw = vw / scale;
                if (vh <= window.innerHeight + 2) vh = vh / scale;
            }
            return { vw, vh, scale };
        },
        clampFloatPos(x, y, el) {
            const pad = 8;
            const w = el?.offsetWidth || 340;
            const h = el?.offsetHeight || 420;
            const { vw, vh } = this.getFloatViewport(el);
            const maxX = Math.max(pad, vw - w - pad);
            const maxY = Math.max(pad, vh - h - pad);
            return {
                x: Math.round(Math.min(Math.max(pad, x), maxX)),
                y: Math.round(Math.min(Math.max(pad, y), maxY)),
            };
        },
        startFloatDrag(event) {
            const handle = event.target?.closest?.('[data-float-handle]');
            if (!handle) return;
            if (event.target?.closest?.('button, a, input, select, textarea, label')) return;

            const panel = event.currentTarget?.closest?.('.dcs-float-cal-panel') || handle.closest('.dcs-float-cal-panel');
            if (!panel) return;

            const point = event.touches?.[0] || event;
            const rect = panel.getBoundingClientRect();
            const scale = this.getFloatScale(panel);
            const panelLeft = rect.left / scale;
            const panelTop = rect.top / scale;
            this.floatDragging = true;
            this._dragOffsetX = (point.clientX / scale) - panelLeft;
            this._dragOffsetY = (point.clientY / scale) - panelTop;
            this.floatX = Math.round(panelLeft);
            this.floatY = Math.round(panelTop);

            this._onFloatMove = (ev) => {
                const p = ev.touches?.[0] || ev;
                if (ev.cancelable) ev.preventDefault();
                const s = this.getFloatScale(panel);
                const next = this.clampFloatPos(
                    (p.clientX / s) - this._dragOffsetX,
                    (p.clientY / s) - this._dragOffsetY,
                    panel
                );
                this.floatX = next.x;
                this.floatY = next.y;
            };
            this._onFloatUp = () => {
                this.floatDragging = false;
                this.saveFloatPos();
                window.removeEventListener('mousemove', this._onFloatMove);
                window.removeEventListener('mouseup', this._onFloatUp);
                window.removeEventListener('touchmove', this._onFloatMove);
                window.removeEventListener('touchend', this._onFloatUp);
                this._onFloatMove = null;
                this._onFloatUp = null;
            };

            window.addEventListener('mousemove', this._onFloatMove);
            window.addEventListener('mouseup', this._onFloatUp);
            window.addEventListener('touchmove', this._onFloatMove, { passive: false });
            window.addEventListener('touchend', this._onFloatUp);
        },
        toggleEventsDropdown() {
            this.eventsOpen = !this.eventsOpen;
            try {
                localStorage.setItem(this.eventsPersistKey, this.eventsOpen ? '1' : '0');
            } catch (e) {}
        },
        toggleJumpPicker() {
            this.jumpOpen = !this.jumpOpen;
        },
        get yearOptions() {
            const current = rmsDateParts().year;
            const start = Math.min(this.year, current) - 15;
            const end = Math.max(this.year, current) + 15;
            const out = [];
            for (let y = start; y <= end; y++) out.push(y);
            return out;
        },
        get jumpDateValue() {
            return this.toIso(this.year, this.month, 1);
        },
        jumpToDate(iso) {
            const raw = String(iso || '').slice(0, 10);
            const parts = raw.split('-').map(Number);
            if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) return;
            const [y, m, d] = parts;
            if (m < 1 || m > 12 || d < 1 || d > 31) return;
            this.year = y;
            this.month = m - 1;
            this.jumpOpen = false;
            this.openDay(raw);
        },
        goToday() {
            const t = rmsDateParts();
            this.year = t.year;
            this.month = t.month;
            this.jumpOpen = false;
        },
        async init() {
            this.tickClock();
            this._clockTimer = setInterval(() => this.tickClock(), 1000);
            this.loadFloatPos();

            try {
                this.calendarOpen = localStorage.getItem(this.calendarPersistKey) === '1';
            } catch (e) {
                this.calendarOpen = false;
            }

            try {
                const eventsPref = localStorage.getItem(this.eventsPersistKey);
                this.eventsOpen = eventsPref === null ? false : eventsPref === '1';
            } catch (e) {
                this.eventsOpen = false;
            }

            this.$watch('calendarOpen', (open) => {
                try {
                    localStorage.setItem(this.calendarPersistKey, open ? '1' : '0');
                } catch (e) {}
                this.syncStore();
                if (open) {
                    this.loadAll();
                }
            });

            this.syncStore();

            this.$nextTick(() => {
                requestAnimationFrame(() => {
                    this.calendarReady = true;
                });
            });

            // Defer calendar API work until the panel is opened (or was left open).
            if (this.calendarOpen) {
                await this.loadAll();
            }
        },
        destroy() {
            if (this._clockTimer) {
                clearInterval(this._clockTimer);
                this._clockTimer = null;
            }
            if (this._onFloatUp) this._onFloatUp();
        },
        isDashboardPage() {
            try {
                const path = (window.location.pathname || '').replace(/\/+$/, '') || '/';
                const dash = String(this.dashboardUrl || '/dcs').replace(/\/+$/, '') || '/dcs';
                return path === dash || path.endsWith('/dcs');
            } catch (e) {
                return true;
            }
        },
        goToDashboard() {
            if (this.isDashboardPage()) return;
            const url = this.dashboardUrl || '/dcs';
            if (window.Livewire?.navigate) {
                window.Livewire.navigate(url);
            } else {
                window.location.assign(url);
            }
        },
        closeCalendar() {
            this.calendarOpen = false;
            this.jumpOpen = false;
            this.syncStore();
        },
        toggleCalendar() {
            if (this.calendarOpen) {
                this.closeCalendar();
                return;
            }
            this.calendarOpen = true;
            this.syncStore();
            if (this.events.length === 0 && this.categories.length === 0) {
                this.loadAll();
            }
        },
        dismissCalendarPortal() {
            if (this.modal !== null) {
                this.modal = null;
            }
        },
        async loadAll() {
            try {
                const [cats, evs] = await Promise.all([
                    fetch('/dcs/api/calendar/categories', { headers: this.headers() }).then(r => r.json()),
                    fetch('/dcs/api/calendar/events', { headers: this.headers() }).then(r => r.json()),
                ]);
                this.categories = Array.isArray(cats) ? cats : [];
                this.events = Array.isArray(evs) ? evs : [];
                const nonWorkingDates = new Set(Object.keys(this.holidays || {}));
                this.events.forEach((ev) => {
                    if (ev && ev.exclude_from_working_days && ev.date) {
                        nonWorkingDates.add(String(ev.date).slice(0, 10));
                    }
                });
                window.dispatchEvent(new CustomEvent('dcs-calendar-events-updated', {
                    detail: { nonWorkingDates: Array.from(nonWorkingDates) },
                }));
            } catch (e) {
                this.categories = [];
                this.events = [];
            }
        },
        get title() { return this.months[this.month] + ' ' + this.year; },
        pad(n) { return String(n).padStart(2, '0'); },
        todayIso() {
            const t = rmsDateParts();
            return `${t.year}-${this.pad(t.month + 1)}-${this.pad(t.day)}`;
        },
        toIso(y, m, d) { return `${y}-${this.pad(m + 1)}-${this.pad(d)}`; },
        occursOn(ev, iso) { return String(ev.date || '').slice(0, 10) === iso; },
        holidayName(iso) { return this.holidays[iso] || ''; },
        formatTime(time24) {
            if (!time24) return '';
            const [h, m] = String(time24).split(':').map(Number);
            return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h >= 12 ? 'PM' : 'AM'}`;
        },
        displayDate(iso) {
            return new Date(iso + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
        },
        displayDateShort(iso) {
            return new Date(iso + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },
        eventListMeta(ev) {
            const d = String(ev.date || '').slice(0, 10);
            const t = this.todayIso();
            const datePart = d === t ? 'Today' : this.displayDateShort(d);
            const cat = ev.category_name ? ev.category_name + ' · ' : '';
            return cat + datePart + ' · ' + this.formatTime(ev.startTime) + ' — ' + this.formatTime(ev.endTime);
        },
        categoryColor(category) {
            const color = String(category?.color || '').trim();
            return /^#[0-9a-f]{6}$/i.test(color) ? color : '#0d2a7a';
        },
        changeMonth(dir) {
            this.month += dir;
            if (this.month > 11) { this.month = 0; this.year += 1; }
            else if (this.month < 0) { this.month = 11; this.year -= 1; }
        },
        get cells() {
            const first = new Date(this.year, this.month, 1).getDay();
            const days = new Date(this.year, this.month + 1, 0).getDate();
            const prevDays = new Date(this.year, this.month, 0).getDate();
            const today = this.todayIso();
            const out = [];
            for (let i = 0; i < 42; i++) {
                const offset = i - first + 1;
                let day = offset, m = this.month, y = this.year, outside = false;
                if (offset < 1) { day = prevDays + offset; m -= 1; outside = true; if (m < 0) { m = 11; y -= 1; } }
                else if (offset > days) { day = offset - days; m += 1; outside = true; if (m > 11) { m = 0; y += 1; } }
                const iso = this.toIso(y, m, day);
                const evs = this.events.filter(ev => this.occursOn(ev, iso));
                out.push({ iso, day, outside, today: iso === today, holiday: !!this.holidays[iso], colors: evs.slice(0, 3).map(e => e.color || '#0d2a7a') });
            }
            return out;
        },
        get dayEvents() { return this.events.filter(ev => this.occursOn(ev, this.activeIso)); },
        get allEventsList() {
            return (Array.isArray(this.events) ? this.events : [])
                .slice()
                .sort((a, b) => {
                    const da = String(b.date || '').slice(0, 10).localeCompare(String(a.date || '').slice(0, 10));
                    if (da !== 0) return da;
                    return (b.startTime || '').localeCompare(a.startTime || '');
                });
        },
        get filteredUpcoming() {
            const list = this.allEventsList;
            if (!this.eventCategoryFilter) return list;
            return list.filter(ev => String(ev.category_id) === String(this.eventCategoryFilter));
        },
        openDay(iso) {
            this.activeIso = iso;
            this.modal = 'day';
        },
        isSuspensionCategory(categoryId) {
            const cat = this.categories.find(c => String(c.id) === String(categoryId));
            return String(cat?.name || '').trim().toLowerCase() === 'suspension';
        },
        onCategoryChange() {
            if (this.editingId == null && this.isSuspensionCategory(this.form.category_id)) {
                this.form.excludeFromWorkingDays = true;
            }
        },
        openAdd(iso) {
            this.editingId = null;
            const categoryId = this.categories[0]?.id != null ? String(this.categories[0].id) : '';
            this.form = {
                title: '',
                category_id: '',
                date: iso || this.todayIso(),
                startTime: this.defaultStartTime || '08:00',
                endTime: this.defaultEndTime || '17:00',
                description: '',
                excludeFromWorkingDays: this.isSuspensionCategory(categoryId),
            };
            this.modal = 'form';
            // Select options render via x-for after the modal mounts; set value on next tick.
            this.$nextTick(() => { this.form.category_id = categoryId; });
        },
        openEdit(id) {
            const ev = this.events.find(e => String(e.id) === String(id));
            if (!ev || ev.readonly) return;
            this.editingId = id;
            const categoryId = ev.category_id != null ? String(ev.category_id) : '';
            this.form = {
                title: ev.title,
                category_id: '',
                date: String(ev.date).slice(0, 10),
                startTime: ev.startTime,
                endTime: ev.endTime,
                description: ev.description || '',
                excludeFromWorkingDays: !!ev.exclude_from_working_days,
            };
            this.modal = 'form';
            // Select options render via x-for after the modal mounts; set value on next tick.
            this.$nextTick(() => { this.form.category_id = categoryId; });
        },
        toggleAddCategory() {
            this.addingCategory = !this.addingCategory;
            if (this.addingCategory) {
                this.$nextTick(() => this.$refs.newCatInput?.focus());
            } else {
                this.newCategory = '';
                this.newCategoryColor = '#0369a1';
            }
        },
        async addCategory() {
            const name = (this.newCategory || '').trim();
            if (!name) return;
            try {
                const res = await fetch('/dcs/api/calendar/categories', {
                    method: 'POST',
                    headers: this.headers(true),
                    body: JSON.stringify({ name, color: this.newCategoryColor }),
                });
                const data = await res.json();
                if (!res.ok) {
                    alert(data.message || data.errors?.name?.[0] || 'Could not add category.');
                    return;
                }
                this.categories.push(data);
                this.form.category_id = String(data.id);
                this.newCategory = '';
                this.newCategoryColor = '#0369a1';
                this.addingCategory = false;
            } catch (e) {
                alert('Could not add category.');
            }
        },
        get selectedCategoryColor() {
            const cat = this.categories.find(c => String(c.id) === String(this.form.category_id));
            return cat?.color || '#0369a1';
        },
        async updateSelectedCategoryColor(color) {
            const cat = this.categories.find(c => String(c.id) === String(this.form.category_id));
            if (!cat || !color) return;
            const previous = cat.color;
            cat.color = color;
            try {
                const res = await fetch('/dcs/api/calendar/categories/' + cat.id, {
                    method: 'PUT',
                    headers: this.headers(true),
                    body: JSON.stringify({ color }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    cat.color = previous;
                    alert(data.message || data.errors?.color?.[0] || 'Could not update category color.');
                    return;
                }
                if (data?.color) cat.color = data.color;
                this.events = this.events.map(ev => String(ev.category_id) === String(cat.id)
                    ? { ...ev, color: cat.color }
                    : ev);
            } catch (e) {
                cat.color = previous;
                alert('Could not update category color.');
            }
        },
        async removeSelectedCategory() {
            const cat = this.categories.find(c => String(c.id) === String(this.form.category_id));
            if (cat) await this.removeCategory(cat);
        },
        async removeCategory(cat) {
            if (!cat) return;
            if (!confirm('Delete the "' + cat.name + '" category?')) return;
            try {
                const res = await fetch('/dcs/api/calendar/categories/' + cat.id, {
                    method: 'DELETE',
                    headers: this.headers(),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    alert(data.message || 'Could not delete category.');
                    return;
                }
                this.categories = this.categories.filter(c => c.id !== cat.id);
                if (String(this.form.category_id) === String(cat.id)) {
                    this.form.category_id = this.categories[0]?.id != null ? String(this.categories[0].id) : '';
                }
            } catch (e) {
                alert('Could not delete category.');
            }
        },
        async saveForm() {
            if (this.form.endTime < this.form.startTime) { alert('End time cannot be earlier than start time.'); return; }
            if (!this.form.category_id) { alert('Please select a category.'); return; }
            this.saving = true;
            const payload = {
                title: this.form.title,
                category_id: Number(this.form.category_id),
                date: this.form.date,
                start_time: this.form.startTime,
                end_time: this.form.endTime,
                description: this.form.description,
                exclude_from_working_days: !!this.form.excludeFromWorkingDays,
            };
            try {
                const url = this.editingId
                    ? '/dcs/api/calendar/events/' + this.editingId
                    : '/dcs/api/calendar/events';
                const res = await fetch(url, {
                    method: this.editingId ? 'PUT' : 'POST',
                    headers: this.headers(true),
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                    alert(firstError || data.message || 'Could not save event.');
                    return;
                }
                await this.loadAll();
                this.openDay(this.form.date);
            } catch (e) {
                alert('Could not save event.');
            } finally {
                this.saving = false;
            }
        },
        async removeEvent(id) {
            const ev = this.events.find(e => String(e.id) === String(id));
            if (ev?.readonly) return;
            this.askDeleteEvent(id);
        },
        askDeleteEvent(id) {
            const ev = this.events.find(e => String(e.id) === String(id));
            if (!ev || ev.readonly) return;
            this.pendingDeleteId = id;
            this.pendingDeleteTitle = ev.title || '';
            this.modal = 'delete';
        },
        cancelDeleteEvent() {
            this.pendingDeleteId = null;
            this.pendingDeleteTitle = '';
            if (this.activeIso) {
                this.modal = 'day';
            } else {
                this.modal = null;
            }
        },
        async confirmRemoveEvent() {
            const id = this.pendingDeleteId;
            if (id == null) return;
            this.saving = true;
            try {
                const res = await fetch('/dcs/api/calendar/events/' + id, {
                    method: 'DELETE',
                    headers: this.headers(),
                });
                if (!res.ok) {
                    alert('Could not delete event.');
                    return;
                }
                this.events = this.events.filter(e => e.id !== id);
                this.pendingDeleteId = null;
                this.pendingDeleteTitle = '';
                if (this.activeIso) {
                    this.modal = 'day';
                } else {
                    this.modal = null;
                }
            } catch (e) {
                alert('Could not delete event.');
            } finally {
                this.saving = false;
            }
        },
    }));
    };

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }
})();
