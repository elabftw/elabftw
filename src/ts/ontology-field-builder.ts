/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { attachOntologyAutocomplete, attachTermAutocomplete, buildIriLink, ontologyIcon, ontologyTitle } from './ontology';
import type { OntologyTerm } from './ontology';
import { ExtraFieldInputType } from './metadataInterfaces';
import type { ExtraFieldProperties, OntologyTermRef, ValueOntology } from './metadataInterfaces';
import { ApiC } from './api';
import { Model } from './interfaces';
import i18next from './i18n';
import { notify } from './notify';

/**
 * Ontology part of the custom field builder modal:
 * - a term describing the field itself (field_name_ontology), for every field type
 * - an ontology (and optional root term) the values of a text field must come from (value_ontology)
 * - dropdown/radio choices picked from an ontology (option_iris)
 */

const byId = <T extends HTMLElement>(id: string): T => document.getElementById(id) as T;

// choices are matched to the value ignoring case and surrounding spaces, here and in OntologyMetadata::deriveFromOptions
const normalizeChoice = (choice: unknown): string => String(choice ?? '').trim().toLowerCase();

// a term input stores the selected term in its dataset, so typing something else invalidates it
function setSelectedTerm(input: HTMLInputElement, display: HTMLElement, term: OntologyTermRef|null): void {
  input.dataset.ontology = term?.ontology ?? '';
  input.dataset.iri = term?.iri ?? '';
  input.dataset.label = term?.label ?? '';
  input.value = term?.label ?? '';
  display.replaceChildren(...(term?.iri ? [buildIriLink(term.iri)] : []));
}

