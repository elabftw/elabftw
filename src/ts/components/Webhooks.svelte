<script lang='ts'>
  /**
   * @author Moritz IHLER
   * @copyright 2026 Nicolas CARPi
   * @see https://www.elabftw.net Official website
   * @license AGPL-3.0
   * @package elabftw
   */
  import { onMount, tick } from 'svelte';
  import { ApiC } from '../api';
  import i18next from '../i18n';
  import { WebhookEvent } from '../interfaces';
  import type { Webhook } from '../interfaces';
  import { toRelative } from '../misc';
  import { notify } from '../notify';

  type Draft = { name: string, url: string, events: string[] };

  let { endpoint } = $props<{ endpoint: string }>();

  let webhooks = $state<Webhook[]>([]);
  let isInitialLoading = $state(true);
  let loadError = $state('');
  // the id of the webhook being edited, 'new' when creating one, null when the form is closed
  let editing = $state<number | 'new' | null>(null);
  let draft = $state<Draft>({ name: '', url: '', events: [] });
  let formError = $state('');
  let isSubmitting = $state(false);
  // the secret is only in the page while the user is looking at it
  let shownSecret = $state<{ id: number, value: string } | null>(null);
  let nameInput = $state<HTMLInputElement>();
  let addButton = $state<HTMLButtonElement>();
  const editButtons = $state<Record<number, HTMLButtonElement>>({});
  // incremented for each request of the list, and each time a form is opened
  let lastListRequest = 0;
  let lastForm = 0;

  const uid = $props.id();
  const t = i18next.t.bind(i18next);
  const locale = document.getElementById('user-prefs')?.dataset.jslang ?? 'en';

  const eventLabels: Record<string, string> = {
    [WebhookEvent.ExperimentCreated]: t('webhook-event-experiment-created'),
    [WebhookEvent.ExperimentUpdated]: t('webhook-event-experiment-updated'),
    [WebhookEvent.ExperimentStatusChanged]: t('webhook-event-experiment-status-changed'),
    [WebhookEvent.ItemCreated]: t('webhook-event-item-created'),
    [WebhookEvent.ItemUpdated]: t('webhook-event-item-updated'),
    [WebhookEvent.ItemStatusChanged]: t('webhook-event-item-status-changed'),
  };

  function getDescription(): string {
    if (endpoint.startsWith('instance')) {
      return t('webhooks-description');
    }
    return endpoint.startsWith('teams') ? t('webhooks-description-team') : t('webhooks-description-user');
  }

  async function loadWebhooks(): Promise<void> {
    const request = ++lastListRequest;
    const list = await ApiC.getJson<Webhook[]>(endpoint);
    // answers can arrive in another order than the requests: an older list must not replace a newer one
    if (request === lastListRequest) {
      webhooks = list;
    }
  }

  async function openForm(webhook?: Webhook): Promise<void> {
    draft = { name: webhook?.name ?? '', url: webhook?.url ?? '', events: [...(webhook?.events ?? [])] };
    formError = '';
    lastForm++;
    editing = webhook?.id ?? 'new';
    await tick();
    nameInput?.focus();
  }

  // the focused element goes away with the form, so give the focus back to the button that opened it
  async function closeForm(): Promise<void> {
    const opener = editing;
    editing = null;
    await tick();
    (typeof opener === 'number' ? editButtons[opener] : addButton)?.focus();
  }

  async function submit(): Promise<void> {
    // the button is only disabled once the page is updated, which is too late for a second submit right after the first one
    if (isSubmitting) {
      return;
    }
    isSubmitting = true;
    formError = '';
    // the error is shown next to the fields, where it stays visible while the user fixes them
    const params = { ...$state.snapshot(draft), notifOnError: 0 };
    const submitted = editing;
    // another form can be opened before the answer is there, even for the same webhook, and it must be left alone
    const submittedForm = lastForm;
    const isStillOpen = (): boolean => editing !== null && lastForm === submittedForm;
    let newId: number | null = null;
    try {
      if (submitted === 'new') {
        newId = await ApiC.post2location(endpoint, params);
      } else {
        await ApiC.patch(`${endpoint}/${submitted}`, params);
      }
    } catch (error) {
      if (isStillOpen()) {
        formError = (error as Error).message;
      } else {
        notify.error(error as Error);
      }
      return;
    } finally {
      isSubmitting = false;
    }
    if (isStillOpen()) {
      await closeForm();
    }
    await loadWebhooks();
    // the receiver cannot verify anything without the secret, so it is the next thing the user needs
    if (newId !== null) {
      await showSecret(newId);
    }
  }

  async function toggleEnabled(webhook: Webhook): Promise<void> {
    await ApiC.patch(`${endpoint}/${webhook.id}`, { enabled: webhook.enabled ? 0 : 1 });
    await loadWebhooks();
  }

  async function deleteWebhook(webhook: Webhook): Promise<void> {
    if (!confirm(t('generic-delete-warning'))) {
      return;
    }
    await ApiC.delete(`${endpoint}/${webhook.id}`);
    if (editing === webhook.id) {
      editing = null;
    }
    if (shownSecret?.id === webhook.id) {
      shownSecret = null;
    }
    await loadWebhooks();
  }

  async function showSecret(id: number): Promise<void> {
    const { secret } = await ApiC.getJson<Webhook>(`${endpoint}/${id}`);
    shownSecret = { id, value: secret ?? '' };
  }

  async function toggleSecret(id: number): Promise<void> {
    if (shownSecret?.id === id) {
      shownSecret = null;
      return;
    }
    await showSecret(id);
  }

  // errors are already shown to the user by the api client
  function run(action: Promise<void>): void {
    action.catch(error => console.error(error));
  }

  onMount(async () => {
    try {
      await loadWebhooks();
    } catch (error) {
      loadError = (error as Error).message;
    } finally {
      isInitialLoading = false;
    }
  });
