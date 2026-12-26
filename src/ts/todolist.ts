/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { mount } from 'svelte';
import Todolist from './components/Todolist.svelte';

const panel = document.getElementById('todolistPanel');
let mounted = false;

function load(): void {
  const host = document.getElementById('todolist');
  if (host && !mounted) {
    mount(Todolist, { target: host });
    mounted = true;
  }
}

// The compact flyout can open before this lazy-loaded module has arrived.
panel?.addEventListener('sidebar-flyout-open', load);
if (panel && !panel.hidden) load();
