{{--
DCS file: DCS toast. Same look on every DCS screen.
--}}
@props([
    'message' => null,
    'type' => null,
])

@php
    $flashMessage = $message
        ?? session('success')
        ?? session('error')
        ?? session('info')
        ?? ($errors->any() ? $errors->first() : null);
    $flashType = $type
        ?? ((session('error') || ($errors->any() && ! session('success') && ! session('info'))) ? 'error' : 'success');
    $isError = $flashType === 'error';
    $toastTitle = $isError
        ? 'Error'
        : ((session('info') && ! session('success') && ! $message) ? 'Notice' : 'Success');
@endphp

@if($flashMessage)
    <div
        class="dcs-toast {{ $isError ? 'dcs-toast-error' : 'dcs-toast-success' }}"
        id="{{ $isError ? 'errorToast' : 'successToast' }}"
        data-dcs-toast
        role="status"
    >
        <div class="dcs-toast-icon">
            <i class="fa-solid {{ $isError ? 'fa-circle-exclamation' : 'fa-circle-check' }}"></i>
        </div>
        <div class="dcs-toast-content">
            <span class="dcs-toast-title">{{ $toastTitle }}</span>
            <span class="dcs-toast-message">{{ $flashMessage }}</span>
        </div>
        <button type="button" class="dcs-toast-close" onclick="closeToast()">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="dcs-toast-progress"></div>
    </div>
@endif

