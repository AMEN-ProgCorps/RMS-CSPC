function toggleDropdown() {
    const dropdownIcon = document.getElementById('dropdown-icon');
    const dropdown = document.getElementById('dropdown');

    if (!dropdown?.classList.contains('show')) {
        window.dispatchEvent(new CustomEvent('close-notifications'));
        window.dispatchEvent(new CustomEvent('close-urgent-notices'));
    }

    if (dropdownIcon?.classList.contains('rotate')) {
        dropdownIcon.classList.remove('rotate');
        dropdownIcon.classList.toggle('revert');
    } else {
        if (dropdownIcon?.classList.contains('revert')) {
            dropdownIcon.classList.remove('revert');
        }
        dropdownIcon?.classList.add('rotate');
    }

    dropdown?.classList.toggle('show');
}

function closeActionsDropdown() {
    const dropdown = document.getElementById('dropdown');
    const dropdownIcon = document.getElementById('dropdown-icon');
    if (dropdown?.classList.contains('show')) {
        dropdown.classList.remove('show');
        if (dropdownIcon?.classList.contains('rotate')) {
            dropdownIcon.classList.remove('rotate');
            dropdownIcon.classList.add('revert');
        }
    }
}

function persistSidebarState(state) {
    try {
        localStorage.setItem('sidebarState', state);
        localStorage.setItem('dcs-sidebar-collapsed', state === 'imdown' ? '1' : '0');
    } catch (e) {}
    document.cookie = 'sidebarState=' + encodeURIComponent(state) + '; path=/; max-age=31536000; SameSite=Lax';
}

function toggleNavProperties() {
    const navigation = document.getElementById('navigation');
    const navMainIcon = document.getElementById('nav-main-icon');
    const articleContainer = document.getElementById('article-container');
    const dcsToggle = document.getElementById('dcs-sidebar-collapsed');

    if (dcsToggle && !navigation) {
        dcsToggle.checked = !dcsToggle.checked;
        dcsToggle.dispatchEvent(new Event('change'));
        return;
    }

    const toggleNavSection = window.assetPaths?.toggleNavSection ?? '/icons/toggle-nav-section.svg';
    const toggleNavDefault = window.assetPaths?.toggleNavDefault ?? '/icons/toggle-nav-default.svg';

    if (!navigation || !articleContainer) return;

    if (navigation.classList.contains('imup')) {
        navigation.classList.remove('imup');
        navigation.classList.add('imdown');
        articleContainer.classList.remove('imdown');
        articleContainer.classList.add('imup');
        if (navMainIcon) navMainIcon.src = toggleNavSection;
        persistSidebarState('imdown');
    } else {
        navigation.classList.remove('imdown');
        navigation.classList.add('imup');
        articleContainer.classList.remove('imup');
        articleContainer.classList.add('imdown');
        if (navMainIcon) navMainIcon.src = toggleNavDefault;
        persistSidebarState('imup');
    }
}

function resetNavProperties() {
    const navigation = document.getElementById('navigation');
    const navMainIcon = document.getElementById('nav-main-icon');
    const articleContainer = document.getElementById('article-container');
    const dcsToggle = document.getElementById('dcs-sidebar-collapsed');

    if (dcsToggle && !navigation) {
        if (dcsToggle.checked) {
            dcsToggle.checked = false;
            dcsToggle.dispatchEvent(new Event('change'));
        }
        return;
    }

    const toggleNavDefault = window.assetPaths?.toggleNavDefault ?? '/icons/toggle-nav-default.svg';

    if (!navigation || !articleContainer) return;

    navigation.classList.remove('imdown');
    navigation.classList.add('imup');
    articleContainer.classList.remove('imup');
    articleContainer.classList.add('imdown');
    if (navMainIcon) navMainIcon.src = toggleNavDefault;
    persistSidebarState('imup');
}

function showButtonSection(button_target) {
    const navigation = document.getElementById('navigation');
    const pla = document.getElementById(button_target);

    if (navigation.classList.contains('imup')) {
        if (pla.classList.contains('show')) {
            pla.classList.remove('show');
        } else {
            // Find all other open button section containers and close them
            document.querySelectorAll('.button-section-container.show').forEach(container => {
                if (container.id !== button_target) {
                    container.classList.remove('show');
                }
            });
            pla.classList.add('show');
        }
    }
}

function proccedto(url) {
    window.location.href = url;
}

window.toggleDropdown = toggleDropdown;
window.toggleNavProperties = toggleNavProperties;
window.resetNavProperties = resetNavProperties;
window.showButtonSection = showButtonSection;
window.proccedto = proccedto;
window.closeActionsDropdown = closeActionsDropdown;

function getNavZoomFactor() {
    const htmlZoom = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
    const bodyZoom = parseFloat(getComputedStyle(document.body).zoom) || 1;
    return (htmlZoom > 0 ? htmlZoom : 1) * (bodyZoom > 0 ? bodyZoom : 1);
}

function getFloatingNavTooltip() {
    let tip = document.getElementById('rms-nav-hover-tooltip');
    if (!tip) {
        tip = document.createElement('div');
        tip.id = 'rms-nav-hover-tooltip';
        tip.className = 'rms-nav-floating-tooltip';
        tip.setAttribute('role', 'tooltip');
        document.body.appendChild(tip);
    }
    return tip;
}

function hideFloatingNavTooltip() {
    const tip = document.getElementById('rms-nav-hover-tooltip');
    if (tip) {
        tip.classList.remove('is-visible');
    }
}

function initializeNavTooltips() {
    const tip = getFloatingNavTooltip();

    document.querySelectorAll('.button-container, .function-button[data-nav-guide]').forEach(container => {
        if (container.dataset.navTooltipBound === '1') {
            return;
        }
        container.dataset.navTooltipBound = '1';

        container.addEventListener('mouseenter', () => {
            const nav = container.closest('.navigation');
            const isCollapsed = !!(nav && nav.classList.contains('imdown'));
            const isSubItem = container.classList.contains('function-button');

            // Never show floating tooltip behind an open flyout popover
            if (isCollapsed && document.querySelector('.nav-flyout-popover')) {
                hideFloatingNavTooltip();
                return;
            }

            const labelSpan = container.querySelector('.button-label span');
            const titleText = labelSpan ? labelSpan.textContent.trim() : container.textContent.trim();
            const guideText = (container.getAttribute('data-nav-guide') || '').trim();

            // In expanded mode (and on sub-items), only show tooltip when a description guide exists
            if ((!isCollapsed || isSubItem) && !guideText) {
                hideFloatingNavTooltip();
                return;
            }
            if (!titleText && !guideText) {
                hideFloatingNavTooltip();
                return;
            }

            tip.innerHTML = '';
            const headerEl = document.createElement('div');
            headerEl.className = 'nav-tooltip-header';

            const iconSource = isSubItem
                ? container.closest('.button-section-container')?.querySelector('.button-icon svg')
                : container.querySelector('.button-icon svg');
            if (iconSource) {
                const iconWrap = document.createElement('span');
                iconWrap.className = 'nav-tooltip-icon';
                iconWrap.appendChild(iconSource.cloneNode(true));
                headerEl.appendChild(iconWrap);
            }

            if (titleText) {
                const titleEl = document.createElement('span');
                titleEl.className = 'nav-tooltip-title';
                titleEl.textContent = titleText;
                headerEl.appendChild(titleEl);
            }
            tip.appendChild(headerEl);

            if (guideText && guideText.toLowerCase() !== titleText.toLowerCase()) {
                headerEl.classList.add('has-desc');
                const descEl = document.createElement('div');
                descEl.className = 'nav-tooltip-desc';
                descEl.textContent = guideText;
                tip.appendChild(descEl);
            }

            const rect = container.getBoundingClientRect();
            const navRect = nav ? nav.getBoundingClientRect() : rect;
            const zoom = getNavZoomFactor();

            const leftPos = Math.round(((isCollapsed ? rect.right : Math.max(rect.right, navRect.right)) / zoom) + 12);
            const topPos = isCollapsed
                ? Math.max(10, Math.round(rect.top / zoom))
                : Math.round((rect.top + rect.height / 2) / zoom);

            tip.classList.toggle('is-top-aligned', isCollapsed);
            tip.style.left = leftPos + 'px';
            tip.style.top = topPos + 'px';
            tip.classList.add('is-visible');
        });

        container.addEventListener('mouseleave', hideFloatingNavTooltip);
        container.addEventListener('click', hideFloatingNavTooltip);
    });

    if (!window.__rmsNavTooltipScrollBound) {
        window.__rmsNavTooltipScrollBound = true;
        window.addEventListener('scroll', hideFloatingNavTooltip, true);
        document.addEventListener('livewire:navigating', hideFloatingNavTooltip);
    }
}

