/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import i18next from './i18n';
import { ApiC } from './api';
import { Action } from './interfaces';
import type { Entity } from './interfaces';
import JsonEditorHelper from './JsonEditorHelper.class';
import { ExtraFieldInputType } from './metadataInterfaces';
import type { ExtraFieldProperties, ExtraFieldsGroup, ValidMetadata } from './metadataInterfaces';
import { adjustHiddenState, reloadElements, replaceWithTitle } from './misc';
import { notify } from './notify';

type FieldValue = string | number | Array<string | number>;
type ValueControl = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

// Field types whose value is the id of another object.
const LINK_TYPES: string[] = [
  ExtraFieldInputType.Experiments,
  ExtraFieldInputType.Items,
  ExtraFieldInputType.Users,
  ExtraFieldInputType.Compounds,
];
// Saving one of these values also links the object to the entity.
const AUTO_LINK_TYPES: string[] = [
  ExtraFieldInputType.Experiments,
  ExtraFieldInputType.Items,
  ExtraFieldInputType.Compounds,
];
const DATE_TYPES = ['date', 'time', 'datetime-local'];

export function metadataGroupId(metadata: ValidMetadata, field: ExtraFieldProperties): number {
  const id = Number(field.group_id);
  return metadata.elabftw?.extra_fields_groups?.some(group => group.id === id) ? id : -1;
}

export function metadataGroupFields(metadata: ValidMetadata, groupId: number): string[] {
  const fields = metadata.extra_fields ?? {};
  const position = (name: string): number => {
    const value = Number(fields[name].position);
    return Number.isFinite(value) ? value : Infinity;
  };
  return Object.keys(fields)
    .filter(name => metadataGroupId(metadata, fields[name]) === groupId)
    .sort((a, b) => position(a) - position(b));
}

// Remove the containers left empty by a deletion, so the stored JSON stays minimal.
export function cleanupMetadata(metadata: ValidMetadata): void {
  if (metadata.extra_fields && Object.keys(metadata.extra_fields).length === 0) {
    delete metadata.extra_fields;
  }
  if (metadata.elabftw?.extra_fields_groups?.length === 0) {
    delete metadata.elabftw.extra_fields_groups;
  }
  if (metadata.elabftw && Object.keys(metadata.elabftw).length === 0) {
    delete metadata.elabftw;
  }
}

function randomId(): string {
  return Math.random().toString(36).substring(2, 12);
}

// Grow the textarea with its content so no line is hidden.
function autoResize(element: HTMLTextAreaElement): void {
  element.style.height = 'auto';
  element.style.height = `${element.scrollHeight}px`;
}

function inputGroup(...children: Node[]): HTMLDivElement {
  const group = document.createElement('div');
  group.classList.add('input-group');
  group.append(...children);
  return group;
}

function addon(position: 'prepend' | 'append', content: Node): HTMLDivElement {
  const div = document.createElement('div');
  div.classList.add(`input-group-${position}`);
  div.append(content);
  return div;
}

function textAddon(content: string | Node): HTMLDivElement {
  const span = document.createElement('span');
  span.classList.add('input-group-text');
  span.append(content);
  return addon('prepend', span);
}

function icon(...classes: string[]): HTMLElement {
  const element = document.createElement('i');
  element.classList.add('fas', ...classes);
  return element;
}

function iconButton(iconClass: string, label: string, ...classes: string[]): HTMLButtonElement {
  const button = document.createElement('button');
  button.type = 'button';
  button.classList.add('btn', 'btn-secondary', ...classes);
  button.title = label;
  button.setAttribute('aria-label', label);
  button.append(icon(iconClass));
  return button;
}

/**
 * Value to store for a control. Linked fields store the bare id, even when
 * autocomplete shows "id - title"; null means the input is not a valid id.
 */
