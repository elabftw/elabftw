/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

export async function displayMoleculeViewer(): Promise<void> {
  const elements = document.querySelectorAll<HTMLElement>(
    '.viewer_3Dmoljs:not([data-initialized])',
  );

  if (elements.length === 0) {
    return;
  }

  const $3Dmol = await get3dmol();

  await Promise.all(Array.from(elements).map(async element => {
    element.dataset.initialized = '1';
    try {
      const response = await fetch(element.dataset.href);
      if (!response.ok) {
        throw new Error(`Could not load molecule: ${response.status}`);
      }

      const molecule = await response.text();

      // The preview may have been closed or reopened while downloading.
      if (!element.isConnected) return;
      const viewer = $3Dmol.createViewer(element, {
        backgroundColor: 'white',
      });

      $3Dmol.viewers[element.id] = viewer;

      const extension = new URL(
        element.dataset.href,
        window.location.href,
      ).searchParams.get('name')?.split('.').pop();

      viewer.addModel(molecule, extension);

      viewer.setStyle(
        {},
        extension === 'pdb'
          ? { cartoon: { color: 'spectrum' } }
          : { stick: {} },
      );

      viewer.zoomTo();
      viewer.render();
    } catch (error) {
      delete element.dataset.initialized;
      throw error;
    }
  }));
}

export function get3dmol()
{
  return import('3dmol');
}
