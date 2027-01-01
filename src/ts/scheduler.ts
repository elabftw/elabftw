/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import bootstrapPlugin from '@fullcalendar/bootstrap';
import { Calendar } from '@fullcalendar/core';
import type { BusinessHoursInput, DateSelectArg } from '@fullcalendar/core';
import caLocale from '@fullcalendar/core/locales/ca';
import csLocale from '@fullcalendar/core/locales/cs';
import deLocale from '@fullcalendar/core/locales/de';
import enLocale from '@fullcalendar/core/locales/en-gb';
import esLocale from '@fullcalendar/core/locales/es';
import frLocale from '@fullcalendar/core/locales/fr';
import idLocale from '@fullcalendar/core/locales/id';
import itLocale from '@fullcalendar/core/locales/it';
import jaLocale from '@fullcalendar/core/locales/ja';
import koLocale from '@fullcalendar/core/locales/ko';
import nlLocale from '@fullcalendar/core/locales/nl';
import plLocale from '@fullcalendar/core/locales/pl';
import ptLocale from '@fullcalendar/core/locales/pt';
import ptbrLocale from '@fullcalendar/core/locales/pt-br';
import ruLocale from '@fullcalendar/core/locales/ru';
import skLocale from '@fullcalendar/core/locales/sk';
import slLocale from '@fullcalendar/core/locales/sl';
import zhcnLocale from '@fullcalendar/core/locales/zh-cn';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import timeGridPlugin from '@fullcalendar/timegrid';
import timelinePlugin from '@fullcalendar/timeline';
import { ClientSideRowModelModule, createGrid, ModuleRegistry, NumberFilterModule, RowAutoHeightModule, TextFilterModule } from 'ag-grid-community';
import type { ColDef, GridApi, ICellRendererParams } from 'ag-grid-community';
import 'ag-grid-community/styles/ag-grid.css';
import 'ag-grid-community/styles/ag-theme-alpine.css';
import 'ag-grid-community/styles/ag-theme-quartz.css';
import $ from 'jquery';
import 'bootstrap/js/src/modal.js';
import { DateTime } from 'luxon';
import { ApiC } from './api';
import i18next from './i18n';
import { Action, BookingApprovalStatus } from './interfaces';
import { collectForm, getBookingRecurrenceSummary, getInput, getRecurrenceCadence, getSafeElementById, getSelect, rebuildTomSelectOptions, toRelative, TomSelect } from './misc';
import type { RecurrenceFrequency } from './misc';
import { notify } from './notify';
import { on } from './handlers';
import { hideModal, showModal, showModalAndFocusFirstInput } from './common';
import { getAgGridTheme } from './theme';

ModuleRegistry.registerModules([ClientSideRowModelModule, NumberFilterModule, RowAutoHeightModule, TextFilterModule]);

type CancelNotificationPayload = {
  action: Action;
  msg: string;
  target: string;
  targetid: number;
  range_direction?: string;
  range_value?: number;
  range_unit?: string;
  notifOnSaved?: number;
  cancel_event?: boolean;
};
type Recurrence = {
  frequency: RecurrenceFrequency;
  interval: number;
  count?: number;
  until?: string;
  weekdays?: number[];
};
type BookingRequest = {
  id: number;
  item_title: string;
  title_only: string;
  fullname: string;
  start: string;
  end: string;
  modified_at: string;
  approval_status: BookingApprovalStatus;
  approval_comment: string | null;
  canapprove: number;
  recurrence_id: string | null;
  recurrence_frequency: RecurrenceFrequency | null;
  recurrence_interval: number | null;
  recurrence_rule: Recurrence | null;
};

type BookingRequestRow = BookingRequest & { occurrences: number; lastStart: string };
type Range = 'day' | 'week' | 'month';
type SavedView = Range | 'listWeek';
const GRID_VIEWS: Record<Range, string> = {
  day: 'timeGridDay',
  week: 'timeGridWeek',
  month: 'dayGridMonth',
};
const TIMELINE_VIEWS: Record<Range, string> = {
  day: 'timelineDay',
  week: 'timelineWeek',
  month: 'timelineMonth',
};
const LIST_WEEK_VIEW = 'listWeek';

// transform a Date object into something we can put as a value of an input of type datetime-local
function toDateTimeInputValueNumber(datetime: Date): number {
  const offset = datetime.getTimezoneOffset() * 60 * 1000;
  return datetime.valueOf() - offset;
}

function setSchedulerMode(mode: 'view' | 'delete'): void {
  document.getElementById('eventViewMode')!.classList.toggle('d-none', mode !== 'view');
  document.getElementById('eventDeleteMode')!.classList.toggle('d-none', mode !== 'delete');
}

on('scheduler-delete-mode', () => setSchedulerMode('delete'));
on('back-to-event', () => setSchedulerMode('view'));

function clearBoundDiv(entity: 'experiment' | 'item') {
  const suffix = entity === 'experiment' ? 'Exp' : 'Item';
  document.getElementById(`eventBound${suffix}`)!.textContent = '';
  const view = document.getElementById(`viewBind${suffix}`) as HTMLAnchorElement;
  view.removeAttribute('href');
  toggleBindState(entity, false);
}

function createBoundDiv(entity: 'experiment' | 'item', title: string, url: string) {
  const suffix = entity === 'experiment' ? 'Exp' : 'Item';
  document.getElementById(`eventBound${suffix}`)!.textContent = title;
  const view = document.getElementById(`viewBind${suffix}`) as HTMLAnchorElement;
  view.href = url;
  toggleBindState(entity, true);
}

function toggleBindState(entity: 'experiment' | 'item', bound: boolean) {
  const suffix = entity === 'experiment' ? 'Exp' : 'Item';
  document.getElementById(`boundInputs${suffix}`)?.classList.toggle('d-none', !bound);
  document.getElementById(`bindInputs${suffix}`)?.classList.toggle('d-none', bound);
}

function lockScopeButtons(selectedItems: string[]): void {
  const showLocked = selectedItems.length > 0;
  ['scopeBtn', 'scopeEventBtn'].forEach(id => {
    document.getElementById(id)?.toggleAttribute('hidden', showLocked);
  });
  ['scopeItemsLocked', 'scopeLocked'].forEach(id => {
    document.getElementById(id)?.toggleAttribute('hidden', !showLocked);
  });
}

document.getElementById('loading-spinner')?.remove();

const schedulerLocale = document.getElementById('scheduler')?.dataset.lang || 'en';
const element = <T extends keyof HTMLElementTagNameMap>(tag: T, className = '', text?: string): HTMLElementTagNameMap[T] => {
  const node = document.createElement(tag);
  node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
};

// RECURRENCE OF A NEW BOOKING, see scheduler-recurrence-fields.html
const weekdayCheckboxes = (): HTMLInputElement[] => Array.from(document.querySelectorAll<HTMLInputElement>('.scheduler-recurrence-weekday'));

