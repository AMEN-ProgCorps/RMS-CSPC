{{--
  DCS PAGE: Distribution & Retrieval monitor (Instant Client-Side Filters & Modal)
  FILE: resources/views/pages/dcs/monitoring/distribution-retrieval.blade.php
  DEBUG: DistributionRetrievalMonitorHelper::monitor
--}}
<?php

/**
 * DCS file: Distribution and Retrieval Command Center.
 * Loads all active & completed families in a single query; document type, subtype, status,
 * search, and View Details modal all run instantaneously in Alpine.js with zero roundtrip delay.
 * Mutations (Mark Distributed / Mark Retrieved) call Livewire and live-sync the board in place.
 */

use App\Helpers\DistributionRetrievalMonitorHelper;
use App\Helpers\RegisterQueryHelper;
use App\Support\ErrorDiagnosis;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public bool $ready = false;

    #[Url]
    public string $q = '';

    #[Url]
    public string $status = 'all';

    #[Url]
    public string $type = '';

    #[Url]
    public string $subtype = '';

    public string $actionDate = '';

    private const ALLOWED_STATUSES = [
        'all',
        'pending_distribution',
        'overdue_distribution',
        'awaiting',
        'overdue_receipt',
        'previous_out',
        'completed',
    ];

    public function mount(): void
    {
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        if (! in_array($this->status, self::ALLOWED_STATUSES, true)) {
            $this->status = 'all';
        }
        $this->actionDate = Carbon::now('Asia/Manila')->format('Y-m-d');
    }

    /**
     * Batch-marks selected offices as distributed on $date (defaults to today).
     * @param  list<int>  $officeIds
     */
    public function markDistributedBatch(int $requestId, array $officeIds, ?string $date = null): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        $dateToUse = trim((string) ($date ?: $this->actionDate));
        $res = DistributionRetrievalMonitorHelper::markOfficesDistributed(
            $requestId,
            $officeIds,
            $dateToUse !== '' ? $dateToUse : null,
            (int) (auth()->id() ?? 0)
        );
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    public function unmarkDistributedOffice(int $requestId, int $officeId): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        $res = DistributionRetrievalMonitorHelper::unmarkOfficesDistributed($requestId, [$officeId]);
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    /**
     * Batch-marks selected offices' old copies as Retrieved across BOTH Rev N and older revision(s).
     *
     * @param  list<int>  $oldRequestIds
     * @param  list<int>  $officeIds
     */
    public function markRetrievedBatch(int $leadRequestId, array $oldRequestIds, array $officeIds, ?string $date = null): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        $dateToUse = trim((string) ($date ?: $this->actionDate));
        $res = DistributionRetrievalMonitorHelper::syncRetrievalForFamily(
            $leadRequestId,
            $oldRequestIds,
            $officeIds,
            true,
            $dateToUse !== '' ? $dateToUse : null,
            (int) (auth()->id() ?? 0)
        );
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    /**
     * Reverts an office's retrieval status back to Pending on BOTH Rev N and older revision(s).
     *
     * @param  list<int>  $oldRequestIds
     */
    public function unmarkRetrievedOffice(int $leadRequestId, array $oldRequestIds, int $officeId): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);
        $res = DistributionRetrievalMonitorHelper::syncRetrievalForFamily(
            $leadRequestId,
            $oldRequestIds,
            [$officeId],
            false
        );
        if (empty($res['ok'])) {
            $this->dispatch('dcs-toast', message: $res['message'], type: 'error');
        }
    }

    public function fetchBoardData(): array
    {
        abort_unless(RegisterQueryHelper::canAccessDcsModule('reports'), 403);

        try {
            $monitor = DistributionRetrievalMonitorHelper::monitor('', 'all', true);
        } catch (\Throwable $e) {
            return [
                'cards' => [],
                'sig' => 'err',
                'currentUserName' => '',
                'workingHoursRestricted' => \App\Services\DcsWorkingHoursService::isRestrictedNow(),
                'error' => ErrorDiagnosis::from($e)->message,
            ];
        }

        $cards = [];
        foreach ($monitor['families'] ?? [] as $family) {
            if (empty($family['revisions'])) {
                continue;
            }
            $lead = $family['revisions'][0];
            $offices = $lead['unified_offices'] ?? ($lead['offices'] ?? []);

            $searchParts = [
                (string) ($lead['doc_no'] ?? ''),
                (string) ($lead['doc_title'] ?? ''),
                (string) ($lead['doc_type_name'] ?? ''),
                (string) ($lead['sub_type_name'] ?? ''),
                (string) ($lead['keywords'] ?? ''),
            ];
            $slimOffices = [];
            foreach ($offices as $o) {
                $oName = (string) ($o['office_name'] ?? '');
                $oCode = (string) ($o['office_code'] ?? '');
                $searchParts[] = $oName;
                $searchParts[] = $oCode;
                $inDist = ! array_key_exists('in_lead_dist', $o) || ! empty($o['in_lead_dist']);
                $isDist = $inDist && ! empty($o['distributed']);
                $isRecv = $inDist && ! empty($o['received']);
                $distDay = (int) ($o['dist_day'] ?? 0);
                $isDistOverdue = ! empty($o['dist_overdue']) || ($isDist && $distDay > 3);
                $slimOffices[] = [
                    'office_id' => (int) ($o['office_id'] ?? 0),
                    'office_name' => $oName,
                    'office_code' => $oCode,
                    'copies' => (int) ($o['copies'] ?? 1),
                    'in_lead_dist' => $inDist,
                    'distributed' => $isDist,
                    'dist_day' => $distDay,
                    'dist_overdue' => $isDistOverdue,
                    'dist_overdue_days' => (int) ($o['dist_overdue_days'] ?? ($distDay > 3 ? ($distDay - 3) : 0)),
                    'distributed_date' => (string) ($o['distributed_date'] ?? ''),
                    'distributed_by' => (string) ($o['distributed_by'] ?? ''),
                    'received' => $isRecv,
                    'received_at' => (string) ($o['received_at'] ?? ''),
                    'received_by' => (string) ($o['received_by'] ?? ''),
                    'receipt_overdue' => ! empty($o['receipt_overdue']),
                    'old_copy' => (string) ($o['old_copy'] ?? 'none'),
                    'old_copy_request_ids' => array_values(array_map('intval', $o['old_copy_request_ids'] ?? ($lead['old_request_ids'] ?? []))),
                    'old_copy_retrieved_on' => (string) ($o['old_copy_retrieved_on'] ?? ''),
                    'old_copy_retrieved_by' => (string) ($o['old_copy_retrieved_by'] ?? ''),
                ];
            }

            $cards[] = [
                'is_completed' => ! empty($family['is_completed']),
                'old_copy_total' => (int) ($family['old_copy_total'] ?? 0),
                'old_copy_retrieved' => (int) ($family['old_copy_retrieved'] ?? 0),
                'old_copy_pending' => (int) ($family['old_copy_pending'] ?? 0),
                'search_blob' => mb_strtolower(implode(' ', array_filter($searchParts))),
                'lead' => [
                    'request_id' => (int) ($lead['request_id'] ?? 0),
                    'doc_no' => (string) ($lead['doc_no'] ?? ''),
                    'doc_title' => (string) ($lead['doc_title'] ?? ''),
                    'revise_no' => (int) ($lead['revise_no'] ?? 0),
                    'doc_type_name' => trim((string) ($lead['doc_type_name'] ?? '')) ?: 'Unclassified',
                    'sub_type_name' => trim((string) ($lead['sub_type_name'] ?? '')),
                    'total_offices' => (int) ($lead['total_offices'] ?? 0),
                    'distributed_count' => (int) ($lead['distributed_count'] ?? 0),
                    'distributed_pct' => (int) ($lead['distributed_pct'] ?? 0),
                    'pending_distribution_count' => (int) ($lead['pending_distribution_count'] ?? 0),
                    'received_count' => (int) ($lead['received_count'] ?? 0),
                    'received_pct' => (int) ($lead['received_pct'] ?? 0),
                    'awaiting_receipt_count' => (int) ($lead['awaiting_receipt_count'] ?? 0),
                    'overdue_receipt_count' => (int) ($lead['overdue_receipt_count'] ?? 0),
                    'dist_window' => [
                        'label' => (string) ($lead['dist_window']['label'] ?? ''),
                        'tone' => (string) ($lead['dist_window']['tone'] ?? 'muted'),
                        'overdue' => ! empty($lead['dist_window']['overdue']),
                        'due_date' => (string) ($lead['dist_window']['due_date'] ?? ''),
                    ],
                    'day_counts' => [
                        'day1' => (int) ($lead['day_counts']['day1'] ?? 0),
                        'day2' => (int) ($lead['day_counts']['day2'] ?? 0),
                        'day3' => (int) ($lead['day_counts']['day3'] ?? 0),
                        'day4plus' => (int) ($lead['day_counts']['day4plus'] ?? 0),
                        'pending' => (int) ($lead['day_counts']['pending'] ?? 0),
                    ],
                    'first_dist_date' => (string) ($lead['first_dist_date'] ?? ''),
                    'old_request_ids' => array_values(array_map('intval', $lead['old_request_ids'] ?? [])),
                    'old_copy_total' => (int) ($lead['old_copy_total'] ?? 0),
                    'old_copy_retrieved' => (int) ($lead['old_copy_retrieved'] ?? 0),
                    'old_copy_pending' => (int) ($lead['old_copy_pending'] ?? 0),
                    'unified_offices' => $slimOffices,
                ],
            ];
        }

        $sigParts = [];
        foreach ($cards as $c) {
            $l = $c['lead'];
            $sigParts[] = $l['request_id'] . ':' . $l['distributed_count'] . ':' . $l['received_count'] . ':' . $c['old_copy_retrieved'];
        }

        $authUser = auth()->user();
        $authDetails = $authUser?->details;
        $currentUserName = trim(trim((string) ($authDetails?->first_name ?? '')) . ' ' . trim((string) ($authDetails?->last_name ?? '')));
        if ($currentUserName === '') {
            $currentUserName = (string) ($authUser?->name ?? '');
        }

        return [
            'cards' => $cards,
            'sig' => md5(implode('|', $sigParts)),
            'currentUserName' => $currentUserName,
            'workingHoursRestricted' => \App\Services\DcsWorkingHoursService::isRestrictedNow(),
            'error' => null,
        ];
    }

    public function with(): array
    {
        return [
            'workingHoursRestricted' => \App\Services\DcsWorkingHoursService::isRestrictedNow(),
        ];
    }
}; ?>

