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

  // The workspace sidebar opens the panel in its flyout, or in the mobile drawer.
  reveal(): void {
    document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: this.panelId}));
  }
}
