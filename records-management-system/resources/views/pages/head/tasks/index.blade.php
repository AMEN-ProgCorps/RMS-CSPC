<?php

use App\Services\HeadConsoleService;
use App\Services\OfficeTaskService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.head')] #[Title('Head Console - Assigned Tasks')] class extends Component {
    use WithPagination;

    public ?int $selectedOfficeId = null;
    public string $activeTab = 'board'; // 'board' | 'attention'

    // Filters
    public string $statusFilter = 'open'; // 'open' | 'pending' | 'in_progress' | 'done' | 'all'
    public string $priorityFilter = 'all';
    public string $assigneeFilter = '';
    public string $search = '';

    // Create Task Modal
    public bool $showCreateModal = false;
    public string $taskTitle = '';
    public string $taskDescription = '';
    public ?int $taskAssignedTo = null;
    public string $taskPriority = 'normal';
    public string $taskSubsystemRef = 'general';
    public string $taskReferenceCode = '';
    public string $taskDueDate = '';

    public string $feedbackMessage = '';
    public bool $feedbackIsError = false;

    public function mount(): void
    {
        $user = Auth::user();
        if (!HeadConsoleService::canAccess($user)) {
            $this->redirect(route('portal'));
            return;
        }

        $office = HeadConsoleService::resolveTargetOffice($user);
        $this->selectedOfficeId = $office?->id ? (int) $office->id : null;

        // Pre-open assign modal if redirected from Staff Roster (?assign=ID)
        $preAssign = (int) request()->query('assign', 0);
        if ($preAssign > 0) {
            $this->taskAssignedTo = $preAssign;
            $this->showCreateModal = true;
        }
    }

    public function updatedSelectedOfficeId($value): void
    {
        $user = Auth::user();
        if ($user && HeadConsoleService::isAdminViewer($user) && $value) {
            HeadConsoleService::resolveTargetOffice($user, (int) $value);
            $this->assigneeFilter = '';
            $this->resetPage();
        }
    }

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingStatusFilter(): void { $this->resetPage(); }
    public function updatingPriorityFilter(): void { $this->resetPage(); }
    public function updatingAssigneeFilter(): void { $this->resetPage(); }

    public function openCreateModal(): void
    {
        $this->taskTitle = '';
        $this->taskDescription = '';
        $this->taskPriority = 'normal';
        $this->taskSubsystemRef = 'general';
        $this->taskReferenceCode = '';
        $this->taskDueDate = '';
        $this->showCreateModal = true;
        $this->feedbackMessage = '';
    }

    public function createTask(): void
    {
        $user = Auth::user();
        $isAdmin = HeadConsoleService::isAdminViewer($user);
        $targetOffice = $user ? HeadConsoleService::resolveTargetOffice($user, $isAdmin ? $this->selectedOfficeId : null) : null;

        if (!$user || !$targetOffice) {
            return;
        }

        $res = OfficeTaskService::createTask($user, (int) $targetOffice->id, [
            'title'          => $this->taskTitle,
            'description'    => $this->taskDescription,
            'assigned_to'    => $this->taskAssignedTo,
            'priority'       => $this->taskPriority,
            'subsystem_ref'  => $this->taskSubsystemRef,
            'reference_code' => $this->taskReferenceCode,
            'due_date'       => $this->taskDueDate ?: null,
        ]);

        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];

        if ($res['ok']) {
            $this->showCreateModal = false;
            $this->taskTitle = '';
            $this->taskDescription = '';
            $this->taskAssignedTo = null;
            $this->taskReferenceCode = '';
            $this->taskDueDate = '';
        }
    }

    public function setTaskStatus(int $taskId, string $status): void
    {
        $user = Auth::user();
        if (!$user) return;
        $res = OfficeTaskService::updateStatus($taskId, $user, $status);
        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];
    }

    public function deleteTask(int $taskId): void
    {
        $user = Auth::user();
        if (!$user) return;
        $res = OfficeTaskService::deleteTask($taskId, $user);
        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];
    }

    public function with(): array
    {
        $user = Auth::user();
        $isAdmin = HeadConsoleService::isAdminViewer($user);
        $targetOffice = $user ? HeadConsoleService::resolveTargetOffice($user, $isAdmin ? $this->selectedOfficeId : null) : null;

        $staff = $targetOffice ? HeadConsoleService::getOfficeStaffRoster((int) $targetOffice->id) : collect();
        $tasks = ($targetOffice && \Illuminate\Support\Facades\Schema::hasTable(OfficeTaskService::TABLE))
            ? OfficeTaskService::queryOfficeTasks((int) $targetOffice->id, [
                'status'      => $this->statusFilter,
                'priority'    => $this->priorityFilter,
                'assigned_to' => $this->assigneeFilter !== '' ? (int) $this->assigneeFilter : null,
                'search'      => $this->search,
            ])->paginate(15)
            : collect();

        $needsAttention = $targetOffice
            ? HeadConsoleService::getNeedsAttentionFeed((int) $targetOffice->id, (string) $targetOffice->office_code)
            : [];

        return [
            'isAdmin'           => $isAdmin,
            'targetOffice'      => $targetOffice,
            'switchableOffices' => $isAdmin ? HeadConsoleService::getSwitchableOffices() : collect(),
            'staff'             => $staff,
            'tasks'             => $tasks,
            'needsAttention'    => $needsAttention,
        ];
    }
};
?>
<div style="padding: 20px 24px; max-width: 1380px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px;">
    <!-- Header -->
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-list-check" style="color: #0284c7;"></i>
                    <span>Assigned Tasks &amp; Needs Attention</span>
                </h1>
                @if($targetOffice)
                    <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                        {{ $targetOffice->office_name }} ({{ $targetOffice->office_code }})
                    </span>
                @endif
            </div>
            <p style="margin: 4px 0 0; font-size: 12.5px; color: #64748b;">
                Assign and monitor tasks for staff in your office, or review auto-detected items that need immediate attention.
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

            @if($targetOffice)
                <button type="button" wire:click="openCreateModal" style="padding: 8px 14px; border-radius: 8px; border: none; background: #0284c7; color: #fff; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-plus"></i> Assign New Task
                </button>
            @endif
        </div>
    </div>

    @if($feedbackMessage !== '')
        <div style="padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; background: {{ $feedbackIsError ? '#fef2f2' : '#ecfdf5' }}; color: {{ $feedbackIsError ? '#b91c1c' : '#065f46' }}; border: 1px solid {{ $feedbackIsError ? '#fecaca' : '#a7f3d0' }}; display: flex; justify-content: space-between; align-items: center;">
            <span>{{ $feedbackMessage }}</span>
            <button type="button" wire:click="$set('feedbackMessage', '')" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 15px;">&times;</button>
        </div>
    @endif

    <!-- View Tabs -->
    <div style="display: flex; gap: 8px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px;">
        <button type="button" wire:click="$set('activeTab', 'board')" style="padding: 7px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 700; cursor: pointer; border: 1px solid {{ $activeTab === 'board' ? '#0284c7' : '#cbd5e1' }}; background: {{ $activeTab === 'board' ? '#0284c7' : '#fff' }}; color: {{ $activeTab === 'board' ? '#fff' : '#475569' }};">
            <i class="fa-solid fa-clipboard-list"></i> Office Task Board
        </button>
        <button type="button" wire:click="$set('activeTab', 'attention')" style="padding: 7px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 700; cursor: pointer; border: 1px solid {{ $activeTab === 'attention' ? '#d97706' : '#cbd5e1' }}; background: {{ $activeTab === 'attention' ? '#d97706' : '#fff' }}; color: {{ $activeTab === 'attention' ? '#fff' : '#475569' }};">
            <i class="fa-solid fa-bell"></i> Needs Attention ({{ count($needsAttention) }})
        </button>
    </div>

    @if($activeTab === 'board')
        <!-- Filter Bar -->
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; background: #fff; padding: 12px 14px; border-radius: 10px; border: 1px solid #e2e8f0;">
            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                @foreach(['open' => 'Open', 'pending' => 'Pending', 'in_progress' => 'In Progress', 'done' => 'Done', 'all' => 'All'] as $k => $lbl)
                    <button type="button" wire:click="$set('statusFilter', '{{ $k }}')" style="padding: 5px 11px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid {{ $statusFilter === $k ? '#0284c7' : '#cbd5e1' }}; background: {{ $statusFilter === $k ? '#0284c7' : '#f8fafc' }}; color: {{ $statusFilter === $k ? '#fff' : '#475569' }};">
                        {{ $lbl }}
                    </button>
                @endforeach
            </div>

            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <select wire:model.live="assigneeFilter" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; background: #fff;">
                    <option value="">All Staff</option>
                    @foreach($staff as $s)
                        <option value="{{ $s->id }}">{{ trim($s->first_name . ' ' . $s->last_name) ?: $s->username }}</option>
                    @endforeach
                </select>

                <select wire:model.live="priorityFilter" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; background: #fff;">
                    <option value="all">All Priorities</option>
                    <option value="urgent">Urgent</option>
                    <option value="high">High</option>
                    <option value="normal">Normal</option>
                    <option value="low">Low</option>
                </select>

                <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search tasks..." style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; min-width: 190px;">
            </div>
        </div>

        <!-- Tasks Table -->
        <div style="background: #fff; border-radius: 10px; border: 1px solid #e2e8f0; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
                <thead>
                    <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; text-align: left; color: #475569; font-size: 11px; text-transform: uppercase;">
                        <th style="padding: 10px 12px;">Task</th>
                        <th style="padding: 10px 12px;">Assigned To</th>
                        <th style="padding: 10px 12px;">Priority / Due</th>
                        <th style="padding: 10px 12px;">Status</th>
                        <th style="padding: 10px 12px; text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tasks as $t)
                        @php
                            $assigneeName = trim(($t->assignee_first_name ?? '') . ' ' . ($t->assignee_last_name ?? '')) ?: ('User #' . $t->assigned_to);
                            $prioStyles = [
                                'urgent' => 'background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5;',
                                'high'   => 'background: #ffedd5; color: #c2410c; border: 1px solid #fdba74;',
                                'normal' => 'background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;',
                                'low'    => 'background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;',
                            ];
                            $statStyles = [
                                'pending'     => 'background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;',
                                'in_progress' => 'background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;',
                                'done'        => 'background: #dcfce7; color: #15803d; border: 1px solid #86efac;',
                                'cancelled'   => 'background: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1;',
                            ];
                            $isOverdue = $t->due_date && in_array($t->status, ['pending', 'in_progress'], true) && \Carbon\Carbon::parse($t->due_date)->lt(\Carbon\Carbon::today());
                        @endphp
                        <tr style="border-bottom: 1px solid #f1f5f9;" wire:key="ot-{{ $t->id }}">
                            <td style="padding: 10px 12px; vertical-align: top; max-width: 360px;">
                                <div style="font-weight: 700; color: #0f172a;">{{ $t->title }}</div>
                                @if(!empty($t->description))
                                    <div style="font-size: 11.5px; color: #475569; margin-top: 2px;">{{ $t->description }}</div>
                                @endif
                                @if(!empty($t->reference_code) || ($t->subsystem_ref && $t->subsystem_ref !== 'general'))
                                    <div style="margin-top: 4px; display: flex; gap: 6px; align-items: center;">
                                        @if($t->subsystem_ref && $t->subsystem_ref !== 'general')
                                            <span style="font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 4px; background: #ede9fe; color: #6d28d9;">{{ strtoupper($t->subsystem_ref) }}</span>
                                        @endif
                                        @if(!empty($t->reference_code))
                                            <span style="font-size: 11px; font-family: monospace; color: #334155; background: #f1f5f9; padding: 1px 6px; border-radius: 4px;">Ref: {{ $t->reference_code }}</span>
                                        @endif
                                    </div>
                                @endif
                                @if(!empty($t->staff_notes))
                                    <div style="font-size: 11px; color: #0f766e; background: #f0fdfa; border: 1px solid #99f6e4; padding: 4px 7px; border-radius: 5px; margin-top: 5px;">
                                        <strong>Staff Note:</strong> {{ $t->staff_notes }}
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 10px 12px; vertical-align: top;">
                                <div style="font-weight: 700; color: #0f172a;">{{ $assigneeName }}</div>
                                @if(!empty($t->assignee_position))
                                    <div style="font-size: 11px; color: #64748b;">{{ $t->assignee_position }}</div>
                                @endif
                            </td>
                            <td style="padding: 10px 12px; vertical-align: top;">
                                <span style="display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; {{ $prioStyles[$t->priority] ?? '' }}">
                                    {{ $t->priority }}
                                </span>
                                @if($t->due_date)
                                    <div style="font-size: 11px; margin-top: 4px; font-weight: {{ $isOverdue ? '700' : '500' }}; color: {{ $isOverdue ? '#dc2626' : '#64748b' }};">
                                        <i class="fa-regular fa-calendar"></i> {{ \Carbon\Carbon::parse($t->due_date)->format('M j, Y') }}
                                        @if($isOverdue) <span>(Overdue)</span> @endif
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 10px 12px; vertical-align: top;">
                                <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; {{ $statStyles[$t->status] ?? '' }}">
                                    {{ str_replace('_', ' ', $t->status) }}
                                </span>
                            </td>
                            <td style="padding: 10px 12px; vertical-align: top; text-align: right; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 5px;">
                                    @if($t->status === 'pending')
                                        <button type="button" wire:click="setTaskStatus({{ $t->id }}, 'in_progress')" style="padding: 4px 8px; border-radius: 5px; border: 1px solid #7dd3fc; background: #e0f2fe; color: #0369a1; font-size: 11px; font-weight: 700; cursor: pointer;">Start</button>
                                    @endif
                                    @if($t->status !== 'done')
                                        <button type="button" wire:click="setTaskStatus({{ $t->id }}, 'done')" style="padding: 4px 8px; border-radius: 5px; border: 1px solid #86efac; background: #dcfce7; color: #15803d; font-size: 11px; font-weight: 700; cursor: pointer;">Done</button>
                                    @else
                                        <button type="button" wire:click="setTaskStatus({{ $t->id }}, 'pending')" style="padding: 4px 8px; border-radius: 5px; border: 1px solid #cbd5e1; background: #f8fafc; color: #475569; font-size: 11px; font-weight: 700; cursor: pointer;">Reopen</button>
                                    @endif
                                    <button type="button" wire:click="deleteTask({{ $t->id }})" wire:confirm="Remove this task?" style="padding: 4px 8px; border-radius: 5px; border: 1px solid #fca5a5; background: #fee2e2; color: #b91c1c; font-size: 11px; cursor: pointer;" title="Delete task">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="padding: 32px; text-align: center; color: #94a3b8; font-size: 13px;">
                                No office tasks found. Click <strong>Assign New Task</strong> to delegate work to your staff.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($tasks, 'links'))
            <div>{{ $tasks->links() }}</div>
        @endif
    @else
        <!-- Auto-Populated Needs Attention Feed -->
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 12px;">
            @forelse($needsAttention as $item)
                <a href="{{ $item['url'] }}" style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; text-decoration: none; color: inherit; display: flex; flex-direction: column; gap: 6px;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; padding: 2px 8px; border-radius: 4px; background: {{ $item['badge_bg'] }}; color: {{ $item['badge_fg'] }};">{{ $item['badge'] }}</span>
                        @if(!empty($item['timestamp']))
                            <span style="font-size: 11px; color: #94a3b8;">{{ \Carbon\Carbon::parse($item['timestamp'])->diffForHumans() }}</span>
                        @endif
                    </div>
                    <div style="font-size: 13.5px; font-weight: 700; color: #0f172a;">{{ $item['title'] }}</div>
                    <div style="font-size: 12px; color: #64748b;">{{ $item['meta'] }}</div>
                </a>
            @empty
                <div style="grid-column: 1 / -1; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 36px; text-align: center; color: #64748b;">
                    <i class="fa-solid fa-circle-check" style="font-size: 28px; color: #10b981; margin-bottom: 8px;"></i>
                    <div style="font-weight: 700; color: #0f172a;">Nothing Urgent Pending</div>
                    <div style="font-size: 12.5px; margin-top: 2px;">All edit requests, overdue tasks, and incoming DTS items are clear.</div>
                </div>
            @endforelse
        </div>
    @endif

    <!-- Create Task Modal -->
    @if($showCreateModal)
        <div style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.5); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px;" wire:click.self="$set('showCreateModal', false)">
            <div style="background: #fff; border-radius: 12px; width: 100%; max-width: 520px; padding: 20px; box-shadow: 0 20px 45px rgba(15,23,42,0.2); display: flex; flex-direction: column; gap: 12px;">
                <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px;">
                    <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f172a;">Assign Task to Office Staff</h3>
                    <button type="button" wire:click="$set('showCreateModal', false)" style="background: none; border: none; font-size: 18px; color: #64748b; cursor: pointer;">&times;</button>
                </div>

                <div>
                    <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Task Title <span style="color: #dc2626;">*</span></label>
                    <input type="text" wire:model="taskTitle" placeholder="e.g. Encode Q4 Inventory & Appraisal records" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; box-sizing: border-box;">
                </div>

                <div>
                    <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Assign To <span style="color: #dc2626;">*</span></label>
                    <select wire:model="taskAssignedTo" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; background: #fff;">
                        <option value="">-- Select Staff Member --</option>
                        @foreach($staff as $s)
                            <option value="{{ $s->id }}">{{ trim($s->first_name . ' ' . $s->last_name) ?: $s->username }}{{ !empty($s->position) ? ' (' . $s->position . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Priority</label>
                        <select wire:model="taskPriority" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; background: #fff;">
                            <option value="low">Low</option>
                            <option value="normal">Normal</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Due Date (Optional)</label>
                        <input type="date" wire:model="taskDueDate" style="width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; box-sizing: border-box;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Subsystem</label>
                        <select wire:model="taskSubsystemRef" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; background: #fff;">
                            <option value="general">General</option>
                            <option value="dts">DTS</option>
                            <option value="rdp">RDP</option>
                            <option value="dcs">DCS</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Reference No. (Optional)</label>
                        <input type="text" wire:model="taskReferenceCode" placeholder="e.g. INT-2026-0042" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; box-sizing: border-box;">
                    </div>
                </div>

                <div>
                    <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Instructions / Notes</label>
                    <textarea wire:model="taskDescription" rows="3" placeholder="Details or instructions for the staff member..." style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px; box-sizing: border-box; resize: vertical;"></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px; padding-top: 8px; border-top: 1px solid #e2e8f0;">
                    <button type="button" wire:click="$set('showCreateModal', false)" style="padding: 7px 14px; border-radius: 7px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 12.5px; font-weight: 600; cursor: pointer;">Cancel</button>
                    <button type="button" wire:click="createTask" style="padding: 7px 16px; border-radius: 7px; border: none; background: #0284c7; color: #fff; font-size: 12.5px; font-weight: 700; cursor: pointer;">Assign Task</button>
                </div>
            </div>
        </div>
    @endif
</div>
