/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import { initAutocompletes } from './autocomplete';
import { ApiC } from './api';
import { Malle } from '@deltablot/malle';
import 'bootstrap/js/src/modal.js';
import FavTag from './FavTag.class';
import Heartbeat from './Heartbeat.class';
import ScrollButtons from './ScrollButtons.class';
import { clearLocalStorage, readStorage, rememberLastSelected, selectLastSelected, writeStorage } from './localStorage';
import { renderReactionSummaries } from './reaction-summary';
import {
  adjustHiddenState,
  clearForm,
  collectForm,
  generateMetadataLink,
  handleReloads,
  getInput,
  getSafeElementById,
  getRandomColor,
  listenTrigger,
  localizeDatetimes,
  makeSortableGreatAgain,
  mkSpin,
  mkSpinStop,
  relativeMoment,
  reloadElements,
  replaceWithTitle,
  toggleEditCompound,
  toggleGrayClasses,
  toggleIcon,
  TomSelect,
  updateEntityBody,
  makeMalleableColumnsGreatAgain,
  mountRors,
  delayConfirmation,
  initPermissionsTomSelects,
  initPermissionsSearch,
  loadPermissionsModal,
  permissionsSectionParams,
  savePermissionsChange,
  setPermissionsReloader,
  setPermissionsSectionBase,
  reloadEntitiesShow,
  renderCompoundGhsStatements,
} from './misc';
import type { GhsStatement, PermissionsSectionValue } from './misc';
import i18next from './i18n';
import { Metadata } from './Metadata.class';
import { DateTime } from 'luxon';
import { Action, EntityType, Model, LinkSubModel, SingularEntityType } from './interfaces';
import type { MathJaxObject } from '@mathjax/src/js/components/startup.js';
declare const MathJax: MathJaxObject;
import 'bootstrap-markdown-fa5/js/bootstrap-markdown';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.de.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.es.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.fr.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.it.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.ja.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.kr.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.nl.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.pl.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.ptBR.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.ru.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.sl.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.sv.js';
import 'bootstrap-markdown-fa5/locale/bootstrap-markdown.zh.js';
import { notify } from './notify';
import TableSorting from './TableSorting.class';
import { KeyboardShortcuts } from './KeyboardShortcuts.class';
import JsonEditorHelper from './JsonEditorHelper.class';
import { fetchStorageHierarchy, renderStepperTree } from './storage-tree';
import { Counter } from './Counter.class';
import { getEditor } from './Editor.class';
import { entity } from './getEntity';
import { get, on } from './handlers';
import Tab from './Tab.class';
import { core } from './core';
import { get as getFromSvelte } from 'svelte/store';
import { writable } from 'svelte/store';
import { applyTheme, isThemeVariant, updateThemeControls } from './theme';
import { mount } from 'svelte';
import PrimaryColorPicker from './components/PrimaryColorPicker.svelte';
import TrainingMode from './components/TrainingMode.svelte';
import { getContrastResult } from './a11y_utils';
import { closeCatStatPickersOnMousedown, toggleCatStatPicker } from './catstat-picker';
import { initSidebarNavigation } from './sidebar-navigation';

export const selectedEntities = writable<string[]>([]);

/**
 * Drop the show page selection everywhere it is held: the store, the checkboxes, the row
 * highlights, and the controls that only appear once something is selected.
 */
export function clearEntitiesSelection(): void {
  selectedEntities.set([]);
  document.querySelectorAll<HTMLInputElement>('[data-action="checkbox-entity"]:checked').forEach(checkbox => {
    checkbox.checked = false;
    const row = checkbox.closest('.entity') as HTMLElement | null;
    if (row) { row.style.backgroundColor = ''; }
  });
  document.querySelector('a[data-action="invert-entities-selection"]')?.setAttribute('hidden', 'hidden');
  const selectAll = document.querySelector<HTMLElement>('[data-action="toggle-select-all-entities"]');
  if (selectAll && selectAll.dataset.target === 'unselect') {
    selectAll.dataset.target = 'select';
    selectAll.querySelector('i')?.classList.replace('fa-square-check', 'fa-square');
  }
  // table mode keeps its own selection inside ag-grid, out of reach of the checkbox query above
  window.dispatchEvent(new CustomEvent('entities-selection-cleared'));
}

const pageParams = new URLSearchParams(document.location.search);
const pageMode = pageParams.get('mode');
// check if we're on view/edit mode
const isSingleEntityPage = pageParams.has('id');

const getSingularEntryTypeFromEntityType = (entity: EntityType): SingularEntityType => {
  switch (entity) {
  case EntityType.Experiment:
    return SingularEntityType.Experiment;
    break;
  case EntityType.Item:
    return SingularEntityType.Item;
    break;
  case EntityType.ItemType:
    return SingularEntityType.ItemType;
    break;
  case EntityType.Template:
    return SingularEntityType.Template;
    break;
  default:
    return SingularEntityType.Other;
  }
};

const exportOptions = new Map<string, string[]>([
  ['pdf', [
    'changelog',
    'links',
    'pdfa',
    'classification',
    'cjk_font',
  ]],
  ['zip', [
    'changelog',
    'pdfa',
    'json',
    'cjk_font',
  ]],
  ['eln', [
    'changelog',
    'links',
    'permissions',
  ]],
  ['json', [
    'changelog',
    'fulljson',
  ]],
]);

// Listen for this event to populate the modal text dynamically.
// On view/edit pages, use the current entity id,
// on the show page, get the item id of all checked boxes.
on('toggle-modal', async (el: HTMLElement) => {
  if (el.matches('[data-target="deleteSelectedEntitiesModal"]')) {
    let checked = [];
    if (isSingleEntityPage) {
      checked.push(entity.id);
    } else {
      checked = getFromSvelte(selectedEntities);
      if (checked.length === 0) {
        notify.error('nothing-selected');
        return;
      }
    }
    const count = checked.length;
    const modalSelector = `#${el.dataset.target}`;
    const modal = document.querySelector<HTMLElement>(modalSelector);
    if (!modal) return;
    const deleteMsg = modal.querySelector<HTMLElement>('#deleteEntityMessage');
    const deleteButton = modal.querySelector<HTMLButtonElement>('#deleteSelectedEntitiesButton');
    // displays total count for ALL selected entries in show mode
    const deleteContainersCount = modal.querySelector<HTMLElement>('[data-output="delete-containers-count"]');
    if (!deleteMsg || !deleteButton || !deleteContainersCount) {
      return;
    }
    const entityName = document.getElementById('pageTitle')?.textContent?.trim().toLowerCase() ?? '';
    const entryName = getSingularEntryTypeFromEntityType(entity.type);
    const translatedEntryName = i18next.t(entryName.replace('_', '-')).toLowerCase();

    if (count == 1) {
      deleteMsg.textContent = i18next.t('info-deleted-entry', {entry: (translatedEntryName)});
    } else {
      deleteMsg.textContent = i18next.t('info-deleted-entries', {count: count, entity: entityName});
    }

    delayConfirmation(deleteButton);
    // reset the checkbox whenever the deletion modal is opened, and disable it until containers count is loaded
    const deleteContainersDiv = document.getElementById('deleteContainersDiv');
    deleteContainersCount.textContent = '0';
    showModalAndFocusFirstInput(modalSelector);

    const entitiesContainers = await Promise.all(checked.map(id =>
      ApiC.getJson<{containers_count: number}>(`${entity.type}/${id}/containers?has_any=1`),
    ));
    let containersCount = 0;
    for (const result of entitiesContainers) {
      containersCount += result.containers_count;
    }
    deleteContainersCount.textContent = containersCount.toString();
    if (deleteContainersDiv && containersCount > 0) {
      deleteContainersDiv.removeAttribute('hidden');
    }
  } else if (el.matches('[data-target="exportModal"]')) {
    // Reinialize everyone to hidden to avoid cross format pollution
    document.querySelectorAll<HTMLElement>('[id^="exportToggleDiv_"]').forEach(element => {
      element.setAttribute('hidden', '');
    });

    const format = el.dataset.format;
    const options = exportOptions.get(format) ?? [];
    options.forEach((option) => {
      document.getElementById(`exportToggleDiv_${option}`)?.removeAttribute('hidden');
    });
    const exportButton = document.querySelector<HTMLElement>('[data-action="export-to"]');
    if (exportButton) {
      exportButton.dataset.format = format;
    }
  }
});

on('delete-selected-entities', async () => {
  const recursiveParam = '?recursive=1';
  if (isSingleEntityPage) {
    await ApiC.delete(`${entity.type}/${entity.id}${recursiveParam}`, { notifOnSaved:0 });
    sessionStorage.setItem('flash_deleted', i18next.t('delete-success'));
    window.location.href = window.location.pathname;
    return;
  }
  const checked = getFromSvelte(selectedEntities);
  if (checked.length === 0) {
    notify.error('nothing-selected');
    return;
  }
  // perform deletes
  const deletes = checked.map(id =>
    ApiC.delete(`${entity.type}/${id}${recursiveParam}`, { notifOnSaved:0 }),
  );
  Promise.all(deletes).then(() => {
    notify.success(i18next.t('delete-success'));
    reloadEntitiesShow();
  });
});

// Keep the workspace header visible; retain the existing login scroll behavior.
const root = document.documentElement;
const navbar = document.getElementById('main-navbar');
const hasWorkspaceSidebar = core.isAuth && initSidebarNavigation(core.isAnon ? 0 : core.currentUserid, core.currentTeam);

if (navbar && hasWorkspaceSidebar) {
  // also fires once on observe, which sets the initial height
  new ResizeObserver(() => {
    root.style.setProperty('--navbar-height', `${navbar.offsetHeight}px`);
    const toolbar = document.getElementById('entityToolbar');
    if (toolbar) root.style.setProperty('--step-scroll-offset', `${navbar.offsetHeight + toolbar.offsetHeight}px`);
  }).observe(navbar);
} else if (navbar) {
  const navbarHeight = `${navbar.offsetHeight}px`;
  root.style.setProperty('--navbar-height', navbarHeight);
  let lastScroll = Math.max(0, window.scrollY);
  let ticking = false;
  let isNavbarHidden = false;

  window.addEventListener('scroll', () => {
    if (ticking) {
      return;
    }

    ticking = true;

    window.requestAnimationFrame(() => {
      const currentScroll = Math.max(0, window.scrollY);
      const delta = currentScroll - lastScroll;

      // Ignore small movements until they accumulate, but always show the navbar at the top.
      if (currentScroll > 0 && Math.abs(delta) < 8) {
        ticking = false;
        return;
      }

      const shouldHide = currentScroll > 0 && delta > 0;

      if (shouldHide !== isNavbarHidden) {
        navbar.classList.toggle('hidden', shouldHide);
        root.style.setProperty('--navbar-height', shouldHide ? '0px' : navbarHeight);
        isNavbarHidden = shouldHide;
      }

      lastScroll = currentScroll;
      ticking = false;
    });
  }, { passive: true });
}

const entityToolbar = document.getElementById('entityToolbar');
if (entityToolbar) {
  // Scrolling up reveals the navbar, so reserve its height even while it is hidden.
  const offset = (navbar?.offsetHeight ?? 0) + entityToolbar.offsetHeight;
  root.style.setProperty('--step-scroll-offset', `${offset}px`);
}

const container = document.getElementById('container')!;