// null means recurrence disabled, false means invalid input, otherwise return API payload
function getRecurrence(reportValidity = false): Recurrence | null | false {
  if (!getInput('schedulerRecurrenceEnabled').checked) {
    return null;
  }
  const interval = getInput('schedulerRecurrenceInterval');
  const byCount = getSelect('schedulerRecurrenceEndMode').value === 'count';
  const end = getInput(byCount ? 'schedulerRecurrenceCount' : 'schedulerRecurrenceUntil');
  for (const input of [interval, end]) {
    if (!input.checkValidity()) {
      if (reportValidity) input.reportValidity();
      return false;
    }
  }
  const recurrence: Recurrence = {
    frequency: getSelect('schedulerRecurrenceFrequency').value as Recurrence['frequency'],
    interval: interval.valueAsNumber,
  };
  if (recurrence.frequency === 'weekly') {
    recurrence.weekdays = weekdayCheckboxes().filter(checkbox => checkbox.checked).map(checkbox => Number(checkbox.value));
  }
  if (byCount) {
    recurrence.count = end.valueAsNumber;
  } else {
    recurrence.until = end.value;
  }
  return recurrence;
}

// Keep the visible fields, singular/plural labels and the summary in sync with the form
function updateRecurrenceFields(): void {
  getSafeElementById('schedulerRecurrenceOptions').hidden = !getInput('schedulerRecurrenceEnabled').checked;
  const isPlural = getInput('schedulerRecurrenceInterval').valueAsNumber !== 1;
  const frequency = getSelect('schedulerRecurrenceFrequency');
  Array.from(frequency.options).forEach(option => {
    option.textContent = (isPlural ? option.dataset.plural : option.dataset.singular) ?? '';
  });
  getSafeElementById('schedulerRecurrenceWeekly').hidden = frequency.value !== 'weekly';
  const byCount = getSelect('schedulerRecurrenceEndMode').value === 'count';
  getSafeElementById('schedulerRecurrenceCount').hidden = !byCount;
  getSafeElementById('schedulerRecurrenceUntil').hidden = byCount;
  const recurrence = getRecurrence();
  getSafeElementById('schedulerRecurrenceSummary').textContent = recurrence ? getRecurrenceDescription(recurrence, schedulerLocale) : '';
}
document.getElementById('schedulerRecurrenceFields')?.addEventListener('input', updateRecurrenceFields);

// The day of the selected slot anchors the series: it is always one of its days, and names the day shortcuts
function configureRecurrenceFields(start: Date): void {
  const startDate = DateTime.fromJSDate(start).setLocale(schedulerLocale);
  const fields = getSafeElementById('schedulerRecurrenceFields');
  fields.dataset.startWeekday = String(startDate.weekday);
  weekdayCheckboxes().forEach(checkbox => {
    const isStartDay = Number(checkbox.value) === startDate.weekday;
    checkbox.checked = isStartDay;
    checkbox.disabled = isStartDay;
    checkbox.parentElement?.classList.toggle('booking-day-anchor', isStartDay);
  });
  const dayNames = [startDate, startDate.plus({ days: 2 })].map(date => date.toFormat('ccc'));
  fields.querySelector('[data-days="start"]')!.textContent = dayNames[0];
  fields.querySelector('[data-days="start-and-two-days"]')!.textContent = dayNames.join(' + ');
  getSafeElementById('schedulerRecurrenceWeekdaysBtn').hidden = startDate.weekday > 5;
  const until = getInput('schedulerRecurrenceUntil');
  until.min = startDate.toISODate()!;
  until.value = startDate.plus({ months: 1 }).toISODate()!;
  updateRecurrenceFields();
}

on('scheduler-recurrence-weekdays', (el: HTMLElement) => {
  // ISO weekdays, from 1 (Monday) to 7 (Sunday)
  const start = Number(getSafeElementById('schedulerRecurrenceFields').dataset.startWeekday);
  const days = {
    'start': [start],
    'start-and-two-days': [start, (start + 1) % 7 + 1],
    'weekdays': [1, 2, 3, 4, 5],
  }[el.dataset.days ?? 'start'] ?? [start];
  weekdayCheckboxes().forEach(checkbox => {
    checkbox.checked = checkbox.disabled || days.includes(Number(checkbox.value));
  });
  updateRecurrenceFields();
});

