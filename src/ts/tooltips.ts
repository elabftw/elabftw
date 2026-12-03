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
 * Temporary Bootstrap 4 tooltip extension to help meet WCAG 2.2 AA
 * success criterion 1.4.13: Content on Hover or Focus.
 *
 * After migrating to Bootstrap 6 and verifying tooltip accessibility,
 * remove this file and replace its builder.js entry with:
 * 'bootstrap/js/src/tooltip.js'.
 *
 * See https://getbootstrap.com/docs/6.0/components/tooltip/
 */

/* Bootstrap 4 types and helpers. */

// jQuery's types don't include Bootstrap's delegated tooltip options.
interface BootstrapTooltipOptions {
  selector: string;
  trigger: string;
  delay: {
    show: number;
    hide: number;
  };
}

type BootstrapTooltipCollection = JQuery<HTMLElement> & {
  tooltip(options: BootstrapTooltipOptions): JQuery<HTMLElement>;
};

interface BootstrapTooltipInstance {
  getTipElement(): HTMLElement;
}

interface TooltipRegistration {
  instance: BootstrapTooltipInstance;
  cleanup(): void;
}

const tooltipSelector = '[data-bs-toggle="tooltip"]';
const $body = $(document.body) as BootstrapTooltipCollection;
const namespace = '.tooltipAccessibility';
const hideDelay = 100;
const registrations = new WeakMap<HTMLElement, TooltipRegistration>();
const originalDescriptions = new WeakMap<HTMLElement, string | null>();
let isDismissing = false;

function getTooltipInstance(trigger: HTMLElement): BootstrapTooltipInstance | undefined {
  return $(trigger).data('bs.tooltip') as BootstrapTooltipInstance | undefined;
}

function getTooltipElement(trigger: HTMLElement): HTMLElement | null {
  const tip = getTooltipInstance(trigger)?.getTipElement();
  return tip?.isConnected ? tip : null;
}

/* Tooltip interactions and delegated setup. */

// Attach our handlers when Bootstrap first shows each tooltip.
function setupTooltipAccessibility(trigger: HTMLElement): void {
  const instance = getTooltipInstance(trigger);
  if (!instance) {
    return;
  }

  const previous = registrations.get(trigger);
  if (previous?.instance === instance) {
    return;
  }

  // Reattach our listeners if Bootstrap replaces an instance on the same button.
  previous?.cleanup();

  const controller = new AbortController();
  const $trigger = $(trigger);
  let leaveTimer: number | undefined;

  const cancelLeave = (): void => {
    window.clearTimeout(leaveTimer);
    leaveTimer = undefined;
  };

  const hideIfInactive = (): void => {
    if (
      !trigger.matches(':hover, :focus-visible') &&
      !getTooltipElement(trigger)?.matches(':hover')
    ) {
      $trigger.tooltip('hide');
    }
  };

  const scheduleHide = (): void => {
    cancelLeave();
    leaveTimer = window.setTimeout(hideIfInactive, hideDelay);
  };

  // Allow time to move the pointer from the button onto its tooltip.
  trigger.addEventListener('mouseenter', cancelLeave, {signal: controller.signal});

  // A mouse click can leave the button focused after the pointer moves away.
  trigger.addEventListener('mouseleave', () => {
    if (trigger.matches(':focus:not(:focus-visible)')) {
      scheduleHide();
    }
  }, {signal: controller.signal});

  // Bootstrap creates the tooltip bubble when it is first shown.
  $trigger.on(`inserted.bs.tooltip${namespace}`, () => {
    const tip = getTooltipElement(trigger);
    if (!tip) {
      return;
    }
    // Keep existing descriptions without repeating the button's accessible name.
    const original = originalDescriptions.get(trigger) ?? '';
    const label = trigger.getAttribute('aria-label')?.replace(/\s+/g, ' ').trim();
    const tooltipText = tip.querySelector('.tooltip-inner')?.textContent
      ?.replace(/\s+/g, ' ').trim();

    const duplicate = Boolean(label && label === tooltipText);
    const description = duplicate ? original : `${original} ${tip.id}`.trim();

    if (description) {
      trigger.setAttribute('aria-describedby', description);
    } else {
      trigger.removeAttribute('aria-describedby');
    }

    tip.addEventListener('mouseenter', cancelLeave, {signal: controller.signal});
    tip.addEventListener('mouseleave', scheduleHide, {signal: controller.signal});
  });

  // Keep it open while keyboard-focused or while the bubble is hovered.
  $trigger.on(`hide.bs.tooltip${namespace}`, event => {
    if (!getTooltipElement(trigger)?.classList.contains('show')) {
      event.preventDefault();
      return;
    }
  
    const active =
      trigger.matches(':focus-visible') ||
      getTooltipElement(trigger)?.matches(':hover');

    if (!isDismissing && active) {
      event.preventDefault();
      return;
    }

    cancelLeave();
  });

  // Bootstrap removes aria-describedby on hide, so restore the original value.
  $trigger.on(`hidden.bs.tooltip${namespace}`, () => {
    cancelLeave();
  
    const original = originalDescriptions.get(trigger);
    if (original === undefined) {
      return;
    }
    if (original === null) {
      trigger.removeAttribute('aria-describedby');
    } else {
      trigger.setAttribute('aria-describedby', original);
    }

    originalDescriptions.delete(trigger);
  });

  registrations.set(trigger, {
    instance,
    cleanup: () => {
      cancelLeave();
      controller.abort();
      $trigger.off(namespace);
    },
  });
}

