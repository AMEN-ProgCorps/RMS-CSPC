{{--
  DCS PAGE: Distribution & Retrieval monitor
  FILE: resources/views/pages/dcs/monitoring/distribution-retrieval.blade.php
  DEBUG: DistributionRetrievalMonitorHelper::monitor
--}}
<?php

/**
 * DCS file: Distribution and Retrieval Command Center.
 * Two dedicated views:
 *   - Distribution: tracks 3-working-day multi-batch handover & 3-working-day office receipt deadlines.
 *   - Retrieval: tracks obsolete/previous revision copies pending return from offices.
 * Opening any document shows a unified modal for its latest revision (Rev N) containing BOTH
 * distribution and (when revised) old-copy retrieval synced directly with Registration Edit.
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
    #[Url]
    public string $q = '';

    #[Url]
    public string $status = 'all';

    #[Url]
    public string $type = '';

    #[Url]
    public string $subtype = '';

    public ?int $openId = null;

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

    public function setType(string $typeName): void
    {
        $this->type = trim($typeName);
        $this->subtype = '';
        $this->openId = null;
    }

    public function setSubtype(string $subName): void
    {
        $this->subtype = trim($subName);
        $this->openId = null;
    }

    public function updatedQ(): void
    {
        $this->openId = null;
    }

    public function updatedStatus(): void
    {
        if (! in_array($this->status, self::ALLOWED_STATUSES, true)) {
            $this->status = 'all';
        }
        $this->openId = null;
    }

    public function showRevision(int $requestId): void
    {
        $this->openId = $requestId > 0 ? $requestId : null;
        if ($this->actionDate === '') {
            $this->actionDate = Carbon::now('Asia/Manila')->format('Y-m-d');
        }
    }

    public function closeRevision(): void
    {
        $this->openId = null;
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
     * Batch-marks selected offices' old copies as Retrieved across BOTH Rev N (Registration Edit)
     * and the older revision(s) so Registration Edit's Document Retrieval reflects it immediately.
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

    public function with(): array
    {
        try {
            $grouped = $this->grouped();
        } catch (\Throwable $e) {
            $diagnosed = ErrorDiagnosis::from($e);

            return $this->emptyBoard($diagnosed);
        }

        $openCard = null;
        if ($this->openId) {
            foreach ($grouped['allCards'] as $card) {
                if ((int) ($card['lead']['request_id'] ?? 0) === (int) $this->openId) {
                    $openCard = $card;
                    break;
                }
                foreach ($card['revisions'] as $revision) {
                    if ((int) ($revision['request_id'] ?? 0) === (int) $this->openId) {
                        $openCard = $card;
                        break 2;
                    }
                }
            }
        }
        if ($openCard === null) {
            $this->openId = null;
        }

        return [
            'summary' => $grouped['summary'],
            'groups' => $grouped['groups'],
            'typeOptions' => $grouped['typeOptions'],
            'subtypeOptions' => $grouped['subtypeOptions'],
            'totalActiveInView' => $grouped['totalActiveInView'],
            'distDocCount' => $grouped['distDocCount'],
            'retDocCount' => $grouped['retDocCount'],
            'openCard' => $openCard,
            'loadError' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function emptyBoard(ErrorDiagnosis $diagnosed): array
    {
        $this->openId = null;

        return [
            'summary' => [
                'documents' => 0,
                'pending_distribution' => 0,
                'awaiting_receipt' => 0,
                'overdue_receipt' => 0,
                'overdue_distribution_docs' => 0,
                'previous_out' => 0,
                'received' => 0,
                'retrieved' => 0,
                'completed_documents' => 0,
            ],
            'groups' => [],
            'typeOptions' => [],
            'subtypeOptions' => [],
            'totalActiveInView' => 0,
            'distDocCount' => 0,
            'retDocCount' => 0,
            'openCard' => null,
            'loadError' => $diagnosed,
        ];
    }

    private function grouped(): array
    {
        $isCompletedView = $this->status === 'completed';

        $monitor = DistributionRetrievalMonitorHelper::monitor(
            $this->q,
            $this->status,
            $isCompletedView
        );

        $allCards = [];
        foreach ($monitor['families'] as $family) {
            if (empty($family['revisions'])) {
                continue;
            }
            $lead = $family['revisions'][0];
            $allCards[] = [
                'lead' => $lead,
                'revisions' => $family['revisions'],
                'is_completed' => ! empty($family['is_completed']),
                'old_copy_total' => (int) ($family['old_copy_total'] ?? 0),
                'old_copy_retrieved' => (int) ($family['old_copy_retrieved'] ?? 0),
                'old_copy_pending' => (int) ($family['old_copy_pending'] ?? 0),
            ];
        }

        $activeCards = $allCards;

        $buckets = [];
        foreach ($activeCards as $card) {
            $name = trim((string) ($card['lead']['doc_type_name'] ?? ''));
            $buckets[$name !== '' ? $name : 'Unclassified'][] = $card;
        }

        $preferred = ['Internal', 'Internal Forms', 'External', 'Forms', 'Logbooks'];
        $names = array_keys($buckets);
        usort($names, function ($a, $b) use ($preferred) {
            $ia = array_search($a, $preferred, true);
            $ib = array_search($b, $preferred, true);
            $ia = $ia === false ? 100 : $ia;
            $ib = $ib === false ? 100 : $ib;
            if ($ia !== $ib) {
                return $ia <=> $ib;
            }

            return strcasecmp($a, $b);
        });

        $typeOptions = [];
        $allGroups = [];
        foreach ($names as $name) {
            $groupCards = $buckets[$name];
            usort($groupCards, function ($a, $b) {
                $overA = (! empty($a['lead']['dist_window']['overdue']) || (int) ($a['lead']['overdue_receipt_count'] ?? 0) > 0) ? 0 : 1;
                $overB = (! empty($b['lead']['dist_window']['overdue']) || (int) ($b['lead']['overdue_receipt_count'] ?? 0) > 0) ? 0 : 1;
                if ($overA !== $overB) {
                    return $overA <=> $overB;
                }

                return strnatcasecmp((string) $a['lead']['doc_no'], (string) $b['lead']['doc_no']);
            });
            $typeOptions[] = ['name' => $name, 'count' => count($groupCards)];
            $allGroups[] = ['name' => $name, 'rows' => $groupCards];
        }

        $groups = $allGroups;
        $selectedType = trim($this->type);
        if ($selectedType !== '') {
            $groups = array_values(array_filter(
                $allGroups,
                fn (array $group) => strcasecmp($group['name'], $selectedType) === 0
            ));
            if ($groups === []) {
                $this->type = '';
                $this->subtype = '';
                $groups = $allGroups;
            }
        }

        $subtypeCounts = [];
        foreach ($groups as $g) {
            foreach ($g['rows'] as $c) {
                $st = trim((string) ($c['lead']['sub_type_name'] ?? ''));
                if ($st !== '') {
                    $subtypeCounts[$st] = ($subtypeCounts[$st] ?? 0) + 1;
                }
            }
        }
        ksort($subtypeCounts, SORT_NATURAL | SORT_FLAG_CASE);
        $subtypeOptions = [];
        foreach ($subtypeCounts as $stName => $stCount) {
            $subtypeOptions[] = ['name' => $stName, 'count' => $stCount];
        }

        $selectedSubtype = trim($this->subtype);
        if ($selectedSubtype !== '') {
            $filteredGroups = [];
            foreach ($groups as $g) {
                $matched = array_values(array_filter(
                    $g['rows'],
                    fn (array $c) => strcasecmp(trim((string) ($c['lead']['sub_type_name'] ?? '')), $selectedSubtype) === 0
                ));
                if ($matched !== []) {
                    $g['rows'] = $matched;
                    $filteredGroups[] = $g;
                }
            }
            if ($filteredGroups !== []) {
                $groups = $filteredGroups;
            } else {
                $this->subtype = '';
            }
        }

        return [
            'summary' => $monitor['summary'],
            'groups' => $groups,
            'typeOptions' => $typeOptions,
            'subtypeOptions' => $subtypeOptions,
            'totalActiveInView' => count($activeCards),
            'distDocCount' => count($activeCards),
            'retDocCount' => 0,
            'allCards' => $allCards,
        ];
    }
}; ?>

<div class="rpt-page" @if(empty($openCard)) wire:poll.4s.visible @endif>
    <header class="rpt-hdr">
        <div class="rpt-hdr-copy">
            <div class="rpt-crumb">Document Control System / Monitoring / <span>Distribution &amp; Retrieval</span></div>
            <h1>Distribution &amp; Retrieval</h1>
        </div>
    </header>

    {{-- KPI Summary Strip --}}
    <div class="mon-kpi-strip drt-kpi-strip">
        <div class="mon-kpi-card is-syllabi">
            <div class="mon-kpi-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Active Documents</span>
                <div class="mon-kpi-row">
                    <span class="mon-kpi-val">{{ (int) ($summary['documents'] ?? 0) }}</span>
                    @if((int) ($summary['completed_documents'] ?? 0) > 0)
                        <span class="mon-kpi-pct">{{ (int) $summary['completed_documents'] }} completed</span>
                    @endif
                </div>
                <span class="mon-kpi-sub">Clears automatically once all offices receive &amp; return old copies</span>
            </div>
        </div>

        <div class="mon-kpi-card is-lacking">
            <div class="mon-kpi-icon"><i class="fa-solid fa-file-export" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Pending Distribution</span>
                <div class="mon-kpi-row">
                    <span class="mon-kpi-val">{{ (int) ($summary['pending_distribution'] ?? 0) }}</span>
                    @if((int) ($summary['overdue_distribution_docs'] ?? 0) > 0)
                        <span class="drt-kpi-alert">{{ (int) $summary['overdue_distribution_docs'] }} overdue</span>
                    @endif
                </div>
                <span class="mon-kpi-sub">3 working days allowed starting from 1st batch handover</span>
            </div>
        </div>

        <div class="mon-kpi-card is-tos">
            <div class="mon-kpi-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Awaiting Office Receipt</span>
                <div class="mon-kpi-row">
                    <span class="mon-kpi-val">{{ (int) ($summary['awaiting_receipt'] ?? 0) }}</span>
                </div>
                <span class="mon-kpi-sub">Distributed copies waiting for office receipt confirmation</span>
            </div>
        </div>

        <div class="mon-kpi-card is-complete">
            <div class="mon-kpi-icon"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></div>
            <div class="mon-kpi-body">
                <span class="mon-kpi-label">Old Copies to Retrieve</span>
                <div class="mon-kpi-row">
                    <span class="mon-kpi-val">{{ (int) ($summary['previous_out'] ?? 0) }}</span>
                    @if((int) ($summary['retrieved'] ?? 0) > 0)
                        <span class="mon-kpi-pct">{{ (int) $summary['retrieved'] }} returned</span>
                    @endif
                </div>
                <span class="mon-kpi-sub">Obsolete copies from revised documents pending return</span>
            </div>
        </div>
    </div>

    {{-- Inline Document Type + Subtype Pills & Status/Search Bar --}}
    <section class="rpt-inline-filters drt-filters">
        @if(! empty($typeOptions))
            <div class="drt-inline-nav">
                <div class="drt-type-pills" role="tablist" aria-label="Document types">
                    <button
                        type="button"
                        class="drt-type-pill {{ $type === '' ? 'is-active' : '' }}"
                        wire:click="setType('')"
                    >
                        All Types <span class="drt-pill-cnt">{{ (int) $totalActiveInView }}</span>
                    </button>
                    @foreach($typeOptions as $option)
                        <button
                            type="button"
                            class="drt-type-pill {{ strcasecmp($type, $option['name']) === 0 ? 'is-active' : '' }}"
                            wire:click="setType(@js($option['name']))"
                        >
                            {{ $option['name'] }} <span class="drt-pill-cnt">{{ (int) $option['count'] }}</span>
                        </button>
                    @endforeach
                </div>

                @if(! empty($subtypeOptions))
                    <div class="drt-subtype-pills" role="tablist" aria-label="Document subtypes">
                        <span class="drt-sub-label">Subtype:</span>
                        <button
                            type="button"
                            class="drt-subtype-pill {{ $subtype === '' ? 'is-active' : '' }}"
                            wire:click="setSubtype('')"
                        >
                            All
                        </button>
                        @foreach($subtypeOptions as $subOpt)
                            <button
                                type="button"
                                class="drt-subtype-pill {{ strcasecmp($subtype, $subOpt['name']) === 0 ? 'is-active' : '' }}"
                                wire:click="setSubtype(@js($subOpt['name']))"
                            >
                                {{ $subOpt['name'] }} <span class="drt-pill-cnt">{{ (int) $subOpt['count'] }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div class="rpt-inline-filters-grid drt-filters-grid-2">
            <div class="rpt-filter-group">
                <label for="drtStatus">Status</label>
                <select id="drtStatus" wire:model.live="status">
                    <option value="all">All Active</option>
                    <option value="pending_distribution">For Distribution</option>
                    <option value="overdue_distribution">Overdue Distribution (&gt; 3 Working Days)</option>
                    <option value="awaiting">Waiting Office Receipt</option>
                    <option value="previous_out">For Retrieval (Old Copies)</option>
                    <option value="completed">Completed ({{ (int) ($summary['completed_documents'] ?? 0) }})</option>
                </select>
            </div>
            <div class="rpt-filter-group">
                <label for="drtSearch">Search</label>
                <input id="drtSearch" type="search" wire:model.live.debounce.300ms="q" placeholder="Document no., title, keywords, or office">
            </div>
        </div>
    </section>

    @if($loadError)
        <div class="drt-error is-{{ $loadError->kind }}" role="alert">
            <strong>{{ $loadError->title }}</strong>
            <p>{{ $loadError->message }}</p>
            @if($loadError->reference)
                <p>Reference {{ $loadError->reference }}</p>
            @endif
        </div>
    @endif

    @forelse($groups as $group)
        <section class="rpt-results">
            <div class="rpt-results-head">
                <div class="rpt-results-meta">
                    <h3>{{ $group['name'] }}</h3>
                    <span class="rpt-results-count">{{ count($group['rows']) }} {{ count($group['rows']) === 1 ? 'document' : 'documents' }}</span>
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
                        @foreach($group['rows'] as $card)
                            @php
                                $rev = $card['lead'];
                                $total = (int) ($rev['total_offices'] ?? 0);
                                $distCnt = (int) ($rev['distributed_count'] ?? 0);
                                $distPct = (int) ($rev['distributed_pct'] ?? 0);
                                $recvCnt = (int) ($rev['received_count'] ?? 0);
                                $recvPct = (int) ($rev['received_pct'] ?? 0);
                                $overRecv = (int) ($rev['overdue_receipt_count'] ?? 0);
                                $win = $rev['dist_window'] ?? ['label' => '', 'tone' => 'muted', 'overdue' => false];
                                $isDone = ! empty($card['is_completed']);
                                $oldTotal = (int) ($card['old_copy_total'] ?? 0);
                                $oldRet = (int) ($card['old_copy_retrieved'] ?? 0);
                                $oldPend = (int) ($card['old_copy_pending'] ?? 0);
                            @endphp
                            <tr class="drt-doc {{ $isDone ? 'is-completed-row' : '' }}">
                                <td class="drt-clip">
                                    <strong>{{ $rev['doc_no'] }}</strong>
                                </td>
                                <td class="drt-title">
                                    <div class="drt-title-wrap">
                                        <span class="drt-title-text">{{ $rev['doc_title'] !== '' ? $rev['doc_title'] : 'Untitled' }}</span>
                                        @if($isDone || $oldTotal > 0)
                                            <div class="drt-title-meta">
                                                @if($oldTotal > 0 && $oldPend > 0)
                                                    <span class="drt-pill is-warn">{{ $oldRet }}/{{ $oldTotal }} old copies retrieved · {{ $oldPend }} pending</span>
                                                @elseif($oldTotal > 0)
                                                    <span class="drt-pill is-ok">{{ $oldRet }}/{{ $oldTotal }} old copies retrieved</span>
                                                @endif
                                                @if($isDone)
                                                    <span class="drt-pill is-ok">Completed</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                                <td><span class="drt-rev-chip">Rev {{ (int) $rev['revise_no'] }}</span></td>
                                <td>
                                    @php
                                        $distTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($distPct);
                                        $recvTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($recvPct);
                                    @endphp
                                    <div class="drt-prog-cell">
                                        <div class="drt-prog-top">
                                            <span class="drt-prog-frac">{{ $distCnt }}/{{ $total }}</span>
                                            <span class="drt-prog-pct">{{ $distPct }}%</span>
                                        </div>
                                        <div class="drt-prog-bar {{ $distPct === 0 ? 'is-empty' : '' }}">
                                            <span class="is-{{ $distTone }}" style="width: {{ $distPct === 0 ? 100 : $distPct }}%"></span>
                                        </div>
                                        <span class="drt-pill is-{{ $win['tone'] ?? 'muted' }}">{{ $win['label'] ?? '' }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="drt-prog-cell">
                                        <div class="drt-prog-top">
                                            <span class="drt-prog-frac">{{ $recvCnt }}/{{ $total }}</span>
                                            <span class="drt-prog-pct">{{ $recvPct }}%</span>
                                        </div>
                                        <div class="drt-prog-bar {{ $recvPct === 0 ? 'is-empty' : '' }}">
                                            <span class="is-{{ $recvTone }}" style="width: {{ $recvPct === 0 ? 100 : $recvPct }}%"></span>
                                        </div>
                                        @if($recvCnt >= $total && $total > 0)
                                            <span class="drt-pill is-ok">All received</span>
                                        @elseif($distCnt > $recvCnt)
                                            <span class="drt-pill is-info">{{ $distCnt - $recvCnt }} waiting receipt</span>
                                        @else
                                            <span class="drt-pill is-muted">Waiting handover</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="drt-act-cell">
                                    <button type="button" class="drt-offices-btn is-primary" wire:click="showRevision({{ (int) $rev['request_id'] }})">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <section class="rpt-results drt-empty">
            <p>
                @if($status === 'all' && trim($q) === '')
                    All distributed documents have been received by their offices and all old copies retrieved.
                @else
                    No documents match this filter.
                @endif
            </p>
        </section>
    @endforelse

    {{-- Unified Rev N Distribution & Retrieval Modal --}}
    @include('pages.dcs.monitoring._drt-modal', [
        'openCard' => $openCard,
        'actionDate' => $actionDate,
    ])
</div>