<div
    class="rpt-page"
    wire:ignore
    x-data="{
        loading: true,
        _fetching: false,
        _poll: null,
        loadError: null,
        cards: [],
        lastSig: '',
        type: @js($type),
        subtype: @js($subtype),
        status: @js($status),
        q: @js($q),
        openId: null,
        modalFilter: 'all',
        selected: [],
        actionDate: @js($actionDate ?: now('Asia/Manila')->format('Y-m-d')),
        currentUserName: '',
        workingHoursRestricted: @js(! empty($workingHoursRestricted)),
        pendingSaves: 0,
        busy: false,
        preferredTypes: ['Internal', 'Internal Forms', 'External', 'Forms', 'Logbooks'],

        async init() {
            await this.fetchBoard(true);
            this._poll = setInterval(() => {
                if (!document.hidden && this.pendingSaves === 0) {
                    this.fetchBoard(false);
                }
            }, 15000);
        },

        destroy() {
            if (this._poll) clearInterval(this._poll);
        },

        async fetchBoard(force = false) {
            if (this._fetching) return;
            this._fetching = true;
            try {
                const res = await this.$wire.fetchBoardData();
                if (res) {
                    this.loadError = res.error || null;
                    if (Array.isArray(res.cards) && (force || res.sig !== this.lastSig)) {
                        this.cards = res.cards;
                        this.lastSig = res.sig || '';
                        if (res.currentUserName) this.currentUserName = res.currentUserName;
                        this.workingHoursRestricted = !!res.workingHoursRestricted;
                        if (this.openId !== null) {
                            const valid = new Set(this.visibleSelectableIds());
                            this.selected = this.selected.filter(id => valid.has(id));
                        }
                    }
                }
            } catch (_) {
                if (force) this.loadError = 'Failed to load Distribution & Retrieval board.';
            } finally {
                this.loading = false;
                this._fetching = false;
            }
        },

        formatShortDate(ymd) {
            const raw = String(ymd || '').trim();
            const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!m) return raw;
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const mi = parseInt(m[2], 10) - 1;
            const d = parseInt(m[3], 10);
            return (months[mi] || m[2]) + ' ' + d + ', ' + m[1];
        },

        applyOptimisticDistributed(card, officeIds) {
            if (!card || !Array.isArray(officeIds) || !officeIds.length) return;
            const idSet = new Set(officeIds.map(Number));
            const lead = card.lead;
            const dateLabel = this.formatShortDate(this.actionDate);
            const isFirstBatch = Number(lead.distributed_count || 0) === 0;
            let added = 0;
            (lead.unified_offices || []).forEach(o => {
                if (idSet.has(Number(o.office_id)) && !o.distributed) {
                    o.distributed = true;
                    o.distributed_date = dateLabel;
                    o.distributed_by = this.currentUserName || o.distributed_by || '';
                    const dayNum = isFirstBatch ? 1 : (o.dist_overdue ? Math.max(4, Number(o.dist_overdue_days || 0) + 3) : Math.max(1, Number(o.dist_day || 1)));
                    o.dist_day = dayNum;
                    o.dist_overdue = dayNum > 3;
                    added++;
                }
            });
            if (added > 0) {
                lead.distributed_count = Number(lead.distributed_count || 0) + added;
                lead.pending_distribution_count = Math.max(0, Number(lead.total_offices || 0) - lead.distributed_count);
                lead.awaiting_receipt_count = Math.max(0, lead.distributed_count - Number(lead.received_count || 0));
                lead.distributed_pct = Number(lead.total_offices || 0) > 0
                    ? Math.min(100, Math.round((lead.distributed_count / lead.total_offices) * 100))
                    : 0;
                if (!lead.first_dist_date) {
                    lead.first_dist_date = dateLabel;
                }
                const dc = { day1: 0, day2: 0, day3: 0, day4plus: 0, pending: 0 };
                (lead.unified_offices || []).forEach(o => {
                    if (!o.distributed) dc.pending++;
                    else if (Number(o.dist_day) === 1) dc.day1++;
                    else if (Number(o.dist_day) === 2) dc.day2++;
                    else if (Number(o.dist_day) === 3) dc.day3++;
                    else dc.day4plus++;
                });
                lead.day_counts = dc;
            }
        },

        applyOptimisticRetrieved(card, officeIds) {
            if (!card || !Array.isArray(officeIds) || !officeIds.length) return;
            const idSet = new Set(officeIds.map(Number));
            const lead = card.lead;
            const dateLabel = this.formatShortDate(this.actionDate);
            let added = 0;
            (lead.unified_offices || []).forEach(o => {
                if (idSet.has(Number(o.office_id)) && o.old_copy === 'pending') {
                    o.old_copy = 'retrieved';
                    o.old_copy_retrieved_on = dateLabel;
                    o.old_copy_retrieved_by = this.currentUserName || o.old_copy_retrieved_by || '';
                    added++;
                }
            });
            if (added > 0) {
                lead.old_copy_retrieved = Number(lead.old_copy_retrieved || 0) + added;
                lead.old_copy_pending = Math.max(0, Number(lead.old_copy_pending || 0) - added);
                card.old_copy_retrieved = lead.old_copy_retrieved;
                card.old_copy_pending = lead.old_copy_pending;
                const leadDone = Number(lead.total_offices || 0) > 0
                    && Number(lead.distributed_count || 0) >= Number(lead.total_offices || 0)
                    && Number(lead.received_count || 0) >= Number(lead.total_offices || 0);
                card.is_completed = leadDone && card.old_copy_pending === 0;
            }
        },

        syncUrl() {
            try {
                const url = new URL(window.location.href);
                const setOrDel = (k, v, defVal) => {
                    const s = String(v || '').trim();
                    if (s === '' || s === defVal) url.searchParams.delete(k);
                    else url.searchParams.set(k, s);
                };
                setOrDel('type', this.type, '');
                setOrDel('subtype', this.subtype, '');
                setOrDel('status', this.status, 'all');
                setOrDel('q', this.q, '');
                window.history.replaceState({}, '', url.toString());
            } catch (_) {}
        },

        setType(name) {
            this.type = String(name || '').trim();
            this.subtype = '';
            this.syncUrl();
        },

        setSubtype(name) {
            this.subtype = String(name || '').trim();
            this.syncUrl();
        },

        onStatusChange() {
            this.subtype = '';
            this.syncUrl();
        },

        progressTone(pct) {
            const n = Number(pct || 0);
            if (n >= 100) return 'pct-100';
            if (n >= 75) return 'pct-high';
            if (n >= 40) return 'pct-mid';
            if (n > 0) return 'pct-low';
            return 'pct-0';
        },

        searchMatches(card) {
            const needle = String(this.q || '').trim().toLowerCase();
            if (!needle) return true;
            return String(card.search_blob || '').includes(needle);
        },

        summary() {
            const s = {
                documents: 0,
                completed_documents: 0,
                pending_distribution: 0,
                overdue_distribution_docs: 0,
                awaiting_receipt: 0,
                previous_out: 0,
                retrieved: 0,
            };
            const isCompView = this.status === 'completed';
            for (let i = 0; i < this.cards.length; i++) {
                const c = this.cards[i];
                if (c.is_completed) s.completed_documents++;
                if (!isCompView && c.is_completed) continue;
                if (!this.searchMatches(c)) continue;
                const l = c.lead;
                s.documents++;
                s.pending_distribution += Number(l.pending_distribution_count || 0);
                if (l.dist_window && l.dist_window.overdue) s.overdue_distribution_docs++;
                s.awaiting_receipt += Number(l.awaiting_receipt_count || 0);
                s.previous_out += Number(c.old_copy_pending || 0);
                s.retrieved += Number(c.old_copy_retrieved || 0);
            }
            return s;
        },

        statusFilteredCards() {
            const st = String(this.status || 'all').toLowerCase();
            const out = [];
            for (let i = 0; i < this.cards.length; i++) {
                const c = this.cards[i];
                if (st === 'completed') {
                    if (!c.is_completed) continue;
                } else {
                    if (c.is_completed) continue;
                }
                if (!this.searchMatches(c)) continue;
                const l = c.lead;
                let ok = true;
                if (st === 'pending_distribution') ok = Number(l.pending_distribution_count || 0) > 0;
                else if (st === 'overdue_distribution') ok = !!(l.dist_window && l.dist_window.overdue);
                else if (st === 'awaiting') ok = Number(l.awaiting_receipt_count || 0) > 0;
                else if (st === 'overdue_receipt') ok = Number(l.overdue_receipt_count || 0) > 0;
                else if (st === 'previous_out') ok = Number(c.old_copy_pending || 0) > 0;
                if (ok) out.push(c);
            }
            return out;
        },

        groupedByType() {
            const list = this.statusFilteredCards();
            const buckets = {};
            for (let i = 0; i < list.length; i++) {
                const c = list[i];
                const nm = String(c.lead.doc_type_name || '').trim() || 'Unclassified';
                if (!buckets[nm]) buckets[nm] = [];
                buckets[nm].push(c);
            }
            const names = Object.keys(buckets).sort((a, b) => {
                const ia = this.preferredTypes.indexOf(a);
                const ib = this.preferredTypes.indexOf(b);
                const ra = ia === -1 ? 100 : ia;
                const rb = ib === -1 ? 100 : ib;
                if (ra !== rb) return ra - rb;
                return a.localeCompare(b, undefined, { sensitivity: 'base' });
            });
            return names.map(name => {
                const rows = buckets[name].slice().sort((a, b) => {
                    const oa = ((a.lead.dist_window && a.lead.dist_window.overdue) || Number(a.lead.overdue_receipt_count || 0) > 0) ? 0 : 1;
                    const ob = ((b.lead.dist_window && b.lead.dist_window.overdue) || Number(b.lead.overdue_receipt_count || 0) > 0) ? 0 : 1;
                    if (oa !== ob) return oa - ob;
                    return String(a.lead.doc_no || '').localeCompare(String(b.lead.doc_no || ''), undefined, { numeric: true, sensitivity: 'base' });
                });
                return { name, rows };
            });
        },

        typeOptions() {
            return this.groupedByType().map(g => ({ name: g.name, count: g.rows.length }));
        },

        totalActiveInView() {
            return this.statusFilteredCards().length;
        },

        typeFilteredGroups() {
            const all = this.groupedByType();
            const sel = String(this.type || '').trim().toLowerCase();
            if (!sel) return all;
            const matched = all.filter(g => g.name.toLowerCase() === sel);
            return matched.length ? matched : all;
        },

        subtypeOptions() {
            const counts = {};
            this.typeFilteredGroups().forEach(g => {
                g.rows.forEach(c => {
                    const st = String(c.lead.sub_type_name || '').trim();
                    if (st) counts[st] = (counts[st] || 0) + 1;
                });
            });
            return Object.keys(counts)
                .sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }))
                .map(name => ({ name, count: counts[name] }));
        },

        visibleGroups() {
            const groups = this.typeFilteredGroups();
            const selSub = String(this.subtype || '').trim().toLowerCase();
            if (!selSub) return groups;
            const out = [];
            groups.forEach(g => {
                const matched = g.rows.filter(c => String(c.lead.sub_type_name || '').trim().toLowerCase() === selSub);
                if (matched.length) out.push({ name: g.name, rows: matched });
            });
            return out.length ? out : groups;
        },

        /* ── Instant Modal Controls ── */
        openModal(requestId) {
            this.openId = Number(requestId) || null;
            this.modalFilter = 'all';
            this.selected = [];
        },

        closeModal() {
            this.openId = null;
            this.selected = [];
        },

        openCard() {
            if (!this.openId) return null;
            const id = Number(this.openId);
            for (let i = 0; i < this.cards.length; i++) {
                if (Number(this.cards[i].lead.request_id) === id) return this.cards[i];
            }
            return null;
        },

        modalOffices() {
            const c = this.openCard();
            return c && Array.isArray(c.lead.unified_offices) ? c.lead.unified_offices : [];
        },

        modalHasOldCopies() {
            const c = this.openCard();
            return c ? Number(c.lead.old_copy_total || 0) > 0 : false;
        },

        modalPendingCount() {
            const hasOld = this.modalHasOldCopies();
            let cnt = 0;
            this.modalOffices().forEach(o => {
                if (!o.distributed || (hasOld && o.old_copy === 'pending')) cnt++;
            });
            return cnt;
        },

        modalOldRetPct() {
            const c = this.openCard();
            if (!c) return 0;
            const tot = Number(c.lead.old_copy_total || 0);
            const ret = Number(c.lead.old_copy_retrieved || 0);
            return tot > 0 ? Math.round((ret / tot) * 100) : 0;
        },

        setModalFilter(f) {
            this.modalFilter = f;
            this.selected = [];
        },

        officeMatches(o) {
            if (this.modalFilter === 'all') return true;
            if (this.modalFilter === 'pending') return !o.distributed || o.old_copy === 'pending';
            if (this.modalFilter === 'day1') return Number(o.dist_day) === 1;
            if (this.modalFilter === 'day2') return Number(o.dist_day) === 2;
            if (this.modalFilter === 'day3') return Number(o.dist_day) === 3;
            if (this.modalFilter === 'day4plus') return Number(o.dist_day) >= 4;
            if (this.modalFilter === 'overdue_receipt') return !!o.receipt_overdue && !o.received;
            if (this.modalFilter === 'received') return !!o.received;
            if (this.modalFilter === 'retrieved') return o.old_copy === 'retrieved';
            return true;
        },

        officeSelectable(o) {
            if (this.modalFilter === 'retrieved') return false;
            return !o.distributed || o.old_copy === 'pending';
        },

        visibleModalOffices() {
            const matched = this.modalOffices().filter(o => this.officeMatches(o));
            return matched.slice().sort((a, b) => {
                const da = a.distributed ? 1 : 0;
                const db = b.distributed ? 1 : 0;
                if (da !== db) return da - db;
                return String(a.office_name || '').localeCompare(String(b.office_name || ''), undefined, { sensitivity: 'base' });
            });
        },

        visibleSelectableIds() {
            return this.visibleModalOffices().filter(o => this.officeSelectable(o)).map(o => Number(o.office_id));
        },

        selectedDistIds() {
            if (!this.selected.length || this.modalFilter === 'retrieved') return [];
            const sel = new Set(this.selected);
            return this.visibleModalOffices()
                .filter(o => sel.has(Number(o.office_id)) && !o.distributed)
                .map(o => Number(o.office_id));
        },

        selectedRetIds() {
            if (!this.selected.length || this.modalFilter === 'retrieved') return [];
            const sel = new Set(this.selected);
            return this.visibleModalOffices()
                .filter(o => sel.has(Number(o.office_id)) && o.old_copy === 'pending')
                .map(o => Number(o.office_id));
        },

        allVisibleSelected() {
            const ids = this.visibleSelectableIds();
            return ids.length > 0 && ids.every(id => this.selected.includes(id));
        },

        toggleAllVisible() {
            const ids = this.visibleSelectableIds();
            if (this.allVisibleSelected()) {
                this.selected = this.selected.filter(id => !ids.includes(id));
            } else {
                this.selected = Array.from(new Set([...this.selected, ...ids]));
            }
        },

        toggleOne(id) {
            id = Number(id);
            if (this.selected.includes(id)) {
                this.selected = this.selected.filter(x => x !== id);
            } else {
                this.selected = [...this.selected, id];
            }
        },

        submitDistBatch() {
            const c = this.openCard();
            const ids = this.selectedDistIds();
            if (!c || !ids.length) return;
            this.selected = this.selected.filter(id => !ids.includes(id));
            if (!this.workingHoursRestricted) {
                this.applyOptimisticDistributed(c, ids);
            }
            this.pendingSaves++;
            $wire.markDistributedBatch(Number(c.lead.request_id), ids, this.actionDate)
                .finally(() => {
                    this.pendingSaves = Math.max(0, this.pendingSaves - 1);
                    if (this.pendingSaves === 0) {
                        this.$nextTick(() => this.fetchBoard(true));
                    }
                });
        },

        submitRetBatch() {
            const c = this.openCard();
            const ids = this.selectedRetIds();
            if (!c || !ids.length) return;
            this.selected = this.selected.filter(id => !ids.includes(id));
            if (!this.workingHoursRestricted) {
                this.applyOptimisticRetrieved(c, ids);
            }
            this.pendingSaves++;
            $wire.markRetrievedBatch(Number(c.lead.request_id), c.lead.old_request_ids || [], ids, this.actionDate)
                .finally(() => {
                    this.pendingSaves = Math.max(0, this.pendingSaves - 1);
                    if (this.pendingSaves === 0) {
                        this.$nextTick(() => this.fetchBoard(true));
                    }
                });
        },

        markOneDistributed(officeId) {
            const c = this.openCard();
            if (!c) return;
            officeId = Number(officeId);
            this.selected = this.selected.filter(id => id !== officeId);
            if (!this.workingHoursRestricted) {
                this.applyOptimisticDistributed(c, [officeId]);
            }
            this.pendingSaves++;
            $wire.markDistributedBatch(Number(c.lead.request_id), [officeId], this.actionDate)
                .finally(() => {
                    this.pendingSaves = Math.max(0, this.pendingSaves - 1);
                    if (this.pendingSaves === 0) {
                        this.$nextTick(() => this.fetchBoard(true));
                    }
                });
        },

        markOneRetrieved(officeId, reqIds) {
            const c = this.openCard();
            if (!c) return;
            officeId = Number(officeId);
            this.selected = this.selected.filter(id => id !== officeId);
            if (!this.workingHoursRestricted) {
                this.applyOptimisticRetrieved(c, [officeId]);
            }
            this.pendingSaves++;
            $wire.markRetrievedBatch(Number(c.lead.request_id), Array.isArray(reqIds) && reqIds.length ? reqIds : (c.lead.old_request_ids || []), [officeId], this.actionDate)
                .finally(() => {
                    this.pendingSaves = Math.max(0, this.pendingSaves - 1);
                    if (this.pendingSaves === 0) {
                        this.$nextTick(() => this.fetchBoard(true));
                    }
                });
        }
    }"
    @keydown.escape.window="if (openId !== null) closeModal()"
