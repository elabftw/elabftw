/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import i18next from './i18n';
import { ApiC } from './api';
import { EntityType, Model } from './interfaces';
import type { Entity } from './interfaces';
import { TomSelect } from './misc';
import type { TomSelectElement } from './misc';

// a category or a status as returned by the API
interface CatStat {
  id: number;
  title: string;
  color: string;
  is_current_team: number;
}

type CatStatOption = {
  value: string;
  text: string;
  color: string;
};

type CatStatTarget = 'category' | 'status';

// show the color of a category or status next to its name
export const renderCatStatOption = (
  data: Record<string, unknown>,
  escape: (value: string) => string,
): string => {
  const rawColor = String(data['color'] ?? '');
  const color = /^[a-f0-9]{6}$/i.test(rawColor) ? rawColor : 'bdbdbd';
  return `<div><span class="round-spot mr-1" style="background-color: #${color}"></span>${escape(String(data['text'] ?? ''))}</div>`;
};

function getEndpoint(target: CatStatTarget, entityType: EntityType): string {
  const isExperimentLike = entityType === EntityType.Experiment || entityType === EntityType.Template;
  const endpoints: Record<CatStatTarget, string> = isExperimentLike
    ? { category: 'experiments_categories', status: 'experiments_status' }
    : { category: 'resources_categories', status: 'items_status' };
  return `${Model.Team}/current/${endpoints[target]}`;
}

async function getOptions(endpoint: string): Promise<CatStatOption[]> {
  const json = await ApiC.getJson(`${endpoint}?limit=9000`) as CatStat[];
  // the empty value is sent as is and the backend stores it as NULL
  const notSet: CatStatOption = { value: '', text: i18next.t('not-set'), color: 'bdbdbd' };
  return [notSet, ...Array.from(json)
    // only the ones from the team the user is currently in can be applied
    .filter(catStat => catStat.is_current_team === 1)
    .map(catStat => ({ value: String(catStat.id), text: catStat.title, color: catStat.color }))];
}

// update category or status, returns the color as string
// the string is separated with | with the id first so we can use it in data-id of the element
export async function updateCatStat(target: string, entity: Entity, value: string): Promise<string> {
  const params = {};
  params[target] = value;
  const newEntity = await ApiC.patch(`${entity.type}/${entity.id}`, params).then(resp => resp.json());
  if (target === 'category') {
    return `${value}|${newEntity.category_color ?? 'bdbdbd'}|${newEntity.category_color_fg ?? 'ffffff'}`;
  }
  return `${value}|${newEntity.status_color ?? 'bdbdbd'}`;
}

// same for category and status: the button carries the colors as css variables, the template decides how they are used
function updateButton(btn: HTMLElement, savedValue: string, text: string): void {
  const [id, bg, fg] = savedValue.split('|');
  btn.dataset.id = id;
  btn.style.setProperty('--bg', `#${bg}`);
  if (fg) {
    btn.style.setProperty('--fg', `#${fg}`);
  }
  const title = btn.querySelector<HTMLElement>('[data-catstat-title]');
  if (title) {
    title.textContent = text;
  }
}

function getPicker(btn: HTMLElement): TomSelect | undefined {
  return btn.parentElement?.querySelector<TomSelectElement>('select')?.tomselect;
}

// create a new category or status in the current team and return it as an option
async function createCatStat(endpoint: string, title: string): Promise<CatStatOption> {
  const id = await ApiC.post2location(endpoint, { name: title });
  // the color is picked by the server
  const catStat = await ApiC.getJson(`${endpoint}/${id}`) as CatStat;
  return { value: String(catStat.id), text: catStat.title, color: catStat.color };
}