function readValue(control: ValueControl): string | number | null {
  const value = control instanceof HTMLInputElement && control.type === 'checkbox'
    ? (control.checked ? 'on' : 'off')
    : control.value;
  if (!LINK_TYPES.includes(control.dataset.target ?? '')) {
    return value;
  }
  const raw = value.trim();
  if (raw === '') {
    return '';
  }
  const id = Number(raw.match(/^(\d+)(?:\s+-\s+.*)?$/)?.[1]);
  return Number.isSafeInteger(id) ? id : null;
}

function buildSelect(properties: ExtraFieldProperties): HTMLSelectElement {
  const select = document.createElement('select');
  const multiple = properties.allow_multi_values === true;
  select.multiple = multiple;
  const selected = Array.isArray(properties.value) ? properties.value : [properties.value];
  for (const option of properties.options ?? []) {
    const isSelected = multiple && selected.includes(option);
    select.add(new Option(option, option, isSelected, isSelected));
  }
  return select;
}

function buildTextArea(): HTMLTextAreaElement {
  const textarea = document.createElement('textarea');
  textarea.classList.add('form-textarea');
  textarea.rows = 1;
  textarea.addEventListener('input', () => autoResize(textarea));
  // the value is set after creation, so wait for it before measuring
  requestAnimationFrame(() => autoResize(textarea));
  return textarea;
}

function viewValue(properties: ExtraFieldProperties, value: string | number): HTMLElement {
  if (properties.type === ExtraFieldInputType.Checkbox) {
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.classList.add('d-block');
    checkbox.disabled = true;
    checkbox.checked = value === 'on';
    return checkbox;
  }

  const element = document.createElement('div');
  const text = String(value ?? '');
  element.innerText = text && properties.unit ? `${text} ${properties.unit}` : text || '—';
  if (!text) {
    return element;
  }
  // links are built later from this flag, so the value never goes through innerHTML
  if (properties.type === ExtraFieldInputType.Url) {
    element.dataset.genLink = 'true';
  }
  if (LINK_TYPES.includes(properties.type)) {
    element.dataset.replaceWithTitle = 'true';
    element.dataset.endpoint = properties.type;
    element.dataset.id = String(value);
  }
  return element;
}

function viewRow(name: string, properties: ExtraFieldProperties): HTMLTableRowElement {
  const row = document.createElement('tr');
  const nameCell = row.insertCell();
  nameCell.classList.add('align-top');
  const nameEl = document.createElement('strong');
  nameEl.innerText = name;
  const description = document.createElement('div');
  if (properties.description) {
    const text = document.createElement('p');
    text.classList.add('smallgray');
    text.innerText = properties.description;
    description.append(text);
  }
  nameCell.append(nameEl, description);

  const valueCell = row.insertCell();
  valueCell.classList.add('align-top');
  const values = Array.isArray(properties.value) ? properties.value : [properties.value];
  if (values.length === 0) {
    valueCell.append(viewValue(properties, ''));
  }
  values.forEach((value, index) => {
    // keep the label above its value, as in the editable rows
    const entry = document.createElement('div');
    entry.classList.add('mb-2');
    const label = properties.value_labels?.[index];
    if (label) {
      const badge = document.createElement('span');
      badge.classList.add('badge', 'badge-pill', 'badge-light', 'mb-1');
      badge.dataset.purpose = 'value-label';
      badge.textContent = label;
      entry.append(badge);
    }
    entry.append(viewValue(properties, value));
    valueCell.append(entry);
  });
  return row;
}

export class Metadata {
  entity: Entity;
  editor: JsonEditorHelper;
  // where fields are rendered: callers can point it to another element for the view mode
  metadataDiv: Element;
  private pendingUpdate: Promise<unknown> = Promise.resolve();

  constructor(entity: Entity, jsonEditor: JsonEditorHelper) {
    this.entity = entity;
    this.editor = jsonEditor;
    this.metadataDiv = document.getElementById('metadataDiv');
  }

