/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import { Action as MalleAction, Malle } from '@deltablot/malle';
import '@fancyapps/fancybox/dist/jquery.fancybox.js';
import { Action, Model } from './interfaces';
import {
  listenForSpreadsheetMessages,
  loadInSpreadsheetEditor,
  replaceAttachment,
  requestSpreadsheetWorkbook,
  saveAsAttachment,
  sendSpreadsheetMessage,
} from './spreadsheet-utils';
import type { SpreadsheetWorkbook } from './spreadsheet-utils';
import { adjustHiddenState, collectForm, errorMessage, relativeMoment, reloadElements, toggleIcon } from './misc';
import { showTab } from './tabbed-sections';
import DOMPurify from 'dompurify';
import { displayPlasmidViewer } from './ove';
import { displayMoleculeViewer, setMoleculeStyle } from './3dmol';
import i18next from './i18n';
import { ApiC } from './api';
import { marked } from 'marked';
import Prism from 'prismjs';
import { Uploader } from './uploader';
import { entity } from './getEntity';
import { notify } from './notify';
import { read as readXlsx, utils as xlsxUtils } from '@e965/xlsx';
import { on } from './handlers';
import { createGroupedSortables } from './grouped-sortables';
import { initUploadSelection } from './upload-selection';
import { hideModal, onModalEventOnce, showModal } from './common';

type Cell = string | number | boolean | null;
let spreadsheetUpload: { id: number; name: string } | null = null;
let spreadsheetDirty = false;
let spreadsheetRevision = 0;
let spreadsheetDocumentRevision = 0;
let spreadsheetSaving = false;
const spreadsheetIframe = document.getElementById('spreadsheetIframe') as HTMLIFrameElement;
const replaceSpreadsheetButton = document.getElementById('spreadsheetReplaceAttachment') as HTMLButtonElement;
const saveSpreadsheetButton = document.getElementById('spreadsheetSaveAsAttachment') as HTMLButtonElement;
const uploadGroupsEndpoint = `${entity.type}/${entity.id}/upload_groups`;

async function reloadUploads(elementIds: string[] = ['uploadsDiv']): Promise<void> {
  await reloadElements(elementIds);
  adjustHiddenState();
}

async function blob2table(blob: Blob, container: HTMLDivElement, sheetName: string | null = null) {
  let wb;
  if (blob.type.includes('text/csv') || blob.type === '') {
    const csv = await blob.text();
    // type string will read it as UTF-8
    wb = readXlsx(csv, { type: 'string' });
  } else {
    const ab = await blob.arrayBuffer();
    wb = readXlsx(ab, { type: 'array' });
  }
  const ws = wb.Sheets[sheetName || wb.SheetNames[0]];

  // 2D array: rows of values (strings, numbers, booleans, null)
  const rows: Cell[][] = xlsxUtils.sheet_to_json(ws, { header: 1, raw: true, defval: '', blankrows: false });

  const table = document.createElement('table');
  table.classList.add('table');
  const tbody = document.createElement('tbody');

  for (const row of rows) {
    const tr = document.createElement('tr');
    for (const cell of row) {
      const td = document.createElement('td');
      td.textContent = cell == null ? '' : String(cell); // SAFE: no HTML parsing
      tr.appendChild(td);
    }
    tbody.appendChild(tr);
  }
  table.appendChild(tbody);
  container.replaceChildren(table);
}

on('rename-upload', (el: HTMLElement) => {
  const link = document.getElementById('upload-filename_' + el.dataset.uploadid);
  const filename = (link.querySelector('[data-upload-filename]') ?? link).textContent;
  const filenameInput = document.createElement('input');
  filenameInput.classList.add('form-control');
  filenameInput.value = filename;
  filenameInput.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      filenameInput.blur();
    }
  });
  filenameInput.addEventListener('blur', async () => {
    link.hidden = false;
    filenameInput.remove();
    if (filenameInput.value === filename) return;
    await ApiC.patch(`${uploadsEndpoint}/${el.dataset.uploadid}`, {real_name: filenameInput.value});
    // Refresh download URLs, preview type, captions and accessible labels together.
    await reloadUploads();
  }, {once: true});
  link.hidden = true;
  link.after(filenameInput);
  filenameInput.focus();
});