function closeNavFlyout() {
    const existing = document.querySelector('.nav-flyout-popover');
    if (existing) {
        existing.remove();
    }
}
window.closeNavFlyout = closeNavFlyout;

function showNavFlyoutMenu(buttonContainer, section) {
    hideFloatingNavTooltip();
    clearTimeout(window.__rmsNavFlyoutCloseTimer);
    closeNavFlyout();

    const functionsContainer = section.querySelector('.functions-container');
    const subButtons = functionsContainer ? functionsContainer.querySelectorAll('.function-button') : [];
    if (!subButtons || subButtons.length === 0) return;

    const rect = buttonContainer.getBoundingClientRect();
    const zoom = getNavZoomFactor();
    const titleSpan = buttonContainer.querySelector('.button-label span');
    const titleText = titleSpan ? titleSpan.textContent.trim().toUpperCase() : 'SECTION';
    const sectionGuide = (buttonContainer.getAttribute('data-nav-guide') || '').trim();
    const iconSvg = buttonContainer.querySelector('.button-icon svg');

    const flyout = document.createElement('div');
    flyout.className = 'nav-flyout-popover';
    flyout.style.top = `${Math.max(10, Math.round(rect.top / zoom))}px`;
    flyout.style.left = `${Math.round((rect.right / zoom) + 12)}px`;

    const header = document.createElement('div');
    header.className = 'flyout-header';

    const iconContainer = document.createElement('div');
    iconContainer.className = 'flyout-icon';
    if (iconSvg) {
        iconContainer.appendChild(iconSvg.cloneNode(true));
    }

    const titleEl = document.createElement('span');
    titleEl.className = 'flyout-title';
    titleEl.textContent = titleText;

    header.appendChild(iconContainer);
    header.appendChild(titleEl);

    const descEl = document.createElement('div');
    descEl.className = 'flyout-guide-desc';
    descEl.textContent = sectionGuide;
    if (!sectionGuide) {
        descEl.style.display = 'none';
    }

    const bindItemGuideHover = (itemEl, subBtn) => {
        const subGuide = (subBtn.getAttribute('data-nav-guide') || '').trim();
        if (!subGuide && !sectionGuide) return;
        itemEl.addEventListener('mouseenter', () => {
            if (subGuide) {
                descEl.textContent = subGuide;
                descEl.style.display = '';
            }
        });
        itemEl.addEventListener('mouseleave', () => {
            if (sectionGuide) {
                descEl.textContent = sectionGuide;
                descEl.style.display = '';
            } else {
                descEl.style.display = 'none';
            }
        });
    };

    const menuList = document.createElement('div');
    menuList.className = 'flyout-menu-list';

    const treeGroups = functionsContainer ? functionsContainer.querySelectorAll('.nav-tree-group') : [];

    if (treeGroups && treeGroups.length > 0) {
        treeGroups.forEach(group => {
            const groupTitleEl = group.querySelector('.nav-tree-title');
            const groupName = group.dataset.groupName || (groupTitleEl ? groupTitleEl.textContent.trim() : '');
            const groupButtons = group.querySelectorAll('.function-button');

            if (groupButtons.length > 0) {
                if (groupName) {
                    const groupHeader = document.createElement('div');
                    groupHeader.className = 'flyout-group-title';
                    groupHeader.textContent = groupName.toUpperCase();
                    menuList.appendChild(groupHeader);
                }

                groupButtons.forEach(sub => {
                    const subText = sub.textContent.trim();
                    const isActive = sub.classList.contains('force-active');
                    const onclickAttr = sub.getAttribute('onclick') || '';

                    const item = document.createElement('div');
                    item.className = `flyout-item ${isActive ? 'force-active' : ''}`;
                    item.textContent = subText;
                    bindItemGuideHover(item, sub);

                    item.addEventListener('click', () => {
                        closeNavFlyout();

                        const urlMatch = onclickAttr.match(/proccedto\('([^']+)'\)/);
                        if (urlMatch && urlMatch[1]) {
                            proccedto(urlMatch[1]);
                        }
                    });

                    menuList.appendChild(item);
                });
            }
        });
    } else {
        subButtons.forEach(sub => {
            const subText = sub.textContent.trim();
            const isActive = sub.classList.contains('force-active');
            const onclickAttr = sub.getAttribute('onclick') || '';

            const item = document.createElement('div');
            item.className = `flyout-item ${isActive ? 'force-active' : ''}`;
            item.textContent = subText;
            bindItemGuideHover(item, sub);

            item.addEventListener('click', () => {
                closeNavFlyout();

                const urlMatch = onclickAttr.match(/proccedto\('([^']+)'\)/);
                if (urlMatch && urlMatch[1]) {
                    proccedto(urlMatch[1]);
                }
            });

            menuList.appendChild(item);
        });
    }

    flyout.appendChild(header);
    flyout.appendChild(descEl);
    flyout.appendChild(menuList);
    document.body.appendChild(flyout);
}

function setupIconModeInteractions() {
    document.querySelectorAll('.button-section-container').forEach(section => {
        const buttonContainer = section.querySelector('.button-container');
        if (!buttonContainer || buttonContainer.dataset.iconEventsBound) return;
        buttonContainer.dataset.iconEventsBound = 'true';

        // LEFT-CLICK: Direct Navigation (or flyout if no direct route)
        buttonContainer.addEventListener('click', (e) => {
            const navigation = document.getElementById('navigation');
            if (navigation && navigation.classList.contains('imdown')) {
                const onclickAttr = buttonContainer.getAttribute('onclick') || '';

                // CASE A: Direct Link with proccedto
                if (onclickAttr.includes("proccedto('")) {
                    closeNavFlyout();
                    const urlMatch = onclickAttr.match(/proccedto\('([^']+)'\)/);
                    if (urlMatch && urlMatch[1]) {
                        e.preventDefault();
                        e.stopPropagation();
                        proccedto(urlMatch[1]);
                    }
                    return;
                }

                // CASE B: Has Sub-Items / Accordion -> Show Floating Flyout Menu
                const functionsContainer = section.querySelector('.functions-container');
                const subButtons = functionsContainer ? functionsContainer.querySelectorAll('.function-button') : [];

                if (subButtons && subButtons.length > 0) {
                    e.preventDefault();
                    e.stopPropagation();
                    showNavFlyoutMenu(buttonContainer, section);
                }
            }
        });

        // RIGHT-CLICK: Opens Flyout Menu for sections with sub-items; redirects directly for single items
        buttonContainer.addEventListener('contextmenu', (e) => {
            const navigation = document.getElementById('navigation');
            if (navigation && navigation.classList.contains('imdown')) {
                const functionsContainer = section.querySelector('.functions-container');
                const subButtons = functionsContainer ? functionsContainer.querySelectorAll('.function-button') : [];

                if (subButtons && subButtons.length > 0) {
                    e.preventDefault();
                    e.stopPropagation();
                    showNavFlyoutMenu(buttonContainer, section);
                } else {
                    const onclickAttr = buttonContainer.getAttribute('onclick') || '';
                    if (onclickAttr.includes("proccedto('")) {
                        const urlMatch = onclickAttr.match(/proccedto\('([^']+)'\)/);
                        if (urlMatch && urlMatch[1]) {
                            e.preventDefault();
                            e.stopPropagation();
                            closeNavFlyout();
                            proccedto(urlMatch[1]);
                        }
                    }
                }
            }
        });
    });
}