// the option shown when what is typed matches nothing: grayed out if the team doesn't allow users to create them
function renderCreateOption(target: CatStatTarget, canCreate: boolean) {
  return (data: Record<string, unknown>, escape: (value: string) => string): string => {
    // quotes are added here because they cannot be in the translated string, see ts-lang.ts.twig
    const label = escape(i18next.t(`create-new-${target}`, {
      name: `"${String(data['input'] ?? '')}"`,
      interpolation: { escapeValue: false },
    }));
    const icon = '<i class="fas fa-plus ml-auto pl-2" aria-hidden="true"></i>';
    if (canCreate) {
      return `<div class="create d-flex align-items-center">${label}${icon}</div>`;
    }
    // tom-select reads this field after rendering: the option is then neither selectable nor reachable with the keyboard
    data['disabled'] = true;
    const reason = escape(i18next.t('disabled-for-non-admin'));
    return `<div class="catstat-create-disabled d-flex align-items-center" aria-disabled="true" title="${reason}">${label}${icon}</div>`;
  };
}

// the options are fetched once per button, and kept between pickers
const optionsCache = new WeakMap<HTMLElement, Promise<CatStatOption[]>>();

function getCachedOptions(btn: HTMLElement, endpoint: string): Promise<CatStatOption[]> {
  if (!optionsCache.has(btn)) {
    const promise = getOptions(endpoint);
    // try again on next click if it failed
    promise.catch(() => optionsCache.delete(btn));
    optionsCache.set(btn, promise);
  }
  return optionsCache.get(btn);
}

async function saveCatStat(btn: HTMLElement, entity: Entity, value: string, text: string): Promise<void> {
  const target = btn.dataset.target as CatStatTarget;
  if (value === (btn.dataset.id ?? '')) {
    return;
  }
  const saved = await updateCatStat(target, entity, value);
  updateButton(btn, saved, text);
}

// create the category or status, add it to the list and apply it to the entry
async function createAndSave(btn: HTMLElement, entity: Entity, endpoint: string, title: string): Promise<void> {
  const option = await createCatStat(endpoint, title);
  (await getCachedOptions(btn, endpoint)).push(option);
  return saveCatStat(btn, entity, option.value, option.text);
}

// the tom-select only lives while its dropdown is open: it is destroyed on close, so nothing is left behind
// that could open it again or keep the focus (tom-select ignores blur events when the window has no focus)
async function createPicker(btn: HTMLElement, entity: Entity): Promise<TomSelect> {
  const target = btn.dataset.target as CatStatTarget;
  const endpoint = getEndpoint(target, entity.type);
  const canCreate = btn.dataset.canCreate === '1';
  const options = await getCachedOptions(btn, endpoint);
  const select = document.createElement('select') as TomSelectElement;
  select.setAttribute('aria-label', i18next.t(target));
  btn.after(select);
  const current = btn.dataset.id ?? '';

  const ts = new TomSelect(select, {
    options,
    items: options.some(opt => opt.value === current) ? [current] : [],
    allowEmptyOption: true,
    closeAfterSelect: true,
    maxOptions: null,
    placeholder: i18next.t('search'),
    plugins: ['dropdown_input'],
    render: {
      option: renderCatStatOption,
      item: renderCatStatOption,
      option_create: renderCreateOption(target, canCreate),
    },
    // offer to create one only when nothing has exactly this name already
    // returning false adds no option to the picker, as it is destroyed when closing, which tom-select does next
    create: (input: string): boolean => {
      if (canCreate) {
        // errors are already shown to the user by the api client
        createAndSave(btn, entity, endpoint, input.trim()).catch(() => {});
      }
      return false;
    },
    createFilter: (input: string): boolean => {
      const title = input.trim().toLowerCase();
      return title.length > 0 && !Object.values(ts.options).some(opt => String(opt.text).toLowerCase() === title);
    },
    onChange: (rawValue: string | number) => {
      const value = String(rawValue);
      // errors are already shown to the user by the api client, and the button is left as it was
      saveCatStat(btn, entity, value, ts.options[value]?.text ?? '').catch(() => {});
    },
  });
  // keyboard users get the focus back on the button, see dropdown_close below
  let closedWithKeyboard = false;
  ts.control_input.addEventListener('keydown', (event: KeyboardEvent) => {
    closedWithKeyboard = event.key === 'Enter' || event.key === 'Escape';
  });
  ts.dropdown.addEventListener('mousedown', () => closedWithKeyboard = false);
  ts.on('dropdown_open', () => btn.setAttribute('aria-expanded', 'true'));
  ts.on('dropdown_close', () => {
    btn.setAttribute('aria-expanded', 'false');
    // the focus must not stay in the search input, which is about to be removed
    // when clicking elsewhere, it is already where the user clicked
    const active = document.activeElement;
    if (active instanceof HTMLElement && ts.dropdown.contains(active)) {
      // with the mouse, leave nothing focused, like any click on a non-focusable part of the page
      // moving the focus to the button made the next click elsewhere in headless browsers lose it
      if (closedWithKeyboard) {
        btn.focus();
      } else {
        active.blur();
      }
    }
    // let tom-select finish handling the event that closed it before removing it
    setTimeout(() => {
      ts.destroy();
      select.remove();
    }, 0);
  });
  appendManageLink(ts, btn, target, canCreate);
  return ts;
}

