/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { attachOntologyAutocomplete, attachTermAutocomplete, buildIriLink } from './ontology';
import type { OntologyTerm } from './ontology';
import { ExtraFieldInputType } from './metadataInterfaces';
import type { ExtraFieldProperties, ValueOntology } from './metadataInterfaces';
import { ApiC } from './api';
import { Model } from './interfaces';
import i18next from './i18n';

/**
 * Ontology part of the custom field builder modal:
 * - a term describing the field itself (ontology_term), for every field type
 * - an ontology (and optional root term) the values of a text field must come from (value_ontology)
 * - dropdown/radio choices picked from an ontology (option_iris)
 */

const byId = <T extends HTMLElement>(id: string): T => document.getElementById(id) as T;

// a term input stores the selected term in its dataset, so typing something else invalidates it
function setSelectedTerm(input: HTMLInputElement, display: HTMLElement|null, term: {iri: string, label: string, ontology?: string}|null): void {
  input.dataset.ontology = term?.ontology ?? '';
  input.dataset.iri = term?.iri ?? '';
  input.dataset.label = term?.label ?? '';
  input.value = term?.label ?? '';
  display?.replaceChildren(...(term?.iri ? [buildIriLink(term.iri)] : []));
}

function watchTermInput(input: HTMLInputElement, display: HTMLElement|null): void {
  input.addEventListener('input', () => {
    if (input.value !== input.dataset.label) {
      input.dataset.iri = '';
      input.dataset.ontology = '';
      display?.replaceChildren();
    }
  });
}

function toggleSection(switchEl: HTMLInputElement): void {
  byId(switchEl.dataset.toggleOntology).hidden = !switchEl.checked;
  if (switchEl.id === 'newFieldValueOntologySwitch') {
    // values come from the ontology: a free text default value cannot be used
    byId('newFieldDefaultTextValueDiv').hidden = switchEl.checked;
  }
}

/**
 * A dropdown/radio choice row, like the ones built for existing choices, but bound to a term IRI
 */
export function buildChoiceRow(value: string, iri = ''): HTMLDivElement {
  const group = document.createElement('div');
  group.classList.add('input-group', 'mb-1');
  const input = document.createElement('input');
  input.classList.add('form-control', 'is-extra-input');
  input.type = 'text';
  input.value = value;
  input.setAttribute('aria-labelledby', 'choicesInputLabel');
  const appendDiv = document.createElement('div');
  appendDiv.classList.add('input-group-append');
  if (iri) {
    // the label of an ontology term is not edited, as it would not match its IRI anymore
    input.readOnly = true;
    input.dataset.iri = iri;
    input.title = iri;
    const badge = document.createElement('span');
    badge.classList.add('input-group-text');
    badge.title = iri;
    const icon = document.createElement('i');
    icon.classList.add('fas', 'fa-diagram-project');
    icon.setAttribute('aria-label', i18next.t('ontology-term'));
    badge.append(icon);
    appendDiv.append(badge);
  }
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.dataset.action = 'remove-self';
  btn.classList.add('btn', 'btn-secondary');
  btn.textContent = '-';
  appendDiv.append(btn);
  group.append(input, appendDiv);
  return group;
}

// Preserve a saved restriction while the provider list loads or if the provider was removed.
function restoreProvider(select: HTMLSelectElement, id: string): void {
  select.value = id;
  if (id && !select.value) {
    const option = new Option('#' + id, id);
    option.disabled = true;
    select.add(option);
    select.value = id;
  }
}

function disableOntologyControls(modal: HTMLElement): void {
  const reason = byId('noOntologyProviders');
  reason.hidden = false;
  modal.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[data-toggle-ontology], .ontology-form input, .ontology-form select').forEach(control => {
    control.disabled = true;
    control.setAttribute('aria-describedby', reason.id);
    // Disabled controls may not receive pointer events. Put the tooltip on their labels too.
    control.title = reason.textContent;
    control.labels?.forEach(label => {
      label.title = reason.textContent;
      if (label.classList.contains('switch')) {
        label.classList.add('disabled');
        label.parentElement.title = reason.textContent;
      }
    });
  });
}

