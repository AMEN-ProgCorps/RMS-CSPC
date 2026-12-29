{{--
  DCS PARTIAL: Optional Document Link for Review (DRF & DCN create/edit)
  FILE: resources/views/pages/dcs/office/partials/review-link-field.blade.php
--}}
@php
    $reviewLinkValue = (string) ($value ?? '');
    $reviewLinkId = (string) ($inputId ?? 'reviewDocumentLink');
    $reviewLinkName = (string) ($inputName ?? 'reviewDocumentLink');
    $reviewLinkLabel = (string) ($label ?? 'Document link for review');
    $reviewLinkSubtitle = (string) ($subtitle ?? 'Share a Google Docs / Drive link if you want RFIU to review and comment on the main document before registration.');
    $reviewLinkRequired = ! empty($required);
@endphp
<div class="ofi-review-link-card">
    <div class="ofi-review-link-head">
        <span class="ofi-review-link-icon" aria-hidden="true"><i class="fa-solid fa-link"></i></span>
        <div class="ofi-review-link-meta">
            <div class="ofi-review-link-title-row">
                <label for="{{ $reviewLinkId }}">{{ $reviewLinkLabel }} @if($reviewLinkRequired)<span class="ofi-req">*</span>@endif</label>
                @if($reviewLinkRequired)
                    <span class="ofi-review-link-opt" style="background:#fee2e2;color:#b91c1c;">Required</span>
                @else
                    <span class="ofi-review-link-opt">Optional</span>
                @endif
            </div>
            <p class="ofi-review-link-sub">{{ $reviewLinkSubtitle }}</p>
        </div>
    </div>
    <div class="ofi-review-link-input-row">
        <span class="ofi-review-link-prefix" aria-hidden="true"><i class="fa-solid fa-globe"></i></span>
        <input
            type="url"
            id="{{ $reviewLinkId }}"
            name="{{ $reviewLinkName }}"
            class="ofi-review-link-input"
            value="{{ $reviewLinkValue }}"
            maxlength="2048"
            placeholder="https://docs.google.com/document/d/..."
            autocomplete="off"
            @if($reviewLinkRequired) required @endif
        >
        <a
            href="{{ $reviewLinkValue !== '' ? $reviewLinkValue : '#' }}"
            target="_blank"
            rel="noopener noreferrer"
            class="ofi-review-link-open{{ $reviewLinkValue === '' ? ' is-disabled' : '' }}"
            id="{{ $reviewLinkId }}OpenBtn"
            @if($reviewLinkValue === '') aria-disabled="true" tabindex="-1" @endif
        >
            <i class="fa-solid fa-arrow-up-right-from-square"></i> Open
        </a>
    </div>
    <div class="ofi-review-link-access{{ $reviewLinkValue !== '' ? ' is-active' : '' }}" id="{{ $reviewLinkId }}AccessHint" role="note">
        <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
        <span class="ofi-review-link-access-text">
            Please make sure
            <code class="ofi-review-link-email">documentcontroller@cspc.edu.ph</code>
            has <strong>Commenter</strong> or <strong>Editor</strong> access to this file so RFIU can review and comment.
        </span>
        <button type="button" class="ofi-review-link-copy" id="{{ $reviewLinkId }}CopyEmailBtn" data-copy-email="documentcontroller@cspc.edu.ph" title="Copy email address">
            <i class="fa-regular fa-copy" aria-hidden="true"></i> <span>Copy</span>
        </button>
    </div>
