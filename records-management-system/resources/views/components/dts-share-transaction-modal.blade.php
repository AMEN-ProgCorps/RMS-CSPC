<?php

use App\Services\DtsChatShareService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public bool $isOpen = false;
    public string $transactionId = '';
    public string $controlNumber = '';
    public string $subject = '';
    public string $search = '';
    public string $sectionTitle = 'Recent';

    /** @var array<int, array<string, mixed>> Unified list of Recent / Search items (GCs + People) */
    public array $items = [];

    /** @var array<int, bool> Map of recipient account_id => true once sent */
    public array $sentUserIds = [];

    /** @var array<string, bool> Map of channel conv_id (office_X / gc_X) => true once sent */
    public array $sentChannels = [];

    public ?string $errorMessage = null;

    public function openModal(string $transactionId, string $controlNumber = '', string $subject = ''): void
    {
        $this->transactionId = trim($transactionId);
        $this->controlNumber = trim($controlNumber);
        $this->subject = trim($subject);
        $this->search = '';
        $this->sentUserIds = [];
        $this->sentChannels = [];
        $this->errorMessage = null;
        $this->isOpen = true;

        $this->loadRecipients();
    }

    public function closeModal(): void
    {
        $this->isOpen = false;
        $this->search = '';
        $this->errorMessage = null;
    }

    public function updatedSearch(): void
    {
        if ($this->isOpen) {
            $this->loadRecipients();
        }
    }

    public function loadRecipients(): void
    {
        $userId = (int) (Auth::id() ?? 0);
        if ($userId <= 0) {
            $this->items = [];
            return;
        }

        $result = DtsChatShareService::getRecipients($userId, $this->search, 18);
        $this->sectionTitle = $result['section'];
        $this->items = $result['items'] ?? [];
    }

    public function sendToChannel(string $convId): void
    {
        $this->errorMessage = null;
        $convId = trim($convId);

        if ($convId === '' || ! empty($this->sentChannels[$convId])) {
            return;
        }

        $user = Auth::user();
        $senderId = (int) ($user?->id ?? 0);
        if ($senderId <= 0) {
            $this->errorMessage = 'You must be signed in to share transactions.';
            return;
        }

        $isSuperAdmin = (bool) ($user?->permissions?->is_sadm ?? false);
        $result = DtsChatShareService::sendTransactionLinkToChannel($senderId, $convId, $this->transactionId, $isSuperAdmin);

        if (! empty($result['success'])) {
            $this->sentChannels[$convId] = true;
        } else {
            $this->errorMessage = $result['error'] ?? 'Could not send transaction link to group chat.';
        }
    }

    public function sendTo(int $targetUserId): void
    {
        $this->errorMessage = null;

        if (! empty($this->sentUserIds[$targetUserId])) {
            return;
        }

        $senderId = (int) (Auth::id() ?? 0);
        if ($senderId <= 0) {
            $this->errorMessage = 'You must be signed in to share transactions.';
            return;
        }

        $result = DtsChatShareService::sendTransactionLink($senderId, $targetUserId, $this->transactionId);

        if (! empty($result['success'])) {
            $this->sentUserIds[$targetUserId] = true;
        } else {
            $this->errorMessage = $result['error'] ?? 'Could not send transaction link.';
        }
    }
};
?>

<div
    x-data="{
        open: false,
        loadingList: false,
        loadFailed: false,
        lastPayload: null,
        txCtrl: '',
        txSubj: '',
        openInstant(d) {
            this.lastPayload = d || {};
            this.txCtrl = this.lastPayload.controlNumber || '';
            this.txSubj = this.lastPayload.subject || '';
            this.open = true;
            this.loadingList = true;
            this.loadFailed = false;
            $wire.openModal(this.lastPayload.transactionId || '', this.txCtrl, this.txSubj)
                .catch(() => {
                    this.loadFailed = true;
                })
                .finally(() => {
                    this.loadingList = false;
                });
        },
        retryLoad() {
            if (this.lastPayload) {
                this.openInstant(this.lastPayload);
            }
        },
        closeInstant() {
            this.open = false;
            this.loadingList = false;
            this.loadFailed = false;
            $wire.closeModal();
        }
    }"
    x-on:open-dts-share-modal.window="openInstant($event.detail || {})"
    x-on:keydown.escape.window="if (open) { $event.stopPropagation(); closeInstant(); }"