export function initOntologyFieldBuilder(): void {
  const modal = byId('fieldBuilderModal');
  if (!modal) {
    return;
  }
  modal.querySelectorAll<HTMLInputElement>('[data-toggle-ontology]').forEach(switchEl => {
    switchEl.addEventListener('change', () => toggleSection(switchEl));
  });

  const fieldProvider = byId<HTMLSelectElement>('newFieldProvider');
  const valueProvider = byId<HTMLSelectElement>('newValueProvider');
  const optionsProvider = byId<HTMLSelectElement>('newOptionsProvider');
  // Keep the all-provider search usable even if loading the filter choices fails.
  ApiC.getJson(Model.OntologyProviders, {}).then((providers: {id: number, name: string}[]) => {
    if (providers.length === 0) {
      disableOntologyControls(modal);
      return;
    }
    for (const select of [fieldProvider, valueProvider, optionsProvider]) {
      const current = select.value;
      select.length = 1;
      for (const provider of providers) {
        select.add(new Option(provider.name, String(provider.id)));
      }
      restoreProvider(select, current);
    }
  }).catch(() => undefined);

  // FIELD TERM
  const fieldOntologyInput = byId<HTMLInputElement>('newFieldOntologyInput');
  const fieldTermInput = byId<HTMLInputElement>('newFieldOntologyTermInput');
  const fieldTermDisplay = byId('newFieldOntologyTermIri');
  // The filter only scopes searches. The selected result supplies the stored ontology.
  const getFieldProvider = (): string => fieldProvider.value;
  attachOntologyAutocomplete(fieldOntologyInput, () => fieldTermInput.focus(), getFieldProvider);
  const fieldSearch = attachTermAutocomplete(fieldTermInput, () => fieldOntologyInput.value.trim(), (term: OntologyTerm) => {
    setSelectedTerm(fieldTermInput, fieldTermDisplay, term);
  }, undefined, getFieldProvider);
  fieldTermInput.addEventListener('focus', () => {
    if (!fieldTermInput.dataset.iri) {
      void fieldSearch.search();
    }
  });
  watchTermInput(fieldTermInput, fieldTermDisplay);

  // VALUES ONTOLOGY
  const valueOntologyInput = byId<HTMLInputElement>('newFieldValueOntologyInput');
  const rootInput = byId<HTMLInputElement>('newFieldValueOntologyRootInput');
  const rootDisplay = byId('newFieldValueOntologyRootIri');
  const getValueProvider = (): string => valueProvider.value;
  // Preserve a pending query when narrowing the search, but invalidate a selected branch.
  const clearSelectedRoot = (): void => {
    if (rootInput.dataset.iri) {
      setSelectedTerm(rootInput, rootDisplay, null);
    }
  };
  valueProvider.addEventListener('change', clearSelectedRoot);
  valueOntologyInput.addEventListener('input', clearSelectedRoot);
  attachOntologyAutocomplete(valueOntologyInput, () => rootInput.focus(), getValueProvider);
  const rootSearch = attachTermAutocomplete(rootInput, () => valueOntologyInput.value.trim(), (term: OntologyTerm) => {
    setSelectedTerm(rootInput, rootDisplay, term);
  }, undefined, getValueProvider);
  rootInput.addEventListener('focus', () => {
    if (!rootInput.dataset.iri) {
      void rootSearch.search();
    }
  });
  watchTermInput(rootInput, rootDisplay);

  // CHOICES FROM ONTOLOGY
  const optionsOntologyInput = byId<HTMLInputElement>('newFieldOptionsOntologyInput');
  const optionsTermInput = byId<HTMLInputElement>('newFieldOptionsTermInput');
  const getOptionsProvider = (): string => optionsProvider.value;
  attachOntologyAutocomplete(optionsOntologyInput, () => undefined, getOptionsProvider);
  attachTermAutocomplete(optionsTermInput, () => optionsOntologyInput.value.trim(), (term: OntologyTerm) => {
    const container = byId('choicesInputDiv');
    const alreadyThere = Array.from(container.querySelectorAll('input'))
      .some(input => input.dataset.iri === term.iri || input.value.trim() === term.label);
    if (!alreadyThere) {
      // replace an empty plain choice first, so the two default inputs are not left blank
      const emptyInput = Array.from(container.querySelectorAll('input')).find(input => !input.value.trim() && !input.dataset.iri);
      const row = buildChoiceRow(term.label, term.iri);
      if (emptyInput) {
        (emptyInput.closest('.input-group') ?? emptyInput).replaceWith(row);
      } else {
        container.append(row);
      }
    }
    optionsTermInput.value = '';
  }, undefined, getOptionsProvider);
}

