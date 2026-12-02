{{--
  DCS PARTIAL: Inventory row partial
  FILE: resources/views/pages/dcs/database/_row.blade.php
  DEBUG: DcsDatabaseColumns group keys
--}}
{{--
DCS file: One database table row. Originator names that were saved comma-separated render through x-dcs.originator-lines.
Column expand/collapse is driven by [data-dcs-db-root][data-open-*] CSS (not per-cell x-show) so Livewire morphs keep working.
--}}
<td>{{ $r['doc_no'] }}</td>
<td>{{ $r['rev_no'] }}</td>
<td class="db-title-cell" title="{{ $r['title'] }}">
    @include('pages.dcs.database._text-clamp', [
        'text' => $r['title'] ?? '',
        'clampKey' => 'title-' . ($r['request_id'] ?? 0),
        'emptyLabel' => 'N/A',
    ])
    @if(!empty($r['syllabi_courses']) && count($r['syllabi_courses']) > 0)
        @php $cCount = count($r['syllabi_courses']); @endphp
        <div class="db-title-courses-wrap">
            <button
                type="button"
                class="db-courses-pill"
                :class="{ 'is-open': !!openCourses['{{ $r['request_id'] }}'] }"
                @click.stop="toggleCourses('{{ $r['request_id'] }}')"
                title="Click to show or hide courses, originators, and DRFs"
            >
                <span class="db-courses-pill-left">
                    <i class="fa-solid fa-graduation-cap" aria-hidden="true"></i>
                    <span>{{ $cCount }} {{ $cCount === 1 ? 'Course' : 'Courses' }}</span>
                </span>
                <span class="db-courses-pill-right">
                    <span class="db-courses-pill-hint" x-text="openCourses['{{ $r['request_id'] }}'] ? 'Hide' : 'Show'">Show</span>
                    <i class="fa-solid fa-chevron-down db-courses-pill-caret" aria-hidden="true"></i>
                </span>
            </button>
        </div>
    @endif
</td>
<td>{{ $r['effectivity'] }}</td>
<td class="rpt-originator"><x-dcs.originator-lines :name="$r['originator'] ?? ''" /></td>
<td style="text-align:center">{{ $r['pages'] }}</td>
<td class="db-status-col" style="text-align:center"><span class="db-status db-status-{{ strtolower($r['status'] ?? 'latest') }}">{{ $r['status'] }}</span></td>
<td style="text-align:center">
    @include('pages.dcs.database._scan', ['url' => $r['pdf_path'] ?? null])
</td>
<td class="db-offices-cell db-source-unit-col" wire:key="source-unit-{{ $r['request_id'] ?? 0 }}">
    @include('pages.dcs.database._offices-clamp', [
        'officesText' => $r['source_unit'] ?? '',
        'clampKey' => 'su' . ($r['request_id'] ?? 0),
    ])
</td>
<td class="db-related-col" wire:key="related-{{ $r['request_id'] ?? 0 }}">
    @php
        $relatedLabels = collect($r['related'] ?? [])
            ->map(fn ($rel) => trim((string) ($rel['title'] ?? $rel['doc_no'] ?? '')))
            ->filter()
            ->values()
            ->all();
    @endphp
    @include('pages.dcs.database._offices-clamp', [
        'officesText' => implode(', ', $relatedLabels),
        'clampKey' => 'rel' . ($r['request_id'] ?? 0),
    ])
</td>