  private get url(): string {
    return `${this.entity.type}/${this.entity.id}`;
  }

  /**
   * Get the metadata of the entity, or an empty object if there is none
   */
  read(): Promise<Record<string, unknown> | ValidMetadata> {
    return ApiC.getJson(this.url).then(json => json.metadata ? JSON.parse(json.metadata) : {});
  }

  /**
   * Run updates one after the other: a structural change reads the whole JSON,
   * so it must wait for a pending value change (an input blurred before a group action).
   */
  runUpdate<T>(operation: () => Promise<T>): Promise<T> {
    const result = this.pendingUpdate.then(operation);
    this.pendingUpdate = result.catch(() => undefined);
    return result;
  }

  save(metadata: ValidMetadata): Promise<Response> {
    return ApiC.patch(this.url, {metadata: JSON.stringify(metadata)});
  }

  /**
   * Save the whole JSON and render it again
   */
  update(metadata: ValidMetadata): Promise<void> {
    return this.save(metadata).then(() => this.display('edit'));
  }

  /**
   * Display the metadata in 'view' or 'edit' mode
   */
  display(mode: string): Promise<void> {
    return (mode === 'edit' ? this.edit() : this.view())
      .catch(error => console.error(error))
      .then(() => adjustHiddenState());
  }

  /**
   * Called for the change events of the rendered inputs: save the new value
   */
  handleEvent(event: Event): Promise<unknown> | false {
    const el = event.target as ValueControl;
    if (!el.reportValidity() || el.hasAttribute('readonly')) {
      return false;
    }
    if (el.dataset.units === '1') {
      return this.updateUnit(el as HTMLSelectElement);
    }
    const name = el.dataset.field;
    if (!name) {
      return false;
    }

    const info = document.getElementById('info');
    if (info && el.dataset.target === info.dataset.type && parseInt(el.value, 10) === parseInt(info.dataset.id, 10)) {
      notify.error('no-self-links');
      return false;
    }

    let value: FieldValue;
    if (el instanceof HTMLSelectElement && el.multiple) {
      value = Array.from(el.selectedOptions, option => option.value);
    } else {
      value = readValue(el);
      if (value === null) {
        return false;
      }
      this.createLink(el.dataset.target, value);
    }

    const holder = el.closest<HTMLElement>('[data-purpose="multi-value-holder"]');
    return holder ? this.saveMultiValues(holder) : this.patchField(name, value);
  }

  // Patch a single field, so a concurrent change to another field is not overwritten.
  private patchField(name: string, value: unknown): Promise<Response> {
    return this.runUpdate(() => ApiC.patch(this.url, {action: Action.UpdateMetadataField, [name]: value}).then(response => {
      this.editor.loadMetadata();
      return response;
    }));
  }

  private createLink(target: string | undefined, value: string | number): void {
    if (value === '' || !AUTO_LINK_TYPES.includes(target ?? '')) {
      return;
    }
    const reload = target === ExtraFieldInputType.Compounds ? ['compoundDiv'] : ['linksDiv', 'linksExpDiv'];
    ApiC.post(`${this.url}/${target}_links/${value}`).then(() => reloadElements(reload));
  }

  private updateUnit(select: HTMLSelectElement): Promise<unknown> {
    const name = select.dataset.field;
    if (!name) {
      return Promise.reject(new Error('Missing metadata field name.'));
    }
    return this.runUpdate(async () => {
      const metadata = await this.read() as ValidMetadata;
      if (!metadata.extra_fields?.[name]) return;
      metadata.extra_fields[name].unit = select.value;
      return this.save(metadata);
    });
  }

