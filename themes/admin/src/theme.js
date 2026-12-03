import HSDropdown from '@preline/dropdown/non-auto.mjs';
import HSOverlay from '@preline/overlay/non-auto.mjs';

import HSTabs from '@preline/tabs/non-auto.mjs';

import {initAttachedTabs} from './attached-tabs.js';

HSTabs.autoInit();
initAttachedTabs();
HSDropdown.autoInit();
HSOverlay.autoInit();

const sidebar = document.getElementById('workspace-navigation');

if (sidebar) {
    const desktop = window.matchMedia('(min-width: 1024px)');
    const shortcuts = document.getElementById('workspace-shortcuts');
    const desktopShortcuts = document.getElementById('workspace-desktop-shortcuts');
    const mobileShortcuts = document.getElementById('workspace-mobile-shortcuts');
    const sidebarToggle = document.getElementById('workspace-sidebar-toggle');
    const sidebarPreference = 'mlite.sidebar.collapsed';

    function setSidebarCollapsed(collapsed) {
        document.body.toggleAttribute('data-sidebar-collapsed', collapsed);
        if (!sidebarToggle) return;
        const label = collapsed ? 'Buka sidebar' : 'Lipat sidebar';
        sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        sidebarToggle.setAttribute('aria-label', label);
        sidebarToggle.title = label;
        const icon = sidebarToggle.querySelector('.fa');
        icon.classList.toggle('fa-indent', collapsed);
        icon.classList.toggle('fa-outdent', !collapsed);
    }

    try {
        setSidebarCollapsed(window.localStorage.getItem(sidebarPreference) === '1');
    } catch {
        setSidebarCollapsed(false);
    }

    sidebarToggle?.addEventListener('click', () => {
        const collapsed = !document.body.hasAttribute('data-sidebar-collapsed');
        setSidebarCollapsed(collapsed);
        try {
            window.localStorage.setItem(sidebarPreference, collapsed ? '1' : '0');
        } catch {
            // The current page still works when storage is unavailable.
        }
    });

    const adaptNavigation = () => {
        const slot = desktop.matches ? desktopShortcuts : mobileShortcuts;
        if (shortcuts && slot && shortcuts.parentElement !== slot) {
            const focused = shortcuts.contains(document.activeElement) ? document.activeElement : null;
            slot.append(shortcuts);
            if (desktop.matches) focused?.focus({preventScroll: true});
        }
        if (desktop.matches) {
            if (sidebar.classList.contains('open')) HSOverlay.close(sidebar);
            sidebar.removeAttribute('role');
        } else {
            sidebar.setAttribute('role', 'dialog');
        }
    };
    adaptNavigation();
    desktop.addEventListener('change', adaptNavigation);

    const current = new URL(window.location.href);
    const links = new Set([...sidebar.querySelectorAll('a[href]'), ...(shortcuts?.querySelectorAll('a[href]') ?? [])]);
    for (const link of links) {
        const destination = new URL(link.href, current);
        if (destination.origin !== current.origin || destination.pathname !== current.pathname || link.target === '_blank') continue;
        link.setAttribute('aria-current', 'page');
        for (let group = link.closest('details'); group; group = group.parentElement.closest('details')) group.open = true;
    }

    // Let Preline release the focus trap before displaying a legacy Bootstrap modal.
    sidebar.addEventListener('click', event => {
        if (event.target.closest('[data-toggle="modal"]') && !desktop.matches) HSOverlay.close(sidebar);
    }, {capture: true});
}
