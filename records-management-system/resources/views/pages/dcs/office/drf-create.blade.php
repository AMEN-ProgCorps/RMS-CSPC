{{--
  DCS PAGE: Office create DRF
  FILE: resources/views/pages/dcs/office/drf-create.blade.php
  DEBUG: OfficeIntakeHelper::storeDrf
--}}
<?php

/**
 * DCS file: Create an office DRF. Title and originator have no maxlength. Several originators go in one field, separated by commas.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    /** One idempotency token per page load (stable across Livewire re-renders). */
    public string $submissionToken = '';

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $this->submissionToken = (string) (old('submissionToken') ?: \Illuminate\Support\Str::uuid()->toString());

        $fromDcn = (int) request()->query('from_dcn', 0);
        if ($fromDcn > 0) {
            $existingDrfId = OfficeIntakeHelper::findLinkedDrfIdForOfficeDcn($fromDcn);
            if ($existingDrfId !== null) {
                session()->flash(
                    'error',
                    'This Document Change Notice already has a Document Request Form. Opening the existing DRF.'
                );
                $this->redirect(route('dcs.office.drf.show', $existingDrfId, absolute: false));

                return;
            }
        }
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $prefill = [
            'drfTitle' => '',
            'originatorName' => '',
            'descriptionReason' => '',
            'from_dcn' => 0,
        ];
        $fromDcn = (int) request()->query('from_dcn', 0);
        $duplicateFrom = (int) request()->query('duplicate_from', 0);
        if ($fromDcn > 0) {
            $prefill = OfficeIntakeHelper::drfPrefillFromDcn($fromDcn);
        } elseif ($duplicateFrom > 0) {
            $dupPrefill = OfficeIntakeHelper::drfPrefillFromDuplicate($duplicateFrom);
            if ($dupPrefill !== []) {
                $prefill = array_merge($prefill, $dupPrefill);
            }
        }

        $postedOffices = array_values(array_filter(array_map(
            'intval',
            (array) old('distributeToOffice', [])
        )));
        $seedOffices = $postedOffices !== []
            ? $postedOffices
            : array_values(array_filter(array_map('intval', (array) ($prefill['distributeOfficeIds'] ?? []))));

        $office = OfficeIntakeHelper::currentUserOfficeForDcn();
        $fromDcnId = (int) ($prefill['from_dcn'] ?? 0);
        $isRecurring = $fromDcnId < 1 && (
            strtolower((string) request()->query('mode', '')) === 'recurring'
            || old('drfMode') === 'recurring'
            || ! empty($prefill['from_duplicate_id'])
        );
        $docCatalog = OfficeIntakeHelper::intakeDocTypeCatalog();
        $optInRadios = OfficeIntakeHelper::enabledOfficeDrfTypeRadios();
        $optInIds = collect($optInRadios)->pluck('id')->map(fn ($id) => (int) $id)->all();
        // Internal catalog dropdown never lists Forms/Logbooks — those are Type of document radios.
        $catalogParents = collect($docCatalog['parents'] ?? [])
            ->filter(fn ($type) => ! OfficeIntakeHelper::isDefaultExcludedDrfParent((string) ($type->doc_type_name ?? '')))
            ->values()
            ->all();
        $sigTemplateMap = OfficeIntakeHelper::drfSignatoryTemplateMap();
        $userCollege = \App\Helpers\RegisterQueryHelper::currentCollege();
        $canRequestSyllabi = \App\Helpers\RegisterQueryHelper::canRequestSyllabiTos();
        $childrenByParent = $docCatalog['childrenByParent'] ?? [];
        $lockDocType = (bool) ($prefill['lockDocType'] ?? false);
        $oldDocTypeKind = (string) old('docTypeKind', (string) ($prefill['docTypeKind'] ?? ''));
        if (! in_array($oldDocTypeKind, ['internal', 'external', 'forms', 'logbooks'], true)) {
            // Prefill may store kind=internal with Forms parent id — promote to forms/logbooks radio.
            $prefillTypeId = (int) ($prefill['docTypeId'] ?? 0);
            if ($prefillTypeId > 0 && in_array($prefillTypeId, $optInIds, true)) {
                foreach ($optInRadios as $opt) {
                    if ((int) $opt['id'] === $prefillTypeId) {
                        $oldDocTypeKind = (string) $opt['slug'];
                        break;
                    }
                }
            } else {
                $oldDocTypeKind = '';
            }
        }
        $oldDocTypeId = (string) old('docTypeId', (string) ($prefill['docTypeId'] ?? ''));
        $oldSubTypeId = (string) old('subTypeId', (string) ($prefill['subTypeId'] ?? ''));
        if (in_array($oldDocTypeKind, ['external', 'forms', 'logbooks'], true)) {
            if ($oldDocTypeKind === 'external') {
                $oldDocTypeId = '';
            } else {
                foreach ($optInRadios as $opt) {
                    if ($opt['slug'] === $oldDocTypeKind) {
                        $oldDocTypeId = (string) $opt['id'];
                        break;
                    }
                }
            }
            $oldSubTypeId = '';
        }
        $oldDrfDate = (string) old('drfDate', $prefill['drfDate'] ?? now()->toDateString());
        $sigPrefill = null;
        if ($oldDocTypeKind === 'external') {
            $sigPrefill = OfficeIntakeHelper::drfSignatoryPrefill('external', null, null, null, $oldDrfDate);
        } elseif (in_array($oldDocTypeKind, ['forms', 'logbooks'], true) && $oldDocTypeId !== '') {
            $sigPrefill = OfficeIntakeHelper::drfSignatoryPrefill('internal', (int) $oldDocTypeId, null, null, $oldDrfDate);
        } elseif (($oldDocTypeId !== '' || $lockDocType) && $oldSubTypeId !== '') {
            // Internal catalog: only prefill once a sub-type is chosen.
            // Syllabi / TOS also need a college before signatories are filled.
            $oldCollegeId = old('collegeId') !== null && old('collegeId') !== '' ? (int) old('collegeId') : null;
            $needsCollege = OfficeIntakeHelper::isOfficeDrfSyllabiLike((int) $oldSubTypeId);
            if (! $needsCollege || ($oldCollegeId !== null && $oldCollegeId > 0)) {
                $sigPrefill = OfficeIntakeHelper::drfSignatoryPrefill(
                    $oldDocTypeKind !== '' ? $oldDocTypeKind : 'internal',
                    $oldDocTypeId !== '' ? (int) $oldDocTypeId : null,
                    (int) $oldSubTypeId,
                    $oldCollegeId,
                    $oldDrfDate
                );
            }
        } elseif ($oldDocTypeId !== '' && empty($docCatalog['childrenByParent'][$oldDocTypeId])) {
            $sigPrefill = OfficeIntakeHelper::drfSignatoryPrefill(
                $oldDocTypeKind !== '' ? $oldDocTypeKind : 'internal',
                (int) $oldDocTypeId,
                null,
                null,
                $oldDrfDate
            );
        }
        if (! empty($prefill['from_duplicate_id']) && ! $sigPrefill) {
            $sigPrefill = [
                'prepared_by_name' => (string) ($prefill['preparedByName'] ?? ''),
                'prepared_by_designation' => (string) ($prefill['preparedByDesignation'] ?? ''),
                'reviewed_by_name' => (string) ($prefill['reviewedByName'] ?? ''),
                'reviewed_by_designation' => (string) ($prefill['reviewedByDesignation'] ?? ''),
                'approved_by_name' => (string) ($prefill['approvedByName'] ?? ''),
                'approved_by_designation' => (string) ($prefill['approvedByDesignation'] ?? ''),
            ];
        }
        $parentKindMap = $sigTemplateMap['parentKind'] ?? [];
        $docTypeParentsForJs = [];
        foreach ($catalogParents as $type) {
            $id = (int) ($type->id ?? 0);
            if ($id < 1) {
                continue;
            }
            $name = (string) ($type->doc_type_name ?? '');
            $kind = $parentKindMap[(string) $id]
                ?? (str_contains(mb_strtolower($name), 'external') ? 'external' : 'internal');
            $docTypeParentsForJs[] = [
                'id' => $id,
                'name' => $name,
                'kind' => $kind,
            ];
        }

        $reqOfficeId = (int) ($office['id'] ?? 0);
        if ($reqOfficeId > 0) {
            $seedOffices = array_values(array_unique(array_merge([$reqOfficeId], $seedOffices)));
        }

        $authUser = auth()->user();
        $authDetails = $authUser?->details;
        $defaultPreparedByName = preg_replace(
            '/\s+/',
            ' ',
            trim((string) (($authDetails->first_name ?? '') . ' ' . ($authDetails->last_name ?? '')))
        ) ?? '';
        $defaultPreparedByDesignation = trim((string) ($authDetails->position ?? ''));

        return [
            'defaultPreparedByName' => $defaultPreparedByName,
            'defaultPreparedByDesignation' => $defaultPreparedByDesignation,
            'offices' => RegisterQueryHelper::jsCatalog()['offices'] ?? [],
            'clusters' => RegisterQueryHelper::jsCatalog()['clusters'] ?? [],
            'oldDistributeOfficeIds' => $seedOffices,
            'prefill' => $prefill,
            'fromDcnId' => $fromDcnId,
            'isRecurring' => $isRecurring,
            'docTypeParents' => $catalogParents,
            'docTypeChildrenByParent' => $childrenByParent,
            'docTypeParentsForJs' => $docTypeParentsForJs,
            'optInTypeRadios' => $optInRadios,
            'oldDocTypeKind' => $oldDocTypeKind,
            'oldDocTypeId' => $oldDocTypeId,
            'oldSubTypeId' => $oldSubTypeId,
            'sigPrefill' => $sigPrefill,
            'sigTemplateMap' => $sigTemplateMap,
            'preparedBySuggestions' => OfficeIntakeHelper::preparedBySuggestionsForOffice($reqOfficeId > 0 ? $reqOfficeId : null),
            'officeControlledDocsForRecurHint' => (! $isRecurring && $fromDcnId < 1)
                ? OfficeIntakeHelper::officeControlledDocumentsForRecurHint($reqOfficeId > 0 ? $reqOfficeId : null)
                : [],
            'syllabiCatalog' => $canRequestSyllabi ? OfficeIntakeHelper::officeDrfSyllabiCatalog() : [],
            'isNonCollegeOffice' => ! $canRequestSyllabi,
            'isCollegeMissingClearance' => $userCollege !== null && ! $canRequestSyllabi,
            'lockedCollegeId' => ($userCollege && \App\Helpers\RegisterQueryHelper::isLimitedDcsUser()) ? (int) $userCollege->id : 0,
            'userOfficeId' => $office['id'],
            'userOfficeCode' => $office['code'],
            'userOfficeName' => $office['name'],
            'userOfficeLabel' => $office['label'] !== '' ? $office['label'] : 'Your office',
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar">
            <a href="{{ route('dcs.office.drf.index', absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Back to list
            </a>
            <p class="ofi-toolbar-hint">
                @if(($fromDcnId ?? 0) > 0)
                    Prefilled from your saved DCN. Review the details and distribution offices, then save to submit to RFIU. Print unlocks once RFIU reviews and notifies you.
                @elseif($isRecurring ?? false)
                    Recurring is not a revision — it supersedes (replaces) the previous copy with a new periodic edition while keeping the same revision number. Select the existing registered document first, review the details, and save to submit to RFIU.
                @else
                    Fill out the Document Request Form and save to submit to RFIU. Print unlocks once RFIU reviews the form and notifies you to print and sign.
                @endif
            </p>
        </div>


        @if($errors->any())
            <div class="ofi-alert err" id="ofiDrfTopErrors">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @if(($fromDcnId ?? 0) > 0)
            <div class="ofi-alert ok ofi-from-dcn-banner" role="status">
                <div class="ofi-from-dcn-banner-body">
                    <strong>Continuing from your saved DCN.</strong>
                    Title and originator are prefilled. Confirm document type and distribution offices, then save this DRF so RFIU receives one combined DCN + DRF notice.
                </div>
                <a href="{{ route('dcs.office.dcn.show', $fromDcnId, absolute: false) }}" class="ofi-dash-link ofi-from-dcn-banner-link">Open saved DCN <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        @elseif(($prefill['from_duplicate_id'] ?? 0) > 0)
            <div class="ofi-alert" role="status" style="background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                <div>
                    <strong>Duplicated for {{ ! empty($prefill['duplicate_next_sy_label']) ? ('S/Y ' . $prefill['duplicate_next_sy_label']) : 'next school year' }}.</strong>
                    Courses, originators, description, distribution offices, and signatories are prefilled from your previous Syllabi/TOS DRF. Review any changes and the date, then save.
                </div>
                <a href="{{ route('dcs.office.drf.show', (int) $prefill['from_duplicate_id'], absolute: false) }}" class="ofi-dash-link">View source DRF <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        @endif

        <form method="POST" action="{{ route('dcs.office.drf.store', absolute: false) }}" id="ofiDrfForm">
            @csrf
            <input type="hidden" name="submissionToken" value="{{ $submissionToken }}">
            @if(($fromDcnId ?? 0) > 0)
                <input type="hidden" name="from_dcn" value="{{ $fromDcnId }}">
            @endif
            @php
                $dupRecur = ($isRecurring ?? false) && is_array($prefill['recurDoc'] ?? null) ? $prefill['recurDoc'] : [];
                $recurInitialConfirmed = ($isRecurring ?? false)
                    && (old('documentNoConfirmed') === '1' || ! empty($dupRecur['docNo']) || ! empty($dupRecur['requestId']));
            @endphp
            @if($isRecurring ?? false)
                @include('pages.dcs.office.partials.drf-recur-fields', [
                    'initialMasterlistId' => $dupRecur['masterlistId'] ?? '',
                    'initialRequestId' => $dupRecur['requestId'] ?? '',
                    'initialFinderNo' => $dupRecur['docNo'] ?? '',
                    'initialFinderTitle' => $dupRecur['title'] ?? '',
                    'initialFinderOriginator' => $dupRecur['originator'] ?? '',
                    'initialReviseNo' => $dupRecur['reviseNo'] ?? '',
                    'initialDocType' => $dupRecur['docType'] ?? '',
                    'initialConfirmed' => ! empty($dupRecur['docNo']) || ! empty($dupRecur['requestId']),
                ])
                <div id="ofiRecurDocGateBanner" class="ofi-doc-gate-banner" role="status" @if($recurInitialConfirmed) hidden @endif>
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <div>
                        <strong>Select a document first</strong>
                        <span>Search and select the registered document above before filling out the Recurring Document Request Form.</span>
                    </div>
                </div>
            @endif
            <fieldset id="ofiRecurFormFieldset" class="ofi-doc-gate-fieldset" @if(($isRecurring ?? false) && ! $recurInitialConfirmed) disabled inert @endif>
            <section class="reg-card" id="section-1">
                <div class="reg-card-header">
                    <span>Document Request Form{{ ($isRecurring ?? false) ? ' · Recurring' : '' }}</span>
                </div>
                <div class="reg-card-body ofi-drf-form">
                    <div class="reg-field" id="ofiDrfDocTypeBlock">
                        <label>Type of document <span class="ofi-req">*</span></label>
                        @php
                            $lockDocType = (bool) ($prefill['lockDocType'] ?? false);
                            $docTypeKind = (string) ($oldDocTypeKind ?? '');
                            $selectedParent = (string) ($oldDocTypeId ?? '');
                            $selectedSub = (string) ($oldSubTypeId ?? '');
                            if (! empty($prefill['from_duplicate_id']) && ! $sigPrefill) {
            $sigPrefill = [
                'prepared_by_name' => (string) ($prefill['preparedByName'] ?? ''),
                'prepared_by_designation' => (string) ($prefill['preparedByDesignation'] ?? ''),
                'reviewed_by_name' => (string) ($prefill['reviewedByName'] ?? ''),
                'reviewed_by_designation' => (string) ($prefill['reviewedByDesignation'] ?? ''),
                'approved_by_name' => (string) ($prefill['approvedByName'] ?? ''),
                'approved_by_designation' => (string) ($prefill['approvedByDesignation'] ?? ''),
            ];
        }
        $parentKindMap = $sigTemplateMap['parentKind'] ?? [];
                            $optInRadios = $optInTypeRadios ?? [];
                            $parentsForKind = $docTypeKind === 'internal'
                                ? collect($docTypeParents ?? [])->filter(function ($type) use ($parentKindMap) {
                                    $k = $parentKindMap[(string) $type->id] ?? (str_contains(mb_strtolower((string) $type->doc_type_name), 'external') ? 'external' : 'internal');

                                    return $k === 'internal';
                                })->values()
                                : collect();
                            $parentSubs = ($selectedParent !== '' && isset($docTypeChildrenByParent[$selectedParent]))
                                ? $docTypeChildrenByParent[$selectedParent]
                                : [];
                            $showCatalog = $docTypeKind === 'internal';
                            $isOptInKind = in_array($docTypeKind, ['forms', 'logbooks'], true);
                        @endphp
                        @if($lockDocType)
                            @php
                                $lockedDocTypeName = trim((string) ($prefill['docTypeName'] ?? ''));
                                $lockedSubTypeName = trim((string) ($prefill['subTypeName'] ?? ''));
                                if ($lockedDocTypeName === '' && ! empty($prefill['docTypeLabel'])) {
                                    $lockedDocTypeName = trim((string) $prefill['docTypeLabel']);
                                }
                            @endphp
                            <input type="hidden" name="docTypeKind" id="drfDocTypeKind" value="{{ $docTypeKind !== '' ? $docTypeKind : 'internal' }}">
                            <input type="hidden" name="docTypeId" id="drfDocTypeId" value="{{ $selectedParent }}">
                            <input type="hidden" name="subTypeId" id="drfSubTypeId" value="{{ $selectedSub }}">
                            <div class="ofi-radio-row">
                                <label class="ofi-radio"><input type="checkbox" disabled @checked($docTypeKind === 'internal')> Internal</label>
                                <label class="ofi-radio"><input type="checkbox" disabled @checked($docTypeKind === 'external')> External</label>
                                @foreach($optInRadios as $opt)
                                    <label class="ofi-radio"><input type="checkbox" disabled @checked($docTypeKind === $opt['slug'])> {{ $opt['label'] }}</label>
                                @endforeach
                            </div>
                            @if($docTypeKind === 'internal' && ($lockedDocTypeName !== '' || $lockedSubTypeName !== ''))
                                <div class="reg-grid-2" style="margin-top:10px;">
                                    <div class="reg-field" style="margin:0;">
                                        <label>Document type</label>
                                        <input type="text" value="{{ $lockedDocTypeName !== '' ? $lockedDocTypeName : '—' }}" disabled readonly>
                                    </div>
                                    <div class="reg-field" style="margin:0;">
                                        <label>Sub-type</label>
                                        <input type="text" value="{{ $lockedSubTypeName !== '' ? $lockedSubTypeName : 'None' }}" disabled readonly>
                                    </div>
                                </div>
                            @elseif(!empty($prefill['docTypeLabel']))
                                <p class="ofi-hint">Document type: {{ $prefill['docTypeLabel'] }}</p>
                            @endif
                            <p class="ofi-hint">This follows the document being revised and cannot be changed. RFIU will register with this type.</p>
                        @else
                            <div class="ofi-radio-row" style="margin-top:6px;">
                                <label class="ofi-radio"><input type="radio" name="docTypeKind" value="internal" required @checked($docTypeKind === 'internal')> Internal</label>
                                <label class="ofi-radio"><input type="radio" name="docTypeKind" value="external" required @checked($docTypeKind === 'external')> External</label>
                                @foreach($optInRadios as $opt)
                                    <label class="ofi-radio">
                                        <input
                                            type="radio"
                                            name="docTypeKind"
                                            value="{{ $opt['slug'] }}"
                                            data-optin-doc-type-id="{{ $opt['id'] }}"
                                            required
                                            @checked($docTypeKind === $opt['slug'])
                                        > {{ $opt['label'] }}
                                    </label>
                                @endforeach
                            </div>
                            <input type="hidden" id="drfOptInDocTypeId" name="docTypeId" value="{{ $isOptInKind ? $selectedParent : '' }}" @disabled(! $isOptInKind)>
                            {{-- Catalog pickers only for Internal. Forms/Logbooks/External hide them. --}}
                            <div class="reg-grid-2{{ ! $showCatalog ? ' is-ofi-hidden' : '' }}" style="margin-top:10px;" id="ofiDrfCatalogPickers" @if(! $showCatalog) hidden @endif>
                                <div class="reg-field" style="margin:0;" id="ofiDrfDocTypeWrap">
                                    <label for="drfDocTypeId">Document type <span class="ofi-req">*</span></label>
                                    <select id="drfDocTypeId" name="docTypeId" @required($showCatalog) @disabled(! $showCatalog)>
                                        <option value="" disabled {{ $selectedParent === '' ? 'selected' : '' }} hidden>Select document type…</option>
                                        @foreach($parentsForKind as $type)
                                            <option value="{{ $type->id }}" @selected((string) $type->id === $selectedParent)>{{ $type->doc_type_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="reg-field" style="margin:0;" id="ofiDrfSubTypeWrap">
                                    <label for="drfSubTypeId">Sub-type <span id="drfSubTypeReq" class="ofi-req" @if(count($parentSubs) < 1) hidden @endif>*</span></label>
                                    <select id="drfSubTypeId" name="subTypeId" @disabled(! $showCatalog || $selectedParent === '') @if($showCatalog && count($parentSubs) > 0) required @endif>
                                        <option value="" disabled {{ $selectedSub === '' ? 'selected' : '' }} hidden>{{ count($parentSubs) > 0 ? 'Select sub-type…' : ($selectedParent !== '' ? 'No sub-types' : 'Select a document type first') }}</option>
                                        @foreach($parentSubs as $sub)
                                            <option value="{{ $sub->id }}" @selected((string) $sub->id === $selectedSub)>{{ $sub->doc_type_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <p id="drfRecurDocTypeHint" class="ofi-hint" hidden>This follows the registered document and cannot be changed after Find document.</p>
                        @endif
                        @php
                            $syllabiContextVisible = false;
                            if ($selectedSub !== '') {
                                $subName = '';
                                foreach (($docTypeChildrenByParent[$selectedParent] ?? []) as $subRow) {
                                    if ((string) ($subRow->id ?? '') === $selectedSub) {
                                        $subName = (string) ($subRow->doc_type_name ?? '');
                                        break;
                                    }
                                }
                                $syllabiContextVisible = \App\Helpers\RegisterQueryHelper::isSyllabiLikeName($subName);
                            }
                        @endphp
                        @include('pages.dcs.office.partials.drf-syllabi-context', [
                            'syllabiContextVisible' => $syllabiContextVisible,
                            'allowBatchMode' => ($fromDcnId ?? 0) < 1,
                            'oldSyllabiMode' => old('syllabiMode', $prefill['syllabi_mode'] ?? 'single'),
                            'oldCourseType' => old('courseType', $prefill['syllabi_course_type'] ?? ''),
                            'oldCollegeId' => old('collegeId', (string) ($prefill['syllabi_college_id'] ?? '')),
                            'oldProgramId' => old('programId', (string) ($prefill['syllabi_program_id'] ?? '')),
                            'oldProgramIds' => old('programIds', $prefill['syllabi_program_ids'] ?? []),
                            'oldSemesterId' => old('semesterId', (string) ($prefill['syllabi_semester_id'] ?? '')),
                            'oldCourseId' => old('courseId', (string) ($prefill['syllabi_course_id'] ?? '')),
                            'oldCourseIds' => old('courseIds', $prefill['syllabi_course_ids'] ?? []),
                            'oldBatchItems' => old('batchItems', $prefill['syllabi_batch_items'] ?? []),
                            'oldSchoolYearId' => old('schoolYearId', (string) ($prefill['syllabi_school_year_id'] ?? '')),
                        ])
                    </div>
                    <div class="reg-field" id="ofiDrfSingleTitleWrap">
                        <label for="drfTitle">Document Title <span class="ofi-req">*</span></label>
                        <input type="text" id="drfTitle" name="drfTitle" value="{{ old('drfTitle', $prefill['drfTitle'] ?? '') }}" required placeholder="Enter document title">
                        @if($isRecurring ?? false)
                            <div id="drfSuggestTitle" class="ofi-suggest" hidden></div>
                        @elseif(($fromDcnId ?? 0) < 1)
                            <div id="ofiNewDrfRecurHint" class="ofi-recur-hint-card" hidden role="status"></div>
                        @endif
                    </div>
                    <div class="reg-field" id="ofiDrfSingleOriginatorWrap">
                        <label for="drfOriginatorName">Originator <span class="ofi-req">*</span></label>
                        <input type="text" id="drfOriginatorName" name="originatorName" value="{{ old('originatorName', $prefill['originatorName'] ?? '') }}" required placeholder="Separate multiple originators with a comma">
                        @if($isRecurring ?? false)
                            <div id="drfSuggestOriginator" class="ofi-suggest" hidden></div>
                        @endif
                    </div>
                    <div class="reg-grid-2-1">
                        @include('pages.dcs.office.partials.dcn-department-field', [
                            'userOfficeId' => $userOfficeId ?? 0,
                            'userOfficeCode' => $userOfficeCode ?? '',
                            'userOfficeName' => $userOfficeName ?? '',
                            'userOfficeLabel' => $userOfficeLabel ?? '',
                            'departmentFieldLabel' => 'Source unit',
                        ])
                        <div class="reg-field">
                            <label>Date <span class="ofi-req">*</span></label>
                            <input type="date" id="drfDate" name="drfDate" value="{{ old('drfDate', $prefill['drfDate'] ?? now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="reg-field" id="ofiDrfSingleDescWrap">
                        <label>Description/reason for request (define in detail) <span class="ofi-req">*</span></label>
                        <textarea id="descriptionReason" name="descriptionReason" rows="4" required maxlength="5000" placeholder="For document control and dissemination">{{ old('descriptionReason', $prefill['descriptionReason'] ?? '') }}</textarea>
                    </div>
                    <div class="reg-field ofi-distribute-field">
                        <label class="ofi-distribute-label">
                            <span>Distribute document to (department/position) <span class="ofi-req">*</span></span>
                            <span class="ofi-total-offices" aria-live="polite">
                                total offices: <strong data-ofi-selected-count="distribute">0</strong>
                            </span>
                        </label>
                        <div class="reg-cluster-chips" data-ofi-cluster-widget="distribute" aria-label="Select offices by cluster"></div>
                        @if(($fromDcnId ?? 0) > 0)
                            <p class="ofi-hint">These offices are the same as the previous distribution of the document being revised. You can add more offices.</p>
                        @elseif($isRecurring ?? false)
                            <p class="ofi-hint">After you find the document, distribution starts with that document’s offices. You can add more offices.</p>
                        @endif
                        <div class="reg-reldocs" id="drfDistributeWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="drfDistributeSearch" class="reg-reldocs-input"
                                    placeholder="Type to search offices..." autocomplete="off">
                                <button type="button" class="reg-reldocs-arrow-btn" id="drfDistributeArrowBtn" title="View selected offices">
                                    <i class="fa-solid fa-chevron-down"></i>
                                    <span class="ofi-arrow-count" data-ofi-arrow-count="distribute" hidden>0</span>
                                </button>
                            </div>
                            <div id="drfDistributeResults" class="reg-reldocs-dropdown" style="display:none;"></div>
                            <div id="drfDistributeInlineChips" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;"></div>
                        </div>
                    </div>

                    @include('pages.dcs.office.partials.review-link-field', ['value' => old('reviewDocumentLink', '')])

                    @php
                        $templateSig = $sigPrefill ?? null;
                    @endphp
                    <div class="ofi-sig-block" id="ofiDrfSigBlock">
                        <p class="ofi-sig-heading">Signatories</p>
                        <div class="ofi-sig-group">
                            <p class="ofi-sig-label">Prepared by</p>
                            <div class="reg-grid-2">
                                <div class="reg-field">
                                    <label for="preparedByName">Name <span class="ofi-req">*</span></label>
                                    <input type="text" id="preparedByName" name="preparedByName"
                                        value="{{ old('preparedByName', $templateSig['prepared_by_name'] ?? $defaultPreparedByName ?? '') }}"
                                        required maxlength="255"
                                        autocomplete="off"
                                        placeholder="Prepared by name">
                                    <div id="preparedByNameSuggest" class="ofi-suggest" hidden></div>
                                </div>
                                <div class="reg-field">
                                    <label for="preparedByDesignation">Designation <span class="ofi-req">*</span></label>
                                    <input type="text" id="preparedByDesignation" name="preparedByDesignation"
                                        value="{{ old('preparedByDesignation', $templateSig['prepared_by_designation'] ?? $defaultPreparedByDesignation ?? '') }}"
                                        required maxlength="255"
                                        autocomplete="off"
                                        placeholder="Prepared by designation">
                                    <div id="preparedByDesignationSuggest" class="ofi-suggest" hidden></div>
                                </div>
                            </div>
                        </div>
                        <div class="ofi-sig-group">
                            <p class="ofi-sig-label">Reviewed by</p>
                            <div class="reg-grid-2">
                                <div class="reg-field">
                                    <label for="reviewedByName">Name <span class="ofi-req">*</span></label>
                                    <input type="text" id="reviewedByName" name="reviewedByName"
                                        value="{{ old('reviewedByName', $templateSig['reviewed_by_name'] ?? '') }}"
                                        required maxlength="255"
                                        placeholder="Reviewed by name"
                                        data-sig-key="reviewed_by_name">
                                </div>
                                <div class="reg-field">
                                    <label for="reviewedByDesignation">Designation <span class="ofi-req">*</span></label>
                                    <input type="text" id="reviewedByDesignation" name="reviewedByDesignation"
                                        value="{{ old('reviewedByDesignation', $templateSig['reviewed_by_designation'] ?? '') }}"
                                        required maxlength="255"
                                        placeholder="Reviewed by designation"
                                        data-sig-key="reviewed_by_designation">
                                </div>
                            </div>
                        </div>
                        <div class="ofi-sig-group">
                            <p class="ofi-sig-label">Approved by</p>
                            <div class="reg-grid-2">
                                <div class="reg-field">
                                    <label for="approvedByName">Name <span class="ofi-req">*</span></label>
                                    <input type="text" id="approvedByName" name="approvedByName"
                                        value="{{ old('approvedByName', $templateSig['approved_by_name'] ?? '') }}"
                                        required maxlength="255"
                                        placeholder="Approved by name"
                                        data-sig-key="approved_by_name">
                                </div>
                                <div class="reg-field">
                                    <label for="approvedByDesignation">Designation <span class="ofi-req">*</span></label>
                                    <input type="text" id="approvedByDesignation" name="approvedByDesignation"
                                        value="{{ old('approvedByDesignation', $templateSig['approved_by_designation'] ?? '') }}"
                                        required maxlength="255"
                                        placeholder="Approved by designation"
                                        data-sig-key="approved_by_designation">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div class="ofi-confirm-block">
                <label class="ofi-confirm-check">
                    <input type="checkbox" id="ofiConfirmData" name="confirmDataCorrect" value="1" required>
                    <span>I am confirming all the inputted data are correct.</span>
                </label>
            </div>

            <div class="reg-form-actions ofi-reg-actions">
                <button type="submit" id="ofiDrfPreviewBtn" class="reg-btn ofi-btn-preview" formnovalidate formtarget="_blank" formaction="{{ route('dcs.office.drf.preview', absolute: false) }}">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview form
                </button>
                <button type="submit" id="ofiDrfSaveBtn" class="reg-btn reg-btn-save" disabled>
                    <i class="fa-solid fa-lock"></i> Save (cannot edit later)
                </button>
            </div>
            </fieldset>
        </form>
    </div>

    <div class="ofi-confirm-dialog-overlay" id="ofiAlertDialog" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ofiAlertDialogTitle">
        <div class="ofi-confirm-dialog">
            <div class="ofi-confirm-dialog-header">
                <span class="ofi-confirm-dialog-icon" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
                <h3 id="ofiAlertDialogTitle">Cannot save</h3>
            </div>
            <div class="ofi-confirm-dialog-body" id="ofiAlertDialogMessage"></div>
            <div class="ofi-confirm-dialog-footer">
                <button type="button" class="ofi-confirm-dialog-btn ofi-confirm-dialog-btn-ok" data-ofi-alert-ok>OK</button>
            </div>
        </div>
    </div>
</div>

@php
    $ofiDefaultOffice = [
        'office_id' => (int) ($userOfficeId ?? 0),
        'office_name' => (string) ($userOfficeName ?? ''),
        'office_code' => (string) ($userOfficeCode ?? ''),
    ];
@endphp
<script>
window.__ofiOffices = @json($offices);
window.__ofiClusters = @json($clusters);
window.__ofiOldDistribute = @json($oldDistributeOfficeIds);
window.__ofiDefaultOffice = @json($ofiDefaultOffice);
window.__ofiDocTypeChildren = @json($docTypeChildrenByParent ?? []);
window.__ofiDocTypeParents = @json($docTypeParentsForJs ?? []);
window.__ofiSigTemplateMap = @json($sigTemplateMap);
window.__ofiPreparedBySuggestions = @json($preparedBySuggestions);
window.__ofiSyllabiCatalog = @json($syllabiCatalog ?? []);
window.__ofiSourceConfigs = [
    {
        key: 'distribute',
        widgetId: 'drfDistributeWidget',
        inputId: 'drfDistributeSearch',
        arrowId: 'drfDistributeArrowBtn',
        resultsId: 'drfDistributeResults',
        chipsId: 'drfDistributeInlineChips',
        officeFieldName: 'distributeToOffice[]',
        oldIds: window.__ofiOldDistribute,
        seedDefaultOffice: true,
        labelFormat: 'name',
    },
];
</script>
<script src="{{ asset('js/dcs/office-intake.js') }}?v={{ @filemtime(public_path('js/dcs/office-intake.js')) ?: time() }}"></script>
<script>
(function () {
    const form = document.getElementById('ofiDrfForm');
    const confirmBox = document.getElementById('ofiConfirmData');
    const saveBtn = document.getElementById('ofiDrfSaveBtn');
    if (!form || !confirmBox || !saveBtn) return;

    /**
     * Displays the ofi alert overlay or dialog.
     *
     * @param {*} message
     * @param {*} title
     */
    function showOfiAlert(message, title) {
        const overlay = document.getElementById('ofiAlertDialog');
        if (!overlay) {
            window.alert(message);
            return;
        }
        if (overlay.parentElement !== document.body) {
            document.body.appendChild(overlay);
        }
        const titleEl = overlay.querySelector('#ofiAlertDialogTitle');
        const messageEl = overlay.querySelector('#ofiAlertDialogMessage');
        const okBtn = overlay.querySelector('[data-ofi-alert-ok]');
        if (titleEl) titleEl.textContent = title || 'Cannot save';
        if (messageEl) messageEl.textContent = message;
        /**
         * Closes modal dialog.
         */
        function close() {
            overlay.classList.remove('is-open');
            overlay.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('ofi-modal-open');
            document.removeEventListener('keydown', onKey);
            overlay.removeEventListener('click', onBackdrop);
            if (okBtn) okBtn.removeEventListener('click', onOk);
        }
        /**
         * Handles ok event or response.
         */
        function onOk() { close(); }
        /**
         * Handles backdrop event or response.
         *
         * @param {*} e
         */
        function onBackdrop(e) { if (e.target === overlay) close(); }
        /**
         * Handles key event or response.
         *
         * @param {*} e
         */
        function onKey(e) { if (e.key === 'Escape' || e.key === 'Enter') close(); }
        overlay.addEventListener('click', onBackdrop);
        document.addEventListener('keydown', onKey);
        if (okBtn) okBtn.addEventListener('click', onOk);
        overlay.classList.add('is-open');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.classList.add('ofi-modal-open');
        if (okBtn) okBtn.focus();
    }

    /**
     * Renders and synchronizes confirm in the DOM.
     */
    function syncConfirm() {
        saveBtn.disabled = !confirmBox.checked;
        saveBtn.setAttribute('aria-disabled', confirmBox.checked ? 'false' : 'true');
    }

    confirmBox.addEventListener('change', syncConfirm);
    syncConfirm();

    const reason = document.getElementById('descriptionReason');
    if (reason) {
        reason.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab' || e.shiftKey || reason.value.trim() !== '') return;
            e.preventDefault();
            reason.value = 'For document control and dissemination';
            const end = reason.value.length;
            reason.setSelectionRange(end, end);
            reason.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    const parentSelect = document.getElementById('drfDocTypeId');
    const subSelect = document.getElementById('drfSubTypeId');
    const subReq = document.getElementById('drfSubTypeReq');
    const catalogPickers = document.getElementById('ofiDrfCatalogPickers');
    const subTypeWrap = document.getElementById('ofiDrfSubTypeWrap');
    const optInDocTypeHidden = document.getElementById('drfOptInDocTypeId');
    const childrenByParent = window.__ofiDocTypeChildren || {};
    const allParents = window.__ofiDocTypeParents || [];
    const sigMap = window.__ofiSigTemplateMap || { byDocTypeId: {}, byKind: {}, parentKind: {}, externalParentId: null };

    /**
     * Selected kind.
     */
    function selectedKind() {
        const checked = form.querySelector('input[name="docTypeKind"]:checked');
        if (checked) {
            const v = String(checked.value || '');
            if (['internal', 'external', 'forms', 'logbooks'].indexOf(v) !== -1) return v;
        }
        const hidden = form.querySelector('input[type="hidden"][name="docTypeKind"]');
        if (hidden) {
            const v = String(hidden.value || '');
            if (['internal', 'external', 'forms', 'logbooks'].indexOf(v) !== -1) return v;
        }
        return '';
    }

    /**
     * Renders and synchronizes opt in doc type id in the DOM.
     */
    function syncOptInDocTypeId() {
        if (!optInDocTypeHidden) return;
        const checked = form.querySelector('input[name="docTypeKind"]:checked');
        const kind = checked ? String(checked.value || '') : '';
        const isOptIn = kind === 'forms' || kind === 'logbooks';
        if (isOptIn) {
            const id = checked.getAttribute('data-optin-doc-type-id') || '';
            optInDocTypeHidden.disabled = false;
            optInDocTypeHidden.value = id;
        } else {
            optInDocTypeHidden.disabled = true;
            optInDocTypeHidden.value = '';
        }
    }

    /**
     * Resolves template.
     */
    function resolveTemplate() {
        const kind = selectedKind();
        const byId = sigMap.byDocTypeId || {};
        const byCollege = sigMap.byDocTypeCollege || {};
        const byKind = sigMap.byKind || {};
        const timelines = Array.isArray(sigMap.timelines) ? sigMap.timelines : [];
        const parentKind = sigMap.parentKind || {};
        const syllabiIds = sigMap.syllabiLikeDocTypeIds || [];
        const collegeSel = document.getElementById('ofiDrfCollegeId');
        const lockedCollegeHidden = form.querySelector('input[type="hidden"][name="collegeId"][data-ofi-recur-syl-lock="1"]');
        const syllabiCtxBlock = document.getElementById('ofiDrfSyllabiContext');
        const syllabiVisible = !!(syllabiCtxBlock && !syllabiCtxBlock.hidden);
        const collegeId = lockedCollegeHidden && String(lockedCollegeHidden.value || '').trim() !== ''
            ? String(lockedCollegeHidden.value || '').trim()
            : (collegeSel && (!collegeSel.disabled || syllabiVisible) ? String(collegeSel.value || '') : '');
        const drfDateInput = document.getElementById('drfDate');
        const drfDate = (drfDateInput && String(drfDateInput.value || '').trim()) || new Date().toISOString().slice(0, 10);

        function matchTimeline(docTypeId, scopedCollegeId) {
            if (!docTypeId || !timelines.length) return null;
            const wantDoc = String(docTypeId);
            const wantCollege = String(scopedCollegeId || '');
            for (let i = 0; i < timelines.length; i++) {
                const t = timelines[i];
                if (String(t.doc_type_id || '') !== wantDoc) continue;
                if (String(t.college_id || '') !== wantCollege) continue;
                if (t.effective_from && drfDate < t.effective_from) continue;
                if (t.effective_until && drfDate > t.effective_until) continue;
                return t.signatories || null;
            }
            return null;
        }

        if (kind === 'external') {
            const externalId = sigMap.externalParentId ? String(sigMap.externalParentId) : '';
            if (timelines.length) {
                if (externalId) {
                    const hit = matchTimeline(externalId, '');
                    if (hit) return hit;
                }
                for (const id of Object.keys(parentKind)) {
                    if (parentKind[id] === 'external') {
                        const hit = matchTimeline(id, '');
                        if (hit) return hit;
                    }
                }
                return null;
            }
            if (byKind.external) return byKind.external;
            if (externalId && byId[externalId]) return byId[externalId];
            for (const id of Object.keys(parentKind)) {
                if (parentKind[id] === 'external' && byId[id]) return byId[id];
            }
            return null;
        }
        if (kind === 'forms' || kind === 'logbooks') {
            const checked = form.querySelector('input[name="docTypeKind"]:checked');
            const optInId = (checked ? String(checked.getAttribute('data-optin-doc-type-id') || '') : '')
                || (parentSelect ? String(parentSelect.value || '') : '');
            if (timelines.length) {
                return optInId ? matchTimeline(optInId, '') : null;
            }
            if (optInId && byId[optInId]) return byId[optInId];
            return null;
        }
        // Internal catalog: signatories only after a sub-type is selected.
        // Changing document type (e.g. Internal Forms) with no sub-type clears them.
        // Read values even when selects are disabled (recurring DRF locks type/sub-type).
        const parentId = parentSelect ? String(parentSelect.value || '') : '';
        const subId = subSelect ? String(subSelect.value || '') : '';
        const kids = parentId && childrenByParent[parentId] ? childrenByParent[parentId] : [];
        if (kids.length > 0 && !subId) {
            return null;
        }
        /**
         * Picks for doc type.
         *
         * @param {*} docTypeId
         * @param {*} requireCollege
         */
        function pickForDocType(docTypeId, requireCollege) {
            if (!docTypeId) return null;
            const isSyllabi = syllabiIds.indexOf(docTypeId) !== -1;
            if (timelines.length) {
                if (isSyllabi || requireCollege) {
                    if (!collegeId) return null;
                    return matchTimeline(docTypeId, collegeId) || matchTimeline(docTypeId, '');
                }
                return matchTimeline(docTypeId, '');
            }
            if (isSyllabi || requireCollege) {
                // Syllabi / TOS: no signatories until a college is chosen.
                if (!collegeId) return null;
                if (byCollege[docTypeId] && byCollege[docTypeId][collegeId]) {
                    return byCollege[docTypeId][collegeId];
                }
                // College-specific missing → optional All-campuses default for that sub-type.
                if (byId[docTypeId]) return byId[docTypeId];
                return null;
            }
            if (byId[docTypeId]) return byId[docTypeId];
            return null;
        }
        if (subId) {
            const subIsSyllabi = syllabiIds.indexOf(subId) !== -1;
            // Prefer sub-type assignment; fall back to parent only for non-syllabi
            // (syllabi must resolve against the sub-type + college scope).
            if (subIsSyllabi) {
                return pickForDocType(subId, true);
            }
            return pickForDocType(subId, false) || pickForDocType(parentId, false);
        }
        // Parent with no sub-types in catalog: whole-type assignment is allowed.
        return pickForDocType(parentId, false);
    }

    /**
     * Clears and resets signatories.
     */
    function clearSignatories() {
        form.querySelectorAll('#ofiDrfSigBlock [data-sig-key]').forEach(function (input) {
            input.value = '';
            input.dataset.autoFilled = '0';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    /**
     * Applies signatories.
     *
     * @param {*} payload
     */
    function applySignatories(payload) {
        clearSignatories();
        if (!payload) return;
        form.querySelectorAll('#ofiDrfSigBlock [data-sig-key]').forEach(function (input) {
            const key = input.getAttribute('data-sig-key');
            const next = payload[key] ? String(payload[key]) : '';
            input.value = next;
            input.dataset.autoFilled = next !== '' ? '1' : '0';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    /**
     * Renders and synchronizes catalog visibility in the DOM.
     */
    function syncCatalogVisibility() {
        const kind = selectedKind();
        // Only Internal shows Document type + Sub-type. Forms/Logbooks/External hide them.
        const showInternalCatalog = kind === 'internal';
        syncOptInDocTypeId();
        if (catalogPickers) {
            catalogPickers.hidden = !showInternalCatalog;
            catalogPickers.classList.toggle('is-ofi-hidden', !showInternalCatalog);
        }
        if (parentSelect && parentSelect.tagName === 'SELECT') {
            parentSelect.disabled = !showInternalCatalog;
            parentSelect.required = showInternalCatalog;
            if (!showInternalCatalog) parentSelect.value = '';
        }
        if (subSelect && subSelect.tagName === 'SELECT' && !showInternalCatalog) {
            subSelect.disabled = true;
            subSelect.required = false;
            subSelect.value = '';
            if (subReq) subReq.hidden = true;
        }
    }

    /**
     * Rebuilds parent options.
     *
     * @param {*} keepValue
     */
    function rebuildParentOptions(keepValue) {
        if (!parentSelect || parentSelect.tagName !== 'SELECT') return;
        const kind = selectedKind();
        const showInternalCatalog = kind === 'internal';
        const previous = keepValue && showInternalCatalog ? String(parentSelect.value || '') : '';
        const list = showInternalCatalog
            ? allParents.filter(function (p) { return (p.kind || 'internal') === 'internal'; })
            : [];
        parentSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select document type…';
        placeholder.disabled = true;
        placeholder.hidden = true;
        parentSelect.appendChild(placeholder);
        list.forEach(function (p) {
            const opt = document.createElement('option');
            opt.value = String(p.id);
            opt.textContent = p.name || ('Type #' + p.id);
            if (previous && previous === String(p.id)) opt.selected = true;
            parentSelect.appendChild(opt);
        });
        if (previous && list.some(function (p) { return String(p.id) === previous; })) {
            parentSelect.value = previous;
        } else {
            placeholder.selected = true;
        }
    }

    /**
     * Rebuilds sub options.
     *
     * @param {*} keepValue
     */
    function rebuildSubOptions(keepValue) {
        if (!parentSelect || !subSelect || parentSelect.tagName !== 'SELECT') return;
        const kind = selectedKind();
        const showInternalCatalog = kind === 'internal';
        const parentId = String(parentSelect.value || '');
        const kids = showInternalCatalog && parentId && childrenByParent[parentId] ? childrenByParent[parentId] : [];
        const previous = keepValue && showInternalCatalog ? String(subSelect.value || '') : '';
        subSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = kids.length ? 'Select sub-type…' : (parentId ? 'No sub-types' : 'Select a document type first');
        placeholder.disabled = true;
        placeholder.hidden = true;
        subSelect.appendChild(placeholder);
        if (showInternalCatalog) {
            kids.forEach(function (sub) {
                const opt = document.createElement('option');
                opt.value = String(sub.id);
                opt.textContent = sub.doc_type_name || ('Type #' + sub.id);
                if (previous && previous === String(sub.id)) opt.selected = true;
                subSelect.appendChild(opt);
            });
        }
        subSelect.disabled = !showInternalCatalog || !parentId;
        if (showInternalCatalog && kids.length) {
            subSelect.required = true;
            if (subReq) subReq.hidden = false;
            if (previous && kids.some(function (sub) { return String(sub.id) === previous; })) {
                subSelect.value = previous;
            } else {
                placeholder.selected = true;
            }
        } else {
            subSelect.required = false;
            placeholder.selected = true;
            if (subReq) subReq.hidden = true;
        }
    }

    /**
     * Renders and synchronizes signatories for selection in the DOM.
     */
    function refreshSignatoriesForSelection() {
        const kind = selectedKind();
        // Don't wipe server-rendered values before a type is chosen.
        if (!kind) {
            return;
        }
        applySignatories(resolveTemplate());
    }
    window.__ofiRefreshDrfSignatories = refreshSignatoriesForSelection;

    form.querySelectorAll('input[name="docTypeKind"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (typeof window.__ofiResetDrfTitle === 'function') window.__ofiResetDrfTitle();
            syncCatalogVisibility();
            rebuildParentOptions(false);
            rebuildSubOptions(false);
            refreshSignatoriesForSelection();
            if (typeof window.__ofiSyncSyllabiContext === 'function') window.__ofiSyncSyllabiContext();
        });
    });
    syncOptInDocTypeId();
    if (parentSelect && parentSelect.tagName === 'SELECT') {
        parentSelect.addEventListener('change', function () {
            if (typeof window.__ofiResetDrfTitle === 'function') window.__ofiResetDrfTitle();
            rebuildSubOptions(false);
            // Document type change clears sub-type → clear signatories until a new sub-type is picked.
            refreshSignatoriesForSelection();
            if (typeof window.__ofiSyncSyllabiContext === 'function') window.__ofiSyncSyllabiContext();
        });
    }
    if (subSelect && subSelect.tagName === 'SELECT') {
        subSelect.addEventListener('change', function () {
            if (typeof window.__ofiResetDrfTitle === 'function') window.__ofiResetDrfTitle();
            // Always reset then apply the template for the newly selected sub-type.
            refreshSignatoriesForSelection();
            if (typeof window.__ofiSyncSyllabiContext === 'function') window.__ofiSyncSyllabiContext();
        });
    }
    const drfDateEl = document.getElementById('drfDate');
    if (drfDateEl) {
        drfDateEl.addEventListener('change', refreshSignatoriesForSelection);
        drfDateEl.addEventListener('input', refreshSignatoriesForSelection);
    }

    syncCatalogVisibility();
    if (typeof window.__ofiSyncSyllabiContext === 'function') window.__ofiSyncSyllabiContext();
    refreshSignatoriesForSelection();

    // Enter in date/text fields would implicit-submit via the first submit button (Preview).
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        const t = e.target;
        if (!t || t.tagName === 'TEXTAREA') return;
        if (t.tagName === 'BUTTON') return;
        if (t.tagName === 'INPUT' && (t.type === 'submit' || t.type === 'button')) return;
        e.preventDefault();
    });

    let isSubmitting = false;
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            isSubmitting = false;
            syncConfirm();
        }
        // Re-sync visibility & syllabi panels after browser Back/bfcache form-state restoration.
        setTimeout(function () {
            syncCatalogVisibility();
            if (selectedKind() === 'internal') {
                rebuildParentOptions(true);
                rebuildSubOptions(true);
            }
            if (typeof window.__ofiSyncSyllabiContext === 'function') window.__ofiSyncSyllabiContext();
            refreshSignatoriesForSelection();
        }, 0);
    });

    form.addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.id === 'ofiDrfPreviewBtn') return;
        if (isSubmitting) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        if (e.defaultPrevented) return;
        if (form.classList.contains('is-new-syl-blocked')) {
            e.preventDefault();
            return;
        }
        if (!confirmBox.checked) {
            e.preventDefault();
            showOfiAlert('Please confirm that all the inputted data are correct before saving.');
            return;
        }

        const distWidget = window.__sourceWidgets && window.__sourceWidgets.distribute;
        // Re-seed from last finder match if the widget somehow lost its selection.
        const seedCsv = String(form.dataset.ofiSeedDistributeIds || '').trim();
        if (distWidget && (!distWidget.selected || distWidget.selected.length === 0) && seedCsv !== '') {
            const seedIds = seedCsv.split(',').map(Number).filter(function (id) { return id > 0; });
            if (seedIds.length && typeof distWidget.seedQuiet === 'function') {
                distWidget.seedQuiet(seedIds);
            }
        }
        if (distWidget && typeof distWidget.syncHiddenInputs === 'function') {
            distWidget.syncHiddenInputs();
        }
        let selected = form.querySelectorAll('input[name="distributeToOffice[]"]');
        let selectedCount = selected.length
            || (distWidget && distWidget.selected ? distWidget.selected.length : 0);
        if (!selectedCount) {
            // Last resort: rebuild hiddens from backup CSV / seed dataset.
            const backup = form.querySelector('input[name="distributeToOfficeBackup"]');
            const csv = String((backup && backup.value) || seedCsv || '').trim();
            const ids = csv.split(',').map(Number).filter(function (id) { return id > 0; });
            ids.forEach(function (id) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'distributeToOffice[]';
                input.dataset.sourceHidden = 'true';
                input.dataset.ofiKey = 'distribute';
                input.value = String(id);
                form.appendChild(input);
            });
            selected = form.querySelectorAll('input[name="distributeToOffice[]"]');
            selectedCount = selected.length;
        }
        // Empty distribution is allowed = office-only controlled document (Source Unit).

        if (!form.checkValidity()) {
            return;
        }

        // Let sibling submit listeners (e.g. syllabi batch validation) run first; if none cancel, lock.
        isSubmitting = true;
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
        queueMicrotask(function () {
            if (e.defaultPrevented) {
                isSubmitting = false;
                saveBtn.innerHTML = '<i class="fa-solid fa-lock"></i> Save (cannot edit later)';
                syncConfirm();
            }
        });
    });

    // Inline field-level error highlighting + auto-scroll (both server-side & client-side).
    (function initInlineFieldErrors() {
        if (!document.getElementById('ofiInlineFieldErrStyles')) {
            const st = document.createElement('style');
            st.id = 'ofiInlineFieldErrStyles';
            st.textContent = `
                .ofi-field-invalid,
                input.ofi-field-invalid,
                select.ofi-field-invalid,
                textarea.ofi-field-invalid,
                button.ofi-field-invalid {
                    border-color: #dc2626 !important;
                    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.22) !important;
                }
                [data-theme="dark"] .ofi-field-invalid,
                [data-theme="dark"] input.ofi-field-invalid,
                [data-theme="dark"] select.ofi-field-invalid,
                [data-theme="dark"] textarea.ofi-field-invalid,
                [data-theme="dark"] button.ofi-field-invalid {
                    border-color: #f87171 !important;
                    box-shadow: 0 0 0 3px rgba(248, 113, 113, 0.28) !important;
                }
                .ofi-inline-err {
                    margin: 5px 0 0;
                    font-size: 0.78rem;
                    font-weight: 600;
                    color: #dc2626;
                    display: flex;
                    align-items: center;
                    gap: 5px;
                    line-height: 1.35;
                }
                [data-theme="dark"] .ofi-inline-err {
                    color: #fca5a5;
                }
                form.is-new-syl-blocked #ofiDrfSaveBtn {
                    opacity: 0.52;
                    cursor: not-allowed;
                }
                .ofi-recur-locked {
                    opacity: 0.42 !important;
                    pointer-events: none !important;
                    user-select: none !important;
                    filter: grayscale(0.25);
                    transition: opacity 0.15s ease;
                }
            `;
            document.head.appendChild(st);
        }

        // Lock all downstream form inputs while the "Use Recurring DRF instead" guard is active,
        // keeping the top context selectors, "Allow additional faculty submission", and "Switch to Recurring DRF" interactive.
        function syncRecurringBlockLock() {
            const blocked = form.classList.contains('is-new-syl-blocked');
            ['ofiDrfBatchWrap', 'ofiDrfBatchDrfsWrap', 'ofiDrfSingleCourseWrap'].forEach(function (id) {
                const el = document.getElementById(id);
                if (!el) return;
                el.classList.toggle('ofi-recur-locked', blocked);
                el.inert = blocked;
            });
            const ctxEl = document.getElementById('ofiDrfSyllabiContext');
            const ctxOuter = ctxEl ? ctxEl.parentElement : null;
            if (ctxOuter && ctxOuter.parentElement) {
                let sib = ctxOuter.nextElementSibling;
                while (sib) {
                    sib.classList.toggle('ofi-recur-locked', blocked);
                    sib.inert = blocked;
                    sib = sib.nextElementSibling;
                }
            }
            const actionsRow = form.querySelector('.ofi-form-actions, .ofi-actions, .reg-actions');
            if (actionsRow) {
                actionsRow.classList.toggle('ofi-recur-locked', blocked);
                actionsRow.inert = blocked;
            }
            if (confirmBox && confirmBox.closest('div, label')) {
                const cWrap = confirmBox.closest('.ofi-confirm-box, .ofi-confirm-wrap') || confirmBox.parentElement;
                if (cWrap) {
                    cWrap.classList.toggle('ofi-recur-locked', blocked);
                    cWrap.inert = blocked;
                }
            }
        }
        const recurLockObserver = new MutationObserver(syncRecurringBlockLock);
        recurLockObserver.observe(form, { attributes: true, attributeFilter: ['class'] });
        syncRecurringBlockLock();

        function clearFieldError(el) {
            if (!el) return;
            el.classList.remove('ofi-field-invalid');
            const wrap = el.closest('.ofi-field, .reg-field, .ofi-batch-drf-full, .ofi-batch-orig-row, .ofi-sig-col') || el.parentElement;
            if (wrap) {
                wrap.querySelectorAll('.ofi-inline-err').forEach(function (n) { n.remove(); });
            }
        }

        function attachFieldError(el, message) {
            if (!el || !message) return false;
            el.classList.add('ofi-field-invalid');
            const wrap = el.closest('.ofi-field, .reg-field, .ofi-batch-drf-full, .ofi-batch-orig-row, .ofi-sig-col') || el.parentElement;
            if (wrap) {
                const existing = wrap.querySelector('.ofi-inline-err');
                if (existing) existing.remove();
                const p = document.createElement('p');
                p.className = 'ofi-inline-err';
                p.setAttribute('role', 'alert');
                p.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> ';
                const sp = document.createElement('span');
                sp.textContent = String(message);
                p.appendChild(sp);
                wrap.appendChild(p);
            }
            const clearOnce = function () { clearFieldError(el); };
            el.addEventListener('input', clearOnce, { once: true });
            el.addEventListener('change', clearOnce, { once: true });
            return true;
        }

        function resolveFieldElement(key) {
            if (!key) return null;
            // Exact name match first (e.g. drfTitle, originatorName, date, docTypeId, subTypeId, collegeId, etc.)
            const direct = form.querySelector('[name="' + CSS.escape(key) + '"]:not([type="hidden"])');
            if (direct && !direct.hidden && direct.offsetParent !== null) return direct;

            // Special compound / custom widget mappings
            const map = {
                programId: '#ofiDrfMultiProgramTrigger',
                programIds: '#ofiDrfMultiProgramTrigger',
                courseType: '#ofiDrfCourseTypeMulti',
                courseTypes: '#ofiDrfCourseTypeMulti',
                courseIds: '#ofiDrfBatchList',
                distributeToOffice: '#ofiDrfDistributeWrap',
                documentLink: '#ofiDrfDocLink',
                drfTitle: '#ofiDrfTitle',
                originatorName: '#ofiDrfOriginator',
                descriptionReason: '#ofiDrfDescription',
                date: '#ofiDrfDate',
                docTypeId: '#ofiDrfDocTypeId',
                subTypeId: '#ofiDrfSubTypeId',
                collegeId: '#ofiDrfCollegeId',
                semesterId: '#ofiDrfSemesterId',
                schoolYearId: '#ofiDrfSchoolYearId',
                courseId: '#ofiDrfCourseId',
            };
            const baseKey = key.split('.')[0];
            if (map[key]) {
                const target = form.querySelector(map[key]);
                if (target && target.offsetParent !== null) return target;
            }
            if (map[baseKey]) {
                const target = form.querySelector(map[baseKey]);
                if (target && target.offsetParent !== null) return target;
            }
            // Bracketed array names like batchItems.0.originator -> batchItems[0][originator]
            if (key.indexOf('.') !== -1) {
                const parts = key.split('.');
                const bracketName = parts[0] + parts.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
                const arrEl = form.querySelector('[name="' + CSS.escape(bracketName) + '"]');
                if (arrEl && arrEl.offsetParent !== null) return arrEl;
            }
            return null;
        }

        const serverErrors = @json($errors->getMessages());
        const errorKeys = Object.keys(serverErrors || {});
        if (errorKeys.length > 0) {
            setTimeout(function () {
                let firstTarget = null;
                let unmappedCount = 0;
                errorKeys.forEach(function (k) {
                    const msgs = serverErrors[k];
                    const msg = Array.isArray(msgs) ? msgs[0] : String(msgs || '');
                    const target = resolveFieldElement(k);
                    if (target && attachFieldError(target, msg)) {
                        if (!firstTarget) firstTarget = target;
                    } else {
                        unmappedCount++;
                    }
                });
                const topBox = document.getElementById('ofiDrfTopErrors');
                if (topBox && firstTarget && unmappedCount === 0) {
                    topBox.style.display = 'none';
                }
                if (firstTarget) {
                    firstTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof firstTarget.focus === 'function') {
                        try { firstTarget.focus({ preventScroll: true }); } catch (_) {}
                    }
                }
            }, 120);
        }

        // Also highlight & scroll directly to the first invalid control on HTML5 submit validation
        let firstInvalidHandled = false;
        form.addEventListener('invalid', function (ev) {
            const el = ev.target;
            if (!el || el.type === 'hidden') return;
            attachFieldError(el, el.validationMessage || 'Please fill out this required field.');
            if (!firstInvalidHandled) {
                firstInvalidHandled = true;
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(function () { firstInvalidHandled = false; }, 250);
            }
        }, true);
    })();

    if (@json(!empty($templateSig))) {
        form.querySelectorAll('#ofiDrfSigBlock [data-sig-key]').forEach(function (input) {
            if (input.value.trim() !== '') input.dataset.autoFilled = '1';
        });
    }
})();
</script>
@include('pages.dcs.office.partials.drf-syllabi-context-script')
@if(! empty($prefill['duplicate_syllabi_lock']))
<script>
(function () {
    const dupLock = @json($prefill['duplicate_syllabi_lock']);
    function applyDupLock() {
        if (typeof window.__ofiApplyRecurringSyllabiLock === 'function') {
            window.__ofiApplyRecurringSyllabiLock(dupLock);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyDupLock);
    } else {
        applyDupLock();
    }
})();
</script>
@endif
@include('pages.dcs.office.partials.originator-autocomplete-script')
@include('pages.dcs.office.partials.drf-prepared-by-suggest-script')
@if(! ($isRecurring ?? false) && ($fromDcnId ?? 0) < 1)
<script>
(function () {
    const docs = @json($officeControlledDocsForRecurHint ?? []);
    const titleInput = document.getElementById('drfTitle');
    const hintBox = document.getElementById('ofiNewDrfRecurHint');
    if (!titleInput || !hintBox || !Array.isArray(docs) || !docs.length) return;

    const recurBaseUrl = @json(route('dcs.office.drf.create', ['mode' => 'recurring'], false));
    const STOP_WORDS = new Set(['the', 'of', 'for', 'and', 'in', 'to', 'a', 'an', 'on', 'at', 'by', 'with', 'from', 'as', 'new']);

    function normalizeBaseTitle(raw) {
        let s = String(raw || '').toLowerCase();
        // Strip school/academic/fiscal/calendar year tags & ranges (e.g. S/Y 2025-2026, FY 2025, 2024-2025, 2026)
        s = s.replace(/\b(?:s\s*\/?\s*y|a\s*\/?\s*y|f\s*\/?\s*y|c\s*\/?\s*y|school\s+year|academic\s+year|fiscal\s+year|calendar\s+year)\.?\s*(?:19|20)\d{2}(?:\s*[-–—\/]\s*(?:19|20)?\d{2})?\b/gi, ' ');
        s = s.replace(/\b(?:19|20)\d{2}\s*[-–—\/]\s*(?:19|20)?\d{2}\b/g, ' ');
        s = s.replace(/\b(?:19|20)\d{2}\b/g, ' ');
        // Strip semester / quarter markers
        s = s.replace(/\b(?:1st|2nd|3rd|4th|first|second|third|fourth)\s+(?:sem(?:ester)?|quarter|qtr)\b/gi, ' ');
        s = s.replace(/\b(?:midyear|mid-year|summer)\b/gi, ' ');
        // Normalize punctuation & whitespace
        s = s.replace(/[^a-z0-9]+/g, ' ').trim();
        return s;
    }

    function meaningfulTokens(normStr) {
        return normStr.split(' ').filter(function (w) {
            return w.length >= 2 && !STOP_WORDS.has(w);
        });
    }

    const indexed = docs.map(function (d) {
        const base = normalizeBaseTitle(d.title);
        return {
            request_id: d.request_id,
            doc_no: d.doc_no || '',
            title: d.title || '',
            revise_no: d.revise_no != null ? Number(d.revise_no) : 0,
            base: base,
            tokens: meaningfulTokens(base),
        };
    }).filter(function (d) { return d.base.length >= 4; });

    if (!indexed.length) return;

    function escHtml(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function buildRecurUrl(doc) {
        const u = new URL(recurBaseUrl, window.location.origin);
        u.searchParams.set('mode', 'recurring');
        if (doc.request_id) u.searchParams.set('recur_request_id', String(doc.request_id));
        if (doc.doc_no) u.searchParams.set('recur_doc_no', String(doc.doc_no));
        return u.pathname + u.search;
    }

    let dismissedSignature = '';
    let debounceTimer = null;

    function isSyllabiVisible() {
        const sylBlock = document.getElementById('ofiDrfSyllabiContextBlock');
        return !!(sylBlock && !sylBlock.hidden);
    }

    function findMatches(rawTitle) {
        const base = normalizeBaseTitle(rawTitle);
        if (base.length < 5) return [];
        const tokens = meaningfulTokens(base);
        if (tokens.length < 2) return [];
        const tokenSet = new Set(tokens);

        const scored = [];
        for (let i = 0; i < indexed.length; i++) {
            const item = indexed[i];
            if (item.base === base) {
                scored.push({ item: item, score: 100 });
                continue;
            }
            if (item.tokens.length < 2) continue;
            let overlap = 0;
            for (let j = 0; j < item.tokens.length; j++) {
                if (tokenSet.has(item.tokens[j])) overlap++;
            }
            const minLen = Math.min(tokens.length, item.tokens.length);
            const maxLen = Math.max(tokens.length, item.tokens.length);
            const ratioMin = overlap / minLen;
            const ratioMax = overlap / maxLen;
            if (overlap >= 2 && ratioMin >= 0.85 && ratioMax >= 0.7) {
                scored.push({ item: item, score: Math.round(ratioMax * 95) });
            }
        }
        scored.sort(function (a, b) { return b.score - a.score; });
        return scored.slice(0, 3).map(function (s) { return s.item; });
    }

    function evaluate() {
        if (isSyllabiVisible()) {
            hintBox.hidden = true;
            hintBox.innerHTML = '';
            return;
        }
        const raw = String(titleInput.value || '').trim();
        const matches = findMatches(raw);
        if (!matches.length) {
            hintBox.hidden = true;
            hintBox.innerHTML = '';
            return;
        }
        const sig = matches.map(function (m) { return m.request_id; }).join(',');
        if (dismissedSignature === sig) {
            hintBox.hidden = true;
            return;
        }

        const rowsHtml = matches.map(function (m) {
            const url = buildRecurUrl(m);
            const docNoBadge = m.doc_no
                ? '<span class="ofi-recur-hint-badge">' + escHtml(m.doc_no) + '</span>'
                : '';
            const revBadge = '<span class="ofi-recur-hint-rev">Rev ' + escHtml(m.revise_no) + '</span>';
            return ''
                + '<div class="ofi-recur-hint-item">'
                +   '<div class="ofi-recur-hint-meta">'
                +     '<span class="ofi-recur-hint-doc-title">' + escHtml(m.title) + '</span>'
                +     '<span class="ofi-recur-hint-pills">' + docNoBadge + revBadge + '</span>'
                +   '</div>'
                +   '<a href="' + escHtml(url) + '" class="ofi-recur-hint-switch">'
                +     '<i class="fa-solid fa-rotate" aria-hidden="true"></i> Switch to Recurring DRF'
                +   '</a>'
                + '</div>';
        }).join('');

        hintBox.innerHTML = ''
            + '<div class="ofi-recur-hint-head">'
            +   '<div class="ofi-recur-hint-title-wrap">'
            +     '<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>'
            +     '<div>'
            +       '<strong>Similar controlled document already exists</strong>'
            +       '<span>If this is a yearly or periodic update of an existing document, use Recurring DRF instead of New DRF.</span>'
            +     '</div>'
            +   '</div>'
            +   '<button type="button" class="ofi-recur-hint-dismiss" aria-label="Dismiss notice" title="Dismiss">&times;</button>'
            + '</div>'
            + '<div class="ofi-recur-hint-list">' + rowsHtml + '</div>';

        const dismissBtn = hintBox.querySelector('.ofi-recur-hint-dismiss');
        if (dismissBtn) {
            dismissBtn.addEventListener('click', function () {
                dismissedSignature = sig;
                hintBox.hidden = true;
            });
        }
        hintBox.hidden = false;
    }

    titleInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(evaluate, 180);
    });
    titleInput.addEventListener('blur', evaluate);
    if (titleInput.value.trim().length >= 5) {
        evaluate();
    }
})();
</script>
@endif
@if($isRecurring ?? false)
    @include('pages.dcs.office.partials.drf-recur-script')
@endif
