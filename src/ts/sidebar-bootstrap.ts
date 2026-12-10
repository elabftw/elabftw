/**
 * @copyright 2026 Deltablot
 * @license AGPL-3.0
 */
import { COMPACT, MOBILE_QUERY, initSidebarNavigation, readSidebarWidth } from './sidebar-navigation';

// Restore the width before the first paint. Twig already renders the navigation,
// so there is no placeholder, hidden navbar, or DOM reconstruction to wait for.
const script = document.currentScript as HTMLScriptElement | null;
const userId = Number(script?.dataset.sidebarUser);
const teamId = Number(script?.dataset.sidebarTeam);
const root = document.documentElement;
if (root.classList.contains('has-workspace-sidebar') && Number.isSafeInteger(userId) && userId >= 0 && Number.isSafeInteger(teamId)) {
  const width = readSidebarWidth(userId);
  root.style.setProperty('--sidebar-width', `${width}px`);
  root.style.setProperty('--navbar-height', '48px');
  root.classList.toggle('workspace-sidebar-compact', width === COMPACT && !window.matchMedia(MOBILE_QUERY).matches);

  // Hydrate as soon as the parser has emitted all of the navigation, rather than
  // waiting for the deferred main bundle. Static links are visible in the meantime.
  const init = () => {
    observer.disconnect();
    initSidebarNavigation(userId, teamId);
  };
  const observer = new MutationObserver(() => {
    if (document.getElementById('workspace-sidebar-ready')) init();
  });
  observer.observe(root, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', init, { once: true });
}
