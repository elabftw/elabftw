/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import { Model } from './interfaces';

export default class SidePanel {
  panelId: string;
  model: Model;

  constructor(model: Model) {
    this.model = model;
  }

  hide(): void {
    // Legacy navigation still uses a resized container; the workspace sidebar
    // keeps its utility panels inside the navigation.
    if (!document.documentElement.classList.contains('has-workspace-sidebar')) {
      $('#container').css('width', '100%').css('margin-left', 'auto');
    }
    // hide panel
    const panelId = document.getElementById(this.panelId);
    if (!panelId) return;
    panelId.toggleAttribute('hidden', true);
    // store the current state
    localStorage.removeItem('opened-sidepanel');
    const opener = document.getElementById(`${this.panelId}Opener`);
    opener.classList.add('btn-neutral');
    opener.classList.remove('btn-secondary');
    opener.setAttribute('aria-expanded', 'false');
  }

  show(): void {
    if (!document.documentElement.classList.contains('has-workspace-sidebar')) {
      $('#container').css('width', '76%').css('margin-left', 'max(24%, 330px)');
    }
    // show panel
    const panel = document.getElementById(this.panelId);
    panel.removeAttribute('hidden');
    if (panel.classList.contains('sidebar-inline-panel')) {
      document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: this.panelId}));
    }
    // store the current state
    localStorage.setItem('opened-sidepanel', this.model);
    const opener = document.getElementById(`${this.panelId}Opener`);
    opener.classList.add('btn-secondary');
    opener.classList.remove('btn-neutral');
    opener.setAttribute('aria-expanded', 'true');
  }

  // TOGGLE PANEL VISIBILITY
  toggle(): void {
    if (document.getElementById(this.panelId).hasAttribute('hidden')) {
      this.show();
    } else {
      this.hide();
    }
  }
}
