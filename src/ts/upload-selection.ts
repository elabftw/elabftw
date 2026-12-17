/**
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { ApiC } from './api';
import { on } from './handlers';

type Point = { x: number; y: number };

export function initUploadSelection(root: HTMLElement, endpoint: string, reload: () => Promise<void>) {
  const selected = new Set<string>();
  let moveInProgress = false;
  let draggedSelection: HTMLElement[] = [];
  let activeHeader: HTMLElement | undefined;
  // Sortable's helper clone can already be in the grid when its start callback runs.
  const items = () => Array.from(root.querySelectorAll<HTMLElement>('[id^="uploadDiv_"][data-upload-item]:not(.ui-sortable-helper)'));

  function render(updateToolbar = true): void {
    const toolbar = root.querySelector<HTMLElement>('[data-upload-toolbar]');
    if (!toolbar) return;
    root.querySelectorAll<HTMLInputElement>('[data-upload-checkbox]').forEach(input => {
      input.checked = selected.has(input.dataset.uploadCheckbox);
      input.closest('[data-upload-item]').classList.toggle('upload-selected', input.checked);
    });
    if (!updateToolbar) return;
    toolbar.hidden = selected.size === 0;
    const counter = toolbar.querySelector<HTMLElement>('[data-upload-selection-count]');
    const text = selected.size === 1 ? counter.dataset.singular : counter.dataset.plural;
    counter.textContent = text.replace('%d', String(selected.size));
  }

  function refresh(): void {
    const available = new Set(items().map(item => item.dataset.uploadItem));
    selected.forEach(id => {
      if (!available.has(id)) selected.delete(id);
    });
    render();
  }

  root.addEventListener('change', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.hasAttribute('data-upload-checkbox')) return;
    if (input.checked) selected.add(input.dataset.uploadCheckbox);
    else selected.delete(input.dataset.uploadCheckbox);
    render();
  });

  root.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || selected.size === 0 || root.querySelector('.dropdown.show')) return;
    selected.clear();
    render();
  });

  root.addEventListener('pointerdown', event => {
    const target = event.target as HTMLElement;
    const grid = target.closest<HTMLElement>('.upload-grid');
    if (event.button !== 0 || event.pointerType === 'touch' || target !== grid || !root.querySelector('[data-upload-toolbar]')) return;
    event.preventDefault();

    const start = { x: event.pageX, y: event.pageY };
    const saved = event.shiftKey || event.ctrlKey || event.metaKey ? new Set(selected) : new Set<string>();
    const candidates = items().filter(item => item.classList.contains('upload-tile') && item.getClientRects().length);
    const outline = document.createElement('div');
    outline.className = 'upload-marquee';
    outline.setAttribute('aria-hidden', 'true');
    let destination: Point | undefined;

    function paint(): void {
      if (!destination) return;
      const startX = start.x - window.scrollX;
      const startY = start.y - window.scrollY;
      const left = Math.min(startX, destination.x);
      const top = Math.min(startY, destination.y);
      const right = Math.max(startX, destination.x);
      const bottom = Math.max(startY, destination.y);
      Object.assign(outline.style, { left: left + 'px', top: top + 'px', width: right - left + 'px', height: bottom - top + 'px' });
      selected.clear();
      saved.forEach(id => selected.add(id));
      candidates.forEach(item => {
        const rect = item.getBoundingClientRect();
        if (rect.left < right && rect.right > left && rect.top < bottom && rect.bottom > top) {
          selected.add(item.dataset.uploadItem);
        }
      });
      // Keep the grid in place until the rectangle has been released.
      render(false);
    }

    function track(move: PointerEvent): void {
      if (move.pointerId !== event.pointerId) return;
      if (!destination) {
        if (Math.hypot(move.pageX - start.x, move.pageY - start.y) < 4) return;
        grid.append(outline);
      }
      destination = { x: move.clientX, y: move.clientY };
      paint();
    }

    function end(stop: PointerEvent): void {
      if (stop.pointerId !== event.pointerId) return;
      if (stop.type === 'pointerup' && destination) {
        track(stop);
      } else {
        selected.clear();
        saved.forEach(id => selected.add(id));
      }
      outline.remove();
      render();
      grid.removeEventListener('pointermove', track);
      grid.removeEventListener('lostpointercapture', end);
      grid.removeEventListener('pointerup', end);
      grid.removeEventListener('pointercancel', end);
      window.removeEventListener('scroll', paint, true);
    }

    grid.setPointerCapture(event.pointerId);
    grid.addEventListener('pointermove', track);
    grid.addEventListener('pointerup', end);
    grid.addEventListener('pointercancel', end);
    grid.addEventListener('lostpointercapture', end);
    window.addEventListener('scroll', paint, true);
  });

  function clear(): void {
    selected.clear();
    render();
  }

  on('move-upload-selection', async el => {
    if (moveInProgress || selected.size === 0) return;
    const groupId = el.dataset.groupid;
    const target = Array.from(root.querySelectorAll<HTMLElement>('.uploads-sortable')).find(group => group.dataset.groupid === groupId);
    const batch = items().filter(item => selected.has(item.dataset.uploadItem));
    const remaining = Array.from(target?.querySelectorAll<HTMLElement>(':scope > [data-upload-item]') ?? [])
      .filter(item => !selected.has(item.dataset.uploadItem));
    const ids = [...remaining, ...batch].map(item => Number(item.dataset.uploadItem));
    moveInProgress = true;
    try {
      await ApiC.patch(endpoint, { grouped_ordering: [{ group_id: groupId ? Number(groupId) : null, upload_ids: ids }] });
      clear();
      await reload();
    } catch {
      // The API client displays the error and the selection stays available for a retry.
    } finally {
      moveInProgress = false;
    }
  });

  function headerAt(x: number, y: number): HTMLElement | undefined {
    return Array.from(root.querySelectorAll<HTMLElement>('[data-upload-drop-group]')).find(header => {
      if (!header.getClientRects().length) return false;
      const rect = header.getBoundingClientRect();
      return x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
    });
  }

  return {
    refresh,
    start(item: HTMLElement): void {
      draggedSelection = selected.has(item.dataset.uploadItem)
        ? items().filter(candidate => selected.has(candidate.dataset.uploadItem))
        : [item];
    },
    drag(x: number, y: number): void {
      const header = headerAt(x, y);
      if (header === activeHeader) return;
      activeHeader?.classList.remove('upload-drop-group-active');
      activeHeader = header;
      activeHeader?.classList.add('upload-drop-group-active');
    },
    drop(item: HTMLElement, x: number, y: number, moved: boolean): boolean {
      activeHeader?.classList.remove('upload-drop-group-active');
      activeHeader = undefined;
      const batch = draggedSelection;
      draggedSelection = [];
      if (moveInProgress || !batch.length) return false;
      const header = headerAt(x, y);
      const target = header?.closest('.upload-group')?.querySelector('.uploads-sortable');
      if (target) {
        target.append(...batch);
        return true;
      }
      if (!moved || batch.length < 2) return false;
      // Replace the anchor in its new position with the selected files in their original order.
      const marker = document.createComment('');
      item.before(marker);
      batch.forEach(file => file.remove());
      marker.replaceWith(...batch);
      return true;
    },
  };
}
