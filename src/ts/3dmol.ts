/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

import type { GLViewer } from '3dmol';

// Only one attachment can be displayed in the grid modal at a time.
let viewer: GLViewer | undefined;
let request: AbortController | undefined;

export function destroyMoleculeViewer(): void {
  request?.abort();
  request = undefined;
  viewer?.destroy();
  viewer = undefined;
}

export function setMoleculeStyle(style: string): void {
  viewer?.setStyle({}, {[style]: style === 'cartoon' ? {color: 'spectrum'} : {}}).render();
}

export async function displayMoleculeViewer(element: HTMLElement): Promise<void> {
  destroyMoleculeViewer();
  if (!element.dataset.href) return;
  const url = new URL(element.dataset.href, window.location.href);
  request = new AbortController();
  const { signal } = request;
  try {
    const [library, response] = await Promise.all([import('3dmol'), fetch(url, {signal})]);
    if (!response.ok) throw new Error(`Could not load molecule: ${response.status}`);
    const molecule = await response.text();
    if (signal.aborted || !element.isConnected) return;

    viewer = library.createViewer(element, {backgroundColor: 'white'});
    const extension = url.searchParams.get('name')?.split('.').pop()?.toLowerCase();
    viewer.addModel(molecule, extension);
    viewer.setStyle({}, extension === 'pdb' ? {cartoon: {color: 'spectrum'}} : {stick: {}});
    viewer.zoomTo();
    viewer.render();
  } catch (error) {
    if (signal.aborted) return;
    destroyMoleculeViewer();
    throw error;
  }
}
