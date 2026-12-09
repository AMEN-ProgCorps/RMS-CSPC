<?php
/**
 * Admin Console - Unified Manage Subsystems Volt Component
 *
 * Combines registering/configuring subsystems, viewing active/deactivated modules,
 * and activating/deactivating them in a single interface.
 */

use App\Helpers\SubsystemHelper;
use App\Services\PatchNoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.admin')] #[Title('Admin Console - Manage Subsystems')] class extends Component {
    /** @var string Filter tab: 'all' | 'active' | 'deactivated' */
    public string $statusFilter = 'all';

    /** @var string Search filter by name or URL */
    public string $search = '';

    /** @var bool Whether the create/edit modal is open */
    public bool $showModal = false;

    /** @var string Modal mode: 'new' or numeric subsystem_id */
    public string $editingId = 'new';

    /** @var string Subsystem name */
    public string $subsystemName = '';

    /** @var string Optional semantic version number */
    public string $subsystemVersion = '';

    /** @var string Target URL for external/embedded subsystems */
    public string $subsystemUrl = '';

    /** @var bool Whether to embed external URL in RMS iframe */
    public bool $isIframe = true;

    /** @var bool Whether the subsystem being edited is a built-in core module */
    public bool $isEditingCore = false;

    /** @var bool Whether the remove confirmation modal is open */
    public bool $showRemoveModal = false;

    /** @var int|null Subsystem ID pending removal */
    public ?int $removingId = null;

    /** @var string Subsystem name pending removal */
    public string $removingName = '';

    /** @var string Subsystem URL pending removal */
    public string $removingUrl = '';

    /** @var string Success message */
    public string $successMessage = '';

    /** @var string Error message */
    public string $errorMessage = '';

    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if (!$perms || (!$perms->is_sadm && !$perms->is_developer && !$perms->can_access_subsystems)) {
            $this->redirect(route('portal'));
            return;
        }

        $tab = strtolower((string) request()->query('tab', ''));
        if (in_array($tab, ['all', 'active', 'deactivated'], true)) {
            $this->statusFilter = $tab;
        }

        $editId = request()->query('edit');
        if (is_string($editId) && ctype_digit($editId)) {
            $this->openEditModal((int) $editId);
        }
    }

    public function clearMessages(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';
    }

    public function setStatusFilter(string $filter): void
    {
        if (in_array($filter, ['all', 'active', 'deactivated'], true)) {
            $this->statusFilter = $filter;
        }
    }

    public function openCreateModal(): void
    {
        $this->clearMessages();
        $this->resetValidation();
        $this->editingId = 'new';
        $this->subsystemName = '';
        $this->subsystemVersion = '';
        $this->subsystemUrl = '';
        $this->isIframe = true;
        $this->isEditingCore = false;
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->clearMessages();
        $this->resetValidation();

        $sub = DB::table(SubsystemHelper::table())->where('subsystem_id', $id)->first();
        if (!$sub) {
            $this->errorMessage = 'Subsystem not found.';
            return;
        }

        $this->editingId = (string) $sub->subsystem_id;
        $this->subsystemName = (string) $sub->subsystem_name;
        $this->subsystemVersion = (string) ($sub->subsystem_version ?? '');
        $this->isEditingCore = SubsystemHelper::isCore($sub->subsystem_name);
        $this->subsystemUrl = (string) ($sub->url ?? '');
        $this->isIframe = (bool) ($sub->is_iframe ?? true);
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function saveSubsystem(): void
    {
        $this->clearMessages();

        $subsystemsTbl = SubsystemHelper::table();
        $versionsLogTbl = Schema::hasTable('sys_subsystem_versions_log') ? 'sys_subsystem_versions_log' : 'subsystem_versions_log';
        $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
        $hasEmbedCols = SubsystemHelper::hasEmbedColumns();

        $this->subsystemName = trim($this->subsystemName);
        $this->subsystemVersion = trim($this->subsystemVersion);
        $this->subsystemUrl = trim($this->subsystemUrl);

        if ($this->editingId === 'new') {
            $this->validate([
                'subsystemName' => "required|string|max:255|unique:{$subsystemsTbl},subsystem_name",
                'subsystemVersion' => ['nullable', 'string', 'max:50', 'regex:/^\d+\.\d+\.\d+$/'],
                'subsystemUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            ], [
                'subsystemName.unique' => 'This subsystem is already registered.',
                'subsystemVersion.regex' => 'Version must follow semantic versioning (e.g. 1.0.0) or be left blank.',
                'subsystemUrl.url' => 'Target URL must be a valid http:// or https:// address (e.g. https://103.203.200.20).',
            ]);
        } else {
            $rules = [
                'subsystemVersion' => [$this->isEditingCore ? 'required' : 'nullable', 'string', 'max:50', 'regex:/^\d+\.\d+\.\d+$/'],
            ];
            if (!$this->isEditingCore) {
                $rules['subsystemUrl'] = ['nullable', 'string', 'max:2048', 'url:http,https'];
            }
            $this->validate($rules, [
                'subsystemVersion.regex' => 'Version must follow semantic versioning (e.g. 1.0.0) or be left blank.',
                'subsystemUrl.url' => 'Target URL must be a valid http:// or https:// address (e.g. https://103.203.200.20).',
            ]);
        }

        try {
            DB::transaction(function () use ($subsystemsTbl, $versionsLogTbl, $adminLogsTbl, $hasEmbedCols) {
                if ($this->editingId === 'new') {
                    $insertData = [
                        'subsystem_name' => $this->subsystemName,
                        'subsystem_version' => $this->subsystemVersion,
                        'is_active' => true,
                        'created_at' => now(),
                        'update_at' => now(),
                    ];

                    if ($hasEmbedCols) {
                        $insertData['url'] = $this->subsystemUrl !== '' ? $this->subsystemUrl : null;
                        $insertData['is_iframe'] = $this->subsystemUrl !== '' ? (bool) $this->isIframe : false;
                    }

                    $id = DB::table($subsystemsTbl)->insertGetId($insertData, 'subsystem_id');

                    if ($this->subsystemVersion !== '') {
                        DB::table($versionsLogTbl)->insert([
                            'subsystem_key' => $id,
                            'version_change' => $this->subsystemVersion,
                            'changes_on' => now(),
                        ]);
                    }

                    $verNote = $this->subsystemVersion !== '' ? 'Version: ' . $this->subsystemVersion : 'No version';
                    $urlNote = $this->subsystemUrl !== ''
                        ? ', URL: ' . $this->subsystemUrl . ($this->isIframe ? ' [Embedded Frame]' : ' [Direct Link]')
                        : '';

                    DB::table($adminLogsTbl)->insert([
                        'changes' => "Registered new subsystem: {$this->subsystemName} ({$verNote}{$urlNote})",
                        'admin_id' => auth()->id(),
                        'what_system' => 3,
                        'when_changes' => now(),
                    ]);

                    $this->successMessage = "Subsystem '{$this->subsystemName}' has been registered!";
                } else {
                    $subsystem = DB::table($subsystemsTbl)->where('subsystem_id', $this->editingId)->first();
                    if (!$subsystem) {
                        throw new \Exception('Subsystem not found.');
                    }

                    $isCore = SubsystemHelper::isCore($subsystem->subsystem_name);
                    $oldVersion = (string) ($subsystem->subsystem_version ?? '');
                    $newVersion = $this->subsystemVersion;

                    $updatePayload = [];
                    $auditParts = [];

                    if ($oldVersion !== $newVersion) {
                        $updatePayload['subsystem_version'] = $newVersion;
                        $auditParts[] = 'version ' . ($oldVersion !== '' ? $oldVersion : 'none') . ' -> ' . ($newVersion !== '' ? $newVersion : 'none');

                        if ($newVersion !== '') {
                            DB::table($versionsLogTbl)->insert([
                                'subsystem_key' => $this->editingId,
                                'version_change' => $newVersion,
                                'changes_on' => now(),
                            ]);
                        }
                    }

                    if (!$isCore && $hasEmbedCols) {
                        $oldUrl = (string) ($subsystem->url ?? '');
                        $newUrl = $this->subsystemUrl;
                        $oldIframe = (bool) ($subsystem->is_iframe ?? false);
                        $newIframe = $newUrl !== '' ? (bool) $this->isIframe : false;

                        if ($oldUrl !== $newUrl || $oldIframe !== $newIframe) {
                            $updatePayload['url'] = $newUrl !== '' ? $newUrl : null;
                            $updatePayload['is_iframe'] = $newIframe;
                            $modeLabel = $newIframe ? 'Embedded Frame' : 'Direct Link';
                            $auditParts[] = $newUrl !== ''
                                ? "URL set to '{$newUrl}' ({$modeLabel})"
                                : 'URL cleared';
                        }
                    }

                    if (!empty($updatePayload)) {
                        $updatePayload['update_at'] = now();
                        DB::table($subsystemsTbl)->where('subsystem_id', $this->editingId)->update($updatePayload);

                        DB::table($adminLogsTbl)->insert([
                            'changes' => "Updated subsystem '{$subsystem->subsystem_name}': " . implode('; ', $auditParts),
                            'admin_id' => auth()->id(),
                            'what_system' => 3,
                            'when_changes' => now(),
                        ]);
                    }

                    $this->successMessage = "Subsystem '{$subsystem->subsystem_name}' configuration updated!";
                }

                PatchNoteService::clearAllSubsystemVersionCaches();
            });

            $this->showModal = false;
            $this->dispatch('system-refresh-token-changed', token: SubsystemHelper::refreshToken());
        } catch (\Exception $e) {
            $this->errorMessage = 'Failed to save subsystem: ' . $e->getMessage();
        }
    }

    public function deactivateSubsystem(int $id): void
    {
        $this->clearMessages();

        $subsystemsTbl = SubsystemHelper::table();
        $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';

        $subsystem = DB::table($subsystemsTbl)->where('subsystem_id', $id)->first();
        if (!$subsystem) {
            $this->errorMessage = 'Subsystem not found.';
            return;
        }

        if ($subsystem->subsystem_name === 'Admin Console' || $subsystem->subsystem_name === 'Profile Manager') {
            $this->errorMessage = "For system security, you cannot deactivate the '{$subsystem->subsystem_name}' module.";
            return;
        }

        try {
            DB::transaction(function () use ($subsystemsTbl, $adminLogsTbl, $subsystem, $id) {
                DB::table($subsystemsTbl)
                    ->where('subsystem_id', $id)
                    ->update([
                        'is_active' => false,
                        'update_at' => now(),
                    ]);

                DB::table($adminLogsTbl)->insert([
                    'changes' => "Deactivated subsystem: {$subsystem->subsystem_name} (Halting application access)",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            });

            $this->successMessage = "Subsystem '{$subsystem->subsystem_name}' has been deactivated.";
            $this->dispatch('system-refresh-token-changed', token: SubsystemHelper::refreshToken());
        } catch (\Exception $e) {
            $this->errorMessage = 'Failed to deactivate subsystem: ' . $e->getMessage();
        }
    }

    public function activateSubsystem(int $id): void
    {
        $this->clearMessages();

        $subsystemsTbl = SubsystemHelper::table();
        $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';

        $subsystem = DB::table($subsystemsTbl)->where('subsystem_id', $id)->first();
        if (!$subsystem) {
            $this->errorMessage = 'Subsystem not found.';
            return;
        }

        try {
            DB::transaction(function () use ($subsystemsTbl, $adminLogsTbl, $subsystem, $id) {
                DB::table($subsystemsTbl)
                    ->where('subsystem_id', $id)
                    ->update([
                        'is_active' => true,
                        'update_at' => now(),
                    ]);

                DB::table($adminLogsTbl)->insert([
                    'changes' => "Activated subsystem: {$subsystem->subsystem_name} (Restoring application access)",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            });

            $this->successMessage = "Subsystem '{$subsystem->subsystem_name}' has been activated!";
            $this->dispatch('system-refresh-token-changed', token: SubsystemHelper::refreshToken());
        } catch (\Exception $e) {
            $this->errorMessage = 'Failed to activate subsystem: ' . $e->getMessage();
        }
    }

    public function confirmRemoveSubsystem(int $id): void
    {
        $this->clearMessages();

        $subsystem = DB::table(SubsystemHelper::table())->where('subsystem_id', $id)->first();
        if (!$subsystem) {
            $this->errorMessage = 'Subsystem not found.';
            return;
        }

        $isCore = SubsystemHelper::isCore($subsystem->subsystem_name);
        $hasUrl = trim((string) ($subsystem->url ?? '')) !== '';
        $isIframe = (bool) ($subsystem->is_iframe ?? false);

        if ($isCore || !$hasUrl || !$isIframe) {
            $this->errorMessage = 'Only Embedded Iframe subsystems can be removed.';
            return;
        }

        $this->removingId = (int) $subsystem->subsystem_id;
        $this->removingName = (string) $subsystem->subsystem_name;
        $this->removingUrl = (string) $subsystem->url;
        $this->showRemoveModal = true;
    }

    public function closeRemoveModal(): void
    {
        $this->showRemoveModal = false;
        $this->removingId = null;
        $this->removingName = '';
        $this->removingUrl = '';
    }

    public function removeSubsystem(): void
    {
        $this->clearMessages();

        if (!$this->removingId) {
            $this->closeRemoveModal();
            return;
        }

        $id = $this->removingId;
        $subsystemsTbl = SubsystemHelper::table();
        $versionsLogTbl = Schema::hasTable('sys_subsystem_versions_log') ? 'sys_subsystem_versions_log' : 'subsystem_versions_log';
        $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
        $condTbl = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';

        $subsystem = DB::table($subsystemsTbl)->where('subsystem_id', $id)->first();
        if (!$subsystem) {
            $this->closeRemoveModal();
            $this->errorMessage = 'Subsystem not found.';
            return;
        }

        $isCore = SubsystemHelper::isCore($subsystem->subsystem_name);
        $hasUrl = trim((string) ($subsystem->url ?? '')) !== '';
        $isIframe = (bool) ($subsystem->is_iframe ?? false);

        if ($isCore || !$hasUrl || !$isIframe) {
            $this->closeRemoveModal();
            $this->errorMessage = 'Only Embedded Iframe subsystems can be removed.';
            return;
        }

        try {
            DB::transaction(function () use ($subsystemsTbl, $versionsLogTbl, $adminLogsTbl, $condTbl, $subsystem, $id) {
                if (Schema::hasTable($versionsLogTbl)) {
                    DB::table($versionsLogTbl)->where('subsystem_key', $id)->delete();
                }

                if (Schema::hasTable($condTbl) && Schema::hasColumn($condTbl, 'external_subsystem_access')) {
                    $pkCol = Schema::hasColumn($condTbl, 'key_id')
                        ? 'key_id'
                        : (Schema::hasColumn($condTbl, 'condition_id') ? 'condition_id' : 'id');
                    $rows = DB::table($condTbl)->whereNotNull('external_subsystem_access')->get([$pkCol, 'external_subsystem_access']);
                    foreach ($rows as $row) {
                        $raw = $row->external_subsystem_access;
                        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                        if (!is_array($decoded)) {
                            continue;
                        }
                        $filtered = array_values(array_filter(
                            array_map('intval', $decoded),
                            fn (int $subId) => $subId !== $id
                        ));
                        if (count($filtered) !== count($decoded)) {
                            DB::table($condTbl)
                                ->where($pkCol, $row->{$pkCol})
                                ->update(['external_subsystem_access' => json_encode($filtered)]);
                        }
                    }
                }

                DB::table($subsystemsTbl)->where('subsystem_id', $id)->delete();

                DB::table($adminLogsTbl)->insert([
                    'changes' => "Removed embedded iframe subsystem: {$subsystem->subsystem_name} (URL: {$subsystem->url})",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);

                PatchNoteService::clearAllSubsystemVersionCaches();
            });

            $removedName = $subsystem->subsystem_name;
            $this->closeRemoveModal();
            $this->successMessage = "Embedded iframe subsystem '{$removedName}' has been removed.";
            $this->dispatch('system-refresh-token-changed', token: SubsystemHelper::refreshToken());
        } catch (\Exception $e) {
            $this->closeRemoveModal();
            $this->errorMessage = 'Failed to remove subsystem: ' . $e->getMessage();
        }
    }

    public function with(): array
    {
        $all = DB::table(SubsystemHelper::table())
            ->orderByDesc('is_active')
            ->orderBy('subsystem_name')
            ->get();

        $activeCount = $all->where('is_active', true)->count();
        $deactivatedCount = $all->where('is_active', false)->count();

        $filtered = $all->filter(function ($sub) {
            if ($this->statusFilter === 'active' && !$sub->is_active) {
                return false;
            }
            if ($this->statusFilter === 'deactivated' && $sub->is_active) {
                return false;
            }
            $q = strtolower(trim($this->search));
            if ($q !== '') {
                $haystack = strtolower($sub->subsystem_name . ' ' . ($sub->url ?? '') . ' ' . ($sub->subsystem_version ?? ''));
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        });

        return [
            'subsystems' => $filtered,
            'totalCount' => $all->count(),
            'activeCount' => $activeCount,
            'deactivatedCount' => $deactivatedCount,
        ];
    }
};
?>

@push('styles')
    @vite(['resources/css/admin/activity_logs.css', 'resources/css/admin/subsystems.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .sub-manage-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .sub-filter-pills {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            padding: 4px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }
        [data-theme="dark"] .sub-filter-pills {
            background: #0f172a;
            border-color: #1e293b;
        }
        .sub-filter-pill {
            border: none;
            background: transparent;
            color: #475569;
            font-size: 12.5px;
            font-weight: 600;
            padding: 6px 12px;
            border-radius: 7px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s ease;
        }
        .sub-filter-pill.active {
            background: #ffffff;
            color: #003699;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        [data-theme="dark"] .sub-filter-pill {
            color: #94a3b8;
        }
        [data-theme="dark"] .sub-filter-pill.active {
            background: #1e293b;
            color: #60a5fa;
        }
        .sub-pill-count {
            font-size: 11px;
            padding: 1px 6px;
            border-radius: 999px;
            background: rgba(100, 116, 139, 0.14);
        }
        .sub-filter-pill.active .sub-pill-count {
            background: rgba(0, 54, 153, 0.12);
            color: #003699;
        }
        [data-theme="dark"] .sub-filter-pill.active .sub-pill-count {
            background: rgba(96, 165, 250, 0.2);
            color: #93c5fd;
        }
        .sub-search-input {
            padding: 8px 14px;
            border-radius: 8px;
            border: 1.5px solid #e2e8f0;
            background: #ffffff;
            color: #1e293b;
            font-size: 13px;
            min-width: 220px;
            outline: none;
        }
        .sub-search-input:focus {
            border-color: #003699;
        }
        [data-theme="dark"] .sub-search-input {
            background: #0f172a;
            border-color: #334155;
            color: #f8fafc;
        }
        .sub-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 700;
        }
        .sub-status-pill.is-active {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }
        .sub-status-pill.is-inactive {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        [data-theme="dark"] .sub-status-pill.is-active {
            background: rgba(22, 163, 74, 0.18);
            color: #4ade80;
            border-color: rgba(22, 163, 74, 0.35);
        }
        [data-theme="dark"] .sub-status-pill.is-inactive {
            background: rgba(239, 68, 68, 0.18);
            color: #f87171;
            border-color: rgba(239, 68, 68, 0.35);
        }
        .sub-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .sub-modal-card {
            width: 100%;
            max-width: 560px;
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.24);
            overflow: hidden;
        }
        [data-theme="dark"] .sub-modal-card {
            background: #131c2e;
            border-color: #1e293b;
        }
        .sub-modal-header {
            padding: 16px 22px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        [data-theme="dark"] .sub-modal-header {
            background: #0f172a;
            border-bottom-color: #1e293b;
        }
        .sub-modal-body {
            padding: 20px 22px;
        }
        .sub-embed-toggle-box {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            cursor: pointer;
            padding: 12px 14px;
            border-radius: 10px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
        }
        [data-theme="dark"] .sub-embed-toggle-box {
            background: #0f172a;
            border-color: #334155;
        }
    </style>
@endpush

<div class="activity-logs-container">
    <!-- Header -->
    <div class="page-header" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1>Manage Subsystems</h1>
            <p>Register new subsystems, configure external embedded sites, update versions, and activate or deactivate modules.</p>
        </div>
        <button type="button" class="btn-primary" wire:click="openCreateModal" style="display: inline-flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-plus"></i> Register Subsystem
        </button>
    </div>

    <!-- Alerts -->
    @if($successMessage)
        <div class="alert alert-success">
            <i class="fa-solid fa-circle-check"></i> {{ $successMessage }}
        </div>
    @endif
    @if($errorMessage)
        <div class="alert alert-error">
            <i class="fa-solid fa-triangle-exclamation"></i> {{ $errorMessage }}
        </div>
    @endif

    <!-- Filter & Search Bar -->
    <div class="sub-manage-topbar">
        <div class="sub-filter-pills">
            <button type="button" class="sub-filter-pill {{ $statusFilter === 'all' ? 'active' : '' }}" wire:click="setStatusFilter('all')">
                All <span class="sub-pill-count">{{ $totalCount }}</span>
            </button>
            <button type="button" class="sub-filter-pill {{ $statusFilter === 'active' ? 'active' : '' }}" wire:click="setStatusFilter('active')">
                Active <span class="sub-pill-count">{{ $activeCount }}</span>
            </button>
            <button type="button" class="sub-filter-pill {{ $statusFilter === 'deactivated' ? 'active' : '' }}" wire:click="setStatusFilter('deactivated')">
                Deactivated <span class="sub-pill-count">{{ $deactivatedCount }}</span>
            </button>
        </div>

        <input type="text"
               class="sub-search-input"
               placeholder="Search subsystems or URL..."
               wire:model.live.debounce.250ms="search">
    </div>

    <!-- Unified Subsystems Table -->
    <div class="logs-table-card">
        <div class="table-responsive">
            <table class="logs-table">
                <thead>
                    <tr>
                        <th style="width: 24%">Subsystem Name</th>
                        <th style="width: 11%">Status</th>
                        <th style="width: 11%">Version</th>
                        <th style="width: 24%">Target / Mode</th>
                        <th style="width: 14%">Last Updated</th>
                        <th style="width: 16%; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($subsystems as $sub)
                        @php
                            $isCoreSub = \App\Helpers\SubsystemHelper::isCore($sub->subsystem_name);
                            $subUrl = $sub->url ?? null;
                            $subIsIframe = (bool) ($sub->is_iframe ?? false);
                            $isEmbeddedIframe = !$isCoreSub && !empty($subUrl) && $subIsIframe;
                            $isProtected = ($sub->subsystem_name === 'Admin Console' || $sub->subsystem_name === 'Profile Manager');
                        @endphp
                        <tr wire:key="sub-manage-{{ $sub->subsystem_id }}">
                            <td>
                                <div class="admin-name-cell">
                                    <span class="name">{{ $sub->subsystem_name }}</span>
                                </div>
                            </td>
                            <td>
                                @if($sub->is_active)
                                    <span class="sub-status-pill is-active">
                                        <i class="fa-solid fa-circle" style="font-size: 7px;"></i> Active
                                    </span>
                                @else
                                    <span class="sub-status-pill is-inactive">
                                        <i class="fa-solid fa-circle" style="font-size: 7px;"></i> Offline
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if(!empty($sub->subsystem_version))
                                    <span class="subsystem-badge">
                                        <i class="fa-solid fa-code-branch" style="margin-right: 4px;"></i> v{{ $sub->subsystem_version }}
                                    </span>
                                @else
                                    <span style="font-size: 12px; color: #94a3b8;">—</span>
                                @endif
                            </td>
                            <td>
                                @if($isCoreSub)
                                    <span style="font-size: 12px; color: #64748b; font-weight: 500;">
                                        <i class="fa-solid fa-cubes" style="margin-right: 4px;"></i> Built-in Core Module
                                    </span>
                                @elseif(!empty($subUrl))
                                    <div style="display: flex; flex-direction: column; gap: 3px;">
                                        <span style="font-size: 11.5px; font-weight: 600; color: {{ $subIsIframe ? '#0284c7' : '#7c3aed' }};">
                                            <i class="fa-solid {{ $subIsIframe ? 'fa-window-maximize' : 'fa-arrow-up-right-from-square' }}" style="margin-right: 4px;"></i>
                                            {{ $subIsIframe ? 'Embedded Iframe' : 'Direct External Link' }}
                                        </span>
                                        <span style="font-size: 11.5px; color: #64748b; word-break: break-all;">{{ $subUrl }}</span>
                                    </div>
                                @else
                                    <span style="font-size: 12px; color: #94a3b8; font-style: italic;">No URL configured</span>
                                @endif
                            </td>
                            <td>
                                <div class="log-timestamp">
                                    <span class="log-date">{{ \Carbon\Carbon::parse($sub->update_at)->format('Y-m-d H:i') }}</span>
                                    <span class="time-ago">{{ \Carbon\Carbon::parse($sub->update_at)->diffForHumans() }}</span>
                                </div>
                            </td>
                            <td style="text-align: center;">
                                <div style="display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; justify-content: center;">
                                    <button type="button"
                                            class="btn-action-activate"
                                            style="background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;"
                                            wire:click="openEditModal({{ $sub->subsystem_id }})"
                                            title="Configure subsystem">
                                        <i class="fa-solid fa-sliders"></i> Configure
                                    </button>

                                    @if($sub->is_active)
                                        @if($isProtected)
                                            <button type="button" class="btn-action-deactivate" style="opacity: 0.5; cursor: not-allowed;" title="Critical system modules cannot be deactivated" disabled>
                                                <i class="fa-solid fa-lock"></i> Protected
                                            </button>
                                        @else
                                            <button type="button" class="btn-action-deactivate" wire:click="deactivateSubsystem({{ $sub->subsystem_id }})">
                                                <i class="fa-solid fa-power-off"></i> Deactivate
                                            </button>
                                        @endif
                                    @else
                                        <button type="button" class="btn-action-activate" wire:click="activateSubsystem({{ $sub->subsystem_id }})">
                                            <i class="fa-solid fa-bolt"></i> Activate
                                        </button>
                                    @endif

                                    @if($isEmbeddedIframe)
                                        <button type="button"
                                                class="btn-action-remove"
                                                wire:click="confirmRemoveSubsystem({{ $sub->subsystem_id }})"
                                                title="Remove embedded iframe subsystem">
                                            <i class="fa-solid fa-trash-can"></i> Remove
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="fa-solid fa-server"></i>
                                    <h3>No Subsystems Found</h3>
                                    <p>No subsystem modules match the current filter.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Register / Configure Modal -->
    @if($showModal)
        <div class="sub-modal-backdrop" wire:click.self="closeModal">
            <div class="sub-modal-card">
                <div class="sub-modal-header">
                    <div>
                        <h3 style="margin: 0; font-size: 16px; font-weight: 700;">
                            {{ $editingId === 'new' ? 'Register New Subsystem' : 'Configure Subsystem' }}
                        </h3>
                        <p style="margin: 2px 0 0 0; font-size: 12px; color: #64748b;">
                            {{ $editingId === 'new' ? 'Add a new portal module or embedded external site.' : 'Update version or external URL settings.' }}
                        </p>
                    </div>
                    <button type="button" wire:click="closeModal" style="background: transparent; border: none; font-size: 20px; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
                </div>

                <div class="sub-modal-body">
                    <form wire:submit.prevent="saveSubsystem">
                        <div class="form-group">
                            <label for="modalSubName">Subsystem Name</label>
                            <input type="text"
                                   id="modalSubName"
                                   placeholder="e.g. Old RMS Portal"
                                   wire:model="subsystemName"
                                   @if($editingId !== 'new') disabled @endif>
                            @error('subsystemName') <span class="error-message">{{ $message }}</span> @enderror
                        </div>

                        <div class="form-group">
                            <label for="modalSubVersion">
                                Version Number
                                @if($editingId === 'new' || !$isEditingCore)
                                    <span style="font-weight: 400; color: #64748b;">(Optional)</span>
                                @endif
                            </label>
                            <input type="text"
                                   id="modalSubVersion"
                                   placeholder="e.g. 1.0.0 (optional)"
                                   wire:model="subsystemVersion">
                            @error('subsystemVersion') <span class="error-message">{{ $message }}</span> @enderror
                        </div>

                        @if($editingId === 'new' || !$isEditingCore)
                            <div class="form-group">
                                <label for="modalSubUrl">Target URL <span style="font-weight: 400; color: #64748b;">(External / Locally Deployed Site)</span></label>
                                <input type="url"
                                       id="modalSubUrl"
                                       placeholder="e.g. http://130.0.60.3"
                                       wire:model="subsystemUrl">
                                <small style="color: #64748b; font-size: 12px; line-height: 1.4;">
                                    Enter the full <code>http://</code> or <code>https://</code> address. After adding, grant role access in <strong>Management &rarr; Roles &rarr; External Subsystems</strong>.
                                </small>
                                @error('subsystemUrl') <span class="error-message">{{ $message }}</span> @enderror
                            </div>

                            <div class="form-group" style="margin-top: -6px;">
                                <label class="sub-embed-toggle-box">
                                    <input type="checkbox"
                                           id="modalSubIsIframe"
                                           wire:model="isIframe"
                                           style="width: 18px; height: 18px; margin-top: 2px; cursor: pointer; flex-shrink: 0;">
                                    <span style="display: flex; flex-direction: column; gap: 3px;">
                                        <span style="font-weight: 600; font-size: 13.5px;">Open inside RMS Portal Frame (Embedded Iframe)</span>
                                        <span style="font-weight: 400; font-size: 12px; color: #64748b; line-height: 1.4;">
                                            Keeps the RMS header, action bar, notifications, and floating widgets visible around the embedded site. Uncheck to open in a new tab.
                                        </span>
                                    </span>
                                </label>
                            </div>
                        @endif

                        <div class="form-actions" style="margin-top: 12px;">
                            <button type="button" class="btn-secondary" wire:click="closeModal">Cancel</button>
                            <button type="submit" class="btn-primary">
                                <i class="fa-solid fa-floppy-disk"></i> Save Configuration
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Remove Embedded Iframe Confirmation Modal -->
    @if($showRemoveModal)
        <div class="sub-modal-backdrop" wire:click.self="closeRemoveModal">
            <div class="sub-modal-card" style="max-width: 440px;">
                <div class="sub-modal-header">
                    <div>
                        <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #dc2626;">
                            <i class="fa-solid fa-triangle-exclamation" style="margin-right: 6px;"></i> Remove Embedded Iframe
                        </h3>
                        <p style="margin: 2px 0 0 0; font-size: 12px; color: #64748b;">
                            This action permanently deletes this embedded subsystem.
                        </p>
                    </div>
                    <button type="button" wire:click="closeRemoveModal" style="background: transparent; border: none; font-size: 20px; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
                </div>

                <div class="sub-modal-body">
                    <p style="margin: 0 0 12px 0; font-size: 13.5px; line-height: 1.5;">
                        Are you sure you want to remove <strong>{{ $removingName }}</strong>?
                    </p>
                    @if($removingUrl)
                        <div style="padding: 10px 12px; border-radius: 8px; background: rgba(220, 38, 38, 0.06); border: 1px solid rgba(220, 38, 38, 0.18); font-size: 12px; color: #64748b; word-break: break-all; margin-bottom: 16px;">
                            <i class="fa-solid fa-window-maximize" style="color: #0284c7; margin-right: 6px;"></i>{{ $removingUrl }}
                        </div>
                    @endif
                    <div class="form-actions" style="margin-top: 8px;">
                        <button type="button" class="btn-secondary" wire:click="closeRemoveModal">Cancel</button>
                        <button type="button"
                                class="btn-primary"
                                style="background: #dc2626; border-color: #dc2626;"
                                wire:click="removeSubsystem">
                            <i class="fa-solid fa-trash-can"></i> Remove
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
