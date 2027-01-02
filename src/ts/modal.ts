/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2027 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import Modal from 'bootstrap/js/dist/modal.js';

type ModalTarget = string | HTMLElement;
type ModalEvent = 'show' | 'shown' | 'hide' | 'hidden';
type ModalHandler = (event: Event) => void;

// Bootstrap ignores hide() while the backdrop or dialog is fading in.
// Track the opening from show (before the .show class exists) through shown.
const opening = new WeakMap<EventTarget, { hideRequested: boolean }>();
document.addEventListener('show.bs.modal', event => {
  opening.set(event.target, { hideRequested: false });
}, true);
document.addEventListener('shown.bs.modal', event => {
  const state = opening.get(event.target);
  opening.delete(event.target);
  if (state?.hideRequested && event.target instanceof HTMLElement) {
    Modal.getInstance(event.target)?.hide();
  }
});

function resolveModal(target: ModalTarget): HTMLElement | null {
  return typeof target === 'string' ? document.querySelector<HTMLElement>(target) : target;
}

export function showModal(target: ModalTarget, { keepInPlace = false } = {}): void {
  const modal = resolveModal(target);
  if (!modal) return;

  // Move dialogs out of stacking contexts below the sticky navbar unless they depend on their parent.
  const container = document.getElementById('container');
  if (!keepInPlace && container && modal.parentElement !== container) {
    container.appendChild(modal);
  }
  Modal.getOrCreateInstance(modal).show();
}

export function showModalAndFocusFirstInput(target: ModalTarget): void {
  const modal = resolveModal(target);
  if (!modal) return;
  onModalEventOnce(modal, 'shown', () => {
    modal.querySelector<HTMLElement>(
      'input:is([type="text"], [type="search"], [type="email"], [type="url"], [type="tel"], [type="password"], [type="number"]):not([disabled]):not([readonly]):not(.ts-wrapper input), ' +
      'input:not([type]):not([disabled]):not([readonly]):not(.ts-wrapper input), ' +
      'textarea:not([disabled]):not([readonly])',
    )?.focus();
  });
  showModal(modal);
}

export function toggleModal(target: ModalTarget): void {
  const modal = resolveModal(target);
  if (modal) Modal.getOrCreateInstance(modal).toggle();
}

export function hideModal(target: ModalTarget): void {
  const modal = resolveModal(target);
  if (!modal) return;
  const state = opening.get(modal);
  if (state) {
    state.hideRequested = true;
    return;
  }
  Modal.getInstance(modal)?.hide();
}

export function isModalShown(target: ModalTarget): boolean {
  return resolveModal(target)?.classList.contains('show') ?? false;
}

export function onModalEvent(target: ModalTarget, event: ModalEvent, handler: ModalHandler): void {
  const modal = resolveModal(target);
  modal?.addEventListener(`${event}.bs.modal`, handler);
}

export function onModalEventOnce(target: ModalTarget, event: ModalEvent, handler: ModalHandler): void {
  const modal = resolveModal(target);
  modal?.addEventListener(`${event}.bs.modal`, handler, { once: true });
}

// Delegate when a fragment reload can replace the modal itself.
export function onDelegatedModalEvent(selector: string, event: ModalEvent, handler: ModalHandler): void {
  document.addEventListener(`${event}.bs.modal`, e => {
    if (e.target instanceof Element && e.target.matches(selector)) handler(e);
  });
}