export function resetOntologyFieldBuilder(): void {
  if (!byId('newFieldOntologySwitch')) {
    return;
  }
  for (const id of ['newFieldOntologySwitch', 'newFieldValueOntologySwitch']) {
    const switchEl = byId<HTMLInputElement>(id);
    switchEl.checked = false;
    toggleSection(switchEl);
  }
  for (const id of ['newFieldOntologyInput', 'newFieldValueOntologyInput', 'newFieldOptionsOntologyInput', 'newFieldOptionsTermInput']) {
    byId<HTMLInputElement>(id).value = '';
  }
  byId('fieldBuilderModal').querySelectorAll<HTMLSelectElement>('[data-ontology-provider]').forEach(select => {
    select.value = '';
    select.querySelectorAll('option:disabled').forEach(option => option.remove());
  });
  setSelectedTerm(byId('newFieldOntologyTermInput'), byId('newFieldOntologyTermIri'), null);
  setSelectedTerm(byId('newFieldValueOntologyRootInput'), byId('newFieldValueOntologyRootIri'), null);
}

/**
 * Populate the modal with the ontology properties of an existing field
 */
export function fillOntologyFieldBuilder(field: ExtraFieldProperties): void {
  if (!byId('newFieldOntologySwitch')) {
    return;
  }
  resetOntologyFieldBuilder();
  if (field.ontology_term?.iri) {
    const switchEl = byId<HTMLInputElement>('newFieldOntologySwitch');
    switchEl.checked = true;
    toggleSection(switchEl);
    setSelectedTerm(byId('newFieldOntologyTermInput'), byId('newFieldOntologyTermIri'), field.ontology_term);
  }
  if (field.value_ontology?.ontology) {
    const switchEl = byId<HTMLInputElement>('newFieldValueOntologySwitch');
    switchEl.checked = true;
    toggleSection(switchEl);
    if (!field.value_ontology.root_iri) {
      byId<HTMLInputElement>('newFieldValueOntologyInput').value = field.value_ontology.ontology;
    }
    restoreProvider(byId<HTMLSelectElement>('newValueProvider'), String(field.value_ontology.provider_id ?? ''));
    if (field.value_ontology.root_iri) {
      setSelectedTerm(byId('newFieldValueOntologyRootInput'), byId('newFieldValueOntologyRootIri'), {
        ontology: field.value_ontology.ontology,
        iri: field.value_ontology.root_iri,
        label: field.value_ontology.root_label ?? field.value_ontology.root_iri,
      });
    }
  }
}

/**
 * IRIs of the dropdown/radio choices, index-aligned with the non-empty choices
 */
export function collectOptionIris(container: HTMLElement, skipEmpty: boolean): string[] {
  return Array.from(container.querySelectorAll('input'))
    .filter(input => !skipEmpty || input.value.trim() !== '')
    .map(input => input.dataset.iri ?? '');
}

