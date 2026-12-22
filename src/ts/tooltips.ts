/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import 'bootstrap/js/src/tooltip';

/**
 * Temporary Bootstrap 4 tooltip extension to help meet WCAG 2.2AA
 * success criterion 1.4.13: Content on Hover or Focus.
 *
 * After migrating to Bootstrap 6 and verifying tooltip accessibility,
 * remove this file and replace its builder.js entry with:
 * 'bootstrap/js/src/tooltip.js'.
 *
 * See https://getbootstrap.com/docs/6.0/components/tooltip/
 */

interface BootstrapTooltipInstance {
  element: HTMLElement | null;
  getTipElement(): HTMLElement;
  _hideModalHandler: () => void; // Bootstrap 4 internal callback
  hide(): void;
  dispose(): void;
}

// jQuery UI also declares .tooltip(), so describe Bootstrap's options locally.
type BootstrapTooltipRoot = JQuery<HTMLElement> & {
  tooltip(options: {
    selector: string;
    trigger: string;
    animation: boolean;
    delay: { show: number; hide: number };
  }): JQuery<HTMLElement>;
};

interface TooltipState {
  trigger: HTMLElement;
  instance: BootstrapTooltipInstance;
  tip: HTMLElement | null;
  description: string | null;
  modal: Element | null;
  timer?: number;
  dismissed: boolean;
  allowHide: boolean;
}

/** Using the Bootstrap 6 attribute name for our accessible tooltips to simplify migration */
const selector = '[data-bs-toggle="tooltip"]';
const namespace = '.tooltipAccessibility';
/** Allow time (milliseconds) while moving from a trigger to its tooltip.*/
const hideDelay = 150;
const trackedTooltips = new Map<HTMLElement, TooltipState>();
const $body = $(document.body) as BootstrapTooltipRoot;

function getInstance(trigger: HTMLElement): BootstrapTooltipInstance | undefined {
  return $(trigger).data('bs.tooltip') as BootstrapTooltipInstance | undefined;
}

function isCurrent(state: TooltipState): boolean {
  return trackedTooltips.get(state.trigger) === state &&
    state.trigger.isConnected && getInstance(state.trigger) === state.instance;
}

function isVisible(state: TooltipState): boolean {
  return state.tip?.isConnected === true && state.tip.classList.contains('show');
}

function isActiveHoverOrFocus(state: TooltipState): boolean {
  return state.trigger.matches(':hover, :focus-visible') ||
    state.tip?.matches(':hover') === true;
}

function cancelHide(state: TooltipState): void {
  window.clearTimeout(state.timer);
  state.timer = undefined;
}

/** Set `aria-describedby` attribute */
function writeDescription(trigger: HTMLElement, description: string | null): void {
  if (description === null) {
    trigger.removeAttribute('aria-describedby');
  } else {
    trigger.setAttribute('aria-describedby', description);
  }
}

/** Save trigger's `aria-describedby` IDs (minus the tooltip ID) */
function rememberOtherDescriptionIDs(state: TooltipState): void {
  const ids: string[] = state.trigger.getAttribute('aria-describedby')?.match(/\S+/g) ?? [];
  state.description = ids.filter(id => id !== state.tip?.id).join(' ') || null;
}

/** Remove Bootstrap's modal handler and optionally dispose its instance. */
function cleanupBootstrapInstance(
  state: TooltipState,
  disposeInstance: boolean,
): void {
  if (state.modal && state.instance._hideModalHandler) {
    $(state.modal).off('hide.bs.modal', state.instance._hideModalHandler);
  }
  const current = getInstance(state.trigger);
  if (
    disposeInstance &&
    (!current || current === state.instance) &&
    state.instance.element === state.trigger
  ) {
    state.instance.dispose();
  }
}

function clearTooltip(state: TooltipState, disposeInstance = false): void {
  cancelHide(state);
  if (state.tip) {
    rememberOtherDescriptionIDs(state);
    writeDescription(state.trigger, state.description);
    state.tip.remove();
  }
  if (trackedTooltips.get(state.trigger) === state) {
    trackedTooltips.delete(state.trigger);
  }
  cleanupBootstrapInstance(state, disposeInstance);
}