on('set-theme', (el: HTMLElement) => {
  const targetTheme = Number.parseInt(el.dataset.themeVariant ?? '', 10);
  if (!isThemeVariant(targetTheme)) {
    return;
  }
  ApiC.patch(`${Model.User}/me`, { theme_variant: targetTheme }).then(() => {
    applyTheme(targetTheme);
    updateThemeControls(targetTheme);
    document.cookie = [`theme_variant=${targetTheme}`, 'Path=/', 'Max-Age=31536000', 'SameSite=Lax', 'Secure'].join('; ');
    const styles = getComputedStyle(document.documentElement);
    const primaryBg = styles.getPropertyValue('--primary');
    const primaryFg = styles.getPropertyValue('--primary-fg');

    // also set the value of inputs in appearance when theme changes page
    getInput('primaryBgInput').value = primaryBg;
    getInput('primaryFgInput').value = primaryFg;
  });
});

const primaryColorPickerTarget = document.getElementById('primary-color-picker');

if (primaryColorPickerTarget) {
  mount(PrimaryColorPicker, {
    target: primaryColorPickerTarget,
  });
}

mount(TrainingMode, {target: document.body});

// HEARTBEAT
if (core.isAuth) {
  new Heartbeat();
}
// END HEARTBEAT


(new FavTag()).init();

const TableSortingC = new TableSorting();
TableSortingC.init();
(new Tab()).init(document.querySelector('.tabbed-menu'));

makeSortableGreatAgain();
bindMoreFiltersOutsideClick();
mountRors();

const userPrefs = document.getElementById('user-prefs').dataset;
if (userPrefs.scDisabled === '0') {
  const kbd = new KeyboardShortcuts(
    userPrefs.scCreate,
    userPrefs.scEdit,
    userPrefs.scTodolist,
    userPrefs.scFavorite,
    userPrefs.scSearch,
  );
  kbd.init();
}

// ACTIVATE REACTIVE COUNT OF .COUNTABLE ITEMS
document.querySelectorAll('[data-count-for]').forEach((container: HTMLElement) => new Counter(container));

// Keep scroll shortcuts on workspace and shared entry pages.
if (core.isAuth || document.querySelector('[data-scroll-btn]')) {
  new ScrollButtons().init();
}

listenTrigger();
adjustHiddenState();
relativeMoment();
localizeDatetimes();
replaceWithTitle();

// set a random color to all the "create new" catstat modals
document.querySelectorAll('.randomColor').forEach((input: HTMLInputElement) => {
  input.value = getRandomColor();
});

// look for elements that should have focus
const needFocus = (document.querySelector('[data-focus="1"]') as HTMLInputElement);
if (needFocus) {
  needFocus.focus();
}

// START SAFARI DETECTION
// iOS browsers often look like Safari UA; exclude by tokens:
// https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/User-Agent
const FORBIDDEN_UA_TOKENS = [
  'Chrome',
  'CriOS',
  'Edg',
  'EdgiOS',
  'OPT',
  'OPiOS',
  'Firefox',
  'FxiOS',
  'SamsungBrowser',
];

const isSafari = (): boolean => {
  const ua = navigator.userAgent ?? '';
  const vendor = navigator.vendor ?? '';

  if (vendor !== 'Apple Computer, Inc.') return false;
  if (!ua.includes('Safari/')) return false;
  if (!ua.includes('Version/')) return false;

  for (const token of FORBIDDEN_UA_TOKENS) {
    if (ua.includes(token)) return false;
  }
  return true;
};

const isDismissedSafari = readStorage('dismiss_safari_warning_v1') === '1';
if (isSafari() && !isDismissedSafari) {
  document.getElementById('safariWarning').removeAttribute('hidden');
}
// END SAFARI DETECTION

// generic announcement/admin announcement messages
document.querySelectorAll('[data-dismiss-key]').forEach((msg: HTMLElement) => {
  if (readStorage(`dismiss_${msg.dataset.dismissKey}`) !== '1') {
    msg.parentElement.removeAttribute('hidden');
  }
});

makeMalleableColumnsGreatAgain();

initPermissionsTomSelects();
initPermissionsSearch();

// tom-select for team selection on login and register page, and idp selection
['init_team_select', 'team', 'team_selection_select', 'idp_login_select'].forEach(id =>{
  if (document.getElementById(id)) {
    new TomSelect(`#${id}`, {
      plugins: [
        'dropdown_input',
        'no_active_items',
      ],
      // we also remember the last selected one in localStorage
      onChange: rememberLastSelected(id),
      onInitialize: selectLastSelected(id),
      // users get confused when their team doesn't show up (default is 50)
      // so make it huge because otherwise one needs to explain that user needs to type to start filtering team names
      // but users don't know how to type, only click and scroll, so it doesn't come to their mind.
      maxOptions: 2222,
    });
  }
});

notify.flashSuccess();

if (entity.type !== EntityType.Other && (pageMode === 'view' || pageMode === 'edit')) {
  // MALLEABLE ENTITY TITLE
  new Malle({
    after: (original, _, value) => {
      // special case for title: update the page title on update
      if (original.id === 'documentTitle') {
        document.title = value;
      }
      return true;
    },
    onEdit: (original, _, input) => {
      if (original.innerText === 'unset') {
        input.value = '';
        original.classList.remove('font-italic');
      }
      return true;
    },
    inputClasses: ['form-control'],
    fun: (value, original) => {
      const params = {};
      params[original.dataset.target] = value;
      return ApiC.patch(`${original.dataset.endpoint}/${original.dataset.id}`, params)
        .then(res => res.json())
        .then(json => json[original.dataset.target]);
    },
    listenOn: '.malleable-title',
    returnedValueIsTrustedHtml: false,
    tooltip: i18next.t('click-to-edit'),
  }).listen();

  // CATEGORY AND STATUS: one click opens the picker, one click on an option saves it
  on('toggle-catstat-picker', (el: HTMLElement) => toggleCatStatPicker(el, entity));
  document.addEventListener('mousedown', closeCatStatPickersOnMousedown);
}

/**
 * Add listeners for filter bar on top of a table
 * The "filter" data attribute value is the id of the tbody element with rows to filter
 */
document.querySelectorAll('input[data-filter-target]').forEach((input: HTMLInputElement) => {
  const target = document.getElementById(input.dataset.filterTarget);
  const targetType = input.dataset.targetType;
  // a row can contain another table: its rows are shown or hidden along with the row they are in
  const getRows = () => Array.from(target.querySelectorAll<HTMLElement>(`#${input.dataset.filterTarget} ${targetType}`))
    .filter(row => !target.contains(row.parentElement.closest('tr')));
  // FIRST LISTENER is to filter the rows
  input.addEventListener('keyup', () => {
    getRows().forEach(row => {
      // show or hide the row if it matches the query
      if (row.innerText.toLowerCase().includes(input.value.toLowerCase())) {
        row.removeAttribute('hidden');
      } else {
        row.hidden = true;
      }
    });
  });
  // SECOND LISTENER on the clear input button
  input.nextElementSibling.addEventListener('click', () => {
    input.value = '';
    input.focus();
    getRows().forEach(row => {
      row.removeAttribute('hidden');
    });
  });
});

function getAncestorDetails(el: Element): HTMLDetailsElement[] {
  const detailsEls: HTMLDetailsElement[] = [];
  let parent = el.parentElement;
  while (parent) {
    if (parent.tagName.toLowerCase() === 'details') {
      detailsEls.push(parent as HTMLDetailsElement);
    }
    parent = parent.parentElement;
  }
  return detailsEls;
}

/**
* Add an event listener on wheel event to prevent scrolling down with a number input selected.
* Without this, the number will change to the next integer and information entered is lost.
* Use the "passive" option to avoid impact on performance.
*/
document.addEventListener('wheel', () => {
  const activeElement = document.activeElement;
  if (activeElement instanceof HTMLInputElement && activeElement.type === 'number') {
    activeElement.blur();
  }
}, { passive: true });

/**
 * make 'toggle next' elements accessible by keyboard
 * redirect to click event
 */
document.getElementById('container').addEventListener('keydown', event => {
  const el = event.target as HTMLElement;
  if (el.matches('[data-action="toggle-next"]')
      && (event.key === ' ' || event.key === 'Enter' || event.key === 'Spacebar')) {
    el.dispatchEvent(new Event('click', { bubbles: true, cancelable: false }));
    event.preventDefault();
  }
});

on('show-policy', (el: HTMLElement) => {
  fetch('app/controllers/UnauthRequestHandler.php').then(resp => resp.json()).then(json => {
    const policy = json[el.dataset.policy];
    let title: string;
    // TODO i18n
    switch (el.dataset.policy) {
    case 'tos':
      title = json.tos_name;
      break;
    case 'a11y':
      title = json.a11y_name;
      break;
    case 'legal':
      title = json.legal_name;
      break;
    default:
      title = json.privacy_name;
    }
    (document.getElementById('policiesModalLabel') as HTMLHeadElement).innerText = title;
    (document.getElementById('policiesModalBody') as HTMLDivElement).innerHTML = policy;
    // modal plugin requires jquery
    $('#policiesModal').modal('toggle');
  });
});

on('reload-on-click', (el: HTMLElement) => reloadElements([el.dataset.target]));
on('switch-editor', () => getEditor().switch(entity).then(() => window.location.reload()));

on('insert-param-and-reload', async (el: HTMLElement) => {
  const params = new URLSearchParams(document.location.search.slice(1));
  const target = el.dataset.target;
  const value = (el as HTMLInputElement).value;
  if (!target) return;
  if (value) {
    params.set(target, value);
  } else {
    params.delete(target);
  }
  window.history.replaceState({}, '', `?${params.toString()}`);
  await handleReloads(el.dataset.reload);
});

// used on displayMessage divs: we save the fact that it was closed
on('save-dismiss', (el: HTMLElement) => {
  if (el.dataset.dismissKey) {
    writeStorage(`dismiss_${el.dataset.dismissKey}`, '1');
  }
});

on('add-query-filter', (el: HTMLElement) => {
  const params = new URLSearchParams(document.location.search.substring(1));
  params.set(el.dataset.key, el.dataset.value);
  // make sure to set the offset to 0, see #4826
  params.set('offset', '0');
  window.location.href = `?${params.toString()}`;
});

on('scroll-top', () => {
  document.documentElement.scrollTo({
    top: 0,
    behavior: 'smooth',
  });
});

on('toggle-pin', (el: HTMLElement) => {
  let id = entity.id;
  if (isNaN(id) || id === null) {
    id = parseInt(el.dataset.id, 10);
  }
  ApiC.patch(`${entity.type}/${id}`, {action: Action.Pin}).then(() => {
    // toggle appearance of button and icon
    toggleGrayClasses(el.classList);
    el.querySelector('i').classList.toggle('color-weak');
  });
});

// The approvers select is a regular users TomSelect (see initPermissionsTomSelects).
// Keep its enabled state in sync with the booking switches: selections are preserved when disabled.
function getBookingApproversSelect(): (HTMLSelectElement & { tomselect?: TomSelect }) | null {
  return document.getElementById('bookingApprovers_select_users') as (HTMLSelectElement & { tomselect?: TomSelect }) | null;
}

// hidden parts keep their values, and disabled inputs are not saved: see collectForm() and getBookingHours()
function setBookingPart(id: string, shown: boolean, enabled: boolean = shown): void {
  const part = document.getElementById(id);
  part.hidden = !shown;
  part.querySelectorAll<HTMLInputElement | HTMLSelectElement>('input:not(.ts-wrapper input), select:not([data-tom-select])').forEach(input => {
    input.disabled = !enabled;
  });
}

