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

async function createPicker(btn: HTMLElement, entity: Entity): Promise<TomSelect> {
  const target = btn.dataset.target as CatStatTarget;
  const endpoint = getEndpoint(target, entity.type);
  const canCreate = btn.dataset.canCreate === '1';
  const options = await getOptions(endpoint);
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
    create: (input: string, callback: (data?: CatStatOption) => void) => {
      if (!canCreate) {
        return callback();
      }
      // the new option is selected on creation, which triggers onChange and saves it to the entry
      createCatStat(endpoint, input.trim()).then(callback).catch(() => callback());
    },
    createFilter: (input: string): boolean => {
      const title = input.trim().toLowerCase();
      return title.length > 0 && !Object.values(ts.options).some(opt => String(opt.text).toLowerCase() === title);
    },
    onChange: (rawValue: string | number) => {
      const value = String(rawValue);
      const previous = btn.dataset.id ?? '';
      if (value === previous) return;
      updateCatStat(target, entity, value)
        .then(saved => updateButton(btn, saved, ts.options[value]?.text ?? ''))
        // keep the picker in sync with what is actually stored
        .catch(() => ts.setValue(previous, true));
    },
  });
  btn.setAttribute('aria-expanded', 'false');
  ts.on('dropdown_open', () => btn.setAttribute('aria-expanded', 'true'));
  ts.on('dropdown_close', () => {
    btn.setAttribute('aria-expanded', 'false');
    // tom-select gives the focus back to its control, but ours is hidden, so the search input would keep it while invisible
    // only do it if the focus is still in the picker: when clicking elsewhere, it goes where the user clicked
    if (document.activeElement === ts.control_input) {
      btn.focus();
    }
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
const pending = new WeakMap<HTMLElement, Promise<TomSelect>>();
// buttons whose picker was closed by the mousedown of the click being handled
const closedOnMousedown = new WeakSet<HTMLElement>();

export async function toggleCatStatPicker(btn: HTMLElement, entity: Entity): Promise<void> {
  if (closedOnMousedown.delete(btn)) {
    return;
  }
  let ts = getPicker(btn);
  if (ts?.isOpen) {
    ts.close();
    return;
  }
  if (!ts) {
    if (!pending.has(btn)) {
      pending.set(btn, createPicker(btn, entity).finally(() => pending.delete(btn)));
    }
    ts = await pending.get(btn);
  }
  // render the options right away instead of after the focus event, the search is emptied on close
  ts.refreshOptions(false);
  ts.open();
}

// tom-select closes the dropdown on any mousedown outside of it, so clicking the button of an open picker
// would close it on mousedown and open it again on click: close it here and ignore the click that follows
export function closeCatStatPickerOnMousedown(event: MouseEvent): void {
  const btn = (event.target as HTMLElement).closest<HTMLElement>('[data-action="toggle-catstat-picker"]');
  if (!btn) {
    return;
  }
  // a previous mousedown might not have been followed by a click
  closedOnMousedown.delete(btn);
  const ts = getPicker(btn);
  if (ts?.isOpen) {
    event.preventDefault();
    closedOnMousedown.add(btn);
    ts.close();
  }
}
