{{--
  DCS PARTIAL: Office Intake partial (drf-recur-fields.blade.php)
  FILE: resources/views/pages/dcs/office/partials/drf-recur-fields.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: DRF recurring finder. Same confidential match as DCN / admin Recur:
document number + current title + originator. Only the latest revision can be recurred.
--}}
@php
    $finderNo = trim((string) old('finderDocumentNo', $initialFinderNo ?? ''));
    $finderTitle = trim((string) old('finderCurrentTitle', $initialFinderTitle ?? ''));
    $finderOriginator = trim((string) old('finderOriginator', $initialFinderOriginator ?? ''));
    $confirmed = old('documentNoConfirmed') === '1' || ! empty($initialConfirmed);
    $reviseNo = old('finderReviseNo', $initialReviseNo ?? '');
    $docType = old('finderDocType', $initialDocType ?? '');
    $storedNo = trim((string) old('documentNo', $confirmed ? $finderNo : ''));
@endphp
<section class="reg-card ofi-dcn-finder-card ofi-drf-recur-finder{{ $confirmed ? ' is-selected' : '' }}">
    <div class="reg-card-header">
        <span>Find the document to recur</span>
    </div>
    <div class="reg-card-body">
        <div class="ofi-finder-search-area" id="drfFinderSearchArea" @if($confirmed) hidden @endif>
            <p class="ofi-hint ofi-dcn-finder-lead">Search by document number or document title, then select the matching controlled document from the suggestions. Only the latest revision can be recurred.</p>
            <div class="ofi-finder-search-anchor">
                <div class="ofi-finder-search-bar">
                    <div class="ofi-finder-search-input-wrap">
                        <i class="fa-solid fa-magnifying-glass ofi-finder-search-icon" aria-hidden="true"></i>
                        <input
                            type="text"
                            id="drfFinderSearch"
                            class="ofi-finder-search-input"
                            value="{{ $finderNo !== '' ? $finderNo : $finderTitle }}"
                            placeholder="Search by document no. or document title…"
                            autocomplete="off"
                        >
                    </div>
                    <button type="button" class="reg-btn reg-btn-save" id="drfDocNoFind">Search</button>
                </div>
                <div id="drfDocNoSuggestions" class="ofi-suggest ofi-finder-suggestions" hidden></div>
            </div>
            <p id="drfDocNoFindStatus" class="ofi-hint" role="status" @if(! $confirmed) hidden @endif>
                @if($confirmed)
                    Document selected{{ $docType !== '' ? ' · ' . $docType : '' }}{{ $reviseNo !== '' && $reviseNo !== null ? ' · Rev ' . $reviseNo : '' }}.
                @endif
            </p>
        </div>

        <div id="drfSelectedDocument" class="ofi-dcn-selected ofi-recur-selected-card" @if(! $confirmed) hidden @endif>
            <div class="ofi-dcn-selected-head ofi-recur-selected-head">
                <div class="ofi-recur-selected-badge">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Selected document</span>
                    <span id="drfSelectedRevBadge" class="ofi-rev-badge">{{ $reviseNo !== '' && $reviseNo !== null ? 'Rev ' . $reviseNo : 'Latest' }}</span>
                </div>
                <button type="button" class="ofi-dcn-reselect" id="drfDocNoReselect">
                    <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Select a different document
                </button>
            </div>
            <div id="drfSelectedDuplicate" class="ofi-blocked-card ofi-recur-blocked" role="alert" hidden>
                <div class="ofi-blocked-icon" aria-hidden="true">
                    <i class="fa-solid fa-ban"></i>
                </div>
                <div class="ofi-blocked-body">
                    <div class="ofi-blocked-head">
                        <span class="ofi-blocked-pill" id="drfSelectedDuplicatePill">Pending Request</span>
                        <strong class="ofi-blocked-title">Cannot start another Recurring DRF</strong>
                    </div>
                    <p id="drfSelectedDuplicateText" class="ofi-blocked-text"></p>
                    <div class="ofi-blocked-actions">
                        <a id="drfSelectedDuplicateLink" class="ofi-blocked-btn" hidden href="#">
                            <span id="drfSelectedDuplicateLinkLabel">Open Recurring DRF</span>
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="ofi-recur-selected-title-row">
                <span class="ofi-recur-meta-label">Document title</span>
                <div id="drfSelectedTitle" class="ofi-recur-selected-title">{{ $finderTitle !== '' ? $finderTitle : '—' }}</div>
            </div>
            <dl class="ofi-dcn-selected-meta ofi-recur-selected-grid">
                <div class="ofi-recur-meta-cell">
                    <dt>Document no.</dt>
                    <dd id="drfSelectedNo">{{ $storedNo !== '' ? $storedNo : $finderNo }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Originator</dt>
                    <dd id="drfSelectedOriginator">{{ $finderOriginator !== '' ? $finderOriginator : '—' }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Type</dt>
                    <dd id="drfSelectedType">{{ $docType !== '' ? $docType : '—' }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Revision no.</dt>
                    <dd id="drfSelectedRev">{{ $reviseNo !== '' && $reviseNo !== null ? 'Rev ' . $reviseNo . ' · Latest' : 'Latest' }}</dd>
                </div>
            </dl>
        </div>

        <input type="hidden" id="drfFinderDocumentNo" name="finderDocumentNo" value="{{ $finderNo }}">
        <input type="hidden" id="drfFinderCurrentTitle" name="finderCurrentTitle" value="{{ $finderTitle }}">
        <input type="hidden" id="drfFinderOriginator" name="finderOriginator" value="{{ $finderOriginator }}">
        <input type="hidden" id="drfDocumentNo" name="documentNo" value="{{ $storedNo }}">
        <input type="hidden" id="drfDocNoConfirmed" name="documentNoConfirmed" value="{{ $confirmed ? '1' : '' }}">
        <input type="hidden" id="drfFinderReviseNo" name="finderReviseNo" value="{{ $reviseNo }}">
        <input type="hidden" id="drfFinderDocType" name="finderDocType" value="{{ $docType }}">
        <input type="hidden" id="drfFinderMasterlistId" name="finderMasterlistId" value="{{ old('finderMasterlistId', $initialMasterlistId ?? '') }}">
        <input type="hidden" id="drfFinderRequestId" name="finderRequestId" value="{{ old('finderRequestId', $initialRequestId ?? '') }}">
        <input type="hidden" name="drfMode" value="recurring">
    </div>
</section>
