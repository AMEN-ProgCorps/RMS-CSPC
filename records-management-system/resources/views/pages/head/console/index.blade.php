<?php

use App\Services\HeadConsoleService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.head')] #[Title('Head Console - Office Dashboard')] class extends Component {
    public string $timeRange = 'month'; // 'week' | 'month' | 'year'
    public ?int $selectedOfficeId = null;

    public function mount(): void
    {
        $user = Auth::user();
        if (!HeadConsoleService::canAccess($user)) {
            $this->redirect(route('portal'));
            return;
        }

        $office = HeadConsoleService::resolveTargetOffice($user);
        $this->selectedOfficeId = $office?->id ? (int) $office->id : null;
    }

    public function updatedSelectedOfficeId($value): void
    {
        $user = Auth::user();
        if ($user && HeadConsoleService::isAdminViewer($user) && $value) {
            HeadConsoleService::resolveTargetOffice($user, (int) $value);
        }
    }

    public function setTimeRange(string $range): void
    {
        if (in_array($range, ['week', 'month', 'year'], true)) {
            $this->timeRange = $range;
        }
    }

    public function with(): array
    {
        $user = Auth::user();
        $isAdmin = HeadConsoleService::isAdminViewer($user);
        $targetOffice = $user ? HeadConsoleService::resolveTargetOffice($user, $isAdmin ? $this->selectedOfficeId : null) : null;
        $switchableOffices = $isAdmin ? HeadConsoleService::getSwitchableOffices() : collect();

        $telemetry = ['labels' => [], 'cards' => []];
        $needsAttention = [];

        if ($targetOffice) {
            $telemetry = HeadConsoleService::getDashboardTelemetry(
                (int) $targetOffice->id,
                (string) $targetOffice->office_code,
                $this->timeRange
            );
            $needsAttention = HeadConsoleService::getNeedsAttentionFeed(
                (int) $targetOffice->id,
                (string) $targetOffice->office_code
            );
        }

        return [
            'isAdmin'           => $isAdmin,
            'targetOffice'      => $targetOffice,
            'switchableOffices' => $switchableOffices,
            'labels'            => $telemetry['labels'],
            'cards'             => $telemetry['cards'],
            'needsAttention'    => $needsAttention,
        ];
    }
};
?>
<div style="padding: 20px 24px; max-width: 1440px; margin: 0 auto; display: flex; flex-direction: column; gap: 18px;">
    <style>
        .hc-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        .hc-grid-main { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 18px; align-items: start; }
        .hc-cards-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .hc-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; box-shadow: 0 1px 2px rgba(15,23,42,0.04); transition: border-color 0.15s, box-shadow 0.15s; }
        .hc-card:hover { border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(15,23,42,0.06); }
        .hc-panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; box-shadow: 0 1px 2px rgba(15,23,42,0.04); }
        .hc-pill { padding: 5px 12px; border-radius: 7px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid #cbd5e1; background: #f8fafc; color: #475569; }
        .hc-pill.active { background: #0284c7; border-color: #0284c7; color: #ffffff; }
        [data-theme="dark"] .hc-card, [data-theme="dark"] .hc-panel { background: #1e293b; border-color: #334155; color: #e2e8f0; }
        [data-theme="dark"] .hc-pill { background: #0f172a; border-color: #334155; color: #cbd5e1; }
        @media (max-width: 1120px) { .hc-grid-main { grid-template-columns: 1fr; } }
        @media (max-width: 680px) { .hc-cards-grid { grid-template-columns: 1fr; } }
    </style>

    <!-- Header Bar -->
    <div class="hc-header">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-chart-line" style="color: #0284c7;"></i>
                    <span>Office Dashboard</span>
                </h1>
                @if($targetOffice)
                    <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                        {{ $targetOffice->office_name }} ({{ $targetOffice->office_code }})
                    </span>
                @endif
            </div>
            <p style="margin: 4px 0 0; font-size: 12.5px; color: #64748b;">
                Live office-scoped telemetry, edit-access requests, and items needing attention.
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            @if($isAdmin && $switchableOffices->isNotEmpty())
                <div style="display: flex; align-items: center; gap: 6px; background: #fffbeb; border: 1px solid #fcd34d; padding: 4px 10px; border-radius: 8px;">
                    <i class="fa-solid fa-building" style="color: #d97706; font-size: 12px;"></i>
                    <span style="font-size: 11px; font-weight: 700; color: #92400e;">Inspect Office:</span>
                    <select wire:model.live="selectedOfficeId" style="border: none; background: transparent; font-size: 12px; font-weight: 700; color: #0f172a; outline: none; cursor: pointer;">
                        @foreach($switchableOffices as $off)
                            <option value="{{ $off->id }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div style="display: flex; gap: 5px;">
                <button type="button" wire:click="setTimeRange('week')" class="hc-pill {{ $timeRange === 'week' ? 'active' : '' }}">7 Days</button>
                <button type="button" wire:click="setTimeRange('month')" class="hc-pill {{ $timeRange === 'month' ? 'active' : '' }}">Month</button>
                <button type="button" wire:click="setTimeRange('year')" class="hc-pill {{ $timeRange === 'year' ? 'active' : '' }}">Year</button>
            </div>
        </div>
    </div>

    @if(!$targetOffice)
        <div class="hc-panel" style="text-align: center; padding: 40px 20px; color: #64748b;">
            <i class="fa-solid fa-building-circle-exclamation" style="font-size: 28px; color: #f59e0b; margin-bottom: 10px;"></i>
            <div style="font-weight: 700; font-size: 15px; color: #0f172a;">No Office Assigned</div>
            <div style="font-size: 13px; margin-top: 4px;">Your account is not assigned to an active office yet. Please contact a System Administrator.</div>
        </div>
    @else
        <!-- Main 2-Column Layout: Graphs (Left) + Needs Attention (Right) -->
        <div class="hc-grid-main">
            <!-- Left: 2x3 Graph Cards + Quick Links -->
            <div style="display: flex; flex-direction: column; gap: 16px;">
                <div class="hc-cards-grid">
                    @foreach($cards as $card)
                        @php
                            $pts = $card['points'] ?? [];
                            $n = count($pts);
                            $maxVal = max(1, !empty($pts) ? max($pts) : 1);
                            $w = 240;
                            $h = 56;
                            $padX = 4;
                            $padY = 6;
                            $stepX = $n > 1 ? ($w - $padX * 2) / ($n - 1) : 0;
                            $coords = [];
                            foreach ($pts as $idx => $val) {
                                $x = round($padX + ($idx * $stepX), 1);
                                $y = round($h - $padY - (($val / $maxVal) * ($h - $padY * 2)), 1);
                                $coords[] = "{$x},{$y}";
                            }
                            $polyline = implode(' ', $coords);
                            $areaPoints = !empty($coords) ? "{$padX},{$h} {$polyline} " . round($padX + (($n - 1) * $stepX), 1) . ",{$h}" : '';
                        @endphp
                        <div class="hc-card">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;">
                                <div>
                                    <div style="font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.03em;">{{ $card['title'] }}</div>
                                    <div style="font-size: 28px; font-weight: 800; color: #0f172a; line-height: 1.15; margin-top: 4px;">{{ number_format($card['value']) }}</div>
                                    <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">{{ $card['subtitle'] }}</div>
                                </div>
                                <div style="width: 36px; height: 36px; border-radius: 9px; background: {{ $card['bg'] }}; color: {{ $card['color'] }}; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">
                                    <i class="fa-solid {{ $card['icon'] }}"></i>
                                </div>
                            </div>

                            <!-- Inline SVG Area Sparkline -->
                            <div style="margin-top: 4px;">
                                <svg viewBox="0 0 {{ $w }} {{ $h }}" style="width: 100%; height: 58px; overflow: visible;">
                                    @if($areaPoints !== '')
                                        <polygon points="{{ $areaPoints }}" fill="{{ $card['color'] }}" fill-opacity="0.12" />
                                        <polyline points="{{ $polyline }}" fill="none" stroke="{{ $card['color'] }}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
                                    @endif
                                </svg>
                                @if(!empty($labels))
                                    <div style="display: flex; justify-content: space-between; font-size: 10px; color: #94a3b8; margin-top: 2px;">
                                        <span>{{ $labels[0] ?? '' }}</span>
                                        <span>{{ $labels[(int) floor(count($labels) / 2)] ?? '' }}</span>
                                        <span>{{ $labels[count($labels) - 1] ?? '' }}</span>
                                    </div>
                                @endif
                            </div>

                            @if(!empty($card['url']))
                                <div style="border-top: 1px solid #f1f5f9; padding-top: 8px; display: flex; justify-content: flex-end;">
                                    <a href="{{ $card['url'] }}" style="font-size: 11.5px; font-weight: 700; color: {{ $card['color'] }}; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                        Open Queue <i class="fa-solid fa-arrow-right" style="font-size: 10px;"></i>
                                    </a>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Quick Actions Strip -->
                <div class="hc-panel" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 12.5px; font-weight: 700; color: #334155;">Quick Office Actions</span>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="{{ route('head.requests') }}" style="padding: 6px 12px; border-radius: 7px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d; font-size: 12px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-key"></i> Review Edit Requests
                        </a>
                        <a href="{{ route('head.tasks') }}" style="padding: 6px 12px; border-radius: 7px; background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; font-size: 12px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-plus"></i> Assign Office Task
                        </a>
                        <a href="{{ route('head.activity') }}" style="padding: 6px 12px; border-radius: 7px; background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 12px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-clock-rotate-left"></i> View Office Logs
                        </a>
                        <a href="{{ route('head.staff') }}" style="padding: 6px 12px; border-radius: 7px; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 12px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-users"></i> Staff Roster
                        </a>
                    </div>
                </div>
            </div>

            <!-- Right: Needs Attention Live Feed -->
            <div class="hc-panel" style="display: flex; flex-direction: column; gap: 12px;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <h2 style="margin: 0; font-size: 14.5px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 7px;">
                        <i class="fa-solid fa-bell" style="color: #f59e0b;"></i>
                        <span>Needs Attention</span>
                    </h2>
                    <span style="font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: {{ count($needsAttention) > 0 ? '#fef3c7' : '#ecfdf5' }}; color: {{ count($needsAttention) > 0 ? '#b45309' : '#047857' }};">
                        {{ count($needsAttention) }} {{ count($needsAttention) === 1 ? 'item' : 'items' }}
                    </span>
                </div>

                @forelse($needsAttention as $item)
                    <a href="{{ $item['url'] }}" style="display: flex; flex-direction: column; gap: 4px; padding: 10px 12px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; text-decoration: none; color: inherit;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                            <span style="font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 4px; background: {{ $item['badge_bg'] }}; color: {{ $item['badge_fg'] }};">
                                {{ $item['badge'] }}
                            </span>
                            @if(!empty($item['timestamp']))
                                <span style="font-size: 10.5px; color: #94a3b8;">{{ \Carbon\Carbon::parse($item['timestamp'])->diffForHumans() }}</span>
                            @endif
                        </div>
                        <div style="font-size: 12.5px; font-weight: 700; color: #0f172a;">{{ $item['title'] }}</div>
                        <div style="font-size: 11.5px; color: #64748b; line-height: 1.35;">{{ $item['meta'] }}</div>
                    </a>
                @empty
                    <div style="text-align: center; padding: 28px 12px; color: #64748b;">
                        <i class="fa-solid fa-circle-check" style="font-size: 26px; color: #10b981; margin-bottom: 8px;"></i>
                        <div style="font-size: 13px; font-weight: 700; color: #0f172a;">All Caught Up!</div>
                        <div style="font-size: 12px; margin-top: 2px;">No pending edit requests, overdue tasks, or waiting DTS items in {{ $targetOffice->office_code }}.</div>
                    </div>
                @endforelse
            </div>
        </div>
    @endif
</div>
