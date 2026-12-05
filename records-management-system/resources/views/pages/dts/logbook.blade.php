<?php
/**
 * DTS - Logbook (CSPC-LB-REC-02) Volt Component
 *
 * Interactive spreadsheet-style logbook combining live DTS transactions with
 * logbook-only hard-copy/office-release/filing fields, multi-tab Excel export,
 * and free native Google Sheet syncing in Google Drive.
 */

use App\Services\DocumentStorageService;
use App\Services\DtsLogbookService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dts')] #[Title('DTS - Logbook (CSPC-LB-REC-02)')] class extends Component {
    #[On('dts-transaction-updated')]
    #[On('refresh-transactions')]
    public function refreshLogbook(): void
    {
        // Triggers Livewire re-render when a transaction is received/forwarded via scanner modal
    }

    public string $category = 'internal';
    public string $categoryLabel = 'Internal Communication';
    public int $year = 2026;
    public string $monthFilter = '';
    public string $officeCode = 'ALL';
    public string $search = '';
    public bool $canSwitchOffices = false;
    public bool $canManualEntry = false;

    // Edit / Manual Entry Modal
    public bool $showEditModal = false;
    public bool $editingIsManual = false;
    public ?int $editEntryId = null;
    public ?string $editTransactionId = null;
    public string $editOfficeCode = '';
    public int $editLogYear = 2026;
    public int $editLogMonth = 1;
    public string $editControlNo = '';
    public string $editBarcode = '';
    public string $editSource = '';
    public string $editSubject = '';
    public string $editDocType = 'Hard Copy';

    // Logbook-only editable fields
    public string $editRowColor = '';
    public string $editFileCode = '';
    public string $editHardcopyReceivedAt = '';
    public string $editApprovalForwarded = '';
    public string $editApprovalReturned = '';
    public string $editApprovalReleasedOfficeAt = '';
    public string $editApprovalRemarks = '';
    public string $editActionHardcopyReceivedAt = '';
    public string $editActionDestination = '';
    public string $editActionReceivedBy = '';
    public string $editActionReleasedOfficeAt = '';
    public string $editActionRemarks = '';
    public string $editDateFiled = '';

    // Status banners
    public ?string $successMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        $routeName = (string) (request()->route()?->getName() ?? '');
        $this->category = match ($routeName) {
            'dts.logbook.external' => 'external',
            'dts.logbook.application-letters' => 'application-letters',
            'dts.logbook.issuances' => 'issuances',
            default => 'internal',
        };

        if (! DtsLogbookService::isLogbookEnabled()) {
            $fallback = match ($this->category) {
                'external' => 'dts.history.external',
                'application-letters' => 'dts.history.application-letters',
                'issuances' => 'dts.history.issuances',
                default => 'dts.history.internal',
            };
            $this->redirectRoute($fallback);
            return;
        }
        $catMeta = DtsLogbookService::resolveCategory($this->category);
        $this->categoryLabel = $catMeta['label'] ?? 'Internal Communication';

        $this->year = (int) now()->year;
        $this->monthFilter = (string) now()->month;
        $user = auth()->user();
        $perms = $user?->permissions;
        $userOfficeRaw = trim((string) (
            $user?->details?->office?->office_code
            ?? DocumentStorageService::resolveOfficeCode($user)
            ?? ''
        ));

        $this->canSwitchOffices = (bool) (($perms?->is_sadm ?? false) || ($perms?->can_dts_logbook_view_all_offices ?? false));
        $this->canManualEntry = (bool) (($perms?->is_sadm ?? false) || ($perms?->can_dts_logbook_manual_entry ?? false));

        if ($this->canSwitchOffices) {
            $this->officeCode = 'ALL';
        } else {
            $this->officeCode = $userOfficeRaw !== '' ? $userOfficeRaw : 'ALL';
        }
    }

    public function clearMessages(): void
    {
        $this->successMessage = null;
        $this->errorMessage = null;
    }

    public function openEditRow(array $row): void
    {
        $this->clearMessages();
        $this->editingIsManual = ! empty($row['is_manual']);
        $this->editEntryId = ! empty($row['entry_id']) ? (int) $row['entry_id'] : null;
        $this->editTransactionId = ! empty($row['transaction_id']) ? (string) $row['transaction_id'] : null;
        $this->editOfficeCode = (string) ($row['office_code'] ?? ($this->officeCode !== 'ALL' ? $this->officeCode : 'RFIU'));
        $this->editLogYear = (int) ($row['log_year'] ?? $this->year);
        $this->editLogMonth = (int) ($row['log_month'] ?? now()->month);

        $this->editControlNo = (string) ($row['control_no'] ?? '');
        $this->editBarcode = (string) ($row['barcode'] ?? '');
        $this->editSource = (string) ($row['source'] ?? '');
        $this->editSubject = (string) ($row['subject'] ?? '');
        $this->editDocType = (string) ($row['doc_type'] ?? 'Internal');

        $this->editRowColor = (string) ($row['row_color'] ?? '');
        $this->editFileCode = (string) ($row['file_code'] ?? '');
        $this->editHardcopyReceivedAt = (string) ($row['hardcopy_received_at'] ?? '');
        $this->editApprovalForwarded = (string) ($row['approval_forwarded'] ?? '');
        $this->editApprovalReturned = (string) ($row['approval_returned_to'] ?? '');
        $this->editApprovalReleasedOfficeAt = (string) ($row['approval_released_office_at'] ?? '');
        $this->editApprovalRemarks = (string) ($row['approval_remarks'] ?? '');
        $this->editActionHardcopyReceivedAt = (string) ($row['action_hardcopy_received_at'] ?? '');
        $this->editActionDestination = (string) ($row['action_destination'] ?? '');
        $this->editActionReceivedBy = (string) ($row['action_received_by'] ?? '');
        $this->editActionReleasedOfficeAt = (string) ($row['action_released_office_at'] ?? '');
        $this->editActionRemarks = (string) ($row['action_remarks'] ?? '');
        $this->editDateFiled = (string) ($row['date_filed'] ?? '');

        $this->showEditModal = true;
    }

    public function openNewManualModal(): void
    {
        if (! $this->canManualEntry) {
            $this->errorMessage = 'You do not have clearance to add manual logbook entries.';
            return;
        }
        $this->clearMessages();
        $this->editingIsManual = true;
        $this->editEntryId = null;
        $this->editTransactionId = null;
        $this->editOfficeCode = $this->officeCode !== 'ALL'
            ? $this->officeCode
            : strtoupper(trim((string) (auth()->user()?->details?->office?->office_code ?? 'RFIU')));
        $this->editLogYear = $this->year;
        $this->editLogMonth = $this->monthFilter !== '' ? (int) $this->monthFilter : (int) now()->month;

        $this->editControlNo = '';
        $this->editBarcode = '';
        $this->editSource = '';
        $this->editSubject = '';
        $catMeta = DtsLogbookService::resolveCategory($this->category);
        $this->editDocType = $catMeta['doc_type'] ?? 'Internal';

        $this->editRowColor = 'none';
        $this->editFileCode = '';
        $this->editHardcopyReceivedAt = now()->format('Y-m-d\TH:i');
        $this->editApprovalForwarded = '';
        $this->editApprovalReturned = '';
        $this->editApprovalReleasedOfficeAt = '';
        $this->editApprovalRemarks = '';
        $this->editActionHardcopyReceivedAt = '';
        $this->editActionDestination = '';
        $this->editActionReceivedBy = '';
        $this->editActionReleasedOfficeAt = '';
        $this->editActionRemarks = '';
        $this->editDateFiled = '';

        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
    }

    public function fillLastFridayDateFiled(): void
    {
        $this->editDateFiled = DtsLogbookService::lastFridayOfMonth($this->editLogYear, $this->editLogMonth);
    }

    public function saveLogbookEntry(): void
    {
        $this->clearMessages();

        if ($this->editingIsManual) {
            if (! $this->canManualEntry) {
                $this->errorMessage = 'You do not have clearance to create or modify manual logbook entries.';
                return;
            }
            $this->validate([
                'editControlNo' => 'required|string|max:120',
                'editSubject' => 'required|string|max:1000',
            ], [
                'editControlNo.required' => 'Control No. is required for manual entries.',
                'editSubject.required' => 'Subject Matter is required for manual entries.',
            ]);
        }

        try {
            DtsLogbookService::saveEntry([
                'entry_id' => $this->editEntryId,
                'transaction_id' => $this->editTransactionId,
                'office_code' => $this->editOfficeCode,
                'log_year' => $this->editLogYear,
                'log_month' => $this->editLogMonth,
                'row_color' => $this->editRowColor !== '' ? $this->editRowColor : null,
                'file_code' => $this->editFileCode,
                'hardcopy_received_at' => $this->editHardcopyReceivedAt,
                'approval_forwarded_to' => $this->editApprovalForwarded,
                'approval_returned_to' => $this->editApprovalReturned,
                'approval_released_office_at' => $this->editApprovalReleasedOfficeAt,
                'approval_remarks' => $this->editApprovalRemarks,
                'action_hardcopy_received_at' => $this->editActionHardcopyReceivedAt,
                'action_destination' => $this->editActionDestination,
                'action_received_by' => $this->editActionReceivedBy,
                'action_released_office_at' => $this->editActionReleasedOfficeAt,
                'action_remarks' => $this->editActionRemarks,
                'date_filed' => $this->editDateFiled,
                'manual_control_no' => $this->editControlNo,
                'manual_barcode' => $this->editBarcode,
                'manual_source' => $this->editSource,
                'manual_subject' => $this->editSubject,
                'manual_doc_type' => $this->editDocType,
            ], auth()->id());

            $this->showEditModal = false;
            $this->successMessage = "Logbook entry ({$this->editControlNo}) saved successfully.";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to save logbook entry: ' . $e->getMessage();
        }
    }

    public function deleteManualEntry(): void
    {
        if (! $this->canManualEntry || ! $this->editingIsManual || ! $this->editEntryId) {
            return;
        }
        $ok = DtsLogbookService::deleteManualEntry($this->editEntryId);
        $this->showEditModal = false;
        if ($ok) {
            $this->successMessage = 'Manual logbook entry deleted.';
        } else {
            $this->errorMessage = 'Could not delete manual entry.';
        }
    }

    public function syncToGoogleDrive(): void
    {
        $this->clearMessages();
        try {
            $res = DtsLogbookService::syncYearToGoogleDrive($this->year, $this->category);
            $this->successMessage = "Synced {$this->year} {$this->categoryLabel} Logbook ({$res['tabs']} office tab(s), {$res['rows']} row(s)) to Google Drive as a native Google Sheet!";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Google Drive sync failed: ' . $e->getMessage();
        }
    }

    public function with(): array
    {
        $monthInt = $this->monthFilter !== '' ? (int) $this->monthFilter : null;
        $data = DtsLogbookService::getEntriesForOffice($this->officeCode, $this->year, $monthInt, $this->search, $this->category);
        $driveInfo = DtsLogbookService::getDriveSyncInfo($this->year, $this->category);
        $offices = DtsLogbookService::getActiveOffices();

        $currentYear = (int) now()->year;
        $years = range($currentYear + 1, max(2024, $currentYear - 4));

        return [
            'groupedByMonth' => $data['grouped_by_month'],
            'totalRows' => $data['total'],
            'driveInfo' => $driveInfo,
            'offices' => $offices,
            'years' => $years,
        ];
    }
};
?>