function attachTermPicker(
  input: HTMLInputElement,
  display: HTMLElement,
  ontology: HTMLInputElement,
  provider: HTMLSelectElement,
  onSelect?: (term: OntologyTerm) => void,
): void {
  attachOntologyAutocomplete(ontology, provider, () => input.focus());
  const search = attachTermAutocomplete(
    input,
    () => ({ ontology: ontology.value.trim(), provider: provider.value }),
    term => {
      setSelectedTerm(input, display, term);
      onSelect?.(term);
    },
    [ontology, provider],
  );
  input.addEventListener('focus', () => {
    if (!input.dataset.iri) {
      void search.search();
    }
  });
  input.addEventListener('input', () => {
    if (input.value !== input.dataset.label) {
      input.dataset.iri = '';
      input.dataset.ontology = '';
      display.replaceChildren();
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

function setSwitch(id: string, checked: boolean): void {
  const switchEl = byId<HTMLInputElement>(id);
  switchEl.checked = checked;
  toggleSection(switchEl);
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
    const badge = document.createElement('span');
    badge.classList.add('input-group-text');
    badge.title = ontologyTitle(iri);
    const icon = ontologyIcon();
    icon.setAttribute('aria-label', badge.title);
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

function loadProviders(modal: HTMLElement): void {
  // Keep the all-provider search usable even if loading the filter choices fails.
  ApiC.getJson<{id: number, name: string}[]>(Model.OntologyProviders).then(providers => {
    if (providers.length === 0) {
      disableOntologyControls(modal);
      return;
    }
    modal.querySelectorAll<HTMLSelectElement>('[data-ontology-provider]').forEach(select => {
      const current = select.value;
      select.length = 1;
      for (const provider of providers) {
        select.add(new Option(provider.name, String(provider.id)));
      }
      restoreProvider(select, current);
    });
  }).catch(() => undefined);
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
  loadProviders(modal);

  // FIELD TERM
  const fieldOntologyInput = byId<HTMLInputElement>('newFieldOntologyInput');
  const fieldTermInput = byId<HTMLInputElement>('newFieldOntologyTermInput');
  const fieldTermDisplay = byId('newFieldOntologyTermIri');
  const fieldName = byId<HTMLInputElement>('newFieldKeyInput');
  const fieldSwitch = byId<HTMLInputElement>('newFieldOntologySwitch');
  fieldSwitch.addEventListener('change', () => {
    if (fieldSwitch.checked && !fieldTermInput.dataset.iri) {
      fieldTermInput.value = fieldName.value.trim();
    }
  });
  attachTermPicker(fieldTermInput, fieldTermDisplay, fieldOntologyInput, fieldProvider, term => {
    // the name is the key of the field: never replace one that was already chosen
    if (!fieldName.value.trim()) {
      fieldName.value = term.label;
    }
  });

  // VALUES ONTOLOGY
  const valueOntologyInput = byId<HTMLInputElement>('newFieldValueOntologyInput');
  const rootInput = byId<HTMLInputElement>('newFieldValueOntologyRootInput');
  const rootDisplay = byId('newFieldValueOntologyRootIri');
  // Preserve a pending query when narrowing the search, but invalidate a selected branch.
  const clearSelectedRoot = (): void => {
    if (rootInput.dataset.iri) {
      setSelectedTerm(rootInput, rootDisplay, null);
    }
  };
  valueProvider.addEventListener('change', clearSelectedRoot);
  valueOntologyInput.addEventListener('input', clearSelectedRoot);
  attachTermPicker(rootInput, rootDisplay, valueOntologyInput, valueProvider);

  // CHOICES FROM ONTOLOGY
  const optionsOntologyInput = byId<HTMLInputElement>('newFieldOptionsOntologyInput');
  const optionsTermInput = byId<HTMLInputElement>('newFieldOptionsTermInput');
  attachOntologyAutocomplete(optionsOntologyInput, optionsProvider);
  attachTermAutocomplete(
    optionsTermInput,
    () => ({ ontology: optionsOntologyInput.value.trim(), provider: optionsProvider.value }),
    term => {
      addOntologyChoice(term);
      optionsTermInput.value = '';
    },
    [optionsOntologyInput, optionsProvider],
  );
}

function addOntologyChoice(term: OntologyTerm): void {
  const container = byId('choicesInputDiv');
  const inputs = Array.from(container.querySelectorAll('input'));
  if (inputs.some(input => input.dataset.iri === term.iri)) {
    return;
  }
  const label = normalizeChoice(term.label);
  const sameLabel = inputs.find(input => normalizeChoice(input.value) === label);
  if (sameLabel?.dataset.iri) {
    // another term with the same label: a value could not tell them apart
    notify.error('ontology-ambiguous-choice', { name: term.label });
    return;
  }
  // bind a plain choice with the same label to the term, or fill an empty plain choice first,
  // so the two default inputs are not left blank
  const target = sameLabel ?? inputs.find(input => !input.value.trim() && !input.dataset.iri);
  const row = buildChoiceRow(term.label, term.iri);
  if (target) {
    (target.closest('.input-group') ?? target).replaceWith(row);
  } else {
    container.append(row);
  }
}

export function resetOntologyFieldBuilder(): void {
  if (!byId('newFieldOntologySwitch')) {
    return;
  }
  setSwitch('newFieldOntologySwitch', false);
  setSwitch('newFieldValueOntologySwitch', false);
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
  if (field.field_name_ontology?.iri) {
    setSwitch('newFieldOntologySwitch', true);
    setSelectedTerm(byId('newFieldOntologyTermInput'), byId('newFieldOntologyTermIri'), field.field_name_ontology);
  }
  if (field.value_ontology?.ontology) {
    setSwitch('newFieldValueOntologySwitch', true);
    if (!field.value_ontology.root_iri) {
      byId<HTMLInputElement>('newFieldValueOntologyInput').value = field.value_ontology.ontology;
    }
    restoreProvider(byId<HTMLSelectElement>('newValueProvider'), String(field.value_ontology.provider_id ?? ''));
    if (field.value_ontology.root_iri) {
      setSelectedTerm(byId('newFieldValueOntologyRootInput'), byId('newFieldValueOntologyRootIri'), {
        ontology: field.value_ontology.ontology,
        iri: field.value_ontology.root_iri,
        label: field.value_ontology.root_label ?? '',
      });
    }
  }
}

/**
 * Choices with the same normalized label must have the same IRI: the stored value is the label,
 * so the IRI of the value would otherwise depend on the order of the choices
 */
function checkChoiceLabels(options: string[], iris: string[]): void {
  const seen = new Map<string, string>();
  options.forEach((option, index) => {
    const label = normalizeChoice(option);
    const iri = iris[index] ?? '';
    if (seen.has(label) && seen.get(label) !== iri) {
      throw new Error(i18next.t('ontology-ambiguous-choice', { name: option }));
    }
    seen.set(label, iri);
  });
}

// Keep each option aligned with its IRI, including plain choices without an IRI.
export function collectChoices(container: HTMLElement, skipEmpty: boolean): {options: string[], option_iris: string[]} {
  const options: string[] = [];
  const iris: string[] = [];
  container.querySelectorAll('input').forEach(input => {
    const value = skipEmpty ? input.value.trim() : input.value;
    if (!skipEmpty || value) {
      options.push(value);
      iris.push(input.dataset.iri ?? '');
    }
  });
  return {options, option_iris: iris};
}

function sameValueOntology(a?: ValueOntology, b?: ValueOntology): boolean {
  return a?.provider_id === b?.provider_id && (a?.ontology ?? '') === (b?.ontology ?? '') && (a?.root_iri ?? '') === (b?.root_iri ?? '');
}

/**
 * Get the value of a field and its IRI in the requested shape: a list with one IRI per value, or a single value.
 * A value can have no IRI, for instance after a CSV import: it is kept without one.
 */
function convertOntologyValue(prevField: ExtraFieldProperties, isMulti: boolean): Pick<ExtraFieldProperties, 'value'|'value_iri'> {
  const values = Array.isArray(prevField.value) ? prevField.value : [prevField.value ?? ''];
  const prevIris = Array.isArray(prevField.value_iri) ? prevField.value_iri : [prevField.value_iri ?? ''];
  const iris = values.map((_, index) => prevIris[index] ?? '');
  if (isMulti) {
    return iris.some(iri => iri !== '') ? { value: values, value_iri: iris } : { value: values };
  }
  // like for the other types, only one value remains: the first one that is not empty
  const index = Math.max(0, values.findIndex(value => String(value).trim() !== ''));
  const value = values[index] ?? '';
  return iris[index] ? { value, value_iri: iris[index] } : { value };
}

function deriveValueIri(field: Record<string, unknown>): string|string[]|null {
  const options = (field.options as string[]).map(normalizeChoice);
  const iris = field.option_iris as string[];
  const find = (value: unknown): string => iris[options.indexOf(normalizeChoice(value))] ?? '';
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
  const type = field.type as ExtraFieldInputType;
  const isChoice = [ExtraFieldInputType.Select, ExtraFieldInputType.Radio].includes(type);
  if (isChoice && Array.isArray(field.options) && Array.isArray(field.option_iris)) {
    checkChoiceLabels(field.options as string[], field.option_iris as string[]);
  }
  if (!byId('newFieldOntologySwitch')) {
    // no ontology form: keep what the field had
    for (const key of ['field_name_ontology', 'value_ontology', 'option_iris', 'value_iri']) {
      if (prevField?.[key] !== undefined && field[key] === undefined) {
        field[key] = prevField[key];
      }
    }
    return;
  }
  delete field.field_name_ontology;
  delete field.value_ontology;
  delete field.value_iri;

  // TERM OF THE FIELD
  if (byId<HTMLInputElement>('newFieldOntologySwitch').checked) {
    const termInput = byId<HTMLInputElement>('newFieldOntologyTermInput');
    const ontology = termInput.dataset.ontology;
    if (!termInput.dataset.iri || !ontology) {
      throw new Error(i18next.t('ontology-select-term'));
    }
    field.field_name_ontology = { ontology, iri: termInput.dataset.iri, label: termInput.dataset.label };
  }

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
    if (prevField && sameValueOntology(prevField.value_ontology, valueOntology)) {
      Object.assign(field, convertOntologyValue(prevField, Array.isArray(field.value)));
    } else {
      field.value = Array.isArray(field.value) ? [''] : '';
    }
  }

  // CHOICES OF A DROPDOWN OR RADIO
  if (isChoice) {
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
