@php
    $rmsUiScalingEnabled = \App\Helpers\UiScalingHelper::isEnabledForUser(auth()->user());
@endphp
<style>
    @media print {
        :root {
            zoom: 1 !important;
        }
    }
</style>
<script>
    (function () {
        var BASE_WIDTH = 1920;
        var MIN_SCALE = 0.72;
        var MAX_SCALE = 1;
        var MIN_DESKTOP_WIDTH = 1024;

        var enabled = {{ $rmsUiScalingEnabled ? 'true' : 'false' }};

        if (window.__rmsViewportScaler && typeof window.RMS_SET_VIEWPORT_SCALING === 'function') {
            window.RMS_SET_VIEWPORT_SCALING(enabled);
            return;
        }

        var isApplying = false;
        var resizeRaf = null;
        var lastScale = null;

        function isTouchPrimaryDevice() {
            if (!window.matchMedia) return false;
            return window.matchMedia('(pointer: coarse)').matches
                || window.matchMedia('(hover: none)').matches;
        }

        function computeAndApply(force) {
            if (isApplying) return;
            isApplying = true;

            try {
                var root = document.documentElement;
                root.setAttribute('data-rms-scaling', enabled ? 'on' : 'off');

                if (!enabled || isTouchPrimaryDevice()) {
                    root.style.zoom = '';
                    root.style.setProperty('--rms-ui-scale', '1');
                    lastScale = 1;
                    return;
                }

                // Read native unzoomed viewport width in a single synchronous tick
                // to avoid Chromium's zoom-induced innerWidth feedback loop.
                var prevZoom = root.style.zoom;
                root.style.zoom = '';
                var viewportWidth = window.innerWidth || root.clientWidth || BASE_WIDTH;

                if (viewportWidth < MIN_DESKTOP_WIDTH) {
                    root.style.zoom = '';
                    root.style.setProperty('--rms-ui-scale', '1');
                    lastScale = 1;
                    return;
                }

                var rawScale = viewportWidth / BASE_WIDTH;
                var clamped = Math.max(MIN_SCALE, Math.min(MAX_SCALE, rawScale));
                var scale = Math.round(clamped * 10000) / 10000;

                if (!force && lastScale !== null && Math.abs(scale - lastScale) < 0.001 && prevZoom) {
                    root.style.zoom = prevZoom;
                    return;
                }

                root.style.zoom = scale < 1 ? String(scale) : '';
                root.style.setProperty('--rms-ui-scale', String(scale));
                lastScale = scale;
            } finally {
                isApplying = false;
            }
        }

        window.RMS_SET_VIEWPORT_SCALING = function (nextEnabled) {
            enabled = !!nextEnabled;
            lastScale = null;
            computeAndApply(true);
        };

        window.__rmsViewportScaler = {
            apply: function () {
                lastScale = null;
                computeAndApply(true);
            },
        };

        function reapplyScaling() {
            lastScale = null;
            computeAndApply(true);
        }

        computeAndApply(true);

        // Livewire SPA navigation (wire:navigate / $this->redirect(..., navigate: true))
        // strips dynamic attributes (style, data-rms-scaling) from <html> and skips
        // re-running identical <head> scripts, so re-apply after every navigation.
        document.addEventListener('livewire:navigated', reapplyScaling);

        // New/background tabs (e.g. redirect links opened from Chatify) may report
        // viewportWidth === 0 during <head> execution before layout or tab activation.
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', reapplyScaling, { once: true });
        }
        window.addEventListener('load', reapplyScaling, { once: true });
        window.addEventListener('pageshow', reapplyScaling);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                reapplyScaling();
            }
        });

        window.addEventListener('resize', function () {
            if (!enabled || isApplying) return;
            if (resizeRaf !== null) {
                cancelAnimationFrame(resizeRaf);
            }
            resizeRaf = requestAnimationFrame(function () {
                resizeRaf = null;
                computeAndApply(false);
            });
        }, { passive: true });

        window.addEventListener('beforeprint', function () {
            document.documentElement.style.zoom = '';
        });

        window.addEventListener('afterprint', function () {
            computeAndApply(true);
        });

        window.addEventListener('rms-viewport-scale-toggled', function (event) {
            var detail = event && event.detail ? event.detail : {};
            if (Array.isArray(detail)) {
                detail = detail[0] || {};
            }
            if (typeof detail.enabled !== 'undefined') {
                window.RMS_SET_VIEWPORT_SCALING(detail.enabled);
            }
        });
    })();
</script>
