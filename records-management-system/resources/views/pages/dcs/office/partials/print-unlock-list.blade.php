{{--
  DCS PARTIAL: Office Intake partial (print-unlock-list.blade.php)
  FILE: resources/views/pages/dcs/office/partials/print-unlock-list.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Same print-ready poll for the lock icons on My DRF and My DCN.
--}}
<script>
(function () {
    if (window.__ofiPrintUnlockListInit) {
        if (typeof window.__ofiPrintUnlockListBoot === 'function') {
            window.__ofiPrintUnlockListBoot();
        }
        return;
    }
    window.__ofiPrintUnlockListInit = true;

    var timer = null;
    var busy = false;
    var activeMs = 4500 + Math.floor(Math.random() * 1000);
    var hiddenMs = 30000;

    function pendingPrint() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-print-watch], [data-print-locked]'));
    }
    function pendingEdit() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-edit-watch]'));
    }
    function pendingStatus() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-status-watch]'));
    }
    function hasPending() {
        return pendingPrint().length > 0 || pendingEdit().length > 0 || pendingStatus().length > 0;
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
    async function tick() {
        if (busy) return;
        if (typeof document !== 'undefined' && document.hidden) return;
        var printNodes = pendingPrint();
        var editNodes = pendingEdit();
        var statusNodes = pendingStatus();
        if (!printNodes.length && !editNodes.length && !statusNodes.length) {
            clearTimer();
            return;
        }

        // Group locked/watched nodes by intake type (drf / dcn)
        var byType = {};
        function ensureBucket(type) {
            if (!byType[type]) byType[type] = { print: [], edit: [], status: [], ids: {} };
            return byType[type];
        }
        printNodes.forEach(function (node) {
            var type = node.getAttribute('data-intake-type');
            var id = node.getAttribute('data-intake-id');
            if (!type || !id) return;
            var b = ensureBucket(type);
            b.print.push(node);
            b.ids[id] = true;
        });
        editNodes.forEach(function (node) {
            var type = node.getAttribute('data-intake-type');
            var id = node.getAttribute('data-intake-id');
            if (!type || !id) return;
            var b = ensureBucket(type);
            b.edit.push(node);
            b.ids[id] = true;
        });
        statusNodes.forEach(function (node) {
            var type = node.getAttribute('data-intake-type');
            var id = node.getAttribute('data-intake-id');
            if (!type || !id) return;
            var b = ensureBucket(type);
            b.status.push(node);
            b.ids[id] = true;
        });

        var types = Object.keys(byType);
        if (!types.length) return;

        busy = true;
        try {
            await Promise.all(types.map(async function (type) {
                var bucket = byType[type];
                var ids = Object.keys(bucket.ids).join(',');
                if (!ids) return;
                var url = '/dcs/api/office-intake/' + encodeURIComponent(type)
                    + '/print-ready?ids=' + encodeURIComponent(ids)
                    + '&_t=' + Date.now();
                var res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                var data = await res.json();
                var ready = data && Array.isArray(data.ready) ? data.ready.map(String) : [];
                var editReady = data && Array.isArray(data.edit_ready) ? data.edit_ready.map(String) : [];
                var statuses = (data && data.statuses && typeof data.statuses === 'object') ? data.statuses : {};

                if (bucket.print.length) {
                    bucket.print.forEach(function (node) {
                        if (!node.isConnected) return;
                        var id = String(node.getAttribute('data-intake-id') || '');
                        var printUrl = node.getAttribute('data-print-url') || '#';
                        var isReady = ready.indexOf(id) !== -1;
                        var isLockedNow = node.getAttribute('data-print-locked') !== '0';
                        var row = node.closest('tr');
                        var st = statuses[id] || null;
                        var isFinished = !!(st && (st.key === 'registered' || st.key === 'rejected'));

                        if (isReady && isLockedNow) {
                            var link = document.createElement('a');
                            link.className = 'ofi-icon-action';
                            link.href = printUrl;
                            link.target = '_blank';
                            link.title = 'Print';
                            if (!isFinished) {
                                link.setAttribute('data-print-watch', '');
                                link.setAttribute('data-print-locked', '0');
                                link.setAttribute('data-intake-type', type);
                                link.setAttribute('data-intake-id', id);
                                link.setAttribute('data-print-url', printUrl);
                            }
                            link.innerHTML = '<i class="fa-solid fa-print"></i><span>Print</span>';
                            node.replaceWith(link);
                            if (row && !st) {
                                var pill = row.querySelector('[data-status-pill]');
                                if (pill) {
                                    pill.className = 'ofi-status-pill is-print-ready';
                                    pill.textContent = 'Ready to print';
                                }
                            }
                        } else if (!isReady && !isLockedNow) {
                            var span = document.createElement('span');
                            span.className = 'ofi-print-locked ofi-icon-action is-locked';
                            span.title = 'Print stays locked until RFIU notifies you to print and sign.';
                            if (!isFinished) {
                                span.setAttribute('data-print-watch', '');
                                span.setAttribute('data-print-locked', '1');
                                span.setAttribute('data-intake-type', type);
                                span.setAttribute('data-intake-id', id);
                                span.setAttribute('data-print-url', printUrl);
                            }
                            span.innerHTML = '<i class="fa-solid fa-print"></i><span>Locked</span>';
                            node.replaceWith(span);
                        } else if (isFinished) {
                            node.removeAttribute('data-print-watch');
                            node.removeAttribute('data-print-locked');
                        }
                    });
                }

                if (bucket.status.length) {
                    bucket.status.forEach(function (pill) {
                        if (!pill.isConnected) return;
                        var id = String(pill.getAttribute('data-intake-id') || '');
                        var st = statuses[id];
                        if (!st || !st.cls || !st.label) return;
                        pill.className = 'ofi-status-pill ' + st.cls;
                        pill.textContent = st.label;
                        if (st.key === 'registered' || st.key === 'rejected') {
                            pill.removeAttribute('data-status-watch');
                            var row = pill.closest('tr');
                            if (row) {
                                var editLink = row.querySelector('[data-edit-link]');
                                if (editLink) editLink.remove();
                                var editCell = row.querySelector('[data-edit-watch]');
                                if (editCell) editCell.removeAttribute('data-edit-watch');
                                var queuedPill = row.querySelector('.ofi-status-pill.is-queued');
                                if (queuedPill) queuedPill.remove();
                            }
                        }
                    });
                }

                if (editReady.length) {
                    bucket.edit.forEach(function (cell) {
                        if (!cell.isConnected) return;
                        var id = String(cell.getAttribute('data-intake-id') || '');
                        if (editReady.indexOf(id) === -1) return;
                        cell.removeAttribute('data-edit-watch');
                        var editUrl = cell.getAttribute('data-edit-url');
                        if (editUrl && !cell.querySelector('[data-edit-link]')) {
                            var editLink = document.createElement('a');
                            editLink.className = 'ofi-icon-action is-accent';
                            editLink.setAttribute('data-edit-link', '');
                            editLink.href = editUrl;
                            editLink.title = 'Edit form';
                            editLink.innerHTML = '<i class="fa-solid fa-pen"></i><span>Edit</span>';
                            var viewLink = cell.querySelector('a.ofi-icon-action');
                            if (viewLink && viewLink.nextSibling) {
                                cell.insertBefore(editLink, viewLink.nextSibling);
                            } else {
                                cell.appendChild(editLink);
                            }
                        }
                        var row = cell.closest('tr');
                        var pill = row ? row.querySelector('[data-status-pill]') : null;
                        if (pill) {
                            pill.className = 'ofi-status-pill is-correction';
                            pill.textContent = 'Needs correction';
                        }
                    });
                }
            }));
            if (!hasPending()) clearTimer();
        } catch (e) {
            // Keep polling on transient network errors.
        } finally {
            busy = false;
        }
    }

    function boot() {
        clearTimer();
        if (!hasPending()) return;
        schedule(document.hidden ? hiddenMs : activeMs);
        tick();
    }

    window.__ofiPrintUnlockListBoot = boot;

    document.addEventListener('visibilitychange', function () {
        if (!hasPending()) {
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
    document.addEventListener('livewire:navigated', boot);
    document.addEventListener('livewire:init', function () {
        if (window.Livewire && typeof window.Livewire.hook === 'function') {
            window.Livewire.hook('commit', function (_ref) {
                if (_ref && typeof _ref.succeed === 'function') {
                    _ref.succeed(function () {
                        queueMicrotask(function () {
                            if (hasPending()) {
                                if (!timer) schedule(document.hidden ? hiddenMs : activeMs);
                                tick();
                            } else {
                                clearTimer();
                            }
                        });
                    });
                }
            });
        }
    });
    window.addEventListener('focus', function () {
        if (hasPending()) {
            if (!timer) schedule(activeMs);
            tick();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
</script>