function isDcsSidebarCollapsed() {
    const toggle = document.getElementById('dcs-sidebar-collapsed');
    if (toggle?.checked) return true;
    return document.documentElement.getAttribute('data-dcs-sidebar-collapsed') === '1';
}

function closeDcsDropdownFloat() {
    document.querySelectorAll('.side-nav .dropdown-float').forEach((el) => el.remove());
    document.querySelectorAll('.side-nav .nav-item.expanded-overlay').forEach((el) => {
        el.classList.remove('expanded-overlay');
    });
}

function showDcsDropdownFloat(navItem) {
    if (!navItem || !isDcsSidebarCollapsed()) return;

    const existing = navItem.querySelector(':scope > .dropdown-float');
    if (existing) return;

    closeDcsDropdownFloat();

    const sub = navItem.querySelector('.sub-dropdown');
    if (!sub) return;

    const links = sub.querySelectorAll('a');
    if (!links.length) return;

    const summary = navItem.querySelector('summary');
    const titleEl = summary?.querySelector('span:not(.tooltip):not(.ofi-nav-badge):not(.ofi-nav-badge-parent)');
    const titleText = titleEl?.textContent?.trim() || 'Menu';
    const iconEl = summary?.querySelector('i:not(.arrow)');

    const float = document.createElement('div');
    float.className = 'dropdown-float';
    float.setAttribute('role', 'menu');

    const header = document.createElement('div');
    header.className = 'dropdown-float-header';
    if (iconEl) {
        const icon = document.createElement('i');
        icon.className = iconEl.className;
        icon.setAttribute('aria-hidden', 'true');
        header.appendChild(icon);
    }
    const title = document.createElement('span');
    title.textContent = titleText;
    header.appendChild(title);
    float.appendChild(header);

    links.forEach((link) => {
        const clone = link.cloneNode(true);
        clone.setAttribute('role', 'menuitem');
        float.appendChild(clone);
    });

    navItem.classList.add('expanded-overlay');
    navItem.appendChild(float);

    const anchor = summary || navItem;
    const rect = anchor.getBoundingClientRect();
    float.style.top = `${Math.max(8, rect.top)}px`;
    float.style.left = `${rect.right + 8}px`;

    const floatRect = float.getBoundingClientRect();
    if (floatRect.bottom > window.innerHeight - 8) {
        float.style.top = `${Math.max(8, window.innerHeight - floatRect.height - 8)}px`;
    }
}

function setupDcsCollapsedNav() {
    const sideNav = document.getElementById('sideNav');
    if (!sideNav) return;

    let closeTimer = null;

    const cancelClose = () => {
        if (closeTimer) {
            clearTimeout(closeTimer);
            closeTimer = null;
        }
    };

    const scheduleClose = () => {
        cancelClose();
        closeTimer = setTimeout(() => {
            closeDcsDropdownFloat();
        }, 160);
    };

    sideNav.querySelectorAll('.nav-item.dropdown').forEach((navItem) => {
        if (navItem.dataset.dcsFloatBound === 'true') return;
        navItem.dataset.dcsFloatBound = 'true';

        const summary = navItem.querySelector('summary');

        navItem.addEventListener('mouseenter', () => {
            if (!isDcsSidebarCollapsed()) return;
            cancelClose();
            showDcsDropdownFloat(navItem);
        });

        navItem.addEventListener('mouseleave', () => {
            if (!isDcsSidebarCollapsed()) return;
            scheduleClose();
        });

        if (summary) {
            summary.addEventListener('click', (e) => {
                if (!isDcsSidebarCollapsed()) return;
                e.preventDefault();
                cancelClose();
                const open = navItem.querySelector(':scope > .dropdown-float');
                if (open) {
                    closeDcsDropdownFloat();
                } else {
                    showDcsDropdownFloat(navItem);
                }
            });
        }
    });

    if (!window.__dcsCollapsedNavGlobalsBound) {
        window.__dcsCollapsedNavGlobalsBound = true;

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.side-nav .nav-item.dropdown')) {
                closeDcsDropdownFloat();
            }
        });

        document.getElementById('dcs-sidebar-collapsed')?.addEventListener('change', () => {
            closeDcsDropdownFloat();
        });
    }
}

window.closeDcsDropdownFloat = closeDcsDropdownFloat;
window.setupDcsCollapsedNav = setupDcsCollapsedNav;

function initializeSidebarState() {
    const navigation = document.getElementById('navigation');
    const navMainIcon = document.getElementById('nav-main-icon');
    const articleContainer = document.getElementById('article-container');
    initializeNavTooltips();
    setupIconModeInteractions();
    if (!navigation || !articleContainer || !navMainIcon) return;

    const toggleNavSection = window.assetPaths?.toggleNavSection ?? '/icons/toggle-nav-section.svg';
    const toggleNavDefault = window.assetPaths?.toggleNavDefault ?? '/icons/toggle-nav-default.svg';

    const getCookie = (name) => {
        const match = document.cookie.match(new RegExp('(^|;\\s*)' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[2]) : null;
    };

    let savedState = null;
    try {
        savedState = localStorage.getItem('sidebarState');
    } catch (e) {}
    if (!savedState) {
        savedState = getCookie('sidebarState');
    }

    if (savedState === 'imdown' || (window.innerWidth < 1024 && !savedState)) {
        // Keep closed / icon mode
        navigation.classList.remove('imup');
        navigation.classList.add('imdown');
        articleContainer.classList.remove('imdown');
        articleContainer.classList.add('imup');
        navMainIcon.src = toggleNavSection;
        persistSidebarState('imdown');
    } else {
        // Keep open / expanded mode
        navigation.classList.remove('imdown');
        navigation.classList.add('imup');
        articleContainer.classList.remove('imup');
        articleContainer.classList.add('imdown');
        navMainIcon.src = toggleNavDefault;
        persistSidebarState('imup');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initializeNavTooltips();
    setupIconModeInteractions();
    setupDcsCollapsedNav();
    initializeSidebarState();
});
document.addEventListener('livewire:navigated', () => {
    initializeNavTooltips();
    setupIconModeInteractions();
    setupDcsCollapsedNav();
    initializeSidebarState();
    applyStoredRmsTheme();
});

function applyStoredRmsTheme() {
    // Guest portal pages stay light; authenticated portal follows rms-theme.
    if (document.querySelector('meta[name="rms-portal"]') && !document.querySelector('meta[name="rms-portal-auth"]')) {
        return;
    }
    try {
        if (window.RMS_FORCED_THEME) {
            document.documentElement.setAttribute('data-theme', window.RMS_FORCED_THEME);
            return;
        }
        const theme = localStorage.getItem('rms-theme');
        if (theme) {
            document.documentElement.setAttribute('data-theme', theme);
        }
    } catch (e) {}
}
window.applyStoredRmsTheme = applyStoredRmsTheme;
document.addEventListener('click', (e) => {
    if (!e.target.closest('.nav-flyout-popover') && !e.target.closest('.button-container')) {
        closeNavFlyout();
    }
});
document.addEventListener('contextmenu', (e) => {
    if (!e.target.closest('.button-container')) {
        closeNavFlyout();
    }
});
/* ==========================================================================
   RMS Universal Configurable Modal Closer Engine
   ========================================================================== */
function getRMSModalCloseKey() {
    if (window.RMS_MODAL_CLOSE_KEY !== undefined && window.RMS_MODAL_CLOSE_KEY !== null) {
        if (window.RMS_MODAL_CLOSE_KEY === '' || window.RMS_MODAL_CLOSE_KEY.toLowerCase() === 'none') {
            return '';
        }
        return window.RMS_MODAL_CLOSE_KEY;
    }
    try {
        const stored = localStorage.getItem('rms-modal-close-key');
        if (stored !== null) {
            if (stored === '' || stored.toLowerCase() === 'none') return '';
            return stored;
        }
    } catch (e) {}
    return 'Escape';
}
window.getRMSModalCloseKey = getRMSModalCloseKey;

function isModalKeyMatch(event, targetKey) {
    if (!targetKey) return false;
    const normTarget = targetKey.trim().toLowerCase();
    const eventKey = (event.key || '').trim().toLowerCase();
    const eventCode = (event.code || '').trim().toLowerCase();

    if (normTarget === 'escape' || normTarget === 'esc') {
        return eventKey === 'escape' || eventKey === 'esc' || eventCode === 'escape';
    }

    if (eventKey === normTarget || eventCode === normTarget) {
        return true;
    }

    // Handle alphanumeric and function keys, e.g., 'f2', 'q', 'x', '1', '`'
    if (eventCode === 'key' + normTarget || eventCode === 'digit' + normTarget) {
        return true;
    }
    if (normTarget.startsWith('key') && eventKey === normTarget.substring(3)) {
        return true;
    }
    if (normTarget === 'backquote' && (eventKey === '`' || eventKey === '~')) {
        return true;
    }

    return false;
}

function isExemptedModalElement(element) {
    if (!element) return false;
    // Exempt: Action container dropdown, Notification center, and Messify widget
    return !!element.closest(
        '.actions-container, #dropdown, .notification-container, .notif-wrapper, .notif-dropdown, #messify-global-widget, #messify-widget-card, .messify-widget, [id^="messify"], #messify-global-widget, #messify-widget-card, .messify-widget, [id^="messify"], .nav-flyout-popover'
    );
}

function isElementVisibleForModal(el) {
    if (!el) return false;
    if (el.style && el.style.display === 'none') return false;
    try {
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
            return false;
        }
        const rect = el.getBoundingClientRect();
        return (rect.width > 0 && rect.height > 0) || (style.position === 'fixed' || style.position === 'absolute');
    } catch (e) {
        return false;
    }
}