// link to the page listing all categories or status of the team, at the bottom of the dropdown
function appendManageLink(ts: TomSelect, btn: HTMLElement, target: CatStatTarget, canManage: boolean): void {
  const url = btn.dataset.manageUrl;
  if (!url) {
    return;
  }
  const footer = document.createElement('div');
  footer.classList.add('catstat-manage');
  // same restriction as the link in the main menu
  const link = document.createElement(canManage ? 'a' : 'span');
  if (link instanceof HTMLAnchorElement) {
    link.href = url;
  } else {
    link.classList.add('catstat-manage-disabled');
    link.setAttribute('aria-disabled', 'true');
    link.title = i18next.t('disabled-for-non-admin');
  }
  const icon = document.createElement('i');
  // same icons as in the main menu
  icon.classList.add('fas', target === 'category' ? 'fa-rectangle-list' : 'fa-list-check', 'fa-fw', 'mr-1');
  icon.setAttribute('aria-hidden', 'true');
  link.append(icon, i18next.t(target === 'category' ? 'manage-categories' : 'manage-status'));
  footer.append(link);
  ts.dropdown.append(footer);
}

// avoid creating two pickers if the button is clicked again while the options are loading
const opening = new WeakSet<HTMLElement>();
// buttons whose picker was closed by the mousedown of the click being handled
const closedOnMousedown = new WeakSet<HTMLElement>();

export async function toggleCatStatPicker(btn: HTMLElement, entity: Entity): Promise<void> {
  if (closedOnMousedown.delete(btn)) {
    return;
  }
  const existing = getPicker(btn);
  if (existing?.isOpen) {
    existing.close();
    return;
  }
  if (existing || opening.has(btn)) {
    // closed and about to be destroyed, or still loading
    return;
  }
  opening.add(btn);
  try {
    const ts = await createPicker(btn, entity);
    ts.refreshOptions(false);
    ts.open();
  } finally {
    opening.delete(btn);
  }
}

// close open pickers on mousedown outside of them: tom-select does it too, but not when the window has no focus
// for the button of an open picker, the click that follows must not open it again, so it is ignored
export function closeCatStatPickersOnMousedown(event: MouseEvent): void {
  const target = event.target as HTMLElement;
  const clickedBtn = target.closest<HTMLElement>('[data-action="toggle-catstat-picker"]');
  if (clickedBtn) {
    // a previous mousedown might not have been followed by a click
    closedOnMousedown.delete(clickedBtn);
  }
  document.querySelectorAll<TomSelectElement>('.catstat-picker select').forEach(select => {
    const ts = select.tomselect;
    if (!ts?.isOpen || ts.dropdown.contains(target)) {
      return;
    }
    const btn = select.parentElement.querySelector<HTMLElement>('[data-action="toggle-catstat-picker"]');
    if (btn === clickedBtn) {
      event.preventDefault();
      closedOnMousedown.add(btn);
    }
    ts.close();
  });
}