// date and time of a slot, like "Wed 16 Dec 2026 · 10:00–11:00"
function formatSlot(start: Date, end: Date): string {
  const from = DateTime.fromJSDate(start).setLocale(schedulerLocale);
  const to = DateTime.fromJSDate(end).setLocale(schedulerLocale);
  if (!from.hasSame(to, 'day')) {
    return `${from.toLocaleString(DateTime.DATETIME_MED)} – ${to.toLocaleString(DateTime.DATETIME_MED)}`;
  }
  const day = from.toLocaleString({ weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  return `${day} · ${from.toLocaleString(DateTime.TIME_SIMPLE)}–${to.toLocaleString(DateTime.TIME_SIMPLE)}`;
}

function getRecurrenceDescription(recurrence: Recurrence, locale: string): string {
  const description = [getRecurrenceCadence(recurrence.frequency, recurrence.interval, locale)];

  if (recurrence.frequency === 'weekly' && recurrence.weekdays?.length) {
    // Use a known Monday only as an ISO weekday anchor for localized weekday names
    const monday = DateTime.fromISO('2026-09-14').setLocale(locale);
    const weekdayNames = recurrence.weekdays.map(weekday => monday.plus({ days: weekday - 1 }).toFormat('cccc'));
    const weekdayList = new Intl.ListFormat(locale, { style: 'long', type: 'conjunction' }).format(weekdayNames);
    description.push(i18next.t('booking-on-weekdays', { days: weekdayList }));
  }

  if (recurrence.count !== undefined) {
    description.push(i18next.t('booking-occurrences', { num: recurrence.count }));
  } else if (recurrence.until) {
    const endDate = DateTime.fromISO(recurrence.until).setLocale(locale).toLocaleString(DateTime.DATE_MED);
    description.push(i18next.t('booking-last-occurrence', { date: endDate }));
  }

  return description.join(' · ');
}

// start and end inputs
const startInput = (document.getElementById('schedulerEventModalStart') as HTMLInputElement);
const endInput = (document.getElementById('schedulerEventModalEnd') as HTMLInputElement);

const params = new URLSearchParams(document.location.search.substring(1));
// get the start parameter from url and use that as start time if it's there
const start = params.get('start');
let selectedDate = new Date().valueOf();
if (start !== null) {
  selectedDate = new Date(decodeURIComponent(start)).valueOf();
}

// bind to the element #scheduler
const calendarEl: HTMLElement = document.getElementById('scheduler');
// read from the tab menu, which is rendered even when there is no calendar (no bookable items)
const currentUserId = Number(document.getElementById('schedulerTabs')?.dataset.userId);
// set once the calendar exists, so the request lists can work without it
let schedulerCalendar: Calendar | undefined;
const isAdmin = calendarEl?.dataset.isAdmin === 'true';
if (calendarEl) {
  const eventResourceSelectEl = document.getElementById('eventResourceSelect') as HTMLSelectElement;
  const changeEventResourceBtn = document.getElementById('changeEventResourceBtn') as HTMLButtonElement;
  const viewBookedResource = document.getElementById('viewBookedResource') as HTMLAnchorElement;
  const eventResourceSelect = new TomSelect(eventResourceSelectEl, {
    maxItems: 1,
    create: false,
    plugins: ['dropdown_input', 'no_active_items', 'clear_button'],
    placeholder: eventResourceSelectEl.options[0]?.text,
    onChange: value => {
      const selectedItemId = String(value);
      viewBookedResource.href = selectedItemId ? `database.php?mode=view&id=${selectedItemId}` : '#';
      changeEventResourceBtn.disabled = selectedItemId === '' || selectedItemId === changeEventResourceBtn.dataset.itemId;
    },
  });

  const layoutCheckbox = document.getElementById('scheduler_layout') as HTMLInputElement;
  const layout = (layoutCheckbox && layoutCheckbox.checked)
    ? 'timelineDay,timelineWeek,listWeek,timelineMonth' // horizontal axis
    : 'timeGridDay,timeGridWeek,listWeek,dayGridMonth'; // classic grid calendar

  // persist selected view type (day, week, month, and the layout)
  const saved = localStorage.getItem('persistent_schedulerRange') as SavedView | null;
  const range: Range = saved && saved !== LIST_WEEK_VIEW ? saved : 'week';
  const viewMap = layoutCheckbox.checked ? TIMELINE_VIEWS : GRID_VIEWS;
  const initialView =
    saved === LIST_WEEK_VIEW
      ? LIST_WEEK_VIEW
      : viewMap[range];

  const categorySelect = document.getElementById('categorySelect') as HTMLSelectElement;
  categorySelect.value = params.get('category') ?? '';

  // remove existing params to build new event sources for the calendar
  function buildEventSourcesUrl(): string {
    ['items[]', 'category', 'eventOwner'].forEach((param) => params.delete(param));
    const itemSelect = document.getElementById('itemSelect') as HTMLSelectElement & { tomselect?: TomSelect };
    const ownerInput = document.getElementById('eventOwnerSelect') as HTMLInputElement;

    if (itemSelect?.tomselect?.items?.length) {
      lockScopeButtons(itemSelect.tomselect.items);
      itemSelect.tomselect.items.forEach(id => {
        params.append('items[]', id);
      });
    }
    if (categorySelect?.value) {
      params.set('category', categorySelect.value);
    }
    // the value starts with the userid when a suggestion is selected: ignore free text
    const ownerId = ownerInput?.value.trim().split(' ')[0] ?? '';
    if (/^[1-9]\d*$/.test(ownerId)) {
      params.set('eventOwner', ownerId);
    }
    return `api/v2/events?${params.toString()}`;
  }
  // Grey the hours when none of the resources selected on the page can be booked, see Check::bookingHours()
  function getBusinessHours(): BusinessHoursInput {
    const itemSelect = document.getElementById('itemSelect') as HTMLSelectElement & { tomselect?: TomSelect };
    const slotsPerItem = (itemSelect.tomselect?.items ?? []).map(id => JSON.parse(
      itemSelect.querySelector<HTMLOptionElement>(`option[value="${id}"]`)?.dataset.bookingHours || '[]',
    ) as { day: number; start: string; end: string }[]);
    // a resource without time slots can be booked at any time
    if (slotsPerItem.length === 0 || slotsPerItem.some(slots => slots.length === 0)) {
      return false;
    }
    // FullCalendar counts the days from 0 (Sunday), booking hours from 1 (Monday) to 7 (Sunday)
    return slotsPerItem.flat().map(slot => ({ daysOfWeek: [slot.day % 7], startTime: slot.start, endTime: slot.end }));
  }

  // refresh calendar when the event source is updated
  function reloadCalendarEvents(): void {
    calendar.setOption('businessHours', getBusinessHours());
    const newQuery = buildEventSourcesUrl();
    calendar.removeAllEventSources();
    calendar.addEventSource({ url: newQuery });
    calendar.refetchEvents();
    window.history.replaceState({}, '', `${location.pathname}?${params.toString()}`);
  }

  function refreshBoundDivs(extendedProps) {
    // start by clearing the divs
    clearBoundDiv('experiment');
    clearBoundDiv('item');
    if (extendedProps.experiment && extendedProps.experiment_title) {
      createBoundDiv('experiment', extendedProps.experiment_title, `experiments.php?mode=view&id=${extendedProps.experiment}`);
    }
    if (extendedProps.item_link && extendedProps.item_link_title) {
      createBoundDiv('item', extendedProps.item_link_title, `database.php?mode=view&id=${extendedProps.item_link}`);
    }
  }

  // create self-removable badge for selected items (in scheduler & modal)
  const createBadge = (selectInput, tomSelect, wrapper, id) => {
    const opt = selectInput.querySelector(`option[value="${id}"]`) as HTMLOptionElement;
    if (!opt) return;

    const colorCircle = document.createElement('i');
    colorCircle.classList.add('fas', 'fa-circle');
    const rawColor = opt.dataset.color;
    colorCircle.style.color = rawColor?.startsWith('#') ? rawColor : `#${rawColor || '0c58ab'}`;
    const badge = document.createElement('span');
    badge.appendChild(colorCircle);
    badge.className = 'selected-item-badge';
    const link = document.createElement('a');
    link.textContent = opt.textContent;
    link.href = `database.php?mode=view&id=${encodeURIComponent(id)}`;
    link.target = '_blank';
    link.rel = 'noopener';
    // background color for badges
    badge.style.backgroundColor = 'var(--superlight)';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.ariaLabel = i18next.t('filter-delete-warning');
    removeBtn.className = 'ml-2 close';
    const removeBtnIcon = document.createElement('i');
    removeBtnIcon.classList.add('fas', 'fa-xmark', 'fa-fw');
    removeBtn.appendChild(removeBtnIcon);

    badge.append(link, removeBtn);
    wrapper.appendChild(badge);

    // also handle keydown (enter)
    const removeBadgeHandler = e => {
      e.preventDefault();
      removeBadge(badge, tomSelect, id);
    };
    removeBtn.addEventListener('click', removeBadgeHandler);
  };

  const removeBadge = (badge, tomSelect, id) => {
    const confirmRemove = confirm(i18next.t('filter-delete-warning'));
    if (!confirmRemove) return;
    tomSelect.removeItem(id);
    badge.remove();
  };
  // list under the selected resources the days and hours during which they can be booked
  // the summaries are written by booking-hours.macro.html, and are empty for the resources that can be booked at any time
  function renderBookingHours(list: HTMLElement, resources: { name: string; summary?: string }[]): void {
    const restricted = resources.filter(resource => resource.summary);
    list.hidden = restricted.length === 0;
    list.replaceChildren(...restricted.map(resource => {
      const icon = element('i', 'fas fa-clock fa-fw mr-1');
      icon.setAttribute('aria-hidden', 'true');
      const line = element('li', 'd-flex align-items-baseline');
      line.append(icon, element('strong', 'mr-1', `${resource.name}:`), element('span', '', resource.summary));
      return line;
    }));
  }

  // BOOKING A SLOT, see scheduler-pick-items-modal.html
  const bookSlotModal = getSafeElementById('itemPickerSelectModal');
  const bookSlotForm = getSafeElementById('bookSlotForm') as HTMLFormElement;
  const bookSlotSubmit = getSafeElementById('bookSlotSubmit') as HTMLButtonElement;
  const bookSlotSelect = getSelect('bookSlotItems');
  // every resource, to filter them by category: TomSelect only keeps the options it shows
  // category is spelled out: TypeScript drops the index signature of a spread DOMStringMap
  const bookSlotOptions = Array.from(bookSlotSelect.options, option => ({ ...option.dataset, category: option.dataset.category, value: option.value, text: option.text.trim() }));
  let bookSlot: DateSelectArg | null = null;
  const bookSlotItems = new TomSelect(bookSlotSelect, {
    maxItems: null,
    hideSelected: true,
    closeAfterSelect: true,
    placeholder: i18next.t('select-resource'),
    plugins: ['no_active_items', 'no_backspace_delete'],
    render: {
      option: (data, escape) =>
        `<div class='d-flex justify-content-between'><span>${escape(data.text)}</span><small class='smallgray ml-2'>${escape(data.categoryTitle ?? '')}</small></div>`,
    },
    onChange: renderBookSlot,
  });

  // the selected resources stay, see TomSelect.clearOptions()
  const filterBookSlotOptions = (category: string): void => rebuildTomSelectOptions(bookSlotSelect, {
    options: bookSlotOptions.filter(option => !category || option.category === category),
  });
  const bookSlotCategory = getSelect('bookSlotCategory');
  bookSlotCategory.addEventListener('change', () => {
    filterBookSlotOptions(bookSlotCategory.value);
  });

  function renderBookSlot(): void {
    const selected = bookSlotItems.items.map(id => bookSlotItems.options[id]);
    const hasItems = selected.length > 0;
    getSafeElementById('bookSlotSelected').hidden = !hasItems;
    getSafeElementById('bookSlotDetails').hidden = !hasItems;

    getSafeElementById('bookSlotChips').replaceChildren(...selected.map(option => {
      const chip = element('span', 'booking-chip');
      const color = String(option.color ?? '');
      const dot = element('i', 'fas fa-circle fa-fw mr-1');
      dot.style.color = color.startsWith('#') ? color : `#${color || '0c58ab'}`;
      const link = element('a', '', option.text);
      link.href = `database.php?mode=view&id=${encodeURIComponent(option.value)}`;
      link.target = '_blank';
      link.rel = 'noopener';
      chip.append(dot, link);
      if (option.approval === '1') {
        chip.appendChild(element('small', 'ml-2', bookSlotModal.dataset.approvalLabel));
      }
      const remove = element('button', 'close ml-2', '×');
      remove.type = 'button';
      remove.setAttribute('aria-label', `${i18next.t('remove')} ${option.text}`);
      remove.addEventListener('click', () => {
        bookSlotItems.removeItem(option.value);
        if (bookSlotItems.items.length === 0) bookSlotItems.focus();
      });
      chip.appendChild(remove);
      return chip;
    }));

    renderBookingHours(getSafeElementById('bookSlotHours'), selected.map(option => ({ name: option.text, summary: option.hoursSummary })));

    const approvals = selected.filter(option => option.approval === '1').length;
    getSafeElementById('bookSlotApprovalNote').hidden = approvals === 0;
    bookSlotSubmit.hidden = !hasItems;
    bookSlotSubmit.textContent = (hasItems && approvals === selected.length ? bookSlotModal.dataset.requestLabel : bookSlotModal.dataset.bookLabel) ?? '';
  }

  // Enter in an input can click the default submit button before the submit event fires.
  // Leave keyboard activation of the button and TomSelect's own key handling intact.
  bookSlotForm.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target instanceof HTMLInputElement && !event.isComposing) {
      event.preventDefault();
    }
  });
  bookSlotForm.addEventListener('submit', event => event.preventDefault());
  on('book-slot', async (_, e: Event) => {
    e.preventDefault();
    const itemIds = [...bookSlotItems.items];
    const recurrence = getRecurrence(true);
    if (!bookSlot || itemIds.length === 0 || recurrence === false) {
      return;
    }
    const postParams = {
      start: bookSlot.startStr,
      end: bookSlot.endStr,
      title: getInput('bookSlotComment').value.trim(),
      ...(recurrence === null ? {} : { recurrence }),
    };
    // ApiC shows the error of each resource that could not be booked. The button is disabled to not book twice
    bookSlotSubmit.disabled = true;
    const results = await Promise.allSettled(itemIds.map(itemId => ApiC.post(`events/${itemId}`, postParams)));
    bookSlotSubmit.disabled = false;
    calendar.refetchEvents();
    // keep only the resources that could not be booked, to send them again after changing the series or the comment
    itemIds.forEach((itemId, index) => {
      if (results[index].status === 'fulfilled') bookSlotItems.removeItem(itemId, true);
    });
    if (bookSlotItems.items.length === 0) {
      hideModal('#itemPickerSelectModal');
    } else {
      renderBookSlot();
    }
  });
  // the selection on the calendar shows the slot while the modal is open
  $(bookSlotModal).on('hidden.bs.modal', () => calendar.unselect());

  // SCHEDULER
  const calendar = new Calendar(calendarEl, {
    schedulerLicenseKey: 'GPL-My-Project-Is-Open-Source',
    height: '70vh',
    // Determines how far forward the scroll pane is initially scrolled.
    scrollTime: '08:00:00',
    weekends: calendarEl.dataset.weekends === '1',
    plugins: [ dayGridPlugin, timeGridPlugin, interactionPlugin, listPlugin, bootstrapPlugin, timelinePlugin ],
    headerToolbar: {
      left: 'prev,next today',
      center: 'title',
      right: layout,
    },
    views: {
      timelineMonth: {
        slotLabelFormat: [
          { weekday: 'short', day: 'numeric' }, // e.g., "Tue 8" in month view
        ],
      },
    },
    initialView: initialView,
    datesSet: (info) => {
      const range =
        info.view.type === 'listWeek' ? 'listWeek' :
          info.view.type.includes('Day') ? 'day' :
            info.view.type.includes('Month') ? 'month' :
              'week';
      localStorage.setItem('persistent_schedulerRange', range);
    },
    themeSystem: 'bootstrap',
    // i18n
    // all available locales
    locales: [ caLocale, csLocale, deLocale, enLocale, esLocale, frLocale, itLocale, idLocale, jaLocale, koLocale, nlLocale, plLocale, ptLocale, ptbrLocale, ruLocale, skLocale, slLocale, zhcnLocale ],
    // selected locale
    locale: calendarEl.dataset.lang,
    // allow selection of range
    selectable: true,
    // draw an event while selecting
    selectMirror: true,
    editable: true,
    // allow "more" link when too many events
    dayMaxEventRows: true,
    // set the date loaded
    initialDate: selectedDate,
    // display a line for the time of now
    nowIndicator: true,
    // load the events as JSON
    eventSources: [
      {
        url: buildEventSourcesUrl(),
      },
    ],
    // first day is monday
    firstDay: 1,
    // remove possibility to book whole day, might add it later
    allDaySlot: false,
    // background color before event validation
    eventBackgroundColor: 'var(--chrome-bg)',
    // user can see events as disabled if they don't have booking permissions. See #5930
    eventClassNames: (info) => {
      const canBook = Number(info.event.extendedProps.canbook);
      const eventOwnerId = Number(info.event.extendedProps.userid);
      const classNames = ['scheduler-event-colored'];
      if (Number(info.event.extendedProps.approval_status) === BookingApprovalStatus.Pending) {
        classNames.push('scheduler-event-pending');
      }
      if (canBook === 0 && currentUserId !== eventOwnerId && Number(info.event.extendedProps.canapprove) !== 1) {
        classNames.push('calendar-event-disabled');
      }
      return classNames;
    },
    // apply the category color to the scheduler event style
    eventDidMount: (info) => {
      const eventColor = info.event.backgroundColor || info.event.borderColor || '#0c58ab';
      info.el.style.setProperty('--scheduler-event-color', eventColor);
    },
    // Pending approval cannot be moved by drag and drop.
    eventAllow: (info, event) => Number(event.extendedProps.canbook) === 1
      && Number(event.extendedProps.approval_status) === BookingApprovalStatus.NoApproval,
    // selection
    // a new slot: choose the resources to book on it
    select: function(info): void {
      bookSlot = info;
      bookSlotForm.reset();
      filterBookSlotOptions('');
      // start with the resources selected on the page
      const pageItems = (document.getElementById('itemSelect') as HTMLSelectElement & { tomselect?: TomSelect }).tomselect?.items ?? [];
      bookSlotItems.clear(true);
      bookSlotItems.setValue(pageItems, true);
      renderBookSlot();
      configureRecurrenceFields(info.start);
      getSafeElementById('bookSlotTime').textContent = formatSlot(info.start, info.end);
      $(bookSlotModal).one('shown.bs.modal', () => {
        if (bookSlotItems.items.length > 0) {
          bookSlotSubmit.focus();
        } else {
          bookSlotItems.focus();
        }
      });
      showModal('#itemPickerSelectModal');
    },
    // on click activate modal window
    eventClick: function(info): void {
      const canBook = Number(info.event.extendedProps.canbook);
      const eventOwnerId = Number(info.event.extendedProps.userid);
      const isPending = Number(info.event.extendedProps.approval_status) === BookingApprovalStatus.Pending;
      if (isPending || (canBook === 0 && currentUserId !== eventOwnerId)) {
        return;
      }
      setSchedulerMode('view');
      showModalAndFocusFirstInput('#eventModal');

      // Show the booked resource and booker directly in the modal header
      const modalLabel = document.getElementById('eventModalLabel')!;
      const resourceTitle = info.event.extendedProps.item_title || i18next.t('Event');
      const categoryTitle = info.event.extendedProps.items_category_title || '';
      const booker = info.event.extendedProps.fullname || '';
      const bookedBy = booker ? (modalLabel.dataset.bookedBy ?? '%s').replace('%s', booker) : '';
      document.getElementById('eventModalResourceTitle')!.textContent = resourceTitle;
      document.getElementById('eventModalResourceMeta')!.textContent = [categoryTitle, bookedBy].filter(Boolean).join(' · ');
      const requiresBookingApproval = Number(info.event.extendedProps.approval_status) !== BookingApprovalStatus.NoApproval;
      document.getElementById('eventModalApprovalHelp')!.classList.toggle('d-none', !requiresBookingApproval);

      // Preselect the resource currently reserved by this event
      const itemId = String(info.event.extendedProps.items_id);
      if (!eventResourceSelect.options[itemId]) {
        eventResourceSelect.addOption({ value: itemId, text: resourceTitle });
      }
      eventResourceSelect.setValue(itemId, true);
      if (requiresBookingApproval) {
        eventResourceSelect.disable();
      } else {
        eventResourceSelect.enable();
      }
      changeEventResourceBtn.dataset.id = info.event.id;
      changeEventResourceBtn.dataset.itemId = itemId;
      changeEventResourceBtn.disabled = true;
      changeEventResourceBtn.classList.toggle('d-none', requiresBookingApproval);
      viewBookedResource.href = `database.php?mode=view&id=${itemId}`;

      // set the event id on the various elements
      document.querySelectorAll('[data-action="scheduler-bind-entity"]').forEach((btn: HTMLButtonElement) => btn.dataset.id = info.event.id);
      document.querySelectorAll('[data-action="scheduler-rm-bind"]').forEach((btn: HTMLButtonElement) => btn.dataset.eventid = info.event.id);
      document.querySelectorAll('[data-action="cancel-event"], [data-action="cancel-event-with-message"]')
        .forEach((btn: HTMLButtonElement) => btn.dataset.id = info.event.id);

      // title
      const title = document.getElementById('title') as HTMLInputElement;
      title.value = info.event.extendedProps.title_only;
      // set the event id on the title
      title.dataset.eventid = info.event.id;

      // start and end inputs values
      startInput.valueAsNumber = toDateTimeInputValueNumber(info.event.start);
      endInput.valueAsNumber = toDateTimeInputValueNumber(info.event.end);
      startInput.defaultValue = startInput.value;
      endInput.defaultValue = endInput.value;
      startInput.disabled = requiresBookingApproval;
      endInput.disabled = requiresBookingApproval;
      // also adjust the event id so the change listener will send a correct query
      startInput.dataset.eventid = info.event.id;
      endInput.dataset.eventid = info.event.id;
      refreshBoundDivs(info.event.extendedProps);

      // The event modal is reused, so reset recurrence visibility and scope selection on every open
      const isRecurring = Boolean(info.event.extendedProps.recurrence_id);
      document.getElementById('eventResourceRecurrenceHelp')?.classList.toggle('d-none', !isRecurring || requiresBookingApproval);
      const viewRecurrence = document.getElementById('viewRecurrence')!;
      const viewRecurrenceText = document.getElementById('viewRecurrenceText')!;
      viewRecurrence.classList.toggle('d-none', !isRecurring);
      viewRecurrenceText.textContent = '';
      if (isRecurring) {
        const recurrence = info.event.extendedProps.recurrence_rule as Recurrence;
        if (recurrence) {
          viewRecurrenceText.textContent = getRecurrenceDescription(recurrence, calendarEl.dataset.lang || 'en');
        }
      }
      document.getElementById('editRecurrenceScope')?.classList.toggle('d-none', !isRecurring);
      document.getElementById('deleteRecurrenceScope')?.classList.toggle('d-none', !isRecurring);
      (document.getElementById('editScopeEvent') as HTMLInputElement).checked = true;
      (document.getElementById('deleteScopeEvent') as HTMLInputElement).checked = true;

      // cancel block: show if event is cancellable OR user is Admin)
      const bookIsCancellable = Number(info.event.extendedProps.book_is_cancellable);
      const isCancellable = isAdmin || bookIsCancellable === 1;
      const deleteBtn = document.getElementById('deleteEventBtn');
      if (deleteBtn) {
        deleteBtn.classList.toggle('d-none', !isCancellable);
      }
      // add owner ids as target for cancel message
      ['targetCancelEventUsers', 'targetCancelEventUsersRange'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
          el.dataset.targetid = info.event.extendedProps.items_id;
        }
      });
    },
    // on mouse enter add shadow and show title
    eventMouseEnter: function(info): void {
      info.el.classList.add('calendar-event-hover');
      info.el.title = info.event.title;
    },
    // remove the box shadow when mouse leaves
    eventMouseLeave: function(info): void {
      info.el.classList.remove('calendar-event-hover');
    },
    // a drop means we change start date/time
    eventDrop: handleEventDateChange,
    // a resize means we change end date/time
    eventResize: handleEventDateChange,
  });

  initTomSelect();

  // only try to render if we actually have some bookable items
  if (calendarEl.dataset.render === 'true') {
    calendar.render();
    calendar.updateSize();
  }
  schedulerCalendar = calendar;

  on('cancel-event', (el: HTMLElement) => {
    const scope = (document.querySelector('input[name="deleteRecurrenceScope"]:checked') as HTMLInputElement).value;
    const endpoint = scope === 'event'
      ? `event/${el.dataset.id}`
      : `event/${el.dataset.id}/recurrences${scope === 'future' ? '?recursive=1' : ''}`;
    ApiC.delete(endpoint).then(() => calendar.refetchEvents()).catch();
  });

  on('cancel-event-with-message', (el: HTMLElement) => {
    const target = document.querySelector('input[name="targetCancelEvent"]:checked') as HTMLInputElement;
    const msg = (document.getElementById('cancelEventTextarea') as HTMLTextAreaElement).value;
    const payload: CancelNotificationPayload = {
      action: Action.Create,
      msg: msg,
      target: target.value,
      targetid: parseInt(target.dataset.targetid, 10),
    };
    if (target.value === 'bookable_item_range') {
      payload.range_direction = (document.getElementById('cancelEventRangeDirection') as HTMLSelectElement).value;
      payload.range_value = parseInt((document.getElementById('cancelEventRangeValue') as HTMLInputElement).value, 10);
      payload.range_unit = (document.getElementById('cancelEventRangeUnit') as HTMLSelectElement).value;
    }
    payload.notifOnSaved = 0;
    // Delete inside the notification request so a failed cancellation cannot still send cancellation notifications
    payload.cancel_event = true;
    ApiC.post(`event/${el.dataset.id}/notifications`, payload)
      .then(() => calendar.refetchEvents())
      .then(() => notify.success());
  });

  on('edit-event', async (_, e: Event) => {
    e.preventDefault();
    const form = document.getElementById('editEventForm') as HTMLFormElement;
    const params = collectForm(form);
    const scope = String(params['scope'] ?? 'event');
    delete params['scope'];
    const eventId = startInput.dataset.eventid;
    if (!eventId) {
      notify.error('form-validation-error');
      return;
    }
    // A comment edit must still work if booking hours have changed since the reservation.
    const reschedule = !startInput.disabled && (startInput.value !== startInput.defaultValue || endInput.value !== endInput.defaultValue);
    if (reschedule) {
      const startVal = startInput.valueAsNumber;
      const endVal = endInput.valueAsNumber;

      if (isNaN(startVal) || isNaN(endVal)) {
        notify.error('Invalid date values.');
        return;
      }
      // Validate start < end
      if (endVal < startVal) {
        notify.error(`End time ${endInput.value} cannot be inferior to start time ${startInput.value}.`);
        return;
      }
      // Convert to Luxon DateTime
      const startDt = DateTime.fromISO(startInput.value, { zone: 'system' });
      const endDt = DateTime.fromISO(endInput.value, { zone: 'system' });
      if (!startDt.isValid || !endDt.isValid) {
        notify.error('invalid-info');
        return;
      }
      // convert both inputs to proper ISO with timezone. also suppress milliseconds for cleaner payload
      params['start'] = startDt.toISO({ suppressMilliseconds: true });
      params['end'] = endDt.toISO({ suppressMilliseconds: true });
    }
    params['target'] = reschedule ? 'datetime' : 'title';
    const endpoint = scope === 'event'
      ? `event/${eventId}`
      : `event/${eventId}/recurrences${scope === 'future' ? '?future=1' : ''}`;
    try {
      await ApiC.patch(endpoint, params);
      calendar.refetchEvents();
      $('#eventModal').modal('hide');
    } catch (err) {
      notify.error(err);
    }
  });

  on('change-event-resource', async (el: HTMLElement) => {
    const eventId = el.dataset.id;
    const itemId = Number(eventResourceSelect.getValue());
    if (!eventId || !Number.isInteger(itemId) || itemId < 1) {
      notify.error('form-validation-error');
      return;
    }
    try {
      await ApiC.patch(`event/${eventId}`, { target: 'item', id: itemId });
      calendar.refetchEvents();
      $('#eventModal').modal('hide');
      notify.success();
    } catch (err) {
      notify.error(err);
    }
  });

  on('scheduler-bind-entity', (el: HTMLElement) => {
    const inputEl = el.parentNode.parentNode.querySelector('input') as HTMLInputElement;
    const entityid = parseInt((inputEl.value as string), 10);
    if (entityid > 0) {
      ApiC.patch(`event/${el.dataset.id}`, {target: el.dataset.type, id: entityid}).then(res => res.json()).then(json => {
        calendar.refetchEvents();
        refreshBoundDivs(json);
        inputEl.value = '';
      });
    }
  });

  on('scheduler-rm-bind', (el: HTMLElement) => {
    const bindType = el.dataset.type;
    ApiC.patch(`event/${el.dataset.eventid}`, {'target': bindType, 'id': null}).then(() => {
      clearBoundDiv(bindType as 'experiment' | 'item');
      // clear the inputs
      document.querySelectorAll('.bindInput').forEach((input:HTMLInputElement) => input.value = '');
      calendar.refetchEvents();
    });
  });

  on('filter-owner', () => reloadCalendarEvents());

  on('export-scheduler', () => {
    const from = (document.getElementById('schedulerDateFrom') as HTMLInputElement).value;
    const to = (document.getElementById('schedulerDateTo') as HTMLInputElement).value;
    const currentParams = new URLSearchParams(window.location.search);
    // make an export based on the scheduler's current filters
    const exportUrl = new URL('make.php', window.location.origin);
    exportUrl.searchParams.set('format', 'schedulerReport');
    exportUrl.searchParams.set('start', from);
    exportUrl.searchParams.set('end', to);
    // append item filters
    const items = currentParams.getAll('items[]');
    items.forEach(id => exportUrl.searchParams.append('items[]', id));
    // append category if present
    const category = currentParams.get('category');
    if (category && category !== 'all') {
      exportUrl.searchParams.set('category', category);
    }
    // append owner if present
    const owner = currentParams.get('eventOwner');
    if (owner && owner !== 'all') {
      exportUrl.searchParams.set('eventOwner', owner);
    }
    window.location.href = exportUrl.toString();
  });

  // Filters & repopulates the item TomSelect dropdown with options that match the selected category
  function filterOptionsByCategory(
    selectEl: HTMLSelectElement & { tomselect?: TomSelect },
    category: string,
  ): void {
    rebuildTomSelectOptions(selectEl, {
      filter: (option) => !category || option.dataset.category === category,
    });
  }

  async function handleEventDateChange(info): Promise<void> {
    try {
      if (!info.event.start || !info.event.end) {
        info.revert();
        return;
      }
      const startIso = DateTime.fromJSDate(info.event.start, { zone: 'system' }).toISO({ suppressMilliseconds: true });
      const endIso = DateTime.fromJSDate(info.event.end, { zone: 'system' }).toISO({ suppressMilliseconds: true });
      // Drag and resize intentionally omit scope so only the moved occurrence is updated
      await ApiC.patch(`event/${info.event.id}`, {target: 'datetime', start: startIso, end: endIso});
    } catch (err) {
      console.error(err);
      info.revert();
    }
  }

  function initTomSelect(): void {
    const itemSelect = document.getElementById('itemSelect') as HTMLSelectElement;

    const urlParams = new URLSearchParams(window.location.search);
    const selectedItems = urlParams.getAll('items[]');

    const itemTs = new TomSelect(itemSelect, {
      maxItems: null,
      plugins: ['clear_button', 'no_active_items', 'remove_button', 'no_backspace_delete'],
      controlInput: '#itemSelectInput',
      dropdownParent: '#itemSelectWrapper',
      onChange: (selectedItems: string[]) => {
        lockScopeButtons(selectedItems);
        const container = document.getElementById('selectedItemsContainer')!;
        const display = document.getElementById('selectedItemsDisplay')!;
        display.innerHTML = '';

        const url = new URL(window.location.href);
        url.searchParams.delete('items[]');
        params.delete('items[]');

        if (selectedItems.length === 0) {
          // not hidden attribute because we play with the wrap
          container.classList.add('d-none');
          window.history.replaceState({}, '', url.toString());
          reloadCalendarEvents();
          return;
        }
        container.classList.remove('d-none');

        selectedItems.forEach(id => {
          createBadge(itemSelect, itemTs, display, id);
        });
        renderBookingHours(document.getElementById('selectedItemsHours'), selectedItems.map(id => {
          const option = itemSelect.querySelector<HTMLOptionElement>(`option[value="${id}"]`);
          return { name: option?.textContent.trim() ?? '', summary: option?.dataset.hoursSummary };
        }));

        window.history.replaceState({}, '', url.toString());
        reloadCalendarEvents();
      },
    });

    if (categorySelect.value) {
      filterOptionsByCategory(itemSelect, categorySelect.value);
    }

    if (selectedItems.length > 0) {
      itemTs.setValue(selectedItems);
      lockScopeButtons(selectedItems);
    }

    categorySelect.addEventListener('change', () => {
      const selectedCategory = categorySelect.value;
      filterOptionsByCategory(itemSelect, selectedCategory);
      reloadCalendarEvents();
    });

    if (selectedItems.length > 0) {
      reloadCalendarEvents();
    }
  }
}

