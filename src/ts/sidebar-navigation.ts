/**
 * @copyright 2026 Deltablot
 * @license AGPL-3.0
 */
import { readStorage, writeStorage } from './localStorage';

import { COMPACT, DEFAULT, MIN, MAX, SNAP, readSidebarWidth, sidebarWidthKey } from './sidebar-layout';

function icon(name: string): HTMLElement {
  const el = document.createElement('i');
  el.className = `fas ${name} fa-fw`;
  el.setAttribute('aria-hidden', 'true');
  return el;
}

function button(label: string, className: string): HTMLButtonElement {
  const el = document.createElement('button');
  el.type = 'button';
  el.className = className;
  el.setAttribute('aria-label', label);
  el.title = label;
  return el;
}

// The server owns the static layout. This module only hydrates interactions.
export function initSidebarNavigation(userId: number, teamId: number): boolean {
  const sidebar = document.getElementById('workspace-sidebar');
  if (sidebar?.dataset.initialized === 'true') return true;
  const navbar = document.getElementById('main-navbar');
  const container = document.getElementById('container');
  const hamburger = navbar?.querySelector<HTMLButtonElement>('.navbar-toggler');
  const scroll = sidebar?.querySelector<HTMLElement>('.sidebar-scroll');
  const grip = sidebar?.querySelector<HTMLElement>('.sidebar-resize');
  const collapse = sidebar?.querySelector<HTMLButtonElement>('.sidebar-collapse');
  const close = sidebar?.querySelector<HTMLButtonElement>('.sidebar-close');
  const drawer = document.getElementById('workspace-drawer') as HTMLDialogElement | null;
  if (!Number.isSafeInteger(userId) || userId <= 0 || !navbar || !container || !hamburger || !sidebar || !scroll || !grip || !collapse || !close || !drawer) return false;

  const root = document.documentElement;
  const mobile = window.matchMedia('(max-width: 767.98px)');
  const storageKey = `persistent_sidebar_${userId}_${teamId}`;
  const widthKey = sidebarWidthKey(userId);
  const expandedWidthKey = `${widthKey}_expanded`;
  const strings = navbar.dataset;
  const disclosureKey = `${storageKey}_disclosures`;
  const scrollKey = `${storageKey}_scroll`;
  const openGroups = new Map<string, boolean>();
  try {
    const saved: unknown = JSON.parse(readStorage(disclosureKey) ?? '{}');
    if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
      Object.entries(saved).forEach(([id, open]) => {
        if (typeof open === 'boolean') openGroups.set(id, open);
      });
    }
  } catch {
    // Ignore invalid preferences.
  }
  function rememberDisclosure(id: string, open: boolean): void {
    if (id === 'createNewDropdown') return;
    openGroups.set(id, open);
    writeStorage(disclosureKey, JSON.stringify(Object.fromEntries(openGroups)));
  }
  function scrollStorageKey(): string {
    return `${scrollKey}_${mobile.matches ? 'mobile' : 'desktop'}`;
  }
  function restoreScroll(): void {
    try {
      scroll.scrollTop = Number(sessionStorage.getItem(scrollStorageKey())) || 0;
    } catch {
      // Storage is optional.
    }
  }
  function rememberScroll(): void {
    // A closed mobile drawer has no layout and must not overwrite its position.
    if (mobile.matches && !drawer.open) return;
    try {
      sessionStorage.setItem(scrollStorageKey(), String(scroll.scrollTop));
    } catch {
      // Storage is optional.
    }
  }
  const readWidth = (key: string, fallback: number): number => {
    const value = Number(readStorage(key));
    return value >= MIN && value <= MAX ? value : fallback;
  };
  let expandedWidth = readWidth(expandedWidthKey, DEFAULT);
  let width = readSidebarWidth(userId);
  // A compact flyout is transient: it must not overwrite the expanded accordion state.
  let flyout: { control: HTMLButtonElement; menu: HTMLElement; wasHidden: boolean } | null = null;
  let flyoutTimer: number | undefined;
  const isCompact = () => width === COMPACT && !mobile.matches;

  function cancelFlyoutClose(): void {
    window.clearTimeout(flyoutTimer);
  }

  function closeFlyout(restoreFocus = false): void {
    cancelFlyoutClose();
    if (!flyout) return;
    const { control, menu, wasHidden } = flyout;
    flyout = null;
    if (restoreFocus || menu.contains(document.activeElement)) control.focus({ preventScroll: true });
    menu.classList.remove('sidebar-flyout');
    menu.style.removeProperty('--flyout-top');
    menu.style.removeProperty('--flyout-left');
    menu.hidden = wasHidden;
    control.setAttribute('aria-expanded', String(!isCompact() && !menu.hidden));
  }

  function positionFlyout(): void {
    if (!flyout) return;
    const { control, menu } = flyout;
    const anchor = control.getBoundingClientRect();
    const bounds = scroll.getBoundingClientRect();
    if (anchor.bottom <= bounds.top || anchor.top >= bounds.bottom) {
      closeFlyout();
      return;
    }
    const left = sidebar.getBoundingClientRect().right;
    const top = Math.max(8, Math.min(anchor.top, window.innerHeight - menu.offsetHeight - 8));
    menu.style.setProperty('--flyout-left', `${left}px`);
    menu.style.setProperty('--flyout-top', `${top}px`);
  }

  function openFlyout(control: HTMLButtonElement, menu: HTMLElement, focus = false): void {
    if (!isCompact() || drag) return;
    cancelFlyoutClose();
    if (flyout?.menu !== menu) {
      closeFlyout();
      flyout = { control, menu, wasHidden: menu.hidden };
      menu.hidden = false;
      menu.classList.add('sidebar-flyout');
      control.setAttribute('aria-expanded', 'true');
    }
    positionFlyout();
    if (focus) menu.querySelector<HTMLElement>('a[href]:not(.disabled), button:not(:disabled), input:not(:disabled), select:not(:disabled)')?.focus();
  }

  function scheduleFlyoutClose(): void {
    cancelFlyoutClose();
    flyoutTimer = window.setTimeout(() => {
      if (!flyout) return;
      const { control, menu } = flyout;
      if (control.matches(':hover') || menu.matches(':hover') || menu.contains(document.activeElement)) return;
      closeFlyout();
    }, 180);
  }

  document.addEventListener('pointerdown', event => {
    if (!flyout || !(event.target instanceof Node)) return;
    if (!flyout.control.contains(event.target) && !flyout.menu.contains(event.target)) closeFlyout();
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !flyout || event.defaultPrevented) return;
    event.preventDefault();
    closeFlyout(true);
  });
  scroll.addEventListener('scroll', positionFlyout, { passive: true });
  window.addEventListener('resize', positionFlyout);

  function applyWidth(next: number, persist = true): void {
    closeFlyout();
    width = next < SNAP ? COMPACT : Math.max(MIN, Math.min(MAX, next));
    if (width !== COMPACT) expandedWidth = width;
    root.style.setProperty('--sidebar-width', `${width}px`);
    sidebar.classList.toggle('sidebar-compact', width === COMPACT && !mobile.matches);
    root.classList.toggle('workspace-sidebar-compact', isCompact());
    sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-disclosure').forEach(control => {
      const menu = document.getElementById(control.getAttribute('aria-controls') ?? '');
      if (menu) control.setAttribute('aria-expanded', String(!menu.hidden && (width !== COMPACT || mobile.matches)));
    });
    sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-quick > button[aria-controls]').forEach(control => {
      const panel = document.getElementById(control.getAttribute('aria-controls') ?? '');
      if (panel) control.setAttribute('aria-expanded', String(!panel.hidden && (width !== COMPACT || mobile.matches)));
    });
    grip.setAttribute('aria-valuenow', String(width));
    collapse.setAttribute('aria-expanded', String(width !== COMPACT));
    if (persist) {
      writeStorage(widthKey, String(width));
      writeStorage(expandedWidthKey, String(expandedWidth));
    }
  }
  const toggleWidth = () => applyWidth(width === COMPACT ? expandedWidth : COMPACT);
  collapse.setAttribute('aria-controls', sidebar.id);
  collapse.addEventListener('click', toggleWidth);
  grip.addEventListener('dblclick', toggleWidth);
  grip.addEventListener('keydown', event => {
    let next: number;
    switch (event.key) {
    case 'ArrowLeft': next = width <= MIN ? COMPACT : width - 16; break;
    case 'ArrowRight': next = width === COMPACT ? MIN : width + 16; break;
    case 'Home': next = COMPACT; break;
    case 'End': next = MAX; break;
    default: return;
    }
    event.preventDefault();
    applyWidth(next);
  });
  let drag: { pointer: number; start: number; width: number; expanded: number } | null = null;
  grip.addEventListener('pointerdown', event => {
    if (event.button !== 0 || mobile.matches) return;
    event.preventDefault();
    drag = {pointer: event.pointerId, start: event.clientX, width, expanded: expandedWidth};
    grip.setPointerCapture(event.pointerId);
    root.classList.add('sidebar-resizing');
  });
  grip.addEventListener('pointermove', event => {
    if (drag?.pointer !== event.pointerId) return;
    applyWidth(drag.width + event.clientX - drag.start, false);
  });
  function endDrag(event: PointerEvent, cancel = false): void {
    if (drag?.pointer !== event.pointerId) return;
    if (cancel) {
      expandedWidth = drag.expanded;
      applyWidth(drag.width, false);
    } else {
      if (width === COMPACT) expandedWidth = drag.expanded;
      applyWidth(width);
    }
    drag = null;
    root.classList.remove('sidebar-resizing');
  }
  grip.addEventListener('pointerup', event => endDrag(event));
  grip.addEventListener('pointercancel', event => endDrag(event, true));
  grip.addEventListener('lostpointercapture', event => endDrag(event, true));

  const pinEdit = sidebar.querySelector<HTMLButtonElement>('.sidebar-pin-edit');
  function setPinEditing(enabled: boolean): void {
    sidebar.classList.toggle('sidebar-manage-pins', enabled);
    pinEdit?.setAttribute('aria-pressed', String(enabled));
  }
  pinEdit?.addEventListener('click', () => setPinEditing(pinEdit.getAttribute('aria-pressed') !== 'true'));

  function closeDrawer(restoreFocus = true): void {
    if (!drawer.open) return;
    rememberScroll();
    drawer.close();
    setPinEditing(false);
    hamburger.setAttribute('aria-expanded', 'false');
    if (restoreFocus) hamburger.focus();
  }
  function openDrawer(): void {
    if (!mobile.matches || drawer.open || typeof drawer.showModal !== 'function') return;
    drawer.showModal();
    hamburger.setAttribute('aria-expanded', 'true');
    close.focus();
    restoreScroll();
  }
  hamburger.removeAttribute('data-toggle');
  hamburger.removeAttribute('data-target');
  hamburger.setAttribute('aria-controls', drawer.id);
  hamburger.addEventListener('click', () => {
    if (!mobile.matches) return;
    if (drawer.open) closeDrawer();
    else openDrawer();
  });
  close.addEventListener('click', () => closeDrawer());
  drawer.addEventListener('cancel', event => {
    event.preventDefault();
    closeDrawer();
  });
  drawer.addEventListener('click', event => {
    if (event.target === drawer) closeDrawer();
  });
  function syncLayout(): void {
    if (mobile.matches) drawer.append(sidebar);
    else {
      closeDrawer(false);
      if (sidebar.parentElement !== container) container.insertBefore(sidebar, navbar);
    }
    applyWidth(width, false);
  }
  mobile.addEventListener('change', syncLayout);

  // Bind the server-rendered disclosure, preserving saved accordion state.
  function bindDisclosure(control: HTMLButtonElement, menu: HTMLElement): void {
    const active = control.classList.contains('sidebar-current-group');
    menu.hidden = !(openGroups.get(control.id) ?? active);
    control.setAttribute('aria-expanded', String(!menu.hidden));
    menu.dataset.flyoutTitle = control.title;
    let pointerType = '';
    control.addEventListener('pointerdown', event => { pointerType = event.pointerType; });
    control.addEventListener('pointerenter', event => {
      if (event.pointerType === 'mouse') openFlyout(control, menu);
    });
    control.addEventListener('pointerleave', () => {
      if (flyout?.menu === menu) scheduleFlyoutClose();
    });
    menu.addEventListener('pointerenter', () => {
      if (flyout?.menu === menu) cancelFlyoutClose();
    });
    menu.addEventListener('pointerleave', () => {
      if (flyout?.menu === menu) scheduleFlyoutClose();
    });
    const onFocusOut = (event: FocusEvent) => {
      if (flyout?.menu !== menu) return;
      const next = event.relatedTarget;
      if (next instanceof Node && (control.contains(next) || menu.contains(next))) return;
      scheduleFlyoutClose();
    };
    control.addEventListener('focusout', onFocusOut);
    menu.addEventListener('focusout', onFocusOut);
    control.addEventListener('keydown', event => {
      if (!isCompact() || !['ArrowRight', 'ArrowDown'].includes(event.key)) return;
      event.preventDefault();
      openFlyout(control, menu, true);
    });
    control.addEventListener('click', event => {
      if (isCompact()) {
        // A mouse click after hover should not immediately dismiss the flyout.
        if (flyout?.menu === menu && event.detail !== 0 && pointerType !== 'mouse') closeFlyout(true);
        else openFlyout(control, menu, event.detail === 0);
        return;
      }
      menu.hidden = !menu.hidden;
      control.setAttribute('aria-expanded', String(!menu.hidden));
      rememberDisclosure(control.id, !menu.hidden);
    });
  }

  sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-disclosure').forEach(control => {
    const menu = document.getElementById(control.getAttribute('aria-controls') ?? '');
    if (menu) bindDisclosure(control, menu);
  });
  const pinnedMenu = document.getElementById('sidebar-pinned-items');
  const pinnedToggle = document.getElementById('sidebar-pinned-toggle') as HTMLButtonElement;
  sidebar.querySelectorAll<HTMLAnchorElement>('a.sidebar-link.disabled').forEach(link => {
    link.addEventListener('click', event => event.preventDefault());
  });

  const quick = document.getElementById('sidepanel-buttons');
  if (quick) {
    quick.querySelectorAll<HTMLButtonElement>(':scope > button[aria-controls]').forEach(control => {
      const panel = document.getElementById(control.getAttribute('aria-controls') ?? '');
      if (!panel) return;
      control.addEventListener('click', event => {
        if (!mobile.matches && width === COMPACT) {
          applyWidth(expandedWidth);
          // If it was already open before compact mode, do not toggle it off.
          if (!panel.hidden) event.stopPropagation();
        }
      });
    });
    // Restoring an already open panel during page load must not open the mobile
    // drawer or override the saved compact width. Explicit actions can reveal it.
    let ready = document.readyState === 'complete';
    document.addEventListener('DOMContentLoaded', () => { ready = true; }, {once: true});
    document.addEventListener('sidebar-panel-open', event => {
      if (!(event instanceof CustomEvent)) return;
      const panel = document.getElementById(event.detail);
      if (!panel || !quick.contains(panel)) return;
      if (!ready) {
        if (!mobile.matches && width === COMPACT) {
          queueMicrotask(() => document.getElementById(`${panel.id}Opener`)?.setAttribute('aria-expanded', 'false'));
        }
        return;
      }
      if (mobile.matches) openDrawer();
      else if (width === COMPACT) applyWidth(expandedWidth);
      const opener = document.getElementById(`${panel.id}Opener`);
      opener?.scrollIntoView({block: 'nearest'});
    });
  }
  // Restrict pins to links that actually exist for this user/team. Never create an
  // arbitrary href from storage, and do not pin actions or disabled destinations.
  const sources = new Map<string, HTMLAnchorElement>();
  const pinButtons = new Map<string, HTMLButtonElement>();
  let pins: string[] = [];
  try {
    const saved: unknown = JSON.parse(readStorage(storageKey) ?? '[]');
    if (Array.isArray(saved)) pins = saved.filter((entry): entry is string => typeof entry === 'string');
  } catch {
    // Ignore invalid preferences.
  }
  function pinButton(key: string, isPinned: boolean, existing?: HTMLButtonElement): HTMLButtonElement {
    const link = sources.get(key);
    const title = `${isPinned ? strings.sidebarUnpin : strings.sidebarPin}: ${link.title}`;
    const control = existing ?? button(title, 'sidebar-pin');
    control.setAttribute('aria-pressed', String(isPinned));
    if (!existing) control.append(icon('fa-thumbtack'));
    control.addEventListener('click', () => {
      const inPinnedMenu = pinnedMenu.contains(control);
      const wasPinned = pins.includes(key);
      pins = wasPinned ? pins.filter(entry => entry !== key) : [...pins, key];
      writeStorage(storageKey, JSON.stringify(pins));
      renderPins();
      if (!wasPinned) {
        pinnedMenu.hidden = false;
        pinnedToggle.setAttribute('aria-expanded', String(!isCompact() || flyout?.menu === pinnedMenu));
        rememberDisclosure(pinnedToggle.id, true);
      }
      if (inPinnedMenu) {
        const original = pinButtons.get(key);
        if (original?.getClientRects().length && getComputedStyle(original).visibility === 'visible') original.focus();
        else pinnedToggle.focus();
      } else if (getComputedStyle(control).visibility === 'hidden') {
        link.focus({preventScroll: true});
      }
    });
    return control;
  }
  function rowWithPin(link: HTMLAnchorElement, pin: HTMLButtonElement): HTMLElement {
    const row = document.createElement('div');
    row.className = 'sidebar-pin-row';
    row.append(link, pin);
    return row;
  }
  function renderPins(): void {
    pinnedMenu.replaceChildren();
    sources.forEach((source, key) => {
      const pressed = pins.includes(key);
      const pin = pinButtons.get(key);
      const title = `${pressed ? strings.sidebarUnpin : strings.sidebarPin}: ${source.title}`;
      pin.setAttribute('aria-pressed', String(pressed));
      pin.setAttribute('aria-label', title);
      pin.title = title;
    });
    pins.forEach(key => {
      const source = sources.get(key);
      if (!source) return;
      const clone = source.cloneNode(true) as HTMLAnchorElement;
      clone.removeAttribute('id');
      pinnedMenu.append(rowWithPin(clone, pinButton(key, true)));
    });
    if (!pinnedMenu.childElementCount) {
      const empty = document.createElement('div');
      empty.className = 'sidebar-empty';
      empty.textContent = strings.sidebarEmpty;
      pinnedMenu.append(empty);
    }
  }
  scroll.querySelectorAll<HTMLAnchorElement>('a.sidebar-link[href]').forEach(link => {
    if (link.classList.contains('disabled') || link.getAttribute('aria-disabled') === 'true' || link.hasAttribute('data-action')) return;
    const url = new URL(link.href);
    if (url.origin !== location.origin || sources.has(url.pathname + url.search)) return;
    const key = url.pathname + url.search;
    sources.set(key, link);
    const existing = link.parentElement.querySelector<HTMLButtonElement>(':scope > .sidebar-pin');
    if (!existing) {
      sources.delete(key);
      return;
    }
    pinButtons.set(key, pinButton(key, pins.includes(key), existing));
  });
  pins = [...new Set(pins)].filter(key => sources.has(key));
  renderPins();
  pinnedMenu.hidden = !(openGroups.get(pinnedToggle.id) ?? (pins.length > 0));
  pinnedToggle.setAttribute('aria-expanded', String(!pinnedMenu.hidden));

  // Keep the admin shortcut selection in sync with the page's existing tabs.
  function syncAdminTab(): void {
    const currentTab = new URLSearchParams(location.search).get('tab') ?? '1';
    sidebar.querySelectorAll<HTMLAnchorElement>('.sidebar-admin a, #sidebar-pinned-items a').forEach(link => {
      const url = new URL(link.href);
      if (!['/admin.php', '/sysconfig.php'].some(path => url.pathname.endsWith(path))) return;
      const active = url.pathname === location.pathname && url.searchParams.get('tab') === currentTab;
      link.classList.toggle('active', active);
      if (active) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
  }
  container.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('[data-action="switch-tab"]')) {
      requestAnimationFrame(syncAdminTab);
    }
  });
  window.addEventListener('popstate', syncAdminTab);

  // Close only for navigation or an action outside the inline panels. The user
  // must be able to add tasks, filter tags and tick steps without losing the drawer.
  sidebar.addEventListener('click', event => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const link = target.closest<HTMLAnchorElement>('a[href]:not(.disabled)');
    if (link && link.getAttribute('href') !== '#' && !link.hasAttribute('data-action')) {
      closeFlyout();
      closeDrawer();
      return;
    }
    if (target.closest('.sidebar-quick')) return;
    if (target.closest('[data-action]')) {
      closeFlyout();
      closeDrawer();
    }
  });
  // Save the actual initial state too, including groups opened by default on
  // the current page. The next page should not collapse them just because its
  // active destination differs. Create is a transient menu, not a preference.
  sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-disclosure').forEach(control => {
    if (control.id === 'createNewDropdown') return;
    const menu = document.getElementById(control.getAttribute('aria-controls') ?? '');
    if (menu) openGroups.set(control.id, !menu.hidden);
  });
  writeStorage(disclosureKey, JSON.stringify(Object.fromEntries(openGroups)));
  syncLayout();
  sidebar.dataset.initialized = 'true';
  // Restore after CSS has been applied, before the next paint. Keep the scroll
  // per tab so two open eLabFTW tabs do not fight over their positions.
  if (!mobile.matches) {
    restoreScroll();
    const stylesheet = document.getElementById('main-stylesheet') as HTMLLinkElement | null;
    if (stylesheet && !stylesheet.sheet) {
      stylesheet.addEventListener('load', restoreScroll, { once: true });
    }
  }
  window.addEventListener('pagehide', rememberScroll);
  return true;
}