>
    <header class="rpt-hdr">
        <div class="rpt-hdr-copy">
            <div class="rpt-crumb">Document Control System / Monitoring / <span>Distribution &amp; Retrieval</span></div>
            <h1>Distribution &amp; Retrieval</h1>
        </div>
    </header>

    <template x-if="loadError">
        <div class="drt-error is-error" role="alert">
            <strong>Unable to load board</strong>
            <p x-text="loadError"></p>
        </div>
    </template>

    <div>
    {{-- KPI Summary Strip --}}
    <div class="mon-kpi-strip drt-kpi-strip">
        <div class="mon-kpi-card is-syllabi">
            <div class="mon-kpi-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Active Documents</span>
                <div class="mon-kpi-row">
                    <template x-if="loading">
                        <span class="ofi-ghost-bar" style="width:44px;height:24px;"></span>
                    </template>
                    <template x-if="!loading">
                        <span class="mon-kpi-val" x-text="summary().documents">0</span>
                    </template>
                    <template x-if="!loading && summary().completed_documents > 0">
                        <span class="mon-kpi-pct" x-text="summary().completed_documents + ' completed'"></span>
                    </template>
                </div>
                <span class="mon-kpi-sub">Clears automatically once all offices receive &amp; return old copies</span>
            </div>
        </div>

        <div class="mon-kpi-card is-lacking">
            <div class="mon-kpi-icon"><i class="fa-solid fa-file-export" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Pending Distribution</span>
                <div class="mon-kpi-row">
                    <template x-if="loading">
                        <span class="ofi-ghost-bar" style="width:44px;height:24px;"></span>
                    </template>
                    <template x-if="!loading">
                        <span class="mon-kpi-val" x-text="summary().pending_distribution">0</span>
                    </template>
                    <template x-if="!loading && summary().overdue_distribution_docs > 0">
                        <span class="drt-kpi-alert" x-text="summary().overdue_distribution_docs + ' overdue'"></span>
                    </template>
                </div>
                <span class="mon-kpi-sub">3 working days allowed starting from 1st batch handover</span>
            </div>
        </div>

        <div class="mon-kpi-card is-tos">
            <div class="mon-kpi-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Awaiting Office Receipt</span>
                <div class="mon-kpi-row">
                    <template x-if="loading">
                        <span class="ofi-ghost-bar" style="width:44px;height:24px;"></span>
                    </template>
                    <template x-if="!loading">
                        <span class="mon-kpi-val" x-text="summary().awaiting_receipt">0</span>
                    </template>
                </div>
                <span class="mon-kpi-sub">Distributed copies waiting for office receipt confirmation</span>
            </div>
        </div>

        <div class="mon-kpi-card is-complete">
            <div class="mon-kpi-icon"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Old Copies to Retrieve</span>
                <div class="mon-kpi-row">
                    <template x-if="loading">
                        <span class="ofi-ghost-bar" style="width:44px;height:24px;"></span>
                    </template>
                    <template x-if="!loading">
                        <span class="mon-kpi-val" x-text="summary().previous_out">0</span>
                    </template>
                    <template x-if="!loading && summary().retrieved > 0">
                        <span class="mon-kpi-pct" x-text="summary().retrieved + ' returned'"></span>
                    </template>
                </div>
                <span class="mon-kpi-sub">Obsolete copies from revised documents pending return</span>
            </div>
        </div>
    </div>

    {{-- Instant Document Type + Subtype Pills & Status/Search Bar --}}
    <section class="rpt-inline-filters drt-filters">
        <template x-if="!loading && typeOptions().length > 0">
            <div class="drt-inline-nav">
                <div class="drt-type-pills" role="tablist" aria-label="Document types">
                    <button
                        type="button"
                        class="drt-type-pill"
                        :class="{ 'is-active': type === '' }"
                        @click="setType('')"
                    >
                        All Types <span class="drt-pill-cnt" x-text="totalActiveInView()"></span>
                    </button>
                    <template x-for="option in typeOptions()" :key="option.name">
                        <button
                            type="button"
                            class="drt-type-pill"
                            :class="{ 'is-active': type.toLowerCase() === option.name.toLowerCase() }"
                            @click="setType(option.name)"
                        >
                            <span x-text="option.name"></span>
                            <span class="drt-pill-cnt" x-text="option.count"></span>
                        </button>
                    </template>
                </div>

                <template x-if="subtypeOptions().length > 0">
                    <div class="drt-subtype-pills" role="tablist" aria-label="Document subtypes">
                        <span class="drt-sub-label">Subtype:</span>
                        <button
                            type="button"
                            class="drt-subtype-pill"
                            :class="{ 'is-active': subtype === '' }"
                            @click="setSubtype('')"
                        >
                            All
                        </button>
                        <template x-for="subOpt in subtypeOptions()" :key="subOpt.name">
                            <button
                                type="button"
                                class="drt-subtype-pill"
                                :class="{ 'is-active': subtype.toLowerCase() === subOpt.name.toLowerCase() }"
                                @click="setSubtype(subOpt.name)"
                            >
                                <span x-text="subOpt.name"></span>
                                <span class="drt-pill-cnt" x-text="subOpt.count"></span>
                            </button>
                        </template>
                    </div>
                </template>
            </div>
        </template>

        <div class="rpt-inline-filters-grid drt-filters-grid-2">
            <div class="rpt-filter-group">
                <label for="drtStatus">Status</label>
                <select id="drtStatus" x-model="status" @change="onStatusChange()">
                    <option value="all">All Active</option>
                    <option value="pending_distribution">For Distribution</option>
                    <option value="overdue_distribution">Overdue Distribution (&gt; 3 Working Days)</option>
                    <option value="awaiting">Waiting Office Receipt</option>
                    <option value="previous_out">For Retrieval (Old Copies)</option>
                    <option value="completed" x-text="'Completed (' + summary().completed_documents + ')'">Completed</option>
                </select>
            </div>
            <div class="rpt-filter-group">
                <label for="drtSearch">Search</label>
                <input id="drtSearch" type="search" x-model="q" @input="syncUrl()" placeholder="Document no., title, keywords, or office">
            </div>
        </div>
    </section>

    <template x-if="loading">
        <section class="rpt-results" aria-hidden="true">
            <div class="rpt-results-head">
                <div class="rpt-results-meta">
                    <span class="ofi-ghost-bar" style="width:140px;height:15px;"></span>
                    <span class="ofi-ghost-bar" style="width:82px;height:18px;border-radius:999px;"></span>
                </div>
            </div>
            <div class="rpt-table-scroll">
                <table class="rpt-table drt-board drt-board-v3">
                    <colgroup>
                        <col class="drt-col-no">
                        <col class="drt-col-title">
                        <col class="drt-col-rev">
                        <col class="drt-col-prog">
                        <col class="drt-col-prog">
                        <col class="drt-col-act">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Document No.</th>
                            <th>Title</th>
                            <th>Rev</th>
                            <th>Distributed</th>
                            <th>Office Receipt</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody class="ofi-ghost-tbody">
                        @for($gr = 0; $gr < 6; $gr++)
                            <tr class="ofi-ghost-row">
                                <td><span class="ofi-ghost-bar" style="width:116px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '74%' : '58%' }};"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:36px;height:20px;border-radius:999px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:84%;height:14px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:84%;height:14px;"></span></td>
                                <td style="text-align:right;"><span class="ofi-ghost-bar" style="width:78px;height:28px;border-radius:7px;"></span></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </section>
    </template>

    <template x-if="!loading">
        <div>
        <template x-for="group in visibleGroups()" :key="group.name">
        <section class="rpt-results">
            <div class="rpt-results-head">
                <div class="rpt-results-meta">
                    <h3 x-text="group.name"></h3>
                    <span class="rpt-results-count" x-text="group.rows.length + (group.rows.length === 1 ? ' document' : ' documents')"></span>
                </div>
            </div>
            <div class="rpt-table-scroll">
                <table class="rpt-table drt-board drt-board-v3">
                    <colgroup>
                        <col class="drt-col-no">
                        <col class="drt-col-title">
                        <col class="drt-col-rev">
                        <col class="drt-col-prog">
                        <col class="drt-col-prog">
                        <col class="drt-col-act">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Document No.</th>
                            <th>Title</th>
                            <th>Rev</th>
                            <th>Distributed</th>
                            <th>Office Receipt</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="card in group.rows" :key="card.lead.request_id">
                            <tr class="drt-doc" :class="{ 'is-completed-row': card.is_completed }">
                                <td class="drt-clip">
                                    <strong x-text="card.lead.doc_no"></strong>
                                </td>
                                <td class="drt-title">
                                    <div class="drt-title-wrap">
                                        <span class="drt-title-text" x-text="card.lead.doc_title !== '' ? card.lead.doc_title : 'Untitled'"></span>
                                        <template x-if="card.is_completed || card.old_copy_total > 0">
                                            <div class="drt-title-meta">
                                                <template x-if="card.old_copy_total > 0 && card.old_copy_pending > 0">
                                                    <span class="drt-pill is-warn" x-text="card.old_copy_retrieved + '/' + card.old_copy_total + ' old copies retrieved · ' + card.old_copy_pending + ' pending'"></span>
                                                </template>
                                                <template x-if="card.old_copy_total > 0 && card.old_copy_pending === 0">
                                                    <span class="drt-pill is-ok" x-text="card.old_copy_retrieved + '/' + card.old_copy_total + ' old copies retrieved'"></span>
                                                </template>
                                                <template x-if="card.is_completed">
                                                    <span class="drt-pill is-ok">Completed</span>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                                <td><span class="drt-rev-chip" x-text="'Rev ' + card.lead.revise_no"></span></td>
                                <td>
                                    <div class="drt-prog-cell">
                                        <div class="drt-prog-top">
                                            <span class="drt-prog-frac" x-text="card.lead.distributed_count + '/' + card.lead.total_offices"></span>
                                            <span class="drt-prog-pct" x-text="card.lead.distributed_pct + '%'"></span>
                                        </div>
                                        <div class="drt-prog-bar" :class="{ 'is-empty': card.lead.distributed_pct === 0 }">
                                            <span :class="'is-' + progressTone(card.lead.distributed_pct)" :style="'width:' + (card.lead.distributed_pct === 0 ? 100 : card.lead.distributed_pct) + '%'"></span>
                                        </div>
                                        <span class="drt-pill" :class="'is-' + (card.lead.dist_window.tone || 'muted')" x-text="card.lead.dist_window.label || ''"></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="drt-prog-cell">
                                        <div class="drt-prog-top">
                                            <span class="drt-prog-frac" x-text="card.lead.received_count + '/' + card.lead.total_offices"></span>
                                            <span class="drt-prog-pct" x-text="card.lead.received_pct + '%'"></span>
                                        </div>
                                        <div class="drt-prog-bar" :class="{ 'is-empty': card.lead.received_pct === 0 }">
                                            <span :class="'is-' + progressTone(card.lead.received_pct)" :style="'width:' + (card.lead.received_pct === 0 ? 100 : card.lead.received_pct) + '%'"></span>
                                        </div>
                                        <template x-if="card.lead.received_count >= card.lead.total_offices && card.lead.total_offices > 0">
                                            <span class="drt-pill is-ok">All received</span>
                                        </template>
                                        <template x-if="!(card.lead.received_count >= card.lead.total_offices && card.lead.total_offices > 0) && card.lead.distributed_count > card.lead.received_count">
                                            <span class="drt-pill is-info" x-text="(card.lead.distributed_count - card.lead.received_count) + ' waiting receipt'"></span>
                                        </template>
                                        <template x-if="!(card.lead.received_count >= card.lead.total_offices && card.lead.total_offices > 0) && !(card.lead.distributed_count > card.lead.received_count)">
                                            <span class="drt-pill is-muted">Waiting handover</span>
                                        </template>
                                    </div>
                                </td>
                                <td class="drt-act-cell">
                                    <button type="button" class="drt-offices-btn is-primary" @click="openModal(card.lead.request_id)">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>
    </template>

    <template x-if="!loading && visibleGroups().length === 0">
        <section class="rpt-results drt-empty">
            <p x-text="(status === 'all' && String(q || '').trim() === '') ? 'All distributed documents have been received by their offices and all old copies retrieved.' : 'No documents match this filter.'"></p>
        </section>
    </template>
        </div>
    </template>
    </div>

    {{-- Instant Unified Rev N Distribution & Retrieval Modal --}}
    <template x-teleport="body">
        <div
            class="drt-modal"
            x-show="openCard() !== null"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="drtModalTitle"
        >
            <div class="drt-modal-backdrop" @click="closeModal()" aria-hidden="true"></div>
            <template x-if="openCard() !== null">
                <div class="drt-modal-dialog drt-modal-wide drt-modal-fixed">
                    <header class="drt-modal-hdr">
                        <div class="drt-modal-hdr-left">
                            <div class="drt-modal-title-row">
                                <h2 id="drtModalTitle" x-text="openCard().lead.doc_no"></h2>
                                <span class="drt-rev-chip" x-text="'Rev ' + openCard().lead.revise_no"></span>
                                <span class="drt-pill" :class="'is-' + (openCard().lead.dist_window.tone || 'muted')" x-text="openCard().lead.dist_window.label || ''"></span>
                                <template x-if="modalHasOldCopies() && openCard().lead.old_copy_pending > 0">
                                    <span class="drt-pill is-warn" x-text="openCard().lead.old_copy_pending + ' old ' + (openCard().lead.old_copy_pending === 1 ? 'copy' : 'copies') + ' to retrieve'"></span>
                                </template>
                            </div>
                            <p x-text="openCard().lead.doc_title !== '' ? openCard().lead.doc_title : 'Untitled'"></p>
                        </div>
                        <button type="button" class="drt-modal-close-btn" @click="closeModal()" aria-label="Close modal">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </header>

                    {{-- Unified Progress Summary --}}
                    <div class="drt-modal-summary">
                        <div class="drt-modal-stat">
                            <div class="drt-prog-top">
                                <span x-text="'Distributed (Rev ' + openCard().lead.revise_no + ')'"></span>
                                <strong x-text="openCard().lead.distributed_count + '/' + openCard().lead.total_offices + ' (' + openCard().lead.distributed_pct + '%)'"></strong>
                            </div>
                            <div class="drt-prog-bar" :class="{ 'is-empty': openCard().lead.distributed_pct === 0 }">
                                <span :class="'is-' + progressTone(openCard().lead.distributed_pct)" :style="'width:' + (openCard().lead.distributed_pct === 0 ? 100 : openCard().lead.distributed_pct) + '%'"></span>
                            </div>
                            <small x-text="openCard().lead.first_dist_date ? ('Day 1 started ' + openCard().lead.first_dist_date + (openCard().lead.dist_window.due_date ? ' · 3-day target: ' + openCard().lead.dist_window.due_date : '')) : 'Day 1 starts when you distribute the first batch'"></small>
                        </div>

                        <div class="drt-modal-stat">
                            <div class="drt-prog-top">
                                <span>Received by Offices</span>
                                <strong x-text="openCard().lead.received_count + '/' + openCard().lead.total_offices + ' (' + openCard().lead.received_pct + '%)'"></strong>
                            </div>
                            <div class="drt-prog-bar" :class="{ 'is-empty': openCard().lead.received_pct === 0 }">
                                <span :class="'is-' + progressTone(openCard().lead.received_pct)" :style="'width:' + (openCard().lead.received_pct === 0 ? 100 : openCard().lead.received_pct) + '%'"></span>
                            </div>
                            <small x-text="(openCard().lead.received_count >= openCard().lead.total_offices && openCard().lead.total_offices > 0) ? 'All offices confirmed receipt' : 'Waiting for offices to confirm receipt in Office Intake'"></small>
                        </div>

                        <template x-if="modalHasOldCopies()">
                            <div class="drt-modal-stat">
                                <div class="drt-prog-top">
                                    <span>Old Copies Retrieved</span>
                                    <strong x-text="openCard().lead.old_copy_retrieved + '/' + openCard().lead.old_copy_total + ' (' + modalOldRetPct() + '%)'"></strong>
                                </div>
                                <div class="drt-prog-bar" :class="{ 'is-empty': modalOldRetPct() === 0 }">
                                    <span :class="'is-' + progressTone(modalOldRetPct())" :style="'width:' + (modalOldRetPct() === 0 ? 100 : modalOldRetPct()) + '%'"></span>
                                </div>
                                <small x-text="openCard().lead.old_copy_pending === 0 ? 'All previous copies returned — synced with Registration' : (openCard().lead.old_copy_pending + ' pending return — updates Rev ' + openCard().lead.revise_no + ' Registration Retrieval automatically')"></small>
                            </div>
                        </template>
                    </div>

                    {{-- Filter Pills + Instant Batch Action Toolbar --}}
                    <div class="drt-checklist-bar">
                        <div class="drt-filter-pills">
                            <button type="button" :class="{ 'is-active': modalFilter === 'all' }" @click="setModalFilter('all')" x-text="'All (' + modalOffices().length + ')'"></button>
                            <button type="button" :class="{ 'is-active': modalFilter === 'pending' }" @click="setModalFilter('pending')" x-text="'Pending (' + modalPendingCount() + ')'"></button>
                            <template x-if="openCard().lead.day_counts.day1 > 0">
                                <button type="button" :class="{ 'is-active': modalFilter === 'day1' }" @click="setModalFilter('day1')" x-text="'Day 1 (' + openCard().lead.day_counts.day1 + ')'"></button>
                            </template>
                            <template x-if="openCard().lead.day_counts.day2 > 0">
                                <button type="button" :class="{ 'is-active': modalFilter === 'day2' }" @click="setModalFilter('day2')" x-text="'Day 2 (' + openCard().lead.day_counts.day2 + ')'"></button>
                            </template>
                            <template x-if="openCard().lead.day_counts.day3 > 0">
                                <button type="button" :class="{ 'is-active': modalFilter === 'day3' }" @click="setModalFilter('day3')" x-text="'Day 3 (' + openCard().lead.day_counts.day3 + ')'"></button>
                            </template>
                            <template x-if="openCard().lead.day_counts.day4plus > 0">
                                <button type="button" :class="{ 'is-active': modalFilter === 'day4plus' }" @click="setModalFilter('day4plus')" x-text="'Day 4+ (' + openCard().lead.day_counts.day4plus + ')'"></button>
                            </template>
                            <button type="button" :class="{ 'is-active': modalFilter === 'received' }" @click="setModalFilter('received')" x-text="'Received (' + openCard().lead.received_count + ')'"></button>
                            <template x-if="modalHasOldCopies() && openCard().lead.old_copy_retrieved > 0">
                                <button type="button" :class="{ 'is-active': modalFilter === 'retrieved' }" @click="setModalFilter('retrieved')" x-text="'Retrieved (' + openCard().lead.old_copy_retrieved + ')'"></button>
                            </template>
                        </div>

                        <div class="drt-batch-controls">
                            <input type="date" class="drt-date-input" x-model="actionDate" aria-label="Action date">
                            <button
                                type="button"
                                class="drt-batch-btn"
                                :disabled="busy || selectedDistIds().length === 0"
                                @click="submitDistBatch()"
                            >
                                Mark Distributed (<span x-text="selectedDistIds().length"></span>)
                            </button>
                            <template x-if="modalHasOldCopies()">
                                <button
                                    type="button"
                                    class="drt-batch-btn is-warn"
                                    :disabled="busy || selectedRetIds().length === 0"
                                    @click="submitRetBatch()"
                                >
                                    Mark Retrieved (<span x-text="selectedRetIds().length"></span>)
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- Unified Office Checklist Table --}}
                    <div class="drt-modal-table drt-modal-table-flex">
                        <table class="rpt-table drt-office-board drt-office-board-v2">
                            <thead>
                                <tr>
                                    <th class="drt-col-chk">
                                        <span
                                            class="drt-chk-done-hdr"
                                            x-show="visibleSelectableIds().length === 0 && visibleModalOffices().length > 0"
                                            x-cloak
                                            title="All visible offices completed"
                                        >✓</span>
                                        <input
                                            type="checkbox"
                                            x-show="visibleSelectableIds().length > 0 || visibleModalOffices().length === 0"
                                            :checked="allVisibleSelected()"
                                            :disabled="visibleSelectableIds().length === 0"
                                            @change="toggleAllVisible()"
                                            title="Select all pending visible offices"
                                        >
                                    </th>
                                    <th class="drt-th-center">Office</th>
                                    <th class="drt-th-center" style="width: 4.8rem;">Copies</th>
                                    <th class="drt-th-center" style="width: 14rem;">Distributed</th>
                                    <th class="drt-th-center" style="width: 15rem;">Office Receipt</th>
                                    <template x-if="modalHasOldCopies()">
                                        <th class="drt-th-center" style="width: 13rem;">Retrieval (Old Copy)</th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="office in visibleModalOffices()" :key="office.office_id">
                                    <tr
                                        @click="if (officeSelectable(office)) toggleOne(office.office_id)"
                                        :class="{
                                            'is-selectable-row': officeSelectable(office),
                                            'is-selected-row': selected.includes(office.office_id) && officeSelectable(office)
                                        }"
                                    >
                                        <td class="drt-col-chk" @click.stop>
                                            <input
                                                type="checkbox"
                                                x-show="officeSelectable(office)"
                                                :checked="selected.includes(office.office_id)"
                                                @change="toggleOne(office.office_id)"
                                            >
                                            <span
                                                class="drt-chk-done"
                                                x-show="!officeSelectable(office)"
                                                x-cloak
                                                title="Completed"
                                            >✓</span>
                                        </td>
                                        <td class="drt-td-left">
                                            <div class="drt-office-name" x-text="office.office_name"></div>
                                            <template x-if="office.office_code !== ''">
                                                <span class="rpt-na" x-text="office.office_code"></span>
                                            </template>
                                        </td>
                                        <td x-text="office.copies"></td>

                                        <td @click.stop>
                                            <template x-if="office.distributed">
                                                <div class="drt-cell-stack">
                                                    <span
                                                        class="drt-pill"
                                                        :class="office.dist_overdue ? 'is-danger' : 'is-blue'"
                                                        x-text="office.dist_overdue ? ('Overdue · Day ' + Math.max(4, office.dist_day) + ' · ' + (office.distributed_date || 'Distributed')) : ('Day ' + Math.max(1, office.dist_day) + ' · ' + (office.distributed_date || 'Distributed'))"
                                                    ></span>
                                                    <template x-if="office.distributed_by !== ''">
                                                        <span class="drt-meta-sub" x-text="'by ' + office.distributed_by"></span>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="!office.distributed">
                                                <div class="drt-cell-stack">
                                                    <template x-if="office.dist_overdue">
                                                        <span class="drt-pill is-danger" x-text="'Overdue · ' + office.dist_overdue_days + ' working ' + (office.dist_overdue_days === 1 ? 'day' : 'days')"></span>
                                                    </template>
                                                    <template x-if="!office.dist_overdue">
                                                        <span class="drt-pill is-muted">Pending</span>
                                                    </template>
                                                    <button
                                                        type="button"
                                                        class="drt-btn-inline"
                                                        :disabled="busy"
                                                        @click="markOneDistributed(office.office_id)"
                                                    >
                                                        <i class="fa-solid fa-check" aria-hidden="true"></i> Mark Distributed
                                                    </button>
                                                </div>
                                            </template>
                                        </td>

                                        <td>
                                            <template x-if="office.received">
                                                <div class="drt-cell-stack">
                                                    <span class="drt-pill is-ok">Received</span>
                                                    <template x-if="office.received_at !== ''">
                                                        <span class="drt-meta-sub" x-text="office.received_at"></span>
                                                    </template>
                                                    <template x-if="office.received_by !== ''">
                                                        <span class="drt-meta-sub" x-text="'by ' + office.received_by"></span>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="!office.received && office.distributed">
                                                <div class="drt-cell-stack">
                                                    <span class="drt-pill is-info">Waiting receipt</span>
                                                </div>
                                            </template>
                                            <template x-if="!office.received && !office.distributed">
                                                <span class="drt-meta-sub">Not handed over yet</span>
                                            </template>
                                        </td>

                                        <template x-if="modalHasOldCopies()">
                                            <td @click.stop>
                                                <template x-if="office.old_copy === 'pending'">
                                                    <div class="drt-cell-stack">
                                                        <span class="drt-pill is-warn">Pending return</span>
                                                        <button
                                                            type="button"
                                                            class="drt-btn-inline is-warn"
                                                            :disabled="busy"
                                                            @click="markOneRetrieved(office.office_id, office.old_copy_request_ids)"
                                                        >
                                                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Mark Retrieved
                                                        </button>
                                                    </div>
                                                </template>
                                                <template x-if="office.old_copy === 'retrieved'">
                                                    <div class="drt-cell-stack">
                                                        <span class="drt-pill is-ok">Retrieved</span>
                                                        <template x-if="office.old_copy_retrieved_on !== ''">
                                                            <span class="drt-meta-sub" x-text="office.old_copy_retrieved_on"></span>
                                                        </template>
                                                        <template x-if="office.old_copy_retrieved_by !== ''">
                                                            <span class="drt-meta-sub" x-text="'by ' + office.old_copy_retrieved_by"></span>
                                                        </template>
                                                    </div>
                                                </template>
                                                <template x-if="office.old_copy !== 'pending' && office.old_copy !== 'retrieved'">
                                                    <span class="drt-meta-sub">None</span>
                                                </template>
                                            </td>
                                        </template>
                                    </tr>
                                </template>

                                <template x-if="modalOffices().length === 0">
                                    <tr>
                                        <td :colspan="modalHasOldCopies() ? 6 : 5" class="drt-modal-empty-td">
                                            <div class="drt-modal-empty">
                                                <i class="fa-regular fa-building" aria-hidden="true"></i>
                                                <strong>No offices assigned</strong>
                                                <span>This document does not have any receiving offices listed yet.</span>
                                            </div>
                                        </td>
                                    </tr>
                                </template>

                                <template x-if="modalOffices().length > 0 && visibleModalOffices().length === 0">
                                    <tr>
                                        <td :colspan="modalHasOldCopies() ? 6 : 5" class="drt-modal-empty-td">
                                            <div class="drt-modal-empty">
                                                <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
                                                <strong>No offices in this view</strong>
                                                <span>Switch to another filter tab above to view the remaining offices.</span>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </template>
</div>
