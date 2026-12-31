/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import { Malle } from '@deltablot/malle';
import { DateTime, Duration } from 'luxon';
import Step from './Step.class';
import i18next from './i18n';
import {
  adjustHiddenState,
  collectForm,
  DATETIME_LOCAL_FORMAT,
  localInputToServer,
  localizeDatetimes,
  makeSortableGreatAgain,
  relativeMoment,
  reloadElements,
  serverToLocal,
  SQL_DATETIME_FORMAT,
} from './misc';
import { Action, Target } from './interfaces';
import { ApiC } from './api';
import { entity } from './getEntity';
import { on } from './handlers';
import { createGroupedSortables } from './grouped-sortables';
import { hideModal, onModalEvent, onModalEventOnce, showModal } from './common';

const StepC = new Step(entity);

// FINISH: steps in the Steps panel are handled in unfinished-steps.ts
document.addEventListener('change', (event: Event) => {
  const input = event.target;
  if (input instanceof HTMLInputElement && input.matches('#stepsDiv input[type=checkbox].stepbox')) {
    StepC.finishFromCheckbox(input);
  }
});

const stepGroupsEndpoint = `${entity.type}/${entity.id}/step_groups`;


on('create-step', (el: HTMLElement, event: Event) => {
  event.preventDefault();
  const form = el.closest('form');
  if (!(form instanceof HTMLFormElement)) return;
  const params = collectForm(form);
  const content = String(params['step'] ?? '').trim();
  if (!content) return;
  // An empty hidden group id means this step belongs to Default group
  const rawGroupId = String(params['group_id'] ?? '');
  const groupId = rawGroupId === '' ? null : parseInt(rawGroupId, 10);
  StepC.create(content, groupId).then(() => {
    reloadElements(['stepsDiv']).then(() => {
      // Keep the inline form open for quickly adding several steps to the same group.
      const reloadedForm = document.querySelector<HTMLFormElement>(`.add-step-form[data-groupid='${rawGroupId}']`);
      if (!reloadedForm) return;
      // Reuse toggle-next so the form, icon, aria-expanded and focus stay in sync
      document.querySelector<HTMLButtonElement>(`[data-toggle-target='${reloadedForm.id}']`)?.click();
    });
  });
});

on('create-step-group', (_, event: Event) => {
  event.preventDefault();
  const form = document.getElementById('addStepGroupForm') as HTMLFormElement;
  const params = collectForm(form);
  const title = String(params['title'] ?? '').trim();
  if (!title) return;
  ApiC.post(stepGroupsEndpoint, {title}).then(() => reloadElements(['stepsDiv']));
});

on('destroy-step-group', (el: HTMLElement) => {
  if (confirm(el.dataset.confirm)) {
    ApiC.delete(`${stepGroupsEndpoint}/${el.dataset.id}`).then(() => reloadElements(['stepsDiv']));
  }
});

