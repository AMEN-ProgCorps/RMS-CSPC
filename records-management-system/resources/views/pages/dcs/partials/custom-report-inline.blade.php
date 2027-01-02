@php
    $activeFilterCount = 0;
    if ($originator !== '') $activeFilterCount++;
    if ($sourceUnit !== '') $activeFilterCount++;
    if ($revisionStatus !== 'latest') $activeFilterCount++;
    if ($period === 'custom') $activeFilterCount++;
@endphp
<section
    class="rpt-results rpt-others-custom-shell"
    x-data="{
        previewMode: false,
        loadingPreview: false,
        exporting: '',
        title: 'DOCUMENT MASTERLIST',
        docCode: 'CSPC-F-DCC-03',
        asOfLabel: @js(now('Asia/Manila')->format('F j, Y')),
        effectivityDate: 'January 2025',
        revNo: '4',
        paperSize: 'a4',
        orientation: 'landscape',
        includeRevisions: true,
        docTypes: [],
        columns: [0, 2, 3, 4, 5, 6, 8, 10],
        error: '',
        previewData: null,
        catalog: @js($customReportCatalog),
        toggleDocType(slug) {
            if (!slug) {
                this.docTypes = [];
            } else if (this.docTypes.includes(slug)) {
                this.docTypes = this.docTypes.filter(s => s !== slug);
            } else {
                this.docTypes = [...this.docTypes, slug];
            }
            if (this.previewMode) {
                this.showPreview();
            }
        },
        isDocTypeChecked(box) {
            if (this.docTypes.length === 0) return true;
            if (box === 'internal') return this.docTypes.includes('internal_docs') || this.docTypes.includes('internal_forms');
            if (box === 'external') return this.docTypes.includes('external_docs');
            if (box === 'forms') return this.docTypes.includes('forms');
            if (box === 'logbooks') return this.docTypes.includes('logbooks');
            return false;
        },
        toggleCol(idx) {
            idx = Number(idx);
            this.error = '';
            if (this.columns.includes(idx)) {
                this.columns = this.columns.filter(c => c !== idx);
            } else {
                this.columns = [...this.columns, idx].sort((a, b) => a - b);
            }
        },
        setPreset(preset) {
            this.error = '';
            if (preset === 'all') {
                this.columns = this.catalog.headers.map((_, i) => i);
            } else if (preset === 'none') {
                this.columns = [];
            } else {
                this.columns = [0, 2, 3, 4, 5, 6, 8, 10];
            }
        },
        groupAllChecked(grpName) {
            const cols = this.catalog.groups[grpName] || [];
            return cols.length > 0 && cols.every(c => this.columns.includes(c));
        },
        toggleGroup(grpName) {
            this.error = '';
            const cols = this.catalog.groups[grpName] || [];
            if (this.groupAllChecked(grpName)) {
                this.columns = this.columns.filter(c => !cols.includes(c));
            } else {
                const merged = new Set([...this.columns, ...cols]);
                this.columns = Array.from(merged).sort((a, b) => a - b);
            }
        },
        configPayload() {
            return {
                title: this.title,
                docCode: this.docCode,
                asOfLabel: this.asOfLabel,
                effectivityDate: this.effectivityDate,
                revNo: this.revNo,
                paperSize: this.paperSize,
                orientation: this.orientation,
                includeRevisions: this.includeRevisions,
                docTypes: this.docTypes,
                columns: this.columns,
            };
        },
        async showPreview() {
            if (this.columns.length === 0) {
                this.error = 'Select at least one column to preview the report.';
                return;
            }
            this.error = '';
            this.previewMode = true;
            this.loadingPreview = true;
            try {
                const res = await $wire.loadCustomReportPreview(this.configPayload());
                if (res && res.error) {
                    this.error = res.error;
                    this.previewMode = false;
                } else {
                    this.previewData = res;
                }
            } catch (e) {
                this.error = 'Could not load preview. Please try again.';
                this.previewMode = false;
            } finally {
                this.loadingPreview = false;
            }
        },
        async runExport(format) {
            if (this.columns.length === 0) {
                this.error = 'Select at least one column to generate the report.';
                return;
            }
            this.error = '';
            this.exporting = format;
            try {
                await $wire.exportCustomReport(format, this.configPayload());
            } finally {
                this.exporting = '';
            }
        },
        paperLabel() {
            const map = { a4: 'A4 (8.27 × 11.69 in)', short: 'Short / Letter (8.5 × 11 in)', long: 'Long / Folio (8.5 × 13 in)', legal: 'Legal (8.5 × 14 in)' };
            return map[this.paperSize] || 'A4';
        }
    }"
