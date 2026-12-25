<div
    x-data="{
        open: false,
        previewMode: false,
        loadingPreview: false,
        exporting: '',
        title: 'DOCUMENT MASTERLIST',
        paperSize: 'a4',
        orientation: 'landscape',
        includeRevisions: true,
        columns: [0, 2, 3, 4, 5, 6, 8, 10],
        error: '',
        previewData: null,
        catalog: @js($customReportCatalog),
        openModal() {
            this.error = '';
            this.previewMode = false;
            if (this.columns.length === 0) {
                this.columns = [0, 2, 3, 4, 5, 6, 8, 10];
            }
            this.open = true;
        },
        closeModal() {
            this.open = false;
            this.previewMode = false;
            this.error = '';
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
    @open-db-custom-report.window="openModal()"
    @keydown.escape.window="if (open) closeModal()"
>
<template x-teleport="body">
<div class="db-crpt-backdrop" x-show="open" x-cloak @click.self="closeModal()" role="dialog" aria-modal="true" aria-labelledby="dbCrptTitle">
    <div class="db-crpt-modal" :class="{ 'db-crpt-modal--preview': previewMode }">
        <div class="db-crpt-head">
            <div class="db-crpt-title-wrap">
                <span class="db-crpt-icon"><i class="fa-solid" :class="previewMode ? 'fa-eye' : 'fa-file-export'" aria-hidden="true"></i></span>
                <div>
                    <h3 id="dbCrptTitle" x-text="previewMode ? 'Report Preview' : 'Custom Generate Report'"></h3>
                    <p x-text="previewMode ? 'Review the letterhead, bond paper size, and orientation before exporting.' : 'Select the exact database columns to include. Uses your current active filters.'"></p>
                </div>
            </div>
            <div class="db-crpt-head-right">
                <div class="db-crpt-step-tabs" role="tablist">
                    <button type="button" :class="{ 'is-active': !previewMode }" @click="previewMode = false">
                        <i class="fa-solid fa-sliders" aria-hidden="true"></i> Columns
                    </button>
                    <button type="button" :class="{ 'is-active': previewMode }" @click="showPreview()">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview
                    </button>
                </div>
                <button type="button" class="db-crpt-close" @click="closeModal()" aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>

        <div class="db-crpt-body">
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
                            <div class="db-crpt-cspc-rule"></div>
                        </div>

                        <div class="db-crpt-paper-title" x-text="(title || 'DOCUMENT MASTERLIST').toUpperCase()"></div>
                        <div class="db-crpt-paper-sub" x-show="previewData">
                            Generated <span x-text="previewData?.generatedAt"></span> · <span x-text="previewData?.totalRows"></span> record(s)
                        </div>

                        <div class="db-crpt-paper-filters" x-show="previewData && previewData.filterSummary">
                            <strong>Active Filters:</strong> <span x-text="previewData?.filterSummary"></span>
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
                    </div>
                </div>
            </div>

            <div x-show="!previewMode" class="db-crpt-config-wrap">
                <div class="db-crpt-options">
                    <div class="db-crpt-field db-crpt-field--grow">
                        <label for="dbCrptTitleInput">Report Title</label>
                        <input id="dbCrptTitleInput" type="text" x-model="title" placeholder="DOCUMENT MASTERLIST">
                    </div>
                    <div class="db-crpt-field">
                        <label for="dbCrptPaper">Bond Paper Size</label>
                        <select id="dbCrptPaper" x-model="paperSize">
                            <option value="a4">A4 (8.27 × 11.69 in)</option>
                            <option value="short">Short / Letter (8.5 × 11 in)</option>
                            <option value="long">Long / Folio (8.5 × 13 in)</option>
                            <option value="legal">Legal (8.5 × 14 in)</option>
                        </select>
                    </div>
                    <div class="db-crpt-field">
                        <label for="dbCrptOrient">Orientation</label>
                        <select id="dbCrptOrient" x-model="orientation">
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

        <div class="db-crpt-foot">
            <button type="button" class="db-crpt-btn-cancel" @click="closeModal()">Cancel</button>
            <div class="db-crpt-export-btns">
                <button
                    type="button"
                    class="db-crpt-btn-preview"
                    x-show="!previewMode"
                    @click="showPreview()"
                >
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview
                </button>
                <button
                    type="button"
                    class="db-crpt-btn-cancel"
                    x-show="previewMode"
                    x-cloak
                    @click="previewMode = false"
                >
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Edit Columns
                </button>
                <button
                    type="button"
                    class="db-crpt-btn-excel"
                    :disabled="exporting !== ''"
                    @click="runExport('excel')"
                >
                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                    <span x-text="exporting === 'excel' ? 'Generating…' : 'Export Excel'"></span>
                </button>
                <button
                    type="button"
                    class="db-crpt-btn-pdf"
                    :disabled="exporting !== ''"
                    @click="runExport('pdf')"
                >
                    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                    <span x-text="exporting === 'pdf' ? 'Generating…' : 'Export PDF'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
</template>
</div>

