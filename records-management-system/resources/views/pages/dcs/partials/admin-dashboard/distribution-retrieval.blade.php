{{--
  DCS PARTIAL: Admin dashboard Distribution & Retrieval snapshot
  FILE: resources/views/pages/dcs/partials/admin-dashboard/distribution-retrieval.blade.php
--}}
@php
    $drtSummary = $dashDistRet['summary'] ?? [];
    $drtItems = $dashDistRet['items'] ?? [];
    $pendDist = (int) ($drtSummary['pending_distribution'] ?? 0);
    $awaitRecv = (int) ($drtSummary['awaiting_receipt'] ?? 0);
    $overRecv = (int) ($drtSummary['overdue_receipt'] ?? 0);
    $pendRet = (int) ($drtSummary['previous_out'] ?? 0);
    $activeDocs = (int) ($drtSummary['documents'] ?? 0);
    $monitorUrl = route('dcs.reports.distributionRetrieval', absolute: false);
@endphp

<section class="dash-drt-card" aria-label="Distribution and Retrieval status">
    <div class="dash-drt-head">
        <div class="dash-drt-head-copy">
            <h2>Distribution &amp; Retrieval</h2>
            <p>Active documents pending handover, office receipt, or old-copy retrieval</p>
        </div>
        <div class="dash-drt-head-right">
            <div class="dash-drt-pills">
                <a href="{{ $monitorUrl }}?status=pending_distribution" class="dash-drt-stat-pill is-blue">
                    <strong>{{ $pendDist }}</strong> to distribute
                </a>
                <a href="{{ $monitorUrl }}?status=awaiting" class="dash-drt-stat-pill is-info">
                    <strong>{{ $awaitRecv }}</strong> awaiting receipt
                </a>
                <a href="{{ $monitorUrl }}?status=previous_out" class="dash-drt-stat-pill is-warn">
                    <strong>{{ $pendRet }}</strong> to retrieve
                </a>
            </div>
            <a href="{{ $monitorUrl }}" class="dash-drt-open-link">
                <span>Open Monitor</span>
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    @if($drtItems === [])
        <div class="dash-drt-empty">
            <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
            <div>
                <strong>All caught up</strong>
                <span>Every distributed document has been received and all old copies have been retrieved.</span>
            </div>
        </div>
    @else
        <div class="dash-drt-grid">
            @foreach($drtItems as $item)
                @php
                    $win = $item['dist_window'] ?? ['label' => '', 'tone' => 'muted', 'overdue' => false];
                    $hasOld = (int) ($item['old_copy_total'] ?? 0) > 0;
                    $oldPend = (int) ($item['old_copy_pending'] ?? 0);
                    $oldRet = (int) ($item['old_copy_retrieved'] ?? 0);
                    $oldTot = (int) ($item['old_copy_total'] ?? 0);
                @endphp
                <button
                    type="button"
                    class="dash-drt-item"
                    @if(! empty($instantModal))
                        @click="openInstant({{ (int) ($item['request_id'] ?? 0) }})"
                    @else
                        wire:click="showRevision({{ (int) ($item['request_id'] ?? 0) }})"
                    @endif
                >
                    <div class="dash-drt-item-top">
                        <span class="dash-drt-code">{{ $item['doc_no'] }}</span>
                        <span class="dash-drt-rev">Rev {{ (int) $item['revise_no'] }}</span>
                        @if(! empty($win['overdue']))
                            <span class="dash-drt-badge is-danger">{{ $win['label'] }}</span>
                        @elseif($hasOld && $oldPend > 0)
                            <span class="dash-drt-badge is-warn">{{ $oldPend }} to retrieve</span>
                        @elseif(($win['label'] ?? '') !== '')
                            <span class="dash-drt-badge is-{{ $win['tone'] ?? 'muted' }}">{{ $win['label'] }}</span>
                        @endif
                    </div>
                    <div class="dash-drt-item-title">{{ $item['doc_title'] }}</div>
                    <div class="dash-drt-item-bars">
                        @php
                            $distPct = (int) ($item['distributed_pct'] ?? 0);
                            $recvPct = (int) ($item['received_pct'] ?? 0);
                            $retPct = $oldTot > 0 ? (int) round(($oldRet / $oldTot) * 100) : 0;
                            $distTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($distPct);
                            $recvTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($recvPct);
                            $retTone = \App\Helpers\DistributionRetrievalMonitorHelper::progressTone($retPct);
                        @endphp
                        <div class="dash-drt-mini">
                            <div class="dash-drt-mini-top">
                                <span>Distributed</span>
                                <strong>{{ (int) $item['distributed_count'] }}/{{ (int) $item['total_offices'] }} ({{ $distPct }}%)</strong>
                            </div>
                            <div class="dash-drt-mini-bar {{ $distPct === 0 ? 'is-empty' : '' }}">
                                <span class="is-{{ $distTone }}" style="width: {{ max($distPct, $distPct === 0 ? 100 : 0) }}%"></span>
                            </div>
                        </div>
                        <div class="dash-drt-mini">
                            <div class="dash-drt-mini-top">
                                <span>Received</span>
                                <strong>{{ (int) $item['received_count'] }}/{{ (int) $item['total_offices'] }} ({{ $recvPct }}%)</strong>
                            </div>
                            <div class="dash-drt-mini-bar {{ $recvPct === 0 ? 'is-empty' : '' }}">
                                <span class="is-{{ $recvTone }}" style="width: {{ max($recvPct, $recvPct === 0 ? 100 : 0) }}%"></span>
                            </div>
                        </div>
                        @if($hasOld)
                            <div class="dash-drt-mini">
                                <div class="dash-drt-mini-top">
                                    <span>Retrieved</span>
                                    <strong>{{ $oldRet }}/{{ $oldTot }} ({{ $retPct }}%)</strong>
                                </div>
                                <div class="dash-drt-mini-bar {{ $retPct === 0 ? 'is-empty' : '' }}">
                                    <span class="is-{{ $retTone }}" style="width: {{ max($retPct, $retPct === 0 ? 100 : 0) }}%"></span>
                                </div>
                            </div>
                        @endif
                    </div>
                </button>
            @endforeach
        </div>
        @if($activeDocs > count($drtItems))
            <div class="dash-drt-foot">
                <span>Showing {{ count($drtItems) }} of {{ $activeDocs }} active documents</span>
                <a href="{{ $monitorUrl }}">View all {{ $activeDocs }} documents <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        @endif
    @endif
</section>
