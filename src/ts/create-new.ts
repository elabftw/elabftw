/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import { ApiC } from './api';
import 'bootstrap/js/src/modal.js';
import {
  getEntityTypeFromPage,
  getInput,
  toggleIcon,
} from './misc';
import i18next from './i18n';
import { EntityType, Model } from './interfaces';
import { on } from './handlers';
import { showModalAndFocusFirstInput } from './common';

//////////////////////////////////////
// CREATE NEW CODE                  //
// code related to create new modal //
//////////////////////////////////////

interface SelectedTemplate {
  id: number;
  title: string;
  // templates endpoint the template comes from, to detect incompatible entity types
  endpoint: EntityType;
}

// the selected template lives here and not in the DOM, because its row can be hidden or removed by search, filter or scope changes
let selectedTemplate: SelectedTemplate | null = null;

// templates endpoint for a given entity type, or null if this type cannot be created from a template
function getTemplatesEndpoint(type: EntityType): EntityType | null {
  if (type === EntityType.Experiment) {
    return EntityType.Template;
  }
  if (type === EntityType.Item) {
    return EntityType.ItemType;
  }
  return null;
}

function setSelectedTemplate(template: SelectedTemplate | null): void {
  selectedTemplate = template;
  const submitBtn = document.getElementById('createNewSubmitBtn');
  if (template) {
    submitBtn.dataset.tplid = String(template.id);
  } else {
    delete submitBtn.dataset.tplid;
  }
  document.getElementById('createNewSelectedTplTitle').textContent = template?.title ?? '';
  document.getElementById('createNewSelectedTplDiv').hidden = !template;
  document.getElementById('createNewTitleHint').hidden = !template;
  const titleInput = getInput('createNewFormTitle');
  if (template) {
    titleInput.setAttribute('aria-describedby', 'createNewTitleHint');
  } else {
    titleInput.removeAttribute('aria-describedby');
  }
  syncTemplateRadios();
}

function syncTemplateRadios(): void {
  document.querySelectorAll<HTMLInputElement>('#tplCreateNewTable .create-new-tpl-radio').forEach(radio => {
    radio.checked = selectedTemplate !== null && radio.value === String(selectedTemplate.id);
  });
}

function setTypeRadio(type: EntityType, scope: string = '') {
  const createBtn = document.getElementById('createNewSubmitBtn');
  // set type on create button
  createBtn.dataset.type = type;
  const templatesEndpoint = getTemplatesEndpoint(type);
  if (selectedTemplate && selectedTemplate.endpoint !== templatesEndpoint) {
    setSelectedTemplate(null);
  }
  const templateToggleBtn = document.getElementById('createTplToggleBtn');
  const createNewTemplatesDiv = document.getElementById('createNewTemplatesDiv');
  templateToggleBtn.hidden = templatesEndpoint === null;
  document.getElementById('createNewTemplateDivider').hidden = templateToggleBtn.hidden;
  templateToggleBtn.removeAttribute('disabled');
  // set radio button checked & enable createBtn
  const selectedRadio = document.querySelector<HTMLInputElement>(`input[type="radio"][name="type"][value="${type}"]`);
  if (selectedRadio) {
    selectedRadio.checked = true;
    createBtn.toggleAttribute('disabled', selectedRadio.disabled);
    // label depends only on the entity type, not on the selected template
    createBtn.innerText = selectedRadio.dataset.createLabel;
    const modalLabel = document.getElementById('createModalLabel');
    modalLabel.textContent = document.getElementById('createNewTypeSelection').hidden ? selectedRadio.dataset.createLabel : modalLabel.dataset.defaultLabel;
  }
  const manageTplLink = document.getElementById('manageTplLink') as HTMLAnchorElement;
  manageTplLink.href = type === EntityType.Experiment || type === EntityType.Template ? 'templates.php' : 'resources-templates.php';
  if (templatesEndpoint === null) {
    templateToggleBtn.setAttribute('disabled', 'disabled');
    toggleIcon(templateToggleBtn, true);
    templateToggleBtn.setAttribute('aria-expanded', 'false');
    createNewTemplatesDiv.setAttribute('hidden', 'hidden');
  } else {
    document.getElementById('tplCreateNewTable').replaceChildren();
    ApiC.getJson(`${templatesEndpoint}/?fastq&scope=${scope}`).then(templates => {
      renderTemplates(templates);
      toggleCategoryList(type);
    });
  }
}

