{{--
  DCS PARTIAL: Office Intake partial (dcn-department-field.blade.php)
  FILE: resources/views/pages/dcs/office/partials/dcn-department-field.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Locked Department / source unit on office DCN and DRF. Always the signed-in office.
--}}
@php
    $officeName = trim((string) ($userOfficeName ?? ''));
    $officeLabel = trim((string) ($userOfficeLabel ?? ''));
    $officeCode = trim((string) ($userOfficeCode ?? ''));
    if ($officeName === '') {
        $officeName = $officeLabel !== '' ? $officeLabel : $officeCode;
    }
    $departmentFieldLabel = trim((string) ($departmentFieldLabel ?? 'Source unit'));
    if ($departmentFieldLabel === '') {
        $departmentFieldLabel = 'Source unit';
    }
@endphp
<div class="reg-field">
    <label for="ofiDepartmentDisplay">{{ $departmentFieldLabel }}</label>
    <input
        type="text"
        id="ofiDepartmentDisplay"
        class="ofi-input-locked"
        value="{{ $officeName !== '' ? $officeName : 'Your office' }}"
        readonly
        disabled
        tabindex="-1"
    >
    <input type="hidden" name="departmentOfficeId" value="{{ (int) ($userOfficeId ?? 0) }}">
</div>
<style>
[data-theme="dark"] #ofiDepartmentDisplay.ofi-input-locked,
[data-theme="dark"] .reg-field input#ofiDepartmentDisplay.ofi-input-locked:disabled,
[data-theme="dark"] .reg-field input#ofiDepartmentDisplay.ofi-input-locked[readonly] {
    background: #111827 !important;
    background-color: #111827 !important;
    border-color: #334155 !important;
    color: #cbd5e1 !important;
    -webkit-text-fill-color: #cbd5e1 !important;
    opacity: 1 !important;
}
</style>