function handleUniversalModalClose(event) {
    const configuredKey = getRMSModalCloseKey();
    if (!isModalKeyMatch(event, configuredKey)) {
        return false;
    }

    // Safety guard: if configured key is a printable character (not Escape/F-key),
    // do not trigger modal close if user is currently typing in an input, textarea, or contenteditable
    const isEscapeKey = isModalKeyMatch(event, 'Escape');
    const activeEl = document.activeElement;
    if (!isEscapeKey && activeEl) {
        const tagName = activeEl.tagName ? activeEl.tagName.toLowerCase() : '';
        if (tagName === 'input' || tagName === 'textarea' || tagName === 'select' || activeEl.isContentEditable) {
            return false;
        }
    }

    // 1. Dynamic QR Print Modal
    const dynamicQrPrintModal = document.getElementById('dynamicQrPrintModal');
    if (dynamicQrPrintModal && dynamicQrPrintModal.style.display !== 'none' && !isExemptedModalElement(dynamicQrPrintModal)) {
        if (typeof window.closeDynamicPrintModal === 'function') {
            window.closeDynamicPrintModal();
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
    }

    // 2. DTS QR View Modal
    const dtsQrViewModal = document.getElementById('dts-qr-view-modal');
    if (dtsQrViewModal && dtsQrViewModal.style.display !== 'none' && !isExemptedModalElement(dtsQrViewModal)) {
        if (typeof window.closeQrViewModal === 'function') {
            window.closeQrViewModal();
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
    }

    // 3. DTS Scanner Modal
    const scannerBackdrop = document.querySelector('.global-scanner-backdrop');
    if (scannerBackdrop && isElementVisibleForModal(scannerBackdrop) && !isExemptedModalElement(scannerBackdrop)) {
        const closeBtn = scannerBackdrop.querySelector('button[wire\\:click*="closeModal"], button[wire\\:click*="close"]');
        if (closeBtn) {
            closeBtn.click();
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
        if (window.Livewire) {
            window.Livewire.dispatch('close-scanner-modal');
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
    }

    // 4. DTS Export Modal
    const exportModalBackdrop = document.querySelector('.dts-export-modal-backdrop');
    if (exportModalBackdrop && isElementVisibleForModal(exportModalBackdrop) && !isExemptedModalElement(exportModalBackdrop)) {
        const closeBtn = exportModalBackdrop.querySelector('.dts-export-modal-close-btn, .dts-export-btn-cancel, button[wire\\:click="closeExportModal"]');
        if (closeBtn) {
            closeBtn.click();
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
    }

    // 5. Query all open modal overlays/cards on the page
    const modalCandidates = Array.from(document.querySelectorAll(
        '.modal-backdrop, .global-scanner-backdrop, .dts-export-modal-backdrop, .ars-modal-overlay, .rdp-modal-backdrop, .inactivity-modal, [role="dialog"], .modal, div[class*="modal-backdrop"], div[class*="modal-overlay"], div[class*="modal-card"], div[class*="-modal"], div[class*="-drawer"]'
    )).filter(el => !isExemptedModalElement(el) && isElementVisibleForModal(el));

    if (modalCandidates.length > 0) {
        // Pick the topmost active modal (last in DOM)
        const topModal = modalCandidates[modalCandidates.length - 1];

        // Search for the closest close or cancel button inside this modal
        const closeSelectors = [
            'button.modal-close-btn',
            'button.modal-close',
            'button.dts-export-modal-close-btn',
            'button.ars-modal-close',
            'button.rdp-modal-close',
            'button.ev-modal-close',
            'button.dash-cl-modal-close',
            'button.mf-drawer-close',
            'button.rpt-filter-close',
            'button[wire\\:click*="close" i]',
            'button[wire\\:click*="cancel" i]',
            'button[wire\\:click*="toggle" i]',
            'button[aria-label="Close" i]',
            'button[title="Close" i]',
            'button[title="Cancel" i]',
            'button.btn-cancel',
            'button.ars-btn-secondary',
            'button.dts-export-btn-cancel',
            'button.upd-modal-cancel',
            'button.rb-modal-cancel',
            'button.btn-delete',
            'button[onclick*="close" i]',
            'button[onclick*="toggle" i]',
            'button[x-on\\:click*="close" i]',
            'button.btn-close',
            '[data-dismiss="modal"]'
        ];

        for (const sel of closeSelectors) {
            let btn = null;
            try {
                btn = topModal.querySelector(sel);
            } catch (e) {
                continue;
            }
            if (btn && isElementVisibleForModal(btn) && !btn.disabled) {
                btn.click();
                event.preventDefault();
                event.stopPropagation();
                return true;
            }
        }

        // If modal backdrop itself has a click handler (e.g. wire:click="closeTransaction")
        if (topModal.hasAttribute('wire:click') || topModal.hasAttribute('onclick') || topModal.hasAttribute('@click') || topModal.hasAttribute('x-on:click')) {
            topModal.click();
            event.preventDefault();
            event.stopPropagation();
            return true;
        }
    }

    return false;
}
window.handleUniversalModalClose = handleUniversalModalClose;

function getRMSSidebarToggleKey() {
    if (window.RMS_SIDEBAR_TOGGLE_KEY !== undefined && window.RMS_SIDEBAR_TOGGLE_KEY !== null && window.RMS_SIDEBAR_TOGGLE_KEY !== '') {
        return window.RMS_SIDEBAR_TOGGLE_KEY;
    }
    try {
        const stored = localStorage.getItem('rms-sidebar-toggle-key');
        if (stored && stored !== 'none') return stored;
    } catch (e) {}
    return '';
}
window.getRMSSidebarToggleKey = getRMSSidebarToggleKey;

function handleSidebarToggleShortcut(event) {
    const targetKey = getRMSSidebarToggleKey();
    if (!targetKey || targetKey.toLowerCase() === 'none') {
        return false;
    }

    if (!isModalKeyMatch(event, targetKey)) {
        return false;
    }

    // Do not trigger if user is actively typing in an input, textarea, select, or contenteditable
    const activeEl = document.activeElement;
    if (activeEl) {
        const tagName = activeEl.tagName ? activeEl.tagName.toLowerCase() : '';
        if (tagName === 'input' || tagName === 'textarea' || tagName === 'select' || activeEl.isContentEditable) {
            return false;
        }
    }

    // Do not toggle sidebar if a modal is actively open
    const modalCandidates = Array.from(document.querySelectorAll(
        '.modal-backdrop, .global-scanner-backdrop, .dts-export-modal-backdrop, .ars-modal-overlay, .rdp-modal-backdrop, .inactivity-modal, [role="dialog"], .modal'
    )).filter(el => !isExemptedModalElement(el) && isElementVisibleForModal(el));
    if (modalCandidates.length > 0) {
        return false;
    }

    toggleNavProperties();
    event.preventDefault();
    event.stopPropagation();
    return true;
}
window.handleSidebarToggleShortcut = handleSidebarToggleShortcut;

function getRMSActionToggleKey() {
    if (window.RMS_ACTION_TOGGLE_KEY !== undefined && window.RMS_ACTION_TOGGLE_KEY !== null && window.RMS_ACTION_TOGGLE_KEY !== '') {
        return window.RMS_ACTION_TOGGLE_KEY;
    }
    try {
        const stored = localStorage.getItem('rms-action-toggle-key');
        if (stored && stored !== 'none') return stored;
    } catch (e) {}
    return '';
}
window.getRMSActionToggleKey = getRMSActionToggleKey;

function getRMSNotifToggleKey() {
    if (window.RMS_NOTIF_TOGGLE_KEY !== undefined && window.RMS_NOTIF_TOGGLE_KEY !== null && window.RMS_NOTIF_TOGGLE_KEY !== '') {
        return window.RMS_NOTIF_TOGGLE_KEY;
    }
    try {
        const stored = localStorage.getItem('rms-notif-toggle-key');
        if (stored && stored !== 'none') return stored;
    } catch (e) {}
    return '';
}
window.getRMSNotifToggleKey = getRMSNotifToggleKey;

function getRMSMessifyToggleKey() {
    if (window.RMS_MESSIFY_TOGGLE_KEY !== undefined && window.RMS_MESSIFY_TOGGLE_KEY !== null && window.RMS_MESSIFY_TOGGLE_KEY !== '') {
        return window.RMS_MESSIFY_TOGGLE_KEY;
    }
    try {
        const stored = localStorage.getItem('rms-messify-toggle-key');
        if (stored && stored !== 'none') return stored;
    } catch (e) {}
    return '';
}
window.getRMSMessifyToggleKey = getRMSMessifyToggleKey;

function isTypingActive() {
    const activeEl = document.activeElement;
    if (activeEl) {
        const tagName = activeEl.tagName ? activeEl.tagName.toLowerCase() : '';
        if (tagName === 'input' || tagName === 'textarea' || tagName === 'select' || activeEl.isContentEditable) {
            return true;
        }
    }
    return false;
}

function handleActionToggleShortcut(event) {
    const targetKey = getRMSActionToggleKey();
    if (!targetKey || targetKey.toLowerCase() === 'none') return false;
    if (!isModalKeyMatch(event, targetKey)) return false;
    if (isTypingActive()) return false;

    if (typeof window.toggleDropdown === 'function') {
        window.toggleDropdown();
    } else {
        const actionBtn = document.querySelector('.action_button');
        if (actionBtn) actionBtn.click();
    }
    event.preventDefault();
    event.stopPropagation();
    return true;
}
window.handleActionToggleShortcut = handleActionToggleShortcut;

function handleNotificationToggleShortcut(event) {
    const targetKey = getRMSNotifToggleKey();
    if (!targetKey || targetKey.toLowerCase() === 'none') return false;
    if (!isModalKeyMatch(event, targetKey)) return false;
    if (isTypingActive()) return false;

    const notifBtn = document.querySelector('.notif-bell-btn');
    if (notifBtn) {
        notifBtn.click();
    } else {
        window.dispatchEvent(new CustomEvent('toggle-notifications'));
    }
    event.preventDefault();
    event.stopPropagation();
    return true;
}
window.handleNotificationToggleShortcut = handleNotificationToggleShortcut;

function handleMessifyToggleShortcut(event) {
    const targetKey = getRMSMessifyToggleKey();
    if (!targetKey || targetKey.toLowerCase() === 'none') return false;
    if (!isModalKeyMatch(event, targetKey)) return false;
    if (isTypingActive()) return false;

    const messifyBtn = document.getElementById('messify-widget-btn');
    if (messifyBtn) {
        messifyBtn.click();
    }
    event.preventDefault();
    event.stopPropagation();
    return true;
}
window.handleMessifyToggleShortcut = handleMessifyToggleShortcut;

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeNavFlyout();
    }
    const handledModal = handleUniversalModalClose(e);
    if (!handledModal) {
        if (!handleSidebarToggleShortcut(e)) {
            if (!handleActionToggleShortcut(e)) {
                if (!handleNotificationToggleShortcut(e)) {
                    handleMessifyToggleShortcut(e);
                }
            }
        }
    }
});
window.addEventListener('resize', () => {
    closeNavFlyout();
    closeDcsDropdownFloat();
    const navigation = document.getElementById('navigation');
    if (navigation && window.innerWidth < 1024 && navigation.classList.contains('imup')) {
        initializeSidebarState();
    }
});

window.addEventListener('rms-modal-key-changed', (e) => {
    if (e && e.detail) {
        window.RMS_MODAL_CLOSE_KEY = typeof e.detail === 'string' ? e.detail : (e.detail.key || 'Escape');
    }
});

window.addEventListener('rms-sidebar-key-changed', (e) => {
    if (e) {
        const keyVal = typeof e.detail === 'string' ? e.detail : (e.detail?.key || '');
        window.RMS_SIDEBAR_TOGGLE_KEY = (keyVal === 'none' || !keyVal) ? '' : keyVal;
    }
});

window.addEventListener('rms-action-key-changed', (e) => {
    if (e) {
        const keyVal = typeof e.detail === 'string' ? e.detail : (e.detail?.key || '');
        window.RMS_ACTION_TOGGLE_KEY = (keyVal === 'none' || !keyVal) ? '' : keyVal;
    }
});

window.addEventListener('rms-notif-key-changed', (e) => {
    if (e) {
        const keyVal = typeof e.detail === 'string' ? e.detail : (e.detail?.key || '');
        window.RMS_NOTIF_TOGGLE_KEY = (keyVal === 'none' || !keyVal) ? '' : keyVal;
    }
});

window.addEventListener('rms-messify-key-changed', (e) => {
    if (e) {
        const keyVal = typeof e.detail === 'string' ? e.detail : (e.detail?.key || '');
        window.RMS_MESSIFY_TOGGLE_KEY = (keyVal === 'none' || !keyVal) ? '' : keyVal;
    }
});

window.initializeSidebarState = initializeSidebarState;
window.initializeNavTooltips = initializeNavTooltips;
window.setupIconModeInteractions = setupIconModeInteractions;

/* ==========================================================================
   RMS Synchronized Cross-Tab Settings Auto-Refresh Engine
   ========================================================================== */
(function() {
    const SYNC_CHANNEL_NAME = 'rms_settings_sync_channel';
    const STORAGE_KEY = 'rms_settings_sync_event';
    const COUNTDOWN_SECONDS = 5;
    let refreshCountdownTimer = null;
    let refreshToastElement = null;
    let lastHandledEventId = null;

    // Create BroadcastChannel if supported in the browser
    let broadcastChannel = null;
    try {
        if ('BroadcastChannel' in window) {
            broadcastChannel = new BroadcastChannel(SYNC_CHANNEL_NAME);
            broadcastChannel.onmessage = (event) => {
                if (event && event.data) {
                    handleSyncEvent(event.data, false);
                }
            };
        }
    } catch (e) {
        console.warn('RMS Sync: BroadcastChannel unavailable:', e);
    }

    // Storage event fallback (guarantees cross-tab and cross-window sync)
    window.addEventListener('storage', (e) => {
        if (e.key === 'rms-theme' && e.newValue) {
            if (!document.querySelector('meta[name="rms-portal"]') || document.querySelector('meta[name="rms-portal-auth"]')) {
                document.documentElement.setAttribute('data-theme', window.RMS_FORCED_THEME || e.newValue);
            }
        }
        if (e.key === 'rms-modal-close-key' && e.newValue) {
            window.RMS_MODAL_CLOSE_KEY = e.newValue;
        }
        if (e.key === 'rms-sidebar-toggle-key') {
            window.RMS_SIDEBAR_TOGGLE_KEY = (e.newValue === 'none' || !e.newValue) ? '' : e.newValue;
        }
        if (e.key === 'rms-action-toggle-key') {
            window.RMS_ACTION_TOGGLE_KEY = (e.newValue === 'none' || !e.newValue) ? '' : e.newValue;
        }
        if (e.key === 'rms-notif-toggle-key') {
            window.RMS_NOTIF_TOGGLE_KEY = (e.newValue === 'none' || !e.newValue) ? '' : e.newValue;
        }
        if (e.key === 'rms-messify-toggle-key') {
            window.RMS_MESSIFY_TOGGLE_KEY = (e.newValue === 'none' || !e.newValue) ? '' : e.newValue;
        }
        if (e.key === 'sidebarState' && e.newValue) {
            const dcsToggle = document.getElementById('dcs-sidebar-collapsed');
            if (dcsToggle) {
                const shouldCollapse = e.newValue === 'imdown';
                if (dcsToggle.checked !== shouldCollapse) {
                    dcsToggle.checked = shouldCollapse;
                    dcsToggle.dispatchEvent(new Event('change'));
                }
            } else {
                initializeSidebarState();
            }
        }
        if (e.key === STORAGE_KEY && e.newValue) {
            try {
                const data = JSON.parse(e.newValue);
                handleSyncEvent(data, false);
            } catch (err) {}
        }
    });

    // Global dispatch function to broadcast setting updates
    function broadcastSettingsChanged(type = 'profile_preference', message = '') {
        const eventData = {
            id: 'sync_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8),
            type: type,
            message: message || (type === 'site_settings' ? 'Site settings updated.' : 'Preferences updated.'),
            timestamp: Date.now()
        };

        if (broadcastChannel) {
            try {
                broadcastChannel.postMessage(eventData);
            } catch (err) {}
        }

        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(eventData));
        } catch (err) {}

        handleSyncEvent(eventData, true);
    }
    window.rmsBroadcastSettingsChanged = broadcastSettingsChanged;

    // Listen for Livewire or custom browser events dispatched on the current tab
    window.addEventListener('rms-settings-changed', (e) => {
        const detail = e.detail || {};
        const type = (typeof detail === 'object' && detail.type) ? detail.type : (typeof detail === 'string' ? detail : 'profile_preference');
        const message = (typeof detail === 'object' && detail.message) ? detail.message : '';
        broadcastSettingsChanged(type, message);
    });

    function handleSyncEvent(data, isInitiator) {
        if (!data || !data.id || data.id === lastHandledEventId) return;
        // Ignore stale events older than 10 seconds
        if (data.timestamp && (Date.now() - data.timestamp > 10000)) return;
        lastHandledEventId = data.id;

        if (data.type === 'theme_change') {
            if (!document.querySelector('meta[name="rms-portal"]') || document.querySelector('meta[name="rms-portal-auth"]')) {
                const currentTheme = window.RMS_FORCED_THEME || localStorage.getItem('rms-theme') || 'light';
                document.documentElement.setAttribute('data-theme', currentTheme);
            }
        }

        showRefreshCountdownBanner(data, isInitiator);
    }

    function showRefreshCountdownBanner(data, isInitiator) {
        if (refreshCountdownTimer) {
            clearInterval(refreshCountdownTimer);
            refreshCountdownTimer = null;
        }
        if (refreshToastElement) {
            refreshToastElement.remove();
            refreshToastElement = null;
        }

        const isSiteSettings = data.type === 'site_settings';
        const titleText = isSiteSettings 
            ? 'Site Settings Updated' 
            : 'Preferences Updated';
            
        const descText = isSiteSettings
            ? 'Administrator updated system site settings.'
            : (isInitiator ? 'Your profile preferences were updated.' : 'Preferences were updated in another tab.');

        let remaining = COUNTDOWN_SECONDS;

        const toast = document.createElement('div');
        toast.id = 'rms-sync-refresh-toast';
        toast.className = 'rms-sync-toast';
        toast.innerHTML = `
            <div class="rms-sync-toast-content">
                <div class="rms-sync-icon-wrapper">
                    <svg class="rms-sync-spin-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/>
                    </svg>
                </div>
                <div class="rms-sync-text">
                    <div class="rms-sync-title">${titleText}</div>
                    <div class="rms-sync-desc">${descText} Refreshing page in <strong id="rms-sync-countdown-sec" class="rms-sync-timer-badge">${remaining}s</strong> to apply changes...</div>
                </div>
                <div class="rms-sync-actions">
                    <button type="button" id="rms-sync-refresh-btn" class="rms-sync-btn-refresh">Refresh Now</button>
                    <button type="button" id="rms-sync-dismiss-btn" class="rms-sync-btn-dismiss" title="Dismiss auto-refresh">✕</button>
                </div>
            </div>
            <div class="rms-sync-progress-bar">
                <div id="rms-sync-progress-fill" class="rms-sync-progress-fill"></div>
            </div>
        `;

        document.body.appendChild(toast);
        refreshToastElement = toast;

        // Animate entrance
        requestAnimationFrame(() => {
            toast.classList.add('rms-sync-toast-visible');
            const progressFill = toast.querySelector('#rms-sync-progress-fill');
            if (progressFill) {
                progressFill.style.transition = `width ${COUNTDOWN_SECONDS}s linear`;
                progressFill.style.width = '100%';
            }
        });

        // Event listeners
        const refreshBtn = toast.querySelector('#rms-sync-refresh-btn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => {
                window.location.reload();
            });
        }

        const dismissBtn = toast.querySelector('#rms-sync-dismiss-btn');
        if (dismissBtn) {
            dismissBtn.addEventListener('click', () => {
                if (refreshCountdownTimer) {
                    clearInterval(refreshCountdownTimer);
                    refreshCountdownTimer = null;
                }
                toast.classList.remove('rms-sync-toast-visible');
                setTimeout(() => toast.remove(), 300);
            });
        }

        // 5-second countdown loop
        const countdownEl = toast.querySelector('#rms-sync-countdown-sec');
        refreshCountdownTimer = setInterval(() => {
            remaining--;
            if (countdownEl) {
                countdownEl.textContent = `${remaining}s`;
            }
            if (remaining <= 0) {
                clearInterval(refreshCountdownTimer);
                refreshCountdownTimer = null;
                window.location.reload();
            }
        }, 1000);
    }
})();

