/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import 'jquery-ui/ui/widgets/sortable';
import { ApiC } from './api';

type GroupedItemIdsKey = 'step_ids' | 'upload_ids';

interface GroupedSortableOptions {
  itemContainerSelector: string;
  itemHandleSelector: string;
  itemCancelSelector?: string;
  itemDragDistance?: number;
  itemIdPrefix: string;
  itemIdsKey: GroupedItemIdsKey;
  itemEndpoint: string;
  groupContainerSelector: string;
  groupItemSelector: string;
  groupHandleSelector: string;
  groupEndpoint: string;
  reload: () => Promise<void>;
  requireHandles?: boolean;
  itemDrag?: {
    runExclusive(operation: () => Promise<void>): Promise<void>;
    isBusy(): boolean;
    start(item: HTMLElement, helper: HTMLElement): void;
    drag(x: number, y: number): void;
    drop(item: HTMLElement, x: number, y: number, moved: boolean): boolean;
  };
}

/** Called again on DOM reloads; destroys existing handlers before reinstating them. */
export function createGroupedSortables(options: GroupedSortableOptions): () => void {
  let pending = false;
  let layoutChanged = false;

  const save = async (operation: () => Promise<Response>): Promise<void> => {
    const persist = async () => {
      try {
        await operation();
      } finally {
        await options.reload();
      }
    };
    // Hold the same lock as bulk actions until the new DOM is installed, even on failure.
    await (options.itemDrag ? options.itemDrag.runExclusive(persist) : persist()).catch(() => undefined);
  };

  const syncOrdering = (): void => {
    const groupedOrdering = Array.from(document.querySelectorAll<HTMLElement>(options.itemContainerSelector)).map(container => ({
      group_id: container.dataset.groupid ? parseInt(container.dataset.groupid, 10) : null,
      // The sortable helper and placeholder are transient and have no persisted identity.
      [options.itemIdsKey]: Array.from(container.querySelectorAll<HTMLElement>(
        ':scope > .countable:not(.ui-sortable-helper):not(.step-sortable-placeholder)',
      ))
        .filter(item => item.id.startsWith(options.itemIdPrefix))
        .map(item => item.id.slice(options.itemIdPrefix.length))
        .filter(id => /^[1-9]\d*$/.test(id))
        .map(Number),
    }));
    void save(() => ApiC.patch(options.itemEndpoint, {grouped_ordering: groupedOrdering}));
  };

  // A cross-group move fires events on the source and destination. Only send
  // the final state once, after the drag operation has completed.
  const scheduleSync = (): void => {
    if (options.itemDrag?.isBusy()) return;
    layoutChanged = true;
    if (pending) return;
    pending = true;
    queueMicrotask(() => {
      pending = false;
      syncOrdering();
    });
  };

  return (): void => {
    const itemSortables = $(options.itemContainerSelector);
    if (itemSortables.length && (!options.requireHandles || $(options.itemHandleSelector).length)) {
      itemSortables.each(function() {
        if ($(this).hasClass('ui-sortable')) $(this).sortable('destroy');
      });
      itemSortables.sortable({
        disabled: options.itemDrag?.isBusy() ?? false,
        connectWith: options.itemContainerSelector,
        items: '> .countable',
        handle: options.itemHandleSelector,
        // Sortable normally excludes buttons, including file previews and drag handles.
        cancel: options.itemCancelSelector ?? 'nonSortable',
        distance: options.itemDragDistance ?? 1,
        helper: 'clone',
        dropOnEmpty: true,
        forcePlaceholderSize: true,
        placeholder: 'step-sortable-placeholder',
        tolerance: 'pointer',
        start: (_, ui) => {
          if (!options.itemDrag) return;
          layoutChanged = false;
          options.itemDrag.start(ui.item[0], ui.helper[0]);
        },
        sort: event => {
          options.itemDrag?.drag(event.pageX - window.scrollX, event.pageY - window.scrollY);
        },
        stop: (event, ui) => {
          if (!options.itemDrag) return;
          if (options.itemDrag.drop(ui.item[0], event.pageX - window.scrollX, event.pageY - window.scrollY, layoutChanged)) {
            scheduleSync();
          }
        },
        receive: scheduleSync,
        update: scheduleSync,
      });
    }

    if (options.requireHandles && !$(options.groupHandleSelector).length) return;
    $(options.groupContainerSelector).each(function() {
      if ($(this).hasClass('ui-sortable')) $(this).sortable('destroy');
      $(this).sortable({
        disabled: options.itemDrag?.isBusy() ?? false,
        axis: 'y',
        items: `> ${options.groupItemSelector}`,
        handle: options.groupHandleSelector,
        cancel: 'nonSortable',
        helper: 'clone',
        forcePlaceholderSize: true,
        placeholder: 'step-group-sortable-placeholder',
        update: function() {
          const ordering = Array.from(this.querySelectorAll(`:scope > ${options.groupItemSelector}`))
            .map(group => parseInt((group as HTMLElement).dataset.groupid, 10));
          void save(() => ApiC.patch(options.groupEndpoint, {ordering}));
        },
      });
    });
  };
}