</div>
<style>
.ofi-review-link-card {
    margin: 6px 0 4px;
    padding: 13px 15px;
    border: 1.5px solid #dbe6f7;
    border-radius: 11px;
    background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.ofi-review-link-head {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}
.ofi-review-link-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: #e8f0fe;
    color: #0d2a7a;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.82rem;
    flex-shrink: 0;
    margin-top: 1px;
}
.ofi-review-link-meta {
    min-width: 0;
    flex: 1 1 auto;
}
.ofi-review-link-title-row {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}
.ofi-review-link-title-row label {
    margin: 0 !important;
    font-size: 0.82rem !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    text-transform: none !important;
    letter-spacing: 0 !important;
}
.ofi-review-link-opt {
    display: inline-flex;
    align-items: center;
    padding: 1px 8px;
    border-radius: 999px;
    background: #eef2f7;
    color: #475569;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.ofi-review-link-sub {
    margin: 2px 0 0;
    font-size: 0.76rem;
    color: #64748b;
    line-height: 1.35;
}
.ofi-review-link-input-row {
    display: flex;
    align-items: center;
    gap: 0;
    border: 1.5px solid #cbd5e1;
    border-radius: 9px;
    background: #ffffff;
    overflow: hidden;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.ofi-review-link-input-row:focus-within {
    border-color: #0d2a7a;
    box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.10);
}
.ofi-review-link-prefix {
    padding: 0 10px 0 12px;
    color: #64748b;
    font-size: 0.82rem;
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}
.ofi-review-link-input {
    flex: 1 1 auto !important;
    min-width: 0 !important;
    border: none !important;
    box-shadow: none !important;
    outline: none !important;
    background: transparent !important;
    padding: 9px 10px 9px 0 !important;
    font-size: 0.84rem !important;
    color: #0f172a !important;
}
.ofi-review-link-open {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 8px 13px;
    margin: 3px;
    border-radius: 7px;
    background: #0d2a7a;
    color: #ffffff !important;
    font-size: 0.76rem;
    font-weight: 600;
    text-decoration: none !important;
    flex-shrink: 0;
    transition: background 0.15s ease, opacity 0.15s ease;
}
.ofi-review-link-open:hover {
    background: #163b9e;
}
.ofi-review-link-open.is-disabled {
    background: #e2e8f0;
    color: #94a3b8 !important;
    pointer-events: none;
}
.ofi-review-link-access {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    padding: 8px 11px;
    border-radius: 8px;
    border: 1px solid #dbe6f7;
    background: #f1f6ff;
    color: #334155;
    font-size: 0.76rem;
    line-height: 1.4;
    transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
}
.ofi-review-link-access > i {
    color: #0d2a7a;
    font-size: 0.82rem;
    flex-shrink: 0;
}
.ofi-review-link-access.is-active {
    background: #fffbeb;
    border-color: #fcd34d;
    color: #78350f;
}
.ofi-review-link-access.is-active > i {
    color: #d97706;
}
.ofi-review-link-access-text {
    flex: 1 1 240px;
    min-width: 0;
}
.ofi-review-link-email {
    display: inline-block;
    padding: 1px 6px;
    border-radius: 5px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    color: #0d2a7a;
    font-family: inherit;
    font-size: 0.76rem;
    font-weight: 700;
}
.ofi-review-link-access.is-active .ofi-review-link-email {
    border-color: #f59e0b;
    color: #92400e;
}
.ofi-review-link-copy {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #1e293b;
    font-family: inherit;
    font-size: 0.73rem;
    font-weight: 600;
    cursor: pointer;
    flex-shrink: 0;
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease;
}
.ofi-review-link-copy:hover {
    background: #eff6ff;
    border-color: #93c5fd;
    color: #1d4ed8;
}
.ofi-review-link-copy.is-copied {
    background: #dcfce7;
    border-color: #86efac;
    color: #166534;
}
[data-theme="dark"] .ofi-review-link-card {
    background: #0f172a;
    border-color: #1e293b;
}
[data-theme="dark"] .ofi-review-link-icon {
    background: rgba(59, 130, 246, 0.16);
    color: #60a5fa;
}
[data-theme="dark"] .ofi-review-link-title-row label {
    color: #f1f5f9 !important;
}
[data-theme="dark"] .ofi-review-link-opt {
    background: #1e293b !important;
    color: #94a3b8 !important;
    border: 1px solid #334155 !important;
}
[data-theme="dark"] .ofi-review-link-sub {
    color: #94a3b8 !important;
}
[data-theme="dark"] .ofi-review-link-input-row {
    background: #0b1120 !important;
    border-color: #334155 !important;
}
[data-theme="dark"] .ofi-review-link-prefix {
    color: #64748b !important;
}
[data-theme="dark"] .ofi-review-link-input,
[data-theme="dark"] .ofi-review-link-card input.ofi-review-link-input {
    background: transparent !important;
    color: #f1f5f9 !important;
    caret-color: #f1f5f9 !important;
    -webkit-text-fill-color: #f1f5f9 !important;
}
[data-theme="dark"] .ofi-review-link-input::placeholder {
    color: #64748b !important;
    -webkit-text-fill-color: #64748b !important;
}
[data-theme="dark"] .ofi-review-link-open {
    background: #1e293b;
    border-color: #334155;
    color: #93c5fd;
}
[data-theme="dark"] .ofi-review-link-open.is-disabled {
    background: #111827;
    border-color: #1e293b;
    color: #64748b;
}
[data-theme="dark"] .ofi-review-link-access {
    background: #111827;
    border-color: #1e293b;
    color: #cbd5e1;
}
[data-theme="dark"] .ofi-review-link-access > i {
    color: #60a5fa;
}
[data-theme="dark"] .ofi-review-link-access.is-active {
    background: rgba(180, 83, 9, 0.16);
    border-color: rgba(245, 158, 11, 0.4);
    color: #fde68a;
}
[data-theme="dark"] .ofi-review-link-access.is-active > i {
    color: #fbbf24;
}
[data-theme="dark"] .ofi-review-link-email {
    background: #1e293b;
    border-color: #334155;
    color: #93c5fd;
}
[data-theme="dark"] .ofi-review-link-access.is-active .ofi-review-link-email {
    border-color: rgba(245, 158, 11, 0.5);
    color: #fde68a;
}
[data-theme="dark"] .ofi-review-link-copy {
    background: #1e293b;
    border-color: #334155;
    color: #e2e8f0;
}
[data-theme="dark"] .ofi-review-link-copy:hover {
    background: #273549;
    border-color: #3b82f6;
    color: #93c5fd;
}
[data-theme="dark"] .ofi-review-link-copy.is-copied {
    background: rgba(22, 101, 52, 0.35);
    border-color: #22c55e;
    color: #86efac;
}
</style>
<script>
(function () {
    var inp = document.getElementById(@json($reviewLinkId));
    var btn = document.getElementById(@json($reviewLinkId . 'OpenBtn'));
    var hint = document.getElementById(@json($reviewLinkId . 'AccessHint'));
    var copyBtn = document.getElementById(@json($reviewLinkId . 'CopyEmailBtn'));
    if (!inp || !btn) return;
    function sync() {
        var val = (inp.value || '').trim();
        var ok = /^https?:\/\/.+/i.test(val);
        btn.href = ok ? val : '#';
        btn.classList.toggle('is-disabled', !ok);
        if (hint) {
            hint.classList.toggle('is-active', val.length > 0);
        }
        if (ok) {
            btn.removeAttribute('aria-disabled');
            btn.removeAttribute('tabindex');
        } else {
            btn.setAttribute('aria-disabled', 'true');
            btn.setAttribute('tabindex', '-1');
        }
    }
    inp.addEventListener('input', sync);
    sync();

    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var email = copyBtn.getAttribute('data-copy-email') || 'documentcontroller@cspc.edu.ph';
            var done = function () {
                var lbl = copyBtn.querySelector('span');
                copyBtn.classList.add('is-copied');
                if (lbl) lbl.textContent = 'Copied!';
                setTimeout(function () {
                    copyBtn.classList.remove('is-copied');
                    if (lbl) lbl.textContent = 'Copy';
                }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(email).then(done).catch(function () {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = email;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    }
})();
</script>