// The API returns one event per occurrence; approvals already apply to the whole recurrence.
const bookingGrids: Partial<Record<'my' | 'pending', GridApi<BookingRequestRow>>> = {};
const bookingLocale = i18next.language.replace('_', '-');
const formatBookingDuration = (start: DateTime, end: DateTime): string => {
  const minutes = Math.max(0, Math.round(end.diff(start, 'minutes').minutes));
  return ([
    ['day', Math.floor(minutes / 1440)],
    ['hour', Math.floor((minutes % 1440) / 60)],
    ['minute', minutes % 60],
  ] as const)
    .filter(([, value]) => value > 0)
    .map(([unit, value]) => new Intl.NumberFormat(bookingLocale, { style: 'unit', unit, unitDisplay: 'narrow' }).format(value))
    .join(' ') || new Intl.NumberFormat(bookingLocale, { style: 'unit', unit: 'minute', unitDisplay: 'narrow' }).format(0);
};

function renderBookingSchedule(booking: BookingRequestRow): HTMLElement {
  const start = DateTime.fromSQL(booking.start).setLocale(bookingLocale);
  const end = DateTime.fromSQL(booking.end).setLocale(bookingLocale);
  const dateLabel = start.toLocaleString({ weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });
  const startLabel = `${dateLabel.charAt(0).toLocaleUpperCase(bookingLocale)}${dateLabel.slice(1)}, ${start.toFormat('HH:mm')}`;
  const endLabel = end.hasSame(start, 'day') ? end.toFormat('HH:mm') : end.toLocaleString(DateTime.DATETIME_MED);
  const container = element('div', 'd-flex flex-column justify-content-center h-100');
  container.style.lineHeight = '1.5';
  const slot = element('div');
  slot.append(element('strong', 'mr-2', `${startLabel} - ${endLabel}`),
    element('span', 'smallgray', `(${formatBookingDuration(start, end)})`));
  container.append(slot, element('div', 'smallgray', toRelative(booking.start, bookingLocale)));
  if (booking.recurrence_id) {
    const summary = getBookingRecurrenceSummary(booking.occurrences, booking.recurrence_frequency, booking.recurrence_interval, bookingLocale);
    container.appendChild(element('div', 'smallgray', `${i18next.t('booking-recurring')} · ${summary}`));
    if (booking.recurrence_rule?.weekdays?.length) {
      const monday = DateTime.fromISO('2026-09-14').setLocale(bookingLocale);
      const weekdays = booking.recurrence_rule.weekdays.map(day => monday.plus({ days: day - 1 }).toFormat('ccc'));
      container.appendChild(element('div', 'smallgray', i18next.t('booking-on-weekdays', { days: new Intl.ListFormat(bookingLocale, { type: 'conjunction' }).format(weekdays) })));
    }
    const last = DateTime.fromSQL(booking.lastStart).setLocale(bookingLocale);
    container.appendChild(element('div', 'smallgray', i18next.t('booking-last-occurrence', { date: last.toLocaleString(DateTime.DATETIME_MED) })));
  }
  return container;
}