function toggleCategoryList(type: EntityType) {
  document.querySelectorAll('.createNewCategoryList').forEach(el => el.setAttribute('hidden', 'hidden'));
  document.getElementById(`createNewCategoryList_${type}`).removeAttribute('hidden');
}

function onTypeChange(ev: Event) {
  const el = ev.currentTarget;
  if (!(el instanceof HTMLInputElement)) return;
  // with radios, change fires on the one that became checked
  setTypeRadio(el.value as EntityType);
}

function getScopeIcon(value: number) {
  switch (value) {
  case 1:
    return 'fa-user';
  case 2:
    return 'fa-users';
  default:
    return 'fa-globe';
  }
}

function getScopeValue() {
  const scopeSelect = document.getElementById('createNewScopeSelect');
  return (scopeSelect.querySelector('button.active') as HTMLButtonElement).dataset.value;
}

// figure out which endpoint is active (not hidden)
function getActiveTemplateEndpoint(): string {
  let endpoint = '';
  document.querySelectorAll('.createNewCategoryList').forEach((select: HTMLSelectElement) => {
    if (!select.getAttribute('hidden')) {
      endpoint = select.dataset.endpoint;
    }
  });
  return endpoint;
}

function onScopeChange(ev: Event) {
  const el = ev.currentTarget;
  if (!(el instanceof HTMLButtonElement)) return;
  const scope = el.dataset.value;
  const scopeSelect = document.getElementById('createNewScopeSelect');
  scopeSelect.querySelector('i').classList.value = `fas ${getScopeIcon(Number(scope))} fa-fw mx-1`;
  scopeSelect.querySelectorAll('button.createNewScopeBtn').forEach((btn: HTMLButtonElement) => {
    btn.classList.remove('active');
    if (btn.dataset.value === scope) {
      btn.classList.add('active');
    }
  });
  ApiC.getJson(`${getActiveTemplateEndpoint()}/?fastq&scope=${scope}`).then(templates => {
    renderTemplates(templates);
  });
}

function onCategoryChange(ev: Event) {
  const el = ev.currentTarget;
  if (!(el instanceof HTMLSelectElement)) return;
  ApiC.getJson(`${el.dataset.endpoint}/?fastq&scope=${getScopeValue()}&category=${el.selectedOptions[0].value}`).then(templates => {
    renderTemplates(templates);
  });
}

on('filter-category', (el: HTMLElement) => {
  const table = document.getElementById(el.dataset.target);
  table.querySelectorAll('tr').forEach((row: HTMLTableRowElement|HTMLUListElement) => {
    if (row.dataset.catid === el.dataset.catid) {
      row.removeAttribute('hidden');
    } else {
      row.hidden = true;
    }
  });
});

on('toggle-create-modal', async (el: HTMLElement) => {
  // allow data-type to override selected type (for instance on dashboard)
  const entityType = el.dataset.type ? el.dataset.type as EntityType : getEntityTypeFromPage(window.location);
  // a previous selection must not carry over when the modal is opened again
  setSelectedTemplate(null);
  document.getElementById('createNewTypeSelection').hidden = !!el.closest('#navbar-create-dropdown');
  setTypeRadio(entityType);
  if (el.dataset.getCompoundIdFrom) {
    const compoundId = (document.getElementById(el.dataset.getCompoundIdFrom) as HTMLElement).dataset.compoundId;
    getInput('createNewCompoundInput').value = compoundId;
    const compound = await ApiC.getJson(`${Model.Compounds}/${compoundId}`);
    getInput('createNewFormTitle').value = compound.name;
    $('#editCompoundModal').modal('hide');
  }

  showModalAndFocusFirstInput('#createModal');
});

on('toggle-templates', (el: HTMLElement) => {
  const createNewTemplatesDiv = document.getElementById('createNewTemplatesDiv');
  toggleIcon(el, !createNewTemplatesDiv.hasAttribute('hidden'));
  createNewTemplatesDiv.toggleAttribute('hidden');
  el.setAttribute('aria-expanded', String(!createNewTemplatesDiv.hidden));
});