on('create-upload-group', (_, event: Event) => {
  event.preventDefault();
  const form = document.getElementById('addUploadGroupForm');
  if (!(form instanceof HTMLFormElement)) return;
  const params = collectForm(form);
  const title = String(params['title'] ?? '').trim();
  if (!title) return;
  ApiC.post(uploadGroupsEndpoint, {title}).then(() => reloadUploads());
});

on('upload-file-to-group', (el: HTMLElement) => {
  const input = document.getElementById(el.dataset.inputid);
  if (input instanceof HTMLInputElement) {
    input.click();
  }
});

document.getElementById('uploadsDiv')?.addEventListener('change', async event => {
  const input = event.target;
  if (!(input instanceof HTMLInputElement) || !input.classList.contains('upload-group-file-input')) return;

  const files = Array.from(input.files ?? []);
  if (files.length === 0) return;

  const groupId = input.dataset.groupid;
  let uploaded = false;
  for (const file of files) {
    const formData = new FormData();
    formData.append('file', file);
    if (groupId) {
      formData.append('group_id', groupId);
    }
    try {
      await ApiC.post(`${entity.type}/${entity.id}/${Model.Upload}`, formData);
      uploaded = true;
    } catch {
      break;
    }
  }
  input.value = '';
  if (uploaded) {
    await reloadUploads();
  }
});

on('destroy-upload-group', (el: HTMLElement) => {
  if (confirm(i18next.t('generic-delete-warning'))) {
    ApiC.delete(`${uploadGroupsEndpoint}/${el.dataset.id}`).then(() => reloadUploads());
  }
});

on('duplicate-upload', (el: HTMLElement) => {
  const uploadId = parseInt(el.dataset.uploadid, 10);
  ApiC.post(`${entity.type}/${entity.id}/${Model.Upload}/${uploadId}`, { action: Action.Duplicate })
    .then(() => reloadUploads());
});

on('toggle-uploads-layout', (el: HTMLElement) => {
  ApiC.patch(`${Model.User}/me`, { notifOnSaved: 0, uploads_layout: el.dataset.targetLayout })
    // toggler needs to be reloaded too so the target value will be updated
    .then(() => reloadUploads(['uploadsDiv', 'uploadsViewToggler']));
});

on('toggle-uploads-show-archived', async el => {
  if (!(el instanceof HTMLButtonElement)) return;
  const url = new URL(window.location.href);
  if (url.searchParams.has('state')) {
    url.searchParams.delete('state');
  } else {
    url.searchParams.set('state', '1,2');
  }
  // Keep the editor open and avoid cancelling in-flight upload requests on navigation.
  const previousUrl = window.location.href;
  el.disabled = true;
  try {
    history.replaceState(history.state, '', url);
    await reloadUploads(['uploadsDiv', 'uploadsCount']);
  } catch (error) {
    notify.error(errorMessage(error));
  } finally {
    // A successful fragment refresh replaces the toggle along with the grid.
    if (el.isConnected) {
      history.replaceState(history.state, '', previousUrl);
      el.disabled = false;
    }
  }
});

const gridModal = '#uploadGridModal';
let openUploadId: string | undefined;

const openPreviews = new Map<HTMLElement, AbortController>();

function mountUploadDetails(body: HTMLElement, template: HTMLTemplateElement): void {
  body.replaceChildren(document.importNode(template.content, true));
  malleableFilecomment.listen();
}

async function startUploadPreview(body: HTMLElement): Promise<void> {
  const request = new AbortController();
  openPreviews.set(body, request);
  const { signal } = request;
  try {
    const molecule = body.querySelector<HTMLElement>('.upload-molecule-viewer');
    if (molecule) await displayMoleculeViewer(molecule, signal);
    if (body.querySelector('.viewer-ove')) await displayPlasmidViewer(entity, body, signal);
    const preview = body.querySelector<HTMLDivElement>('[data-preview-format]');
    if (preview) {
      const download = body.querySelector<HTMLAnchorElement>('[data-upload-download]');
      await renderFilePreview(preview, download.href, preview.dataset.previewFormat, signal);
    }
  } catch (error) {
    if (!signal.aborted) {
      request.abort();
      notify.error(errorMessage(error));
    }
  }
}

