{{--
  DCS PAGE: Internal masterlist export
  FILE: resources/views/pages/dcs/reports/export-masterlist-internal.blade.php
  DEBUG: ReportHelper export path
--}}
{{--
DCS file: Masterlist print table. Document number, revision, title, and effectivity date are centered. Each comma-separated originator is its own line. Data is Arial 10pt.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ !empty($autoPrint) || !empty($embed) ? '' : 'Document Masterlist' }}</title>
    @php
        $ths = is_array($tableHeaderStyle ?? null) ? $tableHeaderStyle : [];
        $hdrBg = (string) ($ths['header_row_bg'] ?? '#8db3e2');
        $hdrFg = (string) ($ths['header_row_color'] ?? '#000000');
        $hdrFf = (string) ($ths['header_font_family'] ?? 'Arial');
        $hdrFs = (float) ($ths['header_font_size_pt'] ?? 10);
        $hdrFw = (int) ($ths['header_font_weight'] ?? 700);
        $hdrFi = (string) ($ths['header_font_style'] ?? 'normal');
    @endphp
    <style>
        /*
         * CSPC-F-DCC-03 Document Masterlist (Internal) — short bond 8.5 × 11
         * Line spacing 1.0. Print dialog: Margins → None.
         */
        :root {
            --dcs-thead-bg: {{ $hdrBg }};
            --dcs-thead-fg: {{ $hdrFg }};
            --dcs-thead-ff: {{ $hdrFf }}, Helvetica, sans-serif;
            --dcs-thead-fs: {{ $hdrFs }}pt;
            --dcs-thead-fw: {{ $hdrFw }};
            --dcs-thead-fi: {{ $hdrFi }};
        }
        @page {
            size: 8.5in 11in;
            margin: 0 !important;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { min-height: 100%; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1;
            color: #000;
            background: #94a3b8;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .print-toolbar {
            display: none;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 24px;
            justify-content: center;
            gap: 10px;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .print-toolbar.visible { display: flex; }
        .print-toolbar button {
            padding: 8px 20px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }
        .print-toolbar .btn-pdf { background: #0d2a7a; color: #fff; border-color: #0d2a7a; }
        .print-toolbar .btn-print { background: #fff; color: #0d2a7a; border-color: #0d2a7a; }
        .print-toolbar .btn-close { background: #fff; color: #64748b; }

        .ml-sheet {
            width: 8.5in;
            height: 11in;
            min-height: 11in;
            max-height: 11in;
            margin: 16px auto;
            padding: 0;
            background: #fff;
            position: relative;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.28);
            overflow: hidden;
            page-break-after: always;
            break-after: page;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .ml-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        /*
         * Forced header geometry (inches). Do not inherit other report CSS.
         * Logo 0.63×0.65 @ top 0.22 left 0.54 | gap to text 0.09
         * Logo bottom → line 0.03 → line Y = 0.90in
         * Text top 0.34 | 10pt × 1.0 | text bottom → line 0.07
         * Line 7.32in, #0070C0, 1.5pt | code 0.11 above, right 0.55
         */
        .ml-hdr {
            position: relative !important;
            width: 8.5in !important;
            height: 0.96in !important;
            min-height: 0.96in !important;
            max-height: 0.96in !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
        }
        .ml-logo-cell {
            position: absolute !important;
            top: 0.22in !important;
            left: 0.54in !important;
            width: 0.63in !important;
            height: 0.65in !important;
            min-width: 0.63in !important;
            min-height: 0.65in !important;
            max-width: 0.63in !important;
            max-height: 0.65in !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: hidden !important;
            line-height: 0 !important;
            z-index: 2;
        }
        /* logo.png is 500×500 with ~272×272 seal — scale so the seal fills 0.63×0.65 */
        .ml-logo {
            display: block !important;
            width: calc(0.63in * 500 / 272) !important;
            height: calc(0.65in * 500 / 272) !important;
            min-width: calc(0.63in * 500 / 272) !important;
            min-height: calc(0.65in * 500 / 272) !important;
            max-width: none !important;
            max-height: none !important;
            margin-left: calc((0.63in - (0.63in * 500 / 272)) / 2) !important;
            margin-top: calc((0.65in - (0.65in * 500 / 272)) / 2) !important;
            padding: 0 !important;
            border: 0 !important;
            object-fit: fill !important;
            background: transparent !important;
        }
        .ml-hdr-text {
            position: absolute !important;
            top: 0.34in !important;
            left: calc(0.54in + 0.63in + 0.09in) !important;
            right: 1.7in !important;
            width: auto !important;
            height: calc(0.22in + 0.65in + 0.03in - 0.34in - 0.07in) !important; /* ends 0.07 above the line */
            min-height: calc(0.22in + 0.65in + 0.03in - 0.34in - 0.07in) !important;
            max-height: calc(0.22in + 0.65in + 0.03in - 0.34in - 0.07in) !important;
            margin: 0 !important;
            padding: 0 !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            font-size: 10pt !important;
            font-weight: 400 !important;
            line-height: 1 !important;
            letter-spacing: 0 !important;
            z-index: 1;
            background: transparent !important;
            box-sizing: border-box !important;
            color: #000 !important;
        }
        .ml-hdr-text > div {
            display: block !important;
            height: auto !important;
            max-height: none !important;
            margin: 0 !important;
            padding: 0 !important;
            font-size: 10pt !important;
            line-height: 1 !important;
            white-space: nowrap !important;
            overflow: hidden !important;
        }
        .ml-hdr-republic,
        .ml-hdr-location {
            font-family: Verdana, Geneva, sans-serif !important;
            font-size: 10pt !important;
            font-weight: 400 !important;
        }
        .ml-hdr-name {
            font-family: "Arial Rounded MT Bold", "Arial Rounded MT", "Arial Rounded", Arial, Helvetica, sans-serif !important;
            font-size: 10pt !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
        }
        .ml-hdr-rule {
            position: absolute !important;
            top: calc(0.22in + 0.65in + 0.03in) !important;
            left: 0.54in !important;
            width: 7.32in !important;
            min-width: 7.32in !important;
            max-width: 7.32in !important;
            right: auto !important;
            height: 12pt !important;
            margin: 0 !important;
            padding: 0 !important;
            display: flex !important;
            align-items: center !important;
            gap: 0.11in !important;
            transform: translateY(-50%) !important;
            z-index: 3;
            box-sizing: border-box !important;
        }
        .ml-hdr-rule-line {
            flex: 1 1 auto !important;
            min-width: 0 !important;
            width: auto !important;
            height: 1.5pt !important;
            min-height: 1.5pt !important;
            max-height: 1.5pt !important;
            background: #0070C0 !important;
            border: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        .ml-hdr-code {
            flex: 0 0 auto !important;
            position: static !important;
            top: auto !important;
            right: auto !important;
            left: auto !important;
            height: auto !important;
            display: block !important;
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 9pt !important;
            font-weight: 700 !important;
            line-height: 1 !important;
            white-space: nowrap !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            color: #000 !important;
            z-index: 4;
        }

        .ml-body {
            padding: 0.14in 0.56in 0 0.56in;
        }
        .ml-title {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 16pt;
            font-weight: 700;
            text-align: center;
            line-height: 1;
            text-transform: uppercase;
        }
        .ml-asof {
            display: block !important;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            font-weight: 700;
            font-style: italic;
            text-align: center;
            line-height: 1;
            margin-top: 0.06in;
            margin-bottom: 0;
            color: #000;
            visibility: visible !important;
        }
        .ml-filters {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            margin-top: 0.10in;
            margin-bottom: 0.13in;
            margin-left: 0.90in;
            margin-right: 1.59in;
            line-height: 1;
        }
        .ml-filters.has-rule {
            margin-bottom: 0.02in;
        }
        .ml-filters.is-no-asof {
            margin-top: 0.24in;
        }
        .ml-filters.has-box {
            justify-content: space-evenly;
            width: 7.38in;
            margin-left: 0;
            margin-right: 0;
            margin-bottom: 0.11in;
            padding: 0.06in 0;
            border: 0.5pt solid #000;
            box-sizing: border-box;
        }
        .ml-filters.has-box .ml-fi.is-external,
        .ml-filters.has-box .ml-fi.is-forms,
        .ml-filters.has-box .ml-fi.is-logbooks {
            margin-left: 0;
        }
        .ml-fi {
            display: inline-flex;
            align-items: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            font-weight: 700;
            line-height: 1;
            color: #000;
        }
        .ml-fi + .ml-fi { margin-left: 0; }
        .ml-fi.is-external { margin-left: 0.76in; }
        .ml-fi.is-forms { margin-left: 0.64in; }
        .ml-fi.is-logbooks { margin-left: 0.79in; }
        .ml-cb {
            display: inline-block;
            width: 0.1in;
            height: 0.1in;
            border: 1px solid #000;
            margin-right: 0.05in;
            text-align: center;
            line-height: 0.09in;
            font-size: 8pt;
            font-weight: 700;
            flex: 0 0 0.1in;
        }
        .ml-filter-rule {
            width: 7.38in;
            height: 0;
            border: 0 !important;
            border-top: 0.5pt solid #000 !important;
            margin: 0 0 0.11in 0;
        }

        .ml-table {
            width: 7.36in;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            border: 0.5pt solid #000 !important;
            table-layout: fixed;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1;
        }
        .ml-table col.c1 { width: 0.44in; }
        .ml-table col.c2 { width: 1.38in; }
        .ml-table col.c3 { width: 0.39in; }
        .ml-table col.c4 { width: 2.3in; }
        .ml-table col.c5 { width: 1.13in; }
        .ml-table col.c6 { width: 1.17in; }
        .ml-table col.c7 { width: 0.55in; }
        .ml-thead {
            height: 0.49in;
        }
        .ml-thead th {
            height: 0.49in;
            background: var(--dcs-thead-bg, #8db3e2);
            color: var(--dcs-thead-fg, #000);
            border: 0 !important;
            border-right: 0.5pt solid #000 !important;
            border-bottom: 0.5pt solid #000 !important;
            font-family: var(--dcs-thead-ff, Arial, Helvetica, sans-serif);
            font-size: var(--dcs-thead-fs, 10pt);
            font-weight: var(--dcs-thead-fw, 700);
            font-style: var(--dcs-thead-fi, normal);
            line-height: 1;
            text-align: center;
            vertical-align: middle;
            padding: 0 2px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .ml-thead th:last-child { border-right: 0 !important; }
        .ml-thead tr:last-child th { border-bottom: 0 !important; }
        .ml-thead-gap { height: 0.18in; }
        .ml-table td {
            border: 0 !important;
            border-right: 0.5pt solid #000 !important;
            border-bottom: 0.5pt solid #000 !important;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1;
            text-align: center;
            vertical-align: middle;
            padding: 0.05in 0.04in;
        }
        .ml-table td:last-child { border-right: 0 !important; }
        .ml-table tr:last-child td { border-bottom: 0 !important; }
        .ml-table tr.series-sep td {
            background: var(--dcs-thead-bg, #8db3e2) !important;
            border-right: 0.5pt solid #000 !important;
            border-bottom: 0.5pt solid #000 !important;
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 10pt !important;
            line-height: 1 !important;
            height: 1em;
            padding: 0.05em 0 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .ml-table tr.series-sep td:last-child { border-right: 0 !important; }
        .ml-table td.is-title,
        .ml-table td.is-doc-no,
        .ml-table td.is-center { text-align: center; }
        .ml-table td.is-originator {
            text-align: left;
            vertical-align: top;
            line-height: 1;
        }
        .ml-table td.is-originator.is-span {
            text-align: center;
            vertical-align: middle;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1;
            font-weight: 400;
        }
        .ml-table td.is-doc-no,
        .ml-table td.is-doc-no b {
            font-weight: 700 !important;
        }
        .ml-empty { text-align: center; font-style: italic; padding: 0.2in; }

        /* Form Templates preview: 1.0 line spacing; JS pads rows to the footer */
        body.is-preview-pad .ml-table {
            line-height: 1 !important;
        }
        body.is-preview-pad .ml-table td {
            line-height: 1 !important;
            padding: 0 0.04in !important;
            height: 1em;
            vertical-align: middle;
        }
        body.is-preview-pad .ml-table tr {
            height: 1em;
            line-height: 1;
        }
        body.is-embed .ml-sheet {
            margin: 0 auto 12px;
            box-shadow: none;
        }

        /* Footer band — same geometry for on-screen preview and PDF export. */
        .ml-footer {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0.28in;
            width: 8.5in;
        }
        .ml-footer-line {
            width: 7.4in;
            height: 0;
            border: 0;
            border-top: 1.5pt solid #0070C0;
            margin: 0 0.58in 0.06in 0.52in;
            padding: 0;
        }
        /* Table footer — works in browser preview and Dompdf (flex wraps "Page 1 of 1"). */
        .ml-ft {
            width: 7.4in;
            margin: 0 0.58in 0 0.52in;
            border-collapse: collapse;
            table-layout: fixed;
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 9pt !important;
            line-height: 1;
            color: #000;
        }
        .ml-ft td {
            padding: 0;
            vertical-align: baseline;
            white-space: nowrap;
            font-size: 9pt !important;
            line-height: 1;
        }
        .ml-ft-date { width: 38%; text-align: left; font-weight: 400; }
        .ml-ft-rev { width: 24%; text-align: center; font-weight: 400; }
        .ml-ft-page { width: 38%; text-align: right; font-weight: 400; }
        .ml-ft-date strong,
        .ml-ft-rev strong,
        .ml-ft-page b,
        .ml-ft-page strong {
            font-family: Arial, Helvetica, sans-serif !important;
            font-weight: 700 !important;
        }
        .ml-hdr-code b { font-weight: 700 !important; }

        .ml-sheet.is-internal-forms .ml-hdr {
            height: 0.90in !important;
            min-height: 0.90in !important;
            max-height: 0.90in !important;
        }
        .ml-sheet.is-internal-forms .ml-body {
            padding-top: 0.14in !important;
        }
        .ml-sheet.is-internal-forms .ml-title {
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 16pt !important;
            font-weight: 700 !important;
            line-height: 1 !important;
        }
        .ml-sheet.is-internal-forms .ml-footer { bottom: 0.28in; }
        .ml-sheet.is-internal-forms .ml-footer-line {
            width: 7.49in;
            margin: 0 0.49in 0.06in 0.52in;
        }
        .ml-sheet.is-internal-forms .ml-ft { width: 7.49in; margin: 0 0.49in 0 0.52in; }

        /*
         * Legacy is-pdf branch (non-Chromium). Keep sheet at 11in so footer
         * bottom:0.28in lands like the on-screen preview.
         */
        body.is-pdf {
            background: #fff !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        body.is-pdf .print-toolbar { display: none !important; }
        body.is-pdf .ml-sheet {
            margin: 0 !important;
            box-shadow: none !important;
            width: 8.5in !important;
            height: 11in !important;
            min-height: 11in !important;
            max-height: 11in !important;
            overflow: hidden !important;
            page-break-before: avoid !important;
            page-break-after: avoid !important;
            page-break-inside: avoid !important;
            break-before: avoid !important;
            break-after: avoid !important;
            break-inside: avoid !important;
        }
        body.is-pdf .ml-sheet:not(.is-last) {
            page-break-after: always !important;
            break-after: page !important;
        }
        body.is-pdf .ml-sheet.is-last {
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        body.is-pdf .pdf-hdr,
        body.is-pdf .pdf-rule,
        body.is-pdf .pdf-filters,
        body.is-pdf .pdf-table,
        body.is-pdf .pdf-ft {
            border-collapse: collapse;
            border-spacing: 0;
        }
        body.is-pdf .pdf-hdr {
            width: 7.42in;
            margin: 0.22in 0.54in 0;
        }
        /* Match preview seal crop: logo.png is 500×500 with ~272×272 seal. */
        body.is-pdf .pdf-logo {
            width: 0.63in;
            height: 0.65in;
            vertical-align: top;
            padding: 0;
            overflow: hidden;
            line-height: 0;
        }
        body.is-pdf .pdf-logo img {
            display: block;
            width: 1.158in;
            height: 1.195in;
            margin-left: -0.264in;
            margin-top: -0.272in;
            border: 0;
        }
        body.is-pdf .pdf-org {
            vertical-align: middle;
            font-family: Verdana, Geneva, sans-serif;
            font-size: 10pt;
            line-height: 1;
            color: #000;
            padding: 0.12in 0 0 0.09in;
        }
        body.is-pdf .pdf-org .pdf-name {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            font-weight: 700;
            text-transform: uppercase;
            display: block;
            margin: 0.07in 0;
        }
        body.is-pdf .pdf-rule {
            width: 7.36in;
            margin: 0.02in 0.56in 0;
            border-collapse: collapse;
        }
        body.is-pdf .pdf-line {
            width: 6.22in;
            padding: 0;
            vertical-align: middle;
        }
        body.is-pdf .pdf-line-bar {
            width: 100%;
            height: 0;
            border: 0;
            border-top: 1.5pt solid #0070C0;
            font-size: 0;
            line-height: 0;
        }
        body.is-pdf .pdf-code {
            width: 1.14in;
            text-align: right;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            font-weight: 700;
            white-space: nowrap;
            vertical-align: middle;
            padding: 0 0 0 0.08in;
        }
        body.is-pdf .pdf-title {
            margin: 0.14in 0.56in 0;
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 16pt;
            font-weight: 700;
            line-height: 1;
            text-transform: uppercase;
        }
        body.is-pdf .pdf-asof {
            margin: 0.06in 0.56in 0;
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            font-weight: 700;
            font-style: italic;
            line-height: 1;
        }
        /* Match preview filter row (boxed for Forms/Logbooks). */
        body.is-pdf .pdf-filters {
            width: 7.36in;
            margin: 0.24in 0.56in 0.13in;
            border-collapse: separate;
            border-spacing: 0;
        }
        body.is-pdf .pdf-filters.is-with-asof {
            margin-top: 0.10in;
        }
        body.is-pdf .pdf-filters.has-box {
            width: 7.38in;
            margin: 0.24in 0.56in 0.11in;
            border: 0.5pt solid #000;
        }
        body.is-pdf .pdf-filters.has-rule {
            margin-bottom: 0.02in;
        }
        body.is-pdf .pdf-filters td {
            width: 25%;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            font-weight: 700;
            line-height: 1;
            vertical-align: middle;
            text-align: left;
            padding: 0;
        }
        body.is-pdf .pdf-filters.has-box td {
            text-align: center;
            padding: 0.06in 0;
        }
        body.is-pdf .pdf-filter-rule {
            width: 7.38in;
            height: 0;
            border: 0;
            border-top: 0.5pt solid #000;
            margin: 0 0.56in 0.11in;
        }
        body.is-pdf .pdf-cb {
            display: inline-block;
            width: 0.1in;
            height: 0.1in;
            border: 1px solid #000;
            text-align: center;
            font-size: 8pt;
            line-height: 0.09in;
            margin-right: 0.05in;
            font-weight: 700;
        }
        /* Two-table layout like preview: header band, then 0.18in gap, then body.
           Do NOT use table-layout: fixed in DomPDF — DomPDF divides fixed tables equally! */
        body.is-pdf .pdf-table {
            width: 7.36in;
            margin: 0 0.56in;
            border: 0.5pt solid #000;
            border-collapse: collapse;
            border-spacing: 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1;
        }
        body.is-pdf .pdf-table.pdf-thead {
            margin-bottom: 0;
        }
        body.is-pdf .pdf-thead-gap {
            width: 7.36in;
            height: 0.18in;
            margin: 0 0.56in;
            border: 0;
            line-height: 0;
            font-size: 0;
            overflow: hidden;
        }
        /* Explicit per-column widths on th/td matching Print preview (sum = 100%) */
        body.is-pdf .pdf-table .c1 { width: 6%; }
        body.is-pdf .pdf-table .c2 { width: 19%; }
        body.is-pdf .pdf-table .c3 { width: 5.5%; }
        body.is-pdf .pdf-table .c4 { width: 31.5%; }
        body.is-pdf .pdf-table .c5 { width: 15%; }
        body.is-pdf .pdf-table .c6 { width: 15.5%; }
        body.is-pdf .pdf-table .c7 { width: 7.5%; }
        body.is-pdf .pdf-table th {
            background-color: {{ $hdrBg }};
            color: {{ $hdrFg }};
            border: 0.5pt solid #000;
            font-family: {{ $hdrFf }}, Helvetica, sans-serif;
            font-size: {{ $hdrFs }}pt;
            font-weight: {{ $hdrFw }};
            font-style: {{ $hdrFi }};
            text-align: center;
            vertical-align: middle;
            height: 0.49in;
            padding: 0 2px;
        }
        body.is-pdf .pdf-table td {
            border: 0.5pt solid #000;
            text-align: center;
            vertical-align: middle;
            padding: 0.05in 0.04in;
            font-size: 10pt;
            line-height: 1.15;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        body.is-pdf .pdf-table td.is-title,
        body.is-pdf .pdf-table td.is-center { text-align: center; }
        body.is-pdf .pdf-table td.is-originator { text-align: left; vertical-align: top; line-height: 1.15; }
        body.is-pdf .pdf-table td.is-originator.is-span {
            text-align: center;
            vertical-align: middle;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.15;
            font-weight: 400;
        }
        body.is-pdf .pdf-table td.is-doc-no,
        body.is-pdf .pdf-table td.is-doc-no b { font-weight: 700; }
        body.is-pdf .pdf-table tr.series-sep td {
            background-color: {{ $hdrBg }};
            border: 0.5pt solid #000;
            font-size: 6pt;
            line-height: 6pt;
            padding: 3pt 2px;
        }
        /* Same footer band as preview (.ml-footer / .ml-ft). */
        body.is-pdf .pdf-footer {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0.28in;
            width: 8.5in;
        }
        body.is-pdf .pdf-footer-line {
            width: 7.4in;
            height: 0;
            border: 0;
            border-top: 1.5pt solid #0070C0;
            margin: 0 0.58in 0.04in 0.52in;
        }
        body.is-pdf .pdf-ft {
            width: 7.4in;
            margin: 0 0.58in 0 0.52in;
            border-collapse: collapse;
            table-layout: fixed;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            line-height: 1;
            color: #000;
        }
        body.is-pdf .pdf-ft td {
            border: 0;
            padding: 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            line-height: 1;
            vertical-align: baseline;
            white-space: nowrap;
        }
        body.is-pdf .pdf-ft .l { width: 38%; text-align: left; font-weight: 400; }
        body.is-pdf .pdf-ft .c { width: 24%; text-align: center; }
        body.is-pdf .pdf-ft .r { width: 38%; text-align: right; }
        body.is-pdf .pdf-ft b,
        body.is-pdf .pdf-ft strong {
            font-family: Arial, Helvetica, sans-serif;
            font-weight: 700;
        }

        @media print {
            html, body {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
                min-height: 0 !important;
                height: auto !important;
            }
            .print-toolbar { display: none !important; }
            .ml-sheet {
                margin: 0 !important;
                box-shadow: none !important;
                /* Same 11in sheet as on-screen preview so footer bottom:0.32in matches. */
                height: 11in !important;
                min-height: 11in !important;
                max-height: 11in !important;
                page-break-after: auto !important;
                break-after: auto !important;
            }
            .ml-sheet:not(.is-last) {
                page-break-after: always !important;
                break-after: page !important;
            }
            .ml-sheet.is-last {
                page-break-after: avoid !important;
                break-after: avoid !important;
            }
            .ml-footer {
                bottom: 0.28in !important;
            }
            .ml-footer-line {
                margin: 0 0.58in 0.06in 0.52in !important;
            }
        }

        /* Forced when exporting PDF so Chromium headless matches print preview (no gray canvas). */
        body.is-print-export {
            background: #fff !important;
            margin: 0 !important;
            padding: 0 !important;
            min-height: 0 !important;
            height: auto !important;
        }
        body.is-print-export .print-toolbar { display: none !important; }
        body.is-print-export .ml-sheet {
            margin: 0 !important;
            box-shadow: none !important;
            height: 11in !important;
            min-height: 11in !important;
            max-height: 11in !important;
            page-break-after: auto !important;
            break-after: auto !important;
        }
        body.is-print-export .ml-sheet:not(.is-last) {
            page-break-after: always !important;
            break-after: page !important;
        }
        body.is-print-export .ml-sheet.is-last {
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        body.is-print-export .ml-footer {
            bottom: 0.28in !important;
        }
        body.is-print-export .ml-footer-line {
            margin: 0 0.58in 0.06in 0.52in !important;
            border-top: 1.5pt solid #0070C0 !important;
        }

        /*
         * Dompdf renders the SAME .ml-* markup as the browser preview.
         * Flex/calc are limited in Dompdf — override only those pieces.
         */
        body.is-dompdf {
            background: #fff !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        body.is-dompdf .print-toolbar { display: none !important; }
        body.is-dompdf .ml-sheet {
            margin: 0 !important;
            box-shadow: none !important;
            width: 8.5in !important;
            height: 11in !important;
            min-height: 11in !important;
            max-height: 11in !important;
            overflow: hidden !important;
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        body.is-dompdf .ml-sheet:not(.is-last) {
            page-break-after: always !important;
            break-after: page !important;
        }
        body.is-dompdf .ml-sheet.is-last {
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        /* calc() is unreliable in Dompdf — fixed seal crop matching preview. */
        body.is-dompdf .ml-logo {
            width: 1.158in !important;
            height: 1.195in !important;
            min-width: 1.158in !important;
            min-height: 1.195in !important;
            max-width: none !important;
            max-height: none !important;
            margin-left: -0.264in !important;
            margin-top: -0.272in !important;
        }
        /* Dompdf can't do flex/inline margins reliably: pin each checkbox at the same x as print. */
        body.is-dompdf .ml-filters {
            display: block !important;
            position: relative !important;
            width: 7.38in !important;
            height: 10pt !important;
            white-space: nowrap !important;
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
        body.is-dompdf .ml-filters.has-box {
            border: 0.5pt solid #000 !important;
            height: calc(10pt + 0.12in) !important;
            height: 0.26in !important;
            padding: 0 !important;
        }
        body.is-dompdf .ml-fi {
            display: block !important;
            position: absolute !important;
            top: 0 !important;
            margin-left: 0 !important;
        }
        body.is-dompdf .ml-filters.has-box .ml-fi { top: 0.06in !important; }
        body.is-dompdf .ml-fi:nth-child(1) { left: 0.92in !important; }
        body.is-dompdf .ml-fi.is-external { left: 2.34in !important; margin-left: 0 !important; }
        body.is-dompdf .ml-fi.is-forms { left: 3.67in !important; margin-left: 0 !important; }
        body.is-dompdf .ml-fi.is-logbooks { left: 5.03in !important; margin-left: 0 !important; }
        body.is-dompdf .ml-filters.has-box .ml-fi:nth-child(1) { left: 0.55in !important; }
        body.is-dompdf .ml-filters.has-box .ml-fi.is-external { left: 2.30in !important; }
        body.is-dompdf .ml-filters.has-box .ml-fi.is-forms { left: 4.10in !important; }
        body.is-dompdf .ml-filters.has-box .ml-fi.is-logbooks { left: 5.70in !important; }
        /* DejaVu Sans is the Verdana-metric font bundled with Dompdf. */
        body.is-dompdf .ml-hdr-republic,
        body.is-dompdf .ml-hdr-location {
            font-family: "DejaVu Sans", Verdana, sans-serif !important;
            font-size: 10pt !important;
        }
        body.is-dompdf .ml-cb {
            display: inline-block !important;
            width: 0.1in !important;
            height: 0.1in !important;
            line-height: 0.09in !important;
            vertical-align: middle !important;
        }
        body.is-dompdf .ml-hdr-text {
            display: block !important;
        }
        body.is-dompdf .ml-hdr-text > div {
            display: block !important;
            margin: 0.02in 0 !important;
        }
        body.is-dompdf .ml-hdr-rule {
            display: table !important;
            width: 7.36in !important;
            table-layout: auto !important;
            border-collapse: collapse !important;
            transform: none !important;
            height: auto !important;
        }
        body.is-dompdf .ml-hdr-rule-line {
            display: table-cell !important;
            width: 6.20in !important;
            height: 4pt !important;
            min-height: 0 !important;
            max-height: none !important;
            background: transparent !important;
            border: 0 !important;
            border-bottom: 1.5pt solid #0070C0 !important;
            vertical-align: bottom !important;
            padding: 0 !important;
        }
        body.is-dompdf .ml-hdr-code {
            display: table-cell !important;
            width: 1.16in !important;
            text-align: right !important;
            vertical-align: bottom !important;
            padding-left: 0.08in !important;
            white-space: nowrap !important;
        }
        /* DomPDF divides fixed tables equally and hides borders under separate+background */
        body.is-dompdf .ml-table {
            width: 7.36in !important;
            table-layout: auto !important;
            border-collapse: collapse !important;
            border: 0.5pt solid #000 !important;
        }
        body.is-dompdf .ml-table .c1 { width: 6% !important; }
        body.is-dompdf .ml-table .c2 { width: 19% !important; }
        body.is-dompdf .ml-table .c3 { width: 5.5% !important; }
        body.is-dompdf .ml-table .c4 { width: 31.5% !important; }
        body.is-dompdf .ml-table .c5 { width: 15% !important; }
        body.is-dompdf .ml-table .c6 { width: 15.5% !important; }
        body.is-dompdf .ml-table .c7 { width: 7.5% !important; }
        body.is-dompdf .ml-table th {
            background: {{ $hdrBg }} !important;
            color: {{ $hdrFg }} !important;
            border: 0.5pt solid #000 !important;
        }
        body.is-dompdf .ml-table td {
            border: 0.5pt solid #000 !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
        }
        body.is-dompdf .ml-table tr.series-sep td {
            background: {{ $hdrBg }} !important;
            border: 0.5pt solid #000 !important;
            font-size: 6pt !important;
            line-height: 6pt !important;
            height: auto !important;
            padding: 3pt 2px !important;
        }
        body.is-dompdf .ml-footer {
            position: absolute !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0.28in !important;
            width: 8.5in !important;
        }
        body.is-dompdf .ml-ft {
            width: 7.4in !important;
            margin: 0 0.58in 0 0.52in !important;
            font-size: 9pt !important;
        }
        body.is-dompdf .ml-footer-line {
            width: 7.4in !important;
            margin: 0 0.58in 0.06in 0.52in !important;
            border-top: 1.5pt solid #0070C0 !important;
        }
    </style>
</head>
<body class="{{ trim(implode(' ', array_filter([
        ! empty($isPdf) ? 'is-pdf' : null,
        ! empty($forcePrintLayout) ? 'is-print-export' : null,
        ! empty($isDompdf) ? 'is-dompdf' : null,
        ! empty($embed) ? 'is-embed' : null,
        ! empty($previewPadRows) ? 'is-preview-pad' : null,
    ]))) }}">
    @if(empty($embed))
    <div class="print-toolbar" id="toolbar">
        <button class="btn-pdf" type="button" id="btnPdf" title="Opens the print dialog — choose Save as PDF for a file identical to this preview">Save as PDF</button>
        <button class="btn-print" type="button" id="btnPrint">Print</button>
        <button class="btn-close" type="button" id="btnClose">Close</button>
    </div>
    @endif

    @php
        $logoPath = public_path('images/logo.png');
        $logoSrc = file_exists($logoPath) ? ('data:image/png;base64,' . base64_encode(file_get_contents($logoPath))) : '';
        $isPreviewPad = ! empty($previewPadRows);
        $asOfLabel = $isPreviewPad
            ? '________'
            : (! empty($asOf)
                ? \Carbon\Carbon::parse($asOf)->format('F j, Y')
                : now('Asia/Manila')->format('F j, Y'));
        $footerEffectivity = $footerEffectivity ?? 'January 2025';
        $footerRev = $footerRev ?? '4';
        $letterNumber = $letterNumber ?? 'CSPC-F-DCC-03';
        // Form Templates preview: no type check. Live reports still default to internal.
        $checkedType = $isPreviewPad ? '' : ($checkedType ?? 'internal');
        $activeSub = $activeSub ?? '';
        $showAsOf = ! in_array($activeSub, ['internal_forms', 'external_docs', 'forms', 'logbooks'], true);
        $showFilterRule = in_array($activeSub, ['internal_forms', 'external_docs'], true);
        $showFilterBox = in_array($activeSub, ['forms', 'logbooks'], true);
        $allRows = collect($rows ?? [])->values()->all();
        // Form Templates preview: keep one sheet so JS can pad empty rows to the footer.
        $chunkSize = ! empty($previewPadRows) ? max(40, count($allRows) ?: 1) : 18;
        $pageChunks = $allRows === [] ? [[]] : array_chunk($allRows, $chunkSize);
        $totalPages = max(1, count($pageChunks));
        $colgroup = '<colgroup><col class="c1"><col class="c2"><col class="c3"><col class="c4"><col class="c5"><col class="c6"><col class="c7"></colgroup>';
        $startNo = 0;
    @endphp

    @foreach($pageChunks as $pageIndex => $pageRows)
        @php
            $pageNo = $pageIndex + 1;
            $pageRows = \App\Helpers\ReportHelper::withOriginatorRowspans($pageRows)->all();
        @endphp
        <div class="ml-sheet {{ $loop->last ? 'is-last' : '' }} {{ $activeSub === 'internal_forms' ? 'is-internal-forms' : '' }}">
            @if(!empty($isPdf))
                {{-- Dompdf fallback: table layout that mirrors the Chromium preview markup. --}}
                <table class="pdf-hdr">
                    <tr>
                        <td class="pdf-logo">
                            @if($logoSrc)
                                <img src="{{ $logoSrc }}" alt="">
                            @endif
                        </td>
                        <td class="pdf-org">
                            {{ $republic ?? 'Republic of the Philippines' }}
                            <span class="pdf-name">{{ $institutionName ?? 'Camarines Sur Polytechnic Colleges' }}</span>
                            {{ $institutionAddress ?? 'Nabua, Camarines Sur' }}
                        </td>
                    </tr>
                </table>
                <table class="pdf-rule">
                    <tr>
                        <td class="pdf-line"><div class="pdf-line-bar"></div></td>
                        <td class="pdf-code"><b>{{ $letterNumber }}</b></td>
                    </tr>
                </table>
                <div class="pdf-title">DOCUMENT MASTERLIST</div>
                @if($showAsOf)
                    <div class="pdf-asof">As of {{ $asOfLabel }}</div>
                @endif
                <table class="pdf-filters {{ $showAsOf ? 'is-with-asof' : '' }}{{ $showFilterRule ? ' has-rule' : '' }}{{ $showFilterBox ? ' has-box' : '' }}">
                    <tr>
                        <td><span class="pdf-cb">{{ $checkedType === 'internal' ? '/' : '' }}</span>Internal</td>
                        <td><span class="pdf-cb">{{ $checkedType === 'external' ? '/' : '' }}</span>External</td>
                        <td><span class="pdf-cb">{{ $checkedType === 'forms' ? '/' : '' }}</span>Forms</td>
                        <td><span class="pdf-cb">{{ $checkedType === 'logbooks' ? '/' : '' }}</span>Logbooks</td>
                    </tr>
                </table>
                @if($showFilterRule)
                    <div class="pdf-filter-rule"></div>
                @endif
                <table class="pdf-table pdf-thead">
                    <tr>
                        <th class="c1">Item<br>No.</th>
                        <th class="c2">Doc. No.</th>
                        <th class="c3">Rev<br>No.</th>
                        <th class="c4">Document Title</th>
                        <th class="c5">Effectivity<br>Date</th>
                        <th class="c6">Originator</th>
                        <th class="c7">No.<br>of pages</th>
                    </tr>
                </table>
                <div class="pdf-thead-gap"></div>
                <table class="pdf-table">
                    <tbody>
                        @forelse($pageRows as $row)
                            @php
                                $item = is_array($row) ? ($row['item_no'] ?? '') : ($row->item_no ?? '');
                                $showSeriesSep = is_array($row)
                                    ? ! empty($row['show_series_separator'])
                                    : ! empty($row->show_series_separator);
                                $origSkip = is_array($row)
                                    ? ! empty($row['originator_skip'])
                                    : ! empty($row->originator_skip);
                                $origSpan = (int) (is_array($row)
                                    ? ($row['originator_rowspan'] ?? 1)
                                    : ($row->originator_rowspan ?? 1));
                                $origName = is_array($row) ? ($row['originator'] ?? '') : ($row->originator ?? '');
                            @endphp
                            @if($showSeriesSep)
                                <tr class="series-sep"><td class="c1">&nbsp;</td><td class="c2">&nbsp;</td><td class="c3">&nbsp;</td><td class="c4">&nbsp;</td><td class="c5">&nbsp;</td><td class="c6">&nbsp;</td><td class="c7">&nbsp;</td></tr>
                            @endif
                            <tr>
                                <td class="c1">{{ $item !== '' && $item !== null ? $item : '' }}</td>
                                <td class="c2 is-doc-no is-center"><b>{{ is_array($row) ? ($row['doc_no'] ?? '—') : ($row->doc_no ?? '—') }}</b></td>
                                <td class="c3 is-center">{{ is_array($row) ? ($row['rev_no'] ?? '—') : ($row->rev_no ?? '—') }}</td>
                                @php
                                    $mlTitleText = is_array($row) ? ($row['doc_title'] ?? '—') : ($row->doc_title ?? '—');
                                    $mlNoteRaw = trim((string) (is_array($row) ? ($row['masterlist_note'] ?? '') : ($row->masterlist_note ?? '')));
                                    $mlNoteFormatted = $mlNoteRaw !== ''
                                        ? ((str_starts_with($mlNoteRaw, '(') && str_ends_with($mlNoteRaw, ')')) ? $mlNoteRaw : '(' . $mlNoteRaw . ')')
                                        : '';
                                @endphp
                                <td class="c4 is-title is-center">{{ $mlTitleText }}@if($mlNoteFormatted !== '') <span style="color:#dc2626;font-size:9pt;font-weight:400;">{{ $mlNoteFormatted }}</span>@endif</td>
                                <td class="c5 is-center">{{ is_array($row) ? ($row['effectivity_date'] ?? '—') : ($row->effectivity_date ?? '—') }}</td>
                                @unless($origSkip)
                                    <td class="c6 is-originator {{ $origSpan > 1 ? 'is-span' : '' }}" @if($origSpan > 1) rowspan="{{ $origSpan }}" @endif>
                                        <x-dcs.originator-lines :name="$origName" :empty="!empty($previewPadRows) ? '' : '—'" />
                                    </td>
                                @endunless
                                <td class="c7">{{ is_array($row) ? ($row['no_pages'] ?? '—') : ($row->no_pages ?? '—') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="ml-empty">No records found for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="pdf-footer">
                    <div class="pdf-footer-line"></div>
                    <table class="pdf-ft">
                        <tr>
                            <td class="l">Effectivity Date: <b>{{ $footerEffectivity }}</b></td>
                            <td class="c">Rev. <b>{{ $footerRev }}</b></td>
                            <td class="r">Page&nbsp;<b>{{ $pageNo }}</b>&nbsp;of&nbsp;<b>{{ $totalPages }}</b></td>
                        </tr>
                    </table>
                </div>
            @else
            <div class="ml-hdr">
                @if($logoSrc)
                    <span class="ml-logo-cell">
                        <img src="{{ $logoSrc }}" alt="" class="ml-logo">
                    </span>
                @endif
                <div class="ml-hdr-text">
                    <div class="ml-hdr-republic">{{ $republic ?? 'Republic of the Philippines' }}</div>
                    <div class="ml-hdr-name">{{ $institutionName ?? 'Camarines Sur Polytechnic Colleges' }}</div>
                    <div class="ml-hdr-location">{{ $institutionAddress ?? 'Nabua, Camarines Sur' }}</div>
                </div>
                <div class="ml-hdr-rule">
                    <span class="ml-hdr-rule-line"></span>
                    <span class="ml-hdr-code"><b>{{ $letterNumber }}</b></span>
                </div>
            </div>

            <div class="ml-body">
                <div class="ml-title">DOCUMENT MASTERLIST</div>
                @if($showAsOf)
                    <div class="ml-asof">As of {{ $asOfLabel }}</div>
                @endif
                <div class="ml-filters {{ $showAsOf ? '' : 'is-no-asof' }}{{ $showFilterRule ? ' has-rule' : '' }}{{ $showFilterBox ? ' has-box' : '' }}">
                    <span class="ml-fi"><span class="ml-cb">{{ $checkedType === 'internal' ? '/' : '' }}</span>Internal</span>
                    <span class="ml-fi is-external"><span class="ml-cb">{{ $checkedType === 'external' ? '/' : '' }}</span>External</span>
                    <span class="ml-fi is-forms"><span class="ml-cb">{{ $checkedType === 'forms' ? '/' : '' }}</span>Forms</span>
                    <span class="ml-fi is-logbooks"><span class="ml-cb">{{ $checkedType === 'logbooks' ? '/' : '' }}</span>Logbooks</span>
                </div>
                @if($showFilterRule)
                    <div class="ml-filter-rule"></div>
                @endif

                <table class="ml-table ml-thead">
                    @if(empty($isDompdf)){!! $colgroup !!}@endif
                    <thead>
                        <tr>
                            <th class="c1">Item<br>No.</th>
                            <th class="c2">Doc. No.</th>
                            <th class="c3">Rev<br>No.</th>
                            <th class="c4">Document Title</th>
                            <th class="c5">Effectivity<br>Date</th>
                            <th class="c6">Originator</th>
                            <th class="c7">No.<br>of pages</th>
                        </tr>
                    </thead>
                </table>
                <div class="ml-thead-gap"></div>
                <table class="ml-table">
                    @if(empty($isDompdf)){!! $colgroup !!}@endif
                    <tbody>
                        @forelse($pageRows as $i => $row)
                            @php
                                $item = is_array($row) ? ($row['item_no'] ?? '') : ($row->item_no ?? '');
                                $showSeriesSep = is_array($row)
                                    ? ! empty($row['show_series_separator'])
                                    : ! empty($row->show_series_separator);
                                $origSkip = is_array($row)
                                    ? ! empty($row['originator_skip'])
                                    : ! empty($row->originator_skip);
                                $origSpan = (int) (is_array($row)
                                    ? ($row['originator_rowspan'] ?? 1)
                                    : ($row->originator_rowspan ?? 1));
                                $origName = is_array($row) ? ($row['originator'] ?? '') : ($row->originator ?? '');
                            @endphp
                            @if($showSeriesSep)
                                <tr class="series-sep"><td class="c1">&nbsp;</td><td class="c2">&nbsp;</td><td class="c3">&nbsp;</td><td class="c4">&nbsp;</td><td class="c5">&nbsp;</td><td class="c6">&nbsp;</td><td class="c7">&nbsp;</td></tr>
                            @endif
                            <tr>
                                <td class="c1">{{ $item !== '' && $item !== null ? $item : '' }}</td>
                                <td class="c2 is-doc-no is-center"><b>{{ is_array($row) ? ($row['doc_no'] ?? '—') : ($row->doc_no ?? '—') }}</b></td>
                                <td class="c3 is-center">{{ is_array($row) ? ($row['rev_no'] ?? '—') : ($row->rev_no ?? '—') }}</td>
                                @php
                                    $mlTitleText = is_array($row) ? ($row['doc_title'] ?? '—') : ($row->doc_title ?? '—');
                                    $mlNoteRaw = trim((string) (is_array($row) ? ($row['masterlist_note'] ?? '') : ($row->masterlist_note ?? '')));
                                    $mlNoteFormatted = $mlNoteRaw !== ''
                                        ? ((str_starts_with($mlNoteRaw, '(') && str_ends_with($mlNoteRaw, ')')) ? $mlNoteRaw : '(' . $mlNoteRaw . ')')
                                        : '';
                                @endphp
                                <td class="c4 is-title is-center">{{ $mlTitleText }}@if($mlNoteFormatted !== '') <span style="color:#dc2626;font-size:9pt;font-weight:400;">{{ $mlNoteFormatted }}</span>@endif</td>
                                <td class="c5 is-center">{{ is_array($row) ? ($row['effectivity_date'] ?? '—') : ($row->effectivity_date ?? '—') }}</td>
                                @unless($origSkip)
                                    <td class="c6 is-originator {{ $origSpan > 1 ? 'is-span' : '' }}" @if($origSpan > 1) rowspan="{{ $origSpan }}" @endif>
                                        <x-dcs.originator-lines :name="$origName" :empty="!empty($previewPadRows) ? '' : '—'" />
                                    </td>
                                @endunless
                                <td class="c7">{{ is_array($row) ? ($row['no_pages'] ?? '—') : ($row->no_pages ?? '—') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="ml-empty">No records found for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="ml-footer">
                <div class="ml-footer-line"></div>
                <table class="ml-ft">
                    <tr>
                        <td class="ml-ft-date">Effectivity Date: <strong>{{ $footerEffectivity }}</strong></td>
                        <td class="ml-ft-rev">Rev. <strong>{{ $footerRev }}</strong></td>
                        <td class="ml-ft-page">Page <strong>{{ $pageNo }}</strong> of <strong>{{ $totalPages }}</strong></td>
                    </tr>
                </table>
            </div>
            @endif
        </div>
        @php $startNo += count($pageRows); @endphp
    @endforeach

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var t = document.getElementById('toolbar');
            if (t) t.classList.add('visible');

            var btnPdf = document.getElementById('btnPdf');
            if (btnPdf) btnPdf.addEventListener('click', function(e) {
                e.preventDefault();
                // Real PDF download (Chromium), not the browser print dialog.
                var p = new URLSearchParams(window.location.search);
                p.set('format', 'pdf');
                p.delete('autoPrint');
                p.delete('saveAsPdf');
                p.delete('embed');
                var url = window.location.pathname + '?' + p.toString();
                var a = document.createElement('a');
                a.href = url;
                a.rel = 'noopener';
                a.download = '';
                document.body.appendChild(a);
                a.click();
                a.remove();
            });
            var btnPrint = document.getElementById('btnPrint');
            if (btnPrint) btnPrint.addEventListener('click', function(e) {
                e.preventDefault();
                window.print();
            });
            var btnClose = document.getElementById('btnClose');
            if (btnClose) btnClose.addEventListener('click', function() { window.close(); });

            // autoPrint only for Print Report — never for PDF download.
            var params = new URLSearchParams(window.location.search);
            if (params.get('autoPrint') === '1' && params.get('format') !== 'pdf' && !params.get('saveAsPdf')) {
                setTimeout(function() { window.print(); }, 300);
            }

            padMasterlistPreviewRows();
        });

        /**
         * Form Templates preview: fill empty rows until ~1 row above the footer.
         */
        function padMasterlistPreviewRows() {
            if (!document.body.classList.contains('is-preview-pad')) return;

            document.querySelectorAll('.ml-sheet').forEach(function (sheet) {
                var footer = sheet.querySelector('.ml-footer');
                var tables = sheet.querySelectorAll('.ml-table:not(.ml-thead)');
                var table = tables[tables.length - 1] || null;
                var tbody = table ? table.querySelector('tbody') : null;
                if (!footer || !table || !tbody) return;

                // Drop the "No records" placeholder so we can pad real empty cells.
                var emptyMsg = tbody.querySelector('tr td.ml-empty');
                if (emptyMsg && emptyMsg.parentElement) {
                    emptyMsg.parentElement.remove();
                }

                var sample = tbody.querySelector('tr');
                var colCount = sample ? sample.children.length : 7;
                var guard = 0;

                function rowH() {
                    var row = tbody.querySelector('tr');
                    if (!row) return 16;
                    var h = row.getBoundingClientRect().height;
                    return h > 0 ? h : 16;
                }

                while (guard < 80) {
                    var free = footer.getBoundingClientRect().top - table.getBoundingClientRect().bottom;
                    var rh = rowH();
                    if (free < (rh * 1.5)) break;

                    var tr = document.createElement('tr');
                    for (var c = 0; c < colCount; c++) {
                        var td = document.createElement('td');
                        if (c === 1 || c === 2 || c === 3 || c === 4) td.className = 'is-center';
                        if (c === 1) td.className = 'is-doc-no is-center';
                        if (c === 3) td.className = 'is-title is-center';
                        if (c === 5) td.className = 'is-originator';
                        tr.appendChild(td);
                    }
                    tbody.appendChild(tr);
                    guard++;
                }
            });
        }
    </script>
</body>
</html>