// Show and enable the parts of the booking settings modal that depend on a switch
function syncBookingSettingsState(): void {
  const bookable = getInput('isBookableSwitch').checked;
  const approval = getInput('requiresApprovalSwitch').checked;
  const restrict = getInput('restrictBookingHoursSwitch').checked;
  const cancellable = getInput('isCancellableSwitch').checked;
  // the other tabs stay visible, with their inputs disabled, so the values can be seen before making the resource bookable
  setBookingPart('bookingLimitsPane', true, bookable);
  setBookingPart('bookingCostsPane', true, bookable);
  document.querySelectorAll<HTMLElement>('#bookingParamsModal [data-shown-when-not-bookable]').forEach(note => {
    note.hidden = bookable;
  });
  setBookingPart('bookingOptionsDiv', bookable);
  // the approval switch is always saved (see save-booking-settings), so it is left enabled
  getInput('requiresApprovalSwitch').disabled = false;
  setBookingPart('bookingHoursDiv', restrict, bookable && restrict);
  syncBookingWeekdays(bookable && restrict);
  setBookingPart('bookingApproversDiv', approval, bookable && approval);
  setBookingPart('bookCancelMinutesDiv', cancellable, bookable && cancellable);
  // Scheduler ignores overlapping slots while approval is required: keep the stored value, but don't let it look active
  getInput('canOverlapSwitch').disabled = !bookable || approval;
  document.getElementById('canOverlapNote').hidden = !approval;
  const approvers = getBookingApproversSelect()?.tomselect;
  if (bookable && approval) {
    approvers?.enable();
  } else {
    approvers?.disable();
  }
}

// A closed day keeps its time slots, hidden and not saved, for when it is opened again
function syncBookingWeekdays(enabled: boolean): void {
  document.querySelectorAll<HTMLElement>('#bookingHoursDiv .booking-weekday').forEach(row => {
    const daySwitch = row.querySelector<HTMLInputElement>('.booking-weekday-switch');
    daySwitch.disabled = !enabled;
    const isOpen = daySwitch.checked;
    row.querySelector<HTMLElement>('.booking-weekday-slots').hidden = !isOpen;
    row.querySelector<HTMLElement>('.booking-weekday-actions').hidden = !isOpen;
    row.querySelector<HTMLElement>('.booking-weekday-closed').hidden = isOpen;
    row.querySelectorAll<HTMLInputElement>('.booking-slot input').forEach(input => {
      input.disabled = !enabled || !isOpen;
    });
  });
}

interface BookingSlot {
  day: number;
  start: string;
  end: string;
}

// The time slots of the open days, see Check::bookingHours(). Returns null to keep the stored slots, and an empty list to remove the restriction
function getBookingHours(): BookingSlot[] | null {
  const restrict = getInput('restrictBookingHoursSwitch');
  // like collectForm(), skip disabled inputs: the switch is disabled while the resource is not bookable
  if (restrict.disabled) return null;
  if (!restrict.checked) return [];
  return Array.from(document.querySelectorAll<HTMLElement>('#bookingHoursDiv .booking-weekday'))
    .filter(row => row.querySelector<HTMLInputElement>('.booking-weekday-switch').checked)
    .flatMap(row => Array.from(row.querySelectorAll<HTMLElement>('.booking-slot'), slot => ({
      day: Number(row.dataset.weekday),
      start: slot.querySelector<HTMLInputElement>('[data-slot="start"]').value,
      end: slot.querySelector<HTMLInputElement>('[data-slot="end"]').value,
    })));
}

on('booking-hours-add-slot', (el: HTMLElement) => {
  const slots = el.closest('.booking-weekday').querySelector('.booking-weekday-slots');
  // a clone keeps the inputs, and the new slot starts when the previous one ends
  const slot = slots.lastElementChild.cloneNode(true) as HTMLElement;
  const start = slot.querySelector<HTMLInputElement>('[data-slot="start"]');
  const end = slot.querySelector<HTMLInputElement>('[data-slot="end"]');
  start.value = end.value;
  end.value = '';
  slots.append(slot);
  end.focus();
});

on('booking-hours-remove-slot', (el: HTMLElement) => {
  const row = el.closest('.booking-weekday');
  // the last slot of a day stays for when it is opened again: removing it closes the day
  if (row.querySelectorAll('.booking-slot').length === 1) {
    row.querySelector<HTMLInputElement>('.booking-weekday-switch').checked = false;
    syncBookingSettingsState();
    return;
  }
  el.closest('.booking-slot').remove();
});

// copy the time slots of a day to the other open days
on('booking-hours-copy', (el: HTMLElement) => {
  const row = el.closest('.booking-weekday');
  const slots = row.querySelector('.booking-weekday-slots');
  document.querySelectorAll<HTMLElement>('#bookingHoursDiv .booking-weekday').forEach(other => {
    if (other !== row && other.querySelector<HTMLInputElement>('.booking-weekday-switch').checked) {
      // cloned inputs keep their current value
      other.querySelector('.booking-weekday-slots').replaceWith(slots.cloneNode(true));
    }
  });
});

// A native reset cannot restore removed time slots or TomSelect selections.
function snapshotBookingSettings(form: HTMLFormElement): () => void {
  const inputs = Array.from(form.querySelectorAll<HTMLInputElement>('input[type="checkbox"], input[type="number"]'),
    input => ({ input, checked: input.checked, value: input.value }));
  const currency = form.querySelector<HTMLSelectElement>('#booking_hourly_rate_currency');
  const currencyValue = currency.value;
  const slots = Array.from(form.querySelectorAll('.booking-weekday-slots'), row => row.cloneNode(true));
  const select = getBookingApproversSelect()?.tomselect;
  const approvers = select?.items.slice() ?? [];
  return () => {
    inputs.forEach(({ input, checked, value }) => {
      if (input.type === 'checkbox') input.checked = checked;
      else input.value = value;
    });
    currency.value = currencyValue;
    form.querySelectorAll('.booking-weekday-slots').forEach((row, i) => row.replaceWith(slots[i].cloneNode(true)));
    select?.setValue(approvers, true);
    select?.setTextboxValue('');
    form.querySelectorAll('.border-danger').forEach(el => el.classList.remove('border-danger'));
  };
}

let restoreBookingSettings: (() => void) | undefined;
$(document).on('show.bs.modal', '#bookingParamsModal', () => {
  if (restoreBookingSettings) {
    restoreBookingSettings();
  } else {
    restoreBookingSettings = snapshotBookingSettings(document.getElementById('editBookingParamsForm') as HTMLFormElement);
  }
  // always open on the first tab, see tabbed-sections.ts
  document.getElementById('bookingMainTab')?.click();
  syncBookingSettingsState();
});
document.getElementById('bookingParamsModal')?.addEventListener('change', event => {
  if ((event.target as HTMLInputElement).type === 'checkbox') {
    syncBookingSettingsState();
  }
});

on('save-booking-settings', async (_, e:Event): Promise<void | Response> => {
  e.preventDefault();
  const form = document.getElementById('editBookingParamsForm') as HTMLFormElement;
  const requiredInput = document.getElementById('requiresApprovalSwitch') as HTMLInputElement | null;
  const usersInput = getBookingApproversSelect();
  // values are in the 'user:<userid>' format used by the permissions selects
  const approvers = (usersInput?.tomselect
    ? usersInput.tomselect.items
    : Array.from(usersInput?.selectedOptions ?? [], option => option.value))
    .map(value => Number(String(value).replace('user:', '')))
    .filter(userid => userid > 0);
  if (requiredInput?.checked && approvers.length === 0) {
    notify.error('error-approver-required');
    return;
  }
  const bookingHours = getBookingHours();
  // an empty list removes the restriction, which is not what a checked switch means
  if (getInput('restrictBookingHoursSwitch').checked && bookingHours?.length === 0) {
    notify.error('error-booking-day-required');
    return;
  }
  // collectForm() reports the first invalid input: show its tab first, an inactive pane cannot display it
  const invalidPane = form.querySelector<HTMLElement>('input:invalid:enabled')?.closest<HTMLElement>('[role="tabpanel"]');
  if (invalidPane) {
    document.querySelector<HTMLElement>(`[role="tab"][aria-controls="${invalidPane.id}"]`)?.click();
  }
  const params = collectForm(form);
  if (requiredInput) {
    Object.assign(params, { requires_booking_approval: requiredInput.checked ? 1 : 0, approvers });
  }
  if (bookingHours !== null) {
    Object.assign(params, { booking_hours: bookingHours });
  }
  // The modal may be dismissed while saving. Only commit the submitted snapshot on success.
  const submitted = snapshotBookingSettings(form);
  await ApiC.patch(`items/${form.dataset.itemId}`, params);
  restoreBookingSettings = submitted;
  reloadElements(['topToolbar', 'permissionsDiv']);
  $('#bookingParamsModal').modal('hide');
});

on('transfer-ownership', async (_, e:Event) => {
  e.preventDefault();
  const params = collectForm(document.getElementById('ownershipTransferForm'));
  if (!params['targetUserId'] || !params['targetTeamId']) {
    return;
  }
  const userid = Number.parseInt(String(params['targetUserId']).split(' ')[0], 10);
  const team = Number.parseInt(String(params['targetTeamId']), 10);
  await ApiC.patch(`${entity.type}/${entity.id}`, { notifOnSaved: 0, action: Action.UpdateOwner, userid, team });
  sessionStorage.setItem('flash_ownershipTransfer', i18next.t('ownership-transfer'));
  const path = window.location.pathname.toLowerCase();
  if (path.includes('experiment')) {
    window.location.href = 'experiments.php';
  } else if (path.includes('database') || path.includes('resource')) {
    window.location.href = 'database.php';
  } else {
    window.location.href = 'dashboard.php';
  }
});

on(Action.Restore, () => {
  ApiC.patch(`${entity.type}/${entity.id}`, { action: Action.Restore })
    .then(() => window.location.href = `?mode=view&id=${entity.id}`);
});

on('reload-page', () => location.reload());
on('remove-parent', (el: HTMLElement) => el.parentElement.remove());

on('clear-form', (el: HTMLElement) => {
  const target = document.getElementById(el.dataset.target);
  const inputs = target.querySelectorAll('input');
  inputs.forEach(input => input.value = '');
});

// general access (base permission) dropdown of the permissions modal
on('set-permission-base', (el: HTMLElement) => {
  const section = el.closest<HTMLElement>('.permissions-section');
  if (!section) return;
  setPermissionsSectionBase(section, Number(el.dataset.value));
  savePermissionsChange(section, 'base');
});

// PERMISSIONS OF THE COMPOUNDS
// the modal of a compound modal is shown instead of it, and the compound modal comes back when it is closed
const compoundPermissionsSelector = '#compoundPermissionsModal';

// where a new compound comes from: they have different default permissions, see Compounds::PUBCHEM_CANREAD_BASE
type NewCompoundOrigin = 'manual' | 'pubchem';

// the permissions chosen for the next compounds to create or import, sent with them:
// empty if the modal was not opened for that, and the server applies the defaults of the origin
function newCompoundPermissions(origin: NewCompoundOrigin): Record<string, string> {
  const modal = document.querySelector<HTMLElement>(compoundPermissionsSelector);
  if (!modal || modal.dataset.forNewCompound !== origin) {
    return {};
  }
  const params = {};
  modal.querySelectorAll<HTMLElement>('.permissions-section').forEach(section => {
    Object.assign(params, permissionsSectionParams(section, ['list', 'base']));
  });
  return params;
}

// once a compound is created with them, the next one starts from the defaults again
function resetNewCompoundPermissions(): void {
  const modal = document.querySelector<HTMLElement>(compoundPermissionsSelector);
  if (modal) {
    delete modal.dataset.forNewCompound;
  }
}