function clearUploadDetails(body: HTMLElement): void {
  openPreviews.get(body)?.abort();
  openPreviews.delete(body);
  body.querySelectorAll<HTMLMediaElement>('audio, video').forEach(player => {
    player.pause();
    player.removeAttribute('src');
    player.load();
  });
  body.replaceChildren();
}

// Sorting and drag-and-drop move file rows independently of expanded details.
const detailsObserver = new MutationObserver(records => {
  const sections = new Set(records.map(record => record.target as HTMLTableSectionElement));
  for (const section of sections) {
    section.querySelectorAll<HTMLTableRowElement>(':scope > .upload-details-row').forEach(details => {
      const file = document.getElementById(details.dataset.fileRow);
      if (file && file.nextElementSibling !== details) file.after(details);
    });
  }
});

function toggleUploadDetails(el: HTMLElement): void {
  const id = el.dataset.toggleTarget;
  const body = document.getElementById(id);
  const expand = !body;
  el.setAttribute('aria-expanded', String(expand));
  const icon = el.querySelector('i');
  icon.classList.toggle('fa-caret-down', expand);
  icon.classList.toggle('fa-caret-right', !expand);
  if (body) {
    clearUploadDetails(body);
    body.closest('tr').remove();
    el.removeAttribute('aria-controls');
    return;
  }

  const file = el.closest('tr');
  const details = document.createElement('tr');
  details.className = 'upload-details-row';
  details.dataset.fileRow = file.id;
  const cell = details.insertCell();
  cell.colSpan = file.cells.length;
  cell.id = id;
  file.after(details);
  el.setAttribute('aria-controls', id);
  detailsObserver.observe(file.parentElement, {childList: true});
  mountUploadDetails(cell, file.querySelector<HTMLTemplateElement>('template'));
  void startUploadPreview(cell);
}

on('toggle-upload-details', toggleUploadDetails);

function openUploadGridModal(el: HTMLElement): void {
  const tile = el.closest<HTMLElement>('.upload-tile');
  const template = tile?.querySelector<HTMLTemplateElement>('template[id^="uploadDetails_"]');
  if (!tile || !template || openUploadId) return;
  const body = document.getElementById('uploadGridModalBody');
  const filename = tile.querySelector<HTMLElement>('.upload-tile-name');
  document.getElementById('uploadGridModalTitle').textContent = filename.title;
  openUploadId = tile.dataset.uploadItem;
  mountUploadDetails(body, template);
  if (el.dataset.action === 'replace-upload') {
    document.getElementById('replaceUploadForm_' + openUploadId).hidden = false;
  }

  const trigger = el.closest('.dropdown')?.querySelector<HTMLElement>('[data-toggle="dropdown"]') ?? el;
  onModalEventOnce(gridModal, 'shown', () => {
    if (el.matches('.upload-tile-comment')) body.querySelector<HTMLElement>('.file-comment.editable')?.click();
    // Canvas viewers need the final dimensions of the visible modal.
    void startUploadPreview(body);
  });
  onModalEventOnce(gridModal, 'hidden', () => {
    openUploadId = undefined;
    clearUploadDetails(body);
    if (trigger.isConnected) trigger.focus();
    else document.getElementById(filename.id)?.focus();
  });
  showModal(gridModal);
}

on('replace-upload', (el: HTMLElement) => {
  if (el.closest('.upload-tile')) openUploadGridModal(el);
  else document.getElementById('replaceUploadForm_' + el.dataset.uploadid).hidden = false;
});

