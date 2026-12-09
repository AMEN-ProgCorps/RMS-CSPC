@php
    $trailItems = is_array($trail ?? null) ? $trail : [];
    $latestEvent = $trailItems[0] ?? null;
    $isCorrectionTop = ! empty($highlightLatestCorrection)
        && $latestEvent !== null
        && ($latestEvent['event_type'] ?? '') === 'correction_applied';
    $olderItems = $isCorrectionTop ? array_slice($trailItems, 1) : $trailItems;
    $changeCount = $isCorrectionTop ? count((array) ($latestEvent['changes'] ?? [])) : 0;

    $normalizeDiff = static function (array $chg): array {
        $mode = (string) ($chg['mode'] ?? '');
        if ($mode === 'list_delta') {
            return [
                'mode' => 'list_delta',
                'added' => array_values(array_filter(array_map('trim', (array) ($chg['added'] ?? [])))),
                'removed' => array_values(array_filter(array_map('trim', (array) ($chg['removed'] ?? [])))),
                'before' => (string) ($chg['before'] ?? '—'),
                'after' => (string) ($chg['after'] ?? '—'),
            ];
        }
        if ($mode === 'replace') {
            return [
                'mode' => 'replace',
                'added' => [],
                'removed' => [],
                'before' => (string) ($chg['before'] ?? '—'),
                'after' => (string) ($chg['after'] ?? '—'),
            ];
        }
        // Backward-compat: also compute smart delta on previously stored distribute_to diffs.
        if (($chg['field'] ?? '') === 'distribute_to') {
            $oldRaw = trim((string) ($chg['before'] ?? ''));
            $newRaw = trim((string) ($chg['after'] ?? ''));
            $oldList = ($oldRaw !== '' && $oldRaw !== '—') ? array_values(array_unique(array_filter(array_map('trim', explode(',', $oldRaw))))) : [];
            $newList = ($newRaw !== '' && $newRaw !== '—') ? array_values(array_unique(array_filter(array_map('trim', explode(',', $newRaw))))) : [];
            $kept = array_values(array_intersect($oldList, $newList));
            if (! ($oldList !== [] && $newList !== [] && $kept === [])) {
                return [
                    'mode' => 'list_delta',
                    'added' => array_values(array_diff($newList, $oldList)),
                    'removed' => array_values(array_diff($oldList, $newList)),
                    'before' => $oldRaw !== '' ? $oldRaw : '—',
                    'after' => $newRaw !== '' ? $newRaw : '—',
                ];
            }
        }
        return [
            'mode' => 'replace',
            'added' => [],
            'removed' => [],
            'before' => (string) ($chg['before'] ?? '—'),
            'after' => (string) ($chg['after'] ?? '—'),
        ];
    };
@endphp