async function loadExistingCompoundPermissions(modal: HTMLElement, compoundId: string): Promise<void> {
  const compound = await ApiC.getJson(`${Model.Compounds}/${compoundId}`);
  const value = (can: string): PermissionsSectionValue => ({
    base: compound[`${can}_base`],
    baseLabel: compound[`${can}_base_human`],
    can: compound[`${can}_human`],
  });
  loadPermissionsModal(modal, {
    endpoint: `${Model.Compounds}/${compoundId}`,
    mode: 'auto',
    readOnly: compound.has_write_access !== 1,
    values: { canread: value('canread'), canwrite: value('canwrite') },
  });
}

on('compound-permissions', async (el: HTMLElement) => {
  const modal = document.querySelector<HTMLElement>(compoundPermissionsSelector);
  if (!modal) return;
  const from = `#${el.dataset.from}`;
  try {
    if (el.dataset.from === 'editCompoundModal') {
      const compoundId = getSafeElementById('editCompoundModalSaveBtn').dataset.compoundId;
      delete modal.dataset.forNewCompound;
      await loadExistingCompoundPermissions(modal, compoundId);
      setPermissionsReloader(modal, () => loadExistingCompoundPermissions(modal, compoundId));
    } else {
      const origin: NewCompoundOrigin = el.dataset.from === 'importFromPubChemModal' ? 'pubchem' : 'manual';
      if (modal.dataset.forNewCompound !== origin) {
        // a new compound starts from the defaults of its origin, then keeps what was chosen until it is created:
        // public for a compound from PubChem, restricted for one added manually
        const empty = { teams: [], teamgroups: [], users: [] };
        const defaultValue = (can: 'canread' | 'canwrite'): PermissionsSectionValue => {
          if (origin === 'pubchem') {
            const key = can === 'canread' ? 'pubchemCanreadBase' : 'pubchemCanwriteBase';
            return { base: Number(modal.dataset[key]), baseLabel: modal.dataset[`${key}Human`], can: empty };
          }
          return {
            base: Number(modal.querySelector<HTMLElement>(`.permissions-section[data-param="${can}"]`)?.dataset.defaultBase),
            can: empty,
          };
        };
        loadPermissionsModal(modal, { endpoint: '', mode: 'manual', values: { canread: defaultValue('canread'), canwrite: defaultValue('canwrite') } });
        modal.dataset.forNewCompound = origin;
      }
    }
  } catch (error) {
    notify.error(error);
    return;
  }
  // one modal at a time: bootstrap 4 does not stack them
  modal.dataset.switching = '1';
  onModalEventOnce(from, 'hidden', () => {
    delete modal.dataset.switching;
    onModalEventOnce(compoundPermissionsSelector, 'hidden', () => showModal(from));
    showModal(compoundPermissionsSelector);
  });
  hideModal(from);
});

// closing the modal of a new compound (not to choose its permissions) forgets them
['#createCompoundModal', '#importFromPubChemModal'].forEach(selector => onModalEvent(selector, 'hidden', () => {
  if (document.querySelector<HTMLElement>(compoundPermissionsSelector)?.dataset.switching !== '1') {
    resetNewCompoundPermissions();
  }
}));

// permissions modal of the show page: what changed is applied to all the selected entries
on('apply-permissions-selected', async (el: HTMLElement) => {
  const modal = el.closest<HTMLElement>('[data-permissions-endpoint]');
  if (!modal) return;
  const params = {};
  modal.querySelectorAll<HTMLElement>('.permissions-section').forEach(section => {
    const changes: ('list' | 'base')[] = [];
    if (section.dataset.listChanged) changes.push('list');
    if (section.dataset.baseChanged) changes.push('base');
    Object.assign(params, permissionsSectionParams(section, changes));
  });
  if (Object.keys(params).length === 0) {
    hideModal('#permissionsModal');
    return;
  }
  const checked = getFromSvelte(selectedEntities);
  if (checked.length === 0) {
    notify.error('nothing-selected');
    return;
  }
  if (!confirm(i18next.t('multi-changes-confirm', { num: checked.length }))) {
    return;
  }
  const results = await Promise.allSettled(checked.map(id => ApiC.patch(`${entity.type}/${id}`, {...params, notifOnSaved: 0, notifOnError: 0})));
  const failedIds = checked.filter((_id, index) => results[index].status === 'rejected');
  hideModal('#permissionsModal');
  // render the modal again, empty: the changes of this batch must not be applied again to the next selection
  await reloadElements(['permissionsDiv']).catch(error => notify.error(error));
  if (failedIds.length === 0) {
    notify.success();
    reloadEntitiesShow();
    return;
  }
  // no reload of the list here: it would remove the marks on the entries that could not be modified
  failedIds.forEach(id => {
    const elem = document.querySelector<HTMLElement>(`[data-entity-id="${id}"]`);
    if (elem) elem.style.backgroundColor = 'var(--lightred)';
  });
  notify.warning('entity-patch-multi-warning', {count: checked.length - failedIds.length, failed: failedIds.length});
});

on('select-lang', () => {
  const select = (document.getElementById('langSelect') as HTMLSelectElement);
  fetch(`app/controllers/UnauthRequestHandler.php?lang=${select.value}`).then(() => window.location.reload());
});

/* TOGGLE NEXT ACTION
 * An element with "toggle-next" as data-action value will appear clickable.
 * Clicking on it will toggle the "hidden" attribute of the next sibling element by default.
 */
on('toggle-next', (el: HTMLElement) => {
  let targetEl = el.nextElementSibling as HTMLElement;
  if (el.dataset.toggleTarget) {
    targetEl = document.getElementById(el.dataset.toggleTarget);
  }
  const isHidden = targetEl.toggleAttribute('hidden');
  el.setAttribute('aria-expanded', String(!isHidden));
  if (!isHidden && el.dataset.focusFirstInput === 'true' && targetEl instanceof HTMLFormElement) {
    targetEl.querySelector<HTMLInputElement>('input:not([type="hidden"])')?.focus();
  }

  // might want to toggle another element with toggle-extra
  if (el.dataset.toggleTargetExtra) {
    document.getElementById(el.dataset.toggleTargetExtra).toggleAttribute('hidden');
  }

  // save the hidden state of the target element in localStorage
  if (targetEl.dataset.saveHidden) {
    writeStorage(`${targetEl.dataset.saveHidden}-isHidden`, isHidden ? '1' : '0');
  }

  // now deal with icon of executor element
  toggleIcon(el, isHidden);
});

// START STORAGE

/**
 * Ids of the server rendered storage trees currently on the page. Several coexist (inventory
 * page + modals) and they render different action controls, so each has its own id and all of
 * them must be reloaded together to stay in sync. The lazy tree of the add container modal is
 * left out: the server does not render it, so reloading it from the page would empty it.
 */
const storageTreeIds = (): string[] =>
  Array.from(document.querySelectorAll('[data-storage-tree]:not([data-storage-tree-lazy])')).map(el => el.id);

// guards against an older response landing after a newer one, when the modal is reopened quickly
let storageTreeRequest = 0;

/**
 * Read the storage locations from the api and draw the steppers of the add container modal.
 * Only done when that modal is about to be shown, so pages that never open it never pay for
 * the hierarchy query.
 */
async function loadLazyStorageTree(): Promise<void> {
  const wrapper = document.querySelector<HTMLElement>('[data-storage-tree-lazy]');
  const content = wrapper?.querySelector<HTMLElement>('[data-storage-tree-content]');
  if (!wrapper || !content) {
    return;
  }
  const loading = wrapper.querySelector<HTMLElement>('[data-storage-tree-loading]');
  const empty = wrapper.querySelector<HTMLElement>('[data-storage-tree-empty]');
  const request = ++storageTreeRequest;
  // keep the units that were open across a redraw, as the twig trees do after a reload
  const openIds = Array.from(content.querySelectorAll<HTMLDetailsElement>('details[open]')).map(details => details.dataset.id);
  if (loading) loading.hidden = false;
  try {
    const rows = await fetchStorageHierarchy();
    if (request !== storageTreeRequest) {
      return;
    }
    renderStepperTree(content, rows);
    // in the same tick as the render, so a stepper never shows the unnarrowed max
    applyPerEntryCeilings();
    openIds.forEach(id => {
      const details = content.querySelector<HTMLDetailsElement>(`details[data-id="${id}"]`);
      if (details) details.open = true;
    });
    if (empty) empty.hidden = rows.length > 0;
  } finally {
    if (loading && request === storageTreeRequest) loading.hidden = true;
  }
}

/** The lazy tree only needs a refresh while it is on screen: it is read again on every opening. */
const reloadLazyStorageTreeIfShown = (): Promise<void> =>
  document.getElementById('storageModal')?.classList.contains('show') ? loadLazyStorageTree() : Promise.resolve();

// a re-render restores each stepper's max to the raw free-slot count, so the per-entry
// ceilings are re-applied here rather than at every call site
const reloadStorageTrees = (): Promise<void> =>
  Promise.all([reloadElements(storageTreeIds()), reloadLazyStorageTreeIfShown()]).then(() => applyPerEntryCeilings());

/** Refresh the trees along with the entity's own container list: both show occupancy. */
const reloadStorageAndContainers = (): Promise<void> =>
  Promise.all([
    reloadElements(['storageDivContent', ...storageTreeIds()]),
    reloadLazyStorageTreeIfShown(),
  ]).then(() => applyPerEntryCeilings());

/** Re-open a unit and its ancestors, in every tree that renders it. */
function revealStorageUnit(storageId: string): void {
  document.querySelectorAll(`details[data-id="${storageId}"]`).forEach((details: HTMLDetailsElement) => {
    details.open = true;
    getAncestorDetails(details).forEach(ancestor => ancestor.open = true);
  });
}

on('toggle-all-storage', (el: HTMLElement) => {
  // expand or collapse all storage nodes of the tree these buttons belong to
  const root = el.closest('[data-storage-tree]');
  const state = el.dataset.expand === '1';
  if (root) {
    const detailsElements = root.querySelectorAll('details');
    detailsElements.forEach((details: HTMLDetailsElement) => {
      details.open = state;
    });
  }
});

on('rename-storage', (el: HTMLElement) => {
  const name = prompt('Name')?.trim();
  if (!name) return;
  ApiC.patch(`storage_units/${el.dataset.id}`, {name: name}).then(() => {
    reloadStorageTrees().then(() => revealStorageUnit(el.dataset.id));
  });
});
on('add-storage-children', (el: HTMLElement) => {
  const unitName = prompt(i18next.t('location-name'));
  if (!unitName || !unitName.trim()) {
    return;
  }
  const params = {
    parent_id: el.dataset.parentId,
    name: unitName.trim(),
  };
  ApiC.post('storage_units', params).then(() => {
    reloadStorageTrees().then(() => revealStorageUnit(params.parent_id));
  });
});
// CONTAINER DISTRIBUTION across multiple storage locations
// Each storage location in the "Add container" modal has a -/number/+ stepper.
// The user distributes a target number of containers (#containerMultiplierInput) across
// the locations; the steppers can never sum above the target, and the "Store containers"
// button is only enabled once they sum exactly to it.

/**
 * Read a non-negative integer from a number input. Blank, negative or non-integer
 * values (e.g. a manually typed 1.9) collapse to 0 so a fractional entry can never
 * feed the distribution math or submit a different count than what is shown.
 */
const intFromInput = (el: HTMLInputElement | null): number => {
  const value = el?.valueAsNumber ?? NaN;
  return Number.isInteger(value) && value >= 0 ? value : 0;
};

/** All the per-location quantity inputs currently rendered in the modal. */
const containerStepperInputs = (): HTMLInputElement[] =>
  Array.from(document.querySelectorAll('input[data-action="container-qty-input"]'));

/** The target total number of containers to distribute. */
const containerTarget = (): number =>
  intFromInput(document.getElementById('containerMultiplierInput') as HTMLInputElement | null);

