/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { Model, EntityType } from './interfaces';
import type { UnfinishedEntities } from './interfaces';
import SidePanel from './SidePanel.class';
import { ApiC } from './api';
import { mount } from 'svelte';
import TodolistSv from './components/Todolist.svelte';
import i18next from './i18n';

export default class Todolist extends SidePanel {

  private static mounted = false;
  private static request = 0;

  constructor() {
    super(Model.Todolist);
    this.panelId = 'todolistPanel';
  }

  async loadUnfinishedStep(): Promise<void> {
    const request = ++Todolist.request;
    const scope = localStorage.getItem(this.model + 'StepsShowTeam') === '1' ? 'team' : 'user';
    document.querySelectorAll<HTMLInputElement>('input[name="todoStepsScope"]').forEach(input => {
      input.checked = input.value === scope;
    });
    const targets = [EntityType.Experiment, EntityType.Item].map(type => ({
      type,
      target: document.getElementById('todoSteps' + type.charAt(0).toUpperCase() + type.slice(1)),
    }));
    targets.forEach(({ target }) => { if (target) target.textContent = target.dataset.loading; });
    try {
      // One request returns both entity types, regardless of the current page.
      const json = await ApiC.getJson<Record<string, UnfinishedEntities[]>>(`unfinished_steps?scope=${scope}`);
      if (request !== Todolist.request) return;
      for (const { type, target } of targets) {
        if (!target) continue;
        target.replaceChildren(...json[type].map(entity => this.renderEntity(type, entity)));
        if (!target.childElementCount) target.textContent = target.dataset.empty;
      }
    } catch {
      if (request === Todolist.request) targets.forEach(({ target }) => { if (target) target.textContent = target.dataset.error; });
    }
  }

  private renderEntity(type: EntityType, entity: UnfinishedEntities): HTMLElement {
    const item = document.createElement('div');
    item.className = 'todo-step-group mb-3';
    const link = document.createElement('a');
    link.className = 'd-block font-weight-bold mb-1';
    link.href = `${type === EntityType.Item ? 'database' : 'experiments'}.php?mode=view&id=${entity.id}`;
    link.textContent = entity.title;
    item.append(link);

    for (const [stepId, stepBody] of entity.steps) {
      const row = document.createElement('div');
      row.className = 'd-flex align-items-start py-1';
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.className = 'todo-stepbox mr-2 mt-1 flex-shrink-0';
      input.id = `todo_step_${type}_${stepId}`;
      input.dataset.id = String(entity.id);
      input.dataset.type = type;
      input.dataset.stepid = String(stepId);
      const label = document.createElement('label');
      label.htmlFor = input.id;
      label.className = 'mb-0 flex-grow-1';
      label.textContent = stepBody;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'btn btn-sm btn-danger-ghost border-0 ml-2 todo-step-delete';
      remove.title = i18next.t('delete');
      remove.setAttribute('aria-label', `${remove.title}: ${stepBody}`);
      const icon = document.createElement('i');
      icon.className = 'fas fa-trash-alt fa-fw';
      icon.setAttribute('aria-hidden', 'true');
      remove.append(icon);
      row.append(input, label, remove);
      item.append(row);
    }
    return item;
  }

  load(): void {
    const host = document.getElementById('todolist');
    if (host && !Todolist.mounted) {
      mount(TodolistSv, { target: host });
      Todolist.mounted = true;
    }
  }

  reveal(): void {
    document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: this.panelId}));
  }

  toggle(): void {
    this.reveal();
  }
}