>
    <div
        x-show="open"
        x-cloak
        class="dts-share-backdrop"
        x-on:click.self="closeInstant()"
        role="dialog"
        aria-modal="true"
        aria-labelledby="dts-share-modal-title"
        style="display: none;"
    >
        <div class="dts-share-card" x-on:click.stop>
            {{-- Header (Messenger Forward style) --}}
            <div class="dts-share-header">
                <h3 id="dts-share-modal-title" class="dts-share-title">Share</h3>
                <button
                    type="button"
                    class="dts-share-close-btn"
                    x-on:click="closeInstant()"
                    aria-label="Close share modal"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            {{-- Body --}}
            <div class="dts-share-body">
                {{-- Transaction Context Pill --}}
                <div class="dts-share-tx-pill" x-show="txCtrl || txSubj || {{ ($controlNumber !== '' || $subject !== '') ? 'true' : 'false' }}">
                    <i class="fa-solid fa-file-lines"></i>
                    <div class="dts-share-tx-meta">
                        <span class="dts-share-tx-ctrl" x-text="txCtrl || @js($controlNumber)"></span>
                        <span class="dts-share-tx-subj" x-text="txSubj || @js(\Illuminate\Support\Str::limit($subject, 70))"></span>
                    </div>
                </div>

                {{-- Search Input --}}
                <div class="dts-share-search-wrap">
                    <i class="fa-solid fa-magnifying-glass dts-share-search-icon"></i>
                    <input
                        type="text"
                        class="dts-share-search-input"
                        wire:model.live.debounce.250ms="search"
                        placeholder="Search for people and groups"
                        autocomplete="off"
                    />
                    @if ($search !== '')
                        <button
                            type="button"
                            class="dts-share-search-clear"
                            wire:click="$set('search', '')"
                            aria-label="Clear search"
                        >
                            <i class="fa-solid fa-circle-xmark"></i>
                        </button>
                    @endif
                </div>

                @if ($errorMessage)
                    <div class="dts-share-error">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span>{{ $errorMessage }}</span>
                    </div>
                @endif

                {{-- Section Label --}}
                <div class="dts-share-section-label">{{ $sectionTitle }}</div>

                {{-- Instant Skeleton while initial list loads --}}
                <div x-show="loadingList" class="dts-share-list">
                    @for ($s = 0; $s < 4; $s++)
                        <div class="dts-share-row">
                            <div class="dts-share-user">
                                <div class="dts-share-skel-circle"></div>
                                <div style="flex: 1; display: flex; flex-direction: column; gap: 6px;">
                                    <div class="dts-share-skel-line" style="width: 55%;"></div>
                                    <div class="dts-share-skel-line" style="width: 38%; height: 10px;"></div>
                                </div>
                            </div>
                            <div class="dts-share-skel-btn"></div>
                        </div>
                    @endfor
                </div>

                {{-- Load Error Fallback --}}
                <div x-show="!loadingList && loadFailed" class="dts-share-empty" style="display: none;">
                    <i class="fa-solid fa-triangle-exclamation" style="color: #dc2626;"></i>
                    <span>Could not load accounts. Please try again.</span>
                    <button type="button" class="dts-share-send-btn" x-on:click="retryLoad()" style="margin-top: 6px;">
                        Retry
                    </button>
                </div>

                {{-- Unified Scrollable List (GCs + People sorted by recency) --}}
                <div x-show="!loadingList && !loadFailed" class="dts-share-list" wire:loading.class="dts-share-list-loading" wire:target="search">
                        @forelse ($items as $item)
                            @php
                                $kind = (string) ($item['kind'] ?? 'dm');
                                $isChannel = $kind === 'office_gc' || $kind === 'custom_gc';
                                $rowKey = (string) ($item['key'] ?? ($isChannel ? ('channel:' . ($item['conv_id'] ?? '')) : ('dm:' . ($item['id'] ?? 0))));
                                $isSent = $isChannel
                                    ? ! empty($sentChannels[(string) ($item['conv_id'] ?? '')])
                                    : ! empty($sentUserIds[(int) ($item['id'] ?? 0)]);
                            @endphp
                            <div class="dts-share-row" wire:key="dts-share-item-{{ $rowKey }}">
                                <div class="dts-share-user">
                                    @if (! empty($item['avatar']))
                                        <img
                                            src="{{ $item['avatar'] }}"
                                            alt="{{ $item['name'] }}"
                                            class="dts-share-avatar"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                        />
                                        <div class="dts-share-avatar-fallback" style="display: none;">
                                            {{ $item['initials'] ?? 'GC' }}
                                        </div>
                                    @else
                                        <div class="dts-share-avatar-fallback">
                                            {{ $item['initials'] ?? 'U' }}
                                        </div>
                                    @endif

                                    <div class="dts-share-user-info">
                                        <div class="dts-share-user-name">{{ $item['name'] }}</div>
                                        @if (! empty($item['badge']) || ! empty($item['subtitle']))
                                            <div class="dts-share-user-sub">
                                                @if (! empty($item['badge']))
                                                    <span class="dts-share-office-tag">{{ $item['badge'] }}</span>
                                                @endif
                                                @if (! empty($item['subtitle']))
                                                    <span>{{ $item['subtitle'] }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                @if ($isSent)
                                    <button type="button" class="dts-share-send-btn dts-share-send-btn--sent" disabled>
                                        <i class="fa-solid fa-check"></i>
                                        <span>Sent</span>
                                    </button>
                                @elseif ($isChannel)
                                    @php $gcConvId = (string) ($item['conv_id'] ?? ''); @endphp
                                    <button
                                        type="button"
                                        class="dts-share-send-btn"
                                        wire:click="sendToChannel('{{ $gcConvId }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="sendToChannel('{{ $gcConvId }}')"
                                    >
                                        <span wire:loading.remove wire:target="sendToChannel('{{ $gcConvId }}')">Send</span>
                                        <span wire:loading wire:target="sendToChannel('{{ $gcConvId }}')">
                                            <i class="fa-solid fa-spinner fa-spin"></i>
                                        </span>
                                    </button>
                                @else
                                    @php $uid = (int) ($item['id'] ?? 0); @endphp
                                    <button
                                        type="button"
                                        class="dts-share-send-btn"
                                        wire:click="sendTo({{ $uid }})"
                                        wire:loading.attr="disabled"
                                        wire:target="sendTo({{ $uid }})"
                                    >
                                        <span wire:loading.remove wire:target="sendTo({{ $uid }})">Send</span>
                                        <span wire:loading wire:target="sendTo({{ $uid }})">
                                            <i class="fa-solid fa-spinner fa-spin"></i>
                                        </span>
                                    </button>
                                @endif
                            </div>
                        @empty
                            <div class="dts-share-empty">
                                <i class="fa-regular fa-user"></i>
                                <span>No matching people or group chats found.</span>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

    <style>
        .dts-share-skel-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e2e8f0;
            flex-shrink: 0;
            animation: dtsSharePulse 1.2s ease-in-out infinite;
        }
        .dts-share-skel-line {
            height: 12px;
            border-radius: 6px;
            background: #e2e8f0;
            animation: dtsSharePulse 1.2s ease-in-out infinite;
        }
        .dts-share-skel-btn {
            width: 74px;
            height: 32px;
            border-radius: 8px;
            background: #e2e8f0;
            flex-shrink: 0;
            animation: dtsSharePulse 1.2s ease-in-out infinite;
        }
        @keyframes dtsSharePulse {
            0%, 100% { opacity: 0.55; }
            50% { opacity: 1; }
        }
        [data-theme="dark"] .dts-share-skel-circle,
        [data-theme="dark"] .dts-share-skel-line,
        [data-theme="dark"] .dts-share-skel-btn {
            background: #334155;
        }
        .dts-share-backdrop {
            position: fixed;
            inset: 0;
            z-index: 10050;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(3px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .dts-share-card {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.28), 0 0 0 1px rgba(15, 23, 42, 0.08);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            max-height: min(620px, 88vh);
            animation: dtsSharePop 0.16s ease-out;
        }
        @keyframes dtsSharePop {
            from { opacity: 0; transform: scale(0.96) translateY(6px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .dts-share-header {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px 52px;
            border-bottom: 1px solid #e2e8f0;
        }
        .dts-share-title {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
        }
        .dts-share-close-btn {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: none;
            background: #f1f5f9;
            color: #334155;
            font-size: 16px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .dts-share-close-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .dts-share-body {
            padding: 14px 18px 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            overflow: hidden;
            flex: 1;
        }
        .dts-share-tx-pill {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            border-radius: 10px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            color: #1d4ed8;
            font-size: 12.5px;
        }
        .dts-share-tx-meta {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .dts-share-tx-ctrl {
            font-weight: 700;
            color: #1e3a8a;
            line-height: 1.25;
        }
        .dts-share-tx-subj {
            color: #475569;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 12px;
        }
        .dts-share-search-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }
        .dts-share-search-icon {
            position: absolute;
            left: 14px;
            color: #64748b;
            font-size: 13px;
            pointer-events: none;
        }
        .dts-share-search-input {
            width: 100%;
            padding: 10px 36px 10px 38px;
            border-radius: 999px;
            border: 1px solid transparent;
            background: #f1f5f9;
            color: #0f172a;
            font-size: 14px;
            outline: none;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .dts-share-search-input:focus {
            background: #ffffff;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .dts-share-search-clear {
            position: absolute;
            right: 10px;
            border: none;
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            font-size: 14px;
            padding: 4px;
        }
        .dts-share-search-clear:hover {
            color: #475569;
        }
        .dts-share-error {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 8px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            font-size: 12.5px;
        }
        .dts-share-section-label {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            padding: 2px 2px 0;
        }
        .dts-share-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            overflow-y: auto;
            max-height: 340px;
            padding-right: 4px;
        }
        .dts-share-list-loading {
            opacity: 0.6;
        }
        .dts-share-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 8px 6px;
            border-radius: 10px;
            transition: background 0.15s ease;
        }
        .dts-share-row:hover {
            background: #f8fafc;
        }
        .dts-share-user {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
            flex: 1;
        }
        .dts-share-avatar,
        .dts-share-avatar-fallback {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            flex-shrink: 0;
            object-fit: cover;
        }
        .dts-share-avatar-fallback {
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            font-size: 13.5px;
            font-weight: 700;
            letter-spacing: 0.3px;
        }
        .dts-share-avatar-office {
            background: linear-gradient(135deg, #0ea5e9, #0284c7);
            font-size: 15px;
        }
        .dts-share-avatar-gc {
            background: linear-gradient(135deg, #8b5cf6, #6d28d9);
            font-size: 15px;
        }
        .dts-share-user-info {
            min-width: 0;
            flex: 1;
        }
        .dts-share-user-name {
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .dts-share-user-sub {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 11.5px;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 1px;
        }
        .dts-share-office-tag {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 4px;
            background: #e2e8f0;
            color: #334155;
            font-weight: 600;
            font-size: 10.5px;
            flex-shrink: 0;
        }
        .dts-share-send-btn {
            min-width: 78px;
            height: 34px;
            padding: 0 16px;
            border-radius: 8px;
            border: none;
            background: #0084ff;
            color: #ffffff;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            flex-shrink: 0;
            transition: background 0.15s ease, transform 0.1s ease;
        }
        .dts-share-send-btn:hover:not(:disabled) {
            background: #0073e6;
        }
        .dts-share-send-btn:active:not(:disabled) {
            transform: scale(0.97);
        }
        .dts-share-send-btn--sent {
            background: #e2e8f0;
            color: #16a34a;
            cursor: default;
        }
        .dts-share-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 36px 12px;
            color: #94a3b8;
            font-size: 13.5px;
        }
        .dts-share-empty i {
            font-size: 24px;
        }

        /* Dark Theme */
        [data-theme="dark"] .dts-share-card {
            background: #1e293b;
            box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.55), 0 0 0 1px rgba(148, 163, 184, 0.15);
        }
        [data-theme="dark"] .dts-share-header {
            border-bottom-color: #334155;
        }
        [data-theme="dark"] .dts-share-title,
        [data-theme="dark"] .dts-share-section-label,
        [data-theme="dark"] .dts-share-user-name {
            color: #f8fafc;
        }
        [data-theme="dark"] .dts-share-close-btn {
            background: #334155;
            color: #cbd5e1;
        }
        [data-theme="dark"] .dts-share-close-btn:hover {
            background: #475569;
            color: #ffffff;
        }
        [data-theme="dark"] .dts-share-tx-pill {
            background: rgba(37, 99, 235, 0.15);
            border-color: rgba(59, 130, 246, 0.3);
            color: #60a5fa;
        }
        [data-theme="dark"] .dts-share-tx-ctrl {
            color: #93c5fd;
        }
        [data-theme="dark"] .dts-share-tx-subj {
            color: #cbd5e1;
        }
        [data-theme="dark"] .dts-share-search-input {
            background: #0f172a;
            color: #f8fafc;
        }
        [data-theme="dark"] .dts-share-search-input:focus {
            background: #0f172a;
            border-color: #3b82f6;
        }
        [data-theme="dark"] .dts-share-row:hover {
            background: #334155;
        }
        [data-theme="dark"] .dts-share-office-tag {
            background: #334155;
            color: #cbd5e1;
        }
        [data-theme="dark"] .dts-share-user-sub {
            color: #94a3b8;
        }
        [data-theme="dark"] .dts-share-send-btn--sent {
            background: #334155;
            color: #4ade80;
        }
    </style>
</div>