/** The number of containers currently assigned across all locations. */
const containerAssigned = (): number =>
  containerStepperInputs().reduce((sum, input) => sum + intFromInput(input), 0);

/**
 * The same distribution is applied to every entity, so all the counts in this modal are
 * per entry: on the show page that is one per selected entry, elsewhere a single entity.
 */
const containerEntryCount = (): number => {
  const modal = document.getElementById('storageModal');
  if (!modal?.dataset.withSelected) {
    return 1;
  }
  return getFromSvelte(selectedEntities).length;
};

/**
 * Narrow every stepper's max from the free slots a location has to what a single entry may
 * claim, so a distribution can never overbook a location once multiplied by the selection.
 * A location without room for the whole selection is refused outright, as a full one is.
 * Runs in both directions, as the selection can shrink between two openings of the modal.
 */
function applyPerEntryCeilings(): void {
  const entries = Math.max(1, containerEntryCount());
  containerStepperInputs().forEach(input => {
    // unlimited locations render no slot count and keep their absent max
    if (input.dataset.slotsLeft === undefined) {
      return;
    }
    // the remainder is unusable: a slot left over cannot be given to every entry
    const perEntry = Math.floor(Math.max(0, Number(input.dataset.slotsLeft)) / entries);
    input.max = String(perEntry);
    input.disabled = perEntry === 0;
    if (perEntry === 0) {
      input.value = '0';
    }
    input.closest('.input-group')?.querySelectorAll('button').forEach((btn: HTMLButtonElement) => {
      btn.disabled = perEntry === 0;
    });
    // the aggregate notice cannot be relied on here: it stays silent as soon as one location
    // declares no capacity, so each refused location says so for itself
    document.querySelector(`[data-batch-full-notice][data-storage-id="${input.dataset.storageId}"]`)
      ?.toggleAttribute('hidden', perEntry !== 0);
  });
}

/**
 * Room left in a location for one entry, read from its max. An unlimited location has no
 * max, hence Infinity. Full locations render no stepper at all, so they never reach here.
 * See applyPerEntryCeilings: max counts what a single entry may claim, not the raw slots.
 */
const slotsLeft = (input: HTMLInputElement): number =>
  input.max === '' ? Infinity : Math.max(0, Number(input.max));

/** Room left across every location that can still take containers. */
const totalSlotsLeft = (): number =>
  containerStepperInputs().reduce((sum, input) => sum + slotsLeft(input), 0);

/** Update the assigned/target counter and enable submit only at an exact match. */
function refreshContainerDistribution(): void {
  const target = containerTarget();
  const assigned = containerAssigned();
  const assignedEl = document.getElementById('containerAssignedCount');
  const targetEl = document.getElementById('containerTargetCount');
  if (assignedEl) assignedEl.textContent = String(assigned);
  if (targetEl) targetEl.textContent = String(target);
  // the steppers cannot be pushed to an unreachable target, so say why rather than leaving
  // the submit button disabled with no explanation
  const notice = document.getElementById('containerCapacityNotice');
  if (notice) notice.toggleAttribute('hidden', target <= totalSlotsLeft());
  const submitBtn = document.getElementById('storeContainersBtn') as HTMLButtonElement | null;
  if (submitBtn) submitBtn.disabled = target === 0 || assigned !== target;
  // only rendered by the batch modal, where the total is not simply the target
  const summary = document.getElementById('containerBatchSummary');
  if (summary) {
    const entries = containerEntryCount();
    summary.textContent = i18next.t('container-batch-summary', {entries: entries, perEntry: target, total: entries * target});
  }
}

/**
 * Sum of every stepper except the one passed in (identity match, robust whether or
 * not the input's own value has already been updated by the browser).
 */
const otherSteppersTotal = (except: HTMLInputElement): number =>
  containerStepperInputs()
    .filter(input => input !== except)
    .reduce((sum, input) => sum + intFromInput(input), 0);

/**
 * Set a stepper to a value under two ceilings: what is left of the target to distribute,
 * and what this particular location can still hold.
 */
function setStepperValue(input: HTMLInputElement, value: number): void {
  const max = Math.min(containerTarget() - otherSteppersTotal(input), slotsLeft(input));
  input.value = String(Math.min(Math.max(0, value), Math.max(0, max)));
  refreshContainerDistribution();
}

/** Clamp every stepper down when the target total is reduced below what is already assigned. */
function reclampAllSteppers(): void {
  const target = containerTarget();
  let running = 0;
  containerStepperInputs().forEach(input => {
    const value = Math.min(intFromInput(input), Math.max(0, target - running), slotsLeft(input));
    input.value = String(value);
    running += value;
  });
  refreshContainerDistribution();
}

/** Resolve the quantity input that belongs to a clicked +/- button. */
const stepperFor = (el: HTMLElement): HTMLInputElement | null =>
  document.querySelector(`input[data-action="container-qty-input"][data-storage-id="${el.dataset.storageId}"]`);

on('container-qty-plus', (el: HTMLElement) => {
  const input = stepperFor(el);
  if (input) setStepperValue(input, intFromInput(input) + 1);
});
on('container-qty-minus', (el: HTMLElement) => {
  const input = stepperFor(el);
  if (input) setStepperValue(input, intFromInput(input) - 1);
});

/** The distribution to create, once per entity: one entry per location that was given containers. */
const containerPlan = (): {storageId: string, count: number}[] =>
  containerStepperInputs()
    .map(input => ({storageId: input.dataset.storageId, count: intFromInput(input)}))
    .filter(item => item.count > 0);

/**
 * Run a task over a list with a bounded number in flight. A batch reaches one request per
 * container per entity, and every one of them row locks its destination location to check
 * capacity, so firing them all at once only trades browser queueing for database contention.
 */
async function runWithConcurrency<T>(items: T[], limit: number, task: (item: T) => Promise<void>): Promise<void> {
  const queue = items.slice();
  await Promise.all(Array.from({ length: Math.min(limit, queue.length) }, async () => {
    for (let next = queue.shift(); next !== undefined; next = queue.shift()) {
      await task(next);
    }
  }));
}

/** What one entry was given out of the distribution, and the refusal that stopped it there. */
type BatchResult = {id: string, stored: number, planned: number, reason?: string};

/**
 * Name an entry the way the show page names it, so the report reads like the list behind it.
 * Item mode and table mode render the title differently, and neither is guaranteed to be there.
 */
const entityLabel = (id: string): string => {
  const row = document.querySelector(`[data-entity-id="${id}"]`);
  const title = (row?.querySelector('.title a') ?? row?.querySelector('[col-id="title"]'))?.textContent?.trim();
  return title ? `#${id} ${title}` : `#${id}`;
};

/** One line of the report: what the entry got, out of what was asked, and why it stopped. */
function buildReportItem(result: BatchResult): HTMLLIElement {
  const item = document.createElement('li');
  item.className = 'list-group-item py-2';
  const label = document.createElement('p');
  label.className = 'mb-1 font-weight-bold';
  label.textContent = entityLabel(result.id);
  const counts = document.createElement('p');
  counts.className = 'mb-1';
  counts.textContent = i18next.t('container-batch-report-stored', {stored: result.stored, planned: result.planned});
  item.append(label, counts);
  if (result.reason) {
    const reason = document.createElement('p');
    reason.className = 'smallgray mb-0';
    // the message the api sent back, not a key: textContent, as it can carry anything
    reason.textContent = result.reason;
    item.append(reason);
  }
  return item;
}

/**
 * Put the report in the place of the distribution controls, which takes the steppers and the
 * submit button with it: the containers that were made cannot be taken back from here, so a
 * second run over the same entries could only add to them.
 */
function showBatchReport(results: BatchResult[], failed: BatchResult[]): void {
  const report = document.getElementById('containerBatchReport');
  const summary = document.getElementById('containerBatchReportSummary');
  const list = document.getElementById('containerBatchReportList');
  if (!report || !summary || !list) {
    return;
  }
  summary.textContent = i18next.t('container-batch-report-summary', {
    count: results.length - failed.length,
    total: results.length,
    failed: failed.length,
  });
  list.replaceChildren(...failed.map(result => buildReportItem(result)));
  document.getElementById('containerDistributeSection')?.setAttribute('hidden', 'hidden');
  report.removeAttribute('hidden');
}

/**
 * Apply the distribution to every entity selected on the show page. The steppers are already
 * capped so that no location can be overbooked, but each container is still created under the
 * entity's own write permission, so an entity can be refused and is reported as such.
 */
async function storeContainersForSelection(
  plan: {storageId: string, count: number}[],
  qtyStored: string,
  qtyUnit: string,
): Promise<void> {
  const checked = getFromSvelte(selectedEntities);
  if (checked.length === 0) {
    notify.error('nothing-selected');
    return;
  }
  if (!confirm(i18next.t('multi-changes-confirm', { num: checked.length }))) {
    return;
  }
  const planned = plan.reduce((sum, item) => sum + item.count, 0);
  const results: BatchResult[] = checked.map(id => ({id: id, stored: 0, planned: planned}));
  await runWithConcurrency(results, 4, async result => {
    // sequential within an entity: the first refusal condemns the rest of its distribution too
    try {
      for (const item of plan) {
        for (let i = 0; i < item.count; i++) {
          await ApiC.post(`${entity.type}/${result.id}/containers/${item.storageId}`, {
            qty_stored: qtyStored,
            qty_unit: qtyUnit,
            notifOnSaved: 0,
            notifOnError: 0,
          });
          result.stored++;
        }
      }
    } catch (error) {
      result.reason = (error as Error).message;
    }
  });
  containerStepperInputs().forEach(input => { input.value = '0'; });
  // no tree reload here: the modal either closes or swaps its tree for the report, and the
  // tree is read again with fresh occupancy on the next opening
  const failed = results.filter(result => result.stored < result.planned);
  if (failed.length === 0) {
    // as on the partial path: a selection left standing invites a second, duplicating batch
    clearEntitiesSelection();
    notify.success();
    $('#storageModal').modal('hide');
    return;
  }
  // a partial failure ends the batch: the entries that did get their containers are still
  // selected, so a second run over the same selection would give them a second distribution.
  // Drop the selection, then report what each entry was left with
  clearEntitiesSelection();
  for (const result of failed) {
    const elem = document.querySelector(`[data-entity-id="${result.id}"]`) as HTMLElement;
    if (elem) { elem.style.backgroundColor = 'var(--lightred)'; }
  }
  showBatchReport(results, failed);
  notify.warning('entity-patch-multi-warning', {count: results.length - failed.length, failed: failed.length});
}

on('store-containers-distributed', () => {
  const submitBtn = document.getElementById('storeContainersBtn') as HTMLButtonElement | null;
  // guard against double submit: a disabled button means a batch is already in flight
  if (submitBtn?.disabled) {
    return;
  }
  const qty_stored = (document.getElementById('containerQtyStoredInput') as HTMLInputElement).value;
  const qty_unit = (document.getElementById('containerQtyUnitSelect') as HTMLSelectElement).value;
  const plan = containerPlan();
  if (plan.length === 0) {
    return;
  }
  if (document.getElementById('storageModal')?.dataset.withSelected) {
    // a batch can be hundreds of requests, so spin the button as the other batch actions do
    const oldHTML = submitBtn ? mkSpin(submitBtn) : '';
    storeContainersForSelection(plan, qty_stored, qty_unit).finally(() => {
      if (submitBtn) mkSpinStop(submitBtn, oldHTML);
      // after mkSpinStop, which re-enables the button unconditionally
      refreshContainerDistribution();
    });
    return;
  }

  // lock the button while the batch runs so a second click cannot create a duplicate distribution
  if (submitBtn) submitBtn.disabled = true;
  const postCalls = plan.flatMap(item =>
    Array.from({ length: item.count }, () =>
      ApiC.post(`${entity.type}/${entity.id}/containers/${item.storageId}`, {
        qty_stored: qty_stored,
        qty_unit: qty_unit,
      }),
    ),
  );
  // allSettled, not all: one location refusing on capacity must not hide the containers that
  // did land elsewhere. Each request reports its own error, so nothing is notified here.
  Promise.allSettled(postCalls)
    .then(results => {
      // stay open on a partial failure, so what was refused can be redistributed. Hidden
      // first: the tree of a closed modal is not read again until it reopens
      if (!results.some(result => result.status === 'rejected')) {
        $('#storageModal').modal('hide');
      }
      // when still open, this redraws the tree, which resets the steppers to fresh counts
      reloadStorageAndContainers().then(() => refreshContainerDistribution());
    })
    .finally(() => {
      if (submitBtn) submitBtn.disabled = false;
    });
});

