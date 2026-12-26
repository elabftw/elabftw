/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { EntityType } from './interfaces';
import type { UnfinishedEntities } from './interfaces';
import { ApiC } from './api';
import Step from './Step.class';
import { entity } from './getEntity';
import { reloadElements } from './misc';
import i18next from './i18n';

const panel = document.getElementById('stepsPanel');
// Keep the legacy storage key to preserve the user's selected scope.
const storageKey = 'todolistStepsShowTeam';
let latestRequest = 0;

async function loadUnfinishedSteps(): Promise<void> {
  const request = ++latestRequest;
  const scope = localStorage.getItem(storageKey) === '1' ? 'team' : 'user';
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
    if (request !== latestRequest) return;
    for (const { type, target } of targets) {
      if (!target) continue;
      target.replaceChildren(...json[type].map(entity => renderEntity(type, entity)));
      if (!target.childElementCount) target.textContent = target.dataset.empty;
    }
  } catch {
    if (request === latestRequest) targets.forEach(({ target }) => { if (target) target.textContent = target.dataset.error; });
  }
}

// Fill the server-rendered templates, which carry the markup and translations.
function renderEntity(type: EntityType, entity: UnfinishedEntities): HTMLElement {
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

// The compact flyout can open before this lazy-loaded module has arrived.
panel?.addEventListener('sidebar-flyout-open', () => void loadUnfinishedSteps());
if (panel && !panel.hidden) void loadUnfinishedSteps();

const stepFromInput = (input: HTMLInputElement) => new Step({ type: input.dataset.type as EntityType, id: Number(input.dataset.id) });

async function removeStep(input: HTMLInputElement): Promise<void> {
  if (!input.isConnected) return;
  const row = input.parentElement;
  const group = row.parentElement;
  const target = group.parentElement;
  if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    await row.animate([{opacity: 1}, {opacity: 0}], {duration: 180, fill: 'forwards'}).finished;
  }
  if (!row.isConnected) return;
  row.remove();
  if (!group.querySelector('.todo-stepbox')) group.remove();
  if (!target.childElementCount) target.textContent = target.dataset.empty;
}

panel?.addEventListener('change', async event => {
  const input = event.target;
  if (!(input instanceof HTMLInputElement)) return;
  if (input.name === 'todoStepsScope' && input.checked) {
    localStorage.setItem(storageKey, input.value === 'team' ? '1' : '0');
    await loadUnfinishedSteps();
  } else if (input.classList.contains('todo-stepbox')) {
    input.disabled = true;
    await stepFromInput(input).finishFromCheckbox(input);
    if (input.checked) await removeStep(input);
    else input.disabled = false;
  }
});

panel?.addEventListener('click', async event => {
  const button = event.target instanceof Element && event.target.closest<HTMLButtonElement>('.todo-step-delete');
  if (!button) return;
  const input = button.parentElement.querySelector<HTMLInputElement>('.todo-stepbox');
  if (input.disabled || !confirm(i18next.t('step-delete-warning'))) return;
  const step = stepFromInput(input);
  button.disabled = true;
  input.disabled = true;
  try {
    await step.destroy(Number(input.dataset.stepid));
    if (entity.type === step.entity.type && entity.id === step.entity.id) await reloadElements(['stepsDiv']);
    await removeStep(input);
  } catch {
    button.disabled = false;
    input.disabled = false;
  }
});
