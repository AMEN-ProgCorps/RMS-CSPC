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
        columns: [0, 2, 3, 4, 5, 6, 8, 10],
        error: '',
        previewData: null,
        catalog: @js($customReportCatalog),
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
                            <img src="{{ asset('images/logo.png') }}" alt="CSPC" class="db-crpt-cspc-logo">
                            <div class="db-crpt-cspc-text">
                                <div>Republic of the Philippines</div>
                                <div class="db-crpt-cspc-name">CAMARINES SUR POLYTECHNIC COLLEGES</div>
                                <div>Nabua, Camarines Sur</div>
                            </div>
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;margin-top:4px;">
                            <div class="db-crpt-cspc-rule" style="flex:1;margin:0;"></div>
                            <strong style="font-size:0.78rem;color:#000;white-space:nowrap;" x-show="docCode.trim() !== ''" x-text="docCode"></strong>
                        </div>
                    </div>

                    <div class="db-crpt-paper-title" x-text="(title || 'DOCUMENT MASTERLIST').toUpperCase()"></div>
                    <div class="db-crpt-paper-sub" x-show="asOfLabel.trim() !== ''">
                        As of <span x-text="asOfLabel"></span>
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
                                            <td x-text="val !== '' ? val : '—'"></td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="db-crpt-paper-more" x-show="previewData && previewData.totalRows > previewData.rows.length">
                        Preview shows the first <span x-text="previewData?.rows.length"></span> rows. Exporting will include all <span x-text="previewData?.totalRows"></span> records.
                    </div>
                    <div style="margin-top:14px;padding-top:6px;border-top:1.5px solid #0071BC;display:flex;align-items:center;justify-content:space-between;font-size:0.74rem;color:#0f172a;">
                        <span><strong>Effectivity Date:</strong> <span x-text="effectivityDate || '—'"></span></span>
                        <span><strong>Rev. No.:</strong> <span x-text="revNo !== '' ? revNo : '—'"></span></span>
                        <span x-text="docCode || ''"></span>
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
