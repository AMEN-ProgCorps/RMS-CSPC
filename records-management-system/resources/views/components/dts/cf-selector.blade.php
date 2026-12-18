{{-- Reusable Copy Furnished Offices Selector with Office Clusters & Custom Presets --}}
@php
    $originEntangle = $originEntangle ?? null;
    $originStatic = $originStatic ?? '';
    $excludeHub = $excludeHub ?? false;
    $showSelectAllButtons = $showSelectAllButtons ?? false;

    $selectableOffices = $excludeHub
        ? array_values(array_filter($offices ?? [], fn ($o) => ($o['office_code'] ?? '') !== '[HUB]'))
        : ($offices ?? []);

    $allOfficesPayload = array_merge(
        [['office_code' => 'ALL', 'office_name' => 'All Office']],
        $selectableOffices
    );
@endphp

<!-- Copy Furnished Selector Box (Below Flow Diagram) -->
<div
    class="dts-cf-box"
    x-data="{
        selected: @entangle('cf_selected_offices'),
        @if(!empty($originEntangle))
        originOffice: @entangle($originEntangle),
        @else
        originOffice: @js($originStatic),
        @endif
        allOffices: @js($allOfficesPayload),
        clusters: @js($officeClusters ?? []),
        presets: @entangle('cfPresets'),
        activeClusters: [],
        openClusters: {},
        search: '',
        dropdownOpen: false,
        get allGroups() {
            return [...(this.presets || []), ...(this.clusters || [])];
        },
        officeName(code) {
            const found = this.allOffices.find(o => o.office_code === code);
            return found ? found.office_name : code;
        },
        clusterMemberCodes(cluster) {
            return (cluster.offices || [])
                .map(o => o.office_code)
                .filter(c => c !== this.originOffice);
        },
        selectedMembersOf(clusterCode) {
            const cl = this.allGroups.find(c => c.cluster_code === clusterCode);
            if (!cl) return [];
            const sel = this.selected || [];
            return (cl.offices || []).filter(o => sel.includes(o.office_code));
        },
        get activeClusterObjects() {
            return this.activeClusters
                .map(cc => this.allGroups.find(c => c.cluster_code === cc))
                .filter(cl => cl && this.selectedMembersOf(cl.cluster_code).length > 0);
        },
        get standaloneOffices() {
            const clusteredCodes = new Set();
            this.activeClusterObjects.forEach(cl => {
                this.selectedMembersOf(cl.cluster_code).forEach(o => clusteredCodes.add(o.office_code));
            });
            return (this.selected || []).filter(code => !clusteredCodes.has(code));
        },
        get filteredPresets() {
            const q = this.search.trim().toLowerCase();
            return (this.presets || []).filter(pr => {
                if (this.activeClusters.includes(pr.cluster_code) && this.selectedMembersOf(pr.cluster_code).length > 0) {
                    return false;
                }
                if (this.clusterMemberCodes(pr).length === 0) return false;
                if (!q) return true;
                return (pr.cluster_name || '').toLowerCase().includes(q)
                    || (pr.cluster_code || '').toLowerCase().includes(q)
                    || 'preset'.includes(q)
                    || 'custom'.includes(q);
            });
        },
        get filteredClusters() {
            const q = this.search.trim().toLowerCase();
            return (this.clusters || []).filter(cl => {
                if (this.activeClusters.includes(cl.cluster_code) && this.selectedMembersOf(cl.cluster_code).length > 0) {
                    return false;
                }
                if (this.clusterMemberCodes(cl).length === 0) return false;
                if (!q) return true;
                return (cl.cluster_name || '').toLowerCase().includes(q)
                    || (cl.cluster_code || '').toLowerCase().includes(q)
                    || 'cluster'.includes(q);
            });
        },
        get filteredOffices() {
            const sel = this.selected || [];
            const q = this.search.trim().toLowerCase();
            return this.allOffices.filter(o => {
                if (sel.includes(o.office_code) || o.office_code === this.originOffice) return false;
                if (!q) return true;
                return (o.office_code || '').toLowerCase().includes(q)
                    || (o.office_name || '').toLowerCase().includes(q);
            });
        },
        selectCluster(cl) {
            const codes = this.clusterMemberCodes(cl);
            if (codes.length === 0) return;
            const base = (this.selected || []).filter(c => c !== 'ALL');
            this.selected = Array.from(new Set([...base, ...codes]));
            if (!this.activeClusters.includes(cl.cluster_code)) {
                this.activeClusters = [...this.activeClusters, cl.cluster_code];
            }
            this.openClusters = { ...this.openClusters, [cl.cluster_code]: false };
            this.search = '';
            this.dropdownOpen = false;
        },
        toggleClusterOpen(clusterCode) {
            this.openClusters = {
                ...this.openClusters,
                [clusterCode]: !this.openClusters[clusterCode]
            };
        },
        removeCluster(clusterCode) {
            const cl = this.allGroups.find(c => c.cluster_code === clusterCode);
            const toRemove = new Set((cl ? cl.offices : []).map(o => o.office_code));
            this.activeClusters = this.activeClusters.filter(cc => cc !== clusterCode);
            const keepCodes = new Set();
            this.activeClusters.forEach(cc => {
                const other = this.allGroups.find(c => c.cluster_code === cc);
                if (other) (other.offices || []).forEach(o => keepCodes.add(o.office_code));
            });
            this.selected = (this.selected || []).filter(code => !toRemove.has(code) || keepCodes.has(code));
        },
        selectOffice(code) {
            if (!code) return;
            if (code === 'ALL') {
                this.selected = ['ALL'];
                this.activeClusters = [];
            } else {
                const base = (this.selected || []).filter(c => c !== 'ALL');
                if (!base.includes(code)) {
                    this.selected = [...base, code];
                }
            }
            this.search = '';
            this.dropdownOpen = false;
        },
        selectAll() {
            this.selected = ['ALL'];
            this.activeClusters = [];
            this.search = '';
            this.dropdownOpen = false;
        },
        clearAll() {
            this.selected = [];
            this.activeClusters = [];
        },
        removeOffice(code) {
            this.selected = (this.selected || []).filter(c => c !== code);
            this.activeClusters = this.activeClusters.filter(cc => this.selectedMembersOf(cc).length > 0);
        },
        onPresetSaved(detail) {
            const code = detail?.presetCode ?? detail?.[0]?.presetCode;
            if (code && !this.activeClusters.includes(code)) {
                this.activeClusters = [...this.activeClusters, code];
                this.openClusters = { ...this.openClusters, [code]: false };
            }
            this.dropdownOpen = false;
        },
        onPresetDeleted(detail) {
            const code = detail?.presetCode ?? detail?.[0]?.presetCode;
            if (code) {
                this.activeClusters = this.activeClusters.filter(cc => cc !== code);
            }
        },
        confirmDeletePreset(pr) {
            if (!pr) return;
            const label = String(pr.cluster_name || 'this preset');
            if (window.confirm('Delete preset "' + label + '"?')) {
                this.$wire.deleteCfPreset(pr.id);
            }
        }
    }"
    @cf-preset-saved.window="onPresetSaved($event.detail)"
    @cf-preset-deleted.window="onPresetDeleted($event.detail)"
