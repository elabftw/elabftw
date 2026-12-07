/**
 * @copyright 2026 Deltablot
 * @license AGPL-3.0
 */
import { readSidebarWidth } from './sidebar-layout';

// This small, non-deferred entry runs before the body is parsed. No inline JS
// is needed, and the full application bundle remains deferred.
const script = document.currentScript as HTMLScriptElement | null;
const userId = Number(script?.dataset.sidebarUser);
const root = document.documentElement;
if (Number.isSafeInteger(userId) && userId > 0 && typeof HTMLDialogElement !== 'undefined' && 'showModal' in HTMLDialogElement.prototype) {
  root.style.setProperty('--sidebar-width', `${readSidebarWidth(userId)}px`);
  root.style.setProperty('--navbar-height', '48px');
  root.classList.add('workspace-sidebar-pending');

  // If the main bundle failed or did not initialize the sidebar, restore the
  // original layout instead of leaving a blank navigation indefinitely.
  document.addEventListener('DOMContentLoaded', () => {
    if (!root.classList.contains('workspace-sidebar-pending')) return;
    root.classList.remove('workspace-sidebar-pending');
    if (!root.classList.contains('has-workspace-sidebar')) {
      root.style.removeProperty('--sidebar-width');
      root.style.removeProperty('--navbar-height');
    }
  }, {once: true});
} else {
  root.classList.remove('workspace-sidebar-pending');
}