// Delegation also works for buttons added after page load.
$body.on(`show.bs.tooltip${namespace}`, event => {
  const target: EventTarget = event.target;
  if (target instanceof HTMLElement && target.matches(tooltipSelector)) {
    if (!originalDescriptions.has(target)) {
      originalDescriptions.set(target, target.getAttribute('aria-describedby'));
    }
    setupTooltipAccessibility(target);
  }
});

// Bootstrap still handles positioning and the initial hover/focus events.
// Removing a visible trigger still requires Bootstrap's normal cleanup.
$body.tooltip({
  selector: tooltipSelector,
  trigger: 'hover focus',
  delay: {show: 0, hide: hideDelay},
});

/* Keyboard and modal dismissal. */

// Allow Escape and modal closing to hide even keyboard-focused tooltips.
function dismissTooltips(triggers: readonly HTMLElement[]): void {
  isDismissing = true;
  try {
    for (const trigger of triggers) {
      $(trigger).tooltip('hide');
    }
  } finally {
    isDismissing = false;
  }
}

// Bootstrap closes modals on Escape, even if the keydown was cancelled.
// Track the modal so we can prevent its hide event instead.
let escapeProtectedModal: Element | null = null;

document.addEventListener('keydown', event => {
  if (event.key !== 'Escape' || event.isComposing) {
    return;
  }

  const target = event.target instanceof Element ? event.target : null;
  const modal = target?.closest('.modal') ?? null;

  // Keep the modal open while Escape is held down, but still allow other widgets to receive the keydown.
  if (modal && event.repeat && escapeProtectedModal === modal) {
    return;
  }
  const visible = Array.from(
    document.querySelectorAll<HTMLElement>(tooltipSelector),
  ).filter(trigger =>
    trigger.closest('.modal') === modal &&
    getTooltipElement(trigger)?.classList.contains('show') === true,
  );

  if (visible.length === 0) {
    return;
  }

  if (modal) {
    escapeProtectedModal = modal;
  }

  dismissTooltips(visible);
}, {capture: true});

// Reset the modal tracking when the Escape key is released or the window loses focus.
document.addEventListener('keyup', event => {
  if (event.key === 'Escape') {
    escapeProtectedModal = null;
  }
}, {capture: true});

window.addEventListener('blur', () => {
  escapeProtectedModal = null;
});

// Cancel the modal hide, not the Escape keydown, so other widgets still receive it.
$(document).on(`hide.bs.modal${namespace}`, event => {
  const modal: EventTarget = event.target;
  if (!(modal instanceof HTMLElement) || !modal.matches('.modal')) {
    return;
  }

  if (escapeProtectedModal === modal) {
    event.preventDefault();
    return;
  }

  if (event.isDefaultPrevented()) {
    return;
  }

  // A normal modal close should also dismiss its tooltips.
  const modalTooltips = Array.from(
    modal.querySelectorAll<HTMLElement>(tooltipSelector),
  );
  dismissTooltips(modalTooltips);
});