on('more-info-upload', (el: HTMLElement) => {
  const toggle = el.closest('tr[data-upload-item]')?.querySelector<HTMLElement>('[data-action="toggle-upload-details"]');
  if (!toggle) return openUploadGridModal(el);
  if (toggle.getAttribute('aria-expanded') !== 'true') toggleUploadDetails(toggle);
  document.getElementById(toggle.dataset.toggleTarget)?.querySelector<HTMLElement>('.file-comment.editable')?.click();
});

on('open-in-nmrium', (el: HTMLElement) => {
  ApiC.get(`${entity.type}/${entity.id}/${Model.Upload}/${el.dataset.uploadid}?format=binary`).then(response => {
    response.text().then(content => {
      window.open(`https://www.nmrium.org/nmrium#?rawJcamp=${encodeURIComponent(content)}`, '_blank');
    });
  });
});

// SAVE MOL AS PNG
on('save-mol-as-png', (el: HTMLElement) => {
  const params = {
    'action': Action.CreateFromString,
    'file_type': 'png',
    'real_name': el.dataset.name + '.png',
    'content': (document.getElementById(el.dataset.canvasid) as HTMLCanvasElement).toDataURL(),
  };
  ApiC.post(`${entity.type}/${entity.id}/${Model.Upload}`, params)
    .then(() => reloadUploads());
});

// CHANGE 3DMOL FILES VISUALIZATION STYLE
on('set-3dmol-style', (el: HTMLElement) => {
  const molecule = el.closest('.upload-details-preview').querySelector<HTMLElement>('.upload-molecule-viewer');
  setMoleculeStyle(molecule, el.dataset.style);
});

// LOAD SPREADSHEET FILE
on('xls-load-file', async (el: HTMLElement) => {
  const loaded = await loadInSpreadsheetEditor(
    el.dataset.storage,
    el.dataset.path,
    el.dataset.name,
    Number(el.dataset.uploadid),
  );
  if (!loaded) return;
  spreadsheetRevision += 1;
  spreadsheetDocumentRevision += 1;
  spreadsheetUpload = { id: Number(el.dataset.uploadid), name: el.dataset.name };
  replaceSpreadsheetButton.disabled = spreadsheetSaving;
  spreadsheetDirty = false;
  showTab('spreadsheet', { scroll: true });
});

// ARCHIVE UPLOAD
on('archive-upload', (el: HTMLElement) => {
  const uploadid = parseInt(el.dataset.uploadid, 10);
  ApiC.patch(`${entity.type}/${entity.id}/${Model.Upload}/${uploadid}`, {action: Action.Archive})
    .then(() => reloadUploads());
});

// DESTROY UPLOAD
on('destroy-upload', (el: HTMLElement) => {
  const uploadid = parseInt(el.dataset.uploadid, 10);
  if (confirm(i18next.t('generic-delete-warning'))) {
    ApiC.delete(`${entity.type}/${entity.id}/${Model.Upload}/${uploadid}`)
      .then(() => reloadUploads());
  }
});

async function renderFilePreview(container: HTMLDivElement, url: string, format: string, signal?: AbortSignal): Promise<void> {
  const response = await fetch(url, {signal});
  if (!response.ok) throw new Error(`HTTP ${response.status} ${response.statusText}`);
  if (format === 'table') {
    await blob2table(await response.blob(), container);
    return;
  }

  const text = await response.text();
  if (format === 'md') {
    container.innerHTML = DOMPurify.sanitize(await marked(text), {
      USE_PROFILES: {html: true},
      FORBID_TAGS: ['style', 'script', 'iframe', 'form'],
      ALLOW_DATA_ATTR: false,
    });
  } else if (format === 'json') {
    const pre = document.createElement('pre');
    const code = document.createElement('code');
    code.className = 'language-json';
    try {
      code.textContent = JSON.stringify(JSON.parse(text), null, 2);
    } catch {
      code.textContent = text;
    }
    pre.append(code);
    container.replaceChildren(pre);
    Prism.highlightElement(code);
  } else {
    container.innerText = text;
  }
}