function hide(state: TooltipState, forcedDismissal = false): void {
  cancelHide(state);
  if (!isCurrent(state)) {
    clearTooltip(state, true);
    return;
  }
  if (!isVisible(state) || (!forcedDismissal && isActiveHoverOrFocus(state))) {
    return;
  }
  state.allowHide = true;
  try {
    state.instance.hide();
  } finally {
    state.allowHide = false;
  }
}

/** Delay the hide check to give the pointer time to reach the tooltip. */
function scheduleHideCheck(state: TooltipState): void {
  if (state.timer !== undefined) return;

  state.timer = window.setTimeout(
    () => {
      state.timer = undefined;
      hide(state);
    }, hideDelay);
}

/** Check whether an event came from a matching tooltip trigger. */
function eventTrigger(target: EventTarget | null): HTMLElement | null {
  return target instanceof HTMLElement && target.matches(selector) ? target : null;
}

/** ON SHOW: Track the instance even if showing is cancelled, then save its description. */
$body.on(`show.bs.tooltip${namespace}`, selector, event => {
  const trigger = eventTrigger(event.target);
  if (!trigger) {
    return;
  }
  const instance = getInstance(trigger);
  if (!instance) {
    return;
  }
  let state = trackedTooltips.get(trigger);
  if (state && state.instance !== instance) {
    clearTooltip(state);
    state = undefined;
  }
  if (!state) {
    state = {
      trigger, instance, tip: null,
      description: trigger.getAttribute('aria-describedby'),
      modal: trigger.closest('.modal'),
      dismissed: false, allowHide: false,
    };
    trackedTooltips.set(trigger, state);
  }
  if (event.isDefaultPrevented()) {
    return;
  }
  if (state.dismissed || state.allowHide || isVisible(state)) {
    event.preventDefault();
    return;
  }
  cancelHide(state);
  state.description = trigger.getAttribute('aria-describedby');
});

/** ON INSERT: Make bubble hoverable; apply its accessible description */
$body.on(`inserted.bs.tooltip${namespace}`, selector, event => {
  const trigger = eventTrigger(event.target);
  const state = trigger && trackedTooltips.get(trigger);
  if (!state || !isCurrent(state)) {
    return;
  }
  const tip = state.instance.getTipElement();
  state.tip = tip;
  tip.style.pointerEvents = 'auto';
  const normalise = (text: string): string => text.replace(/\s+/g, ' ').trim();
  const label = normalise(state.trigger.getAttribute('aria-label') ?? '');
  const duplicate = label !== '' && label === normalise(tip.textContent ?? '');
  const ids: string[] = state.description?.match(/\S+/g) ?? [];
  if (!duplicate) {
    ids.push(tip.id);
  }
  writeDescription(state.trigger, [...new Set(ids)].join(' ') || null);
});

/** ON HIDE: Runs normal Bootstrap hide requests through our accessible rules. */
$body.on(`hide.bs.tooltip${namespace}`, selector, event => {
  const trigger = eventTrigger(event.target);
  const state = trigger && trackedTooltips.get(trigger);
  if (!state || !isCurrent(state) || !isVisible(state)) {
    event.preventDefault();
    return;
  }
  if (!state.allowHide) {
    event.preventDefault();
    if (!isActiveHoverOrFocus(state)) {
      scheduleHideCheck(state);
    }
    return;
  }
  rememberOtherDescriptionIDs(state);
});

/** WHEN HIDDEN: Restore the description and keep tracking the Bootstrap instance. */
$body.on(`hidden.bs.tooltip${namespace}`, event => {
  const trigger = eventTrigger(event.target);
  const state = trigger && trackedTooltips.get(trigger);
  if (!state || !state.allowHide) {
    return;
  }
  cancelHide(state);
  writeDescription(state.trigger, state.description);
  state.tip = null;
});

