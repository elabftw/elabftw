/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { Model } from './interfaces';

export default class SidePanel {
  panelId: string;
  model: Model;

  constructor(model: Model) {
    this.model = model;
  }

  hide(): void {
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
    // show panel
    const panel = document.getElementById(this.panelId);
    if (!panel) return;
    panel.removeAttribute('hidden');
    document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: this.panelId}));
    // store the current state
    localStorage.setItem('opened-sidepanel', this.model);
    const opener = document.getElementById(`${this.panelId}Opener`);
    opener.classList.add('btn-secondary');
    opener.classList.remove('btn-neutral');
    opener.setAttribute('aria-expanded', 'true');
  }

  reveal(): void {
    const panel = document.getElementById(this.panelId);
    if (!panel) return;
    if (panel.hidden) this.toggle();
    else this.show();
    panel.scrollIntoView({block: 'start'});
  }

  // TOGGLE PANEL VISIBILITY
  toggle(): void {
    const panel = document.getElementById(this.panelId);
    if (!panel) return;
    if (panel.hidden || !panel.getClientRects().length) {
      this.show();
    } else {
      this.hide();
    }
  }
}