>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 8px;">
            <label class="input-label" style="margin: 0;">Copy Furnished Offices</label>
            <span
                x-show="(selected || []).length > 0"
                class="dts-cf-count-pill"
                x-text="(selected || []).includes('ALL') ? 'All Offices' : ((selected || []).length + ((selected || []).length === 1 ? ' office' : ' offices'))"
                style="display: none;"
            ></span>
        </div>
        <div style="display: flex; align-items: center; gap: 10px;">
            @if($showSelectAllButtons)
                <button type="button" x-on:click="selectAll()" style="background: none; border: none; font-size: 11.5px; color: #2563eb; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0;">Select All Units</button>
                <button type="button" x-show="(selected || []).length > 0" x-on:click="clearAll()" style="display: none; background: none; border: none; font-size: 11.5px; color: #dc2626; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0;">Clear</button>
            @endif
            <a
                href="#"
                x-show="(selected || []).filter(c => c !== 'ALL').length === 0"
                wire:click.prevent="openCfPresetCreator(false)"
                style="font-size: 11.5px; color: #7c3aed; text-decoration: none; font-weight: 600;"
            >+ Create Preset</a>
            <a
                href="#"
                x-show="(selected || []).filter(c => c !== 'ALL').length > 0"
                wire:click.prevent="openCfPresetCreator(true)"
                style="display: none; font-size: 11.5px; color: #7c3aed; text-decoration: none; font-weight: 600;"
            ><i class="fa-solid fa-bookmark" style="font-size: 10px; margin-right: 3px;"></i>Save as Preset</a>
        </div>
    </div>

    <!-- Search Input + Unified Presets, Clusters & Offices Dropdown (First) -->
    <div style="position: relative;" @click.outside="dropdownOpen = false">
        <input type="text"
            x-model="search"
            x-on:focus="dropdownOpen = true"
            x-on:input="dropdownOpen = true"
            class="text-input dts-full-input"
            placeholder="Search preset, cluster, office, or code..."
            autocomplete="off"
            style="font-size: 12.5px; padding: 7px 10px;"
        >

        <div x-show="dropdownOpen" class="dts-custom-dropdown" style="top: 38px; max-height: 240px; display: none;">
            <!-- Custom Presets Section -->
            <template x-if="filteredPresets.length > 0">
                <div>
                    <div class="dts-dropdown-header">Custom Presets</div>
                    <template x-for="pr in filteredPresets" :key="'pr-' + pr.cluster_code">
                        <div class="dts-cf-preset-dd-row">
                            <button type="button"
                                class="dts-dropdown-item"
                                x-on:click="selectCluster(pr)"
                                style="flex: 1; min-width: 0; text-align: left; border: none; background: none; font-size: 12px;"
                            >
                                <span style="display: inline-flex; align-items: center; gap: 6px; min-width: 0;">
                                    <i class="fa-solid fa-bookmark" style="color: #7c3aed; font-size: 11px; flex-shrink: 0;"></i>
                                    <strong x-text="pr.cluster_name" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></strong>
                                    <span class="dts-cf-preset-scope-tag" x-text="pr.preset_for === 'user' ? 'Only Me' : (pr.preset_for === 'office' ? 'My Office' : 'System')"></span>
                                </span>
                                <span class="dts-cf-preset-dd-pill" x-text="clusterMemberCodes(pr).length + ' ' + (clusterMemberCodes(pr).length === 1 ? 'office' : 'offices')"></span>
                            </button>
                            <template x-if="pr.can_manage">
                                <div style="display: inline-flex; align-items: center; gap: 2px; flex-shrink: 0;">
                                    <button
                                        type="button"
                                        class="dts-cf-preset-action-btn"
                                        x-on:click.stop="dropdownOpen = false; $wire.openCfPresetEditor(pr.id)"
                                        title="Edit preset"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <button
                                        type="button"
                                        class="dts-cf-preset-action-btn is-del"
                                        x-on:click.stop="confirmDeletePreset(pr)"
                                        title="Delete preset"
                                    >
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Office Clusters Section -->
            <template x-if="filteredClusters.length > 0">
                <div>
                    <div class="dts-dropdown-header" :style="filteredPresets.length > 0 ? 'border-top: 1px solid #e2e8f0;' : ''">Office Clusters</div>
                    <template x-for="cl in filteredClusters" :key="'cl-' + cl.cluster_code">
                        <button type="button"
                            class="dts-dropdown-item"
                            x-on:click="selectCluster(cl)"
                            style="width: 100%; text-align: left; border: none; background: none; font-size: 12px;"
                        >
                            <span style="display: inline-flex; align-items: center; gap: 6px; min-width: 0;">
                                <i class="fa-solid fa-layer-group" style="color: #2563eb; font-size: 11px; flex-shrink: 0;"></i>
                                <strong x-text="cl.cluster_name" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></strong>
                            </span>
                            <span class="dts-cf-dd-pill" x-text="clusterMemberCodes(cl).length + ' offices'"></span>
                        </button>
                    </template>
                </div>
            </template>

            <!-- Individual Offices Section -->
            <template x-if="filteredOffices.length > 0">
                <div>
                    <div class="dts-dropdown-header" :style="(filteredPresets.length > 0 || filteredClusters.length > 0) ? 'border-top: 1px solid #e2e8f0;' : ''">Offices</div>
                    <template x-for="off in filteredOffices" :key="'off-' + off.office_code">
                        <button type="button"
                            class="dts-dropdown-item"
                            x-on:click="selectOffice(off.office_code)"
                            style="width: 100%; text-align: left; border: none; background: none; font-size: 12px; display: block;"
                        >
                            <strong x-text="off.office_code"></strong> - <span x-text="off.office_name"></span>
                        </button>
                    </template>
                </div>
            </template>

            <div x-show="filteredPresets.length === 0 && filteredClusters.length === 0 && filteredOffices.length === 0" class="dts-dropdown-empty" style="padding: 8px 12px; font-size: 12px;">
                No matching presets, clusters, or offices found.
            </div>
        </div>
    </div>

    <!-- Selected Presets & Clusters (Expandable Dropdown Labels, Below Search) -->
    <div x-show="activeClusterObjects.length > 0" class="dts-cf-cluster-list" style="display: none; margin-top: 10px; margin-bottom: 0;">
        <template x-for="cl in activeClusterObjects" :key="cl.cluster_code">
            <div class="dts-cf-cluster-card" :class="{ 'is-preset': cl.is_preset }">
                <div class="dts-cf-cluster-header">
                    <button type="button" class="dts-cf-cluster-toggle" x-on:click="toggleClusterOpen(cl.cluster_code)">
                        <i :class="cl.is_preset ? 'fa-solid fa-bookmark' : 'fa-solid fa-layer-group'" :style="cl.is_preset ? 'color: #7c3aed; font-size: 11.5px;' : 'color: #2563eb; font-size: 11.5px;'"></i>
                        <span class="dts-cf-cluster-name" x-text="cl.cluster_name"></span>
                        <span class="dts-cf-cluster-count" x-text="selectedMembersOf(cl.cluster_code).length + ' ' + (selectedMembersOf(cl.cluster_code).length === 1 ? 'office' : 'offices')"></span>
                        <i class="fa-solid fa-chevron-down dts-cf-cluster-chevron" :class="{ 'is-open': openClusters[cl.cluster_code] }"></i>
                    </button>
                    <button type="button" class="dts-cf-cluster-remove" x-on:click="removeCluster(cl.cluster_code)" :title="cl.is_preset ? 'Remove preset' : 'Remove cluster'">&times;</button>
                </div>

                <!-- Expanded Member Offices List -->
                <div x-show="openClusters[cl.cluster_code]" class="dts-cf-cluster-members" style="display: none;">
                    <template x-for="off in selectedMembersOf(cl.cluster_code)" :key="off.office_code">
                        <div class="dts-cf-cluster-member-row">
                            <div style="min-width: 0; display: flex; align-items: center; gap: 6px;">
                                <span class="dts-cf-member-code" x-text="off.office_code"></span>
                                <span class="dts-cf-member-name" x-text="off.office_name"></span>
                            </div>
                            <button type="button" class="dts-cf-member-del" x-on:click="removeOffice(off.office_code)" title="Exclude this office">&times;</button>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <!-- Selected Standalone Offices (Below Search) -->
    <div x-show="standaloneOffices.length > 0" class="dts-cf-standalone-list" style="display: none;">
        <template x-for="code in standaloneOffices" :key="code">
            <span class="badge dts-cf-badge">
                <span x-text="officeName(code)"></span>
                <button type="button" x-on:click="removeOffice(code)" style="border: none; background: none; color: inherit; cursor: pointer; font-weight: bold; font-size: 13px; padding: 0 2px; line-height: 1;">&times;</button>
            </span>
        </template>
    </div>
    @error('cf_selected_offices')
        <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
    @enderror
</div>