function sameValueOntology(a?: ValueOntology, b?: ValueOntology): boolean {
  return a?.provider_id === b?.provider_id && (a?.ontology ?? '') === (b?.ontology ?? '') && (a?.root_iri ?? '') === (b?.root_iri ?? '');
}

function deriveValueIri(field: Record<string, unknown>): string|string[]|null {
  const options = (field.options as string[]).map(option => String(option).trim().toLowerCase());
  const iris = field.option_iris as string[];
  const find = (value: unknown): string => iris[options.indexOf(String(value ?? '').trim().toLowerCase())] ?? '';
  if (Array.isArray(field.value)) {
    const result = field.value.map(find);
    return result.some(iri => iri !== '') ? result : null;
  }
  const iri = find(field.value);
  return iri || null;
}

/**
 * Set the ontology properties of a field built from the modal. prevField is the field before an edit.
 * Throws if an annotation is enabled but incomplete.
 */
export function applyOntologyFieldBuilder(field: Record<string, unknown>, prevField?: ExtraFieldProperties): void {
  if (!byId('newFieldOntologySwitch')) {
    // no ontology form: keep what the field had
    for (const key of ['ontology_term', 'value_ontology', 'option_iris', 'value_iri']) {
      if (prevField?.[key] !== undefined && field[key] === undefined) {
        field[key] = prevField[key];
      }
    }
    return;
  }
  delete field.ontology_term;
  delete field.value_ontology;
  delete field.value_iri;

  // TERM OF THE FIELD
  if (byId<HTMLInputElement>('newFieldOntologySwitch').checked) {
    const termInput = byId<HTMLInputElement>('newFieldOntologyTermInput');
    const ontology = termInput.dataset.ontology;
    if (!termInput.dataset.iri || !ontology) {
      throw new Error(i18next.t('ontology-select-term'));
    }
    field.ontology_term = { ontology, iri: termInput.dataset.iri, label: termInput.dataset.label };
  }

  const type = field.type as ExtraFieldInputType;

  // VALUES OF A TEXT FIELD
  if (type === ExtraFieldInputType.Text && byId<HTMLInputElement>('newFieldValueOntologySwitch').checked) {
    const rootInput = byId<HTMLInputElement>('newFieldValueOntologyRootInput');
    if (rootInput.value.trim() && !rootInput.dataset.iri) {
      throw new Error(i18next.t('ontology-select-term'));
    }
    const ontology = rootInput.dataset.ontology || byId<HTMLInputElement>('newFieldValueOntologyInput').value.trim();
    if (!ontology) {
      throw new Error(i18next.t('ontology-select-ontology'));
    }
    const valueOntology: ValueOntology = { ontology };
    const provider = byId<HTMLSelectElement>('newValueProvider').value;
    if (provider) {
      valueOntology.provider_id = Number(provider);
    }
    if (rootInput.dataset.iri) {
      valueOntology.root_iri = rootInput.dataset.iri;
      valueOntology.root_label = rootInput.dataset.label;
    }
    field.value_ontology = valueOntology;
    // a value is kept only if it still comes from the same ontology branch
    if (prevField?.value_iri && sameValueOntology(prevField.value_ontology, valueOntology)
      && Array.isArray(prevField.value) === Array.isArray(field.value)) {
      field.value = prevField.value;
      field.value_iri = prevField.value_iri;
    } else {
      field.value = Array.isArray(field.value) ? [''] : '';
    }
  }

  // CHOICES OF A DROPDOWN OR RADIO
  if ([ExtraFieldInputType.Select, ExtraFieldInputType.Radio].includes(type)) {
    const iris = Array.isArray(field.option_iris) ? field.option_iris as string[] : [];
    if (iris.some(iri => iri !== '')) {
      const valueIri = deriveValueIri(field);
      if (valueIri !== null) {
        field.value_iri = valueIri;
      }
    } else {
      delete field.option_iris;
    }
  } else {
    delete field.option_iris;
  }
}
