{{--
  DCS PARTIAL: Office Intake partial (dcn-docno-fields.blade.php)
  FILE: resources/views/pages/dcs/office/partials/dcn-docno-fields.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: DCN finder. The office types the current document number, title, and originator. Only the latest revision can be revised.
--}}
{{-- Confidential document finder: exact number + current title + originator. No result list. --}}
@php
    $finderNo = trim((string) old('finderDocumentNo', $initialFinderNo ?? $initialDocNo ?? ''));
    $finderTitle = trim((string) old('finderCurrentTitle', $initialFinderTitle ?? ''));
    $finderOriginator = trim((string) old('finderOriginator', $initialFinderOriginator ?? ''));
    $confirmed = old('documentNoConfirmed') === '1';
    $reviseNo = old('finderReviseNo', $initialReviseNo ?? '');
    $docType = old('finderDocType', $initialDocType ?? '');
    $storedNo = trim((string) old('documentNo', $confirmed ? $finderNo : ($initialDocNo ?? '')));
    $isNonOriginatingOld = old('finderIsNonOriginating', !empty($initialIsNonOriginating) ? '1' : '') === '1';
    $originalOfficesOld = trim((string) old('finderOriginalOffices', $initialOriginalOffices ?? ''));
    $nonOriginReasonOld = (string) old('nonOriginRevisionReason', $initialNonOriginReason ?? '');
