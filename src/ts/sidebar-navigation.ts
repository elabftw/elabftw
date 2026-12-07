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

function label(text: string): HTMLElement {
  const el = document.createElement('span');
  el.className = 'sidebar-label';
  el.textContent = text;
  return el;
}

export function initSidebarNavigation(userId: number, teamId: number): boolean {
  if (document.documentElement.classList.contains('has-workspace-sidebar')) return true;
  const navbar = document.getElementById('main-navbar');
  const container = document.getElementById('container');
  const main = document.getElementById('main-nav');
  const navigation = main?.querySelector<HTMLElement>('.navbar-nav');
  const hamburger = navbar?.querySelector<HTMLButtonElement>('.navbar-toggler');
  const brand = navbar?.querySelector<HTMLAnchorElement>('a:has(.logo-header)');
  // Keep the existing navigation for login and anonymous sessions.
  if (typeof HTMLDialogElement === 'undefined' || !('showModal' in HTMLDialogElement.prototype) || document.getElementById('workspace-sidebar') || !Number.isSafeInteger(userId) || userId <= 0 || !navbar || !container || !main || !navigation || !hamburger || !brand) return false;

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
  const sidebar = document.createElement('nav');
  sidebar.id = 'workspace-sidebar';
  sidebar.setAttribute('aria-label', navbar.getAttribute('aria-label') ?? '');
  const header = document.createElement('div');
  header.className = 'sidebar-header';
  const logo = brand.cloneNode(true) as HTMLAnchorElement;
  logo.className = 'sidebar-brand';
  header.append(logo);
  const close = button(strings.sidebarClose, 'sidebar-close sidebar-icon-button');
  close.append(icon('fa-xmark'));
  header.append(close);
  const collapse = button(strings.sidebarToggle, 'sidebar-collapse sidebar-icon-button');
  collapse.append(icon('fa-angles-left'));
  header.append(collapse);
  sidebar.append(header);
  const scroll = document.createElement('div');
  scroll.className = 'sidebar-scroll';
  sidebar.append(scroll);
  const grip = document.createElement('div');
  grip.className = 'sidebar-resize';
  grip.tabIndex = 0;
  grip.setAttribute('role', 'separator');
  grip.setAttribute('aria-orientation', 'vertical');
  grip.setAttribute('aria-label', strings.sidebarResize);
  grip.setAttribute('aria-controls', sidebar.id);
  grip.setAttribute('aria-valuemin', String(COMPACT));
  grip.setAttribute('aria-valuemax', String(MAX));
  sidebar.append(grip);
  const drawer = document.createElement('dialog');
  drawer.id = 'workspace-drawer';
  drawer.setAttribute('aria-label', navbar.getAttribute('aria-label') ?? '');
  container.append(drawer);
  container.insertBefore(sidebar, navbar);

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
    const logoImage = logo.querySelector('img');
    const favicon = document.querySelector<HTMLLinkElement>('link[rel="icon"]:not([sizes])');
    const originalLogo = brand.querySelector('img');
    if (logoImage && originalLogo) {
      logoImage.src = width === COMPACT && !mobile.matches && favicon ? favicon.href : originalLogo.src;
    }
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
    collapse.replaceChildren(icon(width === COMPACT ? 'fa-angles-right' : 'fa-angles-left'));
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

  function closeDrawer(restoreFocus = true): void {
    if (!drawer.open) return;
    rememberScroll();
    drawer.close();
    hamburger.setAttribute('aria-expanded', 'false');
    if (restoreFocus) hamburger.focus();
  }
  function openDrawer(): void {
    if (!mobile.matches || drawer.open) return;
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
      container.insertBefore(sidebar, navbar);
    }
    applyWidth(width, false);
  }
  mobile.addEventListener('change', syncLayout);

  function decorateLink(link: HTMLAnchorElement, fallbackIcon = 'fa-link'): void {
    const name = link.textContent.trim() || link.getAttribute('aria-label') || '';
    const existing = link.querySelector('i');
    const glyph = existing ?? icon(fallbackIcon);
    glyph.classList.remove('mr-1', 'mr-2');
    glyph.classList.add('fa-fw');
    glyph.setAttribute('aria-hidden', 'true');
    link.replaceChildren(glyph, label(name));
    link.classList.add('sidebar-link');
    link.title = name;
    if (link.classList.contains('active')) link.setAttribute('aria-current', 'page');
    if (link.classList.contains('disabled')) {
      link.setAttribute('aria-disabled', 'true');
      link.tabIndex = -1;
      link.addEventListener('click', event => event.preventDefault());
    }
  }

  // Preserve the server-rendered links and permission checks. Disclosure buttons are
  // independent of Bootstrap dropdowns; the category picker keeps its existing ID.
  function disclosure(trigger: HTMLElement, menu: HTMLElement, glyph?: string, text?: string): HTMLButtonElement {
    const name = text ?? trigger.textContent.trim();
    const control = button(name, 'sidebar-link sidebar-disclosure');
    control.id = trigger.id || `sidebar-group-${menu.id}`;
    const existing = trigger.querySelector('i, .initials');
    control.append(existing ?? icon(glyph ?? 'fa-folder'), label(name), icon('fa-chevron-down'));
    control.lastElementChild.classList.add('sidebar-chevron');
    if (!menu.id) menu.id = `${control.id}-items`;
    control.setAttribute('aria-controls', menu.id);
    const active = trigger.classList.contains('active') || !!menu.querySelector('.active');
    control.classList.toggle('sidebar-current-group', active);
    menu.classList.add('sidebar-menu');
    menu.classList.remove('show');
    menu.hidden = !(openGroups.get(control.id) ?? active);
    control.setAttribute('aria-expanded', String(!menu.hidden));
    trigger.replaceWith(control);
    menu.dataset.flyoutTitle = name;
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
    return control;
  }

  const create = document.getElementById('createNewDropdown');
  const createGroup = create?.parentElement;
  const createMenu = document.getElementById('navbar-create-dropdown');
  if (create && createGroup && createMenu) {
    scroll.append(createGroup);
    createGroup.classList.add('sidebar-create');
    disclosure(create, createMenu, 'fa-plus', strings.sidebarCreate);
    createMenu.querySelector('.dropdown-header')?.remove();
    // The original create actions use delegated data-action handlers.
    createMenu.querySelectorAll<HTMLElement>('div[data-action]').forEach(item => {
      const action = button(item.textContent.trim(), 'dropdown-item sidebar-link');
      action.dataset.action = item.dataset.action;
      action.dataset.type = item.dataset.type;
      action.append(...Array.from(item.childNodes));
      item.replaceWith(action);
    });
  }

  const pinned = document.createElement('div');
  pinned.className = 'sidebar-pinned';
  const pinnedMenu = document.createElement('div');
  pinnedMenu.id = 'sidebar-pinned-items';
  const pinnedPlaceholder = button(strings.sidebarPinned, '');
  pinnedPlaceholder.id = 'sidebar-pinned-toggle';
  pinned.append(pinnedPlaceholder, pinnedMenu);
  const pinnedToggle = disclosure(pinnedPlaceholder, pinnedMenu, 'fa-thumbtack', strings.sidebarPinned);
  scroll.append(pinned, navigation);
  navigation.classList.add('sidebar-navigation');
  const groups = new Map([['navExperimentsDropdown', 'fa-flask'], ['navResourcesDropdown', 'fa-cubes-stacked'], ['navToolsDropdown', 'fa-wrench']]);
  groups.forEach((glyph, id) => {
    const trigger = document.getElementById(id);
    const menu = trigger?.parentElement?.querySelector<HTMLElement>('.dropdown-menu');
    if (trigger && menu) disclosure(trigger, menu, glyph);
  });
  navigation.querySelectorAll<HTMLAnchorElement>('a').forEach(link => {
    const href = link.getAttribute('href');
    const glyph = href === 'scheduler.php' ? 'fa-calendar-days' : href === 'team.php' ? 'fa-users' : 'fa-house';
    decorateLink(link, glyph);
  });

  const adminTemplate = document.getElementById('sidebar-admin-links') as HTMLTemplateElement | null;
  if (adminTemplate) {
    const administration = adminTemplate.content.cloneNode(true) as DocumentFragment;
    administration.querySelectorAll<HTMLElement>('[data-sidebar-admin]').forEach(group => {
      const trigger = group.querySelector<HTMLElement>('button');
      const menu = group.querySelector<HTMLElement>('.sidebar-menu');
      disclosure(trigger, menu, group.dataset.sidebarAdmin);
      menu.querySelectorAll<HTMLAnchorElement>('a').forEach(link => {
        const url = new URL(link.href);
        const currentTab = new URLSearchParams(location.search).get('tab') ?? '1';
        const isCurrent = url.pathname === location.pathname && url.searchParams.get('tab') === currentTab;
        link.classList.toggle('active', isCurrent);
        decorateLink(link);
        if (isCurrent) {
          const control = group.querySelector('button');
          menu.hidden = !(openGroups.get(control.id) ?? true);
          control.setAttribute('aria-expanded', String(!menu.hidden));
          control.classList.add('sidebar-current-group');
        }
      });
    });
    scroll.append(administration);
  }

  const quick = document.getElementById('sidepanel-buttons');
  if (quick) {
    quick.className = 'sidebar-quick';
    quick.querySelectorAll<HTMLButtonElement>('button').forEach(control => {
      control.classList.add('sidebar-link');
      control.append(label(control.id === 'favtagsPanelOpener' ? strings.sidebarFavorites : strings.sidebarTodo));
      const panel = document.getElementById(control.getAttribute('aria-controls') ?? '');
      if (!panel) return;
      control.append(icon('fa-chevron-down'));
      control.lastElementChild.classList.add('sidebar-chevron');
      panel.classList.add('sidebar-inline-panel');
      // Reuse the original nodes, IDs, Svelte host and delegated handlers.
      panel.querySelector('[data-purpose="hide"]')?.remove();
      const taskList = panel.querySelector<HTMLElement>('[data-save-hidden="todolistMainDiv"]');
      if (taskList) {
        taskList.previousElementSibling?.remove();
        taskList.removeAttribute('data-save-hidden');
        taskList.hidden = false;
      } else {
        panel.querySelector('h3')?.remove();
      }
      control.after(panel);
      control.addEventListener('click', event => {
        if (!mobile.matches && width === COMPACT) {
          applyWidth(expandedWidth);
          // If it was already open before compact mode, do not toggle it off.
          if (!panel.hidden) event.stopPropagation();
        }
      });
    });
    scroll.append(quick);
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
  function pinButton(key: string, isPinned: boolean): HTMLButtonElement {
    const link = sources.get(key);
    const title = `${isPinned ? strings.sidebarUnpin : strings.sidebarPin}: ${link.title}`;
    const control = button(title, 'sidebar-pin');
    control.setAttribute('aria-pressed', String(isPinned));
    control.append(icon('fa-thumbtack'));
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
        if (original?.getClientRects().length) original.focus();
        else pinnedToggle.focus();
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
    const pin = pinButton(key, pins.includes(key));
    pinButtons.set(key, pin);
    const parent = link.parentNode;
    const next = link.nextSibling;
    parent.insertBefore(rowWithPin(link, pin), next);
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
  const pageTitle = document.createElement('span');
  pageTitle.className = 'sidebar-page-title';
  pageTitle.textContent = document.title.replace(/ - eLabFTW$/, '');
  navbar.insertBefore(pageTitle, main);
  // Save the actual initial state too, including groups opened by default on
  // the current page. The next page should not collapse them just because its
  // active destination differs. Create is a transient menu, not a preference.
  sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-disclosure').forEach(control => {
    if (control.id === 'createNewDropdown') return;
    const menu = document.getElementById(control.getAttribute('aria-controls') ?? '');
    if (menu) openGroups.set(control.id, !menu.hidden);
  });
  writeStorage(disclosureKey, JSON.stringify(Object.fromEntries(openGroups)));
  root.classList.add('has-workspace-sidebar');
  syncLayout();
  root.classList.remove('workspace-sidebar-pending');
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