// Automatically prevent Grammarly from attaching to all inputs, textareas, and editable fields
(function () {
    const disableGrammarly = (el) => {
        if (!el || el.nodeType !== 1) return;
        if (el.matches && el.matches('input, textarea, [contenteditable="true"]')) {
            el.setAttribute('data-gramm', 'false');
            el.setAttribute('data-gramm_editor', 'false');
            el.setAttribute('data-enable-grammarly', 'false');
            el.setAttribute('spellcheck', 'false');
        }
        if (el.querySelectorAll) {
            el.querySelectorAll('input, textarea, [contenteditable="true"]').forEach((child) => {
                child.setAttribute('data-gramm', 'false');
                child.setAttribute('data-gramm_editor', 'false');
                child.setAttribute('data-enable-grammarly', 'false');
                child.setAttribute('spellcheck', 'false');
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            if (document.body) disableGrammarly(document.body);
        });
    } else {
        if (document.body) disableGrammarly(document.body);
    }

    const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
            for (const node of m.addedNodes) {
                disableGrammarly(node);
            }
        }
    });

    if (document.documentElement) {
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }

    // Intercept focus before Grammarly attaches popovers or badges
    document.addEventListener('focusin', (e) => {
        if (e.target) disableGrammarly(e.target);
    }, true);
})();