@endphp
<section class="reg-card ofi-dcn-finder-card{{ $confirmed ? ' is-selected' : '' }}">
    <div class="reg-card-header">
        <span>Find the document to revise</span>
    </div>
    <div class="reg-card-body">
        <div class="ofi-finder-search-area" id="dcnFinderSearchArea" @if($confirmed) hidden @endif>
            <p class="ofi-hint ofi-dcn-finder-lead">Search by document number or document title, then select the matching controlled document from the suggestions. Only the latest revision of documents owned by or received in your office can be revised.</p>
            <div class="ofi-finder-search-anchor">
                <div class="ofi-finder-search-bar">
                    <div class="ofi-finder-search-input-wrap">
                        <i class="fa-solid fa-magnifying-glass ofi-finder-search-icon" aria-hidden="true"></i>
                        <input
                            type="text"
                            id="dcnFinderSearch"
                            class="ofi-finder-search-input"
                            value="{{ $finderNo !== '' ? $finderNo : $finderTitle }}"
                            placeholder="Search by document no. or document title…"
                            autocomplete="off"
                        >
                    </div>
                    <button type="button" class="reg-btn reg-btn-save" id="dcnDocNoFind">Search</button>
                </div>
                <div id="dcnDocNoSuggestions" class="ofi-suggest ofi-finder-suggestions" hidden></div>
            </div>
            <p id="dcnDocNoFindStatus" class="ofi-hint" role="status" @if(! $confirmed) hidden @endif>
                @if($confirmed)
                    Document selected{{ $docType !== '' ? ' · ' . $docType : '' }}{{ $reviseNo !== '' && $reviseNo !== null ? ' · Rev ' . $reviseNo : '' }}.
                @endif
            </p>
        </div>

        <div id="dcnSelectedDocument" class="ofi-dcn-selected ofi-recur-selected-card" @if(! $confirmed) hidden @endif>
            <div class="ofi-dcn-selected-head ofi-recur-selected-head">
                <div class="ofi-recur-selected-badge">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Selected document</span>
                    <span id="dcnSelectedRevBadge" class="ofi-rev-badge">{{ $reviseNo !== '' && $reviseNo !== null ? 'Rev ' . $reviseNo : 'Latest' }}</span>
                </div>
                <button type="button" class="ofi-dcn-reselect" id="dcnDocNoReselect">
                    <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Select a different document
                </button>
            </div>
            <div id="dcnSelectedDuplicate" class="ofi-blocked-card" role="alert" hidden>
                <div class="ofi-blocked-icon" aria-hidden="true">
                    <i class="fa-solid fa-ban"></i>
                </div>
                <div class="ofi-blocked-body">
                    <div class="ofi-blocked-head">
                        <span class="ofi-blocked-pill" id="dcnSelectedDuplicatePill">Pending Request</span>
                        <strong class="ofi-blocked-title" id="dcnSelectedDuplicateTitle">Cannot start a Document Change Notice</strong>
                    </div>
                    <p id="dcnSelectedDuplicateText" class="ofi-blocked-text"></p>
                    <div class="ofi-blocked-actions">
                        <a id="dcnSelectedDuplicateLink" class="ofi-blocked-btn" hidden href="#">
                            <span id="dcnSelectedDuplicateLinkLabel">Open existing request</span>
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="ofi-recur-selected-title-row">
                <span class="ofi-recur-meta-label">Document title</span>
                <div id="dcnSelectedTitle" class="ofi-recur-selected-title">{{ $finderTitle !== '' ? $finderTitle : '—' }}</div>
            </div>
            <dl class="ofi-dcn-selected-meta ofi-recur-selected-grid">
                <div class="ofi-recur-meta-cell">
                    <dt>Document no.</dt>
                    <dd id="dcnSelectedNo">{{ ($storedNo !== '' ? $storedNo : $finderNo) !== '' ? ($storedNo !== '' ? $storedNo : $finderNo) : '—' }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Originator</dt>
                    <dd id="dcnSelectedOriginator">{{ $finderOriginator !== '' ? $finderOriginator : '—' }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Type</dt>
                    <dd id="dcnSelectedType">{{ $docType !== '' ? $docType : '—' }}</dd>
                </div>
                <div class="ofi-recur-meta-cell">
                    <dt>Revision no.</dt>
                    <dd id="dcnSelectedRev">{{ $reviseNo !== '' && $reviseNo !== null ? 'Rev ' . $reviseNo . ' · Latest' : 'Latest' }}</dd>
                </div>
            </dl>

            <div id="dcnNonOriginReasonBox" class="ofi-non-origin-reason-box" @if(! ($confirmed && $isNonOriginatingOld)) hidden @endif>
                <div class="ofi-non-origin-reason-head">
                    <span class="ofi-non-origin-reason-icon" aria-hidden="true">
                        <i class="fa-solid fa-shield-halved"></i>
                    </span>
                    <div>
                        <div class="ofi-non-origin-reason-title">
                            Non-Originating Office Revision
                            <span class="ofi-non-origin-reason-pill">Document Controller Approval Required</span>
                        </div>
                        <p class="ofi-non-origin-reason-sub">
                            This document was originally created by <strong id="dcnNonOriginOfficeLabel">{{ $originalOfficesOld !== '' ? $originalOfficesOld : 'another office' }}</strong>.
                            Explain why your office is requesting this revision so the Document Controller can review and approve it.
                        </p>
                    </div>
                </div>
                <div class="reg-field" style="margin:0;">
                    <label for="dcnNonOriginRevisionReason">Reason for non-originating revision <span class="ofi-req">*</span></label>
                    <textarea
                        id="dcnNonOriginRevisionReason"
                        name="nonOriginRevisionReason"
                        rows="3"
                        maxlength="2000"
                        placeholder="e.g., Our office now handles this process / updating operational procedure as coordinated with the originating office…"
                        @if($confirmed && $isNonOriginatingOld) required @endif
                    >{{ $nonOriginReasonOld }}</textarea>
                </div>
            </div>
        </div>

        <input type="hidden" id="dcnFinderDocumentNo" name="finderDocumentNo" value="{{ $finderNo }}">
        <input type="hidden" id="dcnFinderCurrentTitle" name="finderCurrentTitle" value="{{ $finderTitle }}">
        <input type="hidden" id="dcnFinderOriginator" name="finderOriginator" value="{{ $finderOriginator }}">
        <input type="hidden" id="dcnFinderMasterlistId" name="finderMasterlistId" value="{{ old('finderMasterlistId', $initialMasterlistId ?? '') }}">
        <input type="hidden" id="dcnDocumentNo" name="documentNo" value="{{ $storedNo }}">
        <input type="hidden" id="dcnDocNoConfirmed" name="documentNoConfirmed" value="{{ $confirmed ? '1' : '' }}">
        <input type="hidden" id="dcnFinderReviseNo" name="finderReviseNo" value="{{ $reviseNo }}">
        <input type="hidden" id="dcnFinderDocType" name="finderDocType" value="{{ $docType }}">
        <input type="hidden" id="dcnFinderIsNonOriginating" name="finderIsNonOriginating" value="{{ $isNonOriginatingOld ? '1' : '' }}">
        <input type="hidden" id="dcnFinderOriginalOffices" name="finderOriginalOffices" value="{{ $originalOfficesOld }}">
    </div>
</section>
