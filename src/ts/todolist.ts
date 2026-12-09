/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import Todolistc from './Todolist.class';
import { EntityType, Model } from './interfaces';
import Step from './Step.class';
import { entity } from './getEntity';
import { reloadElements } from './misc';
import i18next from './i18n';

const TodolistC = new Todolistc();
const todoPanel = document.getElementById(TodolistC.panelId);
const panel = document.getElementById('stepsPanel');
const storageKey = Model.Todolist + 'StepsShowTeam';

// The compact flyout can open before this lazy-loaded module has arrived.
todoPanel?.addEventListener('sidebar-flyout-open', () => TodolistC.load());
panel?.addEventListener('sidebar-flyout-open', () => void TodolistC.loadUnfinishedStep());
if (todoPanel && !todoPanel.hidden) TodolistC.load();
if (panel && !panel.hidden) void TodolistC.loadUnfinishedStep();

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
    await TodolistC.loadUnfinishedStep();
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