function renderBookingActions(booking: BookingRequestRow, kind: 'my' | 'pending'): HTMLElement {
  const actions = element('div', 'd-flex align-items-center pt-2');
  if (kind === 'pending' && Number(booking.canapprove) === 1) {
    for (const [action, style] of [['approve', 'btn-primary'], ['reject', 'btn-danger-ghost']]) {
      const button = element('button', `btn btn-sm mr-2 ${style}`, i18next.t(action));
      button.type = 'button';
      button.dataset.action = `booking-${action}`;
      button.dataset.eventid = String(booking.id);
      actions.appendChild(button);
    }
  } else if (kind === 'my' && Number(booking.approval_status) === BookingApprovalStatus.Pending) {
    const cancel = element('button', 'btn btn-sm btn-danger-ghost', i18next.t('cancel'));
    cancel.type = 'button';
    cancel.dataset.action = 'booking-cancel-request';
    cancel.dataset.eventid = String(booking.id);
    cancel.dataset.recurring = booking.recurrence_id ? '1' : '0';
    actions.appendChild(cancel);
  }
  return actions;
}

async function loadBookingRequests(kind: 'my' | 'pending'): Promise<void> {
  const list = document.getElementById(kind === 'my' ? 'bookingRequestsMyList' : 'bookingRequestsPendingList')!;
  if (!bookingGrids[kind]) list.textContent = i18next.t('loading');
  try {
    // Fetch the full recurrence, so both its count and its first occurrence are correct.
    const query = kind === 'my'
      ? `events?approval_status=${[BookingApprovalStatus.Pending, BookingApprovalStatus.Approved, BookingApprovalStatus.Rejected].join(',')}&userid=${currentUserId}`
      : `events?approval_status=${BookingApprovalStatus.Pending}&approver=${currentUserId}`;
    const bookings = await ApiC.getJson<BookingRequest[]>(query);
    const groups = new Map<string, BookingRequestRow>();
    for (const booking of bookings) {
      const key = booking.recurrence_id ?? `event:${booking.id}`;
      const row = groups.get(key);
      if (!row) {
        groups.set(key, { ...booking, occurrences: 1, lastStart: booking.start });
      } else {
        row.occurrences++;
        if (booking.start > row.lastStart) row.lastStart = booking.start;
        // by default, display by the last updated event
        const modifiedAt = row.modified_at > booking.modified_at ? row.modified_at : booking.modified_at;
        if (booking.start < row.start) Object.assign(row, booking, { occurrences: row.occurrences, lastStart: row.lastStart });
        row.modified_at = modifiedAt;
      }
    }
    const rows = Array.from(groups.values()).sort((a, b) => b.modified_at.localeCompare(a.modified_at));
    if (bookingGrids[kind]) {
      bookingGrids[kind]!.setGridOption('rowData', rows);
      return;
    }
    list.replaceChildren();
    list.className = getAgGridTheme();
    // i18n key and badge colors (background, text, border) for each status
    const statusNames: Record<BookingApprovalStatus, string> = {
      [BookingApprovalStatus.NoApproval]: 'approved',
      [BookingApprovalStatus.Pending]: 'pending-approval',
      [BookingApprovalStatus.Approved]: 'approved',
      [BookingApprovalStatus.Rejected]: 'rejected',
    };
    const dangerColors = ['lightred', 'darkred', 'dangerred'];
    const statusColors: Record<BookingApprovalStatus, string[]> = {
      [BookingApprovalStatus.NoApproval]: ['primary', 'primary-fg', 'primary'],
      [BookingApprovalStatus.Pending]: ['lightgold', 'darkgold', 'gold'],
      [BookingApprovalStatus.Approved]: ['primary', 'primary-fg', 'primary'],
      [BookingApprovalStatus.Rejected]: dangerColors,
    };
    const columnDefs: ColDef<BookingRequestRow>[] = [
      { field: 'item_title', headerName: i18next.t('item'), flex: 1, minWidth: 160,
        cellRenderer: ({ data }: ICellRendererParams<BookingRequestRow>) => {
          if (!data) return '';
          // return a node, not a string: AG Grid would render a string as HTML
          if (kind !== 'my' || Number(data.approval_status) !== BookingApprovalStatus.Rejected || !data.approval_comment) return element('span', '', data.item_title);
          const container = element('div', 'd-flex flex-column justify-content-center h-100');
          container.style.lineHeight = '1.5';
          container.appendChild(element('div', 'text-truncate', data.item_title));
          const reason = element('div', 'smallgray text-truncate', `${i18next.t('reason')}: ${data.approval_comment}`);
          reason.title = data.approval_comment;
          container.appendChild(reason);
          return container;
        } },
      { field: 'title_only', headerName: i18next.t('comment'), flex: 1, minWidth: 180, wrapText: true, autoHeight: true,
        cellRenderer: ({ data }: ICellRendererParams<BookingRequestRow>) => {
          if (!data) return '';
          const comment = element('div', 'text-break py-1', data.title_only);
          comment.style.lineHeight = '1.5';
          return comment;
        } },
      { field: 'start', headerName: i18next.t('booking-when'), flex: 2, minWidth: 350,
        cellRenderer: ({ data }: ICellRendererParams<BookingRequestRow>) => data ? renderBookingSchedule(data) : '' },
      { field: 'approval_status', headerName: i18next.t('status'), width: 155,
        cellRenderer: ({ data }: ICellRendererParams<BookingRequestRow>) => {
          if (!data) return '';
          const status = Number(data.approval_status) as BookingApprovalStatus;
          const overdue = status === BookingApprovalStatus.Pending && DateTime.fromSQL(data.start).toMillis() < DateTime.now().toMillis();
          const colors = overdue ? dangerColors : (statusColors[status] ?? dangerColors);
          const badge = element('span', 'badge p-2', overdue
            ? i18next.t('overdue')
            : i18next.t(statusNames[status] ?? 'rejected'));
          badge.style.backgroundColor = `var(--${colors[0]})`;
          badge.style.color = `var(--${colors[1]})`;
          badge.style.border = `1px solid var(--${colors[2]})`;
          const wrapper = element('div', 'd-flex align-items-center pt-2');
          wrapper.appendChild(badge);
          return wrapper;
        } },
      { colId: 'actions', headerName: i18next.t('action'), width: kind === 'pending' ? 195 : 175, sortable: false, filter: false,
        cellRenderer: ({ data }: ICellRendererParams<BookingRequestRow>) => data ? renderBookingActions(data, kind) : '' },
    ];
    if (kind === 'pending') {
      columnDefs.splice(1, 0, { field: 'fullname', headerName: i18next.t('requested-by'), flex: 1, minWidth: 150 });
    }
    bookingGrids[kind] = createGrid<BookingRequestRow>(list, {
      theme: 'legacy',
      columnDefs,
      rowData: rows,
      getRowId: params => params.data.recurrence_id ?? `event:${params.data.id}`,
      domLayout: 'autoHeight',
      getRowHeight: params => params.data?.recurrence_id ? (params.data.recurrence_rule?.weekdays?.length ? 132 : 112) : 76,
      defaultColDef: { sortable: true, resizable: true, filter: true },
      overlayNoRowsTemplate: i18next.t('booking-no-requests'),
    });
  } catch {
    if (!bookingGrids[kind]) list.textContent = i18next.t('error-booking-requests-load');
    // ApiC already displays the API error; avoid a duplicate notification.
  }
}

