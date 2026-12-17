<?php

namespace App\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait WithDtsCustomFlowManager
{
    public ?int $editingCustomFlowId = null;
    public array $userCustomFlows = [];
    public string $customFlowListSearch = '';

    /**
     * Resolve the flow_use category for the current DTS create page.
     */
    protected function getCustomFlowUseType(): string
    {
        return 'internal';
    }

    /**
     * Reload the main $this->flows dropdown list for the current page's flow_use.
     */
    protected function reloadPageFlows(): void
    {
        $flowUse = $this->getCustomFlowUseType();
        $userOfficeId = auth()->user()?->details?->office_id;
        $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

        $this->flows = DB::table('dts_transaction_flow')
            ->where('is_active', true)
            ->whereIn('flow_use', [$flowUse, 'none'])
            ->where('flow_name', 'not like', 'Flow for %')
            ->where(function ($query) use ($userOfficeId, $detailsTable) {
                $query->where('flow_for', 'system')
                    ->orWhere(function ($q) {
                        $q->where('flow_for', 'user')
                            ->where('added_by', auth()->id());
                    });

                if ($userOfficeId) {
                    $query->orWhere(function ($q) use ($userOfficeId, $detailsTable) {
                        $q->where('flow_for', 'office')
                            ->whereExists(function ($sub) use ($userOfficeId, $detailsTable) {
                                $sub->select(DB::raw(1))
                                    ->from($detailsTable)
                                    ->whereColumn('account_id', 'dts_transaction_flow.added_by')
                                    ->where('office_id', $userOfficeId);
                            });
                    });
                }
            })
            ->orderBy('flow_name')
            ->get()
            ->map(fn ($f) => (array) $f)
            ->toArray();
    }

    /**
     * Load custom flows created by the authenticated user (or all active custom flows for Super Admin)
     * for the current DTS create page.
     */
    public function loadUserCustomFlows(): void
    {
        $user = auth()->user();
        if (! $user) {
            $this->userCustomFlows = [];
            return;
        }

        $flowUse = $this->getCustomFlowUseType();
        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);

        $query = DB::table('dts_transaction_flow')
            ->where('is_active', true)
            ->where('flow_code', 'like', 'FLOW-CUSTOM-%')
            ->where('flow_name', 'not like', 'Flow for %')
            ->whereIn('flow_use', [$flowUse, 'none']);

        if (! $isSadm) {
            $query->where('added_by', $user->id);
        }

        $rows = $query->orderByDesc('date_added')->orderBy('flow_name')->get();

        if ($rows->isEmpty()) {
            $this->userCustomFlows = [];
            return;
        }

        $flowIds = $rows->pluck('id')->all();
        $stepsByFlow = DB::table('dts_sequence_list')
            ->whereIn('control_id', $flowIds)
            ->orderBy('sequence_ranking')
            ->get()
            ->groupBy('control_id');

        $this->userCustomFlows = $rows->map(function ($row) use ($stepsByFlow) {
            $steps = ($stepsByFlow[$row->id] ?? collect())
                ->pluck('office_code')
                ->values()
                ->toArray();

            return [
                'id'        => (int) $row->id,
                'flow_code' => (string) $row->flow_code,
                'flow_name' => (string) $row->flow_name,
                'flow_for'  => (string) ($row->flow_for ?? 'office'),
                'steps'     => $steps,
            ];
        })->values()->toArray();
    }

    /**
     * Load a user-created custom flow into the modal form for editing.
     */
    public function editCustomFlow(int $flowId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $flow = DB::table('dts_transaction_flow')
            ->where('id', $flowId)
            ->where('is_active', true)
            ->where('flow_code', 'like', 'FLOW-CUSTOM-%')
            ->first();

        if (! $flow) {
            return;
        }

        if (! $isSadm && (int) $flow->added_by !== (int) $user->id) {
            $this->toastMessage = 'You do not have permission to edit this custom flow.';
            return;
        }

        $steps = DB::table('dts_sequence_list')
            ->where('control_id', $flow->id)
            ->orderBy('sequence_ranking')
            ->pluck('office_code')
            ->values()
            ->toArray();

        $this->resetErrorBag(['customFlowDocType', 'customFlowSequence', 'customFlowFor']);
        $this->editingCustomFlowId = (int) $flow->id;
        $this->customFlowDocType = (string) $flow->flow_name;
        $this->customFlowFor = (string) ($flow->flow_for ?: ($this->allowCustomFlowScopeSelection ? 'user' : 'office'));
        $this->customFlowSequence = $steps;
        $this->customFlowSelectedOffice = '';

        // Load predefined HUB receiving offices if this page supports them (Issuances)
        if (property_exists($this, 'customFlowHubOffices') && Schema::hasTable('dts_hub_flow_datas')) {
            $this->customFlowHubOffices = DB::table('dts_hub_flow_datas')
                ->where('flow_owner', $flow->id)
                ->pluck('offices_hub')
                ->values()
                ->toArray();
        }
    }

    /**
     * Reset the modal form back to creating a new custom flow.
     */
    public function cancelEditCustomFlow(): void
    {
        $this->resetErrorBag(['customFlowDocType', 'customFlowSequence', 'customFlowFor']);
        $this->editingCustomFlowId = null;
        $this->customFlowDocType = '';
        $this->customFlowSequence = [];
        $this->customFlowSelectedOffice = '';
        $this->customFlowFor = ($this->allowCustomFlowScopeSelection ?? false) ? 'user' : 'office';

        if (property_exists($this, 'customFlowHubOffices')) {
            $this->customFlowHubOffices = [];
        }
        if (property_exists($this, 'customFlowSelectedHubOffice')) {
            $this->customFlowSelectedHubOffice = '';
        }
        if (property_exists($this, 'customFlowHubSearch')) {
            $this->customFlowHubSearch = '';
        }
    }

    /**
     * Soft-deactivate a user-created custom flow.
     */
    public function deleteCustomFlow(int $flowId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $flow = DB::table('dts_transaction_flow')
            ->where('id', $flowId)
            ->where('is_active', true)
            ->where('flow_code', 'like', 'FLOW-CUSTOM-%')
            ->first();

        if (! $flow) {
            return;
        }

        if (! $isSadm && (int) $flow->added_by !== (int) $user->id) {
            $this->toastMessage = 'You do not have permission to delete this custom flow.';
            return;
        }

        DB::table('dts_transaction_flow')
            ->where('id', $flow->id)
            ->update(['is_active' => false]);

        if ($this->editingCustomFlowId === (int) $flow->id) {
            $this->cancelEditCustomFlow();
        }

        if (($this->transaction_flow ?? '') === $flow->flow_code) {
            $this->transaction_flow = '';
            if (method_exists($this, 'updatedTransactionFlow')) {
                $this->updatedTransactionFlow('');
            }
        }

        $this->reloadPageFlows();
        $this->loadUserCustomFlows();
    }
}