// Table view retains its standalone preview.
on('toggle-modal', async (el: HTMLElement) => {
  if (el.dataset.target !== 'plainTextModal') return;
  const container = document.getElementById('plainTextContentDiv') as HTMLDivElement;
  container.replaceChildren();
  document.getElementById('plainTextModalLabel').textContent = el.dataset.name;
  const params = new URLSearchParams({storage: el.dataset.storage, f: el.dataset.path});
  const accessKey = new URLSearchParams(window.location.search).get('access_key');
  if (accessKey) params.set('access_key', accessKey);
  await renderFilePreview(container, `app/download.php?${params}`, el.dataset.ext);
});

displayPlasmidViewer(entity);

// MAKE FILE COMMENTS EDITABLE
const malleableFilecomment = new Malle({
  formClasses: ['d-inline-flex'],
  fun: async (value, original) => {
    const uploadid = parseInt(original.dataset.id, 10);
    const response = await ApiC.patch(`${entity.type}/${entity.id}/${Model.Upload}/${uploadid}`, {'comment': value});
    const { comment } = await response.json();
    const label = comment || original.dataset.emptyLabel;
    original.dataset.isempty = comment ? '0' : '1';
    const tile = document.getElementById('uploadDiv_' + uploadid);
    const template = tile?.querySelector<HTMLTemplateElement>('#uploadDetails_' + uploadid);
    const saved = template?.content.querySelector<HTMLElement>('.file-comment');
    // The preview may have been reopened while the comment was saving.
    const container = document.getElementById(openUploadId === String(uploadid) ? 'uploadGridModalBody' : 'moreinfoDiv_' + uploadid);
    for (const target of [saved, container?.querySelector<HTMLElement>('.file-comment')]) {
      if (!target || target === original) continue;
      target.dataset.isempty = original.dataset.isempty;
      target.textContent = label;
    }
    const button = tile?.querySelector<HTMLButtonElement>('.upload-tile-comment');
    if (button) {
      button.title = label;
      button.querySelector('span').textContent = label;
    }
    if (tile) {
      tile.dataset.uploadComment = comment || '';
      if (uploadQuery) filterUploads();
    }
    const caption = comment || template?.content.querySelector<HTMLAnchorElement>('[data-upload-download]')?.download || '';
    const preview = template?.content.querySelector<HTMLElement>('[data-fancybox]');
    if (preview) preview.dataset.caption = caption;
    const visible = container?.querySelector<HTMLElement>('[data-fancybox]');
    if (visible) visible.dataset.caption = caption;
    return label;
  },
  inputClasses: ['form-control'],
  listenOn: '.file-comment.editable',
  onBlur: MalleAction.Submit,
  onEdit: (original, event, input) => {
    // remove the default text
    if (original.dataset.isempty === '1') {
      input.value = '';
      return true;
    }
  },
  returnedValueIsTrustedHtml: false,
  tooltip: i18next.t('upload-file-comment'),
});
malleableFilecomment.listen();

const malleableUploadGroupTitle = new Malle({
  cancel : i18next.t('cancel'),
  cancelClasses: ['button', 'btn', 'btn-danger', 'mt-2'],
  inputClasses: ['form-control'],
  fun: async (value, original) => ApiC.patch(`${uploadGroupsEndpoint}/${original.dataset.groupid}`, {title: value})
    .then(resp => resp.json())
    .then(json => json.title),
  listenOn: '.upload-group-title.editable',
  returnedValueIsTrustedHtml: false,
  submit : i18next.t('save'),
  submitClasses: ['button', 'btn', 'btn-primary', 'mt-2'],
  tooltip: i18next.t('click-to-edit'),
});
malleableUploadGroupTitle.listen();

const uploadsDiv = document.getElementById('uploadsDiv');
const uploadsEndpoint = `${entity.type}/${entity.id}/${Model.Upload}`;
// The filename button is the keyboard entry point. Leave independent controls alone.
uploadsDiv.addEventListener('click', event => {
  const target = event.target;
  if (!(target instanceof Element) || target.closest('a, button, input, label, .dropdown, [contenteditable]')) return;
  const filename = target.closest('.upload-tile')?.querySelector<HTMLElement>('.upload-tile-name');
  if (filename && !filename.hidden) openUploadGridModal(filename);
});