@push('styles')
<style>
    .lb-page {
        padding: 18px 22px 28px;
        display: flex;
        flex-direction: column;
        gap: 14px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
    }

    .lb-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 12px;
    }

    .lb-title-wrap h1 {
        margin: 0;
        font-size: 1.35rem;
        font-weight: 800;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .lb-form-chip {
        font-size: 0.72rem;
        font-weight: 700;
        background: #dbeafe;
        color: #003699;
        padding: 2px 8px;
        border-radius: 6px;
        font-family: monospace;
        border: 1px solid #bfdbfe;
    }

    .lb-title-wrap p {
        margin: 3px 0 0;
        font-size: 0.83rem;
        color: #64748b;
    }

    .lb-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .lb-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 13px;
        border-radius: 8px;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #1e293b;
        text-decoration: none;
        transition: all 0.15s ease;
        white-space: nowrap;
    }
    .lb-btn:hover { background: #f1f5f9; border-color: #94a3b8; }
    .lb-btn.primary { background: #003699; color: #ffffff; border-color: #003699; }
    .lb-btn.primary:hover { background: #002975; }
    .lb-btn.excel { background: #ecfdf5; color: #15803d; border-color: #bbf7d0; }
    .lb-btn.excel:hover { background: #dcfce7; }
    .lb-btn.drive { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
    .lb-btn.drive:hover { background: #dbeafe; }
    .lb-btn.danger { background: #fef2f2; color: #dc2626; border-color: #fecaca; }

    .lb-filters {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 14px;
    }

    .lb-filter-left {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        flex: 1 1 auto;
        min-width: 0;
    }

    .lb-filter-right {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 6px;
        flex-shrink: 0;
    }

    .lb-select, .lb-search {
        padding: 7px 10px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.82rem;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .lb-select.lb-office-select { max-width: 340px; }
    .lb-search { width: 310px; max-width: 100%; }
    .lb-select:focus, .lb-search:focus { border-color: #003699; }

    .lb-drive-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding: 8px 14px;
        border-radius: 10px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        font-size: 0.8rem;
        color: #1e40af;
    }

    /* CSPC-LB-REC-02 Spreadsheet Container (RDP Generalized Records Matrix Style) */
    .lb-sheet-wrap {
        position: relative;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        overflow: auto;
        max-height: 70vh;
        min-height: 420px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    }

    .lb-table {
        width: max-content;
        min-width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 12px;
        color: #0f172a;
    }

    .lb-table thead th {
        position: sticky;
        z-index: 10;
        font-weight: 700;
        text-align: center;
        font-size: 10.5px;
        letter-spacing: 0.4px;
        line-height: 1.3;
        padding: 8px 12px;
        white-space: nowrap;
        text-transform: uppercase;
        box-sizing: border-box;
        border-right: 1px solid rgba(15, 23, 42, 0.18);
        border-bottom: 1px solid rgba(15, 23, 42, 0.22);
    }
    .lb-table thead tr.r1 th { top: 0; height: 32px; z-index: 14; padding: 6px 12px; }
    .lb-table thead tr.r2 th { top: 32px; height: 44px; z-index: 12; padding: 6px 10px; }
    .lb-table thead tr.r3 th { top: 76px; height: 30px; z-index: 12; padding: 6px 10px; border-bottom: 2px solid #cbd5e1 !important; }
    .lb-table thead tr.r2 th[rowspan="2"],
    .lb-table thead tr.r1 th[rowspan="3"] { border-bottom: 2px solid #cbd5e1 !important; vertical-align: middle; }
    .lb-table thead tr.r1 th[rowspan="2"] { vertical-align: middle; }

    /* Keep section band titles centered and visible while scrolling horizontally */
    .lb-r1-sticky {
        position: sticky;
        left: 244px;
        display: inline-block;
        padding: 0 4px;
    }

    /* Sticky Left Columns (NO. & CONTROL NO.) just like RDP Generalized Records */
    .lb-table th.col-sticky-1,
    .lb-table td.col-sticky-1 {
        position: sticky;
        left: 0;
        width: 60px;
        min-width: 60px;
        max-width: 60px;
        padding-left: 6px;
        padding-right: 6px;
        box-sizing: border-box;
    }
    .lb-table th.col-sticky-2,
    .lb-table td.col-sticky-2 {
        position: sticky;
        left: 60px;
        width: 170px;
        min-width: 170px;
        box-sizing: border-box;
        border-right: 2px solid #cbd5e1 !important;
    }
    .lb-table thead tr.r1 th.col-sticky-1,
    .lb-table thead tr.r1 th.col-sticky-2 {
        top: 0;
        z-index: 32 !important;
    }
    .lb-table tbody td.col-sticky-1,
    .lb-table tbody td.col-sticky-2 {
        z-index: 8 !important;
    }

    /* Exact PDF Header Band Colors Preserved */
    .th-blue { background: #003699; color: #ffffff; border-right-color: rgba(255, 255, 255, 0.25) !important; border-bottom-color: rgba(255, 255, 255, 0.25) !important; }
    .th-yellow { background: #facc15; color: #1e293b; border-right-color: rgba(120, 53, 15, 0.28) !important; border-bottom-color: rgba(120, 53, 15, 0.28) !important; }
    .th-green { background: #16a34a; color: #ffffff; border-right-color: rgba(255, 255, 255, 0.25) !important; border-bottom-color: rgba(255, 255, 255, 0.25) !important; }
    .th-red { background: #dc2626; color: #ffffff; border-right-color: rgba(255, 255, 255, 0.25) !important; border-bottom-color: rgba(255, 255, 255, 0.25) !important; }

    /* Monthly Yellow Divider Row (Collapsible like RDP Matrix) */
    .lb-month-row {
        cursor: pointer;
        user-select: none;
    }
    .lb-month-row td {
        background: #fef08a !important;
        color: #0f172a !important;
        font-weight: 800;
        font-size: 11.5px;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        padding: 9px 14px;
        border-top: 1px solid #cbd5e1;
        border-bottom: 1.5px solid #cbd5e1 !important;
        border-right: none !important;
    }
    .lb-month-pill {
        display: inline-flex;
        align-items: center;
        font-size: 10.5px;
        font-weight: 700;
        background: rgba(15, 23, 42, 0.1);
        color: #1e293b;
        padding: 2px 8px;
        border-radius: 12px;
        margin-left: 8px;
        text-transform: none;
        letter-spacing: 0;
    }

    /* Data Row Styling — RDP Matrix Full Grid Borders & Generous Spacing */
    .lb-table tbody td {
        padding: 9px 12px;
        border-bottom: 1px solid #e2e8f0;
        border-right: 1px solid #e2e8f0;
        vertical-align: middle;
        line-height: 1.4;
    }
    .lb-table tbody td:last-child {
        border-right: none;
    }

    .lb-data-row {
        cursor: pointer;
        transition: background-color 0.12s ease;
    }
    .lb-data-row:hover td {
        filter: brightness(0.965);
    }
    .td-blue { background-color: #ffffff; color: #0f172a; }
    .td-yellow { background-color: #fefce8; color: #1e293b; border-right-color: #e5dec0 !important; }
    .td-green { background-color: #f0fdf4; color: #1e293b; border-right-color: #cdebd7 !important; }
    .td-red { background-color: #fee2e2; color: #7f1d1d; text-align: center; font-weight: 600; }

    /* Subtle dash for empty cells (RDP style) */
    .lb-dash {
        color: #cbd5e1;
        font-weight: 400;
    }
    .td-yellow .lb-dash { color: #d6c88a; }
    .td-green .lb-dash { color: #a7d7b8; }
    .td-red .lb-dash { color: #e2a4a4; }

    /* Left NO. column PDF status colors */
    .td-no {
        text-align: center;
        font-weight: 800;
    }
    .td-no.c-green { background-color: #16a34a !important; color: #ffffff !important; }
    .td-no.c-yellow { background-color: #facc15 !important; color: #1e293b !important; }
    .td-no.c-red { background-color: #dc2626 !important; color: #ffffff !important; }
    .td-no.c-none { background-color: #ffffff !important; color: #0f172a !important; }

    .td-subject {
        min-width: 260px;
        max-width: 360px;
        white-space: normal;
        line-height: 1.4;
    }
    .td-remarks {
        min-width: 160px;
        max-width: 240px;
        white-space: normal;
        line-height: 1.4;
    }
    .td-nowrap { white-space: nowrap; }
    .td-center { text-align: center; }

    /* Modal */
    .lb-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.6);
        backdrop-filter: blur(3px);
        z-index: 999999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 18px;
    }
    .lb-modal-card {
        background: #ffffff;
        border-radius: 16px;
        width: 100%;
        max-width: 780px;
        max-height: 90vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
    }
    .lb-modal-hdr {
        background: #003699;
        color: #ffffff;
        padding: 14px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .lb-modal-body {
        padding: 18px 20px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    .lb-sec-box {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .lb-sec-box.s-blue { border-left: 4px solid #003699; }
    .lb-sec-box.s-yellow { border-left: 4px solid #eab308; background: #fefce8; }
    .lb-sec-box.s-green { border-left: 4px solid #16a34a; background: #f0fdf4; }
    .lb-sec-box.s-red { border-left: 4px solid #dc2626; background: #fef2f2; }

    .lb-sec-title {
        font-size: 0.76rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #334155;
    }
    .lb-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    .lb-field {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    .lb-field.full { grid-column: 1 / -1; }
    .lb-field label {
        font-size: 0.72rem;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
    }
    .lb-field input, .lb-field select, .lb-field textarea {
        padding: 7px 10px;
        border: 1.5px solid #cbd5e1;
        border-radius: 7px;
        font-size: 0.83rem;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        font-family: inherit;
    }
    .lb-field input:focus, .lb-field select:focus, .lb-field textarea:focus {
        border-color: #003699;
    }
    .lb-modal-ftr {
        padding: 12px 20px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    /* Dark Mode */
    [data-theme="dark"] .lb-title-wrap h1 { color: #f8fafc; }
    [data-theme="dark"] .lb-title-wrap p { color: #94a3b8; }
    [data-theme="dark"] .lb-filters,
    [data-theme="dark"] .lb-sheet-wrap,
    [data-theme="dark"] .lb-modal-card {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .lb-btn,
    [data-theme="dark"] .lb-select,
    [data-theme="dark"] .lb-search,
    [data-theme="dark"] .lb-field input,
    [data-theme="dark"] .lb-field select,
    [data-theme="dark"] .lb-field textarea {
        background: #0f172a;
        border-color: #334155;
        color: #f1f5f9;
    }
    [data-theme="dark"] .lb-btn.primary { background: #2563eb; border-color: #2563eb; color: #ffffff; }
    [data-theme="dark"] .lb-table tbody td { border-color: #1e293b !important; }
    [data-theme="dark"] .lb-table th.col-sticky-2,
    [data-theme="dark"] .lb-table td.col-sticky-2 { border-right-color: #334155 !important; }
    [data-theme="dark"] .td-blue { background-color: #0f172a; color: #e2e8f0; }
    [data-theme="dark"] .td-yellow { background-color: #1e1b0d; color: #fef08a; }
    [data-theme="dark"] .td-green { background-color: #0d1f16; color: #bbf7d0; }
    [data-theme="dark"] .td-red { background-color: #261214; color: #fecaca; }
    [data-theme="dark"] .lb-dash { color: #475569; }
    [data-theme="dark"] .lb-sec-box { border-color: #334155; background: #162032; }
    [data-theme="dark"] .lb-sec-title,
    [data-theme="dark"] .lb-field label { color: #cbd5e1; }
    [data-theme="dark"] .lb-modal-ftr { background: #162032; border-top-color: #334155; }

    /* Print / PDF Layout matching CSPC-LB-REC-02 */
    .lb-print-hdr { display: none; }
    @media print {
        @page { size: legal landscape; margin: 8mm; }
        header, #navigation, .navigation, nav, .top-nav-tabs-wrapper, .lb-no-print,
        .messify-floating-widget, .rms-scanner-fab, .rms-patch-fab-wrap {
            display: none !important;
        }
        .lb-page { padding: 0 !important; }
        .lb-print-hdr {
            display: flex !important;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 6px;
            font-size: 10px;
            color: #000000;
        }
        .lb-sheet-wrap {
            max-height: none !important;
            overflow: visible !important;
            border: none !important;
            box-shadow: none !important;
        }
        .lb-table { width: 100% !important; font-size: 8px !important; }
        .lb-table thead th { position: static !important; font-size: 7.5px !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lb-table td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
@endpush

<div class="lb-page">
    <!-- Print-only Official Institutional Header -->
    <div class="lb-print-hdr">
        <div>
            <div>Republic of the Philippines</div>
            <strong>CAMARINES SUR POLYTECHNIC COLLEGES</strong>
            <div>Nabua, Camarines Sur &mdash; {{ $categoryLabel }} Logbook &bull; Office: {{ $officeCode }} ({{ $year }})</div>
        </div>
        <strong style="font-family: monospace;">CSPC-LB-REC-02</strong>
    </div>

    <!-- Top Header & Actions -->
    <div class="lb-header lb-no-print">
        <div class="lb-title-wrap">
            <h1>
                <i class="fa-solid fa-book-open" style="color: #003699;"></i>
                {{ $categoryLabel }} Logbook
                <span class="lb-form-chip">CSPC-LB-REC-02</span>
            </h1>
            <p>Auto-populated from DTS {{ strtolower($categoryLabel) }} transactions with editable hard-copy receipt, office release, and filing columns &bull; {{ $totalRows }} {{ \Illuminate\Support\Str::plural('entry', $totalRows) }} in {{ $year }}.</p>
        </div>

        <div class="lb-actions">
            @if($canManualEntry)
                <button type="button" class="lb-btn primary" wire:click="openNewManualModal">
                    <i class="fa-solid fa-plus"></i> Manual Entry
                </button>
            @endif

            <a href="{{ route('dts.logbook.export', ['year' => $year, 'office' => $officeCode, 'category' => $category]) }}" class="lb-btn excel" title="Download multi-tab CSPC-LB-REC-02 Excel workbook">
                <i class="fa-solid fa-file-excel"></i> Export Excel
            </a>

            <button type="button" class="lb-btn" onclick="window.print()" title="Print or Save as PDF">
                <i class="fa-solid fa-print"></i> Print / PDF
            </button>

            <button type="button" class="lb-btn drive" wire:click="syncToGoogleDrive" wire:loading.attr="disabled" wire:target="syncToGoogleDrive" title="Create or update the yearly multi-office native Google Sheet in Google Drive">
                <i class="fa-brands fa-google-drive" wire:loading.remove wire:target="syncToGoogleDrive"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="syncToGoogleDrive"></i>
                <span wire:loading.remove wire:target="syncToGoogleDrive">Sync to Google Drive</span>
                <span wire:loading wire:target="syncToGoogleDrive">Syncing...</span>
            </button>
        </div>
    </div>

    <!-- Alerts -->
    @if($successMessage)
        <div class="lb-no-print" style="background: #ecfdf5; border: 1px solid #10b981; color: #065f46; padding: 10px 14px; border-radius: 8px; font-size: 0.82rem; display: flex; justify-content: space-between; align-items: center;">
            <span><i class="fa-solid fa-circle-check" style="margin-right: 6px;"></i>{{ $successMessage }}</span>
            <button type="button" wire:click="clearMessages" style="background: none; border: none; color: #065f46; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    @endif

    @if($errorMessage)
        <div class="lb-no-print" style="background: #fef2f2; border: 1px solid #ef4444; color: #991b1b; padding: 10px 14px; border-radius: 8px; font-size: 0.82rem; display: flex; justify-content: space-between; align-items: center;">
            <span><i class="fa-solid fa-triangle-exclamation" style="margin-right: 6px;"></i>{{ $errorMessage }}</span>
            <button type="button" wire:click="clearMessages" style="background: none; border: none; color: #991b1b; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    @endif

    <!-- Google Sheet Link Banner (when synced for this year) -->
    @if(!empty($driveInfo['url']))
        <div class="lb-drive-banner lb-no-print" x-data="{ copied: false }">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <i class="fa-solid fa-table" style="color: #16a34a;"></i>
                <strong>Google Sheet ({{ $year }} &mdash; {{ $categoryLabel }}):</strong>
                <span>1 workbook with per-office tabs &bull; Last synced: {{ $driveInfo['synced_at'] ?? 'Just now' }}</span>
            </div>
            <div style="display: flex; align-items: center; gap: 6px;">
                <a href="{{ $driveInfo['url'] }}" target="_blank" rel="noopener" class="lb-btn drive" style="padding: 5px 10px; font-size: 0.76rem;">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Open Google Sheet
                </a>
                <button
                    type="button"
                    class="lb-btn"
                    style="padding: 5px 10px; font-size: 0.76rem;"
                    @click="navigator.clipboard?.writeText(@js($driveInfo['url'])); copied = true; setTimeout(() => copied = false, 2000);"
                >
                    <i class="fa-regular fa-copy"></i>
                    <span x-text="copied ? 'Copied!' : 'Copy Share Link'">Copy Share Link</span>
                </button>
            </div>
        </div>
    @endif

    <!-- Filters Bar -->
    <div class="lb-filters lb-no-print">
        <div class="lb-filter-left">
            <select class="lb-select" wire:model.live="year" title="Logbook Year">
                @foreach($years as $y)
                    <option value="{{ $y }}">{{ $y }}</option>
                @endforeach
            </select>

            <select class="lb-select" wire:model.live="monthFilter" title="Filter by Month">
                <option value="">All Months</option>
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">{{ \Carbon\Carbon::create($year, $m, 1)->format('F') }}</option>
                @endfor
            </select>

            @if($canSwitchOffices)
                <select class="lb-select lb-office-select" wire:model.live="officeCode" title="Office Worksheet">
                    <option value="ALL">All Offices (Master View)</option>
                    @foreach($offices as $off)
                        <option value="{{ $off['office_code'] }}">{{ $off['office_code'] }} &mdash; {{ $off['office_name'] }}</option>
                    @endforeach
                </select>
            @else
                <span style="font-size: 0.8rem; font-weight: 700; color: #003699; background: #eff6ff; padding: 6px 10px; border-radius: 8px; border: 1px solid #bfdbfe;">
                    Office: {{ $officeCode }}
                </span>
            @endif
        </div>

        <div class="lb-filter-right">
            <input
                type="text"
                class="lb-search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search control no., barcode, file code, subject, source..."
            >
            <div style="font-size: 0.76rem; color: #64748b; display: flex; align-items: center; gap: 10px;">
                <span title="Completed / Filed"><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#16a34a;margin-right:3px;"></span>Filed/Done</span>
                <span title="In Progress / Pending"><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#facc15;margin-right:3px;"></span>In Transit</span>
                <span title="Returned / Flagged"><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#dc2626;margin-right:3px;"></span>Returned</span>
                <span style="opacity: 0.8;">&bull; Click any row to edit</span>
            </div>
        </div>
    </div>

    <!-- CSPC-LB-REC-02 Spreadsheet Table -->
    <div class="lb-sheet-wrap" x-data="{ collapsedMonths: {} }">
        <table class="lb-table">
            <thead>
                <tr class="r1">
                    <th rowspan="3" class="th-blue col-sticky-1">NO.</th>
                    <th rowspan="3" class="th-blue col-sticky-2">CONTROL NO.</th>
                    <th colspan="9" class="th-blue"><span class="lb-r1-sticky">DOCUMENT REGISTRATION &amp; RECEIPT</span></th>
                    <th colspan="7" class="th-yellow"><span class="lb-r1-sticky">FOR APPROVAL</span></th>
                    <th colspan="11" class="th-green"><span class="lb-r1-sticky">WITH ACTION</span></th>
                    <th rowspan="2" class="th-red">DATE FILED</th>
                </tr>
                <tr class="r2">
                    <th rowspan="2" class="th-blue">BARCODE</th>
                    <th rowspan="2" class="th-blue">FILE CODE</th>
                    <th colspan="2" class="th-blue">RECEIVED<br>(HARD COPY)</th>
                    <th colspan="2" class="th-blue">REGISTERED<br>(BASED ON RMS)</th>
                    <th rowspan="2" class="th-blue">SOURCE</th>
                    <th rowspan="2" class="th-blue">SUBJECT MATTER</th>
                    <th rowspan="2" class="th-blue">TYPE OF<br>DOCUMENT</th>

                    <th colspan="2" class="th-yellow">DESTINATION</th>
                    <th colspan="2" class="th-yellow">RELEASED<br>(BASED ON RMS)</th>
                    <th colspan="2" class="th-yellow">RELEASED<br>(RECEIVING OFFICE)</th>
                    <th rowspan="2" class="th-yellow">REMARKS/NOTES</th>

                    <th colspan="2" class="th-green">RECEIVED<br>(HARD COPY)</th>
                    <th colspan="2" class="th-green">REGISTERED<br>(BASED ON RMS)</th>
                    <th rowspan="2" class="th-green">DESTINATION</th>
                    <th rowspan="2" class="th-green">RECEIVED BY</th>
                    <th colspan="2" class="th-green">RELEASED<br>(BASED ON RMS)</th>
                    <th colspan="2" class="th-green">RELEASED<br>(RECEIVING OFFICE)</th>
                    <th rowspan="2" class="th-green">REMARKS/NOTES</th>
                </tr>
                <tr class="r3">
                    <th class="th-blue">DATE</th>
                    <th class="th-blue">TIME</th>
                    <th class="th-blue">DATE</th>
                    <th class="th-blue">TIME</th>

                    <th class="th-yellow">FORWARDED</th>
                    <th class="th-yellow">RETURNED TO</th>
                    <th class="th-yellow">DATE</th>
                    <th class="th-yellow">TIME</th>
                    <th class="th-yellow">DATE</th>
                    <th class="th-yellow">TIME</th>

                    <th class="th-green">DATE</th>
                    <th class="th-green">TIME</th>
                    <th class="th-green">DATE</th>
                    <th class="th-green">TIME</th>
                    <th class="th-green">DATE</th>
                    <th class="th-green">TIME</th>
                    <th class="th-green">DATE</th>
                    <th class="th-green">TIME</th>

                    <th class="th-red">(last Friday)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groupedByMonth as $monthKey => $group)
                    @php $mKey = (string) ($group['month'] ?? $monthKey); $rowCount = count($group['rows']); @endphp
                    <tr class="lb-month-row" @click="collapsedMonths['{{ $mKey }}'] = !collapsedMonths['{{ $mKey }}']">
                        <td colspan="30">
                            <span style="display: inline-flex; align-items: center; gap: 6px; position: sticky; left: 14px;">
                                <i class="fa-solid" :class="collapsedMonths['{{ $mKey }}'] ? 'fa-chevron-right' : 'fa-chevron-down'" style="font-size: 10px; width: 12px;"></i>
                                <span>{{ $group['label'] }}</span>
                                <span class="lb-month-pill">{{ $rowCount }} {{ \Illuminate\Support\Str::plural('entry', $rowCount) }}</span>
                            </span>
                        </td>
                    </tr>
                    @foreach($group['rows'] as $row)
                        <tr class="lb-data-row" x-show="!collapsedMonths['{{ $mKey }}']" wire:click="openEditRow({{ \Illuminate\Support\Js::from($row) }})" title="Click to edit logbook details">
                            <td class="td-no col-sticky-1 c-{{ $row['row_color'] ?: 'none' }}">{{ $row['no'] }}</td>
                            <td class="td-blue col-sticky-2 td-nowrap" style="font-family: monospace; font-weight: 700;">{!! $row['control_no'] !== '' ? e($row['control_no']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap" style="font-family: monospace;">{!! $row['barcode'] !== '' ? e($row['barcode']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap">{!! $row['file_code'] !== '' ? e($row['file_code']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap td-center">{!! $row['hardcopy_received_date'] !== '' ? e($row['hardcopy_received_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap td-center">{!! $row['hardcopy_received_time'] !== '' ? e($row['hardcopy_received_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap td-center">{!! $row['registered_rms_date'] !== '' ? e($row['registered_rms_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap td-center">{!! $row['registered_rms_time'] !== '' ? e($row['registered_rms_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap">{!! $row['source'] !== '' ? e($row['source']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-subject">{!! $row['subject'] !== '' ? e($row['subject']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-blue td-nowrap td-center">{!! $row['doc_type'] !== '' ? e($row['doc_type']) : '<span class="lb-dash">&mdash;</span>' !!}</td>

                            <td class="td-yellow td-nowrap">{!! $row['approval_forwarded'] !== '' ? e($row['approval_forwarded']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-nowrap">{!! $row['approval_returned_to'] !== '' ? e($row['approval_returned_to']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-nowrap td-center">{!! $row['approval_rel_rms_date'] !== '' ? e($row['approval_rel_rms_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-nowrap td-center">{!! $row['approval_rel_rms_time'] !== '' ? e($row['approval_rel_rms_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-nowrap td-center">{!! $row['approval_rel_office_date'] !== '' ? e($row['approval_rel_office_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-nowrap td-center">{!! $row['approval_rel_office_time'] !== '' ? e($row['approval_rel_office_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-yellow td-remarks">{!! $row['approval_remarks'] !== '' ? e($row['approval_remarks']) : '<span class="lb-dash">&mdash;</span>' !!}</td>

                            <td class="td-green td-nowrap td-center">{!! $row['action_hc_rec_date'] !== '' ? e($row['action_hc_rec_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_hc_rec_time'] !== '' ? e($row['action_hc_rec_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_reg_rms_date'] !== '' ? e($row['action_reg_rms_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_reg_rms_time'] !== '' ? e($row['action_reg_rms_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap">{!! $row['action_destination'] !== '' ? e($row['action_destination']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap">{!! $row['action_received_by'] !== '' ? e($row['action_received_by']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_rel_rms_date'] !== '' ? e($row['action_rel_rms_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_rel_rms_time'] !== '' ? e($row['action_rel_rms_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_rel_office_date'] !== '' ? e($row['action_rel_office_date']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-nowrap td-center">{!! $row['action_rel_office_time'] !== '' ? e($row['action_rel_office_time']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                            <td class="td-green td-remarks">{!! $row['action_remarks'] !== '' ? e($row['action_remarks']) : '<span class="lb-dash">&mdash;</span>' !!}</td>

                            <td class="td-red td-nowrap td-center">{!! $row['date_filed_display'] !== '' ? e($row['date_filed_display']) : '<span class="lb-dash">&mdash;</span>' !!}</td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="30" style="padding: 48px 16px; text-align: center; color: #64748b;">
                            <i class="fa-solid fa-book-open" style="font-size: 2rem; opacity: 0.4; display: block; margin-bottom: 10px;"></i>
                            No logbook entries found for <strong>{{ $officeCode }}</strong> in <strong>{{ $year }}</strong>.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Edit / Manual Logbook Entry Modal -->
    @if($showEditModal)
        <div class="lb-modal-overlay lb-no-print" wire:click.self="closeEditModal">
            <div class="lb-modal-card">
                <div class="lb-modal-hdr">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-pen-to-square"></i>
                        <strong>{{ $editingIsManual ? ($editEntryId ? 'Edit Manual Logbook Entry' : 'New Manual Logbook Entry') : "Edit Logbook Entry: {$editControlNo}" }}</strong>
                    </div>
                    <button type="button" wire:click="closeEditModal" style="background: none; border: none; color: #cbd5e1; font-size: 1.3rem; cursor: pointer;">&times;</button>
                </div>

                <div class="lb-modal-body">
                    <!-- Blue Section: Registration -->
                    <div class="lb-sec-box s-blue">
                        <div class="lb-sec-title">Document Registration &amp; Hard Copy Receipt</div>
                        <div class="lb-grid">
                            @if($editingIsManual)
                                <div class="lb-field">
                                    <label>Control No. *</label>
                                    <input type="text" wire:model="editControlNo" placeholder="e.g. CTRL-2026-001">
                                    @error('editControlNo') <span style="color:#dc2626;font-size:11px;">{{ $message }}</span> @enderror
                                </div>
                                <div class="lb-field">
                                    <label>Barcode</label>
                                    <input type="text" wire:model="editBarcode" placeholder="Optional barcode">
                                </div>
                                <div class="lb-field">
                                    <label>Source Office / Entity</label>
                                    <input type="text" wire:model="editSource" placeholder="Originating office or sender">
                                </div>
                                <div class="lb-field">
                                    <label>Type of Document</label>
                                    <input type="text" wire:model="editDocType" placeholder="Internal / External / Memo">
                                </div>
                                <div class="lb-field full">
                                    <label>Subject Matter *</label>
                                    <input type="text" wire:model="editSubject" placeholder="Document subject...">
                                    @error('editSubject') <span style="color:#dc2626;font-size:11px;">{{ $message }}</span> @enderror
                                </div>
                            @else
                                <div class="lb-field full" style="font-size: 0.82rem; color: #334155;">
                                    <strong>{{ $editControlNo }}</strong> &mdash; {{ $editSubject }}
                                    <span style="color: #64748b;">({{ $editDocType }} &bull; Source: {{ $editSource ?: 'N/A' }})</span>
                                </div>
                            @endif

                            <div class="lb-field">
                                <label>File Code</label>
                                <input type="text" wire:model="editFileCode" placeholder="e.g. REC-2026-01">
                            </div>
                            <div class="lb-field">
                                <label>Received (Hard Copy) Date &amp; Time</label>
                                <input type="datetime-local" wire:model="editHardcopyReceivedAt">
                            </div>
                            <div class="lb-field">
                                <label>Left NO. Row Color Tag</label>
                                <select wire:model="editRowColor">
                                    <option value="">Auto (Based on Status)</option>
                                    <option value="green">Green (Completed / Filed)</option>
                                    <option value="yellow">Yellow (In Transit / Pending)</option>
                                    <option value="red">Red (Returned / Flagged)</option>
                                    <option value="none">White (None)</option>
                                </select>
                            </div>
                            @if($editingIsManual)
                                <div class="lb-field">
                                    <label>Log Month</label>
                                    <select wire:model="editLogMonth">
                                        @for($m = 1; $m <= 12; $m++)
                                            <option value="{{ $m }}">{{ \Carbon\Carbon::create($editLogYear, $m, 1)->format('F') }} {{ $editLogYear }}</option>
                                        @endfor
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Yellow Section: For Approval -->
                    <div class="lb-sec-box s-yellow">
                        <div class="lb-sec-title">For Approval</div>
                        <div class="lb-grid">
                            <div class="lb-field">
                                <label>Destination &mdash; Forwarded</label>
                                <input type="text" wire:model="editApprovalForwarded" placeholder="Office forwarded to">
                            </div>
                            <div class="lb-field">
                                <label>Destination &mdash; Returned To</label>
                                <input type="text" wire:model="editApprovalReturned" placeholder="Office returned to (if any)">
                            </div>
                            <div class="lb-field">
                                <label>Released (Receiving Office) Date &amp; Time</label>
                                <input type="datetime-local" wire:model="editApprovalReleasedOfficeAt">
                            </div>
                            <div class="lb-field">
                                <label>Remarks / Notes</label>
                                <input type="text" wire:model="editApprovalRemarks" placeholder="Approval remarks...">
                            </div>
                        </div>
                    </div>

                    <!-- Green Section: With Action -->
                    <div class="lb-sec-box s-green">
                        <div class="lb-sec-title">With Action</div>
                        <div class="lb-grid">
                            <div class="lb-field">
                                <label>Received (Hard Copy) Date &amp; Time</label>
                                <input type="datetime-local" wire:model="editActionHardcopyReceivedAt">
                            </div>
                            <div class="lb-field">
                                <label>Destination</label>
                                <input type="text" wire:model="editActionDestination" placeholder="Destination office">
                            </div>
                            <div class="lb-field">
                                <label>Received By</label>
                                <input type="text" wire:model="editActionReceivedBy" placeholder="Name / username">
                            </div>
                            <div class="lb-field">
                                <label>Released (Receiving Office) Date &amp; Time</label>
                                <input type="datetime-local" wire:model="editActionReleasedOfficeAt">
                            </div>
                            <div class="lb-field full">
                                <label>Remarks / Notes</label>
                                <input type="text" wire:model="editActionRemarks" placeholder="Action remarks...">
                            </div>
                        </div>
                    </div>

                    <!-- Red Section: Date Filed -->
                    <div class="lb-sec-box s-red">
                        <div class="lb-sec-title">Filing</div>
                        <div style="display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap;">
                            <div class="lb-field" style="flex: 1; min-width: 200px;">
                                <label>Date Filed (Last Friday of the Month)</label>
                                <input type="date" wire:model="editDateFiled">
                            </div>
                            <button type="button" class="lb-btn" wire:click="fillLastFridayDateFiled" title="Auto-fill the last Friday of this entry's month">
                                <i class="fa-regular fa-calendar-check"></i> Set Last Friday
                            </button>
                        </div>
                    </div>
                </div>

                <div class="lb-modal-ftr">
                    <div>
                        @if($editingIsManual && $editEntryId)
                            <button type="button" class="lb-btn danger" onclick="confirm('Delete this manual logbook entry?') || event.stopImmediatePropagation()" wire:click="deleteManualEntry">
                                <i class="fa-solid fa-trash"></i> Delete Manual Entry
                            </button>
                        @endif
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="lb-btn" wire:click="closeEditModal">Cancel</button>
                        <button type="button" class="lb-btn primary" wire:click="saveLogbookEntry" wire:loading.attr="disabled">
                            <i class="fa-solid fa-floppy-disk"></i> Save Logbook Entry
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
