{{--
  DCS PARTIAL: Shared Unified Distribution & Retrieval Modal
  FILE: resources/views/pages/dcs/monitoring/_drt-modal.blade.php
  Used by both Monitoring -> Distribution & Retrieval and DCS Admin Dashboard.
--}}
@php
    $drtInstantMode = ! empty($instantMode);
    $drtPortalKey = $drtInstantMode && ! empty($openCard['lead']['request_id'])
        ? 'drt-modal-portal-' . (int) $openCard['lead']['request_id']
        : 'drt-modal-portal';
@endphp
@teleport('body')
<div wire:key="{{ $drtPortalKey }}">
    @if(! empty($openCard))
        @php
            $open = $openCard['lead'];
            $leadRequestId = (int) ($open['request_id'] ?? 0);
            $oldRequestIds = $open['old_request_ids'] ?? [];
            $hasOldCopies = (int) ($open['old_copy_total'] ?? 0) > 0;
            $openOffices = $open['unified_offices'] ?? ($open['offices'] ?? []);

            $openTotal = (int) ($open['total_offices'] ?? 0);
            $openDist = (int) ($open['distributed_count'] ?? 0);
            $openDistPct = (int) ($open['distributed_pct'] ?? 0);
            $openRecv = (int) ($open['received_count'] ?? 0);
            $openRecvPct = (int) ($open['received_pct'] ?? 0);
            $openWin = $open['dist_window'] ?? ['label' => '', 'tone' => 'muted', 'due_date' => ''];
            $openDays = $open['day_counts'] ?? ['day1' => 0, 'day2' => 0, 'day3' => 0, 'day4plus' => 0, 'pending' => 0];
            $openOverRecv = (int) ($open['overdue_receipt_count'] ?? 0);

            $oldTotal = (int) ($open['old_copy_total'] ?? 0);
            $oldRet = (int) ($open['old_copy_retrieved'] ?? 0);
            $oldPend = (int) ($open['old_copy_pending'] ?? 0);
            $oldRetPct = $oldTotal > 0 ? (int) round(($oldRet / $oldTotal) * 100) : 0;

            $colCount = $hasOldCopies ? 6 : 5;
            $pendingCombinedCount = 0;
            foreach ($openOffices as $oo) {
                $ooDist = ! empty($oo['distributed']);
                $ooOld = (string) ($oo['old_copy'] ?? 'none');
                if (! $ooDist || ($hasOldCopies && $ooOld === 'pending')) {
                    $pendingCombinedCount++;
                }
            }
        @endphp
        <div
            class="drt-modal"
            wire:key="drt-modal-{{ $leadRequestId }}"
            @if($drtInstantMode)
                x-show="isInstantVisible"
                x-cloak
                @dcs-drt-instant-open.window="isInstantVisible = ($event.detail === {{ $leadRequestId }})"
            @else
                wire:keydown.escape.window="closeRevision"
            @endif
            role="dialog"
            aria-modal="true"
            aria-labelledby="drtModalTitle"
            x-data="{
                isInstantVisible: false,
                filter: 'all',
                selected: [],
                version: 0,
                lastSig: '',
                actionDate: @js(($actionDate ?? '') ?: now('Asia/Manila')->format('Y-m-d')),
                requestId: @js($leadRequestId),
                oldRequestIds: @js($oldRequestIds),
                stateBucket() {
                    window.__drtModalState = window.__drtModalState || {};
                    const k = String(this.requestId || 0);
                    if (!window.__drtModalState[k]) {
                        window.__drtModalState[k] = {
                            filter: 'all',
                            selected: [],
                            actionDate: this.actionDate,
                        };
                    }
                    return window.__drtModalState[k];
                },
                persistState() {
                    const b = this.stateBucket();
                    b.filter = this.filter;
                    b.selected = [...this.selected];
                    b.actionDate = this.actionDate;
                },
                clearPersistedState() {
                    if (window.__drtModalState) {
                        delete window.__drtModalState[String(this.requestId || 0)];
                    }
                },
                init() {
                    const b = this.stateBucket();
                    this.filter = b.filter || 'all';
                    this.selected = Array.isArray(b.selected) ? [...b.selected] : [];
                    if (b.actionDate) this.actionDate = b.actionDate;
                    this.$nextTick(() => {
                        this.version++;
                    });
                },
                setFilter(f) {
                    this.filter = f;
                    this.selected = [];
                    this.persistState();
                    this.version++;
                },
                syncAfterMorph(sig) {
                    if (this.lastSig !== sig) {
                        this.lastSig = sig;
                        this.$nextTick(() => {
                            const b = this.stateBucket();
                            if (this.selected.length === 0 && Array.isArray(b.selected) && b.selected.length > 0) {
                                this.selected = [...b.selected];
                            }
                            this.version++;
                            const validIds = new Set(this.visibleSelectableIds());
                            this.selected = this.selected.filter(id => validIds.has(id));
                            this.persistState();
                        });
                    }
                },
                rowMatches(el) {
                    void this.version;
                    if (!el) return true;
                    if (this.filter === 'all') return true;
                    const dist = el.dataset.distributed === '1';
                    const day = parseInt(el.dataset.distDay || '0', 10);
                    const recv = el.dataset.received === '1';
                    const over = el.dataset.overdue === '1';
                    const oldCopy = el.dataset.oldCopy || 'none';
                    if (this.filter === 'pending') return !dist || oldCopy === 'pending';
                    if (this.filter === 'day1') return day === 1;
                    if (this.filter === 'day2') return day === 2;
                    if (this.filter === 'day3') return day === 3;
                    if (this.filter === 'day4plus') return day >= 4;
                    if (this.filter === 'overdue_receipt') return over && !recv;
                    if (this.filter === 'received') return recv;
                    if (this.filter === 'retrieved') return oldCopy === 'retrieved';
                    return true;
                },
                rowSelectable(el) {
                    void this.version;
                    if (!el) return false;
                    const needsDist = el.dataset.distributed !== '1';
                    const needsRet = el.dataset.oldCopy === 'pending';
                    if (this.filter === 'retrieved') return false;
                    return needsDist || needsRet;
                },
                visibleRowCount() {
                    void this.version;
                    const tbody = this.$refs.tbody;
                    if (!tbody) return 1;
                    let count = 0;
                    tbody.querySelectorAll('tr[data-office-id]').forEach(tr => {
                        if (this.rowMatches(tr)) count++;
                    });
                    return count;
                },
                visibleSelectableIds() {
                    void this.version;
                    const tbody = this.$refs.tbody;
                    if (!tbody) return [];
                    const ids = [];
                    tbody.querySelectorAll('tr[data-office-id]').forEach(tr => {
                        if (this.rowMatches(tr) && this.rowSelectable(tr)) {
                            ids.push(parseInt(tr.dataset.officeId, 10));
                        }
                    });
                    return ids;
                },
                selectedDistIds() {
                    void this.version;
                    const sel = this.selected;
                    if (!sel.length || this.filter === 'retrieved') return [];
                    const tbody = this.$refs.tbody;
                    if (!tbody) return [];
                    const ids = [];
                    tbody.querySelectorAll('tr[data-office-id]').forEach(tr => {
                        const id = parseInt(tr.dataset.officeId, 10);
                        if (sel.includes(id) && this.rowMatches(tr) && tr.dataset.distributed !== '1') {
                            ids.push(id);
                        }
                    });
                    return ids;
                },
                selectedRetIds() {
                    void this.version;
                    const sel = this.selected;
                    if (!sel.length || this.filter === 'retrieved') return [];
                    const tbody = this.$refs.tbody;
                    if (!tbody) return [];
                    const ids = [];
                    tbody.querySelectorAll('tr[data-office-id]').forEach(tr => {
                        const id = parseInt(tr.dataset.officeId, 10);
                        if (sel.includes(id) && this.rowMatches(tr) && tr.dataset.oldCopy === 'pending') {
                            ids.push(id);
                        }
                    });
                    return ids;
                },
                allVisibleSelected() {
                    void this.version;
                    const sel = this.selected;
                    const ids = this.visibleSelectableIds();
                    return ids.length > 0 && ids.every(id => sel.includes(id));
                },
                toggleAllVisible() {
                    const ids = this.visibleSelectableIds();
                    if (this.allVisibleSelected()) {
                        this.selected = this.selected.filter(id => !ids.includes(id));
                    } else {
                        this.selected = Array.from(new Set([...this.selected, ...ids]));
                    }
                    this.persistState();
                    this.version++;
                },
                toggleOne(id) {
                    if (this.selected.includes(id)) {
                        this.selected = this.selected.filter(x => x !== id);
                    } else {
                        this.selected = [...this.selected, id];
                    }
                    this.persistState();
                    this.version++;
                },
                submitDistBatch() {
                    const ids = this.selectedDistIds();
                    if (ids.length === 0) return;
                    this.selected = this.selected.filter(id => !ids.includes(id));
                    this.persistState();
                    this.version++;
                    $wire.markDistributedBatch(this.requestId, ids, this.actionDate);
                },
                submitRetBatch() {
                    const ids = this.selectedRetIds();
                    if (ids.length === 0) return;
                    this.selected = this.selected.filter(id => !ids.includes(id));
                    this.persistState();
                    this.version++;
                    $wire.markRetrievedBatch(this.requestId, this.oldRequestIds, ids, this.actionDate);
                },
                markOneDistributed(officeId) {
                    this.selected = this.selected.filter(id => id !== officeId);
                    this.persistState();
                    this.version++;
                    $wire.markDistributedBatch(this.requestId, [officeId], this.actionDate);
                },
                markOneRetrieved(officeId, reqIds) {
                    this.selected = this.selected.filter(id => id !== officeId);
                    this.persistState();
                    this.version++;
                    $wire.markRetrievedBatch(this.requestId, reqIds, [officeId], this.actionDate);
                }
            }"
            x-effect="requestId = @js($leadRequestId); oldRequestIds = @js($oldRequestIds); syncAfterMorph(@js($leadRequestId . ':' . $openDist . ':' . $openRecv . ':' . $oldRet));"
        >
            <div class="drt-modal-backdrop" @if($drtInstantMode) @click="clearPersistedState(); isInstantVisible = false" @else @click="clearPersistedState()" wire:click="closeRevision" @endif aria-hidden="true"></div>
            <div class="drt-modal-dialog drt-modal-wide drt-modal-fixed">
                <header class="drt-modal-hdr">
                    <div class="drt-modal-hdr-left">
                        <div class="drt-modal-title-row">
                            <h2 id="drtModalTitle">{{ $open['doc_no'] }}</h2>
                            <span class="drt-rev-chip">Rev {{ (int) $open['revise_no'] }}</span>
                            <span class="drt-pill is-{{ $openWin['tone'] ?? 'muted' }}">{{ $openWin['label'] ?? '' }}</span>
                            @if($hasOldCopies && $oldPend > 0)
                                <span class="drt-pill is-warn">{{ $oldPend }} old {{ $oldPend === 1 ? 'copy' : 'copies' }} to retrieve</span>
                            @endif
                        </div>
                        <p>{{ $open['doc_title'] !== '' ? $open['doc_title'] : 'Untitled' }}</p>
                    </div>
                    <button type="button" class="drt-modal-close-btn" @if($drtInstantMode) @click="clearPersistedState(); isInstantVisible = false" @else @click="clearPersistedState()" wire:click="closeRevision" @endif aria-label="Close modal">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </header>

                {{-- Unified Progress Summary --}}
                @php
                    $mDistTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($openDistPct);
                    $mRecvTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($openRecvPct);
                    $mRetTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($oldRetPct);
                @endphp
                <div class="drt-modal-summary">
                    <div class="drt-modal-stat">
                        <div class="drt-prog-top">
                            <span>Distributed (Rev {{ (int) $open['revise_no'] }})</span>
                            <strong>{{ $openDist }}/{{ $openTotal }} ({{ $openDistPct }}%)</strong>
                        </div>
                        <div class="drt-prog-bar {{ $openDistPct === 0 ? 'is-empty' : '' }}">
                            <span class="is-{{ $mDistTone }}" style="width: {{ $openDistPct === 0 ? 100 : $openDistPct }}%"></span>
                        </div>
                        @if(! empty($open['first_dist_date']))
                            <small>Day 1 started {{ $open['first_dist_date'] }}@if(! empty($openWin['due_date'])) · 3-day target: {{ $openWin['due_date'] }}@endif</small>
                        @else
                            <small>Day 1 starts when you distribute the first batch</small>
                        @endif
                    </div>

                    <div class="drt-modal-stat">
                        <div class="drt-prog-top">
                            <span>Received by Offices</span>
                            <strong>{{ $openRecv }}/{{ $openTotal }} ({{ $openRecvPct }}%)</strong>
                        </div>
                        <div class="drt-prog-bar {{ $openRecvPct === 0 ? 'is-empty' : '' }}">
                            <span class="is-{{ $mRecvTone }}" style="width: {{ $openRecvPct === 0 ? 100 : $openRecvPct }}%"></span>
                        </div>
                        <small>
                            @if($openRecv >= $openTotal && $openTotal > 0)
                                All offices confirmed receipt
                            @else
                                Waiting for offices to confirm receipt in Office Intake
                            @endif
                        </small>
                    </div>

                    @if($hasOldCopies)
                        <div class="drt-modal-stat">
                            <div class="drt-prog-top">
                                <span>Old Copies Retrieved</span>
                                <strong>{{ $oldRet }}/{{ $oldTotal }} ({{ $oldRetPct }}%)</strong>
                            </div>
                            <div class="drt-prog-bar {{ $oldRetPct === 0 ? 'is-empty' : '' }}">
                                <span class="is-{{ $mRetTone }}" style="width: {{ $oldRetPct === 0 ? 100 : $oldRetPct }}%"></span>
                            </div>
                            <small>
                                @if($oldPend === 0)
                                    All previous copies returned — synced with Registration
                                @else
                                    {{ $oldPend }} pending return — updates Rev {{ (int) $open['revise_no'] }} Registration Retrieval automatically
                                @endif
                            </small>
                        </div>
                    @endif
                </div>

                {{-- Filter Pills + Instant Batch Action Toolbar --}}
                <div class="drt-checklist-bar">
                    <div class="drt-filter-pills">
                        <button type="button" :class="{ 'is-active': filter === 'all' }" @click="setFilter('all')">All ({{ count($openOffices) }})</button>
                        <button type="button" :class="{ 'is-active': filter === 'pending' }" @click="setFilter('pending')">Pending ({{ $pendingCombinedCount }})</button>
                        @if((int) $openDays['day1'] > 0)
                            <button type="button" :class="{ 'is-active': filter === 'day1' }" @click="setFilter('day1')">Day 1 ({{ (int) $openDays['day1'] }})</button>
                        @endif
                        @if((int) $openDays['day2'] > 0)
                            <button type="button" :class="{ 'is-active': filter === 'day2' }" @click="setFilter('day2')">Day 2 ({{ (int) $openDays['day2'] }})</button>
                        @endif
                        @if((int) $openDays['day3'] > 0)
                            <button type="button" :class="{ 'is-active': filter === 'day3' }" @click="setFilter('day3')">Day 3 ({{ (int) $openDays['day3'] }})</button>
                        @endif
                        @if((int) $openDays['day4plus'] > 0)
                            <button type="button" :class="{ 'is-active': filter === 'day4plus' }" @click="setFilter('day4plus')">Day 4+ ({{ (int) $openDays['day4plus'] }})</button>
                        @endif
                        <button type="button" :class="{ 'is-active': filter === 'received' }" @click="setFilter('received')">Received ({{ $openRecv }})</button>
                        @if($hasOldCopies && $oldRet > 0)
                            <button type="button" :class="{ 'is-active': filter === 'retrieved' }" @click="setFilter('retrieved')">Retrieved ({{ $oldRet }})</button>
                        @endif
                    </div>

                    <div class="drt-batch-controls">
                        <input type="date" class="drt-date-input" x-model="actionDate" aria-label="Action date">
                        <button
                            type="button"
                            class="drt-batch-btn"
                            :disabled="selectedDistIds().length === 0"
                            @click="submitDistBatch()"
                        >
                            Mark Distributed (<span x-text="selectedDistIds().length"></span>)
                        </button>
                        @if($hasOldCopies)
                            <button
                                type="button"
                                class="drt-batch-btn is-warn"
                                :disabled="selectedRetIds().length === 0"
                                @click="submitRetBatch()"
                            >
                                Mark Retrieved (<span x-text="selectedRetIds().length"></span>)
                            </button>
                        @endif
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
                                        x-show="visibleSelectableIds().length === 0 && visibleRowCount() > 0"
                                        x-cloak
                                        title="All visible offices completed"
                                    >✓</span>
                                    <input
                                        type="checkbox"
                                        x-show="visibleSelectableIds().length > 0 || visibleRowCount() === 0"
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
                                @if($hasOldCopies)
                                    <th class="drt-th-center" style="width: 13rem;">Retrieval (Old Copy)</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody x-ref="tbody">
                            @forelse($openOffices as $office)
                                @php
                                    $oid = (int) $office['office_id'];
                                    $inDist = ! array_key_exists('in_lead_dist', $office) || ! empty($office['in_lead_dist']);
                                    $isDist = $inDist && ! empty($office['distributed']);
                                    $isRecv = $inDist && ! empty($office['received']);
                                    $distDay = (int) ($office['dist_day'] ?? 0);
                                    $rcpt = $office['receipt_deadline'] ?? [];
                                    $oldCopy = $office['old_copy'] ?? 'none';
                                    $oldReqIds = $office['old_copy_request_ids'] ?? $oldRequestIds;
                                @endphp
                                <tr
                                    wire:key="drt-row-{{ $leadRequestId }}-{{ $oid }}"
                                    data-office-id="{{ $oid }}"
                                    data-in-dist="{{ $inDist ? '1' : '0' }}"
                                    data-distributed="{{ $isDist ? '1' : '0' }}"
                                    data-dist-day="{{ $distDay }}"
                                    data-received="{{ $isRecv ? '1' : '0' }}"
                                    data-overdue="{{ ! empty($office['receipt_overdue']) ? '1' : '0' }}"
                                    data-old-copy="{{ $oldCopy }}"
                                    x-show="rowMatches($el)"
                                    @click="if (rowSelectable($el)) toggleOne({{ $oid }})"
                                    :class="{
                                        'is-selectable-row': rowSelectable($el),
                                        'is-selected-row': selected.includes({{ $oid }}) && rowSelectable($el)
                                    }"
                                >
                                    <td class="drt-col-chk" @click.stop>
                                        <input
                                            type="checkbox"
                                            x-show="rowSelectable($el.closest('tr'))"
                                            :checked="selected.includes({{ $oid }})"
                                            @change="toggleOne({{ $oid }})"
                                        >
                                        <span
                                            class="drt-chk-done"
                                            x-show="!rowSelectable($el.closest('tr'))"
                                            x-cloak
                                            title="Completed"
                                        >✓</span>
                                    </td>
                                    <td class="drt-td-left">
                                        <div class="drt-office-name">{{ $office['office_name'] }}</div>
                                        @if(($office['office_code'] ?? '') !== '')
                                            <span class="rpt-na">{{ $office['office_code'] }}</span>
                                        @endif
                                    </td>
                                    <td>{{ (int) ($office['copies'] ?? 1) }}</td>

                                    <td @click.stop>
                                        @php
                                            $isDistOverdue = ! empty($office['dist_overdue']) || ($isDist && $distDay > 3);
                                            $distOverdueDays = (int) ($office['dist_overdue_days'] ?? ($distDay > 3 ? ($distDay - 3) : 0));
                                        @endphp
                                        @if($isDist)
                                            <div class="drt-cell-stack">
                                                <span class="drt-pill is-{{ $isDistOverdue ? 'danger' : 'blue' }}">
                                                    @if($isDistOverdue)
                                                        Overdue · Day {{ max(4, $distDay) }} · {{ $office['distributed_date'] ?: 'Distributed' }}
                                                    @else
                                                        Day {{ max(1, $distDay) }} · {{ $office['distributed_date'] ?: 'Distributed' }}
                                                    @endif
                                                </span>
                                                @if(($office['distributed_by'] ?? '') !== '')
                                                    <span class="drt-meta-sub">by {{ $office['distributed_by'] }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="drt-cell-stack">
                                                @if($isDistOverdue)
                                                    <span class="drt-pill is-danger" title="Past 3-working-day distribution window (excluding weekends, holidays, and suspensions)">
                                                        Overdue · {{ $distOverdueDays }} working {{ $distOverdueDays === 1 ? 'day' : 'days' }}
                                                    </span>
                                                @else
                                                    <span class="drt-pill is-muted">Pending</span>
                                                @endif
                                                <button
                                                    type="button"
                                                    class="drt-btn-inline"
                                                    @click="markOneDistributed({{ $oid }})"
                                                >
                                                    <i class="fa-solid fa-check" aria-hidden="true"></i> Mark Distributed
                                                </button>
                                            </div>
                                        @endif
                                    </td>

                                    <td>
                                        @if($isRecv)
                                            <div class="drt-cell-stack">
                                                <span class="drt-pill is-ok">Received</span>
                                                @if(($office['received_at'] ?? '') !== '')
                                                    <span class="drt-meta-sub">{{ $office['received_at'] }}</span>
                                                @endif
                                                @if(($office['received_by'] ?? '') !== '')
                                                    <span class="drt-meta-sub">by {{ $office['received_by'] }}</span>
                                                @endif
                                            </div>
                                        @elseif($isDist)
                                            <div class="drt-cell-stack">
                                                <span class="drt-pill is-info">Waiting receipt</span>
                                            </div>
                                        @else
                                            <span class="drt-meta-sub">Not handed over yet</span>
                                        @endif
                                    </td>

                                    @if($hasOldCopies)
                                        <td @click.stop>
                                            @if($oldCopy === 'pending')
                                                <div class="drt-cell-stack">
                                                    <span class="drt-pill is-warn">Pending return</span>
                                                    <button
                                                        type="button"
                                                        class="drt-btn-inline is-warn"
                                                        @click="markOneRetrieved({{ $oid }}, @js($oldReqIds))"
                                                    >
                                                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Mark Retrieved
                                                    </button>
                                                </div>
                                            @elseif($oldCopy === 'retrieved')
                                                <div class="drt-cell-stack">
                                                    <span class="drt-pill is-ok">Retrieved</span>
                                                    @if(($office['old_copy_retrieved_on'] ?? '') !== '')
                                                        <span class="drt-meta-sub">{{ $office['old_copy_retrieved_on'] }}</span>
                                                    @endif
                                                    @if(($office['old_copy_retrieved_by'] ?? '') !== '')
                                                        <span class="drt-meta-sub">by {{ $office['old_copy_retrieved_by'] }}</span>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="drt-meta-sub">None</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $colCount }}" class="drt-modal-empty-td">
                                        <div class="drt-modal-empty">
                                            <i class="fa-regular fa-building" aria-hidden="true"></i>
                                            <strong>No offices assigned</strong>
                                            <span>This document does not have any receiving offices listed yet.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse

                            @if(! empty($openOffices))
                                <tr x-show="visibleRowCount() === 0" x-cloak>
                                    <td colspan="{{ $colCount }}" class="drt-modal-empty-td">
                                        <div class="drt-modal-empty">
                                            <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
                                            <strong>No offices in this view</strong>
                                            <span>Switch to another filter tab above to view the remaining offices.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endteleport