  /**
   * Save all rows of a multi-value field. Adding or removing a row shifts the indexes,
   * so value and value_labels are saved together.
   */
  private saveMultiValues(holder: HTMLElement): Promise<Response> | false {
    const rows = Array.from(holder.querySelectorAll<HTMLElement>('[data-purpose="multi-value-row"]'));
    const values: Array<string | number> = [];
    for (const row of rows) {
      const radios = row.querySelector('[data-purpose="radio-holder"]');
      const control = row.querySelector<ValueControl>('[data-metadata-value="true"]');
      const value = radios
        ? radios.querySelector<HTMLInputElement>('input[type="radio"]:checked')?.value ?? ''
        : (control ? readValue(control) : '');
      if (value === null) {
        return false;
      }
      values.push(value);
    }
    // index aligned with the values: an unnamed row gets an empty label
    const labels = rows.map(row => {
      const label = row.querySelector('[data-purpose="value-label"]');
      return label instanceof HTMLInputElement ? label.value : label?.textContent ?? '';
    });
    return this.patchField(holder.dataset.field, {
      value: values,
      value_labels: labels.some(label => label !== '') ? labels : null,
    });
  }

  private buildInput(name: string, properties: ExtraFieldProperties): Element {
    // a select handles several values itself
    if (properties.allow_multi_values === true && properties.type !== ExtraFieldInputType.Select) {
      return this.buildMultiValueInput(name, properties);
    }
    return this.buildSingleInput(name, properties);
  }

  private buildSingleInput(name: string, properties: ExtraFieldProperties): Element {
    let element: ValueControl;
    switch (properties.type) {
    case ExtraFieldInputType.Checkbox:
    case ExtraFieldInputType.Date:
    case ExtraFieldInputType.DateTime:
    case ExtraFieldInputType.Email:
    case ExtraFieldInputType.Number:
    case ExtraFieldInputType.Time:
    case ExtraFieldInputType.Url:
      element = document.createElement('input');
      element.type = properties.type;
      // allow floating point values
      if (properties.type === ExtraFieldInputType.Number) {
        element.step = 'any';
      }
      break;
    case ExtraFieldInputType.Select:
      element = buildSelect(properties);
      break;
    case ExtraFieldInputType.Experiments:
    case ExtraFieldInputType.Items:
    case ExtraFieldInputType.Users:
    case ExtraFieldInputType.Compounds:
      element = document.createElement('input');
      element.type = 'text';
      break;
    case ExtraFieldInputType.Radio:
      return this.buildRadio(name, properties);
    default:
      element = buildTextArea();
    }

    element.id = randomId();
    const isCheckbox = element instanceof HTMLInputElement && element.type === 'checkbox';
    element.classList.add(isCheckbox ? 'form-check-input' : 'form-control');
    if (isCheckbox) {
      (element as HTMLInputElement).checked = properties.value === 'on';
    } else if (Object.hasOwn(properties, 'value') && properties.allow_multi_values !== true) {
      element.value = String(properties.value ?? '');
    }
    element.required = properties.required === true;
    if (properties.readonly === true) {
      if (element instanceof HTMLSelectElement || isCheckbox) {
        element.disabled = true;
      } else {
        element.readOnly = true;
      }
    }
    element.dataset.field = name;
    element.dataset.metadataValue = 'true';
    // the class is the listener: handleEvent() saves the value on change
    element.addEventListener('change', this);

    if (DATE_TYPES.includes(element.type)) {
      const now = document.createElement('button');
      now.type = 'button';
      now.textContent = element.type === 'date' ? i18next.t('today') : i18next.t('now');
      now.dataset.action = 'update-to-now';
      now.classList.add('btn', 'btn-secondary');
      return inputGroup(addon('prepend', now), element);
    }

    if ((properties.units?.length ?? 0) > 0) {
      return inputGroup(element, addon('append', this.buildUnitSelect(name, properties)));
    }

    if (LINK_TYPES.includes(properties.type)) {
      element.dataset.target = properties.type;
      element.dataset.action = 'autocomplete';
      // show "id - title" (or "userid - fullname") instead of the bare id
      const targetId = parseInt(element.value.split(' ')[0], 10);
      if (!isNaN(targetId)) {
        element.dataset.replaceWithTitle = 'true';
        element.dataset.id = String(targetId);
        element.dataset.endpoint = properties.type;
      }
      return inputGroup(textAddon(icon('fa-magnifying-glass')), element);
    }

    return element;
  }