>
    <div class="rpt-results-head">
        <div class="rpt-results-meta">
            <h3>Custom Report</h3>
            <span class="rpt-results-count">
                {{ $periodWindow['label'] }} · Select the exact columns to preview and export as PDF or Excel.
            </span>
        </div>
        <div class="rpt-results-actions">
            <div class="db-crpt-step-tabs" role="tablist">
                <button type="button" :class="{ 'is-active': !previewMode }" @click="previewMode = false">
                    <i class="fa-solid fa-sliders" aria-hidden="true"></i> Columns
                </button>
                <button type="button" :class="{ 'is-active': previewMode }" @click="showPreview()">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview
                </button>
            </div>
            <button type="button" class="rpt-btn rpt-btn-outline {{ $activeFilterCount > 0 ? 'has-active-filters' : '' }}" wire:click="openFilters" x-on:click.prevent="$wire.openFilters()">
                <i class="fa-solid fa-sliders"></i> Filter
                @if($activeFilterCount > 0)
                    <span class="rpt-filter-count-badge">{{ $activeFilterCount }}</span>
                @endif
            </button>
            <div class="rpt-export-wrap" :class="{ open: open }" x-data="{ open: false }" @click.outside="open = false">
                <button class="rpt-btn rpt-btn-primary" type="button" @click="open = !open" :disabled="exporting !== ''">
                    <i class="fa-solid fa-download"></i>
                    <span x-text="exporting !== '' ? 'Generating…' : 'Export'">Export</span>
                    <i class="fa-solid fa-chevron-down rpt-chevron"></i>
                </button>
                <div class="rpt-export-menu" :class="{ open: open }">
                    <button type="button" class="rpt-export-item" @click="open = false; runExport('pdf')">
                        <i class="fa-solid fa-file-pdf"></i>
                        <span>Export as PDF</span>
                    </button>
                    <button type="button" class="rpt-export-item" @click="open = false; runExport('excel')">
                        <i class="fa-solid fa-file-excel"></i>
                        <span>Export as Excel</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="db-crpt-body" style="padding:18px 20px;">
        <div class="db-crpt-doctype-bar" role="group" aria-label="Document types to include">
            <span class="db-crpt-doctype-label">Document Type:</span>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.length === 0 }" @click="toggleDocType('')">All</button>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.includes('internal_docs') }" @click="toggleDocType('internal_docs')">Internal</button>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.includes('internal_forms') }" @click="toggleDocType('internal_forms')">Internal Forms</button>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.includes('external_docs') }" @click="toggleDocType('external_docs')">External</button>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.includes('forms') }" @click="toggleDocType('forms')">Forms</button>
            <button type="button" class="db-crpt-doctype-pill" :class="{ 'is-active': docTypes.includes('logbooks') }" @click="toggleDocType('logbooks')">Logbooks</button>
        </div>

        <div class="db-crpt-err" x-show="error !== ''" x-cloak role="alert">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <span x-text="error"></span>
        </div>

        <div x-show="previewMode" x-cloak>
            <div class="db-crpt-preview-bar">
                <div class="db-crpt-preview-controls">
                    <select class="db-crpt-paper-select" x-model="paperSize" aria-label="Bond paper size">
                        <option value="a4">A4 (8.27 × 11.69 in)</option>
                        <option value="short">Short / Letter (8.5 × 11 in)</option>
                        <option value="long">Long / Folio (8.5 × 13 in)</option>
                        <option value="legal">Legal (8.5 × 14 in)</option>
                    </select>
                    <div class="db-crpt-orient-switch" role="group" aria-label="Page orientation">
                        <button type="button" :class="{ 'is-active': orientation === 'portrait' }" @click="orientation = 'portrait'">
                            <i class="fa-regular fa-file" aria-hidden="true"></i> Portrait
                        </button>
                        <button type="button" :class="{ 'is-active': orientation === 'landscape' }" @click="orientation = 'landscape'">
                            <i class="fa-regular fa-file-lines" aria-hidden="true"></i> Landscape
                        </button>
                    </div>
                    <div class="db-crpt-meta-edits">
                        <label class="db-crpt-inline-field">
                            <span>Code</span>
                            <input type="text" class="db-crpt-inline-input" x-model="docCode" placeholder="CSPC-F-DCC-03">
                        </label>
                        <label class="db-crpt-inline-field">
                            <span>Effectivity</span>
                            <input type="text" class="db-crpt-inline-input" x-model="effectivityDate" placeholder="January 2025">
                        </label>
                        <label class="db-crpt-inline-field db-crpt-inline-field--rev">
                            <span>Rev.</span>
                            <input type="text" class="db-crpt-inline-input" x-model="revNo" placeholder="4">
                        </label>
                    </div>
                </div>
                <span class="db-crpt-preview-meta" x-show="previewData">
                    <span x-text="paperLabel()"></span> ·
                    <span x-text="orientation === 'portrait' ? 'Portrait' : 'Landscape'"></span> ·
                    Showing <span x-text="previewData ? previewData.rows.length : 0"></span> of <span x-text="previewData ? previewData.totalRows : 0"></span> records
                </span>
            </div>

            <div class="db-crpt-paper-stage">
                <div class="db-crpt-loading" x-show="loadingPreview">
                    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                    <span>Preparing preview…</span>
                </div>

                <div
                    class="db-crpt-paper"
                    x-show="!loadingPreview && previewData"
                    :class="[orientation === 'portrait' ? 'is-portrait' : 'is-landscape', 'is-paper-' + paperSize]"
                >
                    <div class="db-crpt-cspc-hdr">
                        <div class="db-crpt-cspc-brand">
                            <span class="db-crpt-logo-box">
                                <img src="{{ asset('images/logo.png') }}" alt="CSPC" class="db-crpt-cspc-logo">
                            </span>
                            <div class="db-crpt-cspc-text">
                                <div class="db-crpt-cspc-sub">Republic of the Philippines</div>
                                <div class="db-crpt-cspc-name">CAMARINES SUR POLYTECHNIC COLLEGES</div>
                                <div class="db-crpt-cspc-sub">Nabua, Camarines Sur</div>
                            </div>
                        </div>
                        <div class="db-crpt-cspc-rule-row">
                            <div class="db-crpt-cspc-rule"></div>
                            <strong class="db-crpt-cspc-code" x-show="docCode.trim() !== ''" x-text="docCode"></strong>
                        </div>
                    </div>

                    <div class="db-crpt-paper-title" x-text="(title || 'DOCUMENT MASTERLIST').toUpperCase()"></div>
                    <div class="db-crpt-paper-sub" x-show="asOfLabel.trim() !== ''">
                        As of <span x-text="asOfLabel"></span>
                    </div>
                    <div class="db-crpt-paper-checks">
                        <span><span class="db-crpt-cb" x-text="isDocTypeChecked('internal') ? '/' : ''"></span>Internal</span>
                        <span><span class="db-crpt-cb" x-text="isDocTypeChecked('external') ? '/' : ''"></span>External</span>
                        <span><span class="db-crpt-cb" x-text="isDocTypeChecked('forms') ? '/' : ''"></span>Forms</span>
                        <span><span class="db-crpt-cb" x-text="isDocTypeChecked('logbooks') ? '/' : ''"></span>Logbooks</span>
                    </div>

                    <div class="db-crpt-paper-table-wrap">
                        <table class="db-crpt-paper-table">
                            <thead>
                                <tr>
                                    <template x-for="(h, hi) in (previewData?.headers || [])" :key="hi">
                                        <th x-text="h"></th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody class="db-crpt-gap-tbody">
                                <tr class="db-crpt-gap-row">
                                    <td :colspan="Math.max(1, (previewData?.headers || []).length)"></td>
                                </tr>
                            </tbody>
                            <tbody>
                                <template x-if="(previewData?.rows || []).length === 0">
                                    <tr>
                                        <td :colspan="Math.max(1, (previewData?.headers || []).length)" style="text-align:center; padding:18px; color:#64748b;">
                                            No matching documents found for the current filters.
                                        </td>
                                    </tr>
                                </template>
                                <template x-for="(r, ri) in (previewData?.rows || [])" :key="ri">
                                    <tr :class="{ 'is-child': r.is_child }">
                                        <template x-for="(val, ci) in r.cells" :key="ci">
                                            <td
                                                :class="{
                                                    'is-doc-no': (previewData?.headers?.[ci] || '').toLowerCase().includes('document no') || (previewData?.headers?.[ci] || '').toLowerCase().includes('doc. no'),
                                                    'is-left': (previewData?.headers?.[ci] || '').toLowerCase().includes('originator') || (previewData?.headers?.[ci] || '').toLowerCase().includes('source') || (previewData?.headers?.[ci] || '').toLowerCase().includes('office') || (previewData?.headers?.[ci] || '').toLowerCase().includes('remarks')
                                                }"
                                                x-text="val !== '' ? val : '—'"
                                            ></td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="db-crpt-paper-more" x-show="previewData && previewData.totalRows > previewData.rows.length">
                        Preview shows the first <span x-text="previewData?.rows.length"></span> rows. Exporting will include all <span x-text="previewData?.totalRows"></span> records.
                    </div>
                    <div class="db-crpt-paper-footer">
                        <span>Effectivity Date: <strong x-text="effectivityDate || '—'"></strong></span>
                        <span>Rev. <strong x-text="revNo !== '' ? revNo : '—'"></strong></span>
                        <span>Page <strong>1</strong> of <strong>1</strong></span>
                    </div>
                </div>
            </div>
        </div>

        <div x-show="!previewMode" class="db-crpt-config-wrap">
            <div class="db-crpt-options">
                <div class="db-crpt-field db-crpt-field--grow">
                    <label for="rptCrptTitleInput">Report Title</label>
                    <input id="rptCrptTitleInput" type="text" x-model="title" placeholder="DOCUMENT MASTERLIST">
                </div>
                <div class="db-crpt-field">
                    <label for="rptCrptDocCode">Form / Doc. Code</label>
                    <input id="rptCrptDocCode" type="text" x-model="docCode" placeholder="CSPC-F-DCC-03">
                </div>
                <div class="db-crpt-field">
                    <label for="rptCrptAsOf">As Of Date</label>
                    <input id="rptCrptAsOf" type="text" x-model="asOfLabel" placeholder="December 25, 2026">
                </div>
                <div class="db-crpt-field">
                    <label for="rptCrptEffDate">Effectivity Date</label>
                    <input id="rptCrptEffDate" type="text" x-model="effectivityDate" placeholder="January 2025">
                </div>
                <div class="db-crpt-field" style="max-width:110px;">
                    <label for="rptCrptRevNo">Rev. No.</label>
                    <input id="rptCrptRevNo" type="text" x-model="revNo" placeholder="4">
                </div>
                <div class="db-crpt-field">
                    <label for="rptCrptPaper">Bond Paper Size</label>
                    <select id="rptCrptPaper" x-model="paperSize">
                        <option value="a4">A4 (8.27 × 11.69 in)</option>
                        <option value="short">Short / Letter (8.5 × 11 in)</option>
                        <option value="long">Long / Folio (8.5 × 13 in)</option>
                        <option value="legal">Legal (8.5 × 14 in)</option>
                    </select>
                </div>
                <div class="db-crpt-field">
                    <label for="rptCrptOrient">Orientation</label>
                    <select id="rptCrptOrient" x-model="orientation">
                        <option value="landscape">Landscape</option>
                        <option value="portrait">Portrait</option>
                    </select>
                </div>
                <label class="db-crpt-toggle">
                    <input type="checkbox" x-model="includeRevisions">
                    <span>Include superseded/obsolete rows</span>
                </label>
            </div>

            <div class="db-crpt-presets">
                <span class="db-crpt-count"><strong x-text="columns.length"></strong> of <span x-text="catalog.headers.length"></span> columns selected</span>
                <div class="db-crpt-preset-btns">
                    <button type="button" @click="setPreset('default')">Default</button>
                    <button type="button" @click="setPreset('all')">Select all</button>
                    <button type="button" @click="setPreset('none')">Clear all</button>
                </div>
            </div>

            <div class="db-crpt-groups">
                @foreach($customReportCatalog['groups'] as $grpName => $colIndexes)
                    <div class="db-crpt-group">
                        <div class="db-crpt-group-head">
                            <span>{{ $grpName }}</span>
                            <button type="button" @click="toggleGroup(@js($grpName))" x-text="groupAllChecked(@js($grpName)) ? 'Unselect group' : 'Select group'"></button>
                        </div>
                        <div class="db-crpt-cols">
                            @foreach($colIndexes as $cIdx)
                                <label class="db-crpt-col-chip">
                                    <input type="checkbox" :checked="columns.includes({{ $cIdx }})" @change="toggleCol({{ $cIdx }})">
                                    <span>{{ $customReportCatalog['headers'][$cIdx] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
