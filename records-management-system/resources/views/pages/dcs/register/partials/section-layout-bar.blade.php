{{--
  DCS PARTIAL: Horizontal per-section tab bar + controller for Register & Edit.
  Uses data-reg-h-hidden="1" so it never conflicts with register JS toggling style.display.
--}}
<div class="reg-section-tabs-bar" id="regSectionTabsBar" hidden>
    <div class="reg-section-tabs-scroll" id="regSectionTabsList" role="tablist" aria-label="Registration sections"></div>
    <div class="reg-section-tabs-nav">
        <span class="reg-section-tabs-counter" id="regSectionCounter"></span>
        <button type="button" class="reg-section-step-btn" id="regSectionPrev" title="Previous section">
            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
            <span>Prev</span>
        </button>
        <button type="button" class="reg-section-step-btn is-next" id="regSectionNext" title="Next section">
            <span>Next</span>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </button>
    </div>
</div>

<script>
(function () {
    var STORAGE_KEY = 'dcs.register.layoutMode';
    var SECTION_DEFS = [
        { key: 'supersede', ids: ['section-supersede'], label: 'Superseded Doc', icon: 'fa-solid fa-rotate' },
        { key: 'dcn', ids: ['section-2'], label: 'Change Notice (DCN)', icon: 'fa-solid fa-file-pen' },
        { key: 'syllabi', ids: ['section-syllabi'], label: 'Syllabi', icon: 'fa-solid fa-book-open' },
        { key: 'drf', ids: ['section-1'], label: 'Request Form (DRF)', icon: 'fa-solid fa-file-lines' },
        { key: 'approval', ids: ['section-approval-toggle', 'section-approval'], label: 'Approval', icon: 'fa-solid fa-stamp' },
        { key: 'masterlist', ids: ['section-3'], label: 'Masterlist', icon: 'fa-solid fa-list-check' },
        { key: 'retrieval', ids: ['section-4'], label: 'Retrieval', icon: 'fa-solid fa-box-archive' },
        { key: 'distribution', ids: ['section-5'], label: 'Distribution', icon: 'fa-solid fa-share-nodes' }
    ];

    function initRegLayoutSwitcher() {
        var trigger = document.getElementById('regLayoutTrigger');
        var bar = document.getElementById('regSectionTabsBar');
        var listEl = document.getElementById('regSectionTabsList');
        var counterEl = document.getElementById('regSectionCounter');
        var prevBtn = document.getElementById('regSectionPrev');
        var nextBtn = document.getElementById('regSectionNext');
        var form = document.getElementById('masterForm');
        if (!trigger || !bar || !listEl || !form) return;
        if (trigger.dataset.regLayoutBound === '1') return;
        trigger.dataset.regLayoutBound = '1';

        var mode = 'default';
        try {
            var saved = localStorage.getItem(STORAGE_KEY);
            if (saved === 'horizontal' || saved === 'default') mode = saved;
        } catch (e) {}

        var activeKey = null;
        var errCheckTimer = null;
        var lastAutoJumpErrorSig = '';
        var lastEnabledSig = '';
        var tabButtonsByKey = {};
        var ERROR_SELECTOR = '.reg-field-error, .reg-input-error, .is-invalid, .input-error, .field-error, .invalid-feedback:not(:empty), [aria-invalid="true"]';

        function isVisibleErrorNode(el) {
            if (!el) return false;
            if (el.hidden) return false;
            if (el.style && el.style.display && el.style.display.trim().toLowerCase() === 'none') return false;
            return true;
        }

        function sectionFirstErrorEl(def) {
            for (var i = 0; i < def.ids.length; i++) {
                var el = document.getElementById(def.ids[i]);
                if (!el) continue;
                var hits = el.querySelectorAll(ERROR_SELECTOR);
                for (var j = 0; j < hits.length; j++) {
                    if (isVisibleErrorNode(hits[j])) return hits[j];
                }
            }
            return null;
        }

        function isSectionEnabled(def) {
            for (var i = 0; i < def.ids.length; i++) {
                var el = document.getElementById(def.ids[i]);
                if (!el) continue;
                var inlineDisp = (el.style && el.style.display) ? el.style.display.trim().toLowerCase() : '';
                if (inlineDisp !== 'none' && !el.hidden) {
                    return true;
                }
            }
            return false;
        }

        function getEnabledDefs() {
            return SECTION_DEFS.filter(isSectionEnabled);
        }

        function clearHorizontalHiding() {
            SECTION_DEFS.forEach(function (def) {
                def.ids.forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) el.removeAttribute('data-reg-h-hidden');
                });
            });
        }

        function updateTriggerUI() {
            trigger.querySelectorAll('[data-reg-layout-mode]').forEach(function (btn) {
                var isAct = btn.getAttribute('data-reg-layout-mode') === mode;
                btn.classList.toggle('is-active', isAct);
                btn.setAttribute('aria-pressed', isAct ? 'true' : 'false');
            });
        }

        function syncVisibleSections() {
            SECTION_DEFS.forEach(function (def) {
                var isCurrent = def.key === activeKey;
                def.ids.forEach(function (id) {
                    var el = document.getElementById(id);
                    if (!el) return;
                    if (isCurrent) {
                        el.removeAttribute('data-reg-h-hidden');
                    } else {
                        el.setAttribute('data-reg-h-hidden', '1');
                    }
                });
            });
        }

        function syncActiveTabUI(enabled) {
            var activeIdx = -1;
            for (var i = 0; i < enabled.length; i++) {
                var def = enabled[i];
                var isAct = def.key === activeKey;
                if (isAct) activeIdx = i;
                var btn = tabButtonsByKey[def.key];
                if (btn) {
                    btn.classList.toggle('is-active', isAct);
                    btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
                }
            }
            if (counterEl) {
                counterEl.textContent = (activeIdx + 1) + ' / ' + enabled.length;
            }
            if (prevBtn) prevBtn.disabled = activeIdx <= 0;
            if (nextBtn) nextBtn.disabled = activeIdx >= enabled.length - 1;
        }

        function syncErrorBadges(enabled) {
            enabled.forEach(function (def) {
                var btn = tabButtonsByKey[def.key];
                if (!btn) return;
                var hasErr = !!sectionFirstErrorEl(def);
                btn.classList.toggle('has-error', hasErr);
                var badge = btn.querySelector('.reg-section-tab-err');
                if (hasErr && !badge) {
                    badge = document.createElement('span');
                    badge.className = 'reg-section-tab-err';
                    badge.title = 'This section has validation errors';
                    badge.setAttribute('aria-label', 'Has error');
                    badge.textContent = '!';
                    btn.appendChild(badge);
                } else if (!hasErr && badge) {
                    badge.remove();
                }
            });
        }

        function switchToKey(nextKey) {
            if (activeKey === nextKey) return;
            activeKey = nextKey;
            syncVisibleSections();
            syncActiveTabUI(getEnabledDefs());
        }

        function resolveSectionLabel(def) {
            if (def.key !== 'syllabi') return def.label;
            var raw = '';
            var subSel = document.getElementById('subTypeDocument')
                || document.getElementById('subType')
                || document.querySelector('select[name="sub_type_id"], select[name="subTypeId"]');
            if (subSel && subSel.selectedIndex >= 0 && subSel.options[subSel.selectedIndex]) {
                raw = String(subSel.options[subSel.selectedIndex].textContent || '').trim();
            }
            if (!raw || /^select\b/i.test(raw)) {
                var hdr = document.querySelector('#section-syllabi .reg-card-header span');
                if (hdr) raw = String(hdr.textContent || '').trim();
            }
            var low = raw.toLowerCase();
            if (/\btos\b|table of spec/i.test(low)) return 'TOS';
            if (/syllab/i.test(low)) return 'Syllabi';
            return raw || def.label;
        }

        function render(refreshErrors, resetToFirst) {
            updateTriggerUI();

            if (mode !== 'horizontal') {
                bar.hidden = true;
                clearHorizontalHiding();
                return;
            }

            var enabled = getEnabledDefs();
            if (enabled.length === 0) {
                bar.hidden = true;
                clearHorizontalHiding();
                return;
            }

            var activeIdx = -1;
            if (!resetToFirst) {
                for (var i = 0; i < enabled.length; i++) {
                    if (enabled[i].key === activeKey) {
                        activeIdx = i;
                        break;
                    }
                }
            }
            if (activeIdx < 0) {
                activeIdx = 0;
                activeKey = enabled[0].key;
            }

            bar.hidden = false;
            syncVisibleSections();

            // Only rebuild tab DOM when the set of enabled sections or labels actually changes.
            var enabledSig = enabled.map(function (d) { return d.key + ':' + resolveSectionLabel(d); }).join(',');
            if (enabledSig !== lastEnabledSig) {
                lastEnabledSig = enabledSig;
                tabButtonsByKey = {};
                listEl.innerHTML = '';
                enabled.forEach(function (def, idx) {
                    var tabLabel = resolveSectionLabel(def);
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'reg-section-tab';
                    btn.setAttribute('role', 'tab');
                    btn.innerHTML =
                        '<span class="reg-section-tab-num">' + (idx + 1) + '</span>' +
                        '<i class="' + def.icon + '" aria-hidden="true"></i>' +
                        '<span>' + tabLabel + '</span>';
                    btn.addEventListener('mousedown', function (e) {
                        if (e.button !== 0) return;
                        switchToKey(def.key);
                    });
                    btn.addEventListener('click', function () {
                        switchToKey(def.key);
                    });
                    tabButtonsByKey[def.key] = btn;
                    listEl.appendChild(btn);
                });
                refreshErrors = true;
            }

            syncActiveTabUI(enabled);
            if (refreshErrors !== false) {
                syncErrorBadges(enabled);
            }
        }

        function jumpToFirstErrorSection(forceJump) {
            if (mode !== 'horizontal') return;
            var enabled = getEnabledDefs();
            var firstErrDef = null;
            var firstErrEl = null;
            var sigParts = [];
            enabled.forEach(function (def) {
                var hit = sectionFirstErrorEl(def);
                if (hit) {
                    sigParts.push(def.key + ':' + (hit.textContent || hit.id || hit.name || '1').trim().slice(0, 30));
                    if (!firstErrDef) {
                        firstErrDef = def;
                        firstErrEl = hit;
                    }
                }
            });
            syncErrorBadges(enabled);
            var sig = sigParts.join('|');
            if (!firstErrDef) {
                lastAutoJumpErrorSig = '';
                return;
            }
            if (!forceJump && sig === lastAutoJumpErrorSig) {
                return;
            }
            lastAutoJumpErrorSig = sig;
            if (activeKey !== firstErrDef.key) {
                activeKey = firstErrDef.key;
                syncVisibleSections();
                syncActiveTabUI(enabled);
            }
            if (firstErrEl && typeof firstErrEl.scrollIntoView === 'function') {
                requestAnimationFrame(function () {
                    try {
                        firstErrEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        if (typeof firstErrEl.focus === 'function' && firstErrEl.tabIndex >= 0) {
                            firstErrEl.focus({ preventScroll: true });
                        }
                    } catch (e) {}
                });
            }
        }

        trigger.querySelectorAll('[data-reg-layout-mode]').forEach(function (btn) {
            var applyMode = function () {
                var nextMode = btn.getAttribute('data-reg-layout-mode');
                if (nextMode !== 'default' && nextMode !== 'horizontal') return;
                if (mode === nextMode) return;
                mode = nextMode;
                try { localStorage.setItem(STORAGE_KEY, mode); } catch (e) {}
                render(true, false);
                if (mode === 'horizontal') {
                    jumpToFirstErrorSection(true);
                }
            };
            btn.addEventListener('mousedown', function (e) {
                if (e.button === 0) applyMode();
            });
            btn.addEventListener('click', applyMode);
        });

        if (prevBtn) {
            var goPrev = function () {
                var enabled = getEnabledDefs();
                var idx = enabled.findIndex(function (d) { return d.key === activeKey; });
                if (idx > 0) switchToKey(enabled[idx - 1].key);
            };
            prevBtn.addEventListener('mousedown', function (e) {
                if (e.button === 0 && !prevBtn.disabled) {
                    e.preventDefault();
                    goPrev();
                }
            });
            prevBtn.addEventListener('click', function (e) {
                if (e.detail === 0) goPrev();
            });
        }

        if (nextBtn) {
            var goNext = function () {
                var enabled = getEnabledDefs();
                var idx = enabled.findIndex(function (d) { return d.key === activeKey; });
                if (idx >= 0 && idx < enabled.length - 1) switchToKey(enabled[idx + 1].key);
            };
            nextBtn.addEventListener('mousedown', function (e) {
                if (e.button === 0 && !nextBtn.disabled) {
                    e.preventDefault();
                    goNext();
                }
            });
            nextBtn.addEventListener('click', function (e) {
                if (e.detail === 0) goNext();
            });
        }

        // Watch section visibility changes driven by checklists / version type / doc type.
        // Run synchronously inside the microtask (before next paint) so sections appear with zero delay.
        var observer = new MutationObserver(function () {
            if (mode === 'horizontal') render(false, false);
        });
        SECTION_DEFS.forEach(function (def) {
            def.ids.forEach(function (id) {
                var el = document.getElementById(id);
                if (el) {
                    observer.observe(el, { attributes: true, attributeFilter: ['style', 'hidden'] });
                }
            });
        });

        // If native HTML5 validation fails on a field in a hidden tab, jump directly to that section.
        form.addEventListener('invalid', function (e) {
            if (mode !== 'horizontal' || !e.target) return;
            var card = e.target.closest ? e.target.closest('.reg-card') : null;
            if (!card || !card.id) return;
            for (var i = 0; i < SECTION_DEFS.length; i++) {
                if (SECTION_DEFS[i].ids.indexOf(card.id) !== -1) {
                    switchToKey(SECTION_DEFS[i].key);
                    syncErrorBadges(getEnabledDefs());
                    try {
                        e.target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        e.target.focus({ preventScroll: true });
                    } catch (err) {}
                    break;
                }
            }
        }, true);

        // Watch for custom JS validation error nodes/classes inside #masterForm (ignoring the tab bar itself).
        var errObserver = new MutationObserver(function (mutations) {
            if (mode !== 'horizontal') return;
            var relevant = false;
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                if (bar.contains(m.target)) continue;
                if (m.type === 'attributes') {
                    if (m.attributeName === 'aria-invalid' ||
                        (m.target.classList && (
                            m.target.classList.contains('reg-input-error') ||
                            m.target.classList.contains('is-invalid') ||
                            m.target.classList.contains('input-error') ||
                            m.target.classList.contains('reg-field-error') ||
                            m.target.classList.contains('field-error')
                        ))) {
                        relevant = true;
                        break;
                    }
                } else if (m.type === 'childList') {
                    var list = m.addedNodes;
                    for (var j = 0; j < list.length; j++) {
                        var n = list[j];
                        if (n && n.nodeType === 1 && (n.matches(ERROR_SELECTOR) || n.querySelector(ERROR_SELECTOR))) {
                            relevant = true;
                            break;
                        }
                    }
                    if (!relevant) {
                        var rem = m.removedNodes;
                        for (var k = 0; k < rem.length; k++) {
                            var rn = rem[k];
                            if (rn && rn.nodeType === 1 && (rn.matches(ERROR_SELECTOR) || rn.querySelector(ERROR_SELECTOR))) {
                                relevant = true;
                                break;
                            }
                        }
                    }
                    if (relevant) break;
                }
            }
            if (!relevant) return;
            if (errCheckTimer) clearTimeout(errCheckTimer);
            errCheckTimer = setTimeout(function () {
                jumpToFirstErrorSection(false);
            }, 30);
        });
        errObserver.observe(form, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['class', 'aria-invalid']
        });

        form.addEventListener('submit', function () {
            if (mode !== 'horizontal') return;
            setTimeout(function () { jumpToFirstErrorSection(true); }, 50);
        });

        window.regRevealErrorSection = function () {
            jumpToFirstErrorSection(true);
        };

        window.regSyncSectionLayout = function (resetToFirst) {
            render(false, !!resetToFirst);
        };

        render(true, false);
        // Re-sync shortly after register page JS finishes restoring initial state/prefills.
        setTimeout(function () {
            render(true, false);
            jumpToFirstErrorSection(false);
        }, 250);
        setTimeout(function () {
            render(true, false);
            jumpToFirstErrorSection(false);
        }, 800);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRegLayoutSwitcher);
    } else {
        initRegLayoutSwitcher();
    }
    document.addEventListener('livewire:navigated', initRegLayoutSwitcher);
})();
</script>
