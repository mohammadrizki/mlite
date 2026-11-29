const lists = ':is(.nav-tabs, .nav-pills, [role="tablist"]):not(.nav-wizard)';
const controls = ':scope > li > a, :scope > li > button, :scope > [role="tab"], :scope > [data-hs-tab]';
const switches = '[data-toggle="tab"], [data-toggle="pill"], [data-hs-tab]';
const states = new WeakMap();
let nextId = 0;

function measure(frame) {
    const end = frame.scrollWidth - frame.clientWidth;
    const offset = Math.abs(frame.scrollLeft);
    frame.toggleAttribute('data-more-left', offset > 1);
    frame.toggleAttribute('data-more-right', offset < end - 1);
}

function panelFor(tab) {
    const target = tab.getAttribute('data-hs-tab') || tab.getAttribute('data-target') || tab.getAttribute('href');
    return target?.startsWith('#') ? document.getElementById(target.slice(1)) : null;
}

function sync(list, active) {
    const tabs = [...list.querySelectorAll(controls)].filter(tab => tab.matches(switches));
    if (!tabs.length) return;
    list.setAttribute('role', 'tablist');
    active ??= tabs.find(tab => tab.classList.contains('active') || tab.parentElement?.matches('li.active'))
        ?? tabs.find(tab => tab.getAttribute('aria-selected') === 'true');
    for (const tab of tabs) {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-selected', String(tab === active));
        tab.tabIndex = (active ? tab === active : tab === tabs[0]) ? 0 : -1;
        const panel = panelFor(tab);
        if (!panel) continue;
        if (!tab.id) {
            let id;
            do { id = 'mlite-tab-' + ++nextId; } while (document.getElementById(id));
            tab.id = id;
        }
        tab.setAttribute('aria-controls', panel.id);
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tab.id);
    }
}

function enhance(list) {
    if (states.has(list)) {
        sync(list);
        return;
    }
    if (!list.querySelector(controls) || (list.matches('.nav-pills:not(.nav-tabs):not([role="tablist"])') && !list.querySelector(switches))) return;

    const frame = document.createElement('div');
    frame.className = 'mlite-attached-tabs-frame';
    list.before(frame);
    frame.append(list);
    list.classList.add('mlite-attached-tabs');
    const measureFrame = () => measure(frame);
    const resize = typeof ResizeObserver === 'function' ? new ResizeObserver(measureFrame) : null;
    states.set(list, resize);
    for (const node of [frame, list]) resize?.observe(node);
    frame.addEventListener('scroll', measureFrame, {passive: true});
    sync(list);
    measureFrame();
}

function visit(node, callback) {
    if (node.nodeType !== 1) return;
    if (node.matches(lists)) callback(node);
    for (const list of node.querySelectorAll(lists)) callback(list);
}

export function initAttachedTabs() {
    visit(document.body, enhance);

    const changes = new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.removedNodes) {
                visit(node, list => {
                    if (!list.isConnected) {
                        states.get(list)?.disconnect();
                        states.delete(list);
                    }
                });
            }
            for (const node of record.addedNodes) {
                if (node.isConnected) visit(node, enhance);
            }
            const list = record.target.closest?.(lists);
            if (list?.isConnected) enhance(list);
        }
    });
    changes.observe(document.body, {childList: true, subtree: true});

    window.jQuery?.(document).on('shown.bs.tab', switches, event => {
        const list = event.target.closest('.mlite-attached-tabs');
        if (list) sync(list, event.target);
    });

    document.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key) || event.altKey || event.ctrlKey || event.metaKey) return;
        const current = event.target.closest(switches);
        const list = current?.closest('.mlite-attached-tabs');
        if (!list) return;
        const tabs = [...list.querySelectorAll(controls)].filter(tab =>
            tab.matches(switches) && !tab.matches(':disabled, [aria-disabled="true"], [hidden]') &&
            !tab.parentElement.matches('li.disabled, li.hidden, li[hidden]'));
        const index = tabs.indexOf(current);
        if (index < 0) return;
        const to = {ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1}[event.key];
        const next = tabs[(to + tabs.length) % tabs.length];
        event.preventDefault();
        event.stopPropagation();
        next.click();
        next.focus({preventScroll: true});
        next.scrollIntoView?.({block: 'nearest', inline: 'nearest'});
    }, {capture: true});
}