  private buildUnitSelect(name: string, properties: ExtraFieldProperties): HTMLSelectElement {
    const select = document.createElement('select');
    select.classList.add('form-control', 'brl-none');
    properties.units.forEach(unit => select.add(new Option(unit)));
    // without a default unit, use the first one. See #5680
    select.value = properties.unit || properties.units[0];
    select.disabled = properties.readonly === true;
    // tells handleEvent() that the unit changed, not the value
    select.dataset.units = '1';
    select.dataset.field = name;
    select.addEventListener('change', this);
    return select;
  }

  private buildRadio(name: string, properties: ExtraFieldProperties): HTMLElement {
    const holder = document.createElement('div');
    holder.dataset.purpose = 'radio-holder';
    const groupName = randomId();
    for (const option of properties.options ?? []) {
      const radio = document.createElement('input');
      radio.type = 'radio';
      radio.classList.add('form-check-input');
      radio.name = groupName;
      radio.id = randomId();
      radio.value = option;
      radio.checked = properties.value === option;
      radio.disabled = properties.readonly === true;
      radio.required = properties.required === true;
      radio.dataset.field = name;
      const label = document.createElement('label');
      label.classList.add('form-check-label');
      label.htmlFor = radio.id;
      label.textContent = option;
      const wrapper = document.createElement('div');
      wrapper.classList.add('form-check', 'form-check-inline');
      wrapper.append(radio, label);
      holder.append(wrapper);
    }
    holder.addEventListener('change', this);
    return holder;
  }

  private buildMultiValueInput(name: string, properties: ExtraFieldProperties): HTMLElement {
    const holder = document.createElement('div');
    holder.dataset.purpose = 'multi-value-holder';
    holder.dataset.field = name;
    holder.dataset.inputType = properties.type ?? ExtraFieldInputType.Text;
    holder.id = randomId();

    const values = Array.isArray(properties.value) ? properties.value : [properties.value ?? ''];
    (values.length > 0 ? values : ['']).forEach((value, index) => {
      holder.append(this.buildMultiValueRow(name, properties, value, properties.value_labels?.[index] ?? '', holder));
    });

    if (properties.readonly !== true) {
      const addButton = iconButton('fa-plus', i18next.t('add'), 'btn-sm');
      addButton.addEventListener('click', () => {
        const row = this.buildMultiValueRow(name, properties, '', '', holder);
        holder.insertBefore(row, addButton);
        row.querySelector<HTMLElement>('[data-metadata-value="true"], [data-purpose="radio-holder"] input')?.focus();
      });
      holder.append(addButton);
    }
    return holder;
  }

