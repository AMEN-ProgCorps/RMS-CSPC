@php
    $maxMb = max(1, min(100, (int) (\App\Services\DcsGovernanceService::config()['pdf_max_mb'] ?? 25)));
    $existingPath = $existingPath ?? null;
    $existingName = $existingName ?? null;
    $viewUrl = $viewUrl ?? null;
    $inputId = $inputId ?? 'flbRequestLetter';
@endphp

<div class="ofi-flb-field" data-flb-letter-wrap data-max-mb="{{ $maxMb }}">
    <div class="ofi-flb-letter-head">
        <label class="ofi-flb-label" for="{{ $inputId }}" style="margin:0;">Request Letter / Memo (Optional)</label>
        <span class="ofi-flb-letter-limit-pill"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> PDF · Max {{ $maxMb }} MB</span>
    </div>

    @if(!empty($existingPath) && !empty($viewUrl))
        <div class="ofi-flb-letter-existing" data-flb-existing>
            <div class="ofi-flb-letter-existing-left">
                <span class="ofi-flb-letter-icon is-saved" aria-hidden="true"><i class="fa-regular fa-file-pdf"></i></span>
                <div class="ofi-flb-letter-existing-meta">
                    <span class="ofi-flb-letter-existing-kicker">Attached Request Letter</span>
                    <strong class="ofi-flb-letter-existing-name">{{ $existingName ?: basename((string) $existingPath) }}</strong>
                </div>
            </div>
            <div class="ofi-flb-letter-existing-actions">
                <a href="{{ $viewUrl }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-btn is-open">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i> View
                </a>
                <label class="ofi-flb-letter-remove-toggle">
                    <input type="checkbox" name="removeRequestLetter" value="1">
                    <span><i class="fa-regular fa-trash-can" aria-hidden="true"></i> Remove</span>
                </label>
            </div>
        </div>
    @endif

    <div class="ofi-flb-dropzone" data-flb-dropzone tabindex="0" role="button" aria-label="Upload Request Letter PDF">
        <input
            type="file"
            id="{{ $inputId }}"
            name="requestLetter"
            accept="application/pdf,.pdf"
            class="ofi-flb-file-native"
            data-flb-file-input
        >
        <div class="ofi-flb-dropzone-empty" data-flb-empty>
            <span class="ofi-flb-letter-icon" aria-hidden="true"><i class="fa-solid fa-cloud-arrow-up"></i></span>
            <div class="ofi-flb-dropzone-copy">
                <strong>{{ !empty($existingPath) ? 'Click to replace PDF or drag & drop here' : 'Click to choose a PDF or drag & drop here' }}</strong>
                <span>Attach a signed request letter or memorandum (PDF only, max {{ $maxMb }} MB).</span>
            </div>
            <span class="ofi-flb-browse-btn" aria-hidden="true">Browse PDF</span>
        </div>

        <div class="ofi-flb-dropzone-selected" data-flb-selected hidden>
            <span class="ofi-flb-letter-icon is-ready" aria-hidden="true"><i class="fa-regular fa-file-pdf"></i></span>
            <div class="ofi-flb-dropzone-copy">
                <strong data-flb-file-name></strong>
                <span data-flb-file-size></span>
            </div>
            <button type="button" class="ofi-flb-clear-file" data-flb-clear title="Remove selected file" aria-label="Remove selected file">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="ofi-flb-letter-error" data-flb-error hidden role="alert"></div>
</div>

@once
<script>
(function () {
    function fmtBytes(bytes) {
        if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    function initLetterDropzones() {
        document.querySelectorAll('[data-flb-letter-wrap]').forEach(function (wrap) {
            if (wrap.dataset.flbBound === '1') return;
            wrap.dataset.flbBound = '1';

            var maxMb = parseInt(wrap.dataset.maxMb || '25', 10) || 25;
            var maxBytes = maxMb * 1024 * 1024;
            var zone = wrap.querySelector('[data-flb-dropzone]');
            var input = wrap.querySelector('[data-flb-file-input]');
            var emptyEl = wrap.querySelector('[data-flb-empty]');
            var selEl = wrap.querySelector('[data-flb-selected]');
            var nameEl = wrap.querySelector('[data-flb-file-name]');
            var sizeEl = wrap.querySelector('[data-flb-file-size]');
            var clearBtn = wrap.querySelector('[data-flb-clear]');
            var errEl = wrap.querySelector('[data-flb-error]');

            function showError(msg) {
                if (!errEl) return;
                if (!msg) { errEl.hidden = true; errEl.textContent = ''; return; }
                errEl.hidden = false;
                errEl.textContent = msg;
            }

            function renderFile(file) {
                showError('');
                if (!file) {
                    zone.classList.remove('has-file');
                    if (emptyEl) emptyEl.hidden = false;
                    if (selEl) selEl.hidden = true;
                    return;
                }
                var isPdf = (file.type === 'application/pdf') || /\.pdf$/i.test(file.name || '');
                if (!isPdf) {
                    input.value = '';
                    renderFile(null);
                    showError('Only PDF files (.pdf) are allowed.');
                    return;
                }
                if (file.size > maxBytes) {
                    input.value = '';
                    renderFile(null);
                    showError('File is too large (' + fmtBytes(file.size) + '). Maximum allowed size is ' + maxMb + ' MB.');
                    return;
                }
                zone.classList.add('has-file');
                if (nameEl) nameEl.textContent = file.name;
                if (sizeEl) sizeEl.textContent = fmtBytes(file.size) + ' · Ready to upload';
                if (emptyEl) emptyEl.hidden = true;
                if (selEl) selEl.hidden = false;
            }

            zone.addEventListener('click', function (e) {
                if (e.target.closest('[data-flb-clear]')) return;
                input.click();
            });
            zone.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    input.click();
                }
            });
            input.addEventListener('change', function () {
                renderFile(input.files && input.files[0] ? input.files[0] : null);
            });
            if (clearBtn) {
                clearBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    input.value = '';
                    renderFile(null);
                });
            }

            ['dragenter', 'dragover'].forEach(function (ev) {
                zone.addEventListener(ev, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (ev) {
                zone.addEventListener(ev, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zone.classList.remove('is-dragover');
                });
            });
            zone.addEventListener('drop', function (e) {
                var files = e.dataTransfer && e.dataTransfer.files;
                if (!files || !files.length) return;
                try {
                    var dt = new DataTransfer();
                    dt.items.add(files[0]);
                    input.files = dt.files;
                } catch (_) {}
                renderFile(files[0]);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLetterDropzones);
    } else {
        initLetterDropzones();
    }
    document.addEventListener('livewire:navigated', initLetterDropzones);
})();
</script>
@endonce