// Universal Follow Scroll Engine (Edge / Corner Proximity Auto-Scroll)
// Runs on Admin Console, DTS, RDP, and DCS. The master switch is the profile preference.
(function () {
    const EDGE_THRESHOLD = 70; // Trigger zone distance in pixels
    const MIN_SPEED = 2;       // Starting speed at outer boundary of trigger zone
    const MAX_SPEED = 30;      // Top speed right against the screen edge/corner

    let mouseX = -1;
    let mouseY = -1;
    let isInside = false;
    let animFrameId = null;
    let lastScrollableX = null;
    let lastScrollableY = null;

    function getSettings() {
        let enabled = false;
        let side = true;
        let vertical = false;

        if (typeof window.RMS_FOLLOW_SCROLL_ENABLED !== 'undefined') {
            enabled = Boolean(window.RMS_FOLLOW_SCROLL_ENABLED);
        } else {
            const stored = localStorage.getItem('rms-follow-scroll-enabled');
            enabled = stored === 'true';
        }

        if (typeof window.RMS_FOLLOW_SCROLL_SIDE !== 'undefined') {
            side = Boolean(window.RMS_FOLLOW_SCROLL_SIDE);
        } else {
            const stored = localStorage.getItem('rms-follow-scroll-side');
            side = stored === null ? true : stored === 'true';
        }

        if (typeof window.RMS_FOLLOW_SCROLL_VERTICAL !== 'undefined') {
            vertical = Boolean(window.RMS_FOLLOW_SCROLL_VERTICAL);
        } else {
            const stored = localStorage.getItem('rms-follow-scroll-vertical');
            vertical = stored === 'true';
        }

        return { enabled, side, vertical };
    }

    function canScrollX(el, dirX) {
        if (!el || el === document.documentElement || el === document.body) return false;
        const style = window.getComputedStyle(el);
        const overflowX = style.overflowX;
        if (overflowX !== 'auto' && overflowX !== 'scroll' && overflowX !== 'overlay' && el.id !== 'article-container') {
            return false;
        }
        if (el.scrollWidth <= el.clientWidth + 2) return false;
        if (dirX > 0) {
            return el.scrollLeft < (el.scrollWidth - el.clientWidth - 2);
        } else if (dirX < 0) {
            return el.scrollLeft > 0.5;
        }
        return true;
    }

    function canScrollY(el, dirY) {
        if (!el || el === document.documentElement || el === document.body) return false;
        const style = window.getComputedStyle(el);
        const overflowY = style.overflowY;
        if (overflowY !== 'auto' && overflowY !== 'scroll' && overflowY !== 'overlay' && el.id !== 'article-container') {
            return false;
        }
        if (el.scrollHeight <= el.clientHeight + 2) return false;
        if (dirY > 0) {
            return el.scrollTop < (el.scrollHeight - el.clientHeight - 2);
        } else if (dirY < 0) {
            return el.scrollTop > 0.5;
        }
        return true;
    }

    function updateActiveScrollables(targetEl) {
        if (!targetEl) return;
        let curr = targetEl;
        while (curr && curr !== document.documentElement && curr !== document.body) {
            if (canScrollX(curr, 1) || canScrollX(curr, -1)) {
                lastScrollableX = curr;
                break;
            }
            curr = curr.parentElement;
        }
        curr = targetEl;
        while (curr && curr !== document.documentElement && curr !== document.body) {
            if (canScrollY(curr, 1) || canScrollY(curr, -1)) {
                lastScrollableY = curr;
                break;
            }
            curr = curr.parentElement;
        }
    }

    function getHorizontalTarget(hitEl, dirX) {
        if (!dirX) return null;

        // 1. Direct hit or ancestors
        let curr = hitEl;
        while (curr && curr !== document.documentElement && curr !== document.body) {
            if (canScrollX(curr, dirX)) {
                lastScrollableX = curr;
                return curr;
            }
            curr = curr.parentElement;
        }

        // 2. Previously active / hovered scrollable element (e.g. data table)
        if (lastScrollableX && document.contains(lastScrollableX) && canScrollX(lastScrollableX, dirX)) {
            return lastScrollableX;
        }

        // 3. Active modal container
        const activeModal = document.querySelector('.ars-modal-overlay, .modal.show, [role="dialog"]');
        if (activeModal) {
            const modalScrollables = activeModal.querySelectorAll('*');
            for (let i = 0; i < modalScrollables.length; i++) {
                if (canScrollX(modalScrollables[i], dirX)) {
                    lastScrollableX = modalScrollables[i];
                    return modalScrollables[i];
                }
            }
        }

        // 4. Any horizontally scrollable element inside #article-container (e.g. wide table wrappers)
        const articleContainer = document.getElementById('article-container') || document.querySelector('.article-container');
        if (articleContainer) {
            if (canScrollX(articleContainer, dirX)) {
                lastScrollableX = articleContainer;
                return articleContainer;
            }
            const candidates = articleContainer.querySelectorAll('.ars-table-wrapper, .table-responsive, [style*="overflow"], [style*="overflow-x"], div, table');
            for (let i = 0; i < candidates.length; i++) {
                if (canScrollX(candidates[i], dirX)) {
                    lastScrollableX = candidates[i];
                    return candidates[i];
                }
            }
        }

        // 5. Global window / root
        const root = document.scrollingElement || document.documentElement || document.body;
        const maxScroll = Math.max(document.body.scrollWidth, document.documentElement.scrollWidth) - window.innerWidth;
        const currentScroll = window.pageXOffset || root.scrollLeft;
        if (maxScroll > 2) {
            if (dirX > 0 && currentScroll < maxScroll - 2) return window;
            if (dirX < 0 && currentScroll > 1) return window;
        }

        return null;
    }

    function getVerticalTarget(hitEl, dirY) {
        if (!dirY) return null;

        let curr = hitEl;
        while (curr && curr !== document.documentElement && curr !== document.body) {
            if (canScrollY(curr, dirY)) {
                lastScrollableY = curr;
                return curr;
            }
            curr = curr.parentElement;
        }

        if (lastScrollableY && document.contains(lastScrollableY) && canScrollY(lastScrollableY, dirY)) {
            return lastScrollableY;
        }

        const articleContainer = document.getElementById('article-container') || document.querySelector('.article-container');
        if (articleContainer && canScrollY(articleContainer, dirY)) {
            lastScrollableY = articleContainer;
            return articleContainer;
        }

        const root = document.scrollingElement || document.documentElement || document.body;
        const maxScroll = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight) - window.innerHeight;
        const currentScroll = window.pageYOffset || root.scrollTop;
        if (maxScroll > 2) {
            if (dirY > 0 && currentScroll < maxScroll - 2) return window;
            if (dirY < 0 && currentScroll > 1) return window;
        }

        return null;
    }

    function calculateScrollDeltas(x, y, config) {
        let speedX = 0;
        let speedY = 0;
        let dirX = 0;
        let dirY = 0;

        const vw = window.innerWidth;
        const vh = window.innerHeight;

        const articleContainer = document.getElementById('article-container') || document.querySelector('.article-container');
        const contentRect = articleContainer ? articleContainer.getBoundingClientRect() : null;
        const contentLeft = contentRect ? contentRect.left : 0;
        const contentRight = contentRect ? contentRect.right : vw;

        // Side (horizontal) auto-scroll
        if (config.side) {
            const isNearScreenLeft = (x >= 0 && x < EDGE_THRESHOLD);
            const isNearContentLeft = (contentLeft > 0 && x >= (contentLeft - 15) && x < (contentLeft + EDGE_THRESHOLD));

            if (isNearScreenLeft || isNearContentLeft) {
                dirX = -1;
                let dist = EDGE_THRESHOLD;
                if (isNearContentLeft) {
                    dist = Math.min(dist, Math.max(0, x - contentLeft));
                }
                if (isNearScreenLeft) {
                    dist = Math.min(dist, Math.max(0, x));
                }
                const intensity = Math.max(0, Math.min(1, (EDGE_THRESHOLD - dist) / EDGE_THRESHOLD));
                speedX = -Math.round(MIN_SPEED + Math.pow(intensity, 1.4) * (MAX_SPEED - MIN_SPEED));
            } else if ((x > vw - EDGE_THRESHOLD && x <= vw) || (contentRight < vw && x > contentRight - EDGE_THRESHOLD && x <= contentRight + 15)) {
                dirX = 1;
                const distToVw = Math.max(0, vw - x);
                const distToContent = Math.max(0, contentRight - x);
                const dist = Math.min(distToVw, distToContent);
                const intensity = Math.max(0, Math.min(1, (EDGE_THRESHOLD - dist) / EDGE_THRESHOLD));
                speedX = Math.round(MIN_SPEED + Math.pow(intensity, 1.4) * (MAX_SPEED - MIN_SPEED));
            }
        }

        // Up/down (vertical) auto-scroll
        if (config.vertical) {
            const header = document.querySelector('header');
            const headerBottom = header ? header.getBoundingClientRect().bottom : 70;

            // Only scroll up if cursor is BELOW the header bar and within the top threshold zone
            if (y > headerBottom && y < headerBottom + EDGE_THRESHOLD) {
                dirY = -1;
                const dist = Math.max(0, y - headerBottom);
                const intensity = Math.max(0, Math.min(1, (EDGE_THRESHOLD - dist) / EDGE_THRESHOLD));
                speedY = -Math.round(MIN_SPEED + Math.pow(intensity, 1.4) * (MAX_SPEED - MIN_SPEED));
            } else if (y > vh - EDGE_THRESHOLD && y <= vh) {
                dirY = 1;
                const dist = Math.max(0, vh - y);
                const intensity = Math.max(0, Math.min(1, (EDGE_THRESHOLD - dist) / EDGE_THRESHOLD));
                speedY = Math.round(MIN_SPEED + Math.pow(intensity, 1.4) * (MAX_SPEED - MIN_SPEED));
            }
        }

        return { speedX, speedY, dirX, dirY };
    }

    function scrollStep() {
        const config = getSettings();
        if (!config.enabled || !isInside) {
            animFrameId = null;
            return;
        }

        const { speedX, speedY, dirX, dirY } = calculateScrollDeltas(mouseX, mouseY, config);

        if (speedX === 0 && speedY === 0) {
            animFrameId = null;
            return;
        }

        const clampedX = Math.max(2, Math.min(window.innerWidth - 3, mouseX));
        const clampedY = Math.max(2, Math.min(window.innerHeight - 3, mouseY));
        const hitEl = document.elementFromPoint(clampedX, clampedY);

        if (speedX !== 0) {
            const targetX = getHorizontalTarget(hitEl, dirX);
            if (targetX === window) {
                window.scrollBy({ left: speedX, behavior: 'auto' });
            } else if (targetX) {
                targetX.scrollLeft += speedX;
            }
        }

        if (speedY !== 0) {
            const targetY = getVerticalTarget(hitEl, dirY);
            if (targetY === window) {
                window.scrollBy({ top: speedY, behavior: 'auto' });
            } else if (targetY) {
                targetY.scrollTop += speedY;
            }
        }

        animFrameId = requestAnimationFrame(scrollStep);
    }

    function triggerScrollLoop() {
        const config = getSettings();
        if (!config.enabled || !isInside) return;

        const { speedX, speedY } = calculateScrollDeltas(mouseX, mouseY, config);
        if ((speedX !== 0 || speedY !== 0) && !animFrameId) {
            animFrameId = requestAnimationFrame(scrollStep);
        }
    }

    window.addEventListener('mousemove', (e) => {
        mouseX = e.clientX;
        mouseY = e.clientY;
        isInside = true;
        if (e.target) {
            updateActiveScrollables(e.target);
        }
        triggerScrollLoop();
    }, { passive: true });

    document.addEventListener('mouseleave', () => {
        isInside = false;
        if (animFrameId) {
            cancelAnimationFrame(animFrameId);
            animFrameId = null;
        }
    });

    window.addEventListener('blur', () => {
        isInside = false;
        if (animFrameId) {
            cancelAnimationFrame(animFrameId);
            animFrameId = null;
        }
    });

    // Real-time synchronization when toggled in preferences
    const updateFollowScrollPrefs = (e) => {
        if (e?.detail) {
            if (typeof e.detail.enabled !== 'undefined') window.RMS_FOLLOW_SCROLL_ENABLED = e.detail.enabled;
            if (typeof e.detail.side !== 'undefined') window.RMS_FOLLOW_SCROLL_SIDE = e.detail.side;
            if (typeof e.detail.vertical !== 'undefined') window.RMS_FOLLOW_SCROLL_VERTICAL = e.detail.vertical;
        }
        if (!getSettings().enabled && animFrameId) {
            cancelAnimationFrame(animFrameId);
            animFrameId = null;
        } else if (getSettings().enabled && isInside) {
            triggerScrollLoop();
        }
    };

    window.addEventListener('rms-follow-scroll-changed', updateFollowScrollPrefs);
    window.addEventListener('storage', (e) => {
        if (e.key && e.key.startsWith('rms-follow-scroll')) {
            updateFollowScrollPrefs();
        }
    });
})();

