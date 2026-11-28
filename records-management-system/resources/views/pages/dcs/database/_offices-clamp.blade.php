{{--
  DCS PARTIAL: Inventory offices clamp partial
  FILE: resources/views/pages/dcs/database/_offices-clamp.blade.php
  DEBUG: distribution office display
--}}
{{--
DCS file: Office list clamped to two lines, with See more when the rest does not fit.
--}}
{{-- Truncate at last complete office that fits in 2 lines; See more sits after that office. --}}
@php
    if (is_array($officesItems ?? null)) {
        $officesList = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $officesItems)));
    } else {
        $officesRaw = trim((string) ($officesText ?? ''));
        $officesList = $officesRaw === ''
            ? []
            : array_values(array_filter(array_map('trim', explode(',', $officesRaw))));
    }
    $clampKey = $clampKey ?? ('o' . uniqid());
    $highlightOffice = trim((string) ($highlightOffice ?? ''));
    $unreceivedList = is_array($unreceivedOffices ?? null) ? array_values($unreceivedOffices) : [];
@endphp
@if($officesList === [])
    —
@else
    <div
        class="db-offices-clamp"
        :class="{ 'is-expanded': expanded, 'is-measured': measured }"
        wire:key="ofi-clamp-{{ $clampKey }}"
        x-data="dcsOfficesClamp(@js($officesList), @js($highlightOffice), @js($unreceivedList))"
        x-init="init()"
    >
        <div class="db-offices-clamp-view" x-ref="view">
            <span class="db-offices-clamp-line" x-html="visibleHtml"></span><button
                type="button"
                class="db-offices-more"
                x-show="showToggle"
                x-cloak
                @click="toggle()"
                x-text="expanded ? 'See less' : 'See more'"
            ></button>
        </div>
        <div class="db-offices-clamp-measure" x-ref="measure" aria-hidden="true"></div>
    </div>
@endif