  private buildMultiValueRow(
    name: string,
    properties: ExtraFieldProperties,
    value: string | number,
    label: string,
    holder: HTMLElement,
  ): HTMLElement {
    const editable = properties.readonly !== true;
    const isCheckbox = properties.type === ExtraFieldInputType.Checkbox;
    const row = document.createElement('div');
    row.dataset.purpose = 'multi-value-row';
    row.classList.add('d-flex', 'align-items-start', 'mb-3');
    const inputWrapper = document.createElement('div');
    inputWrapper.classList.add('flex-grow-1');

    const labelGroup = inputGroup();
    labelGroup.classList.add('mb-1');
    if (editable) {
      const labelInput = document.createElement('input');
      labelInput.type = 'text';
      labelInput.classList.add('form-control');
      labelInput.dataset.purpose = 'value-label';
      labelInput.setAttribute('aria-label', `${name}: ${i18next.t('label')}`);
      labelInput.value = label;
      // a label is not a linked value: saving it directly avoids creating entity links
      labelInput.addEventListener('change', () => this.saveMultiValues(holder));
      const removeButton = iconButton('fa-minus', i18next.t('remove'));
      removeButton.addEventListener('click', () => {
        row.remove();
        this.saveMultiValues(holder);
      });
      labelGroup.append(textAddon(i18next.t('label')), labelInput, addon('append', removeButton));
      inputWrapper.append(labelGroup);
    } else if (label !== '') {
      const badge = document.createElement('span');
      badge.classList.add('badge', 'badge-pill', 'badge-light');
      badge.dataset.purpose = 'value-label';
      badge.textContent = label;
      const labelWrapper = document.createElement('div');
      labelWrapper.classList.add('mb-1');
      labelWrapper.append(badge);
      inputWrapper.append(labelWrapper);
    }

    const valueInput = this.buildSingleInput(name, {...properties, value, allow_multi_values: false});
    // reuse the input group of units, date/time buttons or autocomplete icons
    let valueWrapper = valueInput as HTMLElement;
    if (!valueInput.classList.contains('input-group')) {
      valueWrapper = document.createElement('div');
      if (editable && (isCheckbox || properties.type === ExtraFieldInputType.Radio)) {
        const control = document.createElement('div');
        control.classList.add('form-control', 'h-auto');
        if (isCheckbox) {
          control.classList.add('d-flex', 'align-items-center');
          valueInput.classList.add('position-static', 'm-0');
        }
        control.append(valueInput);
        valueWrapper.append(control);
      } else {
        if (isCheckbox) {
          // a read-only checkbox still needs the row height
          valueWrapper.classList.add('form-check', 'pb-4');
        }
        valueWrapper.append(valueInput);
      }
    }
    if (editable) {
      valueWrapper.classList.add('input-group');
      valueWrapper.prepend(textAddon(i18next.t('value')));
    }
    inputWrapper.append(valueWrapper);
    row.append(inputWrapper);
    return row;
  }

  /**
   * Read-only rendering, used when the body of an entity is toggled in a listing
   */
  view(): Promise<void> {
    return this.read().then(json => {
      if (!Object.hasOwn(json, 'extra_fields')) {
        return;
      }
      const metadata = json as ValidMetadata;
      const groups = [...(metadata.elabftw?.extra_fields_groups ?? []), {id: -1, name: i18next.t('undefined-group')}]
        .filter(group => metadataGroupFields(metadata, group.id).length > 0);
      for (const group of groups) {
        const wrapper = document.createElement('div');
        wrapper.classList.add('mt-4');
        // the default group has a separator instead of a title
        const header = document.createElement(group.id === -1 ? 'hr' : 'h4');
        header.classList.add('d-inline');
        // a title is only useful when there are several groups
        if (groups.length > 1 && group.id !== -1) {
          header.textContent = group.name;
        }
        const tbody = document.createElement('tbody');
        tbody.append(...metadataGroupFields(metadata, group.id).map(name => viewRow(name, metadata.extra_fields[name])));
        const table = document.createElement('table');
        table.classList.add('table', 'table-sm', 'table-borderless', 'mb-0');
        table.append(tbody);
        const tableContainer = document.createElement('div');
        tableContainer.classList.add('pl-3', 'table-container');
        tableContainer.append(table);
        wrapper.append(header, tableContainer, document.createElement('hr'));
        this.metadataDiv.append(wrapper);
      }
      replaceWithTitle();
    });
  }

