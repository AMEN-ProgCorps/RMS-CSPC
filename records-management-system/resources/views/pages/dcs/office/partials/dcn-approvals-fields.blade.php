{{--
  DCS PARTIAL: Office Intake partial (dcn-approvals-fields.blade.php)
  FILE: resources/views/pages/dcs/office/partials/dcn-approvals-fields.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Repeatable approver name and position rows on the office DCN.
--}}
@php
    $approvalRows = $approvalRows ?? [];
    if ($approvalRows === []) {
        $approvalRows = [['position' => '', 'name' => '', 'date' => '']];
    }
    $prevApprovalPositionPlaceholder = trim((string) ($prevApprovalPositionPlaceholder ?? ''));
    $prevApprovalNamePlaceholder = trim((string) ($prevApprovalNamePlaceholder ?? ''));
@endphp
<div class="ofi-approvals" id="ofiApprovals" data-max="9">
    <div class="ofi-approvals-head">
        <label class="ofi-dcn-section-label">Approvals <span class="ofi-req">*</span></label>
        <p class="ofi-approvals-hint">At least one approver (position and name) is required. Signature and date stay blank for wet-ink on the printed form.</p>
        <div id="dcnSuggestApprovals" class="ofi-suggest" hidden></div>
    </div>
    <div class="ofi-approvals-table-wrap">
        <table class="ofi-approvals-table">
            <thead>
                <tr>
                    <th>Position <span class="ofi-req">*</span></th>
                    <th>Name <span class="ofi-req">*</span></th>
                    <th class="ofi-approval-action-col"></th>
                </tr>
            </thead>
            <tbody id="ofiApprovalsList">
                @foreach($approvalRows as $i => $appr)
                    <tr data-approval-row>
                        <td>
                            <input type="text" name="approvalPosition[]" value="{{ $appr['position'] ?? '' }}" required maxlength="255"
                                placeholder="{{ ($i === 0 && $prevApprovalPositionPlaceholder !== '') ? $prevApprovalPositionPlaceholder : 'e.g. College Dean' }}"
                                autocomplete="organization-title">
                        </td>
                        <td>
                            <input type="text" name="approvalName[]" value="{{ $appr['name'] ?? '' }}" required maxlength="255"
                                placeholder="{{ ($i === 0 && $prevApprovalNamePlaceholder !== '') ? $prevApprovalNamePlaceholder : 'Approver name' }}"
                                autocomplete="name">
                        </td>
                        <td class="ofi-approval-action-cell">
                            <button type="button" class="ofi-approval-remove" data-approval-remove title="Remove approval" @if(count($approvalRows) < 2) hidden @endif>
                                <i class="fa-solid fa-xmark"></i> Remove
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <button type="button" class="ofi-add-reviewer" id="ofiAddApproval">
        <i class="fa-solid fa-plus"></i> Add approval
    </button>
</div>

<template id="ofiApprovalRowTpl">
    <tr data-approval-row>
        <td>
            <input type="text" name="approvalPosition[]" value="" required maxlength="255" placeholder="e.g. College Dean" autocomplete="organization-title">
        </td>
        <td>
            <input type="text" name="approvalName[]" value="" required maxlength="255" placeholder="Approver name" autocomplete="name">
        </td>
        <td class="ofi-approval-action-cell">
            <button type="button" class="ofi-approval-remove" data-approval-remove title="Remove approval">
                <i class="fa-solid fa-xmark"></i> Remove
            </button>
        </td>
    </tr>
</template>