const uploadSelection = initUploadSelection(uploadsDiv, uploadsEndpoint, reloadUploads);

// Keep the query when a layout change or archive toggle replaces the toolbar.
let uploadQuery: string | undefined;

function filterUploads(): void {
  const query = uploadQuery?.trim().toLowerCase();
  uploadsDiv.querySelectorAll<HTMLElement>('[data-upload-item]').forEach(item => {
    const filename = item.querySelector('[data-upload-filename]')?.textContent;
    item.hidden = !!query && ![filename, item.dataset.uploadDate, item.dataset.uploadComment]
      .some(value => value?.toLowerCase().includes(query));
  });
  uploadsDiv.querySelectorAll<HTMLElement>('.upload-group').forEach(group => {
    group.hidden = !!query && !group.querySelector('[data-upload-item]:not([hidden])');
    const body = group.querySelector<HTMLElement>('.step-group-body');
    // Reveal matching files without writing to the user's saved group preferences.
    if (group.hidden || (query ? !body.hidden : !body.hasAttribute('data-search-expanded'))) return;
    body.toggleAttribute('data-search-expanded', !!query);
    body.hidden = !query;
    const toggle = group.querySelector<HTMLElement>('[data-toggle-target]');
    toggle.setAttribute('aria-expanded', String(!body.hidden));
    toggleIcon(toggle, body.hidden);
  });
  uploadSelection.refresh();
}

function showUploadSearch(query?: string, focus = true): void {
  uploadQuery = query;
  const button = uploadsDiv.querySelector<HTMLButtonElement>('[data-action="search-uploads"]');
  const input = document.getElementById('uploadSearchInput') as HTMLInputElement;
  button.hidden = query !== undefined;
  document.getElementById('uploadSearch').hidden = !button.hidden;
  input.value = query ?? '';
  if (focus) (button.hidden ? input : button).focus();
  filterUploads();
}

on('search-uploads', () => showUploadSearch(''));
on('close-upload-search', () => showUploadSearch());
uploadsDiv.addEventListener('input', event => {
  if (!(event.target instanceof HTMLInputElement) || event.target.id !== 'uploadSearchInput') return;
  uploadQuery = event.target.value;
  filterUploads();
});
uploadsDiv.addEventListener('keydown', event => {
  if (event.key !== 'Escape' || !(event.target instanceof HTMLInputElement) || event.target.id !== 'uploadSearchInput') return;
  event.preventDefault();
  event.stopPropagation();
  showUploadSearch();
}, true);

const initUploadGroupSortables = createGroupedSortables({
  itemContainerSelector: '.uploads-sortable',
  itemHandleSelector: '.upload-sortable-handle, .upload-sortable-content',
  itemCancelSelector: '.upload-tile-controls, .upload-tile-actions, input, select, option, textarea, [contenteditable]',
  itemDragDistance: 5,
  itemIdPrefix: 'uploadDiv_',
  itemIdsKey: 'upload_ids',
  itemEndpoint: uploadsEndpoint,
  groupContainerSelector: '.upload-groups-sortable',
  groupItemSelector: '.upload-group[data-groupid]',
  groupHandleSelector: '.upload-group-sortable-handle',
  groupEndpoint: uploadGroupsEndpoint,
  requireHandles: true,
  itemDrag: uploadSelection,
  reload: () => reloadUploads(),
});

initUploadGroupSortables();

const markSpreadsheetSaved = (revision: number): void => {
  void reloadUploads();
  if (revision !== spreadsheetRevision) return;
  spreadsheetDirty = false;
  document.getElementById('spreadsheetEditorUnsavedChanges').hidden = true;
  void sendSpreadsheetMessage({ type: 'jss-saved' });
};