// the steppers' number inputs and the target total fire 'input', not 'click', so they are
// handled with a delegated listener rather than via on()
const storageModalEl = document.getElementById('storageModal');
if (storageModalEl) {
  document.getElementById('container')?.addEventListener('input', (event: Event) => {
    const target = event.target as HTMLElement | null;
    const stepper = target?.closest('input[data-action="container-qty-input"]') as HTMLInputElement | null;
    if (stepper) {
      setStepperValue(stepper, intFromInput(stepper));
      return;
    }
    if (target?.id === 'containerMultiplierInput') {
      reclampAllSteppers();
    }
  });
  $('#storageModal').on('show.bs.modal', () => {
    // the report of a previous batch would otherwise still stand in for the controls
    document.getElementById('containerBatchReport')?.setAttribute('hidden', 'hidden');
    document.getElementById('containerDistributeSection')?.removeAttribute('hidden');
    // drop the previous steppers right away: until the fresh ones arrive, nothing can be
    // assigned, so the submit button stays disabled on stale occupancy
    document.querySelector('[data-storage-tree-lazy] [data-storage-tree-content]')?.replaceChildren();
    refreshContainerDistribution();
    // read on every opening, so occupancy is never stale and a reopened modal starts clean.
    // The ceilings depend on how many entities are selected, which cannot change while the
    // modal is open, so they are computed as the tree is drawn. A failed read is already
    // notified by the api client
    loadLazyStorageTree()
      .then(() => refreshContainerDistribution())
      .catch(error => console.error(error));
  });
}

on('delete-storage-root', (el: HTMLElement) => ApiC.delete(`storage_units/${el.dataset.id}`).then(() => reloadStorageTrees()));

const destroyContainer = (id: string) =>
  ApiC.delete(`${entity.type}/${entity.id}/containers/${id}`).then(() => reloadStorageAndContainers());

// DELETE carries no body, so a deletion reason goes through a PATCH instead
const destroyContainerWithReason = (id: string, params: Record<string, string | number>) =>
  ApiC.patch(`${entity.type}/${entity.id}/containers/${id}`, Object.assign({ action: 'destroy' }, params))
    .then(() => reloadStorageAndContainers());

// the modal is only rendered when the team requires a deletion reason
const containerDeletionModal = document.getElementById('containerDeletionReasonModal');

on('destroy-container', (el: HTMLElement) => {
  if (!containerDeletionModal) {
    if (confirm(i18next.t('generic-delete-warning'))) {
      destroyContainer(el.dataset.id);
    }
    return;
  }
  containerDeletionModal.dataset.containerId = el.dataset.id;
  $('#containerDeletionReasonModal').modal('show');
});

if (containerDeletionModal) {
  const reasonSelect = document.getElementById('containerDeletionReasonSelect') as HTMLSelectElement;
  const commentInput = document.getElementById('containerDeletionCommentInput') as HTMLInputElement;
  const confirmBtn = document.getElementById('containerDeletionConfirmBtn') as HTMLButtonElement;
  // which reasons need a comment is decided server-side, and tagged on the option
  const refreshConfirmBtn = () => {
    const needsComment = reasonSelect.selectedOptions[0]?.dataset.requiresComment !== undefined;
    confirmBtn.disabled = reasonSelect.value === ''
      || (needsComment && commentInput.value.trim() === '');
  };
  reasonSelect.addEventListener('change', refreshConfirmBtn);
  commentInput.addEventListener('input', refreshConfirmBtn);
  $('#containerDeletionReasonModal').on('show.bs.modal', () => {
    reasonSelect.value = '';
    commentInput.value = '';
    refreshConfirmBtn();
  });

  on('destroy-container-confirm', () => {
    destroyContainerWithReason(containerDeletionModal.dataset.containerId, {
      deletion_reason: Number(reasonSelect.value),
      deletion_comment: commentInput.value,
    }).then(() => $('#containerDeletionReasonModal').modal('hide'));
  });
}

on('move-container', (el: HTMLElement) => {
  const modal = document.getElementById('moveStorageModal');
  if (!modal) return;
  modal.dataset.containerId = el.dataset.id;
  // a full destination would be refused by the server. The container's own location is exempt:
  // moving it where it already sits is a no-op, and it is itself one of the occupants
  modal.querySelectorAll('button[data-action="move-container-target"]').forEach((btn: HTMLButtonElement) => {
    btn.disabled = btn.dataset.storageFull === '1' && btn.dataset.id !== el.dataset.currentStorageId;
  });
  $('#moveStorageModal').modal('show');
});

on('move-storage', (el: HTMLElement) => {
  const modal = document.getElementById('moveStorageUnitModal');
  if (!modal) return;
  const storageId = el.dataset.id;
  modal.dataset.storageId = storageId;
  // disable self + descendants as valid targets
  modal.querySelectorAll('button[data-action="move-storage-target"]').forEach((btn: HTMLButtonElement) => {
    btn.disabled = false;
  });
  const selfDetails = modal.querySelector(`details[data-id="${storageId}"]`) as HTMLDetailsElement | null;
  const selfRoot = modal.querySelector(`.box[data-root-id="${storageId}"]`);
  const scope = selfDetails ?? selfRoot;
  if (scope) {
    scope.querySelectorAll('button[data-action="move-storage-target"]').forEach((btn: HTMLButtonElement) => {
      btn.disabled = true;
    });
    // also disable the root-level "Move here" if this unit is itself a root
    if (selfRoot) {
      const rootBtn = selfRoot.querySelector(':scope > div > div > button[data-action="move-storage-target"]') as HTMLButtonElement | null;
      if (rootBtn) rootBtn.disabled = true;
    }
  }
  $('#moveStorageUnitModal').modal('show');
});

on('move-storage-target', (el: HTMLElement) => {
  const modal = document.getElementById('moveStorageUnitModal');
  const storageId = modal?.dataset.storageId;
  const newParentId = el.dataset.id;
  if (!storageId || !newParentId) return;
  ApiC.patch(`storage_units/${storageId}`, { parent_id: parseInt(newParentId, 10) })
    .then(() => reloadStorageTrees())
    .catch((error) => notify.error(error));
});

on('move-storage-to-root', () => {
  const modal = document.getElementById('moveStorageUnitModal');
  const storageId = modal?.dataset.storageId;
  if (!storageId) return;
  ApiC.patch(`storage_units/${storageId}`, { parent_id: null })
    .then(() => reloadStorageTrees())
    .catch((error) => notify.error(error));
});

on('move-container-target', (el: HTMLElement) => {
  const modal = document.getElementById('moveStorageModal');
  const containerId = modal?.dataset.containerId;
  const newStorageId = el.dataset.id;
  if (!containerId || !newStorageId) return;
  ApiC.patch(`${entity.type}/${entity.id}/containers/${containerId}`, { storage_id: parseInt(newStorageId, 10) })
    .then(() => reloadStorageAndContainers())
    .catch((error) => notify.error(error));
});

on('destroy-storage', (el: HTMLElement) => {
  if (confirm(i18next.t('generic-delete-warning'))) {
    ApiC.delete(`storage_units/${el.dataset.id}`).then(() => reloadStorageTrees());
  }
});

on('replace-with-next', (el: HTMLElement) => {
  const targetEl = el.nextElementSibling as HTMLElement;
  // show the target
  targetEl.toggleAttribute('hidden');
  // hide clicked element
  el.toggleAttribute('hidden');
});
// TODO this requires jquery for now. Not in BS5.
on('toggle-modal', (el: HTMLElement) => {
  const modalSelector = `#${el.dataset.target}`;
  showModalAndFocusFirstInput(modalSelector);
});

// autofocus the first input of a modal
function focusFirstTextInputOnShown(modalSelector: string) {
  const modal = document.querySelector<HTMLElement>(modalSelector);
  if (!modal) return;
  $(modal).one('shown.bs.modal', () => {
    modal.querySelector<HTMLElement>(
      'input:is([type="text"], [type="search"], [type="email"], [type="url"], [type="tel"], [type="password"], [type="number"]):not([disabled]):not([readonly]):not(.ts-wrapper input), ' +
      'input:not([type]):not([disabled]):not([readonly]):not(.ts-wrapper input), ' +
      'textarea:not([disabled]):not([readonly])',
    )?.focus();
  });
}

function ensureModalIsContainerChild(modal: HTMLElement): void {
  // we do that to avoid issues with sticky navbar/z-index
  if (modal.parentElement !== container) {
    container.appendChild(modal);
  }
}

export function showModal(modalSelector: string) {
  const modal = document.querySelector<HTMLElement>(modalSelector);
  if (!modal) return;

  ensureModalIsContainerChild(modal);
  $(modal).modal('show');
}

export function showModalAndFocusFirstInput(modalSelector: string) {
  focusFirstTextInputOnShown(modalSelector);
  showModal(modalSelector);
}

export function hideModal(modalSelector: string): void {
  const modal = document.querySelector<HTMLElement>(modalSelector);
  if (!modal) return;
  // bootstrap 4 ignores hide while the modal is still fading in, and it would stay open: hide it once it is shown
  const instance = $(modal).data('bs.modal') as { _isShown?: boolean; _isTransitioning?: boolean } | undefined;
  if (instance?._isShown && instance._isTransitioning) {
    $(modal).one('shown.bs.modal', () => $(modal).modal('hide'));
    return;
  }
  $(modal).modal('hide');
}

export function isModalShown(modalSelector: string): boolean {
  return document.querySelector(modalSelector)?.classList.contains('show') ?? false;
}

// bootstrap 4 fires its modal events through jquery only, so native listeners never see them
export function onModalEvent(
  modalSelector: string,
  event: 'show' | 'shown' | 'hide' | 'hidden',
  handler: (event: JQuery.TriggeredEvent) => void,
): void {
  const modal = document.querySelector<HTMLElement>(modalSelector);
  if (!modal) return;
  $(modal).on(`${event}.bs.modal`, handler);
}

export function onModalEventOnce(
  modalSelector: string,
  event: 'show' | 'shown' | 'hide' | 'hidden',
  handler: (event: JQuery.TriggeredEvent) => void,
): void {
  const modal = document.querySelector<HTMLElement>(modalSelector);
  if (!modal) return;
  $(modal).one(`${event}.bs.modal`, handler);
}

on('update-entity-body', async (el: HTMLElement) => {
  const redirect = el.dataset.redirect === 'view';
  const saved = await updateEntityBody(redirect);
  // SAVE AND GO BACK BUTTON
  if (saved && redirect) {
    sessionStorage.setItem('flash_saved', i18next.t('saved'));
    window.location.replace('?mode=view&id=' + entity.id);
  }
});

