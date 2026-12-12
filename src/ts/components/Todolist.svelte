<script lang='ts'>
  /**
   * @author Nicolas CARPi / Deltablot
   * @copyright 2026 Nicolas CARPi
   * @see https://www.elabftw.net Official website
   * @license AGPL-3.0
   * @package elabftw
   */
  import { onMount, tick } from 'svelte';
  import { ApiC } from '../api';
  import i18next from '../i18n';
  import { Model } from '../interfaces';
  import { Malle } from '@deltablot/malle';
  import { slide } from 'svelte/transition';
  import { makeSortableGreatAgain } from '../misc';

  const t = i18next.t.bind(i18next);
  let malleable: Malle | null = null;

  function setupMalle(): void {
    malleable = new Malle({
      before: (original) => original.classList.contains('editable'),
      inputClasses: ['form-control'],
      fun: async (value, original) => {
        const id = original.dataset.id;
        if (!id) {
          throw new Error('Missing todo id on editable element');
        }

        const resp = await ApiC.patch(`${Model.Todolist}/${id}`, { content: value });
        const json = await resp.json();
        return json.body;
      },
      returnedValueIsTrustedHtml: false,
      listenOn: '.todoItem',
      tooltip: t('click-to-edit'),
    });

    malleable.listen();
  }

  type Todo = {
    id: number;
    body: string;
  };

  let items: Todo[] = [];
  let draft = '';

  async function create(): Promise<void> {
    const content = draft.trim();
    if (!content) return;

    await ApiC.post(`${Model.Todolist}`, { notifOnSaved: 0, content });
    draft = '';
    await load();
  }

  async function destroy(id: number): Promise<void> {
    await ApiC.delete(`${Model.Todolist}/${id}`);
    items = items.filter(item => item.id !== id);
  }

  async function complete(input: HTMLInputElement, id: number): Promise<void> {
    input.disabled = true;
    try {
      await destroy(id);
    } catch {
      input.checked = false;
      input.disabled = false;
    }
  }

  async function load(): Promise<void> {
    items = await ApiC.getJson(Model.Todolist) as Todo[];
    await tick(); // wait until {#each} has rendered
    setupMalle();
    makeSortableGreatAgain();
  }

  onMount(() => {
    void load();
  });
</script>

<div class='input-group mb-2'>
  <input
    class='form-control'
    bind:value={draft}
    on:keydown={(e) => e.key === 'Enter' && create()}
    placeholder={t('add-task')}
  />
  <div class='input-group-append'>
    <button type='button' class='btn btn-primary' on:click={create} aria-label={t('add')}>
      <i class='fas fa-plus fa-fw' title={t('add')}></i>
    </button>
  </div>
</div>

{#if items.length === 0}
  <p class='mb-0'>{t('no-tasks-yet')}</p>
{:else}
  <ul class='list-group sortable' data-axis='y' data-table='todolist'>
    {#each items as item (item.id)}
      <li class='list-group-item border-0 d-flex align-items-center' id='todoItem_{item.id}' out:slide|global={{duration: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 280}}>
        <span class='draggable sortableHandle mr-1'>
          <i class='fas fa-grip-vertical fa-fw' aria-hidden='true'></i>
        </span>
        <input type='checkbox' class='mr-2 flex-shrink-0' title={t('done')} aria-label={`${t('done')}: ${item.body}`} on:change={(e) => complete(e.currentTarget, item.id)} />
        <span class='editable todoItem flex-grow-1' data-id={item.id}>{item.body}</span>
      </li>
    {/each}
  </ul>
{/if}
