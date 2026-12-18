/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { InputType, Malle } from '@deltablot/malle';
import { ApiC } from './api';
import { core } from './core';
import { entity } from './getEntity';
import { on } from './handlers';
import i18next from './i18n';
import { Action, Model } from './interfaces';
import { getBookingRecurrenceSummary, reloadElements } from './misc';
import type { RecurrenceFrequency } from './misc';
import { setSectionCollapsed, showTab } from './tabbed-sections';
import { initReactionsList } from './reaction-summary';

initReactionsList();

// the occurrences and the cadence of the recurring bookings of a resource, see view.html
document.querySelectorAll<HTMLElement>('#scheduledBookings [data-occurrences]').forEach(link => {
  link.append(` · ${getBookingRecurrenceSummary(
    Number(link.dataset.occurrences),
    link.dataset.recurrenceFrequency as RecurrenceFrequency,
    Number(link.dataset.recurrenceInterval),
    i18next.language.replace('_', '-'),
  )}`);
});

// UPDATE MALLEABLE COMMENT
const malleableComments = new Malle({
  cancel : i18next.t('cancel'),
  cancelClasses: ['button', 'btn', 'btn-danger', 'mt-2', 'ml-1'],
  inputClasses: ['form-control'],
  fun: async (value, original) => {
    const resp = await ApiC.patch(`${entity.type}/${entity.id}/${Model.Comment}/${original.dataset.id}`, {'comment': value});
    const json = await resp.json();
    // we reload all so the edition date is also reloaded
    reloadElements(['commentsDiv']).then(() => {
      malleableComments.listen();
    });
    return json.comment;
  },
  inputType: InputType.Textarea,
  listenOn: '.comment.editable',
  returnedValueIsTrustedHtml: false,
  submit : i18next.t('save'),
  submitClasses: ['button', 'btn', 'btn-primary', 'mt-2'],
  tooltip: i18next.t('click-to-edit'),
});

on('create-comment', () => {
  const content = (document.getElementById('commentsCreateArea') as HTMLTextAreaElement).value;
  ApiC.post(`${entity.type}/${entity.id}/${Model.Comment}`, {comment: content}).then(() => {
    reloadElements(['commentsDiv']).then(() => {
      malleableComments.listen();
    });
  });
});

on('destroy-comment', (el: HTMLElement) => {
  if (confirm(i18next.t('generic-delete-warning'))) {
    ApiC.delete(`${entity.type}/${entity.id}/${Model.Comment}/${el.dataset.id}`).then(() => el.parentElement.parentElement.remove());
  }
});

on('override-exclusive-edit-lock', () => {
  ApiC.patch(`${entity.type}/${entity.id}`, { action: Action.RemoveExclusiveEditMode })
    .then(() => window.location.href = `?mode=view&id=${entity.id}`);
});

// Toggle an accordion when clicking its left border
document.getElementById('body_view')?.addEventListener('click', event => {
  const accordion = event.target as HTMLDetailsElement;
  if (accordion.matches('details.mce-accordion')) {
    accordion.open = !accordion.open;
  }
});

// From the steps list, jump to where the step was inserted in the main text (see #7483)
on('scroll-to-step-in-body', (el: HTMLElement, event: Event) => {
  event.preventDefault();
  const bodyView = document.getElementById('body_view');
  const link = bodyView?.querySelector<HTMLAnchorElement>(`a[href*="highlightstep=${el.dataset.stepid}#"]`);
  if (!link) {
    return;
  }
  // the main text can be behind the reactions tab, or its section collapsed
  showTab('main');
  const toggle = document.getElementById('entityBodyToggle');
  if (toggle?.getAttribute('aria-expanded') === 'false') {
    setSectionCollapsed(toggle, false);
  }
  // and any accordion containing the link
  let details = link.closest('details');
  while (details) {
    details.open = true;
    details = details.parentElement?.closest('details');
  }
  link.scrollIntoView({ behavior: 'smooth', block: 'center' });
  link.classList.add('highlighted');
  setTimeout(() => link.classList.remove('highlighted'), 3000);
});

// add the title in the page name (see #324)
const titleElement = document.getElementById('documentTitle');
document.title = titleElement?.textContent ? `${titleElement.textContent} - eLabFTW` : 'eLabFTW';

if (!core.isAnon) {
  // listen on existing comments
  malleableComments.listen();
}