</script>

{#snippet form()}
  <form
    class='border rounded p-3'
    class:my-2={editing === 'new'}
    aria-label={editing === 'new' ? t('webhook-add') : t('webhook-edit')}
    data-cy='webhook-form'
    onsubmit={(event) => { event.preventDefault(); run(submit()); }}
  >
    <div class='form-row'>
      <div class='form-group col-md-4'>
        <label for={`${uid}-name`}>{t('name')}</label>
        <input
          bind:this={nameInput}
          bind:value={draft.name}
          id={`${uid}-name`}
          class='form-control'
          type='text'
          maxlength='255'
          autocomplete='off'
          data-cy='webhook-name'
        />
      </div>
      <div class='form-group col-md-8'>
        <label for={`${uid}-url`}>{t('webhook-url')}</label>
        <input
          bind:value={draft.url}
          id={`${uid}-url`}
          class='form-control'
          type='url'
          required
          maxlength='512'
          placeholder='https://example.org/webhook'
          autocomplete='off'
          spellcheck='false'
          data-cy='webhook-url'
        />
      </div>
    </div>

    <fieldset class='form-group'>
      <legend class='col-form-label'>{t('webhook-events')}</legend>
      {#each Object.entries(eventLabels) as [event, label] (event)}
        <div class='form-check'>
          <input
            bind:group={draft.events}
            id={`${uid}-${event}`}
            class='form-check-input'
            type='checkbox'
            value={event}
            autocomplete='off'
            data-cy={`webhook-event-${event}`}
          />
          <label class='form-check-label' for={`${uid}-${event}`}>{label}</label>
        </div>
      {/each}
    </fieldset>

    {#if formError}
      <p class='alert alert-danger' role='alert' data-cy='webhook-form-error'>{formError}</p>
    {/if}

    <button class='btn btn-primary' type='submit' disabled={isSubmitting} data-cy='webhook-save'>{t('save')}</button>
    <button class='btn btn-ghost' type='button' onclick={() => run(closeForm())} data-cy='webhook-cancel'>{t('cancel')}</button>
  </form>
{/snippet}

<div class='ps-3 mt-2'>
  <p class='text-body-secondary'>{getDescription()}</p>

  {#if isInitialLoading}
    <p>{t('loading')}…</p>
  {:else if loadError}
    <p class='alert alert-danger' role='alert'>{loadError}</p>
  {:else}
    {#if webhooks.length > 0}
      <div class='table-container'>
        <table class='table' aria-label={t('webhooks')} data-cy='webhooks-table'>
          <thead>
            <tr>
              <th scope='col'>{t('name')}</th>
              <th scope='col'>{t('webhook-events')}</th>
              <th scope='col'>{t('status')}</th>
              <th scope='col'><span class='visually-hidden'>{t('action')}</span></th>
            </tr>
          </thead>

          <tbody>
            {#each webhooks as webhook (webhook.id)}
              <tr data-cy='webhook-row'>
                <td data-label={t('name')}>
                  <div class='text-break'>{webhook.name}</div>
                  <div class='smallgray text-break'>{webhook.url}</div>
                </td>

                <td data-label={t('webhook-events')}>
                  <ul class='list-unstyled mb-0'>
                    {#each webhook.events as event (event)}
                      <li>{eventLabels[event] ?? event}</li>
                    {/each}
                  </ul>
                </td>

                <td data-label={t('status')}>
                  <!-- the badges are not span elements because the table sets the text color of these -->
                  {#if webhook.enabled}
                    <div class='badge text-bg-success'>{t('enabled')}</div>
                  {:else if webhook.disabled_at}
                    <div class='badge text-bg-danger'>{t('webhook-disabled-failures')}</div>
                    <div class='smallgray' title={webhook.disabled_at}>{toRelative(webhook.disabled_at, locale)}</div>
                  {:else}
                    <div class='badge text-bg-secondary'>{t('disabled')}</div>
                  {/if}
                  {#if webhook.consecutive_failures > 0}
                    <div>{t('webhook-consecutive-failures', { num: webhook.consecutive_failures })}</div>
                  {/if}
                  {#if webhook.last_error}
                    <div class='smallgray text-break' data-cy='webhook-last-error'>{t('webhook-last-error', { error: webhook.last_error, interpolation: { escapeValue: false } })}</div>
                  {/if}
                </td>

                <td class='text-nowrap text-end'>
                  <button
                    type='button'
                    class='btn btn-secondary btn-sm'
                    onclick={() => run(toggleEnabled(webhook))}
                    data-cy='webhook-toggle'
                  >
                    {webhook.enabled ? t('disable') : t('enable')}
                  </button>
                  <button
                    type='button'
                    class='btn btn-ghost'
                    title={t('webhook-secret')}
                    aria-label={t('webhook-secret')}
                    aria-expanded={shownSecret?.id === webhook.id}
                    onclick={() => run(toggleSecret(webhook.id))}
                    data-cy='webhook-secret-toggle'
                  >
                    <i class='fas fa-key fa-fw' aria-hidden='true'></i>
                  </button>
                  <button
                    bind:this={editButtons[webhook.id]}
                    type='button'
                    class='btn btn-ghost'
                    title={t('edit')}
                    aria-label={t('edit')}
                    onclick={() => run(openForm(webhook))}
                    data-cy='webhook-edit'
                  >
                    <i class='fas fa-pencil-alt fa-fw' aria-hidden='true'></i>
                  </button>
                  <button
                    type='button'
                    class='btn btn-danger-ghost'
                    title={t('delete')}
                    aria-label={t('delete')}
                    onclick={() => run(deleteWebhook(webhook))}
                    data-cy='webhook-delete'
                  >
                    <i class='fas fa-trash-alt fa-fw' aria-hidden='true'></i>
                  </button>
                </td>
              </tr>

              {#if shownSecret?.id === webhook.id}
                <tr>
                  <td colspan='4'>
                    <label for={`${uid}-secret`}>{t('webhook-secret')}</label>
                    <div class='input-group'>
                      <div class='input-group-prepend'>
                        <button
                          type='button'
                          class='btn btn-ghost'
                          title={t('copy')}
                          aria-label={t('copy')}
                          data-action='copy-to-clipboard'
                          data-target={`${uid}-secret`}
                          data-cy='webhook-copy'
                        >
                          <i class='fas fa-clone' aria-hidden='true'></i>
                        </button>
                      </div>
                      <input
                        id={`${uid}-secret`}
                        class='form-control'
                        type='text'
                        readonly
                        value={shownSecret.value}
                        autocomplete='off'
                        spellcheck='false'
                        data-cy='webhook-secret'
                      />
                    </div>
                    <p class='smallgray mb-0'>{t('webhook-secret-help')}</p>
                  </td>
                </tr>
              {/if}

              {#if editing === webhook.id}
                <tr>
                  <td colspan='4' class='border-0 p-0'>{@render form()}</td>
                </tr>
              {/if}
            {/each}
          </tbody>
        </table>
      </div>
    {:else}
      <p>{t('no-webhooks')}</p>
    {/if}

    {#if editing === 'new'}
      {@render form()}
    {:else}
      <button bind:this={addButton} type='button' class='btn btn-primary' onclick={() => run(openForm())} data-cy='webhook-add'>{t('webhook-add')}</button>
    {/if}
  {/if}
</div>
