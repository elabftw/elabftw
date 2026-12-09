/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { Model } from './interfaces';
import SidePanel from './SidePanel.class';
import { ApiC } from './api';

export default class FavTag extends SidePanel {

  constructor() {
    super(Model.FavTag);
    this.panelId = 'favtagsPanel';
  }

  // ADD A TAG AS FAVORITE
  create(content: string): Promise<Response> {
    return ApiC.post(Model.FavTag, {tag: content });
  }

  init(): void {
    const panel = document.getElementById(this.panelId);
    if (!panel) return;
    const form = panel.querySelector<HTMLFormElement>('#createFavTagForm');
    const input = panel.querySelector<HTMLInputElement>('#createFavTagInput');
    const submit = form.querySelector<HTMLButtonElement>('button');
    const filter = panel.querySelector<HTMLInputElement>('#filterFavTags');
    const list = panel.querySelector('#favtagsTagsDiv');
    const status = panel.querySelector<HTMLElement>('#favtagsStatus');
    const template = panel.querySelector<HTMLTemplateElement>('#favtagRow');
    let request = 0;
    const applyFilter = () => list.querySelectorAll<HTMLElement>('li').forEach(row => {
      row.hidden = !row.textContent.toLowerCase().includes(filter.value.trim().toLowerCase());
    });
    const load = async () => {
      const current = ++request;
      if (!list.childElementCount) status.textContent = status.dataset.loading;
      try {
        const tags = await ApiC.getJson<{tags_id: number; tag: string}[]>(Model.FavTag);
        if (current !== request) return;
        const selected = new URLSearchParams(location.search).getAll('tags[]');
        list.replaceChildren(...tags.map(tag => {
          const row = template.content.firstElementChild.cloneNode(true) as HTMLElement;
          const name = row.querySelector<HTMLElement>('[data-favtag-name]');
          name.textContent = tag.tag;
          name.dataset.tag = tag.tag;
          name.classList.toggle('selected', selected.includes(tag.tag));
          row.querySelectorAll<HTMLAnchorElement>('a').forEach(link => {
            const url = new URL(link.getAttribute('href'), document.baseURI);
            url.searchParams.append('tags[]', tag.tag);
            link.href = url.href;
          });
          const remove = row.querySelector('button');
          remove.setAttribute('aria-label', `${remove.title}: ${tag.tag}`);
          remove.addEventListener('click', async () => {
            if (!confirm(remove.dataset.confirm)) return;
            remove.disabled = true;
            try {
              await ApiC.delete(`${Model.FavTag}/${tag.tags_id}`);
              await load();
            } catch {
              remove.disabled = false;
            }
          });
          return row;
        }));
        status.textContent = tags.length ? '' : status.dataset.empty;
        applyFilter();
      } catch {
        if (current === request) status.textContent = status.dataset.error;
      }
    };
    filter.addEventListener('input', applyFilter);
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const tag = input.value.trim();
      if (!tag || submit.disabled) return;
      submit.disabled = true;
      try {
        await this.create(tag);
        input.value = '';
        filter.value = '';
        await load();
      } catch {
        // ApiC displays the error; keep the input for correction.
      } finally {
        submit.disabled = false;
      }
    });
    window.addEventListener('entity-filters-changed', () => {
      const selected = new URLSearchParams(location.search).getAll('tags[]');
      list.querySelectorAll<HTMLElement>('[data-favtag-name]').forEach(name => {
        name.classList.toggle('selected', selected.includes(name.dataset.tag ?? ''));
      });
    });
    panel.addEventListener('sidebar-flyout-open', () => void load());
    if (!panel.hidden) void load();
  }

  reveal(): void {
    document.dispatchEvent(new CustomEvent('sidebar-panel-open', {detail: this.panelId}));
  }

  toggle(): void {
    this.reveal();
  }
}
