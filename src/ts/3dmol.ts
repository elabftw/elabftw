/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

import type { GLViewer } from '3dmol';

const viewers = new WeakMap<HTMLElement, GLViewer>();

export function setMoleculeStyle(element: HTMLElement, style: string): void {
  viewers.get(element)?.setStyle({}, {[style]: style === 'cartoon' ? {color: 'spectrum'} : {}}).render();
}

export async function displayMoleculeViewer(element: HTMLElement, signal: AbortSignal): Promise<void> {
  if (!element.dataset.href) return;
  const url = new URL(element.dataset.href, window.location.href);
  const [library, response] = await Promise.all([import('3dmol'), fetch(url, {signal})]);
  if (!response.ok) throw new Error(`Could not load molecule: ${response.status}`);
  const molecule = await response.text();
  if (signal.aborted || !element.isConnected) return;

  const viewer = library.createViewer(element, {backgroundColor: 'white'});
  viewers.set(element, viewer);
  signal.addEventListener('abort', () => {
    viewers.delete(element);
    viewer.destroy();
  }, {once: true});
  const extension = url.searchParams.get('name')?.split('.').pop()?.toLowerCase();
  viewer.addModel(molecule, extension);
  viewer.setStyle({}, extension === 'pdb' ? {cartoon: {color: 'spectrum'}} : {stick: {}});
  viewer.zoomTo();
  viewer.render();
}