// The standard Tab helper handles content visibility and URL state.
// Fetch only the active list and resize FullCalendar when returning to it.
document.querySelectorAll<HTMLButtonElement>('.tabbed-menu [data-tabtarget]').forEach(tab => {
  tab.addEventListener('click', () => {
    const target = Number(tab.dataset.tabtarget);
    if (target === 1) {
      window.requestAnimationFrame(() => schedulerCalendar?.updateSize());
    } else if (target === 2 || target === 3) {
      void loadBookingRequests(target === 2 ? 'my' : 'pending');
    }
  });
});
const initialTab = new URLSearchParams(window.location.search).get('tab');
if (initialTab === '2' || initialTab === '3') {
  void loadBookingRequests(initialTab === '2' ? 'my' : 'pending');
}

async function decideBooking(el: HTMLElement, decision: 'approved' | 'rejected', comment?: string): Promise<void> {
  try {
    await ApiC.patch(`event/${el.dataset.eventid}`, { action: Action.Update, target: 'approval', decision, comment });
    $('#eventModal').modal('hide');
    schedulerCalendar?.refetchEvents();
    void loadBookingRequests('pending');
  } catch {
    // ApiC already notifies the user.
  }
}

on('booking-cancel-request', async (el: HTMLElement) => {
  if (!window.confirm(i18next.t('booking-cancel-confirm'))) return;
  // a pending recurring request is cancelled as a whole, like it is approved or rejected as a whole
  const endpoint = el.dataset.recurring === '1'
    ? `event/${el.dataset.eventid}/recurrences?recursive=1`
    : `event/${el.dataset.eventid}`;
  try {
    await ApiC.delete(endpoint);
    schedulerCalendar?.refetchEvents();
    void loadBookingRequests('my');
  } catch {
    // ApiC already notifies the user.
  }
});

on('booking-approve', (el: HTMLElement) => decideBooking(el, 'approved'));
on('booking-reject', (el: HTMLElement) => {
  const reason = window.prompt(i18next.t('booking-rejection-reason'));
  if (reason !== null) return decideBooking(el, 'rejected', reason);
});