<td class="col-group-summary-body col-group-summary-approval">
    @if($r['approval_no'] || $r['approval_date'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-approval">{{ $r['approval_no'] ?: '—' }}</td>
<td class="col-group-approval">{{ $r['approval_date'] ?: '—' }}</td>

<td class="col-group-summary-body col-group-summary-deadline">
    @if($r['deadline_date'] || $r['deadline_diff'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-deadline">{{ $r['deadline_date'] ?: '—' }}</td>
<td class="col-group-deadline">{{ $r['deadline_diff'] ?: '—' }}</td>

<td class="col-group-summary-body col-group-summary-masterlist">
    @if($r['ml_receipt_date'] || $r['ml_receipt_time'] || $r['ml_register_date'] || $r['ml_register_time'] || $r['ml_time_spent'] !== null)<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-masterlist">{{ $r['ml_receipt_date'] ?: '—' }}</td>
<td class="col-group-masterlist">{{ $r['ml_receipt_time'] ?: '—' }}</td>
<td class="col-group-masterlist">{{ $r['ml_register_date'] ?: '—' }}</td>
<td class="col-group-masterlist">{{ $r['ml_register_time'] ?: '—' }}</td>
<td class="col-group-masterlist">{{ $r['ml_time_spent'] !== null ? $r['ml_time_spent'] : '—' }}</td>

<td class="col-group-summary-body col-group-summary-dcn">
    @if($r['dcn_no'] || $r['dcn_date'] || $r['dcn_receipt_date'] || $r['dcn_receipt_time'] || $r['dcn_purpose'] || $r['dcn_scan'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-dcn">{{ $r['dcn_no'] ?: '—' }}</td>
<td class="col-group-dcn">{{ $r['dcn_date'] ?: '—' }}</td>
<td class="col-group-dcn">{{ $r['dcn_receipt_date'] ?: '—' }}</td>
<td class="col-group-dcn">{{ $r['dcn_receipt_time'] ?: '—' }}</td>
<td class="col-group-dcn db-offices-cell" wire:key="dcn-purpose-{{ $r['request_id'] ?? 0 }}">
    @include('pages.dcs.database._text-clamp', [
        'text' => $r['dcn_purpose'] ?? '',
        'clampKey' => 'purpose-' . ($r['request_id'] ?? 0),
    ])
</td>
<td class="col-group-dcn">@include('pages.dcs.database._scan', ['url' => $r['dcn_scan'] ?? null])</td>

<td class="col-group-summary-body col-group-summary-drf">
    @if($r['drf_no'] || $r['drf_date'] || $r['drf_receipt_date'] || $r['drf_receipt_time'] || $r['drf_scan'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-drf">{{ $r['drf_no'] ?: '—' }}</td>
<td class="col-group-drf">{{ $r['drf_date'] ?: '—' }}</td>
<td class="col-group-drf">{{ $r['drf_receipt_date'] ?: '—' }}</td>
<td class="col-group-drf">{{ $r['drf_receipt_time'] ?: '—' }}</td>
<td class="col-group-drf">@include('pages.dcs.database._scan', ['url' => $r['drf_scan'] ?? null])</td>

<td class="col-group-summary-body col-group-summary-distribution">
    @if($r['dist_onfile_date'] || $r['dist_onfile_time'] || $r['dist_actual_date'] || $r['dist_actual_time'] || $r['dist_offices'] || $r['dist_scan'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-distribution">{{ $r['dist_onfile_date'] ?: '—' }}</td>
<td class="col-group-distribution">{{ $r['dist_onfile_time'] ?: '—' }}</td>
<td class="col-group-distribution">{{ $r['dist_actual_date'] ?: '—' }}</td>
<td class="col-group-distribution">{{ $r['dist_actual_time'] ?: '—' }}</td>
<td class="col-group-distribution db-offices-cell" wire:key="dist-offices-{{ $r['request_id'] ?? 0 }}">
    @include('pages.dcs.database._offices-clamp', [
        'officesText' => $r['dist_offices'] ?? '',
        'officesItems' => array_column($r['dist_office_list'] ?? [], 'name'),
        'clampKey' => 'd' . ($r['request_id'] ?? 0),
        'highlightOffice' => $receivedByOfficeName ?? '',
        'unreceivedOffices' => $r['dist_unreceived_offices'] ?? [],
    ])
</td>
<td class="col-group-distribution">@include('pages.dcs.database._scan', ['url' => $r['dist_scan'] ?? null])</td>

<td class="col-group-summary-body col-group-summary-retrieval">
    @if($r['ret_offices'])<span class="db-summary-check">✓</span>@else<span class="db-summary-x">—</span>@endif
</td>
<td class="col-group-retrieval db-offices-cell" wire:key="ret-offices-{{ $r['request_id'] ?? 0 }}">
    @include('pages.dcs.database._offices-clamp', [
        'officesText' => $r['ret_offices'] ?? '',
        'officesItems' => $r['ret_office_names'] ?? [],
        'clampKey' => 'r' . ($r['request_id'] ?? 0),
        'unreceivedOffices' => $r['ret_unretrieved_offices'] ?? [],
    ])
</td>