  /**
   * Editable rendering: one section per group, built from the templates of metadata-edit.html
   */
  edit(): Promise<void> {
    return this.read().then(json => {
      const metadata = json as ValidMetadata;
      this.editor.refresh(metadata);
      const container = this.metadataDiv?.querySelector<HTMLElement>('#metadataGroups');
      if (!container) return;
      const groups = [
        {id: -1, name: container.dataset.defaultGroup},
        ...(metadata.elabftw?.extra_fields_groups ?? []).filter(group => group.id !== -1),
      ];
      container.replaceChildren(...groups.map(group => this.renderGroup(metadata, group, groups.length)));

      // keep the group chosen in the field builder if it still exists
      const select = document.getElementById('newFieldGroupSelect') as HTMLSelectElement;
      const selected = select.value;
      select.replaceChildren(...groups.map(group => new Option(group.name, String(group.id))));
      select.value = groups.some(group => String(group.id) === selected) ? selected : '-1';
      replaceWithTitle();
    });
  }

  private renderGroup(metadata: ValidMetadata, group: ExtraFieldsGroup, count: number): Element {
    const template = document.getElementById('metadataGroupTemplate') as HTMLTemplateElement;
    const section = template.content.firstElementChild.cloneNode(true) as HTMLElement;
    const body = section.querySelector<HTMLElement>('[data-metadata-group-body]');
    const toggle = section.querySelector<HTMLElement>('[data-action="toggle-next"]');
    const bodyId = `extra_fields_group_${this.entity.type}_${this.entity.id}_${group.id}`;
    section.dataset.metadataGroup = String(group.id);
    body.id = bodyId;
    body.dataset.saveHidden = bodyId;
    toggle.id = `${bodyId}_toggle`;
    toggle.dataset.toggleTarget = bodyId;
    toggle.setAttribute('aria-controls', bodyId);
    section.setAttribute('aria-labelledby', toggle.id);
    section.querySelector('[data-metadata-group-name]').textContent = group.name;

    const names = metadataGroupFields(metadata, group.id);
    const counter = section.querySelector<HTMLElement>('[data-metadata-group-count]');
    const label = names.length === 1 ? counter.dataset.singular : counter.dataset.plural;
    counter.textContent = label.replace('%d', String(names.length));
    section.querySelector<HTMLElement>('[data-metadata-empty]').hidden = names.length > 0;
    section.querySelector('[data-metadata-fields]').append(
      ...names.map(name => this.renderField(name, metadata.extra_fields[name], count > 1)),
    );
    if (group.id === -1) {
      section.querySelector('[data-metadata-group-actions]').remove();
    } else if (count < 3) {
      // the default group cannot move, so a single named group has nowhere to go
      section.querySelector<HTMLButtonElement>('.metadata-group-grip').disabled = true;
    }
    return section;
  }

  private renderField(name: string, properties: ExtraFieldProperties, canMove: boolean): Element {
    const template = document.getElementById('metadataFieldTemplate') as HTMLTemplateElement;
    const row = template.content.firstElementChild.cloneNode(true) as HTMLElement;
    row.dataset.name = name;

    let input: Element | undefined;
    try {
      input = this.buildInput(name, properties);
    } catch (error) {
      notify.error('error-parsing-metadata');
      console.error(error);
    }
    const label = row.querySelector('label');
    const labelledInput = input?.matches('input, select, textarea') ? input : input?.querySelector('input, select, textarea');
    if (labelledInput) {
      labelledInput.id ||= randomId();
      label.htmlFor = labelledInput.id;
    }
    label.textContent = name;
    label.classList.toggle('required-label', properties.required === true);

    const description = row.querySelector<HTMLElement>('[data-metadata-description]');
    if (properties.description) {
      description.textContent = properties.description;
      description.hidden = false;
    }
    if (input) row.querySelector('[data-metadata-value]').append(input);

    row.querySelector<HTMLElement>('[data-metadata-lock]').hidden = !properties.readonly;
    const readonly = row.querySelector<HTMLElement>('[data-action="metadata-toggle-readonly"]');
    readonly.textContent = properties.readonly ? readonly.dataset.unlock : readonly.dataset.lock;
    row.querySelector<HTMLButtonElement>('[data-action="metadata-move-field"]').disabled = !canMove;
    return row;
  }
}