on('clear-template-selection', () => {
  setSelectedTemplate(null);
  // the clear button gets hidden, so keep keyboard focus nearby
  document.getElementById('createTplToggleBtn').focus();
});

interface Templates {
  id: number;
  title: string;
  fullname: string;
  category: number;
  category_title: string;
  category_color: string;
  category_color_fg: string;
  status: number;
  status_title: string;
  status_color: string;
  type: EntityType;
}

function renderTemplates(templates: Templates[]): void {
  const tbody = document.getElementById('tplCreateNewTable') as HTMLTableSectionElement;
  const templateRow = document.getElementById('templateRow') as HTMLTemplateElement;
  // pass the type of the selected entity (either experiments, or items)
  const type = document.querySelector('input[name="type"]:checked') as HTMLInputElement;

  tbody.replaceChildren(
    ...templates.map(template => {
      const row = templateRow.content.firstElementChild!.cloneNode(true) as HTMLTableRowElement;
      row.dataset.catid = String(template.category ?? -1);
      const [selectCell, titleCell, ownerCell, actionsCell] = Array.from(row.children) as HTMLTableCellElement[];

      // SELECT
      const radioId = `createNewTpl_${template.id}`;
      const radio = selectCell.querySelector('input') as HTMLInputElement;
      radio.id = radioId;
      radio.value = String(template.id);
      radio.dataset.title = template.title;
      radio.checked = selectedTemplate !== null && selectedTemplate.id === template.id;

      // TITLE: the label makes the title select the template
      const label = titleCell.querySelector('label') as HTMLLabelElement;
      label.htmlFor = radioId;
      label.textContent = template.title;
      const catspan = document.createElement('span');
      if (template.category_title) {
        catspan.classList.add('catstat-btn', 'category-btn', 'mr-2');
        catspan.title = i18next.t('filter-category');
        catspan.dataset.action = 'filter-category';
        catspan.dataset.target = 'tplCreateNewTable';
        catspan.dataset.catid = String(template.category);
        catspan.style.setProperty('--bg', `#${template.category_color}`);
        catspan.style.setProperty('--fg', `#${template.category_color_fg ?? 'ffffff'}`);
        catspan.innerText = template.category_title;
      }
      const statusspan = document.createElement('span');
      if (template.status_title) {
        statusspan.classList.add('catstat-btn', 'status-btn', 'mr-2');
        statusspan.style.setProperty('--bg', `#${template.status_color}`);
        statusspan.innerText = template.status_title;
      }
      titleCell.prepend(statusspan);
      titleCell.prepend(catspan);

      // OWNER
      ownerCell.textContent = template.fullname;

      // ACTIONS: preview only, it neither selects the template nor creates an entry
      const viewLink = actionsCell.querySelector('a') as HTMLAnchorElement;
      const page = type.value === EntityType.Experiment ? 'templates.php' : 'resources-templates.php';
      viewLink.href = `${page}?mode=view&id=${template.id}`;
      viewLink.title = i18next.t('view-template');
      viewLink.ariaLabel = i18next.t('view-template');

      return row;
    }),
  );
}

// selecting a template only updates the form state
document.getElementById('tplCreateNewTable')?.addEventListener('change', (event: Event) => {
  const radio = event.target;
  if (!(radio instanceof HTMLInputElement) || !radio.classList.contains('create-new-tpl-radio') || !radio.checked) {
    return;
  }
  const type = document.querySelector<HTMLInputElement>('input[name="type"]:checked');
  setSelectedTemplate({
    id: parseInt(radio.value, 10),
    title: radio.dataset.title,
    endpoint: getTemplatesEndpoint(type.value as EntityType),
  });
});

const typeRadios = document.querySelectorAll<HTMLInputElement>(
  'input[type="radio"][name="type"]',
);

typeRadios.forEach(radio => {
  radio.addEventListener('change', onTypeChange);
});

const categorySelects = document.querySelectorAll<HTMLSelectElement>(
  '.createNewCategoryList',
);

categorySelects.forEach(select => {
  select.addEventListener('change', onCategoryChange);
});

const scopeBtns = document.querySelectorAll<HTMLButtonElement>(
  '.createNewScopeBtn',
);

scopeBtns.forEach(btn => {
  btn.addEventListener('click', onScopeChange);
});
