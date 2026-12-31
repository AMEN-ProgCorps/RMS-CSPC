{{--
  DCS PDF VIEW: Custom Database Report export
  FILE: resources/views/pages/dcs/database/custom-report-pdf.blade.php
  DEBUG: ReportHelper / Database custom report export
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm 12mm; }
        body {
            font-family: Arial, Helvetica, DejaVu Sans, sans-serif;
            font-size: 9pt;
            color: #000000;
            margin: 0;
        }
        /* Official CSPC Letterhead (matches Masterlist export-masterlist-internal) */
        .hdr-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2px;
        }
        .hdr-table, .hdr-table tr, .hdr-table td {
            border: none;
            background: none;
            padding: 0;
        }
        .hdr-brand-row td {
            vertical-align: middle;
        }
        .hdr-logo-cell {
            width: 0.65in;
            padding-right: 0.09in;
            vertical-align: top;
        }
        .hdr-logo-box {
            width: 0.63in;
            height: 0.65in;
            overflow: hidden;
            line-height: 0;
        }
        .hdr-logo {
            display: block;
            width: 1.158in;
            height: 1.195in;
            margin-left: -0.264in;
            margin-top: -0.272in;
            border: 0;
        }
        .hdr-republic,
        .hdr-location {
            font-family: "DejaVu Sans", Verdana, Arial, Helvetica, sans-serif;
            font-size: 9.5pt;
            font-weight: 400;
            color: #000000;
            line-height: 1.15;
            white-space: nowrap;
        }
        .hdr-name {
            font-family: Arial, Helvetica, "DejaVu Sans", sans-serif;
            font-size: 10pt;
            font-weight: 700;
            text-transform: uppercase;
            color: #000000;
            line-height: 1.15;
            margin: 2px 0;
            white-space: nowrap;
        }
        .hdr-line-wrap {
            width: 100%;
            border-collapse: collapse;
            margin: 2px 0 10px;
        }
        .hdr-line-wrap td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        .hdr-blue-rule {
            border-top: 1.5pt solid #0070C0;
            height: 0;
            font-size: 0;
            line-height: 0;
        }
        .rpt-title {
            text-align: center;
            font-size: 16pt;
            font-weight: 700;
            text-transform: uppercase;
            color: #000000;
            line-height: 1;
            margin: 4px 0 5px;
        }
        .rpt-meta {
            text-align: center;
            font-size: 11pt;
            font-weight: 700;
            font-style: italic;
            color: #000000;
            line-height: 1;
            margin-bottom: 10px;
        }
        .rpt-checks {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 10px;
        }
        .rpt-checks td {
            width: 25%;
            border: none;
            text-align: center;
            font-size: 10pt;
            font-weight: 700;
            color: #000000;
            padding: 2px 0;
        }
        .rpt-cb {
            display: inline-block;
            width: 9pt;
            height: 9pt;
            border: 0.75pt solid #000000;
            text-align: center;
            line-height: 8.5pt;
            font-size: 7.5pt;
            font-weight: 700;
            margin-right: 4pt;
            vertical-align: middle;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
            border: none;
        }
        table.data-table thead th {
            background: #8db3e2;
            color: #000000;
            font-size: 9.5pt;
            font-weight: 700;
            text-align: center;
            vertical-align: middle;
            padding: 7px 6px;
            border: 0.5pt solid #000000;
        }
        table.data-table tbody td {
            padding: 5px 6px;
            border: 0.5pt solid #000000;
            text-align: center;
            vertical-align: middle;
            word-wrap: break-word;
            font-size: 9.5pt;
            color: #000000;
            line-height: 1.2;
        }
        table.data-table tbody td.is-doc-no {
            font-weight: 700;
        }
        table.data-table tbody td.is-left {
            text-align: left;
            vertical-align: top;
        }
        table.data-table tbody tr.is-child td {
            color: #334155;
        }
        .rpt-footer {
            margin-top: 10px;
            font-size: 7.5pt;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <table class="hdr-table">
        <tr class="hdr-brand-row">
            @if(!empty($logoSrc))
                <td class="hdr-logo-cell">
                    <div class="hdr-logo-box"><img src="{{ $logoSrc }}" class="hdr-logo" alt="CSPC"></div>
                </td>
            @endif
            <td>
                <div class="hdr-republic">Republic of the Philippines</div>
                <div class="hdr-name">CAMARINES SUR POLYTECHNIC COLLEGES</div>
                <div class="hdr-location">Nabua, Camarines Sur</div>
            </td>
        </tr>
    </table>
    <table class="hdr-line-wrap">
        <tr>
            <td style="width:100%;"><div class="hdr-blue-rule"></div></td>
            @if(!empty($docCode))
                <td style="white-space:nowrap;padding-left:10px;font-size:9.5pt;font-weight:700;color:#000000;">{{ $docCode }}</td>
            @endif
        </tr>
    </table>

    @php
        $selectedTypes = array_values(array_filter(array_map('strval', (array) ($docTypes ?? []))));
        $checkAll = $selectedTypes === [];
        $chkInternal = $checkAll || in_array('internal_docs', $selectedTypes, true) || in_array('internal_forms', $selectedTypes, true);
        $chkExternal = $checkAll || in_array('external_docs', $selectedTypes, true);
        $chkForms = $checkAll || in_array('forms', $selectedTypes, true);
        $chkLogbooks = $checkAll || in_array('logbooks', $selectedTypes, true);
    @endphp
    <div class="rpt-title">{{ $title }}</div>
    @if(!empty($asOfLabel))
        <div class="rpt-meta">As of {{ $asOfLabel }}</div>
    @endif
    <table class="rpt-checks">
        <tr>
            <td><span class="rpt-cb">{{ $chkInternal ? '/' : '' }}</span>Internal</td>
            <td><span class="rpt-cb">{{ $chkExternal ? '/' : '' }}</span>External</td>
            <td><span class="rpt-cb">{{ $chkForms ? '/' : '' }}</span>Forms</td>
            <td><span class="rpt-cb">{{ $chkLogbooks ? '/' : '' }}</span>Logbooks</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                @foreach($headers as $h)
                    <th>{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr style="height:8pt;"><td colspan="{{ max(1, count($headers)) }}" style="border:none;background:#fff;padding:0;height:8pt;"></td></tr>
            @forelse($rows as $r)
                <tr class="{{ !empty($r['is_child']) ? 'is-child' : '' }}">
                    @foreach($r['cells'] as $ci => $val)
                        @php
                            $hdrLower = mb_strtolower((string) ($headers[$ci] ?? ''));
                            $tdClass = str_contains($hdrLower, 'document no') || str_contains($hdrLower, 'doc. no')
                                ? 'is-doc-no'
                                : (str_contains($hdrLower, 'originator') || str_contains($hdrLower, 'source') || str_contains($hdrLower, 'office') || str_contains($hdrLower, 'remarks') ? 'is-left' : '');
                            $isTitleCol = str_contains($hdrLower, 'title');
                            $mlNoteRaw = $isTitleCol ? trim((string) ($r['masterlist_note'] ?? '')) : '';
                            $mlNoteFmt = $mlNoteRaw !== ''
                                ? ((str_starts_with($mlNoteRaw, '(') && str_ends_with($mlNoteRaw, ')')) ? $mlNoteRaw : '(' . $mlNoteRaw . ')')
                                : '';
                        @endphp
                        <td class="{{ $tdClass }}">{{ $val !== '' ? $val : '—' }}@if($mlNoteFmt !== '') <span style="color:#dc2626;font-size:9pt;font-weight:400;">{{ $mlNoteFmt }}</span>@endif</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(1, count($headers)) }}" style="text-align:center; padding:14px; color:#64748b;">
                        No matching documents found.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table style="width:100%;border-collapse:collapse;margin-top:14px;border-top:1.5pt solid #0070C0;">
        <tr>
            <td style="border:none;padding:5px 0 0;font-size:8.5pt;color:#000000;text-align:left;width:38%;">
                Effectivity Date: <strong>{{ !empty($effectivityDate) ? $effectivityDate : '—' }}</strong>
            </td>
            <td style="border:none;padding:5px 0 0;font-size:8.5pt;color:#000000;text-align:center;width:24%;">
                Rev. <strong>{{ ($revNo ?? '') !== '' ? $revNo : '—' }}</strong>
            </td>
            <td style="border:none;padding:5px 0 0;font-size:9pt;color:#000000;text-align:right;width:38%;">
                Page <strong>1</strong> of <strong>1</strong>
            </td>
        </tr>
    </table>
</body>
</html>