on('search-pubchem', (el: HTMLElement) => {
  const inputEl = el.parentElement.parentElement.querySelector('input') as HTMLInputElement;
  if (!inputEl.checkValidity()) {
    inputEl.reportValidity();
    return;
  }
  const elOldHTML = mkSpin(el);
  const resultTableDiv = document.getElementById('pubChemSearchResultTableDiv');
  // we will handle errors differently here
  ApiC.getJson('compounds', { [`search_pubchem_${el.dataset.from}`]: inputEl.value, notifOnError: 0 }).then(json => {
    const compounds = Array.isArray(json) ? json : [json];
    const table = document.createElement('table');
    table.classList.add('table');

    // a good cas to try this code: 56392-17-7 (has 10 cids)
    const thead = document.createElement('thead');
    const headerRow = document.createElement('tr');
    ['CID', 'CAS', i18next.t('name'), i18next.t('import')].forEach(text => {
      const th = document.createElement('th');
      th.textContent = text;
      headerRow.appendChild(th);
    });
    thead.appendChild(headerRow);
    table.appendChild(thead);

    const tbody = document.createElement('tbody');
    table.appendChild(tbody);
    compounds.forEach(compound => {
      const row = document.createElement('tr');
      // CID column
      const cidCell = document.createElement('td');
      const cidLink = document.createElement('a');
      cidLink.href = `https://pubchem.ncbi.nlm.nih.gov/compound/${compound.cid}`;
      cidLink.classList.add('external-link');
      cidLink.target = '_blank';
      cidLink.rel = 'noopener';
      cidLink.textContent = compound.cid;
      cidCell.appendChild(cidLink);
      row.appendChild(cidCell);

      // CAS column
      const casCell = document.createElement('td');
      casCell.textContent = compound.cas;
      row.appendChild(casCell);

      // Name column
      const nameCell = document.createElement('td');
      nameCell.textContent = compound.name;
      row.appendChild(nameCell);

      // Import column
      const importCell = document.createElement('td');
      const importBtn = document.createElement('button');
      importBtn.classList.add('btn', 'btn-primary');
      importBtn.innerText = i18next.t('import');
      importBtn.dataset.cid = String(compound.cid);
      importBtn.dataset.action = 'import-compound';
      importCell.appendChild(importBtn);
      row.appendChild(importCell);

      tbody.appendChild(row);
    });
    // clear any previous result
    resultTableDiv.innerHTML = '';
    resultTableDiv.appendChild(table);
  }).catch(err => {
    console.error(err);
    resultTableDiv.innerText = err;
  }).finally(() => {
    mkSpinStop(el, elOldHTML);
  });
});

on('search-entity-from-compound', (el: HTMLElement) => {
  // filter on the actual links to the compound: a text search on CAS or name gives false positives
  const compoundId = (document.getElementById('compoundInput-id') as HTMLInputElement).value;
  const params = new URLSearchParams({ mode: 'show', compound: compoundId });
  window.location.href = `${el.dataset.page}.php?${params.toString()}`;
});

on('show-compound-molecule', async (el: HTMLElement) => {
  const target = getSafeElementById(el.dataset.target);
  const cid = (document.getElementById('compoundInput-pubchem_cid') as HTMLInputElement).value.trim();
  const smiles = (document.getElementById('compoundInput-smiles') as HTMLInputElement).value.trim();
  // prefer the CID as it is the canonical PubChem depiction, fallback to SMILES for manually created compounds
  let req: Promise<Response>;
  if (/^\d+$/.test(cid)) {
    req = fetch(`https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/${cid}/PNG`);
  } else if (smiles) {
    // POST so SMILES characters like / or # don't break the URL
    req = fetch('https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/smiles/PNG', {
      method: 'POST',
      body: new URLSearchParams({ smiles }),
    });
  } else {
    notify.error('A PubChem CID or a SMILES is required to display the molecule.');
    return;
  }
  const elOldHTML = mkSpin(el);
  try {
    const res = await req;
    if (!res.ok) {
      throw new Error(`PubChem error: ${res.status} ${res.statusText}`);
    }
    const blob = await res.blob();
    let img = target.querySelector('img');
    if (!img) {
      img = document.createElement('img');
      img.classList.add('img-fluid', 'rounded', 'border', 'bg-white');
      target.appendChild(img);
    }
    if (img.src.startsWith('blob:')) {
      URL.revokeObjectURL(img.src);
    }
    img.src = URL.createObjectURL(blob);
    img.alt = (document.getElementById('compoundInput-name') as HTMLInputElement).value;
    target.hidden = false;
  } catch (err) {
    notify.error(err);
  } finally {
    mkSpinStop(el, elOldHTML);
  }
});

on('import-compound', (el: HTMLElement) => {
  const elOldHTML = mkSpin(el);
  const params = {cid: parseInt(el.dataset.cid, 10), action: Action.Duplicate, ...newCompoundPermissions('pubchem')};
  ApiC.post2location('compounds', params).then(() => {
    // the same permissions apply to the other compounds imported from this search
    document.dispatchEvent(new CustomEvent('dataReload'));
  }).catch(err => {
    console.error(err);
  }).finally(() => {
    mkSpinStop(el, elOldHTML);
    el.setAttribute('disabled', 'disabled');
  });
});

on('create-resource-from-compound', (el: HTMLElement) => {
  const compoundId = (document.getElementById('compoundInput-id') as HTMLInputElement).value;
  // create either from template or category
  let payload = {};
  if (el.dataset.tplid) {
    payload = { template: el.dataset.tplid };
  } else if (el.dataset.catid) {
    payload = { category: parseInt(el.dataset.catid, 10) };
  }
  ApiC.post2location('items', payload).then(id => {
    // now create a link with that compound
    ApiC.post(`items/${id}/${LinkSubModel.CompoundsLinks}/${compoundId}`).then(() => {
      // also change the title
      const compoundName = (document.getElementById('compoundInput-name') as HTMLInputElement).value;
      ApiC.patch(`items/${id}`, {title: compoundName}).then(() => {
        window.location.href = `/database.php?mode=edit&id=${id}`;
      });
    });
  });
});

// GHS STATEMENTS OF A COMPOUND: saved right away, like tags
function reloadCompoundGhsStatements(compoundId: string): void {
  ApiC.getJson<GhsStatement[]>(`${Model.Compounds}/${compoundId}/${Model.GhsStatements}`).then(statements => {
    renderCompoundGhsStatements(statements, true);
    // the codes are shown in the compounds table
    document.dispatchEvent(new CustomEvent('dataReload'));
  });
}

on('add-compound-ghs-statement', () => {
  const input = getSafeElementById('compoundGhsInput') as HTMLInputElement;
  const typed = input.value.trim();
  if (!typed) {
    return;
  }
  // codes are case-sensitive (H360FD is not H360Fd): use the exact code when only the case differs
  const codes = Array.from(document.querySelectorAll<HTMLOptionElement>('#ghsStatementsList option')).map(option => option.value);
  const code = codes.find(c => c === typed) ?? codes.find(c => c.toLowerCase() === typed.toLowerCase()) ?? typed;
  const compoundId = getSafeElementById('editCompoundModalSaveBtn').dataset.compoundId;
  ApiC.post(`${Model.Compounds}/${compoundId}/${Model.GhsStatements}`, { code }).then(() => {
    input.value = '';
    reloadCompoundGhsStatements(compoundId);
  });
});

on('remove-compound-ghs-statement', (el: HTMLElement) => {
  const compoundId = getSafeElementById('editCompoundModalSaveBtn').dataset.compoundId;
  ApiC.delete(`${Model.Compounds}/${compoundId}/${Model.GhsStatements}/${el.dataset.id}`).then(() => {
    reloadCompoundGhsStatements(compoundId);
  });
});

on('save-compound', (el: HTMLElement, event: Event) => {
  event.preventDefault();
  try {
    if (el.dataset.compoundId) { // edit
      const form = document.getElementById('editCompoundForm') as HTMLFormElement;
      const params = collectForm(form);
      ApiC.patch(`compounds/${el.dataset.compoundId}`, params).then(() => {
        document.dispatchEvent(new CustomEvent('dataReload'));
        $('#editCompoundModal').modal('hide');
        form.reset();
      });
    } else { // create
      const form = document.getElementById('createCompoundForm') as HTMLFormElement;
      const params = { ...collectForm(form), ...newCompoundPermissions('manual') };
      ApiC.post2location('compounds', params).then(id => {
        resetNewCompoundPermissions();
        ApiC.getJson(`compounds/${id}`).then((json) => {
          setTimeout(() => {
            toggleEditCompound(json);
          }, 500);
          document.dispatchEvent(new CustomEvent('dataReload'));
          $('#createCompoundModal').modal('hide');
          form.reset();
        });
      });
    }
  } catch (err) {
    notify.error(err);
    return;
  }
});
on('delete-compound', () => {
  const btn = document.getElementById('deleteCompoundsBtn');
  const idList = btn.dataset.target.split(',');
  if (!confirm(`Delete ${idList.length} compound(s)?`)) {
    return;
  }
  idList.forEach(id => ApiC.delete(`compounds/${id}`));
  document.dispatchEvent(new CustomEvent('dataReload'));
});
on('restore-compounds', () => {
  const btn = document.getElementById('restoreCompoundsBtn');
  const idList = btn.dataset.target.split(',');
  idList.forEach(id => ApiC.patch(`compounds/${id}`, {state: 1}));
  document.dispatchEvent(new CustomEvent('dataReload'));
});

// PASSWORD VISIBILITY TOGGLE
on('toggle-password', (el: HTMLElement) => {
  // toggle eye icon
  const icon = el.firstChild as HTMLElement;
  icon.classList.toggle('fa-eye');
  icon.classList.toggle('fa-eye-slash');

  // toggle input type
  const input = el.parentElement.parentElement.querySelector('input');

  let attribute = 'password';
  if (input.getAttribute('type') === 'password') {
    attribute = 'text';
  }
  input.type = attribute;
});

// the form submits normally, just don't keep UI state from the impersonated user
on('stop-impersonation', () => clearLocalStorage());

on('logout', () => {
  writeStorage('logout_msg', '1');
  window.location.href = 'app/logout.php';
});

const logoutMessageDiv = document.getElementById('logoutMessage');
if (logoutMessageDiv  && readStorage('logout_msg')) {
  logoutMessageDiv.removeAttribute('hidden');
  clearLocalStorage();
}

on('ack-notif', (el: HTMLElement) => {
  if (el.parentElement.dataset.ack === '0') {
    ApiC.patch(`${Model.User}/me/${Model.Notification}/${el.dataset.id}`).then(() => {
      if (el.dataset.href) {
        window.location.href = el.dataset.href;
      } else {
        reloadElements(['navbarNotifDiv']);
      }
    });
  } else {
    if (el.dataset.href) {
      window.location.href = el.dataset.href;
    }
  }
});

on('destroy-notif', () => ApiC.delete(`${Model.User}/me/${Model.Notification}`).then(() => reloadElements(['navbarNotifDiv'])));

// CREATE EXPERIMENT, TEMPLATE or DATABASE item: main create button in top right
on('create-entity', async (el: HTMLElement, event: Event) => {
  event.preventDefault();
  const form = document.getElementById('createNewForm') as HTMLFormElement;
  const params = collectForm(form);
  if (el.dataset.tplid) {
    params['template'] = parseInt(el.dataset.tplid, 10);
  } else if (el.dataset.entityid) {
    params['entity'] = parseInt(el.dataset.entityid, 10);
  }
  // look for any tag present in the url, we will create the entry with these tags
  const urlParams = new URLSearchParams(document.location.search);
  const tags = urlParams.getAll('tags[]');
  if (tags) {
    params['tags'] = tags;
  }
  let page = 'experiments.php';
  if (el.dataset.type === 'experiments_templates') {
    page = 'templates.php';
  }
  if (el.dataset.type === 'items_types') {
    page = 'resources-templates.php';
  }
  if (el.dataset.type === 'database' || el.dataset.type === 'items') {
    el.dataset.type = 'items';
    page = 'database.php';
  }
  const id = await ApiC.post2location(`${el.dataset.type}`, params);
  if (params['compound']) {
    await ApiC.post(`${el.dataset.type}/${id}/compounds_links/${params['compound']}`, {});
  }
  window.location.href = `${page}?mode=edit&id=${id}`;
});

