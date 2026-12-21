{{--
  DCS PARTIAL: Office Intake partial (print-unlock-watch.blade.php)
  FILE: resources/views/pages/dcs/office/partials/print-unlock-watch.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Polls dcs.api.office-intake.print-ready and unlocks Print and/or Edit in real time.
Pauses while the tab is hidden. The route must stay on EnforceDcsIntakeAllowlist.
--}}
@php
    $watchPrint = ! ($isRegistered ?? false) && ! ($isIntakeReviewer ?? false);
    $watchEdit = ! ($canEdit ?? false) && ! ($isRegistered ?? false) && ! ($isIntakeReviewer ?? false);
@endphp
@if($watchPrint || $watchEdit)
<script>
(function () {
    var timer = null;
    var activeMs = 4500 + Math.floor(Math.random() * 1000);
    var hiddenMs = 30000;

    function printControl() {
        return document.getElementById('ofiPrintControl');
    }
    function actionsContainer() {
        return document.getElementById('ofiShowActions');
    }
    function isPrintWatched() {
        var node = printControl();
        return !!(node && node.getAttribute('data-print-url'));
    }
    function isPrintLocked() {
        var node = printControl();
        return !!(node && node.getAttribute('data-locked') === '1');
    }
    function isEditLocked() {
        var box = actionsContainer();
        return !!(box && box.getAttribute('data-edit-locked') === '1');
    }
    function clearTimer() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
    }
    function schedule(ms) {
        clearTimer();
        timer = setInterval(tick, ms);
    }
    function unlockPrint(node, remarksInfo) {
        var printUrl = node.getAttribute('data-print-url');
        if (!printUrl) return;
        var link = document.createElement('a');
        link.id = 'ofiPrintControl';
        link.href = printUrl;
        link.target = '_blank';
        link.className = 'reg-btn reg-btn-save';
        link.setAttribute('data-locked', '0');
        link.setAttribute('data-intake-id', node.getAttribute('data-intake-id') || '');
        link.setAttribute('data-status-url', node.getAttribute('data-status-url') || '');
        link.setAttribute('data-print-url', printUrl);
        link.setAttribute('data-lock-title', node.getAttribute('data-lock-title') || 'Print stays locked until RFIU notifies you to print and sign.');
        link.innerHTML = '<i class="fa-solid fa-print"></i> Print form';
        node.replaceWith(link);
        var hint = document.getElementById('ofiPrintHint');
        if (hint) hint.remove();
        if (remarksInfo && remarksInfo.html && !document.querySelector('.ofi-print-remarks-alert')) {
            var alertEl = document.createElement('div');
            alertEl.className = 'ofi-alert ofi-print-remarks-alert';
            alertEl.setAttribute('role', 'status');
            alertEl.style.cssText = 'background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a;';
            alertEl.innerHTML = ''
                + '<i class="fa-solid fa-note-sticky" aria-hidden="true" style="color:#1d4ed8;"></i>'
                + '<div class="ofi-alert-body">'
                + '<strong>RFIU remarks (Ready to print &amp; sign)</strong>'
                + '<span>' + remarksInfo.html + '</span>'
                + '</div>';
            var banner = document.getElementById('ofiLockBanner');
            if (banner && banner.parentNode) {
                banner.parentNode.insertBefore(alertEl, banner);
            }
        }
    }
    function lockPrint(node) {
        var printUrl = node.getAttribute('data-print-url') || '';
        var lockTitle = node.getAttribute('data-lock-title') || 'Print stays locked until RFIU notifies you to print and sign.';
        var span = document.createElement('span');
        span.id = 'ofiPrintControl';
        span.className = 'reg-btn reg-btn-save ofi-print-locked';
        span.title = lockTitle;
        span.setAttribute('data-locked', '1');
        span.setAttribute('data-intake-id', node.getAttribute('data-intake-id') || '');
        span.setAttribute('data-status-url', node.getAttribute('data-status-url') || '');
        span.setAttribute('data-print-url', printUrl);
        span.setAttribute('data-lock-title', lockTitle);
        span.innerHTML = '<i class="fa-solid fa-print"></i> Print form';
        node.replaceWith(span);
    }
    function unlockEdit(box, reasonInfo) {
        box.setAttribute('data-edit-locked', '0');
        var editUrl = box.getAttribute('data-edit-url');
        if (editUrl && !document.getElementById('ofiEditControl')) {
            var link = document.createElement('a');
            link.id = 'ofiEditControl';
            link.href = editUrl;
            link.className = 'reg-btn reg-btn-save';
            link.innerHTML = '<i class="fa-solid fa-pen"></i> Edit form';
            box.insertBefore(link, box.firstChild);
        }
        var banner = document.getElementById('ofiLockBanner');
        if (banner && !banner.classList.contains('is-registered')) {
            banner.classList.add('is-edit');
            banner.innerHTML = ''
                + '<i class="fa-solid fa-unlock" aria-hidden="true"></i>'
                + '<div class="ofi-lock-banner-body">'
                + '<strong>Editing enabled</strong>'
                + '<span>RFIU enabled editing so you can correct and resubmit this form.</span>'
                + '</div>';
        }
        if (reasonInfo && reasonInfo.html && !document.querySelector('.ofi-correction-alert')) {
            var alertEl = document.createElement('div');
            alertEl.className = 'ofi-alert err ofi-correction-alert';
            alertEl.setAttribute('role', 'status');
            alertEl.innerHTML = ''
                + '<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>'
                + '<div class="ofi-alert-body">'
                + '<strong>RFIU asked for corrections</strong>'
                + '<span>' + reasonInfo.html + '</span>'
                + '</div>';
            var anchor = document.getElementById('ofiPrintHint') || banner;
            if (anchor && anchor.parentNode) {
                anchor.parentNode.insertBefore(alertEl, anchor);
            }
        }
    }
    async function tick() {
        if (typeof document !== 'undefined' && document.hidden) return;
        var watchPrint = isPrintWatched();
        var needEdit = isEditLocked();
        if (!watchPrint && !needEdit) {
            clearTimer();
            return;
        }
        var pNode = printControl();
        var aBox = actionsContainer();
        var statusUrl = (aBox && aBox.getAttribute('data-status-url')) || (pNode && pNode.getAttribute('data-status-url'));
        var intakeId = String((aBox && aBox.getAttribute('data-intake-id')) || (pNode && pNode.getAttribute('data-intake-id')) || '');
        if (!statusUrl || !intakeId) return;
        try {
            var sep = statusUrl.indexOf('?') === -1 ? '?' : '&';
            var res = await fetch(statusUrl + sep + '_t=' + Date.now(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!res.ok) return;
            var data = await res.json();
            var ready = data && Array.isArray(data.ready) ? data.ready.map(String) : [];
            var editReady = data && Array.isArray(data.edit_ready) ? data.edit_ready.map(String) : [];
            var editReasons = (data && data.edit_reasons && typeof data.edit_reasons === 'object') ? data.edit_reasons : {};
            var printRemarks = (data && data.print_remarks && typeof data.print_remarks === 'object') ? data.print_remarks : {};
            var statuses = (data && data.statuses && typeof data.statuses === 'object') ? data.statuses : {};
            var curStatus = statuses[intakeId] || null;

            if (watchPrint && pNode) {
                var isReady = ready.indexOf(intakeId) !== -1;
                var lockedNow = pNode.getAttribute('data-locked') === '1';
                if (isReady && lockedNow) {
                    unlockPrint(pNode, printRemarks[intakeId] || null);
                } else if (!isReady && !lockedNow) {
                    lockPrint(pNode);
                }
            }
            if (needEdit && aBox && editReady.indexOf(intakeId) !== -1) {
                unlockEdit(aBox, editReasons[intakeId] || null);
            }
            if (curStatus && curStatus.key === 'registered') {
                var banner = document.getElementById('ofiLockBanner');
                if (banner && !banner.classList.contains('is-registered')) {
                    banner.classList.remove('is-edit');
                    banner.classList.add('is-registered');
                    banner.innerHTML = ''
                        + '<i class="fa-solid fa-circle-check" aria-hidden="true"></i>'
                        + '<div class="ofi-lock-banner-body">'
                        + '<strong>Registered</strong>'
                        + '<span>This form has been registered by RFIU.</span>'
                        + '</div>';
                }
                var editBtn = document.getElementById('ofiEditControl');
                if (editBtn) editBtn.remove();
                clearTimer();
                return;
            }
        } catch (e) {}
    }

    document.addEventListener('visibilitychange', function () {
        if (!isPrintWatched() && !isEditLocked()) {
            clearTimer();
            return;
        }
        if (document.hidden) {
            schedule(hiddenMs);
            return;
        }
        schedule(activeMs);
        tick();
    });

    schedule(activeMs);
    tick();
})();
</script>
@endif
