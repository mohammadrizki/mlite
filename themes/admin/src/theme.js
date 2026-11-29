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
    const adaptNavigation = () => {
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
    for (const link of sidebar.querySelectorAll('nav a[href]')) {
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
