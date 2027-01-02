/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2027 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import 'bootstrap/js/dist/modal.js';

type ModalTarget = string | HTMLElement;
type ModalEvent = 'show' | 'shown' | 'hide' | 'hidden';
type ModalHandler = (event: JQuery.TriggeredEvent) => void;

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
  $(modal).modal('show');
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
  if (modal) $(modal).modal('toggle');
}

export function hideModal(target: ModalTarget): void {
  const modal = resolveModal(target);
  if (!modal) return;
  // Bootstrap 4 ignores hide during the opening transition.
  const instance = $(modal).data('bs.modal') as { _isShown?: boolean; _isTransitioning?: boolean } | undefined;
  if (instance?._isShown && instance._isTransitioning) {
    onModalEventOnce(modal, 'shown', () => hideModal(modal));
    return;
  }
  $(modal).modal('hide');
}

export function isModalShown(target: ModalTarget): boolean {
  return resolveModal(target)?.classList.contains('show') ?? false;
}

// Bootstrap 4 dispatches modal events through jQuery only.
export function onModalEvent(target: ModalTarget, event: ModalEvent, handler: ModalHandler): void {
  const modal = resolveModal(target);
  if (modal) $(modal).on(`${event}.bs.modal`, handler);
}

export function onModalEventOnce(target: ModalTarget, event: ModalEvent, handler: ModalHandler): void {
  const modal = resolveModal(target);
  if (modal) $(modal).one(`${event}.bs.modal`, handler);
}

// Delegate when a fragment reload can replace the modal itself.
export function onDelegatedModalEvent(selector: string, event: ModalEvent, handler: ModalHandler): void {
  $(document).on(`${event}.bs.modal`, selector, handler);
}
