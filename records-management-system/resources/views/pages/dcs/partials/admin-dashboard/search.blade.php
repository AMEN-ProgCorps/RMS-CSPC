{{--
  DCS PARTIAL: Admin dashboard document search & detail/checklist modal
  FILE: resources/views/pages/dcs/partials/admin-dashboard/search.blade.php
--}}
<section class="dash-search-section" x-data="dcsDashboardSearch()" @keydown.escape.window="detailModal ? closeDetailModal() : close()">
    <div class="section-header">
        <h2>Search Documents</h2>
        <span class="section-subtitle">Find by document no., title, or keywords</span>
    </div>

    <div class="dash-search-card" :class="{ 'has-results': open && query.trim().length > 0 }">
        <div class="dash-search-bar">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input
                type="text"
                class="dash-search-input"
                x-model="query"
                @input="search()"
                @focus="onFocus()"
                placeholder="Search by document no., title, or keywords..."
                autocomplete="off"
                aria-label="Search documents"
            >
            <span class="dash-search-hint" x-show="query.trim().length === 1" x-cloak>Type at least 2 characters</span>
            <button type="button" class="dash-search-clear" x-show="query.length > 0" x-cloak @click="clear()">
                Clear
            </button>
        </div>

        <div class="dash-search-results" x-show="open && query.trim().length > 0" x-cloak>
            <div class="dash-search-results-head">
                <div>
                    <span x-show="loading">Searching...</span>
                    <span x-show="!loading && searchError">Search took too long or failed</span>
                    <span x-show="!loading && !searchError && results.length > 0" x-text="results.length + (results.length === 1 ? ' document found' : ' documents found')"></span>
                    <span x-show="!loading && !searchError && results.length === 0">No matching documents</span>
                </div>
                <span class="dash-search-head-tip" x-show="!loading && !searchError && results.length > 0">
                    Click a document to view details &amp; revisions
                </span>
            </div>

            <template x-if="loading && results.length === 0">
                <div class="dash-search-list" aria-hidden="true">
                    @for($sg = 0; $sg < 4; $sg++)
                        <div class="dash-search-item" style="pointer-events:none;">
                            <div class="dash-search-row">
                                <div class="dash-search-item-main" style="display:flex;flex-direction:column;gap:8px;width:100%;">
                                    <div class="dash-search-title-line" style="display:flex;align-items:center;gap:8px;">
                                        <span class="ofi-ghost-bar" style="width:96px;height:20px;border-radius:6px;"></span>
                                        <span class="ofi-ghost-bar" style="width:46px;height:20px;border-radius:999px;"></span>
                                        <span class="ofi-ghost-bar" style="width:{{ $sg % 2 === 0 ? '48%' : '36%' }};height:14px;"></span>
                                    </div>
                                    <div class="dash-search-sub-line">
                                        <span class="ofi-ghost-bar" style="width:{{ $sg % 2 === 0 ? '130px' : '92px' }};height:18px;border-radius:6px;"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endfor
                </div>
            </template>

            <template x-if="!loading && searchError && results.length === 0">
                <div class="dash-search-state">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <span>Could not load search results.</span>
                    <button type="button" class="dash-search-clear" @click="search(true)">Retry</button>
                </div>
            </template>

            <template x-if="!loading && !searchError && results.length === 0">
                <div class="dash-search-state">
                    <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                    <span x-text="query.trim().length < 2 ? 'Type at least 2 characters to search.' : 'No documents matched your search.'"></span>
                </div>
            </template>

            <template x-if="results.length > 0">
                <div class="dash-search-list" :class="{ 'is-refreshing': loading }">
                    <template x-for="doc in (results || [])" :key="doc.masterlist_id">
                        <article class="dash-search-item dash-search-item-clickable" @click="openDetail(doc)" role="button" tabindex="0" @keydown.enter.prevent="openDetail(doc)">
                            <div class="dash-search-row">
                                <div class="dash-search-item-main">
                                    <div class="dash-search-title-line">
                                        <code class="dash-search-docno" x-text="doc.doc_no || 'No number'"></code>
                                        <span
                                            class="dash-search-rev-pill"
                                            :class="{
                                                'is-obsolete': doc.revision_status === 'obsolete',
                                                'is-superseded': doc.revision_status === 'superseded'
                                            }"
                                            x-text="'Rev ' + (doc.revise_no ?? 0) + (doc.revision_status === 'obsolete' ? ' · Obsolete' : (doc.revision_status === 'superseded' ? ' · Superseded' : ''))"
                                        ></span>
                                        <h3 class="dash-search-title" x-text="doc.doc_title || 'Untitled'"></h3>
                                    </div>
                                    <div class="dash-search-sub-line" x-show="doc.type_name || doc.sub_type_name || doc.originator">
                                        <span class="dash-search-type-chip" x-show="doc.type_name || doc.sub_type_name">
                                            <span x-text="doc.type_name || ''"></span>
                                            <template x-if="doc.type_name && doc.sub_type_name">
                                                <span class="dash-search-type-sep">›</span>
                                            </template>
                                            <span x-text="doc.sub_type_name || ''"></span>
                                        </span>
                                        <span class="dash-search-originator" x-show="doc.originator" x-text="doc.originator"></span>
                                    </div>
                                </div>
                                <i class="fa-solid fa-chevron-right dash-search-chevron" aria-hidden="true"></i>
                            </div>
                        </article>
                    </template>
                </div>
            </template>
        </div>
    </div>

    <template x-teleport="body">
        <div
            class="dash-cl-overlay dash-detail-overlay"
            x-show="detailModal"
            x-cloak
            @click.self="closeDetailModal()"
            style="display:none;"
            :style="detailModal ? 'display:flex' : 'display:none'"
        >
            <div class="dash-detail-modal" @click.stop role="dialog" aria-modal="true">
                <div class="dash-cl-modal-head">
                    <div class="dash-cl-modal-head-text">
                        <div class="dash-cl-modal-eyebrow">
                            <span class="dash-cl-modal-kicker">
                                <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                                Document Detail
                            </span>
                            <template x-if="detailDoc?.type_name || detailDoc?.sub_type_name">
                                <span class="dash-cl-modal-type-badge">
                                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                                    <span x-text="detailDoc?.type_name || 'Document'"></span>
                                    <template x-if="detailDoc?.sub_type_name">
                                        <span class="dash-cl-modal-type-sep">
                                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                            <span x-text="detailDoc.sub_type_name"></span>
                                        </span>
                                    </template>
                                </span>
                            </template>
                        </div>
                        <h3 x-text="detailDoc?.doc_title || 'Untitled'"></h3>
                        <div class="dash-cl-modal-meta">
                            <span class="dash-cl-modal-doc-pill" x-show="detailDoc?.doc_no">
                                <i class="fa-solid fa-hashtag" aria-hidden="true"></i>
                                <span x-text="detailDoc?.doc_no"></span>
                            </span>
                            <template x-if="revisions.find(r => r.request_id === activeRequestId) || detailDoc">
                                <span
                                    class="dash-cl-modal-rev-pill"
                                    :class="{
                                        'is-latest': !(revisions.find(r => r.request_id === activeRequestId)?.revision_status || detailDoc?.revision_status) || (revisions.find(r => r.request_id === activeRequestId)?.revision_status || detailDoc?.revision_status) === 'latest',
                                        'is-superseded': (revisions.find(r => r.request_id === activeRequestId)?.revision_status || detailDoc?.revision_status) === 'superseded',
                                        'is-obsolete': (revisions.find(r => r.request_id === activeRequestId)?.revision_status || detailDoc?.revision_status) === 'obsolete'
                                    }"
                                >
                                    <span class="dash-cl-modal-rev-dot"></span>
                                    <span x-text="'Rev ' + ((revisions.find(r => r.request_id === activeRequestId)?.revise_no) ?? (detailDoc?.revise_no ?? 0))"></span>
                                    <span class="dash-cl-modal-rev-sep">·</span>
                                    <span x-text="(() => { const s = revisions.find(r => r.request_id === activeRequestId)?.revision_status || detailDoc?.revision_status; return s === 'obsolete' ? 'Obsolete' : (s === 'superseded' ? 'Superseded' : 'Latest'); })()"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                    <button type="button" class="dash-cl-modal-close" @click="closeDetailModal()" aria-label="Close">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="dash-detail-body">
                    <div class="dash-detail-main">
                        <div class="dash-detail-checklist-tabs" role="tablist">
                            <template x-for="cl in (detailChecklistOptions() || [])" :key="cl.key">
                                <button
                                    type="button"
                                    role="tab"
                                    class="dash-cl-btn"
                                    :class="{ 'is-active': activeChecklistKey === cl.key }"
                                    :aria-selected="activeChecklistKey === cl.key ? 'true' : 'false'"
                                    @click="loadChecklist(cl.key)"
                                >
                                    <i
                                        class="fa-solid"
                                        :class="{
                                            'fa-file-signature': cl.key === 'drf',
                                            'fa-file-pen': cl.key === 'dcn',
                                            'fa-list-check': cl.key === 'masterlist',
                                            'fa-circle-check': cl.key === 'approval',
                                            'fa-share-nodes': cl.key === 'distribution',
                                            'fa-box-archive': cl.key === 'retrieval',
                                            'fa-file-pdf': cl.key === 'file'
                                        }"
                                        aria-hidden="true"
                                    ></i>
                                    <span x-text="cl.label"></span>
                                </button>
                            </template>
                        </div>

                        <div class="dash-detail-preview">
                            <template x-if="checklistLoading">
                                <div class="dash-cl-body" style="display:flex;flex-direction:column;gap:14px;" aria-hidden="true">
                                    <div style="border:1px solid rgba(148,163,184,0.18);border-radius:10px;padding:14px 16px;display:grid;grid-template-columns:1fr 1fr;gap:14px 20px;">
                                        @for($fg = 0; $fg < 4; $fg++)
                                            <div style="display:flex;flex-direction:column;gap:6px;">
                                                <span class="ofi-ghost-bar" style="width:78px;height:10px;"></span>
                                                <span class="ofi-ghost-bar" style="width:{{ $fg % 2 === 0 ? '110px' : '96px' }};height:14px;"></span>
                                            </div>
                                        @endfor
                                        <div style="grid-column:1 / -1;padding-top:10px;border-top:1px solid rgba(148,163,184,0.14);display:flex;flex-direction:column;gap:8px;">
                                            <span class="ofi-ghost-bar" style="width:136px;height:10px;"></span>
                                            <span class="ofi-ghost-bar" style="width:64%;height:14px;"></span>
                                        </div>
                                    </div>
                                    <div style="border:1px solid rgba(148,163,184,0.18);border-radius:10px;overflow:hidden;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border-bottom:1px solid rgba(148,163,184,0.14);">
                                            <span class="ofi-ghost-bar" style="width:82px;height:12px;"></span>
                                            <span class="ofi-ghost-bar" style="width:58px;height:18px;border-radius:999px;"></span>
                                        </div>
                                        <div style="padding:12px 14px;display:flex;flex-direction:column;gap:10px;">
                                            <span class="ofi-ghost-bar" style="width:56%;height:13px;"></span>
                                            <span class="ofi-ghost-bar" style="width:42%;height:13px;"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <template x-if="!checklistLoading && checklistPreview">
                                <div class="dash-cl-body">
                                    <template x-if="activeChecklistKey === 'file' && checklistPreview && checklistPreview.preview_url">
                                        <div class="dash-file-preview">
                                            <div class="dash-file-preview-bar">
                                                <span class="dash-file-preview-title">
                                                    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                                    Scanned Document Preview
                                                </span>
                                                <a
                                                    class="dash-file-preview-open"
                                                    :href="checklistPreview.preview_url"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                                    Open PDF
                                                </a>
                                            </div>
                                            <iframe
                                                class="dash-file-preview-frame"
                                                :src="checklistPreview.preview_url"
                                                title="Document scan preview"
                                            ></iframe>
                                        </div>
                                    </template>

                                    <template x-if="activeChecklistKey === 'file' && checklistPreview && checklistPreview.can_verify">
                                        <div class="dash-file-verify">
                                            <div class="dash-file-verify-left">
                                                <span class="dash-file-verify-label">
                                                    <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                                                    File Integrity
                                                </span>
                                                <button
                                                    type="button"
                                                    class="dash-file-verify-btn"
                                                    :disabled="fileVerifyLoading"
                                                    @click="verifyFileChecksum()"
                                                >
                                                    <i class="fa-solid" :class="fileVerifyLoading ? 'fa-spinner fa-spin' : 'fa-fingerprint'" aria-hidden="true"></i>
                                                    <span x-text="fileVerifyLoading ? 'Verifying…' : 'Verify checksum'"></span>
                                                </button>
                                            </div>
                                            <p
                                                class="dash-file-verify-msg"
                                                :class="{
                                                    'is-ok': fileVerifyState === 'match',
                                                    'is-bad': fileVerifyState === 'mismatch' || fileVerifyState === 'missing'
                                                }"
                                                x-show="fileVerifyMessage"
                                                x-text="fileVerifyMessage"
                                            ></p>
                                        </div>
                                    </template>

                                    <template x-if="checklistPreview.fields && checklistPreview.fields.length">
                                        <div class="dash-cl-spec-sheet">
                                            <template
                                                x-for="field in ((checklistPreview && Array.isArray(checklistPreview.fields)) ? checklistPreview.fields : []).filter(f => !((detailDoc?.type_name && /^document\s*type$/i.test(String(f.label || '').trim())) || (detailDoc?.sub_type_name && /^sub[\s-]*type$/i.test(String(f.label || '').trim()))))"
                                                :key="field.label"
                                            >
                                                <div
                                                    class="dash-cl-spec-item"
                                                    :class="{
                                                        'is-wide': /justification|purpose|remark|title|message|reason|description|note|file|path|hash|checksum|approv|signator|originator/i.test(field.label || '') || String(field.value || '').length > 44,
                                                        'is-callout': /justification|purpose|remark|reason/i.test(field.label || '') && field.value && String(field.value).trim() !== '—' && String(field.value).trim() !== '-',
                                                        'is-empty': !field.value || String(field.value).trim() === '—' || String(field.value).trim() === '-'
                                                    }"
                                                >
                                                    <span class="dash-cl-field-label" x-text="field.label"></span>
                                                    <span class="dash-cl-field-value" x-text="(!field.value || String(field.value).trim() === '—' || String(field.value).trim() === '-') ? 'Not recorded' : field.value"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <template x-for="(section, idx) in (checklistPreview.sections || [])" :key="idx">
                                        <div class="dash-cl-section">
                                            <div class="dash-cl-section-head">
                                                <h4>
                                                    <i
                                                        class="fa-solid"
                                                        :class="section.revisions ? 'fa-clock-rotate-left' : (section.offices ? 'fa-building-user' : 'fa-layer-group')"
                                                        aria-hidden="true"
                                                    ></i>
                                                    <span x-text="section.heading"></span>
                                                </h4>
                                                <div class="dash-cl-section-badges">
                                                    <span
                                                        class="dash-cl-section-count"
                                                        x-show="section.offices && section.offices.length"
                                                        x-text="(section.offices ? section.offices.length : 0) + ((section.offices && section.offices.length === 1) ? ' office' : ' offices')"
                                                    ></span>
                                                    <span
                                                        class="dash-cl-section-count is-subtle"
                                                        x-show="section.with_copies && section.offices && section.offices.length"
                                                        x-text="((section.offices || []).reduce((sum, o) => sum + (Number(o.copies) || 0), 0)) + ' total copies'"
                                                    ></span>
                                                    <span
                                                        class="dash-cl-section-count"
                                                        x-show="section.revisions && section.revisions.length"
                                                        x-text="(section.revisions ? section.revisions.length : 0) + ((section.revisions && section.revisions.length === 1) ? ' entry' : ' entries')"
                                                    ></span>
                                                </div>
                                            </div>
                                            <template x-if="section.offices && section.offices.length">
                                                <div class="dash-cl-office-wrap" :class="{ 'has-copies': section.with_copies }">
                                                    <table class="dash-cl-office-table">
                                                        <thead>
                                                            <tr>
                                                                <th class="dash-cl-office-col-name">Office / Unit</th>
                                                                <th class="dash-cl-office-col-copies" x-show="section.with_copies">Copies</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <template x-for="(office, officeIdx) in (visibleSectionOffices(section) || [])" :key="officeIdx">
                                                                <tr>
                                                                    <td class="dash-cl-office-col-name" x-text="office.office"></td>
                                                                    <td class="dash-cl-office-col-copies" x-show="section.with_copies">
                                                                        <span class="dash-cl-copies-pill" x-text="office.copies"></span>
                                                                    </td>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>
                                                    <button
                                                        type="button"
                                                        class="dash-cl-office-more"
                                                        x-show="sectionOfficesNeedMore(section)"
                                                        @click="toggleSectionOffices(section)"
                                                        x-text="officeListExpanded[section.heading] ? 'Show fewer offices' : ('Show ' + (section.offices.length - 4) + ' more offices')"
                                                    ></button>
                                                </div>
                                            </template>
                                            <template x-if="section.items">
                                                <ul class="dash-cl-list">
                                                    <template x-for="item in (Array.isArray(section.items) ? section.items : [])" :key="item">
                                                        <li x-text="item"></li>
                                                    </template>
                                                </ul>
                                            </template>
                                            <template x-if="section.revisions">
                                                <div class="dash-cl-revisions">
                                                    <template x-for="(rev, revIdx) in (Array.isArray(section.revisions) ? section.revisions : [])" :key="revIdx">
                                                        <div class="dash-cl-rev-card">
                                                            <div class="dash-cl-rev-card-top">
                                                                <div class="dash-cl-rev-title">
                                                                    <strong x-text="rev.document_no"></strong>
                                                                    <span x-text="rev.title"></span>
                                                                </div>
                                                                <div class="dash-cl-rev-meta">
                                                                    <span class="dash-cl-rev-pill" x-text="'Rev ' + rev.revision_no"></span>
                                                                    <span class="dash-cl-rev-date-tag">
                                                                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                                                        <span x-text="rev.effectivity_date_label || rev.effectivity_date"></span>
                                                                    </span>
                                                                </div>
                                                            </div>
                                                            <div class="dash-cl-rev-purpose">
                                                                <span class="dash-cl-rev-purpose-label">Justification</span>
                                                                <p x-text="(rev.brief_purpose && rev.brief_purpose !== '—') ? rev.brief_purpose : 'Not recorded'"></p>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    <aside class="dash-detail-revisions">
                        <div class="dash-detail-rev-head">
                            <h4>
                                <i class="fa-solid fa-code-branch" aria-hidden="true"></i>
                                Revisions
                            </h4>
                            <span class="dash-detail-rev-count" x-show="!revisionsLoading && revisions.length > 0" x-text="revisions.length"></span>
                        </div>
                        <template x-if="revisionsLoading">
                            <div class="dash-detail-rev-timeline" aria-hidden="true">
                                @for($rvg = 0; $rvg < 4; $rvg++)
                                    <div class="dash-detail-rev-btn" style="pointer-events:none;">
                                        <span class="dash-detail-rev-node" aria-hidden="true"></span>
                                        <div class="dash-detail-rev-card-inner" style="width:100%;display:flex;flex-direction:column;gap:8px;">
                                            <div class="dash-detail-rev-row">
                                                <span class="ofi-ghost-bar" style="width:42px;height:13px;"></span>
                                                <span class="ofi-ghost-bar" style="width:62px;height:18px;border-radius:999px;"></span>
                                            </div>
                                            <span class="ofi-ghost-bar" style="width:88px;height:11px;"></span>
                                        </div>
                                    </div>
                                @endfor
                            </div>
                        </template>
                        <template x-if="!revisionsLoading && revisions.length === 0">
                            <p class="dash-detail-rev-empty">No other revisions</p>
                        </template>
                        <template x-if="!revisionsLoading && revisions.length > 0">
                            <div class="dash-detail-rev-timeline">
                                <template x-for="rev in (revisions || [])" :key="rev.request_id">
                                    <button
                                        type="button"
                                        class="dash-detail-rev-btn"
                                        :class="{
                                            'is-active': activeRequestId === rev.request_id,
                                            'is-latest': !rev.revision_status || rev.revision_status === 'latest',
                                            'is-superseded': rev.revision_status === 'superseded',
                                            'is-obsolete': rev.revision_status === 'obsolete'
                                        }"
                                        @click="selectRevision(rev)"
                                    >
                                        <span class="dash-detail-rev-node" aria-hidden="true"></span>
                                        <div class="dash-detail-rev-card-inner">
                                            <div class="dash-detail-rev-row">
                                                <span class="dash-detail-rev-no" x-text="'Rev ' + rev.revise_no"></span>
                                                <span
                                                    class="dash-detail-rev-status"
                                                    :class="{
                                                        'is-latest': !rev.revision_status || rev.revision_status === 'latest',
                                                        'is-superseded': rev.revision_status === 'superseded',
                                                        'is-obsolete': rev.revision_status === 'obsolete'
                                                    }"
                                                    x-text="rev.revision_status === 'obsolete' ? 'Obsolete' : (rev.revision_status === 'superseded' ? 'Superseded' : 'Latest')"
                                                ></span>
                                            </div>
                                            <span class="dash-detail-rev-date">
                                                <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                                <span x-text="rev.effectivity_date_label || rev.effectivity_date || '—'"></span>
                                            </span>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </template>
                    </aside>
                </div>

                <div class="dash-cl-modal-foot">
                    <div class="dash-cl-foot-actions">
                        <a class="dash-cl-action-btn" :href="checklistInventoryUrl" x-show="checklistInventoryUrl">
                            <i class="fa-solid fa-database" aria-hidden="true"></i>
                            <span>Open in Database</span>
                        </a>
                        <a class="dash-cl-action-btn" :href="checklistEditUrl" x-show="checklistEditUrl">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                            <span>Edit Document</span>
                        </a>
                        <a class="dash-cl-action-btn" :href="checklistStampUrl" x-show="checklistStampUrl">
                            <i class="fa-solid fa-stamp" aria-hidden="true"></i>
                            <span>Stamp</span>
                        </a>
                    </div>
                    <button type="button" class="dash-cl-close-btn" @click="closeDetailModal()">Close</button>
                </div>
            </div>
        </div>
    </template>
</section>