@once
<script>
(function () {
    if (window.__dcsToastBooted) {
        if (typeof window.__dcsScanToasts === 'function') {
            window.__dcsScanToasts();
        }
        return;
    }
    window.__dcsToastBooted = true;

    var TOAST_MS = 5000;

    function escapeToastHtml(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function toastNodes() {
        return document.querySelectorAll('[data-dcs-toast], .dcs-toast, .reg-toast');
    }

    function dismissToast(el) {
        if (!el) {
            return;
        }
        if (el._dcsToastTimer) {
            clearTimeout(el._dcsToastTimer);
        }
        el.style.animation = 'dcsToastOut 0.3s ease forwards';
        setTimeout(function () { el.remove(); }, 300);
    }

    function bindToast(el) {
        if (!el || el.dataset.dcsToastBound === '1') {
            return;
        }
        el.dataset.dcsToastBound = '1';
        el._dcsToastTimer = setTimeout(function () { dismissToast(el); }, TOAST_MS);
    }

    function scanToasts() {
        toastNodes().forEach(bindToast);
    }

    window.__dcsScanToasts = scanToasts;

    window.closeToast = function () {
        toastNodes().forEach(dismissToast);
    };

    window.dcsShowToast = function (message, type, title) {
        if (!message) {
            return;
        }
        window.closeToast();
        var isError = type === 'error' || type === 'client' || type === 'server';
        var toastTitle = title || (type === 'client' ? 'Client error' : (type === 'server' ? 'Server error' : (isError ? 'Error' : 'Success')));
        var toast = document.createElement('div');
        toast.className = 'dcs-toast ' + (isError ? 'dcs-toast-error' : 'dcs-toast-success');
        toast.id = isError ? 'errorToast' : 'successToast';
        toast.dataset.dcsToast = '';
        toast.setAttribute('role', 'status');
        toast.innerHTML =
            '<div class="dcs-toast-icon"><i class="fa-solid ' + (isError ? 'fa-circle-exclamation' : 'fa-circle-check') + '"></i></div>' +
            '<div class="dcs-toast-content">' +
                '<span class="dcs-toast-title">' + escapeToastHtml(toastTitle) + '</span>' +
                '<span class="dcs-toast-message">' + escapeToastHtml(message) + '</span>' +
            '</div>' +
            '<button type="button" class="dcs-toast-close" onclick="closeToast()"><i class="fa-solid fa-xmark"></i></button>' +
            '<div class="dcs-toast-progress"></div>';
        document.body.appendChild(toast);
        bindToast(toast);
    };

    function diagnosedRequestFailure(status, content) {
        if (typeof window.rmsDiagnoseError === 'function') {
            return window.rmsDiagnoseError(status, content);
        }
        return {
            title: 'Server error',
            message: 'The server could not finish this request.',
            skipDefault: status !== 422,
        };
    }

    document.addEventListener('DOMContentLoaded', scanToasts);
    document.addEventListener('livewire:navigated', scanToasts);
    if (document.readyState !== 'loading') {
        scanToasts();
    }

    document.addEventListener('livewire:init', function () {
        Livewire.on('dcs-toast', function (payload) {
            var data = Array.isArray(payload) ? payload[0] : payload;
            window.dcsShowToast(data && data.message, (data && data.type) || 'success');
        });
        Livewire.on('office-incoming-count', function (payload) {
            var data = Array.isArray(payload) ? payload[0] : payload;
            var count = Math.max(0, parseInt((data && data.count != null) ? data.count : (data ?? 0), 10) || 0);
            window.__dcsApplyIncomingCount(count);
        });
        Livewire.on('office-request-count', function (payload) {
            var data = Array.isArray(payload) ? payload[0] : payload;
            var count = Math.max(0, parseInt((data && data.count != null) ? data.count : (data ?? 0), 10) || 0);
            document.querySelectorAll('[data-ofi-request-badge]').forEach(function (badge) {
                badge.textContent = String(count);
                if (count > 0) {
                    badge.hidden = false;
                    badge.style.display = '';
                } else {
                    badge.hidden = true;
                    badge.style.display = 'none';
                }
            });
        });
        Livewire.hook('commit', function (_ref) {
            var succeed = _ref.succeed;
            succeed(function () { queueMicrotask(scanToasts); });
        });
        Livewire.hook('request', function (_ref) {
            var fail = _ref.fail;
            fail(function (_ref2) {
                var status = _ref2.status;
                var content = _ref2.content;
                var preventDefault = _ref2.preventDefault;
                var diagnosed = diagnosedRequestFailure(status, content);
                var text = ((diagnosed.title || '') + ' ' + (diagnosed.message || '')).toLowerCase();
                var authStatus = Number(status) === 401 || Number(status) === 419;
                if (authStatus && text.indexOf('administrator') === -1) {
                    preventDefault();
                    return;
                }
                if (Number(status) >= 500 && document.querySelector('script[src*="rms-error.js"]')) {
                    return;
                }
                window.dcsShowToast(diagnosed.message, 'error', diagnosed.title);
                if (diagnosed.skipDefault) {
                    preventDefault();
                }
            });
        });
    });

    window.__dcsApplyIncomingCount = function (count) {
        count = Math.max(0, parseInt(count, 10) || 0);
        var badge = document.getElementById('ofiIncomingBadge')
            || document.querySelector('[data-ofi-incoming-badge]');
        if (badge) {
            badge.textContent = String(count);
            if (count > 0) {
                badge.hidden = false;
                badge.style.display = '';
            } else {
                badge.hidden = true;
                badge.style.display = 'none';
            }
        }
        document.querySelectorAll('[data-ofi-incoming-stat]').forEach(function (el) {
            el.textContent = String(count);
        });
    };

    // Chrome back/forward cache freezes the page; refresh Incoming badge from the API.
    var attentionUrl = @json(route('dcs.api.office-intake.attention', absolute: false));
    var syncIncomingBadge = function () {
        if (!document.getElementById('ofiIncomingBadge') && !document.querySelector('[data-ofi-incoming-badge]')) {
            return;
        }
        fetch(attentionUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
        }).then(function (res) {
            return res.ok ? res.json() : null;
        }).then(function (data) {
            if (!data) return;
            window.__dcsApplyIncomingCount(data.incoming_total);
        }).catch(function () {});
    };
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) syncIncomingBadge();
    });
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) syncIncomingBadge();
    });
})();
</script>
@endonce
