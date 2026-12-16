@props([
    'uploadedFile' => null,
    'requireAttachment' => false,
])

@php
    $hasUploadedPdf = $uploadedFile && method_exists($uploadedFile, 'getClientOriginalName');
    $pdfBtnBg = ($requireAttachment || $errors->has('uploadedFile')) ? '#ef4444' : '#3b82f6';
    $pdfBtnIcon = ($requireAttachment || $errors->has('uploadedFile')) ? 'fa-triangle-exclamation' : 'fa-paperclip';
@endphp

<div
    x-data="{
        previewUrl: null,
        previewName: '',
        showPreview: false,
        hoveringView: false,
        hoveringRemove: false,
        handleFileSelect(e) {
            const file = e.target.files && e.target.files[0];
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
            if (file) {
                this.previewUrl = URL.createObjectURL(file);
                this.previewName = file.name || 'Selected PDF';
            } else {
                this.previewName = '';
            }
        },
        clearPreview() {
            this.showPreview = false;
            this.hoveringView = false;
            this.hoveringRemove = false;
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
            this.previewName = '';
            if (this.$refs.pdfInput) {
                this.$refs.pdfInput.value = '';
            }
        }
    }"
    x-on:dts-transaction-updated.window="clearPreview()"
    style="display: inline-flex; flex-direction: column; align-items: flex-end; gap: 4px;"
>
    <input
        x-ref="pdfInput"
        type="file"
        wire:model="uploadedFile"
        accept="application/pdf,.pdf"
        x-on:change="handleFileSelect($event)"
        style="display: none;"
    >

    @if($hasUploadedPdf)
        <div
            style="display: inline-flex; align-items: stretch; border-radius: 4px; overflow: hidden; background-color: #10b981; color: #ffffff; font-size: 13px; font-weight: 600;"
        >
            <button
                type="button"
                x-on:mouseenter="hoveringView = true"
                x-on:mouseleave="hoveringView = false"
                x-on:click="if (previewUrl) { showPreview = true; }"
                title="{{ $uploadedFile->getClientOriginalName() }} — Click to view"
                :style="'background-color: ' + (hoveringView ? '#059669' : '#10b981') + '; color: #ffffff; border: none; padding: 10px 16px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-width: 175px; transition: background-color 0.15s;'"
            >
                <span wire:loading.remove wire:target="uploadedFile" style="display: inline-flex; align-items: center; gap: 6px;">
                    <template x-if="!hoveringView">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-circle-check"></i>
                            <span style="max-width: 155px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                {{ $uploadedFile->getClientOriginalName() }}
                            </span>
                        </span>
                    </template>
                    <template x-if="hoveringView">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-eye"></i>
                            <span>View PDF</span>
                        </span>
                    </template>
                </span>
                <span wire:loading.inline-flex wire:target="uploadedFile" style="align-items: center; gap: 6px;">
                    <i class="fa-solid fa-spinner fa-spin"></i>
                    <span>Uploading...</span>
                </span>
            </button>

            <button
                type="button"
                x-on:mouseenter="hoveringRemove = true"
                x-on:mouseleave="hoveringRemove = false"
                x-on:click="clearPreview()"
                wire:click="$set('uploadedFile', null)"
                title="Remove attached PDF"
                :style="'background-color: ' + (hoveringRemove ? '#dc2626' : '#059669') + '; color: #ffffff; border: none; border-left: 1px solid rgba(255,255,255,0.25); padding: 0 12px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: background-color 0.15s;'"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    @else
        <button
            type="button"
            x-on:click="$refs.pdfInput.click()"
            class="btn-primary"
            title="Attach PDF document"
            style="background-color: {{ $pdfBtnBg }}; border-radius: 4px; padding: 10px 18px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; margin: 0; transition: background-color 0.15s; color: #ffffff; border: none;"
        >
            <i class="fa-solid {{ $pdfBtnIcon }}" wire:loading.remove wire:target="uploadedFile"></i>
            <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="uploadedFile"></i>
            <span wire:loading.remove wire:target="uploadedFile">
                {{ $requireAttachment ? 'Attach PDF (Required)' : 'Attach PDF' }}
            </span>
            <span wire:loading wire:target="uploadedFile">Uploading PDF...</span>
        </button>
    @endif

    @error('uploadedFile')
        <span style="color: #dc2626; font-size: 11.5px; font-weight: 600;">{{ $message }}</span>
    @enderror

    <!-- Selected PDF Preview Modal -->
    <template x-teleport="body">
        <div
            x-show="showPreview && previewUrl"
            x-cloak
            x-on:keydown.escape.window="showPreview = false"
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; width: 100vw; height: 100vh; background: rgba(15, 23, 42, 0.65); display: flex; align-items: center; justify-content: center; z-index: 2050; padding: 20px; box-sizing: border-box;"
        >
            <div
                x-on:click.outside="showPreview = false"
                style="background: #ffffff; width: 92vw; max-width: 1440px; height: 92vh; margin: auto; border-radius: 12px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.35); display: flex; flex-direction: column;"
            >
                <div style="padding: 14px 18px; background: #1e3a8a; color: #ffffff; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                        <i class="fa-solid fa-file-pdf" style="color: #fca5a5;"></i>
                        <span x-text="previewName || 'PDF Preview'" style="font-size: 14px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"></span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <a
                            :href="previewUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            style="background: rgba(255,255,255,0.16); color: #ffffff; text-decoration: none; border-radius: 6px; padding: 6px 12px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"
                        >
                            <i class="fa-solid fa-arrow-up-right-from-square" style="font-size: 11px;"></i>
                            Open in New Tab
                        </a>
                        <button
                            type="button"
                            x-on:click="showPreview = false"
                            style="background: rgba(255,255,255,0.16); color: #ffffff; border: none; border-radius: 6px; width: 32px; height: 32px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; justify-content: center;"
                        >
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>
                <iframe :src="previewUrl" style="flex: 1; width: 100%; border: none; background: #f1f5f9;"></iframe>
            </div>
        </div>
    </template>
</div>
