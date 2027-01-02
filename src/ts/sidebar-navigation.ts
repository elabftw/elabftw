/**
 * @author Nicolas CARPi <Deltablot>
 * @author Mouss <Deltablot>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { readStorage, writeStorage } from './localStorage';

export const COMPACT = 64;
const DEFAULT = 248;
const MIN = 216;
const MAX = 360;
const SNAP = 170;
export const MOBILE_QUERY = '(max-width: 767.98px)';

const widthKey = (userId: number) => `persistent_sidebar_width_${userId}`;

function readWidth(key: string, allowCompact: boolean): number {
  const value = Number(readStorage(key));
  return (allowCompact && value === COMPACT) || (value >= MIN && value <= MAX) ? value : DEFAULT;
}

export const readSidebarWidth = (userId: number) => readWidth(widthKey(userId), true);

function readJson<T>(key: string, fallback: T, valid: (value: unknown) => boolean): T {
  try {
    const value: unknown = JSON.parse(readStorage(key) ?? 'null');
    return valid(value) ? value as T : fallback;
  } catch {
    return fallback;
  }
}

// Storage is optional: the session one keeps the scroll per tab.
function session(action: () => void): void {
  try {
    action();
  } catch {
    // nothing to remember it in
  }
}

const controlled = (control: Element) => document.getElementById(control.getAttribute('aria-controls') ?? '');

// Open a sidebar utility panel from a keyboard shortcut.
export function revealSidebarPanel(panelId: string): void {
  document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: panelId}));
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
  if (!Number.isSafeInteger(userId) || userId < 0 || !navbar || !container || !hamburger || !sidebar || !scroll || !grip || !collapse || !close || !drawer) return false;

  const root = document.documentElement;
  const mobile = window.matchMedia(MOBILE_QUERY);
  const storageKey = `persistent_sidebar_${userId}_${teamId}`;
  // Reactive listing filters update the URL without another PHP request.
  const breadcrumb = navbar.querySelector<HTMLElement>('[data-listing-page]');
  const filtered = breadcrumb?.querySelector<HTMLElement>('[data-filtered-results]');
  if (breadcrumb && filtered) {
    const listingPage = breadcrumb.dataset.listingPage;
    const listingKey = `${storageKey}_listing_${listingPage}`;
    if (breadcrumb.hasAttribute('data-entry')) {
      session(() => {
        const query = sessionStorage.getItem(listingKey);
        if (query === null || (query && !query.startsWith('?'))) return;
        filtered.hidden = !query;
        filtered.querySelector('a')?.setAttribute('href', listingPage + query);
        const syncBackLinks = () => document.querySelectorAll('[data-back-to-listing]').forEach(link => {
          link.setAttribute('href', listingPage + query);
        });
        // The sidebar bootstrap can run before the entity toolbar is parsed.
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', syncBackLinks, {once: true});
        else syncBackLinks();
      });
    } else {
      const rememberListing = () => {
        const query = location.search;
        session(() => sessionStorage.setItem(listingKey, query));
        filtered.hidden = !query;
        filtered.querySelector('a')?.setAttribute('href', listingPage + query);
        const parent = filtered.previousElementSibling?.querySelector('a');
        if (query) parent?.removeAttribute('aria-current');
        else parent?.setAttribute('aria-current', 'page');
      };
      rememberListing();
      window.addEventListener('entity-filters-changed', rememberListing);
    }
  }
  const disclosureKey = `${storageKey}_disclosures`;
  const expandedWidthKey = `${widthKey(userId)}_expanded`;
  const openGroups = new Map<string, boolean>(Object.entries(readJson<Record<string, unknown>>(
    disclosureKey, {}, saved => !!saved && typeof saved === 'object' && !Array.isArray(saved),
  )).filter((entry): entry is [string, boolean] => typeof entry[1] === 'boolean'));
  function rememberDisclosure(id: string, open: boolean): void {
    openGroups.set(id, open);
    writeStorage(disclosureKey, JSON.stringify(Object.fromEntries(openGroups)));
  }
  const scrollStorageKey = () => `${storageKey}_scroll_${mobile.matches ? 'mobile' : 'desktop'}`;
  const restoreScroll = () => session(() => { scroll.scrollTop = Number(sessionStorage.getItem(scrollStorageKey())) || 0; });
  function rememberScroll(): void {
    // A closed mobile drawer has no layout and must not overwrite its position.
    if (!mobile.matches || drawer.open) session(() => sessionStorage.setItem(scrollStorageKey(), String(scroll.scrollTop)));
  }
  let expandedWidth = readWidth(expandedWidthKey, false);
  let width = readSidebarWidth(userId);
  // A compact flyout is transient: it must not overwrite the expanded accordion state.
  let flyout: { control: HTMLButtonElement; menu: HTMLElement; wasHidden: boolean } | null = null;
  let flyoutTimer: number | undefined;
  const isCompact = () => width === COMPACT && !mobile.matches;
  // Favorite tags, todolist and steps: lazily loaded utility panels shown in a flyout on desktop.
  const quick = document.getElementById('sidepanel-buttons');
  const isUtility = (control: Element) => control.parentElement === quick;
  const usesFlyout = (control: Element) => !mobile.matches && (isCompact() || isUtility(control));
  const cancelFlyoutClose = () => window.clearTimeout(flyoutTimer);

  const flyoutResize = new ResizeObserver(positionFlyout);

  function closeFlyout(restoreFocus = false): void {
    cancelFlyoutClose();
    if (!flyout) return;
    const { control, menu, wasHidden } = flyout;
    flyout = null;
    flyoutResize.disconnect();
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
    if (anchor.bottom <= bounds.top || anchor.top >= bounds.bottom) return closeFlyout();
    menu.style.setProperty('--flyout-left', `${sidebar.getBoundingClientRect().right}px`);
    menu.style.setProperty('--flyout-top', `${Math.max(8, Math.min(anchor.top, window.innerHeight - menu.offsetHeight - 8))}px`);
  }

  function openFlyout(control: HTMLButtonElement, menu: HTMLElement, focus = false): void {
    if (!usesFlyout(control) || drag) return;
    cancelFlyoutClose();
    if (flyout?.menu !== menu) {
      closeFlyout();
      flyout = { control, menu, wasHidden: menu.hidden };
      menu.hidden = false;
      menu.classList.add('sidebar-flyout');
      control.setAttribute('aria-expanded', 'true');
      flyoutResize.observe(menu);
      menu.dispatchEvent(new Event('sidebar-flyout-open'));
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
    if (flyout && event.target instanceof Node && !flyout.control.contains(event.target) && !flyout.menu.contains(event.target)) closeFlyout();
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
    root.classList.toggle('workspace-sidebar-compact', isCompact());
    sidebar.querySelectorAll('.sidebar-disclosure').forEach(control => {
      const menu = controlled(control);
      if (menu) control.setAttribute('aria-expanded', String(!menu.hidden && !isCompact()));
    });
    grip.setAttribute('aria-valuenow', String(width));
    collapse.setAttribute('aria-expanded', String(width !== COMPACT));
    if (persist) {
      writeStorage(widthKey(userId), String(width));
      writeStorage(expandedWidthKey, String(expandedWidth));
    }
  }
  const toggleWidth = () => applyWidth(width === COMPACT ? expandedWidth : COMPACT);
  collapse.addEventListener('click', toggleWidth);
  grip.addEventListener('dblclick', toggleWidth);
  grip.addEventListener('keydown', event => {
    const next = ({
      ArrowLeft: width <= MIN ? COMPACT : width - 16,
      ArrowRight: width === COMPACT ? MIN : width + 16,
      Home: COMPACT,
      End: MAX,
    } as Record<string, number>)[event.key];
    if (next === undefined) return;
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
    if (drag?.pointer === event.pointerId) applyWidth(drag.width + event.clientX - drag.start, false);
  });
  function endDrag(event: PointerEvent, cancel = false): void {
    if (drag?.pointer !== event.pointerId) return;
    if (cancel || width === COMPACT) expandedWidth = drag.expanded;
    applyWidth(cancel ? drag.width : width, !cancel);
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
  hamburger.removeAttribute('data-bs-toggle');
  hamburger.removeAttribute('data-bs-target');
  hamburger.setAttribute('aria-controls', drawer.id);
  hamburger.addEventListener('click', () => drawer.open ? closeDrawer() : openDrawer());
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
      // An inline mobile utility panel must not become an inline desktop panel.
      quick?.querySelectorAll<HTMLElement>('.sidebar-inline-panel').forEach(panel => { panel.hidden = true; });
      if (sidebar.parentElement !== container) container.insertBefore(sidebar, navbar);
    }
    applyWidth(width, false);
  }
  mobile.addEventListener('change', syncLayout);

  // Keyboard shortcuts reveal a utility panel: in the mobile drawer, or in its flyout.
  document.addEventListener('sidebar-panel-open', event => {
    const opener = document.getElementById(`${(event as CustomEvent<string>).detail}Opener`);
    const menu = opener && controlled(opener);
    if (!(opener instanceof HTMLButtonElement) || !isUtility(opener) || !menu) return;
    if (mobile.matches) openDrawer();
    opener.scrollIntoView({block: 'nearest'});
    if (usesFlyout(opener)) openFlyout(opener, menu, true);
    else if (menu.hidden) opener.click();
  });

  // Restrict pins to links that actually exist for this user/team. Never create an
  // arbitrary href from storage, and do not pin actions or disabled destinations
  // (the server renders no pin button for those).
  const pinnedMenu = document.getElementById('sidebar-pinned-items');
  const pinnedToggle = document.getElementById('sidebar-pinned-toggle') as HTMLButtonElement;
  const empty = pinnedMenu?.querySelector('.sidebar-empty');
  const pinGrip = document.getElementById('sidebar-pin-grip') as HTMLTemplateElement;
  const sources = new Map<string, { link: HTMLAnchorElement; pin: HTMLButtonElement }>();
  function bindPinButton(key: string, control: HTMLButtonElement): void {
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
      const { link, pin } = sources.get(key);
      const visible = (element: HTMLElement) => getComputedStyle(element).visibility === 'visible';
      if (inPinnedMenu) (pin.getClientRects().length && visible(pin) ? pin : pinnedToggle).focus();
      else if (!visible(control)) link.focus({preventScroll: true});
    });
  }
  function renderPins(): void {
    sources.forEach(({ link, pin }, key) => {
      const pressed = pins.includes(key);
      const title = `${pressed ? sidebar.dataset.unpin : sidebar.dataset.pin}: ${link.title}`;
      pin.setAttribute('aria-pressed', String(pressed));
      pin.setAttribute('aria-label', title);
      pin.title = title;
    });
    // Reuse the server-rendered rows and empty state, including their translations.
    pinnedMenu?.replaceChildren(...pins.length ? pins.map(key => {
      const row = sources.get(key).link.parentElement.cloneNode(true) as HTMLElement;
      row.hidden = false;
      // The source link in the menu below already marks the current page: a pinned copy
      // keeps the visual active state, but must not announce a second current page.
      row.querySelector('a.sidebar-link')?.removeAttribute('aria-current');
      bindPinButton(key, row.querySelector<HTMLButtonElement>('.sidebar-pin'));
      row.dataset.pinKey = key;
      const handle = pinGrip.content.firstElementChild.cloneNode(true) as HTMLButtonElement;
      handle.title = `${handle.title}: ${sources.get(key).link.title}`;
      handle.setAttribute('aria-label', handle.title);
      row.querySelector('.sidebar-pin').before(handle);
      return row;
    }) : [empty]);
  }
  scroll.querySelectorAll<HTMLAnchorElement>('.sidebar-pin-row > a.sidebar-link[href]').forEach(link => {
    const url = new URL(link.href);
    const key = url.pathname + url.search;
    const pin = link.parentElement.querySelector<HTMLButtonElement>(':scope > .sidebar-pin');
    if (url.origin !== location.origin || sources.has(key) || !pin) return;
    sources.set(key, { link, pin });
    bindPinButton(key, pin);
  });
  let pins = [...new Set(readJson<unknown[]>(storageKey, [], Array.isArray))]
    .filter((key): key is string => typeof key === 'string' && sources.has(key));
  renderPins();

  pinnedMenu?.addEventListener('sortable-order-changed', event => {
    pins = (event as CustomEvent<string[]>).detail.filter(key => sources.has(key));
    writeStorage(storageKey, JSON.stringify(pins));
  });

  // Bind the server-rendered disclosure, preserving saved accordion state.
  function bindDisclosure(control: HTMLButtonElement, menu: HTMLElement): void {
    const utility = isUtility(control);
    if (!utility) {
      const openByDefault = control.classList.contains('sidebar-current-group') || (control === pinnedToggle && pins.length > 0);
      menu.hidden = !(openGroups.get(control.id) ?? openByDefault);
      rememberDisclosure(control.id, !menu.hidden);
    }
    menu.dataset.flyoutTitle = control.querySelector('.sidebar-label')?.textContent || control.title;
    let pointerType = '';
    control.addEventListener('pointerdown', event => { pointerType = event.pointerType; });
    control.addEventListener('pointerenter', event => {
      if (event.pointerType === 'mouse') openFlyout(control, menu);
    });
    menu.addEventListener('pointerenter', () => {
      if (flyout?.menu === menu) cancelFlyoutClose();
    });
    [control, menu].forEach(element => {
      element.addEventListener('pointerleave', () => {
        if (flyout?.menu === menu) scheduleFlyoutClose();
      });
      element.addEventListener('focusout', event => {
        const next = event.relatedTarget;
        if (flyout?.menu !== menu || (next instanceof Node && (control.contains(next) || menu.contains(next)))) return;
        scheduleFlyoutClose();
      });
    });
    control.addEventListener('keydown', event => {
      if (!usesFlyout(control) || !['ArrowRight', 'ArrowDown'].includes(event.key)) return;
      event.preventDefault();
      openFlyout(control, menu, true);
    });
    control.addEventListener('click', event => {
      if (isCompact() && pointerType === 'mouse' && event.detail !== 0 && menu.dataset.compactHref) {
        location.assign(menu.dataset.compactHref);
        return;
      }
      if (usesFlyout(control)) {
        // A mouse click after hover should not immediately dismiss the flyout.
        if (flyout?.menu === menu && event.detail !== 0 && pointerType !== 'mouse') closeFlyout(true);
        else openFlyout(control, menu, event.detail === 0);
        return;
      }
      menu.hidden = !menu.hidden;
      control.setAttribute('aria-expanded', String(!menu.hidden));
      if (utility) {
        if (!menu.hidden) menu.dispatchEvent(new Event('sidebar-flyout-open'));
      } else rememberDisclosure(control.id, !menu.hidden);
    });
  }
  sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-disclosure').forEach(control => {
    const menu = controlled(control);
    if (menu) bindDisclosure(control, menu);
  });

  // Nested browse lists stay inside the parent menu, including in compact mode.
  sidebar.querySelectorAll<HTMLButtonElement>('.sidebar-browse-toggle').forEach(control => {
    const panel = controlled(control);
    if (!panel) return;
    const input = panel.querySelector<HTMLInputElement>('input');
    const links = panel.querySelectorAll<HTMLAnchorElement>('[data-filter-value]');
    control.addEventListener('click', () => {
      panel.hidden = !panel.hidden;
      control.setAttribute('aria-expanded', String(!panel.hidden));
    });
    input?.addEventListener('input', () => {
      const term = input.value.trim().toLocaleLowerCase();
      links.forEach(link => {
        const row = link.closest<HTMLElement>('.sidebar-pin-row') ?? link;
        row.hidden = !(link.textContent ?? '').toLocaleLowerCase().includes(term);
      });
    });
  });

  // Keep the sidebar shortcut selection in sync with the page's existing tabs.
  function syncNavigationTab(): void {
    const currentTab = new URLSearchParams(location.search).get('tab') ?? '1';
    sidebar.querySelectorAll<HTMLAnchorElement>('#navTeamDropdown-items a, #navDataDropdown-items a, #sidebar-pinned-items a').forEach(link => {
      const url = new URL(link.href);
      if (!['/team.php', '/profile.php'].some(path => url.pathname.endsWith(path))) return;
      const active = url.pathname === location.pathname && url.searchParams.get('tab') === currentTab;
      link.classList.toggle('active', active);
      // Only the source link carries aria-current, never its pinned copy (see renderPins).
      if (active && !pinnedMenu?.contains(link)) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
  }
  container.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('[data-action="switch-tab"]')) requestAnimationFrame(syncNavigationTab);
  });
  window.addEventListener('popstate', syncNavigationTab);

  // Close only for navigation or an action outside the inline panels. The user
  // must be able to add tasks, filter tags and tick steps without losing the drawer.
  sidebar.addEventListener('click', event => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const link = target.closest<HTMLAnchorElement>('a[href]:not(.disabled)');
    const navigates = link && link.getAttribute('href') !== '#' && !link.hasAttribute('data-action');
    if (navigates || (!target.closest('.sidebar-quick') && target.closest('[data-action]'))) {
      closeFlyout();
      closeDrawer();
    }
  });
  syncLayout();
  sidebar.dataset.initialized = 'true';
  // Restore after CSS has been applied, before the next paint. Keep the scroll
  // per tab so two open eLabFTW tabs do not fight over their positions.
  if (!mobile.matches) {
    restoreScroll();
    const stylesheet = document.getElementById('main-stylesheet') as HTMLLinkElement | null;
    if (stylesheet && !stylesheet.sheet) stylesheet.addEventListener('load', restoreScroll, { once: true });
  }
  window.addEventListener('pagehide', rememberScroll);
  return true;
}
