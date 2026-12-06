{{--
DCS file: Originators stay on one line, comma-separated. Used by reports, the database, and office lists.
--}}
@php
    $raw = trim((string) ($name ?? ''));
    $lines = $raw === ''
        ? []
        : \App\Helpers\RegisterPersistHelper::splitPersonNames($raw);
@endphp
@if($lines === [])
    {{ $empty ?? '—' }}
@else
    {{ implode(', ', $lines) }}
@endif
