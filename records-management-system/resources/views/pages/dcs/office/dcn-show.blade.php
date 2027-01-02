{{--
  DCS PAGE: Office view DCN
  FILE: resources/views/pages/dcs/office/dcn-show.blade.php
  DEBUG: OfficeIntakeHelper::findOfficeDcn
--}}
<?php

/**
 * DCS file: One office DCN. Print unlocks on this page when RFIU sets rfio_print_notified_at.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Locked]
    public int $id;

    /**
     * Initializes component state, authorization gates, and default configurations.
     *
     * @param mixed $id
     *
     * @return void
     */
    public function mount($id): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $this->id = (int) $id;

        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            $this->redirect(route('dcs.requests.show', ['type' => 'dcn', 'id' => $this->id], absolute: false));

            return;
        }

        $dcn = OfficeIntakeHelper::findOfficeDcn($this->id);
        abort_unless($dcn, 404);
        OfficeIntakeHelper::assertOwnsDcn($dcn);
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $dcn = OfficeIntakeHelper::findOfficeDcn($this->id);
        abort_unless($dcn, 404);
        if (! RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            OfficeIntakeHelper::assertOwnsDcn($dcn);
        }

        $revisions = OfficeIntakeHelper::dcnRevisions($this->id);
        $firstRev = $revisions->first();
        $departmentParts = OfficeIntakeHelper::parseDepartmentDate($dcn);
        $resolvedDocNo = trim((string) ($dcn->document_no ?? '')) ?: trim((string) ($firstRev->document_no ?? ''));
        $resolvedDocTitle = trim((string) ($dcn->document_title ?? '')) ?: trim((string) ($firstRev->title ?? ''));
        $prevDocNo = trim((string) ($dcn->previous_document_no ?? '')) ?: $resolvedDocNo;

        $selectedDoc = null;
        if ($prevDocNo !== '') {
            $selectedDoc = [
                'document_no' => $prevDocNo,
                'new_document_no' => ($resolvedDocNo !== '' && strcasecmp($resolvedDocNo, $prevDocNo) !== 0) ? $resolvedDocNo : '',
                'title' => $resolvedDocTitle ?: '—',
                'originator' => trim((string) ($dcn->originator_name ?? '')) ?: '—',
                'doc_type' => '—',
                'revise_no' => null,
                'file_url' => null,
            ];
            if (\Illuminate\Support\Facades\Schema::hasTable('dcs_masterlist_registration')) {
                $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');
                $mlQuery = \Illuminate\Support\Facades\DB::table('dcs_masterlist_registration as ml')
                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                    ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
                    ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                    ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($prevDocNo)]);
                RegisterQueryHelper::applyNotDeleted($mlQuery, 'dr');
                RegisterQueryHelper::applyExcludeDrafts($mlQuery, 'dr');
                RegisterQueryHelper::applyExcludeOfficeIntakeRequests($mlQuery, 'dr');
                $ml = $mlQuery
                    ->orderByDesc('ml.revise_no')
                    ->orderByDesc('ml.id')
                    ->first([
                        'ml.doc_no',
                        'ml.doc_title',
                        'ml.revise_no',
                        'ml.scanned_masterlist',
                        \Illuminate\Support\Facades\DB::raw($originDisplay.' as originator_label'),
                        'dt.doc_type_name as doc_type_name',
                        'st.doc_type_name as sub_type_name',
                    ]);
                if ($ml) {
                    if (trim((string) ($ml->doc_title ?? '')) !== '') {
                        $selectedDoc['title'] = trim((string) $ml->doc_title);
                    }
                    if (trim((string) ($ml->originator_label ?? '')) !== '') {
                        $selectedDoc['originator'] = trim((string) $ml->originator_label);
                    }
                    $typeParts = array_values(array_filter([
                        trim((string) ($ml->doc_type_name ?? '')),
                        trim((string) ($ml->sub_type_name ?? '')),
                    ]));
                    if ($typeParts !== []) {
                        $selectedDoc['doc_type'] = implode(' · ', $typeParts);
                    }
                    if ($ml->revise_no !== null && $ml->revise_no !== '') {
                        $selectedDoc['revise_no'] = (int) $ml->revise_no;
                    }
                    $scanPath = trim((string) ($ml->scanned_masterlist ?? ''));
                    if ($scanPath !== '') {
                        $scanUrl = RegisterQueryHelper::scanUrl($scanPath);
                        if ($scanUrl) {
                            $selectedDoc['file_url'] = $scanUrl;
                        }
                    }
                }
            }
        }

        return [
            'dcn' => $dcn,
            'docNo' => $resolvedDocNo,
            'docTitle' => $resolvedDocTitle,
            'selectedDoc' => $selectedDoc,
            'departmentLabel' => $departmentParts['department_label'],
            'departmentDateLabel' => $departmentParts['date_label'],
            'immutableMessage' => OfficeIntakeHelper::IMMUTABLE_MESSAGE,
            'isIntakeReviewer' => RegisterQueryHelper::canBrowseAllOfficeIntake(),
            'canEdit' => OfficeIntakeHelper::canOfficeEditIntake('dcn', $this->id),
            'editReason' => trim((string) ($dcn->edit_unlock_reason ?? '')),
            'isRegistered' => OfficeIntakeHelper::isIntakeRegistered('dcn', $this->id),
            'linkedDrfId' => OfficeIntakeHelper::findLinkedDrfIdForOfficeDcn($this->id),
            'canCreateDrf' => OfficeIntakeHelper::officeDcnAllowsLaterDrf($this->id)
                && ! OfficeIntakeHelper::officeDcnHasLinkedDrf($this->id),
            'canPrint' => OfficeIntakeHelper::officeMayPrintIntake($dcn),
            'printHint' => 'Print stays locked until RFIU confirms this form and notifies you to print and sign.',
            'dateEditState' => OfficeIntakeHelper::dateEditState('dcn', $dcn),
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-show-toolbar">
            <a href="{{ ($isIntakeReviewer ?? false) ? route('dcs', absolute: false) : route('dcs.office.dcn.index', absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> {{ ($isIntakeReviewer ?? false) ? 'Back to DCS' : 'Back to list' }}
            </a>
            <div id="ofiShowActions" style="display:flex;gap:8px;flex-wrap:wrap;"
                data-intake-id="{{ $dcn->id }}"
                data-status-url="{{ route('dcs.api.office-intake.print-ready', ['type' => 'dcn', 'ids' => $dcn->id], false) }}"
                data-edit-locked="{{ (! ($canEdit ?? false) && ! ($isRegistered ?? false) && ! ($isIntakeReviewer ?? false)) ? '1' : '0' }}"
                data-edit-url="{{ route('dcs.office.dcn.edit', $dcn->id, false) }}">
                @if($canEdit ?? false)
                    <a id="ofiEditControl" href="{{ route('dcs.office.dcn.edit', $dcn->id, absolute: false) }}" class="reg-btn reg-btn-save">
                        <i class="fa-solid fa-pen"></i> Edit form
                    </a>
                @endif
                @if(! empty($dateEditState['canRequest']))
                    <button type="button" class="ofi-btn-date-edit" onclick="const p=document.getElementById('ofiDateEditRequestPanel'); if(p){ p.hidden=!p.hidden; if(!p.hidden){ p.scrollIntoView({behavior:'smooth',block:'center'}); } }">
                        <i class="fa-solid fa-calendar-day"></i> Request Date Edit
                    </button>
                @endif
                @unless($isIntakeReviewer ?? false)
                    @if($canCreateDrf ?? true)
                        <a href="{{ route('dcs.office.drf.create', ['from_dcn' => $dcn->id], absolute: false) }}" class="reg-btn reg-btn-save">
                            <i class="fa-solid fa-file-circle-plus"></i> Create DRF
                        </a>
                    @elseif(! empty($linkedDrfId))
                        <a href="{{ route('dcs.office.drf.show', $linkedDrfId, absolute: false) }}" class="reg-btn reg-btn-save">
                            <i class="fa-solid fa-file-lines"></i> View linked DRF
                        </a>
                    @endif
                @endunless
                @if($canPrint ?? false)
                    <a id="ofiPrintControl" href="{{ route('dcs.office.dcn.print', $dcn->id, absolute: false) }}" target="_blank" class="reg-btn reg-btn-save"
                        data-locked="0"
                        data-intake-id="{{ $dcn->id }}"
                        data-status-url="{{ route('dcs.api.office-intake.print-ready', ['type' => 'dcn', 'ids' => $dcn->id], false) }}"
                        data-print-url="{{ route('dcs.office.dcn.print', $dcn->id, false) }}"
                        data-lock-title="{{ $printHint }}">
                        <i class="fa-solid fa-print"></i> Print form
                    </a>
                @else
                    <span id="ofiPrintControl" class="reg-btn reg-btn-save ofi-print-locked" title="{{ $printHint }}"
                        data-locked="1"
                        data-intake-id="{{ $dcn->id }}"
                        data-status-url="{{ route('dcs.api.office-intake.print-ready', ['type' => 'dcn', 'ids' => $dcn->id], false) }}"
                        data-print-url="{{ route('dcs.office.dcn.print', $dcn->id, false) }}"
                        data-lock-title="{{ $printHint }}">
                        <i class="fa-solid fa-print"></i> Print form
                    </span>
                @endif
            </div>
        </div>

        @include('pages.dcs.office.partials.date-edit-workflow', [
            'dateEditType' => 'dcn',
            'dateEditId' => $dcn->id,
            'dateEditState' => $dateEditState ?? [],
        ])

        @if(($canEdit ?? false) && ($editReason ?? '') !== '')
            <div class="ofi-alert err ofi-correction-alert" role="status">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <div class="ofi-alert-body">
                    <strong>RFIU asked for corrections</strong>
                    <span>{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($editReason) !!}</span>
                </div>
            </div>
        @endif

        @php
            $dcnPrintRemarks = trim((string) ($dcn->rfio_print_remarks ?? ''));
        @endphp
        @if(($canPrint ?? false) && ! ($isRegistered ?? false) && $dcnPrintRemarks !== '')
            <div class="ofi-alert ofi-print-remarks-alert" role="status" style="background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a;">
                <i class="fa-solid fa-note-sticky" aria-hidden="true" style="color:#1d4ed8;"></i>
                <div class="ofi-alert-body">
                    <strong>RFIU remarks (Ready to print &amp; sign)</strong>
                    <span>{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($dcnPrintRemarks) !!}</span>
                </div>
            </div>
        @endif

        @php
            $dcnNonOriginState = \App\Helpers\OfficeIntakeHelper::nonOriginApprovalState($dcn);
        @endphp
        @if(! empty($dcnNonOriginState['nonOriginRejected']))
            <div class="ofi-alert err" role="alert">
                <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                <div class="ofi-alert-body">
                    <strong>Non-originating revision request rejected</strong>
                    <span>
                        {{ $dcnNonOriginState['nonOriginRejectionReason'] ?? 'Admin declined this revision request for a document originated by another office.' }}
                    </span>
                </div>
            </div>
        @elseif(! empty($dcnNonOriginState['nonOriginApproved']))
            <div class="ofi-alert ok" role="status" style="background:#f0fdf4;border-color:#bbf7d0;color:#166534;">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <div class="ofi-alert-body">
                    <strong>Non-originating revision approved</strong>
                    <span>
                        Approved by Admin
                        @if(! empty($dcnNonOriginState['nonOriginApprovedBy'])) ({{ $dcnNonOriginState['nonOriginApprovedBy'] }}) @endif
                        @if(! empty($dcnNonOriginState['nonOriginApprovedAt'])) on {{ $dcnNonOriginState['nonOriginApprovedAt'] }} @endif.
                        {{ ($canPrint ?? false) ? 'You can now print and sign this form.' : 'Waiting for RFIU to confirm and unlock print & sign.' }}
                    </span>
                </div>
            </div>
        @elseif(! empty($dcnNonOriginState['nonOriginPending']))
            <div class="ofi-alert" role="status" style="background:#fffbeb;border-color:#fde68a;color:#92400e;">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <div class="ofi-alert-body">
                    <strong>Waiting for Admin approval</strong>
                    <span>
                        This document was originally created by {{ $dcnNonOriginState['nonOriginOriginalOffices'] !== '' ? $dcnNonOriginState['nonOriginOriginalOffices'] : 'another office' }}.
                        Admin must approve your revision request before print &amp; sign unlocks.
                    </span>
                </div>
            </div>
        @endif

        @php
            $queuedUntil = ! empty($dcn->visible_to_rfiu_at)
                ? \Carbon\Carbon::parse($dcn->visible_to_rfiu_at)->timezone('Asia/Manila')
                : null;
            $isQueuedForWorkingHours = \App\Services\DcsWorkingHoursService::isRestrictedNow()
                && $queuedUntil
                && $queuedUntil->isFuture()
                && ! ($isRegistered ?? false);
        @endphp
        @if($isQueuedForWorkingHours)
            <div class="ofi-alert" role="status" style="background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a;">
                <i class="fa-solid fa-clock" aria-hidden="true" style="color:#0d2a7a;"></i>
                <div class="ofi-alert-body">
                    <strong>Submitted outside DCS working hours</strong>
                    <span>Your DCN has been safely recorded. RFIU will be notified and begin processing on <strong>{{ $queuedUntil->format('l, M d, Y \a\t g:i A') }}</strong>.</span>
                </div>
            </div>
        @endif

        @unless($canPrint ?? false)
            <div class="ofi-alert ofi-print-hint-alert" id="ofiPrintHint" role="status">
                <i class="fa-solid fa-print" aria-hidden="true"></i>
                <div class="ofi-alert-body">
                    <strong>Print is locked</strong>
                    <span>{{ $printHint }}</span>
                </div>
            </div>
        @endunless

        <div id="ofiLockBanner" class="ofi-lock-banner {{ ($isRegistered ?? false) ? 'is-registered' : (($canEdit ?? false) ? 'is-edit' : '') }}" role="status">
            @if($isRegistered ?? false)
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>Registered by RFIU</strong>
                    <span>This document has been registered / controlled by RFIU.</span>
                </div>
            @elseif($canEdit ?? false)
                <i class="fa-solid fa-unlock" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>Editing enabled</strong>
                    <span>RFIU enabled editing so you can correct and resubmit this form.</span>
                </div>
            @else
                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>View only</strong>
                    <span>{{ $immutableMessage }}</span>
                </div>
            @endif
        </div>

        @if(! empty($selectedDoc))
            <section class="reg-card ofi-dcn-locked-doc-card">
                <div class="reg-card-header">
                    <span>Document being revised</span>
                </div>
                <div class="reg-card-body">
                    <div class="ofi-revised-doc-grid">
                        <div class="reg-field">
                            <label><i class="fa-solid fa-hashtag" aria-hidden="true"></i> Document No.</label>
                            <div class="ofi-show-value is-code">
                                {{ $selectedDoc['document_no'] }}
                                @if(($selectedDoc['new_document_no'] ?? '') !== '')
                                    <span class="ofi-locked-doc-arrow"><i class="fa-solid fa-arrow-right"></i> {{ $selectedDoc['new_document_no'] }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-file-lines" aria-hidden="true"></i> Document Title</label>
                            <div class="ofi-show-value">{{ $selectedDoc['title'] }}</div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-user" aria-hidden="true"></i> Originator</label>
                            <div class="ofi-show-value">{{ $selectedDoc['originator'] }}</div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-solid fa-code-branch" aria-hidden="true"></i> Revision</label>
                            <div class="ofi-show-value">
                                <span class="ofi-locked-doc-rev">{{ $selectedDoc['revise_no'] !== null ? 'Rev ' . $selectedDoc['revise_no'] : 'Latest' }}</span>
                            </div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-folder-open" aria-hidden="true"></i> Document Type</label>
                            <div class="ofi-show-value">{{ $selectedDoc['doc_type'] ?? '—' }}</div>
                        </div>
                        @if(! empty($selectedDoc['file_url']))
                            <div class="reg-field">
                                <label><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> Document</label>
                                <div class="ofi-show-value">
                                    <a href="{{ $selectedDoc['file_url'] }}" target="_blank" rel="noopener noreferrer" class="ofi-locked-doc-pdf-btn" style="padding:4px 10px;font-size:0.78rem;" title="Open registered document PDF">
                                        <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                        <span>View PDF</span>
                                    </a>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        <section class="reg-card ofi-show-card ofi-dcn-card">
            <div class="reg-card-header">
                <span>Document Change Notice</span>
                <span class="ofi-form-code-badge">{{ \App\Helpers\DcsPrintTemplateHelper::get('office_dcn')->form_code ?? 'CSPC-F-DCC-01' }}</span>
            </div>
            <div class="reg-card-body ofi-dcn-form ofi-show-form">
                <div class="ofi-dcn-box ofi-dcn-box-readonly">
                    <div class="ofi-dcn-box-section">
                        <div class="ofi-dcn-doc-fields">
                            <div class="reg-field">
                                <label>Document Title</label>
                                <div class="ofi-show-value">{{ $docTitle ?: '—' }}</div>
                            </div>
                            <div class="reg-field">
                                <label>Document No.</label>
                                <div class="ofi-show-value">{{ $docNo ?: '—' }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="ofi-dcn-box-section">
                        <label class="ofi-dcn-section-label">Detailed Description of Change:</label>
                        <div class="reg-field">
                            <label>From</label>
                            <div class="ofi-show-value is-multiline">{{ $dcn->change_from ?: '—' }}</div>
                        </div>
                        <div class="reg-field">
                            <label>To</label>
                            <div class="ofi-show-value is-multiline">{{ $dcn->change_to ?: '—' }}</div>
                        </div>
                    </div>

                    <div class="ofi-dcn-box-section">
                        <label class="ofi-dcn-section-label">Justification of Change:</label>
                        <div class="reg-field">
                            <div class="ofi-show-value is-multiline">{{ $dcn->brief_purpose ?: '—' }}</div>
                        </div>
                    </div>

                    @php $dcnReviewLink = \App\Helpers\OfficeIntakeHelper::intakeReviewLink('dcn', (int) $dcn->id); @endphp
                    @if($dcnReviewLink !== '')
                    <div class="ofi-dcn-box-section">
                        <div class="reg-field">
                            <label>Document link for review</label>
                            <div class="ofi-show-value">
                                <a href="{{ $dcnReviewLink }}" target="_blank" rel="noopener noreferrer" style="color:#0d2a7a;font-weight:600;text-decoration:underline;word-break:break-all;">
                                    <i class="fa-solid fa-arrow-up-right-from-square" style="margin-right:5px;font-size:0.8em;"></i>{{ $dcnReviewLink }}
                                </a>
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="ofi-dcn-box-section">
                        <div class="reg-field">
                            <label>Originator</label>
                            <div class="ofi-show-value"><x-dcs.originator-lines :name="$dcn->originator_name ?? ''" /></div>
                        </div>
                        <div class="reg-grid-2-1">
                            <div class="reg-field">
                                <label>Source unit</label>
                                <div class="ofi-show-value">{{ $departmentLabel ?: '—' }}</div>
                            </div>
                            <div class="reg-field">
                                <label>Date</label>
                                <div class="ofi-show-value">{{ $departmentDateLabel ?: '—' }}</div>
                            </div>
                        </div>
                        @php
                            $reviewerRows = \App\Helpers\OfficeIntakeHelper::loadDcnReviewers((int) $dcn->id, $dcn);
                        @endphp
                        @forelse($reviewerRows as $i => $rev)
                        <div class="reg-field">
                            <label>Reviewed by{{ count($reviewerRows) > 1 ? ' ('.($i + 1).')' : '' }}</label>
                            <div class="ofi-show-value ofi-show-reviewed">{{ $rev['label'] !== '' ? $rev['label'] : '—' }}</div>
                        </div>
                        @empty
                        <div class="reg-field">
                            <label>Reviewed by</label>
                            <div class="ofi-show-value ofi-show-reviewed">—</div>
                        </div>
                        @endforelse
                        @php
                            $approvalRows = \App\Helpers\OfficeIntakeHelper::loadDcnApprovals((int) $dcn->id);
                        @endphp
                        @if($approvalRows !== [])
                        <div class="ofi-approvals ofi-approvals-readonly">
                            <label class="ofi-dcn-section-label">Approvals</label>
                            <div class="ofi-approvals-table-wrap">
                                <table class="ofi-approvals-table">
                                    <thead>
                                        <tr>
                                            <th>Position</th>
                                            <th>Name</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($approvalRows as $appr)
                                            <tr>
                                                <td>{{ $appr['position'] !== '' ? $appr['position'] : '—' }}</td>
                                                <td>{{ $appr['name'] !== '' ? $appr['name'] : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
@include('pages.dcs.office.partials.print-unlock-watch')