/**
 * Auto-scroll to top of page/table on pagination navigation.
 * Ensures the user sees the latest data on the new page immediately.
 */
function scrollPageToTop(triggerEl = null) {
    const candidates = [
        document.getElementById('article-container'),
        document.querySelector('.article-container'),
        document.querySelector('.main-content'),
        document.querySelector('main'),
        document.querySelector('.content-wrapper'),
        document.querySelector('.container-fluid'),
        document.documentElement,
        document.body
    ];

    candidates.forEach(el => {
        if (el && typeof el.scrollTo === 'function') {
            try {
                el.scrollTo({ top: 0, behavior: 'smooth' });
            } catch (e) {
                el.scrollTop = 0;
            }
        }
    });

    try {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (e) {
        window.scrollTop = 0;
    }

    if (triggerEl && typeof triggerEl.closest === 'function') {
        const topElement = triggerEl.closest('.profile-card, .logs-controls-card, .table-container, .card, .container, .dts-card, table');
        if (topElement) {
            try {
                topElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (e) {}
        }
    }
}

window.scrollPageToTop = scrollPageToTop;

if (typeof document !== 'undefined') {
    // Hook into Livewire 3 commit lifecycle for any pagination action
    document.addEventListener('livewire:init', () => {
        if (window.Livewire && typeof window.Livewire.hook === 'function') {
            window.Livewire.hook('commit', ({ commit }) => {
                const isPagination = commit.calls && commit.calls.some(call =>
                    ['nextPage', 'previousPage', 'gotoPage', 'setPage', 'resetPage'].includes(call.method)
                );

                if (isPagination) {
                    scrollPageToTop();
                    setTimeout(() => scrollPageToTop(), 100);
                    setTimeout(() => scrollPageToTop(), 350);
                }
            });
        }
    });

    // Global delegated click listener for any pagination buttons across all pages
    document.addEventListener('click', (e) => {
        const btn = e.target && typeof e.target.closest === 'function' ? e.target.closest(
            'button[wire\\:click*="Page"], button[wire\\:click*="page"], ' +
            'a[wire\\:click*="Page"], a[wire\\:click*="page"], ' +
            '.pagination-btn, .rms-page-btn, .dts-page-btn, .notif-page-btn, .ars-btn, .page-link, ' +
            '.pagination button, .pagination a, [aria-label*="Page"], [aria-label*="page"]'
        ) : null;

        if (btn) {
            scrollPageToTop(btn);
            setTimeout(() => scrollPageToTop(btn), 150);
            setTimeout(() => scrollPageToTop(btn), 400);
        }
    }, true);
}