const stepEditor = document.querySelector<HTMLFormElement>('#stepEditorForm');
if (stepEditor) {
  const modal = '#stepEditorModal';
  const title = stepEditor.querySelector<HTMLElement>('#stepEditorTitle');
  const bodyField = stepEditor.querySelector<HTMLElement>('#stepEditorBody');
  const body = stepEditor.querySelector<HTMLInputElement>('#stepEditorInput');
  const dateField = stepEditor.querySelector<HTMLElement>('#stepEditorDate');
  const date = stepEditor.querySelector<HTMLInputElement>('#stepEditorDatetime');
  const context = stepEditor.querySelector<HTMLElement>('#stepEditorContext');
  const deadlineOptions = stepEditor.querySelector<HTMLElement>('#stepEditorDeadlineOptions');
  const reminder = stepEditor.querySelector<HTMLInputElement>('#stepEditorReminder');
  const clearButton = stepEditor.querySelector<HTMLButtonElement>('#stepEditorClear');
  let stepId: number;
  let target: Target;
  let storedDate: string;
  let saving = false;

  onModalEvent(modal, 'hide', event => {
    if (saving) event.preventDefault();
  });

  on('open-step-editor', (el: HTMLElement) => {
    if (saving) return;
    const row = el.closest<HTMLElement>('.step-row');
    const stepTitle = row.querySelector<HTMLElement>('.step-title').textContent;
    stepId = Number(row.dataset.stepid);
    target = el.dataset.target as Target;
    const isBody = target === Target.Body;
    const isDeadline = target === Target.Deadline;
    const fromBell = el.dataset.focusReminder === 'true';
    storedDate = (isDeadline ? row.dataset.deadline : row.dataset.finishedTime) || '';
    title.textContent = el.dataset.label;
    bodyField.hidden = !isBody;
    body.disabled = !isBody;
    body.value = stepTitle;
    dateField.hidden = isBody;
    date.disabled = isBody;
    date.required = isDeadline;
    date.defaultValue = !isBody && storedDate ? serverToLocal(storedDate).toFormat(DATETIME_LOCAL_FORMAT) : '';
    date.value = date.defaultValue;
    context.textContent = stepTitle;
    deadlineOptions.hidden = !isDeadline;
    reminder.checked = isDeadline && (!storedDate || row.dataset.deadlineNotif === '1');
    clearButton.hidden = !isDeadline || !storedDate;
    const focus = isBody ? body : (fromBell ? reminder : date);
    onModalEventOnce(modal, 'shown', () => focus.focus());
    onModalEventOnce(modal, 'hidden', () => {
      const controls = document.getElementById(row.id)?.querySelectorAll<HTMLElement>('[data-action="open-step-editor"]');
      const matchingControls = Array.from(controls ?? []).filter(button => button.dataset.target === el.dataset.target);
      const trigger = matchingControls.find(button => button.dataset.focusReminder === el.dataset.focusReminder);
      // When the deadline is cleared from the bell's dialog, only the calendar remains.
      (trigger ?? matchingControls[0])?.focus();
    });
    showModal(modal);
  });

  on('step-deadline-shortcut', (el: HTMLElement) => {
    date.value = DateTime.now().plus(Duration.fromISO(el.dataset.duration)).toFormat(DATETIME_LOCAL_FORMAT);
  });

  async function saveStep(clearDeadline = false): Promise<void> {
    if (saving) return;
    saving = true;
    const buttons = stepEditor.querySelectorAll<HTMLButtonElement>('button');
    buttons.forEach(button => button.disabled = true);
    const dateValue = date.value;
    const wantsReminder = reminder.checked;
    const content = dateValue === date.defaultValue ? storedDate : localInputToServer(dateValue).toFormat(SQL_DATETIME_FORMAT);
    try {
      if (target === Target.Body) {
        await StepC.update(stepId, body.value.trim());
      } else if (clearDeadline) {
        await StepC.update(stepId, null, Target.Deadline);
      } else {
        // The browser displays local time. Keep the stored seconds if only the reminder changes.
        const response = await StepC.update(stepId, dateValue ? content : null, target);
        if (target === Target.Deadline) {
          const saved = await response.json();
          const hasReminder = Number(saved.deadline_notif) === 1;
          if (wantsReminder && !hasReminder) {
            await StepC.notif(stepId);
          } else if (!wantsReminder && hasReminder) {
            await StepC.notifDestroy(stepId);
          }
        }
      }
      await reloadElements(['stepsDiv']);
    } finally {
      saving = false;
      buttons.forEach(button => button.disabled = false);
    }
    hideModal(modal);
  }

  stepEditor.addEventListener('submit', event => {
    event.preventDefault();
    if (target === Target.Body && !body.value.trim()) {
      body.value = '';
      body.reportValidity();
      return;
    }
    // The API client reports errors. Keep the form open for retry.
    void saveStep().catch(() => undefined);
  });

  on('step-clear-deadline', () => saveStep(true).catch(() => undefined));
}

on('destroy-step', (el: HTMLElement) => {
  if (confirm(i18next.t('step-delete-warning'))) {
    StepC.destroy(parseInt(el.dataset.id, 10)).then(() => {
      // keep the Steps panel in sync
      const panelStep = document.getElementById(`todo_step_${entity.type}_${el.dataset.id}`);
      if (panelStep) {
        panelStep.parentElement.remove();
      }
      reloadElements(['stepsDiv']);
    });
  }
});

on('toggle-all-immutable', (el: HTMLInputElement) => {
  ApiC.patch(`${entity.type}/${entity.id}/steps`, {action: el.checked ? Action.ForceLock : Action.ForceUnlock}).then(() => reloadElements(['stepsDiv']));
});

on('import-links', (el: HTMLElement) => {
  Promise.allSettled(['items_links', 'experiments_links'].map(endpoint => ApiC.post(
    `${entity.type}/${entity.id}/${endpoint}/${el.dataset.target}`,
    {action: Action.Duplicate},
  ))).then(() => reloadElements(['linksDiv', 'linksExpDiv']));
});

// Each direction of a link is stored on its own: the outgoing one on this entity, the incoming one on the linked entity.
// Changing the incoming one requires write access to the linked entity, the API refuses it otherwise.
const getOutgoingLinkQuery = (el: HTMLElement): string => `${entity.type}/${entity.id}/${el.dataset.targetType}_links/${el.dataset.target}`;
const getIncomingLinkQuery = (el: HTMLElement): string => `${el.dataset.targetType}/${el.dataset.target}/${entity.type}_links/${entity.id}`;

// The state of the link controls is shared by all of them, and kept on #linksDiv because the reload only replaces its content:
// - busy from a click until the links are reloaded: a second click would send the same, outdated, change again
// - stale if that reload failed: the data of every control may be outdated (e.g. the direction of a link the arrow just changed),
//   so the next click on any of them only retries the reload
const getLinksDiv = (): HTMLElement => document.getElementById('linksDiv');

