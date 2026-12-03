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

// jQuery UI also declares .tooltip(), but its options exclude Bootstrap's trigger and delay
interface BootstrapTooltipOptions {
  trigger: string;
  delay: {
    show: number;
    hide: number;
  };
}

type BootstrapTooltipCollection = JQuery<HTMLElement> & {
  tooltip(options: BootstrapTooltipOptions): JQuery<HTMLElement>;
};

// Use the newer attribute name to simplify migration to Bootstrap 6
const $tooltips = $('[data-bs-toggle="tooltip"]') as BootstrapTooltipCollection;
const namespace = '.tooltipAccessibility';
const hideDelay = 100;
let isDismissing = false;

interface BootstrapTooltipInstance {
  getTipElement(): HTMLElement;
}

function getTooltipElement(trigger: HTMLElement): HTMLElement | null {
  const instance = $(trigger).data('bs.tooltip') as BootstrapTooltipInstance | undefined;
  const tip = instance?.getTipElement();

  return tip?.isConnected ? tip : null;
}

function dismissTooltips($triggers: JQuery<HTMLElement>): void {
  isDismissing = true;
  try {
    $triggers.tooltip('hide');
  } finally {
    isDismissing = false;
  }
}

$tooltips.each((_, trigger) => {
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

  $trigger.on(`mouseenter${namespace}`, cancelLeave);

  // Keeps click-focused triggers active after mouseleave.
  $trigger.on(`mouseleave${namespace}`, () => {
    if (trigger.matches(':focus:not(:focus-visible)')) {
      scheduleHide();
    }
  });

  $trigger.on(`inserted.bs.tooltip${namespace}`, () => {
    const tip = getTooltipElement(trigger);
    if (!tip) {
      return;
    }

    $(tip)
      .off(namespace)
      .on(`mouseenter${namespace}`, cancelLeave)
      .on(`mouseleave${namespace}`, scheduleHide);
  });

  $trigger.on(`hide.bs.tooltip${namespace}`, event => {
    const active =
      trigger.matches(':focus-visible') ||
      getTooltipElement(trigger)?.matches(':hover');

    if (!isDismissing && active) {
      event.preventDefault();
      return;
    }

    cancelLeave();
  });


  $trigger.on(`hidden.bs.tooltip${namespace}`, cancelLeave);
});

$tooltips.tooltip({
  trigger: 'hover focus',
  delay: {show: 0, hide: hideDelay},
});

// Prevent pressing Escape key from dismissing both the tooltip and its modal in one go
let receivedEscape = false;

document.addEventListener('keydown', event => {
  if (event.key !== 'Escape' || event.isComposing) {
    return;
  }
  if (event.repeat && receivedEscape) {
    event.preventDefault();
    event.stopPropagation();
    return;
  }

  const target = event.target instanceof Element ? event.target : null;
  const modal = target?.closest('.modal') ?? null;
  const $visible = $tooltips.filter((_, trigger) =>
    trigger.closest('.modal') === modal &&
    getTooltipElement(trigger)?.classList.contains('show') === true,
  );

  if ($visible.length === 0) {
    return;
  }

  if (modal) {
    receivedEscape = true;
    event.preventDefault();
    event.stopPropagation();
  }

  dismissTooltips($visible);
}, {capture: true});

document.addEventListener('keyup', event => {
  if (event.key === 'Escape') {
    receivedEscape = false;
  }
}, {capture: true});

window.addEventListener('blur', () => {
  receivedEscape = false;
});

$(document).on(`hide.bs.modal${namespace}`, event => {
  if (event.isDefaultPrevented()) {
    return;
  }

  const modal: EventTarget = event.target;

  if (!(modal instanceof HTMLElement) || !modal.matches('.modal')) {
    return;
  }

  const $modalTooltips = $tooltips.filter((_, trigger) =>
    trigger.closest('.modal') === modal,
  );

  dismissTooltips($modalTooltips);
});