/* MOUSE POINTER AND KEYBOARD FOCUS INTERACTION*/

function handleInteraction(event: MouseEvent | FocusEvent, entering: boolean): void {
  if (!(event.target instanceof Element)) {
    return;
  }
  for (const state of trackedTooltips.values()) {
    const surface = state.trigger.contains(event.target) ? state.trigger :
      state.tip?.contains(event.target) ? state.tip : null;
    if (!surface || (event.relatedTarget instanceof Node && surface.contains(event.relatedTarget))) {
      continue;
    }
    if (entering) {
      cancelHide(state);
      state.dismissed = false;
    } else {
      scheduleHideCheck(state);
    }
  }
}

// Handle focus/pointer entry before jQuery can process it.
document.addEventListener('mouseover', event => handleInteraction(event, true), true);
window.addEventListener('focus', event => handleInteraction(event, true), true);
// Schedule hide checks when focus or the pointer leaves the trigger or tooltip.
document.addEventListener('mouseout', event => handleInteraction(event, false), true);
window.addEventListener('blur', event => handleInteraction(event, false), true);

function findVisibleTooltips(modal: Element | null): TooltipState[] {
  return [...trackedTooltips.values()].filter(
    state =>
      state.trigger.closest('.modal') === modal && isCurrent(state) && isVisible(state),
  );
}

/**
 * Force tooltips to hide.
 * @param preventReopening - If true, block reopening (e.g. after Escape dismissal) until a fresh interaction
 */
function dismiss(tooltips: readonly TooltipState[], preventReopening = false): void {
  for (const state of tooltips) {
    state.dismissed = preventReopening;
    hide(state, true);
  }
}

/** Keep this modal open while Escape remains held after dismissing a tooltip. */
let heldEscapeModal: Element | null = null;

/** Track the ESC event currently protecting its modal from closing. */
let modalEscapeProtection: {
  event: KeyboardEvent;
  modal: Element;
} | null = null;

document.addEventListener('keydown', event => {
  if (event.key !== 'Escape' || event.isComposing) {
    return;
  }
  const modal = event.target instanceof Element ? event.target.closest('.modal') : null;
  const visible = findVisibleTooltips(modal);
  const hasTooltip = visible.length > 0;
  if (!event.repeat) {
    heldEscapeModal = hasTooltip ? modal : null;
  }
  if (modal && (hasTooltip || (event.repeat && heldEscapeModal === modal))) {
    modalEscapeProtection = { event, modal };
  }
  if (hasTooltip) {
    dismiss(visible, true);
  }
}, true);

document.addEventListener('keyup', event => {
  if (event.key === 'Escape') {
    heldEscapeModal = null;
    modalEscapeProtection = null;
  }
}, true);
window.addEventListener('blur', () => {
  heldEscapeModal = null;
  modalEscapeProtection = null;
});

/* Handling modal close */
$body.on(`hide.bs.modal${namespace}`, '.modal', event => {
  const modal: EventTarget = event.target;
  if (!(modal instanceof HTMLElement) || !modal.matches('.modal')) {
    return;
  }
  if (modalEscapeProtection?.modal === modal && modalEscapeProtection.event.eventPhase !== Event.NONE) {
    event.preventDefault();
    return;
  }
  queueMicrotask(
    () => {
      if (!event.isDefaultPrevented()) {
        dismiss(findVisibleTooltips(modal));
      }
    });
});

/* Removed tooltip cleanup */
new MutationObserver(records => {
  if (!records.some(
    record => record.removedNodes.length > 0)) {
    return;
  }
  for (const state of trackedTooltips.values()) {
    if (!isCurrent(state) || (state.tip && !state.tip.isConnected)) {
      clearTooltip(state, true);
    }
  }
}).observe(document.body, { childList: true, subtree: true });

/* Bootstrap tooltip initialisation */
$body.tooltip({
  selector,
  trigger: 'hover focus',
  animation: false,
  delay: { show: 0, hide: 0 },
});
