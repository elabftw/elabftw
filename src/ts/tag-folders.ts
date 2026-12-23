/**
 * @license AGPL-3.0
 * @package elabftw
 */

import { ApiC } from './api';
import { on } from './handlers';
import { Action, Model } from './interfaces';
import { reloadElements } from './misc';
import { notify } from './notify';

const panel = document.getElementById('tag-folders');
const sections = panel.querySelectorAll<HTMLElement>('[data-folder-scope]');
const filter = panel.querySelector<HTMLInputElement>('input[type="search"]');
panel.querySelectorAll('[data-action="edit-folders"]').forEach(button => button.removeAttribute('disabled'));

let editing: HTMLElement | null = null;
let selected: HTMLElement | null = null;
let dragging = false;
let saving = false;

function openSection(section: HTMLElement): void {
  const toggle = section.querySelector<HTMLElement>('.folder-toggle');
  document.getElementById(toggle.dataset.toggleTarget).hidden = false;
  toggle.setAttribute('aria-expanded', 'true');
}

function expand(row: HTMLElement): void {
  for (let list = row.closest('ul[hidden]'); list; list = list.parentElement.closest('ul[hidden]')) {
    list.removeAttribute('hidden');
    list.previousElementSibling.querySelector('[aria-expanded]').setAttribute('aria-expanded', 'true');
  }
}

filter?.addEventListener('input', () => {
  const query = filter.value.trim().toLocaleLowerCase();
  sections.forEach(tree => {
    const noResults = tree.querySelector<HTMLElement>('[data-empty-folders]');
    if (!noResults) return;
    // Visit children first to keep the path to a matching folder visible.
    Array.from(tree.querySelectorAll('li')).reverse().forEach(item => {
      const label = item.querySelector<HTMLElement>('.folder-browse');
      const matches = label.textContent.toLocaleLowerCase().includes(query);
      item.hidden = !matches && !item.querySelector(':scope > ul > li:not([hidden])');
      if (query && matches) expand(label);
    });
    noResults.hidden = !!tree.querySelector('li:not([hidden])');
    if (query && noResults.hidden) openSection(tree);
  });
});

function select(row: HTMLElement | null): void {
  selected?.querySelector('button[draggable]').setAttribute('aria-pressed', 'false');
  selected = row;
  const destination = editing.querySelector<HTMLElement>('[role="status"]');
  destination.hidden = !row || dragging;
  if (!destination.hidden) {
    destination.textContent = destination.dataset.prompt.replace('%s', () => row.querySelector('.folder-browse').textContent.trim());
  }
  editing.querySelector<HTMLButtonElement>('[data-folder="0"]').disabled = !row;
  selected?.querySelector('button[draggable]').setAttribute('aria-pressed', 'true');
  panel.querySelector('.folder-drop')?.classList.remove('folder-drop');
}

on('edit-folders', el => {
  if (saving) return;
  const section = el.closest<HTMLElement>('[data-folder-scope]');
  if (editing) {
    select(null);
    editing.classList.remove('editing-folders');
  }
  editing = editing === section ? null : section;
  if (editing) {
    openSection(editing);
    editing.classList.add('editing-folders');
  }
});

panel.addEventListener('keydown', event => {
  if (event.key === 'Escape' && selected) select(null);
});

function canMove(target: HTMLElement): boolean {
  return !!selected && !!target && editing.contains(target) && !saving && !selected.closest('li').contains(target);
}

async function save(id: string, parent: number | null): Promise<void> {
  const scope = editing.dataset.folderScope;
  const moveAction = scope === 'shared' ? Action.MoveSharedTag : Action.MoveTag;
  const removing = parent === null;
  const tree = document.getElementById(`${scope}-folders`);
  select(null);
  saving = true;
  try {
    await ApiC.patch(`${Model.Team}/current/${Model.Tag}/${id}`, {
      action: removing ? Action.RemoveSharedTag : moveAction,
      parent_id: parent ?? undefined,
      notifOnError: 0,
    });
    if (removing && tree.querySelector(`[data-folder="${id}"] > [aria-current]`)) {
      window.location.assign('dashboard.php?folder=0&tree=shared');
      return;
    }
    const ids = [tree.id];
    // A move can change the breadcrumb and the deepest tag of an entry.
    if (document.getElementById('folder-contents')) ids.push('folder-contents');
    await reloadElements(ids);
    filter.value = '';
    filter.dispatchEvent(new Event('input'));
    const moved = tree.querySelector<HTMLElement>(`[data-folder="${id}"]`);
    if (moved) {
      expand(moved);
      moved.querySelector<HTMLButtonElement>('button[draggable]').focus();
    }
  } catch (error) {
    notify.error(error.message);
  } finally {
    saving = false;
  }
}

panel.addEventListener('change', event => {
  const input = event.target as HTMLSelectElement;
  if (input.matches('[data-shared-tag]')) {
    panel.querySelector<HTMLButtonElement>('[data-action="add-shared-folder"]').disabled = !input.value;
  }
});

on('add-shared-folder', el => {
  if (saving || !editing?.contains(el)) return;
  const id = editing.querySelector<HTMLSelectElement>('[data-shared-tag]').value;
  if (id) void save(id, 0);
});

on('remove-shared-folder', el => {
  if (saving || !editing?.contains(el)) return;
  void save(el.closest<HTMLElement>('[data-folder]').dataset.folder, null);
});

// Two clicks also work on touch screens and with the keyboard.
on('move-folder', el => {
  if (saving || !editing?.contains(el)) return;
  const row = el.closest<HTMLElement>('[data-folder]');
  if (!selected || row === selected) {
    select(row === selected || row.dataset.folder === '0' ? null : row);
  } else if (canMove(row)) {
    void save(selected.dataset.folder, Number(row.dataset.folder));
  }
});

panel.addEventListener('dragstart', event => {
  const button = (event.target as HTMLElement).closest('button[draggable]');
  if (!button || saving || !editing?.contains(button)) return;
  dragging = true;
  select(button.closest<HTMLElement>('[data-folder]'));
  event.dataTransfer.effectAllowed = 'move';
  event.dataTransfer.setData('text/plain', selected.dataset.folder);
});

panel.addEventListener('dragover', event => {
  if (!dragging) return;
  const row = (event.target as HTMLElement).closest<HTMLElement>('[data-folder]');
  panel.querySelector('.folder-drop')?.classList.remove('folder-drop');
  if (!canMove(row)) return;
  event.preventDefault();
  event.dataTransfer.dropEffect = 'move';
  row.classList.add('folder-drop');
});

panel.addEventListener('drop', event => {
  if (!dragging) return;
  dragging = false;
  event.preventDefault();
  const row = (event.target as HTMLElement).closest<HTMLElement>('[data-folder]');
  if (canMove(row)) void save(selected.dataset.folder, Number(row.dataset.folder));
  else select(null);
});

panel.addEventListener('dragend', () => {
  if (dragging) select(null);
  dragging = false;
});