const startLinkChange = (el: HTMLButtonElement): boolean => {
  const linksDiv = getLinksDiv();
  if (linksDiv.dataset.busy) {
    return false;
  }
  linksDiv.dataset.busy = 'true';
  el.disabled = true;
  return true;
};

const reloadLinks = async (el: HTMLButtonElement): Promise<void> => {
  const linksDiv = getLinksDiv();
  try {
    await reloadElements(['linksDiv']);
  } finally {
    // a successful reload replaces the button: if it is still in the page, the links were not reloaded
    if (el.isConnected) {
      linksDiv.dataset.stale = 'true';
      el.disabled = false;
    } else {
      delete linksDiv.dataset.stale;
    }
    delete linksDiv.dataset.busy;
  }
};

// true if the click must not send a change: links are already being changed, or they were reloaded instead
const isBusyOrReloadedInstead = async (el: HTMLButtonElement): Promise<boolean> => {
  const linksDiv = getLinksDiv();
  if (linksDiv.dataset.busy) {
    return true;
  }
  if (!linksDiv.dataset.stale) {
    return false;
  }
  startLinkChange(el);
  await reloadLinks(el);
  return true;
};

on('destroy-link', async (el: HTMLButtonElement) => {
  if (await isBusyOrReloadedInstead(el) || !confirm(i18next.t('link-delete-warning')) || !startLinkChange(el)) {
    return;
  }
  const directionality = el.dataset.directionality;
  const query = directionality === 'incoming' ? getIncomingLinkQuery(el) : getOutgoingLinkQuery(el);
  try {
    await ApiC.delete(directionality === 'bidirectional' ? query + '?recursive=true' : query);
  } finally {
    await reloadLinks(el);
  }
});

const nextDirectionality = new Map([
  ['outgoing', 'incoming'],
  ['incoming', 'bidirectional'],
  ['bidirectional', 'outgoing'],
]);

// Clicking the arrow cycles the direction: outgoing -> incoming -> bidirectional -> outgoing
// The server sets the new direction in one transaction and never removes the link entirely, even if this page is outdated.
on('toggle-link-direction', async (el: HTMLButtonElement) => {
  if (await isBusyOrReloadedInstead(el) || !startLinkChange(el)) {
    return;
  }
  try {
    await ApiC.patch(getOutgoingLinkQuery(el), {
      action: Action.Update,
      directionality: nextDirectionality.get(el.dataset.directionality),
    });
  } finally {
    await reloadLinks(el);
  }
});

const malleableStepGroupTitle = new Malle({
  cancel : i18next.t('cancel'),
  cancelClasses: ['button', 'btn', 'btn-danger', 'mt-2'],
  inputClasses: ['form-control'],
  fun: async (value, original) => ApiC.patch(`${stepGroupsEndpoint}/${original.dataset.groupid}`, {title: value})
    .then(resp => resp.json())
    .then(json => json.title),
  listenOn: '.step-group-title.editable',
  returnedValueIsTrustedHtml: false,
  submit : i18next.t('save'),
  submitClasses: ['button', 'btn', 'btn-primary', 'mt-2'],
  tooltip: i18next.t('click-to-edit'),
}).listen();

const initStepGroupSortables = createGroupedSortables({
  itemContainerSelector: '.steps-sortable',
  itemHandleSelector: '.sortableHandle',
  itemIdPrefix: 'step_',
  itemIdsKey: 'step_ids',
  itemEndpoint: `${entity.type}/${entity.id}/steps`,
  groupContainerSelector: '.step-groups-sortable',
  groupItemSelector: '.step-group',
  groupHandleSelector: '.step-group-sortable-handle',
  groupEndpoint: stepGroupsEndpoint,
  reload: () => reloadElements(['stepsDiv']),
});

initStepGroupSortables();

// add an observer so new steps will get an event handler too
new MutationObserver(() => {
  malleableStepGroupTitle.listen();
  adjustHiddenState();
  makeSortableGreatAgain();
  initStepGroupSortables();
  relativeMoment();
  localizeDatetimes();
}).observe(document.getElementById('stepsDiv'), {childList: true});

// END STEPS

// CREATE LINK
// listen keypress, add link when it's enter or on blur
$(document).on('keypress blur', '.linkinput', function(e) {
  // Enter is ascii code 13
  if (e.which === 13 || e.type === 'focusout') {
    // grab the id from the value of the input, but only before the first space, which is the ID
    const target = parseInt(($(this).val() as string).split(' ')[0], 10);
    // only send request if target is a number
    if (Number.isNaN(target)) {
      return;
    }
    ApiC.post(`${entity.type}/${entity.id}/${$(this).data('endpoint')}/${target}`).then(() => {
      reloadElements(['linksDiv', 'linksExpDiv', 'compoundDiv']).then(() => {
        // clear input field
        $(this).val('');
      });
    });
  }
});
