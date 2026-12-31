<?php

use App\Services\OfficeTaskService;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $statusFilter = 'open'; // 'open' | 'done' | 'all'
    public array $notesDraft = [];
    public string $feedbackMessage = '';
    public bool $feedbackIsError = false;

    public function updateTask(int $taskId, string $status): void
    {
        $user = Auth::user();
        if (!$user) return;

        $note = $this->notesDraft[$taskId] ?? null;
        $res = OfficeTaskService::updateStatus($taskId, $user, $status, $note);
        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];
    }

    public function with(): array
    {
        $userId = Auth::id();
        $tasks = ($userId && \Illuminate\Support\Facades\Schema::hasTable(OfficeTaskService::TABLE))
            ? OfficeTaskService::queryAssignedToUser((int) $userId, $this->statusFilter)->limit(25)->get()
            : collect();

        return ['tasks' => $tasks];
    }
};
?>
<div class="profile-card" style="margin-top: 18px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
        <h2 class="card-title" style="margin: 0;">
            <i class="fa-solid fa-list-check"></i> My Assigned Office Tasks
        </h2>
        <div style="display: flex; gap: 5px;">
            @foreach(['open' => 'Open', 'done' => 'Completed', 'all' => 'All'] as $k => $lbl)
                <button type="button" wire:click="$set('statusFilter', '{{ $k }}')" style="padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; border: 1px solid {{ $statusFilter === $k ? '#0284c7' : '#cbd5e1' }}; background: {{ $statusFilter === $k ? '#0284c7' : '#f8fafc' }}; color: {{ $statusFilter === $k ? '#fff' : '#475569' }};">
                    {{ $lbl }}
                </button>
            @endforeach
        </div>
    </div>

    @if($feedbackMessage !== '')
        <div style="margin-bottom: 10px; padding: 8px 12px; border-radius: 7px; font-size: 12px; font-weight: 600; background: {{ $feedbackIsError ? '#fef2f2' : '#ecfdf5' }}; color: {{ $feedbackIsError ? '#b91c1c' : '#065f46' }}; border: 1px solid {{ $feedbackIsError ? '#fecaca' : '#a7f3d0' }};">
            {{ $feedbackMessage }}
        </div>
    @endif

    <div style="display: flex; flex-direction: column; gap: 10px;">
        @forelse($tasks as $t)
            @php
                $assigner = trim(($t->assigner_first_name ?? '') . ' ' . ($t->assigner_last_name ?? '')) ?: 'Office Head';
                $isOverdue = $t->due_date && in_array($t->status, ['pending', 'in_progress'], true) && \Carbon\Carbon::parse($t->due_date)->lt(\Carbon\Carbon::today());
            @endphp
            <div style="padding: 12px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 6px;" wire:key="my-task-{{ $t->id }}">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                    <div>
                        <div style="font-size: 13.5px; font-weight: 700; color: #0f172a;">{{ $t->title }}</div>
                        <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">
                            Assigned by <strong>{{ $assigner }}</strong>
                            @if($t->due_date)
                                · Due <span style="color: {{ $isOverdue ? '#dc2626' : '#475569' }}; font-weight: {{ $isOverdue ? '700' : '600' }};">{{ \Carbon\Carbon::parse($t->due_date)->format('M j, Y') }}</span>
                            @endif
                            @if(!empty($t->reference_code))
                                · Ref: <code style="background: #e2e8f0; padding: 1px 5px; border-radius: 4px;">{{ $t->reference_code }}</code>
                            @endif
                        </div>
                    </div>
                    <span style="font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 999px; text-transform: capitalize; background: {{ $t->status === 'done' ? '#dcfce7' : ($t->status === 'in_progress' ? '#e0f2fe' : '#fef3c7') }}; color: {{ $t->status === 'done' ? '#15803d' : ($t->status === 'in_progress' ? '#0369a1' : '#b45309') }};">
                        {{ str_replace('_', ' ', $t->status) }}
                    </span>
                </div>

                @if(!empty($t->description))
                    <div style="font-size: 12px; color: #334155;">{{ $t->description }}</div>
                @endif

                @if($t->status !== 'done')
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 4px;">
                        <input type="text" wire:model="notesDraft.{{ $t->id }}" placeholder="Optional progress note..." style="flex: 1; min-width: 180px; padding: 5px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px;">
                        @if($t->status === 'pending')
                            <button type="button" wire:click="updateTask({{ $t->id }}, 'in_progress')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid #7dd3fc; background: #e0f2fe; color: #0369a1; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                                Mark In Progress
                            </button>
                        @endif
                        <button type="button" wire:click="updateTask({{ $t->id }}, 'done')" style="padding: 5px 11px; border-radius: 6px; border: none; background: #16a34a; color: #fff; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                            <i class="fa-solid fa-check"></i> Mark Done
                        </button>
                    </div>
                @endif
            </div>
        @empty
            <div style="padding: 18px; text-align: center; color: #94a3b8; font-size: 12.5px;">
                No {{ $statusFilter === 'open' ? 'open ' : '' }}tasks assigned to you right now.
            </div>
        @endforelse
    </div>
</div>
