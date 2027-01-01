/**
 * @author Moritz IHLER
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { mount } from 'svelte';
import Webhooks from './components/Webhooks.svelte';

const selector = '[data-svelte-component="webhooks"]';

function mountWebhooks(target: HTMLElement): void {
  // the component fills its target, so a target with content is already mounted
  if (target.childElementCount > 0) {
    return;
  }
  const endpoint = target.dataset.endpoint;
  if (!endpoint) {
    throw new Error('Missing data-endpoint for webhooks component');
  }
  mount(Webhooks, { target, props: { endpoint } });
}

// on sysconfig there is one component per team: only load the webhooks of the teams that are opened
document.querySelectorAll<HTMLElement>(selector).forEach(target => {
  if (!target.closest('details:not([open])')) {
    mountWebhooks(target);
  }
});

// toggle does not bubble, so listen during the capture phase: the teams list can be replaced after page load
document.addEventListener('toggle', event => {
  const details = event.target;
  if (details instanceof HTMLDetailsElement && details.open) {
    details.querySelectorAll<HTMLElement>(selector).forEach(mountWebhooks);
  }
}, true);
