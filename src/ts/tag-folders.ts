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
const tree = document.getElementById('folder-tree');
const filter = panel.querySelector<HTMLInputElement>('input[type="search"]');
const destination = panel.querySelector<HTMLElement>('[role="status"]');
const noResults = panel.querySelector<HTMLElement>('[data-empty-folders]');
panel.querySelector('[data-action="edit-folders"]')?.removeAttribute('disabled');

let selected: HTMLElement | null = null;
let dragging = false;
let saving = false;

function expand(row: HTMLElement): void {
  for (let list = row.closest('ul[hidden]'); list; list = list.parentElement.closest('ul[hidden]')) {
    list.removeAttribute('hidden');
    list.previousElementSibling.querySelector('[aria-expanded]').setAttribute('aria-expanded', 'true');
  }
}

filter?.addEventListener('input', () => {
  const query = filter.value.trim().toLocaleLowerCase();
  // Visit children first to keep the path to a matching folder visible.
  Array.from(tree.querySelectorAll('li')).reverse().forEach(item => {
    const label = item.querySelector<HTMLElement>('.folder-browse');
    const matches = label.textContent.toLocaleLowerCase().includes(query);
    item.hidden = !matches && !item.querySelector(':scope > ul > li:not([hidden])');
    if (query && matches) expand(label);
  });
  noResults.hidden = !!tree.querySelector('li:not([hidden])');
});

function select(row: HTMLElement | null): void {
  selected?.querySelector('button[draggable]').setAttribute('aria-pressed', 'false');
  selected = row;
  destination.hidden = !row || dragging;
  if (!destination.hidden) {
    destination.textContent = destination.dataset.prompt.replace('%s', () => row.querySelector('.folder-browse').textContent.trim());
  }
  panel.querySelector<HTMLButtonElement>('[data-folder="0"]').disabled = !row;
  selected?.querySelector('button[draggable]').setAttribute('aria-pressed', 'true');
  panel.querySelector('.folder-drop')?.classList.remove('folder-drop');
}

on('edit-folders', () => {
  select(null);
  panel.classList.toggle('editing-folders');
});

panel.addEventListener('keydown', event => {
  if (event.key === 'Escape' && selected) select(null);
});

function canMove(target: HTMLElement): boolean {
  return !!selected && !!target && !saving && !selected.closest('li').contains(target);
}

async function move(target: HTMLElement): Promise<void> {
  const id = selected.dataset.folder;
  const parent = Number(target.dataset.folder);
  select(null);
  saving = true;
  try {
    await ApiC.patch(`${Model.Team}/current/${Model.Tag}/${id}`, {
      action: Action.MoveTag,
      parent_id: parent,
      notifOnError: 0,
    });
    const ids = ['folder-tree'];
    // Moving any branch may change both the breadcrumb and the deepest tag of an entry.
    if (document.getElementById('folder-contents')) ids.push('folder-contents');
    await reloadElements(ids);
    filter.value = '';
    noResults.hidden = true;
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

// Two clicks also work on touch screens and with the keyboard.
on('move-folder', el => {
  if (saving) return;
  const row = el.closest<HTMLElement>('[data-folder]');
  if (!selected || row === selected) {
    select(row === selected || row.dataset.folder === '0' ? null : row);
  } else if (canMove(row)) {
    void move(row);
  }
});

panel.addEventListener('dragstart', event => {
  const button = (event.target as HTMLElement).closest('button[draggable]');
  if (!button || saving) return;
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
  if (canMove(row)) void move(row);
  else select(null);
});

panel.addEventListener('dragend', () => {
  if (dragging) select(null);
  dragging = false;
});
