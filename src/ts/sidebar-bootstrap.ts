/**
 * @copyright 2026 Deltablot
 * @license AGPL-3.0
 */
import { readSidebarWidth } from './sidebar-layout';
import { initSidebarNavigation } from './sidebar-navigation';

// This small, non-deferred entry runs before the body is parsed. No inline JS
// is needed, and the full application bundle remains deferred.
const script = document.currentScript as HTMLScriptElement | null;
const userId = Number(script?.dataset.sidebarUser);
const teamId = Number(script?.dataset.sidebarTeam);
const root = document.documentElement;
if (Number.isSafeInteger(userId) && userId > 0 && Number.isSafeInteger(teamId) && typeof HTMLDialogElement !== 'undefined' && 'showModal' in HTMLDialogElement.prototype) {
  root.style.setProperty('--sidebar-width', `${readSidebarWidth(userId)}px`);
  root.style.setProperty('--navbar-height', '48px');
  root.classList.add('workspace-sidebar-pending');

  // Initialize as soon as Twig has emitted the navigation and its utility
  // panels, independently of the deferred application bundle. Watching only
  // until the marker appears avoids scanning or waiting for the page body.
  const observer = new MutationObserver(() => {
    if (!document.getElementById('workspace-sidebar-ready')) return;
    observer.disconnect();
    initSidebarNavigation(userId, teamId);
  });
  observer.observe(root, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', () => {
    observer.disconnect();
    if (!root.classList.contains('workspace-sidebar-pending')) return;
    root.classList.remove('workspace-sidebar-pending');
    if (!root.classList.contains('has-workspace-sidebar')) {
      root.style.removeProperty('--sidebar-width');
      root.style.removeProperty('--navbar-height');
    }
  }, { once: true });
} else {
  root.classList.remove('workspace-sidebar-pending');
}
