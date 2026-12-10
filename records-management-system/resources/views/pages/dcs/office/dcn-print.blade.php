{{--
  DCS PAGE: Office print DCN
  FILE: resources/views/pages/dcs/office/dcn-print.blade.php
  DEBUG: officeMayPrintIntake
--}}
{{--
DCS file: CSPC-F-DCC-01 print. Originator stays on the single signature line, comma-separated, at the form's normal size.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ !empty($embed) || !($allowPrint ?? true) ? ((trim((string) ($printFormTitle ?? '')) !== '' ? trim((string) $printFormTitle) : 'Document Change Notice') . ' Preview') : ((trim((string) ($printFormTitle ?? '')) !== '' ? trim((string) $printFormTitle) : 'Document Change Notice') . ' — ' . ($printFormCode ?? 'CSPC-F-DCC-01')) }}</title>
    <style>
        /*
         * CSPC-F-DCC-01 Document Change Notice — short bond 8.5 × 11in
         * Header from page edge; form table at left 1.34 / right 0.78 / width 6.39
         */
        @page {
            size: 8.5in 11in;
            margin: 0;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { margin: 0; padding: 0; min-height: 100%; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            line-height: 1;
            color: #000;
            background: {{ !empty($embed) ? '#fff' : '#e2e8f0' }};
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        @if(!empty($hideToolbar) || !empty($embed))
        .print-toolbar { display: none !important; }
        @endif
        @if(!empty($embed))
        .sheet { margin: 0 !important; box-shadow: none !important; }
        @endif
        .print-toolbar {
            display: flex;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 24px;
            justify-content: center;
            gap: 10px;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .print-toolbar button {
            padding: 8px 20px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .print-toolbar .btn-print { background: #0d2a7a; color: #fff; border-color: #0d2a7a; }
        .print-toolbar .btn-close { background: #fff; color: #64748b; }

        .sheet {
            width: 8.5in;
            height: 11in;
            min-height: 11in;
            max-height: 11in;
            margin: 16px auto;
            padding: 0;
            background: #fff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 24px rgba(15, 23, 42, 0.12);
            line-height: 1;
        }

        /* ── Header (page-edge) ──
         * logo 0.64×0.66 | left 0.51 | top 0.24 | gap to line 0.1
         * line Y = 0.24+0.66+0.1 = 1.00in | line left 0.37 | code right 0.51 | gap 0.08
         */
        .hdr-band {
            position: relative;
            width: 8.5in;
            height: 1.00in;
            margin: 0;
            padding: 0;
            overflow: visible;
        }
        .hdr-logo-cell {
            position: absolute;
            top: 0.24in;
            left: 0.51in;
            width: 0.64in;
            height: 0.66in;
            overflow: hidden;
            line-height: 0;
            z-index: 2;
        }
        /* logo.png ~500×500 with ~272×272 opaque seal */
        .hdr-logo {
            display: block;
            width: calc(0.64in * 500 / 272);
            height: calc(0.66in * 500 / 272);
            margin-left: calc((0.64in - (0.64in * 500 / 272)) / 2);
            margin-top: calc((0.66in - (0.66in * 500 / 272)) / 2);
            object-fit: fill;
            border: 0;
        }
        .hdr-text-cell {
            position: absolute;
            top: 0.35in;
            left: calc(0.49in + 0.64in + 0.07in);
            right: 1.6in;
            height: calc(1.00in - 0.35in - 0.16in);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            line-height: 1;
            z-index: 1;
        }
        .hdr-republic {
            font-family: Verdana, Geneva, sans-serif;
            font-size: 10pt;
            font-weight: 400;
            line-height: 1;
        }
        .hdr-name {
            font-family: 'Arial Rounded MT Bold', 'Arial Rounded MT', 'Arial Rounded', Arial, Helvetica, sans-serif;
            font-size: 10pt;
            font-weight: 700;
            text-transform: uppercase;
            line-height: 1;
        }
        .hdr-location {
            font-family: Verdana, Geneva, sans-serif;
            font-size: 10pt;
            font-weight: 400;
            line-height: 1;
        }
        .hdr-rule {
            position: absolute;
            top: 0.95in;
            left: 0.37in;
            right: 0.51in;
            display: flex;
            align-items: center;
            gap: 0.08in;
            height: 12pt;
            transform: translateY(-50%);
            z-index: 3;
        }
        .hdr-rule-line {
            flex: 1 1 auto;
            min-width: 0;
            height: 1.5pt;
            background: #0071BC;
            border: none;
        }
        .hdr-rule-code {
            flex: 0 0 auto;
            font-family: 'Arial Narrow', Arial, Helvetica, sans-serif;
            font-size: 12pt;
            font-weight: 700;
            line-height: 1;
            white-space: nowrap;
            background: transparent;
        }

        /* Title: 0.61in below header line */
        .form-title {
            margin: 0.35in 0.69in 0;
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12pt;
            font-weight: 700;
            line-height: 1;
            text-transform: none;
        }

        /* DCN #: 0.22 below title; underline 0.71; then 0.35 to table */
        .dcn-no-row {
            display: flex;
            align-items: flex-end;
            margin: 0.14in 0.69in 0.18in 1.42in;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            font-weight: 400;
            line-height: 1;
            height: 0.22in;
        }
        .dcn-no-row .lbl {
            margin-right: 4px;
            white-space: nowrap;
        }
        .dcn-no-uline {
            display: inline-flex;
            flex-direction: column;
            justify-content: flex-end;
            width: 0.71in;
            height: 0.2in;
        }
        .dcn-no-uline .val {
            font-weight: 400;
            font-size: 11pt;
            line-height: 1;
            overflow: hidden;
            white-space: nowrap;
        }
        .dcn-no-uline .rule {
            border-bottom: 1px solid #000;
            height: 0;
        }

        /* Main form table */
        .dcn-table {
            width: 6.39in;
            margin: 0 0.78in 0 1.34in;
            border: 1px solid #000;
            border-collapse: collapse;
            table-layout: fixed;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            line-height: 1;
        }
        .dcn-table td {
            border: 1px solid #000;
            vertical-align: top;
            padding: 0;
        }

        /* Row 1: top + Document No + 0.24in gap + indented Title */
        .r1 { height: auto; min-height: 0.90in; }
        .r1-inner {
            min-height: 0.90in;
            height: auto;
            display: flex;
            flex-direction: column;
        }
        .r1-band { width: 100%; flex-shrink: 0; }
        .r1-b1 { height: 0.19in; }
        .r1-b2 {
            height: 0.18in;
            display: flex;
            align-items: flex-end;
            padding-left: 0.13in;
            padding-right: 0.1in;
            font-size: 11pt;
            line-height: 1.0;
        }
        .r1-gap {
            height: 0.18in;
            min-height: 0.18in;
            max-height: 0.18in;
        }
        /*
         * Title is indented 1.38in (official form).
         * Wraps at the last completed word; continuation hangs under the value.
         */
        .r1-title-area {
            flex: 1 1 auto;
            min-height: 0.38in;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            padding: 0 0.08in 0.08in 1.38in;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.0;
        }
        .r1-title-hang {
            display: flex;
            align-items: flex-start;
            width: 100%;
            gap: 4px;
            word-break: normal;
            overflow-wrap: break-word;
            white-space: normal;
        }
        .r1-title-hang .lbl-10 {
            display: inline;
            flex: 0 0 auto;
            margin-right: 0;
            text-decoration: none;
        }
        .r1-title-hang .r1-title-val {
            display: inline-block;
            flex: 0 1 auto;
            min-width: 3.1in;
            max-width: 100%;
            min-height: 0.16in;
            font-weight: 400;
            font-size: 10pt;
            line-height: 1.15;
            padding: 0 2px 1px;
            text-decoration: none;
            border-bottom: 1px solid #000;
        }
        /* Multi-line long Title: extend across full box width and underline every wrapped line */
        .r1-title-hang .r1-title-val.is-multiline {
            display: block;
            flex: 1 1 auto;
            min-width: 0;
            padding: 0 2px;
            border-bottom: none;
            text-decoration: underline;
            text-underline-offset: 2px;
            text-decoration-thickness: 1px;
        }
        /* Empty Title: medium official write-in rule */
        .r1-title-hang .r1-title-val.is-blank {
            min-height: 0.16in;
            text-decoration: none;
            border-bottom: 1px solid #000;
        }
        .fline {
            display: inline-flex;
            flex-direction: column;
            justify-content: flex-end;
            height: 100%;
            min-width: 0;
        }
        .fline .val {
            line-height: 1;
            overflow: hidden;
            white-space: nowrap;
            padding: 0 2px;
            background: transparent;
        }
        .fline .rule {
            border-bottom: 1px solid #000;
            height: 0;
            width: 100%;
        }
        .fline.docno { width: 1.86in; flex: 0 0 1.86in; }
        .lbl-11 {
            font-size: 11pt;
            line-height: 1;
            white-space: nowrap;
            margin-right: 4px;
        }
        .lbl-10 {
            font-size: 10pt;
            line-height: 1;
            white-space: nowrap;
            margin-right: 4px;
        }

        /* Row 2: 0.18 × 18 = 3.24in (From/To each reduced by 2 × 0.18) */
        .r2 { height: 3.24in; }
        .r2-inner {
            height: 3.24in;
            display: flex;
            flex-direction: column;
        }
        .r2-band {
            height: 0.18in;
            flex-shrink: 0;
            display: flex;
            align-items: flex-end;
            font-size: 11pt;
            line-height: 1;
        }
        .r2-label { padding-left: 0.09in; font-weight: 400; }
        /* Labels keep 0.74 / 0.82; user text starts 0.8in after From's left (1.54in). */
        .r2-section {
            display: flex;
            align-items: flex-start;
            flex-shrink: 0;
            font-size: 11pt;
            line-height: 0.18in;
        }
        .r2-section.is-from { height: 1.08in; }
        .r2-section.is-to { height: 1.26in; }
        .r2-section > span {
            flex: 0 0 1.54in;
            width: 1.54in;
            max-width: 1.54in;
            box-sizing: border-box;
            white-space: nowrap;
        }
        .r2-section.is-from > span { padding-left: 0.74in; }
        .r2-section.is-to > span { padding-left: 0.82in; }
        .r2-write-block {
            flex: 1 1 auto;
            min-width: 0;
            height: 100%;
            margin: 0 0.12in 0 0;
            padding: 0 2px;
            font-size: 11pt;
            line-height: 0.18in;
            white-space: pre-wrap;
            word-break: break-word;
            overflow-wrap: anywhere;
            overflow: hidden;
        }

        /* Row 3: 0.18 × 5 = 0.90in — justification hangs after the label */
        .r3 { height: 0.90in; }
        .r3-inner {
            height: 0.90in;
            display: flex;
            flex-direction: column;
        }
        .r3-band {
            height: 0.18in;
            flex-shrink: 0;
            display: flex;
            align-items: flex-end;
            font-size: 11pt;
            line-height: 1;
            padding-left: 0.08in;
            padding-right: 0.12in;
        }
        .r3-just-area {
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            align-items: flex-start;
            padding: 0 0.12in 0.04in 0.08in;
            font-size: 11pt;
            line-height: 0.18in;
            overflow: hidden;
        }
        .r3-just-label {
            flex: 0 0 auto;
            white-space: nowrap;
            margin-right: 4px;
            font-weight: 400;
        }
        .r3-just-body {
            flex: 1 1 auto;
            min-width: 0;
            padding-left: 0.27in;
            font-weight: 400;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
            overflow: hidden;
            max-height: 0.72in;
        }

        /* Row 4: 0.18 × 5 = 0.90in */
        .r4 { height: 0.90in; }
        .r4.has-extra-reviewer { height: 1.08in; }
        .r4-inner {
            height: 0.90in;
            display: flex;
            flex-direction: column;
        }
        .r4.has-extra-reviewer .r4-inner {
            height: 1.08in;
            padding-bottom: 0.14in;
        }
        .r4-band {
            height: 0.18in;
            flex-shrink: 0;
            display: flex;
            align-items: flex-end;
            font-size: 11pt;
            line-height: 1;
            padding-left: 0.08in;
            padding-right: 0.12in;
        }
        /* Fixed label column so Originator / Department / Reviewed underlines share one start */
        .r4-band .lbl-11 {
            flex: 0 0 1.52in;
            width: 1.52in;
            max-width: 1.52in;
            margin-right: 0;
            overflow: hidden;
            font-weight: 400;
        }
        .fline.sig {
            width: 3.15in;
            flex: 0 0 3.15in;
            max-width: 3.15in;
        }
        .fline.sig.is-reviewed .val {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            font-weight: 400;
            text-transform: none;
            line-height: 1;
        }
        /* Invisible spacer so 2nd reviewer lines up under the 1st value */
        .r4-lbl-spacer {
            visibility: hidden;
        }

        /* Row 5 header: 0.18in — 4 cols = 1.85+2.25+1.00+1.29 = 6.39 */
        .r5-head { height: 0.18in; padding: 0; border-bottom: 1px solid #000; }
        .approvals {
            width: 100%;
            height: 0.18in;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .approvals th {
            border: none;
            border-right: 1px solid #000;
            height: 0.18in;
            max-height: 0.18in;
            padding: 0 2px;
            text-align: center;
            vertical-align: middle;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            font-weight: 400;
            line-height: 1;
            background: transparent;
        }
        .approvals th:last-child { border-right: none; }
        .approvals col.c1 { width: 1.85in; }
        .approvals col.c2 { width: 2.25in; }
        .approvals col.c3 { width: 1.00in; }
        .approvals col.c4 { width: 1.29in; }
        .approvals .appr-label em {
            font-style: italic;
            font-weight: 400;
        }
        .approvals .appr-label .pos {
            font-style: normal;
            font-weight: 400;
        }

        /* Row 5 body: leave ~0.18in above the footer rule (official blank) */
        .r5-body { height: 1.66in; padding: 0; vertical-align: top; }
        .approvals-body {
            width: 100%;
            height: 1.44in;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .approvals-body > tbody > tr > td {
            border: none;
            border-right: 1px solid #000;
            height: 1.44in;
            max-height: 1.44in;
            vertical-align: middle;
            text-align: center;
            padding: 0 4px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            font-weight: 400;
        }
        .approvals-body > tbody > tr > td:last-child { border-right: none; }
        .approvals-body col.c1 { width: 1.85in; }
        .approvals-body col.c2 { width: 2.25in; }
        .approvals-body col.c3 { width: 1.00in; }
        .approvals-body col.c4 { width: 1.29in; }
        .appr-col-stack {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 1.66in;
            min-height: 1.44in;
        }
        .appr-col-stack.is-multi {
            justify-content: space-evenly;
        }
        .appr-col-stack .appr-cell {
            display: block;
            width: 100%;
            height: 0.18in;
            line-height: 0.18in;
            text-align: center;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        /* Footer: line left 0.69 / right 0.72; bottom margin 0.46 */
        .footer-wrap {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0.46in;
        }
        .footer-rule {
            margin: 0 0.72in 0 0.69in;
            border: none;
            border-top: 1.5pt solid #0071BC;
            height: 0;
        }
        .footer {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            align-items: center;
            column-gap: 8px;
            margin: 4px 0.69in 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            font-weight: 400;
            line-height: 1;
        }
        .footer > :nth-child(1) { text-align: left; }
        .footer > :nth-child(2) { text-align: center; }
        .footer > :nth-child(3) { text-align: right; }

        /* Freeform tables from Form Templates Layout (Word-like). */
        .extra-table {
            position: absolute;
            border-collapse: collapse;
            border-spacing: 0;
            table-layout: fixed;
            z-index: 5;
        }
        .extra-table th,
        .extra-table td {
            border: 1px solid #000;
            padding: 1px 3px;
            vertical-align: middle;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
            line-height: 1;
        }
        .extra-table.no-borders th,
        .extra-table.no-borders td {
            border: none !important;
        }
        .approvals.no-borders th,
        .approvals-body.no-borders td {
            border: none !important;
            border-color: transparent !important;
        }

        @media print {
            html, body {
                width: 8.5in !important;
                height: 11in !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
            .print-toolbar { display: none !important; }
            .sheet {
                box-shadow: none !important;
                margin: 0 !important;
                width: 8.5in !important;
                height: 11in !important;
                min-height: 11in !important;
                max-height: 11in !important;
                overflow: hidden !important;
                page-break-inside: avoid !important;
            }
            .hdr-rule-line,
            .footer-rule {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .fline .rule,
            .dcn-no-uline .rule {
                border-bottom: 1px solid #000 !important;
            }
        }
    </style>
</head>
<body>
@php
    $docNo = trim((string) ($dcn->document_no ?? ''));
    $docTitle = trim((string) ($dcn->document_title ?? ''));
    if ($docNo === '' || $docTitle === '') {
        $firstRev = ($revisions ?? collect())->first();
        if ($firstRev) {
            $docNo = $docNo ?: trim((string) ($firstRev->document_no ?? ''));
            $docTitle = $docTitle ?: trim((string) ($firstRev->title ?? ''));
        }
    }
    $changeFrom = trim((string) ($dcn->change_from ?? ''));
    $changeTo = trim((string) ($dcn->change_to ?? ''));
    $justification = trim((string) ($dcn->brief_purpose ?? ''));
    $originator = trim((string) ($dcn->originator_name ?? ''));
    $departmentDate = \App\Helpers\OfficeIntakeHelper::departmentDateForPrint($dcn);
    $printReviewers = \App\Helpers\OfficeIntakeHelper::loadDcnReviewers((int) $dcn->id, $dcn);
    $reviewedByDate = trim((string) ($printReviewers[0]['label'] ?? ''));
    $reviewedByDate2 = trim((string) ($printReviewers[1]['label'] ?? ''));
    $dcnNo = trim((string) ($dcn->dcn_no ?? ''));

    $fromLines = array_pad([''], 6, '');
    if ($changeFrom !== '') {
        $parts = preg_split('/\R/u', $changeFrom) ?: [$changeFrom];
        $fromLines = array_pad(array_slice($parts, 0, 6), 6, '');
        if (count($parts) === 1) {
            $fromLines = array_pad([$changeFrom], 6, '');
        }
    }

    $toLines = array_pad([''], 7, '');
    if ($changeTo !== '') {
        $parts = preg_split('/\R/u', $changeTo) ?: [$changeTo];
        $toLines = array_pad(array_slice($parts, 0, 7), 7, '');
        if (count($parts) === 1) {
            $toLines = array_pad([$changeTo], 7, '');
        }
    }
@endphp
@php
    $isReviewer = \App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake();
    $viewerMode = ! empty($viewerMode);
    $allowPrint = $allowPrint ?? true;
    $printLockMessage = $printLockMessage ?? 'Save the form before printing.';
    $printReadyId = (int) ($dcn->id ?? 0);
    $printReadyUrl = $printReadyId > 0
        ? route('dcs.api.office-intake.print-ready', ['type' => 'dcn', 'ids' => $printReadyId], false)
        : '';
    $markPrintedUrl = ($printReadyId > 0 && ! $viewerMode)
        ? route('dcs.api.office-intake.printed', ['type' => 'dcn', 'id' => $printReadyId], false)
        : '';
@endphp
@if($viewerMode)
<script>
(function () {
    var last = 0;
    /**
     * Pings action.
     */
    function ping() {
        var now = Date.now();
        if (now - last < 4000) return;
        last = now;
        try { parent.postMessage({ type: 'rms-user-activity' }, location.origin); } catch (e) {}
    }
    ['mousemove', 'mousedown', 'keydown', 'scroll', 'click', 'touchstart'].forEach(function (name) {
        document.addEventListener(name, ping, { passive: true });
    });
    ping();
})();
</script>
@endif
@if(! $allowPrint)
<style id="ofi-print-block-style">
    @media print {
        body * { display: none !important; }
        body::after {
            display: block !important;
            content: "{{ $printLockMessage }}";
            font: 14pt Arial, sans-serif;
            color: #000;
            padding: 1in;
        }
    }
</style>
<script>
/**
 * Prints action.
 */
window.print = function () {};
@if($printReadyUrl !== '')
(function () {
    var url = @json($printReadyUrl);
    var id = @json((string) $printReadyId);
    var timer = setInterval(async function () {
        try {
            var res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!res.ok) return;
            var data = await res.json();
            var ready = (data.ready || []).map(String);
            if (ready.indexOf(id) === -1) return;
            clearInterval(timer);
            location.reload();
        } catch (e) {}
    }, 2000);
})();
@endif
</script>
@endif
<div class="print-toolbar">
    @if($viewerMode)
        <span style="font-size:12px;font-weight:600;color:#64748b;align-self:center;">View only — RFIU review</span>
    @elseif(! $allowPrint)
        <span style="font-size:12px;font-weight:600;color:#64748b;align-self:center;">{{ $printLockMessage }}</span>
        <button type="button" class="btn-close" onclick="window.close()">Close</button>
    @else
        <p style="margin:0;margin-right:auto;font-size:12px;line-height:1.4;color:#334155;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:6px 10px;">
            <strong>Print setup:</strong> Paper <strong>Short bond / Letter (8.5 × 11 in)</strong> · Orientation <strong>Portrait</strong> · <strong>Margins → None</strong> · Scale <strong>100%</strong> · <strong>Headers &amp; footers → Off</strong>.
        </p>
        @if($isReviewer)
            <a href="{{ route('dcs.requests.index', absolute: false) }}" class="btn-close" style="text-decoration:none;display:inline-flex;align-items:center;">Back to Request</a>
        @endif
        <button type="button" class="btn-print" onclick="ofiPrintClean()">Print</button>
        <button type="button" class="btn-close" onclick="window.close()">Close</button>
    @endif
</div>
<script>
var ofiPrintedMarked = false;
/**
 * Ofis mark printed.
 */
function ofiMarkPrinted() {
    var url = @json($markPrintedUrl);
    if (!url || ofiPrintedMarked) return;
    ofiPrintedMarked = true;
    var tokenEl = document.querySelector('meta[name="csrf-token"]');
    var token = tokenEl ? tokenEl.getAttribute('content') : '';
    try {
        fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': token || '',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            keepalive: true
        }).then(function (res) {
            if (!res.ok) ofiPrintedMarked = false;
        }).catch(function () {
            ofiPrintedMarked = false;
        });
    } catch (e) {
        ofiPrintedMarked = false;
    }
}
window.addEventListener('beforeprint', function () {
    ofiMarkPrinted();
});
/**
 * Ofis print clean.
 */
function ofiPrintClean() {
    ofiMarkPrinted();
    var prevTitle = document.title;
    var restored = false;
    /**
     * Restores action.
     */
    function restore() {
        if (restored) return;
        restored = true;
        document.title = prevTitle;
        window.removeEventListener('afterprint', restore);
        ofiMarkPrinted();
    }
    document.title = '';
    window.addEventListener('afterprint', restore);
    window.print();
    setTimeout(restore, 1500);
}
</script>

@php
    $lo = is_array($layoutOverrides ?? null) ? $layoutOverrides : [];
    $logoO = is_array($lo['logo'] ?? null) ? $lo['logo'] : [];
    $ruleO = is_array($lo['rule'] ?? null) ? $lo['rule'] : [];
    $footerRuleO = is_array($lo['footer_rule'] ?? null) ? $lo['footer_rule'] : [];
    $codeO = is_array($lo['form_code'] ?? null) ? $lo['form_code'] : [];
    $titleO = is_array($lo['form_title'] ?? null) ? $lo['form_title'] : [];
    $headerTextO = is_array($lo['header_text'] ?? null) ? $lo['header_text'] : [];
    $labelO = is_array($lo['labels'] ?? null) ? $lo['labels'] : [];
    $stylesO = is_array($lo['styles'] ?? null) ? $lo['styles'] : [];
    $lbl = static function (string $key, string $default) use ($labelO): string {
        $v = trim((string) ($labelO[$key] ?? ''));

        return $v !== '' ? $v : $default;
    };
    $sty = static function (string $key, array $opts = []) use ($stylesO): string {
        $s = is_array($stylesO[$key] ?? null) ? $stylesO[$key] : [];
        if ($s === []) {
            return '';
        }
        // Canvas "underline" means the write-in rule, not label text-decoration.
        $opts = array_merge(['underline' => false], $opts);

        return \App\Helpers\DcsPrintTemplateHelper::blockStyleToInlineCss($s, $opts);
    };
    $logoStyle = '';
    if ($logoO !== []) {
        $parts = [];
        foreach (['top' => 'top', 'left' => 'left', 'width' => 'width', 'height' => 'height'] as $k => $css) {
            if (isset($logoO[$k]) && is_numeric($logoO[$k])) {
                $parts[] = $css . ':' . (float) $logoO[$k] . 'in';
            }
        }
        if ($parts !== []) {
            $logoStyle = implode(';', $parts) . ';';
        }
    }
    $ruleStyle = '';
    if (isset($ruleO['top']) && is_numeric($ruleO['top'])) {
        $ruleStyle = 'top:' . (float) $ruleO['top'] . 'in;';
    }
    $ruleLineStyle = '';
    if (isset($ruleO['color']) && trim((string) $ruleO['color']) !== '') {
        $ruleLineStyle = 'background:' . trim((string) $ruleO['color']) . ';';
    }
    $footerRuleStyle = '';
    if (isset($footerRuleO['color']) && trim((string) $footerRuleO['color']) !== '') {
        $footerRuleStyle = 'border-top-color:' . trim((string) $footerRuleO['color']) . ';';
    }
    $codeStyle = '';
    if ($codeO !== []) {
        $cparts = [];
        if (isset($codeO['top']) && is_numeric($codeO['top'])) {
            // form code sits on the rule row; nudge via margin when override given
            $cparts[] = 'position:relative';
            $cparts[] = 'top:' . ((float) $codeO['top'] - 0.88) . 'in';
        }
        $codeStyle = $cparts !== [] ? implode(';', $cparts) . ';' : '';
    }
    $codeStyle .= $sty('form_code');
    $titleStyle = '';
    if (isset($titleO['margin_top']) && is_numeric($titleO['margin_top'])) {
        $titleStyle = 'margin-top:' . (float) $titleO['margin_top'] . 'in;';
    }
    $titleStyle .= $sty('form_title');
    $headerTextStyle = '';
    if ($headerTextO !== []) {
        $hparts = [];
        if (isset($headerTextO['top']) && is_numeric($headerTextO['top'])) {
            $hparts[] = 'top:' . (float) $headerTextO['top'] . 'in';
        }
        if (isset($headerTextO['left']) && is_numeric($headerTextO['left'])) {
            $hparts[] = 'left:' . (float) $headerTextO['left'] . 'in';
        }
        if ($hparts !== []) {
            $headerTextStyle = implode(';', $hparts) . ';';
        }
    }
    $republicStyle = $sty('republic');
    $institutionStyle = $sty('institution_name');
    $addressStyle = $sty('institution_address');
    $dcnNoStyle = $sty('dcn_no');
    $docNoStyle = $sty('document_no');
    $docTitleStyle = $sty('document_title');
    $changeDescStyle = $sty('change_from'); // often carries the description label
    if ($changeDescStyle === '') {
        $changeDescStyle = $sty('change_desc');
    }
    $fromStyle = $sty('change_from');
    $toStyle = $sty('change_to');
    $justStyle = $sty('justification');
    $originatorStyle = $sty('originator');
    $departmentStyle = $sty('department');
    $reviewedStyle = $sty('reviewed_by');
    $approvalsStyle = $sty('approvals');
    if ($approvalsStyle === '' && is_array($lo['approvals_style'] ?? null)) {
        $approvalsStyle = \App\Helpers\DcsPrintTemplateHelper::blockStyleToInlineCss($lo['approvals_style'], ['underline' => false]);
    }
    $footerLeftStyle = $sty('footer_effectivity_line');
    $footerCenterStyle = $sty('footer_rev_line');
    $lblDcnNo = $lbl('dcn_no', 'DCN #');
    $lblDocNo = $lbl('document_no', 'Document No:');
    $lblDocTitle = $lbl('document_title', 'Title:');
    $lblChangeDesc = $lbl('change_desc', 'Detailed Description of Change:');
    $lblFrom = $lbl('change_from_only', 'From:');
    $lblTo = $lbl('change_to', 'To:');
    $lblJust = $lbl('justification', 'Justification of Change:');
    $lblOriginator = $lbl('originator', 'Originator/ Signature:');
    $lblDepartment = $lbl('department', 'Department/ Date:');
    $lblReviewed = $lbl('reviewed_by', 'Reviewed by/ Date:');
    $lblApprovals = $lbl('approvals', 'Approvals');
    $printRepublic = $lbl('republic', (string) ($printRepublic ?? 'Republic of the Philippines'));
    $printInstitution = $lbl('institution_name', (string) ($printInstitution ?? 'Camarines Sur Polytechnic Colleges'));
    $printAddress = $lbl('institution_address', (string) ($printAddress ?? 'Nabua, Camarines Sur'));
    $printFormTitle = $lbl('form_title', (string) ($printFormTitle ?? 'Document Change Notice'));
    $printFormCode = $lbl('form_code', (string) ($printFormCode ?? 'CSPC-F-DCC-01'));
@endphp
<div class="sheet">
    <header class="hdr-band">
        <div class="hdr-logo-cell" @if($logoStyle !== '') style="{{ $logoStyle }}" @endif>
            @if(!empty($logoSrc))
                <img src="{{ $logoSrc }}" alt="" class="hdr-logo">
            @endif
        </div>
        <div class="hdr-text-cell" @if($headerTextStyle !== '') style="{{ $headerTextStyle }}" @endif>
            <div class="hdr-republic" @if($republicStyle !== '') style="{{ $republicStyle }}" @endif>{{ $printRepublic }}</div>
            <div class="hdr-name" @if($institutionStyle !== '') style="{{ $institutionStyle }}" @endif>{{ $printInstitution }}</div>
            <div class="hdr-location" @if($addressStyle !== '') style="{{ $addressStyle }}" @endif>{{ $printAddress }}</div>
        </div>
        <div class="hdr-rule" @if($ruleStyle !== '') style="{{ $ruleStyle }}" @endif>
            <div class="hdr-rule-line" @if($ruleLineStyle !== '') style="{{ $ruleLineStyle }}" @endif></div>
            <span class="hdr-rule-code" @if($codeStyle !== '') style="{{ $codeStyle }}" @endif>{{ $printFormCode ?? 'CSPC-F-DCC-01' }}</span>
        </div>
    </header>

    <div class="form-title" @if($titleStyle !== '') style="{{ $titleStyle }}" @endif>{{ $printFormTitle ?? 'Document Change Notice' }}</div>

    <div class="dcn-no-row" @if($dcnNoStyle !== '') style="{{ $dcnNoStyle }}" @endif>
        <span class="lbl">{{ $lblDcnNo }}</span>
        <div class="dcn-no-uline">
            <div class="val">{{ $dcnNo }}</div>
            <div class="rule"></div>
        </div>
    </div>

    <table class="dcn-table">
        {{-- Row 1: Document No + Title --}}
        <tr class="r1">
            <td>
                <div class="r1-inner">
                    <div class="r1-band r1-b1"></div>
                    <div class="r1-band r1-b2" @if($docNoStyle !== '') style="{{ $docNoStyle }}" @endif>
                        <span class="lbl-11">{{ $lblDocNo }}</span>
                        <div class="fline docno">
                            <div class="val">{{ $docNo }}</div>
                            <div class="rule"></div>
                        </div>
                    </div>
                    <div class="r1-band r1-gap"></div>
                    <div class="r1-title-area" @if($docTitleStyle !== '') style="{{ $docTitleStyle }}" @endif>
                        <div class="r1-title-hang">
                            <span class="lbl-10">{{ $lblDocTitle }}</span>
                            <span class="r1-title-val{{ trim((string) $docTitle) === '' ? ' is-blank' : (mb_strlen(trim((string) $docTitle)) > 68 ? ' is-multiline' : '') }}" id="dcnPrintTitleVal">{{ trim((string) $docTitle) !== '' ? $docTitle : '' }}</span>
                        </div>
                    </div>
                    <script>
                        (function () {
                            var el = document.getElementById('dcnPrintTitleVal');
                            if (!el || el.classList.contains('is-blank') || el.classList.contains('is-multiline')) return;
                            var cs = window.getComputedStyle(el);
                            var lh = parseFloat(cs.lineHeight) || 16;
                            if (el.getBoundingClientRect().height > lh * 1.5) {
                                el.classList.add('is-multiline');
                            }
                        })();
                    </script>
                </div>
            </td>
        </tr>

        {{-- Row 2: Detailed Description (22 × 0.18) --}}
        <tr class="r2">
            <td>
                <div class="r2-inner">
                    {{-- 18 × 0.18in: From/To each shortened by 2 bands --}}
                    <div class="r2-band"></div>
                    <div class="r2-band r2-label" @if($changeDescStyle !== '') style="{{ $changeDescStyle }}" @endif>{{ $lblChangeDesc }}</div>
                    <div class="r2-band"></div>
                    <div class="r2-section is-from" @if($fromStyle !== '') style="{{ $fromStyle }}" @endif>
                        <span>{{ $lblFrom }}</span>
                        <div class="r2-write-block" data-dcn-autofit="1">{{ $changeFrom }}</div>
                    </div>
                    <div class="r2-band"></div>
                    <div class="r2-section is-to" @if($toStyle !== '') style="{{ $toStyle }}" @endif>
                        <span>{{ $lblTo }}</span>
                        <div class="r2-write-block" data-dcn-autofit="1">{{ $changeTo }}</div>
                    </div>
                    <div class="r2-band"></div>
                    <script>
                        (function () {
                            document.querySelectorAll('[data-dcn-autofit="1"]').forEach(function (el) {
                                var sizes = [
                                    { fs: '10.5pt', lh: '0.17in' },
                                    { fs: '10pt', lh: '0.16in' },
                                    { fs: '9.5pt', lh: '0.15in' },
                                    { fs: '9pt', lh: '0.145in' },
                                    { fs: '8.5pt', lh: '0.135in' },
                                    { fs: '8pt', lh: '0.125in' }
                                ];
                                for (var i = 0; i < sizes.length && el.scrollHeight > el.clientHeight + 1; i++) {
                                    el.style.fontSize = sizes[i].fs;
                                    el.style.lineHeight = sizes[i].lh;
                                }
                            });
                        })();
                    </script>
                </div>
            </td>
        </tr>

        {{-- Row 3: Justification (5 × 0.18) — text starts after the label --}}
        <tr class="r3">
            <td>
                <div class="r3-inner">
                    <div class="r3-band"></div>
                    <div class="r3-just-area" @if($justStyle !== '') style="{{ $justStyle }}" @endif>
                        <span class="r3-just-label">{{ $lblJust }}</span>
                        <div class="r3-just-body">{{ $justification }}</div>
                    </div>
                </div>
            </td>
        </tr>

        {{-- Row 4: Originator / Department / Reviewed (5 × 0.18) --}}
        <tr class="r4{{ $reviewedByDate2 !== '' ? ' has-extra-reviewer' : '' }}">
            <td>
                <div class="r4-inner">
                    <div class="r4-band"></div>
                    <div class="r4-band" @if($originatorStyle !== '') style="{{ $originatorStyle }}" @endif>
                        <span class="lbl-11">{{ $lblOriginator }}</span>
                        <div class="fline sig">
                            <div class="val">{{ $originator }}</div>
                            <div class="rule"></div>
                        </div>
                    </div>
                    <div class="r4-band" @if($departmentStyle !== '') style="{{ $departmentStyle }}" @endif>
                        <span class="lbl-11">{{ $lblDepartment }}</span>
                        <div class="fline sig">
                            <div class="val">{{ $departmentDate }}</div>
                            <div class="rule"></div>
                        </div>
                    </div>
                    <div class="r4-band" @if($reviewedStyle !== '') style="{{ $reviewedStyle }}" @endif>
                        <span class="lbl-11">{{ $lblReviewed }}</span>
                        <div class="fline sig is-reviewed">
                            <div class="val">{{ $reviewedByDate }}</div>
                            <div class="rule"></div>
                        </div>
                    </div>
                    <div class="r4-band">
                        @if($reviewedByDate2 !== '')
                            <span class="lbl-11 r4-lbl-spacer" aria-hidden="true">{{ $lblReviewed }}</span>
                            <div class="fline sig is-reviewed">
                                <div class="val">{{ $reviewedByDate2 }}</div>
                                <div class="rule"></div>
                            </div>
                        @endif
                    </div>
                </div>
            </td>
        </tr>

        {{-- Row 5 header — column names from Form Templates Layout (table_headers). --}}
        <tr>
            <td class="r5-head">
                @php
                    $apprHeaders = is_array($lo['approvals_headers'] ?? null) ? array_values($lo['approvals_headers']) : [];
                    $apprH1 = trim((string) ($apprHeaders[0] ?? '')) !== '' ? trim((string) $apprHeaders[0]) : 'Position';
                    $apprH2 = trim((string) ($apprHeaders[1] ?? '')) !== '' ? trim((string) $apprHeaders[1]) : 'Names';
                    $apprH3 = trim((string) ($apprHeaders[2] ?? '')) !== '' ? trim((string) $apprHeaders[2]) : 'Signature';
                    $apprH4 = trim((string) ($apprHeaders[3] ?? '')) !== '' ? trim((string) $apprHeaders[3]) : 'Date';
                    $apprBorderCls = (array_key_exists('approvals_borders', $lo) && ! filter_var($lo['approvals_borders'], FILTER_VALIDATE_BOOLEAN))
                        ? 'no-borders'
                        : '';
                @endphp
                <table class="approvals {{ $apprBorderCls }}" @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif>
                    <colgroup>
                        <col class="c1"><col class="c2"><col class="c3"><col class="c4">
                    </colgroup>
                    <tr>
                        <th class="appr-label" @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif><em>{{ str_ends_with(rtrim($lblApprovals), ':') ? rtrim($lblApprovals) : rtrim($lblApprovals) . ':' }}</em> <span class="pos">{{ $apprH1 }}</span></th>
                        <th @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif>{{ $apprH2 }}</th>
                        <th @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif>{{ $apprH3 }}</th>
                        <th @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif>{{ $apprH4 }}</th>
                    </tr>
                </table>
            </td>
        </tr>

        {{-- Row 5 body: column lines full height; filled values centered (1 row → middle) --}}
        <tr>
            <td class="r5-body">
                @php
                    // Live Preview posts id=0 — use form-posted preview_approvals when present.
                    $approvalRows = (isset($dcn->preview_approvals) && is_array($dcn->preview_approvals))
                        ? $dcn->preview_approvals
                        : \App\Helpers\OfficeIntakeHelper::loadDcnApprovals((int) ($dcn->id ?? 0));
                    $filledApprovals = [];
                    foreach ($approvalRows as $appr) {
                        $pos = trim((string) ($appr['position'] ?? ''));
                        $nm = trim((string) ($appr['name'] ?? ''));
                        $dt = '';
                        if (! empty($appr['date'])) {
                            try {
                                $dt = \App\Helpers\RegisterQueryHelper::formatSmartDate($appr['date']);
                            } catch (\Throwable) {
                                $dt = (string) $appr['date'];
                            }
                        }
                        if ($pos === '' && $nm === '' && $dt === '') {
                            continue;
                        }
                        $filledApprovals[] = [
                            'position' => $pos,
                            'name' => $nm,
                            'date' => $dt,
                        ];
                        if (count($filledApprovals) >= 9) {
                            break;
                        }
                    }
                @endphp
                <table class="approvals-body {{ $apprBorderCls }}" @if($approvalsStyle !== '') style="{{ $approvalsStyle }}" @endif>
                    <colgroup>
                        <col class="c1"><col class="c2"><col class="c3"><col class="c4">
                    </colgroup>
                    <tr>
                        <td>
                            <div class="appr-col-stack {{ count($filledApprovals) > 1 ? 'is-multi' : '' }}">
                                @forelse($filledApprovals as $appr)
                                    <span class="appr-cell">{{ $appr['position'] }}</span>
                                @empty
                                    <span class="appr-cell">&nbsp;</span>
                                @endforelse
                            </div>
                        </td>
                        <td>
                            <div class="appr-col-stack {{ count($filledApprovals) > 1 ? 'is-multi' : '' }}">
                                @forelse($filledApprovals as $appr)
                                    <span class="appr-cell">{{ $appr['name'] }}</span>
                                @empty
                                    <span class="appr-cell">&nbsp;</span>
                                @endforelse
                            </div>
                        </td>
                        <td>
                            <div class="appr-col-stack {{ count($filledApprovals) > 1 ? 'is-multi' : '' }}">
                                @forelse($filledApprovals as $appr)
                                    <span class="appr-cell">&nbsp;</span>
                                @empty
                                    <span class="appr-cell">&nbsp;</span>
                                @endforelse
                            </div>
                        </td>
                        <td>
                            <div class="appr-col-stack {{ count($filledApprovals) > 1 ? 'is-multi' : '' }}">
                                @forelse($filledApprovals as $appr)
                                    <span class="appr-cell">{{ $appr['date'] }}</span>
                                @empty
                                    <span class="appr-cell">&nbsp;</span>
                                @endforelse
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @foreach(($lo['extra_tables'] ?? []) as $et)
        @continue(! is_array($et))
        @php
            $etCols = max(1, (int) ($et['cols'] ?? 1));
            $etRows = max(1, (int) ($et['rows'] ?? 1));
            $etCells = \App\Helpers\DcsPrintTemplateHelper::padTableCells($et['cells'] ?? [], $etRows, $etCols);
            $etBorders = ! array_key_exists('borders', $et) || filter_var($et['borders'], FILTER_VALIDATE_BOOLEAN);
            $etStyle = is_array($et['style'] ?? null) ? $et['style'] : [];
            $etTypo = \App\Helpers\DcsPrintTemplateHelper::blockStyleToInlineCss($etStyle);
            $etCss = 'left:'.(float) ($et['x'] ?? 0).'in;top:'.(float) ($et['y'] ?? 0).'in;'
                .'width:'.(float) ($et['w'] ?? 2).'in;height:'.(float) ($et['h'] ?? 0.8).'in;'
                .$etTypo;
            $etAlign = (string) ($etStyle['align'] ?? 'left');
        @endphp
        <table class="extra-table {{ $etBorders ? '' : 'no-borders' }}" style="{{ $etCss }}">
            <tbody>
                @for($er = 0; $er < $etRows; $er++)
                    <tr>
                        @for($ec = 0; $ec < $etCols; $ec++)
                            <td style="text-align: {{ $etAlign }};{{ $etTypo }}">{{ ($etCells[$er][$ec] ?? '') !== '' ? $etCells[$er][$ec] : "\u{00A0}" }}</td>
                        @endfor
                    </tr>
                @endfor
            </tbody>
        </table>
    @endforeach

    <div class="footer-wrap">
        <div class="footer-rule" @if($footerRuleStyle !== '') style="{{ $footerRuleStyle }}" @endif></div>
        <div class="footer">
            <span @if($footerLeftStyle !== '') style="{{ $footerLeftStyle }}" @endif>{{ trim((string) ($printFooterLeft ?? 'Effectivity Date:')) !== '' ? trim((string) ($printFooterLeft ?? 'Effectivity Date:')) : 'Effectivity Date:' }} {{ $printFooterEffectivity ?? 'January 2018' }}</span>
            <span @if($footerCenterStyle !== '') style="{{ $footerCenterStyle }}" @endif>{{ trim((string) ($printFooterCenter ?? 'Rev.')) !== '' ? trim((string) ($printFooterCenter ?? 'Rev.')) : 'Rev.' }} {{ $printFooterRev ?? '1' }}</span>
            <span>Page: 1 of 1</span>
        </div>
    </div>
</div>
</body>
</html>
