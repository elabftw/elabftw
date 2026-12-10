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

  // Fill the server-rendered templates, which carry the markup and translations.
  private renderEntity(type: EntityType, entity: UnfinishedEntities): HTMLElement {
    const templates = (document.getElementById('todoStepTemplate') as HTMLTemplateElement).content.children;
    const group = templates[0].cloneNode(true) as HTMLElement;
    const link = group.querySelector('a');
    link.href = `${type === EntityType.Item ? 'database' : 'experiments'}.php?mode=view&id=${entity.id}`;
    link.textContent = entity.title;
    for (const [stepId, stepBody] of entity.steps) {
      const row = templates[1].cloneNode(true) as HTMLElement;
      const input = row.querySelector('input');
      input.id = `todo_step_${type}_${stepId}`;
      Object.assign(input.dataset, { id: String(entity.id), type, stepid: String(stepId) });
      const label = row.querySelector('label');
      label.htmlFor = input.id;
      label.textContent = stepBody;
      const remove = row.querySelector('button');
      remove.setAttribute('aria-label', `${remove.title}: ${stepBody}`);
      group.append(row);
    }
    return group;
  }

  load(): void {
    const host = document.getElementById('todolist');
    if (host && !Todolist.mounted) {
      mount(TodolistSv, { target: host });
      Todolist.mounted = true;
    }
  }
}
