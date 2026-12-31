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
import { adjustHiddenState, collectForm, errorMessage, relativeMoment, reloadElements } from './misc';
import { showTab } from './tabbed-sections';
import DOMPurify from 'dompurify';
import { displayPlasmidViewer } from './ove';
import { destroyMoleculeViewer, displayMoleculeViewer, setMoleculeStyle } from './3dmol';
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

function openUploadGridModal(el: HTMLElement, templateId: string, prepare?: (body: HTMLElement) => void): void {
  const template = document.getElementById(templateId);
  if (!(template instanceof HTMLTemplateElement)) return;
  const body = document.getElementById('uploadGridModalBody');
  const tile = el.closest('.upload-tile');
  const filename = tile?.querySelector<HTMLElement>('.upload-tile-name');
  document.getElementById('uploadGridModalTitle').textContent = filename?.title ?? '';
  openUploadId = el.dataset.uploadid;
  body.replaceChildren(document.importNode(template.content, true));
  prepare?.(body);
  const trigger = el.closest('.dropdown')?.querySelector<HTMLElement>('[data-toggle="dropdown"]') ?? el;
  onModalEventOnce(gridModal, 'hidden', () => {
    openUploadId = undefined;
    destroyMoleculeViewer();
    body.querySelectorAll<HTMLMediaElement>('audio, video').forEach(player => {
      player.pause();
      player.removeAttribute('src');
      player.load();
    });
    body.replaceChildren();
    if (trigger.isConnected) trigger.focus();
    else document.getElementById('upload-filename_' + el.dataset.uploadid)?.focus();
  });
  showModal(gridModal);
}

on('replace-upload', (el: HTMLElement) => {
  const id = 'replaceUploadForm_' + el.dataset.uploadid;
  if (el.closest('.upload-tile')) {
    openUploadGridModal(el, 'uploadDetails_' + el.dataset.uploadid, () => {
      document.getElementById(id).hidden = false;
      malleableFilecomment.listen();
    });
  } else {
    document.getElementById(id).hidden = false;
  }
});

on('more-info-upload', (el: HTMLElement) => {
  openUploadGridModal(el, 'uploadDetails_' + el.dataset.uploadid, body => {
    malleableFilecomment.listen();
    if (el.matches('.upload-tile-comment')) {
      onModalEventOnce(gridModal, 'shown', () => body.querySelector<HTMLElement>('.file-comment.editable')?.click());
    }
  });
});

on('preview-upload-media', (el: HTMLElement) => {
  openUploadGridModal(el, 'uploadMedia_' + el.dataset.uploadid, body => {
    onModalEventOnce(gridModal, 'shown', () => {
      // Canvas viewers need the final dimensions of the visible modal.
      const molecule = body.querySelector<HTMLElement>('.upload-molecule-viewer');
      if (molecule) void displayMoleculeViewer(molecule).catch(error => notify.error(errorMessage(error)));
      if (body.querySelector('.viewer-ove')) void displayPlasmidViewer(entity).catch(error => notify.error(errorMessage(error)));
    });
  });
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
  setMoleculeStyle(el.dataset.style);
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

on('toggle-modal', async (el: HTMLElement) => {
  if (el.dataset.target !== 'plainTextModal') return;
  // the modal is reused: don't show the previous file under the new title while this one loads
  const plainTextContentDiv = document.getElementById('plainTextContentDiv');
  plainTextContentDiv.replaceChildren();
  // set the title for modal window
  document.getElementById('plainTextModalLabel').textContent = el.dataset.name;
  // get the file content
  const params = new URLSearchParams({
    storage: el.dataset.storage,
    f: el.dataset.path,
  });
  const accessKey = new URLSearchParams(
    window.location.search,
  ).get('access_key');

  if (accessKey) {
    params.set('access_key', accessKey);
  }

  const response = await fetch(
    `app/download.php?${params.toString()}`,
  );
  if (el.dataset.ext === 'md') {
    plainTextContentDiv.innerHTML = DOMPurify.sanitize(await marked(await response.text()), { USE_PROFILES: { html: true }, FORBID_TAGS: ['style', 'script', 'iframe', 'form'] });
  } else if (el.dataset.ext === 'json') {
    const preBlock = document.createElement('pre');
    preBlock.classList.add('language-json');
    const codeBlock = document.createElement('code');
    codeBlock.classList.add('language-json');
    preBlock.appendChild(codeBlock);
    response.json().then(content => {
      // use prismjs to display highlighted pretty-printed json content
      codeBlock.innerHTML = `${Prism.highlight(JSON.stringify(content, null, 2), Prism.languages.json, 'json')}`;
      // make sure to blank any previous content before appending
      plainTextContentDiv.innerHTML = '';
      plainTextContentDiv.appendChild(preBlock);
    });
  } else if (el.dataset.ext === 'table') {
    const blob = await response.blob();
    blob2table(blob, plainTextContentDiv as HTMLDivElement);
  } else { // TXT
    response.text().then(content => plainTextContentDiv.innerText = content);
  }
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
    if (saved) {
      saved.dataset.isempty = original.dataset.isempty;
      saved.textContent = label;
    }
    const button = tile?.querySelector<HTMLButtonElement>('.upload-tile-comment');
    if (button) {
      button.title = label;
      const summary = button.querySelector('span');
      summary.textContent = comment || summary.dataset.emptyLabel;
    }
    const preview = tile?.querySelector<HTMLElement>('[data-fancybox]');
    if (preview) preview.dataset.caption = comment || tile.querySelector<HTMLAnchorElement>('.upload-tile-name').title;
    return label;
  },
  inputClasses: ['form-control'],
  listenOn: '.file-comment.editable',
  onBlur: MalleAction.Submit,
  onEdit: (original, event, input) => {
    // remove the default text
    // we use a data-isempty attribute so "Click to add comment" can be translated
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
const uploadSelection = initUploadSelection(uploadsDiv, uploadsEndpoint, reloadUploads);
const initUploadGroupSortables = createGroupedSortables({
  itemContainerSelector: '.uploads-sortable',
  itemHandleSelector: '.upload-sortable-handle, .upload-sortable-content',
  itemCancelSelector: '.upload-tile-controls, input, select, option, textarea, [contenteditable]',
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
  // A background upload can refresh the entire grid while another file is open.
  if (openUploadId && !uploadsDiv.contains(document.getElementById('uploadDiv_' + openUploadId))) {
    hideModal(gridModal);
  }
  uploadSelection.refresh();
  malleableFilecomment.listen();
  malleableUploadGroupTitle.listen();
  initUploadGroupSortables();
  (new Uploader()).init();
  relativeMoment();
  // don't use option {subtree: true} or there is an infinite loop that will destroy the world
}).observe(uploadsDiv, {childList: true});
