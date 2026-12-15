@props(['transactionId' => null])

@php
    $auditLogs = \App\Services\DtsCancellationService::getTransactionAuditLogs($transactionId ? (string) $transactionId : null);
@endphp

<div class="dts-im-table-wrap">
    <table class="dts-im-table">
        <thead>
            <tr>
                <th style="width: 45px; text-align: center;">#</th>
                <th style="width: 210px;">Station / Office</th>
                <th style="width: 130px;">Event</th>
                <th style="width: 155px;">Date In</th>
                <th style="width: 155px;">Date Out</th>
                <th style="width: 150px;">Performed By</th>
                <th>Notes / Remarks</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($auditLogs as $idx => $log)
                <tr style="{{ $log['is_pending_receipt'] ? 'background: #f0f9ff;' : '' }}">
                    <td style="text-align: center;">
                        <span class="dts-im-step-num">{{ $idx + 1 }}</span>
                    </td>
                    <td>
                        <div style="display: flex; align-items: center; gap: 4px; flex-wrap: wrap;">
                            <span class="dts-im-office-badge">{{ $log['office_code'] }}</span>
                            @if ($log['office_name'] !== $log['office_code'])
                                <span style="font-weight: 600; color: #1e293b;">{{ $log['office_name'] }}</span>
                            @endif
                        </div>
                    </td>
                    <td style="white-space: nowrap;">
                        <span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: {{ $log['badge_bg'] }}; color: {{ $log['badge_color'] }};">
                            {{ $log['event_label'] }}
                        </span>
                    </td>
                    <td style="white-space: nowrap;">
                        <div style="font-weight: 600; color: {{ $log['date_in'] ? '#1e293b' : '#94a3b8' }}; font-size: 12px;">
                            {{ $log['date_in'] ?? ($log['is_pending_receipt'] ? 'Not yet received' : '—') }}
                        </div>
                    </td>
                    <td style="white-space: nowrap;">
                        <div style="font-weight: 600; color: {{ $log['date_out'] ? '#1e293b' : '#94a3b8' }}; font-size: 12px;">
                            {{ $log['date_out'] ?? '—' }}
                        </div>
                    </td>
                    <td>
                        @if ($log['performed_by_name'] === 'System')
                            <div class="dts-im-user-badge">
                                <i class="fa-solid fa-robot" style="color: #0284c7; font-size: 11px;"></i>
                                <span>System</span>
                            </div>
                        @elseif ($log['performed_by_name'] !== '—')
                            <div class="dts-im-user-badge">
                                <i class="fa-solid fa-user-check" style="color: #10b981; font-size: 11px;"></i>
                                <span>{{ $log['performed_by_name'] }}</span>
                            </div>
                        @else
                            <span style="color: #94a3b8; font-size: 12px;">—</span>
                        @endif
                    </td>
                    <td style="font-size: 12px; color: #334155; line-height: 1.45;">
                        {{ $log['notes'] }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 24px; color: #94a3b8; font-size: 13px;">
                        No audit log entries recorded for this transaction yet.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
