<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CSPC DCS — Controlled Copy Request &amp; Lost Document Register</title>
    <style>
        @page { size: landscape; margin: 8mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: Arial, Helvetica, sans-serif; color: #0f172a; font-size: 10.5px; margin: 0; padding: 24px 32px; }
        .hdr { text-align: center; margin-bottom: 16px; border-bottom: 2px solid #043899; padding-bottom: 10px; }
        .hdr h1 { margin: 0; font-size: 15px; color: #043899; text-transform: uppercase; letter-spacing: 0.03em; }
        .hdr p { margin: 4px 0 0; font-size: 10.5px; color: #475569; }
        .meta { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 10px; color: #334155; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; vertical-align: top; line-height: 1.35; }
        th { background: #043899; color: #fff; font-weight: 700; font-size: 10px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .no-print { margin-bottom: 14px; text-align: right; }
        @media print {
            body { padding: 10mm 12mm; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" style="padding:7px 14px;background:#043899;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer;">Print Register</button>
    </div>
    <div class="hdr">
        <h1>Camarines Sur Polytechnic Colleges — Records &amp; FOI Unit</h1>
        <p>ISO 9001:2015 Controlled Copy Request, Secure File Sharing &amp; Lost Document Register</p>
    </div>
    <div class="meta">
        <span>Generated: {{ $generatedAt }}</span>
        <span>Total Records: {{ count($requests) }} &middot; Lost Copy Incidents ({{ date('Y') }}): {{ $stats['lost_this_year'] ?? 0 }}</span>
    </div>
    <table>
        <thead>
            <tr>
                <th>Ref No.</th>
                <th>Date Requested</th>
                <th>Requester</th>
                <th>Office</th>
                <th>Document No. &amp; Rev.</th>
                <th>Document Title</th>
                <th>Reason</th>
                <th>Format</th>
                <th>Date Issued / Given</th>
                <th>Processed By</th>
                <th>Received / Downloads</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($requests as $r)
                <tr>
                    <td><strong>{{ $r['reference_no'] }}</strong></td>
                    <td>{{ $r['created_date_short'] }}</td>
                    <td>{{ $r['requested_by_name'] }}</td>
                    <td>{{ $r['office_name'] ?: $r['office_code'] }}</td>
                    <td>{{ $r['document_no'] }} (Rev {{ $r['revision_no'] }})</td>
                    <td>{{ $r['document_title'] }}</td>
                    <td>{{ $r['reason_label'] }}</td>
                    <td>{{ $r['copy_format_label'] }}</td>
                    <td>{{ $r['released_date_short'] }}</td>
                    <td>{{ $r['processed_by_name'] ?: '—' }}</td>
                    <td>
                        @if($r['copy_format'] === 'hard')
                            {{ $r['received_at'] ?: 'Pending pickup' }}
                        @else
                            {{ $r['download_count'] }} dl{{ $r['last_downloaded_at'] ? ' · ' . $r['last_downloaded_at'] : '' }}
                        @endif
                    </td>
                    <td>{{ $r['status_label'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" style="text-align:center;padding:18px;color:#64748b;">No records found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