const withSpreadsheetData = async (callback: (
  workbook: SpreadsheetWorkbook,
  revision: number,
  documentRevision: number,
) => Promise<void>): Promise<void> => {
  if (spreadsheetSaving) return;
  spreadsheetSaving = true;
  saveSpreadsheetButton.disabled = true;
  replaceSpreadsheetButton.disabled = true;
  const revision = spreadsheetRevision;
  const documentRevision = spreadsheetDocumentRevision;
  try {
    const workbook = await requestSpreadsheetWorkbook();
    if (revision !== spreadsheetRevision) return;
    await callback(workbook, revision, documentRevision);
  } catch (error) {
    notify.error(errorMessage(error, 'Unexpected spreadsheet error.'));
  } finally {
    spreadsheetSaving = false;
    saveSpreadsheetButton.disabled = false;
    replaceSpreadsheetButton.disabled = !spreadsheetUpload;
  }
};

document.getElementById('spreadsheetSaveAsAttachment')?.addEventListener('click', () => {
  void withSpreadsheetData(async (workbook, revision, documentRevision) => {
    const result = await saveAsAttachment(workbook, entity.type, entity.id);
    if (!result) return;
    if (documentRevision === spreadsheetDocumentRevision) spreadsheetUpload = result;
    markSpreadsheetSaved(revision);
  });
});

replaceSpreadsheetButton?.addEventListener('click', () => {
  if (!spreadsheetUpload) return;
  void withSpreadsheetData(async (workbook, revision, documentRevision) => {
    if (!spreadsheetUpload) return;
    const upload = spreadsheetUpload;
    const result = await replaceAttachment(
      workbook,
      entity.type,
      entity.id,
      upload.id,
      upload.name,
    );
    if (!result) return;
    if (documentRevision === spreadsheetDocumentRevision) spreadsheetUpload = result;
    markSpreadsheetSaved(revision);
  });
});

if (spreadsheetIframe) {
  void listenForSpreadsheetMessages(event => {
    if (event.data?.type === 'jss-dirty' && typeof event.data.dirty === 'boolean') {
      if (event.data.dirty) spreadsheetRevision += 1;
      spreadsheetDirty = event.data.dirty;
      document.getElementById('spreadsheetEditorUnsavedChanges').hidden = !spreadsheetDirty;
    } else if (event.data?.type === 'jss-new-document') {
      spreadsheetRevision += 1;
      spreadsheetDocumentRevision += 1;
      spreadsheetUpload = null;
      replaceSpreadsheetButton.disabled = true;
    }
  }).catch(error => notify.error(errorMessage(error, 'Spreadsheet editor is not available.')));
}

window.addEventListener('beforeunload', event => {
  if (!spreadsheetDirty) return;
  event.preventDefault();
  event.returnValue = '';
});

// ACTIVATE FANCYBOX
// Fancybox inserts the caption with jQuery .html(), and data-caption holds user input (file name or comment),
// so the caption must be escaped here or it becomes active HTML once the attribute is decoded.
// Set it on the defaults too, so elements reloaded later and opened through fancybox's delegated handler are covered.
// Read the raw attribute: jQuery .data() would also try to parse it as JSON.
function fancyboxCaption(this: HTMLElement | JQuery): string {
  const caption = document.createElement('span');
  caption.textContent = $(this).attr('data-caption') ?? '';
  return caption.innerHTML;
}
(($ as unknown) as { fancybox: { defaults: { caption: unknown } } }).fancybox.defaults.caption = fancyboxCaption;
$('[data-fancybox]').fancybox({ caption: fancyboxCaption });

new MutationObserver(() => {
  detailsObserver.disconnect();
  for (const body of openPreviews.keys()) {
    if (!body.isConnected) clearUploadDetails(body);
  }
  // A background upload can refresh the entire grid while another file is open.
  if (openUploadId && !uploadsDiv.contains(document.getElementById('uploadDiv_' + openUploadId))) {
    hideModal(gridModal);
  }
  if (uploadQuery === undefined) uploadSelection.refresh();
  else queueMicrotask(() => showUploadSearch(uploadQuery, false));
  malleableFilecomment.listen();
  malleableUploadGroupTitle.listen();
  initUploadGroupSortables();
  (new Uploader()).init();
  relativeMoment();
  // don't use option {subtree: true} or there is an infinite loop that will destroy the world
}).observe(uploadsDiv, {childList: true});