@if($trailItems !== [])
    <details class="ofi-trail-collapsible {{ $isCorrectionTop ? 'is-correction' : '' }}">
        <summary class="ofi-trail-summary">
            <span class="ofi-trail-summary-icon" aria-hidden="true">
                <i class="fa-solid {{ $isCorrectionTop ? 'fa-circle-check' : 'fa-clock-rotate-left' }}"></i>
            </span>
            <span class="ofi-trail-summary-copy">
                <strong>{{ $isCorrectionTop ? 'Correction applied by office' : 'Request trail' }}</strong>
                <span>
                    @if($isCorrectionTop)
                        {{ !empty($latestEvent['actor_name']) ? $latestEvent['actor_name'] : 'Office' }}
                        @if(!empty($latestEvent['created_at'])) · {{ $latestEvent['created_at'] }} @endif
                    @else
                        {{ count($trailItems) === 1 ? '1 recorded event' : count($trailItems) . ' recorded events' }}
                    @endif
                </span>
            </span>
            @if($isCorrectionTop && $changeCount > 0)
                <span class="ofi-trail-summary-pill">{{ $changeCount }} {{ $changeCount === 1 ? 'change' : 'changes' }}</span>
            @elseif(! $isCorrectionTop)
                <span class="ofi-trail-summary-pill">{{ count($trailItems) }}</span>
            @endif
            <i class="fa-solid fa-chevron-down ofi-trail-chevron" aria-hidden="true"></i>
        </summary>

        <div class="ofi-trail-panel">
            @if($isCorrectionTop)
                @if(!empty($latestEvent['changes']))
                    <div class="ofi-trail-diff-list">
                        @foreach($latestEvent['changes'] as $chg)
                            @php $d = $normalizeDiff($chg); @endphp
                            <div class="ofi-trail-diff-row">
                                <span class="ofi-trail-diff-field">{{ $chg['label'] ?? $chg['field'] ?? 'Field' }}</span>
                                @if($d['mode'] === 'list_delta')
                                    <div class="ofi-trail-diff-vals" style="flex-direction:column;align-items:flex-start;gap:4px;">
                                        @if(!empty($d['added']))
                                            <span class="ofi-trail-diff-new">+ Added: {{ implode(', ', $d['added']) }}</span>
                                        @endif
                                        @if(!empty($d['removed']))
                                            <span class="ofi-trail-diff-old">− Removed: {{ implode(', ', $d['removed']) }}</span>
                                        @endif
                                    </div>
                                @else
                                    <div class="ofi-trail-diff-vals">
                                        <span class="ofi-trail-diff-old">{{ $d['before'] }}</span>
                                        <i class="fa-solid fa-arrow-right ofi-trail-diff-arrow" aria-hidden="true"></i>
                                        <span class="ofi-trail-diff-new">{{ $d['after'] }}</span>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="ofi-trail-no-diff">Resubmitted without field text changes (e.g. document link updated).</p>
                @endif
            @endif

            @if($olderItems !== [])
                @if($isCorrectionTop)
                    <div class="ofi-trail-divider">Previous trail</div>
                @endif
                <ol class="ofi-trail-list">
                    @foreach($olderItems as $ev)
                        @php
                            $evType = (string) ($ev['event_type'] ?? '');
                            $dotClass = match ($evType) {
                                'returned_for_correction' => 'is-returned',
                                'correction_applied' => 'is-corrected',
                                'proceeded_to_registration', 'registered' => 'is-completed',
                                'received' => 'is-received',
                                default => 'is-neutral',
                            };
                        @endphp
                        <li class="ofi-trail-item {{ $dotClass }}">
                            <span class="ofi-trail-dot" aria-hidden="true"></span>
                            <div class="ofi-trail-body">
                                <div class="ofi-trail-top">
                                    <strong>{{ $ev['label'] ?? 'Update' }}</strong>
                                    @if(!empty($ev['created_at']))
                                        <time>{{ $ev['created_at'] }}</time>
                                    @endif
                                </div>
                                @if(!empty($ev['actor_name']))
                                    <div class="ofi-trail-actor">by {{ $ev['actor_name'] }}</div>
                                @endif
                                @if(!empty($ev['reason']))
                                    <div class="ofi-trail-reason">
                                        <span class="ofi-trail-reason-lbl">Reason:</span> {{ $ev['reason'] }}
                                    </div>
                                @endif
                                @if(!empty($ev['changes']))
                                    <div class="ofi-trail-diff-list is-compact">
                                        @foreach($ev['changes'] as $chg)
                                            @php $d = $normalizeDiff($chg); @endphp
                                            <div class="ofi-trail-diff-row">
                                                <span class="ofi-trail-diff-field">{{ $chg['label'] ?? $chg['field'] ?? 'Field' }}</span>
                                                @if($d['mode'] === 'list_delta')
                                                    <div class="ofi-trail-diff-vals" style="flex-direction:column;align-items:flex-start;gap:4px;">
                                                        @if(!empty($d['added']))
                                                            <span class="ofi-trail-diff-new">+ Added: {{ implode(', ', $d['added']) }}</span>
                                                        @endif
                                                        @if(!empty($d['removed']))
                                                            <span class="ofi-trail-diff-old">− Removed: {{ implode(', ', $d['removed']) }}</span>
                                                        @endif
                                                    </div>
                                                @else
                                                    <div class="ofi-trail-diff-vals">
                                                        <span class="ofi-trail-diff-old">{{ $d['before'] }}</span>
                                                        <i class="fa-solid fa-arrow-right ofi-trail-diff-arrow" aria-hidden="true"></i>
                                                        <span class="ofi-trail-diff-new">{{ $d['after'] }}</span>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </details>
@endif
