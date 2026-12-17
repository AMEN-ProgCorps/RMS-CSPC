<?php

namespace App\Traits;

use App\Services\DtsCfPresetService;

trait WithDtsCfPresets
{
    public array $cfPresets = [];
    public bool $showCfPresetModal = false;
    public ?int $editingCfPresetId = null;
    public string $cfPresetName = '';
    public string $cfPresetFor = 'office';
    public array $cfPresetSelectedOffices = [];
    public string $cfPresetOfficeSearch = '';

    /**
     * Load Copy Furnished presets visible to the authenticated user.
     */
    public function loadCfPresets(): void
    {
        $this->cfPresets = DtsCfPresetService::getPresetsForUser(
            auth()->user(),
            $this->offices ?? []
        );
    }

    /**
     * Open the modal to create a new Copy Furnished preset.
     * Optionally pre-fills with currently selected Copy Furnished offices.
     */
    public function openCfPresetCreator(bool $prefillFromSelected = false): void
    {
        $this->resetErrorBag(['cfPresetName', 'cfPresetFor', 'cfPresetSelectedOffices']);
        $this->editingCfPresetId = null;
        $this->cfPresetName = '';
        $this->cfPresetOfficeSearch = '';
        $this->cfPresetFor = ($this->allowCustomFlowScopeSelection ?? false) ? 'user' : 'office';

        if ($prefillFromSelected && ! empty($this->cf_selected_offices)) {
            $this->cfPresetSelectedOffices = DtsCfPresetService::sanitizeOfficeCodes($this->cf_selected_offices);
        } else {
            $this->cfPresetSelectedOffices = [];
        }

        $this->showCfPresetModal = true;
    }

    /**
     * Open the modal to edit an existing Copy Furnished preset.
     */
    public function openCfPresetEditor(int $presetId): void
    {
        $this->resetErrorBag(['cfPresetName', 'cfPresetFor', 'cfPresetSelectedOffices']);

        $preset = collect($this->cfPresets)->firstWhere('id', $presetId);
        if (! $preset || empty($preset['can_manage'])) {
            return;
        }

        $this->editingCfPresetId = (int) $preset['id'];
        $this->cfPresetName = (string) ($preset['cluster_name'] ?? '');
        $this->cfPresetFor = (string) ($preset['preset_for'] ?? 'office');
        $this->cfPresetSelectedOffices = collect($preset['offices'] ?? [])
            ->pluck('office_code')
            ->values()
            ->toArray();
        $this->cfPresetOfficeSearch = '';
        $this->showCfPresetModal = true;
    }

    /**
     * Close the Copy Furnished preset modal.
     */
    public function closeCfPresetModal(): void
    {
        $this->showCfPresetModal = false;
        $this->editingCfPresetId = null;
        $this->cfPresetOfficeSearch = '';
    }

    /**
     * Toggle an individual office in the preset builder modal.
     */
    public function toggleCfPresetOffice(string $officeCode): void
    {
        $officeCode = trim($officeCode);
        if ($officeCode === '' || in_array($officeCode, ['ORIGIN', '[H]', '[HUB]', 'ALL'], true)) {
            return;
        }

        if (in_array($officeCode, $this->cfPresetSelectedOffices, true)) {
            $this->cfPresetSelectedOffices = array_values(
                array_filter($this->cfPresetSelectedOffices, fn ($c) => $c !== $officeCode)
            );
        } else {
            $this->cfPresetSelectedOffices[] = $officeCode;
        }
    }

    /**
     * Quick-add all member offices of an existing cluster into the preset builder modal.
     */
    public function addClusterToCfPreset(string $clusterCode): void
    {
        $cluster = collect($this->officeClusters ?? [])->firstWhere('cluster_code', $clusterCode);
        if (! $cluster || empty($cluster['offices'])) {
            return;
        }

        $codes = collect($cluster['offices'])->pluck('office_code')->toArray();
        $this->cfPresetSelectedOffices = DtsCfPresetService::sanitizeOfficeCodes(
            array_merge($this->cfPresetSelectedOffices, $codes)
        );
    }

    /**
     * Clear all selected offices in the preset builder modal.
     */
    public function clearCfPresetOffices(): void
    {
        $this->cfPresetSelectedOffices = [];
    }

    /**
     * Persist a new or edited Copy Furnished preset and apply it to the form.
     */
    public function saveCfPreset(): void
    {
        $this->validate([
            'cfPresetName'            => 'required|string|max:150',
            'cfPresetSelectedOffices' => 'required|array|min:1',
        ], [
            'cfPresetName.required'            => 'Please enter a name for this preset.',
            'cfPresetSelectedOffices.required' => 'Please select at least one office.',
            'cfPresetSelectedOffices.min'      => 'Please select at least one office.',
        ]);

        try {
            // Capture previous office codes if editing an existing preset so removed offices can be cleaned up
            $removedCodes = [];
            if ($this->editingCfPresetId !== null) {
                $previousPreset = collect($this->cfPresets)->firstWhere('id', $this->editingCfPresetId);
                $previousCodes = collect($previousPreset['offices'] ?? [])->pluck('office_code')->all();
                $newSanitized = DtsCfPresetService::sanitizeOfficeCodes($this->cfPresetSelectedOffices);
                $removedCodes = array_values(array_diff($previousCodes, $newSanitized));
            }

            $saved = DtsCfPresetService::savePreset(
                auth()->user(),
                $this->cfPresetName,
                $this->cfPresetSelectedOffices,
                $this->cfPresetFor,
                $this->editingCfPresetId
            );

            $this->loadCfPresets();

            // Merge saved preset offices into the current Copy Furnished selection
            // (excluding the current originating office and any offices removed during edit)
            $originCode = $this->originating_office
                ?? ($this->unit_college ?? ($this->source_office ?? ($this->userOfficeCode ?? '')));
            $codesToApply = array_values(array_filter(
                $saved['office_codes'],
                fn ($c) => $c !== $originCode
            ));

            $base = array_values(array_filter(
                $this->cf_selected_offices ?? [],
                fn ($c) => $c !== 'ALL' && ! in_array($c, $removedCodes, true)
            ));
            $this->cf_selected_offices = array_values(array_unique(array_merge($base, $codesToApply)));

            $this->showCfPresetModal = false;
            $this->editingCfPresetId = null;
            $this->cfPresetOfficeSearch = '';

            $this->dispatch('cf-preset-saved', presetCode: $saved['preset_code']);
        } catch (\Throwable $e) {
            $this->addError('cfPresetName', $e->getMessage());
        }
    }

    /**
     * Delete a Copy Furnished preset owned by the user (or Super Admin).
     */
    public function deleteCfPreset(int $presetId): void
    {
        try {
            $deletedCode = DtsCfPresetService::deletePreset(auth()->user(), $presetId);
            $this->loadCfPresets();

            if ($deletedCode) {
                $this->dispatch('cf-preset-deleted', presetCode: $deletedCode);
            }
        } catch (\Throwable $e) {
            $this->toastMessage = $e->getMessage();
        }
    }
}