on('report-bug', (el: HTMLElement, event: Event) => {
  event.preventDefault();
  el.querySelector('i').classList.add('moving-bug');
  setTimeout(() => window.location.assign('https://github.com/elabftw/elabftw/issues/new/choose'), 3000);
});

// TOGGLE ANONYMOUS READ ACCESS
on('toggle-anonymous-access', () => {
  ApiC.patch(`${entity.type}/${entity.id}`, {action: Action.AccessKey}).then(response => response.json()).then(json => {
    document.getElementById('anonymousAccessUrlDiv').toggleAttribute('hidden');
    (document.getElementById('anonymousAccessUrlInput') as HTMLInputElement).value = json.sharelink;
  });
});

on('reload-color', (el: HTMLElement) => {
  (el.nextElementSibling as HTMLInputElement).value = getRandomColor();
});

// CREATE CATEGORY OR STATUS
on('create-catstat', (el: HTMLElement, e: Event) => {
  e.preventDefault();
  const modalId = 'createCatStatModal';
  const form = document.getElementById(modalId);
  try {
    const params = collectForm(form);
    ApiC.post(`${Model.Team}/current/${el.dataset.endpoint}`, params).then(() => {
      $(`#${modalId}`).modal('toggle');
      reloadElements(['catStatDiv']);
      clearForm(form);
      // assign a new random color after clearing the form
      const colorInput = (form.querySelector('input[type="color"]') as HTMLInputElement);
      colorInput.value = getRandomColor();
    });
  } catch (e) {
    console.error(e);
  }
});
// DESTROY CATEGORY/STATUS
on('destroy-catstat', (el: HTMLElement) => {
  if (confirm(i18next.t('generic-delete-warning'))) {
    ApiC.delete(`${Model.Team}/current/${el.dataset.endpoint}/${el.dataset.id}`)
      .then(() => el.parentElement.parentElement.parentElement.remove());
  }
});
on('copy-to-clipboard', (el: HTMLElement) => {
  navigator.clipboard.writeText((document.getElementById(el.dataset.target) as HTMLInputElement).value);
  // indicate that the data was copied by changing the icon into text and back into the icon
  const previousHTML = el.innerHTML;
  window.setTimeout(function() {
    el.innerHTML = previousHTML;
  }, 1337);
  el.innerText = i18next.t('copied');
});

// REMOVE COMPOUND LINK
on('delete-compound-link', (el: HTMLElement) => ApiC.delete(`${entity.type}/${entity.id}/${LinkSubModel.CompoundsLinks}/${el.dataset.id}`)
  .then(() => reloadElements(['compoundDiv'])));

// CLICK the NOW button of a time or date extra field
on('update-to-now', (el: HTMLElement) => {
  const input = el.closest('.input-group').querySelector('input');
  // use Luxon lib here
  const now = DateTime.local();
  // date format
  let format = 'yyyy-MM-dd';
  if (input.type === 'time') {
    format = 'HH:mm';
  }
  if (input.type === 'datetime-local') {
    /* eslint-disable-next-line quotes */
    format = "yyyy-MM-dd'T'HH:mm";
  }
  input.value = now.toFormat(format);
  // trigger change event so it is saved
  input.dispatchEvent(new Event('change'));
});

// TOGGLE BODY
on('toggle-body', (el: HTMLElement) => {
  const randId = el.dataset.randid;
  const bodyDiv = document.getElementById(randId);
  let action = 'hide';
  // transform the + in - and vice versa
  if (bodyDiv.hasAttribute('hidden')) {
    action = 'show';
  }
  toggleIcon(el, !bodyDiv.hasAttribute('hidden'));
  // don't reload body if it is already loaded for show action
  // and the hide action is just toggle hidden attribute and do nothing else
  if ((action === 'show' && bodyDiv.dataset.bodyLoaded) || action === 'hide') {
    bodyDiv.toggleAttribute('hidden');
    return;
  }

  const contentDiv = bodyDiv.querySelector('div');

  // prepare the get request
  const entityId = parseInt(el.dataset.id, 10);
  let queryUrl = `${el.dataset.type}/${entityId}`;
  // special case for revisions
  if (el.dataset.revid) {
    queryUrl += `/revisions/${el.dataset.revid}`;
  }
  ApiC.getJson(queryUrl).then(async json => {
    // skip extra fields on the revisions page (focus remains on body). See #6053
    if (window.location.pathname !== '/revisions.php') {
      // add extra fields elements from metadata json
      const entity = {type: el.dataset.type as EntityType, id: entityId};
      const MetadataC = new Metadata(entity, new JsonEditorHelper(entity));
      MetadataC.metadataDiv = contentDiv;
      MetadataC.display('view').then(() => {
        // go over all the type: url elements and create a link dynamically
        generateMetadataLink();
      });
    }
    // add html content
    contentDiv.innerHTML = json.body_html;
    // the reactions are not part of the main text, but like it they are what the entry is about (absent from revisions)
    if (Array.isArray(json.reactions) && json.reactions.length > 0) {
      contentDiv.append(renderReactionSummaries(json.reactions, el.dataset.type, entityId));
    }

    // adjust the width of the children
    // get the width of the parent. The -30 is to make it smaller than parent even with the margins
    const width = document.getElementById('parent_' + randId).clientWidth - 30;
    bodyDiv.style.width = String(width);

    // ask mathjax to parse the freshly loaded body
    await MathJax.typesetPromise([bodyDiv]);

    TableSortingC.init();

    bodyDiv.toggleAttribute('hidden');
    bodyDiv.dataset.bodyLoaded = '1';
  });
});

initAutocompletes(container);

on('query', (el: HTMLElement) => {
  const url = new URL(window.location.href);
  // query format: order-sort
  const query = el.dataset.target.split('-');
  url.searchParams.set('order', query[0]);
  url.searchParams.set('sort', query[1]);
  window.location.href = url.href;
});

on(Action.EmailBookers, (el: HTMLElement, event: Event) => {
  event.preventDefault();
  const form = document.getElementById('notifySurroundingBookersForm') as HTMLFormElement;
  const params = collectForm(form);
  params['action'] = Action.EmailBookers;
  params['entity_id'] = entity.id;
  const button = (el as HTMLButtonElement);
  const buttonText = button.innerText;
  button.disabled = true;
  button.innerText = i18next.t('please-wait');
  ApiC.post('instance', params).then(() => {
    form.reset();
    $('#sendBookingsEmailModal').modal('hide');
    button.innerText = buttonText;
  }).catch(() => {
    button.innerText = i18next.t('error');
    // TODO don't hardcode colors
    button.style.backgroundColor = '#e6614c';
  }).finally(() => button.disabled = false);
});

on('delete-compounds', (el: HTMLElement) => {
  const idList = el.dataset.target.split(',');
  if (!confirm(i18next.t('multi-changes-confirm', { num: idList.length }))) {
    return;
  }
  idList.forEach(id => ApiC.delete(`compounds/${id}`));
  document.dispatchEvent(new CustomEvent('dataReload'));
});

// Show more / Show less of the scheduled bookings of the dashboard and of a resource
on('toggle-scheduled-bookings', (el: HTMLElement) => {
  const scheduledBookings = el.closest('#scheduledBookings');
  const expanded = el.getAttribute('aria-expanded') === 'true';
  scheduledBookings.querySelectorAll<HTMLElement>('.scheduled-booking-extra')
    .forEach(booking => booking.classList.toggle('d-none', expanded));
  scheduledBookings.querySelector<HTMLElement>('.scheduled-booking-limit')
    ?.classList.toggle('rounded-bottom', expanded);
  el.querySelector('[data-role="show-more"]')?.classList.toggle('d-none', !expanded);
  el.querySelector('[data-role="show-less"]')?.classList.toggle('d-none', expanded);
  el.setAttribute('aria-expanded', String(!expanded));
});

on('scope-change', async (el: HTMLElement) => {
  // only set it in query if we want to, which prevents an issue on dashboard where value was taken from query param "scope"
  if (el.dataset.setQueryParam === '1') {
    const params = new URLSearchParams(document.location.search);
    params.set('scope', el.dataset.value);
    history.pushState(null, '', `?${params.toString()}`);
  }
  const userParams = {};
  userParams[el.dataset.target] = el.dataset.value;
  await ApiC.patch('users/me', userParams);
  await handleReloads(el.dataset.reload);
});

/**
 * MAIN click listener on container
 */
container.addEventListener('click', (event: Event) => {
  const rawTarget = event.target as HTMLElement | null;
  const el = rawTarget?.closest('[data-action]') as HTMLElement | null;
  if (!el || ! container.contains(el)) return;
  const set =  get(el.dataset.action);
  if (!set) return;
  // do not use for..of here!
  set.forEach(fn => {
    try {
      fn(el, event);
    } catch (err) {
      console.error('Handler error for action:', el.dataset.action, err);
      notify.error(err);
    }
  });
});

function bindMoreFiltersOutsideClick(): void {
  document.querySelectorAll<HTMLElement>('[class*="-popover"]').forEach(popover => {
    const details = popover.closest('details');
    if (!details) return;

    document.addEventListener('click', event => {
      const target = event.target;
      if (details.open && target instanceof Node && !details.contains(target)) {
        details.open = false;
      }
    });
  });
}

// update category preview on catstat page & show WCAG contrast result
function updateCatStatPreview(input: HTMLInputElement): void {
  const row = input.closest<HTMLElement>('[data-catstat-row]');
  if (!row) return;

  const preview = row.querySelector<HTMLElement>('[data-catstat-preview]');
  if (!preview) return;

  if (input.dataset.target === 'title') {
    preview.textContent = input.value;
  } else if (input.dataset.target === 'color') {
    preview.style.setProperty('--bg', input.value);
  } else if (input.dataset.target === 'color_fg') {
    preview.style.setProperty('--fg', input.value);
  }

  const backgroundInput = row.querySelector<HTMLInputElement>('[data-target="color"]');
  const foregroundInput = row.querySelector<HTMLInputElement>('[data-target="color_fg"]');
  const contrastElement = row.querySelector<HTMLElement>('[data-catstat-contrast]');
  if (!backgroundInput || !foregroundInput || !contrastElement) return;

  const contrast = getContrastResult(backgroundInput.value, foregroundInput.value);
  contrastElement.className = `small ml-2 ${contrast.className}`;
  contrastElement.textContent = `${contrast.icon} ${contrast.level} ${contrast.ratio.toFixed(1)}:1`;
  contrastElement.title = contrast.description;
}

const catStatDiv = document.getElementById('catStatDiv');
catStatDiv?.addEventListener('input', event => {
  const input = event.target;
  if (!(input instanceof HTMLInputElement)) return;
  if (['title', 'color', 'color_fg'].includes(input.dataset.target ?? '')) {
    updateCatStatPreview(input);
  }
});

// display for each category
document.querySelectorAll<HTMLElement>('[data-catstat-row]').forEach(row => {
  const colorInput = row.querySelector<HTMLInputElement>('[data-target="color"]');
  if (colorInput) {
    updateCatStatPreview(colorInput);
  }
});
