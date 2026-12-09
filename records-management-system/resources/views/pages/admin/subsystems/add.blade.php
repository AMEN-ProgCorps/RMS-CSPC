<?php
/**
 * Admin Console - Add/Update Subsystems Volt Component
 * 
 * Provides an editor to register new subsystems or update the version of existing subsystems.
 */

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.admin')] #[Title('Admin Console - Register & Update Subsystems')] class extends Component {
    /** @var string|null Selected subsystem option (empty, 'new', or numeric ID) */
    public ?string $selectedOption = '';

    /** @var string The name of the subsystem */
    public string $subsystemName = '';

    /** @var string The version number */
    public string $subsystemVersion = '';

    /** @var string Target URL for external/embedded subsystems */
    public string $subsystemUrl = '';

    /** @var bool Whether to render the external URL inside an RMS iframe layout */
    public bool $isIframe = true;

    /** @var bool Whether the currently selected existing subsystem is a built-in core module */
    public bool $isSelectedCore = false;

    /** @var string Success message */
    public string $successMessage = '';

    /** @var string Error message */
    public string $errorMessage = '';

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if (!$perms || (!$perms->is_sadm && !$perms->is_developer && !$perms->can_access_subsystems)) {
            $this->redirect(route('portal'));
            return;
        }

        $editId = request()->query('edit');
        if (is_string($editId) && ctype_digit($editId)) {
            $this->selectedOption = $editId;
            $this->updatedSelectedOption($editId);
        }
    }

    /**
     * Clear alert messages.
     */
    public function clearMessages(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Reset the form inputs.
     */
    public function resetForm(): void
    {
        $this->selectedOption = '';
        $this->subsystemName = '';
        $this->subsystemVersion = '';
        $this->subsystemUrl = '';
        $this->isIframe = true;
        $this->isSelectedCore = false;
        $this->clearMessages();
    }

    /**
     * Triggered when the selected subsystem option changes.
     */
    public function updatedSelectedOption(string $value): void
    {
        $this->clearMessages();
        
        if ($value === '' || $value === 'new') {
            $this->subsystemName = '';
            $this->subsystemVersion = '';
            $this->subsystemUrl = '';
            $this->isIframe = true;
            $this->isSelectedCore = false;
            return;
        }

        $subsystemsTbl = \App\Helpers\SubsystemHelper::table();
        $subsystem = \DB::table($subsystemsTbl)->where('subsystem_id', $value)->first();
        if ($subsystem) {
            $this->subsystemName = $subsystem->subsystem_name;
            $this->subsystemVersion = $subsystem->subsystem_version;
            $this->isSelectedCore = \App\Helpers\SubsystemHelper::isCore($subsystem->subsystem_name);
            $this->subsystemUrl = (string) ($subsystem->url ?? '');
            $this->isIframe = (bool) ($subsystem->is_iframe ?? true);
        }
    }

    /**
     * Save/Update the subsystem configuration.
     */
    public function saveSubsystem(): void
    {
        $this->clearMessages();

        $subsystemsTbl = \App\Helpers\SubsystemHelper::table();
        $versionsLogTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_subsystem_versions_log') ? 'sys_subsystem_versions_log' : 'subsystem_versions_log';
        $adminLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
        $hasEmbedCols = \App\Helpers\SubsystemHelper::hasEmbedColumns();

        // 1. Validation
        if ($this->selectedOption === '') {
            $this->errorMessage = 'Please select an option from the dropdown.';
            return;
        }

        $this->subsystemUrl = trim($this->subsystemUrl);
        $this->subsystemVersion = trim($this->subsystemVersion);

        if ($this->selectedOption === 'new') {
            $rules = [
                'subsystemName' => "required|string|max:255|unique:{$subsystemsTbl},subsystem_name",
                'subsystemVersion' => ['nullable', 'string', 'max:50', 'regex:/^\d+\.\d+\.\d+$/'],
                'subsystemUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            ];
            $this->validate($rules, [
                'subsystemName.unique' => 'This subsystem is already registered.',
                'subsystemVersion.regex' => 'Version must follow semantic versioning (e.g. 1.0.0) or be left blank.',
                'subsystemUrl.url' => 'Target URL must be a valid http:// or https:// address (e.g. https://103.203.200.20).',
            ]);
        } else {
            $rules = [
                'subsystemVersion' => [$this->isSelectedCore ? 'required' : 'nullable', 'string', 'max:50', 'regex:/^\d+\.\d+\.\d+$/'],
            ];
            if (!$this->isSelectedCore) {
                $rules['subsystemUrl'] = ['nullable', 'string', 'max:2048', 'url:http,https'];
            }
            $this->validate($rules, [
                'subsystemVersion.regex' => 'Version must follow semantic versioning (e.g. 1.0.0) or be left blank.',
                'subsystemUrl.url' => 'Target URL must be a valid http:// or https:// address (e.g. https://103.203.200.20).',
            ]);
        }

        // 2. Perform DB transaction
        try {
            \DB::transaction(function () use ($subsystemsTbl, $versionsLogTbl, $adminLogsTbl, $hasEmbedCols) {
                if ($this->selectedOption === 'new') {
                    // Create mode
                    $insertData = [
                        'subsystem_name' => trim($this->subsystemName),
                        'subsystem_version' => trim($this->subsystemVersion),
                        'is_active' => true,
                        'created_at' => now(),
                        'update_at' => now(),
                    ];

                    if ($hasEmbedCols) {
                        $insertData['url'] = $this->subsystemUrl !== '' ? $this->subsystemUrl : null;
                        $insertData['is_iframe'] = $this->subsystemUrl !== '' ? (bool) $this->isIframe : false;
                    }

                    $id = \DB::table($subsystemsTbl)->insertGetId($insertData, 'subsystem_id');

                    // Insert version log only when a version was provided
                    if (trim($this->subsystemVersion) !== '') {
                        \DB::table($versionsLogTbl)->insert([
                            'subsystem_key' => $id,
                            'version_change' => trim($this->subsystemVersion),
                            'changes_on' => now(),
                        ]);
                    }

                    // Insert admin audit log
                    $verNote = trim($this->subsystemVersion) !== '' ? 'Version: ' . trim($this->subsystemVersion) : 'No version';
                    $urlNote = $this->subsystemUrl !== ''
                        ? ', URL: ' . $this->subsystemUrl . ($this->isIframe ? ' [Embedded Frame]' : ' [Direct Link]')
                        : '';
                    \DB::table($adminLogsTbl)->insert([
                        'changes' => "Registered new subsystem: " . trim($this->subsystemName) . " (" . $verNote . $urlNote . ")",
                        'admin_id' => auth()->id(),
                        'what_system' => 3, // Admin Console
                        'when_changes' => now(),
                    ]);

                    $this->successMessage = 'Subsystem successfully registered!';
                } else {
                    // Update mode
                    $subsystem = \DB::table($subsystemsTbl)->where('subsystem_id', $this->selectedOption)->first();
                    if (!$subsystem) {
                        throw new \Exception('Subsystem not found.');
                    }

                    $isCore = \App\Helpers\SubsystemHelper::isCore($subsystem->subsystem_name);
                    $oldVersion = $subsystem->subsystem_version;
                    $newVersion = trim($this->subsystemVersion);

                    $updatePayload = [];
                    $auditParts = [];

                    if ($oldVersion !== $newVersion) {
                        $updatePayload['subsystem_version'] = $newVersion;
                        $auditParts[] = "version " . ($oldVersion !== '' ? $oldVersion : 'none') . " -> " . ($newVersion !== '' ? $newVersion : 'none');

                        // Insert version log when a version is specified
                        if ($newVersion !== '') {
                            \DB::table($versionsLogTbl)->insert([
                                'subsystem_key' => $this->selectedOption,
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
                                : "URL cleared";
                        }
                    }

                    if (!empty($updatePayload)) {
                        $updatePayload['update_at'] = now();
                        \DB::table($subsystemsTbl)->where('subsystem_id', $this->selectedOption)->update($updatePayload);

                        // Insert admin audit log
                        \DB::table($adminLogsTbl)->insert([
                            'changes' => "Updated subsystem '{$subsystem->subsystem_name}': " . implode('; ', $auditParts),
                            'admin_id' => auth()->id(),
                            'what_system' => 3, // Admin Console
                            'when_changes' => now(),
                        ]);
                    }

                    $this->successMessage = 'Subsystem configuration successfully updated!';
                }

                $this->subsystemVersion = '';
                $this->subsystemUrl = '';
                $this->isIframe = true;
                $this->isSelectedCore = false;
                $this->selectedOption = '';
                $this->subsystemName = '';

                // Clear all subsystem version layout caches immediately
                \App\Services\PatchNoteService::clearAllSubsystemVersionCaches();
            });

            // Hand the new token to this tab so other open tabs pick up the updated subsystem list
            $this->dispatch('system-refresh-token-changed', token: \App\Helpers\SubsystemHelper::refreshToken());
        } catch (\Exception $e) {
            $this->errorMessage = 'Failed to save subsystem: ' . $e->getMessage();
        }
    }

    /**
     * Pass subsystems list to the template.
     */
    public function with(): array
    {
        $subsystemsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
        $subsystems = \DB::table($subsystemsTbl)->orderBy('subsystem_name')->get();

        return [
            'subsystems' => $subsystems,
        ];
    }
};
?>

@push('styles')
    @vite(['resources/css/admin/activity_logs.css', 'resources/css/admin/subsystems.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
@endpush

<div class="activity-logs-container">
    <!-- Header -->
    <div class="page-header">
        <h1>Register & Update Subsystems</h1>
        <p>Register a new system module or bump the version of an existing module.</p>
    </div>

    <!-- Alert Banners -->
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

    <!-- Form Card -->
    <div class="subsystem-form-card">
        <form wire:submit.prevent="saveSubsystem">
            
            <!-- Selection Dropdown -->
            <div class="form-group">
                <label for="subsystemSelect">Choose Action / Subsystem</label>
                <select id="subsystemSelect" wire:model.live="selectedOption">
                    <option value="">-- Choose Option --</option>
                    <option value="new">Register New Subsystem</option>
                    @foreach($subsystems as $sub)
                        <option value="{{ $sub->subsystem_id }}">Configure: {{ $sub->subsystem_name }}@if(!empty($sub->subsystem_version)) (Current: v{{ $sub->subsystem_version }})@endif</option>
                    @endforeach
                </select>
            </div>

            @if($selectedOption !== '')
                <!-- Subsystem Name -->
                <div class="form-group">
                    <label for="subName">Subsystem Name</label>
                    <input type="text" 
                           id="subName" 
                           placeholder="e.g. Document Tracking System" 
                           wire:model="subsystemName"
                           @if($selectedOption !== 'new') disabled @endif>
                    @error('subsystemName') <span class="error-message">{{ $message }}</span> @enderror
                </div>

                <!-- Version -->
                <div class="form-group">
                    <label for="subVersion">Version Number @if($selectedOption === 'new' || !$isSelectedCore)<span style="font-weight: 400; color: #64748b;">(Optional)</span>@endif</label>
                    <input type="text" 
                           id="subVersion" 
                           placeholder="e.g. 1.0.0 (optional)" 
                           wire:model="subsystemVersion">
                    @error('subsystemVersion') <span class="error-message">{{ $message }}</span> @enderror
                </div>

                @if($selectedOption === 'new' || !$isSelectedCore)
                    <!-- External / Embedded Target URL -->
                    <div class="form-group">
                        <label for="subUrl">Target URL <span style="font-weight: 400; color: #64748b;">(External / Locally Deployed Site)</span></label>
                        <input type="url"
                               id="subUrl"
                               placeholder="e.g. https://103.203.200.20"
                               wire:model="subsystemUrl">
                        <small style="color: #64748b; font-size: 12px; line-height: 1.4;">
                            Enter the full <code>http://</code> or <code>https://</code> address of the deployed site. Leave blank if this module does not link to an external URL.
                        </small>
                        @error('subsystemUrl') <span class="error-message">{{ $message }}</span> @enderror
                    </div>

                    <!-- Display Mode: Embedded Iframe vs Direct Redirect -->
                    <div class="form-group" style="margin-top: -6px;">
                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 12px 14px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #f8fafc;">
                            <input type="checkbox"
                                   id="subIsIframe"
                                   wire:model="isIframe"
                                   style="width: 18px; height: 18px; margin-top: 2px; cursor: pointer; flex-shrink: 0;">
                            <span style="display: flex; flex-direction: column; gap: 3px;">
                                <span style="font-weight: 600; font-size: 13.5px;">Open inside RMS Portal Frame (Embedded Iframe)</span>
                                <span style="font-weight: 400; font-size: 12px; color: #64748b; line-height: 1.4;">
                                    Keeps the RMS header, action bar, notifications, and floating widgets visible around the embedded site. Uncheck to open the URL directly in a new tab.
                                </span>
                            </span>
                        </label>
                    </div>
                @endif

                <!-- Actions -->
                <div class="form-actions">
                    <button type="button" class="btn-secondary" wire:click="resetForm">
                        Cancel
                    </button>
                    <button type="submit" class="btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Configuration
                    </button>
                </div>
            @endif

        </form>
    </div>
</div>
